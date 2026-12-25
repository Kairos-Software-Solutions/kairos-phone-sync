# Build from the top of the repository: docker build -f docker/Dockerfile .
FROM php:8.4-apache@sha256:1811802e779f3f1926156ff8d1b299437cc161cd8272c2db0144bb79273fcff9

RUN apt-get update \
  && apt-get install -y --no-install-recommends libicu-dev libxslt1-dev media-types \
  && docker-php-ext-install -j4 intl sysvsem sysvshm xsl \
  && rm -rf /var/lib/apt/lists/* /etc/apache2/ports.conf /etc/apache2/sites-enabled/* /etc/apache2/conf-enabled/* \
  && touch /etc/apache2/ports.conf \
  && mkdir -p /srv/empty /state /app/awl && chown www-data:www-data /state

# Two files of the AWL library (LGPL 3) from the DAViCal project, which the calendar client needs.
ADD --chmod=644 --checksum=sha256:38e7ccb3555c6e0c061bcf812f38f69c5a3157096bd7757ae0b6c106310a2ca0 https://gitlab.com/davical-project/awl/-/raw/3e070157665111fc50c212a7bd9559cf7f6694c5/inc/XMLDocument.php /app/awl/
ADD --chmod=644 --checksum=sha256:10065c9bdb6610572b4a28f15cbba65c85f88e0d58f876c12da0d765446988ce https://gitlab.com/davical-project/awl/-/raw/3e070157665111fc50c212a7bd9559cf7f6694c5/inc/XMLElement.php /app/awl/
COPY docker/AWLUtilities.php /app/awl/

# Only what is used. The admin tools, which can erase phones, stay out.
COPY LICENSE TRADEMARKS src/index.php src/version.php /app/
COPY src/lib /app/lib
COPY src/include /app/include
COPY src/vendor /app/vendor
COPY src/backend/caldav /app/backend/caldav
COPY src/backend/combined /app/backend/combined
COPY src/backend/imap /app/backend/imap
COPY src/backend/ipcsharedmemory /app/backend/ipcsharedmemory
COPY docker/config.php docker/RequestLog.php /app/
COPY docker/apache.conf /etc/apache2/sites-enabled/phone-sync.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/phone-sync.ini

ARG VERSION=development
# The settings are all in config.php, so the backends' own files only have to exist.
RUN for name in caldav combined imap; do printf '<?php // See /app/config.php\n' > /app/backend/$name/config.php; done \
  && printf '%s' "$VERSION" > /app/version \
  && find /app -name '*.php' -print0 | xargs -0 -n1 -P4 php -l > /dev/null \
  && apache2ctl -t

VOLUME /state
EXPOSE 9000
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --start-interval=1s CMD curl --fail --silent --output /dev/null http://localhost:9000/health
