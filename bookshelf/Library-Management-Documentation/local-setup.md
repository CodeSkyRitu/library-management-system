# Local XAMPP Setup Guide — BookShelf

Follow these steps to install and run **BookShelf** locally on Windows using **XAMPP**. No internet connection is required once XAMPP is installed.

## 1. Prerequisites

- **XAMPP for Windows** (PHP 8.0+ and MySQL / MariaDB)
- Web browser (Microsoft Edge, Google Chrome, or Mozilla Firefox)

## 2. Copy the Application Folder

1. Locate the `Library-Management-System` folder (this is the application folder—do not copy `Library-Management-Documentation` into `htdocs`).
2. Copy or move it into your XAMPP `htdocs` directory so the exact path is:
   ```text
   C:\xampp\htdocs\Library-Management-System
   ```
3. Confirm that `index.php`, `setup.php`, `config/`, `includes/`, `assets/`, and `database/` sit directly inside `C:\xampp\htdocs\Library-Management-System`.

## 3. Start Apache and MySQL

1. Open **XAMPP Control Panel** from the Windows Start Menu.
2. Click **Start** beside **Apache** and wait until its status turns green.
3. Click **Start** beside **MySQL** and wait until its status turns green.

## 4. Import the MySQL Database

1. Open a browser and navigate to:
   ```text
   http://localhost/phpmyadmin
   ```
2. Click the **Import** tab at the top of phpMyAdmin.
3. Click **Choose File** and browse to:
   ```text
   C:\xampp\htdocs\Library-Management-System\database\library_management.sql
   ```
4. Leave the format as **SQL** and click **Import** (or **Go**) at the bottom.
5. Verify that a new database named `library_management` appears in the left sidebar with 10 tables (`roles`, `users`, `categories`, `books`, `book_copies`, `loans`, `reservations`, `fines`, `library_settings`, `audit_logs`).

> The SQL file includes sample categories, 8 demonstration books, and 13 physical copies so you can test searching and reservations immediately. It does **not** create any user accounts.

## 5. Check Database Configuration

Open `C:\xampp\htdocs\Library-Management-System\config\database.php` if your MySQL setup differs from standard XAMPP defaults:

```php
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'library_management');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');
```

- For a default XAMPP installation, **no edits are needed**.
- If you changed your MySQL root password or port (e.g., `3307`), update `DB_PASS` or `DB_PORT` and save the file.

## 6. Run BookShelf (VS Code or XAMPP Apache)

### Option A: Run Directly in VS Code
1. Start **MySQL** in the **XAMPP Control Panel** and import `database/library_management.sql` (either via phpMyAdmin or by running the VS Code task **Import MySQL Database (XAMPP)** via `Ctrl+Shift+P` -> **Tasks: Run Task**).
2. Open `Library-Management-System` (or the parent project folder) in **VS Code**.
3. Press `Ctrl+Shift+B` to start **Start BookShelf PHP Server (VS Code)**, or run `.\run-vscode.bat` (Windows) / `./run-vscode.sh` (macOS/Linux) in the VS Code terminal.
4. Open `http://127.0.0.1:8000` in your browser (or press `F5` with the **PHP Debug** extension installed).

### Option B: Run via XAMPP Apache
1. Ensure **Apache** and **MySQL** are running in XAMPP and the folder is at `C:\xampp\htdocs\Library-Management-System`.
2. Open your browser and visit:
   ```text
   http://localhost/Library-Management-System
   ```

## 7. Run First-Time Administrator Setup

1. On your first visit (`http://127.0.0.1:8000` or `http://localhost/Library-Management-System`), BookShelf detects that no administrator account exists and redirects to `setup.php`.
2. Complete the **Create the First Administrator Account** form and submit it.
3. Once submitted, `setup.php` locks itself permanently and redirects you to `login.php`.
4. Sign in with your new administrator email and password.

## 8. Common Troubleshooting

| Issue | Likely Cause | Fix |
| :--- | :--- | :--- |
| **Apache fails to start** | Port 80 or 443 is occupied by IIS, Skype, or another web server. | In XAMPP Control Panel, click **Config** beside Apache -> `httpd.conf`, change `Listen 80` to `Listen 8080`, restart Apache, and open `http://localhost:8080/Library-Management-System`. |
| **MySQL fails to start** | Port 3306 is used by another MySQL service. | Stop the conflicting Windows MySQL service via `services.msc`, or change MySQL port in `my.ini` and update `DB_PORT` in `config/database.php`. |
| **"Unable to Connect to the Library Database"** | MySQL is stopped, `library_management.sql` was not imported, or `config/database.php` credentials differ. | Start MySQL in XAMPP, verify `library_management` exists in phpMyAdmin, and confirm `DB_USER` / `DB_PASS` / `DB_PORT`. |
| **404 Object Not Found** | Folder placed in the wrong path or nested twice (`htdocs\Library-Management-System\Library-Management-System`). | Verify `index.php` sits directly at `C:\xampp\htdocs\Library-Management-System\index.php`. |
| **PHP code displays as raw text** | File opened directly via `file:///C:/...` instead of Apache. | Always access via `http://localhost/Library-Management-System`. |
