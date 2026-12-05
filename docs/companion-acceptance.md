# Companion package acceptance

The remastered Auth, ORM, Email, Oil and Parser development packages accept
`~8.4.0 || ~8.5.0 || ~8.6.0` after the checks below passed on Linux with PHP
8.4.28, 8.5.13 and 8.6.0 on 5 December 2026. This is a defined development
acceptance scope; stable release acceptance and application-specific migration
remain separate work. The package names, legacy installation directories and
conflicts with the original `fuel/*` packages are preserved.

## Reproduce the feature checks

Install this core's Composer dependencies and check out the five remastered
companion repositories beside one another. Use a dedicated MySQL/MariaDB test
database and credentials in `FUEL_TEST_MYSQL_DSN`, `FUEL_TEST_MYSQL_USER` and
`FUEL_TEST_MYSQL_PASSWORD`, then run:

```sh
php tools/verify-companions.php \
  --forks=/path/to/companion-checkouts \
  --composer=/path/to/composer.phar
```

`--php=/path/to/php` selects the child runtime. Run once for each PHP version
you deploy. `--group=orm|simpleauth|ormauth|email|parser|oil` selects one group;
Email and Parser do not need a database. An unavailable required database
causes failure, rather than a successful run with skipped coverage.

The tool creates a disposable synthetic application, loads the real production
Fuel bootstrap and package bootstraps, and treats enabled warnings and
deprecations as failures. Each group runs in its own process. Test tables have
random names and are removed in cleanup; existing application tables and
repository files are not changed. Logs and generated fixture applications are
retained in the printed evidence directory. Fixture configuration contains the
test database credentials, so use a dedicated test account.

The test-only Composer manifest and lock under `tests/companions` install
Twig 3.31.1 in an isolated directory. They do not add Twig to the framework's
runtime dependencies. `--dependencies=/path/to/directory` can reuse an
installation containing that manifest's dependencies in `vendor/`. The core's
separate `tools/verify.php` checks Composer installation, package layout and
application bootstrap in a fresh consumer.

## Verified scope

Every feature group passed on all three PHP runtimes, with MariaDB 11.8.9
where a database was required: **175 checks per runtime**.

| Package / group | Checks | Behavior exercised |
| --- | ---: | --- |
| ORM | 14 | Real inserts, updates, deletes, generated IDs, eager has-many/belongs-to relations, SQL punctuation as data, transaction commit and rollback |
| Simpleauth | 30 | Account creation, duplicate/invalid account rejection, password verification/change, login/logout, session-id and CSRF boundaries, legacy logout behavior, cached and uncached PDO results |
| Ormauth | 32 | The same authentication flow plus real group and EAV metadata persistence |
| Email | 65 | Loopback SMTP, native `mail()`/sendmail pointed at local capture processes, MIME alternatives and attachments, base64/Unicode, Bcc privacy, injection rejection, SMTP refusal/interruption, complete large writes and failed native processes |
| Parser | 8 | Actual Twig rendering/includes/Fuel extension, HTML escaping without double encoding, strict variable errors, Markdown headings and inline markup |
| Oil | 26 | Actual generated task execution, model syntax, database-free migration generation, application/module namespaces and override, real MariaDB migration up/down with identical class basenames |

The ORM repository's complete remaster suite additionally passed **106 tests /
520 assertions per runtime**, including SQLite and real PDO MySQL/MySQLi
integration. Its pre-existing fixes and tests from the current default branch
were retained. These checks exposed and resolved a new-record null cache-key
deprecation and unnecessary model deletion `LIMIT` that conflicted with
portable SQLite/PostgreSQL builders.

## Authentication and session boundaries

Both Auth login drivers already force session rotation on login. They now also
force it on logout when `security.csrf_mode = 'session'`. This removes the old
authenticated session's token from the new session's accepted token set.
Legacy CSRF mode keeps its existing logout session-id behavior. Account fields,
controllers and authentication APIs are retained.

The existing salted PBKDF2 password format is unchanged by this work. Passing
password tests does not constitute an upgrade to a new password storage policy.
Remember-me, external OAuth/Opauth, every ACL combination, and application
authorization decisions are outside this fixture's acceptance scope.

See [session CSRF](session-csrf.md) for deployment keys, route policies,
concurrent request limits, cookie-only session revocation limits and custom
logout handling. These companion tests use the real file session driver;
core's separate HTTP tests cover real file and encrypted-cookie session flows.

## Email behavior changes

Raw header names/values, addresses, display names, attachment metadata and
configuration-derived headers cannot contain injected control characters.
`send(false)` disables optional address syntax validation only; it cannot
disable these boundaries. Custom headers must be single-line values. Generated
MIME header folding remains supported. Sender, Reply-To, return-path and
force-to addresses now participate in enabled address validation.

Native mail/sendmail envelope senders must be valid simple mailboxes matching
`[A-Za-z0-9_.+-]+@[A-Za-z0-9.-]+`; use SMTP for other supported mailbox forms.
This restriction and shell argument quoting prevent attacker-controlled sender
values from becoming extra native mailer arguments. PHP documents the relevant
[`mail()` additional-parameter behavior](https://www.php.net/manual/en/function.mail.php).

SMTP normalizes its wire format to CRLF and applies dot transparency once.
Display-name and attachment filename quotes are escaped. Single-part encoded
bodies include their transfer encoding. Native nonzero exits, failed/partial
writes and interrupted SMTP delivery produce exceptions. Failure of best-effort QUIT after a positive DATA reply does
not undo acceptance or trigger a duplicate retry. Failed SMTP streams
are closed without sending further data or hiding the original failure.

SMTP command controls are rejected before writing, including EHLO/HELO input.
Authentication failure diagnostics omit credentials and untrusted server text,
including argument traces. A local AUTH LOGIN rejection fixture verifies that
boundary; it uses synthetic credentials only.

No real email was sent. Live SMTP authentication, TLS negotiation/provider policy,
Mailgun, Mandrill and deployment deliverability are not established by these
local capture checks. Production transport configuration still needs validation
against its chosen mail service.

## Parser and migration configuration

The tested modern Twig policy sets `parser.View_Twig.auto_encode` to `false`
and `parser.View_Twig.environment.autoescape` to `'html'`, leaving context
escaping to Twig. Existing Parser defaults are preserved. Twig remains an
optional dependency; require `twig/twig` in the consuming application when
using `.twig` views. Other optional renderers are not covered by this matrix.

Oil generators consult `Migrate_Namespace::for_component()` on new cores,
without starting the migration database. Existing cores retain the legacy
generator namespace. New core migration discovery supports existing
`Fuel\Migrations` files alongside the component namespaces. Identical class
basenames in distinct component namespaces are exercised in one process.
The core migration namespace documentation describes override and collision
preflight behavior.
