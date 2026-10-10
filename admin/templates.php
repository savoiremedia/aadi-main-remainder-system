<?php
// reminder/admin/templates.php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../mail/email_template.php';

// AJAX preview endpoint
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
    && $_SERVER['REQUEST_METHOD'] === 'POST'
    && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    ajax_preview_email();
    exit;
}

// Seed defaults
try {
    $pdo->exec("INSERT INTO reminder_settings (setting_key, setting_value) VALUES
        ('tpl_single_subject',  'AADi Membership Reminder \u2013 {{membership_id}}'),
        ('tpl_single_body',     ''),
        ('tpl_expired_subject', 'AADi Membership Expired \u2013 {{membership_id}}'),
        ('tpl_expired_body',    '')
        ON CONFLICT (setting_key) DO NOTHING");
} catch (PDOException $e) {}

// Load settings
$tpl = [];
try {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM reminder_settings WHERE setting_key LIKE 'tpl_%'");
    while ($row = $stmt->fetch()) $tpl[$row['setting_key']] = $row['setting_value'];
} catch (PDOException $e) {}

// Save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_template') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_error'] = 'CSRF validation failed.';
    } else {
        try {
            $upsert = $pdo->prepare("INSERT INTO reminder_settings (setting_key, setting_value) VALUES (?,?) ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value");

            $subject = trim($_POST['tpl_single_subject'] ?? '');
            $body    = trim($_POST['tpl_single_body']    ?? '');
            $upsert->execute(['tpl_single_subject', $subject]);
            $upsert->execute(['tpl_single_body',    $body]);

            $exp_subject = trim($_POST['tpl_expired_subject'] ?? '');
            $exp_body    = trim($_POST['tpl_expired_body']    ?? '');
            $upsert->execute(['tpl_expired_subject', $exp_subject]);
            $upsert->execute(['tpl_expired_body',    $exp_body]);

            $tpl['tpl_expired_subject'] = $exp_subject;
            $tpl['tpl_expired_body']    = $exp_body;

            // Social settings
            $social_fields = [
                'tpl_social_facebook', 'tpl_social_instagram', 'tpl_social_linkedin',
                'tpl_site_url', 'tpl_site_label',
            ];
            foreach (['tpl_social_facebook_enabled','tpl_social_instagram_enabled','tpl_social_linkedin_enabled','tpl_site_enabled'] as $ck) {
                $_POST[$ck] = isset($_POST[$ck]) ? '1' : '0';
                $upsert->execute([$ck, $_POST[$ck]]);
            }
            foreach ($social_fields as $f) {
                $upsert->execute([$f, trim($_POST[$f] ?? '')]);
            }

            $tpl['tpl_single_subject'] = $subject;
            $tpl['tpl_single_body']    = $body;
            $_SESSION['flash_success'] = 'Template saved successfully!';
        } catch (PDOException $e) {
            $_SESSION['flash_error'] = 'Error saving: ' . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../includes/header.php';

$tpl_subject = $tpl['tpl_single_subject'] ?? 'AADi Membership Reminder – {{membership_id}}';
$tpl_body    = $tpl['tpl_single_body']    ?? '';

$available_fields = ['first_name','full_name','membership_id','membership_plan','valid_till','days_remaining','contact_id','email'];

$socials = [
    'facebook'  => ['icon' => 'fab fa-facebook',  'color' => 'text-primary', 'label' => 'Facebook'],
    'instagram' => ['icon' => 'fab fa-instagram', 'color' => 'text-danger',  'label' => 'Instagram'],
    'linkedin'  => ['icon' => 'fab fa-linkedin',  'color' => 'text-info',    'label' => 'LinkedIn'],
];
?>

<link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
<script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>

<style>
.ql-editor { min-height: 280px; font-size: 0.95rem; line-height: 1.7; }
.ql-editor.ql-blank::before { color: #94a3b8 !important; font-style: normal; }
.ql-toolbar { border-radius: 8px 8px 0 0 !important; background: #f8fafc !important; }
.ql-container { border-radius: 0 0 8px 8px !important; font-family: 'Segoe UI', sans-serif; }
.body-quill-wrapper { border: 1.5px solid #e2e8f0; border-radius: 8px; transition: border-color 0.15s; }
.body-quill-wrapper:focus-within { border-color: #0d9488; box-shadow: 0 0 0 3px rgba(13,148,136,0.12); }
.tag-chip { display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:20px;background:#eef2ff;border:1px solid #c7d2fe;font-size:0.78rem;font-weight:600;color:#4338ca;cursor:pointer;transition:background 0.15s;font-family:monospace; }
.tag-chip:hover { background:#c7d2fe; }
</style>

<div class="dash-header d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h2 class="fw-bold text-dark m-0"><i class="fas fa-envelope-open-text text-teal me-2"></i>Email Template</h2>
        <p class="text-muted small mb-0 mt-1">Single dynamic template used for all reminder emails. Use variables to personalise content.</p>
    </div>
</div>

<form method="POST" id="templateForm">
    <?php csrf_field(); ?>
    <input type="hidden" name="action" value="save_template">

    <div class="row g-4">
        <div class="col-lg-8">

            <!-- Active Template Editor -->
            <div class="custom-table-card p-4 mb-4">
                <h5 class="fw-bold text-dark mb-4"><i class="fas fa-edit text-teal me-2"></i>Reminder Template <span class="badge bg-primary ms-2" style="font-size:0.7rem;">30d / 15d / 7d / 1d</span></h5>

                <!-- Subject -->
                <div class="mb-4">
                    <label class="form-label small fw-semibold text-secondary">Email Subject</label>
                    <input type="text" name="tpl_single_subject" id="subjectInput"
                           class="form-control form-control-custom"
                           value="<?php echo e($tpl_subject); ?>"
                           placeholder="e.g. AADi Membership Reminder – {{membership_id}}" required>
                    <div class="mt-2 d-flex flex-wrap gap-1">
                        <?php foreach (['membership_id','days_remaining','valid_till','first_name'] as $f): ?>
                        <span class="tag-chip" onclick="insertIntoSubject('{{<?php echo $f; ?>}}')">{{<?php echo $f; ?>}}</span>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Body -->
                <div class="mb-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <label class="form-label small fw-semibold text-secondary mb-0">Email Body</label>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="btnPreview">
                            <i class="fas fa-eye me-1"></i> Preview
                        </button>
                    </div>
                    <div class="body-quill-wrapper">
                        <div id="bodyEditor" data-html="<?php echo e($tpl_body); ?>"></div>
                    </div>
                    <textarea name="tpl_single_body" id="bodyHidden" class="d-none"><?php echo e($tpl_body); ?></textarea>

                    <!-- Variable chips -->
                    <div class="mt-2 d-flex flex-wrap gap-1">
                        <?php foreach ($available_fields as $f): ?>
                        <span class="tag-chip" onclick="insertIntoBody('{{<?php echo $f; ?>}}')">{{<?php echo $f; ?>}}</span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Expired Template Editor -->
            <div class="custom-table-card p-4 mb-4">
                <h5 class="fw-bold text-dark mb-4"><i class="fas fa-edit text-danger me-2"></i>Expired Template <span class="badge bg-danger ms-2" style="font-size:0.7rem;">Post-Expiry</span></h5>
                <p class="text-muted small mb-3">Sent when a member's membership has already expired. Use past tense — e.g. "your membership <strong>has expired</strong>".</p>

                <!-- Expired Subject -->
                <div class="mb-4">
                    <label class="form-label small fw-semibold text-secondary">Email Subject</label>
                    <input type="text" name="tpl_expired_subject" id="expiredSubjectInput"
                           class="form-control form-control-custom"
                           value="<?php echo e($tpl['tpl_expired_subject'] ?? 'AADi Membership Expired – {{membership_id}}'); ?>"
                           placeholder="e.g. Your AADi Membership Has Expired – {{membership_id}}">
                    <div class="mt-2 d-flex flex-wrap gap-1">
                        <?php foreach (['membership_id','valid_till','first_name'] as $f): ?>
                        <span class="tag-chip" onclick="insertIntoExpiredSubject('{{<?php echo $f; ?>}}')">{{<?php echo $f; ?>}}</span>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Expired Body -->
                <div class="mb-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <label class="form-label small fw-semibold text-secondary mb-0">Email Body</label>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="btnExpiredPreview">
                            <i class="fas fa-eye me-1"></i> Preview
                        </button>
                    </div>
                    <div class="body-quill-wrapper">
                        <div id="expiredBodyEditor" data-html="<?php echo e($tpl['tpl_expired_body'] ?? ''); ?>"></div>
                    </div>
                    <textarea name="tpl_expired_body" id="expiredBodyHidden" class="d-none"><?php echo e($tpl['tpl_expired_body'] ?? ''); ?></textarea>
                    <div class="mt-2 d-flex flex-wrap gap-1">
                        <?php foreach ($available_fields as $f): ?>
                        <span class="tag-chip" onclick="insertIntoExpiredBody('{{<?php echo $f; ?>}}')">{{<?php echo $f; ?>}}</span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Social Links -->
            <div class="custom-table-card p-4 mb-4">
                <h5 class="fw-bold text-dark mb-3"><i class="fas fa-share-alt text-info me-2"></i>Social Media Links <span class="text-muted fw-normal small">(shown in all email footers)</span></h5>
                <div class="row g-3">
                    <?php foreach ($socials as $key => $s):
                        $enabled = ($tpl["tpl_social_{$key}_enabled"] ?? '0') === '1';
                    ?>
                    <div class="col-md-4">
                        <div class="custom-table-card p-3 h-100">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <label class="fw-semibold small mb-0"><i class="<?php echo $s['icon']; ?> <?php echo $s['color']; ?> me-1"></i><?php echo $s['label']; ?></label>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input social-toggle" type="checkbox"
                                           name="tpl_social_<?php echo $key; ?>_enabled"
                                           data-target="url_<?php echo $key; ?>"
                                           <?php echo $enabled ? 'checked' : ''; ?>>
                                </div>
                            </div>
                            <div id="url_<?php echo $key; ?>" <?php echo $enabled ? '' : 'style="display:none;"'; ?>>
                                <input type="text" name="tpl_social_<?php echo $key; ?>"
                                       class="form-control form-control-custom form-control-sm"
                                       placeholder="https://"
                                       value="<?php echo e($tpl["tpl_social_{$key}"] ?? ''); ?>">
                            </div>
                            <div id="url_<?php echo $key; ?>_off" <?php echo $enabled ? 'style="display:none;"' : ''; ?>>
                                <span class="text-muted small">Hidden from emails</span>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>

                    <!-- Site Button -->
                    <?php $site_enabled = ($tpl['tpl_site_enabled'] ?? '0') === '1'; ?>
                    <div class="col-12">
                        <div class="custom-table-card p-3">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <label class="fw-semibold small mb-0"><i class="fas fa-external-link-alt text-secondary me-1"></i> Website Button</label>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input social-toggle" type="checkbox"
                                           name="tpl_site_enabled"
                                           data-target="url_site"
                                           <?php echo $site_enabled ? 'checked' : ''; ?>>
                                </div>
                            </div>
                            <div id="url_site" <?php echo $site_enabled ? '' : 'style="display:none;"'; ?>>
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <input type="text" name="tpl_site_url" class="form-control form-control-custom form-control-sm"
                                               placeholder="https://yoursite.com"
                                               value="<?php echo e($tpl['tpl_site_url'] ?? ''); ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <input type="text" name="tpl_site_label" class="form-control form-control-custom form-control-sm"
                                               placeholder="Button label"
                                               value="<?php echo e($tpl['tpl_site_label'] ?? 'Visit our website'); ?>">
                                    </div>
                                </div>
                            </div>
                            <div id="url_site_off" <?php echo $site_enabled ? 'style="display:none;"' : ''; ?>>
                                <span class="text-muted small">Hidden from emails</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-custom-primary px-4 py-2" onclick="syncEditor()">
                <i class="fas fa-save me-2"></i> Save Template
            </button>
        </div>

        <!-- Right: Variables Reference -->
        <div class="col-lg-4">
            <div class="custom-table-card p-4 mb-4">
                <h5 class="fw-bold text-dark mb-3"><i class="fas fa-code text-secondary me-2"></i>Available Variables</h5>
                <p class="text-muted small mb-3">Click to insert into body, or copy and paste into subject.</p>
                <div class="d-flex flex-column gap-2">
                    <?php
                    $var_desc = [
                        'first_name'      => 'First name of member',
                        'full_name'       => 'Full name with title',
                        'membership_id'   => 'Membership ID',
                        'membership_plan' => 'Annual or Lifetime',
                        'valid_till'      => 'Expiry date (formatted)',
                        'days_remaining'  => 'Days left till expiry',
                        'contact_id'      => 'Contact ID',
                        'email'           => 'Member email address',
                    ];
                    foreach ($available_fields as $f):
                    ?>
                    <div class="d-flex align-items-center justify-content-between p-2 rounded" style="background:#f8fafc;border:1px solid #e2e8f0;">
                        <div>
                            <code class="text-teal fw-bold" style="font-size:0.8rem;">{{<?php echo $f; ?>}}</code>
                            <div class="text-muted" style="font-size:0.72rem;"><?php echo $var_desc[$f]; ?></div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size:0.72rem;"
                                onclick="insertIntoBody('{{<?php echo $f; ?>}}')">Insert</button>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Demo Template Reference -->
            <div class="custom-table-card p-4">
                <h5 class="fw-bold text-dark mb-3"><i class="fas fa-lightbulb text-warning me-2"></i>Demo Template</h5>
                <p class="text-muted small mb-2">Reference content from the official AADi reminder template:</p>
                <div class="p-3 rounded small" style="background:#f8fafc;border:1px solid #e2e8f0;line-height:1.8;font-size:0.8rem;color:#475569;">
                    Dear Dr. <code>{{first_name}}</code>,<br><br>
                    This is a reminder that your AADi membership is due for renewal on <code>{{valid_till}}</code>.<br><br>
                    <strong>Membership Type:</strong> <code>{{membership_plan}}</code><br><br>
                    Kindly complete your renewal before the expiry date...<br><br>
                    <strong>Bank:</strong> HDFC Bank<br>
                    <strong>A/C:</strong> 50200112088389<br>
                    <strong>IFSC:</strong> HDFC0001752<br><br>
                    Contact: Dr. Mili Sinha – 9971638622<br>
                    👉 https://www.theaadi.org
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Preview Modal -->
<div class="modal fade" id="previewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <div>
                    <h5 class="modal-title fw-bold mb-0"><i class="fas fa-eye text-secondary me-2"></i>Email Preview</h5>
                    <small class="text-muted" id="previewSubjectLine"></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <iframe id="previewFrame" style="width:100%;height:600px;border:none;"></iframe>
            </div>
        </div>
    </div>
</div>

<script>
let bodyQuill;
let expiredQuill;

document.addEventListener('DOMContentLoaded', function() {
    // Init Quill body editor
    const bodyDiv = document.getElementById('bodyEditor');
    const html = bodyDiv.dataset.html || '';

    bodyQuill = new Quill(bodyDiv, {
        theme: 'snow',
        placeholder: 'Write your email body here. Use variable chips above to insert dynamic content...',
        modules: { toolbar: [
                [{ font: [] }, { size: ['small', false, 'large', 'huge'] }],
                ['bold', 'italic', 'underline', 'strike'],
                [{ color: ['#000000','#e60000','#ff9900','#ffff00','#008a00','#0066cc','#9933ff','#ffffff','#facccc','#ffebcc','#ffffcc','#cce8cc','#cce0f5','#ebd6ff','#bbbbbb','#f06666','#ffc266','#ffff66','#66b966','#66a3e0','#c285ff','#888888','#a10000','#b26b00','#b2b200','#006100','#0047b2','#6b24b2','#444444','#5c0000','#663d00','#666600','#003700','#002966','#3d1466'] }, { background: ['#000000','#e60000','#ff9900','#ffff00','#008a00','#0066cc','#9933ff','#ffffff','#facccc','#ffebcc','#ffffcc','#cce8cc','#cce0f5','#ebd6ff','#bbbbbb','#f06666','#ffc266','#ffff66','#66b966','#66a3e0','#c285ff','#888888','#a10000','#b26b00','#b2b200','#006100','#0047b2','#6b24b2','#444444','#5c0000','#663d00','#666600','#003700','#002966','#3d1466'] }],
                [{ align: [] }],
                [{ list: 'ordered' }, { list: 'bullet' }],
                [{ indent: '-1' }, { indent: '+1' }],
                ['blockquote', 'link'],
                ['clean']
            ]
        }
    });
    bodyQuill.root.innerHTML = html;
    bodyQuill.on('text-change', function() {
        document.getElementById('bodyHidden').value = bodyQuill.root.innerHTML;
    });

    // Init Quill expired body editor
    const expiredDiv = document.getElementById('expiredBodyEditor');
    expiredQuill = new Quill(expiredDiv, {
        theme: 'snow',
        placeholder: 'Write your expired membership email body here...',
        modules: { toolbar: [
                [{ font: [] }, { size: ['small', false, 'large', 'huge'] }],
                ['bold', 'italic', 'underline', 'strike'],
                [{ color: ['#000000','#e60000','#ff9900','#ffff00','#008a00','#0066cc','#9933ff','#ffffff','#facccc','#ffebcc','#ffffcc','#cce8cc','#cce0f5','#ebd6ff','#bbbbbb','#f06666','#ffc266','#ffff66','#66b966','#66a3e0','#c285ff','#888888','#a10000','#b26b00','#b2b200','#006100','#0047b2','#6b24b2','#444444','#5c0000','#663d00','#666600','#003700','#002966','#3d1466'] }, { background: ['#000000','#e60000','#ff9900','#ffff00','#008a00','#0066cc','#9933ff','#ffffff','#facccc','#ffebcc','#ffffcc','#cce8cc','#cce0f5','#ebd6ff','#bbbbbb','#f06666','#ffc266','#ffff66','#66b966','#66a3e0','#c285ff','#888888','#a10000','#b26b00','#b2b200','#006100','#0047b2','#6b24b2','#444444','#5c0000','#663d00','#666600','#003700','#002966','#3d1466'] }],
                [{ align: [] }],
                [{ list: 'ordered' }, { list: 'bullet' }],
                [{ indent: '-1' }, { indent: '+1' }],
                ['blockquote', 'link'],
                ['clean']
            ]
        }
    });
    expiredQuill.root.innerHTML = expiredDiv.dataset.html || '';
    expiredQuill.on('text-change', function() {
        document.getElementById('expiredBodyHidden').value = expiredQuill.root.innerHTML;
    });

    // Social toggles
    document.querySelectorAll('.social-toggle').forEach(function(toggle) {
        toggle.addEventListener('change', function() {
            const target = this.getAttribute('data-target');
            document.getElementById(target).style.display          = this.checked ? '' : 'none';
            document.getElementById(target + '_off').style.display = this.checked ? 'none' : '';
        });
    });

    // Preview
    document.getElementById('btnPreview').addEventListener('click', function() {
        const subject = document.getElementById('subjectInput').value;
        const body    = document.getElementById('bodyHidden').value;

        const payload = {
            subject, body,
            social: {
                social_facebook_enabled:  document.querySelector('[name="tpl_social_facebook_enabled"]').checked  ? '1' : '0',
                social_instagram_enabled: document.querySelector('[name="tpl_social_instagram_enabled"]').checked ? '1' : '0',
                social_linkedin_enabled:  document.querySelector('[name="tpl_social_linkedin_enabled"]').checked  ? '1' : '0',
                social_facebook:  document.querySelector('[name="tpl_social_facebook"]')?.value  || '',
                social_instagram: document.querySelector('[name="tpl_social_instagram"]')?.value || '',
                social_linkedin:  document.querySelector('[name="tpl_social_linkedin"]')?.value  || '',
                site_enabled: document.querySelector('[name="tpl_site_enabled"]').checked ? '1' : '0',
                site_url:     document.querySelector('[name="tpl_site_url"]')?.value   || '',
                site_label:   document.querySelector('[name="tpl_site_label"]')?.value || 'Visit our website',
            }
        };

        const frame = document.getElementById('previewFrame');
        frame.srcdoc = '<div style="padding:40px;text-align:center;font-family:sans-serif;color:#64748b;">Loading preview...</div>';

        fetch(window.location.href, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(payload),
        })
        .then(res => res.json())
        .then(data => {
            if (data.error) { frame.srcdoc = `<p style="color:red;padding:20px;">${data.error}</p>`; return; }
            document.getElementById('previewSubjectLine').innerText = 'Subject: ' + data.subject;
            frame.srcdoc = data.html;
            if (!window._previewModal) {
                window._previewModal = new bootstrap.Modal(document.getElementById('previewModal'), { backdrop: true, keyboard: true });
                document.getElementById('previewModal').addEventListener('hidden.bs.modal', function() {
                    // force cleanup any stuck backdrop
                    document.querySelectorAll('.modal-backdrop').forEach(el => el.remove());
                    document.body.classList.remove('modal-open');
                    document.body.style.removeProperty('overflow');
                    document.body.style.removeProperty('padding-right');
                });
            }
            window._previewModal.show();
        })
        .catch(err => { frame.srcdoc = `<p style="color:red;padding:20px;">Error: ${err.message}</p>`; });
    });

    // Expired preview
    document.getElementById('btnExpiredPreview').addEventListener('click', function() {
        const subject = document.getElementById('expiredSubjectInput').value;
        const body    = document.getElementById('expiredBodyHidden').value;
        const payload = {
            subject, body, expired: true,
            social: {
                social_facebook_enabled:  document.querySelector('[name="tpl_social_facebook_enabled"]').checked  ? '1' : '0',
                social_instagram_enabled: document.querySelector('[name="tpl_social_instagram_enabled"]').checked ? '1' : '0',
                social_linkedin_enabled:  document.querySelector('[name="tpl_social_linkedin_enabled"]').checked  ? '1' : '0',
                social_facebook:  document.querySelector('[name="tpl_social_facebook"]')?.value  || '',
                social_instagram: document.querySelector('[name="tpl_social_instagram"]')?.value || '',
                social_linkedin:  document.querySelector('[name="tpl_social_linkedin"]')?.value  || '',
                site_enabled: document.querySelector('[name="tpl_site_enabled"]').checked ? '1' : '0',
                site_url:     document.querySelector('[name="tpl_site_url"]')?.value   || '',
                site_label:   document.querySelector('[name="tpl_site_label"]')?.value || 'Visit our website',
            }
        };
        const frame = document.getElementById('previewFrame');
        frame.srcdoc = '<div style="padding:40px;text-align:center;font-family:sans-serif;color:#64748b;">Loading preview...</div>';
        fetch(window.location.href, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(payload),
        })
        .then(res => res.json())
        .then(data => {
            if (data.error) { frame.srcdoc = `<p style="color:red;padding:20px;">${data.error}</p>`; return; }
            document.getElementById('previewSubjectLine').innerText = 'Subject: ' + data.subject;
            frame.srcdoc = data.html;
            window._previewModal = window._previewModal || new bootstrap.Modal(document.getElementById('previewModal'));
            window._previewModal.show();
        })
        .catch(err => { frame.srcdoc = `<p style="color:red;padding:20px;">Error: ${err.message}</p>`; });
    });
});

function insertIntoBody(tag) {
    if (!bodyQuill) return;
    const range = bodyQuill.getSelection(true) || { index: bodyQuill.getLength() - 1 };
    bodyQuill.insertText(range.index, tag, 'user');
    bodyQuill.setSelection(range.index + tag.length, 0);
    bodyQuill.focus();
    document.getElementById('bodyHidden').value = bodyQuill.root.innerHTML;
}

function insertIntoSubject(tag) {
    const input = document.getElementById('subjectInput');
    const start = input.selectionStart;
    const end   = input.selectionEnd;
    input.value = input.value.substring(0, start) + tag + input.value.substring(end);
    input.selectionStart = input.selectionEnd = start + tag.length;
    input.focus();
}

function syncEditor() {
    document.getElementById('bodyHidden').value = bodyQuill.root.innerHTML;
    document.getElementById('expiredBodyHidden').value = expiredQuill.root.innerHTML;
    return true;
}

function insertIntoExpiredBody(tag) {
    if (!expiredQuill) return;
    const range = expiredQuill.getSelection(true) || { index: expiredQuill.getLength() - 1 };
    expiredQuill.insertText(range.index, tag, 'user');
    expiredQuill.setSelection(range.index + tag.length, 0);
    expiredQuill.focus();
    document.getElementById('expiredBodyHidden').value = expiredQuill.root.innerHTML;
}

function insertIntoExpiredSubject(tag) {
    const input = document.getElementById('expiredSubjectInput');
    const start = input.selectionStart;
    const end   = input.selectionEnd;
    input.value = input.value.substring(0, start) + tag + input.value.substring(end);
    input.selectionStart = input.selectionEnd = start + tag.length;
    input.focus();
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
