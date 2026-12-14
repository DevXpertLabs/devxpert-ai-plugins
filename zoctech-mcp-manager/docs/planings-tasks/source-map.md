# Source Map — File Locations for Migration

## Repository Roots

```
SOURCE (read from, do not modify):
/Users/raftaar1191/local-sites/wordpress-7-0/app/public/wp-content/mcp-migration/zoctech-mcp-manager/

TARGET (write into, this repo):
/Users/raftaar1191/local-sites/wordpress-7-0/app/public/wp-content/mcp-migration/zoctech-mcp-manager-new/
```

> Phase files: `phase-2-core-boot.md`, `phase-3-admin.md`, `phase-mcp.md`, `phase-6-oauth.md`, `phase-cli-auth.md`
> Phase 1 does not exist — the database migration phase was intentionally removed.
> Database classes are re-implemented fresh as part of Phase 2 (Core Boot / Activator).
> Assets (Phase 9) are documented in README.md — no separate phase file.

---

## Phase 2 — Core Boot (`phase-2-core-boot.md`)

| Read this (source) | Write here (target) |
|---|---|
| `zoctech-mcp-manager/zoctech-mcp-manager.php` | `zoctech-mcp-manager-new/zoctech-mcp-manager.php` |
| `zoctech-mcp-manager/src/Core/Plugin.php` | _(merged into target `includes/Main.php` — no 1:1 copy)_ |
| `zoctech-mcp-manager/src/Core/Compat.php` | `zoctech-mcp-manager-new/includes/Compat.php` |
| `zoctech-mcp-manager/src/Core/polyfills.php` | `zoctech-mcp-manager-new/includes/polyfills.php` |
| `zoctech-mcp-manager/composer.json` | reference only — update target `composer.json` |
| `zoctech-mcp-manager/src/Database/MCPServerTable.php` | `zoctech-mcp-manager-new/includes/Database/MCPServer/Query.php` _(new BerlinDB style)_ |
| `zoctech-mcp-manager/src/Database/CliAuthLogTable.php` | `zoctech-mcp-manager-new/includes/Database/CliAuthLog/Query.php` _(new BerlinDB style)_ |

Already exists in target (extend, do not replace):
- `zoctech-mcp-manager-new/includes/Main.php`
- `zoctech-mcp-manager-new/includes/Loader.php`
- `zoctech-mcp-manager-new/includes/Activator.php`  ← add DB bootstraps + rewrite rule here
- `zoctech-mcp-manager-new/includes/Deactivator.php`
- `zoctech-mcp-manager-new/includes/I18n.php`

---

## Phase 3 — Admin UI (`phase-3-admin.md`)

| Read this (source) | Write here (target) |
|---|---|
| `zoctech-mcp-manager/src/Admin/Settings.php` | `zoctech-mcp-manager-new/admin/Partials/Settings.php` |
| `zoctech-mcp-manager/src/Admin/SettingsRenderer.php` | `zoctech-mcp-manager-new/admin/Partials/SettingsRenderer.php` |
| `zoctech-mcp-manager/src/Admin/ApplicationPasswords.php` | `zoctech-mcp-manager-new/admin/Partials/ApplicationPasswords.php` |
| `zoctech-mcp-manager/src/Admin/MCPServerListTable.php` | `zoctech-mcp-manager-new/admin/Partials/MCPServerListTable.php` |
| `zoctech-mcp-manager/src/Admin/CliAuthLogListTable.php` | `zoctech-mcp-manager-new/admin/Partials/CliAuthLogListTable.php` |
| `zoctech-mcp-manager/src/Admin/ConnectorAuditLogListTable.php` | `zoctech-mcp-manager-new/admin/Partials/ConnectorAuditLogListTable.php` |
| `zoctech-mcp-manager/assets/admin.css` | reference only — source for `src/scss/backend.scss` (Phase 9) |
| `zoctech-mcp-manager/assets/admin.js` | reference only — source for `src/js/backend.js` (Phase 9) |

> The list tables (`CliAuthLogListTable`, `MCPServerListTable`) call `MCPServer\Query` and
> `CliAuthLog\Query` — these must exist from Phase 2 before this phase runs.

Already exists in target (extend, do not replace):
- `zoctech-mcp-manager-new/admin/Main.php`
- `zoctech-mcp-manager-new/admin/Partials/Menu.php`

---

## Phase MCP — Controller + Clients (`phase-mcp.md`)

### MCP Controller

| Read this (source) | Write here (target) |
|---|---|
| `zoctech-mcp-manager/src/MCP/Controller.php` | `zoctech-mcp-manager-new/includes/MCP/Controller.php` |

### MCP Clients

| Read this (source) | Write here (target) |
|---|---|
| `zoctech-mcp-manager/src/MCPClients/AbstractMCPClient.php` | `zoctech-mcp-manager-new/includes/MCPClients/AbstractMCPClient.php` |
| `zoctech-mcp-manager/src/MCPClients/ClaudeCodeClient.php` | `zoctech-mcp-manager-new/includes/MCPClients/ClaudeCodeClient.php` |
| `zoctech-mcp-manager/src/MCPClients/ClaudeDesktopClient.php` | `zoctech-mcp-manager-new/includes/MCPClients/ClaudeDesktopClient.php` |
| `zoctech-mcp-manager/src/MCPClients/CodexClient.php` | `zoctech-mcp-manager-new/includes/MCPClients/CodexClient.php` |
| `zoctech-mcp-manager/src/MCPClients/CursorClient.php` | `zoctech-mcp-manager-new/includes/MCPClients/CursorClient.php` |
| `zoctech-mcp-manager/src/MCPClients/CustomClient.php` | `zoctech-mcp-manager-new/includes/MCPClients/CustomClient.php` |
| `zoctech-mcp-manager/src/MCPClients/GitHubCopilotClient.php` | `zoctech-mcp-manager-new/includes/MCPClients/GitHubCopilotClient.php` |
| `zoctech-mcp-manager/src/MCPClients/VSCodeClient.php` | `zoctech-mcp-manager-new/includes/MCPClients/VSCodeClient.php` |

---

## Phase 6 — OAuth / Claude Connectors (`phase-6-oauth.md`)

| Read this (source) | Write here (target) |
|---|---|
| `zoctech-mcp-manager/src/OAuth/ClaudeConnectors.php` | `zoctech-mcp-manager-new/includes/OAuth/ClaudeConnectors.php` |
| `zoctech-mcp-manager/src/OAuth/AuthorizationCodeResponseType.php` | `zoctech-mcp-manager-new/includes/OAuth/AuthorizationCodeResponseType.php` |
| `zoctech-mcp-manager/src/OAuth/AuthorizeController.php` | `zoctech-mcp-manager-new/includes/OAuth/AuthorizeController.php` |
| `zoctech-mcp-manager/src/OAuth/Storage.php` | `zoctech-mcp-manager-new/includes/OAuth/Storage.php` |

---

## CLI Auth — Frontend + REST (`phase-cli-auth.md`)

> Implement REST controller first (Part B), then FrontendAuth (Part A).

| Read this (source) | Write here (target) |
|---|---|
| `zoctech-mcp-manager/src/REST/CliController.php` | `zoctech-mcp-manager-new/includes/REST/CliController.php` |
| `zoctech-mcp-manager/src/Frontend/FrontendAuth.php` | `zoctech-mcp-manager-new/public/Partials/FrontendAuth.php` |
| `zoctech-mcp-manager/src/Database/MCPServerTable.php` | reference — calls replaced by `Database\MCPServer\Query::instance()` |
| `zoctech-mcp-manager/assets/frontend-auth.css` | reference only — source for `src/scss/frontend.scss` (Assets step) |

> REST namespace is `zoctech-mcp-manager/v1` (not `zoctech-mcp/v1`).
> Auth is transient-based — no CliAuthLog\Query injection in CliController.
> `static approve_auth_code()` must stay static (called from FrontendAuth).

---

## Assets (documented in `README.md` — no separate phase file)

| Read this (source) | Write here (target) |
|---|---|
| `zoctech-mcp-manager/assets/admin.css` | `zoctech-mcp-manager-new/src/scss/backend.scss` |
| `zoctech-mcp-manager/assets/admin.js` | `zoctech-mcp-manager-new/src/js/backend.js` |
| `zoctech-mcp-manager/assets/frontend-auth.css` | `zoctech-mcp-manager-new/src/scss/frontend.scss` |
| `zoctech-mcp-manager/assets/frontend-oauth.css` | `zoctech-mcp-manager-new/src/scss/frontend-oauth.scss` |

---

## Database Classes — Context Only

> These are NOT a standalone phase. They are re-implemented from scratch as part of
> **Phase 2 (Core Boot)** inside `includes/Database/`.

| Read this (source) | Implement here (target) | Created in |
|---|---|---|
| `zoctech-mcp-manager/src/Database/MCPServerTable.php` | `zoctech-mcp-manager-new/includes/Database/MCPServer/Query.php` | Phase 2 |
| `zoctech-mcp-manager/src/Database/CliAuthLogTable.php` | `zoctech-mcp-manager-new/includes/Database/CliAuthLog/Query.php` | Phase 2 |

Key invariants from source:
- `MCPServerTable` uses object cache group `zoctech_mcp` for read methods
- `CliAuthLogTable::record_success/approved/failed()` are static audit methods
- Seeds a default server row if the table is empty on first boot
- `maybe_create_table()` uses `dbDelta()` — idempotent, safe to run on every `plugins_loaded`

---

## Additional Reference Files (read for context at any phase)

| File | What it tells you |
|---|---|
| `zoctech-mcp-manager/zoctech-mcp-manager.php` | Plugin header, version, constants, activation hooks |
| `zoctech-mcp-manager/composer.json` | Vendor packages required (Jetpack autoloader, OAuth libs) |
| `zoctech-mcp-manager/src/Core/Plugin.php` | Full list of what the old singleton wired — use as checklist for Main.php |
| `zoctech-mcp-manager/AGENTS.md` | Key invariants: server key format, transient keys, auth URL rules |
