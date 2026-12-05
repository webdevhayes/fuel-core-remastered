# Security and performance foundation

This document records the first group of fixes from the [upstream review](upstream-triage-2026-12-05.md). The [tracking issue](https://github.com/webdevhayes/fuel-core-remastered/issues/1) links the completed work and the remaining modernization backlog.

The application migration policy is to preserve existing controllers, models and routes and introduce modern capabilities progressively. This is an experimental development foundation, not a stable framework release or a claim that every Fuel application now runs on current PHP.

## Runtime and package identity

The package retains the concurrently introduced `webdevhayes/fuel-core-remastered` Composer identity, `core` installation name and conflict with the original `fuel/core` package. At that foundation checkpoint the PHP constraint was `~8.4.0`. The subsequent [modern runtime work](remaster-modern-runtime.md) documents the expanded development matrix. Applications must replace the old requirement deliberately and retain their expected installer paths; this package does not declare a wildcard replacement for all upstream versions.

Contributor tests use PHPUnit 13.5 and require PHP 8.4.1 or later. PHP 8.5 and 8.6 were future verification targets at this checkpoint and have since passed the documented core, companion and synthetic-consumer checks. Existing application and deployment acceptance remain separate gates. The committed dependency lock reproduces this repository's development environment and does not control a consuming application's lock file.

The dependency additions include Laminas Escaper. The existing production autoloader map was moved into `bootstrap_autoload.php` so the runtime and standalone regression harness use the same map. The test bootstrap does not replace PHPUnit's handlers with the production exception/shutdown handlers. The existing application-layout tests remain available; updated lifecycle signatures alone do not make the whole legacy suite verified.

See [testing instructions](remaster-testing.md) for commands, service configuration and the actual verification scope.

### Executed verification on 5 December 2026

The foundation checkpoint combined regression run passed **210 tests and 618 assertions**, with zero failures, errors or skipped tests, on PHP 8.4.28 / PHPUnit 13.5.1. It used real MariaDB 11.8.9 and Memcached 1.6.38 services, plus the local HTTPS fixture and Node.js execution of generated CSRF helpers. The focused regressions also reproduced the original database, cache, nullable-input and Unicode defects against isolated copies of the reviewed upstream source.

The portable consumer verifier passed a fresh Composer installation of core and the five companion packages, production `Fuel::init()`, application class overrides, ten CLI assertions, real Oil task execution, invalid-core-path rejection and real HTTP 200/404 responses. Composer strict validation, locked advisory audit and platform checks passed for the contributor environment and the synthetic consumer. Independent review found additional cursor-cleanup, cache-expiry race and Agent refresh-state/validation defects during implementation; all were fixed and covered before this result was recorded.

The [testing guide](remaster-testing.md#foundation-consumer-checkpoint) records exact companion revisions and reproduction commands. No hosted CI workflow or stable release was created by these checks.

## Context-specific output encoding — issue #2

The new `Fuel\Core\Escaper` class, also available through the `Escaper` global alias, provides explicit output encoders. Existing `e()` and `Security::htmlentities()` behavior is preserved.

| Method | Intended use |
| --- | --- |
| `Escaper::html($raw)` | Text inside an ordinary HTML element. |
| `Escaper::html_attr($raw)` | A quoted, non-executable HTML attribute value. |
| `Escaper::js($raw)` | The contents of a quoted JavaScript string. |
| `Escaper::css($raw)` | A CSS value after validating the permitted values for that property. |
| `Escaper::url($raw)` | One URL path or query component. |
| `Escaper::json($value)` | A complete JSON data value embedded in a script element. |

The string encoders use Fuel's configured encoding unless a supported encoding is supplied explicitly. `json()` expects valid UTF-8 data and throws `JsonException` for invalid/unsupported values instead of returning partial output. It escapes HTML-significant characters and retains JSON escaping for line separators.

Encode raw values once, at the output boundary. Fuel's automatic view filtering can already have HTML-encoded a value. When converting a particular template variable to explicit context encoding, opt that variable out of automatic filtering and encode every output location correctly:

```php
// Controller: this variable is deliberately encoded by its template.
$view->set('display_name', $raw_display_name, false);
```

```php
<span><?= Escaper::html($display_name) ?></span>
<input value="<?= Escaper::html_attr($display_name) ?>">
<script>const displayName = <?= Escaper::json($display_name) ?>;</script>
```

Keep attributes quoted. HTML attribute encoding does not validate a URL scheme or make an event-handler attribute safe. Validate allowed URL schemes and destinations separately, then encode the complete URL for its HTML attribute context. URL component encoding does not turn an arbitrary `javascript:` URL into an approved destination. JavaScript string encoding is not an arbitrary-code sanitizer, and `json()` output must not be placed directly in an HTML attribute or surrounded with another pair of string quotes. CSS still requires property/value allowlists. Prefer external JavaScript and structured data when practical.

The wrapper uses [Laminas Escaper](https://docs.laminas.dev/laminas-escaper/intro/); the context boundaries follow the [OWASP output-encoding guidance](https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html).

## CSRF validation and helpers — issue #3

Automatic CSRF protection remains an application opt-in. When enabled, the default method list now includes `POST`, `PUT`, `PATCH` and `DELETE`. An application overriding `security.csrf_autoload_methods` must add `patch` to its own configuration if appropriate.

Token checks require non-empty strings and use `hash_equals()`. An explicit empty string, boolean or array is invalid. Only `null` means “read the token from request input”; callers that previously passed `false` or `''` to request that fallback should call `check_token()` without an argument instead. Invalid input does not rotate a valid token. A successful check rotates at most once in the request when rotation is enabled. With rotation disabled, fetching the token preserves the valid existing token. Token generation uses the supported PHP CSPRNG and preserves the existing 128-character hexadecimal wire format.

The generated JavaScript helpers now match the entire configured cookie name, keep temporary variables local, decode valid cookie values correctly and handle missing forms or malformed encodings. The configured name is encoded safely for the script context. The setter works independently of the fetch helper. These functions only read/update an existing token; render a form token or call `Security::fetch_token()` when preparing the response to establish one.

JSON, AJAX and an `/api` path do not exempt a cookie-authenticated request from CSRF protection. Authentication cookies can remain HttpOnly. The legacy JavaScript helper requires its separate CSRF cookie to be readable; applications using a different token-delivery method should preserve that method. This patch does not implement a new header-token protocol.

The legacy double-submit token is still not session-bound. Session-bound/signed tokens, explicit route policy and their login/logout, concurrent-tab and rotation migration behavior are tracked in [issue #4](https://github.com/webdevhayes/fuel-core-remastered/issues/4). The helper fixes are not a claim that this broader security design is complete. See the [OWASP CSRF guidance](https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html).

## Database correctness — issues #5, #6 and #11

### Unsupported PDO quoting fails closed

If `PDO::quote()` returns `false`, the driver throws a `Database_Exception` without including the application value. The old generic apostrophe-replacement fallback is removed. This protects unsupported driver behavior; it does not imply that ordinary supported PDO MySQL quoting was previously failing. Fuel's existing query-parameter substitution remains quoting/interpolation, not native prepared execution.

### Uncached MySQLi results stream correctly

The `enable_cache = false` path now advances using actual fetched rows instead of assuming the native row count is known before an unbuffered result is consumed. Normal iteration fetches incrementally. The existing cached result path remains separate.

| Operation | Unbuffered result behavior |
| --- | --- |
| Iteration | Fetches the next row; repeated access to the current row does not advance. |
| `count()` before EOF | Explicitly buffers the current and remaining rows; returns the total including previously consumed rows and preserves the current position. |
| `as_array()` / `cached()` | Consume the current and remaining rows. They cannot recover rows already passed by an unbuffered cursor. |
| `rewind()` | Works before iteration, at the first row, or when all earlier rows were explicitly buffered; otherwise throws instead of pretending to recover data. |
| `close()` | Releases the native cursor and retained rows. Use it after stopping a stream early. |

Counting/materialization uses memory proportional to the retained result. Code that needs bounded-memory iteration should avoid `count()`, `as_array()` and `cached()` until it intentionally chooses to materialize. Consume or close a live unbuffered result before issuing another query on its connection. EOF, destruction, hydration failure and output-filter failure release the native cursor; exceptions remain visible to the caller.

The redundant per-query `mysqli::ping()` was removed. It is deprecated on the verified PHP version and adds a separate server round trip. A lost connection is reported through query execution; the framework does not silently reconnect and replay a transaction. No throughput percentage or memory benchmark is claimed from the regression tests.

### JOIN expression parentheses are preserved

JOIN compilation no longer trims arbitrary parentheses from a `DB::expr()` target. Index hints and nested subquery structure are retained and tested against a real MySQL-compatible server. Ordinary identifier quoting remains unchanged. A raw expression is trusted developer SQL and must not contain unbound user input.

## Memcached invalidation — issue #7

The Memcached backend uses a new `fuel:v2:` key format. Namespace, section metadata and values have unambiguous hashed identities. A value key incorporates the namespace generation and all ancestor-section generations. Clearing a namespace or subtree rotates one token; no server flush, key enumeration or read-modify-write directory index is required. Missing metadata receives a fresh random token so eviction cannot revive an older generation.

```php
Cache::delete_all(null, 'memcached');       // this configured namespace
Cache::delete_all('users', 'memcached');    // users.one, users.staff.two, ...
Cache::delete_all('0', 'memcached');        // section zero
```

The exact item `users` is outside the `users.*` subtree. An empty section is invalid; only `null` means the whole namespace. Existing identifier validation remains in force: sections use dot hierarchy, not slash hierarchy.

Writers take one generation snapshot in the storage write, after caller computation and serialization. A write that crosses a clear may be discarded and is not retried into the new generation. Readers check their generation snapshot before accepting data. Automatic expiry/dependency cleanup uses CAS against the exact value read, so an old reader cannot delete a replacement written in the same or a newer generation. Explicit public deletion retains its current-key semantics. This requires the PHP Memcached extension 3.0 or later (`GET_EXTENDED`/CAS support).

These operations do not make application-level `get/compute/set` atomic. Code computing stale source data before a clear and writing it afterwards still needs application/version coordination. Dependencies still compare second-resolution timestamps; same-second dependency replacement and the legacy zero/negative-TTL discrepancy are tracked in [issue #20](https://github.com/webdevhayes/fuel-core-remastered/issues/20). Use `null` for the currently reliable non-expiring TTL.

### Coordinated cache rollout and rollback

Upgrading starts a cold Memcached cache. Old keys are never used as a fallback. Drain old workers during the cutover: legacy and v2 workers do not share invalidation state. If rolling back, use a fresh `cache_id` or an independently verified namespace-only legacy purge, so old workers cannot revive pre-upgrade values. Do not flush a shared Memcached server.

Invalidation is logical. Unreachable values remain until their TTL or Memcached eviction; non-expiring entries may occupy memory until eviction. Account for that transient capacity requirement during deployment. This is not immediate memory reclamation.

The redesign applies to Memcached only. Redis atomic invalidation and namespace behavior remain [issue #8](https://github.com/webdevhayes/fuel-core-remastered/issues/8).

## Cache handlers and PHP boundaries — issues #10 and #12

The affected handler-selection path now honours an explicit handler while preserving a handler that has already been selected or loaded with persisted data. Loaded payloads reset the instantiated handler so it cannot decode a new format with a stale handler object.

The PHP changes adapt the useful parts of upstream PRs 2231 and 2193. They normalize documented nullable inputs and reject invalid types explicitly. Unicode truncation converts regex byte offsets to character offsets, including multibyte text before entities/tags and inside tag attributes. See the [API compatibility table](remaster-testing.md#input-compatibility-decisions-covered-here) for the exact boundary decisions. `Security::strip_tags(null)` continues to produce an empty string without a PHP deprecation.

## Browser capability data — issue #9

Agent capability detection is lazy and uses a prepared cache snapshot by default. Ordinary requests no longer download or parse raw browscap data. Before relying on detailed browser properties, warm the snapshot from the application's CLI/deployment environment with `Agent::refresh_browscap()`. A missing database produces the existing unknown/zero/false fallback values. Language and charset accessors continue to read request headers without loading capabilities.

Remote refresh now requires verified HTTPS, rejects redirects, and enforces connection, total-transfer and body-size limits. Validation completes before submitting the replacement snapshot to the cache. Failed downloads or invalid candidate data preserve the previous compiled snapshot. Local-file refresh remains available. The old `wrapper` spelling is an alias for the hardened cURL transport, so remote refresh requires the cURL extension. Applications needing a temporary migration bridge can explicitly enable bounded request refresh with `allow_request_downloads`; it is disabled by default.

See [the Agent operating and upgrade guide](agent-browscap.md) for a complete Oil task example, configuration, refresh scheduling, cache/backend limitations and compatibility mode. The real loopback HTTPS tests passed, but a separate bounded request to the current public provider timed out. The current full Lite dataset therefore remains unverified against the stricter parser. Validate the chosen source during deployment before depending on detailed capability values; user-agent strings must not control authorization.

## Remaining release work

The tracking issues keep session-bound CSRF policy, Redis invalidation, transaction/read-after-write primary pinning, PostgreSQL/SQLite portability, request-scoped module error handling, migration namespaces, PSR adapters and optional image presets visible. The original audit also records fixed, obsolete and lower-priority reports, including why obsolete proposals should not be reintroduced.

The independent test runs establish only their executed PHP/database/cache combinations and scenarios. They do not prove full ORM/Auth/Email/Parser behavior, private-application compatibility, a full database TLS matrix or a stable release. Development package indexing and stable publication remain governed by [REMASTER-STATUS.md](../REMASTER-STATUS.md) and [issue #13](https://github.com/webdevhayes/fuel-core-remastered/issues/13).
