# V39 | Web design and English navigation

Local development only. No database, session, role or permission changes. No new external services. No tests run.

The active home route uses laboratory-start. Its portal switch and both dashboard switches share li.appearance.language with authentication, recovery, registration, review and LIS navigation. Arabic is the default. Storage failures leave an in-page toggle. The shared design39 Blade partial loads same-origin styles and scripts. The two dashboards keep their own renderers. English uses LTR, Arabic RTL. Motion respects the device preference.

words39.js maps fixed interface strings. Mark authored laboratory controls with data-ui39. Never mark user records, free text, report output or form values. New copy needs a matching dictionary entry. Registration uses the selected plan’s English name and translates capacity, catalogue features and price labels. The receipt is translated after the existing asynchronous main replacement. The language switch does not submit or reset forms.

Scope excludes native Android, patient portal, clinical print templates and outgoing mail. English coverage is partial for operational pages, server notices, dynamic summaries and validation messages. Geographic names and custom content remain as supplied.

Deferred local acceptance with synthetic fixtures only: check both directions across sign-in, recovery, setup, approval, menu and search. Verify language changes mid-application with attachments, geography, coupon and live plan revisions. Check keyboard navigation, mobile widths, dark dashboard, reduced motion, printed labels and role boundaries before release.
