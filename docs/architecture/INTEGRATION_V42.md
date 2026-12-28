# V42 · Integration review

Local pilot only. Based on V41 8fa33af. No schema change. Refresh open QC forms before saving. No build or tests run.

* QC readings carry the device revision displayed at selection. A calibration or status event invalidates an old selection even after reactivation. This does not introduce a clinical release policy.
* New order-linked manual stock issues must match every configured recipe quantity. Without a recipe the previous manual path remains. For recipes over 20 items use automatic issue on review. Historic movements remain unchanged. Unlinked stock movements still require reconciliation.
* Payroll posting and reversal check the destination ledger for a duplicate token before writing. Manual salary expenses remain available and must be reconciled separately.
* Midnight is an exclusive shift end when comparing leave and contract days in Baghdad.
* English feedback covers additional validation and conflict messages. Free text is preserved.

## Deferred local checks

Use two sessions for stale device revisions and recipe replacement. Verify split lots and shortages, historical manual issues, duplicate payroll tokens in either ledger, reversal and payslip visibility, midnight versus 00:01 shifts and bilingual errors. Repeat across isolated organisations. Full role, restore, translation and deployment reviews remain open.
