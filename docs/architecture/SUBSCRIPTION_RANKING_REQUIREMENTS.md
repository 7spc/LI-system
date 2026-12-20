# Subscription ranking and intelligence — proposed requirements

Owner direction (2026-11-25): laboratory subscription tiers, monthly patient slots, commercial search priority in patient app, and statistics-based upgrade advice. Bronze/Silver/Gold/Platinum/Diamond are proposed initial labels. Prices, quotas, staff/branch limits and add-on terms require approval; no hardcoded production entitlements.

- Shared subscription engine, service-specific versioned plans/features, auditable changes and one effective subscription per organization. Enforce entitlements server-side; immutable historical terms and transactional, idempotent renewals.
- Proposed monthly slot unit: distinct patient served per organization per usage period; define patient identity, timezone, period boundary, cancellation, retries, upgrades, downgrades, annual billing and add-on expiry before implementation. Concurrent consumption must be atomic and deduplicated. Do not block existing results, ongoing care or safety-critical operations due to commercial quota.
- Filter patient directory by eligible service/location/availability first; paid rank may order relevant results, visibly disclosed as commercial placement, never clinical quality. Offer distance/price/rating alternatives where data is reliable. No PHI in directory projection.
- Explainable recommendations from aggregate tenant-scoped usage, forecast, growth, bookings, impressions, conversion, staff/branches and add-on cost; show uncertainty and sufficient-data thresholds. Recommend keeping or downgrading when appropriate. No automatic payment or tier change. Rules and thresholds versioned and audited.
- Super Admin manages plans, features, ranking priority and recommendation policy through reviewed administrative operations. Platform analytics expose only authorized aggregate data; tenant analytics stay isolated.
- Acceptance gates: negative authorization/RLS tests, quota race/idempotency tests, period rollover, versioning/expiry, pricing comparison, paid-rank disclosure, data minimization and independent review. No subscription schema, data collection, ranking algorithm, or recommendation engine implemented by this document.

## 2026-12-01 — Initial subscription effective date

The Super Admin selects the tier and monthly or yearly term at approval. The term starts once, when activation succeeds after password setup and MFA and the laboratory administrator gains operational access. Pending setup or failed activation consumes no subscription time. Retrying the same activation preserves its original effective timestamp. Owner-approved Stage 5 product requirement. Documentation only. Tests NOT RUN. Parent `9a8087ad2f1ce3dade9d5b69b079ee8562279920`.
