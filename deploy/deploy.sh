#!/usr/bin/env bash
# Rush Care deploy: run ON the server, from the app folder, as the user that owns it.
#   bash deploy/deploy.sh            # pull the branch, install, migrate, cache, restart workers
#   BRANCH=main bash deploy/deploy.sh
# No host, path or key is written here. One-time server setup (cron, queue worker, SSL) is in docs/RUNBOOK.md.
# The counter keeps selling offline while this runs; sales sync when the site is back.
set -euo pipefail

BRANCH="${BRANCH:-main}"
APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
cd "$APP_DIR"

[ -f .env ] || { echo "No .env here. Copy .env.example, fill it in, then run php artisan key:generate."; exit 1; }
grep -q '^APP_ENV=production' .env || { echo "APP_ENV is not production in .env. Stopping."; exit 1; }
grep -q '^APP_DEBUG=false' .env || { echo "APP_DEBUG must be false in production. Stopping."; exit 1; }

echo "1/7 Backup before changing anything"
if [ -d vendor ]; then php artisan rush-care:backup; else echo "   (first deploy: nothing to back up yet)"; fi

echo "2/7 Fetch $BRANCH"
git fetch --prune origin
if ! git diff --quiet || ! git diff --cached --quiet; then
  echo "The server has uncommitted edits. Commit or discard them by hand first (git status)."; exit 1
fi
git checkout "$BRANCH"
git merge --ff-only "origin/$BRANCH"

echo "3/7 PHP packages"
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-plugins

echo "4/7 Assets"
if [ -f package-lock.json ]; then npm ci --no-audit --no-fund && npm run prod; fi

echo "5/7 Maintenance mode and database"
php artisan down --retry=30 --refresh=15
trap 'php artisan up' EXIT
php artisan migrate --force

echo "6/7 Caches"
php artisan optimize:clear
php artisan config:cache
php artisan view:cache
# No route:cache: Botble registers some routes at runtime.

echo "7/7 Restart queue workers (they pick up the new code)"
php artisan queue:restart

php artisan up
trap - EXIT
echo "Deployed $(git rev-parse --short HEAD) from $BRANCH. Open /counter and make a test sale."
