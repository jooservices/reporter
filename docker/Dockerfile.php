# The runtimes the package promises. Reporter's core needs only what the official image ships
# (json, mbstring), plus Composer. Coverage is installed where the coverage driver builds: pcov
# 1.0.12 does not compile on PHP 8.6, so the 8.6 container runs the suites and the 8.5 container
# runs the suites, the coverage gate and mutation testing.
ARG PHP_IMAGE=php:8.6-cli@sha256:9bc69093cdff73d2dcf12bc34f4c308b8496a27dc3e6a4d0c332877289c6bf13
ARG WITH_PCOV=0
FROM ${PHP_IMAGE}

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# poppler-utils reads the finished PDFs back, exactly as the host does, so the runtime matrix runs
# the reference and render suites instead of skipping them. gd measures a rasterized page and
# pdo_pgsql reads the reference databases; neither is needed by the package itself.
ARG WITH_PCOV
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends git unzip poppler-utils; \
    apt-get clean; \
    rm -rf /var/lib/apt/lists/*; \
    install-php-extensions mbstring gd pdo_pgsql zip; \
    if [ "${WITH_PCOV}" = "1" ]; then \
        install-php-extensions pcov; \
        echo 'pcov.enabled=0' > /usr/local/etc/php/conf.d/zz-pcov.ini; \
    fi

RUN git config --global --add safe.directory /package

# The container runs as the invoking user, who has no home directory in the image, so Composer is
# given a directory it can write for its cache and its own state.
ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_CACHE_DIR=/tmp/composer-cache \
    COMPOSER_HOME=/tmp/composer-home \
    HOME=/tmp

WORKDIR /package
