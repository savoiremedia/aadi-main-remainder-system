<?php
// api/cron.php
// Daily keep-alive — hits Supabase DB + sends one fixed email to prevent inactivity
// URL: https://yourdomain.com/api/cron.php?secret=YOUR_CRON_SECRET
// Schedule: once per day (e.g. 0 3 * * * = 9:00 AM IST)

header('Content-Type: application/json');

define('CRON_CONTEXT', true);
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../mail/send_mail.php';
require_once __DIR__ . '/../mail/email_template.php';

$app_settings = [];
try {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM reminder_settings");
    while ($row = $stmt->fetch()) {
        $app_settings[$row['setting_key']] = $row['setting_value'];
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'DB load failed: ' . $e->getMessage()]);
    exit;
}

define('APP_URL',          rtrim($_ENV['APP_URL'] ?? 'http://localhost:8000', '/'));
define('UNSUBSCRIBE_SALT', $_ENV['UNSUBSCRIBE_SALT'] ?? 'AADiReminderSecureSalt2026');

// ── Auth ──────────────────────────────────────────────────────────────────────
$expected = $_ENV['CRON_SECRET'] ?? '';
$provided = $_GET['secret'] ?? $_SERVER['HTTP_X_CRON_SECRET'] ?? '';

if (empty($expected) || !hash_equals($expected, $provided)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

// ── DB keep-alive query ───────────────────────────────────────────────────────
$member_count = 0;
try {
    $row = $pdo->query("SELECT COUNT(*) AS cnt FROM reminder_members")->fetch();
    $member_count = (int)($row['cnt'] ?? 0);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'DB query failed: ' . $e->getMessage()]);
    exit;
}

// ── Send one fixed keep-alive email ──────────────────────────────────────────
$to      = 'marketing.theaadi@gmail.com';
$date    = date('d M Y, h:i A');
$subject = 'AADi Reminder System — Daily Keep-Alive ' . date('d M Y');
$body    = "
<p>Hi,</p>
<p>This is an automated daily keep-alive email from the <strong>AADi Reminder System</strong>.</p>
<p><strong>Reason:</strong> Sent daily to keep the Supabase database active and prevent it from pausing due to inactivity.</p>
<p><strong>Sent at:</strong> {$date} (IST)</p>
<p><strong>Total members in DB:</strong> {$member_count}</p>
<p style=\"color:#94a3b8;font-size:12px;\">No action needed. This email is system-generated.</p>
";

$tpl  = get_template_settings();
$html = build_email_html($body, '#', $tpl);
$res  = send_mail($to, $subject, $html);

echo json_encode([
    'status'       => $res === true ? 'ok' : 'error',
    'run_at'       => $date,
    'db'           => 'connected',
    'member_count' => $member_count,
    'email_sent'   => $res === true,
    'email_error'  => $res === true ? null : $res,
]);
