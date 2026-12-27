# V41 · Cross-module review

Local pilot with synthetic records only. Static source review against V40 (5103d16). No build, automated tests, runtime checks or clinical validation performed. No new schema or seed. Preserve the existing database volume and application key. Back up both before upgrading. Keep V40 available for rollback.

## Changes and deferred acceptance

| Boundary | Change | Check later using isolated fixtures |
|---|---|---|
| Team, navigation, task hub and results | Shared section eligibility and workspace read locking. Hub revisions track duty and date. | Disable an assigned section during a session. Check links, direct actions, search and badge after revocation, then check personal access and cross-lab denial. |
| Patient and reception | Shared phone normalisation and registration validation. Baghdad admission window used by the action and view. | Exercise Iraqi digit and prefix variants, legacy names, cancellation, duplicate reception and month-end quota contention. |
| Specimens and accounts | Non-desk flow omits patient identifiers and strips item prices. | Inspect barcode view and print output with sample-only access, then reconcile desk totals, discounts and receipts. |
| Patient report | Bound request fields and check report identity and test list. | Try mismatched serials, empty reports, another patient and an approved bilingual PDF. |
| Android | Session generation gates delayed replies. Expired requests require recovery without automatic mutation replay. | Expire a session during GPS and push callbacks, switch users and verify no stale state. Reconcile uncertain writes before retrying. |
| Web language | More explicit UI labels, stable option values and translated document search. | Switch Arabic and English during search, then compare submitted codes and printed output. |

## Open work

Review evidence is limited to source paths. No end-to-end sign-off for onboarding, tenant isolation, payroll, QC, inventory, document storage, backup recovery or all dynamic translations. Review clinical output and permissions independently before real use. Production identity, domain mail, mobile signing and live notification delivery remain separate deployment work. No APK is included.
