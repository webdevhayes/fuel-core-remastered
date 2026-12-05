# Experimental PHP 8.4 package preparation

Baseline: e866bd2fd36838bc879ae70f687ab6d25dd2955f. Upstream MIT licensing and authorship are retained.

This branch prepares the webdevhayes Composer identity for PHP 8.4 only.
It is experimental; loading a companion package does not establish its full feature coverage.
No stable compatibility claim or wildcard replacement is made. Legacy package installation names are retained; consumers must remove the old fuel/* requirement before requiring its renamed counterpart.

The core repository's tools/verify.ps1 installs all six sibling forks into an isolated consumer and verifies bootstrap, application overrides, companion loading, dispatch, missing routes, real Oil execution and HTTP 200/404. Clone the six sibling forks on codex/php84-packagist before running it, and pass -Composer with a Composer PHAR path if necessary.

Development packages may be indexed on Packagist for evaluation; stable tags must wait for release acceptance. Historical tags still contain upstream package identities and must not be represented as remastered releases. PHP 8.5/8.6, Linux filesystem behavior, full ORM/Auth/Email/Parser feature coverage and database TLS validation are not established by these smoke checks.

The Windows verification entry point requires PowerShell 7 (pwsh), PHP CLI 8.4, Composer 2, and network access to Composer's package sources.

## Security and performance foundation

The reviewed upstream backlog now has [fork tracking issues](https://github.com/webdevhayes/fuel-core-remastered/issues/1). See [foundation changes and migration notes](docs/remaster-foundation.md), [regression test instructions](docs/remaster-testing.md) and the [original pinned review](docs/upstream-triage-2026-12-05.md). These additions preserve the package identity, legacy installation path and PHP 8.4-only Composer constraint introduced above. They do not create a stable release or verify PHP 8.5/8.6.
