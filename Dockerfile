FROM phpswoole/swoole:php8.4

WORKDIR /var/www

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --optimize-autoloader --no-scripts

COPY . .
RUN composer dump-autoload --no-dev --optimize && rm -f /usr/local/bin/composer

# Graceful stop: SIGTERM lets the workers call workerExit, finish the request in progress,
# stop background coroutines and close pool connections.
STOPSIGNAL SIGTERM
EXPOSE 9501

CMD ["php", "/var/www/server.php"]
