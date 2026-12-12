# Stage 1: Install Composer dependencies
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock* ./
RUN composer install --no-dev --optimize-autoloader --ignore-platform-reqs

# Stage 2: Production Runtime
FROM php:8.3-apache

RUN apt-get update && apt-get install -y libpq-dev \
    && docker-php-ext-install pdo pdo_pgsql bcmath \
    && rm -rf /var/lib/apt/lists/*

# Listen on port 8080 (Cloud Run + non-root) and set DocumentRoot to /var/www/html/public
RUN sed -i 's/80/8080/g' /etc/apache2/sites-available/000-default.conf /etc/apache2/ports.conf \
    && sed -i 's|/var/www/html|/var/www/html/public|g' /etc/apache2/sites-available/000-default.conf

# Create non-root user and prepare writable directories
RUN useradd -m -u 1000 appuser \
    && mkdir -p /var/www/html/storage/uploads \
    && chown -R appuser:appuser /var/www/html /var/log/apache2 /var/run/apache2

WORKDIR /var/www/html
COPY --chown=appuser:appuser --from=vendor /app/vendor ./vendor
COPY --chown=appuser:appuser shared/ ./shared/
COPY --chown=appuser:appuser app-processor/public/ ./public/

USER appuser
EXPOSE 8080