<?php
/**
 * Member Current Loans, Self-Renewal & Borrowing History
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
$maxRenewals = (int) $settings['max_renewals'];
$finePerDay = (float) $settings['fine_per_day'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'renew') {
    verify_csrf_token();
    $loanId = (int) ($_POST['loan_id'] ?? 0);
    $result = renew_loan($pdo, $loanId, $uid, false);
    set_flash($result['ok'] ? 'success' : 'danger', $result['message']);
    redirect('member/loans.php');
}

// Check unpaid fines for renewal eligibility indicator
$unpaidStmt = $pdo->prepare("SELECT COUNT(*) FROM fines WHERE user_id = :uid AND status = 'unpaid'");
$unpaidStmt->execute([':uid' => $uid]);
$hasUnpaidFines = (int) $unpaidStmt->fetchColumn() > 0;

$currentStmt = $pdo->prepare(
    "SELECT l.*, bc.accession_number, bc.book_id, b.title, b.author,
            (SELECT COUNT(*) FROM reservations r WHERE r.book_id = b.id AND r.status = 'pending') AS pending_res_count
     FROM loans l
     INNER JOIN book_copies bc ON bc.id = l.copy_id
     INNER JOIN books b ON b.id = bc.book_id
     WHERE l.user_id = :uid AND l.status IN ('active', 'overdue')
     ORDER BY l.due_date ASC"
);
$currentStmt->execute([':uid' => $uid]);
$currentLoans = $currentStmt->fetchAll();

$historyStmt = $pdo->prepare(
    "SELECT l.*, bc.accession_number, b.id AS book_id, b.title, b.author, f.amount AS fine_amount, f.status AS fine_status
     FROM loans l
     INNER JOIN book_copies bc ON bc.id = l.copy_id
     INNER JOIN books b ON b.id = bc.book_id
     LEFT JOIN fines f ON f.loan_id = l.id
     WHERE l.user_id = :uid AND l.status = 'returned'
     ORDER BY l.return_date DESC, l.id DESC"
);
$historyStmt->execute([':uid' => $uid]);
$historyLoans = $historyStmt->fetchAll();

$pageTitle = 'My Loans & History';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
  <h1 class="h3 fw-bold mb-1">My Loans &amp; Borrowing History</h1>
  <p class="text-muted mb-0">Track due dates, renew eligible loans (up to <?= $maxRenewals ?> times), and view past returns.</p>
</div>

<div class="card mb-4">
  <div class="card-header bg-white py-3">
    <h2 class="h5 mb-0 fw-semibold">Current Loans (<?= count($currentLoans) ?>)</h2>
  </div>
  <div class="card-body p-0">
    <?php if (empty($currentLoans)): ?>
      <div class="empty-state">
        <i class="bi bi-journal-check" aria-hidden="true"></i>
        <p class="mb-2">You do not have any books currently on loan.</p>
        <a href="<?= e(url('catalog.php')) ?>" class="btn btn-sm btn-outline-primary">Browse Books</a>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              <th>Book &amp; Copy</th>
              <th>Issued</th>
              <th>Due Date</th>
              <th>Status</th>
              <th>Renewals</th>
              <th class="text-end">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($currentLoans as $loan): ?>
              <?php
                $isOverdue = ($loan['status'] === 'overdue');
                $estFine = $isOverdue ? calculate_estimated_fine($loan['due_date'], $finePerDay) : 0.0;
                $canRenew = !$isOverdue
                    && ((int) $loan['renewal_count'] < $maxRenewals)
                    && ((int) $loan['pending_res_count'] === 0)
                    && !$hasUnpaidFines;

                $ineligibleReason = '';
                if ($isOverdue) {
                    $ineligibleReason = 'Overdue (cannot renew)';
                } elseif ($hasUnpaidFines) {
                    $ineligibleReason = 'Unpaid fine on account';
                } elseif ((int) $loan['pending_res_count'] > 0) {
                    $ineligibleReason = 'Reserved by another member';
                } elseif ((int) $loan['renewal_count'] >= $maxRenewals) {
                    $ineligibleReason = 'Max renewals reached';
                }
              ?>
              <tr>
                <td>
                  <a href="<?= e(url('book-details.php?id=' . (int) $loan['book_id'])) ?>" class="fw-semibold text-decoration-none text-dark">
                    <?= e($loan['title']) ?>
                  </a>
                  <div class="small text-muted"><?= e($loan['author']) ?> &middot; Copy <span class="tabular-nums"><?= e($loan['accession_number']) ?></span></div>
                </td>
                <td class="tabular-nums small"><?= format_date($loan['issue_date']) ?></td>
                <td class="tabular-nums <?= $isOverdue ? 'text-danger fw-semibold' : '' ?>">
                  <?= format_date($loan['due_date']) ?>
                  <?php if ($estFine > 0): ?>
                    <div class="small text-danger">Accrued fine: $<?= e(number_format($estFine, 2)) ?></div>
                  <?php endif; ?>
                </td>
                <td><?= render_status_badge($loan['status']) ?></td>
                <td class="tabular-nums small"><?= (int) $loan['renewal_count'] ?> / <?= $maxRenewals ?></td>
                <td class="text-end">
                  <?php if ($canRenew): ?>
                    <form method="post" action="<?= e(url('member/loans.php')) ?>"
                          data-confirm="Renew &quot;<?= e($loan['title']) ?>&quot; for another <?= (int) $settings['loan_days'] ?> days?"
                          data-confirm-label="Renew Loan">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="renew">
                      <input type="hidden" name="loan_id" value="<?= (int) $loan['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Renew
                      </button>
                    </form>
                  <?php else: ?>
                    <span class="small text-muted"><?= e($ineligibleReason) ?></span>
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

<div class="card">
  <div class="card-header bg-white py-3">
    <h2 class="h5 mb-0 fw-semibold">Borrowing History (<?= count($historyLoans) ?>)</h2>
  </div>
  <div class="card-body p-0">
    <?php if (empty($historyLoans)): ?>
      <div class="empty-state py-4">
        <p class="mb-0">No past borrowing records yet.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              <th>Book &amp; Copy</th>
              <th>Issued</th>
              <th>Due Date</th>
              <th>Returned</th>
              <th>Status</th>
              <th>Fine</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($historyLoans as $hist): ?>
              <tr>
                <td>
                  <a href="<?= e(url('book-details.php?id=' . (int) $hist['book_id'])) ?>" class="fw-semibold text-decoration-none text-dark">
                    <?= e($hist['title']) ?>
                  </a>
                  <div class="small text-muted tabular-nums">Copy: <?= e($hist['accession_number']) ?></div>
                </td>
                <td class="tabular-nums small"><?= format_date($hist['issue_date']) ?></td>
                <td class="tabular-nums small"><?= format_date($hist['due_date']) ?></td>
                <td class="tabular-nums small"><?= format_date($hist['return_date']) ?></td>
                <td><?= render_status_badge($hist['status']) ?></td>
                <td class="tabular-nums small">
                  <?php if (!empty($hist['fine_amount'])): ?>
                    $<?= e(number_format((float) $hist['fine_amount'], 2)) ?>
                    <?= render_status_badge($hist['fine_status']) ?>
                  <?php else: ?>
                    —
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
