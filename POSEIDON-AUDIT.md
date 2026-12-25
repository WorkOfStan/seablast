# Poseidon administration reconciliation

Seablast now supplies the Boolean editor, filter and sort script, and optional row insertion and deletion used by Poseidon. Protokronika can adopt these components while retaining its audio uploads, book editor, and application grants. Table grants enable row writes through the default endpoint. [Configuration and API contract](README.md#administration)

## Component history

This comparison uses Seablast `8a68311` (2026-12-05) and Protokronika `3ca7e78` (2026-12-06). The two change columns give the last relevant **committed** change before reconciliation. Dates are Git author dates. A copy date identifies the earliest located destination revision containing the material. Direction and source revision are inferred when only the content matches. “Former” paths refer to files deleted from downstream main.

| Component / file | Seablast path | Protokronika path | Estimated copy date | Last relevant Seablast change | Last relevant Protokronika change | Status | Resolution |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Admin page model | `src/Admin/AdminModel.php` | Former `src/Models/AdminModel.php` | App → framework by 2025-08-03, `6cb368d` | 2026-06-28 `149f88b` | 2025-12-11 `857c634` removed copy | Upstream owns model | Keep permission flags, role inheritance, and Boolean discovery. The template builds the shared row URL when it renders either control. |
| Permissions and metadata | `src/Admin/AdminHelper.php` | Former `src/Models/AdminHelper.php` | App → framework by 2025-08-03, identical blob | 2026-10-17 `f5a7c9d` ordering, 2026-01-25 `22bc728` row grants | 2025-12-11 `857c634` removed copy | Upstream shared by both | Use the same grants for rendering and writes. Look up table lists and column lists separately even when they share a configuration key. |
| Table listing | `src/Admin/TableViewModel.php` | Former `src/Models/TableViewModel.php` | App → framework by 2025-08-03, `6cb368d` | 2026-10-17 `f5a7c9d` ordering, 2026-06-28 `149f88b` behavior | 2025-12-11 `857c634` removed copy | Upstream ahead | Retain filters, multi-column ordering, the 250-row cap, and verification of stored Boolean-like values. |
| Inline value API | `src/Admin/ApiTableUpdateModel.php` | Former `src/Models/ApiTableUpdateModel.php` | App → framework by 2025-08-03, `6cb368d` | 2026-10-24 `8e580ec` | 2025-12-11 `857c634` removed main copy | Upstream owns model | Keep the string-valued update contract and strict colors. Allow validated 0/1 bit literals for checkbox writes. |
| User page counts | `src/Admin/AdminUserPagesModel.php` | `src/Models/AdminUserPagesModel.php` | App → framework by 2025-08-03, `6cb368d` | 2026-02-15 `3c2ba6d` | 2026-02-14 `069bb82` | Same runtime logic, different namespaces and route comments | Preserve compatibility. The SQL, menu and return fields match. The application owns the route and the required items/users schema. |
| Admin template and embedded CSS | `views/admin.latte`, formerly `templates/admin.latte` | `views/admin.latte` | Framework → app 2024-04-02 `606a06a`, again 2026-01-21 `a3d9162`; app → framework by 2025-12-07 `80fc560` | 2026-10-25 `82d1e53` | 2026-06-28 `48eda07` | Independently diverged | Combine native checkboxes and row controls with escaped cell text, normalized color attributes, safe filter data, the CSP nonce and CDN integrity. Use the layout's existing banner and module bridge. |
| Filter, sort and write handlers | `assets/scripts/admin.js` (new), formerly inline in `views/admin.latte` | `assets/scripts/admin.js`, formerly inline in `views/admin.latte` | Inline copy 2026-01-21; app split by 2026-02-08 `60820a5` | 2026-10-24 `8e580ec` safe filters, 2026-10-25 `82d1e53` nonce | 2026-10-25 `cc56bf9` | Split file with independent changes | Externalize upstream's DOM-based filters and sorting. Transfer checkbox rollback, delete confirmation and post-insert refresh. Keep IDs as strings in JavaScript. |
| Row mutation API | `src/Admin/ApiTableRowUpdateModel.php` (new) | `src/Models/Api/ApiTableRowUpdateModel.php` | App origin 2026-01-21 `e864a99`; generalized by 2026-01-25 `6154eaa` | 2026-01-25 `22bc728` added grants only | 2026-12-05 `ec06fa1` | Downstream implementation, reusable | Port POST/DELETE as a separately mapped endpoint. Check role, view grant, operation grant, editable insert fields, CSRF, colors and delete ID. Bind values and quote schema identifiers. |
| Delegated inline editor | `assets/scripts/mit.js` | `assets/scripts/app.js`, formerly `assets/mit.js` | Shared binding from app `b7acaf2` (2025-02-01), upstream by 2025-12-07 `80fc560` | 2026-10-25 `82d1e53` | 2026-10-23 `3ce017e` changed matched element | Independently diverged | Use the matched editable cell when a child is clicked. Leave application tile saving and overlay menu changes downstream. |
| Overlay editor | `assets/scripts/overlay.js` | Former `assets/scripts/Overlay.js`, current wrapper in `assets/scripts/app.js` | App → framework by 2025-12-07 `80fc560` | 2026-10-25 `82d1e53` | 2025-12-11 `857c634` removed class; 2026-10-23 `3ce017e` adapted consumer | Upstream ahead, app-specific wrapper | Retain text escaping, color validation and CSP-compatible styling. The book editor calls the shared overlay for ordinary edits. |
| Button panel | `assets/scripts/button-panel.js` | Former `assets/scripts/ButtonPanel.js` | App → framework by 2025-12-07, identical blob | 2026-02-15 `3c2ba6d` spelling | 2025-12-11 `857c634` removed class | Same implementation at transfer | Keep shared module and downstream tile-specific button behavior. |
| Banner, bridge and base layout | `assets/scripts/seablast.js`, `seablast-bridge.js`, `environment.js`; `views/BlueprintWeb.latte` | Installed layout used by `views/admin.latte`; `views/BlueprintProtokronika.latte`; former `assets/scripts/Environment.js` | Shared modules 2025-07-05 `9dde30d`; bridge 2025-12-07 `80fc560`, adopted 2025-12-11 `857c634` | 2026-10-27 `6c75024` shared scripts, 2026-10-25 `edd3b2a` layout | 2026-03-13 `e6a72c0` removed duplicate bridge from admin; app layout 2026-09-17 `75b378c` | Consumed dependencies and a separate app layout | Preserve unconditional jQuery, script order, SRI, text-only banners and the CSRF bridge. Load the bridge once. |
| Shared styles | `assets/styles/seablast.css`; `assets/styles/default.css` loaded by layout | `assets/mit.css` (formerly `assets/style.css`); inline checkbox styling in `views/admin.latte` | Shared banner/editor/button CSS extracted by 2025-12-07 `80fc560` | 2025-12-07 `80fc560` shared stylesheet; 2026-02-22 `342a642` default sheet | 2026-06-28 `48eda07` checkbox style; 2026-10-23 `91ca07f` app CSS | Partial overlap | Bring the checkbox styling into the admin template's nonced style block. Keep book, tile, layout and audio player rules in the app. |
| Color policy and regressions | `src/Admin/AdminColor.php`, `tests/AdminColorSecurityTest.php`, `tests/admin-color.test.cjs` | Color branch of `views/admin.latte`; shared overlay via vendor | Inline color branch copied by 2026-01-21 | 2026-10-24 `8e580ec` policy and tests; 2026-10-25 `82d1e53` template CSP | 2026-06-28 `48eda07` latest template still includes raw color styling | Upstream has additional protections | Reuse the normalizer for inserts. Keep escaped invalid stored values visible and exercise hostile filter labels through the rendered template and external script. |
| Routes and configuration | `conf/default.conf.php`, `src/SeablastConstant.php` | `conf/app.conf.php` | Downstream adopted framework routes 2025-12-11; row grants available in both 2026-01-25 | 2026-06-28 `149f88b` Boolean metadata; 2026-02-15 `3c2ba6d` audio field constant | 2026-01-25 `6154eaa` row grants, 2026-02-08 `60820a5` audio fields, 2026-03-13 `e6a72c0` API namespace | Shared keys, application-owned grants | Register `/api/table-row` by default and use table grants for the controls. Copy no table names, role grants or upload settings. |
| Audio field upload | Existing `ADMIN_DROP_AUDIO_FIELDS` constant | `assets/scripts/DropUpload.js`, `assets/scripts/admin.js`, `src/Models/Api/UploadAudioModel.php`, `ApiUploadModel.php`, `views/audio-upload.latte` | App feature on main 2026-02-08 `60820a5` | 2026-02-15 `3c2ba6d` constant only | 2026-03-23 `c29fff9` upload flow, 2026-09-17 `75b378c` uploader, 2026-10-27 `774851e` audio handler | Application-specific workflow | Keep upload URL, storage, media processing and two-step upload/save flow downstream. The upstream cell exposes its column and inline API attributes for application code. |
| Subscription administration and links into Poseidon | Shared `/poseidon` and `/api/poseidon` routes | `src/Models/SubscriptionAdminModel.php`, `views/subscription-admin.latte`; `views/blog.latte`, `nav.latte`, `show-audio-with-author.latte` | Subscription admin originated downstream 2026-09-27 `d9be225` | 2025-12-07 `80fc560` routes | 2026-09-27 `a42a951` subscription model; 2026-09-11 `45e3b31` audio description integration | Separate business feature and consumers | Keep subscriptions, billing, editorial links and book permissions in the application. |

## Baselines and later changes

- **Template.** Seablast has a prototype at `66d9b26` (2024-01-18) and the plural `views/` path on main at `2cf6930` (2024-01-27). Its 63-line blob `a4b9df3` is identical to Protokronika's first `views/admin.latte` at `606a06a` (2024-04-02, main `155abfe` on 2024-04-30). The app then added the table editor at `b38378e` (2024-12-29) and role-driven editing at `b7acaf2` (2025-02-01). By `80fc560` (2025-12-07), Seablast had the working Poseidon page. Protokronika explicitly removed its copy at `857c634` four days later.
- **Second template copy.** Seablast `fe8f74c` (2026-01-11, tag `v0.2.15`) is the closest released baseline preceding Protokronika's reintroduction. Its template shares 209 of 221 lines, in order, with downstream `a3d9162` (2026-01-21). The downstream release `8781aba` requires Seablast `^0.2.15`. This supports the source inference. The January 21 destination already contains adaptations. Downstream `5e36f1c` (Jan 22) patched missing jQuery, which upstream fixed in the layout at `22bc728` (Jan 25). Downstream `d56f52e` and `c3896b7` (Jun 27) tried different toggle controls before `48eda07` (Jun 28) adopted native checkboxes. Upstream `149f88b` supplied server detection and SRI that June. The downstream override missed the October safe filter DOM, color and nonce changes.
- **PHP model origins.** The app's first branch revisions were `eebcd84` and `8633c7f` (admin and listing, 2024-04-02), `13ed55c` (cell update, 2024-12-26), `9228a52` (helper, 2025-01-23), and `362f65e` (user page counts, 2025-02-02). They entered main in `155abfe`, `b38378e`, `b7acaf2` and `caf9cf8`. `74191e9` (2025-05-06) moved them from `models/` to `src/Models/`. Comparing Protokronika `c36c8f5` to Seablast branch commit `6cb368d` on Aug 3 gives an identical helper blob (`45f7067`), three namespace-only diffs, and one namespace plus example-comment diff for the cell API. All five reached Seablast main in `fe23054` (Aug 28). This predates the December downstream removals.
- **Subsequent upstream model work.** `844c326` (2026-01-04) touched database diagnostics, `fe8f74c` (Jan 11) added color editing, `22bc728` (Jan 25) added grant reporting, `2fc5a19` (Mar 29) touched helper/database handling, `433b598` (May 3) raised the list limit to 200, and `149f88b` (Jun 28) raised it to 250 and exposed verified Boolean column names. `f5a7c9d` (Oct 17) sorted declarations. A temporary Protokronika `src/Models/Api/ApiTableUpdateModel.php` on the book-sharing branch was added and removed the same day (`d941a31`, `6814e7f`, 2026-09-16). Its book restrictions never became the main Poseidon contract.
- **Row API.** Protokronika first used `src/Models/ApiUpdateTableModel.php` for a specific audio table (`e864a99`, main `8781aba`, 2026-01-21). `5237b05` (Jan 24, main `6154eaa` Jan 25) changed the name, route, and scope. Main records a delete/add at this boundary. `e6a72c0` (Mar 13) moved the generalized model to `src/Models/Api/`; `1f991f0` (Mar 17) clarified empty input, `a78ea11` (Jun 7) refined schema handling, `a42a951` (Sep 27) reordered declarations, and `ec06fa1` (Dec 5) adopted `prepareStrict()`. The older Seablast cell update API has separate semantics and remains available.
- **Browser assets.** Protokronika split out `Overlay.js` and `ButtonPanel.js` at `8efa052` (2024-02-27). Across the December 2025 upstream transfer the panel blob is identical (`baf0fd8`) and 204 overlay lines match in order. Separate upstream fixes include overlay text escaping (`9edc8f8`, 2026-03-23), strict color/filter handling (`8e580ec`, Oct 24), text-only banners (`87e6946`, Oct 24) and CSP (`82d1e53`, Oct 25). Downstream blame traces the delegated binding in today's `app.js` back to `assets/mit.js` at `b7acaf2` and its corrected event target to `3ce017e`. Only the latter behavior needed to move upstream.

The comparisons used local Git refs, per-path `log --follow`, `log --all` for pre-squash revisions, `blame` on the surviving handlers and template, `show` on additions and removals, and Git blob IDs and line-sequence diffs across repositories. The component change columns cover relevant edits. Other commits on large shared stylesheets, layouts and configuration files also changed unrelated application behavior.

## Mainstream review

### Row API differences

Both implementations support POST and DELETE. The [Seablast administration contract](README.md#administration)
defines the request format. Clients switching from Protokronika should account for these differences.

| Area | Protokronika | Seablast |
| --- | --- | --- |
| Request checks | Dispatches after JSON processing and checks operation grants. | Rejects unsupported methods before reading the body. Requires CSRF, role 1 or 2, table visibility and the operation grant. |
| Insert fields | Iterates configured editable fields, ignoring extra input. Names missing required editable fields. | Rejects extra fields and checks required columns across the schema, including those outside the edit grant. Returns a generic missing-field error. |
| Defaults and types | May replace a nonnumeric integer input with its database default. Casts most other values to strings. | Rejects invalid integer syntax, checks numeric fields, single-bit values, nullability and colors. Omit optional fields to use defaults. |
| Database-managed values | Recognizes auto-increment when deciding which fields are required. | Skips omitted auto-increment and generated fields and rejects explicit values for either. |
| Delete | Casts the supplied ID to an integer and includes it in the success message. | Requires a nonzero decimal integer in PHP range and returns `Row deleted.` Both scripts remove the row without displaying the success message. |
| SQL and diagnostics | Uses named parameters, dumps metadata and may dump submitted values. Database errors propagate. | Quotes identifiers, binds values by position and disables parent input diagnostics. Maps SQLSTATE classes 22 and 23 to HTTP 400 and 409 respectively. Other database errors propagate. |

For example, the database can compute `total` from `quantity * unit_price` independently of an
auto-increment `id`. Virtual columns are evaluated on read. Stored columns (also called persistent
in MariaDB) are calculated on write. Grant editing only on the source fields and let the database
supply both `id` and `total`.

### Template and browser behavior

- The native checkbox exposes its own state. Its stable `aria-label` matches the capitalized column
  heading and replaces Protokronika's visually hidden `.sr-only` text. The centered label restores a
  24 × 24 pixel click target around the 18 × 18 pixel control. Read-only and nullable states remain distinct.
- Browser-default text input widths in the insert row widened every editable column, even when that
  row was off screen. Sizing inputs to their cells lets short columns shrink and leaves room for text.
- Insert occupies the sticky read-only `id` cell. The fallback below the row preserves an editable ID
  input and also works on an empty listing without a displayed ID. Existing rows require a literal `id`.
- Seablast omits blank inputs and preserves whitespace in nonempty inputs. Protokronika trims and sends
  every text input. Its Czech captions, temporary saving and deleting captions, and default placeholders
  remain presentation differences. Audio upload is the remaining application workflow in the template.

## Proposed enhancement: universal uploads

This is a proposal only. The bundled admin does not act on `ADMIN_DROP_AUDIO_FIELDS`.
Protokronika accepts several audio formats, inspects streams and converts supported non-MP3 audio
to MP3. It uploads first and saves the returned URL through a second request.

- **Configuration and UI.** Disable uploads by default. Configure a policy per table and column so
  enabling `audios.url` cannot affect other URL fields. Offer a labeled file picker and drop zone on
  permitted existing rows, with progress, failure feedback and a refresh after the reference is saved.
- **Authorization.** Use a dedicated multipart POST endpoint with explicit `sb_json` CSRF validation.
  Recheck role, table visibility, row access, column edit permission and upload policy on the server.
  Block ordinary inline writes and row inserts from supplying unvalidated upload references.
- **Validation.** Check PHP upload errors, uploaded-file origin, file count and byte limits first.
  Combine extension allowlists, server-detected MIME types, file signatures and application validators
  such as audio stream inspection. Treat browser file filters and submitted MIME types as hints only.
- **Storage and recovery.** Let the application supply conversion and private storage handlers.
  Generate storage names on the server. Save the validated reference server-side, clean up newly
  staged files on failure and retain the previous file until the new reference is committed.
- **Migration.** Keep the application override until its picker, conversion and storage rules work
  through the proposed interface. Map each audio field explicitly and test rejected uploads, failed
  saves and replacement before retiring the two-request integration.

## Downstream adoption and manual review

After a Seablast release containing these changes, review clients for the differences above before switching Protokronika's existing `/api/table-row` mapping to the upstream class and retiring its generic handlers.

Retain the application's upload integration before retiring the template override. Use the upstream cell's `data-column` and `data-api` attributes to bind the audio picker only on permitted editable fields. Verify the app's audio categories, uploads and foreign-key delete behavior with its own grants. The user-count implementations already match and the existing downstream route can keep its model or explicitly map the upstream one. A new generic upload contract and the ownership of the items/users reporting schema remain application design decisions. There is no outstanding merge conflict in the shared editor or row API.

## Verification

The following results describe the original reconciliation run.

- PHPUnit 9.6.39 passed all 111 tests and 4,795 assertions with a workspace-local PHP session directory. Coverage includes real insert, delete, conflict, default and BIT update paths in the configured testing database, role inheritance and overrides, independent grants, rejection before DB access, and template controls. The database test creates a uniquely named table and drops it in `finally`.
- The shipped template rendered on PHP 7.4 with Latte 2.11.7 and on PHP 8.3 with Latte 3.0.28. Tests covered read-only, nullable and editable Boolean fields, malicious stored text and column labels, normalized colors, CSP nonces and assets under a subdirectory.
- All five Node regressions passed. They exercised filter DOM construction, checkbox rollback, confirmed and cancelled deletes, insert defaults, clicks on editable child elements, CSRF, and shared banners and error logging. These are rendered-template and scripted DOM checks. A live Protokronika browser session was outside this upstream validation.
- All changed PHP files passed syntax checking on PHP 7.2.34. PHPStan 2.4.0 passed the repository's maximum-level analysis. Both modified browser scripts passed Node syntax checking. The review also checked whitespace, the new documentation links and the audit table's Git references.
- The runtime changes introduce no Protokronika package, model, route dependency or media storage requirement. The Composer manifest and local lock matched their initial SHA-256 hashes after PHPStan cleanup. A separate audit of that restored lock reported existing advisories for `symfony/config` (`PKSA-9myg-zzdn-22rg`), `symfony/filesystem` (`PKSA-455j-x2ky-s2n8`), and `symfony/security-core` (`PKSA-59pp-zpks-w3hf`). Protokronika's working tree remained clean.
