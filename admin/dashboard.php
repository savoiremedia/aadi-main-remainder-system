<?php
// reminder/admin/dashboard.php
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../mail/email_template.php';

$msg_success = '';
$msg_error = '';

// 1. Auto-create reminder_members table if it does not exist
try {
    $pdo->query("SELECT 1 FROM reminder_members LIMIT 1");
} catch (PDOException $e) {
    try {
        $sql = "CREATE TABLE IF NOT EXISTS reminder_members (
            id SERIAL PRIMARY KEY,
            member_name VARCHAR(255) NOT NULL,
            membership_id VARCHAR(100) NOT NULL UNIQUE,
            membership_valid_till DATE NOT NULL,
            email_address VARCHAR(255) NOT NULL,
            phone_no VARCHAR(20) NULL,
            last_reminder_send TIMESTAMP WITH TIME ZONE NULL,
            created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
        )";
        $pdo->exec($sql);
        $_SESSION['flash_success'] = "Database initialized: Members directory table created successfully.";
    } catch (PDOException $ex) {
        $_SESSION['flash_error'] = "Database initialization failed: " . $ex->getMessage();
    }
}

// 2. Helper Date Normalizer
function parse_csv_date($date_str) {
    $date_str = trim($date_str);
    if (empty($date_str)) return null;
    
    $date_str = str_replace(['"', "'"], '', $date_str);
    
    $formats = [
        'Y-m-d',
        'd-m-Y',
        'd/m/Y',
        'm/d/Y',
        'Y/m/d',
        'd.m.Y'
    ];
    
    foreach ($formats as $format) {
        $d = DateTime::createFromFormat($format, $date_str);
        if ($d && $d->format($format) === $date_str) {
            return $d->format('Y-m-d');
        }
    }
    
    $time = strtotime($date_str);
    if ($time !== false) {
        return date('Y-m-d', $time);
    }
    
    return null;
}

// 3. Action Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($token)) {
        $_SESSION['flash_error'] = 'CSRF validation failed.';
    } else {
        
        // Add Member Manually
        if (isset($_POST['action']) && $_POST['action'] === 'add_member') {
            $name         = trim($_POST['member_name'] ?? '');
            $membership_id = trim($_POST['membership_id'] ?? '');
            $valid_till   = trim($_POST['membership_valid_till'] ?? '');
            $email        = trim($_POST['email_address'] ?? '');
            $phone_no     = trim($_POST['phone_no'] ?? '');
            $eligible_for_lifetime = isset($_POST['eligible_for_lifetime']) ? 't' : 'f';
            $membership_plan = in_array($_POST['membership_plan'] ?? '', ['Annual Membership', 'Lifetime Membership'])
                ? $_POST['membership_plan'] : 'Annual Membership';

            if ($membership_plan === 'Lifetime Membership') {
                $valid_till = null;
            }

            if (empty($name) || empty($membership_id) || empty($email)) {
                $_SESSION['flash_error'] = 'Name, Membership ID and Email are required.';
            } elseif ($membership_plan !== 'Lifetime Membership' && empty($valid_till)) {
                $_SESSION['flash_error'] = 'Expiry date is required for Annual members.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $_SESSION['flash_error'] = 'Please enter a valid email address.';
            } else {
                try {
                    $check = $pdo->prepare("SELECT id FROM reminder_members WHERE membership_id = ?");
                    $check->execute([$membership_id]);
                    if ($check->fetch()) {
                        $_SESSION['flash_error'] = 'A member with this Membership ID already exists.';
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO reminder_members (member_name, membership_id, membership_valid_till, email_address, phone_no, membership_plan, eligible_for_lifetime) VALUES (?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$name, $membership_id, $valid_till, $email, empty($phone_no) ? null : $phone_no, $membership_plan, $eligible_for_lifetime]);
                        $_SESSION['flash_success'] = 'Member "' . htmlspecialchars($name) . '" added successfully!';
                    }
                } catch (PDOException $e) {
                    $_SESSION['flash_error'] = 'Database error: ' . $e->getMessage();
                }
            }
        }

        // Single Delete
        if (isset($_POST['action']) && $_POST['action'] === 'delete_member') {
            $id = (int)($_POST['id'] ?? 0);
            try {
                $stmt = $pdo->prepare("DELETE FROM reminder_members WHERE id = ?");
                $stmt->execute([$id]);
                $_SESSION['flash_success'] = 'Member record deleted successfully!';
            } catch (PDOException $e) {
                $_SESSION['flash_error'] = 'Database error deleting member: ' . $e->getMessage();
            }
        }
        
        // Edit Member Details
        if (isset($_POST['action']) && $_POST['action'] === 'edit_member') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['member_name'] ?? '');
            $membership_id = trim($_POST['membership_id'] ?? '');
            $email = trim($_POST['email_address'] ?? '');
            $phone_no = trim($_POST['phone_no'] ?? '');
            $eligible_for_lifetime = isset($_POST['eligible_for_lifetime']) ? 't' : 'f';
            $membership_plan = in_array($_POST['membership_plan'] ?? '', ['Annual Membership', 'Lifetime Membership'])
                ? $_POST['membership_plan'] : 'Annual Membership';
            $valid_till = $membership_plan === 'Lifetime Membership' ? null : trim($_POST['membership_valid_till'] ?? '');

            if (empty($name) || empty($membership_id) || empty($email)) {
                $_SESSION['flash_error'] = 'Name, Membership ID and Email are required.';
            } elseif ($membership_plan !== 'Lifetime Membership' && empty($valid_till)) {
                $_SESSION['flash_error'] = 'Expiry date is required for Annual members.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $_SESSION['flash_error'] = 'Please enter a valid email address.';
            } else {
                try {
                    $check = $pdo->prepare("SELECT id FROM reminder_members WHERE membership_id = ? AND id != ?");
                    $check->execute([$membership_id, $id]);
                    if ($check->fetch()) {
                        $_SESSION['flash_error'] = 'Membership ID already exists for another member.';
                    } else {
                        $cur = $pdo->prepare("SELECT membership_valid_till, membership_plan FROM reminder_members WHERE id = ?");
                        $cur->execute([$id]);
                        $cur_row = $cur->fetch();
                        $date_changed    = $cur_row && $cur_row['membership_valid_till'] !== $valid_till;
                        $became_lifetime = $membership_plan === 'Lifetime Membership'
                            && $cur_row && $cur_row['membership_plan'] !== 'Lifetime Membership';

                        if ($date_changed || $became_lifetime) {
                            $pdo->prepare("UPDATE reminder_members SET 
                                member_name = ?, membership_id = ?, membership_valid_till = ?,
                                email_address = ?, phone_no = ?, membership_plan = ?, eligible_for_lifetime = ?,
                                reminder_30day_sent = NULL, reminder_15day_sent = NULL,
                                reminder_7day_sent = NULL, reminder_1day_sent = NULL,
                                reminder_expired_sent = NULL, last_reminder_send = NULL
                                WHERE id = ?")
                                ->execute([$name, $membership_id, $valid_till, $email, empty($phone_no) ? null : $phone_no, $membership_plan, $eligible_for_lifetime, $id]);
                        } else {
                            $pdo->prepare("UPDATE reminder_members SET 
                                member_name = ?, membership_id = ?, membership_valid_till = ?,
                                email_address = ?, phone_no = ?, membership_plan = ?, eligible_for_lifetime = ?
                                WHERE id = ?")
                                ->execute([$name, $membership_id, $valid_till, $email, empty($phone_no) ? null : $phone_no, $membership_plan, $eligible_for_lifetime, $id]);
                        }
                        $_SESSION['flash_success'] = 'Member record updated successfully!';
                    }
                } catch (PDOException $e) {
                    $_SESSION['flash_error'] = 'Database error updating member: ' . $e->getMessage();

                }
            }
        }
        
        // CSV Import Handler
        if (isset($_POST['action']) && $_POST['action'] === 'import_csv') {
            if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
                $_SESSION['flash_error'] = 'Please select a valid CSV file to upload.';
            } else {
                $tmp_path = $_FILES['csv_file']['tmp_name'];
                $ext = pathinfo($_FILES['csv_file']['name'], PATHINFO_EXTENSION);
                $safe_path = is_uploaded_file($tmp_path) ? realpath($tmp_path) : false;

                if ($safe_path === false || strpos($safe_path, sys_get_temp_dir()) !== 0) {
                    $_SESSION['flash_error'] = 'Invalid upload path.';
                } elseif (strtolower($ext) !== 'csv') {
                    $_SESSION['flash_error'] = 'Only standard CSV files are accepted.';
                } else {
                    try {
                        $handle = fopen($safe_path, "r");
                        if ($handle !== FALSE) {
                            $headers = fgetcsv($handle, 2000, ",");
                            
                            $header_map = [];
                            foreach ($headers as $index => $header) {
                                $header = strtolower(trim($header));
                                $header = preg_replace('/[\x{FEFF}\x{200B}]/u', '', $header);
                                
                                if (strpos($header, 'member name') !== false || strpos($header, 'name') !== false) {
                                    $header_map['name'] = $index;
                                } elseif (strpos($header, 'membership id') !== false || strpos($header, 'member id') !== false || $header === 'id') {
                                    $header_map['membership_id'] = $index;
                                } elseif (strpos($header, 'valid') !== false || strpos($header, 'till') !== false || strpos($header, 'expiry') !== false) {
                                    $header_map['valid_till'] = $index;
                                } elseif (strpos($header, 'email') !== false) {
                                    $header_map['email'] = $index;
                                } elseif (strpos($header, 'phone') !== false || strpos($header, 'mobile') !== false || strpos($header, 'contact') !== false) {
                                    $header_map['phone_no'] = $index;
                                } elseif (strpos($header, 'last reminder') !== false || strpos($header, 'reminder send') !== false) {
                                    $header_map['last_reminder'] = $index;
                                } elseif (strpos($header, 'membership plan') !== false || strpos($header, 'plan') !== false) {
                                    $header_map['membership_plan'] = $index;
                                } elseif (strpos($header, 'eligible') !== false) {
                                    $header_map['eligible_for_lifetime'] = $index;
                                }
                            }
                            
                            $required_headers = ['name', 'membership_id', 'email'];
                            $missing_headers = [];
                            foreach ($required_headers as $req) {
                                if (!isset($header_map[$req])) {
                                    $missing_headers[] = $req;
                                }
                            }
                            
                            if (!empty($missing_headers)) {
                                $_SESSION['flash_error'] = 'CSV format incorrect. Missing columns: ' . implode(', ', $missing_headers) . '. Please ensure headers include: Member Name, Membership ID, Membership Valid Till, and Email Address.';
                                fclose($handle);
                            } else {
                                $imported = 0;
                                $updated = 0;
                                $skipped = 0;
                                
                                $upsert = $pdo->prepare("
                                    INSERT INTO reminder_members (member_name, membership_id, membership_valid_till, email_address, phone_no, last_reminder_send, membership_plan, eligible_for_lifetime)
                                    VALUES (:name, :membership_id, :valid_till, :email, :phone_no, :last_reminder, :membership_plan, :eligible_for_lifetime)
                                    ON CONFLICT (membership_id)
                                    DO UPDATE SET
                                        member_name = EXCLUDED.member_name,
                                        membership_valid_till = EXCLUDED.membership_valid_till,
                                        email_address = EXCLUDED.email_address,
                                        phone_no = EXCLUDED.phone_no,
                                        membership_plan = EXCLUDED.membership_plan,
                                        eligible_for_lifetime = EXCLUDED.eligible_for_lifetime,
                                        last_reminder_send = CASE WHEN EXCLUDED.membership_valid_till IS DISTINCT FROM reminder_members.membership_valid_till THEN NULL ELSE COALESCE(EXCLUDED.last_reminder_send, reminder_members.last_reminder_send) END,
                                        reminder_30day_sent   = CASE WHEN EXCLUDED.membership_valid_till IS DISTINCT FROM reminder_members.membership_valid_till THEN NULL ELSE reminder_members.reminder_30day_sent END,
                                        reminder_15day_sent   = CASE WHEN EXCLUDED.membership_valid_till IS DISTINCT FROM reminder_members.membership_valid_till THEN NULL ELSE reminder_members.reminder_15day_sent END,
                                        reminder_7day_sent    = CASE WHEN EXCLUDED.membership_valid_till IS DISTINCT FROM reminder_members.membership_valid_till THEN NULL ELSE reminder_members.reminder_7day_sent END,
                                        reminder_1day_sent    = CASE WHEN EXCLUDED.membership_valid_till IS DISTINCT FROM reminder_members.membership_valid_till THEN NULL ELSE reminder_members.reminder_1day_sent END,
                                        reminder_expired_sent = CASE WHEN EXCLUDED.membership_valid_till IS DISTINCT FROM reminder_members.membership_valid_till THEN NULL ELSE reminder_members.reminder_expired_sent END
                                ");
                                
                                while (($row = fgetcsv($handle, 2000, ",")) !== FALSE) {
                                    if (count($row) === 1 && empty($row[0])) {
                                        continue;
                                    }
                                    
                                    $name = trim($row[$header_map['name']] ?? '');
                                    $membership_id = trim($row[$header_map['membership_id']] ?? '');
                                    $valid_till_raw = trim($row[$header_map['valid_till']] ?? '');
                                    $email = trim($row[$header_map['email']] ?? '');
                                    
                                    $phone_no = isset($header_map['phone_no']) ? trim($row[$header_map['phone_no']]) : null;
                                    
                                    $csv_plan = isset($header_map['membership_plan']) ? trim($row[$header_map['membership_plan']]) : '';
                                    $csv_plan = in_array($csv_plan, ['Annual Membership', 'Lifetime Membership']) ? $csv_plan : 'Annual Membership';
                                    
                                    $last_reminder = null;
                                    if (isset($header_map['last_reminder'])) {
                                        $lr_raw = trim($row[$header_map['last_reminder']]);
                                        if (!empty($lr_raw) && strtolower($lr_raw) !== 'never') {
                                            $lr_time = strtotime($lr_raw);
                                            if ($lr_time !== false) {
                                                $last_reminder = date('Y-m-d H:i:s', $lr_time);
                                            }
                                        }
                                    }
                                    
                                    $valid_till = $csv_plan === 'Lifetime Membership' ? null : parse_csv_date($valid_till_raw);
                                    if (empty($name) || empty($membership_id) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                                        $skipped++;
                                        continue;
                                    }
                                    if ($csv_plan !== 'Lifetime Membership' && empty($valid_till)) {
                                        $skipped++;
                                        continue;
                                    }

                                    $csv_eligible = 'f';
                                    if (isset($header_map['eligible_for_lifetime'])) {
                                        $el_raw = strtolower(trim($row[$header_map['eligible_for_lifetime']] ?? ''));
                                        $csv_eligible = in_array($el_raw, ['yes', '1', 'true']) ? 't' : 'f';
                                    }

                                    $upsert->execute([
                                        ':name' => $name,
                                        ':membership_id' => $membership_id,
                                        ':valid_till' => $valid_till,
                                        ':email' => $email,
                                        ':phone_no' => $phone_no,
                                        ':last_reminder' => $last_reminder,
                                        ':membership_plan' => $csv_plan,
                                        ':eligible_for_lifetime' => $csv_eligible,
                                    ]);
                                    
                                    if ($upsert->rowCount() === 1) {
                                        $imported++;
                                    } else {
                                        $updated++;
                                    }
                                }
                                
                                fclose($handle);
                                $_SESSION['flash_success'] = "Import Completed! Imported: $imported new members | Updated: $updated existing members | Skipped: $skipped invalid rows.";
                            }
                        } else {
                            $_SESSION['flash_error'] = 'Failed to read uploaded file.';
                        }
                    } catch (Exception $e) {
                        $_SESSION['flash_error'] = 'Error processing CSV file: ' . $e->getMessage();
                    }
                }
            }
        }
        
        // Bulk actions
        if (isset($_POST['bulk_action']) && isset($_POST['member_ids'])) {
            $ids = array_map('intval', $_POST['member_ids']);
            $action = $_POST['bulk_action'];
            
            if (empty($ids)) {
                $_SESSION['flash_error'] = 'No members selected for bulk action.';
            } else {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                try {
                    if ($action === 'bulk_delete') {
                        $stmt = $pdo->prepare("DELETE FROM reminder_members WHERE id IN ($placeholders)");
                        $stmt->execute($ids);
                        $_SESSION['flash_success'] = count($ids) . ' member record(s) deleted successfully!';
                    } else {
                        $_SESSION['flash_error'] = 'Invalid bulk action.';
                    }
                } catch (PDOException $e) {
                    $_SESSION['flash_error'] = 'Bulk action failed: ' . $e->getMessage();
                }
            }
        }
        
        // Per-member interval sent toggle (AJAX)
        if (isset($_POST['action']) && $_POST['action'] === 'toggle_interval_sent') {
            $member_id = (int)($_POST['member_id'] ?? 0);
            $allowed   = ['reminder_30day_sent', 'reminder_15day_sent', 'reminder_7day_sent', 'reminder_1day_sent', 'reminder_expired_sent'];
            // Accept a map of interval => checked (1/0)
            $updates = json_decode($_POST['updates'] ?? '{}', true);
            if ($member_id > 0 && is_array($updates)) {
                $sets = [];
                $vals = [];
                foreach ($updates as $col => $checked) {
                    if (!in_array($col, $allowed)) continue;
                    $sets[] = "{$col} = ?";
                    $vals[] = $checked ? date('Y-m-d H:i:sP') : null;
                }
                if (!empty($sets)) {
                    try {
                        $vals[] = $member_id;
                        $pdo->prepare("UPDATE reminder_members SET " . implode(', ', $sets) . " WHERE id = ?")
                            ->execute($vals);
                        json_response('success', 'OK');
                    } catch (PDOException $e) {
                        json_response('error', $e->getMessage());
                    }
                } else {
                    json_response('error', 'No valid columns');
                }
            } else {
                json_response('error', 'Invalid request');
            }
            exit;
        }

        // Eligible for lifetime toggle (AJAX)
        if (isset($_POST['action']) && $_POST['action'] === 'toggle_eligible_lifetime') {
            $member_id = (int)($_POST['member_id'] ?? 0);
            $checked   = ($_POST['checked'] ?? '0') === '1';
            if ($member_id > 0) {
                try {
                    $pdo->prepare("UPDATE reminder_members SET eligible_for_lifetime = ? WHERE id = ?")
                        ->execute([$checked ? 'true' : 'false', $member_id]);
                    json_response('success', 'OK');
                } catch (PDOException $e) {
                    json_response('error', $e->getMessage());
                }
            } else {
                json_response('error', 'Invalid member');
            }
            exit;
        }
    }
}

// 4. Load Analytics Stats
$stats = ['total'=>0,'active'=>0,'expired'=>0,'expiring_30'=>0,'expiring_15'=>0,'expiring_7'=>0,'expiring_1'=>0,'never_sent'=>0,'sent_today'=>0,'lifetime'=>0,'unsubscribed'=>0,'eligible_lifetime'=>0,'annual'=>0];
try {
    $row = $pdo->query("
        SELECT
            COUNT(*) AS total,
            COUNT(*) FILTER (WHERE membership_plan != 'Lifetime Membership' AND membership_valid_till >= CURRENT_DATE) AS active,
            COUNT(*) FILTER (WHERE membership_plan != 'Lifetime Membership' AND membership_valid_till < CURRENT_DATE) AS expired,
            COUNT(*) FILTER (WHERE membership_plan != 'Lifetime Membership' AND membership_valid_till >= CURRENT_DATE AND membership_valid_till <= CURRENT_DATE + INTERVAL '30 days') AS expiring_30,
            COUNT(*) FILTER (WHERE membership_plan != 'Lifetime Membership' AND membership_valid_till >= CURRENT_DATE AND membership_valid_till <= CURRENT_DATE + INTERVAL '15 days') AS expiring_15,
            COUNT(*) FILTER (WHERE membership_plan != 'Lifetime Membership' AND membership_valid_till >= CURRENT_DATE AND membership_valid_till <= CURRENT_DATE + INTERVAL '7 days') AS expiring_7,
            COUNT(*) FILTER (WHERE membership_plan != 'Lifetime Membership' AND membership_valid_till >= CURRENT_DATE AND membership_valid_till <= CURRENT_DATE + INTERVAL '1 day') AS expiring_1,
            COUNT(*) FILTER (WHERE membership_plan != 'Lifetime Membership' AND last_reminder_send IS NULL AND membership_valid_till IS NOT NULL) AS never_sent,
            COUNT(*) FILTER (WHERE last_reminder_send >= CURRENT_DATE) AS sent_today,
            COUNT(*) FILTER (WHERE membership_plan = 'Lifetime Membership') AS lifetime,
            COUNT(*) FILTER (WHERE unsubscribed = TRUE) AS unsubscribed,
            COUNT(*) FILTER (WHERE eligible_for_lifetime = TRUE) AS eligible_lifetime,
            COUNT(*) FILTER (WHERE membership_plan = 'Annual Membership') AS annual
        FROM reminder_members
    ")->fetch();
    if ($row) $stats = $row;
} catch (PDOException $e) {}

// 5. Load monthly reminder send stats for chart
$monthly_stats = [];
try {
    $monthly = $pdo->query("
        SELECT 
            TO_CHAR(DATE_TRUNC('month', COALESCE(last_reminder_send, created_at)), 'Mon') AS month,
            TO_CHAR(DATE_TRUNC('month', COALESCE(last_reminder_send, created_at)), 'YYYY-MM') AS month_key,
            COUNT(*) FILTER (WHERE last_reminder_send IS NOT NULL) AS sent,
            COUNT(*) FILTER (WHERE last_reminder_send IS NULL) AS pending
        FROM reminder_members
        WHERE COALESCE(last_reminder_send, created_at) >= CURRENT_DATE - INTERVAL '6 months'
        GROUP BY month_key, month
        ORDER BY month_key ASC
        LIMIT 6
    ")->fetchAll();
    foreach ($monthly as $m) {
        $monthly_stats[] = $m;
    }
} catch (PDOException $e) {}

// 6. CSV Export (must run before any HTML output)
if (isset($_GET['action']) && $_GET['action'] === 'export_csv') {
    if (!isset($_SESSION['admin_logged_in']) || !$_SESSION['admin_logged_in']) {
        header('Location: ../index.php'); exit;
    }
    $rows = $pdo->query("
        SELECT member_name, membership_id, membership_valid_till, email_address,
               phone_no, membership_plan, eligible_for_lifetime
        FROM reminder_members
        ORDER BY member_name ASC
    ")->fetchAll();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="aadi_members_' . date('Y-m-d') . '.csv"');
    header('Cache-Control: no-store');

    $stream = 'php://output';
    $out = fopen($stream, 'w');
    fputs($out, "\xEF\xBB\xBF"); // UTF-8 BOM
    fputcsv($out, ['Member Name', 'Membership ID', 'Email Address', 'Membership Valid Till', 'Phone No.', 'Membership Plan', 'Eligible for Lifetime']);
    foreach ($rows as $r) {
        $expiry = $r['membership_valid_till']
            ? date('d/m/Y', strtotime($r['membership_valid_till']))
            : '';
        fputcsv($out, [
            $r['member_name'],
            $r['membership_id'],
            $r['email_address'],
            $expiry,
            $r['phone_no'] ?? '',
            $r['membership_plan'],
            ($r['eligible_for_lifetime'] && $r['eligible_for_lifetime'] !== 'f') ? 'Yes' : 'No',
        ]);
    }
    fclose($out);
    exit;
}

// 7. Load Layout Header
require_once __DIR__ . '/../includes/header.php';

// 8. Pagination, Search, Filters, Sort
$search      = isset($_GET['search']) ? trim($_GET['search']) : '';
$expiry_date = isset($_GET['expiry_date']) ? trim($_GET['expiry_date']) : '';
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : '';
$days_min    = isset($_GET['days_min']) ? (int)$_GET['days_min'] : 0;
$days_max    = isset($_GET['days_max']) ? (int)$_GET['days_max'] : 0;
$sort_col    = isset($_GET['sort']) ? trim($_GET['sort']) : 'membership_valid_till';
$sort_dir    = isset($_GET['dir']) && strtolower($_GET['dir']) === 'desc' ? 'DESC' : 'ASC';
$page        = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$limit       = isset($_GET['per_page']) ? min(100, max(5, (int)$_GET['per_page'])) : 15;
$offset      = ($page - 1) * $limit;

// Whitelist sort columns to prevent SQL injection
$allowed_sorts = ['member_name', 'membership_id', 'membership_valid_till', 'email_address', 'phone_no', 'last_reminder_send', 'created_at'];
if (!in_array($sort_col, $allowed_sorts)) {
    $sort_col = 'membership_valid_till';
}

try {
    $where_clauses = [];
    $params = [];
    
    if (!empty($search)) {
        $where_clauses[] = "(member_name ILIKE ? OR email_address ILIKE ? OR membership_id ILIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    
    if (!empty($expiry_date)) {
        $where_clauses[] = "membership_valid_till = ?";
        $params[] = $expiry_date;
    }
    
    // Status filter
    if ($status_filter === 'active') {
        $where_clauses[] = "membership_valid_till >= CURRENT_DATE";
    } elseif ($status_filter === 'expired') {
        $where_clauses[] = "membership_valid_till < CURRENT_DATE";
    } elseif ($status_filter === 'urgent') {
        $where_clauses[] = "membership_valid_till >= CURRENT_DATE AND membership_valid_till <= CURRENT_DATE + INTERVAL '7 days'";
    } elseif ($status_filter === 'warning') {
        $where_clauses[] = "membership_valid_till >= CURRENT_DATE + INTERVAL '8 days' AND membership_valid_till <= CURRENT_DATE + INTERVAL '15 days'";
    } elseif ($status_filter === 'never_sent') {
        $where_clauses[] = "last_reminder_send IS NULL";
    }
    
    // Days remaining range filter
    if ($days_min > 0) {
        $where_clauses[] = "membership_valid_till >= CURRENT_DATE + INTERVAL '1 day' * ?";
        $params[] = $days_min;
    }
    if ($days_max > 0) {
        $where_clauses[] = "membership_valid_till <= CURRENT_DATE + INTERVAL '1 day' * ?";
        $params[] = $days_max;
    }
    
    $where_sql = "";
    if (!empty($where_clauses)) {
        $where_sql = "WHERE " . implode(" AND ", $where_clauses);
    }
    
    // Count total records
    $count_sql = "SELECT COUNT(*) FROM reminder_members $where_sql";
    if (empty($params)) {
        $total_records = $pdo->query($count_sql)->fetchColumn();
    } else {
        $countStmt = $pdo->prepare($count_sql);
        $countStmt->execute($params);
        $total_records = $countStmt->fetchColumn();
    }
    
    // Fetch records with sort
    $select_sql = "SELECT * FROM reminder_members $where_sql ORDER BY $sort_col $sort_dir, id ASC LIMIT ? OFFSET ?";
    $stmt = $pdo->prepare($select_sql);
    
    $bind_index = 1;
    foreach ($params as $param) {
        $stmt->bindValue($bind_index, $param, PDO::PARAM_STR);
        $bind_index++;
    }
    $stmt->bindValue($bind_index, $limit, PDO::PARAM_INT);
    $stmt->bindValue($bind_index + 1, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $members = $stmt->fetchAll();
    
    $total_pages = max(1, ceil($total_records / $limit));
} catch (PDOException $e) {
    echo '<div class="alert alert-danger">Database error: ' . e($e->getMessage()) . '</div>';
    $total_records = 0;
    $members = [];
    $total_pages = 1;
}

// Build query string for pagination (preserving filters)
$query_params = [];
if (!empty($search)) $query_params['search'] = $search;
if (!empty($expiry_date)) $query_params['expiry_date'] = $expiry_date;
if (!empty($status_filter)) $query_params['status'] = $status_filter;
if ($days_min > 0) $query_params['days_min'] = $days_min;
if ($days_max > 0) $query_params['days_max'] = $days_max;
if ($sort_col !== 'membership_valid_till') $query_params['sort'] = $sort_col;
if ($sort_dir === 'DESC') $query_params['dir'] = 'desc';
if ($limit !== 15) $query_params['per_page'] = $limit;
$filter_query = http_build_query($query_params);

// Count active filters
$active_filter_count = 0;
if (!empty($search)) $active_filter_count++;
if (!empty($expiry_date)) $active_filter_count++;
if (!empty($status_filter)) $active_filter_count++;
if ($days_min > 0) $active_filter_count++;
if ($days_max > 0) $active_filter_count++;
?>

<!-- Page Header -->
<div class="dash-header d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h2 class="fw-bold text-dark m-0"><i class="fas fa-address-card text-teal me-2"></i>AADi Members Directory</h2>
        <p class="text-muted small mb-0 mt-1"><?php echo date('l, d F Y'); ?> &nbsp;·&nbsp; <?php echo number_format($stats['total']); ?> members registered</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#importModal">
            <i class="fas fa-file-import me-2"></i>Import CSV
        </button>
        <button type="button" class="btn btn-custom-primary" data-bs-toggle="modal" data-bs-target="#addMemberModal">
            <i class="fas fa-user-plus me-2"></i>Add Member
        </button>
    </div>
</div>

<?php if ($stats['expiring_7'] > 0 || $stats['expired'] > 0): ?>
<!-- Urgent Alert Banner -->
<div class="dash-alert-banner mb-4">
    <div class="d-flex align-items-center gap-3 flex-wrap">
        <div class="dash-alert-icon"><i class="fas fa-bell"></i></div>
        <div class="flex-grow-1">
            <div class="fw-bold" style="font-size:0.9rem;">
                <?php if ($stats['expiring_1'] > 0): ?>
                    🔴 <strong><?php echo $stats['expiring_1']; ?></strong> member<?php echo $stats['expiring_1'] > 1 ? 's' : ''; ?> expiring today or tomorrow
                    <?php if ($stats['expired'] > 0): ?> &nbsp;·&nbsp; <?php endif; ?>
                <?php endif; ?>
                <?php if ($stats['expired'] > 0): ?>
                    ⚠️ <strong><?php echo $stats['expired']; ?></strong> membership<?php echo $stats['expired'] > 1 ? 's' : ''; ?> already expired
                <?php endif; ?>
            </div>
            <div class="text-muted" style="font-size:0.8rem;">Select all and click Send Reminders to dispatch emails now.</div>
        </div>
        <a href="?status=urgent" class="btn btn-sm btn-danger"><i class="fas fa-paper-plane me-1"></i> View Urgent</a>
    </div>
</div>
<?php endif; ?>

<!-- KPI Stats Row 1: Primary Counts -->
<div class="row g-3 mb-3">
    <!-- Total Members -->
    <div class="col-6 col-md-4 col-xl-2">
        <div class="custom-table-card p-3 h-100 stat-card kpi-card kpi-total">
            <div class="kpi-accent"></div>
            <div class="d-flex align-items-start justify-content-between mb-2">
                <div class="stat-icon icon-blue"><i class="fas fa-users text-primary"></i></div>
                <span class="kpi-badge kpi-badge-blue">All</span>
            </div>
            <div class="fw-bold kpi-number"><?php echo number_format($stats['total']); ?></div>
            <div class="kpi-label">Total Members</div>
            <div class="kpi-sub"><?php echo number_format($stats['annual']); ?> annual · <?php echo number_format($stats['lifetime']); ?> lifetime</div>
        </div>
    </div>
    <!-- Active -->
    <div class="col-6 col-md-4 col-xl-2">
        <div class="custom-table-card p-3 h-100 stat-card kpi-card kpi-active">
            <div class="kpi-accent" style="background:#22c55e;"></div>
            <div class="d-flex align-items-start justify-content-between mb-2">
                <div class="stat-icon icon-green"><i class="fas fa-check-circle text-success"></i></div>
                <span class="kpi-badge" style="background:#dcfce7;color:#15803d;">Active</span>
            </div>
            <div class="fw-bold kpi-number"><?php echo number_format($stats['active']); ?></div>
            <div class="kpi-label">Active Annual</div>
            <div class="kpi-sub"><?php echo $stats['total'] > 0 ? round(($stats['active'] / $stats['total']) * 100) : 0; ?>% of total</div>
        </div>
    </div>
    <!-- Expired -->
    <div class="col-6 col-md-4 col-xl-2">
        <div class="custom-table-card p-3 h-100 stat-card kpi-card kpi-expired">
            <div class="kpi-accent" style="background:#ef4444;"></div>
            <div class="d-flex align-items-start justify-content-between mb-2">
                <div class="stat-icon icon-red"><i class="fas fa-times-circle text-danger"></i></div>
                <span class="kpi-badge" style="background:#fee2e2;color:#b91c1c;">Expired</span>
            </div>
            <div class="fw-bold kpi-number"><?php echo number_format($stats['expired']); ?></div>
            <div class="kpi-label">Expired</div>
            <div class="kpi-sub"><?php echo $stats['total'] > 0 ? round(($stats['expired'] / $stats['total']) * 100) : 0; ?>% of total</div>
        </div>
    </div>
    <!-- Lifetime -->
    <div class="col-6 col-md-4 col-xl-2">
        <div class="custom-table-card p-3 h-100 stat-card kpi-card">
            <div class="kpi-accent" style="background:#d4af37;"></div>
            <div class="d-flex align-items-start justify-content-between mb-2">
                <div class="stat-icon" style="background:#fef9c3;"><i class="fas fa-crown" style="color:#d4af37;"></i></div>
                <span class="kpi-badge" style="background:#fef9c3;color:#92400e;">Gold</span>
            </div>
            <div class="fw-bold kpi-number"><?php echo number_format($stats['lifetime']); ?></div>
            <div class="kpi-label">Lifetime Members</div>
            <div class="kpi-sub"><?php echo number_format($stats['eligible_lifetime']); ?> eligible for upgrade</div>
        </div>
    </div>
    <!-- Never Sent -->
    <div class="col-6 col-md-4 col-xl-2">
        <div class="custom-table-card p-3 h-100 stat-card kpi-card">
            <div class="kpi-accent" style="background:#f59e0b;"></div>
            <div class="d-flex align-items-start justify-content-between mb-2">
                <div class="stat-icon icon-amber"><i class="fas fa-envelope-open" style="color:#f59e0b;"></i></div>
                <span class="kpi-badge" style="background:#fef9c3;color:#92400e;">Pending</span>
            </div>
            <div class="fw-bold kpi-number"><?php echo number_format($stats['never_sent']); ?></div>
            <div class="kpi-label">Never Reminded</div>
            <div class="kpi-sub"><?php echo number_format($stats['sent_today']); ?> sent today</div>
        </div>
    </div>
    <!-- Unsubscribed -->
    <div class="col-6 col-md-4 col-xl-2">
        <div class="custom-table-card p-3 h-100 stat-card kpi-card">
            <div class="kpi-accent" style="background:#94a3b8;"></div>
            <div class="d-flex align-items-start justify-content-between mb-2">
                <div class="stat-icon" style="background:#f1f5f9;"><i class="fas fa-bell-slash text-secondary"></i></div>
                <span class="kpi-badge" style="background:#f1f5f9;color:#64748b;">Opted out</span>
            </div>
            <div class="fw-bold kpi-number"><?php echo number_format($stats['unsubscribed']); ?></div>
            <div class="kpi-label">Unsubscribed</div>
            <div class="kpi-sub">Excluded from sends</div>
        </div>
    </div>
</div>

<!-- KPI Stats Row 2: Expiry Windows -->
<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="custom-table-card p-3">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <span class="fw-semibold text-dark" style="font-size:0.85rem;"><i class="fas fa-hourglass-half text-teal me-2"></i>Expiry Windows — Annual Members Due for Reminder</span>
                <span class="text-muted" style="font-size:0.75rem;">Click to filter</span>
            </div>
            <div class="row g-2">
                <div class="col-6 col-md-3">
                    <a href="?status=active&days_max=30" class="expiry-window-card expiry-30 text-decoration-none d-block">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <span class="expiry-window-dot" style="background:#3b82f6;"></span>
                            <span class="fw-bold" style="font-size:1.4rem;color:#1e40af;"><?php echo number_format($stats['expiring_30']); ?></span>
                        </div>
                        <div class="fw-semibold" style="font-size:0.8rem;color:#1e40af;">Within 30 Days</div>
                        <div class="expiry-window-bar"><div style="width:<?php echo $stats['active'] > 0 ? min(100, round(($stats['expiring_30']/$stats['active'])*100)) : 0; ?>%;background:#3b82f6;"></div></div>
                    </a>
                </div>
                <div class="col-6 col-md-3">
                    <a href="?status=warning" class="expiry-window-card expiry-15 text-decoration-none d-block">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <span class="expiry-window-dot" style="background:#f59e0b;"></span>
                            <span class="fw-bold" style="font-size:1.4rem;color:#92400e;"><?php echo number_format($stats['expiring_15']); ?></span>
                        </div>
                        <div class="fw-semibold" style="font-size:0.8rem;color:#92400e;">Within 15 Days</div>
                        <div class="expiry-window-bar"><div style="width:<?php echo $stats['active'] > 0 ? min(100, round(($stats['expiring_15']/$stats['active'])*100)) : 0; ?>%;background:#f59e0b;"></div></div>
                    </a>
                </div>
                <div class="col-6 col-md-3">
                    <a href="?status=urgent" class="expiry-window-card expiry-7 text-decoration-none d-block">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <span class="expiry-window-dot" style="background:#ef4444;"></span>
                            <span class="fw-bold" style="font-size:1.4rem;color:#b91c1c;"><?php echo number_format($stats['expiring_7']); ?></span>
                        </div>
                        <div class="fw-semibold" style="font-size:0.8rem;color:#b91c1c;">Within 7 Days</div>
                        <div class="expiry-window-bar"><div style="width:<?php echo $stats['active'] > 0 ? min(100, round(($stats['expiring_7']/$stats['active'])*100)) : 0; ?>%;background:#ef4444;"></div></div>
                    </a>
                </div>
                <div class="col-6 col-md-3">
                    <a href="?status=expired" class="expiry-window-card expiry-exp text-decoration-none d-block">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <span class="expiry-window-dot" style="background:#6b7280;"></span>
                            <span class="fw-bold" style="font-size:1.4rem;color:#374151;"><?php echo number_format($stats['expired']); ?></span>
                        </div>
                        <div class="fw-semibold" style="font-size:0.8rem;color:#374151;">Already Expired</div>
                        <div class="expiry-window-bar"><div style="width:<?php echo $stats['total'] > 0 ? min(100, round(($stats['expired']/$stats['total'])*100)) : 0; ?>%;background:#6b7280;"></div></div>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Analytics Row: Chart + Breakdown -->
<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="custom-table-card p-4 h-100">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h5 class="fw-bold text-dark m-0"><i class="fas fa-chart-bar text-teal me-2"></i>Reminder Activity <span class="text-muted fw-normal" style="font-size:0.8rem;">(Last 6 Months)</span></h5>
                <span class="badge" style="background:#f0fdfa;color:#0f766e;font-size:0.72rem;font-weight:600;">Sent vs Pending</span>
            </div>
            <div class="chart-container" style="height:220px;">
                <canvas id="activityChart"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="row g-3 h-100">
            <!-- Doughnut -->
            <div class="col-12">
                <div class="custom-table-card p-4">
                    <h6 class="fw-bold text-dark mb-3"><i class="fas fa-chart-pie text-teal me-2"></i>Membership Breakdown</h6>
                    <div class="d-flex align-items-center gap-4">
                        <div style="width:110px;height:110px;flex-shrink:0;">
                            <canvas id="statusChart"></canvas>
                        </div>
                        <div class="flex-grow-1">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <div class="d-flex align-items-center gap-2">
                                    <span style="width:10px;height:10px;border-radius:50%;background:#22c55e;display:inline-block;"></span>
                                    <span style="font-size:0.8rem;color:#475569;">Active Annual</span>
                                </div>
                                <span class="fw-bold" style="font-size:0.9rem;"><?php echo number_format($stats['active']); ?></span>
                            </div>
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <div class="d-flex align-items-center gap-2">
                                    <span style="width:10px;height:10px;border-radius:50%;background:#ef4444;display:inline-block;"></span>
                                    <span style="font-size:0.8rem;color:#475569;">Expired</span>
                                </div>
                                <span class="fw-bold" style="font-size:0.9rem;"><?php echo number_format($stats['expired']); ?></span>
                            </div>
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <div class="d-flex align-items-center gap-2">
                                    <span style="width:10px;height:10px;border-radius:50%;background:#d4af37;display:inline-block;"></span>
                                    <span style="font-size:0.8rem;color:#475569;">Lifetime</span>
                                </div>
                                <span class="fw-bold" style="font-size:0.9rem;"><?php echo number_format($stats['lifetime']); ?></span>
                            </div>
                            <div class="d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center gap-2">
                                    <span style="width:10px;height:10px;border-radius:50%;background:#94a3b8;display:inline-block;"></span>
                                    <span style="font-size:0.8rem;color:#475569;">Unsubscribed</span>
                                </div>
                                <span class="fw-bold" style="font-size:0.9rem;"><?php echo number_format($stats['unsubscribed']); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Quick Insights -->
            <div class="col-12">
                <div class="custom-table-card p-3">
                    <h6 class="fw-bold text-dark mb-2" style="font-size:0.82rem;"><i class="fas fa-bolt text-warning me-1"></i> Quick Insights</h6>
                    <div class="d-flex flex-column gap-2">
                        <div class="d-flex align-items-center justify-content-between">
                            <span style="font-size:0.78rem;color:#64748b;"><i class="fas fa-paper-plane text-teal me-1"></i> Sent Today</span>
                            <span class="fw-bold" style="font-size:0.85rem;"><?php echo number_format($stats['sent_today']); ?></span>
                        </div>
                        <div class="d-flex align-items-center justify-content-between">
                            <span style="font-size:0.78rem;color:#64748b;"><i class="fas fa-envelope-open text-warning me-1"></i> Never Reminded</span>
                            <span class="fw-bold" style="font-size:0.85rem;color:#f59e0b;"><?php echo number_format($stats['never_sent']); ?></span>
                        </div>
                        <div class="d-flex align-items-center justify-content-between">
                            <span style="font-size:0.78rem;color:#64748b;"><i class="fas fa-star text-warning me-1"></i> Eligible for Lifetime</span>
                            <span class="fw-bold" style="font-size:0.85rem;color:#d4af37;"><?php echo number_format($stats['eligible_lifetime']); ?></span>
                        </div>
                        <div class="d-flex align-items-center justify-content-between">
                            <span style="font-size:0.78rem;color:#64748b;"><i class="fas fa-bell-slash text-secondary me-1"></i> Opted Out</span>
                            <span class="fw-bold" style="font-size:0.85rem;color:#94a3b8;"><?php echo number_format($stats['unsubscribed']); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Filters Section -->
<div class="custom-table-card p-4 mb-4">
    <form method="GET" class="row g-3 align-items-end" id="filterForm">
        <div class="col-md-3">
            <label class="form-label small fw-semibold text-secondary">Search</label>
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0" style="border-radius: 10px 0 0 10px; border-color: #e2e8f0;">
                    <i class="fas fa-search text-muted"></i>
                </span>
                <input type="text" name="search" class="form-control form-control-custom border-start-0" style="border-radius: 0 10px 10px 0; border-color: #e2e8f0;" placeholder="Name, email, ID..." value="<?php echo e($search); ?>">
            </div>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold text-secondary">Status</label>
            <select name="status" class="form-select form-control-custom">
                <option value="">All Statuses</option>
                <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                <option value="expired" <?php echo $status_filter === 'expired' ? 'selected' : ''; ?>>Expired</option>
                <option value="urgent" <?php echo $status_filter === 'urgent' ? 'selected' : ''; ?>>Urgent (&le;7 days)</option>
                <option value="warning" <?php echo $status_filter === 'warning' ? 'selected' : ''; ?>>Warning (8-15 days)</option>
                <option value="never_sent" <?php echo $status_filter === 'never_sent' ? 'selected' : ''; ?>>Never Sent</option>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold text-secondary">Expiry Date</label>
            <input type="date" name="expiry_date" class="form-control form-control-custom" style="border-color: #e2e8f0;" value="<?php echo e($expiry_date); ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold text-secondary">Days Remaining (Min)</label>
            <input type="number" name="days_min" class="form-control form-control-custom" style="border-color: #e2e8f0;" placeholder="0" min="0" value="<?php echo $days_min ?: ''; ?>">
        </div>
        <div class="col-md-1">
            <label class="form-label small fw-semibold text-secondary">Max</label>
            <input type="number" name="days_max" class="form-control form-control-custom" style="border-color: #e2e8f0;" placeholder="∞" min="0" value="<?php echo $days_max ?: ''; ?>">
        </div>
        <div class="col-md-2 d-flex gap-2">
            <div>
                <label class="form-label small fw-semibold text-secondary">&nbsp;</label>
                <button type="submit" class="btn btn-primary px-4 rounded-3 py-2 fw-semibold w-100">
                    <i class="fas fa-filter me-1"></i> Filter
                </button>
            </div>
            <?php if ($active_filter_count > 0): ?>
            <div>
                <label class="form-label small fw-semibold text-secondary">&nbsp;</label>
                <a href="dashboard.php" class="btn btn-outline-secondary px-3 rounded-3 py-2 fw-semibold w-100 d-flex align-items-center justify-content-center" style="font-size: 0.9rem;">
                    <i class="fas fa-times me-1"></i> Clear
                </a>
            </div>
            <?php endif; ?>
        </div>
    </form>
    
    <!-- Active Filter Badges -->
    <?php if ($active_filter_count > 0): ?>
    <div class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top">
        <span class="text-muted small fw-semibold me-1">Active Filters:</span>
        <?php if (!empty($search)): ?>
        <span class="filter-badge">
            <i class="fas fa-search"></i> "<?php echo e($search); ?>"
            <a href="?<?php 
                $q = $query_params; unset($q['search']); 
                echo http_build_query($q); 
            ?>" class="remove-filter"><i class="fas fa-times"></i></a>
        </span>
        <?php endif; ?>
        <?php if (!empty($status_filter)): ?>
        <span class="filter-badge">
            <i class="fas fa-tag"></i> <?php echo ucfirst(str_replace('_', ' ', $status_filter)); ?>
            <a href="?<?php 
                $q = $query_params; unset($q['status']); 
                echo http_build_query($q); 
            ?>" class="remove-filter"><i class="fas fa-times"></i></a>
        </span>
        <?php endif; ?>
        <?php if (!empty($expiry_date)): ?>
        <span class="filter-badge">
            <i class="fas fa-calendar"></i> <?php echo e($expiry_date); ?>
            <a href="?<?php 
                $q = $query_params; unset($q['expiry_date']); 
                echo http_build_query($q); 
            ?>" class="remove-filter"><i class="fas fa-times"></i></a>
        </span>
        <?php endif; ?>
        <?php if ($days_min > 0 || $days_max > 0): ?>
        <span class="filter-badge">
            <i class="fas fa-clock"></i> <?php echo $days_min ?: '0'; ?>-<?php echo $days_max ?: '∞'; ?> days
            <a href="?<?php 
                $q = $query_params; unset($q['days_min'], $q['days_max']); 
                echo http_build_query($q); 
            ?>" class="remove-filter"><i class="fas fa-times"></i></a>
        </span>
        <?php endif; ?>
        <span class="text-muted small ms-2"><?php echo number_format($total_records); ?> result(s)</span>
    </div>
    <?php endif; ?>
</div>

<!-- Main List Form -->
<form id="bulk-action-form" method="POST">
    <?php csrf_field(); ?>
    <input type="hidden" name="bulk_action" id="bulk_action_input" value="">
    
    <div class="custom-table-card p-4">
        
        <!-- Bulk Action Toolbar -->
        <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
            <span class="text-muted small fw-semibold me-2">Actions:</span>
            <button type="button" id="btnSendBulkReminders" class="btn btn-sm btn-custom-primary">
                <i class="fas fa-paper-plane me-1"></i> Send Reminders
            </button>
            <button type="button" class="btn btn-sm btn-outline-danger btn-bulk" data-action="bulk_delete">
                <i class="fas fa-trash-alt me-1"></i> Delete Selected
            </button>
            
            <div class="ms-auto d-flex gap-2 align-items-center">
                <!-- Per-page selector -->
                <div class="per-page-selector">
                    <span>Show</span>
                    <select name="per_page" onchange="this.form.submit()" form="filterForm">
                        <?php foreach ([5, 10, 15, 25, 50, 100] as $pp): ?>
                        <option value="<?php echo $pp; ?>" <?php echo $limit === $pp ? 'selected' : ''; ?>><?php echo $pp; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <!-- Export CSV -->
                <a href="?action=export_csv" class="btn-export">
                    <i class="fas fa-download"></i> Export CSV
                </a>

                <!-- Add Member -->
                <button type="button" class="btn btn-sm btn-custom-primary" data-bs-toggle="modal" data-bs-target="#addMemberModal">
                    <i class="fas fa-user-plus me-1"></i> Add Member
                </button>
            </div>
        </div>
        
        <div class="table-responsive-wrapper">
            <table class="table custom-table align-middle" id="membersTable">
                <thead>
                    <tr>
                        <th width="40" class="text-center">
                            <input type="checkbox" id="selectAllCheckbox" class="form-check-input">
                        </th>
                        <th class="sortable <?php echo $sort_col === 'member_name' ? 'active-sort' : ''; ?>" data-sort="member_name">
                            Member Name <i class="fas fa-sort"></i>
                        </th>
                        <th class="sortable <?php echo $sort_col === 'membership_id' ? 'active-sort' : ''; ?>" data-sort="membership_id">
                            Membership ID <i class="fas fa-sort"></i>
                        </th>
                        <th class="sortable <?php echo $sort_col === 'membership_valid_till' ? 'active-sort' : ''; ?>" data-sort="membership_valid_till">
                            Expiry Date <i class="fas fa-sort"></i>
                        </th>
                        <th class="sortable <?php echo $sort_col === 'email_address' ? 'active-sort' : ''; ?>" data-sort="email_address">
                            Email <i class="fas fa-sort"></i>
                        </th>
                        <th>Phone No.</th>
                        <th>Plan</th>
                        <th class="text-center">Lifetime<br>Eligible</th>
                        <th>Status</th>
                        <th class="sortable <?php echo $sort_col === 'last_reminder_send' ? 'active-sort' : ''; ?>" data-sort="last_reminder_send">
                            Last Reminder <i class="fas fa-sort"></i>
                        </th>
                        <th style="min-width:220px;">Intervals Sent</th>
                        <th width="150" class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($members)): ?>
                        <tr>
                            <td colspan="12">
                                <div class="empty-state">
                                    <i class="fas fa-address-card"></i>
                                    <h5>No Members Found</h5>
                                    <p><?php echo $active_filter_count > 0 ? 'No members match your current filter criteria. Try adjusting your filters.' : 'Your member directory is empty. Import a CSV file or add a member manually to get started.'; ?></p>
                                    <?php if ($active_filter_count > 0): ?>
                                    <a href="dashboard.php" class="btn btn-outline-secondary btn-sm mt-2">
                                        <i class="fas fa-times me-1"></i> Clear All Filters
                                    </a>
                                    <?php else: ?>
                                    <div class="d-flex gap-2 justify-content-center mt-2">
                                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#importModal">
                                            <i class="fas fa-file-import me-1"></i> Import CSV
                                        </button>
                                        <button type="button" class="btn btn-custom-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addMemberModal">
                                            <i class="fas fa-user-plus me-1"></i> Add Member
                                        </button>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($members as $member):
                            $now_ts      = time();
                            $is_lifetime = ($member['membership_plan'] ?? '') === 'Lifetime Membership';
                            $expiry_ts   = (!$is_lifetime && !empty($member['membership_valid_till'])) ? strtotime($member['membership_valid_till']) : null;
                            $days_left   = $expiry_ts ? (int) ceil(($expiry_ts - $now_ts) / 86400) : 0;
                            $is_expired  = $expiry_ts && $expiry_ts < $now_ts;

                            if ($is_lifetime) {
                                $status_text  = 'Lifetime';
                                $status_class = 'badge-lifetime';
                                $row_class    = '';
                                $days_badge   = '';
                            } elseif ($is_expired) {
                                $status_text  = 'Expired';
                                $status_class = 'badge-expired';
                                $row_class    = 'row-expired';
                                $days_badge   = '';
                            } elseif ($days_left <= 7) {
                                $status_text  = 'Active';
                                $status_class = 'badge-urgent';
                                $row_class    = 'row-urgent';
                                $days_badge   = '<span class="expiry-pill pill-red ms-2">' . $days_left . 'd left</span>';
                            } elseif ($days_left <= 15) {
                                $status_text  = 'Active';
                                $status_class = 'badge-warning';
                                $row_class    = 'row-warning';
                                $days_badge   = '<span class="expiry-pill pill-amber ms-2">' . $days_left . 'd left</span>';
                            } elseif ($days_left <= 30) {
                                $status_text  = 'Active';
                                $status_class = 'badge-active';
                                $row_class    = '';
                                $days_badge   = '<span class="expiry-pill pill-blue ms-2">' . $days_left . 'd left</span>';
                            } else {
                                $status_text  = 'Active';
                                $status_class = 'badge-active';
                                $row_class    = '';
                                $days_badge   = '';
                            }
                        ?>
                            <tr class="<?php echo $row_class; ?>">
                                <td class="text-center">
                                    <input type="checkbox" name="member_ids[]" value="<?php echo $member['id']; ?>" class="form-check-input member-checkbox">
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?php echo e($member['member_name']); ?></div>
                                </td>
                                <td><code class="fw-bold text-teal"><?php echo e($member['membership_id']); ?></code></td>
                                <td class="fw-semibold">
                                    <?php echo $expiry_ts ? date('d M, Y', $expiry_ts) : '<span class="text-muted">—</span>'; ?>
                                    <?php echo $days_badge; ?>
                                </td>
                                <td><a href="mailto:<?php echo e($member['email_address']); ?>" class="text-secondary"><?php echo e($member['email_address']); ?></a></td>
                                <td class="text-muted small"><?php echo !empty($member['phone_no']) ? e($member['phone_no']) : '<span class="text-black-50">—</span>'; ?></td>
                                <td>
                                    <?php if ($is_lifetime): ?>
                                        <span class="badge px-2 py-1 rounded-pill" style="background:#d4af37;color:#fff;font-size:0.7rem;">Lifetime</span>
                                    <?php else: ?>
                                        <span class="badge px-2 py-1 rounded-pill bg-primary" style="font-size:0.7rem;">Annual</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <input type="checkbox" class="form-check-input"
                                        <?php echo !empty($member['eligible_for_lifetime']) && $member['eligible_for_lifetime'] !== 'f' ? 'checked' : ''; ?>
                                        disabled
                                        title="Edit member to change eligibility">
                                </td>
                                <td>
                                    <span class="badge px-3 py-2 rounded-pill <?php echo $status_class; ?>">
                                        <?php echo $status_text; ?>
                                    </span>
                                </td>
                                <td class="text-muted small">
                                    <?php echo $member['last_reminder_send'] ? date('M d, Y H:i', strtotime($member['last_reminder_send'])) : '<span class="text-black-50 fst-italic">Never</span>'; ?>
                                </td>
                                <td>
                                    <?php
                                    // interval order: index 0 = least urgent, 4 = most urgent
                                    $interval_order = ['30day','15day','7day','1day','expired'];
                                    $intervals = [
                                        'reminder_30day_sent'   => ['30d', '#3b82f6', '30day'],
                                        'reminder_15day_sent'   => ['15d', '#f59e0b', '15day'],
                                        'reminder_7day_sent'    => ['7d',  '#ef4444', '7day'],
                                        'reminder_1day_sent'    => ['1d',  '#dc2626', '1day'],
                                        'reminder_expired_sent' => ['Exp', '#6b7280', 'expired'],
                                    ];

                                    // current window for this member (null = >30 days, no window)
                                    $cur_window = resolve_interval_key($member['membership_valid_till'] ?? '');
                                    $cur_idx    = $cur_window !== null ? array_search($cur_window, $interval_order) : -1;

                                    // find the last sent pill index (highest urgency sent)
                                    $last_sent_idx = -1;
                                    foreach ($interval_order as $i => $ikey) {
                                        $col_key = array_search($ikey, array_column($intervals, 2, null));
                                        // map ikey to col name
                                        $col_map = [
                                            '30day'   => 'reminder_30day_sent',
                                            '15day'   => 'reminder_15day_sent',
                                            '7day'    => 'reminder_7day_sent',
                                            '1day'    => 'reminder_1day_sent',
                                            'expired' => 'reminder_expired_sent',
                                        ];
                                        if (!empty($member[$col_map[$ikey]])) $last_sent_idx = $i;
                                    }

                                    foreach ($intervals as $col => [$lbl, $clr, $ikey]):
                                        $pill_idx  = array_search($ikey, $interval_order);
                                        $is_sent   = !$is_lifetime && !empty($member[$col]);

                                        if ($is_lifetime) {
                                            $pill_class = 'lifetime';
                                            $title      = 'Lifetime member';
                                        } elseif ($is_sent) {
                                            // actually sent — always dashed-filled regardless of current window
                                            $pill_class = 'sent-active';
                                            $title      = date('M d, Y H:i', strtotime($member[$col]));
                                        } elseif ($pill_idx < $last_sent_idx) {
                                            // never sent but a higher urgency pill was sent — auto-closed
                                            $pill_class = 'sent-past';
                                            $title      = 'Auto-closed';
                                        } else {
                                            // not sent: due if window active/overdue OR next-in-line after last sent
                                            $is_overdue = $cur_idx >= 0 && $pill_idx <= $cur_idx;
                                            $is_next    = $pill_idx === $last_sent_idx + 1;
                                            $pill_class = ($is_overdue || $is_next) ? 'due' : '';
                                            $title      = $pill_class === 'due' ? 'Due — not sent yet' : 'Not sent';
                                        }
                                    ?>
                                    <label class="interval-cb-label me-1" title="<?php echo $lbl . ': ' . $title; ?>" style="--cb-color:<?php echo $clr; ?>">
                                        <input type="checkbox" class="interval-sent-cb" style="display:none;"
                                            data-member-id="<?php echo $member['id']; ?>"
                                            data-interval="<?php echo $col; ?>"
                                            <?php echo $is_sent ? 'checked' : ''; ?>>
                                        <span class="interval-cb-pill <?php echo $pill_class; ?>"><?php echo $lbl; ?></span>
                                    </label>
                                    <?php endforeach; ?>
                                </td>
                                <td class="text-center">
                                    <div class="d-flex align-items-center justify-content-center gap-1">
                                        <button type="button" class="btn btn-sm btn-outline-primary border-0 btn-single-reminder" data-id="<?php echo $member['id']; ?>" title="Send Reminder">
                                            <i class="fas fa-paper-plane text-primary"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-info border-0 btn-single-edit" 
                                                data-id="<?php echo $member['id']; ?>" 
                                                data-name="<?php echo e($member['member_name']); ?>" 
                                                data-membership-id="<?php echo e($member['membership_id']); ?>" 
                                                data-valid-till="<?php echo e($member['membership_valid_till']); ?>" 
                                                data-email="<?php echo e($member['email_address']); ?>" 
                                                data-phone-no="<?php echo e($member['phone_no']); ?>" 
                                                data-eligible="<?php echo (!empty($member['eligible_for_lifetime']) && $member['eligible_for_lifetime'] !== 'f') ? '1' : '0'; ?>" 
                                                data-membership-plan="<?php echo e($member['membership_plan'] ?? 'Annual Membership'); ?>" 
                                                title="Edit">
                                            <i class="fas fa-edit text-info"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger border-0 btn-single-delete" data-id="<?php echo $member['id']; ?>" title="Delete">
                                            <i class="fas fa-trash-alt text-danger"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination + Info -->
        <?php if ($total_pages > 1 || $total_records > 0): ?>
        <div class="d-flex flex-wrap justify-content-between align-items-center mt-4">
            <div class="text-muted small">
                Showing <?php echo $offset + 1; ?>-<?php echo min($offset + $limit, $total_records); ?> of <?php echo number_format($total_records); ?> members
            </div>
            <?php if ($total_pages > 1): ?>
            <nav>
                <ul class="pagination mb-0">
                    <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $page-1; ?>&<?php echo $filter_query; ?>" aria-label="Previous">
                            <span aria-hidden="true">&laquo;</span>
                        </a>
                    </li>
                    <?php 
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    if ($start_page > 1): ?>
                        <li class="page-item"><a class="page-link" href="?page=1&<?php echo $filter_query; ?>">1</a></li>
                        <?php if ($start_page > 2): ?>
                        <li class="page-item disabled"><span class="page-link">...</span></li>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                        <li class="page-item <?php echo ($page == $i) ? 'active' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $i; ?>&<?php echo $filter_query; ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                    <?php if ($end_page < $total_pages): ?>
                        <?php if ($end_page < $total_pages - 1): ?>
                        <li class="page-item disabled"><span class="page-link">...</span></li>
                        <?php endif; ?>
                        <li class="page-item"><a class="page-link" href="?page=<?php echo $total_pages; ?>&<?php echo $filter_query; ?>"><?php echo $total_pages; ?></a></li>
                    <?php endif; ?>
                    <li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $page+1; ?>&<?php echo $filter_query; ?>" aria-label="Next">
                            <span aria-hidden="true">&raquo;</span>
                        </a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        
    </div>
</form>

<!-- Single Delete Form -->
<form id="single-delete-form" method="POST" style="display:none;">
    <?php csrf_field(); ?>
    <input type="hidden" name="action" value="delete_member">
    <input type="hidden" name="id" id="delete_id">
</form>

<!-- Add Member Modal -->
<div class="modal fade" id="addMemberModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-content-custom">
            <div class="modal-header modal-header-custom bg-light">
                <h5 class="modal-title fw-bold"><i class="fas fa-user-plus text-teal me-2"></i> Add New Member</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="add_member">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Member Name <span class="text-danger">*</span></label>
                        <input type="text" name="member_name" class="form-control form-control-custom" placeholder="e.g. Dr. Rajesh Sharma" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Membership ID <span class="text-danger">*</span></label>
                        <input type="text" name="membership_id" class="form-control form-control-custom" placeholder="e.g. AADi-2024-0042" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Membership Valid Till <span class="text-danger">*</span></label>
                        <input type="date" name="membership_valid_till" class="form-control form-control-custom" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Email Address <span class="text-danger">*</span></label>
                        <input type="email" name="email_address" class="form-control form-control-custom" placeholder="e.g. doctor@example.com" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Phone No. <span class="text-muted fw-normal">(Optional)</span></label>
                        <input type="text" name="phone_no" class="form-control form-control-custom" placeholder="e.g. +91 98765 43210">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Membership Plan</label>
                        <select name="membership_plan" id="add_membership_plan" class="form-select form-control-custom">
                            <option value="Annual Membership">Annual Membership</option>
                            <option value="Lifetime Membership">Lifetime Membership</option>
                        </select>
                    </div>
                    <div class="mb-0">
                        <div class="form-check">
                            <input type="checkbox" name="eligible_for_lifetime" id="add_eligible_lifetime" class="form-check-input" value="1">
                            <label class="form-check-label small fw-semibold text-secondary" for="add_eligible_lifetime">Eligible for Lifetime Membership</label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer modal-footer-custom bg-light">
                    <button type="button" class="btn btn-secondary rounded-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-custom-primary rounded-3">
                        <i class="fas fa-user-plus me-1"></i> Add Member
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Import CSV Modal -->
<div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-content-custom">
            <div class="modal-header modal-header-custom bg-light">
                <h5 class="modal-title fw-bold" id="importModalLabel"><i class="fas fa-file-csv text-success me-2"></i> Import Members Directory</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="import_csv">
                
                <div class="modal-body p-4">
                    <p class="text-muted small">Upload a CSV file containing AADi member records. The script maps columns dynamically and inserts/updates entries using the <code>Membership ID</code> index.</p>
                    
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Choose Members CSV File</label>
                        <input type="file" name="csv_file" class="form-control" accept=".csv" required>
                    </div>
                    
                    <div class="alert alert-info py-2 px-3 small border-0 m-0">
                        <h6 class="fw-bold mb-1" style="font-size: 0.8rem;"><i class="fas fa-info-circle me-1"></i> Expected Columns:</h6>
                        <ul class="m-0 ps-3 text-secondary" style="font-size: 0.75rem;">
                            <li><strong>Member Name</strong></li>
                            <li><strong>Membership ID</strong></li>
                            <li><strong>Email Address</strong></li>
                            <li><strong>Membership Valid Till</strong> — <code>DD/MM/YYYY</code> or blank for Lifetime</li>
                            <li><strong>Phone No.</strong> (Optional)</li>
                            <li><strong>Membership Plan</strong> (Optional — defaults to Annual)</li>
                            <li><strong>Eligible for Lifetime</strong> (Optional — Yes/No)</li>
                        </ul>
                    </div>
                </div>
                
                <div class="modal-footer modal-footer-custom bg-light">
                    <button type="button" class="btn btn-secondary rounded-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success rounded-3">
                        <i class="fas fa-upload me-1"></i> Upload & Import
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Member Modal -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-content-custom">
            <div class="modal-header modal-header-custom bg-light">
                <h5 class="modal-title fw-bold" id="editModalLabel"><i class="fas fa-user-edit text-info me-2"></i> Edit Member Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST">
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="edit_member">
                <input type="hidden" name="id" id="edit_id">
                
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Member Name</label>
                        <input type="text" name="member_name" id="edit_name" class="form-control form-control-custom" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Membership ID</label>
                        <input type="text" name="membership_id" id="edit_membership_id" class="form-control form-control-custom" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Expiry Date (Valid Till)</label>
                        <input type="date" name="membership_valid_till" id="edit_valid_till" class="form-control form-control-custom">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Email Address</label>
                        <input type="email" name="email_address" id="edit_email" class="form-control form-control-custom" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Phone No. <span class="text-muted fw-normal">(Optional)</span></label>
                        <input type="text" name="phone_no" id="edit_phone_no" class="form-control form-control-custom">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Membership Plan</label>
                        <select name="membership_plan" id="edit_membership_plan" class="form-select form-control-custom">
                            <option value="Annual Membership">Annual Membership</option>
                            <option value="Lifetime Membership">Lifetime Membership</option>
                        </select>
                    </div>
                    <div class="mb-0">
                        <div class="form-check">
                            <input type="checkbox" name="eligible_for_lifetime" id="edit_eligible_lifetime" class="form-check-input" value="1">
                            <label class="form-check-label small fw-semibold text-secondary" for="edit_eligible_lifetime">Eligible for Lifetime Membership</label>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer modal-footer-custom bg-light">
                    <button type="button" class="btn btn-secondary rounded-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-info text-white rounded-3">
                        <i class="fas fa-save me-1"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Progress Overlay Modal for Mail Dispatches -->
<div class="modal fade" id="progressModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-labelledby="progressModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-content-custom">
            <div class="modal-header modal-header-custom bg-light justify-content-between align-items-center">
                <h5 class="modal-title fw-bold" id="progressModalLabel"><i class="fas fa-circle-notch fa-spin text-info me-2"></i> Sending Reminders</h5>
                <span class="badge bg-secondary py-2 px-3 small" id="progressStatusBadge">Initializing...</span>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted small" id="progressMsg">Preparing mailing list targets. Please do not close or reload this window...</p>
                
                <div class="progress mb-3" style="height: 20px; border-radius: 8px;">
                    <div id="campaignProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-success" role="progressbar" style="width: 0%" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">0%</div>
                </div>
                
                <div class="d-flex justify-content-between small text-muted mb-2">
                    <div>Success: <strong class="text-success" id="progressSuccess">0</strong></div>
                    <div>Failed: <strong class="text-danger" id="progressFailed">0</strong></div>
                    <div>Remaining: <strong class="text-dark" id="progressRemaining">0</strong></div>
                </div>
                
                <!-- Cancel Button -->
                <button type="button" id="campaignCancelBtn" class="btn btn-outline-danger btn-sm w-100 mt-2" style="display:none;">
                    <i class="fas fa-stop-circle me-1"></i> Cancel Sending
                </button>
                
                <!-- Failed List -->
                <div id="campaignFailedContainer" style="display:none; margin-top: 12px;" class="border-top pt-2">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small fw-semibold text-danger">Failed Emails (<span id="campaignFailedCount">0</span>)</span>
                    </div>
                    <div id="campaignFailedList" class="small" style="max-height: 150px; overflow-y: auto; background: #fef2f2; border-radius: 6px; padding: 8px;"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Toast Notification Container -->
<div id="toastContainer" class="toast-notification-container"></div>

<!-- Floating Action Button for Mobile -->
<button type="button" class="fab-mobile" data-bs-toggle="modal" data-bs-target="#addMemberModal" aria-label="Add Member">
    <i class="fas fa-plus"></i>
</button>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const csrfToken = "<?php echo generate_csrf_token(); ?>";
    
    // ── Toast Notification System ──
    window.showToast = function(message, type = 'info', duration = 5000) {
        const container = document.getElementById('toastContainer');
        if (!container) return;
        
        const icons = {
            success: 'fas fa-check-circle',
            error: 'fas fa-exclamation-circle',
            warning: 'fas fa-exclamation-triangle',
            info: 'fas fa-info-circle'
        };
        
        const toast = document.createElement('div');
        toast.className = `toast-notification toast-${type}`;
        toast.innerHTML = `
            <span class="toast-icon"><i class="${icons[type] || icons.info}"></i></span>
            <span class="toast-body">${message}</span>
            <button class="toast-close-btn" onclick="dismissToast(this.parentElement)">&times;</button>
            <div class="toast-progress" style="width: 100%"></div>
        `;
        
        container.appendChild(toast);
        
        // Animate progress bar
        const progressBar = toast.querySelector('.toast-progress');
        const startTime = Date.now();
        const updateProgress = () => {
            const elapsed = Date.now() - startTime;
            const remaining = Math.max(0, 100 - (elapsed / duration * 100));
            if (progressBar) progressBar.style.width = remaining + '%';
            if (remaining > 0) requestAnimationFrame(updateProgress);
        };
        requestAnimationFrame(updateProgress);
        
        // Auto dismiss
        setTimeout(() => {
            dismissToast(toast);
        }, duration);
    };
    
    window.dismissToast = function(toast) {
        if (!toast || toast.classList.contains('toast-exit')) return;
        toast.classList.add('toast-exit');
        setTimeout(() => {
            if (toast.parentElement) toast.parentElement.removeChild(toast);
        }, 300);
    };
    
    // ── Animated Number Counters ──
    function animateCounter(element, target, duration = 800) {
        if (!element) return;
        const start = parseInt(element.textContent.replace(/,/g, '')) || 0;
        const startTime = performance.now();
        
        function update(currentTime) {
            const elapsed = currentTime - startTime;
            const progress = Math.min(elapsed / duration, 1);
            // Ease-out quadratic
            const eased = 1 - (1 - progress) * (1 - progress);
            const current = Math.round(start + (target - start) * eased);
            element.textContent = current.toLocaleString();
            if (progress < 1) {
                requestAnimationFrame(update);
            }
        }
        requestAnimationFrame(update);
    }
    
    // Animate all stat counters
    const statNumbers = document.querySelectorAll('.kpi-number');
    statNumbers.forEach(el => {
        const target = parseInt(el.textContent.replace(/,/g, '')) || 0;
        el.textContent = '0';
        setTimeout(() => animateCounter(el, target), 300);
    });
    
    // ── Chart.js Analytics with Gradient Enhancements ──
    <?php if (!empty($monthly_stats)): ?>
    // Activity Chart (Bar) with gradient
    const ctxActivity = document.getElementById('activityChart').getContext('2d');
    const sentGradient = ctxActivity.createLinearGradient(0, 0, 0, 200);
    sentGradient.addColorStop(0, '#0d9488');
    sentGradient.addColorStop(0.6, '#14b8a6');
    sentGradient.addColorStop(1, '#99f6e4');
    
    const pendingGradient = ctxActivity.createLinearGradient(0, 0, 0, 200);
    pendingGradient.addColorStop(0, '#94a3b8');
    pendingGradient.addColorStop(1, '#e2e8f0');
    
    new Chart(ctxActivity, {
        type: 'bar',
        data: {
            labels: [<?php foreach ($monthly_stats as $m) { echo "'" . $m['month'] . "',"; } ?>],
            datasets: [{
                label: 'Sent',
                data: [<?php foreach ($monthly_stats as $m) { echo $m['sent'] . ","; } ?>],
                backgroundColor: sentGradient,
                borderRadius: 6,
                borderSkipped: false,
                barPercentage: 0.55,
                categoryPercentage: 0.8,
            }, {
                label: 'Pending',
                data: [<?php foreach ($monthly_stats as $m) { echo $m['pending'] . ","; } ?>],
                backgroundColor: pendingGradient,
                borderRadius: 6,
                borderSkipped: false,
                barPercentage: 0.55,
                categoryPercentage: 0.8,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: {
                duration: 1000,
                easing: 'easeOutQuart'
            },
            plugins: {
                legend: {
                    display: true,
                    position: 'top',
                    labels: { 
                        boxWidth: 10, 
                        padding: 14, 
                        font: { size: 11, weight: '600' },
                        usePointStyle: true
                    }
                },
                tooltip: {
                    backgroundColor: '#1e293b',
                    titleFont: { size: 12 },
                    bodyFont: { size: 11 },
                    padding: 10,
                    cornerRadius: 8,
                    displayColors: true,
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { 
                        stepSize: 1, 
                        font: { size: 11 },
                        padding: 8
                    },
                    grid: { 
                        color: '#f1f5f9',
                        drawBorder: false
                    }
                },
                x: {
                    grid: { display: false },
                    ticks: { font: { size: 11 } }
                }
            }
        }
    });
    <?php endif; ?>
    
    // Status Pie Chart with gradient
    const ctxStatus = document.getElementById('statusChart').getContext('2d');
    
    // Create gradient backgrounds for doughnut
    const activeGrad = ctxStatus.createRadialGradient(0, 0, 0, 0, 0, 80);
    activeGrad.addColorStop(0, '#22c55e');
    activeGrad.addColorStop(1, '#15803d');
    
    const expiredGrad = ctxStatus.createRadialGradient(0, 0, 0, 0, 0, 80);
    expiredGrad.addColorStop(0, '#ef4444');
    expiredGrad.addColorStop(1, '#b91c1c');
    
    const neverGrad = ctxStatus.createRadialGradient(0, 0, 0, 0, 0, 80);
    neverGrad.addColorStop(0, '#cbd5e1');
    neverGrad.addColorStop(1, '#94a3b8');
    
    new Chart(ctxStatus, {
        type: 'doughnut',
        data: {
            labels: ['Active Annual', 'Expired', 'Lifetime', 'Unsubscribed'],
            datasets: [{
                data: [<?php echo $stats['active']; ?>, <?php echo $stats['expired']; ?>, <?php echo $stats['lifetime']; ?>, <?php echo $stats['unsubscribed']; ?>],
                backgroundColor: ['#22c55e', '#ef4444', '#d4af37', '#94a3b8'],
                borderWidth: 2,
                borderColor: '#ffffff',
                hoverOffset: 8,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '72%',
            animation: {
                animateRotate: true,
                duration: 1200,
                easing: 'easeOutQuart'
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#1e293b',
                    titleFont: { size: 12 },
                    bodyFont: { size: 12, weight: '600' },
                    padding: 10,
                    cornerRadius: 8,
                    callbacks: {
                        label: function(context) {
                            const total = context.dataset.data.reduce((a, b) => a + b, 0);
                            const pct = total > 0 ? Math.round((context.parsed / total) * 100) : 0;
                            return ` ${context.label}: ${context.parsed} (${pct}%)`;
                        }
                    }
                }
            }
        }
    });
    
    // ── Sortable Columns (with direction indicators) ──
    document.querySelectorAll('.sortable').forEach(function(th) {
        th.addEventListener('click', function() {
            const sort = this.dataset.sort;
            const url = new URL(window.location.href);
            const currentDir = url.searchParams.get('dir') || 'asc';
            const newDir = (sort === '<?php echo $sort_col; ?>' && currentDir === 'asc') ? 'desc' : 'asc';
            url.searchParams.set('sort', sort);
            url.searchParams.set('dir', newDir);
            url.searchParams.set('page', '1');
            
            // Show loading state
            const tableBody = document.querySelector('#membersTable tbody');
            if (tableBody) {
                tableBody.style.opacity = '0.5';
                tableBody.style.transition = 'opacity 0.2s';
            }
            
            window.location.href = url.toString();
        });
        
        // Set direction indicator on active sort
        if (th.classList.contains('active-sort')) {
            const url = new URL(window.location.href);
            const dir = url.searchParams.get('dir') || 'asc';
            th.setAttribute('data-dir', dir);
        }
    });
    
    // ── Debounced Search Input ──
    const searchInput = document.querySelector('input[name="search"]');
    if (searchInput) {
        let searchTimeout;
        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                if (this.value.length >= 2 || this.value.length === 0) {
                    document.getElementById('filterForm').submit();
                }
            }, 600);
        });
        
        // Add clear button functionality
        const wrapper = searchInput.closest('.input-group');
        if (wrapper) {
            const clearBtn = document.createElement('button');
            clearBtn.type = 'button';
            clearBtn.className = 'search-clear-btn';
            clearBtn.innerHTML = '<i class="fas fa-times"></i>';
            clearBtn.addEventListener('click', function() {
                searchInput.value = '';
                document.getElementById('filterForm').submit();
            });
            wrapper.appendChild(clearBtn);
            
            searchInput.addEventListener('input', function() {
                clearBtn.classList.toggle('visible', this.value.length > 0);
            });
        }
    }
    
    // ── Select All Checkboxes ──
    const selectAllCheckbox = document.getElementById('selectAllCheckbox');
    const checkboxes = document.querySelectorAll('.member-checkbox');
    
    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function() {
            checkboxes.forEach(cb => cb.checked = selectAllCheckbox.checked);
            // Update bulk button state
            updateBulkActionButtons();
        });
    }
    
    // Individual checkbox state tracking
    checkboxes.forEach(cb => {
        cb.addEventListener('change', function() {
            updateBulkActionButtons();
            // Update select all state
            if (selectAllCheckbox) {
                const allChecked = Array.from(checkboxes).every(c => c.checked);
                const someChecked = Array.from(checkboxes).some(c => c.checked);
                selectAllCheckbox.checked = allChecked;
                selectAllCheckbox.indeterminate = someChecked && !allChecked;
            }
        });
    });
    
    function updateBulkActionButtons() {
        const checkedCount = document.querySelectorAll('.member-checkbox:checked').length;
        const bulkBtns = document.querySelectorAll('.btn-bulk, #btnSendBulkReminders');
        bulkBtns.forEach(btn => {
            btn.style.opacity = checkedCount > 0 ? '1' : '0.5';
        });
    }
    
    // Initial state
    updateBulkActionButtons();
    
    // ── Bulk Delete ──
    const bulkButtons = document.querySelectorAll('.btn-bulk');
    if (bulkButtons) {
        bulkButtons.forEach(btn => {
            btn.addEventListener('click', function() {
                const action = this.getAttribute('data-action');
                const checkedCount = document.querySelectorAll('.member-checkbox:checked').length;
                
                if (checkedCount === 0) {
                    showToast('Please select at least one member to run bulk actions.', 'error');
                    return;
                }
                
                Swal.fire({
                    title: 'Delete Selected Members?',
                    text: `Warning: This will permanently delete the ${checkedCount} selected member(s) from the system database!`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#ef4444',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Yes, delete permanently',
                    showClass: {
                        popup: 'animate__animated animate__shakeX'
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        document.getElementById('bulk_action_input').value = action;
                        document.getElementById('bulk-action-form').submit();
                    }
                });
            });
        });
    }
    
    // ── Single Delete ──
    const singleDeleteButtons = document.querySelectorAll('.btn-single-delete');
    if (singleDeleteButtons) {
        singleDeleteButtons.forEach(btn => {
            btn.addEventListener('click', function() {
                const id = this.getAttribute('data-id');
                
                Swal.fire({
                    title: 'Delete Member Record?',
                    text: 'Are you sure you want to permanently delete this member? This action cannot be undone.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#ef4444',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Yes, delete'
                }).then((result) => {
                    if (result.isConfirmed) {
                        document.getElementById('delete_id').value = id;
                        document.getElementById('single-delete-form').submit();
                    }
                });
            });
        });
    }
    
    // ── Single Edit ──
    const editButtons = document.querySelectorAll('.btn-single-edit');
    if (editButtons) {
        editButtons.forEach(btn => {
            btn.addEventListener('click', function() {
                const id = this.getAttribute('data-id');
                const name = this.getAttribute('data-name');
                const membershipId = this.getAttribute('data-membership-id');
                const validTill = this.getAttribute('data-valid-till');
                const email = this.getAttribute('data-email');
                const phoneNo = this.getAttribute('data-phone-no');
                const membershipPlan = this.getAttribute('data-membership-plan') || 'Annual Membership';
                
                document.getElementById('edit_id').value = id;
                document.getElementById('edit_name').value = name;
                document.getElementById('edit_membership_id').value = membershipId;
                document.getElementById('edit_email').value = email;
                document.getElementById('edit_phone_no').value = phoneNo;
                document.getElementById('edit_membership_plan').value = membershipPlan;
                document.getElementById('edit_eligible_lifetime').checked = this.getAttribute('data-eligible') === '1';

                const isLifetime = membershipPlan === 'Lifetime Membership';
                const editValidTillEl = document.getElementById('edit_valid_till');
                editValidTillEl.disabled = isLifetime;
                editValidTillEl.required = !isLifetime;
                editValidTillEl.value = isLifetime ? '' : validTill;
                document.getElementById('edit_eligible_lifetime').disabled = isLifetime;
                
                const editModal = new bootstrap.Modal(document.getElementById('editModal'));
                editModal.show();
            });
        });
    }
    
    // ── Lifetime plan disables expiry date — Edit modal ──
    const editPlanSelect = document.getElementById('edit_membership_plan');
    const editValidTillField = document.getElementById('edit_valid_till');
    if (editPlanSelect && editValidTillField) {
        editPlanSelect.addEventListener('change', function() {
            const isLifetime = this.value === 'Lifetime Membership';
            editValidTillField.disabled = isLifetime;
            editValidTillField.required = !isLifetime;
            if (isLifetime) editValidTillField.value = '';
            document.getElementById('edit_eligible_lifetime').disabled = isLifetime;
        });
    }

    // ── Lifetime plan disables expiry date — Add modal ──
    const addPlanSelect = document.getElementById('add_membership_plan');
    const addValidTillField = document.querySelector('#addMemberModal input[name="membership_valid_till"]');
    if (addPlanSelect && addValidTillField) {
        addPlanSelect.addEventListener('change', function() {
            const isLifetime = this.value === 'Lifetime Membership';
            addValidTillField.disabled = isLifetime;
            addValidTillField.required = !isLifetime;
            if (isLifetime) addValidTillField.value = '';
            const addEligible = document.getElementById('add_eligible_lifetime');
            if (addEligible) addEligible.disabled = isLifetime;
        });
    }

    // ── Per-member Interval Sent Checkboxes ──
    const INTERVAL_ORDER = [
        'reminder_30day_sent',
        'reminder_15day_sent',
        'reminder_7day_sent',
        'reminder_1day_sent',
        'reminder_expired_sent'
    ];

    document.querySelectorAll('.interval-cb-label').forEach(function(label) {
        label.addEventListener('click', function(e) {
            e.preventDefault();
            const cb       = this.querySelector('.interval-sent-cb');
            const memberId = cb.dataset.memberId;
            const interval = cb.dataset.interval;
            const newVal   = !cb.checked;
            const idx      = INTERVAL_ORDER.indexOf(interval);

            // Collect all pills for this member row
            const row      = this.closest('tr');
            const allCbs   = row.querySelectorAll('.interval-sent-cb');

            // Build cascade: checking → also check all before; unchecking → also uncheck all after
            const updates = {};
            allCbs.forEach(function(c) {
                const ci = INTERVAL_ORDER.indexOf(c.dataset.interval);
                let shouldBeChecked;
                if (newVal) {
                    // checking this pill: check it + all previous
                    shouldBeChecked = ci <= idx ? true : c.checked;
                } else {
                    // unchecking this pill: uncheck it + all after
                    shouldBeChecked = ci >= idx ? false : c.checked;
                }
                if (shouldBeChecked !== c.checked) {
                    updates[c.dataset.interval] = shouldBeChecked ? 1 : 0;
                }
                // always include the clicked one
                if (c.dataset.interval === interval) {
                    updates[interval] = newVal ? 1 : 0;
                }
            });

            // Apply visually immediately
            allCbs.forEach(function(c) {
                if (c.dataset.interval in updates) {
                    c.checked = updates[c.dataset.interval] === 1;
                    const pill = c.closest('label').querySelector('.interval-cb-pill');
                    pill.classList.remove('sent-active', 'sent-past', 'due');
                    if (c.checked) pill.classList.add('sent-active');
                }
            });

            const formData = new FormData();
            formData.append('action', 'toggle_interval_sent');
            formData.append('csrf_token', csrfToken);
            formData.append('member_id', memberId);
            formData.append('updates', JSON.stringify(updates));

            fetch('dashboard.php', { method: 'POST', body: formData })
                .then(r => r.json())
                .then(d => {
                    if (d.status !== 'success') {
                        // revert all on failure
                        allCbs.forEach(function(c) {
                            if (c.dataset.interval in updates) {
                                c.checked = updates[c.dataset.interval] !== 1;
                                const pill = c.closest('label').querySelector('.interval-cb-pill');
                                pill.classList.remove('sent-active', 'sent-past', 'due');
                                if (c.checked) pill.classList.add('sent-active');
                            }
                        });
                        showToast('Error: ' + d.message, 'error');
                    }
                })
                .catch(() => {
                    allCbs.forEach(function(c) {
                        if (c.dataset.interval in updates) {
                            c.checked = updates[c.dataset.interval] !== 1;
                            const pill = c.closest('label').querySelector('.interval-cb-pill');
                            pill.classList.remove('sent-active', 'sent-past', 'due');
                            if (c.checked) pill.classList.add('sent-active');
                        }
                    });
                    showToast('Failed to update interval.', 'error');
                });
        });
    });
    
    // ── Bulk Reminder Send ──
    const btnSendBulkReminders = document.getElementById('btnSendBulkReminders');
    if (btnSendBulkReminders) {
        btnSendBulkReminders.addEventListener('click', function() {
            const checkedBoxes = document.querySelectorAll('.member-checkbox:checked');
            const ids = Array.from(checkedBoxes).map(cb => cb.value);
            
            if (ids.length === 0) {
                showToast('Please select at least one member to send renewal reminders.', 'error');
                return;
            }
            
            Swal.fire({
                title: 'Send Membership Reminders?',
                text: `Are you sure you want to send personalized renewal email notices to the ${ids.length} selected member(s)?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#0f766e',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Yes, start sending'
            }).then((result) => {
                if (result.isConfirmed) {
                    startRenewalReminderCampaign(ids);
                }
            });
        });
    }
    
    // ── Single Reminder Send ──
    const singleReminderButtons = document.querySelectorAll('.btn-single-reminder');
    if (singleReminderButtons) {
        singleReminderButtons.forEach(btn => {
            btn.addEventListener('click', function() {
                const id = this.getAttribute('data-id');
                
                Swal.fire({
                    title: 'Send Notice?',
                    text: 'Send personalized renewal email to this member now?',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#0f766e',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Yes, send'
                }).then((result) => {
                    if (result.isConfirmed) {
                        startRenewalReminderCampaign([id]);
                    }
                });
            });
        });
    }
    
    // ── Campaign Functions ──
    // ── SSE-based campaign functions ──
    function startRenewalReminderCampaign(memberIds) {
        const progressModalElement = document.getElementById('progressModal');
        const progressModal = new bootstrap.Modal(progressModalElement, {
            backdrop: 'static',
            keyboard: false
        });
        
        document.getElementById('campaignProgressBar').style.width = '0%';
        document.getElementById('campaignProgressBar').innerText = '0%';
        document.getElementById('progressSuccess').innerText = '0';
        document.getElementById('progressFailed').innerText = '0';
        document.getElementById('progressRemaining').innerText = memberIds.length;
        document.getElementById('progressStatusBadge').innerText = 'Initializing...';
        document.getElementById('progressMsg').innerHTML = 'Loading selected target records...';
        
        // Show cancel button
        document.getElementById('campaignCancelBtn').style.display = 'block';
        document.getElementById('campaignCancelBtn').disabled = false;
        document.getElementById('campaignCancelBtn').dataset.jobId = '';
        
        progressModal.show();
        
        const formData = new FormData();
        formData.append('action', 'start');
        formData.append('csrf_token', csrfToken);
        memberIds.forEach((id, index) => {
            formData.append(`member_ids[${index}]`, id);
        });
        
        fetch('send_member_batch.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status !== 'success') {
                progressModal.hide();
                showToast(data.message, 'error');
                return;
            }
            
            const campaignTargets = data.targets;
            const totalRecipients = campaignTargets.length;
            
            if (totalRecipients === 0) {
                progressModal.hide();
                showToast('No valid recipient targets found.', 'error');
                return;
            }
            
            document.getElementById('progressStatusBadge').innerText = 'Starting sender...';
            document.getElementById('progressMsg').innerHTML = 'Starting background send job...';
            
            // Start the SSE job
            const startFormData = new FormData();
            startFormData.append('action', 'start_job');
            startFormData.append('csrf_token', csrfToken);
            startFormData.append('targets', JSON.stringify(campaignTargets));
            
            fetch('send_member_batch.php', {
                method: 'POST',
                body: startFormData
            })
            .then(res => res.json())
            .then(jobData => {
                if (jobData.status !== 'success') {
                    progressModal.hide();
                    showToast(jobData.message, 'error');
                    return;
                }
                
                const jobId = jobData.job_id;
                document.getElementById('campaignCancelBtn').dataset.jobId = jobId;
                
                // Reset and show failed list
                const failedContainer = document.getElementById('campaignFailedList');
                if (failedContainer) failedContainer.innerHTML = '';
                document.getElementById('campaignFailedCount').innerText = '0';
                
                document.getElementById('progressStatusBadge').innerText = 'Sending...';
                
                // Connect to SSE stream
                const sseFormData = new FormData();
                sseFormData.append('action', 'sse_progress');
                sseFormData.append('csrf_token', csrfToken);
                sseFormData.append('job_id', jobId);
                
                const xhr = new XMLHttpRequest();
                xhr.open('POST', 'send_member_batch.php');
                xhr.setRequestHeader('Accept', 'text/event-stream');
                xhr.onprogress = function() {
                    const lines = xhr.responseText.split('\n');
                    const lastLine = lines.filter(l => l.startsWith('data: ')).pop();
                    if (!lastLine) return;
                    
                    try {
                        const d = JSON.parse(lastLine.replace('data: ', ''));
                        
                        if (d.error && !d.total) {
                            progressModal.hide();
                            showToast('❌ ' + d.error, 'error');
                            document.getElementById('campaignCancelBtn').style.display = 'none';
                            return;
                        }
                        
                        const pct = d.total > 0 ? Math.round((d.sent / d.total) * 100) : 0;
                        const progressBar = document.getElementById('campaignProgressBar');
                        progressBar.style.width = pct + '%';
                        progressBar.innerText = pct + '%';
                        progressBar.setAttribute('aria-valuenow', pct);
                        
                        document.getElementById('progressSuccess').innerText = d.sent;
                        document.getElementById('progressFailed').innerText = d.failed.length;
                        document.getElementById('progressRemaining').innerText = d.total - d.sent - d.failed.length;
                        
                        if (d.cancelled) {
                            document.getElementById('progressStatusBadge').innerText = 'Cancelled';
                            document.getElementById('progressMsg').innerHTML = '✖ Cancelled — sent <strong>' + d.sent + ' / ' + d.total + '</strong> before stopping.';
                            document.getElementById('campaignCancelBtn').style.display = 'none';
                            return;
                        }
                        
                        document.getElementById('progressMsg').innerHTML = 'Sent <strong>' + d.sent + '</strong> of <strong>' + d.total + '</strong>';
                        
                        // Update failed list
                        const campaignFailedContainer = document.getElementById('campaignFailedContainer');
                        if (d.failed && d.failed.length > 0 && failedContainer) {
                            document.getElementById('campaignFailedCount').innerText = d.failed.length;
                            failedContainer.innerHTML = d.failed.map(f =>
                                '<div class="failed-item">❌ <strong>' + f.email + '</strong>: ' + f.error + '</div>'
                            ).join('');
                            if (campaignFailedContainer) campaignFailedContainer.style.display = 'block';
                        }
                        
                        if (d.done) {
                            document.getElementById('campaignCancelBtn').style.display = 'none';
                            
                            if (d.error) {
                                document.getElementById('progressStatusBadge').innerText = 'Error';
                                document.getElementById('progressMsg').innerHTML = '❌ ' + d.error;
                            } else {
                                document.getElementById('progressStatusBadge').innerText = 'Complete ✅';
                                document.getElementById('campaignProgressBar').style.width = '100%';
                                document.getElementById('campaignProgressBar').innerText = '100%';
                                document.getElementById('progressMsg').innerHTML = '✅ Done — Sent: <strong>' + d.sent + '</strong>, Failed: <strong>' + d.failed.length + '</strong>';
                            }
                            
                            setTimeout(() => {
                                progressModal.hide();
                                showToast(
                                    '✅ Reminders done — Sent: <strong>' + d.sent + '</strong>, Failed: <strong>' + d.failed.length + '</strong>',
                                    d.failed.length > d.sent ? 'error' : 'success'
                                );
                                setTimeout(() => location.reload(), 3000);
                            }, 2500);
                        }
                    } catch (e) {
                        // ignore parse errors on partial responses
                    }
                };
                xhr.onerror = function() {
                    document.getElementById('progressMsg').innerHTML = '❌ Connection lost. Check mail_debug.log for details.';
                };
                // Send FormData for SSE connection
                xhr.send(sseFormData);
            })
            .catch(err => {
                progressModal.hide();
                showToast('Failed to start send job: ' + err.message, 'error');
            });
        })
        .catch(err => {
            progressModal.hide();
            console.error(err);
            showToast('An unexpected connection error occurred.', 'error');
        });
    }
    
    // ── Cancel Campaign ──
    document.addEventListener('click', function(e) {
        if (e.target && e.target.id === 'campaignCancelBtn') {
            const jobId = e.target.dataset.jobId;
            if (!jobId) return;
            
            e.target.disabled = true;
            e.target.innerText = 'Cancelling...';
            
            const formData = new FormData();
            formData.append('action', 'cancel');
            formData.append('csrf_token', csrfToken);
            formData.append('job_id', jobId);
            
            fetch('send_member_batch.php', {
                method: 'POST',
                body: formData
            }).catch(() => {});
        }
    });
});


</script>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>