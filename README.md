# FuelPHP Core Remastered

An experimental modernization of the FuelPHP 1.x core, preserving existing application controllers, models and routes while adding modern PHP support and targeted security and performance improvements.

The Composer package is **`webdevhayes/fuel-core-remastered`**. Its current runtime constraint is **PHP 8.4** (`~8.4.0`). The package retains Fuel's `core` installation directory and conflicts with the original `fuel/core` package; it does not claim to replace every upstream release. The companion forks and the application's Composer requirements must be upgraded together.

## Project status

This repository contains development work. There is no stable compatibility claim for every existing Fuel application. PHP 8.5 and 8.6 support, a complete companion-package matrix and application migration remain release gates. Historical upstream tags must not be presented as remastered releases.

- [Package and publication status](REMASTER-STATUS.md)
- [Security/performance changes and upgrade notes](docs/remaster-foundation.md)
- [How to run the regression suite](docs/remaster-testing.md)
- [Reviewed upstream issues and pull requests](docs/upstream-triage-2026-12-05.md)
- [Implementation and remaining-work tracker](https://github.com/webdevhayes/fuel-core-remastered/issues/1)

## Development checks

Use Composer 2, a maintained PHP 8.4 patch release (at least 8.4.1 for PHPUnit), the documented PHP extensions, and Node.js for the generated JavaScript regressions.

```sh
composer install
composer validate --strict
composer test:remaster
composer audit
```

The regression suite loads real Fuel classes. Database and Memcached checks require explicitly configured disposable services; a skipped integration is not evidence that the corresponding backend passes. See the testing guide for environment variables and consumer-installation checks. No hosted CI service is required.

## Attribution

This project is derived from [FuelPHP Core](https://github.com/fuel/core). Upstream MIT licensing and authorship are retained in the source files and Composer metadata.
