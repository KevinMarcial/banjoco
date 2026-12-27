<?php
require 'seguridad.php';

$conn->execute_query(
    'UPDATE sesion SET fecha_fin = NOW() WHERE token_hash = ?',
    [hash('sha256', $_SESSION['token'] ?? '')]
);

$_SESSION = [];
setcookie(session_name(), '', time() - 3600, '/');
session_destroy();

header('Location: login.php');
exit;