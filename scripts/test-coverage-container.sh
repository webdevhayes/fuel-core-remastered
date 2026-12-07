#!/usr/bin/env bash
set -euo pipefail
image=${1:?Usage: test-coverage-container.sh IMAGE [COMMAND...]}
shift
workspace=${GITHUB_WORKSPACE:-$PWD}
temporary=${RUNNER_TEMP:?RUNNER_TEMP must identify the disposable job directory}
options=(--rm --network host --user "$(id -u):$(id -g)"
    --volume "$workspace:$workspace" --volume "$temporary:$temporary"
    --workdir "$workspace" --env HOME=/tmp --env XDEBUG_MODE=coverage)
for name in FUEL_CORE_CHECKOUT FUEL_CORE_PATH FUEL_ORM_PATH FUEL_AUTH_PATH \
    FUEL_TEST_MYSQL_DSN FUEL_TEST_MYSQL_USER FUEL_TEST_MYSQL_PASSWORD \
    FUEL_TEST_PGSQL_DSN FUEL_TEST_PGSQL_USER FUEL_TEST_PGSQL_PASSWORD \
    FUEL_TEST_REDIS_HOST FUEL_TEST_REDIS_PORT FUEL_TEST_MEMCACHED_HOST FUEL_TEST_MEMCACHED_PORT; do
    options+=(--env "$name")
done
if [[ $# -eq 0 ]]; then set -- bash scripts/test-coverage.sh; fi
exec docker run "${options[@]}" "$image" "$@"
