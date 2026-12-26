---
name: postgento-install
description: Install PostGento (Magento on PostgreSQL) from an empty machine to a working shop, with or without OpenSearch, and check the result. Use when asked to install, set up or start PostGento, to prepare PostgreSQL for it, or when setup:install fails.
---

# Install PostGento

PostgreSQL is the only database we support. Never offer MySQL or MariaDB as a way out of a problem.

The stack is Nginx, PHP-FPM 8.4, PostgreSQL and Redis, with the catalog search in PostgreSQL. Do not install
Elasticsearch or OpenSearch unless the user asks for it.

Ready ways, all described in `docs/INSTALLATION.md`. Use one of them when it fits and do the steps below only by hand
on a machine that is set up differently:

- An empty Ubuntu 24.04 or 22.04 server: `sudo BASE_URL=... ADMIN_EMAIL=... bash install/ubuntu.sh`
- Docker: `cd install/docker && docker compose up -d --build && docker compose exec php bash install/docker/install.sh`
- Warden: `install/warden/env.sample` to `.env` and `install/warden/warden-env.yml` to `.warden/`

## 1. Check the machine

    php -v && php -m | grep -E 'pdo_pgsql|pdo_mysql|intl|gd|soap|xsl|zip|bcmath|sockets|sodium|ftp'
    composer --version
    pg_isready -h 127.0.0.1

- PHP 8.4. `pdo_pgsql` is the driver of the shop. `pdo_mysql` must be there too: Composer asks for it, core classes use
  its constants, and `postgento:migrate` reads the old shop with it.
- PostgreSQL 16 or later. 17 or later, better 18, if the search runs in PostgreSQL too.
- To start PostgreSQL in Docker:

      docker run -d --name postgento-db -p 127.0.0.1:5432:5432 -v postgento-db:/var/lib/postgresql \
        -e POSTGRES_USER=magento -e POSTGRES_PASSWORD=magento -e POSTGRES_DB=magento postgres:18

The user of the database has to be allowed to create the extensions `citext` and `pg_trgm` and functions in `public`.
The owner of the database is allowed to do that.

## 2. Get the code

    git clone https://github.com/Genaker/postgento.git shop && cd shop
    composer install

No keys for `repo.magento.com` are needed. If Composer asks for them, a third-party extension wants a `magento/*`
package that is not in `replace` of `composer.json`; do not add the repository of Adobe, see `postgento-port-module`.

## 3. Install

The database has to be empty. Ask the user for the address of the shop, the e-mail and the password of the
administrator; do not invent a password for a shop that others can reach.

    bin/magento setup:install \
      --db-host=127.0.0.1 --db-name=magento --db-user=magento --db-password=magento \
      --base-url=http://localhost/ --backend-frontname=admin \
      --admin-user=admin --admin-password='...' --admin-email=admin@example.com \
      --admin-firstname=Admin --admin-lastname=User \
      --search-engine=postgres \
      --cache-backend=redis --cache-backend-redis-server=127.0.0.1 --cache-backend-redis-db=0 \
      --page-cache=redis --page-cache-redis-server=127.0.0.1 --page-cache-redis-db=1 \
      --session-save=redis --session-save-redis-host=127.0.0.1 --session-save-redis-db=2

- A port other than 5432 is a part of the host: `--db-host=127.0.0.1:5433`.
- `bin/magento install` asks the same questions one by one.
- `--search-engine=postgres` needs no extension. `pg_textsearch` (BM25 ranking) and `vector` (search by meaning) make
  the search better; see the README of `vendor/genaker/postgento-search`. Reindex after adding one.
- With OpenSearch instead: `--search-engine=opensearch --opensearch-host=127.0.0.1 --opensearch-port=9200`. Without
  `--search-engine` the installer expects OpenSearch.
- Without Redis leave the three Redis groups out: the cache and the sessions then go to files.
- A failed installation leaves tables behind. Repeat it with `--cleanup-database`, which **deletes everything** in that
  database: look at what is in there first.

## 4. Check

    bin/magento setup:db:status          # All modules are up to date.
    bin/magento indexer:reindex
    php vendor/genaker/postgento-compatibility/Test/Smoke/storefront.php   # test shops only: places a guest order
    cat var/log/sqltopostgres.log        # queries that PostgreSQL refused; there should be none

`setup:db:status` that sees changes right after an installation is an error of PostGento, not of the machine. Find the
table with `bin/magento setup:upgrade --dry-run=1 --keep-generated` (it writes `var/log/dry-run-installation.log`) and report it.

## 5. Before real visitors come

- `'persistent' => '1'` in `db/connection/default` of `app/etc/env.php`, or PgBouncer. Without either a page is slower,
  because PostgreSQL starts a process for each connection. `max_connections` must be above the number of PHP-FPM processes.
- `bin/magento postgento:maintenance analyze` after a large import.
- Cron: `bin/magento cron:install`. Its nightly job keeps the statistics of the database fresh.

## 6. After the code changes

An update, or a module added, updated or removed: always the whole order, also in a test shop.

    bin/magento maintenance:enable
    bin/magento cache:flush
    rm -rf generated/code generated/metadata
    bin/magento setup:upgrade
    bin/magento setup:di:compile
    bin/magento cache:flush
    bin/magento maintenance:disable
    bin/magento indexer:reindex

An error `Class ... does not exist` after a change of modules means that a step was left out, most often the cleaning. Run
`module:disable` before the code of a module is removed.
