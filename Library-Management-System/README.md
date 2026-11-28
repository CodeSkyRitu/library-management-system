# BookShelf — Library Management System

BookShelf is a single-library management application built with HTML, CSS, JavaScript, Bootstrap 5, PHP, and MySQL for local use with XAMPP.

## Requirements

- XAMPP with Apache, PHP 8.x, MySQL or MariaDB, and phpMyAdmin
- A modern web browser

Bootstrap and Bootstrap Icons are bundled in `assets/vendor/`, so the application interface works offline after XAMPP is installed.

## Install and run with XAMPP

1. Copy the `Library-Management-System` folder into XAMPP's web root:
   `C:\\xampp\\htdocs\\Library-Management-System`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin`, choose **Import**, select `database/library_management.sql` from the application folder, then import it. The SQL file creates the `library_management` database and its tables.
4. If your local MySQL host, port, or account differs from the standard XAMPP setup, update the constants in `config/database.php`.
5. Open `http://localhost/Library-Management-System`.

## First administrator setup

The database includes reference roles and sample catalogue data, but no user accounts or demo credentials. On the first visit, the application opens the one-time administrator setup form. Enter your own library name and account details. After the account is created, sign in and configure library rules, add staff, and manage the catalogue.

## Troubleshooting

- If Apache cannot start, resolve a port conflict in the XAMPP Control Panel or Apache configuration. If you change Apache's port to `8080`, use `http://localhost:8080/Library-Management-System`.
- If MySQL cannot start, resolve a port conflict or set the matching MySQL port in `config/database.php`.
- If the database connection page appears, confirm MySQL is running, the SQL import completed, and the local connection settings in `config/database.php` match your XAMPP setup.
- If you see a 404, confirm that `index.php` is directly inside `C:\\xampp\\htdocs\\Library-Management-System`. Open the application through Apache, not as a `file://` path.
