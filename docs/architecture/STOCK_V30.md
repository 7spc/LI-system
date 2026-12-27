# V30 · Assay-linked material issues
Base c2d312407125f9c7ee86d050f8cbbd9808257150. Synthetic local use. No migration from V29.

Select the order month and assay as manager. Enter all materials in one submission, up to 20 distinct items in whole stock units. One linked submission per intake and assay. Do not repeat prior manual movements. There is no automatic deduction on ordering, recipe, correction or reversal workflow.

The workspace transaction and lab lock cover replay, validation and allocation. The planner excludes expired lots, uses nearest expiry first and undated stock last. Insufficient quantities reject the entire group. Encrypted issue events share the submission token as group identifier and carry intake, assay and lot. The existing ledger counts each lot cost once. Monthly costs use movement time in Baghdad regardless of order date. Manual issues remain separate. Profit is an operational estimate.

NOT RUN. Deferred cases include concurrent duplicates, cross-lab requests, split lots, insufficient quantities, expiry boundaries, manual reconciliation, historical visits and print layout.
