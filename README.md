# PostGento

Magento on PostgreSQL. PostGento is a thin fork of [Mage-OS](https://github.com/mage-os/mageos-magento2): the same shop,
the same modules and extensions, with PostgreSQL as the main database. MySQL still works.

**Status: testing.** Do not run a live shop on it yet.

Only the current version is supported. It follows the latest Mage-OS, which is based on Magento Open Source 2.4.9.
Magento 2.4.8 and older are not supported.

## What is different from Mage-OS

| Part | Where |
|---|---|
| The PostgreSQL adapter: translates Magento's MySQL queries and schema | [postgento-compatibility](https://github.com/Genaker/postgento-compatibility) |
| Catalog search and vectors in PostgreSQL, optional; OpenSearch works too | [postgento-search](https://github.com/Genaker/postgento-search) |
| Small changes to core classes that built MySQL-only SQL | this repository |

Which extensions and SQL work is described in
[COMPATIBILITY.md](https://github.com/Genaker/postgento-compatibility/blob/main/COMPATIBILITY.md).

## Installation

You need PHP 8.4 with `pdo_pgsql`, Composer, PostgreSQL 16 or later and OpenSearch.

    git clone https://github.com/Genaker/postgento.git shop
    cd shop
    composer install

    bin/magento setup:install --db-engine=postgresql \
      --db-host=127.0.0.1 --db-name=magento --db-user=magento --db-password=secret \
      --base-url=http://localhost/ --backend-frontname=admin \
      --admin-user=admin --admin-password=ChangeMe123 --admin-email=admin@example.com \
      --admin-firstname=Admin --admin-lastname=User \
      --search-engine=opensearch --opensearch-host=127.0.0.1 --opensearch-port=9200

To run without OpenSearch, see the [search module](https://github.com/Genaker/postgento-search).

### Composer

The whole of Magento is in this repository, so there are no `magento/*` packages to download. `composer.json` tells
Composer that they are already here (`replace`). The two PostGento modules come from their own repositories, and other
extensions install as usual:

    composer require vendor/extension
    bin/magento setup:upgrade

### Updates

    git pull
    composer install
    bin/magento setup:upgrade

### Moving a shop from MySQL

The adapter has a command that copies a MySQL database to Postgres and checks every table:
[Move a MySQL store to Postgres](https://github.com/Genaker/postgento-compatibility#move-a-mysql-store-to-postgres).

## Documentation

- [Tests](docs/TESTING.md): what runs on GitHub, how to read it and how to run it yourself
- [Performance](docs/PERFORMANCE.md): MySQL and Postgres side by side, and the scenarios
- [Taking a new version of Mage-OS](docs/UPDATING.md)
- [Adapter](https://github.com/Genaker/postgento-compatibility): settings, connections, slow queries, maintenance
- [Search and vectors](https://github.com/Genaker/postgento-search)

## Licence

[OSL 3.0](LICENSE.txt), as Magento Open Source and Mage-OS. PostGento is an independent project. It is not made or
endorsed by Adobe or the Mage-OS Association.
