# BR-005 / Stage 5: second laboratory for an existing manager

Baseline `781def0380f84de60d993c58f62f8f3166d88386`. The synthetic form
uses an ordinary signed-in, MFA-verified organization session plus a new
TOTP and the existing-manager setup proof. Exact ticket, account, login epoch,
current approval and evidence are checked under PostgreSQL locks. Legacy
case-variant identity collisions are denied. The route is hard-blocked for
production and independently off by default; migrations add no runtime grants.

The first laboratory is read and locked to verify active manager authority,
including the lab module, active membership, and organization-admin grant.
The target scope originates exclusively from the approved record, not
browser input. Only the second laboratory, membership, local role and
approved subscription start are created. The account retains its password,
MFA settings, recovery codes and security version; the fresh TOTP step is
advanced normally. The shared receipt prevents duplicate starts across the
new- and existing-manager paths. Audit failure rolls the entire change back.

Verification command:
`python3 tests/verification/laboratory-approval/rehearse.py --foundation --upgrade`.
The same synthetic manager uses both paths via Laravel HTTP, with PostgreSQL
RLS active and dedicated limited grant owners. The second target approval
is fixture-seeded under normal evidence triggers. Tests cover revoked
first-lab authority, wrong-account and wrong-ticket denial, missing CSRF,
audit failure, one effective start, read access to both entitled labs, and
unchanged first organization, grant and receipt plus unchanged credentials.
The populated predecessor rehearsals precede the pilot; a production-sized
restore and migration with populated receipts are still release gates.

No real organization identity, host, production grant, public registration,
mail or billing is enabled. Before launch, verify current issuer and locality,
last-mile delivery through Postmark Sandbox, browser accessibility and the
combined lifecycle/restore on an approved environment. Restrict the initial
rollout to the authorized pilot. Follow existing review and merge gates.
