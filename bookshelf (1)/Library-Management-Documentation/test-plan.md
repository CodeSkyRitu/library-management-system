# Test Plan — BookShelf Library Management System

This test plan covers functional, validation, security, and role-based access test cases across all three user roles (**Member**, **Librarian**, and **Administrator**). Leave the **Actual Result / Status** column blank until your team executes the tests locally in XAMPP.

## 1. First-Run Setup & Authentication Tests

| ID | Scenario | Steps | Expected Result | Status |
| :--- | :--- | :--- | :--- | :--- |
| TC-01 | First-run admin setup | 1. Import `database/library_management.sql` with empty `users` table.<br>2. Open `http://localhost/Library-Management-System`. | System redirects to `setup.php`. Submitting valid form creates the initial Admin account (`member_type='staff'`) and redirects to `login.php?type=staff`. | Pending |
| TC-02 | Setup page auto-lock | 1. After TC-01, navigate directly to `setup.php`. | `setup.php` refuses access and redirects to `login.php` with an informational message. | Pending |
| TC-03 | Student & Teacher self-registration | 1. Open `register.php`.<br>2. Select Student or Teacher, pick a department (`LAW`, `BBA`, `CSE`, `EEE`, `Sociology`, `English`), and submit valid name, unique email, unique ID, and matching 8+ char password. | Account created with `member` role, chosen `member_type` & `department`, and `active` status; redirects to matching `login.php?type=...` tab. | Pending |
| TC-04 | Duplicate registration validation | 1. Submit `register.php` with an existing email or Student/Teacher ID. | Server rejects form and displays a clear duplicate error without crashing. | Pending |
| TC-05 | Role-wise login, ID login & suspended account | 1. Sign in via Student/Teacher/Staff tab using either ID or email.<br>2. Try signing in with wrong portal tab or wrong password.<br>3. Suspend a member as staff and try signing in. | Matching tab succeeds with either ID or email; wrong tab prompts user to switch tabs; wrong password shows generic error; suspended account is blocked. | Pending |

## 2. Role-Based Access Control & Security Tests

| ID | Role / Area | Steps | Expected Result | Status |
| :--- | :--- | :--- | :--- | :--- |
| TC-06 | Member accessing staff/admin pages | 1. Sign in as Member.<br>2. Visit `staff/dashboard.php` and `admin/settings.php` directly. | Access denied; redirected to `member/dashboard.php` with permission error alert. | Pending |
| TC-07 | Librarian accessing admin pages | 1. Sign in as Librarian.<br>2. Visit `admin/librarians.php` or `admin/settings.php`. | Access denied; redirected to `staff/dashboard.php` with permission error alert. | Pending |
| TC-08 | CSRF protection | 1. Remove or alter `csrf_token` in browser DevTools on any POST form.<br>2. Submit form. | Server rejects request (HTTP 403) and displays session verification error. | Pending |
| TC-09 | XSS escaping | 1. As Librarian, add a book or edit a profile using `<script>alert(1)</script>` in title or notes. | Script does not execute; text renders safely as plain escaped characters. | Pending |

## 3. Member Workflow Tests

| ID | Workflow | Steps | Expected Result | Status |
| :--- | :--- | :--- | :--- | :--- |
| TC-10 | Department & catalogue search | 1. Open `index.php` or `catalog.php`.<br>2. Click each department filter (`LAW`, `BBA`, `CSE`, `EEE`, `Sociology`, `English`), search by title/author/ISBN, and toggle "Available only". | Matching active books display with accurate available/total copy counts. | Pending |
| TC-11 | Place reservation (0 available) | 1. Open `book-details.php` for a title with 0 available copies (e.g., *Microelectronic Circuits* in `EEE` demo data).<br>2. Click **Place Reservation**. | Reservation created with status `pending`; appears on `member/reservations.php`. | Pending |
| TC-12 | Reservation blocked when copies available | 1. Open `book-details.php` for a title with available copies. | Reservation button is hidden; shelf availability message is shown instead. | Pending |
| TC-13 | Member loan self-renewal | 1. With an active, non-overdue loan and no pending reservations/fines, click **Renew** on `member/loans.php`. | `due_date` extends by configured `loan_days`; `renewal_count` increments by 1. | Pending |
| TC-14 | Renewal limit & overdue block | 1. Renew a loan up to `max_renewals`.<br>2. Attempt another renewal, or attempt renewal on an overdue loan. | Renew button replaced by reason label; server blocks ineligible renewal. | Pending |
| TC-15 | Update profile & password | 1. Open `profile.php`.<br>2. Update phone/address.<br>3. Change password with valid current password. | Profile updates persist; old password stops working and new password succeeds. | Pending |

## 4. Librarian Workflow Tests

| ID | Workflow | Steps | Expected Result | Status |
| :--- | :--- | :--- | :--- | :--- |
| TC-16 | Add book & physical copies | 1. Open `staff/books.php`, add a book with 2 initial copies.<br>2. Open `staff/book-copies.php` for that book and add 1 more copy. | Book appears in catalogue with 3 available copies and unique accession numbers. | Pending |
| TC-17 | Deactivate book protection | 1. Try deactivating a book with an active loan. | Server blocks deactivation and displays an error message. | Pending |
| TC-18 | Issue book & prevent double issue | 1. In `staff/loans.php`, issue Copy A to a member.<br>2. Confirm Copy A no longer appears in the available copies dropdown. | Loan created with `due_date`; Copy A status changes to `on_loan`. | Pending |
| TC-19 | Enforce max loans per member | 1. Issue books to a member up to `max_loans_per_member`.<br>2. Attempt to issue one more copy. | Server prevents issuing and shows configured loan limit message. | Pending |
| TC-20 | Return book & overdue fine | 1. For an overdue loan (test by setting `due_date` in the past in phpMyAdmin for verification), click **Return** in `staff/loans.php`. | Loan marked `returned`; copy returns to `available` (or `maintenance` if damaged); `unpaid` fine created at `days_overdue * fine_per_day`. | Pending |
| TC-21 | Reservation ready & fulfill | 1. On `staff/reservations.php`, select an available copy for a `pending` reservation and click **Mark Ready**.<br>2. Click **Issue to Member**. | Copy changes to `reserved`, then `on_loan`; reservation transitions `pending` -> `ready` -> `fulfilled`; loan record created. | Pending |
| TC-22 | Fine payment update | 1. Open `staff/fines.php`.<br>2. Click **Mark Paid** (or **Waive**) on an unpaid fine. | Fine status changes to `paid` (or `waived`) with timestamp and staff handler recorded. | Pending |
| TC-23 | Reports & member management | 1. Open `staff/reports.php`.<br>2. Suspend and reactivate a member in `staff/members.php`. | Reports show accurate counts; suspended member cannot sign in or borrow until reactivated. | Pending |

## 5. Administrator Workflow Tests

| ID | Workflow | Steps | Expected Result | Status |
| :--- | :--- | :--- | :--- | :--- |
| TC-24 | Create & manage librarian | 1. Open `admin/librarians.php`.<br>2. Create a librarian account, sign in with it, then suspend it. | Librarian can access `staff/*` while active and is blocked once suspended. | Pending |
| TC-25 | Update library rules | 1. Open `admin/settings.php`.<br>2. Change `loan_days`, `max_loans_per_member`, `max_renewals`, or `fine_per_day` and save. | New loans and renewals immediately use the updated rule values. | Pending |
| TC-26 | View audit log | 1. Open `admin/audit-log.php`.<br>2. Filter by action type (e.g., `settings_updated`, `loan_issued`). | Chronological audit entries appear with timestamp, user, action, target, and details. | Pending |
