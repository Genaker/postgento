# Core changes

What differs from Mage-OS in its own files. Everything else is in the modules, or in files that Mage-OS does not have. How
to decide where a change belongs: [postgento-core-change](../.claude/skills/postgento-core-change/SKILL.md).

Each change is offered to Mage-OS. Once it is merged there and comes back with an [update](UPDATING.md), its line can go.

| Change | Files | Pull request |
|---|---|---|
| Methods of the connection instead of MySQL-only SQL where they already existed | 17 | [#616](https://github.com/mage-os/mageos-magento2/pull/616) |
| Only grouped columns and aggregates in the selects of the category, price and attribute indexers | 4 | [#669](https://github.com/mage-os/mageos-magento2/pull/669) |
| New methods for SQL that had none (`SqlDialectInterface`), and a module can provide the database connection (`ConnectionAdapterRegistrar`), also during setup | 23 | [#679](https://github.com/mage-os/mageos-magento2/pull/679) |
| Bug: of the images of a deleted media folder only the first lost its links, and images of folders with a similar name were deleted too | 3 | [#681](https://github.com/mage-os/mageos-magento2/pull/681) |
| Bug: canceled orders were recognised by the label of their status | 1 | [#778](https://github.com/mage-os/mageos-magento2/pull/778) |
| Values and queries that only work because MySQL is lenient | 5 | [#682](https://github.com/mage-os/mageos-magento2/pull/682) |
| Bug in the test framework: a process forked by a test deleted the modules of the other tests | 1 | [#683](https://github.com/mage-os/mageos-magento2/pull/683) |
| Bug: `updateCartItems` answered "Internal server error" in place of the reason | 1 | [#684](https://github.com/mage-os/mageos-magento2/pull/684) |
| The customer group of a tier price is compared in PHP, not by the collation of the database | 3 | [#685](https://github.com/mage-os/mageos-magento2/pull/685) |
| A test fixture stored the label of an order status in place of its code | 1 | [#686](https://github.com/mage-os/mageos-magento2/pull/686) |
| Tests that compare the text of a query ask the connection how it quotes names | 8 | [#687](https://github.com/mage-os/mageos-magento2/pull/687) |
| Bug: `catalog:images:resize --skip_hidden_images` resized only one image of a product | 1 | [#691](https://github.com/mage-os/mageos-magento2/pull/691) |
| Conditions of bundle option salability are compared as numbers | 1 | [#690](https://github.com/mage-os/mageos-magento2/pull/690) |
| The keywords of a media asset are returned in a fixed order | 1 | [#693](https://github.com/mage-os/mageos-magento2/pull/693) |
| The robots.txt test finds its second store by the code, not by the number 2 | 1 | [#694](https://github.com/mage-os/mageos-magento2/pull/694) |
| A test fixture of the inventory modules uses standard quoting | 2 | [inventory #38](https://github.com/mage-os/mageos-inventory/pull/38) |
| Bug: a list with a bundle product ended with a 500 when the flat catalog is on | 1 | [#688](https://github.com/mage-os/mageos-magento2/pull/688) |
| Bug: the shop did not start after `setup:di:compile` | 2 | [#644](https://github.com/mage-os/mageos-magento2/pull/644), by David Lambauer |

## Magento decides what is equal

MySQL treats `General` and `general` as one value, and with most collations also `cafe` and `café`, or `cafe` and
`cafe ` with a space at the end. Which of these are equal changes with the collation, so code that leaves the question
to the database gives different answers on different installations, and on PostgreSQL.

The rule for core and for our modules: the code decides what is equal, by one rule in one place, and the database gets
an exact value.

- To find a code, a name or a SKU in any letter case, read the stored values and compare in PHP with `mb_strtolower()`,
  or send the stored spelling. Do not rely on `WHERE code = ?` to ignore case.
- A value that is equal only by accents or spaces is a different value: refuse it, do not store it under another row.
- The same rule in every place that compares the same field: the save, the validator and the grid.

A place in core that breaks this rule is fixed in core and sent to Mage-OS, as [#685](https://github.com/mage-os/mageos-magento2/pull/685).
The adapter keeps such columns case-insensitive (`CaseInsensitiveColumns`) only until core no longer needs it.

`~0` in the price and position SQL ([#670](https://github.com/mage-os/mageos-magento2/pull/670)) is translated by the
adapter here, so these files are not changed.

The list of files:

    git diff --stat $(git rev-list --max-parents=0 HEAD) HEAD -- app/code/Magento lib/internal setup/src ':!*/Test/*'
