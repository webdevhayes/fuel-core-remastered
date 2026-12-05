# Session-bound CSRF protection

The remastered core offers an opt-in `session` CSRF mode. Existing applications keep the `legacy` mode and existing token format until they migrate. The stronger mode signs a token for one authentication session, accepts it from a request body or a named header, and never trusts a matching CSRF cookie as proof of authenticity.

This follows the session binding and authenticated-token principles in the [OWASP CSRF Prevention Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html). CSRF protection does not replace authentication, authorization, input validation or output escaping. An application with same-origin script execution under an attacker's control can expose tokens and act as the user.

## Enable it in an existing application

Provision a separate random signing secret in the application's secret store. For example, `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'` produces a 64-character value suitable for the configuration below. Every application worker must receive the same value. Do not generate a new secret on each request, commit it, use `token_salt` as a substitute, or log it.

In `app/config/config.php`, merge these settings into the existing security configuration:

```php
'security' => array(
    'csrf_mode' => 'session',
    'csrf_autoload' => true,
    'csrf_auto_token' => true,
    'csrf_keys' => array('current' => getenv('FUEL_CSRF_KEY_CURRENT')),
    'csrf_key_id' => 'current',
    'csrf_token_ttl' => 7200,
    'csrf_token_header' => 'X-CSRF-Token',
    // Retain the application's existing filters and other security settings.
),
```

Keep session cookies encrypted and HttpOnly, using the existing application cryptographic key configuration. In `app/config/session.php`:

```php
'encrypt_cookie' => true,
'cookie_http_only' => true,
'cookie_same_site' => 'Lax',
```

Use the application's HTTPS-only cookie setting in production (`cookie.secure = true`). Select the appropriate SameSite policy for the application's navigation and identity-provider flows. Keep session cookies host-only unless a reviewed cross-subdomain design requires otherwise.

Session mode rejects unencrypted session cookies **before decoding them** and only accepts session credentials from the session cookie. The legacy URL, form-field and `Session-Id` header session-transport fallbacks are disabled in this mode for all Fuel session instances. Migrate clients that used these fallbacks to a separately authenticated API. The default session is used unless `security.csrf_session` names an already-created session instance by its cookie name; named instances must exist before automatic checking runs. Select the session that actually holds authentication. Built-in Simpleauth and Ormauth use the default session, so leave `csrf_session` unset/null with those drivers. Custom authentication using a named session must rotate or destroy that same named instance at its authentication boundaries; rotating a different session does not revoke its tokens.

First test the form and API changes together in staging. Existing legacy CSRF tokens will fail once session mode is enabled, so users should refresh forms. Keep legacy and session-mode workers from serving the same application during a rolling migration. The Composer package remains experimental; this feature does not establish complete companion-package or application compatibility.

## Request and response behavior

`csrf_autoload` remains an explicit opt-in. With it enabled in session mode, every method other than GET, HEAD and OPTIONS requires a token unless an independently verified exemption applies. POST, PUT, PATCH and DELETE JSON or AJAX requests receive the same protection as forms. The legacy `csrf_autoload_methods` setting cannot narrow this coverage. An unsafe transport method cannot be hidden by a safe `X-HTTP-Method-Override`; exemptions require the transport and effective method to agree. GET, HEAD and OPTIONS handlers must not perform state changes.

The existing `Security::check_token($value)` and `Security::fetch_token()` APIs remain available. `Security::check_request()` applies the method and exemption policy and returns a boolean; use it if integrating checks explicitly instead of through automatic initialization. Authentication/verification exceptions propagate rather than becoming successful exemptions.

Token input precedence is the configured header, then the effective method's form body, then the JSON body. A present malformed header or form token fails validation; it is not rescued by a different token in a lower-priority source. URL query tokens and CSRF-cookie values are never accepted in session mode. The token is a versioned string up to 256 bytes; remove application-side assumptions that a token is always the legacy 128-character hexadecimal string.

`Form::open()` and existing hidden-field helpers use the same token name. For a JSON API, expose the token in an authenticated same-origin response and send it with requests:

```php
// In an application endpoint with the intended authentication policy:
$response = Response::forge(json_encode(
    array('csrf_token' => Security::fetch_token()),
    JSON_THROW_ON_ERROR
));
$response->set_header('Content-Type', 'application/json');
$response->set_header('Cache-Control', 'private, no-store');
$response->set_header('Vary', 'Cookie');
return $response;
```

```javascript
await fetch('/account/preferences', {
  method: 'PATCH',
  credentials: 'same-origin',
  headers: {
    'Content-Type': 'application/json',
    'X-CSRF-Token': csrfToken
  },
  body: JSON.stringify({ locale: 'en-GB' })
});
```

Do not put token responses or token-bearing HTML in a shared cache, expose them through JSONP, or grant credentialed cross-origin reads to untrusted origins. Tokens are not authentication credentials. `Security::js_fetch_token()` and `js_set_token()` deliver a token explicitly inside their generated script in session mode; they no longer read `document.cookie`. Existing CSP policies for inline script still apply. Authentication cookies stay HttpOnly.

Automatic validation retains existing error handling: `csrf_bad_request_on_fail = true` throws `HttpBadRequestException`; otherwise it throws `SecurityException`. Applications can map those exceptions to their existing error response. The HTTP regression fixture uses a generic 403 JSON response; it is a test application policy, not a new global response default.

## Session changes, concurrency and expiration

Tokens contain a version, key ID, issue time, random nonce and HMAC-SHA-256. The HMAC includes the session cookie name and a session binding; the session ID and binding are not transmitted inside the token. Comparisons use `hash_equals()`. Malformed versions, overlong tokens, future issue times, unknown keys and expired tokens fail closed. Unknown mode names and invalid signing configuration raise configuration errors instead of silently returning to legacy behavior.

The binding lives in the reserved `__fuel_csrf_binding` session-data field, which existing session drivers already serialize. Database-backed sessions need no new table column. Do not expose, edit or delete this reserved field as application data. Sessions created before this feature derive their initial binding deterministically from their existing random session ID, so simultaneous first reads agree. The application signing secret is still required to make a valid token.

Routine timed session-ID rotation preserves the binding. Explicit `Session::rotate()` or `$session->rotate(true)` creates a new binding and invalidates old tokens for the resulting session. Destroying a session and starting a new one also changes its binding. Re-fetch a token after login, logout, impersonation, privilege changes or other authentication boundaries.

Existing Simpleauth and Ormauth login behavior should be reviewed when upgrading the companion package. In particular, custom logout handlers that only delete authentication variables must additionally destroy the session or force rotation:

```php
// After the application's successful logout/identity-change operation:
Session::rotate();
$newToken = Security::fetch_token();
```

Call rotation only after successfully validating the incoming request. Applications that destroy sessions should start the next session before requesting its token.

Session mode deliberately does not invalidate a token after every successful request. Tokens from several tabs and simultaneous requests remain valid for their session and lifetime. `Security::set_token(true)` issues another token without revoking others; `csrf_rotate` retains its legacy meaning only in legacy mode. Use explicit session rotation to revoke tokens for the new session context.

Requests sent before the browser stores its first session cookie establish separate sessions. Obtain the initial token/session pair before issuing parallel unsafe requests. When competing initial responses create different sessions, use a token issued for the cookie the browser actually retained. The cross-session HTTP regression explicitly rejects the other pair.

The token lifetime must be an integer from 1 to 86,400 seconds, defaulting to two hours. At the lifetime boundary the token is invalid. Session expiry remains governed by the session driver and can invalidate a token sooner. Application clocks must agree. A long-lived page should obtain a fresh token after expiry rather than blindly retrying a rejected mutation.

This does not add transaction-wide locking to legacy session stores. A request that already loaded an old session snapshot can still be in flight when logout or forced rotation occurs. Applications needing strict revocation across such requests need server-side authentication-version checks and appropriate session locking. Cookie-only session storage also cannot revoke a captured old encrypted cookie on the server; use a server-side session/authentication store where immediate revocation is required. The tested concurrency claim is that ordinary overlapping requests do not invalidate one another's CSRF tokens, not that every legacy session backend now offers linearizable logout.

## Signing-key rotation

The keyring supports 1–8 named secrets. Key IDs must begin with a letter and contain at most 32 letters, digits, underscores or hyphens. Each secret must contain 32–1,024 bytes; use cryptographically generated material, not a human password.

To rotate without immediately invalidating active forms, deploy the new key alongside the old key to all workers, change `csrf_key_id` to the new ID, retain the old key for at least the maximum remaining token lifetime, then remove it. New responses use the active key; retained keys only validate already-issued tokens within the configured lifetime. Removing a key invalidates its tokens immediately. In an incident, remove the compromised key and have users obtain fresh tokens. Keep the separate session-encryption key policy under review as well.

Replace the complete `csrf_keys` array when changing it at runtime. The inherited Config class caches dot-key lookups, so mutating only a nested member of an already-read keyring is not a supported live-rotation mechanism. Configuration deployment/reload is the usual rotation boundary.

## Explicit independently authenticated endpoints

Exemptions are exact method/URI policies, not wildcard routes or content-type exceptions. The URI is `Input::uri()` with leading slashes removed, excludes the query string, and otherwise must match exactly. Configure one uppercase method per policy. Every matching policy must have a callable verifier, and the verifier must return the literal boolean `true` **after** authenticating this request independently of session cookies. A false or truthy non-boolean result rejects the request even if it also contains a valid CSRF token. Duplicate method/URI pairs are rejected as ambiguous.

For a signed webhook, the verifier should validate the provider's signature over the unchanged raw body, its timestamp/replay rules and any required endpoint identity. For a bearer-only endpoint, it must validate the bearer credential and ensure the endpoint does not fall back to cookie authentication. For example, an application's existing webhook verifier can be wired in without duplicating its protocol:

```php
'csrf_exemptions' => array(
    array(
        'method' => 'POST',
        'uri' => 'webhooks/provider',
        'verify' => static function () {
            return App_WebhookVerifier::verify(
                Input::headers(),
                Input::raw()
            ) === true;
        },
    ),
),
```

`App_WebhookVerifier` is application code implementing the provider's complete protocol. Merely checking that a signature or Authorization header exists is insufficient. Keep the verifier side-effect free until authentication succeeds; automatic checks run during framework initialization before controller dispatch.

## Verification

Run `php vendor/bin/phpunit -c phpunit.remaster.xml --filter 'SessionCsrf|SecurityTest'` with the normal development dependencies. The tests use temporary application/session directories, synthetic signing and encryption keys, local HTTP only, and no real accounts or data.

Coverage includes the production Fuel bootstrap with real file and encrypted-cookie sessions, HttpOnly cookies, POST/PUT/PATCH/DELETE JSON and AJAX, headers and forms, query rejection, cross-session rejection, URL/header session-fixation rejection, first issuance, two tabs, routine rotation, forced login rotation, logout/new session, session expiry, signature-verified endpoint policy and two concurrent file-session processes. Deterministic tests cover token expiry, key rotation/removal, malformed inputs/configuration, tampering, explicit rotation, simultaneous first reads of legacy session payloads and method-override coverage. Legacy CSRF and generated JavaScript tests remain in place.

Real Redis, Memcached and database **session** lifecycle/concurrency behavior is not established by these tests. Their existing serialized payload supports the binding field, but each production session driver and application's authentication flow still needs acceptance testing.
