# Ai-test — Zoctech AI & MCP plugins

Two WordPress plugins that connect AI assistants (Claude, ChatGPT, Gemini, Grok, Cursor and others) to a WordPress site over MCP.

| Folder | Plugin | What it does |
|---|---|---|
| `zoctech-mcp-manager/` | **Zoctech MCP Manager** | MCP servers, connectors (OAuth), access control, logs, Quick Connect wizard. Includes the **Pro** module in `pro/` (Fleet, n8n, MCP embeds, membership access rules, extra integrations), switched on with the **Activate Pro** button on the Zoctech dashboard. |
| `zoctech-abilities-manager/` | **Zoctech Abilities Manager** | The library of WordPress abilities the MCP servers expose, with per-ability controls. |

## Install

1. Copy both folders into `wp-content/plugins/`.
2. Activate **Zoctech MCP Manager** and **Zoctech Abilities Manager**.
3. Open **Zoctech → Connect** to link an AI assistant.
4. Optional: **Zoctech** dashboard → **Activate Pro**.

`vendor/` (Composer) and `build/` (compiled JS/CSS) are committed so the plugins run as-is. To rebuild: `composer install` and `npm install --legacy-peer-deps && npm run build` inside each plugin.

Requires WordPress 6.9+ and PHP 8.1+.

## Adding a password to "Activate Pro"

See `zoctech-mcp-manager/admin/Partials/ProActivation.php`:

- `zoctech_pro_activation_form_fields` — print a password field in the form.
- `zoctech_pro_activation_allowed` — return `true` to allow, or a `WP_Error` to refuse.

## Credits

Based on AcrossAI MCP Manager, AcrossAI Abilities Manager and AcrossAI Pro by AcrossAI, licensed GPL-2.0-or-later. These modified versions are distributed under the same licence.
