<?php
if (!in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1'], true)) exit;
require 'conexion.php';

$nuevas = [
    1 => 'admin2326',  // admin@banjoco.com
    3 => 'Kevin2326',  // cuenta@banjoco.com
    7 => 'Rodrigo2326',  // cuentas@banjoco.com
    8 => 'Velaz2306',  // Juan@banjoco.com
    9 => 'Cristian2326',  // Cristian@banjoco
];

foreach ($nuevas as $id => $clave) {
    $conn->execute_query(
        'UPDATE usuario SET contrasena = ?, intentos_fallidos = 0, bloqueado_hasta = NULL
         WHERE usuario_pk = ?',
        [password_hash($clave, PASSWORD_DEFAULT), $id]);
}
echo 'Listo. Borra este archivo.';