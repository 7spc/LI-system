# API and Event Contracts — Draft

No API endpoints have been implemented. Define OpenAPI 3.1 contracts and example validation fixtures before implementation.

## Candidate API families
- `/api/v1/auth/*`: session/account lifecycle, rate limits, MFA policy
- `/api/v1/patients/*`: patient registry, identifiers, authorized lookup
- `/api/v1/orders/*`: order creation and state transitions
- `/api/v1/specimens/*`: accession and custody events
- `/api/v1/results/*`: observations, verification, approvals, amendments
- `/api/v1/reports/*`: private report generation and authorized retrieval
- `/api/v1/catalog/*`: test catalog and reference ranges

These paths are proposals; not guaranteed final names.

## Required cross-cutting contracts
Tenant and actor context, server-side authorization, pagination, validation errors, request IDs, idempotency keys for retryable writes, versioned state transitions, audit events, backwards-compatible schema evolution and no sensitive data in URLs.

## Event envelope proposal
`event_id`, `event_type`, `schema_version`, `occurred_at`, `tenant_id`, `aggregate_id`, `correlation_id`, and redacted `payload`. Publish via transactional outbox and document consumers and retry semantics.

## External standards
FHIR/HL7/ASTM integrations require separately approved mapping and conformance testing. See Master Specification.

## IAM endpoint contract reference
[**IAM Foundation V2**](IAM_FOUNDATION_V2.md) defines the proposed canonical versioned `/api/v1` authentication, organization provisioning, invitations, session and role APIs. Earlier unversioned examples are illustrative only. Executable OpenAPI 3.1 request/response schemas remain to be authored and validated.
