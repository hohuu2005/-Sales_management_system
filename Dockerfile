# Stage / Base: PHP 8.4 + Apache (khop voi Laravel 13 & Symfony 8.1)
FROM php:8.4-apache

# Gan nhan lien ket Docker Image voi kho ma nguon GitHub (GHCR)
LABEL org.opencontainers.image.source="https://github.com/hohuu2005/-Sales_management_system"
LABEL org.opencontainers.image.description="SIMS - Sales and Inventory Management System (Laravel 13 MVC)"

# 1. Cai dat cac goi he thong va extension PHP cho MySQL / Laravel / GD
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    libzip-dev \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo pdo_mysql gd zip bcmath opcache \
    && a2enmod rewrite \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# 2. Cau hinh Apache DocumentRoot tro thang vao thu muc public/ cua Laravel
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# 3. Cai dat Composer tu image chinh thuc
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# 4. Copy ma nguon du an vao container
WORKDIR /var/www/html
COPY . .

# 5. Tao thu muc cache/storage va cai dat thu vien production
RUN mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache/data storage/logs bootstrap/cache \
    && composer install --no-dev --optimize-autoloader --no-interaction --no-progress \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache \
    && chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

EXPOSE 80
CMD ["apache2-foreground"]
