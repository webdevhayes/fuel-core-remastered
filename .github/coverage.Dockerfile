FROM ubuntu:24.04

ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates software-properties-common \
    && add-apt-repository -y ppa:ondrej/php

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        autoconf build-essential fonts-dejavu-core imagemagick locales nodejs pkg-config unixodbc-dev \
        php-pear php8.4-bcmath php8.4-bz2 php8.4-cli php8.4-curl php8.4-dev \
        php8.4-gd php8.4-imagick php8.4-intl php8.4-mbstring php8.4-memcached \
        php8.4-mysql php8.4-opcache php8.4-pgsql php8.4-readline php8.4-redis \
        php8.4-soap php8.4-sqlite3 php8.4-xdebug \
        php8.4-xml php8.4-zip \
    && update-alternatives --set php /usr/bin/php8.4 \
    && update-alternatives --set phpize /usr/bin/phpize8.4 \
    && update-alternatives --set php-config /usr/bin/php-config8.4

RUN pecl install https://pecl.php.net/get/pdo_sqlsrv-5.13.3.tgz \
    && printf 'extension=pdo_sqlsrv.so\n' > /etc/php/8.4/cli/conf.d/30-pdo_sqlsrv.ini \
    && localedef -i en_US -f UTF-8 en_US.UTF-8 \
    && localedef -i de_DE -f UTF-8 de_DE.UTF-8 \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

ENV XDEBUG_MODE=coverage
