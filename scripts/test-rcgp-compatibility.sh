#!/usr/bin/env bash
set -uo pipefail
export XDEBUG_MODE=off RCGP_LOCAL_INTEGRATION=1
checkout=${1:?Usage: test-rcgp-compatibility.sh ISOLATED_RCGP_CHECKOUT baseline-or-candidate}
phase=${2:?baseline or candidate required}
case "$phase" in *[!a-zA-Z0-9_-]*|'') echo 'Invalid report phase' >&2; exit 2 ;; esac
cd "$checkout" || exit 1
test -f tools/workflow-database.php || exit 2
failed=0
output=".local/coverage-compatibility/$phase"
mkdir -p "$output"
run() {
    local name=$1
    shift
    "$@" > "$output/$name.txt" 2>&1
    local result=$?
    if [[ $result -ne 0 ]]; then failed=1; fi
    printf '%s %s\n' "$name" "$result" >> "$output/results.txt"
    return "$result"
}
: > "$output/results.txt"
run php-version php -v
run composer-validate composer validate --strict --working-dir=api
run platform composer check-platform-reqs --working-dir=api
run database-before php tools/workflow-database.php verify-original || exit 1
run backend php api/fuel/vendor/bin/phpunit --configuration api/fuel/app/phpunit.xml --fail-on-warning --fail-on-risky --fail-on-skipped --log-junit "$output/backend-junit.xml"
run auth-controller php api/fuel/vendor/bin/phpunit --configuration api/tests/auth-controller/phpunit.xml --fail-on-warning --fail-on-risky --fail-on-skipped
run auth-contract php api/fuel/vendor/bin/phpunit --configuration api/tests/auth-contract/phpunit.xml --fail-on-warning --fail-on-risky --fail-on-skipped
for script in check-backend-syntax check-export-compatibility check-case-export-encoding check-local-integration-sql-guard check-backend-coverage-receipts check-backend-cli-coverage check-workflow-coverage-curl check-marking-refresh-golden check-legacy-entity-compatibility check-tags-api-compatibility check-phpmailer-composition-compatibility check-manual-composition-csv-compatibility check-check-frontend check-twilio-compatibility workflow-access-unit workflow-password-unit workflow-file-sentinel-unit check-recording-callback-contracts check-backend-dispatch-contracts; do
    run "$script" php "tools/$script.php"
done
run integration-contracts php -n -d allow_url_fopen=0 -d 'disable_functions=curl_exec,curl_multi_exec,fsockopen,pfsockopen,stream_socket_client,stream_socket_server,socket_connect,mail,exec,shell_exec,system,passthru,popen,proc_open' tools/check-backend-integration-contracts.php
run oil php api/oil --version
run database-after php tools/workflow-database.php verify-original
cat "$output/results.txt"

exit "$failed"
