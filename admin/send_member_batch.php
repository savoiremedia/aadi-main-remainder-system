<?php
// reminder/admin/send_member_batch.php
require_once __DIR__ . '/../includes/config.php';

// Force admin authentication
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    json_response('error', 'Unauthorized access.');
}

// Set high resource limits for batch execution
set_time_limit(300);
ini_set('memory_limit', '256M');

$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($action)) {
    json_response('error', 'Invalid request.');
}

// Verify CSRF
$token = $_POST['csrf_token'] ?? '';
if (!verify_csrf_token($token)) {
    json_response('error', 'CSRF validation failed.');
}

// ── SSE Progress Endpoint ──────────────────────────────────────────────────
if ($action === 'sse_progress') {
    $job_id = $_POST['job_id'] ?? '';
    if (empty($job_id)) {
        json_response('error', 'No job ID provided.');
    }

    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache');
    header('X-Accel-Buffering: no');

    $job_file = sys_get_temp_dir() . '/aadi_job_' . preg_replace('/[^a-zA-Z0-9]/', '', $job_id) . '.json';

    while (true) {
        $job = [];
        if (file_exists($job_file)) {
            $job = json_decode(file_get_contents($job_file), true) ?: [];
        }

        $payload = json_encode([
            'sent'      => $job['sent'] ?? 0,
            'total'     => $job['total'] ?? 0,
            'failed'    => $job['failed'] ?? [],
            'done'      => $job['done'] ?? false,
            'cancelled' => $job['cancelled'] ?? false,
            'error'     => $job['error'] ?? '',
        ]);

        echo "data: $payload\n\n";
        ob_flush();
        flush();

        if (!empty($job['done'])) {
            // Clean up job file after a short delay
            @unlink($job_file);
            break;
        }

        // Check if client disconnected
        if (connection_aborted()) {
            break;
        }

        usleep(500000); // 0.5s
    }
    exit;
}

// ── Cancel Job ─────────────────────────────────────────────────────────────
if ($action === 'cancel') {
    $job_id = $_POST['job_id'] ?? '';
    if (empty($job_id)) {
        json_response('error', 'No job ID provided.');
    }

    $job_file = sys_get_temp_dir() . '/aadi_job_' . preg_replace('/[^a-zA-Z0-9]/', '', $job_id) . '.json';
    if (file_exists($job_file)) {
        $job = json_decode(file_get_contents($job_file), true) ?: [];
        $job['cancelled'] = true;
        file_put_contents($job_file, json_encode($job));
    }

    json_response('success', 'Cancel requested.');
    exit;
}

try {
    switch ($action) {

        // 1. Initialize sending campaign by loading selected target members
        case 'start':
            $member_ids = $_POST['member_ids'] ?? [];
            if (empty($member_ids)) {
                json_response('error', 'No member targets selected.');
            }

            $placeholders = implode(',', array_fill(0, count($member_ids), '?'));
            $stmt = $pdo->prepare("SELECT id, member_name, membership_id, email_address, membership_valid_till, phone_no, membership_plan, eligible_for_lifetime FROM reminder_members WHERE id IN ($placeholders)");
            $stmt->execute(array_map('intval', $member_ids));
            $targets = $stmt->fetchAll();

            json_response('success', 'Targets loaded successfully.', [
                'targets' => $targets
            ]);
            break;

        // 2. Start a new send job with SSE progress tracking
        case 'start_job':
            $targets_raw = $_POST['targets'] ?? '';
            $targets = is_array($targets_raw) ? $targets_raw : json_decode($targets_raw, true);
            if (empty($targets) || !is_array($targets)) {
                json_response('error', 'No targets provided.');
            }

            $job_id = bin2hex(random_bytes(8));
            $job_file = sys_get_temp_dir() . '/aadi_job_' . $job_id . '.json';

            $job = [
                'sent'      => 0,
                'total'     => count($targets),
                'failed'    => [],
                'done'      => false,
                'cancelled' => false,
                'error'     => '',
            ];
            file_put_contents($job_file, json_encode($job));

            // Start the send process in background
            $cmd = sprintf(
                'php %s %s %s > /dev/null 2>&1 &',
                escapeshellarg(realpath(__DIR__ . '/../cli/send_job.php')),
                escapeshellarg($job_id),
                escapeshellarg(base64_encode(json_encode($targets)))
            );
            exec($cmd);

            json_response('success', 'Job started.', [
                'job_id' => $job_id,
                'total'  => count($targets),
            ]);
            break;

        // 3. Legacy: Dispatch reminders to a single batch of members (kept for backward compat)
        case 'send_batch':
            $batch = $_POST['batch'] ?? [];

            if (empty($batch)) {
                json_response('error', 'No batch targets provided.');
            }

            require_once __DIR__ . '/../mail/send_mail.php';
            require_once __DIR__ . '/../mail/email_template.php';

            $success_count = 0;
            $failed_count = 0;
            $success_ids = [];
            $errors = [];

            foreach ($batch as $item) {
                $id = (int)$item['id'];
                $name = $item['name'];
                $membership_id = $item['membership_id'];
                $email = $item['email'];
                $valid_till_raw = $item['valid_till'];

                // Secure unsubscribe token & link
                $unsub_token = generate_unsubscribe_token($email);
                $unsub_url = APP_URL . "/unsubscribe.php?email=" . urlencode($email) . "&token=" . $unsub_token;

                // Build email using correct template based on days remaining
                $phone_no   = $item['phone_no'] ?? '';
                $mail_data  = build_member_email($name, $membership_id, $valid_till_raw, $email, $phone_no, $unsub_url);

                // Send email
                $res = send_mail($email, $mail_data['subject'], $mail_data['html']);

                if ($res === true) {
                    $success_count++;
                    $success_ids[] = $id;
                } else {
                    $failed_count++;
                    $errors[] = $email . ": " . $res;
                    file_put_contents(__DIR__ . '/../mail_debug.log',
                        date('Y-m-d H:i:s') . " [Batch FAIL] To: $email | Error: $res\r\n", FILE_APPEND);
                }
            }

            json_response('success', 'Batch processed.', [
                'success_count' => $success_count,
                'failed_count' => $failed_count,
                'success_ids' => $success_ids,
                'errors' => $errors
            ]);
            break;

        // 4. Finalize campaign and update database timestamps
        case 'complete':
            $success_ids = $_POST['success_ids'] ?? [];
            if (!empty($success_ids)) {
                $placeholders = implode(',', array_fill(0, count($success_ids), '?'));
                $stmt = $pdo->prepare("UPDATE reminder_members SET last_reminder_send = NOW() WHERE id IN ($placeholders)");
                $stmt->execute(array_map('intval', $success_ids));
            }

            json_response('success', 'Last reminder timestamps updated successfully.');
            break;

        default:
            json_response('error', 'Action not mapped.');
    }

} catch (Exception $e) {
    json_response('error', 'Batch script execution error: ' . $e->getMessage());
}