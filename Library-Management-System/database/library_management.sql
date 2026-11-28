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
-- 2. Users Table (Members, Librarians, Administrators)
-- Note: No user accounts are seeded. The initial Administrator account is
-- created securely via setup.php on first run.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id` TINYINT UNSIGNED NOT NULL,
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
  CONSTRAINT `fk_users_role`
    FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Categories Table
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

-- ============================================================================
-- Required Reference Seed Data
-- ============================================================================

INSERT INTO `roles` (`id`, `name`, `description`) VALUES
  (1, 'member', 'Library member who can search books, borrow copies, renew loans, and place reservations.'),
  (2, 'librarian', 'Library staff who manage catalogue records, copies, members, loans, reservations, and fines.'),
  (3, 'admin', 'System administrator with full librarian permissions plus staff management, rules, and audit logs.')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

INSERT INTO `library_settings`
  (`id`, `library_name`, `loan_days`, `max_loans_per_member`, `max_renewals`, `fine_per_day`, `reservation_hold_days`)
VALUES
  (1, 'BookShelf College Library', 14, 5, 2, 1.00, 3)
ON DUPLICATE KEY UPDATE `id` = VALUES(`id`);

-- ============================================================================
-- Local Demonstration Data (Sample Categories, Books & Physical Copies Only)
-- Clear or replace these rows before production use. No user accounts seeded.
-- ============================================================================

INSERT INTO `categories` (`id`, `name`, `description`) VALUES
  (1, 'Computer Science', 'Programming, software engineering, algorithms, and systems architecture.'),
  (2, 'Database Systems', 'Relational databases, SQL, data modeling, and transaction management.'),
  (3, 'Mathematics', 'Discrete mathematics, linear algebra, probability, and calculus.'),
  (4, 'Physics & Engineering', 'Applied physics, electronics, and foundational engineering texts.'),
  (5, 'Literature & Writing', 'Academic writing, classic literature, and critical essays.'),
  (6, 'Business & Economics', 'Management principles, microeconomics, and organizational strategy.');

INSERT INTO `books`
  (`id`, `title`, `author`, `isbn`, `category_id`, `publisher`, `publication_year`, `shelf_location`, `description`, `is_active`)
VALUES
  (1, 'Clean Code: A Handbook of Agile Software Craftsmanship', 'Robert C. Martin', '9780132350884', 1, 'Prentice Hall', 2008, 'CS-A1', 'Local demonstration book covering practical software readability, refactoring, and clean architecture.', 1),
  (2, 'Introduction to Algorithms', 'Thomas H. Cormen', '9780262046305', 1, 'MIT Press', 2022, 'CS-A2', 'Local demonstration textbook covering fundamental data structures, graph algorithms, and complexity analysis.', 1),
  (3, 'Database System Concepts', 'Abraham Silberschatz', '9780078022159', 2, 'McGraw-Hill', 2019, 'DB-B1', 'Local demonstration book covering relational algebra, SQL, normalization, and ACID transactions.', 1),
  (4, 'Designing Data-Intensive Applications', 'Martin Kleppmann', '9781449373320', 2, 'O''Reilly Media', 2017, 'DB-B2', 'Local demonstration reference on reliable, scalable, and maintainable data systems.', 1),
  (5, 'Discrete Mathematics and Its Applications', 'Kenneth H. Rosen', '9781259676512', 3, 'McGraw-Hill', 2018, 'MA-C1', 'Local demonstration textbook covering logic, proofs, combinatorics, and graph theory.', 1),
  (6, 'Linear Algebra Done Right', 'Sheldon Axler', '9783031410253', 3, 'Springer', 2024, 'MA-C2', 'Local demonstration textbook focusing on vector spaces, linear maps, and eigenvalues.', 1),
  (7, 'The Elements of Style', 'William Strunk Jr.', '9780205309023', 5, 'Pearson', 1999, 'LT-D1', 'Local demonstration guide to clear, concise academic and technical writing.', 1),
  (8, 'Software Engineering: A Practitioner''s Approach', 'Roger S. Pressman', '9780078022128', 1, 'McGraw-Hill', 2019, 'CS-A3', 'Local demonstration textbook on SDLC, requirements analysis, design, and software testing.', 1);

INSERT INTO `book_copies`
  (`book_id`, `accession_number`, `condition_status`, `status`, `notes`)
VALUES
  (1, 'BK-2026-0001', 'good', 'available', 'Demo copy 1'),
  (1, 'BK-2026-0002', 'good', 'available', 'Demo copy 2'),
  (2, 'BK-2026-0003', 'good', 'available', 'Demo copy 1'),
  (2, 'BK-2026-0004', 'fair', 'available', 'Demo copy 2'),
  (3, 'BK-2026-0005', 'good', 'available', 'Demo copy 1'),
  (3, 'BK-2026-0006', 'good', 'available', 'Demo copy 2'),
  (4, 'BK-2026-0007', 'fair', 'maintenance', 'Temporarily in binding repair (allows testing reservations when 0 copies are available)'),
  (5, 'BK-2026-0008', 'good', 'available', 'Demo copy 1'),
  (5, 'BK-2026-0009', 'good', 'available', 'Demo copy 2'),
  (6, 'BK-2026-0010', 'good', 'available', 'Demo copy 1'),
  (7, 'BK-2026-0011', 'good', 'available', 'Demo copy 1'),
  (8, 'BK-2026-0012', 'good', 'available', 'Demo copy 1'),
  (8, 'BK-2026-0013', 'good', 'available', 'Demo copy 2');


-- Shared session storage for stateless Vercel container instances.
CREATE TABLE IF NOT EXISTS `app_sessions` (
  `session_id` VARCHAR(128) NOT NULL,
  `session_data` MEDIUMBLOB NOT NULL,
  `last_activity` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`session_id`),
  KEY `idx_app_sessions_last_activity` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
