# Experimental remastered runtime packages

The Composer identity remains `webdevhayes/fuel-core-remastered`, with installer
name `core` and an explicit conflict with `fuel/core`. Upstream MIT licensing and
authorship are retained. Historical upstream tags are not remastered releases.

The development constraint is now **`~8.4.0 || ~8.5.0 || ~8.6.0`** after the
documented core, companion and fresh Composer-consumer checks passed on PHP
8.4.28, 8.5.13 and 8.6.0. See the [runtime verification and migration notes](docs/remaster-modern-runtime.md)
and [companion acceptance scope](docs/companion-acceptance.md).

PHP 8.6's Memcached check used an upstream **3.4.1dev** extension build because
released Memcached 3.4.0 did not compile against PHP 8.6. This is an explicit
integration limitation, not evidence for a released PHP 8.6 Memcached extension.
The file and Redis backends do not require that extension.

The starter and runtime development packages are indexed on Packagist. Existing
applications must replace old `fuel/*` requirements with their corresponding
`webdevhayes/fuel-*-remastered` packages and retain their installation paths.
Keep each application's generated lockfile and audit its resolved dependencies.
The core library's contributor lockfile does not lock a consuming application.

Stable tags remain gated by [release acceptance #13](https://github.com/webdevhayes/fuel-core-remastered/issues/13):
application staging/upgrade acceptance, deployment-specific integrations,
broader optional feature coverage and representative performance measurements.
No production speedup percentage or universal application compatibility is
claimed by the targeted correctness tests.

## Verification tools

- `composer test:remaster` runs the standalone core regressions.
- `tools/verify.php` performs a fresh Composer consumer installation and checks
  production bootstrap, application overrides, package layout, Oil and HTTP.
- `tools/verify-companions.php` exercises real ORM/Auth database flows, local
  Email captures, Twig/Markdown and Oil generation/migrations.
- `tools/verify.ps1` remains the earlier Windows entry point; the new three-PHP
  matrix was run on Linux and does not establish equivalent Windows coverage.

Use Composer 2 and maintained PHP patch releases. The [testing guide](docs/remaster-testing.md)
lists extensions, dedicated service configuration and reproduction commands.
No hosted CI workflow or paid runner is required.

The [foundation checkpoint](docs/remaster-foundation.md) records the earlier
PHP 8.4-only implementation. The [tracking issue](https://github.com/webdevhayes/fuel-core-remastered/issues/1)
and [pinned upstream review](docs/upstream-triage-2026-12-05.md) retain the history
of the security and performance backlog.
