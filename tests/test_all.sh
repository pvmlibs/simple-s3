#!/usr/bin/env sh

set -e

for (( i=81; i <= 85; ++i ))
do
  docker exec simpleS3_php$i composer update
  docker exec simpleS3_php$i composer run check
  docker exec simpleS3_php$i composer run test
  echo "------ TESTS FOR PHP$i PASSED! ------"
done
