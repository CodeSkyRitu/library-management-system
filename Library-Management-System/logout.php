<?php
/**
 * Sign Out Endpoint (CSRF-Protected POST)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

verify_csrf_token();

$pdo = get_db_connection();
$user = current_user();
if ($user) {
    log_audit($pdo, (int) $user['id'], 'user_logout', 'user', (int) $user['id'], 'Signed out.');
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}
session_destroy();

session_start();
set_flash('info', 'You have been signed out.');
redirect('login.php');
