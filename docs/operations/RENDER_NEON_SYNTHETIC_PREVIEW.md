# Render / Neon preview proposal

This is a private-use rehearsal with synthetic data, not a rollout.
Use the [operator handoff](https://github.com/7spc/LI-system/pull/68) first, including
an approved free-only account, expiry, exact revision, and designated
reviewer. There is no service, database or billing configuration in this
change. Postmark remains paused.

- Use one Render **Free** Docker web service with repository-root build
  context and Dockerfile path `infra/staging/Dockerfile`. Disable auto
  deploy and keep the TCP health check (port 10000). No worker or
  persistent disk. Free services sleep and have usage limits; stop if a
  payment method or paid plan is needed. The origin is publicly routable,
  but Apache requires a separate preview credential for every path,
  including health and assets. Use HTTPS only.
- In a separate Neon Free project, use the direct full hostname and
  `verify-full` with a trusted root CA. Keep migration and backup owners
  separate from a restricted runtime role created via SQL (not a default
  Neon console role). Migrations and grants are an explicitly reviewed
  one-shot action, not an application entrypoint. A build or a green
  port check cannot prove the deployed database role/TLS configuration.
- Before creation, prepare a one-use preview username and strong password;
  store only a bcrypt password hash (cost 10–14) in `STAGING_GATE_BCRYPT`
  and the login name in `STAGING_GATE_USER`. Generate the hash locally
  with a secure password prompt; never send the plain password or hash
  in chat, commit them or include them in CLI history. Keep a unique
  `APP_KEY` and runtime DB credentials in the host's secret settings.
  Set `LI_SYNTHETIC_PREVIEW=true`, `PORT=10000` and the exact matching
  HTTPS `APP_URL` and `FRONTEND_URL`. No provider credentials are needed.
- Before sharing any URL, verify anonymous access fails on the exact
  Render hostname, test HTTPS, and run the authorized synthetic sign-in
  and database role/TLS smoke. No invitation/recovery worker runs in the
  image and the laboratory pilot flags are forced off. Remove the
  disposable resources at the approved expiry.

Local check: `bash -n infra/staging/{entrypoint,check-image}.sh`.
Hosted image verification builds from the PR revision, uses local
synthetic passwords and loopback HTTP, and does not deploy or contact
Render/Neon. It does not exercise the actual PostgreSQL TLS, app
authentication, migrations or backup/restore on the selected host.
