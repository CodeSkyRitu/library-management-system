# Presentation Outline — BookShelf (7–10 Minutes)

## 1. Timing & Section Breakdown

| Time | Segment | Speaker Focus | Key Points to Cover |
| :--- | :--- | :--- | :--- |
| **0:00 – 1:15** | **Introduction & Problem** | Speaker 1 | Introduce BookShelf; explain issues with manual library ledgers (copy tracking errors, slow fine calculations, no member self-service, lack of role separation). |
| **1:15 – 2:30** | **Tech Stack & Architecture** | Speaker 2 | Explain the 3-tier XAMPP stack (Bootstrap 5 + JS frontend, modular PHP backend with PDO, MySQL `library_management` 10-table schema) and offline readiness. |
| **2:30 – 4:15** | **Database & Security Design** | Speaker 3 | Show the ER diagram (`database-design.md`): `books` vs. `book_copies`, `loans`, `reservations`, `fines`, `audit_logs`. Highlight prepared statements, `password_hash()`, RBAC guards, CSRF tokens, and first-run `setup.php`. |
| **4:15 – 7:45** | **Live System Demo** | Speakers 4 & 5 | Walk through Member, Librarian, and Administrator workflows live on `http://localhost/Library-Management-System` (sequence below). |
| **7:45 – 9:00** | **Testing, Limitations & Future Work** | Speaker 6 | Summarize test plan coverage across roles, single-library scope, and potential enhancements (email reminders, barcode scanner input). |

## 2. Live Demo Sequence (3.5 Minutes)

1. **Catalogue & Member View (1 min)**:
   - Open `catalog.php`, search for a book, and open `book-details.php` to show individual physical copy tracking (`BK-2026-0001`, etc.).
   - Open *Designing Data-Intensive Applications* (0 available copies in demo data), sign in as a Member, and click **Place Reservation**.
   - Visit `member/dashboard.php` and `member/loans.php` to show due dates and loan renewal.
2. **Librarian Circulation & Fine Workflow (1.5 min)**:
   - Sign in as a Librarian (`staff/dashboard.php`) and point out dashboard counts and overdue alerts.
   - Open `staff/loans.php`: issue an available copy to the member, then show that the issued copy is no longer selectable for double-issuing.
   - Record a return and show how overdue fines are automatically calculated and displayed in `staff/fines.php` (mark fine as **Paid**).
   - Open `staff/reservations.php` to show how a pending reservation is marked **Ready** and fulfilled.
3. **Administrator Oversight (1 min)**:
   - Sign in as Administrator: open `admin/settings.php` to show configurable loan days, max loans, renewal limit, and daily fine rate.
   - Open `admin/librarians.php` briefly, then finish on `admin/audit-log.php` showing the live trail of actions performed during the demo!

## 3. Suggested Speaker Transitions

- **Speaker 1 -> Speaker 2**: *"To solve those manual record-keeping bottlenecks without paid cloud dependencies, we designed a lightweight three-tier architecture running locally on XAMPP—[Speaker 2] will walk through the stack and modules."*
- **Speaker 2 -> Speaker 3**: *"Behind those PHP modules sits our normalized MySQL database and security layer. [Speaker 3] will explain how we separate bibliographic titles from physical copies and protect every transaction."*
- **Speaker 3 -> Speaker 4**: *"Now that we have covered the schema and security rules, let's see BookShelf in action, starting from the member experience."*
- **Speaker 4 -> Speaker 5**: *"Once a member searches or reserves a book, the circulation desk takes over—[Speaker 5] will demonstrate the Librarian and Administrator dashboards."*
- **Speaker 5 -> Speaker 6**: *"To verify all three roles behave consistently under edge cases, we built a structured test plan—[Speaker 6] will wrap up with our testing approach and scope."*

## 4. Likely Teacher Questions & Clear Answers

1. **Q: Why did you separate `books` and `book_copies` into two tables?**
   - *Answer*: A single title (one ISBN) can have multiple physical copies on the shelf. Separating `books` (title, author, ISBN) from `book_copies` (unique `accession_number`, `condition_status`, `status`) lets the library lend Copy 1 while Copy 2 remains available or goes into maintenance, preventing inaccurate stock counts.

2. **Q: How do you prevent two librarians from issuing the same physical copy at the same time?**
   - *Answer*: Inside `issue_book_copy()` in `includes/library_functions.php`, we wrap the operation in a PDO database transaction (`beginTransaction()`) and lock the target `book_copies` row using `SELECT ... FOR UPDATE`. The system verifies `status = 'available'` before creating the loan and updating the copy to `on_loan`.

3. **Q: Why is there no default admin password in `library_management.sql`?**
   - *Answer*: Hardcoding shared or default admin passwords in SQL files is an insecure practice. Instead, `setup.php` detects when no `admin` exists in `users`, allows the installer to create the initial administrator with `password_hash()`, and permanently locks itself once an administrator record exists.

4. **Q: How do you protect against SQL Injection, XSS, and CSRF?**
   - *Answer*: Every query uses PDO prepared statements with `PDO::ATTR_EMULATE_PREPARES => false`. All output is escaped with `htmlspecialchars()` via our `e()` helper. Every state-changing POST form includes a session-bound token (`csrf_field()`) validated server-side with `hash_equals()` in `verify_csrf_token()`.

5. **Q: What happens when a member tries to renew an overdue book or a book someone else reserved?**
   - *Answer*: Both `member/loans.php` and `renew_loan()` enforce the same server-side rules: overdue loans, loans at `max_renewals`, loans for books with `pending` reservations, and members with `unpaid` fines are blocked from renewal and shown a clear explanation.

6. **Q: How are overdue fines calculated?**
   - *Answer*: While an overdue book is still out, `calculate_estimated_fine()` displays the accruing balance dynamically using `days_overdue * library_settings.fine_per_day`. When the librarian records the return in `return_book_copy()`, the final fine is persisted in the `fines` table as `unpaid` so staff can later mark it `paid` or `waived`.
