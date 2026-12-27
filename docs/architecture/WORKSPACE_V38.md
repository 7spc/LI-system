# V38 | Laboratory workspace

Local only. No schema changes from V37. Runtime, browser, print and acceptance tests deferred by request. No release or production approval.

The team dashboard and ten LIS views load shell38 (Blade, external JS and CSS). Existing module actions, print templates and access checks remain in their owners. The dashboard retains team tabs. Smaller screens use a drawer on LIS pages. Theme and sidebar preferences use the dashboard's existing li.appearance keys. Reduced motion disables transitions. The dashboard language switch covers new navigation and summaries. Operational screens remain Arabic.

* GET on the existing laboratory LIS endpoint with ?shell=1 resolves active staff or manager, latest duty and navigation. X-LI-Overview: 1 requests manager-only daily reports, pending bookings, monthly remaining booking slots and seven Baghdad calendar days of orders. A dash means capacity unavailable. Refresh for new figures. Hub counts use the V37 media type.
* Ctrl/Cmd+K filters the available sections locally. Enter submits a CSRF-protected form POST to ?shell=1 with q (2–80 characters). Up to 24 rows, matching exact reception order keys or barcodes, readable task and document titles, and manager catalogue or active employee email. No patient names or result text are searched. No query in URLs or audit payload. Title search decrypts eligible records on request. Measure performance before large deployments.
* The shell is presentation only. Each destination still authorizes its own request. Personal portal access is separate from operational duties. Super admin, public pages and mobile clients are outside this change.

Deferred local review with synthetic fixtures: exercise role changes, paused memberships, two tenants, private archives, missing quota and Baghdad day boundaries. Verify chart totals against reception, search and anchors, keyboard focus, narrow screens, dark contrast, sign-out, reduced motion, label and report print layouts.
