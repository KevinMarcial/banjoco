<?php
require 'seguridad.php';
exigir_rol($conn, 2); // Solo clientes, verificado en la base

const MAX_OPERACION = 50000; 
const MAX_DIARIO    = 50000; // transferencias y retiros por día
const COMPANIAS     = ['TELCEL', 'MOVISTAR', 'ATT', 'BAIT', 'UNEFON'];
const RECARGAS      = [20, 30, 50, 100, 200, 500];

$id_cliente = (int) $_SESSION['usuario_id'];
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
function salir(string $msg): void {
    $_SESSION['aviso'] = $msg;
    header('Location: cliente_panel.php');
    exit;
}

// Registra el rechazo en la bitácora y avisa al cliente
function rechazar(string $msg): void {
    global $conn, $id_cliente;
    registrar_evento($conn, 'OPERACION_RECHAZADA', mb_substr($msg, 0, 200), $id_cliente);
    salir($msg);
}

function e($texto): string {
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        salir('Solicitud no válida o repetida.');
    }
    $_SESSION['csrf'] = bin2hex(random_bytes(32)); // un solo uso: evita envíos dobles
        $recientes = $conn->execute_query(
        "SELECT COUNT(*) AS n FROM auditoria
         WHERE usuario_fk = ? AND fecha > NOW() - INTERVAL 1 MINUTE
           AND accion IN ('TRANSFERENCIA','DEPOSITO','RETIRO','PRESTAMO','APARTADO','RECARGA','OPERACION_RECHAZADA')",
        [$id_cliente])->fetch_assoc()['n'];
    if ($recientes >= 5) {
        salir('Demasiadas operaciones. Espera un minuto.');
    }

    $es_transf = isset($_POST['enviar_transferencia']);
    $tipo = $es_transf ? 'TRANSFERENCIA' : (string) ($_POST['tipo_transaccion'] ?? '');
    $monto = str_replace(',', '.', trim((string) ($_POST[$es_transf ? 'monto_transferir' : 'monto'] ?? '')));
    $nota = mb_substr(trim((string) ($_POST[$es_transf ? 'concepto_transferencia' : 'descripcion'] ?? '')), 0, 60);
    $destino = $es_transf ? trim((string) ($_POST['cuenta_destino'] ?? '')) : '';
    $telefono = (string) ($_POST['telefono'] ?? '');
    $compania = (string) ($_POST['compania'] ?? '');

    // ---------- VALIDACIONES ----------
     if (!$es_transf && $tipo === 'TRANSFERENCIA') rechazar('Operación no válida.');

    if (!in_array($tipo, ['TRANSFERENCIA', 'DEPOSITO', 'RETIRO', 'PRESTAMO', 'APARTADO', 'RECARGA'], true)) {
        rechazar('Operación no válida.');
    }
    if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $monto) || $monto <= 0 || $monto > MAX_OPERACION) {
        rechazar('Monto no válido. El máximo por operación es $50,000.');
    }
    if ($tipo === 'DEPOSITO' && $monto > 20000) {
        rechazar('El máximo por depósito es $20,000.');
    }
    if ($nota === '') rechazar('Escribe un concepto o referencia.');
    if ($tipo === 'RECARGA') {
        if (!preg_match('/^\d{10}$/', $telefono)) rechazar('El teléfono debe tener 10 dígitos.');
        if (!in_array($compania, COMPANIAS, true)) rechazar('Compañía no válida.');
        if (!in_array((float) $monto, array_map('floatval', RECARGAS), true)) {
            rechazar('El monto de recargas es a partir de $20, $30, $50, $100, $200 hasta $500.');
        }
    }

    // ---------- OPERACIÓN (todo o nada) ----------
    try {
        $conn->begin_transaction();

        $filas = $conn->execute_query(
            'SELECT cuenta_pk, usuario_fk, num_cuenta FROM cuenta
             WHERE usuario_fk = ? OR num_cuenta = ? ORDER BY cuenta_pk FOR UPDATE',
            [$id_cliente, $destino]
        );
        $origen = $dest = null;
        foreach ($filas as $f) {
            if ((int) $f['usuario_fk'] === $id_cliente) $origen = $f;
            if ($es_transf && strcasecmp($f['num_cuenta'], $destino) === 0) $dest = $f;
        }
        if (!$origen) throw new DomainException('ERROR NO TIENES UNA CUENTA ASOCIADA.');
        $id_cuenta = (int) $origen['cuenta_pk'];

        if ($es_transf) {
            if (!$dest) throw new DomainException('ERROR: LA CUENTA DESTINO NO TIENE REGISTRO VERIFIQUE E INTENTE NUEVAMENTE.');
            if ((int) $dest['cuenta_pk'] === $id_cuenta) throw new DomainException('ERROR: NO PUEDES TRANSFERIR DINERO A TU PROPIA CUENTA');
            $activo = $conn->execute_query('SELECT activo FROM usuario WHERE usuario_pk = ?', [$dest['usuario_fk']])->fetch_assoc();
            if (empty($activo['activo'])) throw new DomainException('ERROR: LA CUENTA DESTINO NO SE ENCUENTRA DISPONIBLE');
        }

            if ($es_transf || in_array($tipo, ['RETIRO', 'APARTADO', 'RECARGA'], true)) {            $hoy = $conn->execute_query(
                "SELECT COALESCE(SUM(monto), 0) AS total FROM transaccion
                 WHERE cuenta_fk = ? AND fecha = CURDATE() AND tipo_transaccion IN ('T_ENVIADA', 'RETIRO', 'APARTADO', 'RECARGA')",
                [$id_cuenta]
            )->fetch_assoc()['total'];
            if ($hoy + $monto > MAX_DIARIO) throw new DomainException('Error: Alcanzaste el limite de movimientos el cual corresponde a $50,000.');
        }

                if ($tipo === 'DEPOSITO') {
            $dep = $conn->execute_query(
                "SELECT COALESCE(SUM(monto), 0) AS total FROM transaccion
                 WHERE cuenta_fk = ? AND fecha = CURDATE() AND tipo_transaccion = 'DEPOSITO'",
                [$id_cuenta])->fetch_assoc()['total'];
            if ($dep + $monto > MAX_DIARIO) throw new DomainException('Alcanzaste el límite diario de depósitos.');
        }
        if ($tipo === 'PRESTAMO' && $conn->execute_query(
                "SELECT 1 FROM prestamo WHERE usuario_fk = ? AND estado = 'PENDIENTE'", [$id_cliente])->num_rows) {
            throw new DomainException('Ya tienes una solicitud de crédito pendiente.');
        }

        $mov = 'INSERT INTO transaccion (tipo_transaccion, monto, fecha, hora, descripcion, cuenta_fk)
                VALUES (?, ?, CURDATE(), CURTIME(), ?, ?)';

        if ($tipo === 'PRESTAMO') {
            // Solo se registra la solicitud; el dinero no se abona sin aprobación
            $conn->execute_query(
                "INSERT INTO prestamo (monto, interes, plazo, fecha_inicio, estado, usuario_fk)
                 VALUES (?, 10.0, 12, CURDATE(), 'PENDIENTE', ?)",
                [$monto, $id_cliente]
            );
        } elseif ($tipo === 'DEPOSITO') {
            // Depósito simulado, solo para el proyecto escolar
            $conn->execute_query('UPDATE cuenta SET saldo = saldo + ? WHERE cuenta_pk = ?', [$monto, $id_cuenta]);
            $conn->execute_query($mov, [$tipo, $monto, $nota, $id_cuenta]);
        } else {
            $conn->execute_query(
                'UPDATE cuenta SET saldo = saldo - ? WHERE cuenta_pk = ? AND saldo >= ?',
                [$monto, $id_cuenta, $monto]
            );
            if ($conn->affected_rows !== 1) throw new DomainException('Saldo insuficiente.');

            if ($es_transf) {
                $conn->execute_query('UPDATE cuenta SET saldo = saldo + ? WHERE cuenta_pk = ?', [$monto, $dest['cuenta_pk']]);
                $conn->execute_query($mov, ['T_ENVIADA', $monto, "A la cuenta: {$dest['num_cuenta']} - $nota", $id_cuenta]);
                $conn->execute_query($mov, ['T_RECIBIDA', $monto, "Desde la cuenta: {$origen['num_cuenta']} - $nota", $dest['cuenta_pk']]);
            } else {
                $conn->execute_query($mov, [$tipo, $monto, $nota, $id_cuenta]);
            }

            if ($tipo === 'APARTADO') {
                $conn->execute_query(
                    'INSERT INTO apartado (nombre_apartado, monto_guardado, fecha, usuario_fk) VALUES (?, ?, CURDATE(), ?)',
                    [$nota, $monto, $id_cliente]
                );
            } elseif ($tipo === 'RECARGA') {
                $conn->execute_query(
                    'INSERT INTO recarga_tiempo_aire (numero_telefono, compania, monto, fecha, usuario_fk) VALUES (?, ?, ?, CURDATE(), ?)',
                    [$telefono, $compania, $monto, $id_cliente]
                );
            }
        }

        $conn->execute_query(
            'INSERT INTO auditoria (accion, descripcion, fecha, usuario_afectado, usuario_fk, ip) VALUES (?, ?, NOW(), ?, ?, ?)',
            [$tipo, "Monto: $monto", "ID $id_cliente", $id_cliente, $_SERVER['REMOTE_ADDR']]
        );
        $conn->commit();
        salir($tipo === 'PRESTAMO' ? 'Solicitud de crédito enviada.' : 'Operación realizada con éxito.');
    } catch (DomainException $ex) {
        $conn->rollback();
        rechazar($ex->getMessage());
    } catch (Throwable $ex) {
        $conn->rollback();
        error_log($ex->getMessage());
        salir('ERROR: NO SE PUDO COMPLETAR LA OPERACION INTENTE NUEVAMENTE.');
    }
}

$aviso = $_SESSION['aviso'] ?? '';
unset($_SESSION['aviso']);

$cuenta = $conn->execute_query('SELECT * FROM cuenta WHERE usuario_fk = ?', [$id_cliente])->fetch_assoc();
$nombre_usuario = mb_strtoupper($_SESSION['usuario_nombre'] ?? '');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BANJOCO - Panel Personal</title>
    <link rel="stylesheet" href="estilos.css">
</head>
<body>

    <nav class="navbar">
        <div class="nav-contenedor">
            <div class="logo-area">
                <span class="logo">BANJOCO</span>
                <span class="badge-banca">Banca Digital</span>
            </div>
            <div style="font-size:13px; display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
    <span>Bienvenido(a): <strong><?= e($nombre_usuario) ?></strong></span>
    <a href="reporte.php" target="_blank" class="btn-estado-cuenta" style="width:auto; margin:0; padding:7px 12px;">Historial / Estado de Cuenta</a>
    <a href="cambiar_contrasena.php" class="btn-estado-cuenta" style="width:auto; margin:0; padding:7px 12px;">Cambiar Contraseña</a>
    <a href="logout.php" style="color:#ff6b6b; font-weight:bold; text-decoration:none;">Cerrar Sesión</a>
</div>
        </div>
    </nav>

    <div class="panel-contenedor">
        <div>
            <div class="tarjeta-saldo-top">
                <div class="tarjeta-header-row">
                    <span class="banco-chip-text">BANJOCO DIGITAL</span>
                    <span class="badge-debito">DÉBITO</span>
                </div>
                <div class="chip-tarjeta"></div>
                <p class="etiqueta-saldo">Saldo Disponible</p>
                <h2 class="monto-saldo">$<?= number_format((float) ($cuenta['saldo'] ?? 0), 2) ?> <span style="font-size:14px; font-weight:normal; color:#94a3b8;">MXN</span></h2>
                <div class="info-titular-tarjeta">
                    <div>
                        <p class="etiqueta-titular">Titular de la cuenta</p>
                        <p class="nombre-titular"><?= e($nombre_usuario) ?></p>
                    </div>
                    <div>
                        <span class="num-cuenta-tarjeta">N° <?= e($cuenta['num_cuenta'] ?? 'N/A') ?></span>
                    </div>
                </div>
            </div>
            <?php
            $credito = $conn->execute_query(
                "SELECT COALESCE(SUM(monto), 0) AS total FROM prestamo
                WHERE usuario_fk = ? AND estado = 'ACTIVO'", [$id_cliente])->fetch_assoc()['total'];
            ?>
            <?php if ($credito > 0): ?>
            <div class="tarjeta-saldo-top tarjeta-credito" style="margin-top:15px;">
                <div class="tarjeta-header-row">
                    <span class="banco-chip-text">BANJOCO DIGITAL</span>
                    <span class="badge-debito">CRÉDITO</span>
                </div>
                <div class="chip-tarjeta"></div>
                <p class="etiqueta-saldo">Crédito otorgado</p>
                <h2 class="monto-saldo">$<?= number_format((float) $credito, 2) ?></h2>
            </div>
<?php endif; ?>
        </div>

        <div class="grid-cajeros">
            <div class="tarjeta-formulario">
                <h3>Transferir Dinero</h3>
                <form action="cliente_panel.php" method="POST" onsubmit="return confirm('¿Confirmas la transferencia?')">
                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                    <div class="grupo-input">
                        <label>Número de Cuenta Destino</label>
                        <input type="text" name="cuenta_destino" placeholder="Ej. 00002" maxlength="20" required>
                    </div>
                    <div class="grupo-input">
                        <label>Monto a Enviar ($)</label>
                        <input type="number" name="monto_transferir" placeholder="0.00" min="0.01" max="50000" step="0.01" required>
                    </div>
                    <div class="grupo-input">
                        <label>Concepto de Transferencia</label>
                        <input type="text" name="concepto_transferencia" placeholder="Ej. Pago de proyecto, comida, etc." maxlength="60" required>
                    </div>
                    <button type="submit" name="enviar_transferencia" class="btn-accion btn-transferir">Confirmar Envío</button>
                </form>
            </div>

            <div class="tarjeta-formulario">
                <h3>Cajero Express y Servicios</h3>
                <form action="cliente_panel.php" method="POST">
                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                    <div class="grupo-input">
                        <label>Selecciona la Operación</label>
                        <select name="tipo_transaccion" onchange="document.getElementById('recarga').hidden = this.value !== 'RECARGA'">
                            <option value="DEPOSITO">Realizar un Depósito </option>
                            <option value="RETIRO">Retirar Efectivo Cajero </option>
                            <option value="PRESTAMO">Solicitar Crédito / Préstamo</option>
                            <option value="APARTADO">Enviar Dinero a mi Apartado </option>
                            <option value="RECARGA">Comprar Tiempo Aire Celular (Recargas)</option>
                        </select>
                    </div>
                    <div id="recarga" hidden>
                        <div class="grupo-input">
                            <label>Teléfono (10 dígitos)</label>
                            <input type="text" name="telefono" maxlength="10" inputmode="numeric">
                        </div>
                        <div class="grupo-input">
                            <label>Compañía</label>
                            <select name="compania">
                                <?php foreach (COMPANIAS as $c): ?>
                                    <option><?= e($c) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="grupo-input">
                        <label>Monto de la Operación ($)</label>
                        <input type="number" name="monto" placeholder="0.00" min="0.01" max="50000" step="0.01" required>
                    </div>
                    <div class="grupo-input">
                        <label>Referencia / Nota Breve</label>
                        <input type="text" name="descripcion" placeholder="Ej. Depósito semanal, Retiro cena" maxlength="60" required>
                    </div>
                    <button type="submit" name="ejecutar_operacion" class="btn-accion btn-cajero">Ejecutar Movimiento</button>
                </form>
            </div>
        </div>
    </div>

    <script>
        <?php if ($aviso !== ''): ?>
        alert(<?= json_encode($aviso) ?>);
        <?php endif; ?>
        window.addEventListener('pageshow', function (ev) {
            if (ev.persisted) location.reload();
        });
        setTimeout(function () { location.href = 'logout.php?m=inactividad'; }, 5 * 60 * 1000);
    </script>
</body>
</html>