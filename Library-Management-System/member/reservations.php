<?php
/**
 * Member Reservations Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/library_functions.php';

$member = require_role(['member']);
$pdo = get_db_connection();
sync_overdue_and_expired_records($pdo);

$uid = (int) $member['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    verify_csrf_token();
    $resId = (int) ($_POST['reservation_id'] ?? 0);
    $result = cancel_reservation($pdo, $resId, $uid, false);
    set_flash($result['ok'] ? 'success' : 'danger', $result['message']);
    redirect('member/reservations.php');
}

$stmt = $pdo->prepare(
    "SELECT r.*, b.title, b.author, b.shelf_location, bc.accession_number
     FROM reservations r
     INNER JOIN books b ON b.id = r.book_id
     LEFT JOIN book_copies bc ON bc.id = r.copy_id
     WHERE r.user_id = :uid
     ORDER BY FIELD(r.status, 'ready', 'pending', 'fulfilled', 'cancelled', 'expired'), r.reserved_at DESC"
);
$stmt->execute([':uid' => $uid]);
$reservations = $stmt->fetchAll();

$pageTitle = 'My Reservations';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h1 class="h3 fw-bold mb-1">My Reservations</h1>
    <p class="text-muted mb-0">Track queued book requests and collect books once they are marked ready.</p>
  </div>
  <a href="<?= e(url('catalog.php')) ?>" class="btn btn-outline-primary">
    <i class="bi bi-search me-1" aria-hidden="true"></i>Browse Catalogue
  </a>
</div>

<div class="card">
  <div class="card-body p-0">
    <?php if (empty($reservations)): ?>
      <div class="empty-state">
        <i class="bi bi-bookmark-check" aria-hidden="true"></i>
        <h2 class="h6 fw-semibold text-dark">No reservations yet</h2>
        <p class="mb-3">When all copies of a book are checked out, you can reserve it from the book details page.</p>
        <a href="<?= e(url('catalog.php')) ?>" class="btn btn-sm btn-primary">Search Books</a>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              <th>Book</th>
              <th>Reserved On</th>
              <th>Hold Details</th>
              <th>Status</th>
              <th class="text-end">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($reservations as $res): ?>
              <tr>
                <td>
                  <a href="<?= e(url('book-details.php?id=' . (int) $res['book_id'])) ?>" class="fw-semibold text-decoration-none text-dark">
                    <?= e($res['title']) ?>
                  </a>
                  <div class="small text-muted"><?= e($res['author']) ?></div>
                </td>
                <td class="tabular-nums small"><?= format_date($res['reserved_at']) ?></td>
                <td class="small">
                  <?php if ($res['status'] === 'ready'): ?>
                    <div>Copy <strong class="tabular-nums"><?= e($res['accession_number']) ?></strong> held at desk</div>
                    <div class="text-success fw-medium">Collect before <?= format_date($res['expires_at']) ?></div>
                  <?php elseif ($res['status'] === 'fulfilled'): ?>
                    Collected <?= format_date($res['fulfilled_at']) ?>
                  <?php else: ?>
                    —
                  <?php endif; ?>
                </td>
                <td><?= render_status_badge($res['status']) ?></td>
                <td class="text-end">
                  <?php if (in_array($res['status'], ['pending', 'ready'], true)): ?>
                    <form method="post" action="<?= e(url('member/reservations.php')) ?>"
                          data-confirm="Cancel your reservation for &quot;<?= e($res['title']) ?>&quot;?"
                          data-confirm-style="btn-danger"
                          data-confirm-label="Cancel Reservation">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="cancel">
                      <input type="hidden" name="reservation_id" value="<?= (int) $res['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger">Cancel</button>
                    </form>
                  <?php else: ?>
                    <span class="text-muted small">—</span>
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
