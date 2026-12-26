# V28.4 · Patient services
Base f7969ff66dba25f05344ed622fbdf73103b0f9b3. Local synthetic data only. Existing release gates remain.

PatientPortal binds the session account inside the transaction before calling PatientBookings or the native-only PatientHealth writer. Reserve and cancel lock patient then lab. Cancellation validates the booking ULID and restricts updates to future pending or confirmed records of the session owner. BookingDirectory shares quota, future time and term end checks across display and reservation. SQL directory25 counts appointments by Baghdad appointment month excluding declined and cancelled records. Repeat visits consume separate slots. No schema, route or Android client changes.

NOT RUN. Deferred checks include concurrent last-slot requests, cross-account cancellation, month rollover, expiry, changed prices and stale health revisions.
