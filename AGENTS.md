# Seablast - Maintainer guide

<a id="what-seablast-is"></a>

Instructions for agents maintaining `seablast/seablast`. For application work, use
[AGENT-STARTER-KIT.md](AGENT-STARTER-KIT.md).

## Companion Documentation

Read the relevant canonical contract before editing; update it when behavior changes.

| Topic                                                     | Canonical document                            |
| --------------------------------------------------------- | --------------------------------------------- |
| Public installation, configuration, routing and responses | [README.md](README.md)                        |
| Poseidon permissions, editing, reports and uploads        | [Administration](src/Admin/ADMINISTRATION.md) |
| Trust boundaries, sessions, CSRF, headers, deployment     | [SECURITY.md](SECURITY.md)                    |
| Application setup, integration, migration                 | [AGENT-STARTER-KIT.md](AGENT-STARTER-KIT.md)  |
| Component responsibilities and request flow               | [src/README.md](src/README.md)                |
| Maintainer constraints, pitfalls, validation              | This file                                     |

## Development Conventions

- Preserve comments; remove only solved TODOs, or translate comments to English.
- Sort PHP imports, properties, and methods alphabetically, ignoring case. Keep PHP
  lines within 120 characters. PHPCS runs in CI; no local PHPCS run is required.
- Preserve supported PHP/Latte versions in [composer.json](composer.json); PHP 7.2
  compatibility is still required.
- Reuse `SeablastConstant`, `AuthConstant`, and `I18nConstant` for existing settings.
  New application configuration keys must not use the framework's `SB` prefix.
- Keep unrelated worktree changes. Review changes for security implications.
- Add an English, present-tense verb-led entry at the end of the relevant
  `CHANGELOG.md` block. Update documentation at its canonical location and check
  the other guides for affected summaries; do not copy full reference sections.

## Repository Structure

```text
seablast/
|-- index.php, defineAppDir.php    bootstrap and application-root resolution
|-- src/                          MVC, configuration, request policies, DB adapters
|   |-- Apis/                     JSON endpoints
|   `-- Admin/                    bundled administration
|-- conf/                         defaults, analysis/tests, Phinx example
|-- views/                        bundled Latte templates
|-- assets/                       shared browser assets, including vendored ULS
|-- tests/                        PHPUnit, real HTTP fixtures, JS regressions
|-- .github/, blast.php           CI and development/deployment helpers
`-- cache/, log/                  runtime output; installed apps use their own
```

For a consuming project, use the [application tree](AGENT-STARTER-KIT.md#bootstrap-and-project-shape).

## Bootstrap and Request Lifecycle

Preserve the [bootstrap and controller ordering](src/README.md#request-flow), including
early rejection and maintenance exits. Two-argument controller construction resolves
its own request context; custom bootstraps must pass their validated snapshot as the
third argument. Validate cookie policy even for active sessions and bind logging
without requiring a session. Preserve SQL/HTTP panels across response modes.

## Configuration Layering

Preserve [configuration precedence and replacement/append semantics](README.md#configuration)
in `SeablastSetup`/`SeablastConfiguration`. Existing files must return callables.
Finish configuration before first security-policy access; neither object may be reused across requests.

## Runtime Values Added by Core

Do not preseed framework-owned request state: `SB_APP_ROOT_ABSOLUTE_URL`,
`SB_GET_ARGUMENT_ID`, `SB_GET_ARGUMENT_CODE`, `ERROR_HTTP_CODE`, `ERROR_MESSAGE`,
`USER_ID`, `USER_ROLE_ID`, `USER_GROUPS`, and `FLAG_USER_IS_AUTHENTICATED`.

## Route Contract

Reserve `/api/sb/` for framework APIs. Keep the [deprecated aliases](README.md#routing)
covered by the same default route tests.

Preserve [path normalization, fallbacks, session policy, and parameter validation](README.md#routing).
Keep integer syntax/range checks before casting; models still enforce domain ranges
and resource access. New mapping keys require public documentation, application guidance, and tests.

## Model Contract for Applications

Preserve the two-argument constructor and `knowledge(): stdClass` contract in
[SeablastModelInterface](src/SeablastModelInterface.php). A route without a model
starts with an empty object. The wrapper overwrites `csrfToken` with an active
session's `sb_json` token or null; never allocate state just to render a token.
See [Model](README.md#model) for response properties and status rules.

## Generic JSON API Contract

[GenericRestApiJsonModel](src/Apis/GenericRestApiJsonModel.php) requires
`REQUEST_METHOD`, checks real-input content type before reading, bounds real and
injected `JSON_INPUT` to 1 MiB before decoding, accepts only an object, and validates
`sb_json` CSRF. Nonscalar tokens must yield controlled 401 responses.
`JSON_INPUT` replaces the real body and bypasses its Content-Type and Content-Length
checks; the injected string still receives byte-size, shape, and CSRF checks.
Subclasses must stop after `parent::knowledge()` reports an error; see
[CSRF and JSON requirements](SECURITY.md#forms-json-apis-and-csrf) for HTTP codes and manual form validation.

## View and Template Contract

Preserve the [response contract](README.md#model) and
[relative template lookup and include-fallback behavior](README.md#view).
Overwrite `configuration` and `cspNonce` in `SeablastView`; do not combine response
modes or restore JSON-as-HTML diagnostics. Test custom working directories and inheritance.

### BlueprintWeb Expectations

Applications must define `SB_WEB_FORCE_ASSET_VERSION`; defaults do not supply it.
Direct layout renders also need `$configuration`, `$csrfToken` (possibly null),
and `SB_APP_ROOT_ABSOLUTE_URL`, which the normal controller populates.
Preserve the deprecated jQuery include before the bridge for legacy apps and optional i18n/ULS.
Keep core scripts independent of jQuery and use native DOM elements in browser components.
The JavaScript
`flags` array exposes only explicitly selected, enabled flags, not every flag.

### Template CDN Security

External scripts require SRI and `crossorigin="anonymous"`. Compute hashes from
raw response bytes at the exact URL. The Google CDN jQuery URL in the layout has
its own hash; a hash for `code.jquery.com` is not interchangeable.

### Vendored ULS Assets

Exclude [assets/uls](assets/uls/README.md) from automatic formatting/linting. Preserve
the local icon adaptation: `language.svg` uses `fill="currentColor"`; `.uls-trigger`
uses 24px left padding, its `.icon` aligns vertically, and `.icon svg` uses
`height: 1em; /* Match text size. */` instead of a background-image icon. <!-- if the necessary changes are not clear, see https://github.com/WorkOfStan/seablast/blob/6c750245bd31622c19a9614d57392a81b1fa7bf4/README.md and update this paragraph accordingly -->
Verify provenance before replacing assets; the documented [upstream comparison
baseline](https://github.com/wikimedia/jquery.uls/compare/077c71408284f446b626b656ce206e6ed3af705c...master)
is `077c71408284f446b626b656ce206e6ed3af705c`.

## Trusted Request Context and Session Policy

Use [SeablastRequestContext](src/SeablastRequestContext.php), never independently
interpret proxy headers for authorization or diagnostics. Public accessors are
`isHttps()`, `getClientIp(): ?string`, `isDebugAllowed()`, `getHost()`,
`getHostname()`, and `hasAllowedHosts()`. Host authority includes the port;
hostname excludes port and IPv6 brackets.

- Catch `InvalidRequestContextException` as generic HTTP 400 before output/session
  creation; do not reflect input. Configuration errors remain configuration exceptions.
- Require `HTTP_HOST`; neither `SERVER_NAME` nor forwarded hosts are fallbacks.
  Preserve rejection of ambiguous numeric IPs, user-info, lists, controls, invalid
  ports and host syntax. See [host policy](SECURITY.md#allowed-request-hosts).
- Exact normalized IPs only for proxy/debug lists. Trust only X-Forwarded-Proto and
  X-Forwarded-For from configured peers; external scheme overrides backend TLS.
  Reject controls, scheme lists, malformed/empty chains, proto over 32 bytes, and
  chains over 8192 bytes. An all-trusted chain yields null and no debug access.
- Empty `DEBUG_IP_LIST` denies diagnostics and maintenance bypass, even on localhost.
  Empty host allow-lists accept valid hosts and emit a static DEBUG reminder through
  the configured logger (or current Tracy logger for active sessions), before maintenance.
  Preserve severity filtering and never include the submitted Host in that reminder.
- `SeablastSessionCookie::apply()` must precede startup; active sessions are not
  restarted and issued cookies cannot be retroactively secured. Host-only defaults
  explicitly clear inherited PHP Domain. Keep the logical path free of SameSite suffixes.

See [proxy/cookie deployment requirements](SECURITY.md#reverse-proxies-and-session-cookies)
for trust boundaries, domain migration, and authentication-package cookie scope.

Todo PHP-7.2: When the minimum becomes PHP 7.3, remove the legacy path-suffix branch
in `SeablastSessionCookie::apply()` and legacy-version coverage in
`RequestContextHttpTest`; retain native cookie, maintenance, and regeneration tests.

### Conditional Session Startup

Preserve all [auto-session triggers](SECURITY.md#potentially-stateless-pages), not
just anonymous versus authenticated behavior. `Superglobals::cookieNames` retains
names with nonempty string values, never cookie secrets; its optional fifth
constructor argument supplies cookies and otherwise snapshots native cookies.
The controller's `setSessionStarter()` callback starts once, reapplies headers,
dispatches Tracy, synchronizes the snapshot, and resolves identity once.
`getIdentity()` also requests state; custom bootstraps must tolerate absent `$_SESSION`. Raw `$_SESSION` writes do not start persistence.

`requireSession()` needs the controller's bound starter (or an already active
session); it is not a standalone session initializer for configuration closures or isolated model tests.

`/api/sb/csrf` is an explicit GET bootstrap with `X-Seablast-CSRF: 1` and Fetch Metadata
checks, no prior token, and forced no-store. Never grant it permissive CORS.
The browser helper shares concurrent requests, rejects cross-origin bases/redirects,
and permits retry after failure. Without a CSRF token, `ErrorLogger` must write
diagnostics only to the browser's developer console.
Audit error-page and i18n overrides when adopting `auto`; do not weaken strict mode
or CSRF to avoid session allocation. Early application sessions defeat this optimization.

## Authentication and Authorization

Preserve [identity construction, role checks, and 401/403 behavior](README.md#authentication-and-authorisation),
identity-once resolution, runtime user fields, and user injection into DB logging.

## Database Contract

Preserve [lazy adapters, Phinx selection, and deprecated aliases](README.md#database-adapters),
write-query logging, SQL panels, and `setUser()` propagation to existing and future
adapters. `dbmsTablePrefix()` initializes PDO if needed. Bootstrap must annotate
PDO failures only if its adapter already exists; never initialize it to report
an exception from independent application persistence.

## Admin Contract

<a id="current-admin-behavior"></a>
<a id="color-field-security"></a>
<a id="important-admin-caveats"></a>

Preserve the [administration contract](src/Admin/ADMINISTRATION.md): table and column
checks together, role 1/2 inheritance, literal `id` row keys and updates, and
grant-based insert/delete controls with the default `/api/sb/table-row` route.
Enforce table, operation, editable-column and CSRF checks in the row API. Keep color values and filter options safe in
both Latte output and DOM construction; retain escaped invalid-value display.

Keep application report queries and routes downstream. Use [the shared menu and report contract](src/Admin/ADMINISTRATION.md#administration-menu-and-reports)
and test both ordinary tables and read-only reports with AdminReportTest and AdminRowsTest.
Preserve [upload-only fields](src/Admin/ADMINISTRATION.md#uploads-in-admin-cells) across the template and both JSON
write paths. Keep app processing outside the transaction and follow [rollback and orphan handling](SECURITY.md#admin-cell-uploads).
Keep the oversized multipart check before Tracy. Correlate upload diagnostics using X-Upload-Id.
Log the commit only after success and exclude response bodies, filenames, tokens and filter values.
Run `AdminUploadTest`, `AdminUploadTemplateTest` and `node tests/admin-upload.test.cjs` for these changes.

## Under Construction Mode

Preserve [maintenance access and early exit](SECURITY.md#maintenance-mode). Read
both application and bundled HTML as data, never execute it; replace the nonce placeholder in both.

## Browser Security Header Contract

Preserve one immutable policy per request, early-400 coverage, and reapplication
after sessions and before views. Keep unrelated headers/cookies/status unchanged.
`noStore = true` overrides global cache configuration. Nonce retrieval alone does
not apply headers; custom renderers must use the same policy for headers and HTML.
See [public policy settings](SECURITY.md#browser-security-headers) and
[template integration](AGENT-STARTER-KIT.md#browser-security-header-contract).
Report-only content restrictions do not close SEC-009; unconfigured host allow-lists
and partial route adoption likewise leave SEC-003/SEC-015 incompletely mitigated.

## Debugging and Logging

Use `Tracy\Debugger::log($message, Tracy\ILogger::ERROR)` (or another explicit
severity); the controller connects SeablastLogger through `PsrToTracyLoggerAdapter`.
Do not use `error_log()` where this logger is available or log secrets/full model
payloads. Model/view Tracy dumps require `SB_LOGGING_LEVEL >= 5`; diagnostic access
and retention still need protection. Banner creation and updates must render text,
not HTML. Public browser usage and limits: [reporting](SECURITY.md#browser-error-reporting).

### Client error ingestion invariants

`ApiErrorModel::beforeInput()` checks enablement, method, and rate limits before
body reading or CSRF. Keep its 16 KiB cap and disabled input diagnostics: rejection
must not recursively log/dump untrusted input. Only validated fields enter the
escaped, single-line `client_error` record (8 KiB including prefix). Preserve
`EXCEPTION`/`CRITICAL` as their distinct `ILogger` severities for all users.

`ClientErrorRateLimiter` hashes verified client IPs, sharing one unknown bucket.
Read/check/update/write under one nonblocking exclusive lock; bound state to 64 KiB.
Prune expired minute clients together; never evict active clients or reset allowances
on clock rollback. Contention/exhaustion returns 429, corrupt/unavailable storage 503.
Never unlink/replace the locked file during operation. These are per-server ingestion
limits, not general traffic or session-allocation protection.

## Current Realities and Non-Goals

TODO: Friendly-URL database resolution and redirector logic are unfinished in the
controller. Bundled templates are defaults, with some Czech strings and opinionated
navigation; do not describe them as a complete application or admin CRUD system.

## Change Checklist for Maintainers

Inspect `git status` first. Review affected bootstrap/context, configuration, route/auth,
model/view, template/assets, lazy DB/diagnostics, and admin boundaries. Update canonical
contracts, affected guide links/summaries, release notes, and behavior tests together.

## Testing and Local Development

PowerShell commands (do not modify Composer itself or run `self-update`):

```powershell
$env:COMPOSER_CACHE_DIR = "$PWD\.composer-cache"
php "C:\ProgramData\ComposerSetup\bin\composer.phar" install
php vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result
```

DB tests require `conf/phinx.local.php` and the `testing` environment; see
[conf/phinx.dist.php](conf/phinx.dist.php) and [CI](.github/workflows/polish-the-code.yml).
Use the PHP CLI for Blast on every platform. Keep application-specific settings in
the [Blast configuration](README.md#development-notes) so self-update can replace
the launcher. Run PHPStan setup and analysis, then clean up its packages:

```powershell
php blast.php phpstan
php blast.php phpstan-remove
```

- Run affected `node tests/*.test.cjs` scripts individually; rendered-template
  regressions also require PHP and Composer dependencies. CI runs all scripts.
- For documentation-only edits, inspect the diff, check links/anchors, and run
  `git diff --check`. State exactly which checks ran and any blockers.

| Affected contract                                              | Regression entry points in `tests/`                                                                                                              |
| -------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| Bootstrap, cookies, sessions, CSRF, headers, errors, route IDs | `RequestContextHttpTest.php`                                                                                                                     |
| Trust parsing                                                  | `SeablastRequestContextTest.php`, `SeablastRequestHostTest.php`                                                                                  |
| Header policy and templates                                    | `SecurityHeadersTest.php`, `TemplateSecurityTest.php`                                                                                            |
| JSON input, reporting limits/concurrency                       | `GenericRestApiJsonModelTest.php`, `ApiErrorModelTest.php`, `ClientErrorRateLimiterTest.php`                                                     |
| Browser contracts and administration                           | `AdminRowsTest.php`, `AdminColorSecurityTest.php`; `admin-rows`, `admin-color`, `banner-manager`, `csrf-token`, `error-logger` `.test.cjs` files |

## Documentation Policy

Use the [ownership table](#companion-documentation); link directly to canonical
sections instead of copying explanations. Preserve useful examples, edge cases,
legacy anchors, and unresolved TODOs; distinguish planned behavior from implementation.
