<?php
declare(strict_types=1);

function get_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $envFile = __DIR__ . '/env.php';
    if (!file_exists($envFile)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Error de configuración: falta config/env.php.');
    }

    $cfg = require $envFile;
    $host = (string)($cfg['db_host'] ?? $cfg['DB_HOST'] ?? '');
    $port = (string)($cfg['db_port'] ?? $cfg['DB_PORT'] ?? '');
    $port = $port !== '' ? $port : '3306';
    $name = (string)($cfg['db_name'] ?? $cfg['DB_NAME'] ?? '');
    $user = (string)($cfg['db_user'] ?? $cfg['DB_USER'] ?? '');
    $pass = (string)($cfg['db_pass'] ?? $cfg['DB_PASS'] ?? '');

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);

    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 5,
        ]);
        try {
            $pdo->exec("SET time_zone = '-06:00'");
        } catch (Throwable $tzErr) {
            // Continuar si el servidor compartido restringe SET time_zone
        }
    } catch (PDOException $e) {
        error_log('DB connection error: ' . $e->getMessage());
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('No fue posible conectar con la base de datos. Revisa config/env.php.');
    }

    return $pdo;
}
