#!/usr/bin/env sh

php -S localhost:80 tests/test_server.php  > /dev/null 2>&1 &
vendor/bin/phpunit $1