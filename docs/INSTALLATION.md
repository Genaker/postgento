# Installation

A working shop needs four programs:

| Program | Version | What it does |
|---|---|---|
| Nginx | any current | Serves the pages and the static files |
| PHP-FPM | 8.4 | Runs Magento |
| PostgreSQL | 18 (16 is the oldest that works) | The database **and the catalog search** |
| Redis | 7 | Cache, full page cache and sessions |

**Elasticsearch and OpenSearch are not needed.** The catalog search, the layered navigation and the search suggestions
run in PostgreSQL, so there is no search server, no Java and no second copy of the catalog to keep in step. MySQL,
MariaDB, Varnish and RabbitMQ are not needed either.

Three ways to install, all with the same result:

- [Ubuntu server](#ubuntu-server): one script, or the same steps by hand
- [Docker](#docker): for work on your own computer
- [Warden](#warden): if you already use Warden

## Ubuntu server

For an empty Ubuntu 24.04 server with 4 GB of memory or more.

### One script

    curl -fsSLO https://raw.githubusercontent.com/Genaker/postgento/main/install/ubuntu.sh
    sudo BASE_URL=http://shop.example.com/ ADMIN_EMAIL=you@example.com bash ubuntu.sh

[`install/ubuntu.sh`](../install/ubuntu.sh) does the seven steps below and prints the address of the shop, the
administrator's password and the database password at the end. It can be run again: it skips what is already there.

| Setting | Default | |
|---|---|---|
| `BASE_URL` | `http://localhost/` | The address of the shop, with the slash at the end |
| `ADMIN_EMAIL` | `admin@example.com` | |
| `ADMIN_USER` | `admin` | |
| `ADMIN_PASSWORD` | made by the script | |
| `ADMIN_PATH` | `admin` | The address of the admin panel after `BASE_URL` |
| `DB_NAME`, `DB_USER` | `magento` | |
| `DB_PASSWORD` | made by the script | |
| `SHOP_DIR` | `/var/www/postgento` | |
| `MODE` | `default` | `production` also compiles the shop and its static files. It takes some minutes |

### The same by hand

Every command runs as root, and the commands of the shop as `www-data`.

**1. Package sources.** Ubuntu's own packages are older, so PHP 8.4 comes from Ondřej Surý's archive and PostgreSQL 18
from the PostgreSQL project.

    apt-get update
    apt-get install -y ca-certificates curl gnupg git unzip openssl cron software-properties-common lsb-release
    add-apt-repository -y ppa:ondrej/php
    install -d /usr/share/postgresql-common/pgdg
    curl -fsS -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc https://www.postgresql.org/media/keys/ACCC4CF8.asc
    echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt $(lsb_release -cs)-pgdg main" \
        > /etc/apt/sources.list.d/pgdg.list
    apt-get update

**2. Nginx, PHP-FPM, PostgreSQL and Redis.**

    apt-get install -y nginx redis-server postgresql-18 postgresql-18-pgvector \
        php8.4-fpm php8.4-cli php8.4-pgsql php8.4-mysql php8.4-intl php8.4-gd php8.4-soap \
        php8.4-xml php8.4-zip php8.4-bcmath php8.4-curl php8.4-mbstring php8.4-redis php8.4-opcache
    curl -fsS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

`php8.4-mysql` is there on purpose: Composer asks for `pdo_mysql`, core classes use its constants, and the command that
moves an old shop reads MySQL with it. No MySQL server is installed.

Magento needs more memory than PHP gives by default:

    cat > /etc/php/8.4/mods-available/postgento.ini <<'INI'
    ; priority=99
    memory_limit = 2G
    realpath_cache_size = 10M
    realpath_cache_ttl = 7200
    opcache.memory_consumption = 512
    opcache.max_accelerated_files = 60000
    INI
    phpenmod -v 8.4 postgento
    systemctl enable postgresql redis-server php8.4-fpm
    systemctl restart php8.4-fpm

**3. The database.** The shop's own user owns the database. `vector` is the only extension that an administrator of
PostgreSQL has to create; the shop creates the others (`citext`, `pg_trgm`) itself.

    sudo -u postgres psql -c "CREATE ROLE magento LOGIN PASSWORD 'choose-a-password'"
    sudo -u postgres psql -c "CREATE DATABASE magento OWNER magento"
    sudo -u postgres psql -d magento -c "CREATE EXTENSION IF NOT EXISTS vector"

**4. The code.**

    install -d -o www-data -g www-data /var/www/postgento /var/cache/postgento
    cd /var/www/postgento
    sudo -u www-data -H git clone --depth 1 https://github.com/Genaker/postgento.git .
    sudo -u www-data env HOME=/var/cache/postgento composer install --no-dev

**5. The shop.** `--search-engine=postgres` is the line that makes a search server unnecessary. The three Redis groups
put the cache, the full page cache and the sessions into three Redis databases.

    sudo -u www-data php bin/magento setup:install \
        --db-host=127.0.0.1 --db-name=magento --db-user=magento --db-password='choose-a-password' \
        --base-url=http://shop.example.com/ --use-rewrites=1 --backend-frontname=admin \
        --admin-user=admin --admin-password='Choose-1-Password' --admin-email=you@example.com \
        --admin-firstname=Admin --admin-lastname=User \
        --search-engine=postgres \
        --cache-backend=redis --cache-backend-redis-server=127.0.0.1 --cache-backend-redis-db=0 \
        --page-cache=redis --page-cache-redis-server=127.0.0.1 --page-cache-redis-db=1 \
        --session-save=redis --session-save-redis-host=127.0.0.1 --session-save-redis-db=2

    sudo -u www-data php bin/magento indexer:reindex
    sudo -u www-data php bin/magento cron:install

**6. Nginx.** Magento brings its own Nginx rules in `nginx.conf.sample`; the site only says where the shop and PHP are.

    cat > /etc/nginx/sites-available/postgento <<'NGINX'
    upstream fastcgi_backend {
        server unix:/run/php/php8.4-fpm.sock;
    }

    server {
        listen 80 default_server;
        server_name _;
        set $MAGE_ROOT /var/www/postgento;
        include /var/www/postgento/nginx.conf.sample;
    }
    NGINX
    ln -sf /etc/nginx/sites-available/postgento /etc/nginx/sites-enabled/postgento
    rm -f /etc/nginx/sites-enabled/default
    nginx -t && systemctl enable --now nginx && systemctl reload nginx

**7. Check.** See [Check that it works](#check-that-it-works).

## Docker

For work on your own computer. [`install/docker/`](../install/docker) has four containers: Nginx, PHP-FPM 8.4,
PostgreSQL 18 with pgvector, and Redis. The code stays in your folder and the containers read it from there.

    git clone https://github.com/Genaker/postgento.git shop
    cd shop/install/docker
    docker compose up -d --build
    docker compose exec php bash install/docker/install.sh

The second command builds the PHP image the first time, and the last one runs `composer install`, installs the shop
with the search in PostgreSQL and the cache in Redis, and prints the administrator's password. The shop is at
<http://localhost:8080/>. On macOS the last command takes some minutes, because Docker reads the files of the shop
slowly there.

- Another port: `SHOP_PORT=8000 docker compose up -d` and `BASE_URL=http://localhost:8000/` for the install command.
- On Linux, so that the files stay yours: `HOST_UID=$(id -u) docker compose up -d --build`.
- A Magento command: `docker compose exec php bin/magento cache:flush`.
- The database: `docker compose exec postgres psql -U magento magento`.
- Start again from nothing: `docker compose down -v` removes the database, then delete `app/etc/env.php`.

## Warden

[Warden](https://docs.warden.dev/) starts MariaDB and OpenSearch for a Magento 2 project. Two files switch both off and
add PostgreSQL in their place.

    git clone https://github.com/Genaker/postgento.git shop
    cd shop
    cp install/warden/env.sample .env
    mkdir -p .warden && cp install/warden/warden-env.yml .warden/

    warden svc up
    warden sign-certificate postgento.test
    warden env up
    warden shell

Inside the shell:

    composer install
    bin/magento setup:install \
        --db-host=postgres --db-name=magento --db-user=magento --db-password=magento \
        --base-url=https://app.postgento.test/ --use-rewrites=1 --backend-frontname=admin \
        --admin-user=admin --admin-password='Choose-1-Password' --admin-email=you@example.com \
        --admin-firstname=Admin --admin-lastname=User \
        --search-engine=postgres \
        --cache-backend=redis --cache-backend-redis-server=redis --cache-backend-redis-db=0 \
        --page-cache=redis --page-cache-redis-server=redis --page-cache-redis-db=1 \
        --session-save=redis --session-save-redis-host=redis --session-save-redis-db=2
    bin/magento indexer:reindex

The shop is at <https://app.postgento.test/>. Warden's own commands for the database (`warden db connect`,
`warden db import`) expect MariaDB and do not work here. Use PostgreSQL's:

    warden env exec postgres psql -U magento magento

## The search in PostgreSQL

`--search-engine=postgres` is all it takes: the installer writes `catalog/search/engine = postgres`, and the first
`indexer:reindex` builds the search tables in the shop's own database. A shop that was installed with OpenSearch
changes over with two commands:

    bin/magento config:set catalog/search/engine postgres
    bin/magento indexer:reindex catalogsearch_fulltext

Three extensions make the search better. None is required, and the search finds by itself what is installed: it looks
when it builds the index, never during a search.

| Extension | What it adds | Without it |
|---|---|---|
| `pg_textsearch` | Ranking with BM25, as in OpenSearch | The full-text search built into PostgreSQL ranks the results |
| `vector` (pgvector) | Search by meaning and "similar products", with an AI service that you choose | Search by words only |
| `pg_search` ([ParadeDB](https://www.paradedb.com/)), only in a search database of its own | The name ranked apart from the description, and typos forgiven: "swetter" finds sweaters | Typos are not forgiven |

The Ubuntu script, the Docker environment and the Warden files already create `vector`. Search by meaning stays off until
you switch it on and give the key of an AI service in **Stores → Configuration → Catalog → Catalog Search**; that is the
only part that costs money, for the tokens. How to add `pg_textsearch` and how to set up the vectors is in the
[search module](https://github.com/Genaker/postgento-search#installation).

ParadeDB is for a shop that keeps search in a database of its own: start the `paradedb/paradedb` image, add the
connection `search` to `app/etc/env.php` and reindex. The shop's own database stays plain PostgreSQL. The steps are in
[ParadeDB: better ranking and typos](https://github.com/Genaker/postgento-search#paradedb-better-ranking-and-typos).

## Check that it works

    bin/magento setup:db:status                              # "All modules are up to date."
    bin/magento config:show catalog/search/engine            # postgres
    bin/magento indexer:status                               # every index "Ready"
    curl -s -o /dev/null -w '%{http_code}\n' http://shop.example.com/                          # 200
    curl -s -o /dev/null -w '%{http_code}\n' 'http://shop.example.com/catalogsearch/result/?q=bag'   # 200

`app/etc/env.php` shows `'model' => 'postgresql'` for the database and `redis` for the cache and the sessions.

The first pages after an installation take some seconds each: in the default mode Magento builds its static files when
they are first asked for.

## Before real visitors

- **HTTPS.** Get a certificate (`certbot --nginx` does it for the site above) and set `web/secure/base_url` and
  `web/unsecure/base_url` to the `https://` address.
- **Production mode.** `bin/magento deploy:mode:set production`, or `MODE=production` for the script.
- **Connections.** `'persistent' => '1'` in `db/connection/default` of `app/etc/env.php`, or PgBouncer. Without either
  a page is slower, because PostgreSQL starts a process for each connection. `max_connections` must be above the number
  of PHP-FPM processes.
- **Cron.** `cron:install` adds the line to the crontab of `www-data`. The indexes and the e-mails depend on it.
- **Backups.** `pg_dump -Fc magento > shop.dump` holds the shop and its search. There is no search index to rebuild
  after a restore.
- **Admin sign-in.** Magento asks for two-factor authentication. Set it up with the e-mail that it sends, or see
  `bin/magento security:tfa:google:set-secret`.

Problems go to [issues](https://github.com/Genaker/postgento/issues).
