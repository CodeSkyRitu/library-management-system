<?php
/**
 * Book Details, Physical Copy Availability & Member Reservation Page
 */

declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/library_functions.php';

$pdo = get_db_connection();
ensure_system_initialized($pdo);
sync_overdue_and_expired_records($pdo);

$bookId = (int) ($_GET['id'] ?? $_POST['book_id'] ?? 0);
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reserve') {
    verify_csrf_token();
    $member = require_role(['member']);
    $result = place_reservation($pdo, $bookId, (int) $member['id']);
    set_flash($result['ok'] ? 'success' : 'danger', $result['message']);
    redirect('book-details.php?id=' . $bookId);
}

$bookStmt = $pdo->prepare(
    'SELECT b.*, c.name AS category_name
     FROM books b
     INNER JOIN categories c ON c.id = b.category_id
     WHERE b.id = :id
     LIMIT 1'
);
$bookStmt->execute([':id' => $bookId]);
$book = $bookStmt->fetch();

if (!$book || ((int) $book['is_active'] !== 1 && !has_role(['librarian', 'admin']))) {
    set_flash('warning', 'The requested book could not be found.');
    redirect('catalog.php');
}

$copiesStmt = $pdo->prepare(
    "SELECT id, accession_number, condition_status, status, notes
     FROM book_copies
     WHERE book_id = :book_id AND status != 'retired'
     ORDER BY accession_number ASC"
);
$copiesStmt->execute([':book_id' => $bookId]);
$copies = $copiesStmt->fetchAll();

$availableCount = 0;
foreach ($copies as $c) {
    if ($c['status'] === 'available') {
        $availableCount++;
    }
}

$pendingQueueStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM reservations WHERE book_id = :book_id AND status IN ('pending', 'ready')"
);
$pendingQueueStmt->execute([':book_id' => $bookId]);
$activeReservations = (int) $pendingQueueStmt->fetchColumn();

$memberHasReservation = false;
$memberHasLoan = false;
if ($user && $user['role_name'] === 'member') {
    $mr = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE book_id = :bid AND user_id = :uid AND status IN ('pending', 'ready')");
    $mr->execute([':bid' => $bookId, ':uid' => (int) $user['id']]);
    $memberHasReservation = (int) $mr->fetchColumn() > 0;

    $ml = $pdo->prepare(
        "SELECT COUNT(*) FROM loans l INNER JOIN book_copies bc ON bc.id = l.copy_id
         WHERE bc.book_id = :bid AND l.user_id = :uid AND l.status IN ('active', 'overdue')"
    );
    $ml->execute([':bid' => $bookId, ':uid' => (int) $user['id']]);
    $memberHasLoan = (int) $ml->fetchColumn() > 0;
}

$pageTitle = $book['title'];
require_once __DIR__ . '/includes/header.php';
?>

<div class="mb-3">
  <a href="<?= e(url('catalog.php')) ?>" class="btn btn-sm btn-outline-secondary">
    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to Catalogue
  </a>
</div>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-body p-4">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
          <span class="text-muted small fw-medium"><?= e($book['category_name']) ?></span>
          <?php if ((int) $book['is_active'] !== 1): ?>
            <?= render_status_badge('inactive') ?>
          <?php endif; ?>
        </div>
        <h1 class="h3 fw-bold mb-1"><?= e($book['title']) ?></h1>
        <p class="text-muted fs-6 mb-4">by <?= e($book['author']) ?></p>

        <dl class="row mb-4 small">
          <dt class="col-sm-4 text-muted">ISBN</dt>
          <dd class="col-sm-8 tabular-nums"><?= e($book['isbn']) ?></dd>

          <dt class="col-sm-4 text-muted">Publisher</dt>
          <dd class="col-sm-8"><?= e($book['publisher'] ?: '—') ?></dd>

          <dt class="col-sm-4 text-muted">Publication Year</dt>
          <dd class="col-sm-8 tabular-nums"><?= !empty($book['publication_year']) ? (int) $book['publication_year'] : '—' ?></dd>

          <dt class="col-sm-4 text-muted">Shelf Location</dt>
          <dd class="col-sm-8"><?= e($book['shelf_location'] ?: '—') ?></dd>

          <dt class="col-sm-4 text-muted">Active Reservations</dt>
          <dd class="col-sm-8 tabular-nums"><?= $activeReservations ?></dd>
        </dl>

        <?php if (!empty($book['description'])): ?>
          <h2 class="h6 fw-semibold">Description</h2>
          <p class="text-secondary mb-0"><?= nl2br(e($book['description'])) ?></p>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card mb-4">
      <div class="card-body p-4">
        <h2 class="h5 fw-semibold mb-3">Borrowing &amp; Reservation</h2>

        <?php if ($availableCount > 0): ?>
          <div class="alert alert-success d-flex align-items-start gap-2 mb-3">
            <i class="bi bi-check-circle-fill mt-1" aria-hidden="true"></i>
            <div>
              <strong><?= $availableCount ?></strong> of <?= count($copies) ?> physical copy/copies currently available on shelf
              <strong><?= e($book['shelf_location'] ?: 'Main Stacks') ?></strong>.
              Visit the circulation desk with your Member ID to borrow this title.
            </div>
          </div>
        <?php else: ?>
          <div class="alert alert-warning d-flex align-items-start gap-2 mb-3">
            <i class="bi bi-exclamation-circle-fill mt-1" aria-hidden="true"></i>
            <div>
              All physical copies are currently unavailable. Eligible members can place a reservation to hold the next available copy.
            </div>
          </div>

          <?php if ($user && $user['role_name'] === 'member'): ?>
            <?php if ($memberHasLoan): ?>
              <p class="small text-muted mb-0">You currently have a copy of this book on loan.</p>
            <?php elseif ($memberHasReservation): ?>
              <p class="small text-success fw-medium mb-2">You already have an active reservation for this title.</p>
              <a href="<?= e(url('member/reservations.php')) ?>" class="btn btn-outline-primary btn-sm">View My Reservations</a>
            <?php else: ?>
              <form method="post" action="<?= e(url('book-details.php?id=' . (int) $book['id'])) ?>"
                    data-confirm="Place a reservation for &quot;<?= e($book['title']) ?>&quot;?"
                    data-confirm-label="Place Reservation">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reserve">
                <input type="hidden" name="book_id" value="<?= (int) $book['id'] ?>">
                <button type="submit" class="btn btn-primary w-100">
                  <i class="bi bi-bookmark-plus me-1" aria-hidden="true"></i>Place Reservation
                </button>
              </form>
            <?php endif; ?>
          <?php elseif (!$user): ?>
            <a href="<?= e(url('login.php')) ?>" class="btn btn-outline-primary w-100">Sign In to Place a Reservation</a>
          <?php endif; ?>
        <?php endif; ?>

        <?php if (has_role(['librarian', 'admin'])): ?>
          <hr>
          <div class="d-flex gap-2 flex-wrap">
            <a href="<?= e(url('staff/book-copies.php?book_id=' . (int) $book['id'])) ?>" class="btn btn-sm btn-outline-secondary">
              <i class="bi bi-upc-scan me-1" aria-hidden="true"></i>Manage Copies
            </a>
            <a href="<?= e(url('staff/loans.php')) ?>" class="btn btn-sm btn-outline-primary">
              <i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>Issue / Return Desk
            </a>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header bg-white py-3">
        <h2 class="h6 mb-0 fw-semibold">Physical Copies (<?= count($copies) ?>)</h2>
      </div>
      <div class="card-body p-0">
        <?php if (empty($copies)): ?>
          <div class="empty-state py-4">
            <p class="mb-0 small">No active physical copies recorded.</p>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-sm mb-0">
              <thead>
                <tr>
                  <th>Accession #</th>
                  <th>Condition</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($copies as $copy): ?>
                  <tr>
                    <td class="tabular-nums fw-medium"><?= e($copy['accession_number']) ?></td>
                    <td><?= render_status_badge($copy['condition_status']) ?></td>
                    <td><?= render_status_badge($copy['status']) ?></td>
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

<?php require_once __DIR__ . '/includes/footer.php'; ?>
