<?php
// api/health.php
// Health check — no auth required, safe to expose publicly
// URL: https://yourdomain.com/api/health.php

header('Content-Type: application/json');

define('CRON_CONTEXT', true);
require_once __DIR__ . '/../includes/db.php';

$db_ok      = false;
$db_error   = null;
$member_count = 0;

try {
    $row = $pdo->query("SELECT COUNT(*) AS cnt FROM reminder_members")->fetch();
    $member_count = (int)($row['cnt'] ?? 0);
    $db_ok = true;
} catch (PDOException $e) {
    $db_error = $e->getMessage();
}

http_response_code($db_ok ? 200 : 503);

echo json_encode([
    'status'       => $db_ok ? 'ok' : 'error',
    'db'           => $db_ok ? 'connected' : 'failed',
    'db_error'     => $db_error,
    'member_count' => $member_count,
    'checked_at'   => date('Y-m-d H:i:s'),
    'timezone'     => date_default_timezone_get(),
]);
