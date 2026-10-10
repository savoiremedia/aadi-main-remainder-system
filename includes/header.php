<?php
// reminder/includes/header.php
require_once __DIR__ . '/config.php';

// Auth Guard Check
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ' . APP_URL . '/index.php');
    exit;
}

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - <?php echo e(APP_NAME); ?></title>
    <link rel="icon" type="image/x-icon" href="<?php echo APP_URL; ?>/assets/favicon.ico">
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"
          integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
    
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    
    <!-- SweetAlert2 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css"
          integrity="sha384-dCW5imOdApH6OwpFau8cZNKjqVbJYnCA5q+8YsMYP3XwXKsV6Jfz1u6MZLnXaBsS" crossorigin="anonymous">
    
    <!-- Chart.js for Analytics -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"
            integrity="sha384-9nhczxUqK87bcKHh20fSQcTGD4qq5GhayNYSYWqwBkINBhOfQLg/P5HG5lF1urn4" crossorigin="anonymous"></script>
    
    <!-- Inter font for cross-platform consistency -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?php echo APP_URL; ?>/assets/css/style.css">
</head>
<body>

    <div id="admin-wrapper">
        <!-- Sidebar Navigation -->
        <?php require_once __DIR__ . '/sidebar.php'; ?>

        <!-- Page Content Area -->
        <div id="admin-content">
            
            <!-- Global Top Navigation bar -->
            <nav class="navbar navbar-expand navbar-light admin-navbar sticky-top bg-white">
                <div class="container-fluid p-0">
                    <div class="d-flex align-items-center gap-2 ms-2">
                        <span class="navbar-brand-dot"></span>
                        <span class="navbar-page-title fw-semibold text-dark" id="navPageTitle"><?php
                            $page_titles = [
                                'dashboard.php' => 'Member Reminders',
                                'templates.php' => 'Email Templates',
                                'settings.php'  => 'Mail Settings',
                                'logs.php'      => 'Mail Log',
                            ];
                            echo $page_titles[$current_page] ?? 'Dashboard';
                        ?></span>
                    </div>
                    <div class="ms-auto d-flex align-items-center gap-3">
                        <span class="navbar-date-text d-none d-md-block"><?php echo date('D, d M Y'); ?></span>
                        <ul class="navbar-nav">
                            <li class="nav-item dropdown">
                                <a class="nav-link dropdown-toggle d-flex align-items-center gap-2" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                    <div class="navbar-avatar"><i class="fas fa-user-shield"></i></div>
                                    <span class="fw-semibold text-dark d-none d-sm-inline" style="font-size:0.875rem;">Admin</span>
                                </a>
                                <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg mt-2 rounded-3" aria-labelledby="navbarDropdown">
                                    <li><a class="dropdown-item py-2" href="<?php echo APP_URL; ?>/admin/settings.php"><i class="fas fa-sliders-h me-2 text-muted"></i>Mail Settings</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item py-2 text-danger" href="<?php echo APP_URL; ?>/admin/logout.php"><i class="fas fa-sign-out-alt me-2"></i>Sign Out</a></li>
                                </ul>
                            </li>
                        </ul>
                    </div>
                </div>
            </nav>
            
            <!-- Inner container injection grid -->
            <div class="container-fluid p-4">
