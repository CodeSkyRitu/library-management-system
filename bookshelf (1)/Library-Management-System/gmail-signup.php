<?php
/**
 * Sign Up with Gmail Page (Students & Teachers)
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
$existingAccountEmail = null;
$form = [
    'member_type'      => $requestedType,
    'department'       => '',
    'full_name'        => '',
    'email'            => '',
    'student_staff_id' => '',
    'phone'            => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();

    $form['member_type']      = strtolower(trim((string) ($_POST['member_type'] ?? 'student')));
    $form['department']       = trim((string) ($_POST['department'] ?? ''));
    $form['full_name']        = trim((string) ($_POST['full_name'] ?? ''));
    $form['email']            = strtolower(trim((string) ($_POST['email'] ?? '')));
    $form['student_staff_id'] = strtoupper(trim((string) ($_POST['student_staff_id'] ?? '')));
    $form['phone']            = trim((string) ($_POST['phone'] ?? ''));
    $password                 = (string) ($_POST['password'] ?? '');
    $confirmPassword          = (string) ($_POST['confirm_password'] ?? '');

    if (!in_array($form['member_type'], ['student', 'teacher'], true)) {
        $errors[] = 'Please choose whether you are signing up as a Student or a Teacher.';
    }
    if (!in_array($form['department'], $departments, true)) {
        $errors[] = 'Please select your academic department.';
    }
    if ($form['full_name'] === '' || mb_strlen($form['full_name']) < 2) {
        $errors[] = 'Please enter your full name (at least 2 characters).';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid Gmail address.';
    } elseif (!preg_match('/@(gmail|googlemail)\.com$/i', $form['email'])) {
        $errors[] = 'Gmail sign-up requires an @gmail.com email address. Use standard registration for other email domains.';
    }
    if ($form['student_staff_id'] === '' || mb_strlen($form['student_staff_id']) < 3) {
        $errors[] = 'Please enter your ' . ($form['member_type'] === 'teacher' ? 'Teacher ID' : 'Student ID') . ' (at least 3 characters).';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Please create a password of at least 8 characters for library sign-in.';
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
                $existingAccountEmail = $form['email'];
                $errors[] = 'This Gmail address is already registered. Please sign in or reset your password if needed.';
            }
            if ($existing['student_staff_id'] === $form['student_staff_id']) {
                $errors[] = 'An account with that Student / Teacher ID already exists.';
            }
        }
    }

    if (empty($errors)) {
        try {
            $roleStmt = $pdo->prepare("SELECT id FROM roles WHERE name = 'member' LIMIT 1");
            $roleStmt->execute();
            $memberRoleId = (int) $roleStmt->fetchColumn();

            $insertStmt = $pdo->prepare(
                "INSERT INTO users (role_id, member_type, department, auth_provider, full_name, email, student_staff_id, phone, password_hash, status)
                 VALUES (:role_id, :member_type, :department, 'gmail', :full_name, :email, :sid, :phone, :password_hash, 'active')"
            );
            $insertStmt->execute([
                ':role_id'       => $memberRoleId,
                ':member_type'   => $form['member_type'],
                ':department'    => $form['department'],
                ':full_name'     => $form['full_name'],
                ':email'         => $form['email'],
                ':sid'           => $form['student_staff_id'],
                ':phone'         => $form['phone'] !== '' ? $form['phone'] : null,
                ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $newId = (int) $pdo->lastInsertId();

            log_audit(
                $pdo,
                $newId,
                'member_registered_gmail',
                'user',
                $newId,
                sprintf('Signed up with Gmail as %s (%s).', $form['member_type'], $form['department'])
            );

            // Sign the new user directly into their library dashboard
            session_regenerate_id(true);
            $_SESSION['user_id']     = $newId;
            $_SESSION['role_name']   = 'member';
            $_SESSION['member_type'] = $form['member_type'];

            set_flash('success', 'Welcome to BookShelf, ' . $form['full_name'] . '! Your Gmail library account is ready.');
            redirect('member/dashboard.php');
        } catch (Throwable $e) {
            error_log('BookShelf gmail-signup error: ' . $e->getMessage());
            $errors[] = 'Unable to complete Gmail sign-up right now. Please try again.';
        }
    }
}

$pageTitle = 'Sign Up with Gmail';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-7 col-xl-6">
    <div class="card">
      <div class="card-body p-4 p-md-5">
        <div class="d-flex align-items-center justify-content-between mb-3">
          <div class="d-flex align-items-center gap-2">
            <span class="gmail-icon-badge" aria-hidden="true">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
                <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
                <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>
                <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
              </svg>
            </span>
            <h1 class="h3 fw-bold mb-0">Sign Up with Gmail</h1>
          </div>
          <a href="<?= e(url('register.php?type=' . $form['member_type'])) ?>" class="small text-decoration-none">
            Standard sign-up
          </a>
        </div>
        <p class="text-muted mb-4">
          Connect your <strong>@gmail.com</strong> account and choose your Student or Teacher role and department to start borrowing books.
        </p>

        <?php if (!empty($errors)): ?>
          <div class="alert alert-danger" role="alert">
            <ul class="mb-0 ps-3">
              <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
              <?php endforeach; ?>
            </ul>
            <?php if ($existingAccountEmail !== null): ?>
              <div class="mt-2 pt-2 border-top border-danger-subtle d-flex flex-wrap gap-2">
                <a href="<?= e(url('login.php?type=' . $form['member_type'] . '&email=' . urlencode($existingAccountEmail))) ?>" class="btn btn-sm btn-outline-danger">
                  Sign In with Gmail
                </a>
                <a href="<?= e(url('forgot-password.php?type=' . $form['member_type'])) ?>" class="btn btn-sm btn-link text-danger">
                  Forgot Password?
                </a>
              </div>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('gmail-signup.php')) ?>" class="needs-validation" novalidate>
          <?= csrf_field() ?>

          <div class="mb-3">
            <label class="form-label required d-block">Account Type</label>
            <div class="btn-group w-100" role="group" aria-label="Select Student or Teacher">
              <input type="radio" class="btn-check" name="member_type" id="gmailStudent" value="student"
                     <?= $form['member_type'] === 'student' ? 'checked' : '' ?> required>
              <label class="btn btn-outline-primary" for="gmailStudent">
                <i class="bi bi-mortarboard me-1" aria-hidden="true"></i>Student
              </label>

              <input type="radio" class="btn-check" name="member_type" id="gmailTeacher" value="teacher"
                     <?= $form['member_type'] === 'teacher' ? 'checked' : '' ?> required>
              <label class="btn btn-outline-primary" for="gmailTeacher">
                <i class="bi bi-person-workspace me-1" aria-hidden="true"></i>Teacher / Faculty
              </label>
            </div>
          </div>

          <div class="mb-3">
            <label for="email" class="form-label required">Gmail Address</label>
            <div class="input-group">
              <span class="input-group-text bg-white"><i class="bi bi-envelope-at text-danger" aria-hidden="true"></i></span>
              <input type="email" class="form-control" id="email" name="email"
                     value="<?= e($form['email']) ?>" required autofocus maxlength="150"
                     pattern="^[^@\s]+@(gmail|googlemail)\.com$"
                     placeholder="yourname@gmail.com">
              <div class="invalid-feedback">Please enter a valid @gmail.com address.</div>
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
              <label for="student_staff_id" class="form-label required" id="gmailIdLabel">
                <?= $form['member_type'] === 'teacher' ? 'Teacher / Faculty ID' : 'Student ID' ?>
              </label>
              <input type="text" class="form-control" id="gmailIdInput" name="student_staff_id"
                     value="<?= e($form['student_staff_id']) ?>" required minlength="3" maxlength="50"
                     placeholder="<?= $form['member_type'] === 'teacher' ? 'e.g., TCH-2026-01' : 'e.g., STU-2026-101' ?>">
              <div class="invalid-feedback">Please enter your ID number.</div>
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
              <label for="phone" class="form-label">Phone (Optional)</label>
              <input type="text" class="form-control" id="phone" name="phone"
                     value="<?= e($form['phone']) ?>" maxlength="30">
            </div>
          </div>

          <div class="row g-3 mb-4">
            <div class="col-md-6">
              <label for="password" class="form-label required">Library Password</label>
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

          <button type="submit" class="btn btn-gmail w-100 py-2 fw-semibold d-flex align-items-center justify-content-center gap-2">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
              <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
              <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>
              <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
            </svg>
            <span>Continue &amp; Create Account with Gmail</span>
          </button>
        </form>

        <hr class="my-4">
        <p class="text-center small text-muted mb-0">
          Already have an account?
          <a href="<?= e(url('login.php?type=' . $form['member_type'])) ?>" class="fw-semibold text-decoration-none">Sign In</a>
        </p>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const studentRadio = document.getElementById('gmailStudent');
  const teacherRadio = document.getElementById('gmailTeacher');
  const idLabel = document.getElementById('gmailIdLabel');
  const idInput = document.getElementById('gmailIdInput');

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
