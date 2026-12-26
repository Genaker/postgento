# Performance

The aim: no slower than Magento on MySQL, which is here only to compare with. Queries and logic of Magento are not changed; all the work is in the adapter
and in how the database is set up.

## Run it yourself

On GitHub, open Actions, choose **Performance, MySQL and Postgres** and press Run workflow. It installs both shops on one
machine, creates the same test data with Magento's own generator and prints a table. The machines of GitHub are small and
shared, so look at large differences and compare the two rounds.

On your own machine, with a disposable database and test data:

    bin/magento setup:perf:generate-fixtures setup/performance-toolkit/profiles/ce/medium.xml
    php dev/tests/postgres-performance/scenarios.php --runs=7 > postgres.jsonl

Do the same in a shop on MySQL, then:

    php dev/tests/postgres-performance/compare.php mysql.jsonl postgres.jsonl

The [scenarios](../dev/tests/postgres-performance/scenarios.php) call Magento's collections, repositories and indexers:
product lists, order and customer grids, saving, checkout and reindexing.

## Measured on 23 and 24 December 2026

One computer (6 cores, 16 GB), no Docker. Postgres 18.6 and MySQL 8.4.11, 1 GB of cache each, a write to disk for every
commit. The same data in both, already in memory, and the results of the queries were the same. Connections are
persistent.

### Catalog, 118,000 products and 1.7 million attribute values

| Scenario | MySQL | Postgres |
|---|---|---|
| Category page, all of its 305 queries, median of 6 different pages | 139 ms | 103 ms |
| Product page, all of its 63 queries, median of 24 different pages | 20 ms | 17 ms |
| Products: part of the name | 2.2 s | 0.19 s |
| Products of a store sorted by price | 0.73 s | 0.12 s |
| Admin product list sorted by name | 0.98 s | 0.22 s |
| Products: price, color and status | 35 ms | 17 ms |
| Open 50 products one by one | 0.35 s | 0.34 s |
| Export 5,000 products with all attributes | 0.67 s | 0.63 s |
| Mass update of attributes | 0.95 s | 0.96 s |

### Attribute (EAV) queries, 124,914 products and 1.9 million attribute values

Measured on 26 December 2026, with MariaDB 11.4.13 added and set up like the other two. "JSON index" is Postgres with the
optional module [postgento-flat-index](https://github.com/Genaker/postgento-flat-index). The time is that of a whole
Magento product collection: counting the products, reading one page and loading its values, PHP included. Each number is the
median of six calls with different values in the filters, the mean of two rounds. All four returned the same products in the
same order.

| Admin, 20 products on a page | MySQL | MariaDB | Postgres | JSON index |
|---|---|---|---|---|
| Exact URL key | 391 ms | 705 ms | 44 ms | 2 ms |
| Part of the name | 458 ms | 353 ms | 86 ms | 7 ms |
| All products, sorted by name | 544 ms | 507 ms | 111 ms | 12 ms |
| All products, sorted by price | 482 ms | 433 ms | 81 ms | 12 ms |
| Price, color and status, sorted by name | 122 ms | 67 ms | 76 ms | 11 ms |
| Status, visibility, color, size, tax class, price and URL key, sorted by name | 243 ms | 123 ms | 195 ms | 25 ms |

A store view needs two joins for an attribute, its own value and the default one:

| Store view, 24 products on a page | MySQL | MariaDB | Postgres | JSON index |
|---|---|---|---|---|
| Part of the name | 1,443 ms | 551 ms | 80 ms | 78 ms |
| All products, sorted by name | 2,203 ms | 2,044 ms | 1,109 ms | 931 ms |
| All products, sorted by price | 3,152 ms | 2,897 ms | 749 ms | 827 ms |
| Price, color and status, sorted by price | 133 ms | 79 ms | 90 ms | 21 ms |
| Eight attributes, sorted by price | 296 ms | 162 ms | 254 ms | 45 ms |
| Values of 200 products, attributes of a catalog page | 23 ms | 20 ms | 22 ms | 5 ms |

MariaDB is faster than Postgres without the JSON index where a filter joins many attributes and leaves few products.
The JSON index does not help a store view that sorts the whole catalog.

### Orders and customers, 300,000 orders and 200,000 customers

| Scenario | MySQL | Postgres |
|---|---|---|
| Orders: part of an email, rare domain | 0.96 s | 0.007 s |
| Orders: search field, part of a surname | 0.31 s | 0.016 s |
| Customers: part of an email | 0.29 s | 0.006 s |
| Order grid, newest first | 0.6 ms | 0.7 ms |
| Order grid, page 50 | 40 ms | 14 ms |
| Dashboard: totals of all orders | 0.46 s | 0.10 s |
| Rebuild the report of all orders | 9.9 s | 4.6 s |

### Import and indexers

| Scenario | MySQL | Postgres |
|---|---|---|
| Import 3,000 new products | 13.0 s | 12.4-13.0 s |
| Import 50 new configurable products | 1.6 s | 1.6-1.7 s |
| All indexers, 125,000 products | 228 s | 197 s |
| 100 batches of 1,000 stock rows | 4.3 s | 2.6 s |
| The same from 8 processes at once | 10.2 s, about 2,200 deadlocks | 3.2 s, no deadlocks |

**Put `product_websites` and `categories` into the file of an import that updates products.** Without these columns Magento
loads every product completely, one by one, only to read its websites and categories. Changing the price of 1,500 products
took 10.5 s from a file with `sku,price`, and 3.4 s with the two columns added, on 26 December 2026. This is how Magento's
import works with any database; see [magento2#41834](https://github.com/magento/magento2/issues/41834).

### Where MySQL is faster

| Scenario | MySQL | Postgres |
|---|---|---|
| Category page without persistent connections | 0.14 s | 0.25 s |
| Product page without persistent connections | 33 ms | 69 ms |
| Bulk load of 100,000 rows into the order grid | 7 s | 14 s |
| An indexer query of 15 tables for 10 products | 1.4 ms | 5.7 ms |
| `setup:install` | 93-98 s | 103-108 s |

On a small shop two more scenarios were slower, in both rounds on GitHub (1,200 products, 25 December 2026):

| Scenario | MySQL | Postgres |
|---|---|---|
| Products of a store sorted by price | 14 ms | 20-21 ms |
| Mass update of 500 products | 296-300 ms | 392-407 ms |

With 118,000 products the first one is faster on Postgres and the second one equal, as the tables above show. In the same
run reindexing took 0.63 to 0.85 of the time of MySQL, and saving products and placing orders took as long.

So switch persistent connections on: see
[Connections](https://github.com/Genaker/postgento-compatibility#connections). The bulk load is slower because of the
index that makes the search by a part of a text fast.

Search in Postgres next to OpenSearch is measured in the
[search module](https://github.com/Genaker/postgento-search#speed-next-to-opensearch).

## A million orders

The search box of the order grid asks for `LIKE '%text%'` in four columns (`increment_id`, `billing_name`,
`shipping_name`, `customer_email`), once for the list and once for the count. Measured directly in the databases on a
copy of `sales_order_grid` with 1,000,000 rows and Magento's indexes, on 26 December 2026. Times are medians of 7 runs,
list and count together.

| Search | MySQL 8.4 | PostgreSQL 18 |
|---|---|---|
| Part of an e-mail, 4 orders found | 2,846 ms | 12 ms |
| Part of an e-mail, 63 orders found | 1,615 ms | 12 ms |
| Part of a surname, 41,985 orders found | 1,294 ms | 95 ms |
| 8 people at once, each another customer (time of one of them) | 4,710 ms | 28 ms |

The list alone is quick on both when the text is common, because the newest 20 orders are found at once: 1 ms on MySQL
and 2 ms on Postgres for the surname.

## Attribute values of one category page

The query that every product list runs after it has chosen its products. Median of 50 different pages, through Magento's
product collection, 124,914 products.

| Products on the page | MySQL 8.4 | PostgreSQL 18 | With the JSON index |
|---|---|---|---|
| 12 | 4.8 ms | 2.4 ms | 0.8 ms |
| 36 | 5.8 ms | 3.7 ms | 1.0 ms |

## Services next to Magento

Small programs (less than 100 lines each) built on GoGento, RustGento, NodeJento and PyGento, and Magento's REST API,
all on the same Postgres database. Average time of one request after another; the last column is requests a second with
8 at once.

| | 20 products | A customer | Orders of the customer | Product requests a second |
|---|---|---|---|---|
| Magento REST API | 232 ms | 83 ms | 95 ms | 18 |
| GoGento | 6.0 ms | 0.5 ms | 0.6 ms | 620 |
| RustGento | 5.1 ms | 0.6 ms | 0.7 ms | 707 |
| NodeJento | 3.1 ms | 0.9 ms | 1.2 ms | 388 |
| PyGento | 12.8 ms | 2.4 ms | 2.9 ms | 109 |

This is not a comparison of equal work. Magento checks access rights and runs its plugins, the small programs do not.
GoGento and RustGento also return prices, stock, images and categories; NodeJento and PyGento return the attributes only.
Magento ran in production mode with OPcache on PHP's own web server with 8 workers. The customer has 3 orders.
