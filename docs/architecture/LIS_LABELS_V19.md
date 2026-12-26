# LIS v19 • Local simulation only

Independent S0 and ADR 0002 approval remain outstanding. No patient identities, clinical use, real specimen identifiers or results. Never use these labels on real material.

1. The manager enables catalogue items and assigns an eligible active team member a reception or sample role in LIS permissions. Refresh the employee dashboard after changes. Revoke access from the same panel.
2. Reception opens a number-only demo file, or reuses an existing file, and creates a test request. Numbers above the initial 60 are allocated up to 32000 per organisation. Reception cannot administer staff, edit prices, issue labels or change order status.
3. Sample staff issue one simulated Code 39 label per open order. Use the print view and match the displayed digits by keyboard or scanner before recording receipt or rejection. Reprints are recorded as user actions and do not confirm physical printing. The manager retains all demo actions.

Local bootstrap applies tests/verification/laboratory-approval/lis-demo.sql. Back up the local database before upgrading. To roll back, restore the matching previous code and backup in isolation. Do not remove Docker volumes.

Execution deferred by user. Pending checks include cross-tenant isolation, revoked staff, direct requests with denied actions, duplicate submissions, concurrent allocation, wrong or reused scans, terminal states, print dimensions and scanner compatibility.
