# System Design — BookShelf Library Management System

## 1. Architectural Pattern

BookShelf uses a **modular three-tier web architecture** running on Apache + PHP + MySQL (XAMPP):

1. **Presentation Layer (HTML + Bootstrap 5 + CSS + JS)**:
   - Shared layout wrappers (`includes/header.php`, `includes/footer.php`) render responsive Bootstrap 5 navigation bars tailored to the user's role (`guest`, `member`, `librarian`, `admin`).
   - Local Bootstrap 5.3.3 and Bootstrap Icons 1.11.3 assets reside in `assets/vendor/` for 100% offline operation.
   - `assets/js/app.js` provides client-side Bootstrap validation, password-match checks, live table filtering, and a Bootstrap confirmation modal for critical actions.
2. **Application & Business Logic Layer (PHP)**:
   - Configuration (`config/database.php`, `config/app.php`) handles database connectivity, base URL detection, secure PHP session initialization, flash alerts, and CSRF token generation/verification.
   - Security & Access Control (`includes/auth.php`) handles authentication state, first-run initialization checks, role enforcement (`require_login()`, `require_role()`), and audit logging (`log_audit()`).
   - Domain Services (`includes/library_functions.php`) encapsulate transactional library workflows (`issue_book_copy()`, `return_book_copy()`, `renew_loan()`, `place_reservation()`, `mark_reservation_ready()`, `fulfill_reservation()`, `cancel_reservation()`, and `sync_overdue_and_expired_records()`).
3. **Data Persistence Layer (MySQL / InnoDB)**:
   - Normalized 10-table schema (`library_management`) with foreign keys, unique indexes, and transactional row locking (`SELECT ... FOR UPDATE`).

## 2. Folder Structure & Feature Mapping

| Path | Role / Responsibility |
| :--- | :--- |
| `config/database.php` | Local MySQL PDO connection settings and `get_db_connection()` |
| `config/app.php` | Session setup, `url()`, `e()`, `redirect()`, flash messages, CSRF helpers |
| `includes/auth.php` | `has_admin_account()`, `current_user()`, `require_login()`, `require_role()`, `log_audit()` |
| `includes/library_functions.php` | Loan, return, renewal, fine, reservation, overdue-sync, and badge helpers |
| `includes/header.php` / `footer.php` | Shared HTML shell, role-based navbar, flash display, local scripts |
| `assets/css/style.css` | Custom college library styling on top of Bootstrap 5 |
| `assets/js/app.js` | Form validation, password match check, confirmation modal, table filter |
| `assets/vendor/` | Offline Bootstrap CSS/JS and Bootstrap Icons font files |
| `database/library_management.sql` | Complete importable MySQL schema, reference seeds, and sample demo books |
| `index.php` | Public landing page with quick search and borrowing rules summary |
| `setup.php` | Safe first-run initial administrator setup (locks once admin exists) |
| `login.php`, `register.php`, `logout.php` | Authentication and member self-registration |
| `profile.php` | Contact details and password update for any logged-in user |
| `catalog.php`, `book-details.php` | Catalogue search, copy availability table, member reservation placement |
| `member/dashboard.php` | Member summary metrics, current loans, and active reservations |
| `member/loans.php` | Member current loans, self-renewal action, and borrowing history |
| `member/reservations.php` | Member reservation list and cancellation |
| `member/fines.php` | Member unpaid balance, accruing overdue estimates, and fine history |
| `staff/dashboard.php` | Staff summary metrics, overdue alerts, and reservation queue |
| `staff/books.php`, `staff/book-copies.php` | Book catalogue CRUD, categories, and individual physical copy tracking |
| `staff/members.php` | Member registration, profile editing, suspension, and reactivation |
| `staff/loans.php` | Circulation desk: issue copies, record returns, process renewals |
| `staff/reservations.php` | Mark reservations ready with held copy, fulfill pickups, cancel |
| `staff/fines.php` | Review fines and record paid or waived status |
| `staff/reports.php` | Overdue report, most borrowed books, and category inventory summary |
| `admin/librarians.php` | Admin-only creation, editing, and suspension of librarian accounts |
| `admin/settings.php` | Admin-only configuration of loan days, limits, renewals, and fine rate |
| `admin/audit-log.php` | Admin-only chronological audit trail viewer |

## 3. Core Request & Data Flow

1. **Page Request**: Browser requests a PHP page (for example `staff/loans.php`).
2. **Initialization & Guard**: Page loads `config/app.php`, `includes/auth.php`, and `includes/library_functions.php`. It verifies `ensure_system_initialized($pdo)` and runs `require_role(['librarian', 'admin'])`.
3. **State Synchronization**: `sync_overdue_and_expired_records($pdo)` updates any past-due `active` loans to `overdue` and expires unclaimed `ready` reservations past `expires_at`, releasing held copies back to `available`.
4. **Form Submission (POST)**:
   - `verify_csrf_token()` validates the hidden `csrf_token`.
   - Server-side validation checks types, ranges, and foreign key existence.
   - Transactional business logic acquires row locks (`FOR UPDATE`), mutates `loans`, `book_copies`, `reservations`, or `fines`, writes an `audit_logs` record, and commits.
   - Post/Redirect/Get (PRG) sets a flash message (`set_flash()`) and redirects so browser refreshes do not duplicate transactions.
