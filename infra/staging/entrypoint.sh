#!/usr/bin/env bash
set -euo pipefail

die() { printf '%s\n' "$1" >&2; exit 1; }
[[ "${LI_SYNTHETIC_PREVIEW:-}" == true ]] || die 'Startup refused: explicit synthetic preview opt-in required.'
[[ "${PORT:-10000}" == 10000 ]] || die 'Startup refused: this preview listens on port 10000.'
[[ "${STAGING_GATE_USER:-}" =~ ^[A-Za-z0-9_.-]{1,48}$ ]] || die 'Startup refused: missing or invalid gate username.'
bcrypt='^\$2[aby]\$1[0-4]\$[A-Za-z0-9./]{53}$'
[[ "${STAGING_GATE_BCRYPT:-}" =~ $bcrypt ]] || die 'Startup refused: a bcrypt hash with cost 10–14 is required.'
[[ "${APP_URL:-}" =~ ^https://[A-Za-z0-9.-]+$ ]] || die 'Startup refused: exact HTTPS preview origin required.'
[[ "${FRONTEND_URL:-}" == "$APP_URL" ]] || die 'Startup refused: frontend must use the same HTTPS origin.'
[[ "${APP_KEY:-}" =~ ^base64:[A-Za-z0-9+/]{43}=$ ]] || die 'Startup refused: a unique 32-byte Laravel key is required.'
[[ -n "${DB_HOST:-}" && -n "${DB_DATABASE:-}" && -n "${DB_USERNAME:-}" && -n "${DB_PASSWORD:-}" ]] \
    || die 'Startup refused: the isolated runtime database settings are required.'

# This package deliberately does not run migrations, workers, or clinical/pilot routes.
export APP_ENV=production APP_DEBUG=false SESSION_SECURE_COOKIE=true SESSION_DRIVER=database CACHE_STORE=database
export DB_SSLMODE=verify-full PGSSLROOTCERT=/etc/ssl/certs/ca-certificates.crt MAIL_MAILER=array
export LABORATORY_EMAIL_CONFIRMATION_ENABLED=false LABORATORY_REVIEW_QUEUE_ENABLED=false
export LABORATORY_APPROVAL_PILOT_ENABLED=false LABORATORY_EVIDENCE_PILOT_ENABLED=false
export LABORATORY_MANAGER_SETUP_PILOT_ENABLED=false LABORATORY_MANAGER_ACTIVATION_PILOT_ENABLED=false
export LABORATORY_EXISTING_MANAGER_ACTIVATION_PILOT_ENABLED=false

umask 027
install -d -o root -g www-data -m 0750 /run/li-preview
rm -f /run/li-preview/htpasswd
printf '%s:%s\n' "$STAGING_GATE_USER" "$STAGING_GATE_BCRYPT" >/run/li-preview/htpasswd
chown root:www-data /run/li-preview/htpasswd
chmod 0640 /run/li-preview/htpasswd
unset STAGING_GATE_USER STAGING_GATE_BCRYPT
exec apache2-foreground
