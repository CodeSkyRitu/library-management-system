# Software Requirements Specification — BookShelf

## 1. Functional Requirements

### 1.1 First-Run Setup & Authentication
- **FR-01 (First-Run Admin Setup)**: When no administrator account exists in the `users` table, the system shall redirect visitors to `setup.php` to create the initial administrator account and lock `setup.php` immediately afterward.
- **FR-02 (Member Registration)**: Prospective Students and Teachers shall be able to self-register (`register.php`) by choosing their account type (`student` or `teacher`), selecting their academic department (`LAW`, `BBA`, `CSE`, `EEE`, `Sociology`, `English`), and entering full name, unique email, unique Student/Teacher ID, optional contact details, and a password of at least 8 characters.
- **FR-03 (Role-Wise Sign In / Sign Out)**: Registered users with `active` status shall authenticate via `login.php` using dedicated **Student**, **Teacher**, and **Staff / Admin** login tabs (`?type=student|teacher|staff`) with either their ID (`student_staff_id`) or email address and password, and sign out via CSRF-protected POST (`logout.php`). Suspended users or users attempting to sign in on the wrong portal tab shall be blocked with clear guidance.
- **FR-04 (Profile Management)**: Authenticated users shall be able to update their name, academic department, phone, address, and password (`profile.php`) after verifying their current password.

### 1.2 Role-Based Access Control (RBAC)
- **FR-05 (Role Enforcement)**: Every protected page and POST handler shall verify the logged-in user's role (`member`, `librarian`, or `admin`) on the server and redirect unauthorized requests.
- **FR-06 (Role-Specific Navigation & Dashboards)**: Members shall be routed to `member/dashboard.php`; Librarians and Administrators shall be routed to `staff/dashboard.php`, with Administrator-only menu items (`admin/*`) visible only to `admin`.

### 1.3 Catalogue & Physical Copy Management
- **FR-07 (Catalogue Search & Department Browse)**: Users shall search active books by keyword (title, author, ISBN, department/category), filter by department category (`LAW`, `BBA`, `CSE`, `EEE`, `Sociology`, `English`), and filter by availability (`catalog.php` and `index.php`).
- **FR-08 (Book Details & Copy Availability)**: Users shall view full bibliographic metadata and a copy-by-copy availability table (`book-details.php`).
- **FR-09 (Book CRUD & Deactivation)**: Librarians and Administrators shall add new books, create categories, edit existing book details, and deactivate/reactivate books (`staff/books.php`). Books with active loans cannot be deactivated.
- **FR-10 (Physical Copy Tracking)**: Librarians and Administrators shall add individual physical copies with unique accession numbers and update copy condition (`good`, `fair`, `damaged`) and availability (`available`, `maintenance`, `retired`) via `staff/book-copies.php`. Copies currently `on_loan` or `reserved` cannot have availability manually overridden.

### 1.4 Circulation (Loans, Returns, Renewals)
- **FR-11 (Issue Book Copy)**: Librarians and Administrators shall issue an `available` copy of an active book to an `active` member (`staff/loans.php`). The system shall prevent issuing copies that are already `on_loan`, `reserved`, `maintenance`, or `retired`, and shall block issuing if the member has reached `max_loans_per_member`.
- **FR-12 (Due Date Calculation)**: On issue, the system shall store `issue_date` and calculate `due_date = issue_date + loan_days` using `library_settings`.
- **FR-13 (Return Processing & Fine Assessment)**: Librarians and Administrators shall record returns with physical condition (`good`, `fair`, `damaged`). Damaged returns set copy status to `maintenance`; otherwise copy status returns to `available`. If `return_date > due_date`, an `unpaid` fine shall be created equal to `overdue_days * fine_per_day`.
- **FR-14 (Loan Renewal)**: Members (`member/loans.php`) and Staff (`staff/loans.php`) shall be able to renew an active loan if: (a) the loan is not overdue, (b) `renewal_count < max_renewals`, (c) no pending reservations exist for that book, and (d) the member has no unpaid fines.

### 1.5 Reservations
- **FR-15 (Place Reservation)**: Members shall be able to reserve a book (`book-details.php`) only when 0 physical copies are `available` and the member does not already hold an active loan or active reservation for that book.
- **FR-16 (Cancel Reservation)**: Members and Staff shall be able to cancel `pending` or `ready` reservations, releasing any held copy back to `available`.
- **FR-17 (Ready & Fulfill Workflow)**: Librarians and Administrators (`staff/reservations.php`) shall assign an `available` copy to a `pending` reservation (setting status to `ready` and `expires_at = NOW() + reservation_hold_days`), and later fulfill the `ready` reservation to issue the copy directly to the member. Expired holds are automatically released.

### 1.6 Member Management, Fines & Reports
- **FR-18 (Member Management)**: Librarians and Administrators (`staff/members.php`) shall register, edit (including Student/Teacher type and academic department), suspend, and reactivate member accounts.
- **FR-19 (Fine Management)**: Librarians and Administrators (`staff/fines.php`) shall review fines and mark `unpaid` fines as `paid` or `waived`. Members shall view their fine balance and accrued overdue estimates (`member/fines.php`).
- **FR-20 (Reports)**: Librarians and Administrators (`staff/reports.php`) shall view overdue loan reports, most borrowed titles, and category inventory summaries.

### 1.7 Administration
- **FR-21 (Librarian Management)**: Administrators (`admin/librarians.php`) shall create, edit, suspend, and reactivate librarian accounts.
- **FR-22 (Library Rules Configuration)**: Administrators (`admin/settings.php`) shall update library display name, loan length (days), max loans per member, renewal limit, daily fine rate, and reservation hold duration.
- **FR-23 (Audit Log)**: Administrators (`admin/audit-log.php`) shall view a filterable log of important user, circulation, fine, and configuration actions.

---

## 2. Non-Functional Requirements

- **NFR-01 (Technology Stack)**: Built strictly with HTML, CSS, JavaScript, Bootstrap 5, PHP 8+, and MySQL on XAMPP, requiring zero cloud services or runtime internet access.
- **NFR-02 (Security — Passwords & Sessions)**: Passwords shall be hashed with `password_hash(..., PASSWORD_DEFAULT)` and verified with `password_verify()`. Sessions shall regenerate IDs upon login and use `HttpOnly` and `SameSite=Lax` cookie attributes.
- **NFR-03 (Security — Injection & XSS Prevention)**: All SQL statements shall use PDO prepared statements with emulated prepares disabled. All dynamic HTML output shall be escaped via `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`.
- **NFR-04 (Security — CSRF Protection)**: Every state-changing POST form shall include and verify a session-bound CSRF token (`hash_equals`).
- **NFR-05 (Server-Side Validation & Error Handling)**: All inputs shall be validated server-side even when HTML5/JS validation is enabled. Database errors shall be logged internally (`error_log`) and never expose credentials or SQL traces to end users.
- **NFR-06 (Data Integrity)**: Multi-step circulation operations (issuing, returning, renewing, reservation holds) shall execute inside MySQL `InnoDB` transactions with row locking (`FOR UPDATE`) to prevent double-issuing.
- **NFR-07 (Usability & Accessibility)**: Responsive Bootstrap 5 layout usable on laptops and mobile devices; status indicators combine icons and text labels rather than relying on color alone; confirmation prompts protect destructive or state-changing actions.
