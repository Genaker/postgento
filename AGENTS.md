# AGENTS.md

Instructions for agents working on PostGento (`Genaker/postgento`), a fork of Mage-OS that runs on PostgreSQL only.

## PostgreSQL only

- PostgreSQL is the only database we support. Do not offer MySQL or MariaDB, and do not switch a shop to them to get past an
  error.
- Leave Magento's own code for MySQL where it is, and do not break it: removing it makes updates from Mage-OS harder, and
  the tests run on MySQL too, to show whether a failure has to do with PostgreSQL.
- `Morozov\PgCompat\DB\RequirePostgres` refuses other databases. Its switch `allowMysql` is in `app/etc/postgento/di.xml`; do
  not change it unless the user asks for it.
- Write queries with `Select` and the methods of the connection. SQL text has to be PostgreSQL's.
- Differences between the databases are solved in the adapter,
  [postgento-compatibility](https://github.com/Genaker/postgento-compatibility), not here.
- Do not change what Magento's queries and logic mean.
- An empty `var/log/sqltopostgres.log` is a part of "done".

## Core is changed from outside

- Before you edit a file that comes from Mage-OS, read `.claude/skills/postgento-core-change/SKILL.md`.
- First a plugin, a preference, an observer or an argument in a module; for the installers, `setup/config/autoload/postgento.global.php`
  and `app/etc/postgento/di.xml`. Defaults, texts and names are never a reason to edit core.
- Core itself is edited only for a bug of Magento, or where nothing can be connected from outside. Such a change must be good
  for shops on MySQL too, names no class of our modules, and goes to Mage-OS as its own pull request, without PostGento in it.
- Every changed core file and its pull request are listed in `docs/CORE-CHANGES.md`.
- Magento decides what is equal, not the database: compare codes, names and SKUs in PHP by one rule and send an exact
  value. Never rely on the collation to ignore letter case, accents or spaces. See `docs/CORE-CHANGES.md`.

## Skills

Read the one that fits before you start:

| Task | File |
|---|---|
| Install PostGento | `.claude/skills/postgento-install/SKILL.md` |
| Move a shop from MySQL or MariaDB | `.claude/skills/postgento-migrate/SKILL.md` |
| Make a third-party extension work | `.claude/skills/postgento-port-module/SKILL.md` |
| A failed or slow query | `.claude/skills/postgento-sql/SKILL.md` |
| Change something in Magento's core | `.claude/skills/postgento-core-change/SKILL.md` |
| A service in Go, Python, Node.js or Rust; vectors for AI | `.claude/skills/postgento-services/SKILL.md` |

Tests, performance and updates from Mage-OS are described in `docs/`.

## Repository

- The core of Mage-OS is in `app/code/Magento/*`, `lib/internal/Magento/Framework` and `setup/`. "Don't modify core, write a plugin" applies here too, see above.
- Core code keeps `Magento\` / `magento/*`. `MageOS\` is for the interactive installer (`setup/src/MageOS`) and standalone add-on modules (e.g. Mage-OS Lab), which live in their own repositories, not here.
- PRs target `main`.
- New versions of Mage-OS come in as a patch (`docs/UPDATING.md`): keep changes of its files minimal; no drive-by reformatting or renames. `git diff $(git rev-list --max-parents=0 HEAD) -- <path>` shows what PostGento changed.
- Security issues: follow `SECURITY.md`, never public.

## Commands (from repo root)

```bash
# Unit: --no-extensions is required (Allure fails to load otherwise and PHPUnit exits 1)
vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist --no-extensions app/code/Magento/<Module>/Test/Unit

# Integration: needs dev/tests/integration/etc/install-config-mysql.php (copy the .dist)
cd dev/tests/integration && ../../../vendor/bin/phpunit -c phpunit.xml.dist testsuite/Magento/<Module>/...

# Coding standard, as CI runs it (warnings fail too, usually missing docblock/@param)
vendor/bin/phpcs --standard=Magento2 --severity=5 --warning-severity=8 --error-severity=8 <files>

# DI compile, as CI runs it
bin/magento module:enable --all && bin/magento setup:di:compile
```

- Run only the touched modules' suites. CI runs all integration tests on PostgreSQL, the unit tests, an installation and DI compile. A storefront change is checked in Chrome by the Playwright tests in `dev/tests/browser`. Nothing runs phpmd, PHPStan, MFTF, API-functional or JS tests.
- Integration runs reinstall Magento each time (`TESTS_CLEANUP=enabled`). To iterate, copy `phpunit.xml.dist` to gitignored `phpunit.xml` and disable it. Ignore the `TestModule*` copies the bootstrap puts in `app/code/Magento/`.
- The installer suite and `Magento\Test\Integrity\ComposerTest` already fail on `main`; compare before blaming your change.

## Code rules

- **Backward compatibility:** no changes to public/protected signatures or `@api` interfaces. New constructor deps go last as `?Foo $foo = null` with `$foo ?? ObjectManager::getInstance()->get(Foo::class)`; no other ObjectManager use.
- **PHP 8.3 must work** (CI tests 8.4 only). No property hooks, asymmetric visibility, or `new Foo()->bar()`; guard newer APIs with `PHP_VERSION_ID`.
- **Constructors must be side-effect free.** On PHP 8.4 compiled DI returns lazy ghosts, so constructors run on first use, not at injection. Tests build eagerly and won't catch this. A class that must construct eagerly gets `#[\Magento\Framework\ObjectManager\Attribute\NonLazy]`.
- **New files:** `declare(strict_types=1);` and header `Copyright © Mage-OS. All rights reserved.` / `See COPYING.txt for license details.` Keep Adobe headers on upstream files.
- **New module/theme/language pack:** add to `replace` in root `composer.json`, then `composer update --lock`. Component `composer.json` has no `version`. New third-party dependencies need agreement first.
- **`db_schema.xml` changes:** regenerate the whitelist with `bin/magento setup:db-declaration:generate-whitelist --module-name=Magento_<Module>`.

## Tests (PHPUnit 12)

- Use attributes: `#[DataProvider('x')]` with `public static` providers. `@dataProvider` annotations are silently ignored. `addMethods()`, `withConsecutive()`, `getMockForAbstractClass()` are gone; use `Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait` (`createPartialMockWithReflection()`, `createInvocationMatcher()`).
- Integration fixtures: prefer `Magento\TestFramework\Fixture` attributes (`#[DataFixture]`, `#[DbIsolation]`, `#[Config]`, ...) over `@magentoDataFixture`.
- Abstract base classes end in `TestCase`, not `Test` (PHPUnit warns, which fails CI).

## Changes

- Fixes and new logic need tests: `<Module>/Test/Unit/`, `lib/internal/Magento/Framework/<Component>/Test/Unit/`, or
  `dev/tests/integration/testsuite/Magento/<Module>/`. Reproduce a bug before fixing it.
- One focused change per PR. Commit subjects are imperative; bodies explain cause and fix.
- Keep instructions for agents in this file and in `.claude/skills`: no nested agent files under `app/`, `lib/`, `setup/`, `dev/`.
