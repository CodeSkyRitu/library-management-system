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

define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'library_management');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Ensure existing local databases automatically receive schema & department updates
 * (e.g., if database/library_management.sql was imported before this update).
 */
function ensure_app_schema_ready(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        $cols = $pdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('member_type', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN member_type ENUM('student', 'teacher', 'staff') NOT NULL DEFAULT 'student' AFTER role_id");
            $pdo->exec(
                "UPDATE users u INNER JOIN roles r ON r.id = u.role_id
                 SET u.member_type = 'staff'
                 WHERE r.name IN ('admin', 'librarian')"
            );
        }
        if (!in_array('department', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN department VARCHAR(80) NULL DEFAULT NULL AFTER member_type");
        }
        if (!in_array('auth_provider', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN auth_provider ENUM('local', 'gmail') NOT NULL DEFAULT 'local' AFTER department");
        }

        // Ensure password_resets table exists for Forgot Password verification
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `password_resets` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `user_id` INT UNSIGNED NOT NULL,
              `email` VARCHAR(150) NOT NULL,
              `otp_hash` VARCHAR(255) NOT NULL,
              `token_hash` VARCHAR(64) NOT NULL,
              `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
              `expires_at` DATETIME NOT NULL,
              `used_at` DATETIME NULL DEFAULT NULL,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_resets_email_expires` (`email`, `expires_at`),
              KEY `idx_resets_token` (`token_hash`),
              CONSTRAINT `fk_resets_user`
                FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        // Ensure all 6 department-wise categories exist
        $departmentDescriptions = [
            'LAW'       => 'Constitutional law, jurisprudence, criminal law, contract law, and legal research.',
            'BBA'       => 'Business administration, accounting, finance, marketing, and organizational management.',
            'CSE'       => 'Computer science and engineering, algorithms, software engineering, and database systems.',
            'EEE'       => 'Electrical and electronic engineering, circuits, power systems, and signal processing.',
            'Sociology' => 'Social theory, research methods, demography, and cultural studies.',
            'English'   => 'English literature, linguistics, academic writing, and literary criticism.',
        ];

        $existingCats = $pdo->query('SELECT id, name FROM categories')->fetchAll();
        $deptMap = [];
        foreach ($existingCats as $row) {
            $deptMap[strtolower(trim((string) $row['name']))] = (int) $row['id'];
        }

        $insertCat = $pdo->prepare('INSERT INTO categories (name, description) VALUES (:name, :desc)');
        foreach ($departmentDescriptions as $deptName => $deptDesc) {
            $key = strtolower($deptName);
            if (!isset($deptMap[$key])) {
                $insertCat->execute([
                    ':name' => $deptName,
                    ':desc' => $deptDesc,
                ]);
                $deptMap[$key] = (int) $pdo->lastInsertId();
            }
        }

        // Seed any missing books from the 30-title department catalogue (idempotent by ISBN)
        $existingIsbns = array_flip($pdo->query('SELECT isbn FROM books')->fetchAll(PDO::FETCH_COLUMN));
        $seedBooks = [
            // LAW
            ['Constitutional Law: Principles and Cases', 'Erwin Chemerinsky', '9781543838466', 'law', 'Aspen Publishing', 2022, 'LAW-A1', 'Covers constitutional interpretation, judicial review, separation of powers, and civil liberties.', [['BK-2026-0001', 'good', 'available', 'LAW copy 1'], ['BK-2026-0002', 'good', 'available', 'LAW copy 2']]],
            ["Anson's Law of Contract", 'Jack Beatson', '9780198829973', 'law', 'Oxford University Press', 2020, 'LAW-A2', 'Comprehensive reference on contract formation, consideration, misrepresentation, and remedies.', [['BK-2026-0003', 'good', 'available', 'LAW copy 1']]],
            ["Smith, Hogan, and Ormerod's Criminal Law", 'David Ormerod', '9780198849704', 'law', 'Oxford University Press', 2021, 'LAW-A3', 'Authoritative text on criminal liability, mens rea, defenses, and statutory offenses.', [['BK-2026-0018', 'good', 'available', 'LAW copy 1'], ['BK-2026-0019', 'good', 'available', 'LAW copy 2']]],
            ['Winfield and Jolowicz on Tort', 'W. E. Peel', '9780414075108', 'law', 'Sweet & Maxwell', 2020, 'LAW-A4', 'Detailed study of negligence, nuisance, defamation, and strict tort liability.', [['BK-2026-0020', 'good', 'available', 'LAW copy 1']]],
            ['Jurisprudence and Legal Theory', 'Wayne Morrison', '9781859411346', 'law', 'Cavendish Publishing', 2018, 'LAW-A5', 'Explores natural law, legal positivism, realism, and contemporary theories of justice.', [['BK-2026-0021', 'fair', 'maintenance', 'Rebinding in progress (allows testing LAW reservations)']]],
            // BBA
            ['Principles of Marketing', 'Philip Kotler', '9780135766590', 'bba', 'Pearson', 2021, 'BBA-B1', 'Covers consumer behavior, market segmentation, branding, and digital marketing strategy.', [['BK-2026-0004', 'good', 'available', 'BBA copy 1'], ['BK-2026-0005', 'fair', 'available', 'BBA copy 2']]],
            ['Financial Accounting: Tools for Business Decision-Making', 'Paul D. Kimmel', '9781119791089', 'bba', 'Wiley', 2022, 'BBA-B2', 'Practical guide to balance sheets, income statements, cash flows, and ratio analysis.', [['BK-2026-0006', 'good', 'available', 'BBA copy 1']]],
            ['Corporate Finance', 'Stephen A. Ross', '9781260013900', 'bba', 'McGraw-Hill', 2022, 'BBA-B3', 'Capital budgeting, valuation, risk and return, capital structure, and dividend policy.', [['BK-2026-0022', 'good', 'available', 'BBA copy 1'], ['BK-2026-0023', 'good', 'available', 'BBA copy 2']]],
            ['Organizational Behavior', 'Stephen P. Robbins', '9780134729329', 'bba', 'Pearson', 2019, 'BBA-B4', 'Leadership, motivation, team dynamics, organizational culture, and change management.', [['BK-2026-0024', 'good', 'available', 'BBA copy 1']]],
            ['Principles of Economics', 'N. Gregory Mankiw', '9780357038314', 'bba', 'Cengage Learning', 2021, 'BBA-B5', 'Microeconomic and macroeconomic foundations for business and policy analysis.', [['BK-2026-0025', 'good', 'available', 'BBA copy 1'], ['BK-2026-0026', 'good', 'available', 'BBA copy 2']]],
            // CSE
            ['Clean Code: A Handbook of Agile Software Craftsmanship', 'Robert C. Martin', '9780132350884', 'cse', 'Prentice Hall', 2008, 'CSE-C1', 'Practical software engineering techniques for writing readable, testable, maintainable code.', [['BK-2026-0007', 'good', 'available', 'CSE copy 1'], ['BK-2026-0008', 'good', 'available', 'CSE copy 2']]],
            ['Database System Concepts', 'Abraham Silberschatz', '9780078022159', 'cse', 'McGraw-Hill', 2019, 'CSE-C2', 'Relational algebra, SQL, ER modeling, normalization, indexing, and ACID transactions.', [['BK-2026-0009', 'good', 'available', 'CSE copy 1']]],
            ['Designing Data-Intensive Applications', 'Martin Kleppmann', '9781449373320', 'cse', "O'Reilly Media", 2017, 'CSE-C3', 'Architecture patterns for reliable, scalable, and maintainable distributed data systems.', [['BK-2026-0010', 'fair', 'maintenance', 'Temporarily in binding repair (allows testing reservations when 0 copies are available)']]],
            ['Introduction to Algorithms', 'Thomas H. Cormen', '9780262046305', 'cse', 'MIT Press', 2022, 'CSE-C4', 'Comprehensive coverage of sorting, graph algorithms, dynamic programming, and NP-completeness.', [['BK-2026-0027', 'good', 'available', 'CSE copy 1'], ['BK-2026-0028', 'good', 'available', 'CSE copy 2']]],
            ['Operating System Concepts', 'Abraham Silberschatz', '9781119800361', 'cse', 'Wiley', 2021, 'CSE-C5', 'Process scheduling, deadlocks, memory management, virtual memory, and file systems.', [['BK-2026-0029', 'good', 'available', 'CSE copy 1']]],
            // EEE
            ['Fundamentals of Electric Circuits', 'Charles K. Alexander', '9781260226409', 'eee', 'McGraw-Hill', 2021, 'EEE-D1', 'DC and AC circuit analysis, network theorems, phasors, and operational amplifiers.', [['BK-2026-0011', 'good', 'available', 'EEE copy 1'], ['BK-2026-0012', 'good', 'available', 'EEE copy 2']]],
            ['Microelectronic Circuits', 'Adel S. Sedra', '9780190853464', 'eee', 'Oxford University Press', 2020, 'EEE-D2', 'Semiconductor physics, diodes, BJT and MOSFET amplifiers, and frequency response.', [['BK-2026-0013', 'good', 'available', 'EEE copy 1']]],
            ['Signals and Systems', 'Alan V. Oppenheim', '9780138147570', 'eee', 'Pearson', 2014, 'EEE-D3', 'Continuous and discrete-time LTI systems, Fourier analysis, Laplace, and Z-transforms.', [['BK-2026-0030', 'good', 'available', 'EEE copy 1'], ['BK-2026-0031', 'good', 'available', 'EEE copy 2']]],
            ['Power System Analysis and Design', 'J. Duncan Glover', '9781305632134', 'eee', 'Cengage Learning', 2017, 'EEE-D4', 'Transmission lines, power flow, symmetrical faults, and power system stability.', [['BK-2026-0032', 'good', 'available', 'EEE copy 1']]],
            ['Digital Design: With an Introduction to Verilog HDL', 'M. Morris Mano', '9780134549897', 'eee', 'Pearson', 2018, 'EEE-D5', 'Boolean algebra, combinational and sequential logic circuits, registers, and HDL design.', [['BK-2026-0033', 'good', 'available', 'EEE copy 1'], ['BK-2026-0034', 'fair', 'available', 'EEE copy 2']]],
            // Sociology
            ['Sociology: A Global Introduction', 'John J. Macionis', '9781292140117', 'sociology', 'Pearson', 2018, 'SOC-E1', 'Foundational sociological perspectives, culture, social stratification, and institutions.', [['BK-2026-0014', 'good', 'available', 'Sociology copy 1']]],
            ['Social Research Methods', 'Alan Bryman', '9780199689453', 'sociology', 'Oxford University Press', 2016, 'SOC-E2', 'Qualitative and quantitative research design, surveys, interviews, and data analysis.', [['BK-2026-0015', 'good', 'available', 'Sociology copy 1']]],
            ['Sociological Theory', 'George Ritzer', '9781506336671', 'sociology', 'SAGE Publications', 2018, 'SOC-E3', 'Classical and contemporary sociological theorists from Durkheim and Marx to modern thinkers.', [['BK-2026-0035', 'good', 'available', 'Sociology copy 1'], ['BK-2026-0036', 'good', 'available', 'Sociology copy 2']]],
            ['The Sociological Imagination', 'C. Wright Mills', '9780195133738', 'sociology', 'Oxford University Press', 2000, 'SOC-E4', 'Classic examination of the relationship between personal biography, history, and social structure.', [['BK-2026-0037', 'good', 'available', 'Sociology copy 1']]],
            ['Economy and Society', 'Max Weber', '9780520035003', 'sociology', 'University of California Press', 1978, 'SOC-E5', 'Foundational treatise on social action, bureaucracy, authority, and economic sociology.', [['BK-2026-0038', 'good', 'available', 'Sociology copy 1']]],
            // English
            ['The Norton Anthology of English Literature', 'Stephen Greenblatt', '9780393603132', 'english', 'W. W. Norton', 2018, 'ENG-F1', 'Landmark anthology spanning medieval, Renaissance, Romantic, Victorian, and modern works.', [['BK-2026-0016', 'good', 'available', 'English copy 1']]],
            ['The Elements of Style', 'William Strunk Jr.', '9780205309023', 'english', 'Pearson', 1999, 'ENG-F2', 'Essential guide to grammar, clarity, composition, and concise academic prose.', [['BK-2026-0017', 'good', 'available', 'English copy 1']]],
            ['A Glossary of Literary Terms', 'M. H. Abrams', '9781285465067', 'english', 'Cengage Learning', 2015, 'ENG-F3', 'Authoritative reference of critical concepts, poetic forms, and literary movements.', [['BK-2026-0039', 'good', 'available', 'English copy 1'], ['BK-2026-0040', 'good', 'available', 'English copy 2']]],
            ['English Grammar in Use', 'Raymond Murphy', '9781108457651', 'english', 'Cambridge University Press', 2019, 'ENG-F4', 'Self-study reference and practice book covering intermediate to advanced English grammar.', [['BK-2026-0041', 'good', 'available', 'English copy 1'], ['BK-2026-0042', 'good', 'available', 'English copy 2']]],
            ['Literary Theory: An Introduction', 'Terry Eagleton', '9780816654475', 'english', 'University of Minnesota Press', 2008, 'ENG-F5', 'Accessible survey of structuralism, post-structuralism, Marxism, and feminist criticism.', [['BK-2026-0043', 'good', 'available', 'English copy 1'], ['BK-2026-0044', 'good', 'available', 'English copy 2']]],
        ];

        $insBook = $pdo->prepare(
            'INSERT INTO books (title, author, isbn, category_id, publisher, publication_year, shelf_location, description, is_active)
             VALUES (:title, :author, :isbn, :cat_id, :pub, :year, :shelf, :descr, 1)'
        );
        $insCopy = $pdo->prepare(
            'INSERT IGNORE INTO book_copies (book_id, accession_number, condition_status, status, notes)
             VALUES (:book_id, :acc, :cond, :status, :notes)'
        );

        foreach ($seedBooks as $b) {
            [$title, $author, $isbn, $deptKey, $pub, $year, $shelf, $descr, $copies] = $b;
            if (!isset($existingIsbns[$isbn]) && isset($deptMap[$deptKey])) {
                $insBook->execute([
                    ':title'  => $title,
                    ':author' => $author,
                    ':isbn'   => $isbn,
                    ':cat_id' => $deptMap[$deptKey],
                    ':pub'    => $pub,
                    ':year'   => $year,
                    ':shelf'  => $shelf,
                    ':descr'  => $descr,
                ]);
                $newBookId = (int) $pdo->lastInsertId();
                foreach ($copies as $copy) {
                    $insCopy->execute([
                        ':book_id' => $newBookId,
                        ':acc'     => $copy[0],
                        ':cond'    => $copy[1],
                        ':status'  => $copy[2],
                        ':notes'   => $copy[3],
                    ]);
                }
            }
        }
    } catch (Throwable $e) {
        error_log('BookShelf schema check warning: ' . $e->getMessage());
    }
}

/**
 * Import database/library_management.sql if the target database does not exist yet.
 */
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
        ensure_app_schema_ready($pdo);
        return $pdo;
    } catch (PDOException $e) {
        $errorCode = (int) ($e->errorInfo[1] ?? $e->getCode());

        // If MySQL is reachable but database 'library_management' is not imported yet, offer safe one-click setup
        if ($errorCode === 1049) {
            $initError = null;
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'init_database') {
                $submitted = (string) ($_POST['csrf_token'] ?? '');
                $expected  = (string) ($_SESSION['csrf_token'] ?? '');
                if ($submitted !== '' && $expected !== '' && hash_equals($expected, $submitted)) {
                    $initError = initialize_database_from_sql();
                    if ($initError === null) {
                        header('Location: ' . (function_exists('url') ? url('setup.php') : 'setup.php'));
                        exit;
                    }
                } else {
                    $initError = 'Session verification failed. Please reload the page and try again.';
                }
            }

            if (empty($_SESSION['csrf_token'])) {
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            }
            $token = htmlspecialchars((string) $_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8');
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
                . '<p style="margin-top:1.25rem;font-size:0.9rem;color:#64748b;">Or import <code>database/library_management.sql</code> manually in <code>http://localhost/phpmyadmin</code> and refresh this page.</p>'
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
