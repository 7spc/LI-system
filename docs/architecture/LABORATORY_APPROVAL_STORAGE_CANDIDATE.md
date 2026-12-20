# Laboratory approval storage — merge-review candidate

**Scope: additive, dormant storage only. Not dashboard or release approval.**
Base `main@63450eb0bd5f2a74ab42d697a131ac2cc69215ac`. The three migrations and
their targeted tests were selected from
[`4ed625fb`](https://github.com/7spc/LI-system/commit/4ed625fb10bed17ac1296c444552a68c27132cb0).
No prototype routes, fake identities, setup scripts, grants, seed data,
workflows, dependencies, flags, or UI were carried into this branch.

## What changes

1. `2026_12_05_000001`: private application binding and immutable audited
   approval revisions. Approval alone cannot create a tenant or entitlement.
2. `2026_12_06_000001`: versioned review evidence with verified-email,
   licence, authority, duplicate disposition and geography references.
   Combinations must match the geography parent keys. Withdrawal never
   revives old evidence, and a recorded hold remains stuck until a
   separately reviewed reconciliation path exists.
3. `2026_12_06_000002`: approvals require the current complete evidence
   revision for their own case, with a per-case write lock and READ
   COMMITTED re-read. An amendment or withdrawal suppresses the old
   decision in the diagnostic projection; invalidation records retain
   the prior link. An old unlinked decision stays auditable but ineligible.
   The current projections and all new relations are private; they do not
   provide an authorization interface.

No application code calls the schema. Narrow privileges are not enabled
for any web role, and the code does not open a registration queue or an
approval action. Evidence fields are structural references, not proof of
real events. The trusted intake/evidence and platform reviewer authorization
path, cross-application duplicate controls, and activation are separate
changes requiring their own review. A database owner remains privileged.

## Verification to reproduce locally

From a workstation with PHP, locked Composer dependencies, PostgreSQL
binaries and Python on PATH, run:

```sh
python3 tests/verification/laboratory-approval/rehearse.py --foundation --upgrade
```

The runner starts
its own loopback PostgreSQL with synthetic data; blank evidence must remain
ineligible on migration from pre-binding storage, and upgrade must not
change an existing sample laboratory. Targeted tests run explicitly; the
regular foundation suite alone does not run them.

| Check | Local result |
| --- | --- |
| Laravel/PostgreSQL (PHP 8.4.27, PostgreSQL 17.12) | Foundation 155 tests / 1,250 assertions; targeted storage 8 tests / 168 assertions; both populated upgrade checks passed. |
| Required check equivalents | PostgreSQL RLS and live PDO tenant tests, PHP tenant transaction tests, strict repository contract (plus three unit checks), and staged project-map/whitespace checks passed locally. |
| Static and dependencies | PHP migration/test syntax, Pint, PHPStan app scope, Composer validation and locked audit passed. |
| Browser | Blocked at Chromium launch in the local environment (socket restrictions). Existing browser jobs should run as configured; no browser pass claimed. |
| Hosted statuses and review | Not run/verified on this candidate. No merge or deployment. |

## Merge boundary and reviewer checklist

- Review the additive schema, FK/lock behavior, historical retention and
  effective database privileges on the exact candidate. No broad runtime
  permissions or release are in scope.
- The five statuses returned by the main branch rules are `postgres-rls`,
  `live-postgres`, `tenant-transaction`, `repository-contract` and
  `project-map`. Local passes are evidence, not GitHub statuses. Opening
  even a draft PR can trigger hosted workflows; do not disable checks or
  reuse old statuses. Repo instructions still require independent review
  for the change.
- Do not merge this review candidate until required GitHub statuses and
  independent review are verified. Do not equate the future merge with
  permission to migrate production. Forward-only migrations preserve
  history; keep the feature unwired on rollback. A representative populated
  production-like migration and restore remain rollout work.
