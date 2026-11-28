<?php
/**
 * Member Self-Registration Page
 */

declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/library_functions.php';

$pdo = get_db_connection();
ensure_system_initialized($pdo);

if (is_logged_in()) {
    $user = current_user();
    redirect(dashboard_path_for_role($user['role_name']));
}

$errors = [];
$form = [
    'full_name'        => '',
    'email'            => '',
    'student_staff_id' => '',
    'phone'            => '',
    'address'          => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();

    $form['full_name']        = trim((string) ($_POST['full_name'] ?? ''));
    $form['email']            = strtolower(trim((string) ($_POST['email'] ?? '')));
    $form['student_staff_id'] = strtoupper(trim((string) ($_POST['student_staff_id'] ?? '')));
    $form['phone']            = trim((string) ($_POST['phone'] ?? ''));
    $form['address']          = trim((string) ($_POST['address'] ?? ''));
    $password                 = (string) ($_POST['password'] ?? '');
    $confirmPassword          = (string) ($_POST['confirm_password'] ?? '');

    if ($form['full_name'] === '' || mb_strlen($form['full_name']) < 2) {
        $errors[] = 'Please enter your full name (at least 2 characters).';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($form['student_staff_id'] === '' || mb_strlen($form['student_staff_id']) < 3) {
        $errors[] = 'Please enter your student or library ID (at least 3 characters).';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Password and confirmation do not match.';
    }

    if (empty($errors)) {
        // Check duplicate email or student/staff ID
        $dupStmt = $pdo->prepare(
            'SELECT email, student_staff_id FROM users WHERE email = :email OR student_staff_id = :sid LIMIT 1'
        );
        $dupStmt->execute([
            ':email' => $form['email'],
            ':sid'   => $form['student_staff_id'],
        ]);
        $existing = $dupStmt->fetch();

        if ($existing) {
            if ($existing['email'] === $form['email']) {
                $errors[] = 'An account with that email address already exists.';
            }
            if ($existing['student_staff_id'] === $form['student_staff_id']) {
                $errors[] = 'An account with that Student / ID number already exists.';
            }
        }
    }

    if (empty($errors)) {
        try {
            $roleStmt = $pdo->prepare("SELECT id FROM roles WHERE name = 'member' LIMIT 1");
            $roleStmt->execute();
            $memberRoleId = (int) $roleStmt->fetchColumn();

            $insertStmt = $pdo->prepare(
                "INSERT INTO users (role_id, full_name, email, student_staff_id, phone, address, password_hash, status)
                 VALUES (:role_id, :full_name, :email, :sid, :phone, :address, :password_hash, 'active')"
            );
            $insertStmt->execute([
                ':role_id'       => $memberRoleId,
                ':full_name'     => $form['full_name'],
                ':email'         => $form['email'],
                ':sid'           => $form['student_staff_id'],
                ':phone'         => $form['phone'] !== '' ? $form['phone'] : null,
                ':address'       => $form['address'] !== '' ? $form['address'] : null,
                ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $newId = (int) $pdo->lastInsertId();

            log_audit($pdo, $newId, 'member_registered', 'user', $newId, 'New member registered via self-registration.');

            set_flash('success', 'Your member account has been created. Please sign in to continue.');
            redirect('login.php');
        } catch (Throwable $e) {
            error_log('BookShelf register error: ' . $e->getMessage());
            $errors[] = 'Unable to create your account right now. Please try again.';
        }
    }
}

$pageTitle = 'Member Registration';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-7 col-xl-6">
    <div class="card">
      <div class="card-body p-4 p-md-5">
        <h1 class="h3 fw-bold mb-1">Register as a Library Member</h1>
        <p class="text-muted mb-4">Create an account to borrow books, place reservations, and monitor due dates.</p>

        <?php if (!empty($errors)): ?>
          <div class="alert alert-danger" role="alert">
            <ul class="mb-0 ps-3">
              <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('register.php')) ?>" class="needs-validation" novalidate>
          <?= csrf_field() ?>

          <div class="mb-3">
            <label for="full_name" class="form-label required">Full Name</label>
            <input type="text" class="form-control" id="full_name" name="full_name"
                   value="<?= e($form['full_name']) ?>" required minlength="2" maxlength="120">
            <div class="invalid-feedback">Please enter your full name.</div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="email" class="form-label required">Email Address</label>
              <input type="email" class="form-control" id="email" name="email"
                     value="<?= e($form['email']) ?>" required maxlength="150">
              <div class="invalid-feedback">Please enter a valid email address.</div>
            </div>
            <div class="col-md-6">
              <label for="student_staff_id" class="form-label required">Student / Member ID</label>
              <input type="text" class="form-control" id="student_staff_id" name="student_staff_id"
                     value="<?= e($form['student_staff_id']) ?>" required minlength="3" maxlength="50"
                     placeholder="e.g., STU-2026-101">
              <div class="invalid-feedback">Please enter your student or member ID.</div>
            </div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="phone" class="form-label">Phone Number</label>
              <input type="text" class="form-control" id="phone" name="phone"
                     value="<?= e($form['phone']) ?>" maxlength="30">
            </div>
            <div class="col-md-6">
              <label for="address" class="form-label">Department / Address</label>
              <input type="text" class="form-control" id="address" name="address"
                     value="<?= e($form['address']) ?>" maxlength="255">
            </div>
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
            <i class="bi bi-person-plus me-1" aria-hidden="true"></i>Create Account
          </button>
        </form>

        <hr class="my-4">
        <p class="text-center small text-muted mb-0">
          Already registered?
          <a href="<?= e(url('login.php')) ?>" class="fw-semibold text-decoration-none">Sign In</a>
        </p>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
