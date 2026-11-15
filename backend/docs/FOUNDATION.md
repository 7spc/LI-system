# Application foundation: setup and scope

This implements the non-clinical identity and tenant administration foundation. It does not implement patient registration, clinical records, analyzer integration, or app installers. The independent `website/` marketing source and external hosting are unchanged.

## Implemented paths
- `/identity`, `/invitation`, `/reset-password`: Arabic Bootstrap RTL account client with local CSS/JS, CSRF and no browser token persistence.
- `POST /api/v1/auth/login`, `/logout`, `/forgot-password`, `/reset-password`.
- `GET /api/v1/auth/csrf`, `/me`; `POST /api/v1/auth/mfa/enroll`, `/confirm`, `/challenge`, `/api/v1/auth/sessions/revoke-all`.
- `POST /api/v1/platform/organizations`: current Super Admin, recent MFA, UUID `request_key`, name and initial-admin email. Idempotent by actor/key; changed payload with same key returns 409.
- `POST /api/v1/invitations/register`: possession of recipient-bound emailed token creates a verified account; it grants no membership.
- `POST /api/v1/invitations/accept`: verified account and fresh MFA; consumes token once and activates membership.
- `GET /api/v1/organizations/{organization}`: authorized administrative metadata only.
- `POST /api/v1/organizations/{organization}/invitations`: tenant admin can invite only the delegable `staff` role.
- `DELETE /api/v1/organizations/{organization}/memberships/{membership}`: tenant-scoped staff suspension/revocation; admin removal is denied.

Administrative roles grant no clinical access. Initial roles are deliberately limited to organization metadata and staff administration. No generic role-writing or platform-role API exists. Ownership transfer, extra organization administrators, break-glass, full loss of MFA/recovery codes, and clinical roles require separately reviewed workflows.

## Reproducible setup
1. Install PHP 8.3+ with PDO PostgreSQL, mbstring, XML, curl, fileinfo, openssl and Composer 2; PostgreSQL 16+.
2. In `backend/`, run `composer install` (use `--no-dev --classmap-authoritative` for a reviewed deployment). The committed lockfile is authoritative; do not run `composer update` during deployment.
3. Copy `.env.example` to `.env`; generate a unique `APP_KEY` using `php artisan key:generate`. Keep it outside git and back it up securely; it encrypts MFA secrets, sessions and notification payloads.
4. Set `APP_URL` and `FRONTEND_URL` to the same trusted HTTPS backend origin. Configure and verify SMTP, TLS roots, sender address, and database credentials. Production rejects debug mode, insecure cookies, non-database sessions/cache, non-verifying PostgreSQL TLS, and privileged database roles. For disposable local testing only, use `APP_ENV=local`, `DB_SSLMODE=disable`, and `SESSION_SECURE_COOKIE=false`.
5. Apply `php artisan migrate --force` with a **separate trusted migration owner**, not `li_app`. The new migration extends the earlier schema; it does not erase existing tables. Test existing datasets and uniqueness conflicts before deployment.
6. Create `li_app LOGIN NOSUPERUSER NOBYPASSRLS` with a secret-manager password, no inherited owner/privileged role memberships. As schema owner, run `psql ... -f scripts/database/grant_runtime.sql` from repository root. This grants explicit table privileges and bounded database/lock timeouts.
7. Run `php artisan identity:bootstrap operator@example.com` with separate trusted credentials. It prompts for a password and verified ownership, serializes bootstrap, and refuses if a Super Admin already exists. Immediately remove these credentials from the web environment. Runtime credentials cannot write platform roles.
8. Start the application behind HTTPS with document root `backend/public`. Sign in at `/identity`, enroll an authenticator, and securely store the one-time recovery codes. TOTP is the implemented fallback; phishing-resistant passkeys are not implemented.
9. Supervise `php artisan identity:deliver-recovery --limit=50` and `php artisan identity:deliver-invitations ORGANIZATION_ULID --limit=50` periodically. The latter must be scheduled for each provisioned organization. Both use restricted runtime credentials, bounded batches, encrypted payloads and five attempts. Alert on exhausted/stale rows and delivery failures; they are not silently considered sent. Delivery is at-least-once, so duplicate messages after a crash are possible; token redemption is single-use.

## Security behavior
- Argon2id password hashing; account/IP throttles; no public unrestricted registration or persistent remember-me login.
- Secure/HttpOnly/SameSite=Strict encrypted database sessions, 30-minute idle lifetime and 8-hour absolute limit; ID rotation after login/MFA.
- Security-version/status revalidation on requests and again under identity locks for privileged transactions. Password reset invalidates other sessions. Logout invalidates locally even if auditing fails.
- TOTP secrets encrypted; enrollment requires password and expires after five minutes. Confirmed factors cannot be overwritten through enrollment. TOTP steps cannot be replayed. Recovery codes have 128 bits of random entropy, are stored as SHA-256 hashes, and are consumed under a row lock.
- Real-schema FORCE RLS covers tenant IAM tables, organizations, role permissions and invitation outbox; composite FK prevents assigning another tenant's role. Global identities and platform grants are intentionally separate.
- Candidate organization IDs never authorize access. Permission checks and tenant operations share one transaction/connection. Custom PostgreSQL GUCs are defense in depth, not protection against arbitrary SQL execution.
- Audit writes contain event identifiers/opaque actor and target IDs, no credentials. Runtime has INSERT-only audit access; update/delete/truncate trigger rejects mutations. This is append-only at the application role, **not** external immutable/WORM audit storage or proof against the database owner.
- CSRF remains enabled in tests and production. Account pages use local assets and CSP; no PHI is exposed.


## Inactive Keycloak native identity mapping (review pending)
The `oidc_subject_links` table links an exact trusted issuer and opaque Keycloak `sub` to an **already provisioned** local user. It is owner-managed; the restricted `li_app` role receives **SELECT only**. Duplicate issuer/subject or issuer/user mappings are rejected by unique constraints. Links carry a local `security_version` snapshot and explicit revocation timestamp. The `OidcLocalIdentityResolver` prototype retrieves JWKS only from server-configured HTTPS Keycloak trust policy, verifies the access-token signature/issuer/audience before lookup, then requires an unrevoked link, active local user and matching security version. Native identity resolution explicitly denies platform Super Admin accounts. JWT email, tenant IDs, roles and permissions are never used as authorization grants.

**Not activated:** no bearer middleware, API endpoint, mobile login or automatic link/user provisioning is enabled. A privileged, audited subject-link enrollment/relink/revocation workflow and Keycloak identity-proofing policy must be approved before issuing links. The handwritten signature verifier has been replaced with pinned firebase/php-jwt v7.2.1; the library and its integration still require independent security review, Keycloak token-profile/client binding, JWKS caching/key rotation and network egress protection before production enablement. The resolver reads the link with SELECT-only privileges; this does not lock revocation or protect later operations from a race. Privileged tenant operations must revalidate the link and identity under an approved revocation-safe authorization transaction before native bearer routes are activated. Never grant table INSERT/UPDATE/DELETE to the runtime role. These tests use synthetic users and offline-generated RSA fixtures.

## Inactive OIDC identity revocation primitive (review pending)
`OidcSubjectLinkRevocation` is an owner-connection-only internal primitive, **not an HTTP endpoint, Artisan command, or supported operator workflow**. It checks that the supplied operator still has an active local platform Super Admin grant, but callers must still independently authenticate the operator and establish step-up/dual-control approval; passing a `User` object is **not** authentication. It locks the linked user before changing its link, sets `revoked_at`, increments `users.security_version` to invalidate browser sessions and stale native identity snapshots, and inserts a redacted `oidc.subject_unlinked` audit record in one owner transaction. Repeating a completed revocation returns `false` without another increment or audit event. A revoked mapping cannot be reused via a new insert because the issuer/user and issuer/subject uniqueness constraints deliberately require a separately reviewed recovery/migration process.

New tests verify actual signed tokens for the target subject, revoked and suspended identities, stale versions, platform-admin prohibition, owner revocation, audit, idempotency, session invalidation, and database denial of runtime mapping writes. **Link revocation does not make native bearer authentication operational.** Identity mapping enrollment, verified proof of Keycloak account control, authenticated approvals, dual review, independent JOSE integration review, JWKS egress and caching, and revocation-safe tenant authorization remain gates before production activation. Existing sessions are revalidated on subsequent requests; do not treat the disconnected prototype resolver's result as a long-lived permission grant.

## Inactive native access-token client binding (review pending)
`KeycloakNativeTokenProfile` requires a signed Keycloak access-token claim `typ=Bearer`, a bounded nonempty `jti`, a signed `azp` exactly matching a separately reviewed public Android/iOS/desktop client ID, and matching optional `client_id` when present. Configure `LI_KEYCLOAK_NATIVE_CLIENT_IDS` as a comma-delimited list of exact IDs alongside the HTTPS issuer, JWKS URL and API audience; blank is the safe default and refuses all native identity resolution before any JWKS fetch. This checks the token's origin/client only; local roles, permissions, tenant membership, MFA and PostgreSQL RLS are still separate mandatory checks. The actual client identities and Keycloak access-token profile have not been deployed or tested against a live realm, and no native bearer API route is exposed.

## Validation
`composer validate --strict --no-check-publish`, `composer audit --locked`, `vendor/bin/phpstan analyse`, `vendor/bin/phpunit`.

Tests require a migrated disposable `li_test` database, restricted `li_app` runtime credentials, and separate `TEST_OWNER_USERNAME`/`TEST_OWNER_PASSWORD` for fixtures. Never point test credentials at production. `.github/workflows/application-foundation.yml` reproduces schema migration, explicit grants, HTTP/security regressions and a physical recovery drill.

`python scripts/reliability/pitr_drill.py` creates its **own temporary clusters** using PostgreSQL binaries. It verifies physical backup, WAL archiving, recovery to a named point, exclusion of post-target writes and preserved RLS. It does not configure production backups or measure production-scale RTO/RPO.

## Release/rollback boundaries
No production deployment has occurred. Before real use: configure external TLS, SMTP, worker supervision, encrypted immutable offsite physical/WAL backups, key custody, monitoring and alerts; run a restore and fenced failover drill on the selected infrastructure; establish protected branches/CODEOWNERS and accountable clinical/privacy/security approval. GitHub previously reported plan restrictions for protections on this private repository; no billing or visibility change was made.

The migration is forward-only. Do not drop identity/audit tables to roll back. Roll back application traffic only to a schema-compatible build, or use an approved tested backup/restore plan. No production RTO/RPO or high-availability claim is made.
