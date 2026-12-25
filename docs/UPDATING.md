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
