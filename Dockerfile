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

FROM base AS extra-scanners-stage

ARG YARAX_VERSION=1.25.0
ARG TRIVY_VERSION=0.77.0

RUN apt-get update && apt-get install -y \
    python3 \
    python3-venv \
    && rm -rf /var/lib/apt/lists/*

# Install YARA-X (yr)
RUN curl -fsSL "https://github.com/VirusTotal/yara-x/releases/download/v${YARAX_VERSION}/yara-x-v${YARAX_VERSION}-x86_64-unknown-linux-gnu.tar.gz" \
    | tar -xz -C /usr/local/bin yr && \
    chmod +x /usr/local/bin/yr

# Install YARA-Forge Core rules
RUN mkdir -p /opt/yara-forge && \
    curl -fsSL "https://github.com/YARAHQ/yara-forge/releases/latest/download/yara-forge-rules-core.zip" -o /tmp/yara-forge-core.zip && \
    unzip -q /tmp/yara-forge-core.zip -d /tmp/yara-forge-extract && \
    find /tmp/yara-forge-extract -name '*.yar' -exec cp {} /opt/yara-forge/yara-rules-core.yar \; && \
    rm -rf /tmp/yara-forge-core.zip /tmp/yara-forge-extract

# Install Trivy
RUN curl -fsSL "https://github.com/aquasecurity/trivy/releases/download/v${TRIVY_VERSION}/trivy_${TRIVY_VERSION}_Linux-64bit.tar.gz" \
    | tar -xz -C /usr/local/bin trivy && \
    chmod +x /usr/local/bin/trivy

# Install oletools (mraptor / olevba) in isolated venv
RUN python3 -m venv /opt/oletools-venv && \
    /opt/oletools-venv/bin/pip install --no-cache-dir oletools

FROM base AS production

RUN apt-get update && apt-get install -y python3 && rm -rf /var/lib/apt/lists/*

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

COPY --from=extra-scanners-stage /usr/local/bin/yr /usr/local/bin/yr
COPY --from=extra-scanners-stage /opt/yara-forge /opt/yara-forge
COPY --from=extra-scanners-stage /usr/local/bin/trivy /usr/local/bin/trivy
COPY --from=extra-scanners-stage /opt/oletools-venv /opt/oletools-venv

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
