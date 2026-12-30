# Application image — requires evetools-base:latest (see: make base-build), or any base image passed as BASE_IMAGE
ARG BASE_IMAGE=evetools-base:latest
FROM ${BASE_IMAGE}

ENV APP_ENV=prod
ENV DOCTRINE_DEPRECATIONS=disabled

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY frankenphp/php-prod.ini /usr/local/etc/php/conf.d/zz-prod.ini

# Composer install (cache layer: only invalidated if composer.json/lock change)
COPY composer.json composer.lock ./
RUN composer install --prefer-dist --no-dev --no-autoloader --no-scripts --no-progress

# Application code
COPY . .
RUN touch .env

# Autoloader + bundle assets (assets:install does not need DATABASE_URL)
RUN composer dump-autoload --optimize && \
    php bin/console assets:install public --no-interaction

# Warmup cache + Doctrine proxies (baked into image)
RUN DATABASE_URL='postgresql://warmup.invalid/warmup?serverVersion=16' \
    REDIS_URL=redis://warmup.invalid \
    DEFAULT_URI=http://warmup.invalid \
    php bin/console cache:warmup --env=prod

# Permissions
RUN mkdir -p var/cache var/log && chmod -R 777 var

# Caddy config
COPY frankenphp/Caddyfile /etc/caddy/Caddyfile

# Health check
RUN mkdir -p public && echo '{"status":"ok"}' > public/health.json

EXPOSE 80 443

ENTRYPOINT ["frankenphp"]
CMD ["run", "--config", "/etc/caddy/Caddyfile"]
