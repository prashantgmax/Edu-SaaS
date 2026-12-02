<?php

/*
|--------------------------------------------------------------------------
| Local DB check helper (used by scripts/setup-local-db.ps1 and
| scripts/run-local-db-sql.ps1). Development only.
|--------------------------------------------------------------------------
|
| Reads the MySQL settings exactly as Laravel does (same .env parsing, so
| quoted values and special characters behave identically), then tries to
| connect to the app database and the test database (DB_DATABASE from
| phpunit.xml). Prints one JSON object.
|
| The password itself is printed ONLY with --print-password; the calling
| script captures it into a variable and never displays it.
|
| Usage: php scripts/lib/db-check.php [--print-password]
*/

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

/** @var array<string, mixed> $config */
$config = config('database.connections.mysql');
$password = (string) ($config['password'] ?? '');

$testDatabase = 'eams_testing';
$phpunit = @simplexml_load_file($root.'/phpunit.xml');
if ($phpunit !== false) {
    $nodes = $phpunit->xpath('//php/env[@name="DB_DATABASE"]');
    if (is_array($nodes) && isset($nodes[0]['value'])) {
        $testDatabase = (string) $nodes[0]['value'];
    }
}

$databases = [
    'app' => (string) $config['database'],
    'test' => $testDatabase,
];

$result = [
    'host' => (string) $config['host'],
    'port' => (string) $config['port'],
    'username' => (string) $config['username'],
    'app_database' => $databases['app'],
    'test_database' => $databases['test'],
    'password_set' => $password !== '',
    'password_sha256' => hash('sha256', $password),
    'connect' => [],
    'error_codes' => [],
];

foreach ($databases as $key => $database) {
    try {
        new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $config['host'], $config['port'], $database),
            (string) $config['username'],
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5],
        );
        $result['connect'][$key] = true;
    } catch (PDOException $e) {
        $result['connect'][$key] = false;
        // MySQL error number only (1045 access denied, 1049 unknown database, 2002 no server).
        // Connection errors carry it in the message as "[1045]"; the message itself is not output.
        $result['error_codes'][$key] = preg_match('/\[(\d{4})\]/', $e->getMessage(), $m) === 1 ? (int) $m[1] : 0;
    }
}

if (in_array('--print-password', $argv, true)) {
    $result['password'] = $password;
}

echo json_encode($result, JSON_UNESCAPED_SLASHES), PHP_EOL;
