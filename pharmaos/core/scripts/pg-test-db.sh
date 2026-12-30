#!/usr/bin/env bash
# Local PostgreSQL for PharmaOS dev and tests. Idempotent.
# Two roles on purpose:
#   pharmaos_owner  owns the schema, runs migrations (RLS doesn't apply to table owners)
#   pharmaos_app    what the app connects as at runtime: no ownership, NOBYPASSRLS, so RLS applies
# Passwords here are for local dev only. Production passwords come from the environment.
set -euo pipefail
OWNER_PW="${PHARMAOS_OWNER_PASSWORD:-owner-dev}"
APP_PW="${PHARMAOS_APP_PASSWORD:-app-dev}"
# psql_su [db] < sql   — runs SQL from stdin as the postgres superuser.
# Set PG_SUPERUSER_URL (e.g. postgres://postgres:pw@localhost:5432) to use a remote/CI server instead of local su.
psql_su() {
  local db="${1:-postgres}"
  if [ -n "${PG_SUPERUSER_URL:-}" ]; then psql "${PG_SUPERUSER_URL%/}/${db}" -v ON_ERROR_STOP=1 -qtA
  elif [ "$(id -u)" = 0 ]; then su postgres -c "psql -v ON_ERROR_STOP=1 -qtA -d $db"; else sudo -u postgres psql -v ON_ERROR_STOP=1 -qtA -d "$db"; fi
}

if [ -z "${PG_SUPERUSER_URL:-}" ] && command -v pg_lsclusters >/dev/null && pg_lsclusters | grep -q ' down '; then
  pg_ctlcluster 16 main start
fi

psql_su <<SQL
DO \$\$ BEGIN
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'pharmaos_owner') THEN
    CREATE ROLE pharmaos_owner LOGIN PASSWORD '${OWNER_PW}';
  END IF;
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'pharmaos_app') THEN
    CREATE ROLE pharmaos_app LOGIN NOBYPASSRLS PASSWORD '${APP_PW}';
  END IF;
END \$\$;
SQL
for db in pharmaos pharmaos_test; do
  if ! echo "SELECT 1 FROM pg_database WHERE datname = '${db}'" | psql_su | grep -q 1; then
    echo "CREATE DATABASE ${db} OWNER pharmaos_owner" | psql_su
  fi
  echo "REVOKE ALL ON SCHEMA public FROM PUBLIC; ALTER SCHEMA public OWNER TO pharmaos_owner; GRANT USAGE ON SCHEMA public TO pharmaos_app;" | psql_su "$db"
done
echo "PostgreSQL ready: databases pharmaos, pharmaos_test; roles pharmaos_owner, pharmaos_app"
