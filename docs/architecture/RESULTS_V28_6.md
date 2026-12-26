# V28.6 · Sample and report checks
Base 4cf3389de809f289d79e9a5dc62f6466338e933c. Local synthetic data only. No schema change.

ReceivedSamples groups events inside the existing laboratory scope by intake and barcode. One issue, one receipt and no rejection are required. Reprints and payments do not count. The workbench, result submission, approval and first issue now share this rule. Return for correction stays possible before issue. Issued reports block result changes. Laboratory reopens compare intake, patient file and serial with the archived payload.

This establishes order-level linkage only. No assay-specific specimen compatibility or clinical validation is inferred. Existing release gates remain. NOT RUN. Deferred isolated checks include wrong-order scans, missing issue, rejection and reprint, different reviewer, incomplete approvals, post-issue edits, mismatched archive and PDF reopen.
