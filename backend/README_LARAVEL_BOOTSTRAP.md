# Laravel PostgreSQL application bootstrap

**Status:** Source scaffold only; dependency installation and application boot are not yet verified. Do not use for PHI.

## Requirements
PHP 8.3+, Composer 2, required Laravel PHP extensions, PostgreSQL 16+, and a dedicated least-privilege database account. Run from `backend/`:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan about
php artisan serve
```

`GET /api/v1/status` is a public bootstrap-only endpoint without PHI. It is not a readiness or DB health proof.

## Security blockers
- The existing IAM migration is a draft; it has not been run against this Laravel scaffold.
- RLS SQL and tenant transaction adapters are unintegrated. No tenant data routes should be added until reviewed runtime roles, schema, transaction context and real integration tests are in place.
- APP_KEY must be generated per environment, protected in secrets management, and never committed.
- Do not run `php artisan migrate` against production until migration and RLS review.
- No auth endpoints, clinical workflows, audit pipeline, WAL/PITR or production infrastructure have been deployed.
- Composer lockfile must be generated and committed from a verified Composer installation before a reproducible deployment; use `composer install` in CI once the lockfile exists.
