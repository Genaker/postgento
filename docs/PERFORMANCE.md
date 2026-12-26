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
