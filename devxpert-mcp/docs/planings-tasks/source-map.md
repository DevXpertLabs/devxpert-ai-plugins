# Source Map — File Locations for Migration

## Repository Roots

```
SOURCE (read from, do not modify):
/Users/raftaar1191/local-sites/wordpress-7-0/app/public/wp-content/mcp-migration/devxpert-mcp/

TARGET (write into, this repo):
/Users/raftaar1191/local-sites/wordpress-7-0/app/public/wp-content/mcp-migration/devxpert-mcp-new/
```

> Phase files: `phase-2-core-boot.md`, `phase-3-admin.md`, `phase-mcp.md`, `phase-6-oauth.md`, `phase-cli-auth.md`
> Phase 1 does not exist — the database migration phase was intentionally removed.
> Database classes are re-implemented fresh as part of Phase 2 (Core Boot / Activator).
> Assets (Phase 9) are documented in README.md — no separate phase file.

---

## Phase 2 — Core Boot (`phase-2-core-boot.md`)

| Read this (source) | Write here (target) |
|---|---|
| `devxpert-mcp/devxpert-mcp.php` | `devxpert-mcp-new/devxpert-mcp.php` |
| `devxpert-mcp/src/Core/Plugin.php` | _(merged into target `includes/Main.php` — no 1:1 copy)_ |
| `devxpert-mcp/src/Core/Compat.php` | `devxpert-mcp-new/includes/Compat.php` |
| `devxpert-mcp/src/Core/polyfills.php` | `devxpert-mcp-new/includes/polyfills.php` |
| `devxpert-mcp/composer.json` | reference only — update target `composer.json` |
| `devxpert-mcp/src/Database/MCPServerTable.php` | `devxpert-mcp-new/includes/Database/MCPServer/Query.php` _(new BerlinDB style)_ |
| `devxpert-mcp/src/Database/CliAuthLogTable.php` | `devxpert-mcp-new/includes/Database/CliAuthLog/Query.php` _(new BerlinDB style)_ |

Already exists in target (extend, do not replace):
- `devxpert-mcp-new/includes/Main.php`
- `devxpert-mcp-new/includes/Loader.php`
- `devxpert-mcp-new/includes/Activator.php`  ← add DB bootstraps + rewrite rule here
- `devxpert-mcp-new/includes/Deactivator.php`
- `devxpert-mcp-new/includes/I18n.php`

---

## Phase 3 — Admin UI (`phase-3-admin.md`)

| Read this (source) | Write here (target) |
|---|---|
| `devxpert-mcp/src/Admin/Settings.php` | `devxpert-mcp-new/admin/Partials/Settings.php` |
| `devxpert-mcp/src/Admin/SettingsRenderer.php` | `devxpert-mcp-new/admin/Partials/SettingsRenderer.php` |
| `devxpert-mcp/src/Admin/ApplicationPasswords.php` | `devxpert-mcp-new/admin/Partials/ApplicationPasswords.php` |
| `devxpert-mcp/src/Admin/MCPServerListTable.php` | `devxpert-mcp-new/admin/Partials/MCPServerListTable.php` |
| `devxpert-mcp/src/Admin/CliAuthLogListTable.php` | `devxpert-mcp-new/admin/Partials/CliAuthLogListTable.php` |
| `devxpert-mcp/src/Admin/ConnectorAuditLogListTable.php` | `devxpert-mcp-new/admin/Partials/ConnectorAuditLogListTable.php` |
| `devxpert-mcp/assets/admin.css` | reference only — source for `src/scss/backend.scss` (Phase 9) |
| `devxpert-mcp/assets/admin.js` | reference only — source for `src/js/backend.js` (Phase 9) |

> The list tables (`CliAuthLogListTable`, `MCPServerListTable`) call `MCPServer\Query` and
> `CliAuthLog\Query` — these must exist from Phase 2 before this phase runs.

Already exists in target (extend, do not replace):
- `devxpert-mcp-new/admin/Main.php`
- `devxpert-mcp-new/admin/Partials/Menu.php`

---

## Phase MCP — Controller + Clients (`phase-mcp.md`)

### MCP Controller

| Read this (source) | Write here (target) |
|---|---|
| `devxpert-mcp/src/MCP/Controller.php` | `devxpert-mcp-new/includes/MCP/Controller.php` |

### MCP Clients

| Read this (source) | Write here (target) |
|---|---|
| `devxpert-mcp/src/MCPClients/AbstractMCPClient.php` | `devxpert-mcp-new/includes/MCPClients/AbstractMCPClient.php` |
| `devxpert-mcp/src/MCPClients/ClaudeCodeClient.php` | `devxpert-mcp-new/includes/MCPClients/ClaudeCodeClient.php` |
| `devxpert-mcp/src/MCPClients/ClaudeDesktopClient.php` | `devxpert-mcp-new/includes/MCPClients/ClaudeDesktopClient.php` |
| `devxpert-mcp/src/MCPClients/CodexClient.php` | `devxpert-mcp-new/includes/MCPClients/CodexClient.php` |
| `devxpert-mcp/src/MCPClients/CursorClient.php` | `devxpert-mcp-new/includes/MCPClients/CursorClient.php` |
| `devxpert-mcp/src/MCPClients/CustomClient.php` | `devxpert-mcp-new/includes/MCPClients/CustomClient.php` |
| `devxpert-mcp/src/MCPClients/GitHubCopilotClient.php` | `devxpert-mcp-new/includes/MCPClients/GitHubCopilotClient.php` |
| `devxpert-mcp/src/MCPClients/VSCodeClient.php` | `devxpert-mcp-new/includes/MCPClients/VSCodeClient.php` |

---

## Phase 6 — OAuth / Claude Connectors (`phase-6-oauth.md`)

| Read this (source) | Write here (target) |
|---|---|
| `devxpert-mcp/src/OAuth/ClaudeConnectors.php` | `devxpert-mcp-new/includes/OAuth/ClaudeConnectors.php` |
| `devxpert-mcp/src/OAuth/AuthorizationCodeResponseType.php` | `devxpert-mcp-new/includes/OAuth/AuthorizationCodeResponseType.php` |
| `devxpert-mcp/src/OAuth/AuthorizeController.php` | `devxpert-mcp-new/includes/OAuth/AuthorizeController.php` |
| `devxpert-mcp/src/OAuth/Storage.php` | `devxpert-mcp-new/includes/OAuth/Storage.php` |

---

## CLI Auth — Frontend + REST (`phase-cli-auth.md`)

> Implement REST controller first (Part B), then FrontendAuth (Part A).

| Read this (source) | Write here (target) |
|---|---|
| `devxpert-mcp/src/REST/CliController.php` | `devxpert-mcp-new/includes/REST/CliController.php` |
| `devxpert-mcp/src/Frontend/FrontendAuth.php` | `devxpert-mcp-new/public/Partials/FrontendAuth.php` |
| `devxpert-mcp/src/Database/MCPServerTable.php` | reference — calls replaced by `Database\MCPServer\Query::instance()` |
| `devxpert-mcp/assets/frontend-auth.css` | reference only — source for `src/scss/frontend.scss` (Assets step) |

> REST namespace is `devxpert-mcp/v1` (not `devxpert-mcp/v1`).
> Auth is transient-based — no CliAuthLog\Query injection in CliController.
> `static approve_auth_code()` must stay static (called from FrontendAuth).

---

## Assets (documented in `README.md` — no separate phase file)

| Read this (source) | Write here (target) |
|---|---|
| `devxpert-mcp/assets/admin.css` | `devxpert-mcp-new/src/scss/backend.scss` |
| `devxpert-mcp/assets/admin.js` | `devxpert-mcp-new/src/js/backend.js` |
| `devxpert-mcp/assets/frontend-auth.css` | `devxpert-mcp-new/src/scss/frontend.scss` |
| `devxpert-mcp/assets/frontend-oauth.css` | `devxpert-mcp-new/src/scss/frontend-oauth.scss` |

---

## Database Classes — Context Only

> These are NOT a standalone phase. They are re-implemented from scratch as part of
> **Phase 2 (Core Boot)** inside `includes/Database/`.

| Read this (source) | Implement here (target) | Created in |
|---|---|---|
| `devxpert-mcp/src/Database/MCPServerTable.php` | `devxpert-mcp-new/includes/Database/MCPServer/Query.php` | Phase 2 |
| `devxpert-mcp/src/Database/CliAuthLogTable.php` | `devxpert-mcp-new/includes/Database/CliAuthLog/Query.php` | Phase 2 |

Key invariants from source:
- `MCPServerTable` uses object cache group `devxpert_mcp` for read methods
- `CliAuthLogTable::record_success/approved/failed()` are static audit methods
- Seeds a default server row if the table is empty on first boot
- `maybe_create_table()` uses `dbDelta()` — idempotent, safe to run on every `plugins_loaded`

---

## Additional Reference Files (read for context at any phase)

| File | What it tells you |
|---|---|
| `devxpert-mcp/devxpert-mcp.php` | Plugin header, version, constants, activation hooks |
| `devxpert-mcp/composer.json` | Vendor packages required (Jetpack autoloader, OAuth libs) |
| `devxpert-mcp/src/Core/Plugin.php` | Full list of what the old singleton wired — use as checklist for Main.php |
| `devxpert-mcp/AGENTS.md` | Key invariants: server key format, transient keys, auth URL rules |
