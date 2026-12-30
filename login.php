<?php
require 'seguridad.php';

$paneles = [1 => 'index.php', 2 => 'cliente_panel.php'];
$avisos = ['salida' => 'Cerraste sesión correctamente.',
           'expirada' => 'Tu sesión se cerró. Inicia sesión de nuevo.'];
$aviso = $avisos[(string) (is_string($_GET['m'] ?? null) ? $_GET['m'] : '')] ?? '';
$error_msg = '';
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

// Si ya hay sesión válida, regresa a su panel
$rol = rol_activo($conn);
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($paneles[$rol])) {
    header('Location: ' . $paneles[$rol]);
    exit;
}

if (isset($_POST['ingresar'])) {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        exit('Solicitud no válida. Recarga la página.');
    }
    $conn->begin_transaction(); // revisa los intentos de uno en uno

    $u = $conn->execute_query(
        'SELECT *, bloqueado_hasta > NOW() AS bloqueado FROM usuario WHERE correo = ? FOR UPDATE',
        [trim($_POST['correo'] ?? '')]
    )->fetch_assoc();

    // Siempre se verifica un hash. Más de 72 bytes se rechaza para no truncar (V6.2.8)
    $clave = (string) ($_POST['contrasena'] ?? '');
    $coincide = password_verify($clave, $u['contrasena'] ?? '$2y$10$LZ3OpdZ3taPcONKsvSF2nekRhVucB/yCibWTINRQlmUeXL6uMkQra');
    $correcta = $u && !$u['bloqueado'] && $coincide && strlen($clave) <= 72;

    $motivo = !$u ? 'Correo no registrado' : ($u['bloqueado'] ? 'Cuenta bloqueada temporalmente'
        : (!$correcta ? 'Contraseña incorrecta' : (!$u['activo'] ? 'Cuenta dada de baja' : 'Inicio de sesión correcto')));
    registrar_evento($conn, $correcta && $u['activo'] ? 'LOGIN_OK' : 'LOGIN_FALLIDO', $motivo,
        $u['usuario_pk'] ?? null, trim((string) ($_POST['correo'] ?? '')));

    if ($u && !$u['bloqueado'] && !$correcta) {
        $conn->execute_query(
            'UPDATE usuario SET
               bloqueado_hasta = IF(intentos_fallidos >= 4, NOW() + INTERVAL 15 MINUTE, NULL),
               intentos_fallidos = IF(intentos_fallidos >= 4, 0, intentos_fallidos + 1)
             WHERE usuario_pk = ?',
            [$u['usuario_pk']]
        );
        if ($u['intentos_fallidos'] >= 4) {
            registrar_evento($conn, 'CUENTA_BLOQUEADA', 'Cinco intentos fallidos: bloqueo de 15 minutos', $u['usuario_pk']);
        }
    }
    $conn->commit();

        if ($correcta && $u['activo'] && isset($paneles[$u['rol_fk']])) {
        $id = $u['usuario_pk'];
        session_regenerate_id(true);
        $token = bin2hex(random_bytes(32));

        $conn->execute_query('UPDATE usuario SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE usuario_pk = ?', [$id]);
        $conn->execute_query('UPDATE sesion SET fecha_fin = NOW() WHERE usuario_fk = ? AND fecha_fin IS NULL', [$id]);
        $conn->execute_query(
            'INSERT INTO sesion (fecha_inicio, ip, dispositivo, usuario_fk, token_hash, ultima_actividad)
             VALUES (NOW(), ?, ?, ?, ?, NOW())',
            [$_SERVER['REMOTE_ADDR'], substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 100), $id, hash('sha256', $token)]
        );

        $_SESSION['token'] = $token;
        $_SESSION['usuario_id'] = $id;
        $_SESSION['usuario_nombre'] = $u['nombre'] . ' ' . $u['apellidos'];
        $_SESSION['usuario_rol'] = $u['rol_fk'];
        header('Location: ' . $paneles[$u['rol_fk']]);
        exit;
    }
    $error_msg = 'No fue posible iniciar sesión. Revisa tus datos o espera 15 minutos.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>BANJOCO - Iniciar Sesión</title>
    <link rel="stylesheet" href="estilos.css">
    <style>
        body {
            margin: 0; padding: 0; font-family: 'Segoe UI', Arial, sans-serif;
            background: linear-gradient(135deg, #072146 0%, #0d3873 100%);
            height: 100vh; display: flex; justify-content: center; align-items: center;
        }
        .login-box {
            background: white; padding: 40px; border-radius: 8px;
            box-shadow: 0 12px 36px rgba(0,0,0,0.3); width: 100%; max-width: 400px;
        }
        .login-box h2 { text-align: center; color: #072146; margin-bottom: 30px; letter-spacing: 1px; }
        .grupo-input { margin-bottom: 20px; }
        .grupo-input label { display: block; margin-bottom: 8px; font-size: 13px; font-weight: bold; color: #444; }
        .grupo-input input { width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; }
        .btn-login { background: #48ae64; color: white; border: none; padding: 14px; width: 100%; font-size: 16px; font-weight: bold; border-radius: 4px; cursor: pointer; transition: background 0.3s; }
        .btn-login:hover { background: #3b9352; }
        .alert-error { background: #ffe3e3; color: #e53935; padding: 10px; border-radius: 4px; font-size: 13px; margin-bottom: 20px; text-align: center; border: 1px solid #fac8c8; }
    </style>
</head>
<body>

<div class="login-box">
    <h2>BANJOCO</h2>
    <?php if ($aviso): ?>
        <p style="text-align:center; font-size:13px; color:#072146;"><?php echo htmlspecialchars($aviso); ?></p>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="alert-error"><?php echo htmlspecialchars($error_msg); ?></div>
    <?php endif; ?>
    <form action="login.php" method="POST">
        <input type="hidden" name="csrf" value="<?php echo $_SESSION['csrf']; ?>">
        <div class="grupo-input">
            <label>Correo Electrónico</label>
            <input type="email" name="correo" placeholder="ejemplo@banco.com" required>
        </div>
        <div class="grupo-input">
            <label>Contraseña / NIP</label>
            <input type="password" name="contrasena" placeholder="••••" required>
        </div>
        <button type="submit" name="ingresar" class="btn-login">Ingresar al Sistema</button>
    </form>
</div>

</body>
</html>