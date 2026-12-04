# 📚 BookShelf – Library Management System

BookShelf is a web-based Library Management System designed to manage books, members, borrowing, reservations, and fines efficiently.

## ✨ Features

- Member registration and login
- Search and browse books
- Manage books, categories, and copies
- Issue, return, and renew books
- Book reservations
- Overdue fine management
- Library reports
- Admin and librarian management
- Audit logs and library settings

## 🛠️ Technology Stack

- **Frontend:** HTML, CSS, JavaScript, Bootstrap 5
- **Backend:** PHP 8.x
- **Database:** MySQL / MariaDB
- **Server:** XAMPP (Apache)

## 🚀 Installation and Setup

1. Clone the repository:

```bash
git clone https://github.com/CodeSkyRitu/library-management-system.git
```

2. Copy the `Library-Management-System` application folder into XAMPP's `htdocs` directory.
3. Start Apache and MySQL from the XAMPP Control Panel.
4. Open phpMyAdmin at `http://localhost/phpmyadmin`.
5. Import the SQL file:

```text
Library-Management-System/database/library_management.sql
```

6. Configure the database connection in the application.
7. Open the project in your browser:

```text
http://localhost/BookShelf/
```

Complete the initial administrator setup if prompted.

## 🗄️ Database

The system uses MySQL/MariaDB and includes tables for:

- Users and roles
- Books and categories
- Book copies
- Loans and reservations
- Fines
- Library settings
- Audit logs

## 📖 User Roles

- **Member:** Browse books, reserve books, and manage borrowing records.
- **Librarian:** Manage books, members, circulation, reservations, and fines.
- **Administrator:** Manage librarians, system settings, and audit logs.

## 🔮 Future Enhancements

- Barcode and QR code integration
- Email and SMS notifications
- Online fine payment
- Advanced analytics

## 📂 Documentation

Additional documentation and diagrams are available in the repository.

**Repository:** https://github.com/CodeSkyRitu/library-management-system

---

*BookShelf – Making library management more organized and efficient.*
