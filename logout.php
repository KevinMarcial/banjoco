<?php
require 'seguridad.php';
$origen = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_HOST);
if ($origen !== parse_url('http://' . $_SERVER['HTTP_HOST'], PHP_URL_HOST)
    || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin') {
    exit('<meta charset="UTF-8"><form method="POST" action="logout.php"><button>Cerrar sesión</button></form>');
}

$inactivo = ($_GET['m'] ?? '') === 'inactividad';
$conn->execute_query(
    'UPDATE sesion SET fecha_fin = NOW() WHERE token_hash = ? AND fecha_fin IS NULL',
    [hash('sha256', $_SESSION['token'] ?? '')]
);
if ($conn->affected_rows === 1) {
    registrar_evento($conn, $inactivo ? 'SESION_EXPIRADA' : 'LOGOUT',
        $inactivo ? 'Cierre automático por inactividad' : 'El usuario cerró sesión', (int) $_SESSION['usuario_id']);
}

$_SESSION = [];
setcookie(session_name(), '', time() - 3600, '/');
session_destroy();

header('Clear-Site-Data: "cache", "storage"');
header('Location: login.php?m=' . ($inactivo ? 'expirada' : 'salida'));
exit;