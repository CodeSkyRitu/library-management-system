<?php
/**
 * BookShelf Home / Public Landing Page
 */

declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/library_functions.php';

$pdo = get_db_connection();
ensure_system_initialized($pdo);
sync_overdue_and_expired_records($pdo);

$user = current_user();
if ($user) {
    redirect(dashboard_path_for_role($user['role_name']));
}

$settings = get_library_settings($pdo);

// Fetch quick catalogue metrics for home page
$totalTitles = (int) $pdo->query('SELECT COUNT(*) FROM books WHERE is_active = 1')->fetchColumn();
$availableCopies = (int) $pdo->query("SELECT COUNT(*) FROM book_copies WHERE status = 'available'")->fetchColumn();
$categoryCount = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();

$recentBooks = $pdo->query(
    "SELECT b.id, b.title, b.author, b.isbn, b.shelf_location, c.name AS category_name,
            SUM(CASE WHEN bc.status = 'available' THEN 1 ELSE 0 END) AS available_count,
            COUNT(bc.id) AS total_copies
     FROM books b
     INNER JOIN categories c ON c.id = b.category_id
     LEFT JOIN book_copies bc ON bc.book_id = b.id AND bc.status != 'retired'
     WHERE b.is_active = 1
     GROUP BY b.id
     ORDER BY b.created_at DESC
     LIMIT 6"
)->fetchAll();

$pageTitle = 'Welcome';
require_once __DIR__ . '/includes/header.php';
?>

<section class="bookshelf-hero p-4 p-md-5 mb-4">
  <div class="row align-items-center g-4">
    <div class="col-lg-8">
      <h1 class="display-6 fw-bold mb-2"><?= e($settings['library_name']) ?></h1>
      <p class="lead mb-4 opacity-90">
        Search the college catalogue, check real-time physical copy availability, reserve unavailable titles, and track your loans and due dates in one place.
      </p>

      <form method="get" action="<?= e(url('catalog.php')) ?>" class="row g-2">
        <div class="col-sm-9">
          <label for="homeSearch" class="visually-hidden">Search books by title, author, or ISBN</label>
          <input type="text" id="homeSearch" name="q" class="form-control form-control-lg"
                 placeholder="Search by title, author, or ISBN...">
        </div>
        <div class="col-sm-3 d-grid">
          <button type="submit" class="btn btn-light btn-lg fw-semibold text-dark">
            <i class="bi bi-search me-1" aria-hidden="true"></i>Search
          </button>
        </div>
      </form>
    </div>

    <div class="col-lg-4">
      <div class="bg-white text-dark rounded-3 p-4">
        <h2 class="h6 fw-bold text-uppercase text-muted mb-3">Borrowing Rules at a Glance</h2>
        <ul class="list-unstyled mb-0 small d-grid gap-2">
          <li class="d-flex justify-content-between">
            <span>Loan Period</span>
            <strong class="tabular-nums"><?= (int) $settings['loan_days'] ?> days</strong>
          </li>
          <li class="d-flex justify-content-between">
            <span>Max Active Loans</span>
            <strong class="tabular-nums"><?= (int) $settings['max_loans_per_member'] ?> books</strong>
          </li>
          <li class="d-flex justify-content-between">
            <span>Renewals per Loan</span>
            <strong class="tabular-nums">Up to <?= (int) $settings['max_renewals'] ?></strong>
          </li>
          <li class="d-flex justify-content-between">
            <span>Overdue Fine Rate</span>
            <strong class="tabular-nums">$<?= e(number_format((float) $settings['fine_per_day'], 2)) ?> / day</strong>
          </li>
        </ul>
      </div>
    </div>
  </div>
</section>

<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="stat-card h-100">
      <div class="stat-label mb-1">Active Catalogue Titles</div>
      <div class="stat-value"><?= $totalTitles ?></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="stat-card h-100">
      <div class="stat-label mb-1">Physical Copies Available Now</div>
      <div class="stat-value"><?= $availableCopies ?></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="stat-card h-100">
      <div class="stat-label mb-1">Subject Categories</div>
      <div class="stat-value"><?= $categoryCount ?></div>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
    <h2 class="h5 mb-0 fw-semibold">Featured Catalogue Titles</h2>
    <a href="<?= e(url('catalog.php')) ?>" class="btn btn-sm btn-outline-primary">
      View Full Catalogue <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
    </a>
  </div>
  <div class="card-body p-0">
    <?php if (empty($recentBooks)): ?>
      <div class="empty-state">
        <i class="bi bi-book" aria-hidden="true"></i>
        <p class="mb-0">No books are currently listed in the catalogue.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              <th>Title &amp; Author</th>
              <th>Category</th>
              <th>ISBN</th>
              <th>Shelf</th>
              <th>Availability</th>
              <th class="text-end">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentBooks as $book): ?>
              <tr>
                <td>
                  <div class="fw-semibold"><?= e($book['title']) ?></div>
                  <div class="small text-muted"><?= e($book['author']) ?></div>
                </td>
                <td><?= e($book['category_name']) ?></td>
                <td class="tabular-nums small"><?= e($book['isbn']) ?></td>
                <td><?= e($book['shelf_location'] ?: '—') ?></td>
                <td>
                  <?php if ((int) $book['available_count'] > 0): ?>
                    <?= render_status_badge('available') ?>
                    <span class="small text-muted ms-1 tabular-nums">(<?= (int) $book['available_count'] ?> of <?= (int) $book['total_copies'] ?>)</span>
                  <?php else: ?>
                    <?= render_status_badge('on_loan') ?>
                    <span class="small text-muted ms-1 tabular-nums">(0 of <?= (int) $book['total_copies'] ?>)</span>
                  <?php endif; ?>
                </td>
                <td class="text-end">
                  <a href="<?= e(url('book-details.php?id=' . (int) $book['id'])) ?>" class="btn btn-sm btn-outline-secondary">
                    Details
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
