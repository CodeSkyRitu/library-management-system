<?php
/**
 * Application Configuration, Session Initialization, CSRF & Output Helpers
 */

declare(strict_types=1);

define('APP_NAME', 'BookShelf');

// Automatically detect base URL relative to web root (works in C:\xampp\htdocs\Library-Management-System)
$docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
$appRoot = realpath(dirname(__DIR__));
$basePath = '';

if ($docRoot !== false && $appRoot !== false) {
    $docRootNorm = rtrim(str_replace('\\', '/', $docRoot), '/');
    $appRootNorm = rtrim(str_replace('\\', '/', $appRoot), '/');
    $matches = (DIRECTORY_SEPARATOR === '\\')
        ? (stripos($appRootNorm, $docRootNorm) === 0)
        : (strpos($appRootNorm, $docRootNorm) === 0);
    if ($matches) {
        $basePath = substr($appRootNorm, strlen($docRootNorm));
    }
}
$basePath = rtrim($basePath, '/');
define('BASE_URL', $basePath);

require_once __DIR__ . '/database.php';

// Configure secure session cookies before starting session. Vercel containers
// are ephemeral, so store sessions in the shared MySQL database there. XAMPP
// continues to use PHP's local file-based session handler.
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => BASE_URL !== '' ? BASE_URL . '/' : '/',
        'httponly' => true,
        'secure'   => $isHttps,
        'samesite' => 'Lax',
    ]);

    if (getenv('VERCEL') === '1') {
        require_once __DIR__ . '/DatabaseSessionHandler.php';
        session_set_save_handler(new DatabaseSessionHandler(get_db_connection()), true);
    }

    session_start();
}

/**
 * Build an application URL relative to BASE_URL.
 */
function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    return ($clean === '') ? (BASE_URL === '' ? '/' : BASE_URL . '/') : BASE_URL . '/' . $clean;
}

/**
 * Escape text safely for HTML output.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Redirect to an internal application path and terminate.
 */
function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

/**
 * Set a one-time flash alert message.
 * Types: success, danger, warning, info
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash_messages'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Retrieve and clear all pending flash messages.
 */
function get_flashes(): array
{
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $messages;
}

/**
 * Generate or return the current session CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Output a hidden CSRF form field.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Validate a submitted CSRF token on state-changing POST requests.
 */
function verify_csrf_token(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';

    if (!is_string($submitted) || $submitted === '' || $sessionToken === '' || !hash_equals($sessionToken, $submitted)) {
        http_response_code(403);
        set_flash('danger', 'Your form session expired or could not be verified. Please try again.');
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        $currentHost = strtolower(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]);
        $refererHost = strtolower((string) (parse_url($referer, PHP_URL_HOST) ?? ''));
        if ($referer !== '' && $refererHost !== '' && $refererHost === $currentHost) {
            header('Location: ' . $referer);
            exit;
        }
        redirect('index.php');
    }
}

/**
 * Format a date string cleanly for display.
 */
function format_date(?string $dateStr, string $format = 'M j, Y'): string
{
    if (empty($dateStr)) {
        return '—';
    }
    $dt = strtotime($dateStr);
    return $dt ? date($format, $dt) : e($dateStr);
}
