<?php
/**
 * Staff Fine Review & Payment Status Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/library_functions.php';

$staff = require_role(['librarian', 'admin']);
$pdo = get_db_connection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = $_POST['action'] ?? '';
    $fineId = (int) ($_POST['fine_id'] ?? 0);

    if (in_array($action, ['mark_paid', 'waive'], true) && $fineId > 0) {
        $newStatus = ($action === 'mark_paid') ? 'paid' : 'waived';

        $stmt = $pdo->prepare('SELECT * FROM fines WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $fineId]);
        $fine = $stmt->fetch();

        if (!$fine || $fine['status'] !== 'unpaid') {
            set_flash('warning', 'Only unpaid fines can be updated.');
        } else {
            $upd = $pdo->prepare(
                'UPDATE fines SET status = :status, paid_at = NOW(), handled_by = :staff_id WHERE id = :id'
            );
            $upd->execute([
                ':status'   => $newStatus,
                ':staff_id' => (int) $staff['id'],
                ':id'       => $fineId,
            ]);

            log_audit(
                $pdo,
                (int) $staff['id'],
                $newStatus === 'paid' ? 'fine_paid' : 'fine_waived',
                'fine',
                $fineId,
                sprintf('Marked fine #%d ($%s) as %s.', $fineId, number_format((float) $fine['amount'], 2), $newStatus)
            );
            set_flash('success', 'Fine marked as ' . $newStatus . '.');
        }
    }
    redirect('staff/fines.php');
}

$statusFilter = $_GET['status'] ?? 'all';
if (!in_array($statusFilter, ['all', 'unpaid', 'paid', 'waived'], true)) {
    $statusFilter = 'all';
}

$sql = "SELECT f.*, u.full_name AS member_name, u.student_staff_id,
               l.due_date, l.return_date, bc.accession_number, b.title,
               handler.full_name AS handled_by_name
        FROM fines f
        INNER JOIN users u ON u.id = f.user_id
        INNER JOIN loans l ON l.id = f.loan_id
        INNER JOIN book_copies bc ON bc.id = l.copy_id
        INNER JOIN books b ON b.id = bc.book_id
        LEFT JOIN users handler ON handler.id = f.handled_by";

if ($statusFilter !== 'all') {
    $sql .= ' WHERE f.status = :status';
}
$sql .= " ORDER BY FIELD(f.status, 'unpaid', 'paid', 'waived'), f.assessed_at DESC";

$stmt = $pdo->prepare($sql);
if ($statusFilter !== 'all') {
    $stmt->execute([':status' => $statusFilter]);
} else {
    $stmt->execute();
}
$fines = $stmt->fetchAll();

$totals = $pdo->query(
    "SELECT
        COALESCE(SUM(CASE WHEN status = 'unpaid' THEN amount ELSE 0 END), 0) AS unpaid_sum,
        COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END), 0) AS paid_sum,
        COALESCE(SUM(CASE WHEN status = 'waived' THEN amount ELSE 0 END), 0) AS waived_sum
     FROM fines"
)->fetch();

$pageTitle = 'Manage Fines';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
  <h1 class="h3 fw-bold mb-1">Fines &amp; Payments</h1>
  <p class="text-muted mb-0">Review assessed overdue fines and record payments or waivers.</p>
</div>

<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="stat-card">
      <div class="stat-label mb-1">Total Unpaid</div>
      <div class="stat-value text-danger">$<?= e(number_format((float) $totals['unpaid_sum'], 2)) ?></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="stat-card">
      <div class="stat-label mb-1">Total Collected</div>
      <div class="stat-value text-success">$<?= e(number_format((float) $totals['paid_sum'], 2)) ?></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="stat-card">
      <div class="stat-label mb-1">Total Waived</div>
      <div class="stat-value">$<?= e(number_format((float) $totals['waived_sum'], 2)) ?></div>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
    <h2 class="h5 mb-0 fw-semibold">Fine Records (<?= count($fines) ?>)</h2>
    <div class="btn-group btn-group-sm" role="group" aria-label="Filter fines by status">
      <a href="<?= e(url('staff/fines.php?status=all')) ?>" class="btn <?= $statusFilter === 'all' ? 'btn-primary' : 'btn-outline-secondary' ?>">All</a>
      <a href="<?= e(url('staff/fines.php?status=unpaid')) ?>" class="btn <?= $statusFilter === 'unpaid' ? 'btn-primary' : 'btn-outline-secondary' ?>">Unpaid</a>
      <a href="<?= e(url('staff/fines.php?status=paid')) ?>" class="btn <?= $statusFilter === 'paid' ? 'btn-primary' : 'btn-outline-secondary' ?>">Paid</a>
      <a href="<?= e(url('staff/fines.php?status=waived')) ?>" class="btn <?= $statusFilter === 'waived' ? 'btn-primary' : 'btn-outline-secondary' ?>">Waived</a>
    </div>
  </div>
  <div class="card-body p-0">
    <?php if (empty($fines)): ?>
      <div class="empty-state">
        <i class="bi bi-receipt" aria-hidden="true"></i>
        <p class="mb-0">No fine records match this filter.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              <th>Member</th>
              <th>Book &amp; Loan Dates</th>
              <th>Reason</th>
              <th>Amount</th>
              <th>Status</th>
              <th class="text-end">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($fines as $f): ?>
              <tr>
                <td>
                  <div class="fw-semibold"><?= e($f['member_name']) ?></div>
                  <div class="small text-muted tabular-nums"><?= e($f['student_staff_id']) ?></div>
                </td>
                <td class="small">
                  <div class="fw-medium"><?= e($f['title']) ?> (<?= e($f['accession_number']) ?>)</div>
                  <div class="text-muted tabular-nums">Due <?= format_date($f['due_date']) ?> &middot; Returned <?= format_date($f['return_date']) ?></div>
                </td>
                <td class="small text-muted"><?= e($f['notes'] ?: '—') ?></td>
                <td class="tabular-nums fw-semibold">$<?= e(number_format((float) $f['amount'], 2)) ?></td>
                <td>
                  <?= render_status_badge($f['status']) ?>
                  <?php if (!empty($f['handled_by_name'])): ?>
                    <div class="small text-muted mt-1">By <?= e($f['handled_by_name']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="text-end">
                  <?php if ($f['status'] === 'unpaid'): ?>
                    <div class="d-inline-flex gap-1">
                      <form method="post" action="<?= e(url('staff/fines.php')) ?>"
                            data-confirm="Confirm payment of $<?= e(number_format((float) $f['amount'], 2)) ?> from <?= e($f['member_name']) ?>?"
                            data-confirm-style="btn-success"
                            data-confirm-label="Mark Paid">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="mark_paid">
                        <input type="hidden" name="fine_id" value="<?= (int) $f['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-success">Mark Paid</button>
                      </form>
                      <form method="post" action="<?= e(url('staff/fines.php')) ?>"
                            data-confirm="Waive this $<?= e(number_format((float) $f['amount'], 2)) ?> fine?"
                            data-confirm-style="btn-secondary"
                            data-confirm-label="Waive Fine">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="waive">
                        <input type="hidden" name="fine_id" value="<?= (int) $f['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-secondary">Waive</button>
                      </form>
                    </div>
                  <?php else: ?>
                    <span class="small text-muted"><?= format_date($f['paid_at']) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
