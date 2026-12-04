<?php
/**
 * Gmail-Style Forgot Password (Step 1: Verify Account & Issue 6-Digit Code)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/mail.php';
require_once __DIR__ . '/includes/auth.php';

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

$errors = [];
$emailInput = '';
$idInput    = '';

/**
 * Mask an email address like "st****26@gmail.com" for display.
 */
function mask_email_address(string $email): string
{
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2) {
        return $email;
    }
    [$local, $domain] = $parts;
    $len = strlen($local);
    if ($len <= 2) {
        $masked = substr($local, 0, 1) . str_repeat('*', max(1, $len - 1));
    } else {
        $masked = substr($local, 0, 2) . str_repeat('*', max(2, $len - 4)) . ($len > 4 ? substr($local, -2) : '');
    }
    return $masked . '@' . $domain;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();

    $emailInput = strtolower(trim((string) ($_POST['email'] ?? '')));
    $idInput    = strtoupper(trim((string) ($_POST['student_staff_id'] ?? '')));

    if (!filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid registered email address (for example, yourname@gmail.com).';
    }
    if ($idInput === '') {
        $errors[] = 'Please enter your Student, Teacher, or Staff ID to verify your account.';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.student_staff_id, u.member_type, u.status, r.name AS role_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.email = :email AND u.student_staff_id = :sid
             LIMIT 1'
        );
        $stmt->execute([
            ':email' => $emailInput,
            ':sid'   => $idInput,
        ]);
        $account = $stmt->fetch();

        if (!$account) {
            $errors[] = 'We could not match that email address and ID number to an account. Please check both fields and try again.';
        } elseif ($account['status'] !== 'active') {
            $errors[] = 'This account is currently suspended. Please contact library staff for assistance.';
        } else {
            try {
                // Invalidate any previous unused reset codes for this user
                $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = :uid AND used_at IS NULL')
                    ->execute([':uid' => (int) $account['id']]);

                $otpCode  = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $rawToken = bin2hex(random_bytes(32));

                $ins = $pdo->prepare(
                    "INSERT INTO password_resets (user_id, email, otp_hash, token_hash, attempts, expires_at)
                     VALUES (:uid, :email, :otp_hash, :token_hash, 0, DATE_ADD(NOW(), INTERVAL 15 MINUTE))"
                );
                $ins->execute([
                    ':uid'        => (int) $account['id'],
                    ':email'      => $account['email'],
                    ':otp_hash'   => password_hash($otpCode, PASSWORD_DEFAULT),
                    ':token_hash' => hash('sha256', $rawToken),
                ]);

                $mailResult = send_recovery_email($account['email'], $account['full_name'], $otpCode);

                $portal = in_array($account['role_name'], ['admin', 'librarian'], true)
                    ? 'staff'
                    : (($account['member_type'] === 'teacher') ? 'teacher' : 'student');

                $_SESSION['pending_reset'] = [
                    'token'        => $rawToken,
                    'email'        => $account['email'],
                    'masked_email' => mask_email_address($account['email']),
                    'portal'       => $portal,
                    'mail_mode'    => $mailResult['mode'],
                    'local_otp'    => $mailResult['sent'] ? null : $otpCode,
                ];

                log_audit(
                    $pdo,
                    (int) $account['id'],
                    'password_reset_requested',
                    'user',
                    (int) $account['id'],
                    'Requested password recovery verification code.'
                );

                if ($mailResult['sent']) {
                    set_flash('info', 'We sent a 6-digit verification code to ' . mask_email_address($account['email']) . '.');
                } else {
                    set_flash('info', 'Account verified. Enter the 6-digit verification code below to set a new password.');
                }

                redirect('reset-password.php');
            } catch (Throwable $e) {
                error_log('BookShelf forgot-password error: ' . $e->getMessage());
                $errors[] = 'Unable to start password recovery right now. Please try again.';
            }
        }
    }
}

$pageTitle = 'Forgot Password';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-md-8 col-lg-6 col-xl-5">
    <div class="card">
      <div class="card-body p-4 p-md-5">
        <div class="d-flex align-items-center justify-content-between mb-2">
          <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-1">
            Step 1 of 2
          </span>
          <a href="<?= e(url('login.php?type=' . $loginType)) ?>" class="small text-decoration-none">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to Sign In
          </a>
        </div>

        <div class="d-flex align-items-center gap-2 mb-1">
          <i class="bi bi-envelope-check-fill fs-4 text-primary" aria-hidden="true"></i>
          <h1 class="h3 fw-bold mb-0">Account Recovery</h1>
        </div>
        <p class="text-muted mb-4">
          Confirm your registered Gmail or email address and your Student/Teacher/Staff ID to receive a 6-digit reset code.
        </p>

        <?php if (!empty($errors)): ?>
          <div class="alert alert-danger" role="alert">
            <ul class="mb-0 ps-3">
              <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('forgot-password.php?type=' . $loginType)) ?>" class="needs-validation" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="login_type" value="<?= e($loginType) ?>">

          <div class="mb-3">
            <label for="email" class="form-label required">Registered Gmail or Email Address</label>
            <input type="email" class="form-control" id="email" name="email"
                   value="<?= e($emailInput) ?>" required autofocus autocomplete="email"
                   placeholder="yourname@gmail.com">
            <div class="invalid-feedback">Please enter your registered email address.</div>
          </div>

          <div class="mb-4">
            <label for="student_staff_id" class="form-label required">Student / Teacher / Staff ID</label>
            <input type="text" class="form-control" id="student_staff_id" name="student_staff_id"
                   value="<?= e($idInput) ?>" required
                   placeholder="e.g., STU-2026-101 or TCH-2026-01">
            <div class="form-text">Used to verify account ownership before generating your reset code.</div>
            <div class="invalid-feedback">Please enter your library ID number.</div>
          </div>

          <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">
            <i class="bi bi-send-check me-1" aria-hidden="true"></i>Send 6-Digit Verification Code
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
