# BookShelf — Library Management System

**BookShelf** is a single-library web application built with **HTML, CSS, JavaScript, Bootstrap 5, PHP, and MySQL** for local execution on **XAMPP**.

## Required Software

- **XAMPP** (includes Apache Web Server, PHP 8.x, and MySQL / MariaDB + phpMyAdmin)
- A modern web browser (Chrome, Edge, or Firefox)

> All frontend CSS/JS assets (Bootstrap 5 and Bootstrap Icons) are bundled locally under `assets/vendor/`, so core features work completely offline without an internet connection.

## Running BookShelf Locally

You can run BookShelf either directly from **VS Code** (using XAMPP's PHP and MySQL) or through **XAMPP Apache**.

### Option A: Run Directly in VS Code (Fastest for Development)

1. Start **MySQL** in the **XAMPP Control Panel** (Apache is optional when using VS Code's built-in PHP server).
2. Open the `Library-Management-System` folder (or the parent project folder) in **VS Code**.
3. Import the database once:
   - Either open `http://localhost/phpmyadmin` (if Apache is started) and import `database/library_management.sql`, **or**
   - In VS Code, press `Ctrl+Shift+P` -> **Tasks: Run Task** -> **Import MySQL Database (XAMPP)**.
4. Start the local server in VS Code using any of these methods:
   - Press `Ctrl+Shift+B` (runs **Start BookShelf PHP Server (VS Code)**), then open `http://127.0.0.1:8000`, **or**
   - In the VS Code integrated terminal inside `Library-Management-System`, run `.\run-vscode.bat` (Windows) or `./run-vscode.sh` (macOS/Linux), **or**
   - Install the recommended **PHP Debug** extension and press `F5`.

### Option B: Standard XAMPP Apache Setup (Windows)

1. **Copy the application folder** into XAMPP's web root:
   ```text
   C:\xampp\htdocs\Library-Management-System
   ```
2. **Start Apache and MySQL** in the **XAMPP Control Panel**.
3. **Import the database**:
   - Open `http://localhost/phpmyadmin`.
   - Click **Import** in the top navigation bar (the SQL file creates `library_management` automatically).
   - Select `C:\xampp\htdocs\Library-Management-System\database\library_management.sql` and click **Import** (or **Go**).
4. **Verify database configuration**:
   - Connection settings are stored in `config/database.php`.
   - Standard XAMPP defaults are pre-configured:
     - `DB_HOST`: `localhost`
     - `DB_PORT`: `3306`
     - `DB_NAME`: `library_management`
     - `DB_USER`: `root`
     - `DB_PASS`: `""` (empty password)
   - If your local MySQL uses a non-empty root password or custom port (for example `3307`), update the constants at the top of `config/database.php`.
5. **Open BookShelf in your browser**:
   ```text
   http://localhost/Library-Management-System
   ```

## First-Run Administrator Setup

The database does **not** include any pre-seeded user accounts or hard-coded passwords.

1. On your first visit to `http://localhost/Library-Management-System`, BookShelf detects that no administrator exists and opens the **First-Run Administrator Setup** page (`setup.php`).
2. Enter your library name, administrator full name, email address, staff ID, and password (minimum 8 characters), then submit the form.
3. Once created, `setup.php` automatically locks itself and redirects to `login.php`.
4. Sign in with your new administrator account to configure library rules (`Admin -> Library Rules & Settings`), create librarian accounts (`Admin -> Librarian Accounts`), or add books and register members.

## Troubleshooting

- **Apache will not start in XAMPP**:
  - Port `80` or `443` may be used by another program (such as IIS, Skype, or VMware). In XAMPP Control Panel, click **Config -> Service and Port Settings** or edit `httpd.conf` to use port `8080`, then open `http://localhost:8080/Library-Management-System`.
- **MySQL will not start in XAMPP**:
  - Port `3306` may be in use by a separate MySQL installation. Stop the conflicting Windows service or change MySQL's port in `my.ini` (and update `DB_PORT` in `config/database.php` to match).
- **"Unable to Connect to the Library Database" page appears**:
  - Confirm **MySQL** is running in XAMPP Control Panel.
  - Confirm `library_management` appears in `http://localhost/phpmyadmin` and `database/library_management.sql` was imported without errors.
  - Check `DB_HOST`, `DB_PORT`, `DB_USER`, and `DB_PASS` in `config/database.php`.
- **404 Not Found or wrong URL**:
  - Ensure the folder is named `Library-Management-System` directly inside `C:\xampp\htdocs\` (not nested inside an extra `Library-Management-System\Library-Management-System\` folder).
  - Open `http://localhost/Library-Management-System` (not `file:///C:/...`). PHP pages must be served through Apache (`http://localhost/...`).
