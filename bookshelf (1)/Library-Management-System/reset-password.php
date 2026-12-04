<?php
/**
 * Gmail-Style Password Reset (Step 2: Verify 6-Digit Code & Set New Password)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = get_db_connection();
ensure_system_initialized($pdo);

if (is_logged_in()) {
    $user = current_user();
    redirect(dashboard_path_for_role($user['role_name']));
}

$pending = $_SESSION['pending_reset'] ?? null;
if (!is_array($pending) || empty($pending['token'])) {
    set_flash('warning', 'Please verify your email and ID first to receive a password reset code.');
    redirect('forgot-password.php');
}

$tokenHash = hash('sha256', (string) $pending['token']);
$stmt = $pdo->prepare(
    'SELECT pr.*, u.full_name, u.status AS user_status
     FROM password_resets pr
     INNER JOIN users u ON u.id = pr.user_id
     WHERE pr.token_hash = :th AND pr.used_at IS NULL AND pr.expires_at > NOW()
     LIMIT 1'
);
$stmt->execute([':th' => $tokenHash]);
$resetRow = $stmt->fetch();

if (!$resetRow || $resetRow['user_status'] !== 'active') {
    unset($_SESSION['pending_reset']);
    set_flash('warning', 'Your verification code has expired or is no longer valid. Please request a new code.');
    redirect('forgot-password.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();

    $otpInput        = preg_replace('/\D/', '', trim((string) ($_POST['otp_code'] ?? '')));
    $newPassword     = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if ((int) $resetRow['attempts'] >= 5) {
        $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = :id')
            ->execute([':id' => (int) $resetRow['id']]);
        unset($_SESSION['pending_reset']);
        set_flash('danger', 'Too many incorrect verification attempts. Please request a new reset code.');
        redirect('forgot-password.php');
    }

    if (strlen($otpInput) !== 6) {
        $errors[] = 'Please enter the 6-digit verification code.';
    } elseif (!password_verify($otpInput, $resetRow['otp_hash'])) {
        $nextAttempts = (int) $resetRow['attempts'] + 1;
        $pdo->prepare('UPDATE password_resets SET attempts = :att WHERE id = :id')
            ->execute([':att' => $nextAttempts, ':id' => (int) $resetRow['id']]);

        if ($nextAttempts >= 5) {
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = :id')
                ->execute([':id' => (int) $resetRow['id']]);
            unset($_SESSION['pending_reset']);
            set_flash('danger', 'Too many incorrect verification attempts. Please request a new reset code.');
            redirect('forgot-password.php');
        }
        $errors[] = sprintf('Incorrect 6-digit verification code (%d attempt(s) remaining).', 5 - $nextAttempts);
    }

    if (strlen($newPassword) < 8) {
        $errors[] = 'New password must be at least 8 characters long.';
    }
    if ($newPassword !== $confirmPassword) {
        $errors[] = 'New password and confirmation do not match.';
    }

    if (empty($errors)) {
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :uid')
                ->execute([
                    ':hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                    ':uid'  => (int) $resetRow['user_id'],
                ]);

            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = :id')
                ->execute([':id' => (int) $resetRow['id']]);

            log_audit(
                $pdo,
                (int) $resetRow['user_id'],
                'password_reset_completed',
                'user',
                (int) $resetRow['user_id'],
                'Completed password reset using 6-digit recovery code.'
            );

            $pdo->commit();

            $portal = $pending['portal'] ?? 'student';
            unset($_SESSION['pending_reset']);
            session_regenerate_id(true);

            set_flash('success', 'Your password has been reset successfully. You can now sign in with your new password.');
            redirect('login.php?type=' . $portal);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BookShelf reset-password error: ' . $e->getMessage());
            $errors[] = 'Unable to reset your password right now. Please try again.';
        }
    }
}

$pageTitle = 'Reset Password';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-md-8 col-lg-6 col-xl-5">
    <div class="card">
      <div class="card-body p-4 p-md-5">
        <div class="d-flex align-items-center justify-content-between mb-2">
          <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-1">
            Step 2 of 2
          </span>
          <a href="<?= e(url('forgot-password.php?type=' . ($pending['portal'] ?? 'student'))) ?>" class="small text-decoration-none">
            Request new code
          </a>
        </div>

        <div class="d-flex align-items-center gap-2 mb-1">
          <i class="bi bi-shield-check fs-4 text-primary" aria-hidden="true"></i>
          <h1 class="h3 fw-bold mb-0">Verify &amp; Reset Password</h1>
        </div>
        <p class="text-muted mb-3">
          Enter the 6-digit verification code for <strong><?= e($pending['masked_email'] ?? '') ?></strong> and choose a new password.
        </p>

        <?php if (!empty($pending['local_otp'])): ?>
          <div class="alert alert-info border-info-subtle mb-4" role="status">
            <div class="d-flex align-items-start gap-2">
              <i class="bi bi-envelope-paper-fill fs-5 mt-1" aria-hidden="true"></i>
              <div>
                <div class="fw-semibold">Local XAMPP Verification Inbox Preview</div>
                <div class="small mb-1">
                  Gmail SMTP is off for offline localhost use. Your 6-digit verification code is:
                </div>
                <div class="d-inline-block bg-white border rounded px-3 py-1 fw-bold fs-5 text-primary tabular-nums otp-code-preview">
                  <?= e($pending['local_otp']) ?>
                </div>
                <div class="small text-muted mt-1">Expires in 15 minutes. You can enable live Gmail delivery in <code>config/mail.php</code>.</div>
              </div>
            </div>
          </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
          <div class="alert alert-danger" role="alert">
            <ul class="mb-0 ps-3">
              <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('reset-password.php')) ?>" class="needs-validation" novalidate>
          <?= csrf_field() ?>

          <div class="mb-3">
            <label for="otp_code" class="form-label required">6-Digit Verification Code</label>
            <input type="text" class="form-control form-control-lg text-center fw-bold tabular-nums otp-code-input"
                   id="otp_code" name="otp_code" inputmode="numeric" pattern="\d{6}" maxlength="6"
                   required autofocus placeholder="000000">
            <div class="invalid-feedback">Please enter the 6-digit numeric code.</div>
          </div>

          <div class="mb-3">
            <label for="new_password" class="form-label required">New Password</label>
            <input type="password" class="form-control" id="new_password" name="new_password"
                   required minlength="8" autocomplete="new-password">
            <div class="form-text">Minimum 8 characters.</div>
            <div class="invalid-feedback">Password must be at least 8 characters.</div>
          </div>

          <div class="mb-4">
            <label for="confirm_password" class="form-label required">Confirm New Password</label>
            <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                   required minlength="8" data-match-password="new_password" autocomplete="new-password">
            <div class="invalid-feedback">Passwords must match.</div>
          </div>

          <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">
            <i class="bi bi-check-circle me-1" aria-hidden="true"></i>Save New Password
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
