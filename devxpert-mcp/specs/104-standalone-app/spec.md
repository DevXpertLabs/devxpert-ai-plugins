# Feature 104: Devxpert app outside wp-admin

**Status**: Built 2026-12-21. Continues feature 103, whose frame it reuses.

## Why

Feature 103 put the app's navigation inside wp-admin, so people saw a dashboard inside a dashboard.

## Requirements

- **FR-001**: The app has its own address, `/devxpert-ai/`, with its own login page. With plain permalinks it is `/?devxpert-app=1`.
- **FR-002**: The app shows no WordPress menu, toolbar or footer.
- **FR-003**: Activation creates a "Devxpert AI" role with the administrator's capabilities.
- **FR-004**: Users with only that role are sent from wp-admin to the app. Exceptions: form handlers, uploads, their own profile, and approving an application password.
- **FR-005**: Administrators can use both. The MCP pages now open in the app for everyone, and old links keep working.
- **FR-006**: The app includes Abilities and Integrations when Devxpert Abilities Manager is active.

## Decisions

- The app runs the registered admin page callbacks and does the steps of `wp-admin/admin.php` itself (`AppPage::render_screen()`). No screen is written twice.
- `admin_url( 'admin.php...' )` is filtered while the app renders. That is how existing links, forms and redirects stay in the app.
- The address is matched on `wp_loaded`, so there is no rewrite rule to flush.
- An existing role is never reset, so capabilities an owner removes stay removed, also after deactivating and activating.
- The role is removed on deactivation. Without the plugin it would be a plain administrator.

## Security

- Keeping the role out of wp-admin changes what its users see. It is **not** a permission boundary: they hold administrator capabilities and can use them through the REST API. Give the role only to people you would make administrators.
- The login form uses `wp_signon()`, so login limits and two-factor plugins still run. Wrong names and wrong passwords give the same message.
- App responses are not cached, cannot be framed by other sites, and are not indexed.

## Known limits

- The user's profile is still the WordPress profile page, without the menu.
- Notices from other plugins do not show in the app.
- A site page with the address `/devxpert-ai/` would be hidden by the app.
