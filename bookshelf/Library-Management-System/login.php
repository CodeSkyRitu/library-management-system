<?php
/**
 * User Sign-In Page (Members, Librarians, and Administrators)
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
$emailInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();

    $emailInput = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if (!filter_var($emailInput, FILTER_VALIDATE_EMAIL) || $password === '') {
        $errors[] = 'Please enter a valid email address and password.';
    } else {
        $stmt = $pdo->prepare(
            "SELECT u.id, u.full_name, u.email, u.password_hash, u.status, r.name AS role_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.email = :email
             LIMIT 1"
        );
        $stmt->execute([':email' => $emailInput]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $errors[] = 'Invalid email address or password.';
        } elseif ($user['status'] !== 'active') {
            $errors[] = 'Your account is currently suspended. Please contact library staff for assistance.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['role_name'] = $user['role_name'];

            log_audit($pdo, (int) $user['id'], 'user_login', 'user', (int) $user['id'], 'Signed in as ' . $user['role_name'] . '.');

            set_flash('success', 'Welcome back, ' . $user['full_name'] . '.');
            redirect(dashboard_path_for_role($user['role_name']));
        }
    }
}

$pageTitle = 'Sign In';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-md-7 col-lg-5">
    <div class="card">
      <div class="card-body p-4 p-md-5">
        <h1 class="h3 fw-bold mb-1">Sign In to BookShelf</h1>
        <p class="text-muted mb-4">Access your member account or staff workspace.</p>

        <?php if (!empty($errors)): ?>
          <div class="alert alert-danger" role="alert">
            <ul class="mb-0 ps-3">
              <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('login.php')) ?>" class="needs-validation" novalidate>
          <?= csrf_field() ?>

          <div class="mb-3">
            <label for="email" class="form-label required">Email Address</label>
            <input type="email" class="form-control" id="email" name="email"
                   value="<?= e($emailInput) ?>" required autofocus autocomplete="email"
                   placeholder="you@college.edu">
            <div class="invalid-feedback">Please enter your email address.</div>
          </div>

          <div class="mb-4">
            <label for="password" class="form-label required">Password</label>
            <input type="password" class="form-control" id="password" name="password"
                   required autocomplete="current-password">
            <div class="invalid-feedback">Please enter your password.</div>
          </div>

          <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">
            <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Sign In
          </button>
        </form>

        <hr class="my-4">
        <p class="text-center small text-muted mb-0">
          New library member?
          <a href="<?= e(url('register.php')) ?>" class="fw-semibold text-decoration-none">Create a Member Account</a>
        </p>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
