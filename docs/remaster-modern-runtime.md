# Modern runtime changes and verification

This development batch continues the [security/performance foundation](remaster-foundation.md)
while preserving Fuel application controllers, models, route declarations and
package installation paths. Modern features are additive or have explicit
migration notes. It does not establish a stable release for every application.

## Implemented work

| Tracker | Change | Migration reference |
| --- | --- | --- |
| [#4](https://github.com/webdevhayes/fuel-core-remastered/issues/4) | Optional signed, session-bound CSRF tokens, unsafe JSON/AJAX coverage, key rotation and session lifecycle boundaries | [Session CSRF](session-csrf.md) |
| [#8](https://github.com/webdevhayes/fuel-core-remastered/issues/8), [#20](https://github.com/webdevhayes/fuel-core-remastered/issues/20) | Atomic Redis generation invalidation, per-write dependency identities, consistent legacy TTL rules, checked file publication and Redis protocol recovery | [Cache consistency](cache-consistency.md) |
| [#14](https://github.com/webdevhayes/fuel-core-remastered/issues/14) | Execution-time replica routing, primary reads inside transactions, optional sticky reads after writes and result-cache bypass | [Database consistency](database-consistency.md) |
| [#15](https://github.com/webdevhayes/fuel-core-remastered/issues/15) | Engine-aware PDO connections, bounded PostgreSQL/SQLite schema support, explicit PostgreSQL returning IDs and correct uncached PDO iteration | [Database portability](database-consistency.md) |
| [#16](https://github.com/webdevhayes/fuel-core-remastered/issues/16) | Request-scoped module errors, state restoration after Throwable, route ownership and optional RFC 9457 JSON responses | [Error responses](error-responses.md) |
| [#17](https://github.com/webdevhayes/fuel-core-remastered/issues/17) | Component migration namespaces, legacy fallback, collision preflight, correct numeric history and failure cleanup | [Migration namespaces](migration-namespaces.md) |
| [#18](https://github.com/webdevhayes/fuel-core-remastered/issues/18) | Additive PSR-16 cache and PSR-3 logging adapters | [PSR adapters](psr-adapters.md) |
| [#19](https://github.com/webdevhayes/fuel-core-remastered/issues/19) | Validated nested image presets with literal-key precedence and configuration restoration | [Image presets](image-presets.md) |
| [#22](https://github.com/webdevhayes/fuel-core-remastered/issues/22) | Related configuration lookup caches invalidate when a root, parent or child changes | [Configuration consistency](configuration-cache.md) |
| [#23](https://github.com/webdevhayes/fuel-core-remastered/issues/23) | Installer preserves deployment permissions, supports read-only configuration and creates missing directories with a restrictive mode | [Installer permissions](installer-permissions.md) |

Independent review reproduced and corrected boundary cases before integration,
including failed file deletion, integer TTL precision, malformed Redis frames,
SQLite generated-key metadata, migration rollback ordering, dotted component
history, route re-registration and default logger initialization.

## Executed core matrix

The combined core suite passed on Linux on 5 December 2026 with PHPUnit 13.5.1:

| PHP | Tests | Assertions | Errors / failures / diagnostics / skips |
| --- | ---: | ---: | --- |
| 8.4.28 | 486 | 1,854 | 0 |
| 8.5.13 | 486 | 1,854 | 0 |
| 8.6.0 | 486 | 1,854 | 0 |

All runs used real MariaDB 11.8.9, PostgreSQL 17.12, Redis 8.0.2 and Memcached
1.6.38 services, plus SQLite, file storage, the local verified-TLS Agent fixture,
real PHP HTTP subprocesses and Node execution of the generated JavaScript.
Service-dependent tests were configured and executed; absent-service skips were
not counted as successful backend verification.

The optional Memcached PHP extension was 3.3.0 on PHP 8.4, 3.4.0 on PHP 8.5, and
**3.4.1dev on PHP 8.6**. Released 3.4.0 failed to compile against PHP 8.6; the
8.6 check used the maintainers' upstream fix at
[`3c73b4f0abe5bbfbbbe686f44a8ae52fcd3e67ee`](https://github.com/php-memcached-dev/php-memcached/commit/3c73b4f0abe5bbfbbbe686f44a8ae52fcd3e67ee).
This distinction remains a release/deployment acceptance item for Memcached.
Redis uses Fuel's bundled client and does not require a PHP Redis extension.

Fresh Composer 2.11.3 consumer checks passed update, locked install, strict
manifest validation, advisory audit, platform checks, production bootstrap,
application overrides, package layout, Oil and real HTTP 200/404 on all three
runtimes. The contributor dependency audit also reported no known advisories.
A dependency advisory audit does not cover all framework/application source.

The [companion matrix](companion-acceptance.md) records 175 separate ORM, Auth,
Email, Parser and Oil feature checks per runtime and their limits. The complete
ORM remaster suite passed 106 tests / 520 assertions on each runtime. Separate
isolated Monolog/psr-log combinations passed 135 adapter compatibility checks in
total; see the [PSR adapter notes](psr-adapters.md#verification).

## Upgrade decisions

1. Replace the old `fuel/*` Composer requirements with the remastered package
   identities together, retaining `fuel/core`, the named `fuel/packages/*`
   directories and `fuel/vendor`. Resolve and retain an application lockfile.
2. Update the front controller's exception-routing closure as shown in the
   [error-response guide](error-responses.md#update-an-existing-front-controller).
   This is necessary to carry the original module scope after request reset.
   Problem JSON remains opt-in; existing HTML remains the default.
3. Drain old workers before a cache-format rollout. Redis starts a new key space;
   legacy dependency-bearing file/Memcached entries must be recomputed. Use a
   fresh namespace on rollback. Plan TTL/eviction for retired generation data.
4. Keep legacy CSRF mode during a controlled application migration, then enable
   session mode with a separate keyring, correct form/header token delivery and
   login/logout session boundaries. Custom Security overrides should delegate
   core initialization and use `check_request()` for their route policy.
5. Review raw SQL and engine-specific migrations before switching databases.
   Supported schema operations are documented; unsupported operations fail
   explicitly. PostgreSQL generated IDs require an explicit `returning()` clause.
6. Use `read_after_write => 'sticky'` where the application requires it, and reset
   consistency state only at an intentional worker/unit-of-work boundary. No
   automatic retry of ambiguous writes or failed Redis pipelines is introduced.
7. Arrange runtime-directory access through deployment ownership/groups or ACLs.
   The installer no longer applies mode `0777`; existing modes remain unchanged,
   including previously world-writable directories. Existing configuration can
   be read-only. New directories use `0750` subject to umask, and inaccessible
   runtime paths fail explicitly instead of being silently broadened.

## Live browscap follow-up

The previous live-provider timeout was resolved for the configured Lite HTTPS
endpoint. A complete response of **1,400,721 bytes** was downloaded with peer and
hostname verification, validated and compiled into **10,807 records**. Its
SHA-256 was `4529cad9eac3971bcb377632e35b0e5b3bf2afb44b24b9dd6bee3db973ce303a`.
See [Agent refresh notes](agent-browscap.md). This validates that provider
response; the larger optional browscap datasets and future provider revisions
need their own checks. Web requests still do not automatically download it.

## Remaining release gates

The development PHP constraint is `~8.4.0 || ~8.5.0 || ~8.6.0`. Stable release
acceptance remains tracked under [#13](https://github.com/webdevhayes/fuel-core-remastered/issues/13).
It includes actual application/staging flows, application-specific authentication
and permissions, deployment TLS and mail-provider behavior, optional parser and
legacy cache drivers, Windows/network filesystem behavior, and representative
performance measurements. Correctness and concurrency regressions do not imply
a measured production speedup or Laravel feature parity.
