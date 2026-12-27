<?php
ini_set('display_errors', '0');
session_set_cookie_params([
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Strict',
]);

session_start();
header('Cache-Control: no-store');
require_once 'conexion.php';

function exigir_rol(mysqli $conn, int $rol): void {
    $datos = [hash('sha256', $_SESSION['token'] ?? ''), $_SESSION['usuario_id'] ?? 0];
    $activa = $conn->execute_query(
        'SELECT 1 FROM sesion WHERE token_hash = ? AND usuario_fk = ? AND fecha_fin IS NULL
         AND ultima_actividad > NOW() - INTERVAL 5 MINUTE', $datos)->num_rows === 1;
    if (!$activa || (int) $_SESSION['usuario_rol'] !== $rol) {
        header('Location: login.php');
        exit;
    }
    $conn->execute_query(
        'UPDATE sesion SET ultima_actividad = NOW() WHERE token_hash = ? AND usuario_fk = ?', $datos);
}