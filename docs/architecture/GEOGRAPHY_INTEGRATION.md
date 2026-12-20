# Geographic catalog integration and review

## 2026-12-20 · BR-018–024 change plan

Reconcile #52 at 0ba979a6b8c0a7b97329631914a49a43174eb0b0 with main c97de07bd615b23c3e7cefdfe01c4d85dbfc98ec. Preserve both histories, the protected foundation workflow, the existing public reference schema, the staged decision record and all newer lab flows. Recheck the closed review queue and the historical census against the newer Ministry study before treating any numbers as evidence. Do not use statistical data to grant legal status, modify a location, assign an official code or backfill an existing system.

The geography module owns the partial reference hierarchy. Only an opted-in disposable platform session may browse the staged rows through its existing session, role, MFA and audit controls. Read only current database references through indexed parent relationships. Show missing coverage and distinguish it from a missing or mismatched parent. Keep the registration fixture synthetic. No production credentials, email, rollout, patient data or changes to role grants.

## Verification plan

- Check merge bases and hashes, source pins, reconciled counts, parent identity, import gates and deterministic dry-run output. Test altered inputs, collisions, invalid filters, wrong realm, stale credentials, absent parents, restricted writes and prior geographic IDs.
- Run 100k and 1M disposable PostgreSQL plans with skewed distributions, record read and write cost and verify real column ordering. Include reference tables in recovery fingerprinting and assert post-restore grant restrictions.
- Check platform access, bilingual usability, keyboard and phone widths in Chromium. Re-run registration, staff, renewals and audit tests. Subject this candidate to independent review, protected checks and repository owner approval.
- Stop integration if the source conflicts with a previously issued identity, a grant broadens or cross-tenant data is exposed. Preserve staging history, keep national import closed and withdraw the optional reader if validation fails.

## Evidence as of 20 December 2026

The 10 forward-only migrations in #52 populate 19 governorates, 20 districts and 24 subdistricts. Nine governorates have a staged district. Eight have a path to a subdistrict, through 14 districts with children. Registration still uses synthetic ZZ. The import gate controls the historical queue only. Running the migrations loads the partial catalog even with the UI switched off. Use disposable databases exclusively until independent review of evidence, usage rights and pre-existing IQ records, including the Tayeb parent and disputed official codes. Keep the [chronological catalog](IRAQ_GEOGRAPHY_CATALOG.md) and its regional correction available.

[Table 26 of the Ministry statistical study](https://hci.mop.gov.iq/wp-content/uploads/2026/12/%D8%B1%D8%A4%D9%8A%D8%A9-%D9%85%D8%B9%D8%A7%D8%B5%D8%B1%D8%A9-%D9%81%D9%8A-%D8%AA%D8%AD%D8%AF%D9%8A%D8%AF-%D8%A7%D9%84%D9%85%D9%86%D8%A7%D8%B7%D9%82-%D8%A7%D9%84%D8%AD%D8%B6%D8%B1%D9%8A%D8%A9-%D9%88%D8%A7%D9%84%D8%B1%D9%8A%D9%81%D9%8A%D8%A9.pdf#page=82), printed pages 68–81, groups 440 locality observations in the 2024 census. The [earlier 181 district rows](../data/iraq-geography-2024-census-district-review.json) refer to 18 reporting governorates. Keep this reporting geography separate from today's 19. [Official announcement](https://mop.gov.iq/archives/35531).

| Earlier district label | Printed page and first observation | Earlier total | Table 26 sum | Change |
| --- | --- | ---: | ---: | ---: |
| الكوت | 77, row 8 | 653,243 | 654,110 | +867 |
| علي الغربي | 80, row 22 | 64,089 | 63,222 | −867 |

Both sets total 46,118,793. Keep both discrepancies open. The other 179 sums agree. Never infer a boundary change from this calculation.

To reproduce the [comparison](../data/iraq-geography-2026-census-crosscheck.json), count detail rows from one per printed page, ignoring headings and totals. For each observation verify urban plus rural equals total. Add totals for contiguous district labels within the same governorate, including across page breaks. Compare Arabic in NFC after removing spacing, tatweel and U+064B–065F and folding alef variants. In 18 groups the labels differ, so a unique equal total within the governorate is only a comparison aid. Only consider child labels under a matching district with an equal total and an earlier normalized historical match. Exclude district centres and ambiguous labels. Each pair gives a one-based offset in that district and a historical key. The 130 pairs require independent review. This repository retains computed comparisons and page locators. Source transcription and language still need human review. CI checks internal consistency, provenance and regression, and cannot validate the original print automatically.

## Local preview contract

With LABORATORY_GEOGRAPHY_PILOT_ENABLED and the existing dashboard pilot enabled on the isolated loopback testing database, open /platform/dashboard#places after platform MFA. GET /api/v1/platform/geography accepts optional governorate, district and after fields containing internal LI codes. Each parent and cursor must exist in its own scope. The response includes level, up to 25 rows with code, ar and en, and next (last code for another page, otherwise null). Filtering by name only searches the visible page. Successful reads record platform.geography.viewed within the transaction. No new role grants. Responses are private and cannot be cached. Identity limit is shared at 60 per minute.

| HTTP | Meaning |
| --- | --- |
| 401, 403 | Missing or stale session, wrong realm, missing verification or insufficient access |
| 404 | Disabled, unknown parent or cursor outside its parent |
| 422 | Invalid filter, body or missing ancestor |
| 429, 503 | Throttling or read failure |

## Verification and recovery

Run node --test tests/geography/evidence.test.mjs and python -B tests/verification/laboratory-approval/rehearse.py --upgrade --restore --browser in the locked test environment. The latter includes a predecessor schema without these ten migrations, a linked synthetic lab, an unassigned lab and post-restore SELECT-only checks. The local runner adds bilingual keyboard and width checks. For performance, both phases retain the primary key, status/type and the two sibling indexes. Each tests six plans twice without forcing scans and measures a 1,000-row write separately. Results depend on caches, skew and hardware. No capacity or production latency conclusions.

To stop the reader disable its flag, restart the pilot and sign in again. Retain referenced IDs. Recover a fresh isolated copy from the verified backup when needed. No down migration, automated import, production access or release approval.
