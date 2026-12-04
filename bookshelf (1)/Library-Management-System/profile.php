<?php
/**
 * User Profile & Password Update Page (All Logged-In Roles)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/library_functions.php';

$user = require_login();
$pdo = get_db_connection();

$departments = get_departments();
$errors = [];
$form = [
    'full_name'  => $user['full_name'],
    'department' => $user['department'] ?? '',
    'phone'      => $user['phone'] ?? '',
    'address'    => $user['address'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = $_POST['action'] ?? 'update_profile';

    if ($action === 'update_profile') {
        $form['full_name']  = trim((string) ($_POST['full_name'] ?? ''));
        $form['department'] = trim((string) ($_POST['department'] ?? ''));
        $form['phone']      = trim((string) ($_POST['phone'] ?? ''));
        $form['address']    = trim((string) ($_POST['address'] ?? ''));

        if ($form['full_name'] === '' || mb_strlen($form['full_name']) < 2) {
            $errors[] = 'Full name must be at least 2 characters.';
        }
        if ($user['role_name'] === 'member' && $form['department'] !== '' && !in_array($form['department'], $departments, true)) {
            $errors[] = 'Please select a valid academic department.';
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare(
                'UPDATE users SET full_name = :full_name, department = :department, phone = :phone, address = :address WHERE id = :id'
            );
            $stmt->execute([
                ':full_name'  => $form['full_name'],
                ':department' => $form['department'] !== '' ? $form['department'] : null,
                ':phone'      => $form['phone'] !== '' ? $form['phone'] : null,
                ':address'    => $form['address'] !== '' ? $form['address'] : null,
                ':id'         => (int) $user['id'],
            ]);

            log_audit($pdo, (int) $user['id'], 'profile_updated', 'user', (int) $user['id'], 'Updated profile details.');
            set_flash('success', 'Your profile details have been updated.');
            redirect('profile.php');
        }
    } elseif ($action === 'change_password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword     = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        $pwdStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $pwdStmt->execute([':id' => (int) $user['id']]);
        $hash = (string) $pwdStmt->fetchColumn();

        if (!password_verify($currentPassword, $hash)) {
            $errors[] = 'Current password is incorrect.';
        }
        if (strlen($newPassword) < 8) {
            $errors[] = 'New password must be at least 8 characters long.';
        }
        if ($newPassword !== $confirmPassword) {
            $errors[] = 'New password and confirmation do not match.';
        }

        if (empty($errors)) {
            $upd = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
            $upd->execute([
                ':hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                ':id'   => (int) $user['id'],
            ]);

            log_audit($pdo, (int) $user['id'], 'password_changed', 'user', (int) $user['id'], 'Changed account password.');
            set_flash('success', 'Your password has been updated.');
            redirect('profile.php');
        }
    }
}

$pageTitle = 'My Profile';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h1 class="h3 fw-bold mb-1">My Profile</h1>
    <p class="text-muted mb-0">Manage your contact details and account password.</p>
  </div>
  <a href="<?= e(url(dashboard_path_for_role($user['role_name']))) ?>" class="btn btn-outline-secondary">
    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to Dashboard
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
  <div class="col-lg-7">
    <div class="card">
      <div class="card-header bg-white py-3">
        <h2 class="h5 mb-0 fw-semibold">Account &amp; Contact Information</h2>
      </div>
      <div class="card-body">
        <form method="post" action="<?= e(url('profile.php')) ?>" class="needs-validation" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_profile">

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label class="form-label d-flex align-items-center justify-content-between">
                <span>Email Address</span>
                <?php if (($user['auth_provider'] ?? 'local') === 'gmail'): ?>
                  <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-1">
                    <i class="bi bi-envelope-at me-1" aria-hidden="true"></i>Gmail Account
                  </span>
                <?php endif; ?>
              </label>
              <input type="text" class="form-control bg-light" value="<?= e($user['email']) ?>" disabled>
            </div>
            <div class="col-md-6">
              <label class="form-label">ID Number / Account Type</label>
              <?php
                $typeDisplay = $user['role_name'] === 'member'
                    ? ucfirst($user['member_type'] ?? 'student')
                    : ucfirst($user['role_name']);
              ?>
              <input type="text" class="form-control bg-light" value="<?= e($user['student_staff_id'] . ' (' . $typeDisplay . ')') ?>" disabled>
            </div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-7">
              <label for="full_name" class="form-label required">Full Name</label>
              <input type="text" class="form-control" id="full_name" name="full_name"
                     value="<?= e($form['full_name']) ?>" required minlength="2" maxlength="120">
              <div class="invalid-feedback">Please enter your full name.</div>
            </div>
            <div class="col-md-5">
              <label for="department" class="form-label">Department</label>
              <select class="form-select" id="department" name="department">
                <option value="">Not specified</option>
                <?php foreach ($departments as $dept): ?>
                  <option value="<?= e($dept) ?>" <?= $form['department'] === $dept ? 'selected' : '' ?>>
                    <?= e($dept) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="mb-3">
            <label for="phone" class="form-label">Phone Number</label>
            <input type="text" class="form-control" id="phone" name="phone"
                   value="<?= e($form['phone']) ?>" maxlength="30">
          </div>

          <div class="mb-4">
            <label for="address" class="form-label">Address</label>
            <input type="text" class="form-control" id="address" name="address"
                   value="<?= e($form['address']) ?>" maxlength="255">
          </div>

          <button type="submit" class="btn btn-primary">
            <i class="bi bi-save me-1" aria-hidden="true"></i>Save Profile Changes
          </button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card">
      <div class="card-header bg-white py-3">
        <h2 class="h5 mb-0 fw-semibold">Change Password</h2>
      </div>
      <div class="card-body">
        <form method="post" action="<?= e(url('profile.php')) ?>" class="needs-validation" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="change_password">

          <div class="mb-3">
            <label for="current_password" class="form-label required">Current Password</label>
            <input type="password" class="form-control" id="current_password" name="current_password" required autocomplete="current-password">
            <div class="invalid-feedback">Please enter your current password.</div>
          </div>

          <div class="mb-3">
            <label for="new_password" class="form-label required">New Password</label>
            <input type="password" class="form-control" id="new_password" name="new_password" required minlength="8" autocomplete="new-password">
            <div class="form-text">Minimum 8 characters.</div>
            <div class="invalid-feedback">Please enter at least 8 characters.</div>
          </div>

          <div class="mb-4">
            <label for="confirm_password" class="form-label required">Confirm New Password</label>
            <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                   required minlength="8" data-match-password="new_password" autocomplete="new-password">
            <div class="invalid-feedback">Passwords must match.</div>
          </div>

          <button type="submit" class="btn btn-outline-primary w-100">
            <i class="bi bi-key me-1" aria-hidden="true"></i>Update Password
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
