#!/usr/bin/env bash
#
# Installs PostGento on an empty Ubuntu 24.04 server: Nginx, PHP-FPM 8.4, PostgreSQL 18 and Redis.
# The catalog search runs in PostgreSQL, so there is no Elasticsearch, no OpenSearch and no Java.
#
#   sudo BASE_URL=http://shop.example.com/ ADMIN_EMAIL=you@example.com bash install/ubuntu.sh
#
# Every step is described in docs/INSTALLATION.md. The script can be run again: it skips what is already there.
set -euo pipefail

BASE_URL=${BASE_URL:-http://localhost/}
SHOP_DIR=${SHOP_DIR:-/var/www/postgento}
REPO=${REPO:-https://github.com/Genaker/postgento.git}
DB_NAME=${DB_NAME:-magento}
DB_USER=${DB_USER:-magento}
DB_PASSWORD=${DB_PASSWORD:-$(openssl rand -hex 16 2>/dev/null || date +%s%N)}
ADMIN_USER=${ADMIN_USER:-admin}
ADMIN_EMAIL=${ADMIN_EMAIL:-admin@example.com}
ADMIN_PASSWORD=${ADMIN_PASSWORD:-Pg$(openssl rand -hex 8 2>/dev/null || date +%s)7}
ADMIN_PATH=${ADMIN_PATH:-admin}
MODE=${MODE:-default}            # "production" compiles the shop and its static files, which takes some minutes
PHP=8.4
PG=18

[ "$(id -u)" = 0 ] || { echo "Run this script as root, with sudo."; exit 1; }
export DEBIAN_FRONTEND=noninteractive

say() { printf '\n== %s\n' "$*"; }
# With systemd, and without it, as in a container
start() {
    if [ -d /run/systemd/system ]; then
        systemctl enable "$1" && systemctl restart "$1"
    else
        service "$1" restart || service "$1" start
    fi
}
shop() { runuser -u www-data -- env HOME=/var/cache/postgento COMPOSER_HOME=/var/cache/postgento/composer "$@"; }
magento() { (cd "$SHOP_DIR" && shop php bin/magento "$@"); }

say "1. Package sources: PHP $PHP and PostgreSQL $PG"
apt-get update -q
apt-get install -y -q ca-certificates curl gnupg git unzip openssl cron software-properties-common lsb-release
add-apt-repository -y ppa:ondrej/php
install -d /usr/share/postgresql-common/pgdg
curl -fsS -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc https://www.postgresql.org/media/keys/ACCC4CF8.asc
echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt $(lsb_release -cs)-pgdg main" \
    > /etc/apt/sources.list.d/pgdg.list
apt-get update -q

say "2. Nginx, PHP-FPM, PostgreSQL and Redis"
apt-get install -y -q nginx redis-server "postgresql-$PG" "postgresql-$PG-pgvector" \
    "php$PHP-fpm" "php$PHP-cli" "php$PHP-pgsql" "php$PHP-mysql" "php$PHP-intl" "php$PHP-gd" "php$PHP-soap" \
    "php$PHP-xml" "php$PHP-zip" "php$PHP-bcmath" "php$PHP-curl" "php$PHP-mbstring" "php$PHP-redis" "php$PHP-opcache"
if ! command -v composer > /dev/null; then
    curl -fsS https://getcomposer.org/installer | php -- --quiet --install-dir=/usr/local/bin --filename=composer
fi
cat > "/etc/php/$PHP/mods-available/postgento.ini" <<INI
; priority=99
memory_limit = 2G
realpath_cache_size = 10M
realpath_cache_ttl = 7200
opcache.memory_consumption = 512
opcache.max_accelerated_files = 60000
INI
phpenmod -v "$PHP" postgento
start postgresql
start redis-server
start "php$PHP-fpm"

say "3. The database"
as_postgres() { runuser -u postgres -- psql -v ON_ERROR_STOP=1 -q "$@"; }
if [ -z "$(as_postgres -Atc "SELECT 1 FROM pg_roles WHERE rolname = '$DB_USER'")" ]; then
    as_postgres -c "CREATE ROLE \"$DB_USER\" LOGIN PASSWORD '$DB_PASSWORD'"
elif [ ! -f "$SHOP_DIR/app/etc/env.php" ]; then
    # An earlier run stopped before the shop was installed: the role gets the password of this run
    as_postgres -c "ALTER ROLE \"$DB_USER\" PASSWORD '$DB_PASSWORD'"
fi
if [ -z "$(as_postgres -Atc "SELECT 1 FROM pg_database WHERE datname = '$DB_NAME'")" ]; then
    as_postgres -c "CREATE DATABASE \"$DB_NAME\" OWNER \"$DB_USER\""
fi
# Search by meaning needs pgvector. Search by words works without any extension.
as_postgres -d "$DB_NAME" -c "CREATE EXTENSION IF NOT EXISTS vector"

say "4. The code"
install -d -o www-data -g www-data "$SHOP_DIR" /var/cache/postgento
if [ ! -f "$SHOP_DIR/bin/magento" ]; then
    shop git clone --depth 1 "$REPO" "$SHOP_DIR"
fi
(cd "$SHOP_DIR" && shop composer install --no-dev --no-interaction --no-progress)

say "5. The shop"
if [ ! -f "$SHOP_DIR/app/etc/env.php" ]; then
    magento setup:install \
        --db-host=127.0.0.1 --db-name="$DB_NAME" --db-user="$DB_USER" --db-password="$DB_PASSWORD" \
        --base-url="$BASE_URL" --use-rewrites=1 --backend-frontname="$ADMIN_PATH" \
        --admin-user="$ADMIN_USER" --admin-password="$ADMIN_PASSWORD" --admin-email="$ADMIN_EMAIL" \
        --admin-firstname=Admin --admin-lastname=User \
        --search-engine=postgres \
        --cache-backend=redis --cache-backend-redis-server=127.0.0.1 --cache-backend-redis-db=0 \
        --page-cache=redis --page-cache-redis-server=127.0.0.1 --page-cache-redis-db=1 \
        --session-save=redis --session-save-redis-host=127.0.0.1 --session-save-redis-db=2
    INSTALLED=1
fi
if [ "$MODE" = production ]; then
    magento deploy:mode:set production
fi
magento indexer:reindex
magento cron:install || true

say "6. Nginx"
cat > /etc/nginx/sites-available/postgento <<NGINX
upstream fastcgi_backend {
    server unix:/run/php/php$PHP-fpm.sock;
}

server {
    listen 80 default_server;
    server_name _;
    set \$MAGE_ROOT $SHOP_DIR;
    include $SHOP_DIR/nginx.conf.sample;
}
NGINX
ln -sf /etc/nginx/sites-available/postgento /etc/nginx/sites-enabled/postgento
rm -f /etc/nginx/sites-enabled/default
nginx -t
start nginx

say "7. Check"
magento setup:db:status
status=$(curl -s -o /dev/null -w '%{http_code}' -H "Host: $(echo "$BASE_URL" | sed -E 's#^https?://([^/]+).*#\1#')" http://127.0.0.1/)
echo "The home page answers with HTTP $status."
[ "$status" = 200 ] || { echo "Expected 200. Look at /var/log/nginx/error.log and $SHOP_DIR/var/log."; exit 1; }

echo
echo "PostGento is installed in $SHOP_DIR"
echo "  Shop:   $BASE_URL"
echo "  Admin:  ${BASE_URL}${ADMIN_PATH}"
if [ -n "${INSTALLED:-}" ]; then
    echo "  Administrator: $ADMIN_USER / $ADMIN_PASSWORD"
    echo "  Database:      $DB_NAME, user $DB_USER, password $DB_PASSWORD"
    echo "Write these down: they are not shown again."
fi
