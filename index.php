<?php
// reminder/index.php
require_once __DIR__ . '/includes/config.php';

if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header('Location: ' . APP_URL . '/admin/dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    if ($username === 'admin' && $password === 'admin123') {
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_username']  = 'admin';
        header('Location: ' . APP_URL . '/admin/dashboard.php');
        exit;
    } else {
        $error = 'Invalid username or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — AADi Member Reminders</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            min-height: 100vh;
            display: flex;
            font-family: 'Segoe UI', sans-serif;
            background: #0f172a;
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

        .brand-logo img {
            width: 100%; height: 100%;
            object-fit: contain;
        }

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
            align-items: center;
            justify-content: center;
            padding: 40px 32px;
        }

        .login-card {
            width: 100%;
            max-width: 420px;
        }

        .login-card-header {
            margin-bottom: 36px;
        }

        .login-card-header h2 {
            font-size: 1.6rem;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 6px;
        }

        .login-card-header p {
            color: #64748b;
            font-size: 0.9rem;
        }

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

        .input-wrap {
            position: relative;
        }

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
            font-size: 0.85rem;
            padding: 0;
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

        .login-footer {
            text-align: center;
            margin-top: 32px;
            font-size: 0.78rem;
            color: #94a3b8;
        }

        /* entrance animation */
        .login-card {
            animation: slideUp 0.4s cubic-bezier(0.34,1.56,0.64,1) both;
        }
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(24px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        /* responsive */
        @media (max-width: 768px) {
            .login-left { display: none; }
            body { background: #f8fafc; }
            .login-right { padding: 32px 20px; }
        }
    </style>
</head>
<body>

    <!-- Left branding panel -->
    <div class="login-left">
        <div class="brand-logo">
            <img src="https://static.wixstatic.com/media/8b1b6e_c62faab59a5e42f7acf7d526be20bded~mv2.jpg/v1/fill/w_214,h_172,al_c,q_80,usm_0.66_1.00_0.01,enc_avif,quality_auto/external-file_edited_edited.jpg" alt="AADi Logo">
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

    <!-- Right form panel -->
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
                <div class="form-group">
                    <label>Username</label>
                    <div class="input-wrap">
                        <i class="fas fa-user input-icon"></i>
                        <input type="text" name="username" placeholder="Enter username"
                               value="<?php echo e($_POST['username'] ?? ''); ?>"
                               required autocomplete="username">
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

            <div class="login-footer">
                &copy; <?php echo date('Y'); ?> AADi. All rights reserved.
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
