# PostGento

> ### Magento for the smart, with Postgres at its heart.

**Magento on PostgreSQL, made for the AI era.** One database for the shop, its search, its vectors and its services in
Go, Python, Node.js and Rust. No MySQL, no Java, no search cluster.

<p align="center">
  <img src="https://raw.githubusercontent.com/Genaker/postgento/main/docs/images/postgento-logo.png" alt="PostGento" width="320">
</p>

We had long thought that MySQL holds Magento back, most of all in shops of enterprise size. Kirill Morozov did the first
work: his module [mage-postgres-compatibility](https://github.com/kirmorozov/mage-postgres-compatibility) showed that
Magento can run on PostgreSQL, and PostGento is built on it. Thank you, Kirill.

**An Oracle adapter is also available:** [postgento-oracle](https://github.com/Genaker/postgento-oracle) runs the same Magento
on Oracle Database, for companies that already use it. It is ready for enterprise projects: start with a copy of
your shop. See [any database with an adapter](#any-database-with-an-adapter).

**Found a bug?** [Open an issue](https://github.com/Genaker/postgento/issues) or write to egorshitikov@gmail.com. Every
report helps.

## Search with AI, without a paid search service

Shops pay monthly for a search that understands customers. PostGento has it inside the database:

- **Search by meaning.** "Something warm for the winter" finds jackets, even when no product has these words. Words and
  meaning are combined in one result.
- **Search by words** with BM25, the ranking that OpenSearch and Elasticsearch use, with filters and category pages.
- **Recommendations.** Related, up-sell and cross-sell products are filled in from the vectors.
- **RAG for your own chat or agent.** One PHP interface answers a question in plain language with the right products.
- **No Java, no OpenSearch.** `--search-engine=postgres`, and the search runs where the products already are.
- **Free.** No fee per month, per search or per product. You pay only your AI provider for tokens, and search by words
  needs no AI at all.

How to switch it on: [postgento-search](https://github.com/Genaker/postgento-search).

## Faster where a shop is slow

| | MySQL 8.4 | PostGento | |
|---|---|---|---|
| Admin: orders by a part of an e-mail | 0.96 s | 0.007 s | **137 times faster** |
| Admin: customers by a part of an e-mail | 0.29 s | 0.006 s | **48 times faster** |
| Admin: orders by a part of a surname | 0.31 s | 0.016 s | **19 times faster** |
| Products by a part of the name | 2.2 s | 0.19 s | **12 times faster** |
| Products of a store sorted by price | 0.73 s | 0.12 s | **6 times faster** |
| Admin: product list sorted by name | 0.98 s | 0.22 s | **4 times faster** |
| Dashboard: totals of all orders | 0.46 s | 0.10 s | **4 times faster** |
| Stock updates from 8 processes at once | 10.2 s, 2,200 deadlocks | 3.2 s, no deadlocks | **3 times faster** |
| Report of all orders | 9.9 s | 4.6 s | **2 times faster** |
| Category page, its database queries | 139 ms | 103 ms | **1.3 times faster** |

### Attribute (EAV) queries

Magento keeps every value of a product in a row of its own, so a list with filters joins the same tables many times. PostgreSQL
runs most of these queries faster, and the optional [JSON index](https://github.com/Genaker/postgento-flat-index)
replaces the joins with one JSON document per product. One page of the admin's product list:

| | MySQL 8.4 | MariaDB 11.4 | PostGento | PostGento with the JSON index |
|---|---|---|---|---|
| Exact URL key | 391 ms | 705 ms | 44 ms | **2 ms** |
| Part of the name | 458 ms | 353 ms | 86 ms | **7 ms** |
| All products, sorted by name | 544 ms | 507 ms | 111 ms | **12 ms** |
| All products, sorted by price | 482 ms | 433 ms | 81 ms | **12 ms** |
| Filter by 3 attributes, sorted by name | 122 ms | 67 ms | 76 ms | **11 ms** |
| Filter by 7 attributes, sorted by name | 243 ms | 123 ms | 195 ms | **25 ms** |

118,000 products (124,914 for the attribute queries), 300,000 orders and 200,000 customers, all databases on the same
computer. How it was measured and all results: [Performance](docs/PERFORMANCE.md).

## Made to be changed by AI

- **Any language.** [GoGento](https://github.com/Genaker/GoGento), [PyGento](https://github.com/Genaker/PyGento),
  [NodeJento](https://github.com/Genaker/nodejento) and [RustGento](https://github.com/Genaker/RustGento) read and write
  the same database.
- **[Skills for agents](#skills-for-ai-agents)** install a shop, move it from MySQL, repair extensions and find slow queries.
- **About 8,500 integration tests** run on PostgreSQL after every change and tell an agent if it broke something.

## Versions

PostgreSQL 16 or later is the only database we support. PostGento is a thin fork of
[Mage-OS](https://github.com/mage-os/mageos-magento2), which is based on Magento Open Source 2.4.9. Only the current version
is supported; 2.4.8 and older are not.

## What is different from Mage-OS

| Part | Where |
|---|---|
| The PostgreSQL adapter: translates Magento's MySQL queries and schema | [postgento-compatibility](https://github.com/Genaker/postgento-compatibility) |
| Catalog search and vectors in PostgreSQL, optional; OpenSearch works too | [postgento-search](https://github.com/Genaker/postgento-search) |
| JSON index: product lists read from one JSON document per product, optional | [postgento-flat-index](https://github.com/Genaker/postgento-flat-index) |
| Changes to core classes, only where a module cannot do it. [All of them](docs/CORE-CHANGES.md) are offered to Mage-OS | this repository |

Which extensions and SQL work is described in
[COMPATIBILITY.md](https://github.com/Genaker/postgento-compatibility/blob/main/COMPATIBILITY.md).

## Any database with an adapter

Magento's core was tied to MySQL: the MySQL adapter was created by name, and MySQL's SQL was written straight into the
classes of the core. Moving to PostgreSQL meant fixing that first, and the result is not only for PostgreSQL. A module can
now bring the database connection, and the SQL that differs between databases goes through one interface. So a new
database needs an adapter, not another fork.

**Oracle is the second one.** [postgento-oracle](https://github.com/Genaker/postgento-oracle) runs the shop on Oracle
Database 23ai or newer: installation, storefront, orders, admin, indexers and import. It also moves an existing store from
MySQL. It is for companies that already have Oracle, the licence and the people who look after it, and do not want one more
kind of database for the shop.

| Database | Adapter | State |
|---|---|---|
| PostgreSQL 16 or later | [postgento-compatibility](https://github.com/Genaker/postgento-compatibility) | Supported, installed with PostGento |
| Oracle 23ai or later | [postgento-oracle](https://github.com/Genaker/postgento-oracle) | Ready for enterprise projects, start with a copy of your shop. It takes the place of the PostgreSQL adapter, a shop has one of them |

The changes in the core are offered to Mage-OS: [the list](docs/CORE-CHANGES.md).

## Installation

A shop needs four programs: **Nginx, PHP-FPM 8.4, PostgreSQL and Redis**. Elasticsearch and OpenSearch are not needed:
the catalog search runs in PostgreSQL. No Java, no search server, no second copy of the catalog.

An empty Ubuntu server, with one script:

    curl -fsSLO https://raw.githubusercontent.com/Genaker/postgento/main/install/ubuntu.sh
    sudo BASE_URL=http://shop.example.com/ ADMIN_EMAIL=you@example.com bash ubuntu.sh

Your own computer, with Docker:

    git clone https://github.com/Genaker/postgento.git shop && cd shop/install/docker
    docker compose up -d --build
    docker compose exec php bash install/docker/install.sh

**[Installation](docs/INSTALLATION.md)** has every step by hand, the Docker environment, Warden and the checks.

A machine that already has PHP 8.4 with `pdo_pgsql`, Composer, PostgreSQL 16 or later and Redis:

    git clone https://github.com/Genaker/postgento.git shop
    cd shop
    composer install

    bin/magento setup:install \
      --db-host=127.0.0.1 --db-name=magento --db-user=magento --db-password=secret \
      --base-url=http://localhost/ --backend-frontname=admin \
      --admin-user=admin --admin-password=ChangeMe123 --admin-email=admin@example.com \
      --admin-firstname=Admin --admin-lastname=User \
      --search-engine=postgres \
      --cache-backend=redis --cache-backend-redis-server=127.0.0.1 --cache-backend-redis-db=0 \
      --page-cache=redis --page-cache-redis-server=127.0.0.1 --page-cache-redis-db=1 \
      --session-save=redis --session-save-redis-host=127.0.0.1 --session-save-redis-db=2

`--search-engine=postgres` is the line that makes a search server unnecessary. Two extensions of PostgreSQL make the
search better and neither is required: [the search in PostgreSQL](docs/INSTALLATION.md#the-search-in-postgresql).
Composer also asks for `pdo_mysql`: core classes use its constants, and the command that moves an old shop reads MySQL
with it.

OpenSearch still works for a shop that has it: `--search-engine=opensearch --opensearch-host=127.0.0.1
--opensearch-port=9200`. Without `--search-engine` the installer expects OpenSearch, as in Mage-OS.

`bin/magento install` does the same step by step and asks for each setting.

### MySQL

The installer and the shop refuse MySQL and MariaDB: "Only PostgreSQL is available". The check can be switched off with
`allowMysql` in [`app/etc/postgento/di.xml`](app/etc/postgento/di.xml), and then `--db-engine=mysql` installs. That is not
what this fork is made for, and we do not support it.

### Composer

The whole of Magento is in this repository, so there are no `magento/*` packages to download. `composer.json` tells
Composer that they are already here (`replace`). The two PostGento modules come from their own repositories.

### Updates

    git pull
    composer install
    bin/magento setup:upgrade

### Moving a shop from MySQL

One command copies the old database to PostgreSQL and compares every table. The old shop is only read:
[Move a MySQL store to Postgres](https://github.com/Genaker/postgento-compatibility#move-a-mysql-store-to-postgres).

## Third-party extensions

Extensions are written for MySQL, and we do not promise that they work. Those that use Magento's own classes usually do.
SQL written by hand has to be rewritten, and that is a good job for an AI agent. First look at what is waiting:

    php .claude/skills/postgento-port-module/scan.php path/to/module

Of ten open source extensions that we scanned, five had no such SQL at all. A blog extension with 366 files needed four
small changes. Encrypted extensions cannot be repaired.

After that an extension is installed as usual, with `composer require vendor/extension` and `bin/magento setup:upgrade`.

## Skills for AI agents

They are in [`.claude/skills`](.claude/skills), and Claude Code finds them by itself. Other agents are led there by
[AGENTS.md](AGENTS.md). Ask in your own words, for example "move my shop from MySQL" or "make this module work here".

| Skill | What it does |
|---|---|
| [postgento-install](.claude/skills/postgento-install/SKILL.md) | From an empty machine to a working shop |
| [postgento-migrate](.claude/skills/postgento-migrate/SKILL.md) | Moves a shop from MySQL or MariaDB and checks it |
| [postgento-port-module](.claude/skills/postgento-port-module/SKILL.md) | Finds and rewrites the MySQL of an extension |
| [postgento-sql](.claude/skills/postgento-sql/SKILL.md) | Failed and slow queries |
| [postgento-core-change](.claude/skills/postgento-core-change/SKILL.md) | Change the core from a module, and send real fixes to Mage-OS |
| [postgento-services](.claude/skills/postgento-services/SKILL.md) | Services in Go, Python, Node.js and Rust, and vectors for AI |

## Documentation

- [Installation](docs/INSTALLATION.md): Ubuntu step by step, Docker, Warden, the search in PostgreSQL
- [Tests](docs/TESTING.md): what runs on GitHub, how to read it and how to run it yourself
- [Performance](docs/PERFORMANCE.md): next to MySQL, and the scenarios
- [Taking a new version of Mage-OS](docs/UPDATING.md)
- [Adapter](https://github.com/Genaker/postgento-compatibility): settings, connections, slow queries, maintenance
- [Search and vectors](https://github.com/Genaker/postgento-search)

## Licence

[OSL 3.0](LICENSE.txt), as Magento Open Source and Mage-OS. PostGento is an independent project. It is not made or
endorsed by Adobe or the Mage-OS Association.
