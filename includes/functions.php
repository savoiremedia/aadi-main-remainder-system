<?php
// reminder/includes/functions.php

if (basename($_SERVER['SCRIPT_FILENAME']) == 'functions.php') {
    exit('Direct access not permitted.');
}

/**
 * Escape HTML output for XSS protection
 */
function e($value) {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Sanitize and clean string input
 */
function sanitize_input($data) {
    if ($data === null) return '';
    return htmlspecialchars(stripslashes(trim($data)), ENT_QUOTES, 'UTF-8');
}

/**
 * Generate CSRF Token for Forms
 */
function generate_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF Token
 */
function verify_csrf_token($token) {
    if (!isset($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Render Hidden CSRF Field
 */
function csrf_field() {
    echo '<input type="hidden" name="csrf_token" value="' . e(generate_csrf_token()) . '">';
}

/**
 * Output standardized JSON responses for AJAX endpoints
 */
function json_response($status, $message, $data = []) {
    header('Content-Type: application/json');
    echo json_encode(array_merge([
        'status' => $status,
        'message' => $message
    ], $data));
    exit;
}

/**
 * Generate Unsubscribe Token for an Email
 */
function generate_unsubscribe_token($email) {
    return hash_hmac('sha256', $email, UNSUBSCRIBE_SALT);
}

/**
 * Validate Email address format
 */
function validate_email($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}
