# Keycloak integration deployment checklist

**No running Keycloak service is provisioned by this directory.** This is the infrastructure implementation checklist for ADR 0003.

- Choose supported Keycloak release, patch cadence, deployment topology, HTTPS issuer URL and secrets manager.
- Separate identity PostgreSQL database and least-privilege DB account from the LI SYSTEM application PostgreSQL database.
- Configure public OIDC clients for Android, iOS and desktop with PKCE S256 and exact callback URI allowlists; disable password/implicit grants.
- Keep realm admin console isolated and enforce administrator MFA.
- Enable audit logging with secret/PII redaction, backups and recovery drills.
- Configure signing-key rotation, revocation behavior and monitored token issuance.
- Add isolated staging deployment and security tests before enabling any native login.
- Never commit realm signing keys, client secrets, user credentials or real patient information.

The repository currently contains no production-ready Keycloak realm export or runtime configuration.
