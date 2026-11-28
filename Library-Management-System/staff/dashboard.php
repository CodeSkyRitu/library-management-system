<?php
/**
 * Librarian & Administrator Dashboard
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

$totalBooks = (int) $pdo->query('SELECT COUNT(*) FROM books WHERE is_active = 1')->fetchColumn();
$totalCopies = (int) $pdo->query("SELECT COUNT(*) FROM book_copies WHERE status != 'retired'")->fetchColumn();
$availableCopies = (int) $pdo->query("SELECT COUNT(*) FROM book_copies WHERE status = 'available'")->fetchColumn();
$activeLoans = (int) $pdo->query("SELECT COUNT(*) FROM loans WHERE status IN ('active', 'overdue')")->fetchColumn();
$overdueLoans = (int) $pdo->query("SELECT COUNT(*) FROM loans WHERE status = 'overdue'")->fetchColumn();
$pendingReservations = (int) $pdo->query("SELECT COUNT(*) FROM reservations WHERE status IN ('pending', 'ready')")->fetchColumn();
$activeMembers = (int) $pdo->query(
    "SELECT COUNT(*) FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.name = 'member' AND u.status = 'active'"
)->fetchColumn();
$unpaidFines = (float) $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM fines WHERE status = 'unpaid'")->fetchColumn();

// Top overdue loans for quick action
$overdueList = $pdo->query(
    "SELECT l.id, l.due_date, u.full_name AS member_name, u.student_staff_id, bc.accession_number, b.title
     FROM loans l
     INNER JOIN users u ON u.id = l.user_id
     INNER JOIN book_copies bc ON bc.id = l.copy_id
     INNER JOIN books b ON b.id = bc.book_id
     WHERE l.status = 'overdue'
     ORDER BY l.due_date ASC
     LIMIT 6"
)->fetchAll();

// Pending / Ready reservations
$resList = $pdo->query(
    "SELECT r.id, r.status, r.reserved_at, u.full_name AS member_name, b.title
     FROM reservations r
     INNER JOIN users u ON u.id = r.user_id
     INNER JOIN books b ON b.id = r.book_id
     WHERE r.status IN ('pending', 'ready')
     ORDER BY FIELD(r.status, 'ready', 'pending'), r.reserved_at ASC
     LIMIT 6"
)->fetchAll();

$pageTitle = 'Staff Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
  <div>
    <h1 class="h3 fw-bold mb-1">Staff Workspace</h1>
    <p class="text-muted mb-0">
      Signed in as <strong><?= e($staff['full_name']) ?></strong> (<?= e(ucfirst($staff['role_name'])) ?>)
    </p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= e(url('staff/loans.php')) ?>" class="btn btn-primary">
      <i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>Issue / Return Book
    </a>
    <a href="<?= e(url('staff/books.php')) ?>" class="btn btn-outline-primary">
      <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Manage Books
    </a>
  </div>
</div>

<?php if ($overdueLoans > 0): ?>
  <div class="alert alert-danger d-flex align-items-center justify-content-between gap-2 mb-3" role="alert">
    <div class="d-flex align-items-center gap-2">
      <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
      <span><strong><?= $overdueLoans ?></strong> overdue loan(s) require follow-up or return processing.</span>
    </div>
    <a href="<?= e(url('staff/reports.php')) ?>" class="btn btn-sm btn-danger">View Overdue Report</a>
  </div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="stat-card h-100">
      <div class="stat-label mb-1">Active Titles</div>
      <div class="stat-value"><?= $totalBooks ?></div>
      <div class="small text-muted mt-1 tabular-nums"><?= $availableCopies ?> / <?= $totalCopies ?> copies available</div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card h-100">
      <div class="stat-label mb-1">Active Loans</div>
      <div class="stat-value"><?= $activeLoans ?></div>
      <div class="small <?= $overdueLoans > 0 ? 'text-danger fw-semibold' : 'text-muted' ?> mt-1 tabular-nums"><?= $overdueLoans ?> overdue</div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card h-100">
      <div class="stat-label mb-1">Open Reservations</div>
      <div class="stat-value"><?= $pendingReservations ?></div>
      <div class="small text-muted mt-1">Pending &amp; ready holds</div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card h-100">
      <div class="stat-label mb-1">Unpaid Fines</div>
      <div class="stat-value <?= $unpaidFines > 0 ? 'text-danger' : '' ?>">$<?= e(number_format($unpaidFines, 2)) ?></div>
      <div class="small text-muted mt-1 tabular-nums"><?= $activeMembers ?> active member(s)</div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h2 class="h5 mb-0 fw-semibold">Overdue Loans Alert</h2>
        <a href="<?= e(url('staff/loans.php?status=overdue')) ?>" class="btn btn-sm btn-outline-secondary">View All</a>
      </div>
      <div class="card-body p-0">
        <?php if (empty($overdueList)): ?>
          <div class="empty-state">
            <i class="bi bi-check-circle" aria-hidden="true"></i>
            <p class="mb-0">No overdue loans right now.</p>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover mb-0">
              <thead>
                <tr>
                  <th>Member</th>
                  <th>Book &amp; Copy</th>
                  <th>Due Date</th>
                  <th class="text-end">Est. Fine</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($overdueList as $ov): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?= e($ov['member_name']) ?></div>
                      <div class="small text-muted tabular-nums"><?= e($ov['student_staff_id']) ?></div>
                    </td>
                    <td>
                      <div class="small fw-medium"><?= e($ov['title']) ?></div>
                      <div class="small text-muted tabular-nums"><?= e($ov['accession_number']) ?></div>
                    </td>
                    <td class="tabular-nums small text-danger fw-semibold"><?= format_date($ov['due_date']) ?></td>
                    <td class="text-end tabular-nums text-danger fw-semibold">$<?= e(number_format(calculate_estimated_fine($ov['due_date'], $finePerDay), 2)) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h2 class="h5 mb-0 fw-semibold">Reservation Queue</h2>
        <a href="<?= e(url('staff/reservations.php')) ?>" class="btn btn-sm btn-outline-secondary">Manage Queue</a>
      </div>
      <div class="card-body p-0">
        <?php if (empty($resList)): ?>
          <div class="empty-state">
            <i class="bi bi-bookmark" aria-hidden="true"></i>
            <p class="mb-0">No pending or ready reservations.</p>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover mb-0">
              <thead>
                <tr>
                  <th>Member</th>
                  <th>Book</th>
                  <th>Requested</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($resList as $res): ?>
                  <tr>
                    <td class="fw-medium"><?= e($res['member_name']) ?></td>
                    <td class="small"><?= e($res['title']) ?></td>
                    <td class="tabular-nums small"><?= format_date($res['reserved_at']) ?></td>
                    <td><?= render_status_badge($res['status']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
