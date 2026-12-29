ARG PHP_TEST_IMAGE=arp-php-test:php85-local
FROM ${PHP_TEST_IMAGE}
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev unixodbc-dev \
    && docker-php-ext-install pdo_pgsql
RUN curl -fsSL https://packages.microsoft.com/config/debian/12/packages-microsoft-prod.deb -o /tmp/ms.deb \
    && dpkg -i /tmp/ms.deb && apt-get update \
    && ACCEPT_EULA=Y apt-get install -y --no-install-recommends msodbcsql18 \
    && pecl install pdo_sqlsrv-5.13.3 && docker-php-ext-enable pdo_sqlsrv