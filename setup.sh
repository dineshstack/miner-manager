#!/usr/bin/env bash
#
# One command to get a working app and a green test suite:
#
#     ./setup.sh
#
# Installs dependencies, prepares .env and SQLite, migrates and runs the tests.
# Safe to run again.

set -euo pipefail
cd "$(dirname "$0")"

die() { echo "✗ $*" >&2; exit 1; }

command -v php >/dev/null 2>&1 || die "PHP 8.3+ is required."
command -v composer >/dev/null 2>&1 || die "Composer is required (https://getcomposer.org)."
php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' || die "PHP 8.3+ is required (found $(php -r 'echo PHP_VERSION;'))."
for ext in gd fileinfo pdo_sqlite mbstring; do
  # Not `php -m | grep -q`: with pipefail, grep closing the pipe early makes php exit non-zero.
  php -r "exit(extension_loaded('${ext}') ? 0 : 1);" || die "The PHP extension '${ext}' is required."
done

echo "→ Installing PHP dependencies…"
composer install --no-interaction --prefer-dist

echo "→ Preparing .env and the SQLite database…"
[ -f .env ] || cp .env.example .env
grep -q '^APP_KEY=base64:' .env || php artisan key:generate --no-interaction
[ -f database/database.sqlite ] || touch database/database.sqlite
php artisan migrate --force --no-interaction

echo "→ Running the test suite…"
php artisan test

cat <<'DONE'

✓ Ready.
  Try it:   php artisan db:seed && php artisan serve
            then log in as alice@example.com / password (or bob@example.com).
DONE
