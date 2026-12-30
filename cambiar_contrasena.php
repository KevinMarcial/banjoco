<?php
// OWASP ASVS 5.0.0 - V6: el usuario puede cambiar su contraseña
require 'seguridad.php';

// V8: solo administrador (1) o cliente (2) con sesión activa
$rol = rol_activo($conn);
if ($rol !== 1 && $rol !== 2) {
    sesion_terminada($conn);
}
exigir_rol($conn, $rol);

$id = (int) $_SESSION['usuario_id'];
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$panel = $rol === 1 ? 'index.php' : 'cliente_panel.php';
$error = '';
$listo = false;

function e($texto): string {
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

function validar_nueva(string $actual, string $nueva, string $confirmar): string {
    if ($nueva !== $confirmar) return 'La confirmación no coincide.';
    if ($nueva === $actual) return 'La nueva contraseña debe ser diferente a la actual.';
    if (mb_strlen($nueva) < 8 || strlen($nueva) > 72) {
        return 'La contraseña debe tener mínimo 8 caracteres y máximo 72 bytes.';
    }
    $comunes = file('C:/MAMP/banjoco_config/contrasenas_comunes.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($comunes === false) return 'No se pudo validar la contraseña.';
    if (in_array(mb_strtolower($nueva), $comunes, true)) return 'Esa contraseña es muy común, elige otra.';
    return '';
}

function cerrar_sesiones(mysqli $conn, int $id): void {
    $conn->execute_query('UPDATE sesion SET fecha_fin = NOW() WHERE usuario_fk = ? AND fecha_fin IS NULL', [$id]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $error = 'Solicitud no válida.';
    } else {
        $actual    = (string) ($_POST['actual'] ?? '');
        $nueva     = (string) ($_POST['nueva'] ?? '');
        $confirmar = (string) ($_POST['confirmar'] ?? '');

        $u = $conn->execute_query('SELECT contrasena FROM usuario WHERE usuario_pk = ?', [$id])->fetch_assoc();

        if (!$u || !password_verify($actual, $u['contrasena'])) {
            // Mismo límite que el login: al quinto fallo se bloquea 15 minutos
            $conn->execute_query(
                'UPDATE usuario SET
                   bloqueado_hasta = IF(intentos_fallidos >= 4, NOW() + INTERVAL 15 MINUTE, bloqueado_hasta),
                   intentos_fallidos = IF(intentos_fallidos >= 4, 0, intentos_fallidos + 1)
                 WHERE usuario_pk = ?',
                [$id]
            );
            $bloqueado = $conn->execute_query(
                'SELECT bloqueado_hasta > NOW() AS b FROM usuario WHERE usuario_pk = ?', [$id]
            )->fetch_assoc()['b'];
            registrar_evento($conn, $bloqueado ? 'CUENTA_BLOQUEADA' : 'CAMBIO_CONTRASENA_FALLIDO',
                'Contraseña actual incorrecta', $id);
            if ($bloqueado) {
                cerrar_sesiones($conn, $id);
                header('Location: login.php');
                exit;
            }
            $error = 'La contraseña actual no es correcta.';
        } else {
            $error = validar_nueva($actual, $nueva, $confirmar);

            if ($error === '') {
                $conn->begin_transaction();
                $conn->execute_query(
                    'UPDATE usuario SET contrasena = ?, intentos_fallidos = 0, debe_cambiar = 0 WHERE usuario_pk = ?',
                    [password_hash($nueva, PASSWORD_DEFAULT), $id]
                );
                cerrar_sesiones($conn, $id);
                // V16: se registra el cambio, nunca la contraseña
                $conn->execute_query(
                    'INSERT INTO auditoria (accion, descripcion, fecha, usuario_afectado, usuario_fk, ip)
                     VALUES (?, ?, NOW(), ?, ?, ?)',
                    ['CAMBIO_CONTRASENA', 'El usuario cambió su contraseña', "ID $id", $id, $_SERVER['REMOTE_ADDR']]
                );
                $conn->commit();

                $_SESSION = [];
                setcookie(session_name(), '', time() - 3600, '/');
                session_destroy();
                $listo = true;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BANJOCO - Cambiar Contraseña</title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; background:#072146; min-height:100vh; margin:0; display:flex; justify-content:center; align-items:center; }
        .caja { background:#fff; padding:35px; border-radius:8px; width:100%; max-width:380px; }
        label { display:block; font-size:13px; font-weight:bold; margin-bottom:6px; }
        input[type=password] { width:100%; padding:11px; margin-bottom:16px; border:1px solid #ccc; border-radius:4px; box-sizing:border-box; }
        button { background:#48ae64; color:#fff; border:0; padding:13px; width:100%; font-weight:bold; border-radius:4px; cursor:pointer; }
        .error { background:#ffe3e3; color:#c62828; padding:10px; border-radius:4px; font-size:13px; }
    </style>
</head>
<body>
<div class="caja">
    <h2>Cambiar Contraseña</h2>

    <?php if ($listo): ?>
        <p>Tu contraseña se cambió. Inicia sesión con la nueva.</p>
        <a href="login.php">Ir a iniciar sesión</a>
    <?php else: ?>
        <?php if ($error !== ''): ?>
            <p class="error"><?= e($error) ?></p>
        <?php endif; ?>
        <form method="POST" action="cambiar_contrasena.php">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <label>Contraseña actual</label>
            <input type="password" name="actual" autocomplete="current-password" required>
            <label>Nueva contraseña (mínimo 8 caracteres)</label>
            <input type="password" name="nueva" minlength="8" maxlength="72" autocomplete="new-password" required>
            <label>Confirma la nueva contraseña</label>
            <input type="password" name="confirmar" minlength="8" maxlength="72" autocomplete="new-password" required>
            <button type="submit">Guardar contraseña</button>
        </form>
        <p><a href="<?= e($panel) ?>">Regresar a mi panel</a></p>
    <?php endif; ?>
</div>
</body>
</html>