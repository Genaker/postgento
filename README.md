# PostGento

**Magento on PostgreSQL, made for the AI era.** One database for the shop, its search, its vectors and its services in
Go, Python, Node.js and Rust.

PostgreSQL is the only database we support. PostGento is developed, tested and tuned for it, not for MySQL or MariaDB.

**Status: testing.** Do not run a live shop on it yet.

PostGento is a thin fork of [Mage-OS](https://github.com/mage-os/mageos-magento2), which is based on Magento Open Source
2.4.9. Only the current version is supported; 2.4.8 and older are not.

## Why

- **Everything in one place.** Catalog search with BM25, vectors for search by meaning, recommendations and RAG, and maps
  are extensions of the database that already has the products. No second cluster to keep in step.
- **Faster where a shop is slow.** A part of a product name in 118,000 products: 0.19 s, on MySQL 2.2 s. A part of an
  e-mail in 300,000 orders: 0.007 s and 0.96 s. A category page: 103 ms and 139 ms. Also where it is slower:
  [Performance](docs/PERFORMANCE.md).
- **Any language.** [GoGento](https://github.com/Genaker/GoGento), [PyGento](https://github.com/Genaker/PyGento),
  [NodeJento](https://github.com/Genaker/nodejento) and [RustGento](https://github.com/Genaker/RustGento) read and write
  the same database.
- **Made to be changed by agents.** The repository has [skills](#skills-for-ai-agents) that install a shop, move it from
  MySQL, repair extensions and find slow queries, and about 14,000 integration tests that tell an agent if it broke
  something.

## What is different from Mage-OS

| Part | Where |
|---|---|
| The PostgreSQL adapter: translates Magento's MySQL queries and schema | [postgento-compatibility](https://github.com/Genaker/postgento-compatibility) |
| Catalog search and vectors in PostgreSQL, optional; OpenSearch works too | [postgento-search](https://github.com/Genaker/postgento-search) |
| Small changes to core classes that built MySQL-only SQL | this repository |

Which extensions and SQL work is described in
[COMPATIBILITY.md](https://github.com/Genaker/postgento-compatibility/blob/main/COMPATIBILITY.md).

## Installation

You need PHP 8.4 with `pdo_pgsql`, Composer, PostgreSQL 16 or later and OpenSearch. Composer also asks for `pdo_mysql`:
core classes use its constants, and the command that moves an old shop reads MySQL with it.

    git clone https://github.com/Genaker/postgento.git shop
    cd shop
    composer install

    bin/magento setup:install \
      --db-host=127.0.0.1 --db-name=magento --db-user=magento --db-password=secret \
      --base-url=http://localhost/ --backend-frontname=admin \
      --admin-user=admin --admin-password=ChangeMe123 --admin-email=admin@example.com \
      --admin-firstname=Admin --admin-lastname=User \
      --search-engine=opensearch --opensearch-host=127.0.0.1 --opensearch-port=9200

To run without OpenSearch, see the [search module](https://github.com/Genaker/postgento-search).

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
| [postgento-services](.claude/skills/postgento-services/SKILL.md) | Services in Go, Python, Node.js and Rust, and vectors for AI |

## Documentation

- [Tests](docs/TESTING.md): what runs on GitHub, how to read it and how to run it yourself
- [Performance](docs/PERFORMANCE.md): next to MySQL, and the scenarios
- [Taking a new version of Mage-OS](docs/UPDATING.md)
- [Adapter](https://github.com/Genaker/postgento-compatibility): settings, connections, slow queries, maintenance
- [Search and vectors](https://github.com/Genaker/postgento-search)

## Licence

[OSL 3.0](LICENSE.txt), as Magento Open Source and Mage-OS. PostGento is an independent project. It is not made or
endorsed by Adobe or the Mage-OS Association.
