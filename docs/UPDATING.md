# Taking a new version of Mage-OS

This repository does not have the history of Mage-OS. Its first commit is a snapshot, and the message of that commit names
the commit of Mage-OS. A newer Mage-OS comes in as a patch between the two:

    git clone https://github.com/mage-os/mageos-magento2.git ../mage-os
    git -C ../mage-os diff --binary <old commit> <new commit> > update.patch

    git switch -c update
    git apply --3way --exclude='.github/*' --exclude=README.md --exclude=composer.lock update.patch

Conflicts are possible only in the core classes that PostGento changes, listed in [Core changes](CORE-CHANGES.md). When
Mage-OS has merged one of these pull requests, take its version of the files and delete the line from the list.

Then:

1. Run `composer update --lock`, or `composer update` for the packages that Mage-OS changed.
2. Commit with the new commit of Mage-OS in the message, so that the next update starts from it.
3. Open a pull request. The integration tests on Postgres run by themselves.

New SQL in core is what usually breaks. A query that Postgres refuses is written to `var/log/sqltopostgres.log`.

## In a shop, after its code has changed

After an update, and after a module is added, updated or removed, always in this order:

    bin/magento maintenance:enable
    rm -rf generated/code generated/metadata
    bin/magento cache:flush
    bin/magento setup:upgrade
    bin/magento setup:di:compile
    bin/magento cache:flush
    bin/magento maintenance:disable
    bin/magento indexer:reindex

Leave nothing out to save time, and remove the generated classes first: `cache:flush` itself fails with old ones. The cache and the generated classes keep names from the old code, and the next command then
fails with `Class ... does not exist`. `setup:upgrade --keep-generated` is only for a shop whose classes were compiled from
the same code elsewhere. In production mode run `bin/magento setup:static-content:deploy` too, before the maintenance mode
ends, and restart PHP-FPM if OPcache does not look for changed files.

Before the code of a module is removed, run `bin/magento module:disable` for it. Its settings and classes are in the cache
until then.
