#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")"

PHP_BIN=""
if command -v php >/dev/null 2>&1; then
  PHP_BIN="$(command -v php)"
elif [ -x "/Applications/XAMPP/xamppfiles/bin/php" ]; then
  PHP_BIN="/Applications/XAMPP/xamppfiles/bin/php"
elif [ -x "/opt/lampp/bin/php" ]; then
  PHP_BIN="/opt/lampp/bin/php"
fi

if [ -z "$PHP_BIN" ]; then
  echo "[BookShelf] PHP binary not found in PATH or XAMPP default locations."
  exit 1
fi

echo "[BookShelf] Starting local PHP server at http://127.0.0.1:8000"
echo "[BookShelf] Make sure MySQL is running and database/library_management.sql is imported."
exec "$PHP_BIN" -S 127.0.0.1:8000 -t "$(pwd)"
