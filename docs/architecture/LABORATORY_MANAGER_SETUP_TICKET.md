# BR-005 / Stage 5: private manager setup authorization

Parent: `fe00d63a4bdad9318e86115369b65b909021a0e6`. The merged pilot stores
the approval and tier/term but does not create a manager. The current increment
adds the earlier missing durable issuance boundary, without a public endpoint,
system credentials or any notification.

- A separate issuer must be able to execute exactly the dedicated function.
  There is no application or PUBLIC grant, and no ordinary app table access.
  Migration owner is used only in the disposable test; production issuer and
  least-privilege owner must be separately reviewed before granting access.
- Issuance checks the locked latest valid approval and its exact evidence and
  matching claim. An older, withdrawn, invalidated, duplicate-held, or
  incomplete snapshot cannot support setup. The database caps a ticket at 15
  minutes and allows one preparation per approval revision.
- A new-manager ticket binds to the confirmed recipient challenge stored for
  the reviewed case; an already existing manager ticket uses the actor
  reference on that case, never a web-supplied subject. Recheck the existing
  manager's eligible first-lab role before consuming; this increment does not
  verify or change it.
- The caller privately receives a high-entropy proof; only a SHA-256 digest
  is committed. No recipient, raw proof, route, or email is published here.
  There is deliberately no repeat issue, consumption, recovery, activation
  or subscription-start path. The same-case retry gets no second proof.

Next: separately reviewed recipient/setup verification, authorization through
the normal manager session and MFA, and an atomic activation receipt tied to
the still-current decision. A future redemption must recheck authority and
time and append a single consumption record (not mutate these immutable
tickets). If issuance gets an uncertain outcome or expires, do not resend a
standing ticket or issue a replacement automatically. Design the operational
renewal path with replay and cancellation criteria first.
