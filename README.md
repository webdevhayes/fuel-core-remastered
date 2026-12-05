# FuelPHP Core Remastered

An experimental modernization of the FuelPHP 1.x core, preserving existing application controllers, models and routes while adding modern PHP support and targeted security and performance improvements.

The Composer package is **`webdevhayes/fuel-core-remastered`**. Its development runtime constraint is **PHP 8.4, 8.5 and 8.6** (`~8.4.0 || ~8.5.0 || ~8.6.0`). The package retains Fuel's `core` installation directory and conflicts with the original `fuel/core` package; it does not claim to replace every upstream release. The companion forks and the application's Composer requirements must be upgraded together.

## Project status

This repository contains development work. There is no stable compatibility claim for every existing Fuel application. The documented core and companion checks pass on PHP 8.4.28, 8.5.13 and 8.6.0. Full application migration, deployment integrations and stable release acceptance remain release gates. PHP 8.6 Memcached checks used an explicitly identified extension development build; see the verification notes. Historical upstream tags must not be presented as remastered releases.

- [Package and publication status](REMASTER-STATUS.md)
- [Modern runtime changes and verified matrix](docs/remaster-modern-runtime.md)
- [Companion feature acceptance](docs/companion-acceptance.md)
- [Security/performance changes and upgrade notes](docs/remaster-foundation.md)
- [How to run the regression suite](docs/remaster-testing.md)
- [Reviewed upstream issues and pull requests](docs/upstream-triage-2026-12-05.md)
- [Implementation and remaining-work tracker](https://github.com/webdevhayes/fuel-core-remastered/issues/1)

## Development checks

Use Composer 2, a maintained patch release of PHP 8.4 (at least 8.4.1 for PHPUnit), 8.5 or 8.6, the documented PHP extensions, and Node.js for the generated JavaScript regressions.

```sh
composer install
composer validate --strict
composer test:remaster
composer audit
```

The regression suite loads real Fuel classes. Database, Redis and Memcached checks require explicitly configured disposable services; a skipped integration is not evidence that the corresponding backend passes. See the testing guide for environment variables and consumer-installation checks. No hosted CI service is required.

## Attribution

This project is derived from [FuelPHP Core](https://github.com/fuel/core). Upstream MIT licensing and authorship are retained in the source files and Composer metadata.
