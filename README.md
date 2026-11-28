# BookShelf — Library Management System

A web-based library management system built with HTML, CSS, JavaScript, Bootstrap, PHP, and MySQL. Run it locally using XAMPP.

## Requirements

- XAMPP with PHP 8 or later and MySQL/MariaDB
- A web browser

## Run Locally

1. Copy the `Library-Management-System` folder into XAMPP’s web directory:

   ```text
   C:\xampp\htdocs\Library-Management-System
   ```

   Make sure `index.php` is directly inside that folder.

2. Open the XAMPP Control Panel and start **Apache** and **MySQL**.

3. Open [http://localhost/phpmyadmin](http://localhost/phpmyadmin). Select **Import**, choose:

   ```text
   C:\xampp\htdocs\Library-Management-System\database\library_management.sql
   ```

   Then click **Import** or **Go**.

4. For the standard XAMPP setup, the database settings in `config/database.php` are:

   ```text
   Host: localhost
   Database: library_management
   Username: root
   Password: (blank)
   ```

   If your local MySQL settings differ, update that file.

5. Open the app in your browser:

   [http://localhost/Library-Management-System](http://localhost/Library-Management-System)

6. On the first visit, complete the administrator setup form. Use that account to sign in.

## Troubleshooting

- If the page shows **Not Found**, confirm that `index.php` is at `C:\xampp\htdocs\Library-Management-System\index.php`.
- If the database connection fails, make sure MySQL is running, the SQL file was imported, and `config/database.php` has the correct connection details.
- Open the app through the `http://localhost/...` address. Do not open `index.php` directly as a file.
