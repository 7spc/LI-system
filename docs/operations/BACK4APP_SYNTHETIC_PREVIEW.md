# Back4app free synthetic preview

This operator-only packaging branch is not a production rollout or a
candidate to merge. Use repository root (`./`) and choose **Dockerfile**,
not the auto-detected Node.js buildpack. The root Dockerfile must be
byte-for-byte identical to `infra/staging/Dockerfile` from the reviewed
base. Use Free only, keep auto deploy and managed PostgreSQL off, and
do not add a payment method. The provider's free URL is temporary.

Keep the existing [preview security contract](RENDER_NEON_SYNTHETIC_PREVIEW.md):
port 10000; verified, matching HTTPS origins; a separate bcrypt gate;
isolated synthetic PostgreSQL over TLS with hostname validation and
separate migration/runtime roles; no mail, public registrations, real
patient data, or automated startup migrations. Do not give the hosted
service database-owner credentials. Verify what probe the host requires:
the existing image deliberately rejects anonymous HTTP on every path.
Do not weaken that boundary to pass a provider check.

Local evidence: the root Dockerfile was compared byte for byte and the
existing entrypoint and smoke harness passed shell syntax checks. A
provider build, probe semantics, actual database connection and browser
sign-in are not verified by those checks. Never share the preview address
until anonymous rejection and authorized browser access have both been
verified over HTTPS. No change to the main branch or release flags.
