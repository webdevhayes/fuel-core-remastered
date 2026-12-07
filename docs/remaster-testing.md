# Running the remaster regression suite

This suite exercises the changes introduced during the remaster against actual
Fuel classes. It can run from a standalone checkout of the core repository.
It does not require the application starter, Oil, a private application or a
hosted CI service.

## Toolchain

Use Composer 2 and a maintained PHP **8.4, 8.5 or 8.6** patch release.
Contributor tests need at least PHP 8.4.1 because of
[PHPUnit 13.5](https://packagist.org/packages/phpunit/phpunit). The runtime manifest
declares `~8.4.0 || ~8.5.0 || ~8.6.0`. The [executed matrix](remaster-modern-runtime.md#executed-core-matrix)
records exact versions and the PHP 8.6 Memcached development-extension limitation.

Install the PHP extensions required by Composer, including mbstring, ctype, DOM,
XMLWriter, SimpleXML, cURL and OpenSSL. Database and cache integration tests additionally need
mysqli/pdo_mysql, pdo_pgsql, pdo_sqlite and memcached (PHP extension 3.0 or later). Those integrations use disposable
local or self-hosted services.

The generated CSRF JavaScript regressions also require Node.js on PATH (or set
`FUEL_TEST_NODE` to its executable). They execute the emitted helpers in an isolated
JavaScript context without browser or network access.

From the repository root:

```sh
composer validate --strict
composer install
composer test:remaster
composer audit
```

The committed lock file makes contributor installations reproducible. Composer
does not use a dependency's lock file when resolving packages for a consuming
application; that application must maintain its own lock file and audit results.
See [Composer's library guidance](https://getcomposer.org/doc/02-libraries.md#lock-file).

The local root manifest explicitly permits `composer/installers`. An application
that installs this `fuel-package` must make its own deliberate installer/plugin
decision and keep its expected installation paths. Dependency configuration does
not grant a plugin permission in another root project. See
[Composer allow-plugins](https://getcomposer.org/doc/06-config.md#allow-plugins).

You can select a PHP executable without changing the system installation:

```sh
FUEL_TEST_PHP=/path/to/php ./scripts/test-remaster.sh
FUEL_TEST_PHP=/path/to/php ./scripts/test-remaster.sh --filter StringCompatibilityTest
```

Tests that isolate process-local caches launch a PHP child process. Its binary,
extensions and configuration must be available too. When using a custom runtime,
export `PHPRC` to its configuration file as needed.

## Continuous PHP compatibility

All seven remastered repositories have a `PHP compatibility` workflow at
`.github/workflows/php-compatibility.yml`. Each push to the default development
branch or a `codex/**` branch, pull request to the default branch, and manual
run selects PHP **8.4, 8.5 and 8.6** explicitly on disposable Ubuntu runners.
Every version is required, with independent execution after another version
fails. The jobs verify the interpreter version, validate Composer metadata,
check dependency platform requirements, lint PHP, and run the remaster tests.
Warnings, PHP deprecations and PHPUnit deprecations fail the run. JUnit artifacts
are retained separately for each PHP version for up to seven days, subject to
repository retention policy. Existing
self-hosted coverage jobs and their coverage thresholds remain in place.

Core configures disposable MySQL 8.4, PostgreSQL 17, Redis 7 and Memcached 1.6
services for its backend tests. Redis uses Fuel's bundled client. The PHP 8.6
Memcached extension is built from the same pinned upstream compatibility
revision documented in [modern runtime verification](remaster-modern-runtime.md).
The job checks required extensions before running tests, then runs all real
companion acceptance groups and the fresh Composer consumer verifier.

The other package jobs test their own checkout against core's `1.9/develop`
branch. Core's acceptance run checks the five companions at `1.9/develop`.
Starter's job installs those six local package checkouts using Composer path
repositories, executes the installation hook, and runs `php tests/RuntimeSmoke.php`
to exercise the real front controller's home page, named greeting and 404.
It provides the starter's configured `en_US` locale first. Companion changes
must reach their development branches before core/starter CI can verify them
together; these jobs do not guess matching branches in other repositories.

### Verification on 7 December 2026

The initial suites, before integrating the newer upstream coverage work, passed
in unprivileged Linux containers with PHPUnit 13.5.1,
real MySQL, PostgreSQL, Redis and Memcached services, and Node.js:

| PHP | Tests across seven repositories | Assertions | Failures / errors / diagnostics / skips |
| --- | ---: | ---: | --- |
| 8.5.13 | 4,858 | 14,641 | 0 |
| 8.6.0 | 4,858 | 14,641 | 0 |

Each runtime also passed all 175 companion feature checks, the fresh consumer
installation/bootstrap/HTTP verifier, and the starter installation hook plus
three real HTTP route checks. The PHP 8.6 run used the pinned development
Memcached extension described above. PHP 8.4.26's local core baseline passed
1,393 tests / 3,807 assertions with 76 service-dependent skips; that run did
not verify the missing services. All seven manifests passed Composer validation,
all 793 PHP files passed PHP 8.5 syntax checks, and Actionlint with ShellCheck
passed for all seven new workflow files. The rebased suites are independently
verified by the hosted PHP compatibility checks on each repository's PR; those
checks report the current test counts after upstream coverage changes.

## What the bootstrap loads

`tests/remaster/bootstrap.php` loads Composer dependencies, the real Fuel
autoloader and the shared `bootstrap_autoload.php` class map. Both runtime and
test bootstraps use that same map. Application-class lookup, global aliases,
Config and Finder remain real implementations.

The fixture provides a minimal application configuration and a unique temporary
directory per process. Cleanup removes only that directory. It does not install
the framework's production error, exception or shutdown handlers over PHPUnit's
handlers, nor boot a live application with `Fuel::init()`.

PHP warnings, deprecations, risky tests and PHPUnit deprecations fail the new
suite. Existing `phpunit.xml` and `bootstrap_phpunit.php` remain available for the
legacy application-layout suite. Adding lifecycle return types to older test
files does **not** establish that all legacy tests pass on current PHPUnit.

## Database and cache integration

Configure disposable services explicitly. For MySQL/MariaDB, use a dedicated test
database and credentials with access only to that database:

```sh
export FUEL_TEST_MYSQL_DSN='mysql:host=127.0.0.1;port=3306;dbname=fuel_remaster_test;charset=utf8mb4'
export FUEL_TEST_MYSQL_USER='fuel_remaster_test'
export FUEL_TEST_MYSQL_PASSWORD='<test database password>'
./scripts/test-remaster.sh --filter Database
```

For Memcached:

```sh
export FUEL_TEST_MEMCACHED_HOST='127.0.0.1'
export FUEL_TEST_MEMCACHED_PORT='11211'
./scripts/test-remaster.sh --filter Cache
```

For PostgreSQL and Redis, also configure dedicated disposable services:

```sh
export FUEL_TEST_PGSQL_DSN='pgsql:host=127.0.0.1;port=5432;dbname=fuel_remaster_test'
export FUEL_TEST_PGSQL_USER='fuel_remaster_test'
export FUEL_TEST_PGSQL_PASSWORD='<test database password>'
export FUEL_TEST_REDIS_HOST='127.0.0.1'
export FUEL_TEST_REDIS_PORT='6379'
composer test:remaster
```

Redis regressions use logical databases 0 and 1, unique namespaces, Lua scripts
and a controlled connection-close test. Use a dedicated test server/account.
SQLite regressions create disposable local databases and need no external service.

Absent optional service configuration produces explicit skips. A configured but
unreachable service is a failure, not a reason to switch to a different driver.
The Memcached tests must select and assert the Memcached backend; passing the
default file driver is not evidence for Memcached behavior. Integration skips
are not sufficient evidence for a release that advertises those integrations.

Run the same checks on self-hosted infrastructure or locally for each release
PHP version. No GitHub Actions workflow or hosted runner is required by this
change. Record the PHP version, enabled extensions, dependency lock, service
versions, assertions, skips and exit status with each verification result.

## Input compatibility decisions covered here

The PHP modernization work deliberately defines boundary behavior instead of
casting every value to a string:

| API | Preserved or clarified behavior |
| --- | --- |
| `Html::anchor(null)` | Treat null as an empty relative URL and generate the base URL. |
| `Input::server()` / `headers()` | No arguments retrieve the complete map. An explicit null retains empty-key lookup semantics and the supplied fallback. |
| `Str::truncate(null)` / `is_html(null)` | Treat null as an empty string. Character counts use Fuel's configured encoding; HTML offsets are converted from PCRE byte offsets. |
| `Format::forge(null, 'xml')` / `'xml:ns'` | Return an empty conversion. XML strings and SimpleXML objects remain supported. |
| `Validation::add_field(..., null)` / `''` | Add a field with no rules, without creating an invalid empty rule. Existing string/array rule lists still work. |
| `Request_Driver::set_method()` | Accept nonempty HTTP tokens, including extension methods, and normalize case. Invalid input leaves the previous method intact. |
| `Html::mail_to_safe()` | Require a string with nonempty local/domain parts; null or malformed input raises an explicit exception instead of generating a broken link. This is not a complete email validator or a new contextual-escaping API. |

Unsupported nonstring values at these string boundaries now raise `TypeError`
instead of relying on implicit conversion. Applications relying on numeric,
boolean or object coercion must normalize those values deliberately. Invalid
string HTTP methods and missing email parts raise `InvalidArgumentException`.
No broad string cast was added to the already-guarded Basic authentication, MIME
matching, AJAX detection or JSON formatting paths.

The suite includes regression fixtures for multibyte text before tags/entities,
multibyte attributes, nested/self-closing tags, complete untruncated strings and
ordinary ASCII output. The HTML truncator is not an HTML sanitizer or a complete
HTML parser; this change preserves its established markup-oriented contract.

## Production Composer consumer verification

The separate [portable PHP verifier](../tools/verify.php) installs the public
[legacy application fixture](../tests/fixtures/legacy-app) into a new temporary
consumer. It uses the production `bootstrap.php` and `Fuel::init()`, including
the framework's actual runtime handlers. This complements the isolated PHPUnit
bootstrap described above. The existing [PowerShell verifier](../tools/verify.ps1)
remains available for Windows.

Use a core checkout containing this verifier. Clone the five public companion
forks into a common parent directory on their current development branch:

```sh
for package in auth email oil orm parser; do
    git clone --branch 1.9/develop \
        "https://github.com/webdevhayes/fuel-${package}-remastered.git"
done
```

From the core checkout, pass that parent directory explicitly when it differs
from the parent of the core checkout:

```sh
php tools/verify.php --forks=/path/to/companion-checkouts
```

Specific PHP and Composer executables can be selected without changing PATH:

```sh
php tools/verify.php \
    --php=/path/to/php8.4 \
    --composer=/path/to/composer.phar \
    --forks=/path/to/companion-checkouts
```

This entry point requires PHP CLI 8.4, 8.5 or 8.6, Composer 2, process creation, local TCP
connections, the PHP HTTP stream wrapper, and access to Composer package sources.
It checks that each checkout has its remastered package identity, then uses
explicit Composer path repositories with mirroring rather than symlinks. The
development version assigned to those local repositories is a fixture resolution
aid; it does not publish a package or establish a release tag.

The verifier checks:

- Composer update and locked install, strict manifest validation, locked advisory
  audit, and actual platform requirements.
- `fuel/core/`, the five named `fuel/packages/` directories, and `fuel/vendor/`
  installation layout, with one core runtime.
- Ten CLI compatibility assertions covering initialization, an application `Arr`
  override, namespaced core access, companion loading, dispatch, and missing routes.
- A real Oil `refine compatibility` invocation through the installed Oil package.
- Rejection of an invalid core path, and HTTP responses of `200 / remaster-ok`
  and `404 / not-found` from a real PHP development server.

CLI commands run outside the application directory. Normal fixture processes
clear an inherited `REMASTER_CORE_PATH`, ensuring they use the freshly installed
core; the invalid-path check sets that variable deliberately. The verifier stops
its HTTP server and retains the temporary consumer, its application lock file,
source paths, and command/HTTP logs. The final line prints their location.

### Foundation consumer checkpoint

On 5 December 2026, the consumer check passed on **Linux, PHP 8.4.28 and Composer
2.11.3**, using the current core changes and these public companion revisions:

| Companion | Revision |
| --- | --- |
| Auth | `fb49eeead6dd12c1f51c45beb63e594cc561af10` |
| Email | `b5c286c8f122e74f6b838d27a274b3ab6d1b9f7b` |
| Oil | `ff69cfaa7bc7829c3daf8505583a5f2da6b16fa7` |
| ORM | `ef7479517eb07bdf5378aec60b794923fd5558bd` |
| Parser | `a5d438b4bc3300e32e22205508747289e43f03be` |

The fixture resolved `fuelphp/upload` 2.0.10 and passed its consumer dependency
audit with no reported advisories. Run the verifier again for a new dependency
resolution or checkout revision; this result is tied to the tested versions.

Companion coverage here is package loading, with the named Oil task additionally
executed. ORM queries, Auth login flows, Email transports, Parser engines,
database TLS, full filesystem compatibility, and existing application upgrades
require their own acceptance checks. This earlier run did not establish PHP 8.5/8.6 support or a production
performance result. The subsequent [modern runtime matrix](remaster-modern-runtime.md)
and [companion feature checks](companion-acceptance.md) record the current expanded scope.

## Limits of the result

A passing targeted suite establishes only the behavior it exercises. Release
verification also needs the selected PHP matrix, a clean dependency audit,
application upgrade smoke tests, required integrations and representative
performance measurements. A clean advisory scan is not a complete security
audit, and no speedup percentage follows from these correctness tests.
