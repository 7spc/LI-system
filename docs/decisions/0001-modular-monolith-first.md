# ADR 0001: Modular monolith first; extract services by evidence
**Date:** 2026-11-05
**Status:** Proposed — requires owner review
**Owner:** Repository maintainers

## Context
LI-system starts as an LIS handling sensitive clinical transactions. A distributed microservices platform increases network, consistency, deployment and operational complexity before traffic is measured.

## Decision proposal
Use Laravel modular monolith, MySQL authoritative transactions, Redis bounded asynchronous work, transactional outbox, stateless API replicas, and React-based clients. Keep module ownership and versioned contracts so extraction remains possible. Adopt selective CQRS for non-authoritative projections. Defer Kafka, Go/Rust service extraction, service mesh, SPIFFE/SPIRE and multi-region active-active writes pending measurable requirements and approved threat/operations design.

## Alternatives
Microservices and database-per-service immediately; serverless-first; polyglot stack. These remain options but are not justified by current evidence.

## Consequences
Faster initial integration and stronger local transaction boundaries; must enforce module isolation and measure scaling bottlenecks. Reassess when measured throughput, independent team release needs, isolation or reliability requirements warrant extraction.

## Acceptance
Requires engineering, security, clinical and operational review; no production deployment approval implied.
