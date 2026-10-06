<?php
// reminder/mail/send_mail.php

if (basename($_SERVER['SCRIPT_FILENAME']) == 'send_mail.php') {
    exit('Direct access not permitted.');
}

// Load Composer autoloader
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/GraphMailer.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

/**
 * Send email — routes to Microsoft Graph or Gmail SMTP
 * based on the `mail_provider` setting in reminder_settings DB table.
 * Includes auto-retry on transient failures (3 attempts).
 *
 * @param string     $to              Recipient email address
 * @param string     $subject         Email subject
 * @param string     $body            HTML email body
 * @param array|null $custom_settings Override settings (used for test sends)
 * @return bool|string True on success, error message string on failure
 */
function send_mail($to, $subject, $body, $custom_settings = null) {

    // Use DB settings unless custom overrides are provided
    global $app_settings;
    $provider     = $custom_settings['provider']     ?? ($app_settings['mail_provider'] ?? 'graph');
    $sender_name  = $custom_settings['sender_name']  ?? ($app_settings['sender_name']  ?? 'AADi Team');
    $sender_email = $custom_settings['sender_email'] ?? ($app_settings['sender_email'] ?? '');

    // ── Microsoft Graph ──────────────────────────────────────────────────────
    if ($provider === 'graph') {
        // GraphMailer reads sender_name from the payload; pass it via env
        if (!empty($sender_name)) {
            // GraphMailer uses $_ENV['GRAPH_SENDER_NAME']; ensure it's set
            if (empty($_ENV['GRAPH_SENDER_NAME'])) {
                $_ENV['GRAPH_SENDER_NAME'] = $sender_name;
            }
        }
        return send_mail_graph($to, $subject, $body);
    }

    // ── Gmail SMTP (requires GMAIL_USER + GMAIL_APP_PASSWORD in .env) ────────
    if ($provider === 'gmail') {
        $gmail_user = $_ENV['GMAIL_USER'] ?? '';
        $gmail_pass = $_ENV['GMAIL_APP_PASSWORD'] ?? '';
        if (empty($gmail_user) || empty($gmail_pass)) {
            return 'Gmail SMTP is selected but GMAIL_USER or GMAIL_APP_PASSWORD is not set in .env';
        }
        $custom_settings = [
            'smtp_host'       => 'smtp.gmail.com',
            'smtp_port'       => '587',
            'smtp_username'   => $gmail_user,
            'smtp_password'   => $gmail_pass,
            'smtp_encryption' => 'tls',
            'sender_name'     => $sender_name,
            'sender_email'    => $gmail_user,
        ];
    } else {
        // Fallback: try generic SMTP from settings (shouldn't happen with Graph/Gmail only config)
        $custom_settings = $custom_settings ?: [];
    }

    // ── PHPMailer SMTP ───────────────────────────────────────────────────────
    $settings    = $custom_settings ?: [];
    $host        = $settings['smtp_host']       ?? '';
    $port        = $settings['smtp_port']       ?? '';
    $user        = $settings['smtp_username']   ?? '';
    $pass        = $settings['smtp_password']   ?? '';
    $encryption  = $settings['smtp_encryption'] ?? 'tls';

    if (empty($host) || empty($port)) {
        return 'SMTP server configurations are missing.';
    }

    $maxRetries = 3;
    $lastError  = '';

    for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
        $mail      = new PHPMailer(true);
        $debug_log = '';

        try {
            $mail->isSMTP();
            $mail->Host    = $host;
            $mail->Port    = (int)$port;
            $mail->Timeout = 10;

            $mail->SMTPDebug  = SMTP::DEBUG_SERVER;
            $mail->Debugoutput = function($str, $level) use (&$debug_log) {
                $debug_log .= date('Y-m-d H:i:s') . " [$level]: $str\r\n";
            };

            if (!empty($user)) {
                $mail->SMTPAuth = true;
                $mail->Username = $user;
                $mail->Password = $pass;
            } else {
                $mail->SMTPAuth = false;
            }

            if ($encryption === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } elseif ($encryption === 'ssl') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $mail->SMTPSecure = '';
                $mail->SMTPOptions = ['ssl' => [
                    'verify_peer'       => false,
                    'verify_peer_name'  => false,
                    'allow_self_signed' => true,
                ]];
            }

            $mail->setFrom($sender_email, $sender_name);
            $mail->addAddress($to);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $body;
            $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>'], "\n", $body));
            $mail->CharSet = 'UTF-8';
            $mail->XMailer = ' ';
            $mail->addCustomHeader('X-Priority', '3');
            $mail->addCustomHeader('X-Mailer', 'AADi-Reminder/1.0');

            $mail->send();
            file_put_contents(__DIR__ . '/../mail_debug.log',
                date('Y-m-d H:i:s') . " [SMTP] SUCCESS | To: $to | Subject: $subject | Provider: $provider\r\n", FILE_APPEND);
            return true;

        } catch (Exception $e) {
            $lastError = 'Mailer Error: ' . $mail->ErrorInfo;
            $isTransient = (
                str_contains($lastError, 'timed out') ||
                str_contains($lastError, 'connection') ||
                str_contains($lastError, 'reset') ||
                str_contains($lastError, 'refused') ||
                str_contains($lastError, 'disconnected')
            );

            if ($isTransient && $attempt < $maxRetries) {
                file_put_contents(__DIR__ . '/../mail_debug.log',
                    date('Y-m-d H:i:s') . " [SMTP] RETRY $attempt/$maxRetries | To: $to | $lastError\r\n", FILE_APPEND);
                sleep($attempt * 2); // 2s, 4s
                continue;
            }

            file_put_contents(__DIR__ . '/../mail_debug.log',
                date('Y-m-d H:i:s') . " [SMTP] FAIL | To: $to | Error: $lastError\r\n" . $debug_log . "\r\n", FILE_APPEND);
            return $lastError;

        } catch (\Exception $e) {
            $lastError = 'General Error: ' . $e->getMessage();
            file_put_contents(__DIR__ . '/../mail_debug.log',
                date('Y-m-d H:i:s') . " [SMTP] FAIL | To: $to | Error: $lastError\r\n" . $debug_log . "\r\n", FILE_APPEND);
            return $lastError;
        }
    }

    file_put_contents(__DIR__ . '/../mail_debug.log',
        date('Y-m-d H:i:s') . " [SMTP] FAIL after $maxRetries attempts | To: $to | Last error: $lastError\r\n", FILE_APPEND);
    return $lastError;
}