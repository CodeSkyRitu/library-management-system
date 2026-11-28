<?php
/**
 * Staff Reservation Management Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/library_functions.php';

$staff = require_role(['librarian', 'admin']);
$pdo = get_db_connection();
sync_overdue_and_expired_records($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = $_POST['action'] ?? '';
    $resId  = (int) ($_POST['reservation_id'] ?? 0);

    if ($action === 'mark_ready') {
        $copyId = (int) ($_POST['copy_id'] ?? 0);
        $res = mark_reservation_ready($pdo, $resId, $copyId, (int) $staff['id']);
        set_flash($res['ok'] ? 'success' : 'danger', $res['message']);
    } elseif ($action === 'fulfill') {
        $res = fulfill_reservation($pdo, $resId, (int) $staff['id']);
        set_flash($res['ok'] ? 'success' : 'danger', $res['message']);
    } elseif ($action === 'cancel') {
        $res = cancel_reservation($pdo, $resId, (int) $staff['id'], true);
        set_flash($res['ok'] ? 'success' : 'danger', $res['message']);
    }
    redirect('staff/reservations.php');
}

$reservations = $pdo->query(
    "SELECT r.*, b.title, b.author, u.full_name AS member_name, u.student_staff_id,
            bc.accession_number AS held_accession
     FROM reservations r
     INNER JOIN books b ON b.id = r.book_id
     INNER JOIN users u ON u.id = r.user_id
     LEFT JOIN book_copies bc ON bc.id = r.copy_id
     ORDER BY FIELD(r.status, 'ready', 'pending', 'fulfilled', 'cancelled', 'expired'), r.reserved_at ASC"
)->fetchAll();

// Fetch available copies grouped by book_id for pending reservations
$availCopiesRows = $pdo->query(
    "SELECT id, book_id, accession_number FROM book_copies WHERE status = 'available' ORDER BY accession_number ASC"
)->fetchAll();
$availByBook = [];
foreach ($availCopiesRows as $row) {
    $availByBook[(int) $row['book_id']][] = $row;
}

$pageTitle = 'Manage Reservations';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
  <h1 class="h3 fw-bold mb-1">Reservation Management</h1>
  <p class="text-muted mb-0">Hold returned copies for pending reservations, fulfill ready pickups, or cancel expired holds.</p>
</div>

<div class="card">
  <div class="card-body p-0">
    <?php if (empty($reservations)): ?>
      <div class="empty-state">
        <i class="bi bi-bookmark-star" aria-hidden="true"></i>
        <p class="mb-0">No reservations have been recorded yet.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              <th>Member</th>
              <th>Book</th>
              <th>Reserved / Hold</th>
              <th>Status</th>
              <th class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($reservations as $res): ?>
              <?php $bookAvailCopies = $availByBook[(int) $res['book_id']] ?? []; ?>
              <tr>
                <td>
                  <div class="fw-semibold"><?= e($res['member_name']) ?></div>
                  <div class="small text-muted tabular-nums"><?= e($res['student_staff_id']) ?></div>
                </td>
                <td>
                  <div class="fw-medium"><?= e($res['title']) ?></div>
                  <div class="small text-muted"><?= e($res['author']) ?></div>
                </td>
                <td class="small tabular-nums">
                  <div>Requested: <?= format_date($res['reserved_at']) ?></div>
                  <?php if ($res['status'] === 'ready'): ?>
                    <div class="text-success fw-medium">Held: <?= e($res['held_accession']) ?> (until <?= format_date($res['expires_at']) ?>)</div>
                  <?php elseif ($res['status'] === 'fulfilled'): ?>
                    <div class="text-muted">Fulfilled: <?= format_date($res['fulfilled_at']) ?></div>
                  <?php endif; ?>
                </td>
                <td><?= render_status_badge($res['status']) ?></td>
                <td class="text-end">
                  <?php if ($res['status'] === 'pending'): ?>
                    <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                      <?php if (!empty($bookAvailCopies)): ?>
                        <form method="post" action="<?= e(url('staff/reservations.php')) ?>" class="d-inline-flex gap-1 align-items-center">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="mark_ready">
                          <input type="hidden" name="reservation_id" value="<?= (int) $res['id'] ?>">
                          <select name="copy_id" class="form-select form-select-sm" style="width: auto;" required aria-label="Select copy to hold">
                            <?php foreach ($bookAvailCopies as $cp): ?>
                              <option value="<?= (int) $cp['id'] ?>"><?= e($cp['accession_number']) ?></option>
                            <?php endforeach; ?>
                          </select>
                          <button type="submit" class="btn btn-sm btn-primary text-nowrap">Mark Ready</button>
                        </form>
                      <?php else: ?>
                        <span class="small text-muted align-self-center me-2">No copy available yet</span>
                      <?php endif; ?>

                      <form method="post" action="<?= e(url('staff/reservations.php')) ?>"
                            data-confirm="Cancel reservation for <?= e($res['member_name']) ?>?"
                            data-confirm-style="btn-danger">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="cancel">
                        <input type="hidden" name="reservation_id" value="<?= (int) $res['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Cancel</button>
                      </form>
                    </div>
                  <?php elseif ($res['status'] === 'ready'): ?>
                    <div class="d-inline-flex gap-1">
                      <form method="post" action="<?= e(url('staff/reservations.php')) ?>"
                            data-confirm="Issue held copy <?= e($res['held_accession']) ?> to <?= e($res['member_name']) ?>?"
                            data-confirm-label="Issue Copy">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="fulfill">
                        <input type="hidden" name="reservation_id" value="<?= (int) $res['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-success">Issue to Member</button>
                      </form>
                      <form method="post" action="<?= e(url('staff/reservations.php')) ?>"
                            data-confirm="Release held copy and cancel this reservation?"
                            data-confirm-style="btn-danger">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="cancel">
                        <input type="hidden" name="reservation_id" value="<?= (int) $res['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Cancel</button>
                      </form>
                    </div>
                  <?php else: ?>
                    <span class="small text-muted">—</span>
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
