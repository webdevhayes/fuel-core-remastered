# PHP compatibility implementation plan

**Goal:** Continuously verify all seven remastered repositories on PHP 8.4, 8.5 and 8.6.

**Architecture:** Preserve the existing self-hosted coverage workflows. Add a separate GitHub-hosted compatibility matrix that selects and checks the actual PHP runtime, installs locked dependencies, lints source, and runs the existing regression suites with warnings and deprecations treated as failures. Core also runs the real companion and consumer acceptance fixtures with disposable services. Starter additionally verifies its installed application.

**Tech stack:** PHP, PHPUnit 13.5, Composer 2, GitHub Actions, MySQL/PostgreSQL/Redis/Memcached fixtures.

## Constraints and review focus

- Preserve runtime constraints and existing coverage thresholds.
- Pull request code runs on disposable hosted runners without secrets.
- Every matrix version is required; no ignored platform requirements or allowed failures.
- Check the selected interpreter and Composer platform requirements.
- Keep artifacts distinct across PHP versions; retain JUnit output on failure.
- Verify service-backed tests using explicit disposable service endpoints.

## Tasks

- [x] Add PHP compatibility workflows in all seven repositories, preserving coverage workflows.
- [x] Enable strict warnings and deprecations consistently in package PHPUnit configurations.
- [x] Add and execute starter installation/runtime acceptance checks.
- [x] Run all seven suites on PHP 8.5 and PHP 8.6, plus appropriate PHP 8.4 checks; investigate failures before fixes.
- [x] Validate workflow syntax and review diffs. Record exact results and limitations in testing documentation.

Authorization: User requested implementation, tests and workflows. Continue within that scope without additional approval gates. No push, deployment or shared-branch modification is part of this task.

Verification: PHP 8.5.13 and 8.6.0 each passed 4,858 tests / 14,641 assertions, zero skips, 175 companion checks, fresh consumer acceptance and real starter installation/HTTP checks. PHP 8.4.26 core baseline passed with 76 missing-service skips. All seven workflows passed Actionlint/ShellCheck. Independent read-only review found no critical or important issues. Hosted CI execution is pending publication; changes remain local.
