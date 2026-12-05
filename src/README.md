# Seablast Logic Overview

Applications provide configuration, exact-path routes, models, and Latte templates.
Seablast coordinates them through these components:

| Component                                    | Responsibility and contract                                                                                                                                                     |
| -------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| [SeablastSetup](SeablastSetup.php)           | Build one `SeablastConfiguration` from [ordered configuration layers](../README.md#configuration).                                                                              |
| [SeablastController](SeablastController.php) | Prepare the environment and cookies. Select the route mapping, resolve session and access requirements, and switch to the configured authentication or error route when needed. |
| [SeablastModel](SeablastModel.php)           | Construct the mapped app model with configuration and request/session `Superglobals`; call `knowledge(): stdClass`. Without a model, start with an empty object.                |
| [SeablastView](SeablastView.php)             | Consume `getParameters()`, add `configuration`/`cspNonce`, and apply the [response contract](../README.md#model), including `httpCode`.                                         |

## Request Flow

The bootstrap locates the application, loads its autoloader, and starts Tracy in
production mode. The diagram shows normal flow; early exits are described below.

```mermaid
flowchart TD
    Setup["SeablastSetup"] --> Bootstrap["Bootstrap: headers and request context"]
    Bootstrap --> Controller["SeablastController"]
    Controller --> Model["SeablastModel: application knowledge or empty object"]
    Model -->|"stdClass + csrfToken via getParameters()"| View["SeablastView"]
    View -->|"rest"| JSON["JSON"]
    View -->|"template"| HTML["Latte HTML"]
    View -->|"redirectionUrl"| Redirect["Location + redirection template"]
```

Preserve these ordering constraints:

1. Validate one immutable request-context snapshot. On rejection, apply the base headers
   and exit with generic HTTP 400 before session creation. For valid requests, use the
   snapshot to select the header policy and Tracy mode and to make host, HTTPS, client IP,
   and cookie decisions.
2. Prepare environment/cookie policy before session startup. Maintenance runs before
   routing, retains session startup, renders static HTML, and exits unless debug access allows bypass.
3. Select the route (or `/error` fallback), decide whether state is needed, then
   authenticate/authorize and validate mapped parameters. Access failures select the
   configured login mapping or an error; see [routing](../README.md#routing) and
   [authorization](../README.md#authentication-and-authorisation).
4. Session startup synchronizes `Superglobals` and reapplies headers. Models may
   [request state before output](../SECURITY.md#potentially-stateless-pages).
   The wrapper then overwrites `csrfToken` with the active session's token or null.
5. The view reapplies the same header policy and exposes SQL/HTTP diagnostic panels
   around response selection.

The view renders JSON when `rest` is set and renders the regular HTML page when
both `rest` and `redirectionUrl` are unset. After handling diagnostics, it checks
`redirectionUrl` separately to send the `Location` header and render the redirect
template. Setting both properties can therefore produce a response that mixes
JSON and redirect output. <!-- TODO is there a scenario where this mixing would be useful? Or prevent it be explicit precedence? -->

Build applications with the [starter kit](../AGENT-STARTER-KIT.md); preserve core
[maintenance invariants and validation](../AGENTS.md) when changing this flow.
