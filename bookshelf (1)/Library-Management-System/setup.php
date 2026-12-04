<?php
/**
 * First-Run Administrator Account Setup
 * Automatically locks once an administrator account exists in the database.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/library_functions.php';

$pdo = get_db_connection();

if (has_admin_account($pdo)) {
    set_flash('info', 'Initial administrator setup has already been completed. Please sign in.');
    redirect('login.php');
}

$errors = [];
$form = [
    'full_name'        => '',
    'email'            => '',
    'student_staff_id' => '',
    'phone'            => '',
    'library_name'     => 'BookShelf College Library',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();

    $form['full_name']        = trim((string) ($_POST['full_name'] ?? ''));
    $form['email']            = strtolower(trim((string) ($_POST['email'] ?? '')));
    $form['student_staff_id'] = strtoupper(trim((string) ($_POST['student_staff_id'] ?? '')));
    $form['phone']            = trim((string) ($_POST['phone'] ?? ''));
    $form['library_name']     = trim((string) ($_POST['library_name'] ?? 'BookShelf College Library'));
    $password                 = (string) ($_POST['password'] ?? '');
    $confirmPassword          = (string) ($_POST['confirm_password'] ?? '');

    if ($form['full_name'] === '' || mb_strlen($form['full_name']) < 2) {
        $errors[] = 'Please enter the administrator full name (at least 2 characters).';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($form['student_staff_id'] === '' || mb_strlen($form['student_staff_id']) < 3) {
        $errors[] = 'Please enter a staff ID (at least 3 characters).';
    }
    if ($form['library_name'] === '') {
        $form['library_name'] = 'BookShelf College Library';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Password and confirmation do not match.';
    }

    if (empty($errors)) {
        $pdo->beginTransaction();
        try {
            // Double-check inside transaction to prevent race condition
            $checkAdmin = $pdo->query(
                "SELECT COUNT(*) FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.name = 'admin'"
            );
            if ((int) $checkAdmin->fetchColumn() > 0) {
                $pdo->rollBack();
                set_flash('info', 'An administrator account already exists.');
                redirect('login.php');
            }

            $roleStmt = $pdo->prepare("SELECT id FROM roles WHERE name = 'admin' LIMIT 1");
            $roleStmt->execute();
            $adminRoleId = (int) $roleStmt->fetchColumn();

            if ($adminRoleId <= 0) {
                throw new RuntimeException('Admin role missing from roles table.');
            }

            $insertUser = $pdo->prepare(
                "INSERT INTO users (role_id, member_type, full_name, email, student_staff_id, phone, password_hash, status)
                 VALUES (:role_id, 'staff', :full_name, :email, :staff_id, :phone, :password_hash, 'active')"
            );
            $insertUser->execute([
                ':role_id'       => $adminRoleId,
                ':full_name'     => $form['full_name'],
                ':email'         => $form['email'],
                ':staff_id'      => $form['student_staff_id'],
                ':phone'         => $form['phone'] !== '' ? $form['phone'] : null,
                ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $adminId = (int) $pdo->lastInsertId();

            $updSettings = $pdo->prepare(
                'UPDATE library_settings SET library_name = :name, updated_by = :uid WHERE id = 1'
            );
            $updSettings->execute([
                ':name' => $form['library_name'],
                ':uid'  => $adminId,
            ]);

            log_audit($pdo, $adminId, 'initial_admin_created', 'user', $adminId, 'Initial administrator account created via first-run setup.');

            $pdo->commit();

            set_flash('success', 'Initial administrator account created successfully. You can now sign in.');
            redirect('login.php?type=staff');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BookShelf setup error: ' . $e->getMessage());
            $errors[] = 'Could not complete setup. Make sure the email or ID is not already in use.';
        }
    }
}

$pageTitle = 'First-Run Administrator Setup';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-7 col-xl-6">
    <div class="card">
      <div class="card-body p-4 p-md-5">
        <div class="mb-4">
          <span class="badge bg-primary-subtle text-primary border border-primary-subtle mb-2">
            <i class="bi bi-shield-check me-1" aria-hidden="true"></i>Initial System Setup
          </span>
          <h1 class="h3 fw-bold mb-1">Create the First Administrator Account</h1>
          <p class="text-muted mb-0">
            No administrator exists yet. Complete this one-time setup to secure BookShelf and configure your library name. Once created, this page automatically locks.
          </p>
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

        <form method="post" action="<?= e(url('setup.php')) ?>" class="needs-validation" novalidate>
          <?= csrf_field() ?>

          <div class="mb-3">
            <label for="library_name" class="form-label required">Library Name</label>
            <input type="text" class="form-control" id="library_name" name="library_name"
                   value="<?= e($form['library_name']) ?>" required maxlength="120">
            <div class="invalid-feedback">Please enter your library name.</div>
          </div>

          <div class="mb-3">
            <label for="full_name" class="form-label required">Administrator Full Name</label>
            <input type="text" class="form-control" id="full_name" name="full_name"
                   value="<?= e($form['full_name']) ?>" required minlength="2" maxlength="120"
                   placeholder="e.g., Jordan Taylor">
            <div class="invalid-feedback">Please enter a full name (at least 2 characters).</div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="email" class="form-label required">Email Address</label>
              <input type="email" class="form-control" id="email" name="email"
                     value="<?= e($form['email']) ?>" required maxlength="150"
                     placeholder="admin@college.edu">
              <div class="invalid-feedback">Please enter a valid email address.</div>
            </div>
            <div class="col-md-6">
              <label for="student_staff_id" class="form-label required">Staff ID</label>
              <input type="text" class="form-control" id="student_staff_id" name="student_staff_id"
                     value="<?= e($form['student_staff_id']) ?>" required minlength="3" maxlength="50"
                     placeholder="e.g., ADM-001">
              <div class="invalid-feedback">Please enter a staff ID.</div>
            </div>
          </div>

          <div class="mb-3">
            <label for="phone" class="form-label">Phone Number (Optional)</label>
            <input type="text" class="form-control" id="phone" name="phone"
                   value="<?= e($form['phone']) ?>" maxlength="30">
          </div>

          <div class="row g-3 mb-4">
            <div class="col-md-6">
              <label for="password" class="form-label required">Password</label>
              <input type="password" class="form-control" id="password" name="password"
                     required minlength="8" autocomplete="new-password">
              <div class="form-text">Minimum 8 characters.</div>
              <div class="invalid-feedback">Password must be at least 8 characters.</div>
            </div>
            <div class="col-md-6">
              <label for="confirm_password" class="form-label required">Confirm Password</label>
              <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                     required minlength="8" data-match-password="password" autocomplete="new-password">
              <div class="invalid-feedback">Passwords must match.</div>
            </div>
          </div>

          <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">
            <i class="bi bi-check-circle me-1" aria-hidden="true"></i>Complete Setup &amp; Continue
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
