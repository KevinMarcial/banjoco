<?php
require 'seguridad.php';

// 1. Marca la sesión como cerrada en la base
$conn->execute_query(
    'UPDATE sesion SET fecha_fin = NOW() WHERE token_hash = ?',
    [hash('sha256', $_SESSION['token'] ?? '')]
);

// 2. Borra los datos de sesión y la cookie
$_SESSION = [];
setcookie(session_name(), '', time() - 3600, '/');
session_destroy();

// 3. Regresa al login
header('Location: login.php');
exit;>