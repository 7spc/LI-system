# V28.7 · Manual specimen allocation
Base 61188f35d2505c48a9ff61dbc8e771459436485c. Local synthetic use only. Back up the database and application key before starting. Migration 000004 adds nullable specimen JSON to intake_events. Restore matching database and code for rollback.

Label staff choose a type and nonempty subset of ordered assays. Workbench filters received codes by that subset through entry, approval and issue. Legacy null labels remain order-wide and are marked in reception. No clinical compatibility rules are inferred. The type is recorded per barcode, not a centrally managed catalogue.

Static review only. HandlesIntakes checks expected outstanding balance and payment ceiling. HandlesOperations checks duplicate supplier invoices, remaining debt, lot quantity and expired issues. No accounting changes. NOT RUN. Pending isolated checks include upgrade, split and shared samples, wrong assay, reprint, legacy orders, stale payment, duplicate invoice and concurrent lot depletion.
