# Stage 4 / BR-005: submitted laboratory request to dashboard

Parent `500cf29b81ff0e76c7888e625abbd04fd44023c5`: the normal platform
dashboard already has a gated read-only queue over the merged evidence schema.
This increment brings the synthetic issuance and confirmation pieces from
`837bf14f540d840f19957dd1f9cdf2dfc45da4d3` into the same app checkout.
It does not bring in the fixture router, approval writer or activation roles.

1. The isolated intake workload creates a case, reserves an encrypted synthetic
   contact with validated geography and issues its challenge in one transaction.
   This isn't a public application form. The intake workload is not the web role.
2. The in-process array mailbox captures one synthetic message; there is no
   network mail. A claimed but uncertain delivery is not automatically retried.
3. The standard Laravel route `/registration/email-confirmation` serves an Arabic
   confirmation page. Opening it does not modify evidence. The page removes the
   fragment locally and makes an explicit, same-origin CSRF-protected POST.
4. PostgreSQL compares a digest, locks the case and challenge, and consumes the
   proof together with insertion of the first evidence revision. A repeated
   confirmation does not add another event. The dashboard reads that same record.
   It is marked unchecked: email confirms neither licence nor authority.
5. Only the isolated test setup can install a restricted NOLOGIN definer and
   temporary function-only grant. The normal grant script and hosting flags
   are unchanged. The HTTP role has no direct read of mailbox/challenge tables.

The HTTP page is default-off, loopback-only, requires restricted PostgreSQL,
no debug, and the array mailer. It is hard-disabled outside local/testing;
do not enable or install the test grant in production. In the pilot, disable
the page and revoke function execution before rolling the code back. Retain
evidence and outstanding case state; do not destructively reverse migrations.

## Next approval increment
Keep a write capability separate from email confirmation and list reads. Require
an authorized reviewer and fresh MFA. The action should bind to one specific
application/evidence revision, serialize with amendments/withdrawal, and keep
duplicate holds intact. No reviewer may turn email proof alone into licence or
applicant-authority evidence. Add verified evidence references and a scoped
approval write before connecting any manager setup; failed/incomplete decisions
must leave entitlements untouched. Independent review, browser/provider checks,
rate-limit and queue capacity, jurisdiction coverage and deployment approval
remain release gates.
