# PostGento

Magento on PostgreSQL. PostGento is a thin fork of [Mage-OS](https://github.com/mage-os/mageos-magento2): the same shop,
the same modules and extensions, with PostgreSQL as the main database. MySQL still works.

**Status: testing.** Do not run a live shop on it yet.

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

## Tests

Every change runs Magento's own integration tests on PostgreSQL, in 18 parallel parts, and the tests of both modules:
[`postgres-integration-tests.yml`](.github/workflows/postgres-integration-tests.yml).

## Licence

[OSL 3.0](LICENSE.txt), as Magento Open Source and Mage-OS. PostGento is an independent project. It is not made or
endorsed by Adobe or the Mage-OS Association.
