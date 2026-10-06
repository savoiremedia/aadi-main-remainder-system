<?php
// reminder/admin/logs.php
require_once __DIR__ . '/../includes/config.php';

// Force admin authentication
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../index.php');
    exit;
}

$current_page = 'logs.php';

// ── Handle Clear Logs ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'clear_log') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_error'] = 'CSRF validation failed.';
    } else {
        file_put_contents(__DIR__ . '/../mail_debug.log', '');
        $_SESSION['flash_success'] = 'Log file cleared successfully.';
    }
    header('Location: logs.php');
    exit;
}

// ── Handle Manual Log Entry ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_log') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_error'] = 'CSRF validation failed.';
    } else {
        $message = trim($_POST['log_message'] ?? '');
        if (!empty($message)) {
            file_put_contents(__DIR__ . '/../mail_debug.log',
                date('Y-m-d H:i:s') . " [Manual] $message\r\n", FILE_APPEND);
            $_SESSION['flash_success'] = 'Log entry added.';
        }
    }
    header('Location: logs.php');
    exit;
}

// ── Load Log File ──
$log_file = __DIR__ . '/../mail_debug.log';
$all_log_lines = [];
$log_size = 0;

if (file_exists($log_file)) {
    $log_size = filesize($log_file);
    $content = file_get_contents($log_file);
    $raw_lines = array_filter(explode("\n", $content));
    // Reverse so newest appears first
    $all_log_lines = array_reverse($raw_lines);
}

// Pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 50;
$total_lines = count($all_log_lines);
$total_pages = max(1, ceil($total_lines / $per_page));
$offset = ($page - 1) * $per_page;
$log_lines = array_slice($all_log_lines, $offset, $per_page);

// Pre-calculate stats
$stats = ['total' => $total_lines, 'success' => 0, 'fail' => 0, 'retry' => 0];
foreach ($all_log_lines as $line) {
    if (str_contains($line, 'SUCCESS')) $stats['success']++;
    elseif (str_contains($line, 'FAIL')) $stats['fail']++;
    elseif (str_contains($line, 'RETRY')) $stats['retry']++;
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-content-animate">
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-4 gap-3">
        <div>
            <h2 class="fw-bold text-dark m-0 d-flex align-items-center gap-2">
                <span class="stat-icon icon-blue"><i class="fas fa-clipboard-list text-primary"></i></span>
                Mail Log
            </h2>
            <p class="text-muted small mb-0 mt-1">View, search, and manage email sending logs from <code>mail_debug.log</code></p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-custom-primary" data-bs-toggle="modal" data-bs-target="#addLogModal">
                <i class="fas fa-plus me-1"></i> Add Entry
            </button>
            <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#clearLogModal">
                <i class="fas fa-trash-alt me-1"></i> Clear
            </button>
            <a href="?refresh=1&page=<?php echo $page; ?>" class="btn btn-outline-secondary">
                <i class="fas fa-sync-alt me-1"></i> Refresh
            </a>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="custom-table-card p-3 h-100 stat-card">
                <div class="d-flex align-items-center gap-3">
                    <div class="stat-icon icon-blue"><i class="fas fa-file-alt text-primary"></i></div>
                    <div>
                        <div class="fw-bold fs-5 lh-1"><?php echo number_format($stats['total']); ?></div>
                        <div class="text-muted" style="font-size:0.75rem;">Total Entries</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="custom-table-card p-3 h-100 stat-card">
                <div class="d-flex align-items-center gap-3">
                    <div class="stat-icon icon-green"><i class="fas fa-check-circle text-success"></i></div>
                    <div>
                        <div class="fw-bold fs-5 lh-1 success-count"><?php echo number_format($stats['success']); ?></div>
                        <div class="text-muted" style="font-size:0.75rem;">Success</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="custom-table-card p-3 h-100 stat-card">
                <div class="d-flex align-items-center gap-3">
                    <div class="stat-icon icon-red"><i class="fas fa-times-circle text-danger"></i></div>
                    <div>
                        <div class="fw-bold fs-5 lh-1 fail-count"><?php echo number_format($stats['fail']); ?></div>
                        <div class="text-muted" style="font-size:0.75rem;">Failures</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="custom-table-card p-3 h-100 stat-card">
                <div class="d-flex align-items-center gap-3">
                    <div class="stat-icon icon-amber"><i class="fas fa-hourglass-half" style="color:#f59e0b;"></i></div>
                    <div>
                        <div class="fw-bold fs-5 lh-1 retry-count"><?php echo number_format($stats['retry']); ?></div>
                        <div class="text-muted" style="font-size:0.75rem;">Retries</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="custom-table-card p-3 mb-4">
        <div class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold text-secondary mb-1">Search</label>
                <div class="input-group" style="position:relative;">
                    <span class="input-group-text bg-white border-end-0" style="border-radius: 8px 0 0 8px; border-color: #e2e8f0;">
                        <i class="fas fa-search text-muted" style="font-size:0.85rem;"></i>
                    </span>
                    <input type="text" id="logSearch" class="form-control form-control-custom border-start-0" style="border-radius: 0 8px 8px 0;" placeholder="Search by email, error, tag..." oninput="filterLogs()">
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Type</label>
                <select id="logTypeFilter" class="form-select form-control-custom" onchange="filterLogs()">
                    <option value="">All Types</option>
                    <option value="SUCCESS">Success</option>
                    <option value="FAIL">Failures</option>
                    <option value="RETRY">Retries</option>
                    <option value="Graph">Graph API</option>
                    <option value="SMTP">SMTP</option>
                    <option value="Manual">Manual</option>
                    <option value="Batch">Batch</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Time Range</label>
                <select id="logRange" class="form-select form-control-custom" onchange="filterLogs()">
                    <option value="all">All Time</option>
                    <option value="today">Today</option>
                    <option value="1h">Last Hour</option>
                    <option value="24h">Last 24 Hours</option>
                    <option value="7d">Last 7 Days</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-primary w-100" onclick="filterLogs()">
                    <i class="fas fa-filter me-1"></i> Filter
                </button>
                <button class="btn btn-outline-secondary" onclick="clearFilters()" title="Clear filters">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- Log Display -->
    <div class="custom-table-card p-0">
        <div class="d-flex flex-wrap justify-content-between align-items-center px-4 py-3 border-bottom bg-light">
            <div class="small fw-semibold text-secondary d-flex align-items-center gap-2">
                <i class="fas fa-terminal"></i>
                <span>Log Output</span>
                <?php if ($total_lines > 0): ?>
                <span class="badge bg-secondary bg-opacity-10 text-secondary fw-normal px-2 py-1" style="font-size:0.7rem;">
                    Page <?php echo $page; ?> &middot; <?php echo count($log_lines); ?> of <?php echo number_format($total_lines); ?>
                </span>
                <?php endif; ?>
                <span class="log-file-size badge bg-info bg-opacity-10 text-info fw-normal px-2 py-1" style="font-size:0.7rem;">
                    <?php echo $log_size ? number_format($log_size / 1024, 1) . ' KB' : '0 KB'; ?>
                </span>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-sm btn-outline-secondary" onclick="copyLogs()" title="Copy visible logs">
                    <i class="fas fa-copy me-1"></i> Copy
                </button>
                <button class="btn btn-sm btn-outline-secondary" onclick="scrollToBottom()" title="Scroll to bottom">
                    <i class="fas fa-arrow-down"></i>
                </button>
            </div>
        </div>

        <!-- Log Lines Container -->
        <div id="logContainer" class="log-container">
            <?php if (empty($log_lines)): ?>
            <div class="log-empty">
                <div class="log-empty-icon"><i class="fas fa-inbox"></i></div>
                <h6>No Log Entries</h6>
                <p>Logs appear here when emails are sent. Try adjusting your filters or send a test email.</p>
            </div>
            <?php else: ?>
                <?php foreach ($log_lines as $line):
                    $line = trim($line);
                    if (empty($line)) continue;

                    $line_class = '';
                    $badge = '';
                    $badge_color = 'secondary';
                    if (preg_match('/\[(.*?)\]/', $line, $m)) {
                        $tag = $m[1];
                        if (str_contains($tag, 'SUCCESS')) {
                            $line_class = 'log-success';
                            $badge = 'SUCCESS';
                            $badge_color = 'success';
                        } elseif (str_contains($tag, 'FAIL')) {
                            $line_class = 'log-fail';
                            $badge = 'FAIL';
                            $badge_color = 'danger';
                        } elseif (str_contains($tag, 'RETRY')) {
                            $line_class = 'log-retry';
                            $badge = 'RETRY';
                            $badge_color = 'warning';
                        } elseif (str_contains($tag, 'Manual')) {
                            $line_class = 'log-manual';
                            $badge = 'MANUAL';
                            $badge_color = 'info';
                        } elseif (str_contains($tag, 'Graph')) {
                            $badge = 'GRAPH';
                            $badge_color = 'primary';
                        } elseif (str_contains($tag, 'SMTP')) {
                            $badge = 'SMTP';
                            $badge_color = 'light';
                        } elseif (str_contains($tag, 'Batch')) {
                            $line_class = 'log-batch';
                            $badge = 'BATCH';
                            $badge_color = 'secondary';
                        }
                    }

                    // Highlight email addresses and errors
                    $display = htmlspecialchars($line);
                    $display = preg_replace('/([\w\.-]+@[\w\.-]+\.\w+)/', '<span class="log-email">$1</span>', $display);
                    $display = preg_replace('/\b(Error|error):\s*(.+)/', '<span class="log-error-label">Error:</span> <span class="log-error-msg">$2</span>', $display);
                ?>
                <div class="log-line <?php echo $line_class; ?>" data-raw="<?php echo htmlspecialchars($line); ?>">
                    <span class="log-badge badge bg-<?php echo $badge_color; ?> bg-opacity-15 text-<?php echo $badge_color; ?>"><?php echo $badge; ?></span>
                    <span class="log-timestamp"><?php echo htmlspecialchars(substr($line, 0, 19)); ?></span>
                    <span class="log-text"><?php echo $display; ?></span>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center mt-3">
        <div class="text-muted small">
            Page <?php echo $page; ?> of <?php echo $total_pages; ?> &middot; <?php echo number_format($total_lines); ?> total entries
        </div>
        <nav>
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?page=<?php echo $page-1; ?>" aria-label="Previous">
                        <span aria-hidden="true">&laquo;</span>
                    </a>
                </li>
                <?php
                $start_p = max(1, $page - 2);
                $end_p = min($total_pages, $page + 2);
                if ($start_p > 1): ?>
                    <li class="page-item"><a class="page-link" href="?page=1">1</a></li>
                    <?php if ($start_p > 2): ?><li class="page-item disabled"><span class="page-link">...</span></li><?php endif; ?>
                <?php endif; ?>
                <?php for ($i = $start_p; $i <= $end_p; $i++): ?>
                <li class="page-item <?php echo ($page == $i) ? 'active' : ''; ?>">
                    <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                </li>
                <?php endfor; ?>
                <?php if ($end_p < $total_pages): ?>
                    <?php if ($end_p < $total_pages - 1): ?><li class="page-item disabled"><span class="page-link">...</span></li><?php endif; ?>
                    <li class="page-item"><a class="page-link" href="?page=<?php echo $total_pages; ?>"><?php echo $total_pages; ?></a></li>
                <?php endif; ?>
                <li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?page=<?php echo $page+1; ?>" aria-label="Next">
                        <span aria-hidden="true">&raquo;</span>
                    </a>
                </li>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<!-- Clear Log Modal -->
<div class="modal fade" id="clearLogModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content modal-content-custom">
            <div class="modal-header modal-header-custom bg-light">
                <h5 class="modal-title fw-bold text-danger"><i class="fas fa-exclamation-triangle me-2"></i> Clear Log?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="clear_log">
                <div class="modal-body p-4">
                    <p class="mb-0">This will permanently delete all <strong><?php echo number_format($total_lines); ?></strong> log entries. This cannot be undone.</p>
                </div>
                <div class="modal-footer modal-footer-custom bg-light">
                    <button type="button" class="btn btn-secondary rounded-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger rounded-3">
                        <i class="fas fa-trash-alt me-1"></i> Clear All
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Log Entry Modal -->
<div class="modal fade" id="addLogModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-content-custom">
            <div class="modal-header modal-header-custom bg-light">
                <h5 class="modal-title fw-bold"><i class="fas fa-plus-circle text-info me-2"></i> Add Log Entry</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="add_log">
                <div class="modal-body p-4">
                    <div class="mb-0">
                        <label class="form-label small fw-semibold text-secondary">Log Message</label>
                        <textarea name="log_message" class="form-control form-control-custom" rows="4" placeholder="Enter your log message here..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer modal-footer-custom bg-light">
                    <button type="button" class="btn btn-secondary rounded-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-info text-white rounded-3">
                        <i class="fas fa-plus me-1"></i> Add Entry
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
/* ── Log Container ── */
.log-container {
    max-height: 600px;
    overflow-y: auto;
    font-family: 'Cascadia Code', 'Fira Code', 'JetBrains Mono', 'Consolas', monospace;
    font-size: 0.78rem;
    line-height: 1.65;
    background: #0f172a;
    color: #e2e8f0;
}

.log-container::-webkit-scrollbar { width: 6px; }
.log-container::-webkit-scrollbar-track { background: #1e293b; }
.log-container::-webkit-scrollbar-thumb { background: #334155; border-radius: 3px; }
.log-container::-webkit-scrollbar-thumb:hover { background: #475569; }

/* ── Log Line ── */
.log-line {
    display: none;
    align-items: flex-start;
    gap: 8px;
    padding: 3px 16px 3px 12px;
    border-bottom: 1px solid rgba(255,255,255,0.03);
    transition: background 0.12s;
    border-left: 3px solid transparent;
}
.log-line:first-child { padding-top: 8px; }
.log-line:last-child { padding-bottom: 8px; }

/* Show by default, hidden by JS filter */
.log-line { display: flex; }

.log-line:hover { background: rgba(255,255,255,0.04); }

/* Color-coded left borders */
.log-line.log-success { border-left-color: #22c55e; }
.log-line.log-fail    { border-left-color: #ef4444; }
.log-line.log-retry   { border-left-color: #f59e0b; }
.log-line.log-manual  { border-left-color: #3b82f6; }
.log-line.log-batch   { border-left-color: #64748b; }

/* ── Log Badge ── */
.log-badge {
    flex-shrink: 0;
    font-size: 0.6rem;
    font-weight: 700;
    letter-spacing: 0.03em;
    padding: 1px 6px;
    border-radius: 3px;
    line-height: 1.4;
    margin-top: 2px;
    min-width: 42px;
    text-align: center;
}

/* ── Timestamp ── */
.log-timestamp {
    flex-shrink: 0;
    color: #64748b;
    font-size: 0.7rem;
    min-width: 120px;
}

/* ── Log Text ── */
.log-text {
    flex: 1;
    word-break: break-all;
    color: #cbd5e1;
}

/* Highlight email addresses */
.log-email {
    color: #67e8f9;
    text-decoration: underline;
    text-decoration-style: dotted;
    text-underline-offset: 2px;
}

/* Highlight error labels */
.log-error-label {
    color: #f87171;
    font-weight: 700;
}

.log-error-msg {
    color: #fca5a5;
}

/* ── Empty State ── */
.log-empty {
    text-align: center;
    padding: 60px 20px;
    color: #64748b;
}
.log-empty-icon {
    font-size: 2.5rem;
    color: #334155;
    margin-bottom: 12px;
}
.log-empty h6 {
    color: #94a3b8;
    margin-bottom: 6px;
}
.log-empty p {
    font-size: 0.82rem;
    color: #64748b;
    max-width: 360px;
    margin: 0 auto;
}

/* ── File size badge ── */
.log-file-size {
    font-family: 'Segoe UI', sans-serif;
}

/* ── Responsive ── */
@media (max-width: 768px) {
    .log-timestamp { min-width: 80px; font-size: 0.65rem; }
    .log-line { padding: 3px 8px 3px 6px; gap: 4px; flex-wrap: wrap; }
    .log-text { width: 100%; order: 3; padding-left: 0; }
    .log-badge { min-width: 36px; font-size: 0.55rem; }
}
</style>

<script>
// ── Log Filtering ──
function filterLogs() {
    const search = document.getElementById('logSearch').value.toLowerCase().trim();
    const typeFilter = document.getElementById('logTypeFilter').value.toUpperCase();
    const rangeFilter = document.getElementById('logRange').value;

    const lines = document.querySelectorAll('.log-line');
    let visible = 0;
    const now = new Date();

    lines.forEach(line => {
        const raw = (line.dataset.raw || '').toUpperCase();

        // Type filter
        if (typeFilter && !raw.includes(typeFilter)) {
            line.style.display = 'none';
            return;
        }

        // Search filter
        if (search) {
            const text = (line.dataset.raw || '').toLowerCase();
            if (!text.includes(search)) {
                line.style.display = 'none';
                return;
            }
        }

        // Time range filter
        if (rangeFilter !== 'all') {
            const ts = line.querySelector('.log-timestamp');
            if (ts) {
                const dateStr = ts.textContent.trim();
                const d = new Date(dateStr.replace(' ', 'T') + '+05:30');
                if (isNaN(d.getTime())) { /* can't parse, show anyway */ }
                else {
                    const diffHours = (now - d) / (1000 * 60 * 60);
                    if (rangeFilter === '1h' && diffHours > 1) { line.style.display = 'none'; return; }
                    if (rangeFilter === '24h' && diffHours > 24) { line.style.display = 'none'; return; }
                    if (rangeFilter === '7d' && diffHours > 168) { line.style.display = 'none'; return; }
                    if (rangeFilter === 'today') {
                        const today = new Date();
                        if (d.getDate() !== today.getDate() || d.getMonth() !== today.getMonth() || d.getFullYear() !== today.getFullYear()) {
                            line.style.display = 'none'; return;
                        }
                    }
                }
            }
        }

        line.style.display = 'flex';
        visible++;
    });
}

function clearFilters() {
    document.getElementById('logSearch').value = '';
    document.getElementById('logTypeFilter').value = '';
    document.getElementById('logRange').value = 'all';
    filterLogs();
}

// ── Copy Logs ──
function copyLogs() {
    const visibleLines = Array.from(document.querySelectorAll('.log-line'))
        .filter(el => el.style.display !== 'none');
    const texts = visibleLines.map(el => el.dataset.raw || el.textContent.trim()).filter(t => t);

    if (texts.length === 0) {
        if (typeof showToast === 'function') {
            showToast('No visible logs to copy.', 'error');
        }
        return;
    }

    const text = texts.join('\n');
    navigator.clipboard.writeText(text).then(() => {
        if (typeof showToast === 'function') {
            showToast('Copied ' + texts.length + ' log lines to clipboard.', 'success');
        }
    }).catch(() => {
        // Fallback
        const ta = document.createElement('textarea');
        ta.value = text;
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        ta.remove();
        if (typeof showToast === 'function') {
            showToast('Copied ' + texts.length + ' log lines.', 'success');
        }
    });
}

// ── Scroll Helpers ──
function scrollToBottom() {
    const container = document.getElementById('logContainer');
    if (container) container.scrollTop = container.scrollHeight;
}

document.addEventListener('DOMContentLoaded', function() {
    filterLogs();

    // Auto-refresh stats every 10s
    setInterval(() => {
        filterLogs();
    }, 10000);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>