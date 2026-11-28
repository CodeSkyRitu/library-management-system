# Project Overview — BookShelf Library Management System

## 1. Problem Statement

A college or departmental library relying on paper ledgers or disconnected spreadsheets faces recurring operational challenges:

- **Inaccurate copy availability**: Staff cannot quickly verify whether a specific physical copy is on the shelf, checked out, held for a reservation, or undergoing repair.
- **Manual overdue & fine tracking**: Calculating due dates, identifying overdue loans, and computing daily fines by hand is slow and error-prone.
- **No self-service visibility for members**: Students and faculty cannot search the catalogue remotely, check their due dates, renew eligible loans, or reserve unavailable titles.
- **Lack of access control and accountability**: Paper logs provide no role separation between members, librarians, and administrators, and leave no reliable audit trail for administrative changes.

## 2. Proposed Solution

**BookShelf** is a web-based, single-library management system developed using **HTML, CSS, JavaScript, Bootstrap 5, PHP, and MySQL** and designed to run locally on **XAMPP**. It replaces manual record-keeping with a centralized relational database (`library_management`) and role-based web dashboards for Members, Librarians, and Administrators.

## 3. Objectives

1. **Centralize catalogue and physical copy tracking** so every book title is linked to uniquely barcoded physical copies (`book_copies.accession_number`).
2. **Automate circulation workflows** including issuing books, enforcing loan limits, recording returns, processing eligible renewals, and calculating overdue fines using configurable daily rates.
3. **Provide member self-service** for searching books, viewing copy availability, placing reservations on unavailable titles, monitoring loans/fines, and renewing eligible loans.
4. **Enforce security and role-based access control (RBAC)** using PHP sessions, server-side role guards, PDO prepared statements, `password_hash()` / `password_verify()`, and CSRF token verification.
5. **Maintain administrative oversight** through configurable library rules (`library_settings`), librarian account management, and a chronological audit log (`audit_logs`).

## 4. Scope

### Included in Scope (Single-Library System)
- First-run administrator setup (`setup.php`) with no hard-coded admin passwords.
- Member self-registration (`register.php`), login/logout, and profile/password management (`profile.php`).
- Public and authenticated catalogue browsing and searching by title, author, ISBN, and category (`catalog.php`, `book-details.php`).
- Physical copy tracking (`available`, `on_loan`, `reserved`, `maintenance`, `retired`) and condition tracking (`good`, `fair`, `damaged`).
- Borrowing, returning, and renewing books with configurable rules (loan duration, max loans, renewal limit, fine per day, reservation hold days).
- Reservation workflow: member places reservation when 0 copies are available; librarian marks returned copy as ready for collection and fulfills pickup.
- Fine assessment on overdue returns and staff recording of paid or waived status.
- Usage and overdue reports (`staff/reports.php`).
- Administrator management of librarian accounts, library rules, and system audit logs.

### Out of Scope
- Multi-branch or inter-library loan networks.
- Online payment gateway integration (fines are settled in person at the library desk and recorded by staff).
- Automated email or SMS notifications (status updates and alerts appear inside the web dashboard).
- External barcode scanner hardware drivers or cloud hosting.

## 5. Target Users

| Role | Description | Primary Responsibilities |
| :--- | :--- | :--- |
| **Member** | Students or faculty registered with the library. | Search catalogue, view copy availability, place/cancel reservations, view current loans/history/fines, renew eligible loans, update profile. |
| **Librarian** | Library circulation and cataloguing staff. | View staff dashboard, manage books and physical copies, manage member accounts, issue/return/renew loans, manage reservations, update fine payment status, view reports. |
| **Administrator** | Head librarian or system coordinator. | All Librarian capabilities, plus creating/managing librarian accounts, configuring library rules, and viewing the system audit log. |

## 6. Known Limitations

- **Single-library model**: Designed for one library location; does not track transfers between branches.
- **On-screen notifications only**: Overdue warnings and ready-for-collection alerts are displayed in the BookShelf interface rather than sent via external email/SMTP.
- **Manual fine payment recording**: Staff mark fines as `paid` or `waived` after collecting payment offline at the desk.
- **Local XAMPP deployment**: Designed for local Apache + MySQL execution on campus or team workstations without internet access.
