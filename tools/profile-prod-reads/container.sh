#!/bin/sh
set -eu

excimer_library=/ext/excimer.so
php_driver="php -d opcache.enable_cli=1 -d apc.enable_cli=1 /profile/driver.php"
if [ -f "$excimer_library" ]; then
    php_driver="php -d extension=$excimer_library -d opcache.enable_cli=1 -d apc.enable_cli=1 /profile/driver.php"
fi

if [ "$1" = profile ]; then
    $php_driver check
fi

exec $php_driver "$@"
