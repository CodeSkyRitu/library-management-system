<?php
/**
 * Administrator: Library Rules & Settings Configuration
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/library_functions.php';

$admin = require_role(['admin']);
$pdo = get_db_connection();

$settings = get_library_settings($pdo);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();

    $libraryName         = trim((string) ($_POST['library_name'] ?? ''));
    $loanDays            = (int) ($_POST['loan_days'] ?? 0);
    $maxLoans            = (int) ($_POST['max_loans_per_member'] ?? 0);
    $maxRenewals         = (int) ($_POST['max_renewals'] ?? -1);
    $finePerDayRaw       = trim((string) ($_POST['fine_per_day'] ?? ''));
    $reservationHoldDays = (int) ($_POST['reservation_hold_days'] ?? 0);

    if ($libraryName === '') {
        $errors[] = 'Library name is required.';
    }
    if ($loanDays < 1 || $loanDays > 90) {
        $errors[] = 'Loan length must be between 1 and 90 days.';
    }
    if ($maxLoans < 1 || $maxLoans > 30) {
        $errors[] = 'Maximum loans per member must be between 1 and 30.';
    }
    if ($maxRenewals < 0 || $maxRenewals > 10) {
        $errors[] = 'Renewal limit must be between 0 and 10.';
    }
    if (!is_numeric($finePerDayRaw) || (float) $finePerDayRaw < 0 || (float) $finePerDayRaw > 100) {
        $errors[] = 'Fine per overdue day must be a valid amount between 0.00 and 100.00.';
    }
    if ($reservationHoldDays < 1 || $reservationHoldDays > 30) {
        $errors[] = 'Reservation hold period must be between 1 and 30 days.';
    }

    if (empty($errors)) {
        $finePerDay = number_format((float) $finePerDayRaw, 2, '.', '');
        $upd = $pdo->prepare(
            'UPDATE library_settings
             SET library_name = :name,
                 loan_days = :loan_days,
                 max_loans_per_member = :max_loans,
                 max_renewals = :max_renewals,
                 fine_per_day = :fine_per_day,
                 reservation_hold_days = :hold_days,
                 updated_by = :uid
             WHERE id = 1'
        );
        $upd->execute([
            ':name'         => $libraryName,
            ':loan_days'    => $loanDays,
            ':max_loans'    => $maxLoans,
            ':max_renewals' => $maxRenewals,
            ':fine_per_day' => $finePerDay,
            ':hold_days'    => $reservationHoldDays,
            ':uid'          => (int) $admin['id'],
        ]);

        log_audit(
            $pdo,
            (int) $admin['id'],
            'settings_updated',
            'library_settings',
            1,
            sprintf(
                'Updated rules: loan_days=%d, max_loans=%d, max_renewals=%d, fine_per_day=$%s, hold_days=%d.',
                $loanDays,
                $maxLoans,
                $maxRenewals,
                $finePerDay,
                $reservationHoldDays
            )
        );

        set_flash('success', 'Library rules and settings updated.');
        redirect('admin/settings.php');
    }
}

$pageTitle = 'Library Rules & Settings';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
  <h1 class="h3 fw-bold mb-1">Library Rules &amp; Settings</h1>
  <p class="text-muted mb-0">Configure borrowing limits, loan durations, renewal caps, and daily overdue fine rates.</p>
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

<div class="row">
  <div class="col-lg-8 col-xl-7">
    <div class="card">
      <div class="card-body p-4">
        <form method="post" action="<?= e(url('admin/settings.php')) ?>" class="needs-validation" novalidate
              data-confirm="Save updated library rules? New rules take effect immediately for future loans and renewals."
              data-confirm-label="Save Rules">
          <?= csrf_field() ?>

          <div class="mb-3">
            <label for="library_name" class="form-label required">Library Display Name</label>
            <input type="text" class="form-control" id="library_name" name="library_name"
                   value="<?= e($settings['library_name']) ?>" required maxlength="120">
            <div class="invalid-feedback">Library name is required.</div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="loan_days" class="form-label required">Standard Loan Length (Days)</label>
              <input type="number" class="form-control" id="loan_days" name="loan_days"
                     value="<?= (int) $settings['loan_days'] ?>" required min="1" max="90">
              <div class="form-text">Default borrowing duration in days (1–90).</div>
            </div>
            <div class="col-md-6">
              <label for="max_loans_per_member" class="form-label required">Max Active Loans per Member</label>
              <input type="number" class="form-control" id="max_loans_per_member" name="max_loans_per_member"
                     value="<?= (int) $settings['max_loans_per_member'] ?>" required min="1" max="30">
              <div class="form-text">Maximum concurrent books a member can hold (1–30).</div>
            </div>
          </div>

          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label for="max_renewals" class="form-label required">Renewal Limit</label>
              <input type="number" class="form-control" id="max_renewals" name="max_renewals"
                     value="<?= (int) $settings['max_renewals'] ?>" required min="0" max="10">
              <div class="form-text">Times a loan may be renewed.</div>
            </div>
            <div class="col-md-4">
              <label for="fine_per_day" class="form-label required">Overdue Fine ($ / Day)</label>
              <input type="number" step="0.01" class="form-control" id="fine_per_day" name="fine_per_day"
                     value="<?= e(number_format((float) $settings['fine_per_day'], 2, '.', '')) ?>" required min="0" max="100">
              <div class="form-text">Daily rate for overdue items.</div>
            </div>
            <div class="col-md-4">
              <label for="reservation_hold_days" class="form-label required">Reservation Hold (Days)</label>
              <input type="number" class="form-control" id="reservation_hold_days" name="reservation_hold_days"
                     value="<?= (int) $settings['reservation_hold_days'] ?>" required min="1" max="30">
              <div class="form-text">Days a ready book is held.</div>
            </div>
          </div>

          <button type="submit" class="btn btn-primary">
            <i class="bi bi-sliders me-1" aria-hidden="true"></i>Save Settings
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
