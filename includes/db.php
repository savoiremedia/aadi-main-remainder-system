<?php
// reminder/includes/db.php

if (basename($_SERVER['SCRIPT_FILENAME']) == 'db.php') {
    exit('Direct access not permitted.');
}

// 1. Load .env file first (local dev fallback)
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (!str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $_ENV[trim($key)] = trim($val);
    }
}

// 2. System env vars (Render/Docker) always win — overwrite .env values
foreach (['DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASS',
          'GRAPH_TENANT_ID','GRAPH_CLIENT_ID','GRAPH_CLIENT_SECRET',
          'GRAPH_SENDER_EMAIL','GRAPH_SENDER_NAME',
          'APP_URL','APP_ENV','APP_PEPPER','CRON_SECRET','UNSUBSCRIBE_SALT',
          'GMAIL_USER','GMAIL_APP_PASSWORD','GMAIL_SENDER_NAME'] as $_ekey) {
    $v = getenv($_ekey);
    if ($v !== false && $v !== '') {
        $_ENV[$_ekey] = $v;
    }
}
unset($_ekey, $v);

$host = $_ENV['DB_HOST'] ?? '';
$port = $_ENV['DB_PORT'] ?? '5432';
$db   = $_ENV['DB_NAME'] ?? '';
$user = $_ENV['DB_USER'] ?? '';
$pass = $_ENV['DB_PASS'] ?? '';

$dsn = "pgsql:host=$host;port=$port;dbname=$db;options='--client_encoding=UTF8'";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
     $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
     die("Supabase Database connection failed: " . htmlspecialchars($e->getMessage()));
}
