# LI System · v16 decisions

The project owner accepted the current registration geography for application use on 24 December 2026. Retain the 19-governorate directory, the [440-row source ledger](registration-geography-v15.csv), the administrative overlays and manual address attestation. This closes the owner selection for phase one. Preserve legal provenance and the pending external evidence recorded in [v15](PHASE_ONE_V15.md). Do not promote statistical suggestions to statutory IDs.

## Resend handoff

The owner selected Resend for registration notices. This supersedes the generic registration SMTP setup in v15. The dedicated Laravel mailer li_resend pins smtp.resend.com, implicit TLS on port 465 and user resend. It reads only RESEND_API_KEY for authentication. Generic SMTP settings cannot redirect that key. The previous worker state and role restrictions remain in effect. The local Docker pilot still uses array mail and synthetic addresses.

1. Register a sending subdomain you control in [Resend Domains](https://resend.com/domains). Publish the exact provider-issued DNS records. Wait for verification. Disable click and open tracking for verification messages.
2. Create a sending-only key limited to this domain in [Resend API Keys](https://resend.com/api-keys). Inject it through the worker's private secret manager. Do not enter it in chat, the repository, the distribution archive, build logs or local pilot. Protect any Laravel configuration cache containing resolved secrets.
3. Use [the blank template](../../local-dev/registration-mail.env.example) as a reference on the dedicated worker. Configure the verified domain and a sender on that exact domain. FRONTEND_URL is the separate HTTPS web origin without a path or trailing slash. Leave LI_REVIEWED_CONFIRMATION_ORIGIN empty until that endpoint has been independently reviewed and deployed. The existing public intake and confirmation remain local only.
4. The deferred command php artisan registration:mail-config inspects local configuration only. It cannot confirm DNS, key permissions, connectivity, recipient eligibility or actual delivery. Keep the worker off pending review, verified live recipient issuance and a working HTTPS confirmation flow. The existing registration:notice command is for a single eligible case and does not schedule delivery.
5. On uncertain handoff retain the original ledger entry and reconcile it against Resend activity before any resend. For rollback disable dispatch, stop the worker, revoke the key and remove the dedicated worker grants. Preserve records.

Deferred checks include wrong key, divergent sender and domain, attempted SMTP redirect, insecure origin, wrong database role, local environment denial, duplicate claim and interrupted delivery, and confirmation with an authorized staging address. Owner deferred execution. No tests, DNS changes, account creation, live email, deployment or main merge performed.

[Resend SMTP reference](https://resend.com/docs/send-with-smtp) · [Domain verification](https://resend.com/docs/dashboard/domains/introduction) · [API keys](https://resend.com/docs/dashboard/api-keys/introduction)
