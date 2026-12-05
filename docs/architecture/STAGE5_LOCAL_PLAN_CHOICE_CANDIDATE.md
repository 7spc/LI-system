# Stage 5 candidate: plan decision on the local dashboard

Stacked on the default-off [local dashboard #57](https://github.com/7spc/LI-system/pull/57).
This is limited to one fixed synthetic Diyala case and two example tiers. It
does not activate accounts or subscriptions or publish the registration form.
The start rule remains as approved in [the subscription requirements](SUBSCRIPTION_RANKING_REQUIREMENTS.md#2026-12-01--initial-subscription-effective-date);
this slice stops at approved pending setup. The separate [storage #59](https://github.com/7spc/LI-system/pull/59)
and [browser #60](https://github.com/7spc/LI-system/pull/60) tests simulate setup
but are not trusted activation paths for an actual identity.

The additional decision flag is off by default, and inherits the existing
local, loopback, isolated IAM/database and array-mail guards. The dashboard
links the approved synthetic case to the plan form only if both flags and
the dedicated credential are present. Active platform assignment and MFA
are required; writes also require recent step-up, CSRF, an unchanged login
epoch and the exact approved geographic chain. Two explicit fixture checks,
tier and term are accepted. Client-supplied status or start time are refused.
The optional opt-in harness enables feature settings inside its test app only.

The read-only view shows the stored choice or pending-review state. A separate
fixture login can execute a single narrowly scoped function and cannot read
the application table or rewrite the stored decision. The function is owned by
the isolated non-superuser, fixes its search path, qualifies all relations
and is not executable by PUBLIC. Its unique decision and an actor-only
fixture audit commit together in the same dedicated store. A differing retry
is rejected; the identical choice returns the existing decision. These
permissions and SQL objects are verification-only and are not Laravel
migrations or production grants.

Identity revalidation and the fixture write use separate DB connections.
This bounded synthetic case is not evidence for a deployed distributed
transaction, in-flight revocation barrier, immutable business audit or a
trusted activation service. The main audit records the redacted view,
separate from the synthetic decision-store audit. There is no operational
entitlement, pricing, mail, licence evidence workflow, duplicate-facility
processing or activation endpoint.

## Verification and rollback

Run `bash tests/verification/stage4-persistence/rehearse.sh --dashboard` with
locked PHP dependencies and PostgreSQL on PATH. Local PHP 8.4.28 / PostgreSQL
17.12: **one real-route PHPUnit test / 155 assertions**, plus verified
decider privilege denials and persistence of the one decision and audit after
restart. The HTTP test covers default off, CSRF, stale MFA, unauthorized
organization users, audit-write failure, form validation, replay/conflict and
the pending-setup label with no start. SQL-only mode and PHPStan pass.
No hosted/browser validation of the new form, billing or rollout.
Disable the local decision flag and stop the disposable environment to
remove the capability; no data needs dropping. Obtain review of this code
and an approved real setup/activation boundary before further binding.
