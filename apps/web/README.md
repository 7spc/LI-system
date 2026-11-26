# Unified web shell — stage 3, increment A

Requirements: ADR 0004 BR-001/002, BR-025–028 (public presentation only). This static preview is not the unified deployed web application or an authentication implementation.

## Scope and change checklist

- Public RTL service landing, three service categories, shared account information and patient-mobile notice. Preserve the existing website, portal and identity routes; no consolidation/deletion or deployment yet.
- Reuse the existing navy/teal visual identity. No new dependencies, JavaScript, credential fields, external URLs, tracking, or API requests. Account actions explicitly disabled until server-side realm separation is reviewed and implemented. Do not route public users to the legacy shared identity login as a workaround. No public link or registration for platform administrators.
- No database/schema, RLS, authorization, session, audit, subscription, native-client or clinical changes. No assumption that the pending geography catalog has merged. No new requests beyond static assets; browser performance and accessibility have not been measured.
- Acceptance: three service categories, Arabic RTL, valid fragment navigation, visible development status, disabled account controls, no credential collection or privileged navigation; responsive layout, keyboard focus and reduced-motion styles. Later browser testing must verify keyboard operation, contrast, mobile widths and screen-reader behavior.
- Existing client static regression suite extended, not weakened. Four equivalent static assertions were executed directly against the fetched HTML/CSS blobs and passed; actual Node test runner, browser and CI results on this PR remain unverified. No production changes, clinical data or release approval.

## Preview

From repository root, run:

```bash
python3 -m http.server 8080 --bind 127.0.0.1 --directory apps/web
```

Open http://127.0.0.1:8080/. This is a local preview, not a deployed service. Run `npm test` for the existing client static checks plus the new shell assertions.

## Next increment and rollback

Design server-side authentication realm separation, negative authorization cases, public account registration and email verification with independent security review before exposing real login or platform routes. Preserve existing invitation/recovery behavior and migration compatibility. Then integrate the reviewed shell into the same Laravel-hosted origin. No new domain, hosting, service or production release is implied. Revert this additive static increment to roll back; legacy surfaces are untouched.

## Increment B — staged server realm policy
The backend now contains a disabled-by-default server-side realm mode (see `backend/docs/FOUNDATION.md`). It does not enable the public account controls. Separate privileged interface and reviewed recovery/cutover remain pending.

## Increment C — separate platform sign-in
A gated, unadvertised platform sign-in view now reuses existing realm authentication and MFA endpoints. Public shell remains static and account controls disabled. Keep realm flag off until review, browser/HTTP tests and recovery/cutover are verified. Tests NOT RUN. No deployment.

## Increment D — Laravel-hosted public landing
GET / serves backend/resources/views/landing.blade.php with /landing/styles.css from backend/public. The existing apps/web preview is retained as canonical source; the Laravel copy differs only in the two local URLs and is checked for parity by the existing Node suite. Both account buttons remain disabled regardless of realm flag. No public link to legacy or privileged identity. Legacy clients and recovery routes are unchanged. Tests NOT RUN; staging/browser, load and review gates remain. Revert the increment to remove the root route and its copies.

## Increment E1 — account form hardening
Before public login activation, legacy and platform forms are hardened against accidental GET submission if JavaScript fails. No public account links added; recovery cutover and security approvals remain pending. Tests NOT RUN.

## Current Stage 3 scope (H7)
The static apps/web preview still has disabled account actions. Laravel landing has an ordinary identity link only during the synthetic scoped pilot; no privileged public links. Gated platform sign-in/dashboard shell and staged recovery are not production-ready. No public registration or legacy-client retirement. See ../../docs/architecture/STAGE3_H7_READINESS_REGISTER.md for current scope and blockers; historical increment notes above are not latest verified behavior. NOT RUN.
