<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');

session_set_cookie_params([
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'");
header('Referrer-Policy: same-origin');
header_remove('X-Powered-By');

require_once 'conexion.php';

// Devuelve el rol si la sesión y el usuario son válidos en la base; si no, null
function rol_activo(mysqli $conn): ?int {
    $fila = $conn->execute_query(
        'SELECT u.rol_fk
         FROM sesion s
         JOIN usuario u ON u.usuario_pk = s.usuario_fk
         WHERE s.token_hash = ? AND s.usuario_fk = ?
           AND s.fecha_fin IS NULL
           AND s.ultima_actividad > NOW() - INTERVAL 5 MINUTE
           AND u.activo = 1',
        [hash('sha256', $_SESSION['token'] ?? ''), $_SESSION['usuario_id'] ?? 0]
    )->fetch_assoc();

    return $fila ? (int) $fila['rol_fk'] : null;
}

function exigir_rol(mysqli $conn, int $rol): void {
    if (rol_activo($conn) !== $rol) {
        header('Location: login.php');

        exit;
    }
    $conn->execute_query(
        'UPDATE sesion SET ultima_actividad = NOW() WHERE token_hash = ?',
        [hash('sha256', $_SESSION['token'])]
    );
}