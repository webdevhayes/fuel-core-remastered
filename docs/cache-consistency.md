# Cache identities, invalidation and failure behavior

This change resolves the Redis index race in [#8](https://github.com/webdevhayes/fuel-core-remastered/issues/8) and timestamp/TTL inconsistencies in [#20](https://github.com/webdevhayes/fuel-core-remastered/issues/20). Existing `Cache::set`, `get`, `delete`, `delete_all` and dependency arguments remain available. `get_created()` remains an integer Unix timestamp.

## Redis generation keys

The Redis backend now uses `fuel:v2:` keys. Namespace IDs, item identities and section identities are independently hashed. Every item key incorporates a random namespace token and random tokens for every ancestor section. A clear replaces a token atomically instead of loading, modifying and saving a directory index.

- `delete_all(null)` clears only the configured `cache_id` namespace in the selected Redis database. It never runs `FLUSHDB` or `FLUSHALL`.
- `delete_all('users')` invalidates `users.one` and `users.admin.two`; it preserves the root item `users` and the distinct section `users2`.
- Only `null` means the whole namespace. `'0'` and `0` select the ordinary `0` section. An empty string, slash-separated name or invalid type is rejected.
- Missing generation metadata receives a fresh random token. An evicted token cannot recreate an old generation and expose surviving old payloads.
- Initialization and generation checks use Redis Lua scripts. Reads check generations together with reading the payload. Writes check the captured generation before publishing the payload and its expiry in one script. A write overlapping a clear may be discarded; it is never automatically retried into the new generation.
- Expiration cleanup compares the exact payload read before deleting it. A concurrent replacement in the same generation or a later generation survives.
- Each cache instance selects the Redis connection named by its own `redis.database` configuration. Constructing another instance no longer silently binds it to the first database used in the process.

The scripts declare all accessed keys and use a namespace hash tag. The bundled `Redis_Db` client is a single-endpoint RESP client; this change does not add cluster discovery, redirects, Sentinel or failover orchestration. The commands require Redis 6.2 or later (`SET EXAT`). Redis scripting must be enabled for the connection's ACL. The regression suite exercises Redis 8.0.2; older unmaintained server versions are not a release target.

### Rollout and rollback

Redis v2 starts a cold cache. It does not read or modify legacy index/data keys. Values invalidated through generations remain physically present until their TTL or Redis eviction; non-expiring values require capacity planning or deliberate administrative cleanup of retired application namespaces. No application clear operation scans the key space.

Drain old application workers before switching to the new backend. Old and new workers do not share invalidation state. For rollback, select a fresh `cache_id` so a legacy deployment cannot resume reading stale pre-upgrade keys. Apply this to already introduced Memcached v2 as well. Warm the new cache through normal application requests or an application-owned warming task.

```php
// app/config/cache.php
return array(
    'driver' => 'redis',
    'redis' => array(
        'database' => 'default', // the named entry in db.redis
        'cache_id' => 'my-application-remaster-2026',
    ),
);
```

## Dependency identity snapshots

Each successful cache write stores a fresh random identity in addition to its creation timestamp. A dependent cache records the exact identities of the named dependencies. Reads compare those identities and check each dependency's own TTL, so replacing, deleting/recreating, or clearing/recreating a dependency within the same second invalidates its dependent value. Rewriting the same contents still creates a new identity.

A dependency that was missing, expired or unversioned when captured cannot become valid merely because somebody creates it later. Backend read errors remain errors. Dependency checks concern the explicitly named direct dependencies in the same configured backend; they do not recursively traverse an unbounded graph or promise an atomic application-level read/compute/write transaction. List the source keys whose changes must invalidate a derived entry. The file backend also retains its legacy fallback to an existing relative filename accepted by the identifier API, fingerprinting its contents and file metadata instead of relying only on second-resolution modification time. Arbitrary path names remain subject to the existing identifier restrictions.

```php
Cache::set('catalog.item', $item, 600);
Cache::set('catalog.summary', $summary, 600, array('catalog.item'));
// Even an immediate write in the same second invalidates the summary:
Cache::set('catalog.item', $changedItem, 600);
```

File and Memcached payloads retain the existing property envelope with additional `version` and `dependency_versions` fields. Legacy payloads without dependencies remain readable. Legacy dependency-bearing payloads expire once and must be recomputed; new dependents of unversioned sources also expire until those sources are rewritten. Old workers ignore the new metadata, so drain them before relying on the stronger dependency contract. Redis v2 has no legacy-key fallback.

The shared metadata format is also written by the inherited APC/XCache drivers. Those extensions and their old index-based invalidation implementations are not verified or advertised as supported modern backends. The maintained real-backend regression coverage is file, Memcached and Redis.

## Expiration rules

Fuel's legacy cache API documents `null`, zero and negative durations as non-expiring. All built-in drivers now receive that consistent meaning from the shared storage layer. `false` still means “use this instance's configured duration.” Numeric strings remain accepted; a positive fractional duration rounds up to a whole second. Non-numeric, infinite and overflowing values are rejected. Exact integer durations (including decimal integer strings) retain integer precision; fractional/scientific values beyond exact floating-point integer precision are rejected instead of publishing rounded metadata. An entry at its expiration timestamp is expired, rather than remaining usable for an extra second.

| Backend | Positive duration | Non-expiring value | Range handling |
| --- | --- | --- | --- |
| File | Absolute Unix timestamp in metadata | `null` | Reject timestamps outside PHP's integer range |
| Memcached | Relative TTL through 30 days, then absolute Unix timestamp | Server TTL `0` | Reject absolute timestamps above `4294967295`; an already elapsed positive TTL never becomes server TTL `0` |
| Redis | `SET EXAT` with the value in one command | No server expiry | Reject timestamps outside Redis's signed millisecond range before any value is written |

These are the Fuel API rules. The opt-in PSR-16 adapter defines nonpositive TTL as immediate expiration, as required by PSR-16, and translates that behavior separately.

## File publication and failure visibility

File caches write a complete temporary file in the same directory and publish it by rename. Failed writes, flushes, permission changes or publication raise a storage exception and do not publish a partial replacement. Every cache instance retains its own configured directory, including when another instance is created with a different directory.

A missing file is a cache miss. An existing unreadable file or failed read is a storage error. An unlink failure that leaves the file present also raises a storage exception; a file already absent, including one concurrently deleted, is a successful deletion. Automatic expired-file cleanup locks and compares the exact payload before truncating it; it leaves an empty tombstone instead of unlinking a later writer's replacement. Empty tombstones remain misses and can be reclaimed by an ordinary cache clear. Atomic-rename behavior is verified on the Linux filesystem used by the regression suite; Windows and network filesystems require their own deployment acceptance tests.

The shared driver raises `FuelException` when a backend explicitly reports a failed write. It also restores the configured duration if serialization, identity capture or backend storage throws. This makes storage outages visible to both legacy callers and the opt-in cache adapter.

## Redis command errors

`Redis_Db` now detaches its outgoing command batch before performing I/O. A server error such as `WRONGTYPE` is reported after all replies in that batch have been consumed. Successful commands before and after the failing command may already have executed; a pipeline is not a transaction, and callers must not retry the whole batch blindly. A later valid command uses the same aligned connection without replaying old writes.

A transport or protocol failure closes the uncertain connection. The caller must explicitly establish a new connection and decide whether any operation is safe to retry. The client does not reconnect and replay mutations automatically. Empty bulk replies remain empty strings; a Redis nil reply remains `null`.

## Reproducing the regressions

Use the existing PHP 8.4 development installation and `phpunit.remaster.xml`. Provide dedicated disposable services with `FUEL_TEST_MEMCACHED_HOST` / `FUEL_TEST_MEMCACHED_PORT` and `FUEL_TEST_REDIS_HOST` / `FUEL_TEST_REDIS_PORT`. Redis tests use logical databases 0 and 1 with unique cache namespaces. They deliberately test a server type error and an administratively closed test connection; use a test account with those capabilities, never production services.

```sh
php vendor/bin/phpunit -c phpunit.remaster.xml \
  --filter 'CacheDependencyTest|CacheMemcachedTest|CacheRedisTest|CacheHandlerTest'
```

Coverage includes actual writes and reads, deterministic same-second timestamp collisions, recreation after section clears, metadata loss, scheduled overlapping first writes/clear/read/cleanup operations, namespace isolation, explicit backend failures, ordinary and long TTLs, legacy metadata, database selection and Redis error recovery. Permission failures are exercised as an unprivileged filesystem user.

## Protocol references

- [Redis scripting atomicity and execution](https://redis.io/docs/latest/develop/programmability/eval-intro/)
- [Redis SET options, including EXAT](https://redis.io/docs/latest/commands/set/)
- [Memcached expiration protocol](https://docs.memcached.org/protocols/basic/)
