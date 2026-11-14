# ADR 0002 — API-first clients and React Native

Date: 2026-11-14
Status: Accepted as product direction; implementation pending

## Context
LI SYSTEM currently has a Laravel/PostgreSQL non-clinical identity and tenant foundation. Earlier proposed architecture documents mention MySQL and Capacitor; those proposals do not override implemented PostgreSQL or this newer platform direction.

## Decision
Keep one Laravel/PostgreSQL backend and versioned API. Use a dedicated React web console for platform Super Admin; React web for organization administrators, staff and patients; React Native/TypeScript for Android and iOS; React + Tauri for desktop. Share contracts and non-sensitive TypeScript utilities, not a single universal UI. Backend authorization is mandatory on every surface.

## Consequences
React Native does not automatically produce the planned Tauri desktop client. Native device integrations, push notifications, offline PHI handling and signing need individual design. Existing secure browser sessions remain until a separate reviewed native-client identity flow exists. No premature broad API exposure or clinical feature implementation.

## Supersession
For future implementation, this ADR supersedes platform choices (Capacitor mobile, MySQL database) in historical proposals only; historical documents remain for traceability. Current PROJECT_MAP and executable code remain authoritative for what is actually built.

See [cross-platform target](../architecture/CROSS_PLATFORM_TARGET.md).
