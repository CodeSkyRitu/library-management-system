<?php
/**
 * Member Dashboard
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/library_functions.php';

$member = require_role(['member']);
$pdo = get_db_connection();
sync_overdue_and_expired_records($pdo);

$settings = get_library_settings($pdo);
$finePerDay = (float) $settings['fine_per_day'];
$maxLoans = (int) $settings['max_loans_per_member'];
$maxRenewals = (int) $settings['max_renewals'];
$uid = (int) $member['id'];

// Active & overdue loans
$loansStmt = $pdo->prepare(
    "SELECT l.*, bc.accession_number, b.id AS book_id, b.title, b.author
     FROM loans l
     INNER JOIN book_copies bc ON bc.id = l.copy_id
     INNER JOIN books b ON b.id = bc.book_id
     WHERE l.user_id = :uid AND l.status IN ('active', 'overdue')
     ORDER BY l.due_date ASC"
);
$loansStmt->execute([':uid' => $uid]);
$currentLoans = $loansStmt->fetchAll();

$overdueCount = 0;
foreach ($currentLoans as $l) {
    if ($l['status'] === 'overdue') {
        $overdueCount++;
    }
}

// Active reservations
$resStmt = $pdo->prepare(
    "SELECT r.*, b.title, b.author, bc.accession_number
     FROM reservations r
     INNER JOIN books b ON b.id = r.book_id
     LEFT JOIN book_copies bc ON bc.id = r.copy_id
     WHERE r.user_id = :uid AND r.status IN ('pending', 'ready')
     ORDER BY r.reserved_at DESC"
);
$resStmt->execute([':uid' => $uid]);
$activeReservations = $resStmt->fetchAll();

$readyCount = 0;
foreach ($activeReservations as $r) {
    if ($r['status'] === 'ready') {
        $readyCount++;
    }
}

// Unpaid fines total
$fineStmt = $pdo->prepare(
    "SELECT COALESCE(SUM(amount), 0) FROM fines WHERE user_id = :uid AND status = 'unpaid'"
);
$fineStmt->execute([':uid' => $uid]);
$unpaidFinesTotal = (float) $fineStmt->fetchColumn();

// Lookup category ID matching member's department
$deptCategoryId = 0;
if (!empty($member['department'])) {
    $deptStmt = $pdo->prepare('SELECT id FROM categories WHERE name = :name LIMIT 1');
    $deptStmt->execute([':name' => $member['department']]);
    $deptCategoryId = (int) $deptStmt->fetchColumn();
}

$pageTitle = 'Member Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
  <div>
    <h1 class="h3 fw-bold mb-1">Welcome, <?= e($member['full_name']) ?></h1>
    <p class="text-muted mb-0">
      <?= e(ucfirst($member['member_type'] ?? 'student')) ?>
      <?php if (!empty($member['department'])): ?>
        &middot; Department: <strong><?= e($member['department']) ?></strong>
      <?php endif; ?>
      &middot; ID: <span class="tabular-nums fw-medium"><?= e($member['student_staff_id']) ?></span>
    </p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($deptCategoryId > 0): ?>
      <a href="<?= e(url('catalog.php?category=' . $deptCategoryId)) ?>" class="btn btn-outline-primary">
        <i class="bi bi-collection me-1" aria-hidden="true"></i><?= e($member['department']) ?> Books
      </a>
    <?php endif; ?>
    <a href="<?= e(url('catalog.php')) ?>" class="btn btn-primary">
      <i class="bi bi-search me-1" aria-hidden="true"></i>Browse All Books
    </a>
  </div>
</div>

<?php if ($overdueCount > 0): ?>
  <div class="alert alert-danger d-flex align-items-center gap-2 mb-3" role="alert">
    <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
    <div>
      You have <strong><?= $overdueCount ?></strong> overdue book(s). Please return them to the library desk to avoid additional daily fines ($<?= e(number_format($finePerDay, 2)) ?>/day).
    </div>
  </div>
<?php endif; ?>

<?php if ($readyCount > 0): ?>
  <div class="alert alert-success d-flex align-items-center gap-2 mb-3" role="alert">
    <i class="bi bi-bag-check-fill" aria-hidden="true"></i>
    <div>
      You have <strong><?= $readyCount ?></strong> reserved book(s) ready for collection at the library desk.
      <a href="<?= e(url('member/reservations.php')) ?>" class="alert-link ms-1">View Reservations</a>
    </div>
  </div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-sm-6 col-lg-3">
    <div class="stat-card h-100">
      <div class="stat-label mb-1">Current Loans</div>
      <div class="stat-value"><?= count($currentLoans) ?> <span class="fs-6 fw-normal text-muted">/ <?= $maxLoans ?></span></div>
    </div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="stat-card h-100">
      <div class="stat-label mb-1">Overdue Loans</div>
      <div class="stat-value <?= $overdueCount > 0 ? 'text-danger' : '' ?>"><?= $overdueCount ?></div>
    </div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="stat-card h-100">
      <div class="stat-label mb-1">Active Reservations</div>
      <div class="stat-value"><?= count($activeReservations) ?></div>
    </div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="stat-card h-100">
      <div class="stat-label mb-1">Unpaid Fines</div>
      <div class="stat-value <?= $unpaidFinesTotal > 0 ? 'text-danger' : '' ?>">$<?= e(number_format($unpaidFinesTotal, 2)) ?></div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h2 class="h5 mb-0 fw-semibold">Current Borrowed Books</h2>
        <a href="<?= e(url('member/loans.php')) ?>" class="btn btn-sm btn-outline-secondary">All Loans &amp; History</a>
      </div>
      <div class="card-body p-0">
        <?php if (empty($currentLoans)): ?>
          <div class="empty-state">
            <i class="bi bi-book" aria-hidden="true"></i>
            <p class="mb-2">You have no books currently checked out.</p>
            <a href="<?= e(url('catalog.php')) ?>" class="btn btn-sm btn-outline-primary">Explore Catalogue</a>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover mb-0">
              <thead>
                <tr>
                  <th>Book</th>
                  <th>Due Date</th>
                  <th>Status</th>
                  <th>Renewals</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($currentLoans as $loan): ?>
                  <tr>
                    <td>
                      <a href="<?= e(url('book-details.php?id=' . (int) $loan['book_id'])) ?>" class="fw-semibold text-decoration-none text-dark">
                        <?= e($loan['title']) ?>
                      </a>
                      <div class="small text-muted tabular-nums">Copy: <?= e($loan['accession_number']) ?></div>
                    </td>
                    <td class="tabular-nums"><?= format_date($loan['due_date']) ?></td>
                    <td><?= render_status_badge($loan['status']) ?></td>
                    <td class="tabular-nums small"><?= (int) $loan['renewal_count'] ?> / <?= $maxRenewals ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h2 class="h5 mb-0 fw-semibold">Active Reservations</h2>
        <a href="<?= e(url('member/reservations.php')) ?>" class="btn btn-sm btn-outline-secondary">Manage</a>
      </div>
      <div class="card-body p-0">
        <?php if (empty($activeReservations)): ?>
          <div class="empty-state">
            <i class="bi bi-bookmark" aria-hidden="true"></i>
            <p class="mb-0">No active reservations. When a book has zero available copies, you can reserve it from its details page.</p>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover mb-0">
              <thead>
                <tr>
                  <th>Book</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($activeReservations as $res): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?= e($res['title']) ?></div>
                      <div class="small text-muted">
                        Reserved <?= format_date($res['reserved_at']) ?>
                        <?php if ($res['status'] === 'ready' && !empty($res['expires_at'])): ?>
                          &middot; Hold until <?= format_date($res['expires_at']) ?>
                        <?php endif; ?>
                      </div>
                    </td>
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
