# Component migration namespaces

[#17](https://github.com/webdevhayes/fuel-core-remastered/issues/17) adds component-specific migration classes and validates a selected migration batch before executing it. Existing controllers, models and routes are unaffected. Migration history continues to identify an entry by **component type, component name and filename**; PHP namespaces are not added to the history table.

## Preferred namespaces and the legacy fallback

Use the side-effect-free namespace helper when generating a migration:

```php
$namespace = Migrate_Namespace::for_component('default', 'app');
// Fuel\Migrations\App\DefaultApp

$namespace = Migrate_Namespace::for_component('blog', 'module');
// Fuel\Migrations\Module\Component_Blog_626c6f67
```

The supported component types are `app`, `module` and `package`; the default application name remains `default`. The helper returns a PHP namespace without a leading or trailing backslash. Module/package names receive a readable label plus their complete byte encoding. Names that differ by hyphen, underscore, slash or case cannot silently collapse into the same PHP namespace. App, module and package namespaces have separate roots.

A project can use conventional custom namespaces instead:

```php
// app/config/migrations.php
return array(
    'namespaces' => array(
        'app' => array('default' => 'App\\Migrations'),
        'module' => array('blog' => 'Project\\Blog\\Migrations'),
        'package' => array('reports' => 'Project\\Reports\\Migrations'),
    ),
);
```

Overrides must contain valid PHP namespace segments. Preflight rejects conflicting declarations even when an override accidentally gives two components the same namespace.

A file named `001_create_items.php` still declares `Create_items` with public parameterless `up()` and `down()` methods. Within that file, discovery first looks for the class in its component's preferred namespace. If it is absent, the existing `Fuel\Migrations\Create_items` class is accepted. The fallback lets existing migrations continue to run without rewriting an entire application.

```php
<?php

namespace App\Migrations;

class Create_items
{
    public function up()
    {
        \DBUtil::create_table('items', array(
            'id' => array('type' => 'integer', 'auto_increment' => true),
        ), array('id'));
    }

    public function down()
    {
        \DBUtil::drop_table('items');
    }
}
```

Use `Migrate_Namespace` in generators. Loading the legacy `Migrate` service still initializes the migration history table; its convenience `Migrate::namespace_for()` method is intended for code already using that service.

## Adopting namespaces in an existing project

Keep the existing component names and migration filenames. Move a conflicting legacy class into its configured component namespace, updating imports or fully qualified names inside the file as needed. An already applied `001_create_items` remains applied because its history key has not changed. Its `down()` method is discovered from the same filename under the preferred namespace. Component names remain literal keys in history and configuration, including package-directory names containing periods. Inspect such a component through the configuration array, for example `Config::get('migrations')['version']['package']['vendor.package']`, rather than interpreting its period as a configuration path separator.

Start a fresh migration process after changing a previously loaded source file. PHP cannot replace a declared class in the running process. The framework records source hashes for migrations it has loaded and rejects changed definitions instead of executing a stale class body.

Two components may both contain `001_create_items.php` when their classes use different preferred namespaces. Two legacy files both declaring `Fuel\Migrations\Create_items` remain ambiguous: move one or both into component namespaces before running them together. The new behavior reports an actionable exception instead of allowing a hard PHP redeclaration error or silently choosing one class.

## Preflight and execution

The core `migrate` task validates the complete app/module/package selection before its first component runs. Code invoking several components directly can request the same check:

```php
Migrate::preflight(array(
    array('type' => 'app', 'name' => 'default'),
    array('type' => 'module', 'name' => 'blog'),
    array('type' => 'package', 'name' => 'reports'),
));

Migrate::latest();
Migrate::latest('blog', 'module');
Migrate::latest('reports', 'package');
```

A single `latest()`, `up()`, `down()`, `version()` or `current()` call also preflights its component. Preflight tokenizes source without including migration files. It checks all discovered files in the selected components, including versions outside the immediate up/down range, for:

- Valid numeric-version filenames and valid PHP syntax.
- Duplicate canonical versions such as `001_first.php` and `01_second.php`.
- The expected preferred or legacy class declaration.
- Duplicate named class/interface/trait/enum declarations, compared case-insensitively as PHP compares them.
- Declarations already loaded from a different source file.
- A source file changed after an earlier load in the current process.

Discovery no longer overwrites a migration when two filenames normalize to the same numeric version. Numeric versions are compared as decimal strings, preserving order without floating-point conversion. History and config lists use this same order, including after initialization from the database: versions `1`, `2`, `0003`, `10` apply in that order, and `down()` starts with `10`. Original filename spellings remain unchanged in history.

After loading the selected module/package, execution checks declaration ownership again; a package bootstrap cannot introduce an unnoticed collision immediately before include. Source hashes are rechecked before include. All runnable classes in the component are included and checked for instantiability and public parameterless `up()`/`down()` methods before that component's first action runs. Optional `before()` and `after()` hooks must also be callable without arguments.

Migration files remain trusted application code. Put migration work inside their methods; do not rely on top-level side effects or conditional class declarations. Preflight checks declarations and syntax, not arbitrary execution by application bootstrap files or autoloaders. It does not create a sandbox or a transaction spanning several components.

## History, primary connections and failure recovery

Migration history is read and written using an explicit **primary** connection. A lagging read replica cannot make an already recorded migration appear pending. The public database default and ordinary application replica policy remain unchanged.

During a run, DBUtil selects the configured migration connection and then restores the exact previous selection in `finally`. A `null` migration connection explicitly selects the active application database; it does not inherit a previous DBUtil override. This cleanup runs after a successful migration, a `false` return, an `Exception`, or an `Error`. History-table initialization uses the same connection-restoration discipline.

The configured maintenance flag is removed only if the current run created it. A pre-existing deployment flag is preserved, including its contents. A failed flag creation or removal raises a clear error. The flag is a maintenance signal, **not a distributed migration lock**; deployments still need to serialize migration commands.

A `false` return does not write migration history. The existing retry/dependency behavior remains available: a later call can retry the unchanged class when its prerequisite becomes available. A successful migration's filename is recorded, and a successful down action removes that same history entry. No destructive reset API is introduced.

Cleanup does not undo arbitrary work already performed by a failing migration. Earlier successful migrations remain recorded; a failing migration can leave database changes that its own transaction/recovery code must handle. DDL transaction support differs by database. The existing ancient-history-table conversion path remains part of initialization and is not replaced by a new reset command.

## Verification

`tests/remaster/MigrationNamespacesTest.php` uses real SQLite connections and the actual history-table initializer, history writes, discovery and up/down execution. It covers application/module/package class reuse, configured namespaces, legacy history, mixed-width numeric ordering across initialization and rollback, explicit default-connection selection, duplicate versions/classes before inclusion, already loaded and package-bootstrap collisions, syntax errors, brace namespaces, false/exception/error cleanup, maintenance flag ownership, retryable schema changes, source-change detection and lagging-replica history reads.

The cleanup regression was also reproduced against the original `c23dc8d` implementation: returning `false` left its maintenance flag in place and left DBUtil on the migration connection. The corrected implementation removes its own flag and restores the previous connection.

```sh
php vendor/bin/phpunit -c phpunit.remaster.xml --filter MigrationNamespacesTest
```

The portable core tests use SQLite. Application-specific migration SQL and full deployment/rollback acceptance remain the application's responsibility; companion Oil generation and the framework's wider PHP/database matrix are validated separately.
