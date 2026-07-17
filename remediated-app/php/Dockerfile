FROM php:8.1-fpm

# 필요 확장 설치
RUN docker-php-ext-install mysqli pdo pdo_mysql

# Redis 확장 설치
RUN pecl install redis && docker-php-ext-enable redis

# 취약한 PHP 설정 (모의해킹용)
RUN echo "display_errors = On" >> /usr/local/etc/php/php.ini && \
    echo "allow_url_include = On" >> /usr/local/etc/php/php.ini && \
    echo "allow_url_fopen = On" >> /usr/local/etc/php/php.ini && \
    echo "session.cookie_httponly = Off" >> /usr/local/etc/php/php.ini && \
    echo "session.cookie_secure = Off" >> /usr/local/etc/php/php.ini

WORKDIR /var/www/html
