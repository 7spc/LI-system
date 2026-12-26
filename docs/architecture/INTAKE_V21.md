# V21 • Local intake
Manager enables catalogue prices and assigns staff. Desk and manager can open the encrypted patient record and confirm the updated privacy notice when ordering. The admission references the organisation and patient together. Training scenarios remain separate.

An order captures prices and discount in IQD. Cash movements are append-only. Full, deferred and partial settlement use the same ledger. Each write checks the current balance or price revisions under the organisation transaction lock and carries a unique token. The Baghdad day report distinguishes gross, discounts, net invoices, actual collections including older debts and outstanding balances across all days. No tax accounting, refunds or reversals. Both manager and reception have cash and discount authority.

The sample role sees request numbers, selected services and sample events without demographics or billing. Each label belongs to one request. Reprint records a request, not a successful printer job. Scan matching is required for receipt and rejection. Pending includes requests without any receipt or with outstanding labels. Rejected labels stay in history. Order receipt and barcode printing require selecting the matching printer paper size. No diagnostic results.

The queue checks for changes every 30 seconds while visible. Editing or reviewing a record prevents forced reload. Local scope only. All visits currently load together. Add pagination before large datasets. Protect storage and key backups. Take a backup before upgrade and restore matching code and data together on rollback.

Execution deferred by owner. Pending synthetic checks include role revocation, RLS, duplicate and concurrent submissions, stale prices and balances, midnight rollover, scanner accuracy, print sizes, navigation, responsive layout and reduced motion. No operational clearance or real patient data.
