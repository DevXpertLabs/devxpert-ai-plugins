# F108 — WordPress.org readiness report

Branch `feature/108-remove-acrossai` (PR #2, into `feature/107-screen-content`). Release 0.5.0.

## Result

| Check | Result |
|---|---|
| Plugin Check 2.2.0, static + runtime, on the release zip installed on an empty site | **0 errors**, 106 warnings (all reviewed, see below) |
| PHPUnit suites | Same as `main`. `activity-log-db` has the same 1 error and 5 failures as `main`. |
| PHPStan (`includes/`, `admin/`, `public/`, main file) | No errors |
| PHPCS on changed files | No new findings |
| `npm run validate-packages` | Pass |
| Fresh install, plain permalinks | Activate → wizard → create server → enable → link → client `initialize` + `tools/list` OK |
| Fresh install, pretty permalinks | Client `initialize` + `tools/list` OK |
| Uninstall, default | Plugin files and the Devxpert AI role removed; data kept on purpose |
| Uninstall, "Delete all data" on | 0 tables, 0 options, 0 transients left |

Plugin Check started at 1,898 errors and 161 warnings.

## What changed on this branch

- Removed every AcrossAI mention and credit.
- The bundled module is now "Advanced features", free for everyone. The license stub, licence checks and Freemius code
  are gone. It is a plain on/off switch; the stored option `devxpert_pro_active` is unchanged.
- Text domain is `devxpert-mcp` everywhere (PHP, `lib/main-menu`, `pro/src` JS, block.json).
- Readme: name "Devxpert MCP", `== Development ==` (source link and build steps), `== External services ==`, short
  upgrade notices.
- No Google Fonts in this plugin or in Devxpert Abilities Manager's copy of the menu library.
- ABSPATH guards moved near the top of 16 files; translator comments; numbered placeholders.
- `$_GET` / `$_POST` / `$_SERVER` reads unslashed and sanitized; uninstall and template loop variables prefixed.
- `pro/` now builds from source with `npm run build` (`pro/webpack.config.js`). The Embeds tab master switch is a
  `ToggleControl`: the installed `@wordpress/dataviews` `DataForm` crashed that tab (React #130). This is a deliberate
  deviation from the DataForms UI contract for one field.
- Bugs found by the fresh-install test and fixed (they also exist on `main`):
  - Wizard first screen showed "No route was found" on plain permalinks (query string glued onto `rest_route`).
  - Wizard "Paste a link" gave `/wp-json/…`, which serves the home page on plain permalinks.
  - "Delete all data on uninstall" left transients behind.

## Warnings left (106), and why

| Count | Rule | Why it stays |
|---|---|---|
| 56 | `PluginCheck.Security.DirectDB.UnescapedDBParameter` | Table names from `$wpdb->prefix` + constants, schema `ALTER`s with fixed DDL, `IN()` lists built with `intval`, column names from an allowlist. Values go through `prepare()`. |
| 19 | `PrefixAllGlobals.DynamicHooknameFound` | Hook names come from class constants that are already prefixed. |
| 7 | `PrefixAllGlobals.NonPrefixedHooknameFound` | Firing other plugins' own hooks on purpose (cache purges, LearnDash, MailerPress, BuddyBoss, GeoDirectory). |
| 12 | `SlowDBQuery.*`, `PostNotIn_exclude` | Meta queries inside on-demand abilities, not on page loads. |
| 5 | `UnfinishedPrepare`, `InterpolatedNotPrepared` | MailerPress queries: `WHERE` built from fixed fragments with placeholders; values prepared. |
| 2 | `load_plugin_textdomain` | Kept so translations bundled in `languages/` still load. |
| 2 | `VariableConstantNameFound` | The `define()` helper in `Main.php`; every name passed in is prefixed. |
| 1 | `NonPrefixedConstantFound` `DONOTCACHEPAGE` | Core cache-plugin convention. |
| 1 | `NonPrefixedVariableFound` `$page_hook` | Sets the WordPress core global on purpose. |
| 1 | `NonPrefixedVariableFound` `$message_paragraph` | Template variable inside a method scope; a unit test pins the template text, so left as is. |

## Answers for the WordPress.org reviewer

- **What is `/devxpert-ai/`?** The plugin's own screens at a separate address, without the wp-admin frame. It is a
  normal WordPress request: a logged-out visitor gets the login form, and a user without the plugin capability is
  refused. All the old `wp-admin/admin.php?page=…` links still work.
- **What is the "Devxpert AI" role?** An optional role for people who manage AI connections but should not get the
  rest of wp-admin. It is created on activation, removed on deactivation, and never given to anyone automatically.
- **What is the "Advanced features" switch?** Extra modules (embeds block and shortcode, n8n, Fleet) bundled in the
  same plugin, off by default. Turning them on needs no key, account or payment, and all code is in the zip.
- **External services?** None by default. See `== External services ==` in the readme: only the AI clients the site
  owner connects, the client description document fetched when such a client connects, and Fleet when paired.
- **Data on uninstall?** Kept unless the owner ticks "Delete all data on uninstall".

## Open items for the owner

1. **Upload**: the owner submits the zip at wordpress.org/plugins/developers/add/ from their own account.
2. **Screenshots**: `.wordpress-org/screenshot-*.png` and the readme captions show the screens from before the
   redesign. Retake them (and rewrite the captions) before or right after approval.
3. **Icon**: only `icon.svg` exists. Add `icon-128x128.png` and `icon-256x256.png` as fallbacks.
4. **Free key idea**: not built. A key, even a free one, to unlock code that already ships is likely to be rejected
   under Guidelines 5 and 7. An optional sign-up form that unlocks nothing is fine.
5. **Fresh-install first screen**: a new site has no servers, so step 1 offers only "Create a new server". It works,
   but a pre-made default server would make the first run shorter. Product choice, not a compliance issue.
6. **Library copies**: Devxpert Abilities Manager ships its own `lib/main-menu`; its Google Fonts fix is on branch
   `fix/abilities-manager-google-fonts` (commit `38d76f9`), not yet merged or pushed.
7. PR #1 (107 → main) and PR #2 (108 → 107) are open; merging is the owner's call.

## Not done

- PHP error logs from the empty test site were not read in the last runs: the session's rules block reading `*.log`
  files. Earlier runs on both test sites showed no plugin PHP errors. Browser checks reported no plugin JS errors.
