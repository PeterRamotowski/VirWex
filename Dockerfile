# Dockerfile
FROM php:8.3-fpm AS base

RUN apt-get update && apt-get install -y \
    git \
    unzip \
    wget \
    curl \
    build-essential \
    autoconf \
    pkg-config \
    libzip-dev \
    libonig-dev \
    libicu-dev \
    libssl-dev \
    libsodium-dev \
    libxml2-dev \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install \
    zip \
    mbstring \
    intl \
    pcntl \
    bcmath \
    sockets \
    sodium

RUN pecl install redis && docker-php-ext-enable redis

FROM base AS clamav-stage

RUN apt-get update && apt-get install -y \
    clamav \
    clamav-daemon \
    clamav-freshclam \
    && rm -rf /var/lib/apt/lists/*

RUN mkdir -p /var/run/clamav && \
    chown clamav:clamav /var/run/clamav && \
    mkdir -p /var/log/clamav && \
    chown clamav:clamav /var/log/clamav

FROM base AS yara-stage

RUN apt-get update && apt-get install -y \
    libyara-dev \
    yara \
    python3-yara \
    golang-go \
    make \
    && rm -rf /var/lib/apt/lists/*

RUN git clone https://github.com/jvoisin/php-malware-finder.git /opt/php-malware-finder && \
    cd /opt/php-malware-finder && \
    make && \
    chmod +x /opt/php-malware-finder/php-malware-finder

FROM composer:2 AS composer-stage

WORKDIR /app

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-scripts \
    --no-autoloader \
    --prefer-dist \
    --ignore-platform-reqs

COPY . .
RUN composer dump-autoload --optimize --no-dev

FROM base AS scr34m-stage

RUN git clone https://github.com/scr34m/php-malware-scanner.git /opt/scr34m-scanner && \
    chmod +x /opt/scr34m-scanner/scan.php

FROM base AS production

COPY --from=clamav-stage /usr/bin/clamscan /usr/bin/clamscan
COPY --from=clamav-stage /usr/bin/clamdscan /usr/bin/clamdscan
COPY --from=clamav-stage /usr/bin/freshclam /usr/bin/freshclam
COPY --from=clamav-stage /usr/lib/x86_64-linux-gnu/libclamav.* /usr/lib/x86_64-linux-gnu/
COPY --from=clamav-stage /etc/clamav /etc/clamav
COPY --from=clamav-stage /var/lib/clamav /var/lib/clamav

COPY --from=yara-stage /usr/bin/yara /usr/bin/yara
COPY --from=yara-stage /usr/lib/x86_64-linux-gnu/libyara.* /usr/lib/x86_64-linux-gnu/
COPY --from=yara-stage /opt/php-malware-finder /opt/php-malware-finder

RUN ln -s /opt/php-malware-finder/php-malware-finder /usr/local/bin/php-malware-finder

COPY --from=scr34m-stage /opt/scr34m-scanner /opt/scr34m-scanner

COPY --from=composer-stage /app /var/www/html

WORKDIR /var/www/html

RUN chmod +x scripts/*.sh

RUN cp vendor/marcocesarato/amwscan/dist/scanner /usr/local/bin/amwscan && \
    chmod +x /usr/local/bin/amwscan

RUN chmod +x scripts/install-phpmussel-signatures.sh \
    && ./scripts/install-phpmussel-signatures.sh

RUN mkdir -p var/cache var/log var/temp && \
    chown -R 1000:1000 var/ && \
    chmod -R 775 var/

RUN mkdir -p phpmussel-cache phpmussel-quarantine && \
    chown -R 1000:1000 phpmussel-cache phpmussel-quarantine phpmussel-signatures && \
    chmod -R 775 phpmussel-cache phpmussel-quarantine phpmussel-signatures

RUN curl -sS https://get.symfony.com/cli/installer | bash && \
    mv /root/.config/symfony-cli/bin/symfony /usr/local/bin/symfony

ENV APP_ENV=prod
ENV APP_DEBUG=0
ENV PHP_OPCACHE_ENABLE=1

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" && \
    echo "opcache.enable=1" >> "$PHP_INI_DIR/php.ini" && \
    echo "opcache.memory_consumption=128" >> "$PHP_INI_DIR/php.ini" && \
    echo "opcache.max_accelerated_files=4000" >> "$PHP_INI_DIR/php.ini" && \
    echo "opcache.validate_timestamps=0" >> "$PHP_INI_DIR/php.ini"

EXPOSE 9000

CMD ["php-fpm"]

FROM production AS development

RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

RUN apt-get update && apt-get install -y gosu && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

COPY docker/composer-entrypoint.sh /usr/local/bin/composer-entrypoint
RUN chmod +x /usr/local/bin/composer-entrypoint

COPY docker/dev-entrypoint.sh /usr/local/bin/dev-entrypoint
RUN chmod +x /usr/local/bin/dev-entrypoint

WORKDIR /var/www/html
RUN composer install --dev --optimize-autoloader --no-scripts

RUN chown -R 1000:1000 /var/www/html

ENV PHP_OPCACHE_ENABLE=0
ENV COMPOSER_ALLOW_SUPERUSER=1
ENV COMPOSER_CACHE_DIR=/var/www/html/var/composer-cache

FROM development AS testing

RUN apt-get update && apt-get install -y \
    nodejs \
    npm \
    && rm -rf /var/lib/apt/lists/*

RUN composer require --dev phpunit/phpunit symfony/test-pack

ENV APP_ENV=test
