---
name: postgento-port-module
description: Make a third-party Magento 2 module work on PostGento (PostgreSQL). Finds MySQL-only SQL, rewrites it, checks the schema and proves the result with tests. Use when an extension fails with SQLSTATE, a syntax error or a missing function on PostgreSQL, when asked to port, fix, convert or rewrite a Magento module for PostGento, or before installing any extension.
---

# Port a third-party module to PostgreSQL

PostGento does not promise that extensions written for MySQL work. The adapter translates what Magento's own classes
build; SQL written by hand in a module is the module's to fix. Fix the module, never the adapter, and never add a layer
that rewrites SQL text.

## 1. Look before you change

    php .claude/skills/postgento-port-module/scan.php path/to/module

It prints the file, the line and what to use instead. It reads text, so it finds SQL that is never run and misses SQL
that is put together from pieces. Then read:

- `etc/db_schema.xml`: works as it is. `Setup/InstallSchema.php` and `UpgradeSchema.php`: work when they use
  `$connection->newTable()` and `addColumn()`; raw `ALTER TABLE` and `CREATE TABLE` do not.
- Everything that calls `query(`, `fetch*(`, `Zend_Db_Expr`, `rawQuery`, `multiQuery`, `exec(`.
- Connections of its own: `new \PDO('mysql:...')`, `mysqli_`. Take `ResourceConnection` instead.
- What the module does. If it is small, or most of it is SQL, writing it anew is quicker than repairing it: `db_schema.xml`,
  resource models and `Select`, no SQL text. Ask the user first, and agree on what it has to do.

Work on a copy in `app/code/Vendor/Module` or in the user's own fork, never in `vendor/`, where the next `composer install`
deletes the change. Keep the licence and the names of the authors. A paid module may be changed for the shop that bought
it; do not publish it.

## 2. Rewrite

In this order. The first two work on any database and need no knowledge of PostgreSQL.

1. **Build the query with `Select`.** `$connection->select()`, `limit()`, `group()`, `having()`: loose `GROUP BY`, aliases
   in `HAVING`, `LIKE` without case and the order of rows then behave as the module expects.
2. **Methods of the connection** (`$connection` from `Magento\Framework\App\ResourceConnection`).
3. **PostgreSQL's own SQL**, where neither is enough.

| MySQL in the module | Write |
|---|---|
| `DATE_FORMAT(d, '%Y-%m-%d')` | `$connection->getDateFormatSql('d', '%Y-%m-%d')` |
| `DATE_SUB(d, INTERVAL 5 DAY)` | `$connection->getDateSubSql('d', 5, AdapterInterface::INTERVAL_DAY)` |
| `DATE(d)`, `YEAR(d)` | `getDatePartSql('d')`, `getDateExtractSql('d', AdapterInterface::INTERVAL_YEAR)` |
| `DATEDIFF(NOW(), d)` | `CURRENT_DATE - d::date` |
| `CURDATE()`, `FROM_UNIXTIME(n)` | `CURRENT_DATE`, `TO_TIMESTAMP(n)::timestamp(0)` |
| `IFNULL(name, 0)`, `IF(a, name, 0)` | `getIfNullSql('name', "'0'")`, `getCheckSql('a', 'name', "'0'")`: both values of one type |
| `GROUP_CONCAT(x SEPARATOR ',')` | `$connection->getGroupConcatSql('x', ',')` |
| `ORDER BY FIELD(id, 2, 1)` | `$connection->getFieldSql('id', [2, 1])` |
| `ORDER BY RAND()` | `$connection->orderRand($select)` |
| `SUBSTRING_INDEX(s, ',', 1)` | `SPLIT_PART(s, ',', 1)` |
| `JSON_EXTRACT(j, '$.a')` | `j::jsonb ->> 'a'` |
| `CAST(x AS UNSIGNED)`, `a DIV b` | `CAST(x AS INTEGER)`, `a / b` of whole numbers |
| `a <=> b`, `a && b` | `a IS NOT DISTINCT FROM b`, `a AND b` |
| `REPLACE INTO`, `INSERT ... SET` | `$connection->insertOnDuplicate($table, $rows, $columnsToUpdate)`, `insert($table, $row)` |
| `INSERT IGNORE` | `$connection->insertArray($table, $columns, $rows, AdapterInterface::INSERT_IGNORE)` |
| `UPDATE a LEFT JOIN b SET ...` | `$connection->updateFromSelect($select, ['a' => $table])` |
| `DELETE a FROM a JOIN b` | `$connection->deleteFromSelect($select, 'a')` |
| `UPDATE ... LIMIT n` | Select the ids first, then `update()` with `id IN (?)` |
| `LIMIT 20, 10` | `$select->limit(10, 20)` |
| `SELECT @row := @row + 1` | `ROW_NUMBER() OVER (ORDER BY id)` |
| `SELECT LAST_INSERT_ID()` | `$connection->lastInsertId($table)`, right after `insert()` |
| `SQL_CALC_FOUND_ROWS` | A second query with `COUNT(*)`; collections have `getSize()` |
| `SHOW COLUMNS`, `DESCRIBE`, `SHOW INDEX` | `describeTable()`, `tableColumnExists()`, `getIndexList()` |
| `ALTER TABLE`, `CREATE TABLE` | `db_schema.xml` |
| `SET FOREIGN_KEY_CHECKS = 0`, `SET SESSION sql_mode` | Delete it; around schema work use `startSetup()` and `endSetup()` |
| `FORCE INDEX`, `STRAIGHT_JOIN` | Delete it, then look at the plan (`postgento-sql`) |
| `CREATE TRIGGER ...` | `Magento\Framework\DB\Ddl\Trigger` and `$connection->createTrigger()`, or better an observer |
| `LOCK TABLES` | A transaction with `$select->forUpdate()`, or `LockManagerInterface` |

`getGroupConcatSql()` and `getFieldSql()` belong to `Magento\Framework\DB\Adapter\SqlDialectInterface`.

What fails without an error message about syntax:

- Text compared with `=` tells `Abc` from `abc`, except SKU, e-mail and similar columns (`CaseInsensitiveColumns`).
- `''` or `'abc'` in a number column, `0000-00-00` in a date. The adapter repairs this for inserts through the
  connection, not in SQL text. Send `null` or a number.
- `1 / 2` is `0`, `1 / 0` is an error. Write `1.0 / 2` and `NULLIF(x, 0)`.
- After an error inside a transaction PostgreSQL refuses the following queries until a rollback. Code that catches a
  duplicate key and goes on must use `insertOnDuplicate()`.
- A caught exception hides the failure. Look into `var/log/sqltopostgres.log`, not only at the page.

Everything the adapter does and does not translate is in `vendor/genaker/postgento-compatibility/COMPATIBILITY.md`.

## 3. Prove it

1. Write an integration test for each query you changed, with rows that would show a wrong result: an empty value, two
   equal rows, upper and lower case, no rows at all. How to run it: `docs/TESTING.md`.
2. Install and use the module:

       : > var/log/sqltopostgres.log
       bin/magento module:enable Vendor_Module && bin/magento setup:upgrade
       bin/magento setup:db:status
       bin/magento setup:di:compile
       cat var/log/sqltopostgres.log

   Open its pages in the shop and in the admin panel, save its settings, run its cron jobs and commands. An empty log
   means that the queries which ran are right, not that all of them ran.
3. Tell the user what was changed, which parts were not tried, and which parts of the module you left out.
