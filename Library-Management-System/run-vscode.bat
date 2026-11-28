@echo off
setlocal
cd /d "%~dp0"

set "PHP_BIN="
where php >nul 2>nul
if not errorlevel 1 set "PHP_BIN=php"

if not defined PHP_BIN if exist "D:\xampp\php\php.exe" set "PHP_BIN=D:\xampp\php\php.exe"

if not defined PHP_BIN (
    echo [BookShelf] Could not find PHP. Check that this file exists:
    echo D:\xampp\php\php.exe
    pause
    exit /b 1
)

echo [BookShelf] Starting local PHP server at http://127.0.0.1:8000
echo Make sure MySQL is running in the XAMPP Control Panel.
echo Press Ctrl+C in this window to stop the server.
start "" "http://127.0.0.1:8000"
"%PHP_BIN%" -S 127.0.0.1:8000 -t "%~dp0"