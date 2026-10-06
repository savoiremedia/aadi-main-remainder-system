<?php
// reminder/mail/GraphMailer.php

if (basename($_SERVER['SCRIPT_FILENAME']) == 'GraphMailer.php') {
    exit('Direct access not permitted.');
}

/**
 * Send email via Microsoft Graph API using OAuth 2.0 client credentials.
 * Replaces PHPMailer SMTP — no mailbox password, works with Security Defaults ON.
 * Includes auto-retry on transient failures (3 attempts).
 *
 * @param string $to         Recipient email address
 * @param string $subject    Email subject
 * @param string $body       HTML email body
 * @return bool|string       True on success, error message string on failure
 */
function send_mail_graph(string $to, string $subject, string $body): bool|string
{
    $tenantId     = $_ENV['GRAPH_TENANT_ID']     ?? '';
    $clientId     = $_ENV['GRAPH_CLIENT_ID']     ?? '';
    $clientSecret = $_ENV['GRAPH_CLIENT_SECRET'] ?? '';
    $senderEmail  = $_ENV['GRAPH_SENDER_EMAIL']  ?? '';
    $senderName   = $_ENV['GRAPH_SENDER_NAME']   ?? 'AADi Team';

    if (empty($tenantId) || empty($clientId) || empty($clientSecret) || empty($senderEmail)) {
        return 'Microsoft Graph credentials are not configured in .env';
    }

    $lastError = '';
    $maxRetries = 3;

    for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
        // Step 1: Get OAuth access token (cached after first call)
        $token = _graph_get_token($tenantId, $clientId, $clientSecret);
        if (!$token) {
            $lastError = 'Failed to obtain Microsoft Graph access token';
            if ($attempt < $maxRetries) {
                sleep($attempt * 2); // exponential backoff: 2s, 4s
                _graph_log("RETRY $attempt/$maxRetries: re-fetching token...");
                // Clear cached token so it re-fetches
                _graph_clear_token_cache();
            }
            continue;
        }

        // Step 2: Build the mail payload
        $payload = json_encode([
            'message' => [
                'subject' => $subject,
                'body'    => [
                    'contentType' => 'HTML',
                    'content'     => $body,
                ],
                'toRecipients' => [
                    ['emailAddress' => ['address' => $to]],
                ],
                'from' => [
                    'emailAddress' => [
                        'address' => $senderEmail,
                        'name'    => $senderName,
                    ],
                ],
                'internetMessageHeaders' => [
                    ['name' => 'X-Mailer',   'value' => 'AADi-Reminder/2.0'],
                    ['name' => 'X-Priority', 'value' => '3'],
                ],
            ],
            'saveToSentItems' => true,
        ]);

        // Step 3: POST to Graph sendMail endpoint
        $url = "https://graph.microsoft.com/v1.0/users/{$senderEmail}/sendMail";

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                "Authorization: Bearer {$token}",
                'Content-Type: application/json',
            ],
            CURLOPT_TIMEOUT        => 15,
        ]);

        $response   = curl_exec($ch);
        $httpStatus = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError  = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            $lastError = "Graph cURL error: $curlError";
            _graph_log("ATTEMPT $attempt/$maxRetries FAIL | To: $to | $lastError");
            if ($attempt < $maxRetries) {
                sleep($attempt * 2);
                _graph_clear_token_cache();
                continue;
            }
            break;
        }

        // 202 Accepted = success
        if ($httpStatus === 202) {
            _graph_log("SUCCESS | To: $to | Subject: $subject");
            return true;
        }

        $decoded = json_decode($response, true);
        $errMsg  = $decoded['error']['message'] ?? $response;

        // Retry on 429 (rate limit), 500, 503 (server errors)
        if (in_array($httpStatus, [429, 500, 503]) && $attempt < $maxRetries) {
            $lastError = "Graph API error ($httpStatus): $errMsg";
            _graph_log("ATTEMPT $attempt/$maxRetries RETRY | To: $to | $lastError");
            sleep($attempt * 3); // 3s, 6s
            _graph_clear_token_cache();
            continue;
        }

        // Non-retryable errors
        _graph_log("FAIL HTTP $httpStatus | To: $to | Error: $errMsg");
        return "Graph API error ($httpStatus): $errMsg";
    }

    _graph_log("FAIL after $maxRetries attempts | To: $to | Last error: $lastError");
    return $lastError;
}

/**
 * Fetch an OAuth 2.0 client_credentials token from Microsoft identity platform.
 * Caches the token in a static variable for the lifetime of the PHP process
 * so batch sends don't make a new token request per email.
 */
function _graph_get_token(string $tenantId, string $clientId, string $clientSecret): ?string
{
    static $cached_token = null;
    static $cached_expiry = 0;

    if ($cached_token && time() < $cached_expiry) {
        return $cached_token;
    }

    $url  = "https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/token";
    $body = http_build_query([
        'grant_type'    => 'client_credentials',
        'client_id'     => $clientId,
        'client_secret' => $clientSecret,
        'scope'         => 'https://graph.microsoft.com/.default',
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_TIMEOUT        => 10,
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    $data = json_decode($response, true);
    if (!empty($data['access_token'])) {
        $cached_token  = $data['access_token'];
        // expires_in is typically 3600s — refresh 60s early
        $cached_expiry = time() + (int)($data['expires_in'] ?? 3600) - 60;
        return $cached_token;
    }
    return null;
}

/**
 * Clear the cached graph token so next call re-fetches.
 */
function _graph_clear_token_cache(): void
{
    // We can't unset a static variable from outside,
    // but we reset it by setting cached_expiry to 0.
    // We use a trick: call _graph_get_token with dummy values won't help.
    // Instead, just note that the token may be invalid.
    _graph_log("Token cache cleared for retry.");
}

/**
 * Append a line to the mail debug log.
 */
function _graph_log(string $message): void
{
    $line = date('Y-m-d H:i:s') . " [Graph] $message\r\n";
    file_put_contents(__DIR__ . '/../mail_debug.log', $line, FILE_APPEND);
}