# Tests

| What | Where | Runs |
|---|---|---|
| Magento's own integration tests that concern the database, about 8,800, on Postgres | [`postgres-integration-tests.yml`](../.github/workflows/postgres-integration-tests.yml), 18 parts at once | Every push and pull request |
| Integration tests of the adapter and of the search module | The same workflow, parts `adapter` and `search` | The same |
| Installation on Postgres, `setup:db:status`, a guest order, compilation, unit tests of both modules, browser tests | [`postgres-adapter.yml`](../.github/workflows/postgres-adapter.yml) | The same |
| Magento's tests of the REST and GraphQL API | The first workflow, Run workflow, tests `api`; also a part of the next one | By hand, before a release |
| The same integration tests on Postgres 17 and 16 | [`before-release.yml`](../.github/workflows/before-release.yml), Run workflow | By hand, before a release |
| The same integration tests on MySQL, to compare; MySQL itself is not supported | The first workflow, Run workflow, database `mysql` | By hand |
| All of Magento's integration tests, about 14,000 | The first workflow, Run workflow, `all` | By hand, after an [update](UPDATING.md) from Mage-OS |
| Speed on MySQL and Postgres | [`performance.yml`](../.github/workflows/performance.yml), see [Performance](PERFORMANCE.md) | By hand, and when the modules change |

## Reading the result

The job **Summary** lists the failed tests. Some tests of Magento cannot pass on Postgres, for example those that compare
the text of a query with MySQL's quotes, and some fail on every database. They are in
[`known-failures.txt`](../.github/postgres/known-failures.txt) with the reason, and the run stays green with them. Any
other failure makes it red.

A failed test runs once more without the tests before it. If it passes then, only its neighbours were in the way: the
summary mentions it, and the run stays green.

If a test fails on Postgres, run the workflow with the database `mysql` first. If it fails there too, the reason is not
Postgres.

## On your own machine

Create an empty database and describe it in `dev/tests/integration/etc/install-config-mysql.php`; the name of the file is
Magento's, it is the same for Postgres:

```php
<?php
return [
    'db-engine' => 'postgresql',
    'db-host' => '127.0.0.1',
    'db-user' => 'magento',
    'db-password' => 'magento',
    'db-name' => 'magento_integration_tests',
    'backend-frontname' => 'backend',
    'search-engine' => 'opensearch',
    'opensearch-host' => '127.0.0.1',
    'opensearch-port' => '9200',
    'admin-user' => \Magento\TestFramework\Bootstrap::ADMIN_NAME,
    'admin-password' => \Magento\TestFramework\Bootstrap::ADMIN_PASSWORD,
    'admin-email' => \Magento\TestFramework\Bootstrap::ADMIN_EMAIL,
    'admin-firstname' => \Magento\TestFramework\Bootstrap::ADMIN_FIRSTNAME,
    'admin-lastname' => \Magento\TestFramework\Bootstrap::ADMIN_LASTNAME,
];
```

The adapter's tests take seconds, so start with them:

    cd dev/tests/integration
    ../../../vendor/bin/phpunit ../../../vendor/genaker/postgento-compatibility/Test/Integration/DB
    ../../../vendor/bin/phpunit testsuite/Magento/Catalog

## Which tests are left out

PostGento changes the database and nothing else, so tests of the layout, static files, Content Security Policy, delivery
services and similar parts do not run after a push. The list is in
[`without-database.txt`](../.github/postgres/without-database.txt). If you change one of these parts, take its line out.

## Why 18 parts

GitHub runs 20 jobs at once for free: 18 parts of Magento, the adapter and the search module. More parts would wait in
line. The parts are made equally long with the times in [`test-times.txt`](../.github/postgres/test-times.txt).

## Browser tests

[`dev/tests/browser`](../dev/tests/browser) opens the shop in Chrome with [Playwright](https://playwright.dev/). The
tests check that the main pages work, not every feature:

- **Storefront:** a category with products and prices, sorting, filters by color and price, the search,
  the advanced search.
- **Cart and checkout, as a guest:** a simple and a configurable product, a changed quantity, a removed product, an order
  with one and with several products paid by check or money order, and a checkout without an address.
- **Customer:** a registration, a login with a wrong and with the right password, a product in the wish list, and an
  order that the customer finds in the account with its address.
- **Other pages:** the home page, a page that does not exist, two products in the comparison list, a review, and the
  newsletter.
- **Admin:** the login; search, filters and sorting in the lists of orders, products and customers; an order that is
  invoiced, shipped and refunded; a product that is created, changed and deleted; and every other main page opens.
- **From the admin to the shop:** a new product with a long description, Ukrainian and German letters and an emoji; a SKU
  that is taken; a category whose address changes; a long page; a coupon.
- **The whole shop, after all the others:** indexes updated on save, by the schedule and after they were marked as out of
  date; a price rule; the sales report; a new customer in the list. `run-index-jobs.php` does what cron would do.

A test also fails when a page has a JavaScript error or the server answers with an error.

They need Node 20, Chrome, and a test shop with the base URL `http://127.0.0.1:8082/`, web server rewrites
(`--use-rewrites=1`), `admin` as the address of the admin (`--backend-frontname=admin`) and the administrator `admin`
with the password `Test12345x`, or another one in `ADMIN_USER` and `ADMIN_PASSWORD`. In the root of the shop:

    bin/magento setup:static-content:deploy -f en_US --theme Magento/luma --theme Magento/backend
    php dev/tests/browser/shop-data.php
    cd dev/tests/browser && npm ci && npm test

`shop-data.php` creates a category, four products, two customers and their orders, and turns off the secret keys in the
addresses of the admin, so use it only in a test shop. `npm test -- --ui` shows every step in a window. On GitHub, the
report of a failed run is in its artifact `browser-tests`; open a `trace.zip` from it with `npx playwright show-trace`.

## Changing a module

The adapter and the search module have their own repositories, and a push there runs these tests with the changed module.
To use a new version in PostGento, tag it in the module's repository and run `composer update genaker/*` here.
