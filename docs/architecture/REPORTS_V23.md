# V23 · Local review and A4 reports

Use synthetic data only. Internal approval is a workflow action, not medical release, an electronic signature or a compliance certification. No email or patient delivery.

The manager can assign a lab-wide reviewer instead of another LIS duty. A reviewer or manager other than the submitter can return a submitted revision with a mandatory encrypted reason or approve it. Reviewers cannot edit values. A return unlocks entry in the original section with the same barcode. Stale decisions fail. Approvals lock that assay. Version history retains actors, timestamps, values and decisions. Manager-only branding supports a JPEG or PNG source converted in the browser to a small JPEG, heading, subtitle, contact, footer and three palettes.

When all assays in one order are approved, issue its report once from the reports panel. First issue stores an encrypted snapshot of the report fields, patient identifiers and branding, with a stable serial. Later views render that snapshot with the installed template. Internal notes and billing are omitted. Printing uses the browser. Direct PDF uses the Docker image's WeasyPrint and Arabic fonts with a 15 second budget and 4 MiB response limit. A renderer failure offers browser print to PDF. Exports and physical copies leave application controls. No physical printer confirmation. No post-approval corrections or withdrawal workflow yet.

Back up the database and application key before rebuilding the container. Restore matching code and storage together for rollback. Local bootstrap updates role and status constraints and creates tenant-scoped append-only style and report tables. Do not use older bootstrap code on updated data.

Tests deferred by owner. Pending checks include fresh install and upgrade, separation of duties, revocation and isolation, concurrent decisions, return and resubmit, incomplete orders, branding changes after issue, long Arabic panels, A4 pagination, PDF rendering and restore.
