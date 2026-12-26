# V28.5 · Patient access
Base c53b046bb8d6b32c312523e7d66bc67015988cf4. Local synthetic data only. No migrations. No Android client changes.

PatientAccess validates the gateway binding format and session match. The local gateway remains the trust boundary. This does not verify phone ownership or attest hardware. Login and signup share a 60-second limiter per keyed phone digest after six failed credential or duplicate signup attempts, in addition to the route throttle. A successful authentication clears this counter. Missing accounts rotate the session.

Patient responses from the transaction request private, no-store caching. Report requests require a ULID, an arrived booking of the session account, a report released by progress25 under the delivery entitlement, and a matching intake inside the decrypted payload.

NOT RUN. Deferred checks include device mismatch, browser vs native sessions, logout, throttle expiry, revoked delivery, foreign bookings and mismatched reports. S0 and ADR gates remain.
