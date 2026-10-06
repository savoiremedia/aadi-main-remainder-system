<?php
require_once __DIR__ . '/includes/config.php';

$email = trim($_GET['email'] ?? '');
$token = trim($_GET['token'] ?? '');
$status = '';

if (empty($email) || empty($token)) {
    $status = 'invalid';
} elseif (!hash_equals(generate_unsubscribe_token($email), $token)) {
    $status = 'invalid';
} else {
    try {
        $stmt = $pdo->prepare("UPDATE reminder_members SET unsubscribed = TRUE WHERE email_address = ?");
        $stmt->execute([$email]);
        $status = $stmt->rowCount() > 0 ? 'success' : 'notfound';
    } catch (PDOException $e) {
        $status = 'error';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Unsubscribe — <?php echo e(APP_NAME); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f4f6f9; display: flex; align-items: center; justify-content: center; min-height: 100vh; }
        .card { max-width: 460px; width: 100%; border: none; border-radius: 16px; box-shadow: 0 4px 24px rgba(0,0,0,0.08); padding: 48px 40px; text-align: center; }
        .icon { font-size: 3rem; margin-bottom: 16px; }
    </style>
</head>
<body>
<div class="card bg-white">
    <?php if ($status === 'success'): ?>
        <div class="icon">✅</div>
        <h4 class="fw-bold text-dark mb-2">Unsubscribed</h4>
        <p class="text-muted mb-0"><?php echo e($email); ?> has been removed from AADi reminder emails.</p>
    <?php elseif ($status === 'notfound'): ?>
        <div class="icon">🔍</div>
        <h4 class="fw-bold text-dark mb-2">Not Found</h4>
        <p class="text-muted mb-0">No member found with that email address.</p>
    <?php elseif ($status === 'invalid'): ?>
        <div class="icon">⛔</div>
        <h4 class="fw-bold text-dark mb-2">Invalid Link</h4>
        <p class="text-muted mb-0">This unsubscribe link is invalid or has expired.</p>
    <?php else: ?>
        <div class="icon">⚠️</div>
        <h4 class="fw-bold text-dark mb-2">Something went wrong</h4>
        <p class="text-muted mb-0">Please try again later or contact AADi directly.</p>
    <?php endif; ?>
</div>
</body>
</html>
