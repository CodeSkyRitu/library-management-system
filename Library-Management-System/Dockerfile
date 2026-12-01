FROM dunglas/frankenphp:1-php8.4-alpine AS runtime

WORKDIR /app

RUN apk add --no-cache ca-certificates \
    && update-ca-certificates \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && install-php-extensions pdo_mysql mbstring

COPY Caddyfile /etc/caddy/Caddyfile
COPY . /app

ENV PORT=80

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
