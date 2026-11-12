# Live PostgreSQL tenant integration — scope

This CI test uses PostgreSQL 16, a non-owner login role without BYPASSRLS, a disposable synthetic schema, real PDO PostgreSQL connections, FORCE RLS and tenant-aware composite foreign keys. It verifies missing-context denial, tenant A/B read isolation, cross-tenant write rejection, rollback behavior and context reset after transaction completion.

It does **not** bootstrap Laravel, run actual IAM migrations, test clinical data, test SQL injection resistance, provision production roles, prove full-table RLS coverage or demonstrate backup/PITR/HA. No production credentials or PHI are used. Review GitHub Actions results before claiming a pass.

The test runtime role can change its own custom PostgreSQL settings via arbitrary SQL; application authorization, prepared statements and restricted privileges remain mandatory.
