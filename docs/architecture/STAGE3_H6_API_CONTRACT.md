# H6a — browser IAM descriptive API contract
Baseline 0692f5efecbdcd74b8b5e7899e7c62a54fb59ad9; ADR 0004 BR-001/002, BR-025–028, SEC-T04; S0-02/07/10 open.

Update internal OpenAPI 3.1 contract to version 0.2.0; cover all 16 existing browser auth and platform provisioning operations, including CSRF, MFA, legacy and four test-only scoped recovery routes. Document current response shapes, session and MFA boundaries, generic acceptance, 404/503 pilot behavior, correct logout 204, and password/token constraints. No full-factor recovery reset endpoint. Supported client schemas deliberately omit prohibited fields (stricter than Laravel's allowance for empty prohibited fields). No public publication, runtime route change, new dependency or client generation.

Extend existing Node source-contract regression with route/method parity, CSRF metadata, scoped testing-only gates, status and component reference checks. Expand existing client workflow path filters so changes to Laravel web routes/controllers/middleware trigger the existing checks. Static checks are not YAML parser/schema validation or runtime API conformance. Remaining invitation/tenant/native routes are outside this increment; do not label contract complete. H6b browser realm coverage requires separate synthetic fixture/server with restricted runtime, never owner HTTP credentials; scoped pilot enabled-browser coverage requires reviewed isolated synthetic harness. H5c policy remains blocked.

NOT RUN: Node tests, OpenAPI parser, PHPUnit, browser, lint, PHPStan, scans, CI and performance. No runtime or database changes, no merge/deployment. Independent review NOT VERIFIED. Revert contract/tests/workflow changes together if needed.

H6b adds realm-enabled/scoped-disabled Playwright regression and restricted server fixture, see STAGE3_H6_BROWSER_REALM_COVERAGE.md. NOT RUN; no enabled scoped browser evidence.
