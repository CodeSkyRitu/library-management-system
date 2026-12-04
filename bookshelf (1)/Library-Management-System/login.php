<?php
/**
 * Role-Wise Sign-In Page (Student Login, Teacher Login, and Staff / Admin Login)
 * Accepts Email Address OR Student / Teacher / Staff ID.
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

$loginType = strtolower(trim((string) ($_GET['type'] ?? $_POST['login_type'] ?? 'student')));
if (!in_array($loginType, ['student', 'teacher', 'staff'], true)) {
    $loginType = 'student';
}

$tabConfig = [
    'student' => [
        'title'       => 'Student Sign In',
        'subtitle'    => 'Sign in with your Student ID or email address.',
        'id_label'    => 'Student ID or Email Address',
        'placeholder' => 'e.g., STU-2026-101 or student@college.edu',
        'icon'        => 'bi-mortarboard-fill',
    ],
    'teacher' => [
        'title'       => 'Teacher Sign In',
        'subtitle'    => 'Sign in with your Teacher ID or email address.',
        'id_label'    => 'Teacher ID or Email Address',
        'placeholder' => 'e.g., TCH-2026-01 or teacher@college.edu',
        'icon'        => 'bi-person-workspace',
    ],
    'staff' => [
        'title'       => 'Librarian & Admin Sign In',
        'subtitle'    => 'Library staff and administrator workspace sign-in.',
        'id_label'    => 'Staff ID or Email Address',
        'placeholder' => 'e.g., ADM-001 or admin@college.edu',
        'icon'        => 'bi-shield-lock-fill',
    ],
];

$errors = [];
$identifierInput = trim((string) ($_GET['email'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();

    $identifierInput = trim((string) ($_POST['identifier'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($identifierInput === '' || $password === '') {
        $errors[] = 'Please enter your ID or email address and your password.';
    } else {
        $emailLookup = strtolower($identifierInput);
        $idLookup    = strtoupper($identifierInput);

        $stmt = $pdo->prepare(
            "SELECT u.id, u.full_name, u.email, u.student_staff_id, u.member_type, u.department, u.password_hash, u.status, r.name AS role_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.email = :email OR u.student_staff_id = :sid
             LIMIT 1"
        );
        $stmt->execute([
            ':email' => $emailLookup,
            ':sid'   => $idLookup,
        ]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $errors[] = 'Invalid ID/email or password. Please check your details and try again.';
        } elseif ($user['status'] !== 'active') {
            $errors[] = 'Your account is currently suspended. Please contact library staff for assistance.';
        } else {
            // Check that the user is signing in under the matching portal tab
            $actualPortal = in_array($user['role_name'], ['admin', 'librarian'], true)
                ? 'staff'
                : (($user['member_type'] === 'teacher') ? 'teacher' : 'student');

            if ($actualPortal !== $loginType) {
                $portalNames = [
                    'student' => 'Student Login',
                    'teacher' => 'Teacher Login',
                    'staff'   => 'Staff / Admin Login',
                ];
                $errors[] = sprintf(
                    'This account belongs to %s. Please switch to the %s tab below to sign in.',
                    $portalNames[$actualPortal],
                    $portalNames[$actualPortal]
                );
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['role_name'] = $user['role_name'];
                $_SESSION['member_type'] = $user['member_type'];

                log_audit(
                    $pdo,
                    (int) $user['id'],
                    'user_login',
                    'user',
                    (int) $user['id'],
                    sprintf('Signed in via %s portal (%s).', $loginType, $user['role_name'])
                );

                set_flash('success', 'Welcome back, ' . $user['full_name'] . '.');
                redirect(dashboard_path_for_role($user['role_name']));
            }
        }
    }
}

$activeTab = $tabConfig[$loginType];
$pageTitle = $activeTab['title'];
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-md-8 col-lg-6 col-xl-5">
    <div class="card">
      <div class="card-header bg-white pt-3 pb-0 border-bottom">
        <ul class="nav nav-tabs card-header-tabs nav-fill" role="tablist" aria-label="Select account type to sign in">
          <li class="nav-item" role="presentation">
            <a class="nav-link <?= $loginType === 'student' ? 'active fw-semibold' : 'text-muted' ?>"
               href="<?= e(url('login.php?type=student')) ?>">
              <i class="bi bi-mortarboard me-1" aria-hidden="true"></i>Student
            </a>
          </li>
          <li class="nav-item" role="presentation">
            <a class="nav-link <?= $loginType === 'teacher' ? 'active fw-semibold' : 'text-muted' ?>"
               href="<?= e(url('login.php?type=teacher')) ?>">
              <i class="bi bi-person-workspace me-1" aria-hidden="true"></i>Teacher
            </a>
          </li>
          <li class="nav-item" role="presentation">
            <a class="nav-link <?= $loginType === 'staff' ? 'active fw-semibold' : 'text-muted' ?>"
               href="<?= e(url('login.php?type=staff')) ?>">
              <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Staff / Admin
            </a>
          </li>
        </ul>
      </div>

      <div class="card-body p-4 p-md-5">
        <div class="d-flex align-items-center gap-2 mb-1">
          <i class="bi <?= e($activeTab['icon']) ?> fs-4 text-primary" aria-hidden="true"></i>
          <h1 class="h3 fw-bold mb-0"><?= e($activeTab['title']) ?></h1>
        </div>
        <p class="text-muted mb-4"><?= e($activeTab['subtitle']) ?></p>

        <?php if (!empty($errors)): ?>
          <div class="alert alert-danger" role="alert">
            <ul class="mb-0 ps-3">
              <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('login.php?type=' . $loginType)) ?>" class="needs-validation" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="login_type" value="<?= e($loginType) ?>">

          <div class="mb-3">
            <label for="identifier" class="form-label required"><?= e($activeTab['id_label']) ?></label>
            <input type="text" class="form-control" id="identifier" name="identifier"
                   value="<?= e($identifierInput) ?>" required autofocus autocomplete="username"
                   placeholder="<?= e($activeTab['placeholder']) ?>">
            <div class="invalid-feedback">Please enter your ID or email address.</div>
          </div>

          <div class="mb-4">
            <div class="d-flex justify-content-between align-items-center">
              <label for="password" class="form-label required mb-1">Password</label>
              <a href="<?= e(url('forgot-password.php?type=' . $loginType)) ?>" class="small text-decoration-none fw-medium mb-1">
                Forgot password?
              </a>
            </div>
            <input type="password" class="form-control" id="password" name="password"
                   required autocomplete="current-password">
            <div class="invalid-feedback">Please enter your password.</div>
          </div>

          <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">
            <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Sign In as <?= e(ucfirst($loginType)) ?>
          </button>
        </form>

        <?php if ($loginType !== 'staff'): ?>
          <div class="d-flex align-items-center my-4">
            <hr class="flex-grow-1 m-0">
            <span class="px-3 small text-muted text-uppercase">or</span>
            <hr class="flex-grow-1 m-0">
          </div>

          <a href="<?= e(url('gmail-signup.php?type=' . $loginType)) ?>"
             class="btn btn-gmail w-100 py-2 fw-medium d-flex align-items-center justify-content-center gap-2 mb-3">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
              <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
              <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>
              <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
            </svg>
            <span>Sign up with Gmail</span>
          </a>

          <p class="text-center small text-muted mb-0">
            Prefer another email address?
            <a href="<?= e(url('register.php?type=' . $loginType)) ?>" class="fw-semibold text-decoration-none">
              Register as <?= e(ucfirst($loginType)) ?>
            </a>
          </p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
