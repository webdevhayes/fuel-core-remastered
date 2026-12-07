#!/usr/bin/env bash
set -eu
# The caller supplies the documented integration environment, including service ports.
exec php -d pcov.enabled=0 "$@"
