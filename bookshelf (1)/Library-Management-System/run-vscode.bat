@echo off
setlocal
cd /d "%~dp0"

set "PHP_BIN="
where php >nul 2>nul
if %errorlevel%==0 (
  set "PHP_BIN=php"
) else if exist "C:\xampp\php\php.exe" (
  set "PHP_BIN=C:\xampp\php\php.exe"
)

if "%PHP_BIN%"=="" (
  echo [BookShelf] Could not find php.exe in PATH or C:\xampp\php\php.exe.
  echo Please install XAMPP and make sure MySQL is started in the XAMPP Control Panel.
  pause
  exit /b 1
)

echo [BookShelf] Starting local PHP server at http://127.0.0.1:8000 ...
echo [BookShelf] Make sure MySQL is running in XAMPP and database\library_management.sql is imported.
echo [BookShelf] Press Ctrl+C to stop the server.
echo.
start "" "http://127.0.0.1:8000"
"%PHP_BIN%" -S 127.0.0.1:8000 -t "%~dp0"
