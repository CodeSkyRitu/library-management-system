# Local XAMPP Setup Guide — BookShelf

This guide installs BookShelf on Windows with XAMPP. After XAMPP is installed, the application assets are available locally without an internet connection.

## 1. Requirements

- XAMPP for Windows with Apache, PHP 8.x, MySQL or MariaDB, and phpMyAdmin
- A modern web browser

## 2. Place the application

1. Copy the `Library-Management-System` folder into XAMPP's `htdocs` directory.
2. Confirm the application path is `C:\\xampp\\htdocs\\Library-Management-System` and that `index.php`, `setup.php`, `config/`, `includes/`, `assets/`, and `database/` are directly inside it.
3. Keep `Library-Management-Documentation` separate from the application folder.

## 3. Start XAMPP services

Open the XAMPP Control Panel and start **Apache** and **MySQL**.

## 4. Import the database

1. Open `http://localhost/phpmyadmin`.
2. Select **Import**.
3. Choose `C:\\xampp\\htdocs\\Library-Management-System\\database\\library_management.sql`.
4. Keep the format set to **SQL** and import the file.
5. Confirm that the `library_management` database contains these 10 tables: `roles`, `users`, `categories`, `books`, `book_copies`, `loans`, `reservations`, `fines`, `library_settings`, and `audit_logs`.

The SQL file supplies role and settings rows plus sample categories, books, and physical copies. It does not create user accounts.

## 5. Check local database settings

The XAMPP defaults are set in `Library-Management-System/config/database.php`. If your local MySQL host, port, or account differs, update those constants to match your own installation. Do not use local development settings for a public server.

## 6. Open BookShelf

Visit `http://localhost/Library-Management-System`. On first run, create the library's administrator account through the setup form. Then sign in with the account details you entered.

## Troubleshooting

| Issue | Likely cause | What to check |
| :--- | :--- | :--- |
| Apache does not start | Its configured port is already in use. | Resolve the conflict in XAMPP or change Apache's port, then use the matching port in the browser URL. |
| MySQL does not start | MySQL's configured port is already in use. | Resolve the conflict or set the matching port in `config/database.php`. |
| Database connection page appears | MySQL is stopped, the schema was not imported, or the local settings do not match. | Start MySQL, confirm `library_management` appears in phpMyAdmin, and check `config/database.php`. |
| 404 page appears | The folder is misplaced or nested more than once. | Confirm `index.php` is directly at `C:\\xampp\\htdocs\\Library-Management-System\\index.php`. |
| PHP source appears in the browser | The file was opened directly from disk. | Open BookShelf through Apache at an `http://localhost` address. |
