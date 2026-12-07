# Full line coverage and RCGP compatibility

Verified on 6 December 2026. All seven repositories independently pass exact
executable-line coverage, complete suites and their strict coverage commands.

## Complete-suite results

| Repository | Initial covered/total | Final covered/total | Tests | Assertions |
| --- | ---: | ---: | ---: | ---: |
| Core | 5024/13664 | 13575/13575 | 2355 | 8128 |
| ORM | 2005/3368 | 3365/3365 | 831 | 2427 |
| Auth | 210/1228 | 1228/1228 | 649 | 1895 |
| Email | 458/760 | 758/758 | 632 | 1505 |
| Oil | 326/1407 | 1405/1405 | 657 | 2479 |
| Parser | 188/679 | 679/679 | 576 | 1871 |
| Starter | 6/6 | 6/6 | 204 | 513 |

Every final command exits zero. There are no failures, errors, skips, warnings,
deprecations or risky tests in the authoritative runs. Required MySQL,
PostgreSQL, SQLite, Redis, Memcached, image, FTP/SMTP/HTTP and parser boundaries
execute. Dedicated services and temporary paths isolate integration state.

The original source inclusion remains intact, including unexecuted files.
Coverage ignores are disabled. Supported-runtime cleanup removed obsolete PHP
version paths and proven redundant local branches; no coverage exclusions or
ignore annotations were added. Native subprocess/HTTP work contributes only
its actual Xdebug data through PHPUnit's source and executable-line filter.

## Tested revisions and evidence

All package changes are uncommitted in isolated worktrees under
`C:/Users/hayes/.codex/worktrees/coverage-100/`, on `codex/coverage-100`.
Original working checkouts were not edited. No commits, pushes, pull requests,
merges or deployments were made.

[coverage-evidence.json](coverage-evidence.json) records every exact base commit,
covered/total count, test result and SHA-256 of its tested file manifest.
Each repository's `coverage/tested-files-sha256.json` identifies the canonical
Linux runtime/test/configuration bytes, including uncommitted changes.
Git heads alone do not identify these uncommitted candidates.

Each worktree retains `coverage/clover.xml`, `coverage/junit.xml`,
`coverage/summary.txt`, `coverage/run.log` and `coverage/exit-code.txt`.
Core also retains `coverage/final-evidence.json`, `coverage/changed-syntax.json`
and the RCGP logs under `coverage/rcgp/coverage-compatibility/`.

## Environment and commands

Package suites: Linux Docker via WSL Ubuntu, PHP 8.4.28, Xdebug 3.5.3,
PHPUnit 13.5.1 from the existing Core Composer lockfile, PCOV disabled.
Runs use unprivileged UID 1000 and canonical LF source files. The disposable
runner has en_US.UTF-8/de_DE.UTF-8 locales, ext-bz2 and genuine PDO_SQLSRV 5.13.3,
plus the extensions and services documented in [COVERAGE.md](../COVERAGE.md).
RCGP baseline and candidate use PHP 8.4.27 and its installed PHPUnit 9.6.39,
without upgrading application dependencies.

Set `FUEL_CORE_CHECKOUT` and `FUEL_CORE_PATH` to the tested Core checkout,
`FUEL_ORM_PATH`/`FUEL_AUTH_PATH` to the tested sibling packages, and the
`FUEL_TEST_MYSQL_*`, `FUEL_TEST_PGSQL_*`, `FUEL_TEST_REDIS_*` and
`FUEL_TEST_MEMCACHED_*` settings to disposable services. From each repository:

```sh
bash scripts/test-coverage.sh
php scripts/check-coverage.php coverage/clover.xml
```

The strict wrapper fails on skips, warnings, risky tests, deprecations and
PHPUnit deprecations. The Clover gate requires covered statements equal total
statements, with a positive total. Its 15 regression cases pass against each
of seven copies: 105 cases and 315 assertions, including a single uncovered
line, missing/malformed/empty reports, invalid counts and zero statements.

All 222 changed PHP/shell syntax checks pass. Seven workflow YAML documents and
seven PHPUnit XML documents parse. All seven Git diffs pass whitespace checks.
No Composer manifests or lockfiles changed; RCGP Composer strict validation and
platform requirements pass.

CI retains existing self-hosted runner and actor restrictions, includes
`codex/coverage-*`, retains failure artifacts and requires the exact gate.
Coverage branches require matching named branches in required sibling repos;
missing siblings fail rather than silently using different revisions. These
branches must be published together when publication is separately authorized.
Remote CI was not triggered by this local implementation.

## RCGP compatibility

Target branch: `codex/php84-flyenv`.
Exact application commit: `fb5bed798cd73116f1b09890fc19e074934e1b44`.

Both the unchanged baseline and final combined six-runtime-package candidate
pass all 29 check entries. The backend suite passes 567 tests / 1870 assertions.
Standalone authentication controller/contract suites, 19 backend scripts,
restricted integration/provider contracts, Oil bootstrap, Composer validation
and platform requirements pass. Disposable database fingerprints match before
and after testing.

The repeatable Linux harness is [test-rcgp-compatibility.sh](../scripts/test-rcgp-compatibility.sh):

```sh
bash "$FUEL_CORE_CHECKOUT/scripts/test-rcgp-compatibility.sh" "$RCGP_CHECKOUT" baseline
# Stage all six candidate packages in this isolated checkout's expected layout.
bash "$FUEL_CORE_CHECKOUT/scripts/test-rcgp-compatibility.sh" "$RCGP_CHECKOUT" candidate
```

The initial database guard must pass before application tests run. Per-check
logs and JUnit evidence are retained; any failed check makes the harness fail.
The original application, its constraints, aliases, overrides, configuration
and databases were not modified. Dedicated synthetic fixtures and local
provider contracts were used. No RCGP application changes or dependency
upgrades were needed.

The first candidate exposed a logical database-registry alias issue in Core.
A package regression reproduced it, the fix passed real database tests, and
RCGP then passed. Windows CRLF conversion of a byte-hashed RCGP JSON oracle
was corrected only in the disposable checkout to restore its canonical LF
bytes; all 51 golden checks passed. These were environment/candidate issues,
not outstanding baseline failures.

## Fixes and review

Regression-backed changes cover Core database aliases, foreign keys and grouped
joins; image/mask handling; HTTP encoding/authentication/header behavior;
asset/theme behavior; ZIP path safety; field/form behavior; filesystem/config
and Redis session handling; native PHP compatibility; Auth identity/password
state; Email recipients/SMTP; ORM relationships and persistence; Parser Jade;
and Oil argument handling, package configuration and console diagnostics.

Independent review found an alternate-key/composite-order regression in the
new ORM BelongsTo refresh and local service assumptions in new tests. Both were
reproduced and corrected. Real SQLite tests cover configured target keys and
column ordering; 94 strict service tests / 538 assertions also pass through
real loopback proxies on nonstandard MySQL/Redis/Memcached ports. Follow-up
review found no remaining critical or important issues.

Pre-existing unsupported ORM `Query_Temporal::hydrate()` and the abstract-schema
fallback for incomplete custom connections retain their existing errors;
tests explicitly document those behaviors. They are not RCGP regression
failures. There are no outstanding acceptance blockers.
