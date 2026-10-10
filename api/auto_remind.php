<?php
// api/auto_remind.php
// Automated daily reminder sender — triggered by cron-job.org
// Scans all members, sends interval-based reminder emails (30d/15d/7d/1d/expired)
//
// ── TO ACTIVATE ──────────────────────────────────────────────────────────────
// In Supabase SQL editor run:
//   UPDATE reminder_settings SET setting_value = '1' WHERE setting_key = 'auto_remind_enabled';
//
// ── TO DEACTIVATE ────────────────────────────────────────────────────────────
//   UPDATE reminder_settings SET setting_value = '0' WHERE setting_key = 'auto_remind_enabled';
//
// ── CRON-JOB.ORG SETUP ───────────────────────────────────────────────────────
// URL      : https://your-app.onrender.com/api/auto_remind.php?secret=YOUR_CRON_SECRET
// Schedule : 0 6 * * *  (12:00 PM IST = 06:30 UTC, use 0 6 * * * as closest)
// Method   : GET
// ─────────────────────────────────────────────────────────────────────────────

header('Content-Type: application/json');

define('CRON_CONTEXT', true);
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../mail/send_mail.php';
require_once __DIR__ . '/../mail/email_template.php';

// ── Load settings ─────────────────────────────────────────────────────────────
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
define('UNSUBSCRIBE_SALT', $_ENV['UNSUBSCRIBE_SALT'] ?? '');

// ── Auth ──────────────────────────────────────────────────────────────────────
$expected = $_ENV['CRON_SECRET'] ?? '';
$provided = $_GET['secret'] ?? $_SERVER['HTTP_X_CRON_SECRET'] ?? '';

if (empty($expected) || !hash_equals($expected, $provided)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

// ── Master kill switch — disabled by default ──────────────────────────────────
if (($app_settings['auto_remind_enabled'] ?? '0') !== '1') {
    echo json_encode([
        'status'  => 'skipped',
        'message' => 'Auto reminders are disabled. Set auto_remind_enabled=1 in reminder_settings to activate.',
        'run_at'  => date('d M Y, h:i A'),
    ]);
    exit;
}

// ── Interval flag checks ──────────────────────────────────────────────────────
$flags = [
    '30day'   => ($app_settings['flag_30day']   ?? '1') === '1',
    '15day'   => ($app_settings['flag_15day']   ?? '1') === '1',
    '7day'    => ($app_settings['flag_7day']    ?? '1') === '1',
    '1day'    => ($app_settings['flag_1day']    ?? '1') === '1',
    'expired' => ($app_settings['flag_expired'] ?? '1') === '1',
];

$interval_col = [
    '30day'   => 'reminder_30day_sent',
    '15day'   => 'reminder_15day_sent',
    '7day'    => 'reminder_7day_sent',
    '1day'    => 'reminder_1day_sent',
    'expired' => 'reminder_expired_sent',
];

// ── Fetch all eligible members ────────────────────────────────────────────────
try {
    $members = $pdo->query("
        SELECT id, member_name, membership_id, email_address, membership_valid_till,
               phone_no, membership_plan, eligible_for_lifetime,
               reminder_30day_sent, reminder_15day_sent, reminder_7day_sent,
               reminder_1day_sent, reminder_expired_sent, unsubscribed
        FROM reminder_members
        WHERE unsubscribed = FALSE
          AND membership_plan != 'Lifetime Membership'
          AND membership_valid_till IS NOT NULL
        ORDER BY membership_valid_till ASC
    ")->fetchAll();
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'DB fetch failed: ' . $e->getMessage()]);
    exit;
}

// ── Process each member ───────────────────────────────────────────────────────
$sent        = 0;
$skipped     = 0;
$failed      = 0;
$results     = [];

$BATCH_SIZE  = (int)($app_settings['batch_size']  ?? 50);
$BATCH_DELAY = (int)($app_settings['batch_delay'] ?? 2);
if ($BATCH_SIZE < 1)  $BATCH_SIZE  = 50;
if ($BATCH_DELAY < 0) $BATCH_DELAY = 2;

foreach ($members as $i => $member) {
    $id             = (int)$member['id'];
    $name           = $member['member_name'];
    $membership_id  = $member['membership_id'];
    $email          = $member['email_address'];
    $valid_till_raw = $member['membership_valid_till'];
    $phone_no       = $member['phone_no'] ?? '';
    $membership_plan = $member['membership_plan'] ?? 'Annual Membership';
    $eligible       = !empty($member['eligible_for_lifetime']) && $member['eligible_for_lifetime'] !== 'f';

    // Determine interval window
    $interval = resolve_interval_key($valid_till_raw);
    if ($interval === null) { $skipped++; continue; }

    // Check interval flag enabled
    if (!($flags[$interval] ?? false)) { $skipped++; continue; }

    $col = $interval_col[$interval];

    // Skip if already sent for this interval
    if (!empty($member[$col])) { $skipped++; continue; }

    // Build unsubscribe URL
    $unsub_token = generate_unsubscribe_token($email);
    $unsub_url   = APP_URL . '/unsubscribe.php?email=' . urlencode($email) . '&token=' . $unsub_token;

    $tpl_plan = $eligible ? 'Annual Membership / Lifetime Membership' : 'Annual Membership';

    // Build email
    $mail_data = $interval === 'expired'
        ? build_member_email_expired($name, $membership_id, $valid_till_raw, $email, $phone_no, $unsub_url, $tpl_plan)
        : build_member_email($name, $membership_id, $valid_till_raw, $email, $phone_no, $unsub_url, $tpl_plan);

    // Send
    $res = send_mail($email, $mail_data['subject'], $mail_data['html']);

    if ($res === true) {
        $sent++;
        $now = date('Y-m-d H:i:sP');
        try {
            $pdo->prepare("UPDATE reminder_members SET $col = ?, last_reminder_send = ? WHERE id = ?")
                ->execute([$now, $now, $id]);
            // Log to reminder_logs
            $pdo->prepare("INSERT INTO reminder_logs (member_id, interval, status, sent_at) VALUES (?,?,?,NOW())")
                ->execute([$id, $interval, 'sent']);
        } catch (PDOException $e) {}
        $results[] = ['id' => $id, 'email' => $email, 'interval' => $interval, 'status' => 'sent'];
    } else {
        $failed++;
        try {
            $pdo->prepare("INSERT INTO reminder_logs (member_id, interval, status, error_msg, sent_at) VALUES (?,?,?,?,NOW())")
                ->execute([$id, $interval, 'failed', $res]);
        } catch (PDOException $e) {}
        $results[] = ['id' => $id, 'email' => $email, 'interval' => $interval, 'status' => 'failed', 'error' => $res];
    }

    // Batch delay
    if (($i + 1) % $BATCH_SIZE === 0) {
        sleep($BATCH_DELAY);
    }
}

echo json_encode([
    'status'        => 'ok',
    'run_at'        => date('d M Y, h:i A'),
    'total_members' => count($members),
    'sent'          => $sent,
    'skipped'       => $skipped,
    'failed'        => $failed,
    'results'       => $results,
]);
