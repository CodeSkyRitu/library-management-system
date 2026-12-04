<?php
/**
 * Authentication, Role-Based Access Control, First-Run Setup Check, and Audit Logging
 */

declare(strict_types=1);

/**
 * Check whether at least one administrator account exists in the database.
 */
function has_admin_account(PDO $pdo): bool
{
    $stmt = $pdo->query(
        "SELECT COUNT(*) FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         WHERE r.name = 'admin'"
    );
    return (int) $stmt->fetchColumn() > 0;
}

/**
 * Redirect to first-run setup if no administrator account exists yet.
 */
function ensure_system_initialized(PDO $pdo): void
{
    if (!has_admin_account($pdo)) {
        redirect('setup.php');
    }
}

/**
 * Return the currently logged-in user record from session (freshly verified against DB).
 */
function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    static $cachedUser = false;
    if ($cachedUser !== false) {
        return $cachedUser;
    }

    $pdo = get_db_connection();
    $stmt = $pdo->prepare(
        'SELECT u.id, u.full_name, u.email, u.student_staff_id, u.member_type, u.department, u.auth_provider, u.phone, u.address, u.status, r.name AS role_name
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         WHERE u.id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => (int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || $user['status'] !== 'active') {
        // Account no longer exists or was suspended; clear session
        $_SESSION = [];
        $cachedUser = null;
        return null;
    }

    $cachedUser = $user;
    return $cachedUser;
}

/**
 * Check whether a user is currently authenticated.
 */
function is_logged_in(): bool
{
    return current_user() !== null;
}

/**
 * Check whether the current user holds one of the allowed role names.
 *
 * @param string[] $allowedRoles
 */
function has_role(array $allowedRoles): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    return in_array($user['role_name'], $allowedRoles, true);
}

/**
 * Enforce authentication on protected pages.
 */
function require_login(): array
{
    $pdo = get_db_connection();
    ensure_system_initialized($pdo);

    $user = current_user();
    if (!$user) {
        set_flash('warning', 'Please sign in to access that page.');
        redirect('login.php');
    }
    return $user;
}

/**
 * Enforce role-based authorization on protected pages and actions.
 *
 * @param string[] $allowedRoles
 */
function require_role(array $allowedRoles): array
{
    $user = require_login();
    if (!in_array($user['role_name'], $allowedRoles, true)) {
        set_flash('danger', 'You do not have permission to access that section.');
        redirect(dashboard_path_for_role($user['role_name']));
    }
    return $user;
}

/**
 * Return the default dashboard path for a given role name.
 */
function dashboard_path_for_role(string $roleName): string
{
    switch ($roleName) {
        case 'admin':
        case 'librarian':
            return 'staff/dashboard.php';
        case 'member':
        default:
            return 'member/dashboard.php';
    }
}

/**
 * Record an entry in the audit_logs table.
 */
function log_audit(
    PDO $pdo,
    ?int $userId,
    string $action,
    string $targetType,
    ?int $targetId = null,
    ?string $details = null
): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt = $pdo->prepare(
        'INSERT INTO audit_logs (user_id, action, target_type, target_id, details, ip_address)
         VALUES (:user_id, :action, :target_type, :target_id, :details, :ip)'
    );
    $stmt->execute([
        ':user_id'     => $userId,
        ':action'      => $action,
        ':target_type' => $targetType,
        ':target_id'   => $targetId,
        ':details'     => $details,
        ':ip'          => $ip,
    ]);
}
