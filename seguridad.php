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

// Bitácora común: quién, qué, sobre quién, cuándo y desde dónde
function registrar_evento(mysqli $conn, string $accion, string $descripcion, ?int $usuario, ?string $afectado = null): void {
    $conn->execute_query(
        'INSERT INTO auditoria (accion, descripcion, fecha, usuario_afectado, usuario_fk, ip)
         VALUES (?, ?, NOW(), ?, ?, ?)',
        [$accion, $descripcion, mb_substr($afectado ?? ($usuario ? "ID $usuario" : 'Desconocido'), 0, 120),
         $usuario, $_SERVER['REMOTE_ADDR']]
    );
}

// La sesión ya no es válida: la cierra, la registra y avisa en el login
function sesion_terminada(mysqli $conn): void {
    $destino = 'login.php';
    if (isset($_SESSION['token'])) {
        $conn->execute_query(
            'UPDATE sesion SET fecha_fin = NOW() WHERE token_hash = ? AND fecha_fin IS NULL',
            [hash('sha256', $_SESSION['token'])]
        );
        registrar_evento($conn, 'SESION_EXPIRADA', 'Sesión cerrada por inactividad o invalidada', (int) $_SESSION['usuario_id']);
        $_SESSION = [];
        session_destroy();
        $destino = 'login.php?m=expirada';
    }
    header('Location: ' . $destino);
    exit;
}

function exigir_rol(mysqli $conn, int $rol): void {
    if (rol_activo($conn) !== $rol) {
        sesion_terminada($conn);
    }
    $conn->execute_query(
        'UPDATE sesion SET ultima_actividad = NOW() WHERE token_hash = ?',
        [hash('sha256', $_SESSION['token'])]
    );
    // V6.4.1: la contraseña inicial no puede quedarse como definitiva
    if (basename($_SERVER['SCRIPT_NAME']) !== 'cambiar_contrasena.php') {
        $f = $conn->execute_query('SELECT debe_cambiar FROM usuario WHERE usuario_pk = ?', [$_SESSION['usuario_id']])->fetch_assoc();
        if (!empty($f['debe_cambiar'])) {
            header('Location: cambiar_contrasena.php');
            exit;
        }
    }
}