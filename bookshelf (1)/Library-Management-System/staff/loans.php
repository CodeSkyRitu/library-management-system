<?php
/**
 * Staff Circulation Desk: Issue Books, Record Returns, Process Renewals
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/library_functions.php';

$staff = require_role(['librarian', 'admin']);
$pdo = get_db_connection();
sync_overdue_and_expired_records($pdo);

$settings = get_library_settings($pdo);
$finePerDay = (float) $settings['fine_per_day'];
$maxRenewals = (int) $settings['max_renewals'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = $_POST['action'] ?? '';

    if ($action === 'issue') {
        $memberId = (int) ($_POST['member_id'] ?? 0);
        $copyId   = (int) ($_POST['copy_id'] ?? 0);
        $notes    = trim((string) ($_POST['notes'] ?? ''));

        if ($memberId <= 0 || $copyId <= 0) {
            set_flash('danger', 'Please select both an active member and an available physical copy.');
        } else {
            $res = issue_book_copy($pdo, $copyId, $memberId, (int) $staff['id'], $notes);
            set_flash($res['ok'] ? 'success' : 'danger', $res['message']);
        }
        redirect('staff/loans.php');
    } elseif ($action === 'return') {
        $loanId    = (int) ($_POST['loan_id'] ?? 0);
        $condition = (string) ($_POST['condition_status'] ?? 'good');
        $notes     = trim((string) ($_POST['notes'] ?? ''));

        $res = return_book_copy($pdo, $loanId, (int) $staff['id'], $condition, $notes);
        set_flash($res['ok'] ? 'success' : 'danger', $res['message']);
        redirect('staff/loans.php');
    } elseif ($action === 'renew') {
        $loanId = (int) ($_POST['loan_id'] ?? 0);
        $res = renew_loan($pdo, $loanId, (int) $staff['id'], true);
        set_flash($res['ok'] ? 'success' : 'danger', $res['message']);
        redirect('staff/loans.php');
    }
}

// Active members for Issue dropdown
$activeMembers = $pdo->query(
    "SELECT u.id, u.full_name, u.student_staff_id,
            (SELECT COUNT(*) FROM loans l WHERE l.user_id = u.id AND l.status IN ('active', 'overdue')) AS current_loans
     FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     WHERE r.name = 'member' AND u.status = 'active'
     ORDER BY u.full_name ASC"
)->fetchAll();

// Available copies for Issue dropdown
$availableCopies = $pdo->query(
    "SELECT bc.id, bc.accession_number, b.title, b.author
     FROM book_copies bc
     INNER JOIN books b ON b.id = bc.book_id
     WHERE bc.status = 'available' AND b.is_active = 1
     ORDER BY b.title ASC, bc.accession_number ASC"
)->fetchAll();

$statusFilter = $_GET['status'] ?? 'open';
$allowedFilters = ['open', 'active', 'overdue', 'returned', 'all'];
if (!in_array($statusFilter, $allowedFilters, true)) {
    $statusFilter = 'open';
}

$sql = "SELECT l.*, u.full_name AS member_name, u.student_staff_id,
               bc.accession_number, b.title, b.author
        FROM loans l
        INNER JOIN users u ON u.id = l.user_id
        INNER JOIN book_copies bc ON bc.id = l.copy_id
        INNER JOIN books b ON b.id = bc.book_id";

if ($statusFilter === 'open') {
    $sql .= " WHERE l.status IN ('active', 'overdue')";
} elseif ($statusFilter !== 'all') {
    $sql .= ' WHERE l.status = :status';
}
$sql .= ' ORDER BY FIELD(l.status, \'overdue\', \'active\', \'returned\'), l.due_date ASC, l.id DESC LIMIT 100';

$loanStmt = $pdo->prepare($sql);
if (!in_array($statusFilter, ['open', 'all'], true)) {
    $loanStmt->execute([':status' => $statusFilter]);
} else {
    $loanStmt->execute();
}
$loans = $loanStmt->fetchAll();

$pageTitle = 'Circulation Desk';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
  <div>
    <h1 class="h3 fw-bold mb-1">Circulation Desk</h1>
    <p class="text-muted mb-0">Issue physical copies to members, process renewals, and record returns.</p>
  </div>
  <div class="text-muted small">
    Loan term: <strong class="tabular-nums"><?= (int) $settings['loan_days'] ?> days</strong> &middot;
    Limit: <strong class="tabular-nums"><?= (int) $settings['max_loans_per_member'] ?> books</strong> &middot;
    Fine: <strong class="tabular-nums">$<?= e(number_format($finePerDay, 2)) ?>/day</strong>
  </div>
</div>

<div class="card mb-4">
  <div class="card-header bg-white py-3">
    <h2 class="h5 mb-0 fw-semibold">Issue a Book Copy</h2>
  </div>
  <div class="card-body">
    <?php if (empty($activeMembers)): ?>
      <div class="alert alert-info mb-0">No active member accounts exist yet. Register a member first.</div>
    <?php elseif (empty($availableCopies)): ?>
      <div class="alert alert-warning mb-0">No physical copies are currently available for borrowing.</div>
    <?php else: ?>
      <form method="post" action="<?= e(url('staff/loans.php')) ?>" class="row g-3 align-items-end needs-validation" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="issue">

        <div class="col-md-4">
          <label for="member_id" class="form-label required">Member</label>
          <select class="form-select" id="member_id" name="member_id" required>
            <option value="">Choose member...</option>
            <?php foreach ($activeMembers as $m): ?>
              <option value="<?= (int) $m['id'] ?>">
                <?= e($m['full_name']) ?> (<?= e($m['student_staff_id']) ?> — <?= (int) $m['current_loans'] ?>/<?= (int) $settings['max_loans_per_member'] ?> loans)
              </option>
            <?php endforeach; ?>
          </select>
          <div class="invalid-feedback">Please select a member.</div>
        </div>

        <div class="col-md-5">
          <label for="copy_id" class="form-label required">Available Physical Copy</label>
          <select class="form-select" id="copy_id" name="copy_id" required>
            <option value="">Choose book copy...</option>
            <?php foreach ($availableCopies as $cp): ?>
              <option value="<?= (int) $cp['id'] ?>">
                [<?= e($cp['accession_number']) ?>] <?= e($cp['title']) ?> — <?= e($cp['author']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div class="invalid-feedback">Please select an available copy.</div>
        </div>

        <div class="col-md-2">
          <label for="notes" class="form-label">Note (Optional)</label>
          <input type="text" class="form-control" id="notes" name="notes" maxlength="255">
        </div>

        <div class="col-md-1 d-grid">
          <button type="submit" class="btn btn-primary">Issue</button>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="card-header bg-white py-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
    <h2 class="h5 mb-0 fw-semibold">Loan Transactions (<?= count($loans) ?>)</h2>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <input type="text" class="form-control form-control-sm" style="width: 200px;" placeholder="Quick filter table..." data-table-filter="#loansTable">
      <div class="btn-group btn-group-sm" role="group" aria-label="Filter loans by status">
        <a href="<?= e(url('staff/loans.php?status=open')) ?>" class="btn <?= $statusFilter === 'open' ? 'btn-primary' : 'btn-outline-secondary' ?>">Open</a>
        <a href="<?= e(url('staff/loans.php?status=overdue')) ?>" class="btn <?= $statusFilter === 'overdue' ? 'btn-primary' : 'btn-outline-secondary' ?>">Overdue</a>
        <a href="<?= e(url('staff/loans.php?status=returned')) ?>" class="btn <?= $statusFilter === 'returned' ? 'btn-primary' : 'btn-outline-secondary' ?>">Returned</a>
        <a href="<?= e(url('staff/loans.php?status=all')) ?>" class="btn <?= $statusFilter === 'all' ? 'btn-primary' : 'btn-outline-secondary' ?>">All</a>
      </div>
    </div>
  </div>
  <div class="card-body p-0">
    <?php if (empty($loans)): ?>
      <div class="empty-state">
        <i class="bi bi-journal-text" aria-hidden="true"></i>
        <p class="mb-0">No loans match the selected filter.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0" id="loansTable">
          <thead>
            <tr>
              <th>Member</th>
              <th>Book &amp; Copy</th>
              <th>Issue / Due</th>
              <th>Status</th>
              <th class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($loans as $loan): ?>
              <?php
                $isOpen = in_array($loan['status'], ['active', 'overdue'], true);
                $isOverdue = ($loan['status'] === 'overdue');
                $estFine = $isOverdue ? calculate_estimated_fine($loan['due_date'], $finePerDay) : 0.0;
              ?>
              <tr>
                <td>
                  <div class="fw-semibold"><?= e($loan['member_name']) ?></div>
                  <div class="small text-muted tabular-nums"><?= e($loan['student_staff_id']) ?></div>
                </td>
                <td>
                  <div class="fw-medium"><?= e($loan['title']) ?></div>
                  <div class="small text-muted tabular-nums">Copy: <?= e($loan['accession_number']) ?> &middot; Renewals: <?= (int) $loan['renewal_count'] ?>/<?= $maxRenewals ?></div>
                </td>
                <td class="small tabular-nums">
                  <div>Out: <?= format_date($loan['issue_date']) ?></div>
                  <div class="<?= $isOverdue ? 'text-danger fw-semibold' : '' ?>">Due: <?= format_date($loan['due_date']) ?></div>
                  <?php if (!empty($loan['return_date'])): ?>
                    <div class="text-success">In: <?= format_date($loan['return_date']) ?></div>
                  <?php endif; ?>
                  <?php if ($estFine > 0): ?>
                    <div class="text-danger fw-semibold">Est. fine: $<?= e(number_format($estFine, 2)) ?></div>
                  <?php endif; ?>
                </td>
                <td><?= render_status_badge($loan['status']) ?></td>
                <td class="text-end">
                  <?php if ($isOpen): ?>
                    <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                      <form method="post" action="<?= e(url('staff/loans.php')) ?>" class="d-inline-flex gap-1 align-items-center"
                            data-confirm="Record return of &quot;<?= e($loan['title']) ?>&quot; (<?= e($loan['accession_number']) ?>)?"
                            data-confirm-label="Record Return">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="return">
                        <input type="hidden" name="loan_id" value="<?= (int) $loan['id'] ?>">
                        <select name="condition_status" class="form-select form-select-sm" style="width: auto;" aria-label="Return condition">
                          <option value="good">Good</option>
                          <option value="fair">Fair</option>
                          <option value="damaged">Damaged</option>
                        </select>
                        <button type="submit" class="btn btn-sm btn-success">Return</button>
                      </form>

                      <?php if (!$isOverdue && (int) $loan['renewal_count'] < $maxRenewals): ?>
                        <form method="post" action="<?= e(url('staff/loans.php')) ?>"
                              data-confirm="Renew loan for <?= e($loan['member_name']) ?>?"
                              data-confirm-label="Renew">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="renew">
                          <input type="hidden" name="loan_id" value="<?= (int) $loan['id'] ?>">
                          <button type="submit" class="btn btn-sm btn-outline-primary">Renew</button>
                        </form>
                      <?php endif; ?>
                    </div>
                  <?php else: ?>
                    <span class="small text-muted">Completed</span>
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
