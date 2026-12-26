<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$c = require 'C:/MAMP/banjoco_config/config.php';
try {
    $conn = new mysqli($c['host'], $c['usuario'], $c['clave'], $c['base'], $c['puerto']);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    error_log($e->getMessage());
    exit('No se pudo conectar. Intenta más tarde.');
}