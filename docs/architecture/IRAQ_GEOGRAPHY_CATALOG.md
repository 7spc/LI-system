# Iraqi geographic catalog v1

Scope: BR-018–024, governorate-level initial catalog only. Verified legal change: Law 7/2025, Gazette 4824 (5 May 2025), and Decree 21/2025, Gazette 4825 (12 May 2025), establish Halabja as governorate 19. Sources:
- https://cosit.gov.iq/index.php/ar/2013-01-31-08-43-38 (historical governorate population indicators)
- https://moj.gov.iq/view.9222/
- https://www.moj.gov.iq/view.9248/
- https://cosit.gov.iq/ar/2020-12-28-07-22-104 (2024 administrative code updating process)
- https://iraqdtm.iom.int/AlternativeCODs (historical alternative humanitarian boundaries, not current authoritative legal hierarchy)

The LI-IQ-* identifiers and fixed ULIDs are application-owned, not official statistical codes or ISO subdivision codes. English labels are application display transliterations. Never recycle IDs. A partial lower-level catalog includes Halabja district and four named subdistricts based on the Ministry of Planning's approved 2023 map announcement (https://mop.gov.iq/archives/12510) and Law 7/2025. This is not a claim that the 2023 list has been independently reconciled against every later administrative change. No other lower-level hierarchy or existing organization location is inferred. Current official complete district/subdistrict code list, license and post-Halabja parent mappings have not been verified; importing these is blocked pending a reviewed source snapshot. Record source date/version, checksum, authoritative code namespace, parent mappings, counts and discrepancies before importing. Do not silently reparent referenced rows or delete missing entries.

## Performance evidence
CI executes scripts/database/geography_benchmark.sql after migrations as owner in disposable PostgreSQL 16. 100,000 synthetic rows in a session-local temporary table; baseline before candidate composite index and after index creation; ANALYZE then EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON). Raw plans archived with foundation results. This is a controlled index-shape comparison, not a platform authorization path, production distribution or SLA measurement. Existing real-schema RLS regression remains required. District/subdistrict indexes, skew, pagination, concurrency and production migration locks remain unmeasured. Do not force index use or assert speed from a single run.

## Rollout
Forward-only additive reference insert; migration fails on collisions rather than overwriting existing entries. Review preexisting IQ entries before migration. No schema policy/grant changes. Retain references on rollback, revert dependent feature use and follow reviewed recovery plan. CI and independent migration/workflow review pending.

Additional candidate sources for review: https://nogp.gov.iq/DatasetDetailsA.aspx?id=17 (official census open-data listing); https://mop.gov.iq/archives/35531 (2025 census results announcement, notes detailed subdistrict data available to governorates); https://cosit.gov.iq/ar/?id=1503&option=com_content&view=article (administrative coding update methodology). Census-era geography is not necessarily the current legal hierarchy; verify post-census changes before importing. Do not require lower-level selections in registration until coverage and version are verified.
