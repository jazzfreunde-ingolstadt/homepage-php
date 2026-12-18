#!/bin/sh
set -eu

image=${1:-jazzfreunde-agent:test}
docker run --rm --network none \
  --mount "type=bind,source=$(pwd)/api/public/.htaccess,target=/tmp/project.htaccess,readonly" \
  -e APACHE_DOCUMENT_ROOT=/tmp/public "$image" sh -ec '
    php -v | head -n 2
    node --version
    npm --version
    composer --version
    openssl x509 -in /etc/apache2/conf-enabled/localhost.cert -noout -ext subjectAltName | grep -q "DNS:localhost, IP Address:127.0.0.1"
    for extension in apcu exif gd intl ldap mysqli pdo_mysql pdo_pgsql pdo_sqlite pgsql xdebug zip; do
      php --ri "$extension" >/dev/null
    done
    php -m | grep -q "Zend OPcache"
    test "$(php -r '\''echo ini_get("xdebug.mode");'\'')" = coverage
    mkdir -p /tmp/public/app /tmp/public/mail /tmp/public/bundles /tmp/public/sitemaps
    cp /tmp/project.htaccess /tmp/public/.htaccess
    printf '\''<?php file_put_contents("/tmp/public/cache.txt", "apache"); echo "front:" . ini_get("xdebug.mode") . ":" . ini_get("xdebug.client_host") . ":" . (extension_loaded("pdo_sqlite") && extension_loaded("gd") ? "extensions" : "missing");'\'' > /tmp/public/index.php
    printf asset > /tmp/public/app/example.js
    printf asset > /tmp/public/mail/example.js
    printf asset > /tmp/public/bundles/example.js
    printf sitemap > /tmp/public/sitemaps/sitemap.xml
    chown -R developer:developer /tmp/public
    runuser -u developer -- sh -c "echo cli > /tmp/public/cache.txt"
    apache2ctl -t
    runuser -u developer -- start-apache
    for path in app/example.js mail/example.js bundles/example.js; do
      test "$(curl -fsS "http://127.0.0.1/$path")" = asset
    done
    test "$(curl -fsS http://127.0.0.1/sitemap.xml)" = sitemap
    test "$(curl -fsS http://127.0.0.1/route)" = front:debug:127.0.0.1:extensions
    test "$(curl -kfsS https://127.0.0.1/route)" = front:debug:127.0.0.1:extensions
    test "$(cat /tmp/public/cache.txt)" = apache
    for path in app/missing.js mail/missing.js bundles/missing.js; do
      test "$(curl -s -o /dev/null -w "%{http_code}" "http://127.0.0.1/$path")" = 404
    done
    runuser -u developer -- stop-apache
    echo "Image and Apache routing checks passed"
  '
