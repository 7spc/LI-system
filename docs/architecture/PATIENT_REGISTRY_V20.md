# v20 • Local registration
Explicit scope change requested by owner. Separate patient registry in the local PostgreSQL workspace. No production release, S0 sign-off or ADR approval implied. No live data entered. Operational review and tests deferred.

Managers and desk staff can register and retrieve by exact name, phone and date of birth. Sample-only staff cannot access the register. Versioned notice and staff attestation, not a patient signature. No connection to mock orders. No correction or erasure UI yet. Protect the persistent app key with backups. Losing it breaks decryption and lookup. The local operator console exposes test credentials. Do not use this environment for live care.

Before live use review consent text, retention, access requests, operator credentials and key storage. Verify isolation, withdrawal of privileges, non-disclosure in logs, duplicate handling, consent, restore and encryption with synthetic data.
