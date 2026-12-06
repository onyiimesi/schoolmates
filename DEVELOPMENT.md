# Development Guide

## Requirements

- PHP 8.4+
- Composer 2.10+
- Node.js 22+ and npm 10+
- MySQL 8+

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm ci
npm run build
```

## Quality Commands

All PHP quality tools are configured in the repository.

| Command | What it does |
|---|---|
| `composer test` | Runs Pest (which also runs the existing PHPUnit test classes) |
| `composer analyse` | Runs Larastan/PHPStan at level 5 with `phpstan-baseline.neon` |
| `composer rector:check` | Rector dry-run; must report no changes |
| `composer rector:fix` | Applies safe Rector refactors |
| `composer pint:check` | Checks formatting |
| `composer pint:fix` | Fixes formatting |
| `composer essentials` | Verifies the published Essentials configuration loads |
| `composer audit:deps` | Composer security audit |
| `composer validate:composer` | Composer manifest validation |
| `composer quality` | Runs the complete backend quality gate |

Run the complete local gate before opening a pull request:

```bash
composer quality
```

Frontend checks:

```bash
npm ci
npm run lint
npm run build
```

## Tool Configuration

- Pint: `pint.json` (`laravel` preset).
- Larastan: `phpstan.neon`; legacy findings are in `phpstan-baseline.neon`.
- Rector: `rector.php`; conservative PHP 8.4 and Laravel code-quality rules only.
- Pest: `tests/Pest.php`.
- Essentials: `config/essentials.php`.
- ESLint: `eslint.config.js`.

## CI Quality Gate

`.github/workflows/quality.yml` runs on pull requests and pushes to `main`/`staging`.

Backend gate:

1. `composer validate`
2. `composer install`
3. `composer audit:deps`
4. `php artisan migrate`
5. `composer pint:check`
6. `composer analyse`
7. `composer rector:check`
8. `composer essentials`
9. `composer test`

Frontend gate:

1. `npm ci`
2. `npm run lint`
3. `npm run build`

## Notes

- Do not add new entries to `phpstan-baseline.neon` for new code. Fix new findings instead.
- Do not enable Rector’s global strict-types or Laravel attribute-migration rules without a separate migration plan.
- Essentials’ behaviour-changing options (`ImmutableDates`, `ShouldBeStrict`, `SetDefaultPassword`) remain disabled for backward compatibility.
- Tests that require the shared school fixture set skip when those fixtures are not present in a clean CI database. Local integration runs against the seeded development database cover the full accounting behaviour.
