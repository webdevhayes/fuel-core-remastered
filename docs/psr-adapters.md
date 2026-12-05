# Optional PSR cache and logging adapters

Existing `Cache` and `Log` calls keep their interfaces. The new `Psr_Cache` and
`Psr_Logger` objects let libraries accept the standard
[PSR-16 cache interface](https://www.php-fig.org/psr/psr-16/) and
[PSR-3 logger interface](https://www.php-fig.org/psr/psr-3/) without requiring a
controller, model or route rewrite.

## Cache pools

```php
$cache = new Psr_Cache('catalog', array('driver' => 'redis'));
$cache->set('product.42', array('name' => 'Example'), 300);
$product = $cache->get('product.42', null);
```

The constructor accepts a pool name and the same backend configuration array as
`Cache::forge()`. Instances with the same pool name and backend share values.
Use different names for independent collections. Keys are hashed inside a
versioned pool prefix: dots in a PSR key are opaque, and `clear()` invalidates
only that pool. It does not flush the backend or clear ordinary Fuel cache keys.
The file, Redis and Memcached drivers are the supported modern backends. The
backend's deployment and concurrency limits still apply; see
[cache consistency](cache-consistency.md).

`get()` returns its supplied default only for Fuel's explicit not-found or expired
exceptions. Backend, I/O and serialization failures remain visible as exceptions
implementing `Psr\SimpleCache\CacheException`, with the original failure retained
as `getPrevious()`.
The adapter does not catch every exception and pretend an outage is a miss.
Decide at the application boundary whether an unavailable cache should fail the
request, use a fallback, or trigger an alert.

An explicit serialized envelope preserves all serializable PHP types, including
objects, `false`, zero, empty strings and stored `null`, even if legacy caches use
JSON for arrays. `has()` distinguishes stored `null` from a miss, although the
usual check-then-read race still exists. Do not store untrusted serialized data in
the cache backend or treat a successful cache write as durable persistence.

### TTL contract

| Input | `Psr_Cache` | Legacy `Cache` |
|---|---|---|
| Positive integer | Expires after that many seconds | Expires after that many seconds |
| `DateInterval` | Converted to a duration at the call | Not part of the legacy API |
| `null` | No application expiry; backend eviction remains possible | No application expiry |
| Zero or negative integer | Deletes the existing item, as PSR-16 requires | No application expiry, preserving Fuel's documented contract |

The adapter deliberately treats `null` as no expiry rather than inheriting
`cache.expiration`. Explicit durations must fit the supported integer timestamp
range; a backend can impose a narrower range and report it as an error.

Keys must be non-empty strings without the PSR-reserved characters
`{}()/\\@:` or control characters. Invalid keys, invalid iterable arguments and
invalid TTLs throw an exception implementing
`Psr\SimpleCache\InvalidArgumentException`. Single-key methods reject non-string
keys. For `setMultiple()`, PHP's integer conversion of numeric string array keys
is normalized back to a string.

Bulk methods accept arrays and generators. They validate all keys before making
changes, then execute individual operations. They are not atomic multi-key
transactions. A backend or serialization error can occur after earlier items
have been written; applications must handle partial completion where it matters.

## Structured logging and channels

```php
$logger = new Psr_Logger('billing');
$logger->warning('Payment attempt failed', array(
    'invoice_id' => $invoiceId,
    'attempt' => $attempt,
    'exception' => $exception,
));
```

The adapter passes context unchanged to Monolog and respects Fuel's configured
log threshold. It supports the eight PSR levels, string/Stringable messages and
the standard exception context key. Unknown levels throw
`Psr\Log\InvalidArgumentException`, including when the configured threshold
would otherwise filter the message.

A named channel uses Monolog's cloned logger and leaves the original logger name
unchanged. Existing handlers are shared, preserving application destinations and
formatting. Supply a configured `Psr\Log\LoggerInterface` as the second
constructor argument to use another backend; a named channel requires a Monolog
logger. An injected backend does not initialize Fuel's default file logger.
The adapter supports `psr/log` 1, 2 and 3 without adding types to legacy
Fuel parent methods.

The existing Fuel text formatter does not render structured context. Configure a
Monolog JSON formatter or suitable handler when structured records must appear
in the log output. Placeholder interpolation is optional under PSR-3 and is left
to the configured Monolog processor/formatter. Existing `Log::warning($message,
'legacy context')` and `Log::error($message, array(...))` behavior is unchanged.

## Verification

`tests/remaster/PsrAdaptersTest.php` exercises the real file backend, all
serializable value types, namespace isolation, explicit serializer precedence,
TTL differences, generators, invalid arguments, storage failure propagation and
unchanged legacy exceptions. Monolog's test handler verifies levels, structured
context, channels and threshold filtering. The core's real Redis/Memcached
regressions separately verify storage failure and invalidation behavior.

The standalone `tests/remaster/fixtures/psr-logger-compat.php` check also ran
against separate Composer installations of Monolog 1.18.0 / psr/log 1.1.4,
Monolog 1.27.1 / psr/log 1.1.4, Monolog 2.11.1 / psr/log 1.1.4,
Monolog 2.11.1 / psr/log 2.0.0, and Monolog 3.13.0 / psr/log 3.0.2.
Each combination passed nine interface, channel, context, threshold and
forwarding checks on PHP 8.4.28, 8.5.13 and 8.6.0 (135 checks in total), with no
diagnostics. This verifies the adapter against those concrete combinations;
Composer still enforces each dependency version's own PHP requirements.

To repeat a combination, install the desired Monolog and psr/log versions in a
separate directory, then pass its autoloader to the fixture:

```sh
php tests/remaster/fixtures/psr-logger-compat.php /path/to/isolated/vendor/autoload.php
```
