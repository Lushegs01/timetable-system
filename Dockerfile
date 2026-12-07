# Container image for Vercel (Container Runtime) or any Docker host.
# PHP 8.3 served by FrankenPHP (Caddy). Only public/ is web-accessible.
FROM dunglas/frankenphp:1-php8.3-alpine

WORKDIR /app

RUN install-php-extensions pdo_mysql zip opcache \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-app.ini"
COPY docker/Caddyfile /etc/caddy/Caddyfile
COPY docker/start.sh /usr/local/bin/tt-start
RUN chmod 755 /usr/local/bin/tt-start

# Application code only: no tests, docs, .env files or developer tooling.
COPY composer.json ./
COPY app ./app
COPY bin ./bin
COPY config ./config
COPY database ./database
COPY includes ./includes
COPY public ./public
COPY templates ./templates

# Defaults for a stateless, multi-instance host. Project environment variables
# (Vercel: Settings > Environment Variables) override every one of these.
ENV PORT=80 \
    APP_ENV=production \
    APP_FORCE_HTTPS=true \
    TRUST_PROXY_HEADERS=true \
    SESSION_DRIVER=database \
    LOG_FILE=php://stderr \
    MIGRATE_ON_START=true

# Applies pending migrations (MIGRATE_ON_START) and, on first run, creates the first
# administrator from INITIAL_ADMIN_EMAIL / TT_ADMIN_PASSWORD; then starts FrankenPHP.
CMD ["tt-start"]
