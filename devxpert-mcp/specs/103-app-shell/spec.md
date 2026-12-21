# Feature 103: App-style screens and navigation

**Status**: In progress. Stage 1 of 5 done 2026-12-21.

## Why

The plugin took five places in the Devxpert menu, up to nine tabs per server and up to three stacked rows of tabs on the connection screen. There was no page that said whether the plugin was working.

## Requirements

- **FR-001**: One menu entry, MCP, opens Home. Servers, Clients, Activity, Troubleshoot and Settings are in the app's side navigation.
- **FR-002**: Every URL that worked before still works, including links from Devxpert Abilities Manager.
- **FR-003**: Home shows setup steps left, problems, servers and recent activity. Every figure comes from the database, and empty states say what to do next.
- **FR-004**: The nine server tabs become six sections: Overview, Connect, Capabilities, Access, Activity, Settings. Tabs added through `devxpert_mcp_server_tabs` still appear.
- **FR-005**: Choosing a connection method and client does not use stacked tab rows.
- **FR-006**: No screen scrolls sideways at 375, 782 or 1280px.

## Decisions

- `page=devxpert_mcp` stays the server list. Home has its own slug, `devxpert_mcp_home`.
- Old pages are registered as before and removed from the menu on `admin_head`. Removing them on `admin_menu` would make WordPress refuse to open them.
- Home gets its place in the menu through the shared `devxpert_menu_order` filter.
- Settings stays on the shared Devxpert Settings page, because sibling plugins save through the same option group.
- Home previews recent activity as a plain list. The full DataViews table is on Activity.

## Out of scope

REST, OAuth, the database, PHP folder layout, and the screens of other Devxpert plugins.
