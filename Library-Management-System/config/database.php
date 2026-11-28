<?php
/**
 * Database Configuration for BookShelf Library Management System
 *
 * Standard XAMPP local defaults:
 *   Host:     localhost
 *   Database: library_management
 *   Username: root
 *   Password: (empty string)
 *
 * Update these constants if your local MySQL setup uses a custom port or password.
 */

declare(strict_types=1);

function bookshelf_env(string $name, string $default): string
{
    $value = getenv($name);
    return $value === false ? $default : $value;
}

// Vercel values are configured in Project Settings > Environment Variables.
// Local XAMPP defaults remain available when these variables are not set.
define('DB_HOST', bookshelf_env('DB_HOST', 'localhost'));
define('DB_PORT', bookshelf_env('DB_PORT', '3306'));
define('DB_NAME', bookshelf_env('DB_NAME', 'library_management'));
define('DB_USER', bookshelf_env('DB_USER', 'root'));
define('DB_PASS', bookshelf_env('DB_PASS', ''));
define('DB_CHARSET', 'utf8mb4');

/**
 * Import database/library_management.sql if the target database does not exist yet.
 */
/**
 * Create a short-lived CSRF token for the first-run Vercel database bootstrap.
 * This path runs before the MySQL database (and its session table) exists.
 */
function issue_database_init_token(): string
{
    $expiresAt = time() + 600;
    $token = $expiresAt . '.' . bin2hex(random_bytes(32));

    // The __Host- prefix requires HTTPS, Path=/, and no Domain attribute.
    setcookie('__Host-bookshelf_db_init', $token, [
        'expires'  => $expiresAt,
        'path'     => '/',
        'secure'   => true,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);

    return $token;
}

/**
 * Validate the token against the host-only cookie and its ten-minute expiry.
 */
function valid_database_init_token(string $submitted, string $cookieToken): bool
{
    if ($submitted === '' || $cookieToken === '' || !hash_equals($cookieToken, $submitted)) {
        return false;
    }

    $parts = explode('.', $cookieToken, 2);
    if (count($parts) !== 2 || !ctype_digit($parts[0])) {
        return false;
    }

    $expiresAt = (int) $parts[0];
    return $expiresAt >= time()
        && $expiresAt <= time() + 600
        && preg_match('/^[a-f0-9]{64}$/', $parts[1]) === 1;
}

/**
 * Clear the bootstrap cookie after the schema has been initialized.
 */
function clear_database_init_token(): void
{
    setcookie('__Host-bookshelf_db_init', '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'secure'   => true,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}

function initialize_database_from_sql(): ?string
{
    $sqlPath = dirname(__DIR__) . '/database/library_management.sql';
    if (!is_file($sqlPath)) {
        return 'Schema file database/library_management.sql was not found.';
    }

    $rawSql = file_get_contents($sqlPath);
    if ($rawSql === false) {
        return 'Unable to read database/library_management.sql.';
    }

    try {
        $serverDsn = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
        $serverPdo = new PDO($serverDsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        // Remove single-line SQL comments and execute statements cleanly
        $lines = preg_split('/\R/', $rawSql) ?: [];
        $cleanLines = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*--/', $line)) {
                continue;
            }
            $cleanLines[] = $line;
        }
        $statements = preg_split('/;\s*(?:\r?\n|$)/', implode("\n", $cleanLines)) ?: [];

        foreach ($statements as $stmt) {
            $trimmed = trim($stmt);
            if ($trimmed !== '') {
                $serverPdo->exec($trimmed);
            }
        }
        return null;
    } catch (PDOException $e) {
        error_log('BookShelf database initialization error: ' . $e->getMessage());
        return 'Could not initialize the database. Confirm MySQL is running and credentials in config/database.php are correct.';
    }
}

/**
 * Returns a shared PDO database connection using prepared statements.
 */
function get_db_connection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        return $pdo;
    } catch (PDOException $e) {
        $errorCode = (int) ($e->errorInfo[1] ?? $e->getCode());

        // If MySQL is reachable but the database is not imported yet, offer safe one-click setup.
        if ($errorCode === 1049) {
            $isVercel = getenv('VERCEL') === '1';
            $requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
            $isInitPost = $requestMethod === 'POST' && ($_POST['action'] ?? '') === 'init_database';
            $initError = null;

            if ($isInitPost) {
                $submitted = (string) ($_POST['csrf_token'] ?? '');
                if ($isVercel) {
                    // The database-backed session handler cannot start until this database exists.
                    // A host-only, short-lived double-submit cookie protects this bootstrap POST.
                    $expected = (string) ($_COOKIE['__Host-bookshelf_db_init'] ?? '');
                    $validToken = valid_database_init_token($submitted, $expected);
                } else {
                    $expected = (string) ($_SESSION['csrf_token'] ?? '');
                    $validToken = $submitted !== '' && $expected !== '' && hash_equals($expected, $submitted);
                }

                if ($validToken) {
                    $initError = initialize_database_from_sql();
                    if ($initError === null) {
                        if ($isVercel) {
                            clear_database_init_token();
                        }
                        header('Location: ' . (function_exists('url') ? url('setup.php') : 'setup.php'));
                        exit;
                    }
                } else {
                    $initError = 'Session verification failed. Please reload the page and try again.';
                }
            }

            if ($isVercel) {
                // Rotate the token when rendering the form so failed attempts cannot be replayed.
                $token = issue_database_init_token();
                $manualImportText = 'Or import <code>database/library_management.sql</code> using your hosted MySQL provider’s database tools and refresh this page.';
            } else {
                if (empty($_SESSION['csrf_token'])) {
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                }
                $token = (string) $_SESSION['csrf_token'];
                $manualImportText = 'Or import <code>database/library_management.sql</code> manually in <code>http://localhost/phpmyadmin</code> and refresh this page.';
            }

            $token = htmlspecialchars($token, ENT_QUOTES, 'UTF-8');
            $errBanner = $initError !== null
                ? '<div style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:0.75rem 1rem;border-radius:6px;margin-bottom:1rem;">'
                  . htmlspecialchars($initError, ENT_QUOTES, 'UTF-8') . '</div>'
                : '';

            http_response_code(503);
            exit(
                '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                . '<title>Initialize Database - BookShelf</title>'
                . '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#f8fafc;color:#0f172a;padding:3rem 1rem;}'
                . '.box{max-width:600px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:2rem;}'
                . 'h1{font-size:1.35rem;margin-top:0;color:#1b365d;}p,li{line-height:1.6;color:#334155;}'
                . 'code{background:#f1f5f9;padding:0.15rem 0.4rem;border-radius:4px;font-size:0.9em;}'
                . 'button{background:#1b365d;color:#fff;border:0;border-radius:6px;padding:0.65rem 1.2rem;font-size:0.95rem;font-weight:600;cursor:pointer;}'
                . 'button:hover{background:#132744;}</style></head><body>'
                . '<div class="box"><h1>Database Not Imported Yet</h1>'
                . $errBanner
                . '<p>MySQL is running, but the <code>library_management</code> database has not been created yet.</p>'
                . '<form method="post"><input type="hidden" name="action" value="init_database">'
                . '<input type="hidden" name="csrf_token" value="' . $token . '">'
                . '<button type="submit">Import database/library_management.sql Now</button></form>'
                . '<p style="margin-top:1.25rem;font-size:0.9rem;color:#64748b;">' . $manualImportText . '</p>'
                . '</div></body></html>'
            );
        }

        error_log('BookShelf database connection error: ' . $e->getMessage());
        http_response_code(500);
        exit(
            '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Database Connection Error - BookShelf</title>'
            . '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#f8fafc;color:#0f172a;padding:3rem 1rem;}'
            . '.box{max-width:580px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:2rem;}'
            . 'h1{font-size:1.25rem;margin-top:0;color:#b91c1c;}p,li{line-height:1.6;color:#334155;}'
            . 'code{background:#f1f5f9;padding:0.15rem 0.4rem;border-radius:4px;font-size:0.9em;}</style></head><body>'
            . '<div class="box"><h1>Unable to Connect to the Library Database</h1>'
            . '<p>BookShelf could not connect to the MySQL server. Please verify that:</p>'
            . '<ul><li>MySQL is running in the XAMPP Control Panel.</li>'
            . '<li>The database <code>library_management</code> has been imported via phpMyAdmin.</li>'
            . '<li>Connection settings in <code>config/database.php</code> match your local MySQL server.</li></ul>'
            . '</div></body></html>'
        );
    }
}
