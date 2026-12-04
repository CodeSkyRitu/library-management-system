<?php
/**
 * Administrator: Create & Manage Librarian Accounts
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/library_functions.php';

$admin = require_role(['admin']);
$pdo = get_db_connection();

$errors = [];
$editStaff = null;

if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $stmt = $pdo->prepare(
        "SELECT u.* FROM users u INNER JOIN roles r ON r.id = u.role_id
         WHERE u.id = :id AND r.name = 'librarian' LIMIT 1"
    );
    $stmt->execute([':id' => $editId]);
    $editStaff = $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_librarian') {
        $staffId        = (int) ($_POST['staff_id'] ?? 0);
        $fullName       = trim((string) ($_POST['full_name'] ?? ''));
        $email          = strtolower(trim((string) ($_POST['email'] ?? '')));
        $employeeId     = strtoupper(trim((string) ($_POST['student_staff_id'] ?? '')));
        $phone          = trim((string) ($_POST['phone'] ?? ''));
        $password       = (string) ($_POST['password'] ?? '');

        if ($fullName === '' || mb_strlen($fullName) < 2) {
            $errors[] = 'Full name is required (at least 2 characters).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if ($employeeId === '' || mb_strlen($employeeId) < 3) {
            $errors[] = 'Staff ID is required (at least 3 characters).';
        }
        if ($staffId === 0 && strlen($password) < 8) {
            $errors[] = 'Initial password must be at least 8 characters.';
        }
        if ($staffId > 0 && $password !== '' && strlen($password) < 8) {
            $errors[] = 'New password must be at least 8 characters.';
        }

        if (empty($errors)) {
            $dup = $pdo->prepare(
                'SELECT id FROM users WHERE (email = :email OR student_staff_id = :sid) AND id != :id LIMIT 1'
            );
            $dup->execute([':email' => $email, ':sid' => $employeeId, ':id' => $staffId]);
            if ($dup->fetch()) {
                $errors[] = 'Email address or Staff ID is already used by another account.';
            }
        }

        if (empty($errors)) {
            if ($staffId > 0) {
                $sql = 'UPDATE users SET full_name = :name, email = :email, student_staff_id = :sid, phone = :phone';
                $params = [
                    ':name'  => $fullName,
                    ':email' => $email,
                    ':sid'   => $employeeId,
                    ':phone' => $phone !== '' ? $phone : null,
                    ':id'    => $staffId,
                ];
                if ($password !== '') {
                    $sql .= ', password_hash = :hash';
                    $params[':hash'] = password_hash($password, PASSWORD_DEFAULT);
                }
                $sql .= ' WHERE id = :id';
                $pdo->prepare($sql)->execute($params);

                log_audit($pdo, (int) $admin['id'], 'librarian_updated', 'user', $staffId, 'Updated librarian account "' . $fullName . '".');
                set_flash('success', 'Librarian account updated.');
            } else {
                $roleId = (int) $pdo->query("SELECT id FROM roles WHERE name = 'librarian' LIMIT 1")->fetchColumn();
                $ins = $pdo->prepare(
                    "INSERT INTO users (role_id, member_type, full_name, email, student_staff_id, phone, password_hash, status)
                     VALUES (:role_id, 'staff', :name, :email, :sid, :phone, :hash, 'active')"
                );
                $ins->execute([
                    ':role_id' => $roleId,
                    ':name'    => $fullName,
                    ':email'   => $email,
                    ':sid'     => $employeeId,
                    ':phone'   => $phone !== '' ? $phone : null,
                    ':hash'    => password_hash($password, PASSWORD_DEFAULT),
                ]);
                $newId = (int) $pdo->lastInsertId();

                log_audit($pdo, (int) $admin['id'], 'librarian_created', 'user', $newId, 'Created librarian account for "' . $fullName . '" (' . $employeeId . ').');
                set_flash('success', 'Librarian account created for ' . $fullName . '.');
            }
            redirect('admin/librarians.php');
        }
    } elseif ($action === 'toggle_status') {
        $staffId = (int) ($_POST['staff_id'] ?? 0);
        $newStatus = ($_POST['status'] ?? '') === 'suspended' ? 'suspended' : 'active';

        $upd = $pdo->prepare(
            "UPDATE users u INNER JOIN roles r ON r.id = u.role_id
             SET u.status = :status
             WHERE u.id = :id AND r.name = 'librarian'"
        );
        $upd->execute([':status' => $newStatus, ':id' => $staffId]);

        log_audit($pdo, (int) $admin['id'], $newStatus === 'suspended' ? 'librarian_suspended' : 'librarian_reactivated', 'user', $staffId);
        set_flash('success', 'Librarian account ' . ($newStatus === 'suspended' ? 'suspended' : 'reactivated') . '.');
        redirect('admin/librarians.php');
    }
}

$librarians = $pdo->query(
    "SELECT u.* FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     WHERE r.name = 'librarian'
     ORDER BY u.status ASC, u.full_name ASC"
)->fetchAll();

$pageTitle = 'Manage Librarians';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
  <h1 class="h3 fw-bold mb-1">Librarian Account Management</h1>
  <p class="text-muted mb-0">Create, edit, suspend, or reactivate library staff accounts.</p>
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
      <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h2 class="h5 mb-0 fw-semibold"><?= $editStaff ? 'Edit Librarian' : 'Create Librarian Account' ?></h2>
        <?php if ($editStaff): ?>
          <a href="<?= e(url('admin/librarians.php')) ?>" class="btn btn-sm btn-outline-secondary">Cancel</a>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <form method="post" action="<?= e(url('admin/librarians.php')) ?>" class="needs-validation" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_librarian">
          <input type="hidden" name="staff_id" value="<?= $editStaff ? (int) $editStaff['id'] : 0 ?>">

          <div class="mb-3">
            <label for="full_name" class="form-label required">Full Name</label>
            <input type="text" class="form-control" id="full_name" name="full_name"
                   value="<?= e($editStaff['full_name'] ?? '') ?>" required minlength="2" maxlength="120">
            <div class="invalid-feedback">Full name is required.</div>
          </div>

          <div class="mb-3">
            <label for="email" class="form-label required">Email Address</label>
            <input type="email" class="form-control" id="email" name="email"
                   value="<?= e($editStaff['email'] ?? '') ?>" required maxlength="150">
            <div class="invalid-feedback">Valid email required.</div>
          </div>

          <div class="mb-3">
            <label for="student_staff_id" class="form-label required">Staff ID</label>
            <input type="text" class="form-control" id="student_staff_id" name="student_staff_id"
                   value="<?= e($editStaff['student_staff_id'] ?? '') ?>" required minlength="3" maxlength="50"
                   placeholder="e.g., LIB-001">
            <div class="invalid-feedback">Staff ID is required.</div>
          </div>

          <div class="mb-3">
            <label for="phone" class="form-label">Phone</label>
            <input type="text" class="form-control" id="phone" name="phone"
                   value="<?= e($editStaff['phone'] ?? '') ?>" maxlength="30">
          </div>

          <div class="mb-4">
            <label for="password" class="form-label <?= $editStaff ? '' : 'required' ?>">
              <?= $editStaff ? 'Reset Password (Optional)' : 'Password' ?>
            </label>
            <input type="password" class="form-control" id="password" name="password"
                   <?= $editStaff ? '' : 'required' ?> minlength="8" autocomplete="new-password">
            <div class="form-text"><?= $editStaff ? 'Leave blank to keep current password.' : 'Minimum 8 characters.' ?></div>
          </div>

          <button type="submit" class="btn btn-primary w-100">
            <i class="bi bi-person-badge me-1" aria-hidden="true"></i><?= $editStaff ? 'Update Librarian' : 'Create Librarian' ?>
          </button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card">
      <div class="card-header bg-white py-3">
        <h2 class="h5 mb-0 fw-semibold">Librarian Accounts (<?= count($librarians) ?>)</h2>
      </div>
      <div class="card-body p-0">
        <?php if (empty($librarians)): ?>
          <div class="empty-state">
            <i class="bi bi-person-badge" aria-hidden="true"></i>
            <p class="mb-0">No librarian accounts created yet. Use the form on the left to add staff members.</p>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover mb-0">
              <thead>
                <tr>
                  <th>Name &amp; Email</th>
                  <th>Staff ID</th>
                  <th>Status</th>
                  <th class="text-end">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($librarians as $lib): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?= e($lib['full_name']) ?></div>
                      <div class="small text-muted"><?= e($lib['email']) ?></div>
                    </td>
                    <td class="tabular-nums small"><?= e($lib['student_staff_id']) ?></td>
                    <td><?= render_status_badge($lib['status']) ?></td>
                    <td class="text-end">
                      <div class="d-inline-flex gap-1">
                        <a href="<?= e(url('admin/librarians.php?edit=' . (int) $lib['id'])) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                        <form method="post" action="<?= e(url('admin/librarians.php')) ?>"
                              data-confirm="<?= $lib['status'] === 'active' ? 'Suspend' : 'Reactivate' ?> librarian <?= e($lib['full_name']) ?>?"
                              data-confirm-style="<?= $lib['status'] === 'active' ? 'btn-danger' : 'btn-success' ?>">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="toggle_status">
                          <input type="hidden" name="staff_id" value="<?= (int) $lib['id'] ?>">
                          <input type="hidden" name="status" value="<?= $lib['status'] === 'active' ? 'suspended' : 'active' ?>">
                          <button type="submit" class="btn btn-sm <?= $lib['status'] === 'active' ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                            <?= $lib['status'] === 'active' ? 'Suspend' : 'Reactivate' ?>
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
