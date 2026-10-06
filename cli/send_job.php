<?php
// reminder/cli/send_job.php
// Background worker for sending email campaigns with interval-based logic.
// Called by: admin/send_member_batch.php via exec()

if (php_sapi_name() !== 'cli') {
    exit('CLI only.');
}

$job_id  = $argv[1] ?? '';
$encoded = $argv[2] ?? '';

if (empty($job_id) || empty($encoded)) {
    exit('Missing arguments.');
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../mail/send_mail.php';
require_once __DIR__ . '/../mail/email_template.php';

$targets  = json_decode(base64_decode($encoded), true);
$job_file = sys_get_temp_dir() . '/aadi_job_' . preg_replace('/[^a-zA-Z0-9]/', '', $job_id) . '.json';

if (empty($targets)) {
    file_put_contents($job_file, json_encode(['done' => true, 'error' => 'No targets provided.', 'sent' => 0, 'total' => 0, 'failed' => [], 'cancelled' => false]));
    exit;
}

// Load batch settings
$BATCH_SIZE  = (int)($app_settings['batch_size']  ?? 50);
$BATCH_DELAY = (int)($app_settings['batch_delay'] ?? 2);
if ($BATCH_SIZE < 1)  $BATCH_SIZE = 50;
if ($BATCH_DELAY < 0) $BATCH_DELAY = 2;

$total       = count($targets);
$sent        = 0;
$failed      = [];
$success_ids = [];

// Interval column map
$interval_col = [
    '30day'   => 'reminder_30day_sent',
    '15day'   => 'reminder_15day_sent',
    '7day'    => 'reminder_7day_sent',
    '1day'    => 'reminder_1day_sent',
    'expired' => 'reminder_expired_sent',
];

// Initialize job state
$job = ['sent' => 0, 'total' => $total, 'failed' => [], 'done' => false, 'cancelled' => false, 'error' => ''];
file_put_contents($job_file, json_encode($job));

foreach ($targets as $i => $item) {
    // Check cancellation
    $current = json_decode(file_get_contents($job_file), true);
    if (!empty($current['cancelled'])) {
        $job['cancelled'] = true;
        $job['done'] = true;
        file_put_contents($job_file, json_encode($job));
        exit;
    }

    $id             = (int)($item['id'] ?? 0);
    $name           = $item['member_name'] ?? '';
    $membership_id   = $item['membership_id'] ?? '';
    $email           = $item['email_address'] ?? '';
    $valid_till_raw  = $item['membership_valid_till'] ?? '';
    $phone_no        = $item['phone_no'] ?? '';
    $membership_plan = $item['membership_plan'] ?? 'Annual Membership';
    $eligible        = !empty($item['eligible_for_lifetime']) && $item['eligible_for_lifetime'] !== 'f';

    // membership_plan variable in template: eligible = both options, not eligible = annual only
    $tpl_membership_plan = $eligible
        ? 'Annual Membership / Lifetime Membership'
        : 'Annual Membership';

    // Skip unsubscribed members
    try {
        $unsub = $pdo->prepare("SELECT unsubscribed FROM reminder_members WHERE id = ?");
        $unsub->execute([$id]);
        $urow = $unsub->fetch();
        if ($urow && !empty($urow['unsubscribed'])) {
            $total--;
            $job['total'] = $total;
            file_put_contents($job_file, json_encode($job));
            continue;
        }
    } catch (PDOException $e) {}

    // Skip Lifetime members entirely
    if (strtolower(trim($membership_plan)) === 'lifetime membership') {
        $total--;
        $job['total'] = $total;
        file_put_contents($job_file, json_encode($job));
        continue;
    }

    if (empty($email) || empty($valid_till_raw)) {
        $failed[] = ['email' => $email ?: 'unknown', 'error' => 'Missing email or validity date'];
        $job['failed'] = $failed;
        file_put_contents($job_file, json_encode($job));
        continue;
    }

    // Determine interval — null means > 30 days, outside all windows, skip entirely
    $interval = resolve_interval_key($valid_till_raw);
    if ($interval === null) {
        $total--;
        $job['total'] = $total;
        file_put_contents($job_file, json_encode($job));
        continue;
    }
    $col = $interval_col[$interval];

    // Check if this interval's reminder was already sent (fetch fresh from DB)
    try {
        $check = $pdo->prepare("SELECT $col, membership_valid_till FROM reminder_members WHERE id = ?");
        $check->execute([$id]);
        $row = $check->fetch();

        if ($row && !empty($row[$col])) {
            // Interval already sent — skip. Admin must uncheck the pill to re-send.
            $total--;
            $job['total'] = $total;
            file_put_contents($job_file, json_encode($job));
            continue;
        }

        // Also check if validity was updated — clear stale interval timestamps
        if ($row && $row['membership_valid_till'] !== $valid_till_raw) {
            // Validity changed — recalculate and clear no-longer-applicable timestamps
            $new_interval = resolve_interval_key($row['membership_valid_till']);
            $cols_to_clear = [];
            $all_intervals = ['30day', '15day', '7day', '1day', 'expired'];
            foreach ($all_intervals as $iv) {
                if ($iv !== $new_interval) {
                    $cols_to_clear[] = $interval_col[$iv] . ' = NULL';
                }
            }
            if (!empty($cols_to_clear)) {
                $pdo->exec("UPDATE reminder_members SET " . implode(', ', $cols_to_clear) . " WHERE id = $id");
            }
            $valid_till_raw = $row['membership_valid_till'];
            $interval = $new_interval;
            if ($interval === null) {
                $total--;
                $job['total'] = $total;
                file_put_contents($job_file, json_encode($job));
                continue;
            }
            $col = $interval_col[$interval];
        }
    } catch (PDOException $e) {
        $failed[] = ['email' => $email, 'error' => 'DB check failed: ' . $e->getMessage()];
        $job['failed'] = $failed;
        file_put_contents($job_file, json_encode($job));
        continue;
    }

    // Build unsubscribe link
    $unsub_token = generate_unsubscribe_token($email);
    $unsub_url   = APP_URL . "/unsubscribe.php?email=" . urlencode($email) . "&token=" . $unsub_token;

    // Build and send email
    $mail_data = $interval === 'expired'
        ? build_member_email_expired($name, $membership_id, $valid_till_raw, $email, $phone_no, $unsub_url, $tpl_membership_plan)
        : build_member_email($name, $membership_id, $valid_till_raw, $email, $phone_no, $unsub_url, $tpl_membership_plan);
    $res = send_mail($email, $mail_data['subject'], $mail_data['html']);

    if ($res === true) {
        $sent++;
        $success_ids[] = ['id' => $id, 'col' => $col];
    } else {
        $failed[] = ['email' => $email, 'error' => $res];
        file_put_contents(__DIR__ . '/../mail_debug.log',
            date('Y-m-d H:i:s') . " [Batch FAIL] To: $email | Interval: $interval | Error: $res\r\n", FILE_APPEND);
    }

    $job['sent']   = $sent;
    $job['failed'] = $failed;
    file_put_contents($job_file, json_encode($job));

    if (($i + 1) % $BATCH_SIZE === 0 && ($i + 1) < $total) {
        sleep($BATCH_DELAY);
    }
}

// Update DB timestamps for successful sends
if (!empty($success_ids)) {
    try {
        $now = date('Y-m-d H:i:sP');
        foreach ($success_ids as $s) {
            $pdo->prepare("UPDATE reminder_members SET {$s['col']} = ?, last_reminder_send = ? WHERE id = ?")
                ->execute([$now, $now, $s['id']]);
        }
    } catch (PDOException $e) {
        file_put_contents(__DIR__ . '/../mail_debug.log',
            date('Y-m-d H:i:s') . " [Job] Failed to update timestamps: " . $e->getMessage() . "\r\n", FILE_APPEND);
    }
}

$job['done'] = true;
file_put_contents($job_file, json_encode($job));
