#!/usr/bin/env bash
#
# Installs the shop inside the PHP container of install/docker/compose.yaml:
#
#   docker compose exec php bash install/docker/install.sh
#
set -euo pipefail
cd /var/www/postgento

BASE_URL=${BASE_URL:-http://localhost:8080/}
ADMIN_USER=${ADMIN_USER:-admin}
ADMIN_EMAIL=${ADMIN_EMAIL:-admin@example.com}
ADMIN_PASSWORD=${ADMIN_PASSWORD:-Pg$(php -r 'echo bin2hex(random_bytes(8));')7}

composer install --no-interaction --no-progress

if [ ! -f app/etc/env.php ]; then
    php bin/magento setup:install \
        --db-host=postgres --db-name=magento --db-user=magento --db-password=magento \
        --base-url="$BASE_URL" --use-rewrites=1 --backend-frontname=admin \
        --admin-user="$ADMIN_USER" --admin-password="$ADMIN_PASSWORD" --admin-email="$ADMIN_EMAIL" \
        --admin-firstname=Admin --admin-lastname=User \
        --search-engine=postgres \
        --cache-backend=redis --cache-backend-redis-server=redis --cache-backend-redis-db=0 \
        --page-cache=redis --page-cache-redis-server=redis --page-cache-redis-db=1 \
        --session-save=redis --session-save-redis-host=redis --session-save-redis-db=2
    echo
    echo "Administrator: $ADMIN_USER / $ADMIN_PASSWORD  (write it down: it is not shown again)"
fi

php bin/magento indexer:reindex
php bin/magento setup:db:status
echo
echo "Shop:  $BASE_URL"
echo "Admin: ${BASE_URL}admin"
