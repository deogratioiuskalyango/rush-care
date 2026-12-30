#!/usr/bin/env bash
# Prepare a fresh checkout of `main` for development (Linux/macOS, and cloud
# Claude sessions via .claude/hooks/session-start.sh). Safe to run repeatedly.
#
# The code snapshot leaves out .env, vendor/, storage/ and bootstrap/cache/,
# so a fresh checkout needs them recreated before Laravel can boot.
set -uo pipefail
cd "$(dirname "$0")/.."

mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs bootstrap/cache

if [ ! -f .env ]; then
    cp deploy/dev.env.example .env
    echo "Created .env from deploy/dev.env.example"
fi

if [ ! -f vendor/autoload.php ]; then
    echo "Installing PHP dependencies (composer install)..."
    # --no-plugins: composer.lock predates several plugins' composer.json files,
    # which composer-merge-plugin would merge in and then reject the lock. Those
    # plugins ship their own vendor/ folders, so the lock alone is complete.
    COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_PROCESS_TIMEOUT=1200 \
        composer install --no-plugins --no-interaction --no-progress --quiet \
        || echo "WARNING: composer install failed (often a network restriction). Code can still be edited and syntax-checked with php -l."
fi

if [ -f vendor/autoload.php ] && ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --no-interaction || true
fi
exit 0
