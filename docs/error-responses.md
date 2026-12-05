# Request-scoped error routes and problem responses

This change keeps existing controllers, application routes and HTML error views. It corrects module error-route scope and adds an optional [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457.html) response builder. JSON rendering is disabled by default.

## Module error routes

Module `config/routes.php` files can continue declaring `_403_`, `_404_` and `_500_` routes. Reserved error names from `_400_` through `_599_` are held separately from application routes. Both request construction and `Module::load()` use this registry. Ordinary module routes keep their module prefixes and normal registration behavior.

Each request captures its module's error routes. A nested request in module B uses B's overrides; the enclosing request in A still uses A's overrides afterwards. If the current module does not define a particular error route, the application route is used. Loading or unloading a module no longer overwrites or deletes application error routes. A normal module route cannot claim a reserved application error name through its `name` alias. Re-registering a module removes its obsolete normal routes, and unloading removes only the exact route objects still owned by that module, preserving later application replacements. New registrations are built before the old set is replaced.

Construction and execution restore request state after every `Throwable`, including PHP `Error`, controller failures and request event failures. Execution always restores the previous active request and language in `finally`. A failed constructor or `request_created` callback does not leave a broken main request behind. A failed creation also removes the incomplete child from its parent's children. `request_started` now runs with the request being started active; `request_finished` runs before that request's scope is restored.

Matching uses separate `Route` instances so a nested lookup cannot overwrite a route retained by its parent. Recursive lookup state is local to the lookup. These changes apply in CLI and web execution.

### Update an existing front controller

Older Fuel front controllers inspect `Router::$routes['_404_']` after `Request::reset_request(true)`. That global lookup cannot identify the module in which an exception originated. Replace the exception-routing closure in `public/index.php` with:

```php
$routerequest = function ($request = null, $e = false)
{
    if ($e instanceof \Throwable)
    {
        return Request::error_response($e);
    }

    Request::reset_request(true);
    return Request::forge()->execute()->response();
};
```

The usual `catch (HttpBadRequestException $e)`, `HttpNoAccessException`, `HttpNotFoundException` and `HttpServerErrorException` blocks can continue calling this closure. Their status mapping is 400, 403, 404 and 500 respectively. The closure's `$request` argument is retained so existing calls remain valid; the exception determines the error status.

`Request::error_response($e)` uses the exception's original request scope even after an explicit full reset or propagation through another module. Its exception context uses a weak map, so completed exceptions do not remain retained in a long-running process. It returns a `Response` and restores the caller's request state after invoking an error route. Error controllers receive the exception as an execution argument, as before. Existing callable routes use the regular request callable convention. Custom error handlers should return a `Response` with the intended status; their status is preserved.

If no module or application error route exists, the helper uses the HTTP exception's response or a generic server-error view. The additive `HttpException::to_response()` wrapper preserves application subclasses that implement the original protected `response()` method. Arbitrary exception codes are never interpreted as HTTP statuses. If an error route itself fails, the exception propagates to the application's outer handler; the helper does not recursively retry a failing error page.

Keep application-specific logging and exception-handler overrides. The helper does not log errors by itself. If an application chooses to catch all `Throwable` values and route generic failures through `_500_`, it should log the failure before calling the helper. Without that application change, generic uncaught failures continue through Fuel's normal `Errorhandler`. PHP shutdown failures use that handler too.

Application subclasses that override `Request::__construct()` should forward the new optional fourth `$error_routes` argument when they replace the core constructor. Global application routes still belong in the ordinary `Router` registry. Application code that read module overrides directly from `Router::$routes` should use `Request::error_response()` or, for inspection, `Request::active()->error_routes()`.

## Enable automatic problem responses

Set this in the application's configuration:

```php
'errors' => array(
    'problem_details' => array(
        'enabled' => true,
        'allow_wildcards' => false,
    ),
),
```

Automatic rendering requires both the configuration opt-in and a suitable HTTP `Accept` header. With the default negotiation policy:

| Accept header | Automatic problem response |
| --- | --- |
| `application/problem+json` | Yes |
| `application/json` | Yes; the response media type is still `application/problem+json` |
| `application/json;q=0.9, text/html;q=1` | No; HTML is preferred |
| `application/problem+json;q=0, application/json` | No; the explicit problem rejection wins |
| `application/json;q=0` | No |
| `*/*`, `application/*`, or a missing header | No |
| CLI execution, regardless of Accept | No |

Media types are case insensitive. Quality values must use valid HTTP q-value syntax and at most three decimal places. Invalid quality values are treated as zero. Contradictory duplicate media ranges use the lower quality. An explicit `application/problem+json` preference takes precedence over the generic JSON preference; HTML's quality is then compared with that choice. This is a conservative policy for these two response formats, rather than a general HTTP negotiation library.

`allow_wildcards => true` additionally permits wildcard or absent Accept headers. An explicit zero still rejects that representation. Keep this option false when generic browser or client requests should retain their existing response format.

When enabled and negotiated, the built-in HTTP exceptions, `Request::error_response()` and fatal `Errorhandler` responses use a problem object. The module HTML error route is bypassed for that representation. Existing exception classes that override `handle()` retain control of their own handler. Existing HTML rendering remains in use when the feature is disabled or negotiation does not select JSON.

### Redaction and response behavior

Automatic responses contain only `type`, a generic status title, and the numeric `status`. They do not contain the exception message, a stack trace, SQL, filesystem paths, request data or a debug HTML page, including in development mode. Generic failures use status 500. The JSON `status` and HTTP status agree.

Responses set:

```text
Content-Type: application/problem+json
Vary: Accept
Cache-Control: no-store
X-Content-Type-Options: nosniff
```

Fuel's existing profiler checks the response content type and does not append its HTML panel. Automatic exception handlers discard removable output buffers before sending a problem response, so partially rendered HTML is not mixed with JSON. As with any PHP response, output or headers already sent to the client cannot be retracted; application code should avoid flushing private or partial output before an error response is chosen. If a custom front controller sends a returned `Response`, it remains responsible for its own earlier output and buffering.

CLI exceptions keep console output and a nonzero process exit. Unhandled built-in HTTP exceptions now exit with code 1 in CLI instead of attempting to render an HTML error page.

## Return an explicit public problem from a controller

The builder is available even when automatic rendering is disabled. A controller selecting an API response explicitly can return:

```php
return Http_Problem::response(422, array(
    'type' => 'https://example.com/problems/validation',
    'title' => 'Validation failed',
    'detail' => 'Correct the highlighted fields and submit again.',
    'instance' => '/requests/public-reference',
    'errors' => array('email' => 'Enter a valid email address.'),
));
```

The caller supplies public-safe detail and extension fields. Do not pass an exception message, trace or an entire exception object into those fields. URI references must be nonempty strings without whitespace or control characters; callers must supply meaningful, valid references. A custom `type` should identify the documented problem type. If `type` is omitted, `about:blank` and the ordinary HTTP status title are used.

The builder accepts supported 400–599 statuses from Fuel's response status table, validates standard string members, rejects a conflicting `status` member and uses throwing JSON encoding. It does not silently return an empty body when members cannot be encoded. It does not select the response format or send the response on a controller's behalf.

## Verification

Dedicated regressions cover nested module A → B → A requests, normal module loading/unloading, application fallback, missing routes, constructor failures, request creation/start/finish callback failures, `Error` propagation, language restoration, error origin after a full reset, and independent verb-route matches. Problem tests cover Accept negotiation, disabled/default HTML behavior, status matching, redaction and explicit public members.

The transport fixture uses a real PHP HTTP server with the actual Fuel profiler and shutdown path. It checks the HTTP status, media type, `Vary`, JSON body and absence of buffered private HTML or profiler output. Separate PHP subprocesses verify CLI behavior and exit codes.
