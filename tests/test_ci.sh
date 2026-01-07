#!/usr/bin/env sh

php -S localhost:8000 tests/test_server.php  > /dev/null 2>&1 &
sleep 1
vendor/bin/phpunit $1