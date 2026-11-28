# BookShelf Library Management System

BookShelf is a web-based library management system for a single library. It uses HTML, CSS, JavaScript, Bootstrap 5, PHP, and MySQL, and is designed to run locally with XAMPP.

## Features

- Browse and search the book catalogue and view copy availability.
- Register and manage member accounts and profiles.
- Manage books, categories, and physical copies.
- Issue, return, and renew loans.
- Place and manage reservations, including pickup holds.
- Track overdue fines and view circulation reports.
- Configure library rules, manage librarian accounts, and review audit logs.

## Project folders

- [Library-Management-System](Library-Management-System/) — runnable PHP application, bundled frontend assets, and MySQL schema.
- [Library-Management-Documentation](Library-Management-Documentation/) — course documentation, requirements, diagrams, test plan, user guide, and setup guide.

## Quick start

1. Install XAMPP with Apache, PHP, MySQL or MariaDB, and phpMyAdmin.
2. Copy the `Library-Management-System` folder into XAMPP's `htdocs` directory.
3. Start Apache and MySQL from the XAMPP Control Panel.
4. Import `Library-Management-System/database/library_management.sql` using phpMyAdmin.
5. Open `http://localhost/Library-Management-System` and complete the one-time administrator setup.

The SQL file includes reference roles and sample catalogue records, but it does not create user accounts or demo credentials. See the [application README](Library-Management-System/README.md) and [local XAMPP setup guide](Library-Management-Documentation/local-setup.md) for complete instructions and troubleshooting.

## Technology stack

- **Frontend:** HTML, CSS, JavaScript, Bootstrap 5
- **Backend:** PHP 8.x
- **Database:** MySQL / MariaDB
- **Local server:** XAMPP Apache
