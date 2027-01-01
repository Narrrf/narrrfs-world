# Use PHP 8.2 with Apache as base image
FROM php:8.2-apache

# Set working directory
WORKDIR /var/www/html

# Copy all website files to Apache document root
COPY . /var/www/html/

# Install necessary PHP extensions (including GD for JPG/PNG/WebP resize)
RUN apt-get update \
    && apt-get install -y --no-install-recommends libjpeg62-turbo-dev libpng-dev libwebp-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install mysqli pdo pdo_mysql gd \
    && rm -rf /var/lib/apt/lists/*

# Raise PHP upload/post limits for DSLR/smartphone JPGs and extend admin session lifetime
RUN printf "upload_max_filesize = 16M\npost_max_size = 32M\nmax_file_uploads = 20\nmemory_limit = 256M\nsession.gc_maxlifetime = 86400\n" > /usr/local/etc/php/conf.d/poolbauprofi.ini

# Enable Apache modules
RUN a2enmod rewrite
RUN a2enmod headers

# Set proper permissions
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

# Configure Apache to allow .htaccess overrides
RUN echo '<Directory /var/www/html>\n\
    Options Indexes FollowSymLinks\n\
    AllowOverride All\n\
    Require all granted\n\
</Directory>' > /etc/apache2/conf-available/poolbauprofi.conf \
    && a2enconf poolbauprofi

# Expose port 80
EXPOSE 80

# Start Apache in foreground
CMD ["apache2-foreground"]

