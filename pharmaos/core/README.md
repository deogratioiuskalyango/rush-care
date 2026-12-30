# PharmaOS Core

The PharmaOS API (Laravel 13 + PostgreSQL 16). See `AGENTS.md` and `../../docs/pharmaos/`.

```
composer install
cp .env.example .env && php artisan key:generate
bash scripts/pg-test-db.sh
php artisan migrate --database=pgsql_owner
composer test
```
