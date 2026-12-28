# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### `Added` for new features

### `Changed` for changes in existing functionality

### `Deprecated` for soon-to-be removed features

### `Removed` for now removed features

### `Fixed` for any bugfixes

### `Security` in case of vulnerabilities

## [0.2.26] - 2026-12-28

feat: Check Poseidon upload sizes before transfer

### Added

- Check Poseidon upload sizes before transfer and correlate client failures with server processing and commits.
  - Skip loading upload limits during bootstrap unless a POST request could target the table upload endpoint.

## [0.2.25] - 2026-12-28

feat: Upgrade admin shortcuts to WebHotkeys 2.0.0

### Changed

- Upgrade admin shortcuts to WebHotkeys 2.0.0 and match the default CSP and integrity hash to the new jsDelivr URL.

## [0.2.24] - 2026-12-28

feat(admin): Add Poseidon Boolean controls, opt-in Poseidon file uploads

### Added

- Add native Poseidon Boolean controls and an opt-in JSON endpoint for inserting and deleting permitted rows.
- Add opt-in Poseidon file uploads with per-column application handlers, conflict checks and in-place updates.
- Support optional application cleanup after a confirmed Poseidon upload commit.
- Include the exception source file and line in admin upload error logs.
- Log fixed reasons for upload size, validation, processing and database failures without exposing exception messages.
- Add configurable Poseidon navigation and read-only application reports.

### Changed

- Register `/api/sb/table-row` by default so existing admin insert and delete grants enable row writes.
- Place Insert in the sticky read-only ID cell and center Boolean checkboxes with a larger click target.
- docs: Clarify how administrators can override inherited read-only and editable column lists independently.
- Move bundled API calls to `/api/sb/` and register uploads at `/api/sb/table-upload`.
- Consolidate Poseidon guidance on row validation, user reports and upload deployment into the main guides.
- Move the /user-pages menu entry to application configuration.
- Move inline admin styles to the versioned `assets/styles/admin.css` style sheet.
- Replace jQuery with native browser APIs for Poseidon, error reporting, banners, social login and mobile navigation.
- Move the Poseidon administration reference to [src/Admin/ADMINISTRATION.md](src/Admin/ADMINISTRATION.md).

### Deprecated

- Deprecate `/api/csrf`, `/api/error` and `/api/poseidon` in favor of `/api/sb/csrf`, `/api/sb/error` and `/api/sb/poseidon`. Keep the old paths as direct aliases.
- Deprecate AdminUserPagesModel and ADMIN_DROP_AUDIO_FIELDS for removal in 0.3.0.
- Deprecate relying on BlueprintWeb's jQuery include in application scripts. Keep it for legacy apps and optional ULS.

### Fixed

- Open the inline editor on the editable cell when a user clicks a child element.
- Resolve table and column grants independently when only one list exists for a role.
- Let insert inputs fit their columns so short fields leave more space for long text.

### Security

- Allow Phinx dependency resolution on PHP 7.4 for `PKSA-wnqp-rjrq-sm8c` until a patched CakePHP 4 release is available.

## [0.2.23] - 2026-12-17

feat: Make admin table row limit configurable

### Added

- Allow applications to configure the maximum number of admin table rows, defaulting to 250.

## [0.2.22] - 2026-12-12

feat(sendAuthToken): Expose parsed social-login failures

### Added

- Expose parsed social-login failures through the optional `sendAuthToken` callback `onFailure`.

## [0.2.21] - 2026-12-05

feat: Add `FLAG_LOG_REVERSE_DNS` to let applications disable hostname lookups

### Added

- ci(blast.php): Allow applications to disable Phinx setup and migrations in Blast with `use_phinx`.
- Add `FLAG_LOG_REVERSE_DNS` to let applications disable hostname lookups in server logs with `seablast/logger` 2.0.8 or later. Keep lookups enabled by default.
- ci(blast.php): Retry a failed Composer install, update or require once on Windows when Composer reports it could not delete a file.
- ci(blast.php): Add additional patterns for files to be cleaned up.

### Security

- Allow Tracy's embedded debug bar image in CSP for verified debug requests while honoring explicit `img-src 'none'`.

## [0.2.20] - 2026-11-29

fix: fix XSS, introduce Content Security Policy, conditional sessions

### Changed

- Clarify that BlueprintWeb.latte exposes only explicitly selected, enabled flag names in its JavaScript flags array.
- Run all tests/*.test.cjs regressions in the javascript-tests CI job with Node.js 24, PHP 8.4, and Composer dependencies for rendered-template coverage.
- Read the application's optional `APP_DIR/under-construction.html` override as HTML and replace `__SEABLAST_CSP_NONCE__` with the response nonce to support inline styles and scripts.
- Send Host before X-Forwarded-Host in HTTP tests to prevent PHP 7.2 from adding a duplicate Host header.
- style: accept README and TODO
- docs: Explain the template CSP nonce fallback and custom-renderer requirements in the agent starter kit.
- Use automatic sessions for the default `/error` route so anonymous GET/HEAD error responses can avoid session allocation.
- Reorganize the README and companion guides around installing Seablast in a Composer project, building an application, understanding the framework, and maintaining it. Preserve existing section links.
- Explain how the controller selects a route and can switch models before construction, how roles control route access, and how model results produce HTML, JSON, or a redirect.
- Clarify template lookup, admin table and column permissions, Phinx configuration, and how Seablast reports PDO errors from application-managed connections.
- Collect security and deployment guidance in `SECURITY.md`, including proxy trust, conditional sessions, browser security headers, and how `ErrorLogger` handles messages without a CSRF token.
- Run Blast with `php blast.php` on Linux, macOS, and Windows (PowerShell or CMD) using the existing PHP CLI. Keep the same commands for setup, Composer, migrations, testing, and self-update as previously used for `blast.sh`.
- Configure application-specific Blast settings in `conf/blast.conf.php`. Use `directories` for paths previously set in `DEFAULT_PATHS`.

### Deprecated

- Deprecate `blast.sh`. The temporary Bash wrapper copies `blast.php` from the installed Seablast package when it differs, copies the packaged configuration if the application has none, and forwards all arguments and the exit code.

### Fixed

- feat(SeablastController): Enforce strict decimal integer validation for route `id` parameters

### Security

- fix(overlay.js): Fix stored XSS in admin color fields with strict six-digit hex validation, escaped rendering, and safe filter option construction.
- fix(seablast.js): Fix DOM XSS in banner messages by rendering message text and the close-button glyph with textContent.
- Add configurable browser security headers with enforced same-origin framing and no-store, report-only nonce-based CSP, and CSP-compatible bundled templates (content enforcement remains pending).
- Keep bundled maintenance CSS inline with a response nonce placeholder instead of an external style sheet and URL rewriting.
- Remove the JSON-as-HTML debugging mode and always send JSON Content-Type, including in Tracy development mode; remove obsolete flag configuration from applications when upgrading.
- Validate request Host syntax and enforce the SB_ALLOWED_HOSTS arrayString allow-list before sessions and debug output; log only a DEBUG configuration reminder when the list is missing or empty.
- Add opt-in conditional sessions with `session => auto`, explicit session and CSRF bootstrap helpers, and preserved authentication, preference-cookie, and authorized Tracy behavior; keep token-free browser diagnostics local to reduce unnecessary session allocation.

## [0.2.19] - 2026-10-17

fix!: Restrict debug logging and preserve independent PDO errors

### Added

- Add `SeablastConfiguration::addArrayArrayString()` to merge strings into an existing property/key entry.
- Add `SeablastConfiguration::addArrayString()` to append strings or initialize a missing property, and document replacement versus additive configuration methods.

### Changed

- docs: Clarify that `ADMIN_BOOLEAN_FIELDS` exposes automatically detected runtime metadata rather than a manual configuration option.
- docs: Clarify that application agents should reuse existing configuration constants for the same settings.
- ci(blast.sh): Run PHPUnit after testing migrations and before development migrations so test failures stop development migrations.
- ci: bump Seablast Actions to v0.2.12, hence bump super-linter to v9.0.0
- Sort PHP imports, class constants, properties, and methods alphabetically, ignoring case and keeping constructors first.

### Fixed

- Preserve independent PDO exceptions without initializing Seablast's lazy PDO adapter while rendering diagnostics.
- Read the view debug-dump logging level through the model configuration accessor.
- Read the controller debug-dump logging level through the initialized model configuration accessor.
- fix(ClientErrorRateLimiter): Use the expected byte count when truncating client error counter files for PHPStan 1.12 and 2.3 compatibility.

### Security

- Temporarily allow `GHSA-vjqc-q4mp-2rvf` / `CVE-2026-79752` for `cakephp/database` to retain PHP 7.3 compatibility.
  - The vulnerability affects several `FunctionsBuilder` methods when user-controlled values are passed to SQL function parameters.
  - This exception should be removed once CakePHP provides a patched release compatible with PHP 7.3, or when PHP is upgraded to a version supported by the currently patched CakePHP releases.
- Prevent model data from being copied into debug logs with different access and retention rules.
- Record disabled model and view parameter logging; keep SQL logging and remaining sensitive debug dumps open.
- Disable complete view parameter logging, including the injected CSRF token, and gate model and parameter Tracy dumps on `SB_LOGGING_LEVEL >= 5`.
- fix!: Require an explicit `DEBUG_IP_LIST` match for Tracy development mode and maintenance bypass, **including localhost (i.e. `127.0.0.1` or `::1`)**.

## [0.2.18] - 2026-09-13

feat: Unify trusted-proxy HTTPS and client-IP resolution

### Changed

- ci(blast.sh): Run testing database migrations before development migrations so failures stop assembly before updating the development database.
- ci(blast.sh): Simplify cURL detection, self-update checks, and command dispatch in `blast.sh` while preserving existing behavior.
- docs: Align the source runtime overview and Mermaid diagram with request-context validation, session policy, maintenance, and response handling.
- Recommend SeablastLogger through `Debugger::log()` with explicit severity instead of `error_log()` where possible in both agent guides.
- Document frontend logging through `ErrorLogger` exported by `assets/scripts/seablast.js` in both agent guides.
- Simplify the Seablast Logic Overview into an application-facing MVC guide while retaining current request and response behavior.

### Security

- Unify trusted-proxy HTTPS and client-IP resolution for debug access, maintenance bypass, and secure host-only SameSite session cookies while preserving PHP 7.2 support.
- Bound browser error reports with validated escaped fields, capped severity, configurable per-client and application rate limits, and browser cooldown handling while keeping reporting enabled by default.

## [0.2.17.5] - 2026-06-28

feat: expose string[] SeablastConstant::ADMIN_BOOLEAN_FIELDS

### Added

- expose string[] SeablastConstant::ADMIN_BOOLEAN_FIELDS
- Add `AGENT-STARTER-KIT.md` as an application-builder guide for AI agents using Seablast.
- Add PHPUnit coverage for HTML error rendering without a JSON REST payload.

### Changed

- Introduce AGENTS.md and CLAUDE.md DRY combination
- TableViewModel.php: change limit from 200 to 250 records to be listed in admin view
- bump: Seablast Logger to v2.0.6
- Clarify the documentation split between maintainer guidance and app-builder guidance.
- Clarify redirect documentation to include the supported 307 and 308 status codes.

### Fixed

- Fix PHPStan type inference for the bounded JSON API input read length.
- Validate admin boolean-like columns against stored values before exposing boolean metadata.
- Expose only true boolean-like admin column names to the table view model.
- Guard the HTTP error Tracy panel against missing REST payloads for HTML error responses.

### Security

- Harden JSON API input handling with content-type and body-size checks before decoding, and hide Composer/root dot metadata through Apache rules.
- Harden CDN script loading with SRI and document that hashes are tied to exact CDN response bytes.

## [0.2.17.4] - 2026-05-03

feat: allow up to 200 records listed in admin view

### Changed

- TableViewModel.php: change limit from 50 to 200 records to be listed in admin view

### Fixed

- fix: clamp the standalone `under-construction.html` page to the mobile viewport and clip root overflow so phones do not pan into empty space around the centered card

## [0.2.17.3] - 2026-03-29

fix: fix XSS in `Overlay`

### Added

- add `./blast.sh clean` command to preview and remove temporary cache and audio marker files after explicit `YES` confirmation
- add `CLAUDE.md` as a maintainer and application-integration guide that documents Seablast bootstrap, routing, model/view contracts, admin behavior, and current implementation caveats

### Changed

- harden `blast.sh` with `set -euo pipefail`, safe `--base-url` parsing and non-fatal cURL reachability warnings
- limit Latte `>=2.10.8 <3.1` as the implementation of filters differs between Latte 3.0 and 3.1

### Fixed

- suppress PHP/8.4 deprecation for `SeablastPdo::query()` by adding `#[\ReturnTypeWillChange]` while preserving PHP/7.2 compatibility
- avoid `Undefined array key "t"` warning in `AdminHelper::populateSelectedTable()` when no table is selected in the query string

### Security

- fix XSS in `Overlay`: text editor now HTML-escapes user input before inserting it into `.html(...)` on success (while preserving new lines as `<br>`), so injected tags/scripts are rendered as text and are not executed in the browser.

## [0.2.17.2] - 2026-03-15

fix: ignore logQuery when Debugger not initiated

### Fixed

- fix: ignore logQuery when Debugger not initiated (in the context of a GitHub Action)

### Security

- harden using `$this->superglobals->get[$this->mapping['code']]`

## [0.2.17.1] - 2026-02-22

fix: use file system path for `uls.*.latte` in BlueprintWeb.latte

### Changed

- change font Lato to Source Sans 3 which shows diacritics (such as `č`) properly
- refactor: move style from BlueprintWeb.latte to default.css

### Fixed

- fix: use file system path for `uls.*.latte` in BlueprintWeb.latte (instead of web server path)

## [0.2.17] - 2026-02-15

feat: allow calling `dbmsTablePrefix()` before database initialization

### Added

- add a public method `GenericRestApiJsonModel::response()` returning a simple knowledge response which contains just httpCode and message.
- add `SeablastConstant::ADMIN_DROP_AUDIO_FIELDS` to hold the list of fields that might contain mp3 to upload through the admin UI

### Changed

- feat: calling `configuration->dbmsTablePrefix()` before initiating either `configuration->mysqli()` or `configuration->pdo()` doesn't throw an exception anymore, but initiates a preferred database interface - PDO
- fix: move seablast-bridge.js above `<header/>` in `BlueprintWeb.latte`, so that ErrorLogger, BannerManager, ButtonPanel and Overlay are initialized prior any code that might be included by an app
- refactor: remove try-catch displaying the database Tracy BarPanel from SeablastModel and SeablastView as it is handled sufficiently in `index.php`.

## [0.2.16] - 2026-01-25

feat: add `ADMIN_TABLE_DELETE_ROW` and `ADMIN_TABLE_INSERT_ROW` permissions

### Added

- feat: add `ADMIN_TABLE_DELETE_ROW` and `ADMIN_TABLE_INSERT_ROW` permissions
- feat: add deletable and insertable as properties returned by AdminModel::knowledge
- feat: add TracyBar PDO error status for cases where a PDOException isn't caught by SeablastPdo, allowing index.php to trigger it directly.

### Changed

- feat: refer to jquery/3.7.1 in BlueprintWeb.latte always
- feat: use various permissions to AdminHelper::getAllowedTables

## [0.2.15] - 2026-01-11

fix: set cookie path to the app in the domain root to at least '/'

### Added

- add `SB:ADMIN_COLOR_FIELDS` as list of fields that contain color for admin editing of database tables, so that input type color is better than textarea
- such field with color shows this colour in background

### Fixed

- set cookie path to the app in the domain root to at least '/'

## [0.2.14] - 2026-01-04

feat: show database Tracy BarPanel for any Throwable

### Added

- docs: describe admin table settings

### Changed

- ci(blast.sh): test for presence of phpunit.xml before requiring phpstan/phpstan-phpunit
- feat: use nicer under-construction.html page

### Fixed

- fix: add assertions and typecastings to pass PHPStan static analysis at the `level: max` to make the code more robust
- make sure that the database Tracy BarPanel is displayed when DbmsException is thrown in the model or any other Throwable (TypeError, Error, Exception) is thrown

## [0.2.13] - 2025-12-07

refactor!: Require errorLogger argument in send-auth-token.js. Administer by route `/poseidon`.

### Added

- add: mit.js::initEditable();
- add: working `/poseidon` and `/api/poseidon` routes for [admin.latte](views/admin.latte) using shared [seablast.css](assets/seablast.css)
- add support for PHP/8.5 (deps already support PHP/8.5)

### Changed

- **BREAKING-CHANGE** errorLogger expected as an argument in send-auth-token.js: `window.sendAuthToken = (authToken, provider, errorLogger, options = {})`
- JavaScript variables API_BASE and flags are always present in the default BlueprintWeb.latte (as various pages are expecting them and so it's not practical to add them only conditionally)

### Fixed

- fix: BlueprintWeb.latte csrfToken typo (which prevents edit fields in admin view)
- fix: fix scheduled GitHub Actions by bumping seablast-actions to 0.2.7 to bump super-linter::v.8.2.0 to v.8.2.1

## [0.2.12] - 2025-09-12

fix: **BREAKING-CHANGE** `id="bannerContainer"` to `id="banner-container"`

### Changed

- `SeablastConfiguration::setArray*()` are using `Assert::all*()` methods which are available since Webmozart/Assert::v1.10.0

### Fixed

- HTML: The <script> tag cannot be used in a <head> tag. (head-script-disabled)
- **BREAKING-CHANGE** `<div id="bannerContainer"></div>` - `The id and class attribute values must be in lowercase and split by a dash. (id-class-value)`

## [0.2.11.1] - 2025-08-28

chore: backward compatibility latte/latte and seablast/logger

### Added

- TableViewModel for admin.latte (still under development)
- `footer.latte` populates the default latte layout `{layout '../vendor/seablast/seablast/views/BlueprintWeb.latte'}`.
- `namespace Seablast\Seablast\Admin;`
- [zizmor.yaml](.github/linters/zizmor.yaml): disable unpinned-uses check - Allows referring to an action by version tag instead of exact hash, so that Dependabot can monitor and update versions automatically.

### Changed

- chore: super-linter bump to v8.1.0 (seablast/actions::v0.2.5)

### Removed

- no need for .eslintignore or .stylelintignore when third-party code is excluded by filter-regex-exclude parameter of super-linter

### Fixed

- backward compatibility `"latte/latte": ">=2.10.8 <4"`, `"seablast/logger": "^1.0 || ^2.0.3",`

## [0.2.11] - 2025-08-03

feat: Seablast\i18n integration

### Added

- SeablastSetup contains `APP_DIR . '/vendor/seablast/i18n/conf/app.conf.php', // Seablast/i18n extension configuration`
- assets\uls to be used for language switching by [Seablast\I18n](https://github.com/WorkOfStan/seablast-i18n)
- inject Cookie path `$this->identity->setCookiePath($this->getAppPath());`
- if flag `I18nConstant::FLAG_SHOW_LANGUAGE_SELECTOR` is active (default in Seablast\I18n), then CSS and JS dependencies are already part of the template [BlueprintWeb.latte](views/BlueprintWeb.latte).

### Changed

- package limited to the tested PHP versions, i.e. "php": ">=7.2 <8.5"
- the default error.latte uses the BlueprintWeb.latte template

## [0.2.10.1] - 2025-07-09

fix: automatic population of SeablastConstant::SB_SESSION_SET_COOKIE_PARAMS_PATH by the app path

## [0.2.10] - 2025-07-09

fix: cookies limited to app path

### Added

- nav.latte is used in the BlueprintWeb.latte and can be used in app (using inherite.latte)
- blast.sh self-update (from the Seablast library)
- assets/scripts expected by plugins (Seablast\Auth) send-auth-token.js expecting both Environment.js and seablast.js

### Changed

- better error reporting in Apis\GenericRestApiJsonModel
- blast.sh main requires confirmation
- PHPUnit tests folder renamed according to a common convention
- GenericRestApiJsinModel.php is more verbose about an input JSON error

### Removed

- phpstan.sh removed because blast.sh can be used instead

### Fixed

- change .htaccess directive for Apache 2.2 `Order Allow,Deny\nDeny from all` to Apache 2.4 `Require all denied` to return 403 (instead of 500)
- blast.sh checks for cURL presence before invoking it

### Security

- blast.sh: 403 is also considered as a sufficient folder security
- cookies limited to app path, so various apps in the same domain don't cross-logout

## [0.2.9] - 2025-03-09

chore: PHP/8.4 support added

### Added

- support for PHP/8.4, including GitHub tests
- support for PHP/8.0 added again
- blast.sh - Management script for deployment and development of a Seablast application

### Changed

- mapping['roleIds'] exploded into array of integers is safer even thou in_array comparison is loose (so 2 equals " 2")

## [0.2.8] - 2025-02-09

Strict versions of database adapter calls.

### Added

- SeablastMysqli::prepareStrict throws DbmsException in case of failure
- SeablastPdo::prepareStrict and SeablastPdo::queryStrict throw DbmsException in case of failure
- SeablastConfiguration::mysqli() as replacement for a temporary alias SeablastConfiguration::dbms()
- SeablastConfiguration::mysqliStatus() as replacement for a temporary alias SeablastConfiguration::dbmsStatus()

### Deprecated

- SeablastConfiguration::dbms() - use SeablastConfiguration::mysqli() instead.
- SeablastConfiguration::dbmsStatus() - use SeablastConfiguration::mysqliStatus() instead.

## [0.2.7] - 2025-02-01

SeablastMysqli->prepare() is logged, the database Tracy BarPanel is displayed when DbmsException is thrown.

### Added

- SeablastMysqli->prepare() is logged the same way as SeablastMysqli->query() (not SeablastMysqli->prepare()->execute() however)
- Run super-linter and composer-dependencies workflows at 6:30 AM UTC on the 15th of every month
- Make sure that the database Tracy BarPanel is displayed when DbmsException is thrown
- SeablastPdo added to be logged the same way as SeablastMysqli->prepare()
- constants for user roles admin=1, editor=2 and user=3 (same as used in Seablast\Auth)
- title variable to layout latte

### Changed

- GitHub Action polish-the-code.yml replaced linter, php-composer-dependencies, phpcbf and prettier-fix yamls
- SeablastConfigurationException moved to Exceptions\SeablastConfigurationException
- configuration->setUser for MySQLi and PDO is lazy
- configuration->showSqlBarPanel triggers both MySQLi and PDO

## [0.2.6] - 2024-12-29

Correct HTTP code returned for error page. SeablastMysqli logs the user.

### Added

- GenericRestApiJsonModel::response(int $httpCode, string $message): object as a simple API response

### Fixed

- HTML output also returns HTTP codes other than 200

### Security

- SeablastMysqli::setUser() injects user ID to be logged with queries

## [0.2.5] - 2024-12-20

If Seablast\Auth extension is present, use its configuration. Log location change enabled.

### Added

- PHPUnit tests. The PHPUnit tests use the database configuration from `./conf/phinx.local.php`, so the library require-dev Phinx, ensuring PHPUnit tests work on GitHub as well.
- SeablastMysqli::queryStrict now changes mysqli_sql_exception to the expected DbmsException. (Useful for PHP/8.x tests on GitHub.)
- [prettier-fix](https://github.com/WorkOfStan/prettier-fix) included to fix all those `VALIDATE_something_PRETTIER` that are now crucial part of super-linter
- if [Seablast\Auth](https://github.com/WorkOfStan/seablast-auth) extension is present, use its configuration
- `{block script}{/block}` to BlueprintWeb.latte
- change of the log location enabled (single settings for Seablast\Logger, Tracy\Debugger and SeablastMysqli)

### Changed

- SeablastConfiguration::exists simplified
- updated dependencies not to refer below PHP/7.2
- SeablastMysqli::query error shows up to 1500 characters of a query that ended up with a database error (instead of truncating to the default 150 characters)

### Removed

- PHPUnit generates some weird errors with PHP/8.0. So the PHP/8.0 support removed.
- some Assertions removed as not needed for PHPStan/2

## [0.2.4] - 2024-08-04

Tracy logs through Seablast\logger, which provides verbosity control.

### Added

- redirection HTTP code allows for 307 and 308

### Changed

- use [Seablast\Logger](https://github.com/WorkOfStan/seablast-logger), a [PSR-3](https://www.php-fig.org/psr/psr-3/) compliant logger with verbosity control, as a logger for Tracy.
- following SQL statements are not logged: DESCRIBE, DO, EXPLAIN as they do not change the table data

### Fixed

- `.htaccess` checked

## [0.2.3.5] - 2024-06-09

PHPUnit tests ready

### Added

- JSON_INPUT can be populated to simulate php://input PHPUnit test
- SeablastMysqli::queryStrict throws DbmsException in case of SQL statement failure
- SeablastController::getIdentity to provide access to user identity

### Changed

- SeablastController::applyConfiguration divided to part called only once before session starts, and part that can be called repeatedly (e.g. for PHPUnit)

## [0.2.3.4] - 2024-05-30

SeablastConstant::SB_PHINX_ENVIRONMENT to override `$phinx['environments']['default_environment']`

### Added

- SeablastConstant::SB_PHINX_ENVIRONMENT to override `$phinx['environments']['default_environment']`

### Changed

- use `Seablast\Interfaces\IdentityManagerInterface;` instead of `Seablast\Seablast\IdentityManagerInterface;`
- GitHub workflows uses WorkOfStan/seablast-actions instead of WorkOfStan/MyCMS
- query.log generated by SeablastMysqli is rotating, i.e. query_YYYY-MM.log; includes timestamp and is generated by error_log

### Removed

- table prefix (phinx) no more available through SB:phinx:table_prefix (only via `configuration->dbmsTablePrefix()`)

## [0.2.3.3] - 2024-03-30

- Changed: throw specific Exceptions
- Fixed: UNDER_CONSTRUCTION excludes localhost
- PHP/8.0, PHP/8.1 and PHP/8.2 tested automatically by GitHub for Composer validity and PHPStan

## [0.2.3.2] - 2024-03-09

### Added

- SeablastConstant::APP_MAPPING_401 mapping to use in case of authentication required (instead of HTTP code 401)

## [0.2.3.1] - 2024-03-05

### Fixed

- SeablastConfiguration::getArrayInt

## [0.2.3] - 2024-03-03

SeablastConstant::USER_ID and SeablastConstant::USER_GROUPS in SeablastConfiguration

### Added

- table prefix (phinx) available through SB:phinx:table_prefix OR dbmsTablePrefix()
- SeablastConfiguration contains SeablastConstant::USER_ID and SeablastConstant::USER_GROUPS
- SB_CHARSET_DATABASE to mysqli::set_charset
- IdentityManagerInterface expects also user ID and list of groups **BREAKING CHANGE**

### Changed

- using the documented double pipe `||` as a logical OR operator in composer.json (instead of the older single pipe operator)

### Removed

- SeablastConfiguration::optionsBool as redundant (use flag instead)

## [0.2.2] - 2024-02-18

### Changed

- ErrorModel to display the HTTP errors nicely. User friendly HTTP error messages.

## [0.2.1] - 2024-02-03

Role-Based Access Control

### Added

- `SeablastConstant::SB_SMTP_` default parameters
- RBAC (Role-Based Access Control): SB_IDENTITY_MANAGER provided by application MUST have methods prescribed in IdentityManagerInterface, these populate FLAG_USER_IS_AUTHENTICATED and USER_ROLE_ID.
- Access to a Route can be restricted to certain roles.
- httpCode>=400 in the model response triggers views/error.latte

### Changed

- Starting a session requires more complex initialization, so Tracy starts immediately (so that it can handle any errors that occur) and then the session handler is initialized and finally Tracy is informed that the session is ready to be used.

### Removed

- Model response params->redirection changed to params->redirectionUrl

### Security

- configuration->exists catches all property types separately
- The session.cookie_secure directive expects a boolean value. When you're using ini_set, you can set it to '1' or 'On' to enable it, or '0' or 'Off' to disable it. PHP will correctly interpret both '1' and 'On' as true, and both '0' and 'Off' as false. However, it's generally a good practice to use '1' for true and '0' for false when setting boolean ini values with ini_set, as this is more explicit and less likely to cause confusion.

## [0.2] - 2024-01-27

CSRF, model returns object (not array anymore), directories are in plural

### Added

- show HTTP code error Tracy BarPanel
- /api/error is always available (if not overridden): Log errors reported by Ajax saved to the standard error log

### Changed **BREAKING**

- SeablastModel->getParameters() returns object: no more option to return array<mixed>
- use plural in directories: Exceptions, `Apis`.
- templates folder renamed to views
- model result property `status` renamed to the self-explaining `httpCode`

### Security

- symfony/security-csrf component generates CSRF tokens (always checked if GenericRestApiJsonModel is extended)

## [0.1.1] - 2024-01-12

SeablastMysqli error logging improved, HTTPS identified

### Added

- class Api\GenericRestApiJsonModel implements SeablastModelInterface
- Exception\UploadException to translate (int) code to (string) message
- class Api\ApiErrorModel to be directly used by application
- JSON response uses `status` property as a response HTTP code.

### Changed

- improved SeablastMysqli error logging

### Fixed

- more ways to identify HTTPS from SERVER headers

## [0.1] - 2023-12-30

- MVC architecture
- SeablastConstant class for IDE hinting
- added SeablastSetup to combine configuration files into a valid configuration before starting Tracy/Debugger and then Controller
- added class Superglobals to shield code from direct access to superglobals
- added Latte rendeing, cache added
- added nice layout: BlueprintWeb.latte
- default configuration for environment is ready
- added do not send automatic emails to admin by default
- Code quality: add Assertions to eliminate PHPStan identified issues
- added prototype of parametric routing
- Controller: /item and /item/ and /item/?id=1 are all resolved to /item
- configuration is handed over to renderLatte
- GET parameters passed to model in configuration fields SB_GET_ARGUMENT_ID|SB_GET_ARGUMENT_CODE
- SeablastModelInterface.php to define minimal requirements for a model used by SeablastModel
- SeablastModel uses permanent argument Superglobals $superglobals (instead of injection `$m->setSuperglobals($superglobals);` if required by APP_MAPPING, so that it is always easily available)
- `declare(strict_types=1);` everywhere
- SB_WEB_FORCE_ASSET_VERSION Int to forced update of external CSS and JavaScript files
- SB_APP_ROOT_ABSOLUTE_URL The absolute URL of the root of the application
- show SQL statements in Tracy
- SeablastMysqli lazy initialisation; database load checked, if fails an Exception is thrown
- if Location redirection fails, a nice redirection HTML page ( redirection.latte ) is displayed
- APP_MAPPING controls route to model to view, i.e. URL maps to template (404 otherwise)
- **model returns knowledge()**
- a nice Under construction page

[Unreleased]: https://github.com/WorkOfStan/seablast/compare/v0.2.26...HEAD?w=1
[0.2.26]: https://github.com/WorkOfStan/seablast/compare/v0.2.25...v0.2.26?w=1
[0.2.25]: https://github.com/WorkOfStan/seablast/compare/v0.2.24...v0.2.25?w=1
[0.2.24]: https://github.com/WorkOfStan/seablast/compare/v0.2.23...v0.2.24?w=1
[0.2.23]: https://github.com/WorkOfStan/seablast/compare/v0.2.22...v0.2.23?w=1
[0.2.22]: https://github.com/WorkOfStan/seablast/compare/v0.2.21...v0.2.22?w=1
[0.2.21]: https://github.com/WorkOfStan/seablast/compare/v0.2.20...v0.2.21?w=1
[0.2.20]: https://github.com/WorkOfStan/seablast/compare/v0.2.19...v0.2.20?w=1
[0.2.19]: https://github.com/WorkOfStan/seablast/compare/v0.2.18...v0.2.19?w=1
[0.2.18]: https://github.com/WorkOfStan/seablast/compare/v0.2.17.5...v0.2.18?w=1
[0.2.17.5]: https://github.com/WorkOfStan/seablast/compare/v0.2.17.4...v0.2.17.5?w=1
[0.2.17.4]: https://github.com/WorkOfStan/seablast/compare/v0.2.17.3...v0.2.17.4?w=1
[0.2.17.3]: https://github.com/WorkOfStan/seablast/compare/v0.2.17.2...v0.2.17.3?w=1
[0.2.17.2]: https://github.com/WorkOfStan/seablast/compare/v0.2.17.1...v0.2.17.2?w=1
[0.2.17.1]: https://github.com/WorkOfStan/seablast/compare/v0.2.17...v0.2.17.1?w=1
[0.2.17]: https://github.com/WorkOfStan/seablast/compare/v0.2.16...v0.2.17?w=1
[0.2.16]: https://github.com/WorkOfStan/seablast/compare/v0.2.15...v0.2.16?w=1
[0.2.15]: https://github.com/WorkOfStan/seablast/compare/v0.2.14...v0.2.15?w=1
[0.2.14]: https://github.com/WorkOfStan/seablast/compare/v0.2.13...v0.2.14?w=1
[0.2.13]: https://github.com/WorkOfStan/seablast/compare/v0.2.12...v0.2.13?w=1
[0.2.12]: https://github.com/WorkOfStan/seablast/compare/v0.2.11.1...v0.2.12?w=1
[0.2.11.1]: https://github.com/WorkOfStan/seablast/compare/v0.2.11...v0.2.11.1?w=1
[0.2.11]: https://github.com/WorkOfStan/seablast/compare/v0.2.10.1...v0.2.11?w=1
[0.2.10.1]: https://github.com/WorkOfStan/seablast/compare/v0.2.10...v0.2.10.1?w=1
[0.2.10]: https://github.com/WorkOfStan/seablast/compare/v0.2.9...v0.2.10?w=1
[0.2.9]: https://github.com/WorkOfStan/seablast/compare/v0.2.8...v0.2.9?w=1
[0.2.8]: https://github.com/WorkOfStan/seablast/compare/v0.2.7...v0.2.8?w=1
[0.2.7]: https://github.com/WorkOfStan/seablast/compare/v0.2.6...v0.2.7?w=1
[0.2.6]: https://github.com/WorkOfStan/seablast/compare/v0.2.5...v0.2.6?w=1
[0.2.5]: https://github.com/WorkOfStan/seablast/compare/v0.2.4...v0.2.5?w=1
[0.2.4]: https://github.com/WorkOfStan/seablast/compare/v0.2.3.5...v0.2.4?w=1
[0.2.3.5]: https://github.com/WorkOfStan/seablast/compare/v0.2.3.4...v0.2.3.5?w=1
[0.2.3.4]: https://github.com/WorkOfStan/seablast/compare/v0.2.3.3...v0.2.3.4?w=1
[0.2.3.3]: https://github.com/WorkOfStan/seablast/compare/v0.2.3.2...v0.2.3.3?w=1
[0.2.3.2]: https://github.com/WorkOfStan/seablast/compare/v0.2.3.1...v0.2.3.2?w=1
[0.2.3.1]: https://github.com/WorkOfStan/seablast/compare/v0.2.3...v0.2.3.1?w=1
[0.2.3]: https://github.com/WorkOfStan/seablast/compare/v0.2.2...v0.2.3?w=1
[0.2.2]: https://github.com/WorkOfStan/seablast/compare/v0.2.1...v0.2.2?w=1
[0.2.1]: https://github.com/WorkOfStan/seablast/compare/v0.2...v0.2.1?w=1
[0.2]: https://github.com/WorkOfStan/seablast/compare/v0.1.1...v0.2?w=1
[0.1.1]: https://github.com/WorkOfStan/seablast/compare/v0.1...v0.1.1?w=1
[0.1]: https://github.com/WorkOfStan/seablast/releases/tag/v0.1
