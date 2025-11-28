FROM php:8.1-apache

# Install system dependencies
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip \
    && docker-php-ext-install mbstring

# Clear cache
RUN apt-get clean && rm -rf /var/lib/apt/lists/*

# Install composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy application files
COPY . .

# Create and set proper permissions for data files
RUN touch /var/www/html/users.json && \
    touch /var/www/html/error.log && \
    chown www-data:www-data /var/www/html/users.json /var/www/html/error.log && \
    chmod 664 /var/www/html/users.json /var/www/html/error.log

# Enable Apache mod_rewrite
RUN a2enmod rewrite

# Copy custom Apache configuration
COPY .htaccess /var/www/html/.htaccess

# Expose port 80
EXPOSE 80

CMD ["apache2-foreground"]