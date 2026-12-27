# V32 · Manager analytics

Base d7ecc092b9f59e4dca507273e1160decffbe3f3f. Local synthetic data only. No migration from V31. Existing S0 and approval gates remain.

Open الإحصائيات from laboratory reception or operations. GET only via the existing stock query, behind the same tenant, session and manager checks. Reads log laboratory.insights.view and return private no-store responses. The chart uses aggregate data, no patient names, and no external assets. Staff activity uses account suffixes and counts events including resubmission, not quality or unique cases.

Baghdad day, month and year filters reuse the finance amounts and period boundaries. Net invoices exclude discounts. Estimated profit deducts issued materials, losses and expenses. Cash flow subtracts supplier and expense payments from receipts. Test frequency counts order lines. Current-month quota, present debt and inventory alerts are not historical snapshots.

NOT RUN. Deferred isolated checks cover manager vs staff, tenant separation, zero activity, negative profit, Baghdad boundaries, cancellations, chart navigation, mobile rendering and print. Revert the V32 code to return to V31.
