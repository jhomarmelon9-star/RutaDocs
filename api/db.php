<?php
// Shared helpers for every API file:  require __DIR__ . '/db.php';
//
// Database settings are loaded from ONE of these (first one found):
//   1. ../../config.php        -> created for you on the server (staging and production).
//                                 Never commit your own config.php there.
//   2. config.local.php        -> YOUR laptop. Copy config.local.example.php to config.local.php
//                                 and edit it. It is in .gitignore, so it never gets pushed.

declare(strict_types=1);

function load_config(): array {
    if (getenv('VERCEL')) {
        $url = parse_url(getenv('DATABASE_URL_UNPOOLED') ?: '');
        if (empty($url['host']) || empty($url['user']) || empty($url['path']) || empty($url['pass'])) {
            json_out(['error' => 'The hosted database is not configured.'], 503);
        }
        return [
            'db_host' => $url['host'], 'db_port' => $url['port'] ?? 5432,
            'db_name' => rawurldecode(ltrim($url['path'], '/')),
            'db_user' => rawurldecode($url['user']), 'db_pass' => rawurldecode($url['pass'])
        ];
    }
    $server = __DIR__ . '/../../config.php';
    if (is_file($server)) return require $server;
    $local = __DIR__ . '/config.local.php';
    if (is_file($local)) return require $local;
    json_out(['error' => 'No database config. Copy api/config.local.example.php to api/config.local.php'], 500);
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = load_config();
    $port = (int)($c['db_port'] ?? 3306);
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    if (getenv('VERCEL')) {
        // The PHP runtime's libpq needs the Neon endpoint explicitly for routing.
        $endpoint = explode('.', $c['db_host'])[0];
        $dsn = "pgsql:host={$c['db_host']};port=$port;dbname={$c['db_name']};sslmode=require;connect_timeout=8;options=endpoint=$endpoint";
    } else {
        $dsn = "mysql:host={$c['db_host']};port=$port;dbname={$c['db_name']};charset=utf8mb4";
        $options[PDO::MYSQL_ATTR_FOUND_ROWS] = true;
    }
    $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], $options);
    return $pdo;
}

function json_out($data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

function json_in(): array {
    $data = json_decode(file_get_contents('php://input') ?: '', true);
    return is_array($data) ? $data : [];
}

// Turn any uncaught error into a JSON 500. The details go to the PHP error log
// (on the server: your private log page), not to the browser.
set_exception_handler(function (Throwable $e) {
    error_log($e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    json_out(['error' => 'Server error'], 500);
});
