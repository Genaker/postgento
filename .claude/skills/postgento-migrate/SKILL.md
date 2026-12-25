---
name: postgento-migrate
description: Move an existing Magento Open Source or Mage-OS shop from MySQL or MariaDB to PostGento on PostgreSQL, with its data, extensions and theme, and check that nothing was lost. Use when asked to migrate, convert, move or switch a shop to PostgreSQL or PostGento.
---

# Move a shop from MySQL to PostGento

The old shop is only read. All work happens in a new installation, so the way back is to leave the old shop on.

The full description of the command is in `vendor/genaker/postgento-compatibility/README.md`, "Move a MySQL store to
Postgres". Read it before the first run.

## 1. Look at the old shop

Find out and write down for the user:

- The version. PostGento supports only its own current version. The old shop has to be on the same one, so upgrade it
  first, on MySQL, in a copy.
- The edition. Tables of Adobe Commerce with `row_id` (staging) are not supported. If `catalog_product_entity` has a
  column `row_id`, stop and tell the user.
- Third-party modules: `bin/magento module:status` and `composer show`. Each one is ported or left out.
- The size of the database and the largest tables. Logs and reports can often be left out with `--skip`.

## 2. Port the extensions first

Use the skill `postgento-port-module` for each module that stays, in a new installation with test data. A module that is
not ported is left out, together with its tables. Agree on that list with the user before the copy.

## 3. Rehearse

1. Install PostGento on an empty database (`postgento-install`), with the `crypt/key` of the old shop in
   `app/etc/env.php`. With another key, passwords of services and payment settings cannot be read.
2. Check without writing, then copy:

       export MYSQL_PWD='...'
       bin/magento postgento:migrate --host=old-server:3306 --dbname=magento --user=magento --dry-run
       bin/magento postgento:migrate --host=old-server:3306 --dbname=magento --user=magento
       bin/magento setup:upgrade
       bin/magento indexer:reindex
       bin/magento cache:flush

   Everything in the **new** database is replaced. Make sure it is the new one before you answer yes, and do not use
   `--yes` unless the user has agreed.
3. Copy `pub/media`. Check `web/unsecure/base_url` and the addresses of payment, mail and other services, so that a
   rehearsal does not send letters or take money.

Never put a password into the command line or into a file of the repository: use `MYSQL_PWD`.

## 4. Check

The command compares the number of rows and a total of every column with MySQL. A person looks at the rest:

- [ ] The report of the command names no table that somebody needs
- [ ] `bin/magento setup:db:status` is up to date and `var/log/sqltopostgres.log` is empty
- [ ] A category, a product, a search, a cart and an order as a guest and as a customer
- [ ] An old customer can log in; an old order opens in the admin panel; an invoice can be made
- [ ] The next order number follows the last one of the old shop
- [ ] Every ported module does its job

Write down how long the copy took: the shop is closed for that time, plus the reindex.

## 5. The day itself

Only with the user's word, step by step:

1. Old shop: `bin/magento maintenance:enable`, `bin/magento cron:remove`. Orders placed after this moment would be lost.
2. New shop: the commands of step 3 and the checks of step 4.
3. Switch the domain. Keep the old shop closed and its database untouched until the user says that it can go.

If something is wrong before the domain is switched, open the old shop again. After the first new order in PostgreSQL
there is no automatic way back.
