<?php
// reminder/admin/settings.php
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../mail/GraphMailer.php';
require_once __DIR__ . '/../mail/send_mail.php';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($token)) {
        $_SESSION['flash_error'] = 'CSRF validation failed.';
    } elseif (isset($_POST['action'])) {
        
        // ── Save General Mail Settings ──────────────────────────────────────
        if ($_POST['action'] === 'save_mail_settings') {
            try {
                $upsert = $pdo->prepare("INSERT INTO reminder_settings (setting_key, setting_value) VALUES (?,?) ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value");
                $fields = [
                    'mail_provider' => $_POST['mail_provider'] ?? 'graph',
                    'sender_name'   => trim($_POST['sender_name'] ?? 'AADi Team'),
                    'sender_email'  => trim($_POST['sender_email'] ?? ''),
                    'batch_size'    => max(1, (int)($_POST['batch_size'] ?? 50)),
                    'batch_delay'   => max(0, (int)($_POST['batch_delay'] ?? 2)),
                ];
                foreach ($fields as $key => $val) {
                    $upsert->execute([$key, (string)$val]);
                }
                // Reload app_settings
                $stmt = $pdo->query("SELECT setting_key, setting_value FROM reminder_settings");
                $app_settings = [];
                while ($row = $stmt->fetch()) {
                    $app_settings[$row['setting_key']] = $row['setting_value'];
                }
                $_SESSION['flash_success'] = 'Mail settings saved successfully!';
            } catch (PDOException $e) {
                $_SESSION['flash_error'] = 'Error saving settings: ' . $e->getMessage();
            }
        }
        
        // ── Test Email (uses selected provider) ─────────────────────────────
        if ($_POST['action'] === 'test_email') {
            $test_to = trim($_POST['test_email_address'] ?? '');
            if (empty($test_to) || !filter_var($test_to, FILTER_VALIDATE_EMAIL)) {
                $_SESSION['flash_error'] = 'Please enter a valid recipient email address.';
            } else {
                $provider   = $app_settings['mail_provider'] ?? 'graph';
                $sender_name = $app_settings['sender_name'] ?? 'AADi Team';
                
                $provider_label = ($provider === 'graph') ? 'Microsoft Graph API' : 'Gmail SMTP (App Password)';
                
                $test_body = '<div style="font-family:sans-serif;padding:20px;line-height:1.6;">
                    <h2 style="color:#0f766e;">✅ Mail Configuration Test</h2>
                    <p>This test email was sent from <strong>AADi Member Reminder System</strong> via <strong>' . $provider_label . '</strong>.</p>
                    <p><strong>Sender Name:</strong> ' . htmlspecialchars($sender_name) . '</p>
                    <p><strong>Provider:</strong> ' . $provider_label . '</p>
                    <p style="font-size:12px;color:#888;">Sent at: ' . date('Y-m-d H:i:s') . '</p>
                </div>';

                // Use send_mail() which respects the provider setting
                $res = send_mail($test_to, 'Mail Test — AADi Reminder System [' . $provider . ']', $test_body);

                if ($res === true) {
                    $_SESSION['flash_success'] = 'Test email dispatched via ' . $provider_label . '! Check your inbox (and spam folder).';
                } else {
                    $_SESSION['flash_error'] = 'Failed (' . $provider_label . '): ' . $res;
                }
            }
        }
        
        // ── Upload Logo ─────────────────────────────────────────────────────
        if ($_POST['action'] === 'upload_logo') {
            if (isset($_FILES['logo_file']) && $_FILES['logo_file']['error'] === UPLOAD_ERR_OK) {
                $allowed = ['image/png', 'image/jpeg', 'image/svg+xml', 'image/webp'];
                $mime = $_FILES['logo_file']['type'];
                if (!in_array($mime, $allowed)) {
                    $_SESSION['flash_error'] = 'Invalid file type. Allowed: PNG, JPG, SVG, WebP.';
                } else {
                    $ext = pathinfo($_FILES['logo_file']['name'], PATHINFO_EXTENSION) ?: 'png';
                    $dest = __DIR__ . '/../assets/logo.' . $ext;
                    move_uploaded_file($_FILES['logo_file']['tmp_name'], $dest);
                    
                    $logo_path = APP_URL . '/assets/logo.' . $ext;
                    try {
                        $upsert = $pdo->prepare("INSERT INTO reminder_settings (setting_key, setting_value) VALUES (?,?) ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value");
                        $upsert->execute(['tpl_logo_path', $logo_path]);
                        $upsert->execute(['tpl_logo_mime', $mime]);
                        $_SESSION['flash_success'] = 'Logo uploaded successfully!';
                    } catch (PDOException $e) {
                        $_SESSION['flash_error'] = 'Error saving logo path: ' . $e->getMessage();
                    }
                }
            } else {
                $_SESSION['flash_error'] = 'No file uploaded or upload error.';
            }
        }
        
        // ── Remove Logo ─────────────────────────────────────────────────────
        if ($_POST['action'] === 'remove_logo') {
            try {
                $pdo->exec("DELETE FROM reminder_settings WHERE setting_key IN ('tpl_logo_path', 'tpl_logo_mime')");
                $_SESSION['flash_success'] = 'Logo removed.';
            } catch (PDOException $e) {
                $_SESSION['flash_error'] = 'Error removing logo: ' . $e->getMessage();
            }
        }
        
        // ── Save Footer Text ────────────────────────────────────────────────
        if ($_POST['action'] === 'save_footer') {
            $footer_text = trim($_POST['tpl_footer_text'] ?? '');
            $footer_enabled = isset($_POST['tpl_footer_enabled']) ? '1' : '0';
            try {
                $upsert = $pdo->prepare("INSERT INTO reminder_settings (setting_key, setting_value) VALUES (?,?) ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value");
                $upsert->execute(['tpl_footer_text', $footer_text]);
                $upsert->execute(['tpl_footer_enabled', $footer_enabled]);
                $_SESSION['flash_success'] = 'Footer settings saved!';
            } catch (PDOException $e) {
                $_SESSION['flash_error'] = 'Error saving footer: ' . $e->getMessage();
            }
        }
    }
}

// Reload all app_settings after POST
try {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM reminder_settings");
    $app_settings = [];
    while ($row = $stmt->fetch()) {
        $app_settings[$row['setting_key']] = $row['setting_value'];
    }
} catch (PDOException $e) {}

// Read config values
$mail_provider  = $app_settings['mail_provider'] ?? 'graph';
$sender_name    = $app_settings['sender_name']   ?? 'AADi Team';
$sender_email   = $app_settings['sender_email']  ?? '';
$batch_size     = (int)($app_settings['batch_size']  ?? 50);
$batch_delay    = (int)($app_settings['batch_delay'] ?? 2);

// Read Graph config status from .env
$tenant_id     = $_ENV['GRAPH_TENANT_ID']     ?? '';
$client_id     = $_ENV['GRAPH_CLIENT_ID']     ?? '';
$client_secret = $_ENV['GRAPH_CLIENT_SECRET'] ?? '';
$graph_sender  = $_ENV['GRAPH_SENDER_EMAIL']  ?? '';

$graph_configured = !empty($tenant_id) && !empty($client_id) && !empty($client_secret) && !empty($graph_sender);
$gmail_configured = !empty($_ENV['GMAIL_USER']) && !empty($_ENV['GMAIL_APP_PASSWORD']);

// Load footer + logo settings
$tpl_footer_text    = $app_settings['tpl_footer_text']    ?? '';
$tpl_footer_enabled = $app_settings['tpl_footer_enabled'] ?? '0';
$tpl_logo_path      = $app_settings['tpl_logo_path']      ?? '';
$tpl_logo_mime      = $app_settings['tpl_logo_mime']      ?? '';
?>

<div class="dash-header d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h2 class="fw-bold text-dark m-0"><i class="fas fa-sliders-h text-teal me-2"></i>Mail Configuration</h2>
        <p class="text-muted small mb-0 mt-1">Email delivery settings, provider selection &amp; email branding</p>
    </div>
</div>

<div class="row g-4">
    <!-- Left Column: Main Settings -->
    <div class="col-lg-8">

        <!-- Mail Provider + Sender Config -->
        <div class="custom-table-card p-4 mb-4">
            <h5 class="fw-bold text-dark mb-4"><i class="fas fa-envelope text-primary me-2"></i> Mail Provider & Sender</h5>
            
            <form method="POST">
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="save_mail_settings">

                <div class="row g-3">
                    <!-- Provider Selector -->
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary">Email Provider</label>
                        <select name="mail_provider" class="form-select form-control-custom" id="mailProvider">
                            <option value="graph" <?php echo $mail_provider === 'graph' ? 'selected' : ''; ?>
                                <?php echo !$graph_configured ? 'disabled' : ''; ?>>
                                Microsoft Graph API <?php echo !$graph_configured ? '(not configured)' : ''; ?>
                            </option>
                            <option value="gmail" <?php echo $mail_provider === 'gmail' ? 'selected' : ''; ?>
                                <?php echo !$gmail_configured ? 'disabled' : ''; ?>>
                                Gmail SMTP <?php echo !$gmail_configured ? '(not configured)' : ''; ?>
                            </option>
                        </select>
                        <?php if ($mail_provider === 'graph' && !$graph_configured): ?>
                            <span class="text-danger small"><i class="fas fa-exclamation-circle me-1"></i> Graph credentials missing in .env</span>
                        <?php elseif ($mail_provider === 'gmail' && !$gmail_configured): ?>
                            <span class="text-danger small"><i class="fas fa-exclamation-circle me-1"></i> GMAIL_USER / GMAIL_APP_PASSWORD missing in .env</span>
                        <?php endif; ?>
                    </div>

                    <!-- Sender Name -->
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary">Sender Name</label>
                        <input type="text" name="sender_name" class="form-control form-control-custom"
                               placeholder="e.g. AADi Team" value="<?php echo e($sender_name); ?>">
                        <span class="text-muted small">Shown as "Sender Name" <email> in recipients' inboxes</span>
                    </div>

                    <!-- Sender Email -->
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary">Sender Email</label>
                        <input type="email" name="sender_email" class="form-control form-control-custom"
                               placeholder="e.g. noreply@aadi.org" value="<?php echo e($sender_email); ?>">
                        <span class="text-muted small">Overrides the .env sender for SMTP sends</span>
                    </div>

                    <!-- Batch Size -->
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold text-secondary">Batch Size</label>
                        <input type="number" name="batch_size" class="form-control form-control-custom"
                               min="1" max="500" value="<?php echo $batch_size; ?>">
                        <span class="text-muted small">Emails per batch</span>
                    </div>

                    <!-- Batch Delay -->
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold text-secondary">Batch Delay (seconds)</label>
                        <input type="number" name="batch_delay" class="form-control form-control-custom"
                               min="0" max="60" step="0.5" value="<?php echo $batch_delay; ?>">
                        <span class="text-muted small">Pause between batches</span>
                    </div>

                    <div class="col-12 mt-3">
                        <button type="submit" class="btn btn-custom-primary px-4 py-2">
                            <i class="fas fa-save me-2"></i> Save Mail Settings
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Provider Status Cards -->
        <div class="row g-3 mb-4">
            <!-- Graph Status -->
            <div class="col-md-6">
                <div class="custom-table-card p-3 h-100">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="fab fa-microsoft text-primary fs-5"></i>
                        <h6 class="fw-bold text-dark m-0 small">Microsoft Graph</h6>
                        <?php if ($graph_configured): ?>
                            <span class="badge bg-success ms-auto"><i class="fas fa-check-circle me-1"></i> Ready</span>
                        <?php else: ?>
                            <span class="badge bg-danger ms-auto"><i class="fas fa-times-circle me-1"></i> Not Configured</span>
                        <?php endif; ?>
                    </div>
                    <p class="text-muted small mb-1">OAuth 2.0 — No SMTP password needed. Works with Security Defaults ON.</p>
                    <?php if ($graph_configured): ?>
                        <div class="small text-muted">Sender: <code><?php echo e($graph_sender); ?></code></div>
                    <?php endif; ?>
                </div>
            </div>
            <!-- Gmail Status -->
            <div class="col-md-6">
                <div class="custom-table-card p-3 h-100">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="fab fa-google text-danger fs-5"></i>
                        <h6 class="fw-bold text-dark m-0 small">Gmail SMTP</h6>
                        <?php if ($gmail_configured): ?>
                            <span class="badge bg-success ms-auto"><i class="fas fa-check-circle me-1"></i> Ready</span>
                        <?php else: ?>
                            <span class="badge bg-secondary ms-auto"><i class="fas fa-info-circle me-1"></i> Optional</span>
                        <?php endif; ?>
                    </div>
                    <p class="text-muted small mb-1">Requires an <a href="https://myaccount.google.com/apppasswords" target="_blank" class="text-decoration-none">App Password</a>. Set <code>GMAIL_USER</code> and <code>GMAIL_APP_PASSWORD</code> in <code>.env</code>.</p>
                </div>
            </div>
        </div>

        <!-- Graph Config Detail (only if graph is the provider or for reference) -->
        <?php if ($graph_configured): ?>
        <div class="custom-table-card p-4 mb-4">
            <div class="d-flex align-items-center gap-2 mb-3">
                <i class="fab fa-microsoft text-primary fs-5"></i>
                <h5 class="fw-bold text-dark m-0">Current Graph Credentials</h5>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold text-secondary">Tenant ID</label>
                    <div class="form-control form-control-custom bg-light text-muted" style="font-family:monospace;font-size:0.8rem;">
                        <?php echo e(substr($tenant_id, 0, 8) . '••••••••-••••-••••-••••-••••••••' . substr($tenant_id, -4)); ?>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold text-secondary">Client (App) ID</label>
                    <div class="form-control form-control-custom bg-light text-muted" style="font-family:monospace;font-size:0.8rem;">
                        <?php echo e(substr($client_id, 0, 8) . '••••••••-••••-••••-••••-••••••••' . substr($client_id, -4)); ?>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold text-secondary">Sender Mailbox</label>
                    <div class="form-control form-control-custom bg-light" style="font-size:0.9rem;">
                        <i class="fas fa-envelope text-primary me-2"></i><?php echo e($graph_sender); ?>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold text-secondary">Authentication</label>
                    <div class="form-control form-control-custom bg-light" style="font-size:0.9rem;">
                        <span class="badge bg-primary me-1">OAuth 2.0</span> Client Credentials
                    </div>
                </div>
            </div>
            <div class="alert alert-success border-0 mt-3 mb-0 py-2 px-3 small">
                <i class="fas fa-shield-alt me-1"></i>
                Credentials stored securely in <code>.env</code> (git-ignored). No mailbox password is used.
            </div>
        </div>
        <?php endif; ?>

        <!-- Security Checklist -->
        <div class="custom-table-card p-4">
            <h5 class="fw-bold text-dark mb-3"><i class="fas fa-shield-alt text-success me-2"></i> Microsoft 365 Security Checklist</h5>
            <div class="row g-2">
                <div class="col-md-6">
                    <div class="d-flex align-items-center gap-2 p-2 rounded" style="background:#f0fdf4;">
                        <i class="fas fa-check-circle text-success"></i> <span class="small fw-semibold">Security Defaults — Enabled</span>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="d-flex align-items-center gap-2 p-2 rounded" style="background:#f0fdf4;">
                        <i class="fas fa-check-circle text-success"></i> <span class="small fw-semibold">SMTP AUTH (Org-wide) — Disabled</span>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="d-flex align-items-center gap-2 p-2 rounded" style="background:#f0fdf4;">
                        <i class="fas fa-check-circle text-success"></i> <span class="small fw-semibold">Authenticated SMTP (Mailbox) — Disabled</span>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="d-flex align-items-center gap-2 p-2 rounded" style="background:#f0fdf4;">
                        <i class="fas fa-check-circle text-success"></i> <span class="small fw-semibold">Mail.Send Permission — Granted</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Test + Branding -->
    <div class="col-lg-4">

        <!-- Test Connection -->
        <div class="custom-table-card p-4 mb-4">
            <h5 class="fw-bold text-dark mb-3"><i class="fas fa-paper-plane text-teal me-2"></i> Test Connection</h5>
            <p class="text-muted small">Send a test email to verify the selected provider is working.</p>

            <form method="POST">
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="test_email">

                <div class="mb-3">
                    <label class="form-label small fw-semibold text-secondary">Test Recipient Email</label>
                    <input type="email" name="test_email_address" class="form-control form-control-custom" placeholder="e.g. you@gmail.com" required>
                </div>

                <div class="mb-3 small text-muted">
                    <i class="fas fa-info-circle me-1"></i>
                    Will send via: <strong><?php echo $mail_provider === 'graph' ? 'Microsoft Graph API' : 'Gmail SMTP'; ?></strong>
                </div>

                <button type="submit" class="btn btn-outline-secondary w-100 py-2">
                    <i class="fas fa-envelope-open-text me-2"></i> Send Test Email
                </button>
            </form>
        </div>

        <!-- Email Branding -->
        <div class="custom-table-card p-4 mb-4">
            <h5 class="fw-bold text-dark mb-3"><i class="fas fa-paint-brush text-teal me-2"></i> Email Branding</h5>
            
            <!-- Logo Upload -->
            <div class="mb-4">
                <label class="form-label small fw-semibold text-secondary d-flex align-items-center gap-2">
                    <i class="fas fa-image text-primary"></i> Email Logo
                </label>
                <p class="text-muted small mb-2">Upload your logo to appear at the top of all reminder emails.</p>
                
                <?php if ($tpl_logo_path): ?>
                <div class="d-flex align-items-center gap-3 mb-2 p-3 rounded" style="background:#f8fafc;border:1px solid #e2e8f0;">
                    <img src="<?php echo e($tpl_logo_path); ?>" alt="Logo" style="max-height:50px;max-width:120px;object-fit:contain;border-radius:6px;">
                    <div class="flex-grow-1"><span class="badge bg-success"><i class="fas fa-check me-1"></i> Logo Set</span></div>
                    <form method="POST" style="display:inline;">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="action" value="remove_logo">
                        <button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('Remove logo?')"><i class="fas fa-trash-alt"></i></button>
                    </form>
                </div>
                <?php endif; ?>
                
                <form method="POST" enctype="multipart/form-data">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="action" value="upload_logo">
                    <div class="input-group">
                        <input type="file" name="logo_file" class="form-control form-control-custom form-control-sm" accept="image/png,image/jpeg,image/svg+xml,image/webp" required>
                        <button type="submit" class="btn btn-custom-primary btn-sm"><i class="fas fa-upload me-1"></i> Upload</button>
                    </div>
                    <span class="text-muted small">PNG, JPG, SVG, WebP</span>
                </form>
            </div>
            
            <hr>
            
            <!-- Footer Text -->
            <div>
                <label class="form-label small fw-semibold text-secondary d-flex align-items-center gap-2">
                    <i class="fas fa-paragraph text-secondary"></i> Email Footer Text
                </label>
                <p class="text-muted small mb-2">Custom text shown at the bottom of every email.</p>
                
                <form method="POST">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="action" value="save_footer">
                    
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="tpl_footer_enabled" id="footerToggle" <?php echo $tpl_footer_enabled === '1' ? 'checked' : ''; ?>>
                        <label class="form-check-label small" for="footerToggle">Show footer text in emails</label>
                    </div>
                    
                    <div class="mb-2" id="footerTextWrap" <?php echo $tpl_footer_enabled === '1' ? '' : 'style="display:none;"'; ?>>
                        <input type="text" name="tpl_footer_text" class="form-control form-control-custom" placeholder="e.g. © 2025 AADi. All rights reserved." value="<?php echo e($tpl_footer_text); ?>">
                    </div>
                    
                    <button type="submit" class="btn btn-custom-primary btn-sm w-100"><i class="fas fa-save me-1"></i> Save Footer</button>
                </form>
            </div>
        </div>

        <!-- How it works -->
        <div class="custom-table-card p-4">
            <h5 class="fw-bold text-dark mb-3"><i class="fas fa-book text-primary me-2"></i> How It Works</h5>
            <ol class="text-muted small ps-3 mb-0" style="line-height:2;">
                <li>Select your <strong>email provider</strong> (Graph or Gmail)</li>
                <li>Configure credentials in <code>.env</code> file</li>
                <li>Set <strong>Sender Name</strong> — shown to recipients</li>
                <li>Adjust <strong>Batch Size / Delay</strong> to respect rate limits</li>
                <li>Send a <strong>test email</strong> to verify everything works</li>
            </ol>
            <hr class="my-3">
            <div class="small text-muted" style="line-height:1.8;">
                <div><span class="text-secondary">Active Provider:</span> <strong><?php echo $mail_provider === 'graph' ? 'Microsoft Graph API' : 'Gmail SMTP'; ?></strong></div>
                <div><span class="text-secondary">Sender Name:</span> <?php echo e($sender_name); ?></div>
                <div><span class="text-secondary">Batch:</span> <?php echo $batch_size; ?> emails / <?php echo $batch_delay; ?>s delay</div>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('footerToggle')?.addEventListener('change', function() {
    document.getElementById('footerTextWrap').style.display = this.checked ? 'block' : 'none';
});
</script>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>