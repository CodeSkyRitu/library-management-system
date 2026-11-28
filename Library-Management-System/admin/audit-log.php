<?php
/**
 * Administrator: System Audit Log Viewer
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/library_functions.php';

$admin = require_role(['admin']);
$pdo = get_db_connection();

$actionFilter = trim((string) ($_GET['action'] ?? ''));

$distinctActions = $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN);

$sql = "SELECT a.*, u.full_name AS actor_name, u.student_staff_id, r.name AS actor_role
        FROM audit_logs a
        LEFT JOIN users u ON u.id = a.user_id
        LEFT JOIN roles r ON r.id = u.role_id";
$params = [];
if ($actionFilter !== '') {
    $sql .= ' WHERE a.action = :action';
    $params[':action'] = $actionFilter;
}
$sql .= ' ORDER BY a.created_at DESC, a.id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$pageTitle = 'Audit Log';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
  <div>
    <h1 class="h3 fw-bold mb-1">System Audit Log</h1>
    <p class="text-muted mb-0">Chronological trail of administrative, staff, and member actions (latest 200 entries).</p>
  </div>
  <form method="get" action="<?= e(url('admin/audit-log.php')) ?>" class="d-flex gap-2">
    <select name="action" class="form-select form-select-sm" aria-label="Filter by action">
      <option value="">All Actions</option>
      <?php foreach ($distinctActions as $act): ?>
        <option value="<?= e($act) ?>" <?= $actionFilter === $act ? 'selected' : '' ?>><?= e($act) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
    <?php if ($actionFilter !== ''): ?>
      <a href="<?= e(url('admin/audit-log.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
    <?php endif; ?>
  </form>
</div>

<div class="card">
  <div class="card-body p-0">
    <?php if (empty($logs)): ?>
      <div class="empty-state">
        <i class="bi bi-journal-text" aria-hidden="true"></i>
        <p class="mb-0">No audit log entries found.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              <th>Timestamp</th>
              <th>User</th>
              <th>Action</th>
              <th>Target</th>
              <th>Details</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($logs as $log): ?>
              <tr>
                <td class="tabular-nums small text-nowrap"><?= e($log['created_at']) ?></td>
                <td class="small">
                  <?php if (!empty($log['actor_name'])): ?>
                    <div class="fw-medium"><?= e($log['actor_name']) ?></div>
                    <div class="text-muted"><?= e($log['student_staff_id']) ?> (<?= e($log['actor_role']) ?>)</div>
                  <?php else: ?>
                    <span class="text-muted">System</span>
                  <?php endif; ?>
                </td>
                <td><span class="badge bg-light text-dark border fw-medium"><?= e($log['action']) ?></span></td>
                <td class="small tabular-nums">
                  <?= e($log['target_type']) ?><?= !empty($log['target_id']) ? ' #' . (int) $log['target_id'] : '' ?>
                </td>
                <td class="small"><?= e($log['details'] ?: '—') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
