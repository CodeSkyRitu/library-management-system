<?php
/**
 * Staff Physical Book Copy Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/library_functions.php';

$staff = require_role(['librarian', 'admin']);
$pdo = get_db_connection();

$bookId = (int) ($_GET['book_id'] ?? $_POST['book_id'] ?? 0);
$bookStmt = $pdo->prepare('SELECT b.*, c.name AS category_name FROM books b INNER JOIN categories c ON c.id = b.category_id WHERE b.id = :id LIMIT 1');
$bookStmt->execute([':id' => $bookId]);
$book = $bookStmt->fetch();

if (!$book) {
    set_flash('warning', 'Book record not found.');
    redirect('staff/books.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_copy') {
        $accession = strtoupper(trim((string) ($_POST['accession_number'] ?? '')));
        $condition = (string) ($_POST['condition_status'] ?? 'good');
        $notes = trim((string) ($_POST['notes'] ?? ''));

        if ($accession === '' || mb_strlen($accession) < 3) {
            $errors[] = 'Please provide a unique accession number (at least 3 characters).';
        }
        if (!in_array($condition, ['good', 'fair', 'damaged'], true)) {
            $condition = 'good';
        }

        if (empty($errors)) {
            try {
                $ins = $pdo->prepare(
                    "INSERT INTO book_copies (book_id, accession_number, condition_status, status, notes)
                     VALUES (:book_id, :acc, :cond, 'available', :notes)"
                );
                $ins->execute([
                    ':book_id' => $bookId,
                    ':acc'     => $accession,
                    ':cond'    => $condition,
                    ':notes'   => $notes !== '' ? $notes : null,
                ]);
                $copyId = (int) $pdo->lastInsertId();
                log_audit($pdo, (int) $staff['id'], 'copy_added', 'book_copy', $copyId, 'Added copy ' . $accession . ' for "' . $book['title'] . '".');
                set_flash('success', 'Copy ' . $accession . ' added.');
                redirect('staff/book-copies.php?book_id=' . $bookId);
            } catch (Throwable $e) {
                $errors[] = 'Accession number "' . $accession . '" is already in use.';
            }
        }
    } elseif ($action === 'update_copy') {
        $copyId = (int) ($_POST['copy_id'] ?? 0);
        $condition = (string) ($_POST['condition_status'] ?? 'good');
        $newStatus = (string) ($_POST['status'] ?? 'available');
        $notes = trim((string) ($_POST['notes'] ?? ''));

        $curStmt = $pdo->prepare('SELECT * FROM book_copies WHERE id = :id AND book_id = :bid LIMIT 1');
        $curStmt->execute([':id' => $copyId, ':bid' => $bookId]);
        $cur = $curStmt->fetch();

        if (!$cur) {
            $errors[] = 'Copy not found.';
        } elseif ($cur['status'] === 'on_loan' && $newStatus !== 'on_loan') {
            $errors[] = 'Copy ' . $cur['accession_number'] . ' is currently on loan. Return it through Circulation before changing availability.';
        } elseif ($cur['status'] === 'reserved' && $newStatus !== 'reserved') {
            $errors[] = 'Copy ' . $cur['accession_number'] . ' is currently held for a reservation. Cancel or fulfill the reservation first.';
        } else {
            if (!in_array($condition, ['good', 'fair', 'damaged'], true)) {
                $condition = 'good';
            }
            if (!in_array($newStatus, ['available', 'maintenance', 'retired', 'on_loan', 'reserved'], true)) {
                $newStatus = $cur['status'];
            }
            $upd = $pdo->prepare(
                'UPDATE book_copies SET condition_status = :cond, status = :status, notes = :notes WHERE id = :id'
            );
            $upd->execute([
                ':cond'   => $condition,
                ':status' => $newStatus,
                ':notes'  => $notes !== '' ? $notes : null,
                ':id'     => $copyId,
            ]);
            log_audit($pdo, (int) $staff['id'], 'copy_updated', 'book_copy', $copyId, 'Updated copy ' . $cur['accession_number'] . ' status to ' . $newStatus . '.');
            set_flash('success', 'Copy ' . $cur['accession_number'] . ' updated.');
            redirect('staff/book-copies.php?book_id=' . $bookId);
        }
    }
}

$copiesStmt = $pdo->prepare('SELECT * FROM book_copies WHERE book_id = :bid ORDER BY accession_number ASC');
$copiesStmt->execute([':bid' => $bookId]);
$copies = $copiesStmt->fetchAll();

$suggestedAccession = sprintf('BK-%d-%03d-%d', (int) date('Y'), $bookId, count($copies) + 1);

$pageTitle = 'Manage Physical Copies';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
  <div>
    <h1 class="h3 fw-bold mb-1">Physical Copies: <?= e($book['title']) ?></h1>
    <p class="text-muted mb-0"><?= e($book['author']) ?> &middot; ISBN <span class="tabular-nums"><?= e($book['isbn']) ?></span> &middot; <?= e($book['category_name']) ?></p>
  </div>
  <a href="<?= e(url('staff/books.php')) ?>" class="btn btn-outline-secondary">
    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to Books
  </a>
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
    <div class="card">
      <div class="card-header bg-white py-3">
        <h2 class="h5 mb-0 fw-semibold">Add Physical Copy</h2>
      </div>
      <div class="card-body">
        <form method="post" action="<?= e(url('staff/book-copies.php?book_id=' . $bookId)) ?>" class="needs-validation" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add_copy">
          <input type="hidden" name="book_id" value="<?= $bookId ?>">

          <div class="mb-3">
            <label for="accession_number" class="form-label required">Accession / Barcode #</label>
            <input type="text" class="form-control" id="accession_number" name="accession_number"
                   value="<?= e($suggestedAccession) ?>" required minlength="3" maxlength="40">
            <div class="invalid-feedback">Unique accession number is required.</div>
          </div>

          <div class="mb-3">
            <label for="condition_status" class="form-label required">Physical Condition</label>
            <select class="form-select" id="condition_status" name="condition_status">
              <option value="good">Good</option>
              <option value="fair">Fair</option>
              <option value="damaged">Damaged</option>
            </select>
          </div>

          <div class="mb-3">
            <label for="notes" class="form-label">Notes (Optional)</label>
            <input type="text" class="form-control" id="notes" name="notes" maxlength="255" placeholder="e.g., Hardcover edition">
          </div>

          <button type="submit" class="btn btn-primary w-100">
            <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Add Copy
          </button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card">
      <div class="card-header bg-white py-3">
        <h2 class="h5 mb-0 fw-semibold">Recorded Copies (<?= count($copies) ?>)</h2>
      </div>
      <div class="card-body p-0">
        <?php if (empty($copies)): ?>
          <div class="empty-state">
            <i class="bi bi-upc" aria-hidden="true"></i>
            <p class="mb-0">No physical copies exist for this title yet. Add one on the left.</p>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover mb-0">
              <thead>
                <tr>
                  <th>Accession #</th>
                  <th>Current Status</th>
                  <th>Update Condition &amp; Availability</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($copies as $copy): ?>
                  <?php $locked = in_array($copy['status'], ['on_loan', 'reserved'], true); ?>
                  <tr>
                    <td class="tabular-nums fw-semibold">
                      <?= e($copy['accession_number']) ?>
                      <?php if (!empty($copy['notes'])): ?>
                        <div class="small fw-normal text-muted"><?= e($copy['notes']) ?></div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?= render_status_badge($copy['status']) ?>
                      <div class="mt-1"><?= render_status_badge($copy['condition_status']) ?></div>
                    </td>
                    <td>
                      <form method="post" action="<?= e(url('staff/book-copies.php?book_id=' . $bookId)) ?>" class="row g-2 align-items-center">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_copy">
                        <input type="hidden" name="book_id" value="<?= $bookId ?>">
                        <input type="hidden" name="copy_id" value="<?= (int) $copy['id'] ?>">

                        <div class="col-sm-3">
                          <select name="condition_status" class="form-select form-select-sm" aria-label="Condition">
                            <option value="good" <?= $copy['condition_status'] === 'good' ? 'selected' : '' ?>>Good</option>
                            <option value="fair" <?= $copy['condition_status'] === 'fair' ? 'selected' : '' ?>>Fair</option>
                            <option value="damaged" <?= $copy['condition_status'] === 'damaged' ? 'selected' : '' ?>>Damaged</option>
                          </select>
                        </div>

                        <div class="col-sm-4">
                          <?php if ($locked): ?>
                            <input type="hidden" name="status" value="<?= e($copy['status']) ?>">
                            <input type="text" class="form-control form-control-sm bg-light" value="<?= e(ucfirst(str_replace('_', ' ', $copy['status']))) ?> (Locked)" disabled>
                          <?php else: ?>
                            <select name="status" class="form-select form-select-sm" aria-label="Availability status">
                              <option value="available" <?= $copy['status'] === 'available' ? 'selected' : '' ?>>Available</option>
                              <option value="maintenance" <?= $copy['status'] === 'maintenance' ? 'selected' : '' ?>>Maintenance</option>
                              <option value="retired" <?= $copy['status'] === 'retired' ? 'selected' : '' ?>>Retired</option>
                            </select>
                          <?php endif; ?>
                        </div>

                        <div class="col-sm-3">
                          <input type="text" name="notes" class="form-control form-control-sm" value="<?= e($copy['notes'] ?? '') ?>" placeholder="Notes" maxlength="255" aria-label="Copy notes">
                        </div>

                        <div class="col-sm-2 d-grid">
                          <button type="submit" class="btn btn-sm btn-outline-primary">Save</button>
                        </div>
                      </form>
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
