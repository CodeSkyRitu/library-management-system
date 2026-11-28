<?php
/**
 * Member Fines & Payment History Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/library_functions.php';

$member = require_role(['member']);
$pdo = get_db_connection();
sync_overdue_and_expired_records($pdo);

$uid = (int) $member['id'];
$settings = get_library_settings($pdo);
$finePerDay = (float) $settings['fine_per_day'];

// Assessed fines
$finesStmt = $pdo->prepare(
    "SELECT f.*, l.issue_date, l.due_date, l.return_date, bc.accession_number, b.title
     FROM fines f
     INNER JOIN loans l ON l.id = f.loan_id
     INNER JOIN book_copies bc ON bc.id = l.copy_id
     INNER JOIN books b ON b.id = bc.book_id
     WHERE f.user_id = :uid
     ORDER BY FIELD(f.status, 'unpaid', 'paid', 'waived'), f.assessed_at DESC"
);
$finesStmt->execute([':uid' => $uid]);
$fines = $finesStmt->fetchAll();

$unpaidTotal = 0.0;
$paidTotal = 0.0;
foreach ($fines as $f) {
    if ($f['status'] === 'unpaid') {
        $unpaidTotal += (float) $f['amount'];
    } elseif ($f['status'] === 'paid') {
        $paidTotal += (float) $f['amount'];
    }
}

// Currently unreturned overdue loans (accruing estimated fine)
$overdueStmt = $pdo->prepare(
    "SELECT l.*, bc.accession_number, b.title
     FROM loans l
     INNER JOIN book_copies bc ON bc.id = l.copy_id
     INNER JOIN books b ON b.id = bc.book_id
     WHERE l.user_id = :uid AND l.status = 'overdue'
     ORDER BY l.due_date ASC"
);
$overdueStmt->execute([':uid' => $uid]);
$accruingLoans = $overdueStmt->fetchAll();

$pageTitle = 'My Fines';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
  <h1 class="h3 fw-bold mb-1">My Fines</h1>
  <p class="text-muted mb-0">Review overdue charges and payment status. Overdue rate: <strong class="tabular-nums">$<?= e(number_format($finePerDay, 2)) ?>/day</strong>.</p>
</div>

<div class="row g-3 mb-4">
  <div class="col-md-6">
    <div class="stat-card">
      <div class="stat-label mb-1">Unpaid Balance Due at Desk</div>
      <div class="stat-value <?= $unpaidTotal > 0 ? 'text-danger' : '' ?>">$<?= e(number_format($unpaidTotal, 2)) ?></div>
    </div>
  </div>
  <div class="col-md-6">
    <div class="stat-card">
      <div class="stat-label mb-1">Total Fines Paid</div>
      <div class="stat-value">$<?= e(number_format($paidTotal, 2)) ?></div>
    </div>
  </div>
</div>

<?php if (!empty($accruingLoans)): ?>
  <div class="card border-danger-subtle mb-4">
    <div class="card-header bg-danger-subtle text-danger fw-semibold py-3">
      <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>Currently Overdue Books (Accruing Daily Fines)
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table mb-0">
          <thead>
            <tr>
              <th>Book &amp; Copy</th>
              <th>Due Date</th>
              <th>Days Overdue</th>
              <th class="text-end">Estimated Fine</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($accruingLoans as $al): ?>
              <?php
                $days = calculate_overdue_days($al['due_date']);
                $est = calculate_estimated_fine($al['due_date'], $finePerDay);
              ?>
              <tr>
                <td>
                  <div class="fw-semibold"><?= e($al['title']) ?></div>
                  <div class="small text-muted tabular-nums">Copy: <?= e($al['accession_number']) ?></div>
                </td>
                <td class="tabular-nums"><?= format_date($al['due_date']) ?></td>
                <td class="tabular-nums text-danger fw-semibold"><?= $days ?> day(s)</td>
                <td class="text-end tabular-nums fw-semibold text-danger">$<?= e(number_format($est, 2)) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-header bg-white py-3">
    <h2 class="h5 mb-0 fw-semibold">Assessed Fines Ledger</h2>
  </div>
  <div class="card-body p-0">
    <?php if (empty($fines)): ?>
      <div class="empty-state">
        <i class="bi bi-check-circle" aria-hidden="true"></i>
        <p class="mb-0">You have no assessed fines on record.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              <th>Book &amp; Copy</th>
              <th>Due / Returned</th>
              <th>Notes</th>
              <th>Amount</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($fines as $f): ?>
              <tr>
                <td>
                  <div class="fw-semibold"><?= e($f['title']) ?></div>
                  <div class="small text-muted tabular-nums">Copy: <?= e($f['accession_number']) ?></div>
                </td>
                <td class="small tabular-nums">
                  Due <?= format_date($f['due_date']) ?><br>
                  Returned <?= format_date($f['return_date']) ?>
                </td>
                <td class="small text-muted"><?= e($f['notes'] ?: '—') ?></td>
                <td class="tabular-nums fw-semibold">$<?= e(number_format((float) $f['amount'], 2)) ?></td>
                <td>
                  <?= render_status_badge($f['status']) ?>
                  <?php if ($f['status'] === 'paid' && !empty($f['paid_at'])): ?>
                    <div class="small text-muted mt-1"><?= format_date($f['paid_at']) ?></div>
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
