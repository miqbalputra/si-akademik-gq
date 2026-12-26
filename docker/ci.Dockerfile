FROM composer:2 AS composer-bin
FROM sekolah:verified
COPY --from=composer-bin /usr/bin/composer /usr/bin/composer
COPY tests/ tests/
COPY phpunit.xml ./
ENV APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync
RUN composer install --prefer-dist --no-interaction --no-progress --optimize-autoloader
ENTRYPOINT ["php", "vendor/bin/phpunit", "--testsuite", "Unit,Feature", "--do-not-cache-result"]
CMD []
