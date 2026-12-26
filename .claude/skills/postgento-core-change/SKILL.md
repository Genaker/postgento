---
name: postgento-core-change
description: Decide where a change of Magento's own behaviour belongs in PostGento, and make it there. Use before editing any file in app/code/Magento, lib/internal, setup/src or other files that come from Mage-OS, when a core class sends SQL that PostgreSQL refuses, or when a fix has to go to Mage-OS as a pull request.
---

# Changing core

Every line that differs from Mage-OS can become a conflict in the next update. So core is changed from outside, and a
file of Mage-OS is edited only when nothing else works.

## 1. Try these first, in this order

| What has to change | How | Example |
|---|---|---|
| SQL, types, the schema on PostgreSQL | The adapter, for every query at once | `Morozov\PgCompat\DB` |
| What a public method gets or returns | A plugin in the module's `etc/di.xml` | `Compat/Eav/ReadValuesAsText.php` |
| A whole class, or a method that does everything itself | A preference to a class that extends it | `DB\Setup\Comparator` |
| A value or a list passed to a constructor | An argument in `di.xml` | `allowMysql` in `app/etc/postgento/di.xml` |
| Something that happens at a known moment | An observer, or a plugin on the method that does it | |
| `bin/magento setup:install`, which runs before modules are loaded | A class in the module, named in `setup/config/autoload/postgento.global.php` | `Installer\ConfigOptionsList`: PostgreSQL as the default database |
| `bin/magento install`, the step-by-step installer | A preference in `app/etc/postgento/di.xml`, which is read even without `env.php` | `Installer\DatabaseConfig` |

New files are free: Mage-OS does not have them, so they never conflict. Behaviour that only PostgreSQL needs goes to
[postgento-compatibility](https://github.com/Genaker/postgento-compatibility), search to
[postgento-search](https://github.com/Genaker/postgento-search).

Defaults, texts and names are never a reason to edit core.

## 2. When a file of Mage-OS may be edited

Only if one of these is true:

- It is a bug of Magento, or of its test framework, which other databases show too or only hide.
- The SQL is in the middle of a long, private or static method, and a plugin or a preference would have to copy the method.
- The place where a module could connect is missing. Then add only that place, not the behaviour.

A common case: a query finds a code or a name only because the collation of MySQL ignores letter case, accents or
spaces at the end. That is a bug of Magento. Fix it in core so that the code decides what is equal and the database
gets an exact value: read the stored values, compare with `mb_strtolower()`, use the same rule in the validator, the
save and the grid. Example: `TierPriceFactory` and `TierPriceValidator`.

Keep it to the lines that matter: no reformatting, no renaming, no `if` on the name of the database, and no class of
`Morozov\` or `Genaker\` in a file of Mage-OS.

## 3. Send it to Mage-OS

A change of core has to be good for every shop, also for one on MySQL. If it is not, go back to step 1.

1. Start a branch from the current `main` of [Mage-OS](https://github.com/mage-os/mageos-magento2), not from PostGento.
   Take only the core files and their tests, and nothing of PostGento.
2. Write a test that fails without the change.
3. Run the unit tests and the integration tests of the module on MySQL.
4. One subject per pull request. Describe the bug or the gain in words of a shop on MySQL, and fill in the template.
5. Ask the user before you open it, unless they already told you to.
6. Add a line to `docs/CORE-CHANGES.md`.

Search the open pull requests first: the fix may be there already. Then take it over as it is, so that the next update
brings the same lines.

## 4. Check

    # Everything that differs from Mage-OS, without tests
    git diff --stat $(git rev-list --max-parents=0 HEAD) HEAD -- app/code/Magento lib/internal setup/src ':!*/Test/*'

    # No class of our modules in files of Mage-OS: this prints nothing
    git grep -lF -e 'Morozov\' -e 'Genaker\' -- app/code/Magento lib/internal setup/src

After a change in `app/etc` or `setup/config`, install into an empty database, run `bin/magento setup:di:compile`, and then
any other command: the compiler can succeed and leave a shop that does not start.
