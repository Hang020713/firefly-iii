# Firefly III application image for this fork.
# The application repository does not build on its own. Official images start
# from fireflyiii/base (PHP 8.5, nginx and the Firefly entrypoint scripts).
# Build from the repository root:
#   docker build -f docker/Dockerfile --build-arg FIREFLY_III_VERSION=6.7.14-expense-share.1 .
FROM fireflyiii/base:latest

ARG FIREFLY_III_VERSION=6.7.14-expense-share.1
ENV FIREFLY_III_PATH=/var/www/html \
    FIREFLY_III_VERSION=${FIREFLY_III_VERSION} \
    COMPOSER_ALLOW_SUPERUSER=1

LABEL org.opencontainers.image.title="Firefly III expense sharing" \
      org.opencontainers.image.version="${FIREFLY_III_VERSION}" \
      org.opencontainers.image.description="Firefly III 6.7.14 plus directional shared withdrawals"

WORKDIR /var/www/html

USER root
COPY --chown=www-data:www-data . /var/www/html
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod 755 /usr/local/bin/entrypoint.sh \
    && mkdir -p storage/upload storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --optimize-autoloader
