<?php
// reminder/includes/config.php

if (basename($_SERVER['SCRIPT_FILENAME']) == 'config.php') {
    exit('Direct access not permitted.');
}

// Secure session configuration
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);

    // Ensure session save path is writable (critical for Docker/Render)
    $sess_path = sys_get_temp_dir();
    if (is_writable($sess_path)) {
        ini_set('session.save_path', $sess_path);
    }

    $isSecure = false;
    if (isset($_SERVER['HTTPS']) && ($_SERVER['HTTPS'] === 'on' || $_SERVER['HTTPS'] == 1)) {
        $isSecure = true;
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') {
        $isSecure = true;
    }

    if ($isSecure) {
        ini_set('session.cookie_secure', 1);
    }

    session_start();
}

date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

// Initialize the reminder_settings table if it doesn't exist
try {
    $pdo->query("SELECT 1 FROM reminder_settings LIMIT 1");
} catch (PDOException $e) {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS reminder_settings (
            setting_key VARCHAR(50) PRIMARY KEY,
            setting_value TEXT NULL
        )");
    } catch (PDOException $ex) {
        // Table or query error handled gracefully
    }
}

// Seed default settings on first run
try {
    $defaults = [
        'mail_provider'   => 'graph',
        'batch_size'      => '50',
        'batch_delay'     => '2',
        'sender_name'     => $_ENV['GRAPH_SENDER_NAME'] ?? 'AADi Team',
        'sender_email'    => $_ENV['GRAPH_SENDER_EMAIL'] ?? '',
        'flag_30day'      => '1',
        'flag_15day'      => '1',
        'flag_7day'       => '1',
        'flag_1day'       => '1',
        'flag_expired'    => '1',
        'auto_remind_enabled' => '0',  // master switch — set to '1' to activate auto daily sends
        'tpl_single_subject' => 'Membership Renewal Reminder — {{days_remaining}} Days Left',
        'tpl_single_body'    => '',
    ];
    $seeds = [];
    foreach ($defaults as $k => $v) {
        $seeds[] = "('{$k}', " . $pdo->quote($v) . ")";
    }
    $pdo->exec("INSERT INTO reminder_settings (setting_key, setting_value) VALUES " . implode(',', $seeds) . " ON CONFLICT (setting_key) DO NOTHING");
} catch (PDOException $e) {}

// Load all settings
$app_settings = [];
try {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM reminder_settings");
    while ($row = $stmt->fetch()) {
        $app_settings[$row['setting_key']] = $row['setting_value'];
    }
} catch (PDOException $e) {
    // Table may not be loaded yet
}

define('APP_NAME', 'AADi Member Reminders');
define('APP_URL', rtrim($_ENV['APP_URL'] ?? 'http://localhost:8000', '/'));
define('APP_ENV', $_ENV['APP_ENV'] ?? 'local');
define('UNSUBSCRIBE_SALT', $_ENV['UNSUBSCRIBE_SALT'] ?? 'AADiReminderSecureSalt2026');