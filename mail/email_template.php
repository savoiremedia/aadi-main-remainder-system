<?php
// reminder/mail/email_template.php

if (basename($_SERVER['SCRIPT_FILENAME']) == 'email_template.php') {
    exit('Direct access not permitted.');
}

function get_template_settings() {
    global $pdo;
    $tpl = [];
    try {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM reminder_settings WHERE setting_key LIKE 'tpl_%'");
        while ($row = $stmt->fetch()) $tpl[$row['setting_key']] = $row['setting_value'];
    } catch (PDOException $e) {}
    return $tpl;
}

function fill_template($text, $vars) {
    foreach ($vars as $key => $val) {
        $text = str_replace('{{' . $key . '}}', $val, $text);
    }
    return $text;
}

/**
 * Determine interval key based on days remaining
 */
function resolve_interval_key($valid_till_raw) {
    if (empty($valid_till_raw)) return null;
    $expiry = strtotime($valid_till_raw);
    $days   = (int) ceil(($expiry - time()) / 86400);

    if ($days < 0)   return 'expired';
    if ($days <= 1)  return '1day';
    if ($days <= 7)  return '7day';
    if ($days <= 15) return '15day';
    if ($days <= 30) return '30day';
    return null; // outside all windows
}

function build_email_html($body_text, $unsubscribe_url, $tpl) {
    $year     = date('Y');
    $logo_path = $tpl['tpl_logo_path'] ?? '';
    $logo_url  = (!empty($logo_path) && filter_var($logo_path, FILTER_VALIDATE_URL)) ? $logo_path : '';

    $fb_on  = ($tpl['tpl_social_facebook_enabled']  ?? '0') === '1';
    $ig_on  = ($tpl['tpl_social_instagram_enabled'] ?? '0') === '1';
    $ln_on  = ($tpl['tpl_social_linkedin_enabled']  ?? '0') === '1';
    $site_on = ($tpl['tpl_site_enabled']            ?? '0') === '1';
    $fb      = $fb_on   ? htmlspecialchars($tpl['tpl_social_facebook']  ?? '#') : null;
    $ig      = $ig_on   ? htmlspecialchars($tpl['tpl_social_instagram'] ?? '#') : null;
    $ln      = $ln_on   ? htmlspecialchars($tpl['tpl_social_linkedin']  ?? '#') : null;
    $site_url   = $site_on ? htmlspecialchars($tpl['tpl_site_url']   ?? '') : null;
    $site_label = $site_on ? htmlspecialchars($tpl['tpl_site_label'] ?? 'Visit our website') : null;
    $has_social = $fb || $ig || $ln;

    $footer_text = ($tpl['tpl_footer_enabled'] ?? '0') === '1' ? ($tpl['tpl_footer_text'] ?? '') : '';

    // Body rendering
    // Quill outputs each line as <p>...</p> and blank lines as <p><br></p>.
    // We treat <p><br></p> as a paragraph spacer (16px gap) and normal <p> as tight lines (4px gap).
    $body_text = trim($body_text);
    if (preg_match('/<(p|div|ul|ol|table|h[1-6])[\s>]/i', $body_text)) {
        // Replace Quill blank-line markers with a sentinel
        $body_html = preg_replace('/<p[^>]*>\s*(<br\s*\/?>)?\s*<\/p>/i', '<p style="margin:0 0 14px 0;padding:0;line-height:1.75;font-size:1px;">&nbsp;</p>', $body_text);
        // All other <p> tags get tight spacing
        $body_html = preg_replace('/<p(?![^>]*font-size:1px)([^>]*)>/i', '<p$1 style="margin:0 0 4px 0;padding:0;line-height:1.75;">', $body_html);
    } else {
        $paragraphs = preg_split('/\n{2,}/', $body_text);
        $body_html = '';
        foreach ($paragraphs as $p) {
            $p = trim($p);
            if (!empty($p)) {
                $body_html .= '<p style="margin:0 0 4px 0;padding:0;line-height:1.75;">' . nl2br(htmlspecialchars($p)) . '</p>';
            }
        }
    }

    return '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; background-color: #f4f6f9; margin: 0; padding: 0; color: #1e293b; }
        table, td { border-collapse: collapse; mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
        img { border: 0; height: auto; line-height: 100%; outline: none; text-decoration: none; }
        .wrapper { width: 100%; background-color: #f4f6f9; padding: 30px 0; }
        .main { background-color: #ffffff; margin: 0 auto; width: 100%; max-width: 600px; }
        .header-banner { background-color: #e8f0fe; padding: 28px 40px; text-align: left; border-bottom: 2px solid #c7d2fe; }
        .content { padding: 36px 40px 28px; font-size: 15px; line-height: 1.75; color: #1e293b; }
        .content p { margin: 0 0 4px 0; line-height: 1.75; }
        .regards-wrap { margin-top: 24px; padding-top: 16px; border-top: 1px solid #f1f5f9; font-size: 14px; line-height: 1.8; }
        .footer-table { background-color: #f8fafc; padding: 28px 40px 20px; font-size: 12px; color: #64748b; border-top: 1px solid #e2e8f0; }
        .site-btn { display: inline-block; padding: 10px 24px; background-color: #0f172a; color: #ffffff !important; font-size: 13px; font-weight: 600; text-decoration: none; border-radius: 6px; }
        .unsub-link { color: #94a3b8; text-decoration: underline; }
        @media only screen and (max-width: 480px) {
            .header-banner { padding: 20px; }
            .content { padding: 24px 20px; }
            .footer-table { padding: 20px; }
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <table class="main" align="center" cellpadding="0" cellspacing="0" border="0" role="presentation">
            <tr>
                <td class="header-banner">
                    ' . (!empty($logo_url) ? '<img src="' . $logo_url . '" alt="AADi" style="height:auto;max-height:70px;width:auto;max-width:180px;object-fit:contain;">' : '<span style="font-size:22px;font-weight:700;color:#1e293b;">AADi</span>') . '
                </td>
            </tr>
            <tr>
                <td class="content">
                    ' . $body_html . '
                    <div class="regards-wrap">
                        <p style="margin:0 0 2px 0;">Warm regards,</p>
                        <p style="margin:0;font-weight:600;color:#0f172a;">AADi Team</p>
                    </div>
                </td>
            </tr>
            <tr>
                <td class="footer-table">
                    ' . (($has_social || $site_url) ? '
                    <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation" style="margin-bottom:16px;">
                        <tr>
                            ' . ($has_social ? '<td align="left" valign="middle">
                                <div style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;color:#94a3b8;margin-bottom:8px;">Follow us</div>
                                ' . ($fb ? '<a href="' . $fb . '" style="display:inline-block;margin-right:10px;" target="_blank"><img src="https://cdn-icons-png.flaticon.com/32/733/733547.png" width="20" height="20" alt="Facebook"></a>' : '') . '
                                ' . ($ig ? '<a href="' . $ig . '" style="display:inline-block;margin-right:10px;" target="_blank"><img src="https://cdn-icons-png.flaticon.com/32/2111/2111463.png" width="20" height="20" alt="Instagram"></a>' : '') . '
                                ' . ($ln ? '<a href="' . $ln . '" style="display:inline-block;margin-right:10px;" target="_blank"><img src="https://cdn-icons-png.flaticon.com/32/3536/3536505.png" width="20" height="20" alt="LinkedIn"></a>' : '') . '
                            </td>' : '') . '
                            ' . ($site_url ? '<td align="right" valign="middle">
                                <a href="' . $site_url . '" class="site-btn" target="_blank">' . $site_label . ' &rarr;</a>
                            </td>' : '') . '
                        </tr>
                    </table>' : '') . '
                    ' . ($footer_text ? '<div style="margin-bottom:12px;text-align:center;font-size:11px;color:#94a3b8;">' . htmlspecialchars($footer_text) . '</div>' : '') . '
                    <div style="text-align:center;font-size:11px;color:#94a3b8;border-top:1px solid #e2e8f0;padding-top:14px;">
                        &copy; ' . $year . ' AADi. All rights reserved.<br>
                        <a href="' . htmlspecialchars($unsubscribe_url) . '" class="unsub-link">Unsubscribe from these emails</a>
                    </div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>';
}

/**
 * Shared vars builder
 */
function _build_template_vars($member_name, $membership_id, $valid_till_raw, $email, $phone_no, $membership_plan) {
    $expiry     = !empty($valid_till_raw) ? strtotime($valid_till_raw) : null;
    $days_left  = $expiry ? (int) ceil(($expiry - time()) / 86400) : 0;
    $first_name = trim(preg_replace('/^(dr\.|dr|mr\.|mr|mrs\.|mrs|ms\.|ms|prof\.|prof)\s+/i', '', $member_name));
    $first_name = explode(' ', $first_name)[0];
    return [
        'first_name'      => $first_name,
        'full_name'       => $member_name,
        'membership_id'   => $membership_id,
        'membership_plan' => $membership_plan,
        'valid_till'      => $expiry ? date('d M, Y', $expiry) : '—',
        'days_remaining'  => $days_left > 0 ? $days_left : '0',
        'phone_no'        => $phone_no ?: '—',
        'contact_id'      => $phone_no ?: '—',
        'email'           => $email,
    ];
}

/**
 * Build email for active reminder intervals (30d, 15d, 7d, 1d)
 */
function build_member_email($member_name, $membership_id, $valid_till_raw, $email, $phone_no, $unsubscribe_url, $membership_plan = 'Annual Membership') {
    $tpl         = get_template_settings();
    $vars        = _build_template_vars($member_name, $membership_id, $valid_till_raw, $email, $phone_no, $membership_plan);
    $subject_raw = $tpl['tpl_single_subject'] ?? 'AADi Membership Reminder – {{membership_id}}';
    $body_raw    = $tpl['tpl_single_body']    ?? '';
    return [
        'subject' => strip_tags(fill_template($subject_raw, $vars)),
        'html'    => build_email_html(fill_template($body_raw, $vars), $unsubscribe_url, $tpl),
    ];
}

/**
 * Build email for expired interval — uses separate expired template
 */
function build_member_email_expired($member_name, $membership_id, $valid_till_raw, $email, $phone_no, $unsubscribe_url, $membership_plan = 'Annual Membership') {
    $tpl         = get_template_settings();
    $vars        = _build_template_vars($member_name, $membership_id, $valid_till_raw, $email, $phone_no, $membership_plan);
    $subject_raw = $tpl['tpl_expired_subject'] ?? 'AADi Membership Expired – {{membership_id}}';
    $body_raw    = $tpl['tpl_expired_body']    ?? '';
    return [
        'subject' => strip_tags(fill_template($subject_raw, $vars)),
        'html'    => build_email_html(fill_template($body_raw, $vars), $unsubscribe_url, $tpl),
    ];
}

/**
 * AJAX preview endpoint
 */
function ajax_preview_email(): void {
    header('Content-Type: application/json');
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid input']);
        return;
    }

    $subject = $input['subject'] ?? '';
    $body    = $input['body']    ?? '';

    $vars = [
        'first_name'      => 'Rajesh',
        'full_name'       => 'Dr. Rajesh Sharma',
        'membership_id'   => 'AADi-2024-0042',
        'membership_plan' => 'Annual Membership',
        'valid_till'      => '15 Aug, 2026',
        'days_remaining'  => '30',
        'phone_no'        => '+91 98765 43210',
        'contact_id'      => '+91 98765 43210',
        'email'           => 'doctor@example.com',
    ];

    $tpl = get_template_settings();
    if (isset($input['social'])) {
        foreach ($input['social'] as $k => $v) {
            $tpl['tpl_' . $k] = $v;
        }
    }

    echo json_encode([
        'subject' => strip_tags(fill_template($subject, $vars)),
        'html'    => build_email_html(fill_template($body, $vars), '#', $tpl),
    ]);
}
