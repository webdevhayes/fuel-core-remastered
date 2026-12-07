# Coverage and RCGP compatibility

The acceptance target is **exactly 100% executable-line coverage** in this
repository's existing `phpunit.remaster.xml` source scope, including files
that no test loads. Other repositories' results cannot compensate for gaps.
Do not narrow the source scope, add coverage-ignore annotations, or remove
integrations to meet this target. Branch/path coverage is a separate metric.

CI checks out the same named `codex/coverage-*` branch in required sibling
repositories. Publish the matching candidate branches before running those
workflows; a missing sibling branch fails the checkout. Development-branch
runs use sibling `1.9/develop` revisions. This prevents a candidate run from
silently substituting a different package revision.

## Reproduce the coverage gate

Use Linux, an unprivileged user, canonical LF checkout line endings, PHP 8.4,
Composer 2, and Xdebug. Install development dependencies from the Core lockfile:

```sh
composer install --working-dir="$FUEL_CORE_CHECKOUT" --no-interaction --prefer-dist
bash scripts/test-coverage.sh
```

`FUEL_CORE_CHECKOUT` defaults to the sibling `fuel-core-remastered` checkout;
`FUEL_CORE_PATH` supports the ORM bootstrap. Set both to the same intended Core
revision. Core itself can use `FUEL_CORE_CHECKOUT="$PWD"`. Set `FUEL_TEST_PHP`
or `FUEL_TEST_PHPUNIT` to select another PHP executable or PHPUnit entrypoint.
PCOV is explicitly disabled so an installed PCOV extension cannot supersede
Xdebug. Run child PHP processes with the same extensions and configuration.
Core's currency-format tests require the `en_US.UTF-8` and `de_DE.UTF-8`
monetary locales (or the Windows equivalents listed in the tests). Generate
the Linux locales once when provisioning the test runner; missing locales
fail with an actionable message rather than silently skipping coverage.

Core CI builds `.github/coverage.Dockerfile` to supply PHP 8.4, the required
native extensions, ImageMagick, Node.js and generated locales. The runner needs
Docker access; package installation happens inside the image and does not need
host sudo. `scripts/test-coverage-container.sh IMAGE` runs as the runner's UID,
mounts the checkout and disposable job directory at their original paths, and
passes the configured service endpoints through. Linux host networking reaches
the job's dynamically published service ports. The strict suite and exact gate
are unchanged. Docker caches the image build layers between runs.

Core additionally needs `ext-bz2` and the genuine `pdo_sqlsrv` extension for
legacy ZIP decompression and SQL Server driver option contracts. SQL Server
transport failures use controlled PDO boundaries; other database integrations
use the real disposable engines. Keep these extensions installed in child PHP
processes as well. Core requires the real ORM checkout (`FUEL_ORM_PATH`), ORM
requires Auth (`FUEL_AUTH_PATH`), and Auth requires ORM (`FUEL_ORM_PATH`). Sibling
checkouts are discovered by default; do not substitute fake framework classes.

Provision disposable integrations required by the selected tests. Core uses
MySQL, PostgreSQL, Redis, Memcached, SQLite, Node.js, and local HTTP fixtures;
ORM additionally uses its configured MySQL tests. Set the `FUEL_TEST_MYSQL_*`,
`FUEL_TEST_PGSQL_*`, `FUEL_TEST_REDIS_*`, and `FUEL_TEST_MEMCACHED_*` variables
documented by Core's `docs/remaster-testing.md`. Never use application or
production databases. Required integration skips fail acceptance.

Artifacts are `coverage/clover.xml`, `coverage/junit.xml`, and
`coverage/summary.txt`. Check an existing report with:

```sh
php scripts/check-coverage.php coverage/clover.xml
```

The gate requires positive integer statement counts and exact equality of
covered and total statements. Missing, invalid, empty, or partial reports fail.
A displayed rounded percentage is insufficient. Tests failing or skipping
also fail the coverage command, even when the report is fully covered.

## RCGP acceptance is mandatory

All package fixes and updates must remain compatible with RCGP branch
`codex/php84-flyenv` on PHP 8.4. The initial inspected application commit is
`fb5bed798cd73116f1b09890fc19e074934e1b44`; record the exact application and
package commits used for every baseline/candidate comparison.

Use an isolated RCGP checkout with its locked development dependencies and
dedicated disposable services. Capture the unchanged baseline first, then
install the candidate six runtime packages at RCGP's normal paths:
`api/fuel/core` and `api/fuel/packages/{auth,email,oil,orm,parser}`. Keep its
application, dependency constraints, aliases, overrides, and configuration
interfaces intact. The starter is not an RCGP dependency.

Run RCGP's `tools/Test-Backend.ps1` on PHP 8.4, its standalone authentication
controller/contract suites, and the affected application-flow checks. Its
database guard must verify a disposable restored fixture before and after
integration tests. Use local provider adapters and isolated contracts; do not
send provider messages or modify the existing application's databases.

The Linux equivalent of the applicable backend harness is included in Core:

```sh
bash "$FUEL_CORE_CHECKOUT/scripts/test-rcgp-compatibility.sh" "$RCGP_CHECKOUT" baseline
# Install the six candidate runtime packages into this disposable checkout.
bash "$FUEL_CORE_CHECKOUT/scripts/test-rcgp-compatibility.sh" "$RCGP_CHECKOUT" candidate
```

Use an already provisioned isolated checkout of the recorded RCGP commit with
its locked Composer dependencies, a synthetic local fixture database, and its
`workflow-database.php` restored baseline snapshot. The script stops if the
initial database guard fails. It runs all applicable PHP backend checks,
standalone auth suites and restricted provider contracts, keeps individual
logs/JUnit results under `.local/coverage-compatibility`, and exits nonzero if
any check fails. Frontend dependency installation and live-provider operations
are outside this package-compatibility harness. Record runtime package file
hashes alongside Git heads when testing uncommitted candidate worktrees.

Compare the final combined package set with the baseline. Pre-existing failures
must be identified separately, and no new failures are acceptable. An unrun
or blocked check leaves compatibility acceptance incomplete. Retain commands,
versions, exact covered/total counts, JUnit results, skips and failures with
the evidence; a coverage percentage alone does not establish compatibility.
