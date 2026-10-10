<?php
require_once __DIR__ . '/includes/config.php';

if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header('Location: ' . APP_URL . '/admin/dashboard.php');
    exit;
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF check
    $session_token = $_SESSION['csrf_token'] ?? '';
    $post_token    = $_POST['csrf_token'] ?? '';
    if (empty($session_token) || empty($post_token) || !hash_equals($session_token, $post_token)) {
        $error = 'Invalid request. Please try again.';
    } else {
        // Rate limiting — 5 attempts per 15 min per IP
        $ip      = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $rk      = 'login_attempts_' . hash('sha256', $ip);
        $attempts = $_SESSION[$rk]['count'] ?? 0;
        $window   = $_SESSION[$rk]['window'] ?? 0;

        if (time() > $window + 900) {
            $_SESSION[$rk] = ['count' => 0, 'window' => time()];
            $attempts = 0;
        }

        if ($attempts >= 5) {
            $wait  = ceil(($window + 900 - time()) / 60);
            $error = "Too many failed attempts. Please wait {$wait} minute(s).";
        } else {
            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';

            if (empty($username) || empty($password)) {
                $error = 'Please enter your username and password.';
            } else {
                $stmt = $pdo->prepare("SELECT id, username, password_hash FROM users WHERE username = :u LIMIT 1");
                $stmt->execute([':u' => $username]);
                $user = $stmt->fetch();

                $pepper   = $_ENV['APP_PEPPER'] ?? '';
                $peppered = hash_hmac('sha256', $password, $pepper);
                $valid    = $user && password_verify($peppered, $user['password_hash']);

                if (!$valid) {
                    $_SESSION[$rk]['count'] = $attempts + 1;
                    if (!isset($_SESSION[$rk]['window'])) $_SESSION[$rk]['window'] = time();
                    $error = 'Invalid username or password.';
                } else {
                    unset($_SESSION[$rk]);
                    session_regenerate_id(true);
                    $_SESSION['admin_logged_in'] = true;
                    $_SESSION['admin_username']  = $user['username'];
                    $_SESSION['user_id']         = $user['id'];
                    $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = :id")->execute([':id' => $user['id']]);
                    header('Location: ' . APP_URL . '/admin/dashboard.php');
                    exit;
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — AADi Member Reminders</title>
    <link rel="icon" type="image/x-icon" href="<?php echo APP_URL; ?>/assets/favicon.ico">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            min-height: 100vh;
            display: flex;
            font-family: 'Inter', 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: #0f172a;
            -webkit-font-smoothing: antialiased;
        }

        /* ── Left branding panel ── */
        .login-left {
            width: 45%;
            background: linear-gradient(145deg, #0f172a 0%, #134e4a 60%, #0d9488 100%);
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 60px 56px;
            position: relative;
            overflow: hidden;
        }

        .login-left::before {
            content: '';
            position: absolute;
            width: 400px; height: 400px;
            border-radius: 50%;
            background: rgba(13,148,136,0.12);
            top: -100px; right: -100px;
        }
        .login-left::after {
            content: '';
            position: absolute;
            width: 300px; height: 300px;
            border-radius: 50%;
            background: rgba(13,148,136,0.08);
            bottom: -80px; left: -80px;
        }

        .brand-logo {
            width: 110px; height: 110px;
            border-radius: 14px;
            display: flex; align-items: center; justify-content: center;
            margin-bottom: 32px;
            overflow: hidden;
            box-shadow: 0 8px 24px rgba(0,0,0,0.3);
        }

        .brand-logo img { width: 100%; height: 100%; object-fit: contain; }

        .brand-title {
            font-size: 2rem;
            font-weight: 800;
            color: #f1f5f9;
            line-height: 1.2;
            margin-bottom: 12px;
            position: relative; z-index: 1;
        }

        .brand-title span { color: #2dd4bf; }

        .brand-sub {
            font-size: 0.95rem;
            color: #94a3b8;
            line-height: 1.7;
            margin-bottom: 48px;
            position: relative; z-index: 1;
        }

        .brand-features { position: relative; z-index: 1; }

        .brand-feature {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
            color: #cbd5e1;
            font-size: 0.875rem;
        }

        .brand-feature i {
            width: 32px; height: 32px;
            background: rgba(13,148,136,0.2);
            border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
            color: #2dd4bf;
            font-size: 0.8rem;
            flex-shrink: 0;
        }

        /* ── Right form panel ── */
        .login-right {
            flex: 1;
            background: #f8fafc;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 40px 32px;
        }

        .login-card {
            width: 100%;
            max-width: 420px;
            animation: slideUp 0.5s cubic-bezier(0.34,1.56,0.64,1) both;
            animation-delay: 0.1s;
        }
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(28px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .brand-title {
            animation: fadeDown 0.5s ease both;
            animation-delay: 0.05s;
        }
        @keyframes fadeDown {
            from { opacity: 0; transform: translateY(-12px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .brand-feature {
            opacity: 0;
            animation: featureIn 0.4s ease both;
        }
        .brand-feature:nth-child(1) { animation-delay: 0.2s; }
        .brand-feature:nth-child(2) { animation-delay: 0.32s; }
        .brand-feature:nth-child(3) { animation-delay: 0.44s; }
        .brand-feature:nth-child(4) { animation-delay: 0.56s; }
        @keyframes featureIn {
            from { opacity: 0; transform: translateX(-16px); }
            to   { opacity: 1; transform: translateX(0); }
        }
        .login-left::before {
            animation: orbFloat 8s ease-in-out infinite;
        }
        .login-left::after {
            animation: orbFloat 10s ease-in-out infinite reverse;
        }
        @keyframes orbFloat {
            0%,100% { transform: translate(0,0) scale(1); }
            50%      { transform: translate(20px,20px) scale(1.08); }
        }
        @keyframes rippleAnim { to { transform: scale(4); opacity: 0; } }

        .login-card-header { margin-bottom: 36px; }
        .login-card-header h2 { font-size: 1.6rem; font-weight: 800; color: #0f172a; margin-bottom: 6px; }
        .login-card-header p  { color: #64748b; font-size: 0.9rem; }

        .form-group { margin-bottom: 20px; }

        .form-group label {
            display: block;
            font-size: 0.8rem;
            font-weight: 600;
            color: #475569;
            margin-bottom: 7px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .input-wrap { position: relative; }

        .input-wrap i.input-icon {
            position: absolute;
            left: 14px; top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.85rem;
            pointer-events: none;
        }

        .input-wrap input {
            width: 100%;
            padding: 11px 14px 11px 40px;
            border: 1.5px solid #e2e8f0;
            border-radius: 10px;
            font-size: 0.9rem;
            color: #0f172a;
            background: #fff;
            transition: border-color 0.15s, box-shadow 0.15s;
            outline: none;
        }

        .input-wrap input:focus {
            border-color: #0d9488;
            box-shadow: 0 0 0 3px rgba(13,148,136,0.12);
        }

        .input-wrap input::placeholder { color: #cbd5e1; }

        .toggle-pw {
            position: absolute;
            right: 14px; top: 50%;
            transform: translateY(-50%);
            background: none; border: none;
            color: #94a3b8; cursor: pointer;
            font-size: 0.85rem; padding: 0;
            transition: color 0.15s;
        }
        .toggle-pw:hover { color: #0d9488; }

        .btn-login {
            width: 100%;
            padding: 12px;
            background: #0d9488;
            color: #fff;
            border: none;
            border-radius: 10px;
            font-size: 0.95rem;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.15s, transform 0.1s, box-shadow 0.15s;
            display: flex; align-items: center; justify-content: center; gap: 8px;
            margin-top: 8px;
            box-shadow: 0 4px 14px rgba(13,148,136,0.35);
        }

        .btn-login:hover {
            background: #0f766e;
            box-shadow: 0 6px 20px rgba(13,148,136,0.45);
            transform: translateY(-1px);
        }

        .btn-login:active { transform: translateY(0); }

        .error-alert {
            background: #fef2f2;
            border: 1px solid #fecaca;
            border-radius: 10px;
            padding: 10px 14px;
            color: #dc2626;
            font-size: 0.85rem;
            display: flex; align-items: center; gap: 8px;
            margin-bottom: 20px;
        }

        /* ── Footer ── */
        .login-page-footer {
            margin-top: 32px;
            text-align: center;
            font-size: 0.75rem;
            color: #94a3b8;
            line-height: 1.8;
        }

        .login-page-footer a {
            color: #0d9488;
            font-weight: 600;
            text-decoration: none;
            transition: color 0.15s;
        }

        .login-page-footer a:hover { color: #0f766e; text-decoration: underline; }

        @media (max-width: 768px) {
            .login-left { display: none; }
            body { background: #f8fafc; }
            .login-right { padding: 32px 20px; }
        }
    </style>
</head>
<body>

    <div class="login-left">
        <div class="brand-logo">
            <img src="<?php echo APP_URL; ?>/AADi.jpg" alt="AADi Logo">
        </div>
        <h1 class="brand-title">AADi<br><span>Reminder</span><br>System</h1>
        <p class="brand-sub">Automated membership renewal reminders — so no member ever lapses unnoticed.</p>
        <div class="brand-features">
            <div class="brand-feature">
                <i class="fas fa-envelope-open-text"></i>
                <span>Personalized interval-based email reminders</span>
            </div>
            <div class="brand-feature">
                <i class="fas fa-users"></i>
                <span>Manage Annual &amp; Lifetime members</span>
            </div>
            <div class="brand-feature">
                <i class="fas fa-chart-line"></i>
                <span>Track delivery logs and send history</span>
            </div>
            <div class="brand-feature">
                <i class="fas fa-shield-alt"></i>
                <span>Duplicate-proof per-interval tracking</span>
            </div>
        </div>
    </div>

    <div class="login-right">
        <div class="login-card">
            <div class="login-card-header">
                <h2>Welcome back</h2>
                <p>Sign in to your admin account to continue</p>
            </div>

            <?php if (!empty($error)): ?>
            <div class="error-alert">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo e($error); ?>
            </div>
            <?php endif; ?>

            <form method="POST" novalidate>
                <?php csrf_field(); ?>
                <div class="form-group">
                    <label>Username</label>
                    <div class="input-wrap">
                        <i class="fas fa-user input-icon"></i>
                        <input type="text" name="username" placeholder="Enter username"
                               value="<?php echo e($_POST['username'] ?? ''); ?>"
                               required autocomplete="username" autofocus>
                    </div>
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <div class="input-wrap">
                        <i class="fas fa-lock input-icon"></i>
                        <input type="password" name="password" id="passwordInput"
                               placeholder="Enter password" required autocomplete="current-password">
                        <button type="button" class="toggle-pw" id="togglePw" tabindex="-1">
                            <i class="fas fa-eye" id="togglePwIcon"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn-login">
                    <i class="fas fa-sign-in-alt"></i> Sign In
                </button>
            </form>

            <div class="login-page-footer">
                &copy; <?php echo date('Y'); ?> AADi. All rights reserved.<br>
                Designed &amp; Developed by
                <a href="https://s-sensemedia.com/" target="_blank" rel="noopener noreferrer">S-Sense Media</a>
            </div>
        </div>
    </div>

<script>
document.getElementById('togglePw').addEventListener('click', function() {
    const input = document.getElementById('passwordInput');
    const icon  = document.getElementById('togglePwIcon');
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.replace('fa-eye-slash', 'fa-eye');
    }
});
</script>
</body>
</html>
