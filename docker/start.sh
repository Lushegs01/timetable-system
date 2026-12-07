#!/bin/sh
# Container start-up: optional first-run setup, then the web server.
# Both steps are safe to repeat on every start (see docs/DEPLOY_VERCEL.md).

if [ "${MIGRATE_ON_START:-true}" = "true" ]; then
  php /app/bin/migrate.php up || echo "start-up: database migration failed (see the error above)" >&2
fi

# First administrator, created only while the database has no users at all.
if [ -n "$INITIAL_ADMIN_EMAIL" ] && [ -n "$TT_ADMIN_PASSWORD" ]; then
  php /app/bin/create-admin.php --if-no-users \
    --email="$INITIAL_ADMIN_EMAIL" --name="${INITIAL_ADMIN_NAME:-Administrator}" \
    || echo "start-up: could not create the first administrator (see the error above)" >&2
fi

exec frankenphp run --config /etc/caddy/Caddyfile
