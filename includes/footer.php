<?php
// reminder/includes/footer.php

if (basename($_SERVER['SCRIPT_FILENAME']) == 'footer.php') {
    exit('Direct access not permitted.');
}

// Collect flash from session (set by any page before footer is included)
$_flash_msg  = '';
$_flash_type = 'success';
if (!empty($_SESSION['flash_success'])) {
    $_flash_msg  = $_SESSION['flash_success'];
    $_flash_type = 'success';
    unset($_SESSION['flash_success']);
} elseif (!empty($_SESSION['flash_error'])) {
    $_flash_msg  = $_SESSION['flash_error'];
    $_flash_type = 'error';
    unset($_SESSION['flash_error']);
}
?>
            </div> <!-- .container-fluid -->
        </div> <!-- #admin-content -->
    </div> <!-- #admin-wrapper -->

    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <!-- Bootstrap 5 Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
    // Fallback showToast if not already defined (for pages without the new toast system)
    if (typeof window.showToast !== 'function') {
        window.showToast = function(message, type) {
            var isSuccess = (type !== 'error');
            var bg   = isSuccess ? '#0f766e' : '#dc2626';
            var id   = 'toast-' + Date.now();
            var w = document.createElement('div');
            w.style.position = 'relative';
            w.innerHTML = '<div id="'+id+'" style="display:flex;align-items:flex-start;gap:12px;padding:14px 16px;margin-bottom:8px;border-radius:10px;box-shadow:0 4px 12px rgba(0,0,0,.25);background:'+bg+';color:#fff;font-size:0.9rem;animation:slideInRight .3s ease;">'
                + '<div style="flex:1;">'+message+'</div>'
                + '<button onclick="removeToast(\''+id+'\')" style="background:none;border:none;color:#fff;opacity:.8;cursor:pointer;font-size:1.3rem;line-height:1;padding:0;margin-left:8px;">&times;</button>'
                + '<div style="position:absolute;bottom:0;left:0;height:3px;background:rgba(255,255,255,.4);border-radius:0 0 10px 10px;animation:toastProgress 8s linear forwards;"></div>'
                + '</div>';
            var container = document.getElementById('toastContainer') || document.getElementById('toast-container');
            if (!container) {
                container = document.createElement('div');
                container.id = 'toast-container';
                container.style.cssText = 'position:fixed;top:20px;right:20px;z-index:9999;min-width:320px;max-width:420px;';
                document.body.appendChild(container);
            }
            container.appendChild(w);
            setTimeout(function(){ removeToast(id); }, 8000);
        };
        window.removeToast = function(id) {
            var el = document.getElementById(id);
            if (el) {
                el.style.opacity = '0';
                el.style.transition = 'opacity .3s';
                setTimeout(function(){ if (el.parentNode) el.parentNode.remove(); }, 300);
            }
        };
    }
    
    <?php if (!empty($_flash_msg)): ?>
    // Use the new toast system if available, otherwise fallback
    if (typeof showToast === 'function') {
        showToast(<?php echo json_encode($_flash_msg); ?>, '<?php echo $_flash_type; ?>');
    }
    <?php endif; ?>
    </script>

    <style>
    @keyframes slideInRight { from{transform:translateX(60px);opacity:0} to{transform:translateX(0);opacity:1} }
    @keyframes toastProgress { from{width:100%} to{width:0%} }
    </style>

</body>
</html>
