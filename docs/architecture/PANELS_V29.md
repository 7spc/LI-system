# V29 · Compound assay templates
Base 8661f08cbf7c983517e343e64e9624a733cdd999. Local synthetic records only. Existing definition JSON and encrypted result payloads are reused. No new migration from V28.9. Back up database and application key. Reload open forms.

Managers can order up to 32 uniquely named components per assay. Each has an optional unit and fixed reference text. General age bands and the general unit must be empty for a panel. No clinical values are seeded. One catalogue entry, price and specimen scope apply to the entire panel.

First save pins the panel. Later drafts and returns retain that version. Legacy results keep free rows. Each value is mandatory even for draft save. The server checks count, order, labels, units and reference text. Existing approval, report, PDF and Android views consume the same rows.

NOT RUN. Deferred checks include reordered templates, stale entry, duplicate labels, returned drafts, legacy edits, long PDF pagination and Android rendering.
