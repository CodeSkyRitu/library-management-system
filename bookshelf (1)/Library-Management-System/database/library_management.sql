-- ============================================================================
-- BookShelf Library Management System
-- Database Schema & Local Demonstration Catalogue Data
-- Target DBMS: MySQL 8.0+ / MariaDB 10.4+ (XAMPP Standard)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `library_management`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `library_management`;

-- ----------------------------------------------------------------------------
-- 1. Roles Table
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `roles` (
  `id` TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(30) NOT NULL,
  `description` VARCHAR(150) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Users Table (Students, Teachers, Librarians, Administrators)
-- Note: No user accounts are seeded. The initial Administrator account is
-- created securely via setup.php on first run.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id` TINYINT UNSIGNED NOT NULL,
  `member_type` ENUM('student', 'teacher', 'staff') NOT NULL DEFAULT 'student',
  `department` VARCHAR(80) NULL DEFAULT NULL,
  `auth_provider` ENUM('local', 'gmail') NOT NULL DEFAULT 'local',
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `student_staff_id` VARCHAR(50) NOT NULL,
  `phone` VARCHAR(30) NULL DEFAULT NULL,
  `address` VARCHAR(255) NULL DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `status` ENUM('active', 'suspended') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_student_staff_id` (`student_staff_id`),
  KEY `idx_users_role_status` (`role_id`, `status`),
  KEY `idx_users_type_dept` (`member_type`, `department`),
  CONSTRAINT `fk_users_role`
    FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Categories Table (Department-Wise Categories)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `description` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Books Table (Bibliographic Records)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `books` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(200) NOT NULL,
  `author` VARCHAR(150) NOT NULL,
  `isbn` VARCHAR(20) NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `publisher` VARCHAR(120) NULL DEFAULT NULL,
  `publication_year` SMALLINT UNSIGNED NULL DEFAULT NULL,
  `shelf_location` VARCHAR(60) NULL DEFAULT NULL,
  `description` TEXT NULL DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_books_isbn` (`isbn`),
  KEY `idx_books_title` (`title`),
  KEY `idx_books_author` (`author`),
  KEY `idx_books_category_active` (`category_id`, `is_active`),
  CONSTRAINT `fk_books_category`
    FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Book Copies Table (Individual Physical Copies)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `book_copies` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `book_id` INT UNSIGNED NOT NULL,
  `accession_number` VARCHAR(40) NOT NULL,
  `condition_status` ENUM('good', 'fair', 'damaged') NOT NULL DEFAULT 'good',
  `status` ENUM('available', 'on_loan', 'reserved', 'maintenance', 'retired') NOT NULL DEFAULT 'available',
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_book_copies_accession` (`accession_number`),
  KEY `idx_book_copies_book_status` (`book_id`, `status`),
  CONSTRAINT `fk_book_copies_book`
    FOREIGN KEY (`book_id`) REFERENCES `books` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Loans Table (Borrowing Transactions)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `loans` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `copy_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `issued_by` INT UNSIGNED NOT NULL,
  `returned_to` INT UNSIGNED NULL DEFAULT NULL,
  `issue_date` DATE NOT NULL,
  `due_date` DATE NOT NULL,
  `return_date` DATE NULL DEFAULT NULL,
  `renewal_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('active', 'overdue', 'returned') NOT NULL DEFAULT 'active',
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_loans_user_status` (`user_id`, `status`),
  KEY `idx_loans_copy_status` (`copy_id`, `status`),
  KEY `idx_loans_due_date` (`due_date`),
  CONSTRAINT `fk_loans_copy`
    FOREIGN KEY (`copy_id`) REFERENCES `book_copies` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_loans_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_loans_issued_by`
    FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_loans_returned_to`
    FOREIGN KEY (`returned_to`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Reservations Table
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `reservations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `book_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `copy_id` INT UNSIGNED NULL DEFAULT NULL,
  `status` ENUM('pending', 'ready', 'fulfilled', 'cancelled', 'expired') NOT NULL DEFAULT 'pending',
  `reserved_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ready_at` DATETIME NULL DEFAULT NULL,
  `expires_at` DATETIME NULL DEFAULT NULL,
  `fulfilled_at` DATETIME NULL DEFAULT NULL,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_reservations_book_status` (`book_id`, `status`),
  KEY `idx_reservations_user_status` (`user_id`, `status`),
  CONSTRAINT `fk_reservations_book`
    FOREIGN KEY (`book_id`) REFERENCES `books` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_reservations_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_reservations_copy`
    FOREIGN KEY (`copy_id`) REFERENCES `book_copies` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Fines Table
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `fines` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `loan_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('unpaid', 'paid', 'waived') NOT NULL DEFAULT 'unpaid',
  `assessed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `paid_at` DATETIME NULL DEFAULT NULL,
  `handled_by` INT UNSIGNED NULL DEFAULT NULL,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fines_loan` (`loan_id`),
  KEY `idx_fines_user_status` (`user_id`, `status`),
  CONSTRAINT `fk_fines_loan`
    FOREIGN KEY (`loan_id`) REFERENCES `loans` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_fines_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_fines_handled_by`
    FOREIGN KEY (`handled_by`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. Library Settings Table (Single-Row Configuration)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `library_settings` (
  `id` TINYINT UNSIGNED NOT NULL,
  `library_name` VARCHAR(120) NOT NULL DEFAULT 'BookShelf College Library',
  `loan_days` TINYINT UNSIGNED NOT NULL DEFAULT 14,
  `max_loans_per_member` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `max_renewals` TINYINT UNSIGNED NOT NULL DEFAULT 2,
  `fine_per_day` DECIMAL(6,2) NOT NULL DEFAULT 1.00,
  `reservation_hold_days` TINYINT UNSIGNED NOT NULL DEFAULT 3,
  `updated_by` INT UNSIGNED NULL DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_settings_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. Audit Logs Table
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL DEFAULT NULL,
  `action` VARCHAR(80) NOT NULL,
  `target_type` VARCHAR(50) NOT NULL,
  `target_id` INT UNSIGNED NULL DEFAULT NULL,
  `details` TEXT NULL DEFAULT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_created_at` (`created_at`),
  CONSTRAINT `fk_audit_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. Password Resets Table (Gmail-Style 6-Digit Verification & Expiry)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `password_resets` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Required Reference Seed Data
-- ============================================================================

INSERT INTO `roles` (`id`, `name`, `description`) VALUES
  (1, 'member', 'Student or teacher library member who can search books, borrow copies, renew loans, and place reservations.'),
  (2, 'librarian', 'Library staff who manage catalogue records, copies, members, loans, reservations, and fines.'),
  (3, 'admin', 'System administrator with full librarian permissions plus staff management, rules, and audit logs.')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

INSERT INTO `library_settings`
  (`id`, `library_name`, `loan_days`, `max_loans_per_member`, `max_renewals`, `fine_per_day`, `reservation_hold_days`)
VALUES
  (1, 'BookShelf College Library', 14, 5, 2, 1.00, 3)
ON DUPLICATE KEY UPDATE `id` = VALUES(`id`);

-- ============================================================================
-- Department-Wise Categories (LAW, BBA, CSE, EEE, Sociology, English)
-- ============================================================================

INSERT INTO `categories` (`id`, `name`, `description`) VALUES
  (1, 'LAW', 'Constitutional law, jurisprudence, criminal law, contract law, and legal research.'),
  (2, 'BBA', 'Business administration, accounting, finance, marketing, and organizational management.'),
  (3, 'CSE', 'Computer science and engineering, algorithms, software engineering, and database systems.'),
  (4, 'EEE', 'Electrical and electronic engineering, circuits, power systems, and signal processing.'),
  (5, 'Sociology', 'Social theory, research methods, demography, and cultural studies.'),
  (6, 'English', 'English literature, linguistics, academic writing, and literary criticism.')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- ============================================================================
-- Local Demonstration Data (Sample Books & Physical Copies Across All 6 Departments)
-- Clear or replace these rows before production use. No user accounts seeded.
-- ============================================================================

INSERT IGNORE INTO `books`
  (`id`, `title`, `author`, `isbn`, `category_id`, `publisher`, `publication_year`, `shelf_location`, `description`, `is_active`)
VALUES
  -- LAW Department (5 titles)
  (1, 'Constitutional Law: Principles and Cases', 'Erwin Chemerinsky', '9781543838466', 1, 'Aspen Publishing', 2022, 'LAW-A1', 'Covers constitutional interpretation, judicial review, separation of powers, and civil liberties.', 1),
  (2, 'Anson''s Law of Contract', 'Jack Beatson', '9780198829973', 1, 'Oxford University Press', 2020, 'LAW-A2', 'Comprehensive reference on contract formation, consideration, misrepresentation, and remedies.', 1),
  (14, 'Smith, Hogan, and Ormerod''s Criminal Law', 'David Ormerod', '9780198849704', 1, 'Oxford University Press', 2021, 'LAW-A3', 'Authoritative text on criminal liability, mens rea, defenses, and statutory offenses.', 1),
  (15, 'Winfield and Jolowicz on Tort', 'W. E. Peel', '9780414075108', 1, 'Sweet & Maxwell', 2020, 'LAW-A4', 'Detailed study of negligence, nuisance, defamation, and strict tort liability.', 1),
  (16, 'Jurisprudence and Legal Theory', 'Wayne Morrison', '9781859411346', 1, 'Cavendish Publishing', 2018, 'LAW-A5', 'Explores natural law, legal positivism, realism, and contemporary theories of justice.', 1),

  -- BBA Department (5 titles)
  (3, 'Principles of Marketing', 'Philip Kotler', '9780135766590', 2, 'Pearson', 2021, 'BBA-B1', 'Covers consumer behavior, market segmentation, branding, and digital marketing strategy.', 1),
  (4, 'Financial Accounting: Tools for Business Decision-Making', 'Paul D. Kimmel', '9781119791089', 2, 'Wiley', 2022, 'BBA-B2', 'Practical guide to balance sheets, income statements, cash flows, and ratio analysis.', 1),
  (17, 'Corporate Finance', 'Stephen A. Ross', '9781260013900', 2, 'McGraw-Hill', 2022, 'BBA-B3', 'Capital budgeting, valuation, risk and return, capital structure, and dividend policy.', 1),
  (18, 'Organizational Behavior', 'Stephen P. Robbins', '9780134729329', 2, 'Pearson', 2019, 'BBA-B4', 'Leadership, motivation, team dynamics, organizational culture, and change management.', 1),
  (19, 'Principles of Economics', 'N. Gregory Mankiw', '9780357038314', 2, 'Cengage Learning', 2021, 'BBA-B5', 'Microeconomic and macroeconomic foundations for business and policy analysis.', 1),

  -- CSE Department (5 titles)
  (5, 'Clean Code: A Handbook of Agile Software Craftsmanship', 'Robert C. Martin', '9780132350884', 3, 'Prentice Hall', 2008, 'CSE-C1', 'Practical software engineering techniques for writing readable, testable, maintainable code.', 1),
  (6, 'Database System Concepts', 'Abraham Silberschatz', '9780078022159', 3, 'McGraw-Hill', 2019, 'CSE-C2', 'Relational algebra, SQL, ER modeling, normalization, indexing, and ACID transactions.', 1),
  (7, 'Designing Data-Intensive Applications', 'Martin Kleppmann', '9781449373320', 3, 'O''Reilly Media', 2017, 'CSE-C3', 'Architecture patterns for reliable, scalable, and maintainable distributed data systems.', 1),
  (20, 'Introduction to Algorithms', 'Thomas H. Cormen', '9780262046305', 3, 'MIT Press', 2022, 'CSE-C4', 'Comprehensive coverage of sorting, graph algorithms, dynamic programming, and NP-completeness.', 1),
  (21, 'Operating System Concepts', 'Abraham Silberschatz', '9781119800361', 3, 'Wiley', 2021, 'CSE-C5', 'Process scheduling, deadlocks, memory management, virtual memory, and file systems.', 1),

  -- EEE Department (5 titles)
  (8, 'Fundamentals of Electric Circuits', 'Charles K. Alexander', '9781260226409', 4, 'McGraw-Hill', 2021, 'EEE-D1', 'DC and AC circuit analysis, network theorems, phasors, and operational amplifiers.', 1),
  (9, 'Microelectronic Circuits', 'Adel S. Sedra', '9780190853464', 4, 'Oxford University Press', 2020, 'EEE-D2', 'Semiconductor physics, diodes, BJT and MOSFET amplifiers, and frequency response.', 1),
  (22, 'Signals and Systems', 'Alan V. Oppenheim', '9780138147570', 4, 'Pearson', 2014, 'EEE-D3', 'Continuous and discrete-time LTI systems, Fourier analysis, Laplace, and Z-transforms.', 1),
  (23, 'Power System Analysis and Design', 'J. Duncan Glover', '9781305632134', 4, 'Cengage Learning', 2017, 'EEE-D4', 'Transmission lines, power flow, symmetrical faults, and power system stability.', 1),
  (24, 'Digital Design: With an Introduction to Verilog HDL', 'M. Morris Mano', '9780134549897', 4, 'Pearson', 2018, 'EEE-D5', 'Boolean algebra, combinational and sequential logic circuits, registers, and HDL design.', 1),

  -- Sociology Department (5 titles)
  (10, 'Sociology: A Global Introduction', 'John J. Macionis', '9781292140117', 5, 'Pearson', 2018, 'SOC-E1', 'Foundational sociological perspectives, culture, social stratification, and institutions.', 1),
  (11, 'Social Research Methods', 'Alan Bryman', '9780199689453', 5, 'Oxford University Press', 2016, 'SOC-E2', 'Qualitative and quantitative research design, surveys, interviews, and data analysis.', 1),
  (25, 'Sociological Theory', 'George Ritzer', '9781506336671', 5, 'SAGE Publications', 2018, 'SOC-E3', 'Classical and contemporary sociological theorists from Durkheim and Marx to modern thinkers.', 1),
  (26, 'The Sociological Imagination', 'C. Wright Mills', '9780195133738', 5, 'Oxford University Press', 2000, 'SOC-E4', 'Classic examination of the relationship between personal biography, history, and social structure.', 1),
  (27, 'Economy and Society', 'Max Weber', '9780520035003', 5, 'University of California Press', 1978, 'SOC-E5', 'Foundational treatise on social action, bureaucracy, authority, and economic sociology.', 1),

  -- English Department (5 titles)
  (12, 'The Norton Anthology of English Literature', 'Stephen Greenblatt', '9780393603132', 6, 'W. W. Norton', 2018, 'ENG-F1', 'Landmark anthology spanning medieval, Renaissance, Romantic, Victorian, and modern works.', 1),
  (13, 'The Elements of Style', 'William Strunk Jr.', '9780205309023', 6, 'Pearson', 1999, 'ENG-F2', 'Essential guide to grammar, clarity, composition, and concise academic prose.', 1),
  (28, 'A Glossary of Literary Terms', 'M. H. Abrams', '9781285465067', 6, 'Cengage Learning', 2015, 'ENG-F3', 'Authoritative reference of critical concepts, poetic forms, and literary movements.', 1),
  (29, 'English Grammar in Use', 'Raymond Murphy', '9781108457651', 6, 'Cambridge University Press', 2019, 'ENG-F4', 'Self-study reference and practice book covering intermediate to advanced English grammar.', 1),
  (30, 'Literary Theory: An Introduction', 'Terry Eagleton', '9780816654475', 6, 'University of Minnesota Press', 2008, 'ENG-F5', 'Accessible survey of structuralism, post-structuralism, Marxism, and feminist criticism.', 1);

INSERT IGNORE INTO `book_copies`
  (`book_id`, `accession_number`, `condition_status`, `status`, `notes`)
VALUES
  (1, 'BK-2026-0001', 'good', 'available', 'LAW copy 1'),
  (1, 'BK-2026-0002', 'good', 'available', 'LAW copy 2'),
  (2, 'BK-2026-0003', 'good', 'available', 'LAW copy 1'),
  (3, 'BK-2026-0004', 'good', 'available', 'BBA copy 1'),
  (3, 'BK-2026-0005', 'fair', 'available', 'BBA copy 2'),
  (4, 'BK-2026-0006', 'good', 'available', 'BBA copy 1'),
  (5, 'BK-2026-0007', 'good', 'available', 'CSE copy 1'),
  (5, 'BK-2026-0008', 'good', 'available', 'CSE copy 2'),
  (6, 'BK-2026-0009', 'good', 'available', 'CSE copy 1'),
  (7, 'BK-2026-0010', 'fair', 'maintenance', 'Temporarily in binding repair (allows testing reservations when 0 copies are available)'),
  (8, 'BK-2026-0011', 'good', 'available', 'EEE copy 1'),
  (8, 'BK-2026-0012', 'good', 'available', 'EEE copy 2'),
  (9, 'BK-2026-0013', 'good', 'available', 'EEE copy 1'),
  (10, 'BK-2026-0014', 'good', 'available', 'Sociology copy 1'),
  (11, 'BK-2026-0015', 'good', 'available', 'Sociology copy 1'),
  (12, 'BK-2026-0016', 'good', 'available', 'English copy 1'),
  (13, 'BK-2026-0017', 'good', 'available', 'English copy 1'),
  (14, 'BK-2026-0018', 'good', 'available', 'LAW copy 1'),
  (14, 'BK-2026-0019', 'good', 'available', 'LAW copy 2'),
  (15, 'BK-2026-0020', 'good', 'available', 'LAW copy 1'),
  (16, 'BK-2026-0021', 'fair', 'maintenance', 'Rebinding in progress (allows testing LAW reservations)'),
  (17, 'BK-2026-0022', 'good', 'available', 'BBA copy 1'),
  (17, 'BK-2026-0023', 'good', 'available', 'BBA copy 2'),
  (18, 'BK-2026-0024', 'good', 'available', 'BBA copy 1'),
  (19, 'BK-2026-0025', 'good', 'available', 'BBA copy 1'),
  (19, 'BK-2026-0026', 'good', 'available', 'BBA copy 2'),
  (20, 'BK-2026-0027', 'good', 'available', 'CSE copy 1'),
  (20, 'BK-2026-0028', 'good', 'available', 'CSE copy 2'),
  (21, 'BK-2026-0029', 'good', 'available', 'CSE copy 1'),
  (22, 'BK-2026-0030', 'good', 'available', 'EEE copy 1'),
  (22, 'BK-2026-0031', 'good', 'available', 'EEE copy 2'),
  (23, 'BK-2026-0032', 'good', 'available', 'EEE copy 1'),
  (24, 'BK-2026-0033', 'good', 'available', 'EEE copy 1'),
  (24, 'BK-2026-0034', 'fair', 'available', 'EEE copy 2'),
  (25, 'BK-2026-0035', 'good', 'available', 'Sociology copy 1'),
  (25, 'BK-2026-0036', 'good', 'available', 'Sociology copy 2'),
  (26, 'BK-2026-0037', 'good', 'available', 'Sociology copy 1'),
  (27, 'BK-2026-0038', 'good', 'available', 'Sociology copy 1'),
  (28, 'BK-2026-0039', 'good', 'available', 'English copy 1'),
  (28, 'BK-2026-0040', 'good', 'available', 'English copy 2'),
  (29, 'BK-2026-0041', 'good', 'available', 'English copy 1'),
  (29, 'BK-2026-0042', 'good', 'available', 'English copy 2'),
  (30, 'BK-2026-0043', 'good', 'available', 'English copy 1'),
  (30, 'BK-2026-0044', 'good', 'available', 'English copy 2');
