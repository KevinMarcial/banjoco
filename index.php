<?php
require 'seguridad.php';
exigir_rol($conn, 1); // Solo administradores

$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$id_admin = (int) $_SESSION['usuario_id'];

function volver(string $msg): void {
    $_SESSION['aviso'] = $msg;
    header('Location: index.php');
    exit;
}

function bitacora(mysqli $conn, string $accion, string $afectado, int $admin): void {
    $conn->execute_query(
        'INSERT INTO auditoria (accion, descripcion, fecha, usuario_afectado, usuario_fk, ip)
         VALUES (?, ?, NOW(), ?, ?, ?)',
        [$accion, "Desde el panel administrativo: $accion", $afectado, $admin, $_SERVER['REMOTE_ADDR']]
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        volver('Solicitud no válida.');
    }

    // ---------- BAJA Y REACTIVACIÓN (conserva el historial) ----------
    if (isset($_POST['baja']) || isset($_POST['reactivar'])) {
        $es_baja = isset($_POST['baja']);
        $id = (int) ($es_baja ? $_POST['baja'] : $_POST['reactivar']);

        if ($id === $id_admin) {
            volver('No puedes dar de baja tu propia cuenta.');
        }
        if (!$conn->execute_query('SELECT 1 FROM usuario WHERE usuario_pk = ?', [$id])->fetch_row()) {
            volver('El usuario no existe.');
        }

        $conn->begin_transaction();
        $conn->execute_query('UPDATE usuario SET activo = ? WHERE usuario_pk = ?', [$es_baja ? 0 : 1, $id]);
        if ($es_baja) {
            $conn->execute_query('UPDATE sesion SET fecha_fin = NOW() WHERE usuario_fk = ? AND fecha_fin IS NULL', [$id]);
        }
        bitacora($conn, $es_baja ? 'BAJA_USUARIO' : 'REACTIVAR_USUARIO', "ID $id", $id_admin);
        $conn->commit();
        volver($es_baja ? 'Usuario dado de baja.' : 'Usuario reactivado.');
    }

    // ---------- APROBAR O NEGAR PRÉSTAMOS ----------
    if (isset($_POST['aprobar']) || isset($_POST['negar'])) {
        $estado = isset($_POST['aprobar']) ? 'ACTIVO' : 'RECHAZADO';
        $id_prestamo = (int) ($_POST['aprobar'] ?? $_POST['negar']);
        $pk = $conn->query("SHOW KEYS FROM prestamo WHERE Key_name = 'PRIMARY'")->fetch_assoc()['Column_name'];

        try {
            $conn->begin_transaction();
            // Solo cambia si sigue PENDIENTE: evita decidir dos veces
            $conn->execute_query(
                "UPDATE prestamo SET estado = ? WHERE `$pk` = ? AND estado = 'PENDIENTE'",
                [$estado, $id_prestamo]
            );
            if ($conn->affected_rows !== 1) {
                $conn->rollback();
                volver('La solicitud no existe o ya fue atendida.');
            }
            $due = $conn->execute_query("SELECT usuario_fk, monto FROM prestamo WHERE `$pk` = ?", [$id_prestamo])->fetch_assoc();

            // Si se aprueba, abonar el dinero y registrar el movimiento
            if ($estado === 'ACTIVO') {
                $cta = $conn->execute_query(
                    'SELECT c.cuenta_pk FROM cuenta c
                     JOIN usuario u ON u.usuario_pk = c.usuario_fk
                     WHERE c.usuario_fk = ? AND u.activo = 1 FOR UPDATE',
                    [$due['usuario_fk']])->fetch_assoc();
                if (!$cta) {
                    $conn->rollback();
                    volver('El cliente no tiene una cuenta activa.');
                }
                $conn->execute_query('UPDATE cuenta SET saldo = saldo + ? WHERE cuenta_pk = ?',
                    [$due['monto'], $cta['cuenta_pk']]);
                $conn->execute_query(
                    "INSERT INTO transaccion (tipo_transaccion, monto, fecha, hora, descripcion, cuenta_fk)
                     VALUES ('PRESTAMO', ?, CURDATE(), CURTIME(), 'Crédito aprobado', ?)",
                    [$due['monto'], $cta['cuenta_pk']]);
            }

            bitacora($conn, "PRESTAMO_$estado", "ID {$due['usuario_fk']}", $id_admin);
            $conn->commit();
            volver($estado === 'ACTIVO' ? 'Préstamo aprobado.' : 'Préstamo negado.');
        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            error_log($e->getMessage());
            volver('No se pudo actualizar la solicitud.');
        }
    }

    // ---------- ALTA DE USUARIO Y CUENTA ----------
    if (isset($_POST['registrar'])) {
        $d = fn(string $k): string => trim((string) ($_POST[$k] ?? ''));
        $clave = (string) ($_POST['contrasena'] ?? '');
        $rol = (int) $d('rol');

        if ($d('nombre') === '' || $d('apellidos') === '') volver('Escribe nombre y apellidos.');
        if (!filter_var($d('correo'), FILTER_VALIDATE_EMAIL)) volver('El correo no es válido.');
        if ($d('telefono') !== '' && !preg_match('/^\d{10}$/', $d('telefono'))) volver('El teléfono debe tener 10 dígitos.');
        if (mb_strlen($clave) < 8 || strlen($clave) > 72) volver('La contraseña debe tener mínimo 8 caracteres y máximo 72 bytes.');
        foreach (['nombre' => 80, 'apellidos' => 100, 'correo' => 120, 'direccion' => 200] as $campo => $max) {
            if (mb_strlen($d($campo)) > $max) volver("El campo $campo admite máximo $max caracteres.");
        }

        // OWASP ASVS 5.0.0 - V6: rechazar contraseñas comunes
        $comunes = file('C:/MAMP/banjoco_config/contrasenas_comunes.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($comunes === false) volver('No se pudo validar la contraseña.');
        if (in_array(mb_strtolower($clave), $comunes, true)) volver('Esa contraseña es muy común, elige otra.');

        if (!in_array($rol, [1, 2], true)) volver('Rol no válido.');
        if (!preg_match('/^[A-Za-z0-9-]{4,20}$/', $d('num_cuenta'))) volver('Número de cuenta no válido.');
        if (!in_array($d('tipo_cuenta'), ['DEBITO', 'AHORRO'], true)) volver('Tipo de cuenta no válido.');
        if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/', $d('saldo'))) volver('Saldo inicial no válido.');

        try {
            $conn->begin_transaction();
            $conn->execute_query(
                'INSERT INTO usuario (nombre, apellidos, correo, telefono, direccion, contrasena, fecha_registro, rol_fk, debe_cambiar)
                 VALUES (?, ?, ?, ?, ?, ?, CURDATE(), ?, 1)',
                [$d('nombre'), $d('apellidos'), $d('correo'), $d('telefono'), $d('direccion'),
                 password_hash($clave, PASSWORD_DEFAULT), $rol]
            );
            $conn->execute_query(
                'INSERT INTO cuenta (num_cuenta, saldo, tipo_cuenta, fecha_creacion, usuario_fk)
                 VALUES (?, ?, ?, CURDATE(), ?)',
                [$d('num_cuenta'), $d('saldo'), $d('tipo_cuenta'), $conn->insert_id]
            );
            registrar_evento($conn, 'ALTA_USUARIO', "Cuenta {$d('num_cuenta')}, saldo inicial {$d('saldo')}, rol $rol", $id_admin, $d('correo'));
            $conn->commit();
            volver('Usuario y cuenta registrados.');
        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            error_log($e->getMessage());
            volver($e->getCode() === 1062 ? 'El correo o el número de cuenta ya existen.' : 'No se pudo registrar.');
        }
    }
}

$aviso = $_SESSION['aviso'] ?? '';
unset($_SESSION['aviso']);

$resultado = $conn->query(
    'SELECT u.usuario_pk, u.nombre, u.apellidos, u.correo, u.activo, r.nombre_rol,
            c.num_cuenta, c.saldo, c.tipo_cuenta
     FROM usuario u
     LEFT JOIN rol r ON u.rol_fk = r.rol_pk
     LEFT JOIN cuenta c ON c.usuario_fk = u.usuario_pk
     ORDER BY u.activo DESC, u.usuario_pk'
);

$pk_prestamo = $conn->query("SHOW KEYS FROM prestamo WHERE Key_name = 'PRIMARY'")->fetch_assoc()['Column_name'];
$pendientes = $conn->query(
    "SELECT p.`$pk_prestamo` AS id, p.monto, p.plazo, p.fecha_inicio, u.nombre, u.apellidos
     FROM prestamo p
     JOIN usuario u ON u.usuario_pk = p.usuario_fk
     WHERE p.estado = 'PENDIENTE'
     ORDER BY p.`$pk_prestamo`"
)->fetch_all(MYSQLI_ASSOC);

function e($texto): string {
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>BANJOCO - Perfil-Administrador</title>
    <link rel="stylesheet" href="estilos.css">
    <style>
        .caja { background:#fff; padding:20px; border-radius:6px; box-shadow:0 4px 12px rgba(0,0,0,0.1); }
        .campo label { font-size:12px; font-weight:bold; }
        .campo input, .campo select { width:100%; padding:8px; margin:5px 0 12px; box-sizing:border-box; background:#fff; }
        th, td { padding:10px; text-align:left; }
        .btn { color:#fff; border:0; padding:6px 10px; border-radius:4px; font-size:12px; font-weight:bold; text-decoration:none; display:inline-block; cursor:pointer; }
    </style>
</head>
<body>

    <nav class="navbar" style="background:#072146; color:#fff; padding:15px; display:flex; justify-content:space-between;">
        <div><span style="font-size:22px; font-weight:bold;">BANJOCO</span> <span style="font-size:12px; background:#48ae64; padding:3px 6px; border-radius:3px;">Módulo Administrativo</span></div>
        <div style="font-size:14px;">
            Admin: <strong><?= e($_SESSION['usuario_nombre']) ?></strong> | <a href="cambiar_contrasena.php" class="btn" style="background:#48ae64; margin:0 10px;">Cambiar contraseña</a> <a href="logout.php" style="color:#ff6b6b; font-weight:bold; text-decoration:none;">Salir</a>
        </div>
    </nav>

    <div style="display:grid; grid-template-columns:350px 1fr; max-width:1400px; margin:30px auto; gap:25px; padding:0 20px;">
        <div class="caja" style="height:fit-content;">
            <h3>Altas de Cuentahabientes</h3>
            <form action="index.php" method="POST" onsubmit="return validarFormulario()">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <div class="campo"><label>Nombre(s)</label><input type="text" id="nombre" name="nombre" maxlength="80" required></div>
                <div class="campo"><label>Apellidos</label><input type="text" id="apellidos" name="apellidos" maxlength="100" required></div>
                <div class="campo"><label>Correo</label><input type="email" id="correo" name="correo" maxlength="120" required></div>
                <div class="campo"><label>Teléfono</label><input type="text" id="telefono" name="telefono" maxlength="10"></div>
                <div class="campo"><label>Dirección</label><input type="text" id="direccion" name="direccion" maxlength="200"></div>
                <div class="campo"><label>Contraseña (mínimo 8 caracteres)</label>
                <input type="password" id="contrasena" name="contrasena" minlength="8" maxlength="72" autocomplete="new-password" required>
                </div>

                <button type="button" style="margin-bottom:12px; cursor:pointer;" onclick="contrasena.type = contrasena.type === 'password' ? 'text' : 'password'; this.textContent = contrasena.type === 'password' ? 'Ver' : 'Ocultar';">Ver</button>
                <div class="campo">
                    <label>Rol</label>
                    <select name="rol">
                        <option value="2">CLIENTE</option>
                        <option value="1">ADMINISTRADOR</option>
                    </select>
                </div>

                <hr style="border:0; border-top:1px dashed #ccc; margin:15px 0;">
                <h4>Datos de la Cuenta</h4>
                <div class="campo"><label>Número de Cuenta Único</label><input type="text" id="num_cuenta" name="num_cuenta" maxlength="20" required></div>
                <div class="campo">
                    <label>Tipo de Cuenta</label>
                    <select name="tipo_cuenta">
                        <option value="DEBITO">DÉBITO</option>
                        <option value="AHORRO">AHORRO</option>
                    </select>
                </div>
                <div class="campo"><label>Saldo Inicial ($)</label><input type="number" id="saldo" name="saldo" step="0.01" min="0" value="0.00" required></div>

                <button type="submit" name="registrar" class="btn" style="background:#48ae64; width:100%; padding:12px;">Registrar Todo</button>
            </form>
        </div>

        <!-- Columna derecha: usuarios y, debajo, solicitudes -->
        <div style="display:flex; flex-direction:column; gap:25px; align-self:start; min-width:0;">
        <div class="caja" style="overflow-x:auto;">
            <h3>Usuarios en el Sistema</h3>
            <table style="width:100%; border-collapse:collapse; font-size:14px;">
                <thead>
                    <tr style="background:#072146; color:#fff;">
                        <th>ID</th><th>Nombre / Correo</th><th>Rol</th><th>No. Cuenta</th>
                        <th>Tipo</th><th>Saldo</th><th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php while ($row = $resultado->fetch_assoc()): ?>
                    <tr style="border-bottom:1px solid #eee; <?= $row['activo'] ? '' : 'opacity:0.5;' ?>">
                        <td><?= (int) $row['usuario_pk'] ?></td>
                        <td><strong><?= e($row['nombre'] . ' ' . $row['apellidos']) ?></strong><br><span style="font-size:11px; color:#666;"><?= e($row['correo']) ?></span></td>
                        <td><?= e($row['nombre_rol']) ?></td>
                        <td><code><?= e($row['num_cuenta'] ?? 'Sin Cuenta') ?></code></td>
                        <td><?= e($row['tipo_cuenta'] ?? '-') ?></td>
                        <td style="font-weight:bold; color:#072146;">$<?= number_format((float) ($row['saldo'] ?? 0), 2) ?></td>
                        <td style="white-space:nowrap;">
                            <a href="reporte.php?id=<?= (int) $row['usuario_pk'] ?>" target="_blank" class="btn" style="background:#1973b8;">📄 Estado</a>
                            <?php if ((int) $row['usuario_pk'] !== $id_admin): ?>
                            <form method="POST" action="index.php" style="display:inline" onsubmit="return confirm('¿Confirmas este cambio?')">
                                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                                <?php if ($row['activo']): ?>
                                    <button type="submit" name="baja" value="<?= (int) $row['usuario_pk'] ?>" class="btn" style="background:#ff4d4d;">Dar de baja</button>
                                <?php else: ?>
                                    <button type="submit" name="reactivar" value="<?= (int) $row['usuario_pk'] ?>" class="btn" style="background:#48ae64;">Reactivar</button>
                                <?php endif; ?>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        </div>

    <div class="caja" style="overflow-x:auto;">
        <h3>Solicitudes de préstamo pendientes (<?= count($pendientes) ?>)</h3>
        <?php if (!$pendientes): ?>
            <p>No hay solicitudes pendientes.</p>
        <?php else: ?>
            <table style="width:100%; border-collapse:collapse; font-size:14px;">
                <tr style="background:#072146; color:#fff;">
                    <th>Cliente</th><th>Monto</th><th>Plazo</th><th>Fecha</th><th>Decisión</th>
                </tr>
                <?php foreach ($pendientes as $p): ?>
                <tr style="border-bottom:1px solid #eee;">
                    <td><?= e($p['nombre'] . ' ' . $p['apellidos']) ?></td>
                    <td>$<?= number_format((float) $p['monto'], 2) ?></td>
                    <td><?= (int) $p['plazo'] ?> meses</td>
                    <td><?= e($p['fecha_inicio']) ?></td>
                    <td>
                        <form method="POST" action="index.php" onsubmit="return confirm('¿Confirmas la decisión?')">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                            <button type="submit" name="aprobar" value="<?= (int) $p['id'] ?>" class="btn" style="background:#48ae64;">Aprobar</button>
                            <button type="submit" name="negar" value="<?= (int) $p['id'] ?>" class="btn" style="background:#ff4d4d;">Negar</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </div>
        </div>
    </div>

    <script src="app.js"></script>
    <script>
        <?php if ($aviso !== ''): ?>
        alert(<?= json_encode($aviso) ?>);
        <?php endif; ?>
        // Vuelve a consultar al servidor si se regresa con las flechas
        window.addEventListener('pageshow', function (ev) {
            if (ev.persisted) location.reload();
        });
        // Cierre automático a los 5 minutos
        setTimeout(function () { location.href = 'logout.php?m=inactividad'; }, 5 * 60 * 1000);
    </script>

<script>
function contador(id, texto) {
    const campo = document.getElementById(id);
    const aviso = document.createElement('small');
    aviso.style.cssText = 'display:block; margin:-8px 0 12px;';
    campo.after(aviso);
    const revisar = () => {
        const [mensaje, ok] = texto(campo);
        aviso.textContent = mensaje;
        aviso.style.color = ok ? 'green' : 'crimson';
        campo.setCustomValidity(ok || !campo.value ? '' : mensaje);
    };
    campo.addEventListener('input', revisar);
    revisar();
}
contador('telefono', c => {
    c.value = c.value.replace(/\D/g, '').slice(0, 10); // solo números
    return [c.value.length + '/10 dígitos', c.value.length === 10];
});
contador('contrasena', c => [
    [...c.value].length + ' caracteres (mínimo 8)',
    [...c.value].length >= 8
]);
</script>
</body>
</html>