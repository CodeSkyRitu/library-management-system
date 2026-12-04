<?php
/**
 * Staff Member Account Management (Register, Edit, Suspend, Reactivate)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/library_functions.php';

$staff = require_role(['librarian', 'admin']);
$pdo = get_db_connection();

$departments = get_departments();
$errors = [];
$editMember = null;

if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $stmt = $pdo->prepare(
        "SELECT u.* FROM users u INNER JOIN roles r ON r.id = u.role_id
         WHERE u.id = :id AND r.name = 'member' LIMIT 1"
    );
    $stmt->execute([':id' => $editId]);
    $editMember = $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_member') {
        $memberId        = (int) ($_POST['member_id'] ?? 0);
        $memberType      = strtolower(trim((string) ($_POST['member_type'] ?? 'student')));
        $department      = trim((string) ($_POST['department'] ?? ''));
        $fullName        = trim((string) ($_POST['full_name'] ?? ''));
        $email           = strtolower(trim((string) ($_POST['email'] ?? '')));
        $studentStaffId  = strtoupper(trim((string) ($_POST['student_staff_id'] ?? '')));
        $phone           = trim((string) ($_POST['phone'] ?? ''));
        $address         = trim((string) ($_POST['address'] ?? ''));
        $password        = (string) ($_POST['password'] ?? '');

        if (!in_array($memberType, ['student', 'teacher'], true)) {
            $errors[] = 'Please select Student or Teacher.';
        }
        if (!in_array($department, $departments, true)) {
            $errors[] = 'Please select a valid department.';
        }
        if ($fullName === '' || mb_strlen($fullName) < 2) {
            $errors[] = 'Full name is required (at least 2 characters).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if ($studentStaffId === '' || mb_strlen($studentStaffId) < 3) {
            $errors[] = 'Student / Teacher ID is required (at least 3 characters).';
        }
        if ($memberId === 0 && strlen($password) < 8) {
            $errors[] = 'Initial password must be at least 8 characters long.';
        }
        if ($memberId > 0 && $password !== '' && strlen($password) < 8) {
            $errors[] = 'New password must be at least 8 characters long.';
        }

        if (empty($errors)) {
            $dup = $pdo->prepare(
                'SELECT id FROM users WHERE (email = :email OR student_staff_id = :sid) AND id != :id LIMIT 1'
            );
            $dup->execute([':email' => $email, ':sid' => $studentStaffId, ':id' => $memberId]);
            if ($dup->fetch()) {
                $errors[] = 'Email address or Student/Teacher ID is already assigned to another account.';
            }
        }

        if (empty($errors)) {
            if ($memberId > 0) {
                $sql = 'UPDATE users SET member_type = :mtype, department = :dept, full_name = :name, email = :email, student_staff_id = :sid, phone = :phone, address = :addr';
                $params = [
                    ':mtype' => $memberType,
                    ':dept'  => $department,
                    ':name'  => $fullName,
                    ':email' => $email,
                    ':sid'   => $studentStaffId,
                    ':phone' => $phone !== '' ? $phone : null,
                    ':addr'  => $address !== '' ? $address : null,
                    ':id'    => $memberId,
                ];
                if ($password !== '') {
                    $sql .= ', password_hash = :hash';
                    $params[':hash'] = password_hash($password, PASSWORD_DEFAULT);
                }
                $sql .= ' WHERE id = :id';
                $pdo->prepare($sql)->execute($params);

                log_audit($pdo, (int) $staff['id'], 'member_updated', 'user', $memberId, 'Updated ' . $memberType . ' "' . $fullName . '" (' . $department . ').');
                set_flash('success', 'Member details updated.');
            } else {
                $roleId = (int) $pdo->query("SELECT id FROM roles WHERE name = 'member' LIMIT 1")->fetchColumn();
                $ins = $pdo->prepare(
                    "INSERT INTO users (role_id, member_type, department, full_name, email, student_staff_id, phone, address, password_hash, status)
                     VALUES (:role_id, :mtype, :dept, :name, :email, :sid, :phone, :addr, :hash, 'active')"
                );
                $ins->execute([
                    ':role_id' => $roleId,
                    ':mtype'   => $memberType,
                    ':dept'    => $department,
                    ':name'    => $fullName,
                    ':email'   => $email,
                    ':sid'     => $studentStaffId,
                    ':phone'   => $phone !== '' ? $phone : null,
                    ':addr'    => $address !== '' ? $address : null,
                    ':hash'    => password_hash($password, PASSWORD_DEFAULT),
                ]);
                $newId = (int) $pdo->lastInsertId();
                log_audit($pdo, (int) $staff['id'], 'member_registered_by_staff', 'user', $newId, 'Registered ' . $memberType . ' "' . $fullName . '" (' . $department . ').');
                set_flash('success', ucfirst($memberType) . ' account created for ' . $fullName . '.');
            }
            redirect('staff/members.php');
        }
    } elseif ($action === 'toggle_status') {
        $memberId = (int) ($_POST['member_id'] ?? 0);
        $newStatus = ($_POST['status'] ?? '') === 'suspended' ? 'suspended' : 'active';

        $upd = $pdo->prepare(
            "UPDATE users u INNER JOIN roles r ON r.id = u.role_id
             SET u.status = :status
             WHERE u.id = :id AND r.name = 'member'"
        );
        $upd->execute([':status' => $newStatus, ':id' => $memberId]);

        log_audit($pdo, (int) $staff['id'], $newStatus === 'suspended' ? 'member_suspended' : 'member_reactivated', 'user', $memberId);
        set_flash('success', 'Member account ' . ($newStatus === 'suspended' ? 'suspended' : 'reactivated') . '.');
        redirect('staff/members.php');
    }
}

$search = trim((string) ($_GET['q'] ?? ''));
$sql = "SELECT u.*,
               (SELECT COUNT(*) FROM loans l WHERE l.user_id = u.id AND l.status IN ('active', 'overdue')) AS active_loans,
               (SELECT COALESCE(SUM(f.amount), 0) FROM fines f WHERE f.user_id = u.id AND f.status = 'unpaid') AS unpaid_fines
        FROM users u
        INNER JOIN roles r ON r.id = u.role_id
        WHERE r.name = 'member'";
$params = [];
if ($search !== '') {
    $sql .= ' AND (u.full_name LIKE :q1 OR u.email LIKE :q2 OR u.student_staff_id LIKE :q3 OR u.department LIKE :q4)';
    $like = '%' . $search . '%';
    $params = [':q1' => $like, ':q2' => $like, ':q3' => $like, ':q4' => $like];
}
$sql .= ' ORDER BY u.status ASC, u.full_name ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$members = $stmt->fetchAll();

$pageTitle = 'Manage Members';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
  <h1 class="h3 fw-bold mb-1">Member Account Management</h1>
  <p class="text-muted mb-0">Register new library members, update profile records, or suspend and reactivate accounts.</p>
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
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h2 class="h5 mb-0 fw-semibold"><?= $editMember ? 'Edit Member' : 'Register Member' ?></h2>
        <?php if ($editMember): ?>
          <a href="<?= e(url('staff/members.php')) ?>" class="btn btn-sm btn-outline-secondary">Cancel</a>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <form method="post" action="<?= e(url('staff/members.php')) ?>" class="needs-validation" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_member">
          <input type="hidden" name="member_id" value="<?= $editMember ? (int) $editMember['id'] : 0 ?>">

          <div class="row g-2 mb-3">
            <div class="col-sm-6">
              <label for="member_type" class="form-label required">Member Type</label>
              <select class="form-select" id="member_type" name="member_type" required>
                <option value="student" <?= (($editMember['member_type'] ?? 'student') === 'student') ? 'selected' : '' ?>>Student</option>
                <option value="teacher" <?= (($editMember['member_type'] ?? '') === 'teacher') ? 'selected' : '' ?>>Teacher</option>
              </select>
            </div>
            <div class="col-sm-6">
              <label for="department" class="form-label required">Department</label>
              <select class="form-select" id="department" name="department" required>
                <option value="">Select...</option>
                <?php foreach ($departments as $dept): ?>
                  <option value="<?= e($dept) ?>" <?= (($editMember['department'] ?? '') === $dept) ? 'selected' : '' ?>>
                    <?= e($dept) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback">Select department.</div>
            </div>
          </div>

          <div class="mb-3">
            <label for="full_name" class="form-label required">Full Name</label>
            <input type="text" class="form-control" id="full_name" name="full_name"
                   value="<?= e($editMember['full_name'] ?? '') ?>" required minlength="2" maxlength="120">
            <div class="invalid-feedback">Full name is required.</div>
          </div>

          <div class="mb-3">
            <label for="email" class="form-label required">Email Address</label>
            <input type="email" class="form-control" id="email" name="email"
                   value="<?= e($editMember['email'] ?? '') ?>" required maxlength="150">
            <div class="invalid-feedback">Valid email address required.</div>
          </div>

          <div class="mb-3">
            <label for="student_staff_id" class="form-label required">Student / Teacher ID</label>
            <input type="text" class="form-control" id="student_staff_id" name="student_staff_id"
                   value="<?= e($editMember['student_staff_id'] ?? '') ?>" required minlength="3" maxlength="50">
            <div class="invalid-feedback">Member ID is required.</div>
          </div>

          <div class="mb-3">
            <label for="phone" class="form-label">Phone</label>
            <input type="text" class="form-control" id="phone" name="phone"
                   value="<?= e($editMember['phone'] ?? '') ?>" maxlength="30">
          </div>

          <div class="mb-3">
            <label for="address" class="form-label">Address (Optional)</label>
            <input type="text" class="form-control" id="address" name="address"
                   value="<?= e($editMember['address'] ?? '') ?>" maxlength="255">
          </div>

          <div class="mb-4">
            <label for="password" class="form-label <?= $editMember ? '' : 'required' ?>">
              <?= $editMember ? 'Reset Password (Optional)' : 'Initial Password' ?>
            </label>
            <input type="password" class="form-control" id="password" name="password"
                   <?= $editMember ? '' : 'required' ?> minlength="8" autocomplete="new-password">
            <div class="form-text"><?= $editMember ? 'Leave blank to keep existing password.' : 'Minimum 8 characters.' ?></div>
          </div>

          <button type="submit" class="btn btn-primary w-100">
            <i class="bi bi-save me-1" aria-hidden="true"></i><?= $editMember ? 'Update Member' : 'Create Member' ?>
          </button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card">
      <div class="card-header bg-white py-3 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
        <h2 class="h5 mb-0 fw-semibold">Registered Members (<?= count($members) ?>)</h2>
        <form method="get" action="<?= e(url('staff/members.php')) ?>" class="d-flex gap-2">
          <input type="text" class="form-control form-control-sm" name="q" value="<?= e($search) ?>" placeholder="Search name, email, ID">
          <button type="submit" class="btn btn-sm btn-outline-primary">Search</button>
          <?php if ($search !== ''): ?>
            <a href="<?= e(url('staff/members.php')) ?>" class="btn btn-sm btn-outline-secondary">Clear</a>
          <?php endif; ?>
        </form>
      </div>
      <div class="card-body p-0">
        <?php if (empty($members)): ?>
          <div class="empty-state">
            <i class="bi bi-people" aria-hidden="true"></i>
            <p class="mb-0">No member accounts found.</p>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover mb-0">
              <thead>
                <tr>
                  <th>Member</th>
                  <th>Loans / Fines</th>
                  <th>Status</th>
                  <th class="text-end">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($members as $m): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold">
                        <?= e($m['full_name']) ?>
                        <span class="badge bg-light text-dark border fw-normal ms-1"><?= e(ucfirst($m['member_type'] ?? 'student')) ?></span>
                        <?php if (!empty($m['department'])): ?>
                          <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-normal"><?= e($m['department']) ?></span>
                        <?php endif; ?>
                      </div>
                      <div class="small text-muted">
                        <span class="tabular-nums"><?= e($m['student_staff_id']) ?></span> &middot; <?= e($m['email']) ?>
                      </div>
                    </td>
                    <td class="small tabular-nums">
                      <div>Active loans: <strong><?= (int) $m['active_loans'] ?></strong></div>
                      <div>Unpaid fines: <strong class="<?= (float) $m['unpaid_fines'] > 0 ? 'text-danger' : '' ?>">$<?= e(number_format((float) $m['unpaid_fines'], 2)) ?></strong></div>
                    </td>
                    <td><?= render_status_badge($m['status']) ?></td>
                    <td class="text-end">
                      <div class="d-inline-flex gap-1">
                        <a href="<?= e(url('staff/members.php?edit=' . (int) $m['id'])) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                        <form method="post" action="<?= e(url('staff/members.php')) ?>"
                              data-confirm="<?= $m['status'] === 'active' ? 'Suspend' : 'Reactivate' ?> member account for <?= e($m['full_name']) ?>?"
                              data-confirm-style="<?= $m['status'] === 'active' ? 'btn-danger' : 'btn-success' ?>">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="toggle_status">
                          <input type="hidden" name="member_id" value="<?= (int) $m['id'] ?>">
                          <input type="hidden" name="status" value="<?= $m['status'] === 'active' ? 'suspended' : 'active' ?>">
                          <button type="submit" class="btn btn-sm <?= $m['status'] === 'active' ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                            <?= $m['status'] === 'active' ? 'Suspend' : 'Reactivate' ?>
                          </button>
                        </form>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
