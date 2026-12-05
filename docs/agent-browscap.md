# Agent browser data: prepare it outside web requests

Browser capability lookups now use a prepared cache snapshot by default.
They do not download a browscap database or parse raw INI data during a normal
request. This is an intentional upgrade behavior change: **warm the browser-data
cache before relying on detailed Agent properties.**

`Agent::browser()`, `platform()`, `version()`, `property()`, `properties()`,
`is_robot()` and `is_mobiledevice()` retain their public interfaces. Capability
detection is lazy. Language and charset accessors do not load the capability
database. A configured native PHP browscap database can still be used through
`get_browser()`; the manual `local` method continues to select Fuel's parser.

## Refresh from an application CLI or deployment job

After the application's normal CLI bootstrap has loaded Fuel, call:

```php
\Agent::refresh_browscap();
```

The method returns `true` after a validated snapshot is submitted to the cache
driver and throws an exception on download or validation failure. It is available
to CLI/phpdbg execution, not as an HTTP endpoint. No scheduled job is installed
automatically.

An application already using Oil can put this task in
`fuel/app/tasks/browscap.php`:

```php
<?php
namespace Fuel\Tasks;

class Browscap
{
    public function run()
    {
        \Agent::refresh_browscap();
        \Cli::write('Browser capability snapshot refreshed.');
    }
}
```

Run it with the application's usual environment and configuration:

```sh
php oil refine browscap
```

Use a controlled deployment operation or scheduled CLI job to refresh the
snapshot. See [Fuel's task documentation](https://fuelphp.com/docs/general/tasks.html)
for task loading. The task must use the same cache backend and
`agent.cache.identifier` as the application processes that read the data. Local
file caches on separate servers require warming each server or deploying a
prepared local source to each server.

Copy the relevant settings into the application's `config/agent.php`. The remote
source defaults to:

```php
'browscap' => array(
    'enabled' => true,
    'method' => 'curl',
    'url' => 'https://browscap.org/stream?q=Lite_PHP_BrowsCapINI',
    'allow_request_downloads' => false,
    'connect_timeout' => 5,
    'timeout' => 20,
    'max_bytes' => 8388608,
    'max_entries' => 50000,
    'ca_file' => null,
),
```

Remote refresh requires the PHP cURL extension. The old `method => 'wrapper'`
spelling remains accepted but now uses this same cURL transport. It no longer
uses PHP's unbounded URL wrapper. Existing configured proxy settings remain
available through cURL.

For a source prepared by a separate deployment process, retain the local method:

```php
'browscap' => array(
    'enabled' => true,
    'method' => 'local',
    'file' => '/srv/application-data/php_browscap.ini',
    'allow_request_downloads' => false,
),
```

Call `refresh_browscap()` after updating that file. Local refresh also enforces
the body and section limits and validates the database before publication. It
does not require cURL. Normal local-mode requests read the compiled snapshot;
they do not parse the file on a cold lookup.

## Transport and input limits

Remote sources must use HTTPS with a hostname and no embedded credentials or
fragment. Peer certificate and hostname verification are always enabled. The
default CA trust comes from the system; `ca_file` can select a trusted local CA
bundle for a private source. There is no insecure TLS bypass.

Redirects are rejected, including HTTPS redirects. Configure the final HTTPS
endpoint explicitly if a provider changes its URL. This also prevents a
redirect from downgrading a download to HTTP. Only an HTTP 200 response proceeds
to validation. See [PHP's cURL option reference](https://www.php.net/manual/en/function.curl-setopt.php)
for the underlying transport controls.

`connect_timeout` bounds connection setup, including the TLS handshake;
`timeout` bounds the complete transfer, including the body. Both must be positive.
Their upper configuration limits are 30 and 300 seconds respectively. Incoming
body bytes are capped while they are received, including responses with no
Content-Length header. The default cap is **8 MiB**; the maximum configurable cap
is 128 MiB. Verify the chosen source's size before changing it. This is a transfer
limit, not a guarantee about the parser's total working memory.

The default maximum is 50,000 database sections, configurable up to 100,000.
Validation requires a browscap default section and browser records, scalar
property values, and valid noncyclic parent references. Empty downloads, HTML
error pages, malformed data, oversized bodies and invalid parent structures are
rejected before a new snapshot is submitted to the cache.

## Missing, stale and failed-refresh behavior

With no usable native or compiled database, capability accessors return their
existing fallback values: browser/platform `unknown`, version `0`, and false
boolean capability flags. Unknown properties return null. Language and charset
accessors still read the request headers.

New snapshots use `<identifier>.browscap_snapshot` and contain a format version,
creation timestamp and compiled browser records. They are stored without a
backend TTL, so an old but valid snapshot remains available until a successful
refresh replaces it. Existing `<identifier>.browscap` compiled caches are also
read, including stale data where the backend still retains it. Raw legacy INI
backup caches are not parsed on ordinary requests.

An explicit refresh reports failure through an exception. Transport or candidate
validation failure leaves the previously compiled snapshot unchanged. A successful
refresh also invalidates capability results held by the current PHP process, so
properties from an older snapshot do not leak into a new match or a missing match.

This is still cache storage. The chosen backend must accept the compiled
snapshot size. Explicit invalidation, eviction or backend loss can remove it. Driver write failure and persistence guarantees belong to
the configured cache backend; this change does not create a durable transactional
store. Concurrent successful refreshes use last-writer-wins behavior. Use one
coordinated refresh job per cache namespace when refresh ordering matters.

`browscap.enabled => false` disables new manual refreshes, including explicit
ones. Previously prepared capability data remains readable, preserving the
existing distinction between disabling parsing and using cached results.

## Temporary compatibility mode

Applications that cannot immediately add a CLI warmup may explicitly set:

```php
'browscap' => array('allow_request_downloads' => true),
```

With `enabled => true`, this permits a capability lookup to refresh missing or
stale data. The same HTTPS, size, deadline and validation checks apply. Failed
request-triggered refresh retains the previous snapshot or falls back to the
default properties if none exists.

`agent.cache.expiry` controls the refresh interval for this compatibility mode;
it no longer discards a last-good snapshot merely because the interval elapsed.
The minimum accepted interval remains two hours. The default cache-only mode
requires an independently scheduled refresh and does not contact the provider
after this interval. Keeping request downloads disabled avoids adding provider
availability and INI parsing work to a page request.

## Verification and remaining limits

The automated regression suite uses a generated certificate and a disposable
loopback HTTPS server. It exercises successful verified TLS, the wrapper alias,
untrusted and mismatched certificates, redirects, HTTP failures, an unadvertised
oversized body, stalled handshake/body deadlines, and last-good retention. Local
tests cover cold-cache defaults, lazy detection, explicit refresh, stale and
legacy snapshots, disabled parsing, invalid INI structures and same-process
refresh. These tests do not contact the public provider.

On 5 December 2026, a later manual validation resolved the earlier provider
timeout. The configured Lite HTTPS endpoint returned **1,400,721 bytes**, SHA-256
`4529cad9eac3971bcb377632e35b0e5b3bf2afb44b24b9dd6bee3db973ce303a`, and the stricter
parser compiled **10,807 browser records** into a format-1 snapshot. TLS peer and
hostname verification remained enabled, and redirects remained disabled. This
checks the complete Lite dataset retrieved on that date; it does not promise
future provider availability or validate the much larger Full dataset. Validate
the chosen source during deployment before depending on capability results.

The inherited matching algorithm is retained, including its limited parent
inheritance behavior. This work establishes bounded refresh and predictable
fallback; it does not certify every browser signature or replace the parser
with a maintained detection library. User-agent strings are client-controlled
and should not determine authentication or authorization.
