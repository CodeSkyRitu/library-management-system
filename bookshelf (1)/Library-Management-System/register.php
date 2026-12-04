<?php
/**
 * Member Self-Registration Page (Students & Teachers)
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

$departments = get_departments();
$requestedType = strtolower(trim((string) ($_GET['type'] ?? $_POST['member_type'] ?? 'student')));
if (!in_array($requestedType, ['student', 'teacher'], true)) {
    $requestedType = 'student';
}

$errors = [];
$form = [
    'member_type'      => $requestedType,
    'department'       => '',
    'full_name'        => '',
    'email'            => '',
    'student_staff_id' => '',
    'phone'            => '',
    'address'          => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();

    $form['member_type']      = strtolower(trim((string) ($_POST['member_type'] ?? 'student')));
    $form['department']       = trim((string) ($_POST['department'] ?? ''));
    $form['full_name']        = trim((string) ($_POST['full_name'] ?? ''));
    $form['email']            = strtolower(trim((string) ($_POST['email'] ?? '')));
    $form['student_staff_id'] = strtoupper(trim((string) ($_POST['student_staff_id'] ?? '')));
    $form['phone']            = trim((string) ($_POST['phone'] ?? ''));
    $form['address']          = trim((string) ($_POST['address'] ?? ''));
    $password                 = (string) ($_POST['password'] ?? '');
    $confirmPassword          = (string) ($_POST['confirm_password'] ?? '');

    if (!in_array($form['member_type'], ['student', 'teacher'], true)) {
        $errors[] = 'Please choose whether you are registering as a Student or a Teacher.';
    }
    if (!in_array($form['department'], $departments, true)) {
        $errors[] = 'Please select your academic department.';
    }
    if ($form['full_name'] === '' || mb_strlen($form['full_name']) < 2) {
        $errors[] = 'Please enter your full name (at least 2 characters).';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($form['student_staff_id'] === '' || mb_strlen($form['student_staff_id']) < 3) {
        $errors[] = 'Please enter your ' . ($form['member_type'] === 'teacher' ? 'Teacher ID' : 'Student ID') . ' (at least 3 characters).';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Password and confirmation do not match.';
    }

    if (empty($errors)) {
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
                $errors[] = 'An account with that ID number already exists.';
            }
        }
    }

    if (empty($errors)) {
        try {
            $roleStmt = $pdo->prepare("SELECT id FROM roles WHERE name = 'member' LIMIT 1");
            $roleStmt->execute();
            $memberRoleId = (int) $roleStmt->fetchColumn();

            $insertStmt = $pdo->prepare(
                "INSERT INTO users (role_id, member_type, department, full_name, email, student_staff_id, phone, address, password_hash, status)
                 VALUES (:role_id, :member_type, :department, :full_name, :email, :sid, :phone, :address, :password_hash, 'active')"
            );
            $insertStmt->execute([
                ':role_id'       => $memberRoleId,
                ':member_type'   => $form['member_type'],
                ':department'    => $form['department'],
                ':full_name'     => $form['full_name'],
                ':email'         => $form['email'],
                ':sid'           => $form['student_staff_id'],
                ':phone'         => $form['phone'] !== '' ? $form['phone'] : null,
                ':address'       => $form['address'] !== '' ? $form['address'] : null,
                ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $newId = (int) $pdo->lastInsertId();

            log_audit(
                $pdo,
                $newId,
                'member_registered',
                'user',
                $newId,
                sprintf('New %s registered (%s) via self-registration.', $form['member_type'], $form['department'])
            );

            set_flash('success', 'Your ' . ucfirst($form['member_type']) . ' account has been created. Please sign in to continue.');
            redirect('login.php?type=' . $form['member_type']);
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
        <h1 class="h3 fw-bold mb-1">Register for BookShelf</h1>
        <p class="text-muted mb-3">Create a Student or Teacher account to borrow books, place reservations, and browse department collections.</p>

        <a href="<?= e(url('gmail-signup.php?type=' . $form['member_type'])) ?>"
           class="btn btn-gmail w-100 py-2 fw-semibold d-flex align-items-center justify-content-center gap-2 mb-3">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
            <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
            <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>
            <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
          </svg>
          <span>Sign up with Gmail</span>
        </a>

        <div class="d-flex align-items-center mb-3">
          <hr class="flex-grow-1 m-0">
          <span class="px-3 small text-muted">or register with email</span>
          <hr class="flex-grow-1 m-0">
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

        <form method="post" action="<?= e(url('register.php')) ?>" class="needs-validation" novalidate>
          <?= csrf_field() ?>

          <div class="mb-3">
            <label class="form-label required d-block">Account Type</label>
            <div class="btn-group w-100" role="group" aria-label="Select Student or Teacher">
              <input type="radio" class="btn-check" name="member_type" id="typeStudent" value="student"
                     <?= $form['member_type'] === 'student' ? 'checked' : '' ?> required>
              <label class="btn btn-outline-primary" for="typeStudent">
                <i class="bi bi-mortarboard me-1" aria-hidden="true"></i>Student
              </label>

              <input type="radio" class="btn-check" name="member_type" id="typeTeacher" value="teacher"
                     <?= $form['member_type'] === 'teacher' ? 'checked' : '' ?> required>
              <label class="btn btn-outline-primary" for="typeTeacher">
                <i class="bi bi-person-workspace me-1" aria-hidden="true"></i>Teacher / Faculty
              </label>
            </div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="department" class="form-label required">Department</label>
              <select class="form-select" id="department" name="department" required>
                <option value="">Select department...</option>
                <?php foreach ($departments as $dept): ?>
                  <option value="<?= e($dept) ?>" <?= $form['department'] === $dept ? 'selected' : '' ?>>
                    <?= e($dept) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback">Please select your department.</div>
            </div>
            <div class="col-md-6">
              <label for="student_staff_id" class="form-label required" id="idFieldLabel">
                <?= $form['member_type'] === 'teacher' ? 'Teacher / Faculty ID' : 'Student ID' ?>
              </label>
              <input type="text" class="form-control" id="student_staff_id" name="student_staff_id"
                     value="<?= e($form['student_staff_id']) ?>" required minlength="3" maxlength="50"
                     placeholder="<?= $form['member_type'] === 'teacher' ? 'e.g., TCH-2026-01' : 'e.g., STU-2026-101' ?>">
              <div class="invalid-feedback">Please enter your ID number.</div>
            </div>
          </div>

          <div class="mb-3">
            <label for="full_name" class="form-label required">Full Name</label>
            <input type="text" class="form-control" id="full_name" name="full_name"
                   value="<?= e($form['full_name']) ?>" required minlength="2" maxlength="120">
            <div class="invalid-feedback">Please enter your full name.</div>
          </div>

          <div class="mb-3">
            <label for="email" class="form-label required">Email Address</label>
            <input type="email" class="form-control" id="email" name="email"
                   value="<?= e($form['email']) ?>" required maxlength="150"
                   placeholder="you@college.edu">
            <div class="invalid-feedback">Please enter a valid email address.</div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="phone" class="form-label">Phone Number</label>
              <input type="text" class="form-control" id="phone" name="phone"
                     value="<?= e($form['phone']) ?>" maxlength="30">
            </div>
            <div class="col-md-6">
              <label for="address" class="form-label">Address (Optional)</label>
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
          <a href="<?= e(url('login.php?type=' . $form['member_type'])) ?>" class="fw-semibold text-decoration-none">Sign In</a>
        </p>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const studentRadio = document.getElementById('typeStudent');
  const teacherRadio = document.getElementById('typeTeacher');
  const idLabel = document.getElementById('idFieldLabel');
  const idInput = document.getElementById('student_staff_id');

  function updateIdHints() {
    if (teacherRadio && teacherRadio.checked) {
      idLabel.textContent = 'Teacher / Faculty ID';
      idInput.placeholder = 'e.g., TCH-2026-01';
    } else {
      idLabel.textContent = 'Student ID';
      idInput.placeholder = 'e.g., STU-2026-101';
    }
  }

  if (studentRadio && teacherRadio) {
    studentRadio.addEventListener('change', updateIdHints);
    teacherRadio.addEventListener('change', updateIdHints);
  }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
