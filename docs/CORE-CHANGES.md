# Core changes

What differs from Mage-OS in its own files. Everything else is in the modules, or in files that Mage-OS does not have. How
to decide where a change belongs: [postgento-core-change](../.claude/skills/postgento-core-change/SKILL.md).

Each change is offered to Mage-OS. Once it is merged there and comes back with an [update](UPDATING.md), its line can go.

| Change | Files | Pull request |
|---|---|---|
| Methods of the connection instead of MySQL-only SQL where they already existed | 17 | [#616](https://github.com/mage-os/mageos-magento2/pull/616) |
| Only grouped columns and aggregates in the selects of the category, price and attribute indexers | 4 | [#669](https://github.com/mage-os/mageos-magento2/pull/669) |
| New methods for SQL that had none (`SqlDialectInterface`), and a module can provide the database connection (`ConnectionAdapterRegistrar`), also during setup | 23 | [#679](https://github.com/mage-os/mageos-magento2/pull/679) |
| Bug: only the first media asset lost its links; canceled orders were recognised by the label of their status | 2 | [#681](https://github.com/mage-os/mageos-magento2/pull/681) |
| Values and queries that only work because MySQL is lenient | 5 | [#682](https://github.com/mage-os/mageos-magento2/pull/682) |
| Bug in the test framework: a process forked by a test deleted the modules of the other tests | 1 | [#683](https://github.com/mage-os/mageos-magento2/pull/683) |
| Bug: the shop did not start after `setup:di:compile` | 2 | [#644](https://github.com/mage-os/mageos-magento2/pull/644), by David Lambauer |

`~0` in the price and position SQL ([#670](https://github.com/mage-os/mageos-magento2/pull/670)) is translated by the
adapter here, so these files are not changed.

The list of files:

    git diff --stat $(git rev-list --max-parents=0 HEAD) HEAD -- app/code/Magento lib/internal setup/src ':!*/Test/*'
