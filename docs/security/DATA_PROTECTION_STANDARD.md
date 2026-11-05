# Data Protection Standard — Draft
**Status:** Requires privacy/legal and clinical approval before PHI collection.

## Data classes
- **Restricted clinical:** patient identifiers, demographics, orders, specimens, observations, reports, clinical audit; least privilege and purpose-limited access.
- **Restricted security:** credentials, MFA secrets, session tokens, encryption keys, recovery material; separate storage and access rules.
- **Confidential business:** billing, operational data, tenant configuration; scoped access and retention.
- **Public:** approved marketing/help content; never infer that clinical catalog data is public.

## Field inventory contract
For each field record owner, sensitivity, lawful purpose/basis, tenant/branch scope, permitted readers/writers, encryption and lookup strategy, log/event/export policy, retention/deletion/legal hold, backup treatment and cross-border restrictions. Keep a machine-reviewable inventory once schema exists.

## Encryption and keys
TLS for every remote hop; encrypted database disks/backups and private object storage; field-level protection for sensitive identifiers where threat model requires it. Use managed secrets and key management, least-privilege key access, separate environments, rotation/revocation, audit and tested restore. Avoid raw PHI in Redis keys, logs, tracing, URLs, analytics or QR payloads.

## Data lifecycle
Consent and legal basis are not interchangeable. Cross-tenant exchange requires a specific lawful authorization model and access audit. Define data minimization, access/export controls, correction and amendment, retention schedules, legal hold and defensible deletion with legal review. Never invent Iraq-specific retention periods or residency rules.

## Required verification
Tenant isolation, unauthorized export, report link expiration, backup restore with keys, logging redaction, field encryption and search behavior, deletion/retention under legal hold, compromised-key rotation and incident evidence handling.
