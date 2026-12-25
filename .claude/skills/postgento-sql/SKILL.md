---
name: postgento-sql
description: Find and fix a failed or slow query in PostGento (Magento on PostgreSQL). Use for SQLSTATE errors, entries in sqltopostgres.log, slow pages, slow indexers, slow admin grids, high load of PostgreSQL, or questions about its indexes and settings for Magento.
---

# Failed and slow queries

## A query failed

`var/log/sqltopostgres.log` has every statement that PostgreSQL refused, with the error. Find who sent it:

1. SQL text of a third-party module: fix the module, see `postgento-port-module`.
2. SQL that Magento's own classes built, or SQL text in `app/code/Magento` and `lib/internal`: an error of PostGento.
   Look for it in `vendor/genaker/postgento-compatibility/COMPATIBILITY.md` first; it may be a known gap.
   - Text in a core class: change the class here so that it uses `Select` or a method of the connection.
   - A rule that many queries need: change the adapter in its own repository,
     [postgento-compatibility](https://github.com/Genaker/postgento-compatibility), with a test in `Test/Integration/DB`
     and a line in `COMPATIBILITY.md`.
3. `current transaction is aborted`: not the cause. The statement before it failed and its error was caught.

Repeat the query in a test before the fix. Do not catch the error, and do not change what Magento's query means.

## A page or a command is slow

    bin/magento dev:query-log:enable --include-all-queries=false --query-time-threshold=0.05 --include-index-check=true
    # open the page or run the command
    bin/magento dev:query-log:disable

`var/debug/db.log` then has every query over 50 ms with its values and the code that sent it, and the plan if something is
wrong with it. It holds data of customers: do not copy it anywhere, and delete it afterwards.

Many short queries instead of a long one:

- Connections: `'persistent' => '1'` in `db/connection/default` of `app/etc/env.php`, or PgBouncer with
  `pool_mode = session`. Measure this first; it doubled the time of a page in our test.
- A module that loads products one by one in a loop.

One long query:

1. `EXPLAIN (ANALYZE, BUFFERS)` with the real values, in `psql`. It runs the query, so only for `SELECT`.
2. Expected and real rows differ ten times or more: `bin/magento postgento:maintenance analyze`, then look again.
3. `Seq Scan` of a large table with few rows left: an index is missing. Declare it in `db_schema.xml`; an index made by
   hand disappears or stops `setup:upgrade`. A part of a text (`LIKE '%...%'`) needs `pg_trgm`; an index declared as
   `fulltext` becomes one.
4. A sort of a large table for one page: an index in the order of the page, with the primary key at its end.

Compare the time before and after, five runs each, on data as large as the real shop has. Remove an index that did not help:
each one makes writing slower.

## Settings of PostgreSQL

Start with these and change one at a time: `shared_buffers` a quarter of the memory, `effective_cache_size` three quarters,
`random_page_cost = 1.1` on an SSD, `max_connections` above the number of PHP-FPM processes. Do not switch `fsync` off in
a shop that takes orders.
