# Database consistency and portable schema operations

This change resolves the focused transaction/replica and PostgreSQL/SQLite defects tracked in [#14](https://github.com/webdevhayes/fuel-core-remastered/issues/14) and [#15](https://github.com/webdevhayes/fuel-core-remastered/issues/15). Existing MySQL application APIs and the default nonsticky replica policy are retained. Broader ORM portability, production replication topology, database TLS and the multi-package release remain separate acceptance work.

## Primary reads during transactions

`DB::select()` and `DB::select_array()` now retain the logical primary connection name and choose the actual connection when the query executes. A builder created before `DB::start_transaction()` therefore reads from the primary once that transaction begins. This also applies to `Database_Connection::instance($name, null, false)` and select builders executed with a logical primary connection name.

Nested transactions remain savepoints. A nested commit or rollback does not release the primary pin while an outer transaction remains active. A failed outer commit keeps the transaction flag and primary pin until an explicit successful rollback/commit or disconnect; it does not declare the transaction finished before the driver reports success.

```php
$query = DB::select('balance')->from('accounts')->where('id', $id);

DB::start_transaction();
try
{
    // Uses the primary even though the builder predates the transaction.
    $balance = $query->execute()->get('balance');
    // Perform the application's normal writes here.
    DB::commit_transaction();
}
catch (Throwable $error)
{
    DB::rollback_transaction();
    throw $error;
}
```

The flag follows Fuel's transaction methods. Raw `BEGIN`, `COMMIT`, `ROLLBACK`, engine-specific implicit commits and transaction operations performed directly on a native PDO/MySQLi handle are outside that bookkeeping contract. Use the framework transaction methods for automatic routing.

## Optional reads after writes

Set the following on the **primary** connection configuration to keep automatic reads on it after a successful mutation:

```php
'readonly' => array('reporting_replica'),
'read_after_write' => 'sticky',
```

The default is `false`: after a transaction ends, automatic reads may use the replica again. With `'sticky'`, successful insert/update/delete/DDL operations through the PDO or MySQLi driver set a pin for the current PHP request or explicit unit of work. Both query builders and direct driver queries participate. A successful write that is subsequently rolled back conservatively retains the pin. A failed query does not set a new pin. Supply the correct query type for direct `query()` calls; a statement deliberately labelled `DB::SELECT` is treated as a read.

Normal PHP web requests get fresh framework state. A long-running worker must reset each logical primary between jobs, after completing its transaction:

```php
DB::reset_read_consistency('default');
```

This clears the sticky flag and remembered replica selection. Resetting during an active transaction throws `LogicException`; it cannot silently unpin an active transaction. This is a request/job scope, not a timer or an estimate of replication lag.

Fuel's optional `->cached()` application query cache is bypassed while a connection is pinned, so cached replica results cannot override transaction/read-after-write consistency. Result buffering controlled by `->caching()` still works normally. Independent application caches are unchanged.

### Explicit connections and raw SQL

An explicit connection object supplied to `execute($connection)` or `set_connection($connection)` remains authoritative. The same applies when deliberately targeting a replica's own configuration name. This permits reporting and administrative code to select its connection directly; it is also an explicit override of automatic primary routing.

Raw `DB::query()` calls retain their historical primary default. A known read can opt into execution-time routing:

```php
$query = DB::query('SELECT id FROM accounts WHERE id = :id', DB::SELECT)
    ->param('id', $id)
    ->use_read_replica('default');
```

`use_read_replica()` requires the explicit `DB::SELECT` type. It must not be used for locking reads, writes that return rows, or SELECT expressions with write side effects. Replica pools must use the same engine, schema and table-prefix convention as their primary.

There is no automatic query replay or primary/replica failover. A connection/query failure propagates. A transaction is not moved to another connection, and an uncertain write is not retried. Operations teams may change the configured topology; application retry policy must account for transaction outcome and idempotency. Native MySQLi connection exceptions are wrapped in Fuel's `Database_Exception`, consistently with the existing driver contract.

## Selecting SQLite and PostgreSQL

`Database_Connection::instance()` now selects an engine-specific PDO subclass for `sqlite:` and `pgsql:` DSNs. The resulting objects still extend `Database_PDO_Connection`. The existing `type => 'sqlite'` spelling remains supported, and the PDO constructor preserves a subclass's schema processor.

Example configurations:

```php
'sqlite_app' => array(
    'type' => 'pdo',
    'connection' => array('dsn' => 'sqlite:/absolute/path/application.sqlite'),
    'identifier' => '"',
    'charset' => 'UTF-8',
    'command' => 'PRAGMA foreign_keys = ON',
),

'postgres_app' => array(
    'type' => 'pdo',
    'connection' => array(
        'dsn' => 'pgsql:host=db.example;port=5432;dbname=application',
        'username' => 'application',
        'password' => getenv('DATABASE_PASSWORD'),
    ),
    'identifier' => '"',
    'charset' => 'UTF8',
),
```

These are engine-selection examples; production credentials and TLS policy belong in the application's deployment configuration. When adapting an existing MySQL configuration, change its backtick `identifier` to a double quote for PostgreSQL. An omitted or empty delimiter defaults appropriately; an explicitly incompatible PostgreSQL delimiter is rejected.

SQLite foreign-key enforcement remains an explicit connection setting. The schema API can declare a foreign key, but an application must enable `PRAGMA foreign_keys = ON` to enforce it. This change does not silently modify that application policy.

## Insert identities

PostgreSQL inserts no longer call `PDO::lastInsertId()` unconditionally. That operation invokes sequence state that may not exist, raising an error and aborting an otherwise valid transaction for a table without a sequence. An insert without `RETURNING` now returns `[null, $affectedRows]` on PostgreSQL. It does not guess a primary key or query an unrelated sequence.

Request one generated or natural key explicitly:

```php
list($id, $affectedRows) = DB::insert('accounts')
    ->set(array('name' => 'Example'))
    ->returning('id')
    ->execute('postgres_app');
```

`returning('id')` is available for PostgreSQL and SQLite and retains Fuel's two-element insert result. For multiple inserted rows it returns the first returned key and the number of returned rows; an empty result gives `[null, 0]`. `reset()` clears the returning column. MySQL/MariaDB connections reject this builder option before executing the insert. Existing MySQL and SQLite insert-ID behavior is retained when `returning()` is not requested.

Raw `INSERT ... RETURNING key` with `DB::INSERT` follows the same shape. Use a separate, deliberate result-set API if an application needs every returned row rather than one key. The framework does not infer an ORM model's generated key column; PostgreSQL ORM integration needs its own package-level acceptance tests.

## Supported schema subset

The regression suite executes the following on real SQLite and PostgreSQL engines:

| Operation | SQLite | PostgreSQL |
| --- | --- | --- |
| Create/drop/rename tables | Supported | Supported |
| Basic typed fields, null/default, primary key | Supported | Supported |
| Generated integer key | Inline `INTEGER PRIMARY KEY AUTOINCREMENT` | `GENERATED BY DEFAULT AS IDENTITY` |
| Ordinary/unique index creation and removal | Supported | Supported |
| Add/drop column; name-only `MODIFY` rename | Supported | Supported |
| Table/column discovery and existence checks | Supported, including SQL LIKE filters | Supported on visible relations, including SQL LIKE filters |
| Foreign key on table creation | Supported, subject to connection enforcement | Supported |
| Add/drop foreign key after creation | Explicitly unsupported; rebuild deliberately | Supported with a named constraint |
| Type/default changes through `MODIFY` | Explicitly unsupported | Explicitly unsupported; use native ALTER COLUMN SQL |

Multi-column additions/removals are compiled before execution, then run inside a transaction/savepoint. If a later column fails, earlier changes in that operation are rolled back and an outer transaction remains usable. PostgreSQL existence checks use catalog lookups, so a missing relation/column does not poison the transaction through a failing probe query.

Integer `constraint` values that represented MySQL display widths do not generate invalid engine syntax. Integer `unsigned => true` becomes a nonnegative CHECK constraint; this does not reproduce MySQL's larger unsigned upper bound. SQLite's `auto_increment` requires one integer primary key and rejects a conflicting composite key. Engine-specific types and collations must actually exist in the selected database. Unsupported field attributes fail explicitly instead of being silently omitted.

Supply explicit, schema-unique index names such as `accounts_email_unique`. PostgreSQL and SQLite do not scope index names to each table; the inherited omitted-name fallback derives a name from columns alone and can collide across tables. Use the same explicit name when dropping an index.

MySQL engine and per-table charset clauses are not emitted. A supplied storage-engine option is rejected; the legacy table-level charset argument is ignored because encoding is configured for the database/connection. Engine-specific maintenance, database provisioning, fulltext/spatial indexes, expression/partial indexes, composite foreign-key DSLs and automatic table rebuilds are outside this portable subset. `list_indexes()` remains unsupported for these PDO subclasses. Use reviewed native SQL for operations outside the subset.

SQLite `truncate_table()` deletes rows and **retains the AUTOINCREMENT high-water mark**. SQLite UPDATE/DELETE builders now reject LIMIT/ORDER BY, and UPDATE rejects JOIN, because these clauses are not uniformly supported; the prior implementation could silently omit a supplied limit. Select the intended primary keys explicitly and then update/delete by those keys, or use reviewed engine-specific SQL.

## Uncached PDO results

With `enable_cache => false`, PDO results now support inspecting the first row through `current()` or `get()` before iteration. Starting `foreach` after that inspection retains the first row. Row availability is determined by fetching, because PDO does not provide a portable SELECT row count; SQLite previously reported a nonempty result as empty through the inherited iterator.

The Fuel result remains forward-only unless the caller explicitly materializes rows. `cached()` and `as_array()` include the current row and remaining rows. `count()` fetches and retains the current/remaining rows, returning the total including earlier consumed rows. Counting before iteration permits a complete rewind. After passing rows without retaining them, `rewind()` throws instead of silently skipping or inventing data. `close()` and destruction release the native cursor; explicit close before exhaustion does not invent a total. Driver-specific PDO buffering settings still apply beneath this Fuel iterator.

Applications requiring arbitrary repeated access should keep the default cached mode or call `cached()` before advancing. This also fixes consumers such as Simpleauth that inspect an uncached PDO result with `current()`.

## Verification

Focused regression files are `DatabaseReadConsistencyTest.php`, `DatabaseReplicaIntegrationTest.php`, `DatabaseSqlitePortabilityTest.php`, `DatabasePostgresqlPortabilityTest.php` and `DatabasePdoResultTest.php` under `tests/remaster/`.

The initial implementation was verified on PHP 8.4.28, MariaDB 11.8.9 (PDO MySQL and MySQLi), PostgreSQL 17.12 and SQLite 3.46.1. The replica tests use two real database connections with deliberately divergent connection-local fixtures to expose misrouting; they do not claim to benchmark or provision a production replication cluster. The PostgreSQL test requires `FUEL_TEST_PGSQL_DSN`, `FUEL_TEST_PGSQL_USER` and `FUEL_TEST_PGSQL_PASSWORD`, pointing to a disposable test database. Its schema work is rolled back. Existing MySQL integration environment variables remain unchanged.

The suite covers pre-transaction builders, nested rollback/commit, successful and failed writes, conservative sticky rollback, a real deferred-constraint commit failure, cache bypass, explicit overrides, broken replica connections, generated/natural keys, sequence-free inserts, schema rollback and unsupported-option rejection. Release-wide PHP/database/package coverage is recorded separately in the release acceptance issue.

### Engine references

- [PHP PDO::lastInsertId()](https://www.php.net/manual/en/pdo.lastinsertid.php)
- [PHP PDOStatement::rowCount()](https://www.php.net/manual/en/pdostatement.rowcount.php)
- [PHP PDOStatement::closeCursor()](https://www.php.net/manual/en/pdostatement.closecursor.php)
- [PostgreSQL RETURNING](https://www.postgresql.org/docs/17/dml-returning.html)
- [PostgreSQL identity columns](https://www.postgresql.org/docs/17/ddl-identity-columns.html)
- [SQLite CREATE TABLE](https://www.sqlite.org/lang_createtable.html)
- [SQLite ALTER TABLE](https://www.sqlite.org/lang_altertable.html)
- [SQLite foreign-key enforcement](https://www.sqlite.org/foreignkeys.html)
