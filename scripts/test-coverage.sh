#!/usr/bin/env bash
# Run from any directory; each checkout reports only its configured source.
set -uo pipefail
root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
cd "$root" || exit 1
php_bin=${FUEL_TEST_PHP:-php}
export FUEL_CORE_CHECKOUT=${FUEL_CORE_CHECKOUT:-${FUEL_CORE_PATH:-$(dirname "$root")/fuel-core-remastered}}
export FUEL_CORE_PATH=${FUEL_CORE_PATH:-$FUEL_CORE_CHECKOUT}
phpunit=${FUEL_TEST_PHPUNIT:-$root/vendor/bin/phpunit}
if [[ ! -f "$phpunit" ]]; then
    phpunit="$FUEL_CORE_CHECKOUT/vendor/bin/phpunit"
fi
if [[ ! -f "$phpunit" ]]; then
    printf 'Install Core development dependencies or set FUEL_TEST_PHPUNIT.\n' >&2
    exit 1
fi
export XDEBUG_MODE=coverage
"$php_bin" -r 'exit(extension_loaded("xdebug") ? 0 : 1);' || {
    printf 'Xdebug is required for the authoritative coverage run.\n' >&2
    exit 1
}
mkdir -p coverage || exit 1
rm -f coverage/clover.xml coverage/junit.xml coverage/summary.txt || exit 1
"$php_bin" -d pcov.enabled=0 "$phpunit" -c phpunit.remaster.xml \
    --display-skipped --fail-on-skipped --fail-on-warning --fail-on-risky \
    --fail-on-deprecation --fail-on-phpunit-deprecation --coverage-text \
    --coverage-clover coverage/clover.xml --log-junit coverage/junit.xml \
    "$@" 2>&1 | tee coverage/summary.txt
statuses=("${PIPESTATUS[@]}")
tests=${statuses[0]}
"$php_bin" scripts/check-coverage.php coverage/clover.xml
gate=$?
if [[ "$tests" -ne 0 ]]; then exit "$tests"; fi
if [[ "${statuses[1]}" -ne 0 ]]; then exit "${statuses[1]}"; fi
exit "$gate"
