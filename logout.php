<?php
require 'seguridad.php';
$origen = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_HOST);
if ($origen !== parse_url('http://' . $_SERVER['HTTP_HOST'], PHP_URL_HOST)) {
    exit('<meta charset="UTF-8"><form method="POST" action="logout.php"><button>Cerrar sesión</button></form>');
}

$conn->execute_query(
    'UPDATE sesion SET fecha_fin = NOW() WHERE token_hash = ?',
    [hash('sha256', $_SESSION['token'] ?? '')]
);

$_SESSION = [];
setcookie(session_name(), '', time() - 3600, '/');
session_destroy();

header('Location: login.php');
exit;