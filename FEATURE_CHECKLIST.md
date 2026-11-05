# Mandatory Feature / Change Checklist

## Before implementation
- [ ] Requirement and acceptance criteria are clear; ambiguity escalated
- [ ] Existing code, tests, modules, docs, migrations and dependencies inspected
- [ ] Existing capability reused where appropriate; owning module identified
- [ ] Threat model updated: input, authn, authz, tenant, secrets, injection, SSRF, uploads, abuse
- [ ] Data consistency, schema, migration, indexing, retention and rollback assessed
- [ ] API/event compatibility and supported clients assessed
- [ ] Concurrency, retries, idempotency, failure modes, observability and capacity assessed
- [ ] Test plan written with negative/adversarial cases

## During implementation
- [ ] No prohibited module dependencies, cross-module table access or cycles
- [ ] No hardcoded secrets or privileged shortcuts
- [ ] Explicit validated inputs and outputs; prepared SQL; scoped authorization
- [ ] Bounded memory, requests, timeouts, queries and retries
- [ ] Migration follows expand-migrate-contract when necessary
- [ ] Tests added without weakening unrelated assertions

## Before completion
- [ ] Formatting and static analysis PASS
- [ ] Unit and integration tests PASS
- [ ] Auth/tenant/IDOR/mass-assignment regression tests PASS where applicable
- [ ] API and browser tests PASS where applicable
- [ ] Dependency, secret and static security scans PASS or authorized exception documented
- [ ] Database migration and restoration plan validated where applicable
- [ ] Representative load/performance check completed where applicable
- [ ] Independent review performed for security-sensitive changes
- [ ] Deployment, monitoring, feature flag and rollback plan ready
- [ ] Report contains exact commands and results; unrun checks explicitly identified