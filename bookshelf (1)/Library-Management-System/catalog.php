<?php
/**
 * Library Catalogue Search & Department-Wise Browse Page
 */

declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/library_functions.php';

$pdo = get_db_connection();
ensure_system_initialized($pdo);
sync_overdue_and_expired_records($pdo);

$queryText  = trim((string) ($_GET['q'] ?? ''));
$categoryId = (int) ($_GET['category'] ?? 0);
$availOnly  = isset($_GET['available']) && $_GET['available'] === '1';

$categories = $pdo->query(
    "SELECT c.id, c.name, COUNT(b.id) AS title_count
     FROM categories c
     LEFT JOIN books b ON b.category_id = c.id AND b.is_active = 1
     GROUP BY c.id
     ORDER BY FIELD(c.name, 'LAW', 'BBA', 'CSE', 'EEE', 'Sociology', 'English'), c.name ASC"
)->fetchAll();

$sql = "SELECT b.id, b.title, b.author, b.isbn, b.publisher, b.publication_year, b.shelf_location,
               c.name AS category_name,
               SUM(CASE WHEN bc.status = 'available' THEN 1 ELSE 0 END) AS available_count,
               COUNT(bc.id) AS total_copies
        FROM books b
        INNER JOIN categories c ON c.id = b.category_id
        LEFT JOIN book_copies bc ON bc.book_id = b.id AND bc.status != 'retired'
        WHERE b.is_active = 1";

$params = [];

if ($queryText !== '') {
    $sql .= ' AND (b.title LIKE :q_title OR b.author LIKE :q_author OR b.isbn LIKE :q_isbn OR c.name LIKE :q_cat)';
    $like = '%' . $queryText . '%';
    $params[':q_title']  = $like;
    $params[':q_author'] = $like;
    $params[':q_isbn']   = $like;
    $params[':q_cat']    = $like;
}

if ($categoryId > 0) {
    $sql .= ' AND b.category_id = :category_id';
    $params[':category_id'] = $categoryId;
}

$sql .= ' GROUP BY b.id';

if ($availOnly) {
    $sql .= ' HAVING available_count > 0';
}

$sql .= ' ORDER BY b.title ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$books = $stmt->fetchAll();

$pageTitle = 'Book Catalogue';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
  <div>
    <h1 class="h3 fw-bold mb-1">Library Catalogue</h1>
    <p class="text-muted mb-0">Browse by academic department or search by title, author, and ISBN.</p>
  </div>
  <div class="text-muted small tabular-nums">
    Showing <strong><?= count($books) ?></strong> title(s)
  </div>
</div>

<!-- Department-Wise Quick Filter Bar -->
<div class="d-flex flex-wrap gap-2 mb-3" role="navigation" aria-label="Department categories">
  <?php
    $allUrl = url('catalog.php' . ($queryText !== '' ? '?q=' . urlencode($queryText) . ($availOnly ? '&available=1' : '') : ($availOnly ? '?available=1' : '')));
  ?>
  <a href="<?= e($allUrl) ?>" class="btn btn-sm <?= $categoryId === 0 ? 'btn-primary' : 'btn-outline-secondary' ?>">
    All Departments
  </a>
  <?php foreach ($categories as $cat): ?>
    <?php
      $qs = ['category' => (int) $cat['id']];
      if ($queryText !== '') {
          $qs['q'] = $queryText;
      }
      if ($availOnly) {
          $qs['available'] = '1';
      }
      $catUrl = url('catalog.php?' . http_build_query($qs));
    ?>
    <a href="<?= e($catUrl) ?>" class="btn btn-sm <?= $categoryId === (int) $cat['id'] ? 'btn-primary' : 'btn-outline-secondary' ?>">
      <?= e($cat['name']) ?> <span class="opacity-75 tabular-nums">(<?= (int) $cat['title_count'] ?>)</span>
    </a>
  <?php endforeach; ?>
</div>

<div class="card mb-4">
  <div class="card-body">
    <form method="get" action="<?= e(url('catalog.php')) ?>" class="row g-3 align-items-end">
      <div class="col-md-5">
        <label for="q" class="form-label">Search Keyword</label>
        <input type="text" class="form-control" id="q" name="q" value="<?= e($queryText) ?>"
               placeholder="Title, author, ISBN, or department...">
      </div>
      <div class="col-md-3">
        <label for="category" class="form-label">Department / Category</label>
        <select class="form-select" id="category" name="category">
          <option value="0">All Departments</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= (int) $cat['id'] ?>" <?= $categoryId === (int) $cat['id'] ? 'selected' : '' ?>>
              <?= e($cat['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <div class="form-check mb-2">
          <input class="form-check-input" type="checkbox" id="available" name="available" value="1" <?= $availOnly ? 'checked' : '' ?>>
          <label class="form-check-label" for="available">Available only</label>
        </div>
      </div>
      <div class="col-md-2 d-grid gap-2 d-md-flex justify-content-md-end">
        <button type="submit" class="btn btn-primary">
          <i class="bi bi-search me-1" aria-hidden="true"></i>Filter
        </button>
        <?php if ($queryText !== '' || $categoryId > 0 || $availOnly): ?>
          <a href="<?= e(url('catalog.php')) ?>" class="btn btn-outline-secondary">Reset</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-body p-0">
    <?php if (empty($books)): ?>
      <div class="empty-state">
        <i class="bi bi-search" aria-hidden="true"></i>
        <h2 class="h6 fw-semibold text-dark">No matching books found</h2>
        <p class="mb-3">Try broadening your search terms or clearing the department filter.</p>
        <a href="<?= e(url('catalog.php')) ?>" class="btn btn-sm btn-outline-primary">Show All Books</a>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              <th>Title &amp; Author</th>
              <th>Department</th>
              <th>ISBN</th>
              <th>Shelf Location</th>
              <th>Availability</th>
              <th class="text-end">Details</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($books as $book): ?>
              <?php
                $avail = (int) $book['available_count'];
                $total = (int) $book['total_copies'];
              ?>
              <tr>
                <td>
                  <a href="<?= e(url('book-details.php?id=' . (int) $book['id'])) ?>" class="fw-semibold text-decoration-none text-dark">
                    <?= e($book['title']) ?>
                  </a>
                  <div class="small text-muted">
                    <?= e($book['author']) ?>
                    <?php if (!empty($book['publication_year'])): ?>
                      &middot; <?= (int) $book['publication_year'] ?>
                    <?php endif; ?>
                  </div>
                </td>
                <td><?= e($book['category_name']) ?></td>
                <td class="tabular-nums small"><?= e($book['isbn']) ?></td>
                <td><?= e($book['shelf_location'] ?: '—') ?></td>
                <td>
                  <?php if ($avail > 0): ?>
                    <?= render_status_badge('available') ?>
                  <?php else: ?>
                    <?= render_status_badge('on_loan') ?>
                  <?php endif; ?>
                  <div class="small text-muted mt-1 tabular-nums"><?= $avail ?> available / <?= $total ?> total</div>
                </td>
                <td class="text-end">
                  <a href="<?= e(url('book-details.php?id=' . (int) $book['id'])) ?>" class="btn btn-sm btn-outline-primary">
                    View Copies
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
