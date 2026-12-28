<?php
// OWASP ASVS 5.0.0 - V7 (sesiones): valida la sesión en la base y la inactividad
require 'seguridad.php';

// V8 (autorización): solo administrador (1) o cliente (2) con sesión activa
$rol = rol_activo($conn);
if ($rol !== 1 && $rol !== 2) {
    header('Location: login.php');
    exit;
}
exigir_rol($conn, $rol); // Actualiza la última actividad

// V8: el cliente solo ve sus datos; solo el administrador puede usar ?id=
$id_sesion = (int) $_SESSION['usuario_id'];
$id = ($rol === 1 && isset($_GET['id'])) ? (int) $_GET['id'] : $id_sesion;

// V1 (codificación): escapa todo dato antes de mostrarlo
function e($texto): string {
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

// V1: consulta preparada contra inyección SQL
$data = $conn->execute_query(
    'SELECT u.usuario_pk, u.nombre, u.apellidos, u.correo,
            c.cuenta_pk, c.num_cuenta, c.tipo_cuenta, c.saldo
     FROM usuario u
     LEFT JOIN cuenta c ON c.usuario_fk = u.usuario_pk
     WHERE u.usuario_pk = ?',
    [$id]
)->fetch_assoc();

if (!$data) {
    exit('Registro financiero no localizado en el core bancario.');
}

// V16 (registro de eventos): el administrador consulta datos de otro usuario
if ($rol === 1 && $id !== $id_sesion) {
    $conn->execute_query(
        'INSERT INTO auditoria (accion, descripcion, fecha, usuario_afectado, usuario_fk, ip)
         VALUES (?, ?, NOW(), ?, ?, ?)',
        ['CONSULTA_ESTADO', 'Consulta de estado de cuenta', "ID $id", $id_sesion, $_SERVER['REMOTE_ADDR']]
    );
}

// V1: consulta preparada
$movimientos = $conn->execute_query(
    'SELECT fecha, hora, tipo_transaccion, descripcion, monto
     FROM transaccion WHERE cuenta_fk = ?
     ORDER BY transaccion_pk DESC LIMIT 10',
    [(int) ($data['cuenta_pk'] ?? 0)]
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>BANJOCO - Estado de Cuenta Oficial</title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; color: #333; padding: 30px; background:#f4f6f9;}
        .factura-box { max-width: 850px; margin: auto; border: 1px solid #dcdcdc; padding: 40px; background: #fff; border-radius: 6px; box-shadow: 0 4px 16px rgba(0,0,0,0.05); }
        .encabezado { display: flex; justify-content: space-between; border-bottom: 3px solid #072146; padding-bottom: 15px; margin-bottom: 25px;}
        .logo-banco { font-size: 32px; font-weight: bold; color: #072146; letter-spacing: 1px; }
        .tabla-conceptos { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 13px; }
        .tabla-conceptos th { background-color: #072146; color: white; padding: 12px; text-align: left;}
        .tabla-conceptos td { padding: 12px; border-bottom: 1px solid #eef2f5; }
        .btn-imprimir { background: #48ae64; color: white; border: none; padding: 14px 28px; font-weight: bold; cursor: pointer; margin-bottom: 25px; border-radius: 4px; font-size: 15px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }

        @media print {
            .btn-imprimir { display: none; }
            body { padding: 0; background: #fff; }
            .factura-box { border: none; box-shadow: none; padding: 0; }
        }
    </style>
</head>
<body>

    <center><button class="btn-imprimir" onclick="window.print()">🖨️ Ejecutar Impresión / Descargar PDF Oficial</button></center>

    <div class="factura-box">
        <div class="encabezado">
            <div class="logo-banco">BANJOCO</div>
            <div style="text-align: right; font-size: 13px; color: #555;">
                <strong>ESTADO DE CUENTA INTEGRAL</strong><br>
                Generado: <?= date('d/m/Y H:i:s') ?><br>
                Auditoría Ref: BJC-00<?= (int) $data['usuario_pk'] ?>
            </div>
        </div>

        <div style="margin-bottom: 25px; font-size: 14px; background: #f8fafc; padding: 15px; border-radius: 4px; border-left: 4px solid #072146;">
            <h4 style="color:#072146; margin:0 0 8px 0; font-size: 15px;">INFORMACIÓN DEL TITULAR</h4>
            <strong>Cliente:</strong> <?= e($data['nombre'] . ' ' . $data['apellidos']) ?><br>
            <strong>Correo de Contacto:</strong> <?= e($data['correo']) ?>
        </div>

        <table class="tabla-conceptos">
            <thead>
                <tr>
                    <th>Número de Cuenta Core</th>
                    <th>Subtipo Producto</th>
                    <th style="text-align: right;">Saldo Neto Disponible</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><code><?= e($data['num_cuenta'] ?? 'SIN CUENTA ASIGNADA') ?></code></td>
                    <td><?= e($data['tipo_cuenta'] ?? 'N/A') ?></td>
                    <td style="text-align: right; font-weight: bold; font-size:16px; color: #072146;">$<?= number_format((float) ($data['saldo'] ?? 0), 2) ?> MXN</td>
                </tr>
            </tbody>
        </table>

        <h4 style="color:#072146; margin-top: 35px; margin-bottom: 10px; border-bottom: 1px solid #ccc; padding-bottom: 5px;">HISTORIAL DE MOVIMIENTOS RECIENTES</h4>
        <table class="tabla-conceptos">
            <thead>
                <tr>
                    <th>Fecha / Registro</th>
                    <th>Operación Bancaria</th>
                    <th>Descripción Conceptual</th>
                    <th style="text-align: right;">Monto Efectivo</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($movimientos->num_rows > 0): ?>
                    <?php while ($m = $movimientos->fetch_assoc()):
                        $tipo = $m['tipo_transaccion'];
                        $es_abono = strpos($tipo, 'DEPOSITO') !== false
                            || strpos($tipo, 'RECIBIDA') !== false
                            || strpos($tipo, 'PRESTAMO') !== false;
                    ?>
                    <tr>
                        <td><?= e($m['fecha'] . ' ' . $m['hora']) ?></td>
                        <td><span style="font-weight: bold; font-size: 11px; padding: 3px 6px; border-radius: 3px; background: #f0f4f8; color: #072146;"><?= e($tipo) ?></span></td>
                        <td><?= e($m['descripcion']) ?></td>
                        <td style="text-align: right; font-weight: bold; color: <?= $es_abono ? '#48ae64' : '#e53935' ?>">
                            <?= $es_abono ? '+' : '-' ?>$<?= number_format((float) $m['monto'], 2) ?>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="4" style="text-align:center; color:#888; padding: 20px;">No se registran operaciones en el período seleccionado.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <script>
        // Dispara la impresión nativa del sistema en cuanto el documento cargue por completo
        window.onload = function() {
            window.print();
        };
    </script>
</body>
</html>