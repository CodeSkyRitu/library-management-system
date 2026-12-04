<?php
/**
 * Staff Book Catalogue Management (Add, Edit, Deactivate/Reactivate Books)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/library_functions.php';

$staff = require_role(['librarian', 'admin']);
$pdo = get_db_connection();

$errors = [];
$editBook = null;

if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $stmt = $pdo->prepare('SELECT * FROM books WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $editBook = $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_book') {
        $bookId          = (int) ($_POST['book_id'] ?? 0);
        $title           = trim((string) ($_POST['title'] ?? ''));
        $author          = trim((string) ($_POST['author'] ?? ''));
        $isbn            = preg_replace('/[^0-9Xx-]/', '', trim((string) ($_POST['isbn'] ?? '')));
        $categoryId      = (int) ($_POST['category_id'] ?? 0);
        $publisher       = trim((string) ($_POST['publisher'] ?? ''));
        $publicationYear = trim((string) ($_POST['publication_year'] ?? ''));
        $shelfLocation   = trim((string) ($_POST['shelf_location'] ?? ''));
        $description     = trim((string) ($_POST['description'] ?? ''));
        $initialCopies   = max(0, min(50, (int) ($_POST['initial_copies'] ?? 0)));

        if ($title === '') {
            $errors[] = 'Book title is required.';
        }
        if ($author === '') {
            $errors[] = 'Author name is required.';
        }
        if ($isbn === '' || strlen(str_replace('-', '', $isbn)) < 10) {
            $errors[] = 'Please enter a valid ISBN (10 or 13 characters).';
        }
        if ($categoryId <= 0) {
            $errors[] = 'Please select a category.';
        }

        $yearVal = null;
        if ($publicationYear !== '') {
            $yearInt = (int) $publicationYear;
            if ($yearInt < 1450 || $yearInt > ((int) date('Y') + 1)) {
                $errors[] = 'Publication year must be between 1450 and next year.';
            } else {
                $yearVal = $yearInt;
            }
        }

        if (empty($errors)) {
            $dupStmt = $pdo->prepare('SELECT id FROM books WHERE isbn = :isbn AND id != :id LIMIT 1');
            $dupStmt->execute([':isbn' => $isbn, ':id' => $bookId]);
            if ($dupStmt->fetch()) {
                $errors[] = 'Another book record already uses that ISBN.';
            }
        }

        if (empty($errors)) {
            $pdo->beginTransaction();
            try {
                if ($bookId > 0) {
                    $upd = $pdo->prepare(
                        'UPDATE books
                         SET title = :title, author = :author, isbn = :isbn, category_id = :cat_id,
                             publisher = :publisher, publication_year = :pub_year, shelf_location = :shelf, description = :desc
                         WHERE id = :id'
                    );
                    $upd->execute([
                        ':title'     => $title,
                        ':author'    => $author,
                        ':isbn'      => $isbn,
                        ':cat_id'    => $categoryId,
                        ':publisher' => $publisher !== '' ? $publisher : null,
                        ':pub_year'  => $yearVal,
                        ':shelf'     => $shelfLocation !== '' ? $shelfLocation : null,
                        ':desc'      => $description !== '' ? $description : null,
                        ':id'        => $bookId,
                    ]);
                    log_audit($pdo, (int) $staff['id'], 'book_updated', 'book', $bookId, 'Updated book "' . $title . '".');
                    $msg = 'Book record updated.';
                } else {
                    $ins = $pdo->prepare(
                        'INSERT INTO books (title, author, isbn, category_id, publisher, publication_year, shelf_location, description, is_active)
                         VALUES (:title, :author, :isbn, :cat_id, :publisher, :pub_year, :shelf, :desc, 1)'
                    );
                    $ins->execute([
                        ':title'     => $title,
                        ':author'    => $author,
                        ':isbn'      => $isbn,
                        ':cat_id'    => $categoryId,
                        ':publisher' => $publisher !== '' ? $publisher : null,
                        ':pub_year'  => $yearVal,
                        ':shelf'     => $shelfLocation !== '' ? $shelfLocation : null,
                        ':desc'      => $description !== '' ? $description : null,
                    ]);
                    $newBookId = (int) $pdo->lastInsertId();

                    if ($initialCopies > 0) {
                        $copyIns = $pdo->prepare(
                            "INSERT INTO book_copies (book_id, accession_number, condition_status, status)
                             VALUES (:book_id, :acc, 'good', 'available')"
                        );
                        for ($i = 1; $i <= $initialCopies; $i++) {
                            $accNum = sprintf('BK-%d-%03d-%d', (int) date('Y'), $newBookId, $i);
                            $copyIns->execute([
                                ':book_id' => $newBookId,
                                ':acc'     => $accNum,
                            ]);
                        }
                    }

                    log_audit($pdo, (int) $staff['id'], 'book_added', 'book', $newBookId, sprintf('Added book "%s" with %d initial copy/copies.', $title, $initialCopies));
                    $msg = 'Book "' . $title . '" added to the catalogue.';
                }
                $pdo->commit();
                set_flash('success', $msg);
                redirect('staff/books.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('BookShelf save_book error: ' . $e->getMessage());
                $errors[] = 'Could not save the book record.';
            }
        }
    } elseif ($action === 'toggle_active') {
        $bookId = (int) ($_POST['book_id'] ?? 0);
        $newState = (int) ($_POST['is_active'] ?? 0) === 1 ? 1 : 0;

        if ($newState === 0) {
            $activeLoanCheck = $pdo->prepare(
                "SELECT COUNT(*) FROM loans l INNER JOIN book_copies bc ON bc.id = l.copy_id
                 WHERE bc.book_id = :bid AND l.status IN ('active', 'overdue')"
            );
            $activeLoanCheck->execute([':bid' => $bookId]);
            if ((int) $activeLoanCheck->fetchColumn() > 0) {
                set_flash('danger', 'Cannot deactivate a book that currently has copies on loan.');
                redirect('staff/books.php');
            }
        }

        $pdo->prepare('UPDATE books SET is_active = :state WHERE id = :id')
            ->execute([':state' => $newState, ':id' => $bookId]);

        log_audit($pdo, (int) $staff['id'], $newState === 1 ? 'book_reactivated' : 'book_deactivated', 'book', $bookId);
        set_flash('success', $newState === 1 ? 'Book record reactivated.' : 'Book record deactivated.');
        redirect('staff/books.php');
    } elseif ($action === 'add_category') {
        $catName = trim((string) ($_POST['category_name'] ?? ''));
        if ($catName === '') {
            $errors[] = 'Category name cannot be empty.';
        } else {
            try {
                $pdo->prepare('INSERT INTO categories (name) VALUES (:name)')->execute([':name' => $catName]);
                log_audit($pdo, (int) $staff['id'], 'category_added', 'category', (int) $pdo->lastInsertId(), 'Added category "' . $catName . '".');
                set_flash('success', 'Category "' . $catName . '" added.');
                redirect('staff/books.php');
            } catch (Throwable $e) {
                $errors[] = 'That category name already exists.';
            }
        }
    }
}

$categories = $pdo->query(
    "SELECT id, name FROM categories
     ORDER BY FIELD(name, 'LAW', 'BBA', 'CSE', 'EEE', 'Sociology', 'English'), name ASC"
)->fetchAll();

$search = trim((string) ($_GET['q'] ?? ''));
$sql = "SELECT b.*, c.name AS category_name,
               SUM(CASE WHEN bc.status = 'available' THEN 1 ELSE 0 END) AS available_count,
               COUNT(bc.id) AS total_copies
        FROM books b
        INNER JOIN categories c ON c.id = b.category_id
        LEFT JOIN book_copies bc ON bc.book_id = b.id AND bc.status != 'retired'";
$params = [];
if ($search !== '') {
    $sql .= ' WHERE b.title LIKE :q1 OR b.author LIKE :q2 OR b.isbn LIKE :q3';
    $like = '%' . $search . '%';
    $params = [':q1' => $like, ':q2' => $like, ':q3' => $like];
}
$sql .= ' GROUP BY b.id ORDER BY b.is_active DESC, b.title ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$books = $stmt->fetchAll();

$pageTitle = 'Manage Books';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
  <div>
    <h1 class="h3 fw-bold mb-1">Book Catalogue Management</h1>
    <p class="text-muted mb-0">Add new titles, edit bibliographic records, deactivate retired titles, and manage physical copies.</p>
  </div>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger" role="alert">
    <ul class="mb-0 ps-3">
      <?php foreach ($errors as $error): ?>
        <li><?= e($error) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="card mb-4">
      <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h2 class="h5 mb-0 fw-semibold"><?= $editBook ? 'Edit Book Record' : 'Add New Book' ?></h2>
        <?php if ($editBook): ?>
          <a href="<?= e(url('staff/books.php')) ?>" class="btn btn-sm btn-outline-secondary">Cancel Edit</a>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <form method="post" action="<?= e(url('staff/books.php')) ?>" class="needs-validation" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_book">
          <input type="hidden" name="book_id" value="<?= $editBook ? (int) $editBook['id'] : 0 ?>">

          <div class="mb-3">
            <label for="title" class="form-label required">Title</label>
            <input type="text" class="form-control" id="title" name="title"
                   value="<?= e($editBook['title'] ?? '') ?>" required maxlength="200">
            <div class="invalid-feedback">Please enter the book title.</div>
          </div>

          <div class="mb-3">
            <label for="author" class="form-label required">Author</label>
            <input type="text" class="form-control" id="author" name="author"
                   value="<?= e($editBook['author'] ?? '') ?>" required maxlength="150">
            <div class="invalid-feedback">Please enter the author name.</div>
          </div>

          <div class="row g-2 mb-3">
            <div class="col-sm-6">
              <label for="isbn" class="form-label required">ISBN</label>
              <input type="text" class="form-control" id="isbn" name="isbn"
                     value="<?= e($editBook['isbn'] ?? '') ?>" required maxlength="20">
              <div class="invalid-feedback">Valid ISBN required.</div>
            </div>
            <div class="col-sm-6">
              <label for="category_id" class="form-label required">Category</label>
              <select class="form-select" id="category_id" name="category_id" required>
                <option value="">Select...</option>
                <?php foreach ($categories as $cat): ?>
                  <option value="<?= (int) $cat['id'] ?>" <?= ($editBook && (int) $editBook['category_id'] === (int) $cat['id']) ? 'selected' : '' ?>>
                    <?= e($cat['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback">Select a category.</div>
            </div>
          </div>

          <div class="row g-2 mb-3">
            <div class="col-sm-6">
              <label for="publisher" class="form-label">Publisher</label>
              <input type="text" class="form-control" id="publisher" name="publisher"
                     value="<?= e($editBook['publisher'] ?? '') ?>" maxlength="120">
            </div>
            <div class="col-sm-3">
              <label for="publication_year" class="form-label">Year</label>
              <input type="number" class="form-control" id="publication_year" name="publication_year"
                     value="<?= e((string) ($editBook['publication_year'] ?? '')) ?>" min="1450" max="<?= (int) date('Y') + 1 ?>">
            </div>
            <div class="col-sm-3">
              <label for="shelf_location" class="form-label">Shelf</label>
              <input type="text" class="form-control" id="shelf_location" name="shelf_location"
                     value="<?= e($editBook['shelf_location'] ?? '') ?>" maxlength="60" placeholder="CS-A1">
            </div>
          </div>

          <div class="mb-3">
            <label for="description" class="form-label">Description</label>
            <textarea class="form-control" id="description" name="description" rows="2"><?= e($editBook['description'] ?? '') ?></textarea>
          </div>

          <?php if (!$editBook): ?>
            <div class="mb-3">
              <label for="initial_copies" class="form-label">Initial Physical Copies to Create</label>
              <input type="number" class="form-control" id="initial_copies" name="initial_copies" value="1" min="0" max="50">
              <div class="form-text">You can add or edit individual copies afterwards.</div>
            </div>
          <?php endif; ?>

          <button type="submit" class="btn btn-primary w-100">
            <i class="bi bi-save me-1" aria-hidden="true"></i><?= $editBook ? 'Update Book' : 'Save Book' ?>
          </button>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-header bg-white py-3">
        <h2 class="h6 mb-0 fw-semibold">Quick Add Category</h2>
      </div>
      <div class="card-body">
        <form method="post" action="<?= e(url('staff/books.php')) ?>" class="d-flex gap-2 needs-validation" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add_category">
          <input type="text" class="form-control" name="category_name" placeholder="New category name" required maxlength="80">
          <button type="submit" class="btn btn-outline-primary text-nowrap">Add</button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card">
      <div class="card-header bg-white py-3 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
        <h2 class="h5 mb-0 fw-semibold">Catalogue Records (<?= count($books) ?>)</h2>
        <form method="get" action="<?= e(url('staff/books.php')) ?>" class="d-flex gap-2">
          <input type="text" class="form-control form-control-sm" name="q" value="<?= e($search) ?>" placeholder="Search title, author, ISBN">
          <button type="submit" class="btn btn-sm btn-outline-primary">Search</button>
          <?php if ($search !== ''): ?>
            <a href="<?= e(url('staff/books.php')) ?>" class="btn btn-sm btn-outline-secondary">Clear</a>
          <?php endif; ?>
        </form>
      </div>
      <div class="card-body p-0">
        <?php if (empty($books)): ?>
          <div class="empty-state">
            <i class="bi bi-bookshelf" aria-hidden="true"></i>
            <p class="mb-0">No book records matched your search.</p>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover mb-0">
              <thead>
                <tr>
                  <th>Title &amp; Author</th>
                  <th>Category / Shelf</th>
                  <th>Copies</th>
                  <th>Status</th>
                  <th class="text-end">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($books as $b): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?= e($b['title']) ?></div>
                      <div class="small text-muted"><?= e($b['author']) ?> &middot; <span class="tabular-nums"><?= e($b['isbn']) ?></span></div>
                    </td>
                    <td class="small">
                      <?= e($b['category_name']) ?><br>
                      <span class="text-muted">Shelf: <?= e($b['shelf_location'] ?: '—') ?></span>
                    </td>
                    <td class="tabular-nums small">
                      <strong><?= (int) $b['available_count'] ?></strong> avail / <?= (int) $b['total_copies'] ?> total
                    </td>
                    <td>
                      <?= (int) $b['is_active'] === 1 ? render_status_badge('active') : render_status_badge('inactive') ?>
                    </td>
                    <td class="text-end">
                      <div class="d-inline-flex gap-1">
                        <a href="<?= e(url('staff/book-copies.php?book_id=' . (int) $b['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Manage Copies">
                          Copies
                        </a>
                        <a href="<?= e(url('staff/books.php?edit=' . (int) $b['id'])) ?>" class="btn btn-sm btn-outline-secondary" title="Edit">
                          Edit
                        </a>
                        <form method="post" action="<?= e(url('staff/books.php')) ?>"
                              data-confirm="<?= (int) $b['is_active'] === 1 ? 'Deactivate' : 'Reactivate' ?> &quot;<?= e($b['title']) ?>&quot;?"
                              data-confirm-style="<?= (int) $b['is_active'] === 1 ? 'btn-danger' : 'btn-success' ?>">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="toggle_active">
                          <input type="hidden" name="book_id" value="<?= (int) $b['id'] ?>">
                          <input type="hidden" name="is_active" value="<?= (int) $b['is_active'] === 1 ? 0 : 1 ?>">
                          <button type="submit" class="btn btn-sm <?= (int) $b['is_active'] === 1 ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                            <?= (int) $b['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                          </button>
                        </form>
                      </div>
                    </td>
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
