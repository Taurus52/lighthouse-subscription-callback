#!/bin/sh
set -eu

cd "$(dirname "$0")/.."

php_args=""
if ! php -m | grep -Eq '^(pcov|xdebug)$'; then
    if php -d extension=pcov.so -m | grep -Eq '^pcov$'; then
        php_args="-d extension=pcov.so"
    else
        echo "Для покрытия нужен pcov или xdebug." >&2
        exit 1
    fi
fi

# shellcheck disable=SC2086
exec php $php_args vendor/bin/phpunit \
    --coverage-text \
    --coverage-clover build/clover.xml \
    --log-junit build/junit.xml
