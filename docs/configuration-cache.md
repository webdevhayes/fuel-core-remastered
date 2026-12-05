# Configuration lookup consistency

Fuel caches resolved dot-separated configuration paths. Changing a parent value previously left cached descendants unchanged; changing a child left previously read parent arrays unchanged. For example, replacing `security` after reading `security.csrf_keys` could leave later reads using the previous keys in the same PHP process. Cached `null` values could also survive deletion.

`Config::set()`, `Config::delete()` and named `Config::load()` operations now invalidate the changed path, its cached descendants, and cached ancestor arrays. Invalidation compares complete dot-separated segments: changing `cache` does not evict `cache2`, and changing `settings.branch` does not evict `settings.branch2`. Unrelated sibling paths remain cached.

```php
Config::set('settings', array('mail' => array('sender' => 'old@example.test')));
Config::get('settings.mail.sender');

Config::set('settings.mail', array('sender' => 'new@example.test'));
Config::get('settings.mail.sender'); // new@example.test

Config::delete('settings.mail.sender');
Config::get('settings.mail'); // array()
```

Named group loading uses the same consistency rules. A dotted group is stored as a nested path, including on reload and when returning an already loaded file. It no longer creates an empty literal top-level key that hides the nested group. A reload replaces the selected group; an ordinary load retains the existing merge/overwrite behavior.

```php
Config::load(array('enabled' => true), 'services.mail', true);
Config::get('services.mail.enabled'); // true
Config::get('services');              // array('mail' => array('enabled' => true))
```

Existing read semantics remain in place. An actual literal top-level key such as `literal.path`, supplied in a configuration array, takes precedence over a nested lookup of the same spelling. Dot setters and group loading continue to use nested path semantics. Deferred closures at dot-separated paths are evaluated when read, and `null` remains a present value rather than a missing-key fallback. `Config::load(..., false)` returns configuration without modifying the current configuration or its lookup cache. Array deletion retains its per-key success results.

These changes affect the configuration held by the current PHP process. Use the public mutation methods when changing it; directly editing the public `Config::$items` array bypasses cache invalidation. This is not a mechanism for distributing configuration changes to other workers or persisting runtime settings to disk.

`tests/remaster/ConfigCacheTest.php` covers root/parent replacement, child mutation, parent/child/null deletion, array deletion, sibling segment boundaries, real-file dotted-group caching and reload, literal-key precedence, closures, null values, and unstored loads. The initial regression run failed seven cases and raised one array-deletion error against the previous implementation; the focused correction makes those cases pass.
