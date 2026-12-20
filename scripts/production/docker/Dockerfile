FROM mysql:8.4.7 AS mysql_tools
FROM php:8.3.27-fpm-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends libzip-dev python3 default-mysql-client ca-certificates \
 && docker-php-ext-install -j2 pdo_mysql bcmath zip \
 && rm -rf /var/lib/apt/lists/*
RUN printf 'memory_limit=512M\nupload_max_filesize=32M\npost_max_size=34M\n' > /usr/local/etc/php/conf.d/site.ini
COPY --from=mysql_tools /usr/bin/mysqldump /usr/local/bin/mysqldump
