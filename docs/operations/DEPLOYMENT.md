# Deployment and Rollback — Draft

No Laravel staging or production destination has been approved. Before selecting
a host, use the [private synthetic staging handoff](PRIVATE_SYNTHETIC_STAGING.md).
The separately hosted marketing site is not an application environment.

Before first deployment document environment inventory, approvals, encrypted secret distribution, build artifact provenance, schema migration plan, health/readiness checks, smoke tests, monitoring, alerting, backup verification, and rollback procedure. Prefer progressive rollout with explicit stop conditions. Never use production patient data in unapproved environments.

## Release gate
Record release commit, exact commands, test results, security exceptions, clinical sign-off, rollback owner, change window and post-deploy verification. A successful CI run alone does not imply clinical production readiness.
