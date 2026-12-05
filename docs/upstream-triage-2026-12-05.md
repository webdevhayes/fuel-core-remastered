# FuelPHP Remastered: upstream Core issue and PR triage

**Reviewed:** 5 December 2026

**Scope:** all 31 open issues and all 5 open pull requests in [fuel/core](https://github.com/fuel/core/issues).

**Baseline:** upstream `1.9/develop` and `webdevhayes/fuel-core-remastered` both resolve to [e866bd2fd36838bc879ae70f687ab6d25dd2955f](https://github.com/webdevhayes/fuel-core-remastered/commit/e866bd2fd36838bc879ae70f687ab6d25dd2955f), dated 27 November 2026.

**Project decision:** preserve existing applications and introduce modern capabilities progressively.

> This is the original source-review snapshot, before implementation. See [the foundation change notes](remaster-foundation.md) and [the fork tracking issue](https://github.com/webdevhayes/fuel-core-remastered/issues/1) for subsequent fixes, verification and remaining work.

## Executive assessment

The open backlog contains a useful set of modernization targets, but its issue count overstates the number of unresolved defects in the current fork. Some reports concern old versions, some describe features, and two prominent reports already have their original changes reflected in current code.

The highest-value work is:

1. Establish a reproducible modern-PHP test environment, adapting the useful parts of PR #2193.
2. Repair cache invalidation and namespace isolation, using PR #2144 as input to a fresh implementation against current code.
3. Repair unbuffered MySQLi iteration (#2104), so memory-saving database reads return correct results.
4. Define nullable input contracts and fix the string-comparison defect from PR #2231.
5. Add contextual escaping and an explicit CSRF policy, with a migration path for existing applications (#1700, #1981, #2020).
6. Fail safely when a PDO driver cannot quote values (#1237), before claiming support for such drivers.
7. Remove browser-capability downloading and expensive refresh work from the HTTP request path where Agent is used (#1790).

No open PR is recommended for an unreviewed merge. Three contain useful early work (#2193, #2231, #2144); #2013 requires a routing design that restores request state; #2150 is a lower-priority feature.

These are engineering priorities, not CVSS scores. Security impact depends on application use, configuration, and reachability. This review did not execute a security exploit, a PHP test suite, database integration tests, or performance benchmarks.

## Method and confidence

Issue bodies and discussion threads were read; all five PRs were inspected with their diffs, reviews/comments, and current source context. Related historical fixes were checked where they changed the conclusion. The current fork and upstream head were verified through GitHub.

“Present in source” means the relevant control flow is visible at the pinned commit. It does not mean a production failure was reproduced. “Already addressed” refers to the original report, not to every possible related edge case.

Priority definitions:

- **P1:** resolve before a stable release advertises the affected capability; conditional exposure is stated explicitly.
- **P2:** next reliability/performance work, or promote when the affected feature is on an application's critical path.
- **P3:** defer from the security/performance foundation.
- **Regression:** retain the current behavior and add meaningful coverage; no duplicate patch.
- **Obsolete/reject:** do not implement the old proposal for the remaster's PHP target.

No upstream issues were closed, no PRs were merged, and no runtime code was changed by this review.

## 1. Security priorities

### 1.1 Contextual escaping — issue #1700

**Recommendation: P1; introduce an additive API.**

[Issue #1700](https://github.com/fuel/core/issues/1700) identifies a real gap in the output-encoding interface. The current [global helper](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/base.php#L206-L219) delegates to [Security::htmlentities()](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/security.php#L214-L279). A generic output filter cannot infer the language context into which a template inserts a value.

Ordinary quoted HTML attributes can be protected by appropriate HTML escaping with quotes included. JavaScript, CSS, URL components, URL schemes, and attributes containing another language need separate treatment. This is an application-facing security capability gap, not proof that every existing Fuel view is exploitable.

**Implementation direction:** preserve existing `e()` output; add explicit context helpers, preferably adapting a maintained component such as [Laminas Escaper](https://docs.laminas.dev/laminas-escaper/intro/). Specify each helper's supported context. URL encoding must be paired with scheme validation where required; a JavaScript string encoder must not be presented as safe for arbitrary code. Review interaction with automatic view filtering so new helpers do not double encode values.

**Acceptance:** unchanged legacy helper fixtures; quotes, entities, Unicode and invalid encoding; script-closing sequences; URL scheme policy; JSON embedded in HTML; a small browser/DOM regression suite for dangerous contexts. The [OWASP XSS guidance](https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html) provides the relevant context model.

### 1.2 CSRF policy and token lifecycle — issues #1981 and #2020

**Recommendation: P1 for policy; bundle P2 helper/lifecycle work.**

[Issue #1981](https://github.com/fuel/core/issues/1981) asks how to exempt requests from automatic checking. Current [Security::_init()](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/security.php#L50-L75) uses a global switch and defaults to checking POST, PUT and DELETE. PATCH is absent. The default-off behavior was a deliberate compatibility decision in the historical discussion; changing it needs a migration policy.

An API using browser cookies still requires CSRF protection. AJAX headers, JSON content, or an `/api` route name do not establish that authentication is stateless.

**Implementation direction:** introduce an explicit policy for state-changing requests, including PATCH. Permit narrowly configured exemptions for independently authenticated requests, such as signed webhooks or bearer-only APIs that cannot fall back to cookie authentication. Use secure defaults in new scaffolds and an explicit compatibility profile for upgrades.

Current [check_token()](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/security.php#L292-L302) compares submitted and cookie values without binding them to the authenticated session in the shown code. Evaluate a synchronizer-token or signed session-bound double-submit design. This is hardening; no attacker-controlled cookie or deployed bypass was established. See [OWASP's CSRF guidance](https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html).

[Issue #2020](https://github.com/fuel/core/issues/2020) mixes initialization, reading, rotation and session behavior. `js_fetch_token()` generates a reader; it does not create the cookie. Current [JavaScript helpers](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/security.php#L389-L458) also contain substring cookie-name matching, global variables, legacy `unescape()`, and an incorrect `typeof form` comparison. Modernize those helpers and offer token delivery that works with an HttpOnly authentication cookie.

**Acceptance:** valid/missing/invalid tokens for POST/PUT/PATCH/DELETE; method overrides; cookie-authenticated JSON endpoints; correctly authenticated exemptions; exact cookie names; first request with no token; rotation and concurrent tabs; absent forms; authentication-session behavior tested separately.

### 1.3 PDO drivers without quoting support — issue #1237

**Recommendation: P1 before advertising affected driver support; conditional security exposure.**

The original [issue #1237](https://github.com/fuel/core/issues/1237) has a historical workaround, but current [PDO escape()](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/database/pdo/connection.php#L436-L452) still falls back to manually doubling apostrophes when the driver fails to quote a value.

There are two distinct concerns. First, if `quote()` returns false for a numeric string, the fallback skips that value and returns false, which can produce malformed SQL. Second, apostrophe doubling is not a portable replacement for driver-aware quoting across SQL modes, encodings and databases. Security exposure depends on the specific backend and whether untrusted values reach this path; it was not demonstrated for the example application or for ordinary working PDO MySQL quoting.

**Implementation direction:** throw a clear exception when safe quoting is unsupported. Define the supported driver matrix. Design native parameter binding separately; Fuel's existing [query compilation](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/database/query.php#L237-L266) substitutes quoted values, so the public `bind()` API should not be assumed to mean native PDO binding.

**Acceptance:** a driver stub whose quote operation fails; numeric strings including zero; empty strings, quotes, backslashes, Unicode and binary boundaries; round trips on each claimed backend; explicit unsupported-driver exceptions. [PHP's PDO documentation](https://www.php.net/manual/en/pdo.quote.php) recommends prepared statements and notes driver limitations; [MySQL's string-literal rules](https://dev.mysql.com/doc/refman/8.4/en/string-literals.html) explain why SQL mode matters.

### 1.4 Error responses and observability — issue #1038

**Recommendation: P2; elevate if production error handling exposes internals or corrupts an API response.**

[Issue #1038](https://github.com/fuel/core/issues/1038) remains relevant to API, CLI and nested-request support. Current [Errorhandler](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/errorhandler.php#L232-L320) already distinguishes CLI and production/development HTML behavior. Current [Fuel::finish()](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/fuel.php#L253-L304) suppresses inline profiling for an explicit non-HTML content type. It would be inaccurate to claim all REST responses receive profiler HTML.

Separate error reporting from rendering. Keep compatible HTML behavior, add explicit API/CLI renderers, redact internals in production, and use correlation identifiers. [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457.html) is an appropriate optional API format; preserve established application response contracts.

**Acceptance:** valid JSON after failures, correct statuses/content types, no secret/trace exposure, nonzero CLI failure exit, nested-request cleanup, and no profiler pollution of downloads or streams.

## 2. Cache, database and request performance

### 2.1 Cache invalidation and namespace isolation — #2143, #796 and PR #2144

**Recommendation: P1 for supported cache drivers, especially where invalidation affects authorization or sensitive data.**

The original [#2143](https://github.com/fuel/core/issues/2143) null-section bug is partly superseded by current source. However, [Memcached delete_all()](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/cache/storage/memcached.php#L146-L180) compares a section such as `.users` against directory entries written with the cache ID included. [Index creation](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/cache/storage/memcached.php#L400-L455) makes the mismatch visible.

The same representation permits ambiguous index names: cache ID `a` with section `b` and cache ID `a.b` with no section both form `a.b`. This is a configuration-dependent isolation risk on a shared backend. It is not a demonstrated production disclosure.

Both [Memcached](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/cache/storage/memcached.php#L424-L452) and [Redis](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/cache/storage/redis.php#L425-L453) update index arrays through separate reads and writes. Concurrent operations can lose metadata. Eviction is a separate concern: loss of a directory index can prevent a clear operation from finding surviving readable entries. Atomic updates alone do not settle clear-versus-write or metadata-eviction semantics.

[#796](https://github.com/fuel/core/issues/796) raises inconsistent section deletion across backends. A current implementation also needs defined descendant behavior and concurrency semantics, rather than merely matching one exact section.

**Implementation direction:** rework PR #2144 against current code; keep invalidation scoped to the intended application namespace; define section and descendant behavior; use unambiguous index/key encoding; address concurrent index updates and expired/missing indexes. Version a changed key format and document the one-time cold cache; continuing to read ambiguous old keys would preserve the isolation problem. A server-wide cache flush is not a safe general replacement.

**Acceptance:** root and nested keys; null, empty and zero-like section arguments according to the documented API; two independent namespaces on one server; dotted cache IDs; parent/child deletion; missing indexes; concurrent writers/deleters; bounded operation cost. Treat stale permission caches as security-relevant only where an application actually uses them that way.

### 2.2 Unbuffered MySQLi results — issue #2104

**Recommendation: P1 database correctness and scalable reads.**

[#2104](https://github.com/fuel/core/issues/2104) remains a strong source-level candidate. With result caching disabled, the connection selects the unbuffered path. [Database_MySQLi_Result](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/database/mysqli/result.php) records `num_rows` before an unbuffered result is drained, and its `next()` does not update the inherited row-position counter. The inherited [valid()](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/database/result.php#L361-L368) depends on that counter and total. ORM iteration can therefore appear empty.

**Implementation direction:** make forward iteration depend on fetched-row availability; define rewind, seek and count contracts explicitly. Keep buffered behavior compatible. Do not silently materialize every result to disguise the bug, because that defeats the intended memory behavior.

**Acceptance:** zero/one/many rows through direct iteration, `as_array()` and ORM; array/object hydration; first and last rows; early exit and cleanup; subsequent query on the connection; large-result peak memory. State clearly that `as_array()` itself necessarily materializes its output.

### 2.3 Agent browser detection — issue #1790

**Recommendation: P1 if used on frequent requests; otherwise P2.**

[#1790](https://github.com/fuel/core/issues/1790) contains historical latency/memory measurements. Those are not current benchmarks and should not be repeated as expected remaster performance.

The current [Agent implementation](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/agent.php#L136-L205) can load browser data during initialization; cache misses reach [parsing/downloading](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/agent.php#L357-L579). Its [default source URL](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/config/agent.php#L38-L79) is HTTP. This combines avoidable request latency/resource use with a transport-hardening concern.

**Implementation direction:** make capability lookup optional/lazy; refresh data through a controlled background or deployment operation; use authenticated HTTPS transport, bounded sizes/timeouts, atomic cache replacement and a working fallback; evaluate a maintained parser behind a compatibility adapter.

**Acceptance:** requests that never use Agent; cold/warm cache; unknown and varied user agents; unavailable remote source; concurrent refresh; bounded memory and latency. Browser identification must not be treated as an authentication decision.

### 2.4 Cache content handlers — issue #2128

**Recommendation: P2; small, concrete correctness fix.**

Current [get_content_handler()](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/cache/storage/driver.php#L374-L402) has an outer condition requiring an empty handler, followed by an inner condition requiring a nonempty handler. The explicit-handler branch is unreachable, as [#2128](https://github.com/fuel/core/issues/2128) reports.

Define precedence between an explicit argument, an existing configured handler and automatic selection. A one-character condition change is insufficient if automatic selection immediately overwrites the explicit choice. Test explicit/default/custom handlers and round trips for each supported content type. Do not change the serialization format without compatibility fixtures.

### 2.5 Cache misses and replicas — #1494 and #2062

[#1494](https://github.com/fuel/core/issues/1494) is best handled through an additive cache interface with a default-returning get/remember operation. Preserve the legacy exception contract. A [PSR-16 adapter](https://www.php-fig.org/psr/psr-16/) is useful, but its independence, key, TTL and type semantics need real tests; do not convert backend failures into ordinary cache misses.

The original [#2062](https://github.com/fuel/core/issues/2062) is already addressed: [DB::select() and select_array()](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/db.php#L78-L115) request a read-only-capable connection. Keep regression coverage. Transaction reads and read-after-write consistency require separate primary-pinning policy; automatically sending more queries to replicas is not a universally safe performance improvement.

## 3. Decisions on every open PR

| PR | Decision | Reason and release condition |
| --- | --- | --- |
| [#2193 — PHPUnit execution](https://github.com/fuel/core/pull/2193) | **P1: adapt and complete early.** | Useful modern test hook/signature work. The author explicitly says tests still fail. Current bootstrap already selects a namespaced PHPUnit adapter; do not claim it lacks one. Pin a coherent modern toolchain, port providers/metadata/configuration, and add meaningful behavior coverage. |
| [#2231 — nullable string calls](https://github.com/fuel/core/pull/2231) | **P1: split and rework.** | Contains useful compatibility fixes and a real erroneous comparison in Str::truncate(). Blanket string casts require a deliberate null policy and do not cover every downstream call. Html::anchor() casts for preg_match but still passes the original value to explode(). No regression tests are added. |
| [#2144 — Memcached delete_all](https://github.com/fuel/core/pull/2144) | **P1: rebase/reimplement with broader tests.** | The old production hunk no longer applies to current source, and part of its original problem is superseded. The current section-prefix bug is real. Its four tests never select Memcached, so they can exercise the default file driver. Add explicit-backend, namespace, concurrency and descendant coverage. |
| [#2013 — module reserved routes](https://github.com/fuel/core/pull/2013) | **P2: redesign request scoping before adoption.** | The discussion identifies global route contamination when several modules/nested requests are active. Broadly accepting reserved names does not restore the parent's route state. A wrong error handler is not by itself a proven authorization bypass. |
| [#2150 — array image presets](https://github.com/fuel/core/pull/2150) | **P3: defer.** | The actual implementation adds nested/dot-name lookup, not inline preset arrays. Useful convenience for image/CDN workflows, but not an established security or speed fix. It changes empty-preset behavior and lacks requested user documentation and dedicated regression tests. |

All five target `1.9/develop`. Textual patch applicability was checked read-only: #2231, #2193, #2150 and #2013 apply to the inspected tree; #2144 does not. Applicability does not establish correctness, supported runtime compatibility or passing tests.

Reviewed PR head commits:

| PR | Head commit |
| --- | --- |
| #2231 | `6fb351336324a25d61ab5e820cf12f3122bfa2e0` |
| #2193 | `44eeeab12e073eae904cc6c3e146aa67faec16cf` |
| #2150 | `1362056e79a927a89c416765393380db3d6bd94f` |
| #2144 | `cb3eccd3d166331f7edfb30b745a967b12f4f43d` |
| #2013 | `1e089895356ba3dc019b08b47838a6879e66dc50` |

For #2231, the PR description's claim that the old multibyte branch “never executed” is inaccurate. The current string-versus-integer strict comparison generally produces true for strings, so the branch can execute unnecessarily. Correct the comparison, but test complete multibyte truncation behavior rather than repeating the description as proof.

For #2013, preserve application error-response contracts and explicitly test nested A → B → A requests, exception paths, module unload, global fallback, and 400/403/404/500 responses. Restore state in guaranteed cleanup. For #2150, retrieve the preset once, distinguish an absent key from an empty array, and validate the name and selected value. Cover flat/nested/literal-dotted names, empty/unknown/null/scalar values, action queues and state restoration if the feature is later accepted.

## 4. Complete register of the 31 open issues

The priorities below apply to the pinned remaster baseline, not to the age or labels of the upstream report.

| Issue | Priority | Current disposition |
| --- | --- | --- |
| [#2192 — release planning](https://github.com/fuel/core/issues/2192) | P1 process | Reinforces reproducible tests, explicit support policy and tagged Composer releases. The historical discussion is not a current compatibility certification or proof that no later release exists. |
| [#2143 — Memcached delete_all](https://github.com/fuel/core/issues/2143) | P1 | Original null-section bug partly superseded; current named-section/index defects require reworked #2144 and isolation tests. |
| [#2128 — cache handler dead branch](https://github.com/fuel/core/issues/2128) | P2 | Present in source. Define handler precedence and preserve stored-data compatibility. |
| [#2123 — file handlers incomplete](https://github.com/fuel/core/issues/2123) | P3 | Vague report with no reproducer. Current file/directory handlers implement operations; require a focused failure before redesigning them. |
| [#2113 — select option attributes](https://github.com/fuel/core/issues/2113) | P3 | Feature request. Retain option/optgroup compatibility and safe attribute output if implemented later. |
| [#2105 — GET/base64 parsing](https://github.com/fuel/core/issues/2105) | Regression | The final 2019 URI parsing fix is reflected in current source. Test encoded plus, percent, equals, arrays, rewrites and signed-request byte handling. |
| [#2104 — unbuffered MySQLi/ORM](https://github.com/fuel/core/issues/2104) | P1 | Present iterator/count contract problem; fix forward reads and cleanup without hiding it through unbounded buffering. |
| [#2102 — missing output filter](https://github.com/fuel/core/issues/2102) | P3 | Configuration/bootstrap diagnostic. Preserve the fail-closed guard and improve the original error cause. |
| [#2099 — JOIN expression trimming](https://github.com/fuel/core/issues/2099) | P2 | Destructive trim of outer spaces/parentheses can corrupt SQL expressions. Add explicit raw-expression/subquery contracts and compiler fixtures. Raw SQL remains developer-trusted input. |
| [#2077 — mbstring.func_overload](https://github.com/fuel/core/issues/2077) | Obsolete | The directive was removed in PHP 8.0. Do not add the proposed ini workaround for the modern target; retain multibyte behavior tests. |
| [#2062 — read-only SELECT connection](https://github.com/fuel/core/issues/2062) | Regression | Original change is in current DB::select/select_array. Test routing and separately design transaction/read-after-write consistency. |
| [#2053 — mysqli info](https://github.com/fuel/core/issues/2053) | P3 | Optional driver-specific result metadata, with no demonstrated security/performance benefit. |
| [#2050 — PostgreSQL bulk insert/aborted transaction](https://github.com/fuel/core/issues/2050) | P2 conditional | Needs a current PostgreSQL reproducer and backend-specific insert-ID handling. Promote if PostgreSQL support is promised; protect transaction integrity. |
| [#2020 — JavaScript CSRF token](https://github.com/fuel/core/issues/2020) | P2 within P1 CSRF work | Document creation versus reading; fix helper parsing/scope and test rotation/concurrency. Not evidence of weak randomness. |
| [#2009 — Windows asset URLs](https://github.com/fuel/core/issues/2009) | P3 conditional | Path normalization remains relevant; the proposed realpath shortcut was withdrawn in discussion. Test on Windows before claiming a fix. |
| [#1985 — SQLite migrations/schema](https://github.com/fuel/core/issues/1985) | P2 conditional | SQLite schema still inherits SQL construction that can add MySQL charset syntax. Fix/test its dialect before advertising full SQLite migration support. |
| [#1981 — selective CSRF checks](https://github.com/fuel/core/issues/1981) | P1 | Explicit authentication-aware policy, PATCH coverage, narrowly scoped exemptions and an upgrade profile. |
| [#1863 — custom logging levels](https://github.com/fuel/core/issues/1863) | P2 integration | Prefer standard PSR-3 levels with category/channel/context data; verify legacy mapping and thresholds. Do not recreate arbitrary levels as the modernization strategy. |
| [#1790 — heavy Agent class](https://github.com/fuel/core/issues/1790) | P1 if hot path; otherwise P2 | Lazy/optional detection, offline refresh, HTTPS and measured cold/warm behavior. Historical numbers are not a current benchmark. |
| [#1700 — contextual escaping](https://github.com/fuel/core/issues/1700) | P1 | Add explicit context helpers and documentation without silently changing e(). |
| [#1678 — core translations](https://github.com/fuel/core/issues/1678) | P3 | Localization organization; not a first security/performance release dependency. |
| [#1504 — image config closures](https://github.com/fuel/core/issues/1504) | P3 | Define evaluation timing explicitly if implemented; avoid invoking every callable config value automatically. |
| [#1494 — cache miss exceptions](https://github.com/fuel/core/issues/1494) | P2 | Add a default-returning/PSR cache facade while preserving the old exception contract and distinct backend errors. Benchmark before claiming speed gains. |
| [#1477 — config resolution](https://github.com/fuel/core/issues/1477) | P3 | Large compatibility surface. Document current precedence and test overrides before any architecture change. |
| [#1448 — SQL_CALC_FOUND_ROWS](https://github.com/fuel/core/issues/1448) | Reject old proposal | Do not add a new convenience API around deprecated MySQL behavior. Prefer explicit count queries or cursor pagination, selected by workload. |
| [#1360 — migration reset](https://github.com/fuel/core/issues/1360) | P3 | Developer convenience. Any future destructive reset needs explicit environment and confirmation controls. |
| [#1237 — PDO quote unsupported](https://github.com/fuel/core/issues/1237) | P1 conditional | Fail safely for unsupported drivers; fix numeric-string failure; design native parameter execution separately. |
| [#1195 — migration name collisions](https://github.com/fuel/core/issues/1195) | P2 | Shared Fuel\\Migrations prefix remains. Add package/module namespaces with a legacy fallback; test discovery and rollback before adopting the old closed PR. |
| [#1038 — API/CLI error handling](https://github.com/fuel/core/issues/1038) | P2 | Separate reporting and rendering; preserve existing profiler content-type guard; add structured API responses and redaction tests. |
| [#1006 — multi_query](https://github.com/fuel/core/issues/1006) | P3 | Do not add automatic multi-statement execution to normal queries. If needed, provide an explicit trusted migration/admin path; SQL DELIMITER is client syntax. |
| [#796 — cache deletion semantics](https://github.com/fuel/core/issues/796) | P1 cache contract | Define consistent namespace/descendant deletion for supported backends, with concurrency and scope tests. |

## 5. Already addressed and obsolete work

The original #2105 fix is [commit 4614349](https://github.com/fuel/core/commit/4614349b243dc48e864a694b017d7356984d9f3c). Current [URI parsing](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/input/instance.php#L212-L239) reflects the removal of the earlier double decode/re-encoding. A literal plus and a percent-encoded plus have different query semantics; replacing every decoded space with plus is not a correct general fix.

The PHP manual confirms [mbstring.func_overload removal in PHP 8.0](https://www.php.net/manual/en/migration80.incompatible.php). The “Urgent” historical label on #2077 does not make its old workaround urgent for the remaster.

The [MySQL manual](https://dev.mysql.com/doc/refman/8.4/en/information-functions.html#function_found-rows) deprecates SQL_CALC_FOUND_ROWS/FOUND_ROWS and describes a separate count query. This is a reason to reject #1448's old proposal, not a reason to remove existing application SQL silently.

For #1195, related [PR #1199](https://github.com/fuel/core/pull/1199) is closed and unmerged; current [migration discovery](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/migrate.php#L506-L552) still constructs classes using the shared prefix. Treat its approach as design input, not an available tested solution.

For #1985, current [SQLite schema](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/database/sqlite/schema.php) only overrides database existence, while inherited [table creation](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/database/schema.php#L121-L145) appends processed charset SQL. This is a backend-support qualification, not a proven vulnerability.

For #1863, [PSR-3](https://www.php-fig.org/psr/psr-3/) specifies standard log levels and context. Current [legacy level mapping](https://github.com/webdevhayes/fuel-core-remastered/blob/e866bd2fd36838bc879ae70f687ab6d25dd2955f/classes/log.php#L261-L330) can map an unknown string to NOTICE. Migration should make category intent and severity explicit, with threshold tests.

## 6. Proposed implementation batches and evidence required

| Order | Focus | Evidence required before accepting the change |
| --- | --- | --- |
| 1 | Runnable test baseline and package graph; adapt #2193 | Fresh install, compatible bootstrap/aliases/overrides, modern PHPUnit execution, non-placeholder assertions, and clear failures on the selected PHP matrix. |
| 2 | Focused correctness fixes: #2231, #2104, #2128 | Reproducing tests for each bug, legacy behavior fixtures, real MySQLi streaming tests, and explicit null/handler contracts. |
| 3 | Cache invalidation/isolation: #2143/#796, rework #2144 | Real supported backends; two namespaces; section descendants; concurrent operations; missing/expired indexes; no unrelated eviction. |
| 4 | Security interfaces: #1700, #1981/#2020, #1237 | Context/browser tests, authentication-aware CSRF tests, supported-driver quoting tests, and documented compatibility changes. |
| 5 | Measured performance and operations: #1790, #1494, #1038 | Representative cold/warm latency, memory, database/cache operation counts, API/CLI failure behavior and regression budgets. |
| 6 | Broader platform/features | Reproduce PostgreSQL/SQLite/Windows issues on claimed environments; separately design request-scoped routes and migration namespace evolution. |

Batches can overlap where changes do not depend on one another. A security-sensitive path already exposed in an application should be promoted ahead of convenience/performance work. The test baseline is the shared prerequisite for trustworthy release claims.

Suggested performance measurements are median and tail latency, peak memory, throughput at fixed concurrency, remote calls and database/cache operations. Compare identical application fixtures, data, PHP extensions, OPcache settings and profiling configuration. Record cold starts separately from warm requests. No speedup percentage is justified by this source review alone.

## 7. What is complete and what remains

Complete: open-backlog inventory, discussion and PR review, current-fork comparison, relevant historical-fix checks, prioritized decisions and concrete acceptance criteria.

Remaining: runtime reproductions, implementation, PHP/database/cache/browser regression runs, performance measurements, application-specific integration, dependency security audit and release verification. A review of public issues is not a complete framework security audit.

The work above fits the compatibility-first remaster: targeted defect fixes, explicit security contracts, safe adapters and measured improvements, while retaining existing controller/model/route conventions.
