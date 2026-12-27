# V40 | LI Care and report localisation

Local development only. No database migration from V39. No tests, Android build, device preview, PDF generation or print checks run. Use synthetic records only.

## Patient surfaces

The web patient portal shares li.appearance.language with the dashboard. It translates marked labels, booking totals, consent, visit status and notifications. Polling compares the original server text before translating refreshed sections. The initial status snapshot must remain independent of display language.

Android 0.40-local (versionCode 40) uses a separate private appearance preference on the device. The language control redraws the current view, preserving unsent fields in memory during the switch. Cloud and local notification titles remain generic. The UI shares navy, jade and mint with the web workspace. Page motion, report card reveals and tab transitions respect the Android animator setting. Pairing, location, secure window settings and authentication remain in the existing local workflow. This is source code only.

## Reports and operations

The browser report switch changes marked labels and direction. The PDF action accepts an optional ar/en language field for server rendering. Older requests default to Arabic. The payslip form passes the same preference through its own protected download path. Report data, lab branding, sample codes, identifiers, units and values remain as issued. Translation does not reissue or update reports. A4 styling keeps the demo warning, repeating table headings, branding and reviewer references.

The laboratory dictionary includes additional operational labels, help, search prompts and status messages. New strings require explicit mapping. Some dynamic combinations, administrative content, email and OS prompts may remain in their original language. No remote translation service is used.

## Deferred local acceptance

Use synthetic records. Check both languages during booking and profile edits, cold start, session timeout, app pairing, push, offline behaviour, small displays and reduced motion. Confirm consent wording, lab permissions and cross-tenant denial. Compare HTML, direct PDF and print fallback with the same issued record including mixed scripts, long names, all three colour themes, multiple pages, and exact values. Check employee-only payslip download and invalid language rejection. Review unmapped UI strings by role before release.
