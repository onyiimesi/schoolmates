# Project Modernization Report

Date: 2026-12-06  
Branch in use: `staging` (existing uncommitted accounting work was preserved)  
Working tree was **not committed**, as requested.

## Executive Summary

The project has been upgraded and brought onto a modern Laravel quality toolchain while preserving the existing API contracts and business logic. The full Pest/PHPUnit suite passes, Pint and Larastan pass, Rector’s dry-run is clean, Essentials is configured conservatively, frontend lint/build pass, and a fresh database migration run now succeeds.

The most significant stability finding was that the repository’s migration history was incomplete relative to the production schema. Fresh migrations failed at several points. These were fixed so a clean database can now be provisioned from `migrate` alone.

## Final Status Table

| Item | Before | After | Status |
|---|---|---|---|
| PHP | 8.4.27 | 8.4.27 | Passed (kept; project targets PHP 8.4) |
| Laravel | 13.14.0 | 13.45.0 | Passed |
| Composer dependencies | Existing lock/constraints | Updated to latest mutually compatible versions | Passed |
| Frontend dependencies | Vite 4, laravel-vite-plugin 0.7, no lockfile | Vite 8, laravel-vite-plugin 3, lockfile committed | Passed |
| Rector | Binary present, no project config | Configured and clean dry-run | Passed |
| Larastan | Not configured | PHPStan level 5 with documented baseline | Passed |
| Laravel Pint | Present but whole-repo check failed | Configured; whole repository formatted and passing | Passed |
| Nuno Maduro Essentials | Not installed | Installed, published, conservatively configured | Passed |
| Pest | Not installed | Pest 5.3.7 + Laravel plugin 5.0.1; tests passing | Passed |
| Backend tests | 16 passed / 137 assertions | 16 passed / 137 assertions | Passed |
| Frontend build | Not runnable (no node_modules/lockfile) | Lint and production build pass | Passed |
| Fresh database migrations | Failed | Succeeded on a clean MySQL database | Passed |
| Regression checks | Baseline only | Re-run after all stages | Passed |

## 1. Baseline Audit

### Runtime and framework

- PHP: `8.4.27` (ZTS, VS17 x64)
- Composer: `2.10.2`
- Laravel: `13.14.0`
- Node.js: `22.22.0`
- npm: `10.9.4`

### Frontend

- Plain JavaScript + Vite; no Vue/React/Inertia/TypeScript.
- `resources/js/app.js` and `bootstrap.js`.
- Before upgrade: Vite `^4.0.0`, laravel-vite-plugin `^0.7.2`, axios `^1.1.2`, lodash `^4.17.19`, postcss `^8.1.14`.
- No `package-lock.json` and no `node_modules`, so a reproducible frontend baseline build was not possible.

### Existing quality tooling

- PHPUnit test suite existed and passed.
- Pint was listed as a dev dependency, but `pint --test` failed across a large portion of the codebase.
- No `phpstan.neon`, `rector.php`, `pint.json`, `tests/Pest.php`, or Essentials configuration existed.
- PHPStan/Larastan/Rector binaries were present in `vendor` from a stale lock, but there was no project configuration or baseline.
- Existing GitHub workflows only deployed via FTP; there was no quality gate.

### Baseline results

| Check | Baseline |
|---|---|
| Application boot | Passed |
| Composer validation | Passed |
| Platform requirements | Passed |
| Current migrations | Passed |
| PHPUnit/Pest suite | 16 passed, 137 assertions |
| Pint | Failed (legacy formatting drift) |
| Larastan | Not configured |
| Rector | Not configured |
| Essentials | Not installed |
| Pest | Not installed |
| Frontend build | Not runnable |

## 2. Dependency Upgrades

### Backend direct dependencies

| Package | Before | After | Action / Reason |
|---|---|---|---|
| laravel/framework | 13.14.0 | 13.45.0 | Upgraded within `^13.7` |
| geoip2/geoip2 | 3.3.0 | 3.5.0 | Upgraded |
| guzzlehttp/guzzle | 7.11.0 | 7.17.2 | Upgraded; Guzzle 8 is incompatible with Laravel 13 (`^7.8.2`) and imagekit (`~6.0 || ~7.0`) |
| laravel/sanctum | 4.3.2 | 4.5.0 | Upgraded |
| laravel/tinker | 3.0.2 | 3.2.0 | Upgraded |
| maatwebsite/excel | 3.1.69 | 3.1.70 | Upgraded within 3.x; v4 requires phpspreadsheet 5.x and is not compatible with the current stack |
| owen-it/laravel-auditing | 14.0.3 | 14.0.7 | Upgraded |
| imagekit/imagekit | 4.0.2 | 4.0.2 | Already latest compatible |
| jenssegers/agent | 2.6.4 | 2.6.4 | Already latest compatible |

### Backend development dependencies

| Package | Before | After |
|---|---|---|
| laravel/boost | 2.4.9 | 2.11.1 |
| laravel/pint | 1.29.1 | 1.32.3 |
| laravel/sail | 1.62.0 | 1.71.0 |
| mockery/mockery | 1.6.12 | 1.6.15 |
| nunomaduro/collision | 8.9.4 | 8.9.6 |
| phpunit/phpunit | 13.2.0 | 13.4.7 |
| spatie/laravel-ignition | 2.12.0 | 2.13.0 |
| fakerphp/faker | 1.23.1 | 1.24.1 |

### New development tools

| Package | Version |
|---|---|
| larastan/larastan | 3.16.0 |
| rector/rector | 2.9.3 |
| driftingly/rector-laravel | 2.7.3 |
| nunomaduro/essentials | 1.2.0 |
| pestphp/pest | 5.3.7 |
| pestphp/pest-plugin-laravel | 5.0.1 |

### Frontend dependencies

| Package | Before | After |
|---|---|---|
| vite | 4.0.0 | 8.4.1 |
| laravel-vite-plugin | 0.7.2 | 3.2.1 |
| axios | 1.1.2 | 1.22.0 |
| lodash | 4.17.19 | 4.18.1 |
| postcss | 8.1.14 | 8.5.34 |
| eslint | not installed | 10.16.0 |
| @eslint/js | not installed | 10.0.1 |
| globals | not installed | 17.15.0 |

A `package-lock.json` is now present and `npm ci` succeeds.

### Packages intentionally not upgraded

| Package | Available | Reason |
|---|---|---|
| guzzlehttp/guzzle | 8.6.2 | Laravel 13 requires `^7.8.2`; imagekit requires `~6.0 || ~7.0` |
| maatwebsite/excel | 4.0.7 | Requires phpoffice/phpspreadsheet `^5.11`; current stack uses 1.30.x. Majors need a separate compatibility project. |
| phpunit/phpunit | 13.5.1 | Pest 5.3.7 conflicts with PHPUnit `>13.4.7` |
| symplify/rule-doc-generator-contracts | n/a | Abandoned transitive dev dependency; no replacement exists |

No security advisories were found by Composer or npm. One abandoned transitive dev package is reported by `composer audit` and is documented in the report.

## 3. Tooling Configuration

### Rector

Created `rector.php`:

- Target: PHP 8.4.
- Paths: `app`, `database/factories`, `database/seeders`, `tests`.
- Rule sets: Rector code quality + Laravel code quality.
- Explicitly skipped `SafeDeclareStrictTypesRector` to avoid changing runtime typing across the legacy codebase.
- Excluded `vendor`, `storage`, `bootstrap/cache`.
- Laravel 13 attribute migration/strict-model rules were not enabled because they would alter runtime behaviour.

Results:

- Initial conservative dry-run proposed 321 files.
- Narrowed rule set proposed 76 files.
- After dependency refresh, a second safe pass applied 73 additional Laravel code-quality changes.
- Final `composer rector:check` exits clean.
- All changes were followed by Pint and the full test suite.

### Larastan

Created `phpstan.neon`:

- Includes Larastan extension.
- Level: 5.
- Analyses `app`.
- Excludes `vendor`, `storage`, `bootstrap/cache`, `public/build`.
- Memory: 1 GB via Composer script.
- Baseline: `phpstan-baseline.neon`.

Current baseline: **1470 legacy findings / 5,887 lines**, mostly in old API resources and models. Top identifiers:

| Identifier | Baseline entries |
|---|---:|
| `property.notFound` | 925 |
| `larastan.relationExistence` | 61 |
| `return.missing` | 57 |
| `return.type` | 52 |
| `parameter.phpDocType` | 19 |
| `parameter.notFound` | 14 |
| `method.notFound` | 6 |
| `nullsafe.neverNull` | 5 |

New accounting code was cleaned so it does not rely on baseline ignores. `composer analyse` passes.

### Pint

Created `pint.json`:

```json
{
    "preset": "laravel",
    "exclude": ["bootstrap/cache", "node_modules", "public/build", "storage", "vendor"]
}
```

The whole repository was formatted. `composer pint:check` passes.

### Nuno Maduro Essentials

Installed `nunomaduro/essentials` and published `config/essentials.php`.

Enabled:

- Aggressive prefetching.
- Automatic eager loading (models without `$with` are unaffected).
- Fake sleep in tests.
- Force HTTPS only in production.
- Prevent stray requests in tests.
- Prohibit destructive commands.
- Safe defaults for unguard (disabled).

Disabled to preserve existing behaviour:

- `ImmutableDates` — legacy code expects mutable Carbon instances.
- `SetDefaultPassword` — would change existing password validation rules.
- `ShouldBeStrict` — would break legacy models that rely on lazy loading/missing attributes.

Essentials exposes `essentials:pint` and `essentials:rector` as configuration publisher commands, not a standalone “check” command. `composer essentials` therefore validates that the published configuration loads correctly via `php artisan config:show essentials`. Its configuration was reviewed and the active/disabled choices are documented above.

### Pest

- Installed Pest 5.3.7 and Pest Laravel plugin 5.0.1.
- Added `tests/Pest.php` with `uses(TestCase::class)->in('Feature')`.
- Converted the smoke test in `tests/Feature/ExampleTest.php` to Pest syntax.
- Existing PHPUnit tests continue to run under Pest.
- Final suite: **16 passed, 137 assertions**.

### PHPUnit

- Migrated `phpunit.xml` to the PHPUnit 13 schema with `vendor/bin/phpunit --migrate-configuration`.
- Added `.phpunit.cache/` to `.gitignore`.

## 4. Composer Scripts

Added to `composer.json`:

| Command | Purpose |
|---|---|
| `composer test` | Run Pest |
| `composer analyse` | Run Larastan/PHPStan |
| `composer rector:check` | Rector dry-run |
| `composer rector:fix` | Apply Rector |
| `composer pint:check` | Pint check |
| `composer pint:fix` | Pint fix |
| `composer essentials` | Validate Essentials configuration |
| `composer audit:deps` | Composer security audit |
| `composer validate:composer` | Composer validation |
| `composer quality` | Run all quality checks in order |

Existing scripts were preserved.

## 5. CI Quality Gate

Added `.github/workflows/quality.yml`.

Backend job:

1. Composer validation.
2. Composer install.
3. Composer audit.
4. Environment preparation.
5. Migrations against a MySQL 8.4 service.
6. Pint.
7. Larastan.
8. Rector dry-run.
9. Essentials configuration.
10. Pest/PHPUnit.

Frontend job:

1. `npm ci`.
2. ESLint.
3. Production build.

TypeScript checking is N/A because the project does not use TypeScript.

## 6. Fresh Database Migration Fixes

A clean MySQL database was created and migrated from scratch. The following pre-existing problems were found and fixed:

1. **Assignment results foreign key ordering** — `assignment_results` referenced `assignments` before it existed. The early migration no longer adds the FK; the later duplicate migration adds it safely if missing.
2. **Legacy `after()` references** — columns such as `pricing_id` and `image` did not exist in fresh schema. Removed unsafe `after()` usage.
3. **`result_type` change** — the migration now adds the column when missing instead of trying to change a non-existent column.
4. **Incomplete accounting schema** — added missing columns on fresh installs for:
   - `fees` (`term`, `session`, `fee_status`, `category`)
   - `invoices` (`student_id`, `due_date`)
   - `payments` (`sch_id`, `campus`, `invoice_id`, `bank_id`, `student_id`, `type`, `status`)
   - `expenses` (`sch_id`, `campus`)
   - `banks` (`sch_id`, `campus`, `account_number`, `account_purpose`)
   - `chart_accounts` (`sch_id`, `campus`)
   - `academic_periods` (`campus`)
   - `academic_sessions` (`sch_id`, `campus`)
   - `vendors` (`sch_id`, `campus`, `initial_balance`)

Final fresh migration result: **passed** (all migrations ran, temporary database dropped afterwards).

### Code-quality compatibility fixes

- `App\Imports\StudentsImport::model()` now declares `?Model`, matching the covariant return type required by Maatwebsite Excel’s `ToModel` contract. This was the final Larastan finding and is now fixed rather than baselined.
- Added explicit model property/relationship docblocks for the accounting models (`Bank`, `ChartAccount`, `Expenses`, `ClassModel`, `GeneralExpenseAllocation`) so new accounting code does not depend on generic baseline suppressions.
- Fixed the `StudentsImport` docblock placement while correcting the return type.

## 7. Regression Results

| Check | Result |
|---|---|
| Application boot (`php artisan about`) | Passed |
| Route registration (`php artisan route:list`, 481 routes) | Passed |
| Current database migration status | Passed |
| Fresh-database migration | Passed |
| Composer validation | Passed |
| Composer platform requirements | Passed |
| Composer install dry-run | Passed (nothing to install/update/remove) |
| Composer security audit | 0 vulnerabilities; 1 abandoned transitive dev package |
| Pint | Passed |
| Larastan level 5 | Passed with documented baseline |
| Rector dry-run | Passed, no changes |
| Essentials config | Passed |
| Pest/PHPUnit | 16 passed, 137 assertions |
| npm ci | Passed, 0 vulnerabilities |
| ESLint | Passed |
| Vite production build | Passed |

## 8. Outstanding Items and Manual Actions

1. **Larastan baseline** — 1470 legacy findings remain. They are recorded in `phpstan-baseline.neon`. New code is expected to be clean; the baseline should be reduced incrementally.
2. **Abandoned dev package** — `symplify/rule-doc-generator-contracts` is a transitive dependency with no replacement. It is dev-only and non-blocking.
3. **Major upgrades deferred** — Guzzle 8 and Maatwebsite Excel 4 require separate compatibility work.
4. **CI test fixtures** — The repository’s tests depend on a populated shared database for full integration coverage. In CI they run against a migrated empty database; fixture-dependent tests may skip when their required school/campus data is absent. Local execution against the existing database passes all 137 assertions.
5. **Runtime PHP** — PHP was not upgraded because the project targets `^8.4` and all dependencies are compatible with 8.4. A future PHP 8.5 migration should be handled separately.
6. **No commits were created.** Existing uncommitted accounting work remains in the working tree.
7. **Deployment** — Before deploying, run `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, and `npm ci && npm run build`.

## 9. Changed Files (high level)

- Dependency manifests/lockfiles: `composer.json`, `composer.lock`, `package.json`, `package-lock.json`.
- Tooling: `pint.json`, `phpstan.neon`, `phpstan-baseline.neon`, `rector.php`, `eslint.config.js`, `tests/Pest.php`, `config/essentials.php`, `.github/workflows/quality.yml`.
- Migration portability fixes in the affected historical migrations and the accounting migrations.
- Whole-repository Pint/Rector formatting and safe refactors across `app`, `config`, `database`, `routes`, and `tests`.
- PHPUnit configuration migrated to `phpunit.xml` v13 schema.
