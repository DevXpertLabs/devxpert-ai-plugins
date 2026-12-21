# Plan

1. `_tokens.scss` holds the values. `devxpert-token('name')` returns `var(--devxpert-mcp-name, literal)`, so a stylesheet still works where the token layer is not loaded.
2. `admin-theme.scss` defines the properties on `body.devxpert-mcp-admin` and maps wp-admin's own theme colour to the brand.
3. `Admin\Main::brand_body_class()` adds the class and `maybe_enqueue_admin_theme()` loads the file. Both use `is_branded_screen()`. The hook is wired in `includes/Main.php`.
4. Wizard rules are scoped under `.devxpert-mcp-quick-connect-wrap`, because Devxpert Abilities Manager loads a wizard stylesheet with the same `.qs-*` names on the same page.
5. Files under `vendor/` are not edited. The access-control package is recoloured from `admin-theme.scss`.
