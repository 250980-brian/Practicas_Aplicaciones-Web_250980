<?php
/** Configuración de conexión a MySQL para Practica05. */
$host = getenv('DB_HOST') ?: 'localhost';
$dbname = getenv('DB_NAME') ?: 'db_mecagest';
$username = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASS') ?: '';

try {
    $pdo = new PDO(
        "mysql:host={$host};dbname={$dbname};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    // No mostrar credenciales ni detalles internos de la conexión al visitante.
    error_log('Error de conexión SGTM: ' . $e->getMessage());
    http_response_code(500);
    exit('No fue posible conectar con la base de datos. Verifica la configuración en config.php.');
}
