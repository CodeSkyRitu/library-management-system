<?php
/**
 * Staff Overdue Loans & Library Usage Reports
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

// 1. Overdue Loans Report
$overdueLoans = $pdo->query(
    "SELECT l.id, l.issue_date, l.due_date, u.full_name AS member_name, u.email, u.student_staff_id,
            bc.accession_number, b.title, b.author
     FROM loans l
     INNER JOIN users u ON u.id = l.user_id
     INNER JOIN book_copies bc ON bc.id = l.copy_id
     INNER JOIN books b ON b.id = bc.book_id
     WHERE l.status = 'overdue'
     ORDER BY l.due_date ASC"
)->fetchAll();

// 2. Most Borrowed Books
$popularBooks = $pdo->query(
    "SELECT b.title, b.author, c.name AS category_name, COUNT(l.id) AS borrow_count
     FROM books b
     INNER JOIN categories c ON c.id = b.category_id
     LEFT JOIN book_copies bc ON bc.book_id = b.id
     LEFT JOIN loans l ON l.copy_id = bc.id
     GROUP BY b.id
     ORDER BY borrow_count DESC, b.title ASC
     LIMIT 10"
)->fetchAll();

// 3. Collection Breakdown by Category
$categoryStats = $pdo->query(
    "SELECT c.name,
            COUNT(DISTINCT b.id) AS title_count,
            COUNT(bc.id) AS copy_count,
            SUM(CASE WHEN bc.status = 'available' THEN 1 ELSE 0 END) AS available_count
     FROM categories c
     LEFT JOIN books b ON b.category_id = c.id AND b.is_active = 1
     LEFT JOIN book_copies bc ON bc.book_id = b.id AND bc.status != 'retired'
     GROUP BY c.id
     ORDER BY c.name ASC"
)->fetchAll();

$totalLoansAllTime = (int) $pdo->query('SELECT COUNT(*) FROM loans')->fetchColumn();
$returnedCount = (int) $pdo->query("SELECT COUNT(*) FROM loans WHERE status = 'returned'")->fetchColumn();

$pageTitle = 'Library Reports';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
  <div>
    <h1 class="h3 fw-bold mb-1">Overdue &amp; Usage Reports</h1>
    <p class="text-muted mb-0">Live circulation summary, overdue items, popular titles, and category inventory.</p>
  </div>
  <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
    <i class="bi bi-printer me-1" aria-hidden="true"></i>Print Report
  </button>
</div>

<div class="row g-3 mb-4">
  <div class="col-sm-4">
    <div class="stat-card">
      <div class="stat-label mb-1">Total Loans Recorded</div>
      <div class="stat-value"><?= $totalLoansAllTime ?></div>
    </div>
  </div>
  <div class="col-sm-4">
    <div class="stat-card">
      <div class="stat-label mb-1">Completed Returns</div>
      <div class="stat-value"><?= $returnedCount ?></div>
    </div>
  </div>
  <div class="col-sm-4">
    <div class="stat-card">
      <div class="stat-label mb-1">Currently Overdue</div>
      <div class="stat-value <?= count($overdueLoans) > 0 ? 'text-danger' : '' ?>"><?= count($overdueLoans) ?></div>
    </div>
  </div>
</div>

<div class="card mb-4">
  <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
    <h2 class="h5 mb-0 fw-semibold">Overdue Loans Report (<?= count($overdueLoans) ?>)</h2>
    <a href="<?= e(url('staff/loans.php?status=overdue')) ?>" class="btn btn-sm btn-outline-primary">Process Returns</a>
  </div>
  <div class="card-body p-0">
    <?php if (empty($overdueLoans)): ?>
      <div class="empty-state py-4">
        <i class="bi bi-check-circle" aria-hidden="true"></i>
        <p class="mb-0">No overdue loans at this time.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              <th>Member</th>
              <th>Book &amp; Copy</th>
              <th>Due Date</th>
              <th>Days Overdue</th>
              <th class="text-end">Estimated Fine</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($overdueLoans as $ov): ?>
              <?php
                $days = calculate_overdue_days($ov['due_date']);
                $fine = calculate_estimated_fine($ov['due_date'], $finePerDay);
              ?>
              <tr>
                <td>
                  <div class="fw-semibold"><?= e($ov['member_name']) ?></div>
                  <div class="small text-muted"><?= e($ov['student_staff_id']) ?> &middot; <?= e($ov['email']) ?></div>
                </td>
                <td>
                  <div class="fw-medium"><?= e($ov['title']) ?></div>
                  <div class="small text-muted tabular-nums">Copy: <?= e($ov['accession_number']) ?></div>
                </td>
                <td class="tabular-nums small"><?= format_date($ov['due_date']) ?></td>
                <td class="tabular-nums text-danger fw-semibold"><?= $days ?> day(s)</td>
                <td class="text-end tabular-nums text-danger fw-semibold">$<?= e(number_format($fine, 2)) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header bg-white py-3">
        <h2 class="h5 mb-0 fw-semibold">Most Borrowed Books</h2>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover mb-0">
            <thead>
              <tr>
                <th>Title &amp; Author</th>
                <th>Category</th>
                <th class="text-end">Total Borrows</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($popularBooks as $pb): ?>
                <tr>
                  <td>
                    <div class="fw-medium"><?= e($pb['title']) ?></div>
                    <div class="small text-muted"><?= e($pb['author']) ?></div>
                  </td>
                  <td class="small"><?= e($pb['category_name']) ?></td>
                  <td class="text-end tabular-nums fw-semibold"><?= (int) $pb['borrow_count'] ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header bg-white py-3">
        <h2 class="h5 mb-0 fw-semibold">Inventory by Subject Category</h2>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover mb-0">
            <thead>
              <tr>
                <th>Category</th>
                <th class="text-end">Titles</th>
                <th class="text-end">Total Copies</th>
                <th class="text-end">Available</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($categoryStats as $cs): ?>
                <tr>
                  <td class="fw-medium"><?= e($cs['name']) ?></td>
                  <td class="text-end tabular-nums"><?= (int) $cs['title_count'] ?></td>
                  <td class="text-end tabular-nums"><?= (int) $cs['copy_count'] ?></td>
                  <td class="text-end tabular-nums fw-semibold"><?= (int) $cs['available_count'] ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
