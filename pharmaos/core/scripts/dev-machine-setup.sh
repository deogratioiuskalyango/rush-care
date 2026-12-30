#!/usr/bin/env bash
# One-time setup so PharmaOS Core tests run on an Arch/Omarchy dev machine.
# Run with sudo:  sudo bash pharmaos/core/scripts/dev-machine-setup.sh
# DEV ONLY: the database password below is for a local throwaway container.
set -euo pipefail

DEV_USER="${SUDO_USER:-$USER}"

echo "1/4 PHP PostgreSQL driver"
pacman -S --needed --noconfirm php-pgsql
sed -i -E 's/^;(extension=(pdo_pgsql|pgsql))$/\1/' /etc/php/php.ini
php -m | grep -qi pdo_pgsql && echo "   pdo_pgsql on"

echo "2/4 Docker access for ${DEV_USER} (takes effect at next login)"
usermod -aG docker "$DEV_USER"

echo "3/4 PostgreSQL 16 container on 127.0.0.1:5432"
if docker ps -a --format '{{.Names}}' | grep -qx pharmaos-pg; then
    docker start pharmaos-pg >/dev/null
else
    docker run -d --name pharmaos-pg --restart unless-stopped \
        -p 127.0.0.1:5432:5432 -e POSTGRES_PASSWORD=postgres postgres:16 \
        -c fsync=off -c synchronous_commit=off -c full_page_writes=off >/dev/null
    # fsync off: tests truncate ~30 tables per test; with fsync each run took 10 s a test. Throwaway data only.
fi

echo "4/4 Waiting for PostgreSQL"
for _ in $(seq 1 30); do
    docker exec pharmaos-pg pg_isready -U postgres >/dev/null 2>&1 && { echo "   ready"; exit 0; }
    sleep 1
done
echo "PostgreSQL did not start; check: docker logs pharmaos-pg" >&2
exit 1
