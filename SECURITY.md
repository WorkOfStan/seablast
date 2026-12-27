# Seablast Security Configuration

Shared reference for application developers and framework maintainers. Configure
these policies in the application's configuration closure; see
[configuration layering](README.md#configuration). Maintainers should also preserve
the implementation invariants and regression coverage in [AGENTS.md](AGENTS.md).

- [Allowed request hosts](#allowed-request-hosts)
- [Reverse proxies and session cookies](#reverse-proxies-and-session-cookies)
- [Potentially stateless pages](#potentially-stateless-pages)
- [Forms, JSON APIs, and CSRF](#forms-json-apis-and-csrf)
- [Browser security headers](#browser-security-headers)
- [Browser error reporting](#browser-error-reporting)
- [Deployment safeguards](#deployment-safeguards)
- [Maintenance mode](#maintenance-mode)

## Allowed request hosts

Configure the exact public hostnames or IP addresses that may serve the application:

```php
$SBConfig->setArrayString(SeablastConstant::SB_ALLOWED_HOSTS, [
    'app.example.com',
    'localhost',
    '192.168.1.10',
    'localhost:8080',
    '[::1]:8080',
]);
```

Use only entries needed in each environment to prevent forged Host headers from
controlling `SB_APP_ROOT_ABSOLUTE_URL` and downstream links.

| Entry          | Rules                                                                                                     |
| -------------- | --------------------------------------------------------------------------------------------------------- |
| Host authority | Hostname or IP, optionally with an explicit port; no URLs, CIDRs, or wildcards                            |
| DNS            | Case-insensitive ASCII/Punycode; no trailing dot                                                          |
| IPv6           | Brackets required; addresses are normalized                                                               |
| Port           | 1-65535, no leading zeros; exact match, so `localhost` allows neither `localhost:8080` nor `localhost:80` |

Before sessions, maintenance, or Tracy development mode, missing/malformed Host
values and nonmembers of a nonempty allow-list receive generic HTTP 400. Malformed
configuration raises a configuration exception. URLs use the normalized authority;
there is no canonical-origin redirect. Proxies must preserve an allowed public Host;
forwarded host/port headers are ignored. Reject duplicate Host fields at the web
server, before PHP's snapshot can hide them.

A missing/empty list accepts syntactically valid hosts and emits a static DEBUG
reminder through the configured logger (`SB_LOGGING_LEVEL` 5), without the submitted
Host. Populate the list to enforce membership; retain web-server host restrictions.

## Reverse proxies and session cookies

Direct deployments need no proxy configuration. Behind a proxy, configure exact IPs:

```php
$SBConfig
    ->setArrayString(SeablastConstant::SB_TRUSTED_PROXIES, ['192.0.2.10', '2001:db8::10'])
    ->setArrayString(SeablastConstant::DEBUG_IP_LIST, ['198.51.100.7'])
    ->setString(SeablastConstant::SB_SESSION_SET_COOKIE_PARAMS_SAMESITE, 'Lax')
    ->setString(SeablastConstant::SB_SESSION_SET_COOKIE_PARAMS_DOMAIN, '');
```

- At the public edge, discard client-supplied forwarding values. Set
  `X-Forwarded-Proto` to one external `http` or `https` value; sanitize `X-Forwarded-For`.
- Across multiple proxies, preserve that verified scheme and append the actual
  upstream peer to the IP chain. List every trusted hop by exact IPv4/IPv6, without CIDRs/wildcards.
- Keep `REMOTE_ADDR` as the transport peer; never rewrite it from forwarding headers.

### Proxy trust resolution

`SeablastRequestContext` resolves the external scheme and client:

```mermaid
flowchart TD
    Peer{"REMOTE_ADDR in SB_TRUSTED_PROXIES?"} -->|"No"| Direct["Ignore forwarding headers; use direct scheme and peer IP"]
    Peer -->|"Yes"| Metadata{"Valid X-Forwarded-Proto and X-Forwarded-For?"}
    Metadata -->|"No"| Reject["HTTP 400 before session creation"]
    Metadata -->|"Yes"| Forwarded["Use external scheme; scan IP chain from right to left"]
    Forwarded --> Client["First untrusted IP; null if all hops trusted"]
```

Only these two forwarding headers are supported; no header family is auto-detected.
Tracy development mode and maintenance bypass require an exact verified-client
match in `DEBUG_IP_LIST`. Empty lists, unknown clients, and all-trusted chains grant
neither, including localhost. Absolute URLs still follow the [Host policy](#allowed-request-hosts).

For direct local development/maintenance bypass, explicitly opt in:

```php
$SBConfig->setArrayString(SeablastConstant::DEBUG_IP_LIST, ['127.0.0.1', '::1']);
```

Behind proxies, put proxy IPs in `SB_TRUSTED_PROXIES` and developer client IPs in
`DEBUG_IP_LIST`. Allowing an unconfigured shared proxy (even localhost) exposes
diagnostics and maintenance access to every client using it.

### Session cookie policy

These rules also apply to maintenance responses:

| Attribute         | Default and constraints                                                                                                                                                                                                        |
| ----------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Secure / HttpOnly | Secure on verified HTTPS; always HttpOnly                                                                                                                                                                                      |
| SameSite          | `Lax`; explicit `Strict` or `None` supported; `None` on HTTP is a configuration error                                                                                                                                          |
| Domain            | Host-only by default. For trusted subdomain sharing, set a parent such as `example.com` matching the request hostname on a domain-label boundary. A leading dot is normalized away; IPs and single-label domains are rejected. |
| Path / lifetime   | Existing settings remain available; reject controls and semicolons in the logical path                                                                                                                                         |

When upgrading from Domain cookies, review subdomain sharing: old Domain and new
host-only cookies can coexist until expiry. Expire old cookies or rotate the session
name if needed. Authentication-package cookies have their own policy.
For early application sessions, apply policy before `session_start()`; the controller
validates configuration but cannot secure an already-issued cookie retroactively.

<!-- TODO remove in 0.3.x -->

PHP 7.2 uses an isolated SameSite compatibility path. The `TODO PHP-7.2` notes in
`SeablastSessionCookie` and `AGENTS.md` identify code/tests to simplify when support ends.

## Potentially stateless pages

Routes default to `'session' => 'required'`. Use `auto` for pages that can render
without anonymous session state:

```php
$SBConfig->setArrayArrayString(SeablastConstant::APP_MAPPING, '/', [
    'model' => '\App\Models\HomeModel',
    'template' => 'home',
    'session' => 'auto',
]);
```

### Session triggers

An `auto` route skips session startup, identity lookup, and CSRF generation only
when none of these triggers applies and the model does not request state:

| Trigger          | Start or resume state when...                                                                                                             |
| ---------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| Route protection | `roleIds` is nonempty                                                                                                                     |
| HTTP method      | Method is not GET/HEAD                                                                                                                    |
| Existing state   | Session is active or its ID is preset                                                                                                     |
| Diagnostics      | Verified client is allowed Tracy development mode                                                                                         |
| Cookie           | PHP session cookie or a name in `SB_SESSION_AUTO_COOKIE_NAMES` has a nonempty string value (extra defaults: `sbLanguage`, `sbRememberMe`) |

Other cookies, such as analytics, do not trigger state. Cookies never prove
authentication; identity validation and remember-me recovery remain the identity
manager/authentication package's responsibility. Unknown route session values are configuration errors.

For `SB_SESSION_AUTO_COOKIE_NAMES`, `setArrayString()` replaces extra names;
`addArrayString()` appends preference/authentication cookies. The PHP session cookie
is always checked, including custom `session_name()` values. Nonempty `sbLanguage` (bundled by I18n package)
triggers state even for the default language.

Call `$configuration->requireSession()` before accessing state or producing output:
it uses the prepared cookie policy, starts the session once, resolves identity, and
refreshes `Superglobals->session`. The wrapper supplies `csrfToken = null` without a
session, otherwise the `sb_json` token. Protected forms need `required` or an explicit
session request before model return; a plain login link needs neither.

### Token bootstrap on interaction

From a session-free page, obtain a token when the user acts, then submit it with the protected request:

```javascript
import { getCsrfToken } from "/vendor/seablast/seablast/assets/scripts/seablast.js";

// Inside the click/submit handler; use the application's base path for imports.
const token = await getCsrfToken(API_BASE, csrfToken);
// Submit the existing JSON payload with csrfToken: token.
```

The bridge exposes `window.getCsrfToken`; concurrent calls share one request.
The helper uses same-origin credentials with redirects disabled.

Apply the same access, CORS and proxy rules to each [deprecated API alias](README.md#routing)
and its canonical path. Route overrides apply to one path at a time.

| `GET /api/sb/csrf` requirement                          | Failure / behavior                                                |
| ------------------------------------------------------- | ----------------------------------------------------------------- |
| Method is GET                                           | Other methods: 405                                                |
| `X-Seablast-CSRF: 1`                                    | Missing/wrong value: 403                                          |
| `Sec-Fetch-Site` is `same-origin` or `none`, if present | Other values: 403; missing Fetch Metadata is tolerated            |
| Response caching / access                               | Always `Cache-Control: no-store`; never grant cross-origin access |

Model responses can force no-store with `noStore = true` even over global overrides.
Never cache personalized or token-bearing responses at the proxy/CDN.

Before opting in a route:

- Adapt forms and language selectors to obtain tokens on interaction, never on page
  load (which cancels the saving). Verify the installed i18n release/override obtains
  a token before language POSTs and marks the `/api/language` lookup route `auto`.
- To enable server reporting for future messages, set the logger instance's
  `csrfToken` property once the interaction supplies a token.

Default `/error` uses `auto`, including missing-route fallbacks. Audit error-page
overrides for session access/forms and use `required` where needed.

## Forms, JSON APIs, and CSRF

Protected JSON calls and form submissions must supply and validate `csrfToken`
using the `sb_json` token ID. Session-free pages receive null and must explicitly
[obtain state/token on interaction](#token-bootstrap-on-interaction). `/api/sb/csrf` is the
explicit bootstrap exception; do not grant it cross-origin access.

`GenericRestApiJsonModel` requires `REQUEST_METHOD` and validates:

| Input requirement                                    | Rejection                             |
| ---------------------------------------------------- | ------------------------------------- |
| `application/json` or a media type ending in `+json` | 415: missing/unsupported Content-Type |
| Body at most 1 MiB                                   | 413: excessive size                   |
| Valid JSON object                                    | 400: invalid JSON/shape               |
| Valid `sb_json` CSRF token                           | 401: missing/invalid token            |

Test-only `JSON_INPUT` replaces the body and bypasses Content-Type/Content-Length
checks, but retains byte-size, shape, and CSRF validation. Never configure it for
production requests. Subclasses may lower `JSON_INPUT_MAX_BYTES` (as `/api/sb/error` does);
call `parent::knowledge()` and stop on `httpCode >= 400`. Enforce HTTP methods
separately. Multipart/ordinary form models validate CSRF manually, without this parser.

JSON output always uses `application/json; charset=utf-8`, including in Tracy
development mode.
When upgrading, remove the obsolete `FLAG_DEBUG_JSON` / `SB:debug:json` configuration: JSON-as-HTML diagnostics have been removed without a compatibility alias.

### Admin cell uploads

The [Poseidon upload endpoint](src/Admin/ADMINISTRATION.md#uploads-in-admin-cells) requires an authenticated administrator
or editor, `sb_json` CSRF, table visibility, field edit permission and explicit handler registration.
Each grant covers every record in that table. The server checks the row ID and original reference
before processing. Configure one canonical table and column spelling across all grants and routes.
Audit any application-specific writes that could bypass the upload policy.

- PHP parses multipart bodies before the model runs. Bound request size, concurrency, time and
  temporary storage at the proxy, web server and PHP layers. Allow multipart overhead in
  `post_max_size`. The endpoint checks upload status, origin, nonzero actual size and `maxBytes()`.
- Prefer storage outside the web root. For storage inside the web root, block direct HTTP access
  and script execution in the upload directory. If you rely on Apache `.htaccess`, verify that the
  server honors the rules and that a direct request for a known test file returns 403 or 404.
  In either location, restrict filesystem write access to trusted processes.
- Treat filenames, browser MIME types and `accept()` as untrusted hints. The handler must validate
  actual content, bound processor time, memory and output, and avoid shell interpolation. Use fresh,
  exclusive names in private storage. Serve through authorized download routes with safe content headers.
- `store()` owns cleanup until it returns a unique reference. Throw `InvalidUploadException` for rejected
  content (422). Other processing failures return a generic 500. Never overwrite an old file or write the
  target row in a handler. Do not start a transaction on the framework connection.
- Seablast conditionally updates the matching row in a short InnoDB transaction and verifies the exact
  value before commit. A stale value gives 409. On definite failure `discard()` must remove only that
  attempt's new file. Seablast keeps prior files, including on replacement and row deletion.
  Applications opting into AdminUploadCommitHandlerInterface must verify storage boundaries and
  remaining references before retiring prior files. Row deletion does not invoke this callback.
  An interrupted request, cleanup error or uncertain commit can leave an orphan. Reconcile private
  storage against committed references after a grace period longer than any active upload. Never
  delete a potentially committed or shared file based only on a failed response.

## Browser security headers

Defaults cover anonymous HTML with CSRF tokens, JSON, redirects, maintenance, and
invalid-request responses. Static asset caching belongs to the web server; enable
HSTS only after reviewing deployment HTTPS and subdomains.

| Protection         | Default                                                    |
| ------------------ | ---------------------------------------------------------- |
| Framing (enforced) | `frame-ancestors 'self'` and `X-Frame-Options: SAMEORIGIN` |
| MIME sniffing      | `X-Content-Type-Options: nosniff`                          |
| Referrer           | `Referrer-Policy: strict-origin-when-cross-origin`         |
| Dynamic caching    | `Cache-Control: no-store`                                  |

Content restrictions default to **report-only**: scripts/styles are not blocked.
Defaults allow same-origin resources, nonce-authorized inline scripts/styles, exact
bundled jQuery/WebHotkeys CDN paths, Google Fonts CSS `/css2`, and `fonts.gstatic.com`
(font paths vary by font/browser). They prohibit objects and restrict base URLs to
same-origin, without `unsafe-inline` or `unsafe-eval`.

Seablast applies these defaults automatically. Configure only the settings your
application needs to change. If browser code calls multiple external APIs, list
each API origin as a separate string in the same `connect-src` array. Include
`'self'` for requests to the application's own origin.

```php
$SBConfig->setArrayArrayString(SeablastConstant::SB_CSP_DIRECTIVES, 'connect-src', [
    "'self'",
    'https://api.example.com',
    'https://api2.example.com',
]);
```

`SB_CSP_DIRECTIVES` overrides individual default directives with lists of separate
source tokens; other defaults remain. Nonces are generated automatically for
`script-src` and `style-src` unless that directive is exactly `["'none'"]`.
Do not configure fixed nonces. `frame-ancestors` and reporting are managed by their
separate settings. Invalid modes, control characters, and directive separators
inside tokens are rejected before headers are applied.

For requests allowed to use Tracy development mode, Seablast adds `data:` to
`img-src` after merging CSP settings so Tracy can load its embedded image. If
`img-src` is absent, its sources come from the effective `default-src`. An explicit
`img-src 'none'` still blocks images.

### CSP modes and framing

`SB_CSP_MODE` accepts `report-only` (report violations), `enforce` (block violations),
or `off` (disable content restrictions). All modes retain framing, MIME, referrer,
and cache protection. Configure framing separately:

| `SB_FRAME_ANCESTORS`                             | Embedding allowed | `X-Frame-Options` |
| ------------------------------------------------ | ----------------- | ----------------- |
| `["'none'"]`                                     | None              | `DENY`            |
| `["'self'"]`                                     | Same origin       | `SAMEORIGIN`      |
| Explicit HTTP/HTTPS origins, optionally `'self'` | Listed origins    | Omitted           |

`SB_CSP_REPORT_URI` accepts an existing local path (e.g. `/csp-report`) or HTTPS URL
with a path for `report-uri`. No collector is bundled; protect/rate-limit yours and
account for sensitive report URLs. Without a destination, inspect browser-console
violations. Review templates, auth/i18n, third-party assets, and Tracy before `enforce`.
CSP never replaces escaping or Host validation.

### Nonces and custom renderers

The view supplies a framework-owned `cspNonce`. Application templates should use
`<script nonce="{$cspNonce}">` and `<style nonce="{$cspNonce}">` for intentional inline
blocks. Move inline event handlers to listeners and style attributes to style sheets
or validated DOM style properties. Bundled admin colors use validated
`data-admin-color` attributes. Upgrade overridden admin/layout templates and bump
your application's `SB_WEB_FORCE_ASSET_VERSION` when deploying changed assets.

For custom bootstraps/renderers:

1. Finish configuration before `SeablastConfiguration::securityHeaders()` first creates
   its immutable `SeablastSecurityHeaders`. Never reuse the configuration across requests,
   including in long-running workers.
2. Resolve the request context and call `securityHeaders($requestContext)->apply()`
   before output, then reapply the same policy after session startup. Apply the base
   policy with `securityHeaders()->apply()` before sending an invalid-context response.
   Core handles these steps automatically.
3. Render the same policy's nonce from `getNonce()`; `getHeaders()` exposes its
   validated header map. Nonce retrieval alone does not apply headers.

Maintenance HTML (bundled or application-provided) supports
`<style nonce="__SEABLAST_CSP_NONCE__">` and the same attribute on intentional inline
scripts. After reading the file, the controller replaces the placeholder with the
HTML-escaped response nonce; bundled maintenance CSS stays inline.

### Header ownership and caching

Core owns these PHP header names and preserves unrelated headers/cookies.
Web-server/proxy CSP policies intersect with application CSP; coordinate them,
since application settings cannot relax stricter server policies. `SB_CACHE_CONTROL`
affects every dynamic response in that configuration; never publicly cache personalized
or token-bearing pages. PHP may retain stricter session-generated `Expires`/`Pragma` headers.

## Browser error reporting

`BannerManager.addBanner(message, type)` and `changeBanner(banner, message, type)`
display messages as plain text. HTML markup is displayed literally, including
when a banner shows an error returned by a server.

`assets/scripts/seablast.js` exports `ErrorLogger`. Create an instance with
`new ErrorLogger(csrfToken, apiBase)`. Each call to `log(message, severity)`
writes the message and its severity (default `error`) to the browser's developer
console. Without a CSRF token, the logger skips the POST to `/api/sb/error` and
does not queue the message for later. With a token, it can also send the report
through a same-origin Fetch request that rejects redirects.

### Report format

| JSON field  | Contract                                                                                                                                               |
| ----------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `csrfToken` | Required valid session-bound `sb_json` token                                                                                                           |
| `message`   | Required nonempty string; at most 4,096 UTF-8 bytes                                                                                                    |
| `page`      | Optional string; at most 2,048 UTF-8 bytes                                                                                                             |
| `order`     | Optional integer, 1-2,147,483,647                                                                                                                      |
| `severity`  | Optional string: case-insensitive `DEBUG`, `INFO`, `WARNING`, `ERROR` (default), `EXCEPTION`, or `CRITICAL`; each retains its matching server severity |

Reports are escaped single-line JSON prefixed by `client_error`. Limits: 16 KiB
request body, 8 KiB escaped log record including prefix. Never include secrets.

### Enablement, rate limits, and storage

Reporting remains enabled by default and accepts anonymous visitors with a valid
session-bound CSRF token. To disable ingestion in your application configuration:

```php
$SBConfig->flag->deactivate(SeablastConstant::FLAG_CLIENT_ERROR_LOGGING);
```

Limits count POST attempts, including invalid input; configure positive integers:

| Setting                             | Default                        |
| ----------------------------------- | ------------------------------ |
| `SB_CLIENT_ERROR_CLIENT_PER_MINUTE` | 20 per client per minute       |
| `SB_CLIENT_ERROR_APP_PER_MINUTE`    | 100 per application per minute |
| `SB_CLIENT_ERROR_APP_PER_HOUR`      | 1,000 per application per hour |

Verified client IPs identify allowances: visitors sharing an address share its
allowance; changing sessions does not reset it.

Counters are shared by PHP workers per server; servers have independent allowances.
Fixed windows permit boundary bursts. The bounded state file defaults to the system
temporary directory, named by a hash of the canonical app directory. Override with
an absolute local `SB_CLIENT_ERROR_RATE_LIMIT_FILE` path. Storage requirements:

- Existing parent directory, writable by PHP and protected from other users, outside
  the public web tree; private POSIX file permissions or suitable Windows directory ACLs.
- Local filesystem/PHP deployment with reliable locking. Never delete the file during
  operation: deletion resets limits.

### Responses and client behavior

| HTTP | Meaning / client behavior                                                                               |
| ---- | ------------------------------------------------------------------------------------------------------- |
| 200  | Report accepted                                                                                         |
| 400  | Malformed data                                                                                          |
| 401  | Invalid CSRF                                                                                            |
| 403  | Ingestion disabled; stop sending from this `ErrorLogger` instance                                       |
| 405  | Non-POST method                                                                                         |
| 413  | Field, body, or escaped-record size limit exceeded                                                      |
| 415  | Unsupported Content-Type                                                                                |
| 429  | Rate limited; pause sending until `Retry-After` expires                                                 |
| 503  | Counter storage unavailable/corrupt; repair corrupt files with ingestion disabled, never silently reset |

During a pause or after 403, console diagnostics continue without repeated banners.
Paused reports are neither queued nor retried; other failures retain existing browser handling.

## Deployment safeguards

- Route application URLs to `vendor/seablast/seablast/index.php`; keep the required
  front controller and browser assets reachable.
- Block direct web access to `conf/`, `src/`, `views/`, `tests/`, `cache/`, `log/`,
  private storage, Markdown, configuration, shell/CI files, Composer/PHPUnit files,
  dotfiles, and local metadata.
- Treat request data as untrusted. Validate identifiers and resource authorization,
  use prepared statements, and do not derive redirects directly from request input.
- For private downloads, reject failed `realpath()` resolution and enforce containment
  within the resolved storage root on a directory boundary before streaming.
  See the [upload/download integration pattern](AGENT-STARTER-KIT.md#uploads-and-downloads).
- Never log secrets or complete model payloads. Protect logs and diagnostic output
  with appropriate access and retention controls; level 5 model/view Tracy dumps
  can contain tokens and other sensitive data.
- Keep web-server/proxy host and traffic restrictions, session storage cleanup, and
  private filesystem permissions in place. Conditional sessions and client-error
  limits do not protect every route or replace deployment-level traffic controls.

## Maintenance mode

Inactive `FLAG_WEB_RUNNING` serves `APP_DIR/under-construction.html` (or the bundled
fallback) and exits. Only verified clients in `DEBUG_IP_LIST` bypass maintenance.
This happens before route selection and retains session startup even for routes
configured as `auto`. The file is read as static HTML, never executed as PHP; use
the [maintenance nonce placeholder](#nonces-and-custom-renderers) for inline styles/scripts.
