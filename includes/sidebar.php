<?php
// reminder/includes/sidebar.php

if (basename($_SERVER['SCRIPT_FILENAME']) == 'sidebar.php') {
    exit('Direct access not permitted.');
}
?>
<nav id="admin-sidebar" class="d-flex flex-column shadow">
    <div class="sidebar-header">
        <a href="<?php echo APP_URL; ?>/admin/dashboard.php" class="d-flex align-items-center text-decoration-none">
            <img src="<?php echo APP_URL; ?>/AADi.jpg" alt="AADi Logo" style="height:42px; width:auto; border-radius:6px; object-fit:contain;">
        </a>
    </div>
    
    <ul class="components mb-auto">
        <li class="<?php echo ($current_page === 'dashboard.php') ? 'active' : ''; ?>">
            <a href="<?php echo APP_URL; ?>/admin/dashboard.php">
                <i class="fas fa-address-card"></i>
                <span>Member Reminders</span>
            </a>
        </li>
        <li class="<?php echo ($current_page === 'settings.php') ? 'active' : ''; ?>">
            <a href="<?php echo APP_URL; ?>/admin/settings.php">
                <i class="fas fa-sliders-h"></i>
                <span>Mail Settings</span>
            </a>
        </li>
        <li class="<?php echo ($current_page === 'templates.php') ? 'active' : ''; ?>">
            <a href="<?php echo APP_URL; ?>/admin/templates.php">
                <i class="fas fa-envelope-open-text"></i>
                <span>Templates</span>
            </a>
        </li>
        <li class="<?php echo ($current_page === 'logs.php') ? 'active' : ''; ?>">
            <a href="<?php echo APP_URL; ?>/admin/logs.php">
                <i class="fas fa-clipboard-list"></i>
                <span>Mail Log</span>
            </a>
        </li>
    </ul>
    
    <div class="p-3 text-center border-top border-secondary" style="background-color: var(--dark-bg); font-size: 0.8rem; color: #64748b; overflow: hidden; white-space: nowrap;">
        <span class="sidebar-ver-text" style="opacity:0; transition: opacity 0.2s;">Version 1.0.0<br>&copy; <?php echo date('Y'); ?> AADi</span>
    </div>
</nav>

<script>
(function() {
    const wrapper = document.getElementById('admin-wrapper');
    const sidebar = document.getElementById('admin-sidebar');
    const verText = sidebar.querySelector('.sidebar-ver-text');
    sidebar.addEventListener('mouseenter', function() {
        wrapper.classList.add('sidebar-expanded');
        if (verText) verText.style.opacity = '1';
    });
    sidebar.addEventListener('mouseleave', function() {
        wrapper.classList.remove('sidebar-expanded');
        if (verText) verText.style.opacity = '0';
    });
})();
</script>
