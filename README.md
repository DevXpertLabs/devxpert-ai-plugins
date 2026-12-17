# Ai-test — Devxpert AI & MCP plugins

Two WordPress plugins that connect AI assistants (Claude, ChatGPT, Gemini, Grok, Cursor and others) to a WordPress site over MCP.

| Folder | Plugin | What it does |
|---|---|---|
| `devxpert-mcp/` | **Devxpert MCP** | MCP servers, connectors (OAuth), access control, logs, Quick Connect wizard. Includes the **Pro** module in `pro/` (Fleet, n8n, MCP embeds, membership access rules, extra integrations), switched on with the **Activate Pro** button on the Devxpert dashboard. |
| `devxpert-abilities-manager/` | **Devxpert Abilities Manager** | The library of WordPress abilities the MCP servers expose, with per-ability controls. |

## Install

1. Copy both folders into `wp-content/plugins/`.
2. Activate **Devxpert MCP** and **Devxpert Abilities Manager**.
3. Open **Devxpert → Connect** to link an AI assistant.
4. Optional: **Devxpert** dashboard → **Activate Pro**.

`vendor/` (Composer) and `build/` (compiled JS/CSS) are committed so the plugins run as-is. To rebuild: `composer install` and `npm install --legacy-peer-deps && npm run build` inside each plugin.

Requires WordPress 6.9+ and PHP 8.1+.

## Releases (production ZIPs)

Each plugin has its own **release branch** holding only its production files (no specs, tests, docs, source or `node_modules`):

| Plugin | Release branch | ZIP |
|---|---|---|
| Devxpert MCP | `release/devxpert-mcp` | GitHub Releases → `devxpert-mcp-v<version>` |
| Devxpert Abilities Manager | `release/devxpert-abilities-manager` | GitHub Releases → `devxpert-abilities-manager-v<version>` |

How it works: every push to `main` that changes a plugin runs **Actions → Release plugins**, which packages that plugin, updates its release branch, and attaches `<plugin>-<version>.zip` to a GitHub Release. To ship a new version, bump `Version:` in the plugin's main PHP file (and its `*_VERSION` constant) and push. Without a version bump the ZIP on the current release is refreshed. You can also run the workflow by hand from the Actions tab.

Use the ZIP from **Releases**, not GitHub's "Download ZIP" button on a branch: that one names the folder after the repo and branch, and WordPress would install it under the wrong folder name.

Build a ZIP locally:

```bash
.github/scripts/build-release.sh devxpert-mcp            # package committed vendor/ and build/
.github/scripts/build-release.sh devxpert-mcp --build    # rebuild Composer + JS first
# → dist/devxpert-mcp-<version>.zip
```

Files left out of a package are listed in each plugin's `.distignore`.

## Adding a password to "Activate Pro"

See `devxpert-mcp/admin/Partials/ProActivation.php`:

- `devxpert_pro_activation_form_fields` — print a password field in the form.
- `devxpert_pro_activation_allowed` — return `true` to allow, or a `WP_Error` to refuse.

## Credits

Based on AcrossAI MCP Manager, AcrossAI Abilities Manager and AcrossAI Pro by AcrossAI, licensed GPL-2.0-or-later. These modified versions are distributed under the same licence.
