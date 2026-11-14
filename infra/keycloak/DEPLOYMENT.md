# Keycloak staging deployment procedure

This Compose file is a **starting configuration**, not a deployed or production-hardened service.

1. Select supported, tested **pinned** image versions and record immutable digests for release.
2. Provision an isolated staging host/network and HTTPS reverse proxy with a trusted certificate; do not expose Keycloak's HTTP port publicly.
3. Populate environment values using a deployment secrets manager; do not commit .env or include secrets in CI logs.
4. Run `docker compose --env-file <secure-env-path> -f infra/keycloak/docker-compose.staging.yml config --quiet` to validate interpolation. Verify proxy headers cannot be spoofed by untrusted clients.
5. Provision and verify encrypted PostgreSQL backups and restore drills before creating test accounts.
6. Create a realm, separate public native clients, PKCE S256 policies, exact redirect allowlists, MFA and administrative isolation. Never use wildcard redirects.
7. Verify discovery, TLS issuer, JWKS rotation, token audience, revocation, logging/redaction and threat tests.
8. Only after security review, integrate a Laravel verifier and native platform adapters. No patient data or real credentials in staging.

**Important:** No public ports are mapped by this Compose file. It will not be reachable without separately configured private ingress/proxy. No realm is auto-imported.
