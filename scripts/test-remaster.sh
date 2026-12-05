#!/bin/sh
set -eu

project_dir=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
exec "${FUEL_TEST_PHP:-php}" "$project_dir/vendor/bin/phpunit" --configuration "$project_dir/phpunit.remaster.xml" "$@"
