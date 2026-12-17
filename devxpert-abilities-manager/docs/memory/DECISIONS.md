# Decisions

---

### 2026-07-25 — Ability slug convention: `devxpert/<verb>-<subject>` (DEC-SLUG-CONVENTION-VERB-FIRST)

**Context**
Pre-0.0.16 ability slugs were inconsistent: ~140 subject-first (`site-title-get`), ~80 verb-first (`create-post`), with internal outliers in most categories. The 27-character namespace `devxpert-abilities-manager/` carried heavy token overhead on every LLM tool manifest (219 abilities × ~18 wasted chars per slug ≈ 4 KB per discovery response). The user's own inspection of the Custom Abilities admin page prompted the standardisation: labels read verb-first ("Get Site Title") but slugs read subject-first (`site-title-get`), and the JS `SLUG_PREFIX` constant hardcoded the wrong prefix (`devxpert-abilities/`) causing the input field to display the entire slug instead of just the suffix.

**Decision**
Every ability slug in this plugin adopts the form `devxpert/<verb>-<subject>[-<qualifier>]` where:
- `devxpert` is the plugin's owned namespace (9 chars). Sibling Devxpert-org plugins use their own distinct prefixes (`devxpert-buddyboss-abilities/*`, `devxpert-mcp/*`, etc.) — no collision risk.
- `<verb>` comes from a controlled vocabulary: `get` / `list` / `create` / `update` / `set` / `delete` / `search` / `find` / `activate` / `deactivate` / `install` / `flush` / `reset` / `approve` / `unapprove` / `mark` / `upload` / `download` / `run` / `explain` / `refresh` / `check` / `read` / `edit` / `rollback` / `reinstall` / `optimize` / `extract` / `audit` / `inspect` / `bulk` / `assign` / `link` / `apply` / `review` / `rename` / `manage` / `copy`.
- `<subject>` is a kebab-case noun phrase describing the resource acted on.
- `<qualifier>` (optional) disambiguates when subject is ambiguous (e.g. `list-cpt-item-revisions`).

Rationale: matches the WordPress core MCP adapter's built-ins (`mcp-adapter/discover-abilities`, `mcp-adapter/get-ability-info`, `mcp-adapter/execute-ability`) and the broader function-calling / MCP tool-use ecosystem where every major spec (OpenAI, Anthropic, MCP) uses verb-first names. Slug now reads the same word order as the ability's `label`, so agents that hash the description into slug guesses succeed instead of missing.

**Scope**
All abilities registered by `devxpert-abilities-manager` (both plugin-shipped and user-created via the admin UI). Class file names AND PHP class names also flip to verb-first to match slugs (e.g. `Site_Title_Get.php` → `Get_Site_Title.php`, `class Site_Title_Get` → `class Get_Site_Title`). Sibling Devxpert plugins are NOT retroactively renamed — each owns its own convention.

**Reconsider if**
A future sibling Devxpert plugin needs to register abilities under `devxpert/*` — at that point either this plugin's prefix moves to something more specific, or the sibling adopts its own dedicated prefix (preferred, follows existing convention).

**Evidence**
- `specs/058-slug-rename-verb-first/` (spec, plan, tasks, memory-synthesis).
- PR [#88](https://devxpert.com//pull/88) commits f401e09 → bc23e6e → 88dd7c0.
- WP core reference: `mcp-adapter/discover-abilities`, `mcp-adapter/get-ability-info`, `mcp-adapter/execute-ability` — same structural convention (namespace = plugin slug, suffix = verb-noun).

---

### 2026-06-30 — Entry-file `plugins_loaded P0` bootstrap allowed for shared top-level menu packages (DEC-EXTERNAL-PACKAGE-HOOK-CTOR scope extension)

**Context**
Feature 038 adopts `devxpert-co/main-menu` as a SHARED top-level admin menu and Settings host that multiple Devxpert plugins will consume. The original `DEC-EXTERNAL-PACKAGE-HOOK-CTOR` (Feature 026) covered constructor-self-registering external packages instantiated inside `Main::define_admin_hooks()` with a `class_exists()` guard. That works for AddonsPage (`devxpert-co/addons-page`) because its submenu attaches under any priority-10 parent. The MenuRegistrar in `devxpert-co/main-menu` registers the SHARED PARENT itself — which must exist before any plugin's `admin_menu` priority-10 submenu hooks fire. By the time `Main::__construct()` runs (default `plugins_loaded` priority 10), it is too late to register the parent for other consumers binding submenus on `admin_menu` P10.

**Decision**
Extend `DEC-EXTERNAL-PACKAGE-HOOK-CTOR` to permit entry-file `plugins_loaded` priority-0 bootstraps for external Composer packages that supply a SHARED top-level menu (or any shared admin-surface anchor that must exist before consumer plugins bind to it). The bootstrap MUST: (a) live in the plugin entry file, NOT inside `includes/Main.php`, so the package is the canonical owner of the shared surface independent of any single consumer's Loader; (b) wrap the instantiation in BOTH `class_exists( $fqcn, false )` AND `did_action( '<scoped_bootstrap_action>' )` paired guards per `PATTERN-SHARED-MENU-CONSUMER-IDEMPOTENCY`; (c) fire `do_action( '<scoped_bootstrap_action>' )` after successful instantiation; (d) include an inline comment citing this decision ID.

**Scope**
`devxpert-co/main-menu` (Feature 038) and any future shared admin-surface package that follows the same architecture. Does NOT extend to `devxpert-co/addons-page` — that one keeps the original `define_admin_hooks()` placement because its menu is per-consumer, not shared.

**Evidence**
- `devxpert-abilities-manager.php` lines ~100-129 (the entry-file bootstrap).
- `specs/038-devxpert-main-menu-integration/plan.md` Complexity Tracking row.
- Cross-references `PATTERN-SHARED-MENU-CONSUMER-IDEMPOTENCY` for the guard structure.

---

### 2026-06-30 — Internal Devxpert org packages exempt from "wait for v1.0.0" with audit + SHA pin (DEC-STABLE-UPGRADE-WINDOW scope exception)

**Context**
The original `DEC-STABLE-UPGRADE-WINDOW` says "Prioritize first stable releases (v1.0.0, v1.0.1) when upgrading from dev branches" — written for external third-party dependencies. Feature 038 needs `devxpert-co/main-menu` at v0.0.4 (mid-implementation upgrade from v0.0.2 to consume the new tabs feature). The package is internal Devxpert org code, not external third-party.

**Decision**
Internal Devxpert-org packages (`devxpert-co/*`) are exempt from the v1.0.0 wait when ALL of the following hold: (a) maintainer and consumer are under the same org's release control; (b) the consumer pins a specific audited commit SHA via composer.lock's `dist.reference` — NOT just a semver range; (c) the consumer performs a vendor audit (capability gates, output escaping, no forbidden patterns, form/nonce delegation) before the pin lands, and records the audit outcome in the feature's security review file. If any condition is missing, the original `DEC-STABLE-UPGRADE-WINDOW` rule applies.

**Scope**
All `devxpert-co/*` packages while they remain pre-v1.0.0. Once a package cuts v1.0.0, revert to the standard upgrade-window rule for subsequent bumps.

**Evidence**
- `composer.json` Feature 038 commit — `devxpert-co/main-menu: ^0.0.4`.
- `composer.lock` — `dist.reference: a2c02cf178dd8bf44e1416ceaad00dcb5b279fe3` (audited SHA).
- `specs/038-devxpert-main-menu-integration/security-review-plan.md` "Vendor Audit" section.

---

### 2026-06-30 — Hardcoded submenu hook_suffix strings depend on the parent's menu title, not its slug (DEC-MENU-HOOK-SUFFIX scope note)

**Context**
The original `DEC-MENU-HOOK-SUFFIX` says "Hardcode `toplevel_page_{slug}`; avoid `get_hook_suffix()` coupling". Feature 038 hardcodes SUBMENU suffix strings (`devxpert_page_devxpert-abilities-manager`, `devxpert_page_devxpert-settings`) in `admin/Main.php` — not the top-level form covered by the original decision.

**Decision (scope note, not new rule)**
WordPress derives submenu hook suffixes via `get_plugin_page_hookname()` as `sanitize_title( parent_menu_title ) . '_page_' . menu_slug`. For pages registered under the `devxpert-co/main-menu` parent (menu title `'Devxpert'`), `sanitize_title( 'Devxpert' ) === 'devxpert'` — a lucky coincidence with the parent slug itself. If the host package ever renames its parent menu title, BOTH hardcoded suffix strings in `admin/Main.php` MUST update with it.

**Mitigation**
Feature 038 quickstart Q-005 mandates a pre-commit verification step: temporarily log `$hook_suffix` from `admin_enqueue_scripts` on both pages and confirm equality with the hardcoded strings. Future work: consider lifting this into a PHPUnit guard that asserts the sanitize_title-of-parent-title equals the slug fragment of the hardcoded suffix.

**Scope**
All submenu pages registered under host-owned parent menus where the consumer hardcodes hook_suffix strings. Does NOT change the rule itself — the hardcoded strings remain preferred over `get_hook_suffix()` coupling per the original decision.

**Evidence**
- `admin/Main.php` `is_manager_page()` and `is_settings_page()` (inline comments document the parent-title dependency).
- `specs/038-devxpert-main-menu-integration/quickstart.md` Q-005.
- `BUG-LIBRARY-HOOK-SUFFIX` (the original warning that motivated the verification step).

---

### 2026-06-04 — External Composer packages that self-register hooks may bypass the Loader (DEC-EXTERNAL-PACKAGE-HOOK-CTOR)

**Context**
Feature 026 integrates `wpboilerplate/addons-page` by calling `new \WPBoilerplate\AddonsPage\AddonsPage(menu_slug, plugin_file)` directly inside `define_admin_hooks()`. The AddonsPage constructor's private `boot()` method calls `add_action()` / `add_filter()` directly, bypassing `$this->loader`. This technically violates the Boot Flow Rule ("includes/Main.php is the single source of all hook registration via the Loader").

**Why the Boot Flow Rule cannot be satisfied here**
The `boot()` method is `private` — it is not accessible for Loader wiring. The package does not expose individual hookable methods (unlike `McpServersList::collect()` or `RestEndpoint::register()`). The only public API is the constructor. Creating an adapter class with `plugins_loaded P25` hook-wiring is feasible but adds fragility: it ties the adapter to the package's hook timing assumptions, and the spec explicitly calls for direct instantiation in `define_admin_hooks()`.

**Decision**
External Composer packages whose sole API is a constructor that self-registers hooks MAY be instantiated directly inside `define_admin_hooks()` without going through the Loader. The instantiation point MUST still live in `includes/Main.php` to preserve single-entry-point traceability. The call MUST be wrapped in a `class_exists()` guard per Constitution §V Integration Resilience. A code comment MUST explain the deviation.

**Scope**
`wpboilerplate/addons-page` (Feature 026). ARCH-ADV-001 is NOT extended — that deviation covers internal processor classes with conditional PATH A/B boot logic. This is a separate, narrower deviation scoped to external packages only.

**Rule**
When integrating a Composer package whose constructor self-registers hooks: (1) instantiate directly in `define_admin_hooks()`; (2) wrap in `class_exists()`; (3) add a comment citing this decision ID; (4) do not create an intermediate adapter unless the package's hook timing makes direct instantiation unsafe.

**Evidence**
`includes/Main.php` — AddonsPage block after the Settings submenu section;
`specs/026-addons-page-integration/spec.md` — FR-004, FR-005, FR-006.
Feature 030: package rebranded to `devxpert-co/addons-page` (FQCN: `\Devxpert_Addon\AddonsPage`); pattern preserved unchanged.

---

### 2026-05-24 — Abilities module is now the single source of truth for override DB logic (DEC-012-SUPERSESSION)

**Context**
Spec 009 originally had `Devxpert_Abilities_Query` reuse `Devxpert_Sitewide_Schema` and `Devxpert_Sitewide_Row` to avoid duplication (Feature 012 clarification Q3). Feature 012 supersedes that design by decommissioning the Sitewide module entirely and making `includes/Modules/Abilities/Database/` fully self-contained with its own Table, Schema, Row, and Query classes.

**Decision**
`Devxpert_Abilities_Query` (and its companion Table/Schema/Row classes) is the authoritative and only BerlinDB entry point for the `wp_devxpert_abilities` table. The Sitewide DB classes (`Devxpert_Sitewide_Table`, `Devxpert_Sitewide_Schema`, `Devxpert_Sitewide_Row`, `Devxpert_Sitewide_Query`) were deleted in Feature 012. The Override Processor (`Devxpert_Ability_Override_Processor`) and Access Control wrapper (`Devxpert_Abilities_Access_Control`) now live in `includes/Modules/Abilities/`.

**Rule**
All future features that need override persistence, enforcement, or access-control injection MUST use the Abilities module classes. No new Sitewide module classes should be created.

**Where to look next**
`includes/Modules/Abilities/Database/Devxpert_Abilities_Query.php` (canonical DB layer),
`includes/Modules/Abilities/Devxpert_Ability_Override_Processor.php` (enforcement),
`specs/012-refactor-sitewide-abilities/` (full feature plan and security constraints).

---

### 2026-05-22 — BerlinDB Table singletons must NOT have a private constructor (DEC-TABLE-SOFT-SINGLETON)

**Context**
`Devxpert_Activator` calls `(new Devxpert_Abilities_Table())->maybe_upgrade()` directly. Adding `private function __construct()` to `Devxpert_Abilities_Table` — even as part of enforcing the singleton pattern — causes a fatal error because Activator is not a subclass and cannot call a private constructor. FR-015 forbids touching Activator.

**Decision**
BerlinDB `Table` subclasses in this plugin use a **soft singleton**: `$_instance` + `instance()` are present but no `private function __construct()` is added. Singleton behaviour is convention-enforced, not language-enforced. This is the required pattern for any Table class that is also instantiated via `new` elsewhere (e.g., in Activator or tests).

BerlinDB `Query`, `Schema`, and `Row` subclasses are free to use private constructors because they are never directly instantiated via `new` outside their own `instance()` method.

**Rule**
- `Devxpert_Abilities_Table` and any future `*_Table` class: **no `private function __construct()`**
- `*_Query` classes: private constructor is fine (always accessed via `::instance()`)
- `*_Row` / `*_Schema` classes: BerlinDB instantiates these internally — do not add constructors that break parent behaviour

**Future mistake prevented**
Architecture reviews flagging "missing private constructor" on a Table class MUST check whether any other class calls `new ClassName()` before adding the private constructor. If they do, keep the soft singleton pattern.

**Evidence**
Feature 008 (2026-05-22): Adding `private function __construct()` to `Devxpert_Abilities_Table` caused a PHP fatal error on plugin activation — `Devxpert_Activator::activate()` calls `new Devxpert_Abilities_Table()` directly. Fix: remove private constructor, keep `instance()` method.

**Where to look next**
`includes/Devxpert_Activator.php` (direct instantiation),
`includes/Modules/Abilities/Database/Devxpert_Abilities_Table.php` (soft singleton example)

---

### 2026-05-22 — JSON registry fields get a 64 KB size guard at the DB layer (DEC-JSON-SIZE-GUARD)

**Context**
TASK-SEC-001 (security review, Feature 008): `save_override()` now encodes four registry-driven JSON fields instead of one hardcoded `mcp_servers` field. The reviewer flagged that oversized payloads could flow through the expanded path without a DB-layer boundary.

**Decision**
Add a 64 KB `strlen()` guard inside the JSON registry loop in `save_override()`. If `wp_json_encode()` produces a string longer than 65 536 bytes, store `null` for that field and continue (same behaviour as encode failure). This mirrors the 64 KB php_code size limit stated in the spec and is belt-and-suspenders only — caller-side (REST layer) validation remains required and is the primary enforcement point (N4 advisory).

**Rule**
The constant `$max_json_bytes = 65536` is defined locally in `save_override()`. If ever changed, update both the DB layer and the REST validator (Spec 009 `Devxpert_Abilities_Validator`).

**Why not depth-limit here?**
`json_decode()` default max depth is 512. Enforcing a lower depth limit at the DB layer requires a recursive check or try/catch that adds complexity with low marginal gain for admin-only data. Depth validation is delegated to Spec 009's `validate_schema()`.

**Where to look next**
`Devxpert_Abilities_Query::save_override()` (JSON registry loop),
`Devxpert_Abilities_Validator` (Spec 009 — depth validation)

---

### 2026-05-22 — by_source() is an authorization-free DB helper; all callers must gate it (DEC-BY-SOURCE-AUTHZ)

**Context**
TASK-SEC-002 (security review, Feature 008): `by_source()` is public and returns all matching records with no built-in capability check. The reviewer flagged that a future caller could accidentally expose ability metadata without a permission gate.

**Decision**
Keep `by_source()` as a raw DB-layer helper with no internal capability check. The authorization contract is documented in the docblock with an explicit `AUTHORIZATION CONTRACT` header naming the risk (OWASP A01:2025) and the canonical gate (REST `permission_callback`). This is the same pattern as all other Query methods in the plugin.

Adding a capability check inside the DB layer would couple access-control logic to the query layer, break server-side internal callers (e.g., the Processor which runs before a user context exists), and violate separation of concerns.

**Rule**
Every public method on `*_Query` classes is an authorization-free data accessor. Access control belongs in the REST controller `permission_callback` or the admin page capability check — never inside the Query class.

**Where to look next**
`Devxpert_Abilities_Query::by_source()` (docblock with AUTHORIZATION CONTRACT note),
`Devxpert_Abilities_Rest_Controller::check_permission()` (Spec 009 — canonical gate)

---

---

### 2026-05-25 — Description field validation: shared constant and method (DEC-DESCRIPTION-VALIDATION-PATTERN)

**Context**
Feature 013 introduced end-to-end required-field validation for the description field. The validation contract must be consistent between PHP (server) and React (client).

**Decision**
PHP: `DESCRIPTION_MAX_LENGTH = 1000` constant on `Devxpert_Abilities_Validator` + `validate_description()` static method. Rules: `null` → return `true` (valid for PATCH; absence means no-op), empty/whitespace-only → `WP_Error`, length > 1000 → `WP_Error`. Client: `maxLength={1000}` on the description `<textarea>`. Server and client enforce the same 1000-char limit independently — if the limit changes, update both.

**Rule**
The constant `DESCRIPTION_MAX_LENGTH` is the single source of truth for the server limit. The matching `maxLength` attribute in `AbilityForm.jsx` must be kept in sync manually — there is no runtime link between them.

**Evidence**
Feature 013 T002–T005. `includes/Utilities/Devxpert_Abilities_Validator.php` (validate_description), `src/js/abilities/components/AbilityForm.jsx` (description textarea maxLength).

**Where to look next**
`includes/Utilities/Devxpert_Abilities_Validator.php` (DESCRIPTION_MAX_LENGTH, validate_description),
`src/js/abilities/components/AbilityForm.jsx` (description textarea, maxLength prop).

---

### 2026-05-25 — AbilityForm.jsx save button depths differ by context (DEC-HACTIONS-BUTTON-DEPTH)

**Context**
Feature 013 T015 required modifying the primary save button in `AbilityForm.jsx`. The button's indentation depth depends on which container it lives in.

**Decision**
Two distinct button depth conventions in `AbilityForm.jsx`:
- `.hactions` primary save button: 5-tab `<button` indent + 6-tab attributes
- `sbox` sidebar buttons: 9-tab `<button` indent + 10-tab attributes

These are the verified depths. Always confirm the actual depth before constructing a str_replace for any save button in this file.

**Rule**
Do not assume button depth from context name alone. Read the target element's raw indentation before str_replace.

**Evidence**
Feature 013 T015 — str_replace mismatches on the `.hactions` save button resolved by reading actual depths.

**Where to look next**
`src/js/abilities/components/AbilityForm.jsx` (.hactions div, sbox containers).

## Entry Lifecycle

Each decision follows this lifecycle:

```
Active → Needs Review → Superseded → (pruned)
```

- **Active**: The decision is current and must be honored by all features and AI agents.
- **Needs Review**: Implementation reality or new context suggests this decision may be outdated. It should still be honored until reviewed and explicitly changed.
- **Superseded**: A newer decision has replaced this one. Keep it for historical context until the next audit, then consider pruning.
- **Pruned**: During an audit, remove superseded entries that no longer provide historical value. This keeps the file focused.

### When to change status

| Current Status | Change To    | When                                                                                                       |
| -------------- | ------------ | ---------------------------------------------------------------------------------------------------------- |
| Active         | Needs Review | Verified implementation or tests contradict the decision, or recurring features follow a different pattern |
| Active         | Superseded   | A newer decision explicitly replaces this one                                                              |
| Needs Review   | Active       | Team confirms the decision still holds after review                                                        |
| Needs Review   | Superseded   | Team confirms a replacement decision                                                                       |
| Superseded     | _(remove)_   | Audit finds no remaining historical value                                                                  |

### Rules

- Never delete an Active decision without replacing or superseding it.
- Never silently ignore a decision. If it feels wrong, mark it Needs Review and resolve it.
- Keep at most 3–5 Superseded entries for context. Prune older ones during audits.

---


---

## Active Decisions

### 2026-05-16 — AC rule-gated permission_callback injection (DEC-PERM-CB)

**Status**: Active

**Why this is durable**
Any future class that wants to enforce access-control rules saved from the Manager's Access Control tab at WP ability registration time must follow this pattern.

**Decision**
`inject_override_args()` checks `AccessControlManager::get_query()->get_rule('devxpert-abilities', $slug)` (from `wpb-access-control`) at ability registration time. If `$rule['key']` is non-empty, a static closure is injected as `$args['permission_callback']`. The closure calls `user_has_access(get_current_user_id(), 'devxpert-abilities', $slug)` at ability-check time. Fails open (`return true`) when `get_manager()` returns null (library absent). The check runs independently of the override row — an ability with no DB override record can still have an AC rule.

**Tradeoffs**
Fail-open preserves access when the library is absent but means an unavailable library is invisible to site admins. Deny-by-default would require a deliberate change to this function.

**Future mistake prevented**
Do not guard the permission_callback injection inside the `isset($_overrides_cache[$slug])` block — it must run even when no override record exists for the slug.

**Evidence**
Implemented in `includes/Modules/Abilities/Devxpert_Ability_Override_Processor.php::inject_override_args()` (2026-05-16). Verified PHPCS 0 errors, PHPStan L8 exit 0.

**Where to look next**
`includes/Modules/Abilities/Devxpert_Ability_Override_Processor.php` (inject_override_args),
`includes/Modules/Abilities/Devxpert_Abilities_Access_Control.php` (get_manager),
`vendor/wpboilerplate/wpb-access-control/src/AccessControlManager.php` (get_query, user_has_access),
`specs/004-ability-override-processor/spec.md` (FR-009).

---

### 2026-05-16 — Boot-conditional hook registration deviation (ARCH-ADV-001)

**Status**: Active

**Why this is durable**
Any processor class that needs PATH A/B conditional hook wiring will face this same Boot Flow Rule tension. Documenting why direct `add_filter`/`add_action` is acceptable here prevents false violation flags.

**Decision**
`Devxpert_Ability_Override_Processor::boot()` registers `wp_register_ability_args`, `wp_abilities_api_init`, and `mcp_adapter_expose_ability` hooks via direct WordPress API calls (`add_filter`/`add_action`), not through the Loader. This is an accepted deviation from the Boot Flow Rule. The Loader wires `plugins_loaded P20` (boot_hook) and three cache-bust hooks:
`devxpert_abilities_after_create`, `devxpert_abilities_after_update`,
`devxpert_abilities_after_delete` (all wired to `bust_cache_hook`). All downstream
hooks are registered conditionally inside `boot()` because the Loader cannot
express conditional registration (it always wires hooks).

**Tradeoffs**
Hooks in `boot()` are invisible to the Loader's hook inventory. Acceptable here because the hooks are simple, well-documented, and encapsulated within one class.

**Future mistake prevented**
Do not move `wp_register_ability_args` or `wp_abilities_api_init` registration into Main.php via the Loader — they would fire on PATH A (Manager REST) and corrupt the `_registry` layer shown in the Manager UI.
`ARCH-ADV-001` applies **only** to `Devxpert_Ability_Override_Processor` — it is not a recognized exemption for any other class. `Devxpert_Ability_Logger::boot()` had an `"ARCH-ADV-001 Exception"` comment; Feature 017 FIX-1 removed `boot()` entirely as a Boot Flow Rule violation. Do not add a `boot()` method with direct `add_filter`/`add_action` calls to any other feature class and cite ARCH-ADV-001 as justification.

**Evidence**
`includes/Modules/Abilities/Devxpert_Ability_Override_Processor.php::boot()`. Reviewed in governed-plan session 2026-05-17. `mcp_adapter_expose_ability` added in T016 (commit `2c9442e`, 2026-05-17). Logger `boot()` removed in Feature 017 FIX-1 (commit `cc3cd8f`, 2026-05-28).

**Where to look next**
`includes/Modules/Abilities/Devxpert_Ability_Override_Processor.php` (boot, is_manager_rest_request),
`includes/Main.php` (define_public_hooks — Loader wires only),
`specs/004-ability-override-processor/plan.md` (ARCH-ADV-001 note),
`specs/017-logger-constitution-fix/spec.md` (FIX-1 — Boot Flow Rule violation in Logger).


### 2026-05-17 — Fail-open library absence must be paired with an admin notice (DEC-FAIL-OPEN-NOTICE)

**Status**: Active

**Why this is durable**
Any future optional-library integration that fails open (passes permission checks when the library is absent) would silently invalidate rules admins have saved in the Manager UI. The pattern of pairing fail-open with a visible admin warning prevents this from being a recurring blind spot.

**Decision**
Any behavior that fails open when an optional library is absent MUST be paired with an `admin_notices` hook wired via the Loader that shows a `wp_admin_notice()` warning. The notice MUST be gated by `current_user_can('manage_options')` and a library availability check (e.g., `$this->is_available()`). The notice MUST clearly state: which library is absent, what enforcement is currently inactive, and what the admin needs to do to restore enforcement.

**Tradeoffs**
Fail-open preserves site functionality when a library is unavailable, which is the right default. The notice ensures that unavailability is not invisible to admins who have already configured rules that depend on the library.

**Future mistake prevented**
Do not add a new optional-library integration that fails open without also adding a companion `maybe_show_*_notice()` method wired to `admin_notices`. The notice is part of the feature contract, not optional polish.

**Evidence**
`Devxpert_Sitewide_Access_Control::maybe_show_library_notice()` added in commit `946fec1`. Wired to `admin_notices` via `$this->loader->add_action('admin_notices', $sitewide_ac, 'maybe_show_library_notice')` in `includes/Main.php::define_admin_hooks()`. Uses `wp_admin_notice()` (WP 6.4+ helper). Gated by `current_user_can('manage_options')` and `$this->is_available()`.

**Where to look next**
`includes/Modules/Sitewide/Devxpert_Sitewide_Access_Control.php` (maybe_show_library_notice, is_available),
`includes/Main.php` (define_admin_hooks — admin_notices wiring),
`specs/003-ability-access-control-tab/spec.md` (fail-open rationale),
`specs/004-ability-override-processor/spec.md` (DEC-PERM-CB — the fail-open decision this notice complements).

---



### 2026-05-17 — Cache-bust for write paths that skip devxpert_abilities_sitewide_after_save (W-001)

**Status**: Active

**Why this is durable**
`Devxpert_Ability_Override_Processor` caches overrides in a 12h transient. The `bust_cache_hook()` is wired to `devxpert_abilities_sitewide_after_save` — but delete and bulk-reset paths do not fire that hook. Any future REST endpoint that deletes or resets overrides without firing `after_save` must follow this same pattern.

**Decision**
REST controllers that perform delete or reset operations without triggering `devxpert_abilities_sitewide_after_save` MUST call `Devxpert_Ability_Override_Processor::bust_cache()` directly after the write succeeds. Current call-sites: `Devxpert_Sitewide_Override_Controller::delete_override()` (inside `if ( $deleted )`) and `Devxpert_Sitewide_Bulk_Controller::bulk_action()` reset branch (after `delete_override_by_slug()` returns).

**Tradeoffs**
Direct static call couples the REST controller to the processor class. Acceptable because it is a thin, well-named cross-concern with no conditional logic.

**Future mistake prevented**
Do not add a new delete/reset path and assume `bust_cache_hook` will fire — it will not unless `devxpert_abilities_sitewide_after_save` is explicitly triggered. Grep for `delete_override` and `bulk_action` reset branches when adding new write paths.

**Evidence**
T010 + T011 (commits on `004-ability-override-processor` branch). `bust_cache()` added to `Devxpert_Sitewide_Override_Controller::delete_override()` and `Devxpert_Sitewide_Bulk_Controller::bulk_action()` reset branch.

**Where to look next**
`includes/Modules/Sitewide/Rest/Devxpert_Sitewide_Override_Controller.php` (delete_override),
`includes/Modules/Sitewide/Rest/Devxpert_Sitewide_Bulk_Controller.php` (bulk_action reset branch),
`includes/Modules/Sitewide/Devxpert_Ability_Override_Processor.php` (bust_cache),
`specs/004-ability-override-processor/spec.md` (W-001 note).

---

### 2026-05-17 — Static-only processor with Loader-compatible instance wrappers (SEC-PLAN-002)

**Status**: Active

**Why this is durable**
The Loader requires an object instance as the callback target. Classes whose logic is entirely static (e.g., processor classes that share state across a request via static properties) must implement this wrapper pattern to remain Loader-compatible without converting all logic to instance methods.

**Decision**
Processor classes with all-static logic implement the singleton pattern and expose thin public instance wrapper methods (`boot_hook()` → `static::boot()`, `bust_cache_hook()` → `static::bust_cache()`). `Main.php` wires these instance wrappers via the Loader using a named variable (never inline `::instance()`). Direct static calls (`::bust_cache()`, `::boot()`) remain valid for cross-controller use. The singleton instance exists solely as a Loader-compatible hook target.

**Tradeoffs**
Adds wrapper boilerplate. Acceptable because it keeps all logic static (no instance state mutations during request processing), preserves Loader compatibility, and allows direct static calls from REST controllers without constructing a new instance.


### 2026-05-19 — Centralized exclusion utility with filter extensibility (DEC-PROTECTED-SLUGS-PATTERN)

**Status**: Active

**Why this is durable**
Any REST list endpoint that should exclude internal/protected resources will benefit from a centralized, filter-extensible exclusion utility. The pattern is reusable for future feature-gating (hidden ability categories, restricted MCP servers, private custom abilities).

**Decision**
Sensitive/internal resources that should be excluded from public REST list endpoints MUST be centralized in a single utility class with:
1. Static method returning protected items array
2. WordPress filter called at array-return time (allows third-party extensibility)
3. Static method for membership check (used by query layer + REST controller)
4. Defensive cast on filter result to enforce type contract

Pattern: `Devxpert_Protected_Abilities::get_protected_slugs()` returns array, then `apply_filters('devxpert_abilities_manager_protected_slugs', $default)`. Membership check: `is_protected($slug)` uses `in_array($slug, $protected_slugs, true)` with strict comparison.

**Tradeoffs**
Adds thin utility layer (72 LOC) vs. inline checks scattered across controllers. Thin layer accepted for DRY principle (Constitution §VI) and maintainability.

**Future mistake prevented**
Do not duplicate exclusion logic in multiple controllers. Do not inline the protected list — extract to a utility first. Do not use loose comparison in membership checks — always use `strict=true`.

**Evidence**
Implemented in `includes/Utilities/Devxpert_Protected_Abilities.php` (feature 005, commit `62d25ad`). Called from 2 locations: query layer (`Devxpert_Ability_Registry_Query::query()`) and REST controller (`Devxpert_Sitewide_Abilities_Controller::get_ability()`). Security review passed (SECURITY-REVIEW.md). PHPCS 0 errors, PHPStan L8 exit 0.

**Where to look next**
`includes/Utilities/Devxpert_Protected_Abilities.php` (get_protected_slugs, is_protected),
`includes/Utilities/Devxpert_Ability_Registry_Query.php` (query loop filtering),
`includes/Modules/Sitewide/Rest/Devxpert_Sitewide_Abilities_Controller.php` (get_ability 404 check),
`specs/005-hide-mcp-system-abilities/spec.md` (FR-004, FR-005).

---

### 2026-05-19 — Early 404 checks before database lookups in REST controllers (DEC-EARLY-404-REST-CHECK)

**Status**: Active

**Why this is durable**
Any REST controller that filters/excludes resources based on system policies will need to decide: check first (fail-fast) or check after lookup? Documenting the fail-fast pattern prevents unnecessary DB queries and information disclosure.

**Decision**
REST controllers that filter/exclude resources based on system policies MUST perform the exclusion check BEFORE any database lookup or expensive operation. Check must occur immediately after input sanitization. Pattern:

1. Sanitize input
2. Check exclusion policy immediately
3. Return 404 if excluded
4. Only then proceed with DB lookups

Example: `$slug = sanitize_ability_slug(...); if (is_protected($slug)) { return 404; } $ability = wp_get_ability(...);`

**Rationale**
Fail-fast approach provides multiple benefits:
- Prevents DB queries for internal/protected resources (performance)
- Consistent 404 response (client cannot distinguish "hidden" from "doesn't exist")
- Simpler to test and audit
- Reduces attack surface (no DB access for excluded resource)
- Prevents information disclosure (attacker cannot enumerate protected abilities)

**Tradeoffs**
Early check means information about whether slug is "hidden" vs "non-existent" is not revealed. This is intentional (prevents enumeration attacks), not a limitation.

**Future mistake prevented**
Do not check exclusion status after a successful lookup — this wastes a DB query and may leak information. Do not return different error codes for "hidden" vs "doesn't exist" — use consistent 404 for both.

**Evidence**
Implemented in `Devxpert_Sitewide_Abilities_Controller::get_ability()` (feature 005, commit `62d25ad`, lines 183–186). Security review confirmed no information disclosure (SECURITY-REVIEW.md). All three MCP adapter abilities correctly return 404 on manual testing.

**Where to look next**
`includes/Modules/Sitewide/Rest/Devxpert_Sitewide_Abilities_Controller.php` (get_ability method),
`includes/Utilities/Devxpert_Protected_Abilities.php` (is_protected check),
`specs/005-hide-mcp-system-abilities/spec.md` (FR-002, failure scenarios).

**Future mistake prevented**
Do not convert static processor methods to instance methods to avoid wrappers — this introduces instance state mutation risk in classes designed to be stateless across a request. Do not pass `::instance()` inline to the Loader — always assign to a named variable first.

**Evidence**
`Devxpert_Ability_Override_Processor::boot_hook()` and `bust_cache_hook()` added in T004 (feature 004). Wired in `includes/Main.php::define_public_hooks()` with named variable pattern. PHPStan L8 exit 0 confirms Loader `$component` (`object`) accepts the singleton instance.

**Where to look next**
`includes/Modules/Sitewide/Devxpert_Ability_Override_Processor.php` (boot_hook, bust_cache_hook, instance),
`includes/Main.php` (define_public_hooks — named variable wiring),
`specs/004-ability-override-processor/plan.md` (SEC-PLAN-002 note).


## Template

### YYYY-MM-DD - Decision title

**Status**
Active | Superseded | Needs review

**Why this is durable**
What cross-feature choice is likely to matter again?

**Decision**
What was decided and what boundary does it create?

**Tradeoffs**
What was gained, what was made harder, and when should this be reconsidered?

**Future mistake prevented**
What likely incorrect approach does this rule out?

**Evidence**
Diff, tests, review, incident, or repeated implementation evidence.

**Where to look next**
Files, modules, or specs future maintainers should inspect.

### 2026-05-19 — Project namespace convention: underscore-based, not PSR-4 backslash (DEC-NAMESPACE-CONVENTION)

**Status**: Active

**Why this is durable**
Any new file added to the plugin must follow the same namespace convention. Mixing PSR-4 backslash-based namespaces (e.g., `Devxpert\Abilities\Logger`) with underscore conventions (e.g., `Devxpert_Abilities_Manager\Includes\Logger`) causes "Class not found" runtime errors at integration time.

**Decision**
All PHP files in the plugin use underscore-based namespace pattern: `Devxpert_Abilities_Manager\Includes\<Category>\<Submodule>`. Never use PSR-4 backslash-only style (e.g., `Devxpert\Abilities\*`). This applies to all files: utilities, modules, database layers, REST controllers, everything.

Pattern examples:
- Utilities: `Devxpert_Abilities_Manager\Includes\Utilities\Devxpert_Logger_Formatter`
- Module core: `Devxpert_Abilities_Manager\Includes\Modules\Logger\Devxpert_Ability_Logger`
- Database: `Devxpert_Abilities_Manager\Includes\Modules\Logger\Database\Devxpert_Ability_Logs_Query`

**Tradeoffs**
Underscore convention is more verbose than PSR-4 backslash style, but it matches WordPress plugin naming conventions and provides one single standard. Accepted because it eliminates namespace conflicts and is consistent across the entire plugin.

**Future mistake prevented**
Do not import from `Devxpert\Abilities\*` namespaces — they do not exist in this project. Do not create new files with PSR-4 backslash namespaces. At PR review, check all namespace declarations match the pattern above.

**Evidence**
Fixed in Feature 006 (2026-05-19): `Devxpert_Logger_Source_Detector.php`, `Devxpert_Logger_Formatter.php`, and `Devxpert_Ability_Logger.php` all rewritten with correct underscore namespace. Use statements in logger updated to `Devxpert_Abilities_Manager\Includes\*` pattern. PHPCS 0 errors, PHPStan L8 exit 0.

**Where to look next**
Reference file: `includes/Modules/Sitewide/Devxpert_Ability_Override_Processor.php` (demonstrates correct pattern),
Feature 006 files: `includes/Modules/Logger/Devxpert_*`, `includes/Utilities/Devxpert_Logger_Formatter.php`,
`specs/006-ability-execution-logger/plan.md` (namespace fix tasks).

---

### 2026-05-19 — Utility classes are pure static, not singletons (DEC-UTILITY-STATIC-ONLY)

**Status**: Active

**Why this is durable**
The plugin uses two patterns: stateless utilities (pure static methods) and stateful orchestrators (singletons). Distinguishing between them prevents accidental singleton bloat in the utility layer.

**Decision**
Utility classes that have no mutable state and perform functional transformations MUST be 100% static. Never add `$_instance`, `instance()`, or `private __construct()` to utility classes. Only stateful components (Logger, Query, Table, REST controllers) use the singleton pattern.

Examples:
- **Pure utilities (static only)**: `Devxpert_Logger_Formatter` (formatting logic), `Devxpert_Protected_Abilities` (exclusion list)
- **Stateful singletons**: `Devxpert_Ability_Logger` (manages pending_entries stack), `Devxpert_Ability_Logs_Query` (BerlinDB wrapper), `Devxpert_Sitewide_Table` (database registration), `Devxpert_Logger_Source_Detector` (mutable MCP context state — moved to singleton in Feature 017/FIX-5)

**Amendment (Feature 017 / FIX-5, 2026-05-28)**
`Devxpert_Logger_Source_Detector` was reclassified from pure-static utility to stateful singleton because it holds mutable MCP context state (`$is_mcp_context`, `$mcp_server_id`) that must be isolated to an instance to support constitution compliance. It was moved from `includes/Modules/Logger/` to `includes/Utilities/` and the singleton pattern was adopted. The rule remains: pure, stateless utilities MUST stay static-only.

**Tradeoffs**
Utilities are slightly less flexible than singletons (cannot hold request-scoped state), but simplicity is gained. Acceptable because utilities should be deterministic and state-free.

**Future mistake prevented**
Do not convert a pure utility to a singleton just to avoid passing state around — if you need state, reconsider whether it belongs in the utility layer or a higher-level orchestrator.

**Evidence**
Feature 006 cleanup (2026-05-19): `Devxpert_Logger_Formatter.php` removed 50+ lines of singleton boilerplate (`$_instance`, `instance()`, `__construct()`). File is now 215 lines of pure static methods. `Devxpert_Logger_Source_Detector.php` is pure static utility (only private static properties for MCP context stashing, which is necessary for cross-hook communication).

**Where to look next**
`includes/Utilities/Devxpert_Logger_Formatter.php` (pure utility example),
`includes/Utilities/Devxpert_Logger_Source_Detector.php` (stateful singleton — moved Feature 017),
`includes/Modules/Logger/Devxpert_Ability_Logger.php` (stateful singleton example),
`specs/006-ability-execution-logger/plan.md` (B-phase logger tasks).

---

### 2026-05-19 — Use statement namespace must match project underscore convention; catch at PR review (DEC-USE-STATEMENT-CONSISTENCY)

**Status**: Active

**Why this is durable**
Import path errors cause "Class not found" failures at runtime, often caught late (during integration testing). Early detection at PR review prevents this class of error.

**Decision**
All `use` statements must follow the project underscore namespace convention. Before merge, verify every `use` statement imports from `Devxpert_Abilities_Manager\Includes\*` namespaces, never from `Devxpert\Abilities\*` or other non-standard paths. Lint rule: `grep -n '^use Devxpert\\\\' src_file.php` should return zero results.

Correct pattern:
```php
use Devxpert_Abilities_Manager\Includes\Utilities\Devxpert_Logger_Formatter;
use Devxpert_Abilities_Manager\Includes\Modules\Logger\Database\Devxpert_Ability_Logs_Query;
```

Incorrect pattern (never use):
```php
use Devxpert\Abilities\Utilities\Devxpert_Logger_Formatter;  // ❌ Wrong namespace
use Devxpert\Abilities\Logger\Devxpert_Ability_Logger;        // ❌ Wrong namespace
```

**Tradeoffs**
Requires manual review discipline. Acceptable because `use` statements are static and centralized at the top of every file.

**Future mistake prevented**
Do not approve a PR with `use Devxpert\Abilities\*` imports — request the developer rewrite them using the underscore convention before merge.

**Evidence**
Feature 006 fix (2026-05-19): `Devxpert_Ability_Logger.php` had two incorrect `use` statements pointing to `Devxpert\Abilities\*`. Rewritten to:
```php
use Devxpert_Abilities_Manager\Includes\Utilities\Devxpert_Logger_Formatter;
use Devxpert_Abilities_Manager\Includes\Modules\Logger\Database\Devxpert_Ability_Logs_Query;
```
All three logger files verified at merge (2026-05-19). grep confirmed zero backslash-only uses.

**Where to look next**
Feature 006 files: `includes/Modules/Logger/Devxpert_Ability_Logger.php` (lines 14–15, use statements),
`includes/Modules/Logger/Devxpert_Logger_Source_Detector.php` (no use statements needed — same namespace as caller),
Feature 004 reference: `includes/Modules/Sitewide/Devxpert_Ability_Override_Processor.php` (correct use statements),
PR review checklist: grep all changed .php files before approval.

---

### 2026-05-20 — Hook object parameter extraction via method_exists check (DEC-HOOK-PARAM-EXTRACTION)

**Status**: Superseded (Feature 040, 2026-07-01) — original Logger consumer removed entirely. The pattern itself remains valid for any future hook-consumer that receives objects instead of primitives; if the companion logging plugin (`devxpert-ability-logs` or equivalent) re-implements ability-execution logging, its `mcp_adapter_pre_tool_call` handler should apply this same defensive extraction. Entry body preserved for that future author's reference.

**Why this is durable**
WordPress hook signatures change between versions and integrations. When a hook passes objects instead of primitives, extraction patterns need to be defensive to prevent runtime errors if the object structure changes.

**Decision**
When extracting data from objects passed through WordPress hooks, use this defensive pattern:
1. Check `is_object( $param )`
2. Check `method_exists( $object, $method_name )`
3. Only then call the method
4. Use null coalescing if the method might return null

Pattern:
```php
$extracted_value = null;
if ( is_object( $object ) && method_exists( $object, 'get_value' ) ) {
    $extracted_value = $object->get_value();
}
```

This approach decouples from internal object structure and gracefully handles version differences or missing methods.

**Tradeoffs**
Slightly more verbose than directly accessing properties or calling methods. Acceptable because it prevents "Call to undefined method" errors when object structure changes between library versions.

**Future mistake prevented**
Do not directly call methods on hook-passed objects without checking `method_exists()` first — this fails silently when the library version changes or the object type differs. Do not assume hook parameter types are stable across versions.

**Evidence**
Feature 006 logger (2026-05-20): `mcp_adapter_pre_tool_call` hook signature changed from `($tool_name, $server_id, $args)` to `($args, $tool_name, $mcp_tool, $server)`. Logger's `capture_mcp_server_id()` method safely extracts server_id via:
```php
if ( is_object( $server ) && method_exists( $server, 'get_server_id' ) ) {
    $server_id = $server->get_server_id();
}
```
Tested with both signatures. PHPCS 0 errors, PHPStan L8 exit 0.

**Where to look next**
`includes/Modules/Logger/Devxpert_Ability_Logger.php::capture_mcp_server_id()` (lines 117–123),
`specs/006-ability-execution-logger/tasks.md` (T013 — hook wrapping task),
MCP adapter documentation: hook parameter evolution.

---

### 2026-05-20 — Duration calculation from start_time/end_time timestamps (DEC-DURATION-CALC-TIMESTAMPS)

**Status**: Superseded (Feature 040, 2026-07-01) — Logger's duration measurement removed alongside the module. Pattern (record start via `microtime(true)`, record end, subtract) remains valid for any future measurement-adjacent code. Entry body preserved for reference.

**Why this is durable**
WordPress hooks often don't pass execution time as a parameter. When measuring execution duration, storing start time internally and calculating on completion is more reliable than relying on hook parameters.

**Decision**
For execution timing within a hook-driven system:
1. Store `$start_time = microtime( true )` at execution start
2. At execution end, calculate duration: `$duration_ms = (int) round( ( microtime( true ) - $start_time ) * 1000 )`
3. Never rely on hook parameters for execution time — they may be unavailable, inaccurate, or change between WordPress versions

This pattern provides precise, independent timing without hook signature dependencies.

**Tradeoffs**
Requires storing start_time in a pending entry or stack. Acceptable because accuracy is more important than simplicity, and the overhead of storing one float per execution is negligible.

**Future mistake prevented**
Do not add execution_time as a required hook parameter — future library versions may not pass it. If you need execution time, calculate it internally using this timestamp pattern.

**Evidence**
Feature 006 logger (2026-05-20): `wp_after_execute_ability` hook changed to NOT pass `$execution_time_ms` parameter. Logger's `finish_pending_entry()` now calculates duration from stored `start_time`:
```php
$duration_ms = isset( $pending['start_time'] )
    ? (int) round( ( microtime( true ) - $pending['start_time'] ) * 1000 )
    : 0;
```
Compared against manual timing: duration accurate to ±5ms. Tests pass; accuracy verified in Feature 006 test suite.

**Where to look next**
`includes/Modules/Logger/Devxpert_Ability_Logger.php::start_pending_entry()` (stores start_time, line 154),
`includes/Modules/Logger/Devxpert_Ability_Logger.php::finish_pending_entry()` (calculates duration, lines 202–209),
`specs/006-ability-execution-logger/tasks.md` (T007 — database entry structure task).

---

### 2026-05-20 — Variadic callback wrapping for forwards-compatible permission callback hooks (DEC-VARIADIC-CALLBACK-WRAP)

**Status**: Superseded (Feature 040, 2026-07-01) — Logger's `wrap_permission_callback` at `wp_register_ability_args` P100001 removed. The wrapping pattern (variadic args + `call_user_func_array()` for forwards-compatible wrapping of registered callbacks) remains valid for any future consumer that needs to observe or gate registered abilities. If a companion logging plugin re-implements this, it should register at P100001 (the priority the Logger used) to preserve the "wraps every other consumer's callback" property. Entry body preserved.

**Why this is durable**
When wrapping WordPress permission callbacks, the callback signature might change in future versions (new parameters added). Using variadic args ensures the wrapper forwards any parameters the calling code passes, maintaining forwards compatibility.

**Decision**
When wrapping a permission callback for logging or preprocessing, use variadic args with `call_user_func_array()`:

Instead of:
```php
$wrapped = function() use ( $original ) {
    return call_user_func( $original );
};
```

Use:
```php
$wrapped = function( ...$cb_args ) use ( $original ) {
    return call_user_func_array( $original, $cb_args );
};
```

This pattern forwards all parameters passed by the caller, even if new parameters are added in future WordPress versions.

**Tradeoffs**
Slightly less explicit than documenting expected parameters. Acceptable because it's more maintainable — the wrapper automatically supports new parameters without code changes.

**Future mistake prevented**
Do not hardcode fixed parameters in wrapped callbacks — future WordPress versions may pass additional parameters that your wrapper will silently drop. Do not assume permission callbacks take zero or one parameter — use variadic args to be safe.

**Evidence**
Feature 006 logger (2026-05-20): `inject_permission_callback()` wraps the original permission callback for denial logging. Changed from fixed args to variadic:
```php
$args['permission_callback'] = function( ...$cb_args ) use ( $original_callback, $ability_slug ) {
    $result = call_user_func_array( $original_callback, $cb_args );
    if ( ! $result || is_wp_error( $result ) ) {
        // log denial
    }
    return $result;
};
```
Tested with 0, 1, and 2 parameter callbacks. All pass through correctly. PHPCS 0 errors, PHPStan L8 exit 0.

**Where to look next**
`includes/Modules/Logger/Devxpert_Ability_Logger.php::inject_permission_callback()` (lines 283–291),
PHP manual: `call_user_func_array()`,
`specs/006-ability-execution-logger/tasks.md` (T010 — permission callback wrapping task).


---

### 2026-05-20 — Prioritize first stable releases when upgrading from dev branches (DEC-STABLE-UPGRADE-WINDOW)

**Status**: Active

**Why this is durable**
When a library transitions from unstable (dev-main) to semantic versioning (^X.Y), the first 1-2 stable releases within the same week are the lowest-risk upgrade targets. Waiting for later patch versions introduces feature creep and test uncertainty.

**Decision**
When upgrading from dev-main to ^X.Y:
1. Target the first stable release (v1.0.0) released in the current or prior week
2. If v1.0.0 was released <24 hours ago and v1.0.1 exists, compare both before choosing
3. Do NOT wait for v1.1.0 or v2.0.0; these introduce new features and require new tests
4. Pre-update audit (changelog + API + security review) gates all upgrades; do NOT skip for "early" releases

**Tradeoffs**
Early releases have less production usage, but first-week releases stabilize the API surface before later releases introduce new behavior. Waiting for multiple weeks of external adoption adds delay without meaningful risk reduction for controlled upgrades.

**Evidence**
Feature 007 (2026-05-20): Upgraded wpb-access-control dev-main to v1.0.0 (released 2026-05-19) and v1.0.1 (released 2026-05-20). Pre-update audit detected zero breaking changes. All P1 tests passed (100% pass rate). No production issues post-deployment.

**Future mistake prevented**
Do NOT skip early releases looking for "more stable" versions. The first release of a stable branch is the lowest-risk because it represents API stabilization, not feature accumulation. Do NOT upgrade to dev-main again without explicit business justification — semantic versioning exists to avoid this problem.

**Where to look next**
`specs/007-upgrade-access-control/` (pre-update checklist and test results),
wpb-access-control releases: https://github.com/WPBoilerplate/wpb-access-control/releases

---

### 2026-05-24 — User design prototype overrides Constitution §III DataViews/DataForm mandate (DEC-DESIGN-OVERRIDES-DATAVIEWS)

**Status**: Active

**Why this is durable**
Constitution §III mandates `@wordpress/dataviews` (DataViews) for list tables and `@wordpress/dataforms` (DataForm) for edit forms. When the user supplies a visual design prototype (wireframe HTML, Figma export, etc.) that shows a classic WP-style table or plain HTML form sections, **the design file takes precedence over the Constitution mandate**. Documenting this prevents future developers from wasting effort retrofitting DataViews to match a design that intentionally uses classic patterns.

**Decision**
When implementing an admin UI feature: read any user-supplied design prototype FIRST. If the prototype shows a classic WP list table (`.wp-list-table`, `.wptable`) instead of DataViews, or flat HTML sections instead of DataForm — implement the design. Do NOT add DataViews/DataForm just to satisfy §III if the user's design does not use them. Record the deviation in the feature's `tasks.md` and `INDEX.md` as an accepted deviation.

**Tradeoffs**
The Constitution §III recommendation exists for accessibility and consistency. Deviating introduces a maintenance burden if DataViews API changes. Accept this tradeoff when the user's design explicitly shows a different pattern — the design is the source of truth.

**Future mistake prevented**
Do not implement DataViews for a feature and then have to rewrite it to match a wireframe the user provided. Always check the design file before choosing the list component.

**Evidence**
Feature 010 (2026-05-24): commits `b39ef5e` (DataViews replaced by `.wptable`) and `248ab5d` (DataForm replaced by `.panel`/`.sect` wireframe layout). Noted in `specs/010-abilities-react-ui/tasks.md` T014 and T016 as "design requirement overrides Constitution §III."

**Feature 013 deepening (2026-05-25)**
Feature 013 adds five new custom validation touch-points on top of the existing custom form: `formErrors` state, `validateRequiredFields` helper, four `onBlur` handlers, `hasRequiredErrors` derived value, and four inline `.field-error` divs — all implemented independently of DataForm. This deepens the deviation but does not introduce it; the deviation origin is Feature 010. Accepted as technical debt (P2) per `/speckit.architecture-guard.governed-plan` session 2026-05-25. A future migration spec should migrate `AbilityForm.jsx` to DataForm's native validation API. Track via GitHub issue.

**Where to look next**
`src/js/abilities/components/AbilitiesList.jsx` (custom `.wptable` example),
`src/js/abilities/components/AbilityForm.jsx` (plain HTML sections without DataForm),
`specs/010-abilities-react-ui/tasks.md` (T014/T016 deviation notes),
`specs/013-abilities-four-field-required-validation/plan.md` (T009–T013 custom validation, P2 tech-debt deepening).

---

### 2026-05-24 — GET /abilities dual-mode: DB-only vs WP registry merge (DEC-ABILITIES-DUAL-MODE-LIST)

**Status**: Active

**Why this is durable**
The custom abilities REST endpoint needs to serve two fundamentally different data sets: DB-stored custom abilities (including drafts) and WP-registered abilities from the registry (plugin/theme/core). Using a single query path for both would require either duplicating registry merge logic or missing draft abilities.

**Decision**
`GET /abilities` branches on `source` param:
- `source=db` → `Devxpert_Abilities_Query::get_paginated()` — DB table only, includes drafts, uses `format_for_response()`
- All other values (including empty) → `Devxpert_Ability_Registry_Query::query()` + `Devxpert_Sitewide_Query` — WP registry + override merge, uses `format_merged_ability()`

When a REST endpoint must serve both DB row format and registry merge format, add a dedicated `format_merged_ability()` method to the Formatter that maps the merged shape to the same flat format the frontend already consumes. This keeps the frontend unchanged.

**Tradeoffs**
Two code paths in one controller method increases branching complexity. Accepted because the two data sources are structurally incompatible and the branching is explicit and well-commented.

**Future mistake prevented**
Do not try to serve registry abilities through `Devxpert_Abilities_Query` — it only reads the DB table. Do not forget to include `$override->id` in `Devxpert_Ability_Merger::merge()` — without it, inherited abilities with override rows get `id=null` and the edit/override navigation breaks.

**Evidence**
Commit `a206106` — `Devxpert_Abilities_Read_Controller::get_abilities()` dual-branch + `Devxpert_Abilities_Formatter::format_merged_ability()` + `id` added to `Devxpert_Ability_Merger::merge()`.

**Where to look next**
`includes/Modules/Abilities/Rest/Devxpert_Abilities_Read_Controller.php` (get_abilities — dual branch),
`includes/Utilities/Devxpert_Abilities_Formatter.php` (format_merged_ability),
`includes/Utilities/Devxpert_Ability_Merger.php` (id in merged result).

---

### 2026-05-24 — npm run build requires Node ≥ 20 (DEC-NODE-20-BUILD-REQUIRED)

**Status**: Active

**Why this is durable**
The build toolchain has a hard Node version floor that is not enforced by `.nvmrc` or `engines` in `package.json` and will not produce a readable error on Node 16 — it throws a cryptic `TypeError` mid-bundle.

**Decision**
Always build with Node 20: `nvm use 20 && npm run build`. A `@wordpress/scripts` dependency (or transitive dep) uses `Array.prototype.toSorted` which was added in Node 20. On Node 16 the build fails with `TypeError: [...].toSorted is not a function` — no other diagnostic. Document this in every new feature's T028 (build) task.

**Tradeoffs**
Requires NVM. If the environment uses a system Node < 20, the build silently produces wrong output or errors. Acceptable because Node 20 is LTS and NVM is standard for this project.

**Future mistake prevented**
Do not attempt `npm run build` on Node 16 and assume a clean exit means success — the failure is a TypeError, not a non-zero exit on some configurations. Add a Node version check to CI if not already present.

**Evidence**
Feature 010 build (2026-05-23): `npm run build` on Node 16.20 failed with `TypeError: [...].toSorted is not a function`. Succeeded after `nvm use 20`. Documented in `specs/010-abilities-react-ui/tasks.md` T028.

**Where to look next**
`package.json` (engines field — consider adding `"node": ">=20"`),
`specs/010-abilities-react-ui/tasks.md` (T028 build note),
`.nvmrc` (add `20` if missing).

---

### 2026-05-20 — Re-validate security constraints after library upgrades (DEC-REVALIDATE-SECURITY-POST-UPGRADE)

**Status**: Active

**Why this is durable**
Security constraints (strict comparison, multisite isolation, permission patterns) are specific to library implementation. Even if pre-update audit finds no changes, post-upgrade testing MUST verify constraints still hold in the new library version.

**Decision**
After upgrading any library that affects security-critical functionality (access control, authentication, cryptography), re-run security constraint validation:
1. **SEC-04** (if access control): Verify `user_has_access()` or permission checks use strict comparison (`===`, `!==`)
2. **SEC-03** (if multisite): Verify per-site table isolation (BerlinDB `$global = false`)
3. **DEC-PERM-CB** (if permission callbacks): Verify callback injection pattern continues working end-to-end
4. **DEC-FAIL-OPEN-NOTICE** (if optional library): Verify admin notice displays when library unavailable
5. Document all constraint validations in test results; treat failures as Phase blockers

**Tradeoffs**
Re-validation adds 30–60 minutes to upgrades but prevents silent security regressions. Acceptable cost given security criticality.

**Evidence**
Feature 007 (2026-05-20): Performed full constraint re-validation post-upgrade:
- T003: SEC-04 verified (strict comparison in user_has_access)
- T023: SEC-03 verified (multisite per-site isolation tested)
- T010: DEC-PERM-CB verified (permission callback injection working)
- T016–T018: DEC-FAIL-OPEN-NOTICE verified (admin notice displays when absent)
All constraints held; deployment approved.

**Future mistake prevented**
Do NOT assume pre-update audit proves post-upgrade security. Pre-update audit reviews changelog and source; post-upgrade tests confirm behavioral contracts. Do NOT deploy security-critical library upgrades without explicit post-upgrade constraint validation.

**Where to look next**
`specs/007-upgrade-access-control/` (security review and test results),
`.specify/memory/CONSTITUTION.md` (security constraints section),
`docs/memory/ARCHITECTURE.md` (constraint reference)


---

### 2026-05-24 — Hardcode WordPress hook suffix for top-level menu pages (DEC-MENU-HOOK-SUFFIX)

**Status**: Active

**Why this is durable**
WordPress generates `toplevel_page_{menu-slug}` as the hook suffix for any page registered with `add_menu_page()`. This string is deterministic and stable. Coupling enqueue logic to a menu class instance via `get_hook_suffix()` creates a class dependency that breaks when the menu class is deleted or refactored.

**Decision**
`is_*_page()` helper methods in `Admin\Main` MUST hardcode the WordPress-generated hook suffix as a string literal. Never store or retrieve the hook suffix via `add_menu_page()` return value or `get_hook_suffix()` on a menu class instance. Pattern (Yoda form required by PHPCS):
```php
private function is_manager_page( string $hook_suffix ): bool {
    return 'toplevel_page_devxpert-abilities-manager' === $hook_suffix;
}
```
Formula: `toplevel_page_{menu-slug}` for top-level pages; `{parent-slug}_page_{submenu-slug}` for submenu pages.

**Tradeoffs**
Hardcoded string must be updated if the menu slug changes. Accepted because menu slugs are stable plugin-wide constants — they rarely change and the failure mode is obvious (assets stop loading, no fatal).

**Future mistake prevented**
Do not add `get_hook_suffix()` accessors to menu Partial classes solely to feed enqueue logic. Do not call `Devxpert_SomeMenuClass::instance()->get_hook_suffix()` inside `Admin\Main` — this couples enqueue to a menu class and breaks when that class is deleted.

**Evidence**
Feature 011 (2026-05-24): `is_abilities_custom_page()` called `Devxpert_Abilities_Menu::instance()->get_hook_suffix()` dynamically. After `Devxpert_Abilities_Menu` was deleted, replacement `is_manager_page()` hardcodes `'toplevel_page_devxpert-abilities-manager' === $hook_suffix`. PHPCS Yoda correction applied. PHPCS exit 0, PHPStan L8 exit 0.

**Where to look next**
`admin/Main.php` (`is_manager_page()`, `is_logs_page()` — canonical examples),
WordPress docs: `add_menu_page()` return value (hook suffix),
`specs/011-merge-abilities-ui/tasks.md` (T011 — is_manager_page implementation).


---

### 2026-05-26 — DB write methods must enforce source-discriminant guards at the method boundary (DEC-DB-WRITE-BOUNDARY-GUARD)

**Context**
Feature 014 (SEC-002): `Devxpert_Abilities_Query::save_override()` is exclusively for non-db (registry) abilities. Prior to this decision, the protection relied on a call-site convention: callers were expected to run `strip_protected_fields_for_non_db()` before calling `save_override()`. A new call site that skipped that step could silently write `source='db'` through the override path, corrupting the source semantics of the row.

**Decision**
Any DB write method that enforces a source-based (or other semantic discriminant-based) invariant MUST enforce that invariant unconditionally at the top of the method itself, not via a caller convention. Relying on caller ordering is invisible to future call sites and will be silently violated when a new caller is added. `save_override()` now strips `source='db'` unconditionally before `prepare_fields_for_write()`, regardless of what the caller did upstream.

**Rule**
The method-level guard is belt-and-suspenders: upstream callers may also strip protected fields, and that is good. But the method must not depend on it. If a semantic discriminant (e.g., source type) determines what writes are legal, the enforcement lives in the write method, not in the read path above it.

**Evidence**
SEC-002 guard in `Devxpert_Abilities_Query::save_override()` — Feature 014, 2026-05-26:
```php
if ( array_key_exists( 'source', $fields ) && 'db' === $fields['source'] ) {
    unset( $fields['source'] );
}
```
Placed before `$this->prepare_fields_for_write( $fields )`.

**Where to look next**
`includes/Modules/Abilities/Database/Devxpert_Abilities_Query.php` (save_override — SEC-002 comment),
`includes/Utilities/Devxpert_Abilities_Sanitizer.php` (strip_protected_fields_for_non_db — upstream caller).

---

### 2026-05-27 — `save_override()` returns `Devxpert_Abilities_Row|false`, not `bool` (DEC-SAVE-OVERRIDE-RETURN-ROW)

**Context**
Bug 4 (Feature 015): The Write Controller called `save_override()` (which returned `bool`), then immediately called `get_override_by_slug()` for the fresh row. On first-ever INSERT, BerlinDB's stale slug cache returned null for the re-query, producing `has_override: false` in the REST response.

**Decision**
`save_override()` returns the freshly re-read `Devxpert_Abilities_Row` on success, `false` on failure. The row is re-read via ID-based query (cache bypass) inside `save_override()` itself. The Write Controller uses the returned row directly — no post-save slug re-query needed.

**PHP 7.4 note**: Union return types (`Devxpert_Abilities_Row|false`) cannot be expressed as an inline method signature in PHP 7.4. Omit the inline return type hint; express the union via `@return Devxpert_Abilities_Row|false` in the PHPDoc block. PHPStan level 8 accepts this form.

**Rule**
Any DB helper that performs an INSERT or UPDATE and is immediately consumed by a REST controller SHOULD return the saved object (not a bool). Callers MUST use strict `false === $result` comparison to detect failure.

**Where to look next**
`includes/Modules/Abilities/Database/Devxpert_Abilities_Query.php` (`save_override` — return pattern),
`includes/Modules/Abilities/Rest/Devxpert_Abilities_Write_Controller.php` (strict `false ===` check).
### 2026-05-27 — MCP server array sanitization defense-in-depth pattern (DEC-MCP-SERVER-SANITIZE)

**Status**: Superseded (Feature 034, 2026-06-14) — `sanitize_mcp_servers_array()` and its `MAX_MCP_SERVERS` / `MAX_SERVER_ID_LENGTH` constants removed from `Devxpert_Sanitizer`; matching REST args schema removed from `Devxpert_Abilities_Write_Controller`. No replacement helper — the `mcp_servers` column itself is gone from the schema definition. The defense-in-depth pattern (sanitizer constants + matching REST `maxItems`/`maxLength`) remains a valid template for any future "array of string IDs from REST input" surface, but no live code in this plugin uses it post-Feature 034.

**Why this is durable**
Any future feature accepting an array of string IDs from REST input needs the same layered defense: sanitizer constants + REST args schema.

**Decision**
`sanitize_mcp_servers_array()` (base sanitizer) enforces: (a) null-passthrough, (b) non-array → null, (c) per-element `sanitize_text_field()` + `substr(…, MAX_SERVER_ID_LENGTH=255)`, (d) `array_filter` empty strings, (e) `array_slice(…, MAX_MCP_SERVERS=100)`, (f) empty-result → null. Constants `MAX_MCP_SERVERS = 100` and `MAX_SERVER_ID_LENGTH = 255` are defined on `Devxpert_Sanitizer`. Additionally, the REST `args` schema for `mcp_servers` on both Create and Update routes uses `type: array, items: {type: string, maxLength: 255}, maxItems: 100, validate_callback: rest_validate_request_arg`. The REST schema is defense-in-depth — the sanitizer is the primary enforcement point; the schema is the WP-layer belt-and-suspenders.

**Tradeoffs**
Dual enforcement (sanitizer + REST schema) means the limit is declared in two places. If the limit changes, update both `Devxpert_Sanitizer` constants AND the REST route `args` schema.

**Future mistake prevented**
Do not accept unbounded arrays of string IDs from any REST write endpoint. Apply the constant-driven slice+substr pattern in the sanitizer AND add matching `maxItems`/`maxLength` to the REST args schema.

**Evidence**
Feature 016 T019 (sanitizer constants) and T020 (REST args schema) — both verified via PHPUnit 6/6 pass and PHPStan --level=8 exit 0.

**Where to look next**
`includes/Utilities/Devxpert_Sanitizer.php` (MAX_MCP_SERVERS, MAX_SERVER_ID_LENGTH, sanitize_mcp_servers_array),
`includes/Modules/Abilities/Rest/Devxpert_Abilities_Write_Controller.php` (mcp_servers args schema on Create + Update routes).

---

### 2026-05-27 — wpb_mcp_servers_list_rest_capability filter requires a warning comment at wiring point (DEC-MCP-CAPABILITY-FILTER-WARN)

**Status**: Superseded (Feature 034, 2026-06-14) — `wpboilerplate/wpb-mcp-servers-list ^0.0.1` Composer package fully excised. The wiring point in `includes/Main.php` (`McpServersList::collect` + `RestEndpoint::register` at `rest_api_init` P20) is deleted; the `wpb_mcp_servers_list_rest_capability` filter is no longer wired by this plugin. No warning to maintain. Constitution §Integration Resilience canonical-pattern paragraph (v1.4.1) retracted in the same PR — see CONSTITUTION.md PATCH bump.

**Why this is durable**
Any future wiring of the `wpb_mcp_servers_list_rest_capability` vendor filter must carry a visible security warning — this protects future implementers from silently lowering capability to a non-admin level.

**Decision**
The `wpb_mcp_servers_list_rest_capability` filter (from the `wpb-mcp-servers-list` library) accepts a capability string and defaults to `manage_options`. Vendor documentation shows example usage with `edit_posts` and `read`, which would expose the MCP server list to non-admin users. The `add_action` wiring point in `includes/Main.php` for `RestEndpoint::register` on `rest_api_init` MUST include a PHP comment warning that consumers who add a filter on `wpb_mcp_servers_list_rest_capability` must not lower the capability below `manage_options` for admin-only data.

**Future mistake prevented**
Do not remove the warning comment from the `rest_api_init` wiring in `Main.php`. Do not add a project-level filter on `wpb_mcp_servers_list_rest_capability` that lowers capability below `manage_options` without a security review.

**Evidence**
Feature 016 (2026-05-27): Warning comment added to `Main.php` at the `rest_api_init` `RestEndpoint::register` wiring line.

**Where to look next**
`includes/Main.php` (rest_api_init wiring for wpb-mcp-servers-list — warning comment),
`vendor/wpboilerplate/wpb-mcp-servers-list/` (REST endpoint registration, wpb_mcp_servers_list_rest_capability filter definition).

---

### 2026-05-29 — `access_control_available` is a client-side rendering gate, not an auth gate (DEC-AC-RENDERING-GATE)

**Status**: Active

**Why this is durable**
The flag controls whether `<AccessControl>` renders in the browser. It does NOT
authorize any action. Server auth is independently enforced by the `wpb-ac/v1`
REST endpoints. Future implementers must not add any access-control logic that
trusts this flag as an authorization source.

**Decision**
`access_control_available` in `window.devxpertAbilitiesManager` is set by
`Devxpert_Abilities_Access_Control::instance()->is_available()` (returns `bool`).
It is a rendering gate only. The diff comment documents this: "Client rendering
gate only — server authorization enforced by wpb-ac/v1 REST endpoints (SEC-018-02)."

**Future mistake prevented**
Do not treat `access_control_available === false` as proof that access control
is disabled — it only means the PHP library class was not detected. REST endpoints
enforce access control regardless.

**Evidence**: Feature 018 CHANGE-4 (2026-05-29). `admin/Main.php` inline script.

**Where to look next**: `admin/Main.php` (inline script payload), `includes/Modules/Abilities/Devxpert_Abilities_Access_Control.php` (`is_available()`).

---

### 2026-05-29 — AC save uses `acSaveOk` flag; dirty state resets only on confirmed success (DEC-AC-SAVE-FLOW-PATTERN)

**Status**: Active

**Why this is durable**
Any secondary sub-save inside `handleSave()` must follow this pattern. Resetting
dirty state before confirming success silently discards retry ability on failure.

**Decision**
```js
let acSaveOk = false;
try { await apiFetch(...); acSaveOk = true; }
catch (acErr) { console.error('...', acErr); /* do not block */ }
if (acSaveOk) { acInitialRef.current = acState; setIsAcDirty(false); }
```
The try/catch logs the failure but does not block the ability-save success path.
Dirty state is reset only when `acSaveOk === true`. (RT-AR-001)

**Future mistake prevented**
Do not reset `acInitialRef.current` or `setIsAcDirty(false)` before the try/catch
resolves. Any pattern that resets inside the try block risks silently losing dirty
state on error.

**Evidence**: Feature 018 RT-AR-001 (2026-05-29). `AbilityForm.jsx` AC save block.

**Where to look next**: `src/js/abilities/components/AbilityForm.jsx` (handleSave, AC save block).

---

### 2026-05-29 — `acInitialRef.current` baseline set on first `onChange`, not on mount (DEC-ACINITIAL-REF-BASELINE)

**Status**: Active

**Why this is durable**
The AccessControl component fires `onChange` with the loaded AC state before the
user interacts. Setting the baseline on mount (before `onChange`) leaves it `null`,
causing every subsequent render to be considered dirty.

**Decision**
```js
if (acInitialRef.current === null) {
    acInitialRef.current = { key, options: [...options] };
} else { setIsAcDirty(...); }
```
First call = initial data load → set baseline. Subsequent calls = user changes → compute dirty.

**Future mistake prevented**
Do not initialize `acInitialRef` in `useEffect` on mount. The component reports
its loaded state via `onChange`, not via a separate "loaded" event.

**Evidence**: Feature 018 T025 (2026-05-29). `AbilityForm.jsx` `handleAcChange`.

**Where to look next**: `src/js/abilities/components/AbilityForm.jsx` (`handleAcChange`, `acInitialRef`).

---

### 2026-05-29 — WP Settings API accepted deviation from DataForm mandate (DEC-SETTINGS-API-DEVIATION)

**Context**
Constitution §III (NON-NEGOTIABLE) mandates `@wordpress/dataforms` for all admin form handling. Feature 019 (Admin Settings Page) uses the WordPress Settings API (PHP-rendered form, `options.php` action) instead.

**Decision**
WP Settings API is the accepted implementation for Feature 019. Justification: the Settings API provides built-in nonce generation (`settings_fields()`), sanitize-callback dispatch (`register_setting()`), and the `options.php` redirect without requiring a custom REST write endpoint. Introducing DataForm would add a REST POST endpoint, client-side JS bundle, and token/nonce bridging solely to replicate what the native API provides for free. For simple scalar-field settings pages (≤ 5 fields), the Settings API is the correct tool.

**Rule**
This deviation applies only to scalar-field Settings pages using the native Settings API. Any settings page that has custom UI behaviour (dynamic fields, dependent selects, AJAX-powered) MUST use DataForm. This entry does not blanket-approve Settings API for all future features.

**Feature scope**: Feature 019 only (`admin/Partials/SettingsMenu.php`).

**Evidence**: `specs/019-admin-settings-page/spec.md` FR-004, Assumptions §1; security review 2026-05-29.

### 2026-05-30 — Intentional eval() in php_code ability type: risk accepted, CI suppressed (DEC-EVAL-PHP-CODE)

**Status**: Superseded by DEC-PLUGIN-CHECK-PRODUCTION-SURFACE (2026-05-31)

**Context**
Feature 020 ran WordPress Plugin Check CI against the codebase. The Plugin Check tool flagged the `eval()` call in `includes/Modules/Abilities/Devxpert_Abilities_Processor.php` (line ~253) under OWASP A03:2021 (Injection). This call is intentional and pre-existing: the `php_code` ability type executes admin-defined PHP callbacks stored in the database.

**Decision**
The `eval()` is retained. Risk is accepted under the following conditions:
1. **Access gate**: Only users with the `manage_options` capability can create or modify `php_code` abilities (enforced in the REST `permission_callback`).
2. **CI suppression**: The GitHub Actions plugin-check workflow suppresses this specific PHPCS code via `ignore-codes: WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_eval`. This is the only entry in `ignore-codes`.
3. **Code-level annotation**: The line carries `// phpcs:ignore Squiz.PHP.Eval.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_eval`.
4. **No removal**: `eval()` must never be removed without replacing the `php_code` ability execution mechanism.

**Rule**
Any future PHPCS/Plugin Check finding that references `runtime_configuration_eval` in `Devxpert_Abilities_Processor.php` is a known accepted risk and must NOT be escalated or "fixed" by removing the `eval()`. If the `php_code` ability type is ever removed, remove the `ignore-codes` entry from the workflow simultaneously.

**OWASP A03 context**
Input is admin-supplied and stored in the DB. Execution is gated behind `manage_options`. The `$code` template is admin-defined (requires `manage_options` on the write path — enforced in the REST `permission_callback`). The `$input` execution argument is **caller-controlled**: any logged-in user can invoke an ability and supply `$input` at execution time. The risk acceptance applies to the `$code` template; `$input` data within `eval()`'d code is NOT admin-gated at execution time. Admin authors of `php_code` abilities are responsible for treating `$input` as untrusted.

**Where to look next**
`includes/Modules/Abilities/Devxpert_Abilities_Processor.php::execute_php_code_ability()` (the eval call),
`.github/workflows/plugin-check.yml` (ignore-codes entry),
`specs/020-plugin-check-ci/security-constraints.md` (Advisory ADV-001)

---
### 2026-05-31 — Plugin Check CI scans production surface only (DEC-PLUGIN-CHECK-PRODUCTION-SURFACE)

Plugin Check must evaluate installable plugin runtime files, not the full development repository.
CI must exclude hidden files, Spec Kit artifacts, tests, docs, source-only assets, and local tooling
with `--exclude-directories` / `--exclude-files`, or run Plugin Check against a production staging
directory. Production PHP files remain fully in scope.

SQL table identifiers in production code use `$wpdb->prepare()` with `%i`; values use `%s`, `%d`,
or other value placeholders. If a query contains internally-built SQL fragments such as allowlisted
ORDER BY or fixed WHERE clauses, any suppression must be local, exact, and documented inline.

Forbidden functions reported by Plugin Check are removed or replaced by safe WordPress/plugin
patterns. `eval()` is replaced with a registered callback model, `extract()` is replaced with
explicit variable assignment, and shell/process functions are not used in production code. This
supersedes `DEC-EVAL-PHP-CODE`; arbitrary database-stored PHP is no longer accepted.

PHPCS is installed through Composer and uses WPCS, WordPress-Docs, and PHPCompatibility. The current
repo-wide `composer run phpcs` baseline is not clean, so required PR checks should run PHPCS against
the production plugin surface or wait until the baseline is fixed.

---

---

### 2026-05-31 — Singleton property renamed from $_instance to $instance (DEC-SINGLETON-PSR2-PROPERTY)

`PSR2.Classes.PropertyDeclaration.Underscore` flags any protected/private property whose name starts with an underscore. The longstanding project convention `protected static $_instance = null` violated this rule in all 21 singleton classes.

**Decision**: Rename `$_instance` to `$instance` (and `$_overrides_cache`, `$_checked`, `$_is_manager` to their non-underscore equivalents) across all singleton and class-property sites. Update reflection strings in unit tests to match.

**Why now**: Feature 022 resolves the entire PHPCS baseline (`composer run phpcs` exits 0). Keeping the underscore property would leave PSR2 warnings in every singleton class.

**Impact on AGENTS.md**: The `$_instance` example in the Singleton pattern block is now stale. Future features must use `$instance` (no underscore). Update AGENTS.md code examples when next editing that section.

**Evidence**: `9da22d7` — 21 production classes + `AbilityOverrideProcessorTest.php` updated. `composer run phpcs`: 0 errors across 49 files.

---

### 2026-05-31 — `$wpdb->prepare()` with dynamic parameter arrays must use spread operator (DEC-WPDB-PREPARE-SPREAD)

**Status**: Active

**Why this is durable**
When building a parameter array dynamically via `array_merge()` (e.g. table name + WHERE values + pagination values), passing the array as a single second argument to `$wpdb->prepare()` triggers PHPCS/Plugin Check noise. The spread operator form is the accepted pattern and must be used consistently.

**Decision**
Always spread the parameter array into `$wpdb->prepare()`:
```php
// Correct
$wpdb->prepare( $sql, ...$params )

// Wrong — triggers linter noise
$wpdb->prepare( $sql, $params )
```
When the parameter array is built via `array_merge()` (typical for dynamic WHERE + table identifier + pagination), construct the full params array first with a descriptive name, then spread it:
```php
$params = array_merge( array( $table ), $where_values, array( $per_page, $offset ) );
$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ) ); // phpcs:ignore ... -- SQL fragments allowlisted; spread operator for linter clarity.
```

**Tradeoffs**
Spread form requires PHP 5.6+. This plugin requires PHP 7.4+, so spread is always safe. Inline phpcs:ignore must remain because the SQL string is built from fixed fragments and cannot be a literal string constant.

**Future mistake prevented**
Do not pass a dynamically-built array as the second positional argument to `$wpdb->prepare()`. The PHPCS/Plugin Check flag will block CI. Use the spread operator.

**Evidence**
Feature 023 T004: `Devxpert_Logger_Query.php` — both `$count_values` → `...$count_params` and `$final_values` → `...$select_params` refactored. PR #29.

**Where to look next**
`includes/Modules/Logger/Devxpert_Logger_Query.php` (`get_logs_paginated` — count and select queries, canonical spread example).

---

## DEC-ESLINT-BASELINE-024

**Date**: 2026-06-02
**Feature**: 024-ability-form-display-fixes
**Decision**: ESLint is scoped to new/modified files only until the pre-existing baseline is remediated.

**Context**
The project has a pre-existing ESLint baseline (~279 errors) in modified JSX files before Feature 024. Root causes:
1. `@wordpress/element`, `@wordpress/data`, `@wordpress/i18n` listed as `import/no-extraneous-dependencies` — these are WordPress-externalized packages that must NOT be in `package.json` `dependencies`; the ESLint rule is misconfigured for WordPress plugin context.
2. `jsx-a11y/label-has-associated-control` on pre-existing read-only schema `<label>` elements in Section 7 (Input Schema, Output Schema) and the Callback Type `<label>`.
3. `jsdoc/*`, `no-shadow`, `no-unused-vars` on pre-existing code.
4. `import/no-unresolved` for `@wordpress/api-fetch` and `@wpb/access-control` (path aliases not configured for ESLint resolver).

**What Feature 024 did**
- Ran `eslint --fix` on `src/js/abilities/components/AbilityForm.jsx` and `src/js/abilities/components/AbilitiesList.jsx` to fix all auto-fixable prettier formatting issues introduced by CHANGE-3/CHANGE-4 (and pre-existing ones in those files).
- Fixed the only new `jsx-a11y/label-has-associated-control` error from CHANGE-4 by changing the read-only Config `<label>` to `<span>`.
- Fixed the `zod@3.23.8` → `zod@^3.25.0` peer dep upgrade that caused `eslint-plugin-react-hooks → zod-validation-error@4.0.2` to crash with `ERR_PACKAGE_PATH_NOT_EXPORTED: Package subpath './v4/core'`. Added `zod@^3.25.0` as devDependency.
- ESLint now runs without crashing. Remaining 21 errors in those two files are pre-existing and tracked here.

**Remediation path**
- Configure ESLint `import/no-extraneous-dependencies` to ignore `@wordpress/*` packages (they are Webpack externals, not Node deps).
- Fix or suppress `jsx-a11y` on read-only display labels (change `<label>` to `<span>` for non-interactive rows).
- Fix `jsdoc/*` type annotations on component JSDoc.
- Target: zero ESLint errors in a dedicated ESLint cleanup feature (suggested: Feature 025-eslint-baseline-fix).

**Where to look next**
`src/js/abilities/components/AbilityForm.jsx` — 20 pre-existing ESLint errors; `src/js/abilities/components/AbilitiesList.jsx` — 1 pre-existing ESLint error.

---

## DEC-TYPECELL-REGISTRY-FALLBACK

**Date**: 2026-06-02
**Feature**: 024-ability-form-display-fixes
**Decision**: DataViews cell renderers for registry-declared fields must read `item.field` first and fall back to `item._registry?.field` for non-db abilities.

**Context**
Non-db abilities (core abilities, plugin-registered abilities without a DB override row) have `null` for every merged top-level field because there is no override row. Their registry-declared values live exclusively in `item._registry`. A cell renderer that reads only `item.field` renders `—` for every non-db ability.

**Rule**
```jsx
// Correct — merged value wins; registry value is the fallback:
const type = item.callback_type || item._registry?.callback_type;

// Wrong — silently renders '—' for all non-db abilities:
if (!item.callback_type) return <span>—</span>;
```

**Tradeoffs**
The merged value always takes precedence. The registry fallback is only reached when the top-level merged field is `null`/`undefined` (i.e. no override exists). This preserves override semantics while making non-db rows meaningful.

**Future mistake prevented**
Any new `DataViews` field or cell renderer that reads an ability field must follow this two-step pattern. Single-source reads will silently render blanks for non-db abilities — there is no runtime warning.

**Evidence**
`TypeCell` in `src/js/abilities/components/AbilitiesList.jsx` — CHANGE-2. Feature 024.

**Where to look next**
`src/js/abilities/components/AbilitiesList.jsx` (`TypeCell` — canonical fallback example), `src/js/abilities/components/AbilityForm.jsx` (`isNonDb` checks throughout).

---

## DEC-FORM-HINT-REGISTRY-PATH

**Date**: 2026-06-02
**Feature**: 024-ability-form-display-fixes
**Decision**: "Plugin declares" hints in the admin form MUST read `savedAbility._registry.field`, never `savedAbility.field`.

**Context**
The admin form shows hints of the form "Plugin declares: X" to tell the admin what value the plugin registered, so they can see what their override is changing. Reading `savedAbility.field` (the merged value) shows the admin their own override rather than the plugin default — the hint becomes useless and potentially misleading.

**Rule**
```jsx
// Correct — reads what the plugin declared:
hint={
    isNonDb && null !== savedAbility?._registry?.readonly
        ? `Plugin declares: ${savedAbility._registry.readonly ? 'yes' : 'no'}`
        : null
}

// Wrong — reads the admin's own override back to them:
hint={
    isNonDb && null !== savedAbility?.readonly
        ? `Plugin declares: ${savedAbility.readonly ? 'yes' : 'no'}`
        : null
}
```

**Tradeoffs**
`_registry` holds the value as the plugin registered it before any override was applied. For a non-db ability, `savedAbility.field` and `savedAbility._registry.field` may look the same when no override exists, which hides the bug. The error only surfaces when an override is saved — by which point the hint already shows wrong information.

**Future mistake prevented**
Any new form field that shows a "Plugin declares" hint must reference `savedAbility._registry.{field}`. Code review should grep `"Plugin declares"` and verify every adjacent property access uses `._registry.`.

**Evidence**
Six hint props fixed in `src/js/abilities/components/AbilityForm.jsx` (CHANGE-3: show_in_mcp, mcp_type, readonly, destructive, idempotent, show_in_rest). Feature 024.

**Where to look next**
`src/js/abilities/components/AbilityForm.jsx` (all `hint=` props that contain `'Plugin declares:'` — verify each uses `._registry.`).

---

### 2026-06-03 — AbilitiesList pagination is REST-driven; perPage injected from DB via window.devxpertAbilitiesManager (DEC-ABILITIES-LIST-UX-025)

**Context**
Feature 025 replaced the frozen `const [page] = useState(1)` and hardcoded `PER_PAGE = 20` in AbilitiesList.jsx with stateful pagination driven by the REST endpoint's `page` / `per_page` query parameters. The per-page value is now stored in a WordPress Settings API option and injected into the admin JS context.

**Decision**
- The per-page value is stored in WP option `devxpert_abilities_per_page` (integer, default 20, range 1–200), registered via `SettingsMenu::sanitize_per_page()` with `absint()` + clamp.
- It is injected into the existing `window.devxpertAbilitiesManager` object via `wp_add_inline_script` in `Admin\Main::enqueue_scripts()`: `'perPage' => (int) get_option('devxpert_abilities_per_page', 20)`.
- In JS, `perPage` is read with a security clamp: `Math.min(200, Math.max(1, parseInt(window.devxpertAbilitiesManager?.perPage, 10) || 20))` (FINDING-SEC-01).
- The global object is `window.devxpertAbilitiesManager` — the spec originally said `window.devxpertAbilities` (corrected in Feature 025 analysis).

**Rule**
Any future JS feature that needs a server-injected configuration value MUST read it from `window.devxpertAbilitiesManager` (not `window.devxpertAbilities` — that object does not exist). Always apply a client-side clamp on numeric values.

**Future mistake prevented**
Using the wrong global object name (`window.devxpertAbilities`) causes a silent `undefined` that falls through to the default — the wrong name will never throw an error, making the bug hard to detect.

**Evidence**
`admin/Main.php:218` `'perPage' => (int) get_option('devxpert_abilities_per_page', 20)`;
`src/js/abilities/components/AbilitiesList.jsx` — `const perPage = Math.min(200, Math.max(1, parseInt(window.devxpertAbilitiesManager?.perPage, 10) || 20))`;
spec corrected at `specs/025-abilities-list-ux-improvements/spec.md` lines 113 and 191.

**Where to look next**
`admin/Main.php` (`enqueue_scripts()` — `window.devxpertAbilitiesManager` object definition),
`admin/Partials/SettingsMenu.php` (`sanitize_per_page()`, `render_per_page_field()`),
`src/js/abilities/components/AbilitiesList.jsx` (`perPage` constant, `fetchAbilities` dispatch call).

---

### 2026-06-03 — Column visibility uses localStorage merge-with-defaults pattern (DEC-COLUMN-VISIBILITY-LOCALSTORAGE)

**Context**
Feature 025 added a Columns toggle panel in AbilitiesList.jsx that lets admins show/hide any of the 8 hideable columns. Preferences must survive page reloads and must not break when new columns are added in future features (FR-025).

**Decision**
- Preferences are stored in `localStorage` under key `devxpert_abilities_columns` as a JSON object of `{ columnKey: boolean }` pairs.
- On load, `loadColumnPrefs()` starts from `COLUMN_DEFAULTS` (all 8 columns `true`) and only overrides keys that are present in the saved object: `Object.keys(COLUMN_DEFAULTS).forEach(key => { if (key in saved) result[key] = !!saved[key] })`.
- Saved values are normalised with `!!val` (FINDING-SEC-02): truthy non-booleans become `true`, falsy non-booleans become `false`.
- Unknown saved keys are silently ignored (no prototype pollution possible because iteration is over `COLUMN_DEFAULTS` keys only).
- If `localStorage` is unavailable or contains invalid JSON, the function catches the error and returns `{ ...COLUMN_DEFAULTS }` (all visible).

**Rule**
Any future column added to `COLUMN_DEFAULTS` will automatically be visible for all users (including those with existing saved prefs) because the merge only applies saved values for keys that already exist in `COLUMN_DEFAULTS`. New columns must be added to `COLUMN_DEFAULTS` with `true` — they must never be added with `false`.

**Future mistake prevented**
If a future column were added to `COLUMN_DEFAULTS` with `false`, existing users with a saved pref object would see it hidden on first load (the saved pref would override the default only if the key exists in the saved object — but new keys are not in old saves, so the default is used). The concern is ensuring `COLUMN_DEFAULTS` defaults are all `true`.

**Evidence**
`src/js/abilities/components/AbilitiesList.jsx` — `COLUMN_DEFAULTS`, `loadColumnPrefs()`, `toggleColumn()`;
`tests/jest/abilities/column-prefs.test.js` — 8 tests covering empty prefs, partial hide, new-column default, value normalisation, corrupt JSON fallback, null fallback, unknown key ignored.

---

### 2026-06-06 — DEC-FREEMIUS-PER-PLUGIN-INIT: Freemius `fs_dynamic_init()` must be called with per-consumer product credentials keyed by product_id

**Status**: **Superseded (Feature 053, 2026-07-17)** — `devxpert-co/main-menu 0.0.21` dropped the `freemius/wordpress-sdk` composer dependency entirely and removed the `\Devxpert_Addon\AddonsPage` entry class. Feature 053 removed all Freemius integration from this plugin (no `fs_*` args passed, no Freemius vendored SDK in `vendor/`, no external HTTP requests to `freemius.com`). The per-consumer-product-credentials rule no longer applies because there is no Freemius surface to key. See `specs/053-main-menu-0-0-21-freemius-removal/` for the supersession scope.

**Context**
`wpboilerplate/addons-page` is a shared Composer package consumed by multiple plugins. Initially `FreemiusInitializer` held a single shared instance. Using shared/hardcoded credentials would cause analytics and opt-in data to route to the wrong Freemius product when two plugins using the package were active simultaneously.

**Decision (historical)**
`FreemiusInitializer::init()` accepts `$product_id`, `$public_key`, and `$slug` as parameters. Instances are memoized in a static array keyed by `$product_id`. Each consumer plugin must pass its own Freemius product credentials; the package never hardcodes them.

**Rule (historical — no longer applies as of Feature 053)**
When calling `new AddonsPage(...)`, always pass `fs_product_id`, `fs_public_key`, and `fs_slug` in the `$args` array. Missing credentials throw `InvalidArgumentException`. Credentials live in the consuming plugin (e.g., `includes/Main.php`), never in the shared package.

**Evidence (historical)**
`wpb-addons-page/src/FreemiusInitializer.php` — `init()` signature accepts `$product_id`, `$public_key`, `$slug`; static `$instances` array keyed by `$product_id`.
`includes/Main.php` — AddonsPage instantiation with `'fs_product_id' => '31230', 'fs_public_key' => 'pk_0f116582ac1b8e608827094024b1f'`.

**Tradeoffs (historical)**
- Gained: per-plugin Freemius isolation, correct analytics per product, multi-plugin safe
- Reconsider: if the package ever needs an anonymous/no-Freemius mode, the init path would need an optional bypass — **exactly what happened in devxpert-co/main-menu 0.0.21 (Freemius removed entirely). Rule and decision superseded.**

---

### 2026-06-06 — AbilityAPI module uses dedicated REST namespace devxpert-abilities-api/v1 (DEC-ABILITYAPI-NAMESPACE)

**Status**: Active

**Why this is durable**
Each plugin module must own exactly one REST namespace. Sharing namespaces across modules creates route collision risk and makes independent namespace versioning impossible. `devxpert-abilities-api/v1` is reserved for the AbilityAPI module (add-on registration management); it must not be reused by future modules or sub-features.

**Decision**
The AbilityAPI module's REST orchestrator (`Devxpert_Ability_API_Rest_Controller`) uses `devxpert-abilities-api/v1` as its `REST_NAMESPACE` constant. This namespace is distinct from:
- `devxpert/v1` — Abilities CRUD (Read, Write, Category, Exposure sub-controllers)
- `devxpert-abilities-log/v1` — Logger logs (migrated Feature 027)

No future module or sub-feature may register routes under these namespaces unless it is a sub-controller of that module's orchestrator.

**Tradeoffs**
- Gained: namespace isolation; independent versioning per module; no wildcard collision risk between modules.
- Made harder: React fetch calls must target the correct namespace per feature; copy-paste errors between modules will produce 404s.
- Reconsider: if WP REST API namespace-per-module ever becomes too many namespace registrations to manage; at that point consider a plugin-wide namespace with resource-scoped sub-paths.

**Evidence**
Feature 027 plan.md D1; revised to dedicated namespace to avoid reusing `devxpert/v1` and prevent wildcard shadowing with existing `GET /abilities/(?P<slug>[^/]+)` route.

---

### 2026-06-06 — Logger REST namespace migrated from devxpert-abilities/v1 to devxpert-abilities-log/v1 (DEC-LOGGER-NAMESPACE-MIGRATION)

**Status**: Superseded (Feature 040, 2026-07-01) — `devxpert-abilities-log/v1` REST namespace fully removed alongside the Logger module. No new registration replaces it in this plugin; a companion logging plugin would own its own namespace. The general rule ("each module owns exactly one REST namespace") remains valid and continues to govern the remaining Abilities / Library / AbilityAPI modules. Entry body preserved.

**Why this is durable**
The old `devxpert-abilities/v1` namespace was chosen early and without module-ownership intent. Feature 027 introduces `devxpert-abilities-api/v1`; to ensure each module owns exactly one namespace, the Logger was migrated. The migration is a breaking change for any REST client calling the old URL.

**Decision**
Logger logs endpoint moved from `GET /devxpert-abilities/v1/logger/logs` to `GET /devxpert-abilities-log/v1/logger/logs`. The migration requires updating **all 5 touch-points atomically**; updating only the PHP controllers while leaving the JS files pointing at the old namespace produces a 404 on every page load:

| File | Line | Change |
|---|---|---|
| `includes/Modules/Logger/Rest/Devxpert_Logger_Controller.php` | 35 | `protected $namespace = 'devxpert-abilities-log/v1'` |
| `includes/Modules/Logger/Rest/Devxpert_Logger_Logs_Controller.php` | 36 | `protected $namespace = 'devxpert-abilities-log/v1'` |
| `src/js/index.js` | 38 | `/wp-json/devxpert-abilities-log/v1/logger/logs` |
| `src/js/components/LogsTable.js` | 93 | `/wp-json/devxpert-abilities-log/v1/logger/logs` |
| `admin/Main.php` | 191 | `rest_url('devxpert-abilities-log/v1/logger/logs')` |

**Tradeoffs**
- Gained: clear module-owned namespaces; no future collision with AbilityAPI or other modules.
- Made harder: any third-party consumer of the old `devxpert-abilities/v1/logger/logs` endpoint breaks without notice; no deprecation redirect.
- Reconsider: if external consumers exist — add a redirect shim at the old namespace for one release before removing it.

**Evidence**
Feature 027 plan.md D2; memory synthesis hard conflict — plan initially listed only 1 of 5 files, full scope discovered via codebase grep.

---

### 2026-06-06 — Feature 027: no unit tests, accepted deviation from Constitution §VII (DEC-FEATURE-027-NO-TESTS)

**Status**: Active

**Why this is durable**
Constitution §VII Definition of Done requires "Unit tests written and passing for all new logic." Feature 027 ships without tests. Documenting this prevents future architecture reviews from treating the missing tests as an oversight and prevents the precedent from silently spreading to other features.

**Decision**
Feature 027 (Abilities Keys Admin Submenu) ships without PHPUnit or Jest unit tests. Justification: (1) The spec does not request TDD; (2) The feature's primary validation is manual end-to-end testing — install an add-on that hooks `devxpert_abilities_api_init`, confirm its card appears in the grid; (3) `Devxpert_Ability_API_Config` (all static methods, highest unit-test value) is the primary candidate for future tech-debt test coverage.

**Rule**
Any future feature that touches `Devxpert_Ability_API_Config`, `Devxpert_Ability_API_Registry`, or `Devxpert_Ability_API_Processor` SHOULD add PHPUnit tests for those classes at that time. This entry does not blanket-authorize skipping tests for other features.

**Tradeoffs**
- Gained: faster delivery of the admin UI and registration model.
- Made harder: regression detection for Processor gating logic (`is_permitted`) and Config sanitization limits.
- Reconsider: when the AbilityAPI module gains a second consumer; add tests before extending the module.

**Evidence**
Feature 027 governed-tasks session 2026-06-06 — ARCH-003 advisory raised; user confirmed to proceed without tests and document the deviation.

**Where to look next**
`includes/Modules/AbilityAPI/Devxpert_Ability_API_Config.php` (sanitize_entry, size constants — highest unit-test priority),
`includes/Modules/AbilityAPI/Devxpert_Ability_API_Processor.php` (is_permitted — gating logic with multiple branches).

---

### 2026-06-11 — DEC-MCP-TOOLS-PASSTHROUGH-COLUMN

**Status**
Superseded by DEC-PASS-AS-TOOL-REMOVED (2026-06-16).

**Why this is durable**
Establishes the contract between the plugin's abilities table and the MCP server tool
registry. Future code must keep the column and the injection callback aligned.

**Decision**
Per-ability MCP tool pass-through is a tri-state tinyint column (`pass_as_tool`)
on `devxpert_abilities`. NULL = default (server's own tools unchanged); 1 = register
the ability into every MCP server's callable tool registry via `mcp_adapter_init`
P20 (PATH B only). The injection lives in
`Devxpert_Ability_Override_Processor::inject_mcp_tools()` (static action callback),
registered in `boot()` per ARCH-ADV-001. Uses PHP Reflection to access private
`McpServer::$component_registry` because `mcp_adapter_server_config` does not exist
in the installed mcp-adapter version. `mcp_adapter_init` P20 fires after
DefaultServerFactory (P10) and devxpert-mcp database servers (P11). Value 0 (explicit deny) is stored by the sanitizer
but excluded from injection — reserved for future per-server deny semantics.
Protected slugs are rejected at the API layer by
`Devxpert_Abilities_Write_Controller::update_ability()` L308 (slug-level,
strict comparison, fires before sanitize). `mcp_servers` allowlist is respected:
null = all servers; [] = blocked on all; [...] = inject only if current server ID
is in the list (strict comparison).

**Tradeoffs**
- Gained: single toggle, no per-server config UI; matches the shape of existing
  tri-state columns (site_allowed, show_in_mcp). Allowlist check reuses the existing
  `mcp_servers` column — no new storage needed.
- Reconsider: if finer-grained per-server control beyond `mcp_servers` is needed,
  update only `inject_mcp_tools()`. Column schema and REST layer unchanged.

**Where to look next**
`includes/Modules/Abilities/Devxpert_Ability_Override_Processor.php` (`inject_mcp_tools()`),
`includes/Modules/Abilities/Database/Devxpert_Abilities_Query.php`
(`get_pass_as_tool_slugs()`), `src/js/abilities/components/AbilitiesList.jsx`
(`PassAsToolCell`), PATTERN-PROTECTED-SLUGS-JS-LOCALIZE (JS localization pattern).

---

### 2026-06-11 — DEC-MCP-INJECT-REFLECTION-PATTERN

**Status**
Active. Note (2026-06-16): in-plugin consumer removed by Feature 035 alongside `pass_as_tool`.
Pattern retained as the canonical reference for the future `devxpert-mcp` plugin, which
is expected to be the next consumer. See DEC-PASS-AS-TOOL-REMOVED.

**Why this is durable**
Any future feature that injects abilities into MCP server registries post-creation
will hit the same `mcp_adapter_server_config` absence and the same `tools/list` ≠
`tools/call` trap unless this pattern is documented.

**Decision**
`mcp_adapter_server_config` does not exist in the installed mcp-adapter version and
never fires. The canonical post-creation injection pattern is: hook `mcp_adapter_init`
at priority 20 (after DefaultServerFactory P10 and devxpert-mcp P11), iterate
`$adapter->get_servers()`, use PHP Reflection to access the private
`McpServer::$component_registry`, then call `$registry->register_tools($slugs)`.
Do NOT use `mcp_adapter_tools_list` — it only affects the display list; tools added
there are NOT callable via `tools/call`.

**Tradeoffs**
- Gained: both `tools/list` and `tools/call` work; no hard dependency on a
  non-existent filter.
- Reconsider: if mcp-adapter exposes a public API for post-creation tool injection
  in a future version, replace the Reflection approach with that API and remove this
  pattern.

**Where to look**
`Devxpert_Ability_Override_Processor::inject_mcp_tools()` — boot() registration and
full implementation.

---

### 2026-06-11 — Ability_Definition abstract contract simplified to single ability() method (DEC-LIBRARY-CATEGORY-SLUG-REBRAND)

**Context**
Feature 031 renames the Library module's grouping scheme from `main_key`/`sub_key` to
`category`/`slug`. The original design required subclasses to implement four abstract
grouping methods (`main_key()`, `main_key_label()`, `sub_key()`, `sub_key_label()`) in
addition to `ability()`. Discovery of 17 existing concrete subclasses in `devxpert-core-abilities`
revealed that all the necessary grouping information already exists in `ability()['args']['category']`
and `ability()['name']`.

**Decision**
Remove the four abstract grouping methods. `push_definition()` now derives all Library
display fields from the single `ability()` return value:
- `category` ← `args['category']`
- `category_label` ← `ucwords(str_replace('-', ' ', $category))`
- `slug` ← `name`
- `slug_label` ← `args['label']` ?? `name`

**Backwards compatibility**
External subclasses that still implement the old `main_key()`/`sub_key()` methods are
**not broken** — PHP only fatals on *missing* abstract method implementations, not on
extra non-abstract methods. The 17 existing subclasses load and function correctly.

**On-disk config shape**
`devxpert_library_config` site option retains `{enabled, mode, sub_keys: {slug→bool}}`
per category entry. The `sub_keys` inner map key is intentionally preserved for backwards
compatibility with saved configs. Only in-memory field names and JS props were renamed.

**Rule**
New `Ability_Definition` subclasses MUST implement only `ability()`. The `args` array
returned by `ability()` MUST include a `category` key — its absence causes the Registry
to silently reject the definition (logged under `WP_DEBUG_LOG`).

**Evidence**
`includes/Modules/Library/Ability_Definition.php` — `push_definition()` derivation;
`specs/031-library-category-slug-rebrand/plan.md` — Technical Context and Rename Map.

---

### 2026-06-16 — DEC-PASS-AS-TOOL-REMOVED (supersedes DEC-MCP-TOOLS-PASSTHROUGH-COLUMN)

**Status**
Active

**Why this is durable**
Records that per-ability MCP tool-registry injection is no longer a responsibility of this
plugin. Without this entry, future Spec Kit runs that synthesize from
`DEC-MCP-TOOLS-PASSTHROUGH-COLUMN` would silently regenerate the deleted feature.

**Decision**
The `pass_as_tool` tinyint column on `devxpert_abilities`, the
`Devxpert_Ability_Override_Processor::inject_mcp_tools()` hook (formerly registered at
`mcp_adapter_init` P20), the Reflection-based reach into `McpServer::$component_registry`,
and the supporting Sanitizer / Formatter / Merger / Query plumbing are removed. The React
admin "Pass as Tool" column and ability-form Section 4 are removed. Migration on existing
pre-launch dev environments is manual: deactivate plugin, drop the abilities table, reactivate.
No `maybe_upgrade()` ALTER routine and no `$version` bump is added — carrying one past launch
would be dead weight. Inbound REST writes that still include `pass_as_tool` are silently
ignored (default WP REST unknown-param behavior); pinned by
`tests/phpunit/abilities/AbilitiesPassAsToolRemovalTest.php` (SEC-035-001).

Per-ability MCP tool registration responsibility passes to the future `devxpert-mcp`
plugin. Continuing the Feature 034 architectural inversion, the Abilities Manager owns
ability metadata; MCP servers own their tool lists.

**Security rationale**
The primary security benefit is the elimination of the Reflection-based reach into mcp-adapter's
private `$component_registry`. This collapses the plugin's dependency on mcp-adapter internals
to the public hook surface alone; future mcp-adapter releases can change `$component_registry`
freely without breaking this plugin.

**Durable lessons retained**
- `BUG-BERLINDDB-QUERY-PRIVATE-CTOR` — `new Devxpert_Abilities_Query()` is a fatal; always use
  `::instance()`. Applies to every BerlinDB query class in the plugin. Unaffected.
- `BUG-INJECT-MCP-TOOLS-PERMISSION-BYPASS` — AC rules are fail-open when absent; any code
  relying on AC alone must pair with `WP_Ability::check_permissions()` for an authoritative
  gate. Immediate trigger gone; lesson durable. Re-author the partner-gated pattern inline at
  any new call site rather than restoring `user_has_ability_access()` as a "convenience" — the
  helper is preserved only because `build_permission_callback()` still uses it, and any new
  caller must explicitly pair it with `check_permissions()`.
- `BUG-MCP-TYPE-PASSTOOL-CONFLICT` — closed (the conflict surface is removed by this feature).
- `PATTERN-PROTECTED-SLUGS-JS-LOCALIZE` — still in active use by other UI cells.

**Tradeoffs**
- Gained: simpler boot-flow surface (Override Processor's `boot()` deviation narrows from three
  hooks to two); no Reflection reach into third-party private state; smaller schema; clearer
  ownership boundary for MCP tool lists.
- Reconsider: if `devxpert-mcp` ships with a substantially different injection model,
  re-examine whether the Override Processor's `inject_override_args` ARC needs adjustment.

**Where to look next**
`includes/Modules/Abilities/Devxpert_Ability_Override_Processor.php` (surviving methods),
`docs/memory/BUGS.md` (`BUG-INJECT-MCP-TOOLS-PERMISSION-BYPASS` annotation),
`specs/035-remove-pass-as-tool/upgrade-notes.md` (manual migration procedure),
`tests/phpunit/abilities/AbilitiesPassAsToolRemovalTest.php` (silent-ignore contract pin).

---

### 2026-07-03 — DEC-META-DEVXPERT-NAMESPACE

**Status**: Active

**Decision**
Consolidate plugin-specific ability extension fields under a new `$args['meta']['devxpert']` sub-namespace — sibling of `$args['meta']['mcp']` (this plugin's MCP fields) and `$args['meta']['annotations']` (WP-core annotations). Hard cut: retire the top-level `$args['sub_group']` / `$args['sub_group_label']` / `$args['tab_group']` shape introduced by Features 033 and 037. Add-on developers who extend `Ability_Definition` MUST use the nested shape post-Feature 041.

**Rationale**
Consistency of the extension API. The plugin already established the `meta.<ns>` nesting pattern for both its own MCP integration and WP-core annotations. Features 033/037 introduced three Library display fields at the top level of `$args` as an oversight — that placement mixes ownership (top-level `$args` is WordPress core's namespace) and creates future collision risk if WP core ever adds a `sub_group` or `tab_group` field of its own. Feature 041 corrects the placement and captures the convention in `PATTERN-META-DEVXPERT-NAMESPACE` so future field additions follow the same pattern automatically.

**Alternatives considered and rejected**
- **Backward compat with deprecation notice** — rejected. Fields introduced 2-3 weeks ago; no known third-party consumer relies on the top-level shape. A BC layer would live forever as ambient dual-shape support. Feature 040's hard-cut Logger removal is the recent precedent.
- **Fragmented per-feature sub-namespaces** (`meta.library`, `meta.ui`, `meta.abilities-manager`) — rejected. Too fine-grained for a single plugin's own extension surface. `meta.devxpert` acts as this plugin's single reserved namespace, matching how `meta.mcp` is scoped to the MCP integration domain.
- **Rename to `meta.devxpert_abilities` or `meta.devxpert-abilities-manager`** — rejected. Longer keys with no meaningful disambiguation gain. Sibling Devxpert-org plugins (hypothetical `devxpert-mcp`, `devxpert-ability-logs`) MUST use their own key (`meta.devxpert_mcp` or similar) rather than sharing `meta.devxpert` with `devxpert-abilities-manager`. The short key `meta.devxpert` belongs exclusively to this plugin.

**Trade-offs**
- Gained: consistent extension pattern; smaller `ALLOWED_ARGS_FIELDS` surface (8 entries vs 11); documented reserved namespace; future field additions follow the pattern by default via memory synthesis in `/speckit-plan`.
- Reconsider: if a future sibling Devxpert-org plugin needs to write into `meta.devxpert` alongside this plugin (collision scenario), split into `meta.devxpert.<per-plugin-sub-key>` or move that plugin to its own top-level meta key.

**Where to look next**
- `includes/Modules/Library/Ability_Definition.php` (post-041 `push_definition()` refactor).
- `includes/Modules/Library/Devxpert_Ability_Library_Registry.php` (`ALLOWED_ARGS_FIELDS` constant, docblock).
- `docs/memory/ARCHITECTURE.md` (`PATTERN-META-DEVXPERT-NAMESPACE`).
- `tests/phpunit/Modules/Library/Test_Ability_Definition.php` (negative regression tests for the hard cut).
- `specs/041-library-fields-meta-devxpert-namespace/` (full Spec-Kit artefacts).

---

### 2026-07-13 — DEC-ABSORBED-CODE-INCLUDES-TIER

**Status**
Active (accepted deviation from Constitution §I Directory Layout pending PATCH bump in spec 047)

**Why this is durable**
Constitution §I enumerates 5 modules under `includes/Modules/` (PerUser, McpServer, Abilities, Webmcp, AbilityAPI). Feature 046 absorbed a companion plugin's 176-ability runtime that spans 17 heterogeneous capability domains (Block, Cache, Comments, Content, …) — this doesn't fit the "one module per feature area" module contract. Placing it under `Modules/` would (a) collide naming-wise with the existing `Modules/Abilities/` registry-override module and (b) misrepresent the absorbed set as a single feature.

**Decision**
Absorbed heterogeneous capability domains live at the `includes/`-tier (sibling to `Modules/` and `Utilities/`), inside a dedicated folder — currently `includes/Abilities/`. Bootstrap orchestration for the tier lives in one class (`Devxpert_Core_Abilities_Bootstrap`) wired from `Main.php` via the Loader. New self-contained feature modules still go under `Modules/`. Follow-up spec 047 amends the Constitution's Directory Layout to enumerate the new tier (PATCH bump 1.4.8 → 1.4.9).

**Tradeoffs / Prevention**
- Gained: isolated, greppable absorbed tree that never risks name collision with the manager's own modules.
- Reconsider: a future absorption of an unrelated sibling plugin should get its own top-level tier (e.g., `includes/MediaLibrary/`) rather than being mixed under `includes/Abilities/`. The tier's identity is "absorbed devxpert-core-abilities" — not a generic "any-absorbed-runtime" bucket.

**Where to look next**
- `includes/Abilities/Devxpert_Core_Abilities_Bootstrap.php` (the sole hook-adder for the absorbed tree).
- `includes/Main.php::define_public_hooks()` (Bootstrap wiring — variable-first per AC-HOOKS-MAIN).
- `specs/046-absorb-core-abilities-into-manager/plan.md` §Complexity Tracking (V-02 deviation row).
- `specs/047-constitution-include-abilities-tier/spec.md` (follow-up governance stub).

**Tags**: absorption, directory-layout, tier, constitution-deviation, feature-046

---

### 2026-07-18 — DEC-042-BACKUP-FILENAME-TIME-BASED

**Status**: Active

**Decision**
`Backups_Storage::random_backup_filename()` emits `{slug}-{unix-timestamp}-{ms}.zip`. Previously (0.0.9 / 0.0.10) it emitted `backup-{type}-{slug}-{wp_generate_password(12,false)}.zip`.

**Why this is durable**
The trade-off recurs any time someone asks "why aren't backup filenames random?" — new backups gain human-readability + lexicographic-sort = chronological-sort at the cost of the enumeration-by-guessing defense a random suffix provided. Directory listing remains disabled by `.htaccess` (`Options -Indexes`) and PHP execution is still blocked by `FilesMatch` for PHP-group extensions, so the practical attack requires guessing both the slug AND the creation time within the millisecond, then a bypass of one of the two `.htaccess` defenses. The `manage_options` gate on `zip-list` / `zip-download` remains as a third layer.

**Tradeoffs / Prevention**
- Gained: readable filenames, chronological sort, sub-second collision safety via the 3-digit `ms` suffix from `microtime(true)`.
- Reconsider IF: backups start containing site-secrets that an unauthenticated attacker could enumerate; or if the `.htaccess` becomes unreliable (nginx serves index.php but not `.htaccess`). In that case switch to a REST-streaming download endpoint gated by `manage_options` instead of exposing raw URLs.

**Where to look**
- `includes/Abilities/Utilities/Backups_Storage.php::random_backup_filename()` (the helper).
- `includes/Abilities/Utilities/Backups_Storage.php::filename_slug_segment()` + `filename_time_segments()` (private helpers).
- `includes/Abilities/Utilities/Backups_Storage.php::resolve_dir()` (`.htaccess` hardening — the enumeration mitigation this decision relies on).
- `specs/042-core-category-and-wp-core-update/spec.md` (Clarifications section).

**Tags**: backup, filename, time-based, enumeration, tradeoff, feature-042

---

### 2026-07-18 — DEC-CATEGORY-FOLDER-NOT-MODULE

**Status**: Active

**Decision**
Adding a new folder under `includes/Abilities/<Category>/` is NOT the creation of a new module per Constitution §I. Category folders are the sub-partitioning strategy inside the existing **Custom Ability Registration** module — same layer occupied by `Plugins/`, `Themes/`, `FileManager/`, `Cache/`, `Database/`, `Users/`, `Block/`, `Settings/`, `Fonts/`, `Content/`, `Taxonomies/`, `Media/`, `Comments/`, `Menus/`, `Options/`, `Cron/`, `SiteHealth/`, and (as of Feature 042) `Core/`.

**Why this is durable**
Constitution §I locks the module list at five. Anyone adding new abilities will otherwise wonder whether they can create a new Category folder without amending the Constitution. Answer: yes — as long as the folder ships a `Category_Registrar.php` mirroring `FileManager/Category_Registrar.php`, contains only ability classes extending `Ability_Definition`, and is wired via `Devxpert_Core_Abilities_Bootstrap::register_category_callbacks()` + `register_abilities()`. Complements the existing `DEC-ABSORBED-CODE-INCLUDES-TIER` (which established the includes/-tier placement for the absorbed abilities in Feature 046).

**Tradeoffs / Prevention**
- Gained: freedom to add new Category folders freely for logical grouping without Constitution amendment.
- Reconsider IF: a proposed Category would introduce cross-cutting concerns beyond ability registration (persistence, external service integration, custom UI beyond DataForm/DataViews). Those belong in one of the five actual modules or trigger a Constitution amendment.

**Where to look**
- `includes/Abilities/Core/` (Feature 042 addition — the concrete case that triggered this decision).
- `includes/Abilities/Devxpert_Core_Abilities_Bootstrap.php::register_category_callbacks()` + `register_abilities()`.
- `.specify/memory/CONSTITUTION.md` §I (module enumeration lock).
- `specs/042-core-category-and-wp-core-update/architecture-review.md` (module-enumeration table).

**Tags**: category-folder, module-boundary, constitution, sub-partition, feature-042

---

### 2026-07-27 — Ability-definition abstract base classes MAY register hooks in their constructor (DEC-ABILITY-DEFINITION-CTOR-HOOKS)

**Status**: Active (Accepted Deviation from Constitution §I Boot Flow Rule)
**Scope**: Plugin-wide / Abstract base classes

**Decision**
Abstract base classes whose contract is "instantiate once → auto-register with WordPress" MAY register hooks in their own constructor via `add_action`/`add_filter` (not `$this->loader->…`). Formalises the pre-existing `Ability_Definition` pattern (~176 concrete subclasses shipping today) and covers the Feature 060 `Devxpert_Integration_Ability_Base`. Sibling to `DEC-EXTERNAL-PACKAGE-HOOK-CTOR`.

Applies ONLY to abstract classes whose subclasses are numerous and whose constructor is the natural registration point. Does NOT extend to feature-module singletons, REST controllers, or any class instantiated by Main.php — those continue to follow the strict Boot Flow Rule.

**Why this is durable**
Feature 060 introduced the second abstract base class in this plugin (after `Ability_Definition`) that registers hooks from its own constructor rather than via `Main.php`'s Loader. Without a formal accepted-deviation entry, every future code reviewer will re-raise the concern and potentially "fix" the pattern by routing hooks through the Loader — which would break the "instantiate once, auto-register" contract that 176 `Ability_Definition` subclasses and future integration subclasses rely on.

**Tradeoffs / Prevention**
- Gained: subclass authors only write `new My_Subclass()`; no per-subclass Loader wiring in Main.php.
- Made harder: strict Boot Flow Rule audits must special-case abstract base classes.
- Reconsider IF: WordPress core adds a first-class "collect definitions" mechanism that lets us aggregate subclass registrations without constructor-time filter adds.

**Where to look**
- `includes/Modules/Library/Ability_Definition.php` — original precedent (Feature 027).
- `includes/Modules/Library/Integrations/Devxpert_Integration_Ability_Base.php` — Feature 060 second usage.
- `.specify/memory/CONSTITUTION.md` §I Boot Flow Rule — the rule being deviated from.
- `docs/memory/DECISIONS.md#DEC-EXTERNAL-PACKAGE-HOOK-CTOR` — sibling deviation for external Composer packages.

**Tags**: boot-flow-rule, constructor-hooks, ability-definition, integration, accepted-deviation, feature-060

---

### 2026-08-24 — DEC-DB-CORE-TABLE-ALLOWLIST — Physical table names always resolved via 18-key logical allowlist

**Status**: Active
**Scope**: Database abilities, Utilities
**Tags**: db-security, table-allowlist, injection-prevention, wpdb, feature-086, feature-087

**Decision**: Every database ability that touches core tables MUST resolve physical table names via `Database_Core_Table_Allowlist::resolve( $logical_key )`, never accept a raw physical name from the caller. The allowlist contains 18 fixed keys (10 blog-scoped + 8 network-global) each mapping to a `$wpdb->{key}` property.

**Tradeoffs**:
- Gained: Arbitrary-identifier injection is impossible at the schema level; multisite-safe (blog keys use current-blog prefix); auditing is trivial (grep for `Database_Core_Table_Allowlist::`).
- Reconsider: If we ever need to touch non-core plugin tables (unlikely for maintenance abilities).

**References**:
- `includes/Abilities/Utilities/Database_Core_Table_Allowlist.php` — the allowlist implementation.
- `includes/Abilities/Database/Audit_Core_Table_Engines.php` — first consumer (087).
- `includes/Abilities/Database/Convert_Core_Tables_To_Innodb.php` — DDL consumer (087).

---

### 2026-08-24 — DEC-DB-DUAL-GATE-DDL — Irreversible DDL writes require both dry_run=false AND confirm=true

**Status**: Active
**Scope**: Database abilities, safety envelope
**Tags**: ddl, dry-run, confirm-gate, mutation-safety, feature-086, feature-087

**Decision**: Any database ability performing DDL or bounded destructive writes (`Convert_Core_Tables_To_Innodb`, `Cleanup_Expired_Transients`, `Set_Option_Autoload`) MUST require both `dry_run=false` AND `confirm=true` in the input payload for live writes. Either flag alone (or missing) returns a dry-run envelope. Defaults: `dry_run=true`, `confirm=false`.

**Tradeoffs**:
- Gained: Two independent affirmatives eliminate accidental live writes from partial payloads; dry-run always returns a predictable "here's what would happen" shape.
- Reconsider: For read-only audits (which use no gate) or for hardening existing non-gated abilities (`cache/delete-expired-transients` uses `dry_run=false` default for backward compat — see the additive-hardening note in 086 planning doc).

**References**:
- `includes/Abilities/Database/Cleanup_Expired_Transients.php` — bounded destructive write with the gate.
- `includes/Abilities/Database/Set_Option_Autoload.php` — bounded destructive write with the gate.
- `includes/Abilities/Database/Convert_Core_Tables_To_Innodb.php` — DDL with the gate.
- `docs/planning/086-database-health-and-safe-writes.md` — planning brief for the pattern.

---

### 2026-08-24 — DEC-DB-MUTATION-ATTRIBUTION — Irreversible DDL uses tri-state (statement / postcondition / mutation) attribution

**Status**: Active
**Scope**: Database abilities, DDL responses
**Tags**: ddl, mutation-attribution, postcondition, wpdb, feature-087

**Decision**: Any ability performing irreversible DDL (starting with `Convert_Core_Tables_To_Innodb`) MUST use `Database_Mutation_Attribution::classify()` to attribute each per-item outcome and `::aggregate()` for the batch summary. The tri-state is: statement outcome (`succeeded` / `failed`), postcondition (`met` / `failed` / `unknown`), and mutation outcome (`changed` / `unchanged` / `partial` / `unknown` / `none` / `partial_or_unknown`). Never report "changed" solely on statement success; always re-read the target state after the write.

**Tradeoffs**:
- Gained: Callers can distinguish "definitely changed" from "unknown outcome" (statement returned success but postcondition read failed); partial-batch attribution is honest.
- Reconsider: Never — this is the honest DDL response shape and shouldn't be relaxed.

**References**:
- `includes/Abilities/Utilities/Database_Mutation_Attribution.php` — the utility.
- `includes/Abilities/Database/Convert_Core_Tables_To_Innodb.php` — first consumer.

---

### 2026-08-24 — DEC-ABILITY-SUGGESTED-PLUGINS-CONTRACT — meta.devxpert.suggested_plugins[] contract owned by the framework, not per-ability

**Status**: Active
**Scope**: Ability_Definition / Library payload
**Tags**: framework-contract, meta-devxpert, suggested-plugins, backwards-compatible, feature-088

**Decision**: The `meta.devxpert.suggested_plugins[]` field is a framework-level contract owned by `Ability_Definition` + `Devxpert_Ability_Library_Registry`. Ability authors opt in by overriding the optional `protected suggested_plugins(): array` template method; the base class auto-injects into meta only when non-empty. Each entry declares 3 required fields (slug, name, reason) + 2 optional strings (url, covers) + 2 boolean flags (`plugin_provides_abilities`, `devxpert_provides_integration`) that signal to the UI/agent whether installing the plugin adds native ability discovery, unlocks an Devxpert integration, both, or neither. Payload transformations (kill-switch, `is_active` enrichment, malformed-entry drop) happen exactly once in `Registry::get_definitions()`.

**Why this is durable**: Prevents per-ability duplication where each subclass would implement its own suggestion mechanism inconsistently. Any future framework field (badges, health flags, deprecation notices, related-abilities links) should follow the same shape — one template method + one Registry decoration point — rather than being injected 500× at subclass level.

**Tradeoffs**:
- Gained: byte-identical payloads for 500+ existing abilities (verified by full-suite regression on merge); one gate covers REST + MCP + Library UI so admin toggles never leak between consumers; consistent runtime enrichment shape
- Reconsider: only if per-ability logic actually needs to bypass framework gating (no known case)

**References**:
- `includes/Modules/Library/Ability_Definition.php` — template method + `push_definition()` auto-inject
- `includes/Modules/Library/Devxpert_Ability_Library_Registry.php` — `apply_suggested_plugins_decoration()` (kill-switch + is_active enrichment)
- `admin/Partials/SettingsMenu.php` — "Disable the Plugin suggestion" checkbox owning the `devxpert_disable_plugin_suggestions` option
- `specs/088-ability-suggested-plugins-framework/contracts/*.md` — full contract text

---

### 2026-08-28 — DEC-ABILITY-SUGGESTED-ABILITIES-CONTRACT — meta.devxpert.suggested_abilities[] framework contract mirrors the Feature 088 shape

**Status**: Active
**Scope**: Ability_Definition / Library payload
**Tags**: framework-contract, meta-devxpert, suggested-abilities, backwards-compatible, feature-095

**Decision**: The `meta.devxpert.suggested_abilities[]` field is a framework-level contract owned by `Ability_Definition` + `Devxpert_Ability_Library_Registry`. Ability authors opt in by overriding the optional `protected suggested_abilities(): array` template method; the base class auto-injects into meta only when the return is non-empty. Each entry declares 2 required strings (`slug`, `reason`) + 1 optional free-form string (`saves`). The kill-switch (`devxpert_disable_ability_suggestions`, default `0` — negative-framed to match `devxpert_disable_plugin_suggestions`) is honored exactly once inside `Registry::get_definitions()` as a pure strip; the ability's canonical `args` on registration always carries the declared entries so the switch takes effect on the very next request without cache invalidation. `push_definition()` never mutates `args.description` — hints surface only through `mcp-adapter-get-ability-info` and the Library REST endpoint, never through `discover-abilities`, so discovery-time payloads stay small.

**Why this is durable**: This is the second framework field in `meta.devxpert.*` — the pattern of "silent-default meta field + template-method opt-in + Registry-time kill-switch" is now a codebase convention. Any future ability-facing hint field (deprecation notices, alternative-payload hints, benchmarking suggestions) should follow the same three-part shape. When a third occurrence lands, the `push_definition()` injection blocks and the Registry strip blocks should be extracted into a shared helper — three copies is the maintenance-risk threshold.

**Tradeoffs**:
- Gained: byte-identical payloads for the ~325 existing abilities that don't override (spec SC-004 guarantee); one gate covers REST + MCP + Library UI; the ability's canonical registration state remains authoritative so debugging tools can always inspect declared-but-hidden suggestions
- Gained: no framework-level slug validation matches Feature 088 — third-party ability plugins can ship suggestions pointing at abilities the user hasn't installed without a hard failure
- Reconsider: only if a future consumer needs suggestions to appear in `discover-abilities` (currently intentionally omitted to keep listing payloads small). If that arrives, the addition should be a discovery-side transform, not a description mutation

**References**:
- `includes/Modules/Library/Ability_Definition.php` — `suggested_abilities()` template method + `push_definition()` auto-inject block (parallel to `suggested_plugins()`)
- `includes/Modules/Library/Devxpert_Ability_Library_Registry.php` — `apply_suggested_abilities_decoration()` (pure kill-switch strip)
- `admin/Partials/SettingsMenu.php` — "Disable ability suggestions" checkbox owning `devxpert_disable_ability_suggestions`
- `uninstall.php` — cleanup of the toggle option
- `specs/095-suggested-abilities-framework/contracts/ability-payload.md` — full contract text
- Sibling: [[DEC-ABILITY-SUGGESTED-PLUGINS-CONTRACT]] (Feature 088)

---

### 2026-09-08 — Admin-only UI features are not Constitution §I modules (DEC-ADMIN-UI-NOT-MODULE)

**Status**: Active

**Why this is durable**
Constitution §I enumerates a fixed set of feature areas and the Directory Layout lists them, so any
new `includes/Modules/<X>/` directory requires a PATCH amendment plus a sync impact report. That
cost is justified for a new capability and wasteful for a UI surface over existing capability.

**Decision**
An admin surface that registers no abilities, owns no persisted data, and defines no domain is NOT
a §I feature area. Place it in `admin/Partials/<Feature>/`, put shared logic in
`includes/Utilities/`, and attach any REST routes as a sub-controller of the module whose data it
serves. Reserve new module directories for genuine capability.

**Tradeoffs**
- Gained: no amendment churn; the five-area enumeration keeps meaning something.
- Made harder: a feature's files span `admin/Partials/`, `includes/Utilities/`, and another
  module's `Rest/` — locate it via the spec, not the directory tree.
- Reconsider: if such a surface later grows domain data, promote it to a real module and amend §I.

**Constraint that survives either way**
Module Contract #3 still forbids sibling-module reach-through. If the UI needs another module's
data, that module MUST expose it via a WordPress filter (Module Contract #4) — do not import its
classes across the boundary.

**Evidence**
Feature 099 (`specs/099-quick-connect-wizard/research.md` R1). Sibling precedent:
[[DEC-CATEGORY-FOLDER-NOT-MODULE]] (Feature 042).

---

### 2026-09-08 — Third-party embeds in wp-admin must be consent-safe (DEC-ADMIN-THIRD-PARTY-EMBED)

**Status**: Active

**Why this is durable**
An `<iframe>` in an authenticated admin screen discloses the admin's IP, user agent, and a
`Referer` revealing the site's admin URL to a third party — before any user action. It also runs
against WordPress.org Guideline 7 (external requests without consent), which this plugin must keep
clear of.

**Decision**
Any third-party embed on an admin screen MUST:
1. use the privacy-enhanced host where one exists (`youtube-nocookie.com`, not `youtube.com`);
2. set `referrerpolicy="strict-origin-when-cross-origin"` — **not** `no-referrer`, see the
   2026-09-09 amendment below — and `loading="lazy"` unless the frame must begin playing at once;
3. prefer a **click-to-load facade** — a locally-hosted still that swaps in the iframe on click, so
   the third-party request is user-initiated;
4. always pair with a plain external link, so the content stays reachable when the embed is blocked
   by connectivity, a privacy tool, or regional restriction.

**Tradeoffs**
- Gained: no unconsented disclosure; graceful degradation; Guideline 7 clear.
- Made harder: a facade is one extra click and needs a local still image.
- Reconsider: if a first-party self-hosted player is introduced.

**Evidence**
Feature 099 security review SEC-001 (`specs/099-quick-connect-wizard/security-review-plan.md`),
MODERATE / CWE-829. Introduced by the wizard's three walkthrough screens.

**Amendment — 2026-09-09: `no-referrer` does not work and must not be used**
Clause 2 originally mandated `referrerpolicy="no-referrer"`. Implementing it verbatim broke
playback outright: YouTube refused the embed with *"Video player configuration error (Error 153)"*.
The host needs a `Referer` to verify which origin is permitted to embed a video, and sends nothing
back when it has none. A privacy rule that stops the content loading is not a privacy win — it is
an outage that the next person will "fix" by deleting the whole clause.

`strict-origin-when-cross-origin` is the correct setting and still satisfies the finding: it sends
the bare origin (`https://example.com`) and never the full admin URL with its page and query string.
The admin path — the thing SEC-001 was actually about — stays private. Verified in-browser on
Feature 099 screen 2; `src/js/quick-connect/components/VideoEmbed.jsx` carries the same note so the
policy is not "tightened" back into breakage.

---

### 2026-09-09 — Autoplay is a per-screen opt-out of the embed facade, never a default (DEC-ADMIN-EMBED-AUTOPLAY-EXCEPTION)

**Status**: Active

**Why this is durable**
[[DEC-ADMIN-THIRD-PARTY-EMBED]] clause 3 requires a click-to-load facade, and the reason is the
whole finding: with a facade, contact with the third party happens on a deliberate press; without
one, it happens on page load, disclosing the admin's IP, user agent and origin to a party the
operator never chose to contact. Product direction can legitimately want a recording to start on
its own. What must not happen is that request arriving as a component default, spreading to screens
where nobody weighed it, and quietly voiding the parent decision everywhere.

**Decision**
An admin embed MAY start on its own only when **all** of the following hold:
1. the screen's purpose *is* the recording — not a screen that merely contains one;
2. autoplay is passed per-instance (`<VideoEmbed autoPlay />`), never baked into the component's
   own default, so every autoplaying screen is greppable and each one was a decision;
3. playback is muted — browsers block audible autoplay outright, so an unmuted autoplay is a still
   frame, not a feature;
4. `loading` is `eager` for that instance, since `lazy` defers the request and stalls the start;
5. the external fallback link of clause 4 is still present.

Every other embed keeps the facade. A screen that shares one recording with sibling screens does
**not** qualify: several copies of one video autoplaying across a single flow is worse than a click.

**Tradeoffs**
- Gained: the parent decision holds by default; each exception is deliberate, narrow and findable.
- Made harder: two ways to render one component, so reviewers must check which is in use.
- Reconsider: if a first-party self-hosted player lands, the disclosure disappears and this
  exception becomes unnecessary rather than merely narrow.

**Evidence**
Feature 099 screens 2 and 3, on explicit product instruction (PR #174). Implemented as an opt-in
`autoPlay` prop on `src/js/quick-connect/components/VideoEmbed.jsx`, seeded into `useState` so an
autoplaying screen renders the iframe on its first pass with no facade flash. Screens 4-7 keep the
facade. Supersedes the parent's FR-019 "nothing autoplays" claim for these two screens only.

---

### 2026-09-08 — Server-side capability checks need a matching UI affordance (DEC-CAPABILITY-AFFORDANCE-PARITY)

**Status**: Active

**Why this is durable**
Escalated capabilities (`install_plugins`, `activate_plugins`, `edit_files`) are enforced server-side
and then forgotten client-side. The endpoint is safe, but a user holding `manage_options` without the
escalated capability is shown a control that always fails. The bug is invisible to the developer, who
tests as an administrator with every capability.

**Decision**
Any action gated by a capability stricter than the page's own MUST surface that capability in the
state payload the UI reads, and the UI MUST replace — not merely disable — the control when it is
false. Prefer an explanatory "Ask a site administrator" message over a disabled button with no reason.

**Tradeoffs**
- Gained: no dead controls; the reason is legible to the user who cannot act.
- Made harder: one extra boolean in each state endpoint that gates an escalated action.
- Reconsider: never — this is strictly additive.

**Evidence**
Feature 099: SC-009 required it, the server enforced it (tasks T040/T046), and no task implemented
the UI half until the task security review caught it (SEC-T02 → T073). Prior art:
`devxpert-pro/admin/Partials/QuickSetup/QuickSetupPage.php` renders "Ask a site administrator" when
`install_plugins` is absent.

---

### 2026-09-09 — Changing *when* a third party is contacted is a disclosure change (DEC-EXTERNAL-SERVICE-DISCLOSURE-TRIGGER)

**Status**: Active

**Why this is durable**
`README.txt`'s `== External Services ==` section does not merely name the services this plugin
touches — it states *when* each one is contacted, and the existing Calendly entry leads with "Never
on page render." That phrasing is the disclosure. So a change to the trigger is a change to the
disclosure even when the service, the code path and the transmitted data are all identical, and even
when the diff looks purely like a UI tweak.

Feature 099 made exactly that change without noticing: two wizard screens moved from a click-to-load
facade to autoplay, which moved the YouTube request from click-time to render-time. YouTube was not
disclosed at all at that point, and the autoplay change is what made the omission matter under
WordPress.org Guideline 7 (external requests without consent) rather than merely being incomplete.

**Decision**
Any change to **whether or when** an external service is contacted requires revisiting
`README.txt` `== External Services ==` in the same change — not only new services. Treat these as
disclosure-affecting:
- a facade, lazy-load or consent gate being removed, or autoplay being added;
- a request moving from a user action to page render, or from one screen to many;
- a referrer, host or cookie posture changing (e.g. privacy-enhanced host swapped for the default).

Each entry states what the service is, when it is contacted, what data leaves the browser, how to
avoid it, and links to terms and privacy policy.

**Tradeoffs**
- Gained: the disclosure keeps matching the code, which is the only version of it that matters at
  review time.
- Made harder: a UI-only change can now carry a README edit, which is easy to forget precisely
  because the code diff looks unrelated.
- Reconsider: never while this plugin ships on WordPress.org.

**Evidence**
Feature 099 Phase 8 (PR #177). YouTube and the GitHub release link were both undisclosed; added
alongside the autoplay change that made the YouTube contact render-time. Related:
[[DEC-ADMIN-THIRD-PARTY-EMBED]] (how to embed) and
[[DEC-ADMIN-EMBED-AUTOPLAY-EXCEPTION]] (when autoplay is permitted) — this entry is the reporting
obligation the second one triggers.

---

### 2026-09-10 — Ability tabs are task groups, capped at thirteen (DEC-ABILITY-GROUP-TAXONOMY)

**Context**
The Ability Integrations screen had 18 tabs, derived from `meta.devxpert.tab_group`. One of them,
`core`, held 105 of the ~450 abilities — nine whole folders plus parts of two more. It was not a
subject; it was where abilities landed when nobody chose. Fourteen of the other tabs mapped 1:1 to a
single card, so the tab level bought them nothing. Two folders were split arbitrarily across two tabs
(`Settings/` 10 `core` + 1 `settings`; `SiteHealth/` 3 + 3), which made the same card render twice
showing a different half of itself each time.

Separately, Feature 100 will expose one MCP tool per group. That turns the tab count from a UI
preference into a number with a measurable ceiling.

**Decision**
Tabs are **task groups named for what an administrator is doing**, not for where the code lives.
Thirteen of them: `content`, `blocks`, `appearance`, `configuration`, `users`, `updates`, `cron`,
`cache`, `database`, `files`, `diagnostics`, plus `elementor` and `rank-math` when active.

Three rules follow:

1. **`tab_group` is assigned per ability, not per folder.** Five categories legitimately span two
   groups — an ability is filed by its job. `LibraryCard` already renders membership chips, so a
   card in two tabs announces itself.
2. **Thirteen is a ceiling, not a coincidence.** Anthropic documents tool-selection accuracy degrading
   past 30–50 available tools; production telemetry puts Haiku below 90% between 10 and 15 and Sonnet
   below 90% at 30. Adding a fourteenth group is cheap in wp-admin and not cheap in an AI client.
   Adding one is a decision, not a reflex.
3. **Move a file between folders only when its slug namespace already disagrees with its folder.**
   Eight abilities registering as `blocks/*` inside `Content/` were moved to `Block/`; their slugs did
   not change, so no MCP client was affected. Three superficially similar candidates were left alone
   because their slug matched their folder — moving them would relocate the inconsistency or force a
   breaking slug rename.

**Tradeoffs**
- Gained: every tab has a describable job, and the tab set is the same concept the MCP tool set will
  use — one taxonomy instead of two.
- Made harder: a category's enable toggle and All/Specific mode are keyed by category, so a card
  spanning two groups shows one shared switch in both places. Turning `Block` off from Appearance
  also removes its authoring abilities from Blocks. The chips warn; the control is genuinely shared.
- Made harder: `?tab=core` and nine other deep links no longer resolve (they fall back to `All`,
  silently, per spec 052).
- Reconsider: if the five spanning categories are ever split into real separate categories, the shared
  switch disappears and this tradeoff goes away. That needs a config migration — `devxpert_library_config`
  is keyed by category.

**Evidence**
Feature 101. 229 `tab_group` declarations changed, 8 files moved, `core` retired. The runtime has no
allow-list, no `register_tab()` and no server-side validation, so nothing fails when an ability is
misfiled — `tests/phpunit/Modules/Library/Test_Ability_Group_Map.php` is the only guard and holds the
canonical map. Related: [[PATTERN-ABILITY-LIBRARY-TAB-AUTO-DERIVE]] (the derivation and its
silent-misplacement failure mode, which `core` was a slow-motion instance of) and
[[DEC-META-DEVXPERT-NAMESPACE]] (which establishes the field).

---

### 2026-09-10 — The ability group identifier is load-bearing, not display-only (DEC-ABILITY-GROUP-IDENTIFIER-LOAD-BEARING)

**Context**
Feature 037 introduced `meta.devxpert.tab_group` as a purely presentational field and said so
explicitly. FR-009: *"The group identifier MUST be display-only. It MUST NOT be written to saved
configuration, MUST NOT affect ability execution, and MUST NOT change the REST API surface."* SC-005
went further: *"The group identifier never appears in any persisted store (saved configuration, REST
response body, database row) — it lives only in the in-memory definition exposed to the admin page
renderer."*

That was correct for a field whose only job was choosing a tab. Feature 101 then made the identifier
the product's primary organising concept, and Feature 100 makes it decide **which MCP tools exist and
what each one dispatches to**. Thirteen tools exist because thirteen distinct values exist.

**Decision**
`tab_group` is **load-bearing**. Two of FR-009's clauses stand and two do not, and the distinction is
worth keeping precise rather than declaring the whole requirement dead:

| FR-037 clause | Status |
|---|---|
| MUST NOT be written to saved configuration | **Stands.** Nothing persists it. Note this is why storing a resolved group membership between requests was cut from Feature 100 — a cache of a `tab_group`-derived list would breach it. |
| MUST NOT affect ability execution | **Stands, narrowly.** An ability invoked directly behaves identically. The identifier changes whether it is *reachable through a Toolset* — routing, not execution. |
| MUST NOT change the REST API surface | **Superseded.** The MCP tool catalogue is derived entirely from it. |
| SC-005: never in a REST response body | **Superseded.** A Toolset response names the group it answers for. |

The practical consequence is the reason this entry exists: **retagging an ability's `tab_group` is no
longer a cosmetic edit.** It moves that ability between MCP tools, changing what a connected assistant
can reach, with nothing in the diff to say so.

**Tradeoffs**
- Gained: one identifier serves the admin screen and the tool catalogue, so the two cannot disagree.
  The alternative — a second, tools-only field — would have been identical in all ~450 abilities with
  nothing keeping the pair in sync, which is the drift shape that produced the Settings 10/1 split in
  the first place.
- Made harder: a maintainer fixing a mis-tagged ability is now changing an integration surface. The
  mitigation is `tests/phpunit/Modules/Library/Test_Ability_Group_Map.php`, which pins every ability's
  group and fails naming the ability — so the change cannot be silent even though it is invisible in
  review.
- Reconsider: if the tool surface ever stops being derived from the same identifier the tabs use.

**Evidence**
Feature 100 spec, and Feature 101 as merged (`5cf50ec4`). The two `tab_group` comments in
`Devxpert_Ability_Library_Registry` that asserted display-only status have been corrected; the
neighbouring comments about `sub_group` and `card_variant` are untouched, because those fields remain
display-only and the claim is still true of them. Related: [[DEC-ABILITY-GROUP-TAXONOMY]] (what the
groups are and why thirteen is a ceiling) and [[PATTERN-ABILITY-LIBRARY-TAB-AUTO-DERIVE]] (how the
identifier is consumed, and its silent-misplacement failure mode).

---

### 2026-09-11 — DEC-TOOLSET-DISPATCH-CONTRACT — One dispatcher ability per group, with three permission layers that must not be collapsed

**Status**: Active
**Scope**: Abilities/Toolset (every route by which an MCP client reaches the ability catalogue)
**Tags**: toolset, dispatcher, mcp, permissions, exposure, wp-ability-execute, feature-100

**Decision**: Each ability group gets one Toolset — a single ability taking `action = discover | info | execute` that routes to the abilities in its own group. All behaviour lives on `Base_Toolset_Ability`; the thirteen subclasses declare four things each (`group`, `slug`, `toolset_label`, `toolset_description`) and carry no logic. A subclass that grows logic means the logic belongs on the base.

Toolsets register directly on `wp_abilities_api_init` rather than through `Ability_Definition`. A definition would publish a row on the Integrations screen, and a Toolset is plumbing — an operator toggling one would take its whole group offline with nothing on screen saying why. For the same reason they are protected (`Devxpert_Protected_Abilities`, contributed per-instance) and declared as tool-level abilities to the transport, and they ship `meta.mcp.public = false` so the vendor default server's catalogue does not silently grow by thirteen.

**Three permission layers, none skippable:**

1. The Toolset's own capability (`devxpert_toolset_capability`, default `read`) gates the *listing*. Deliberately low — hardcoding `manage_options` would lock out a legitimately-scoped editor while protecting nothing, because every run still passes the target's own check.
2. For `execute`, the target's own `check_permissions()` runs *before* dispatch, so a denial is a real authorisation failure rather than a soft miss.
3. Dispatch goes through `WP_Ability::execute()` — **never** `do_execute()` and never the raw callback. That is what keeps normalisation, input validation, `Devxpert_Ability_Override_Processor`, access control, output validation and all four lifecycle actions in the loop.

Layers 2 and 3 mean the target's permission check runs twice on a permitted call. **This is intentional and must not be optimised away.** `Test_Toolset_Permissions::test_dispatch_invokes_execute_and_checks_twice` asserts the count is exactly two, so removing either layer fails loudly.

**Miss versus denial.** The two are different and are reported differently, matching the sibling transport's own meta tools:

| Outcome | Response | Why |
|---|---|---|
| Ability does not exist | soft `ability_not_found` | a typo; the caller can correct it |
| Exists, wrong group | soft `ability_not_in_group`, naming the right tool | the single most useful thing a Toolset can say |
| Hidden by policy | **`WP_Error` 403** raised in `permission_callback` | an operator decision; retrying will never help |

**Exposure is a seam, not a hardcode.** `devxpert_toolset_member_visible( $visible, $ability, $group, $context )` is applied in `members()`, which gates all three actions from one place. Nothing here hooks it; the sibling `devxpert-mcp` does, to apply per-server exposure. The rule this establishes: **every route into the ability catalogue must answer the same exposure question.** Toolsets were a fourth route and initially answered none of it, so an ability an operator had hidden for one server was still listed and still executable through its Toolset.

**Tradeoffs**
- Gained: an assistant works through ~450 abilities a group at a time instead of receiving the whole catalogue unfiltered. Thirteen tool definitions sit well inside the range where model tool-selection stays reliable — see [[DEC-ABILITY-GROUP-TAXONOMY]] for why thirteen is a ceiling.
- Made harder: four surfaces now reach the same catalogue (three meta tools plus Toolsets), and each new one must be wired into exposure, protection and tool-level declaration. The seam above is what makes that a hook rather than a rewrite.
- Reconsider: if the transport ever gains native grouping, the dispatchers become redundant plumbing.

**Evidence**
Verified against a live WordPress 7.1 site, not inferred: thirteen Toolsets registered with member counts matching the Feature 101 group map; `info` and `execute` working end to end; cross-group and Toolset-to-Toolset dispatch both refused; a per-server override taking `toolset-users` from 16 members to 15 with `info` reporting `not_found` and `execute` returning 403. Related: [[DEC-ABILITY-GROUP-IDENTIFIER-LOAD-BEARING]] (retagging an ability moves it between tools), [[DEC-TOOLSET-SLUG-NAMESPACE]], [[BUG-MCP-SOFT-FAILURE-COLLAPSED]].

---

### 2026-09-11 — DEC-TOOLSET-SLUG-NAMESPACE — `toolset/` names abilities that act on the catalogue itself, and is not a vendor prefix

**Status**: Active
**Scope**: Abilities/Plugin-wide (slug conventions)
**Tags**: slug, namespace, toolset, mcp, tool-naming, feature-100

**Decision**: Amends the topic-namespace convention rather than breaking it. Topic namespaces (`blocks/`, `database/`, `users/`) name **the resource an ability acts on**. `toolset/` is reserved for abilities that act on **the ability catalogue itself**. `toolset/content` is therefore consistent with `content/get-post`, not an exception to it.

The vendor sanitizer maps `/` to `-`, so clients see `toolset-content`; the longest is `toolset-configuration` at 21 characters against a 128 limit, so no `mcp_adapter_tool_name` filter is needed.

**Evaluated against WordPress.com and deliberately not copied.** Their MCP tools reference names the equivalent facades `wpcom-mcp-content-authoring`, `wpcom-mcp-site` — a product prefix with no collective noun. Two reasons that scheme does not transfer:

1. **Their prefix names the service.** `wpcom-` tells a model "this operates on WordPress.com", a genuine capability boundary when several servers are connected. An `devxpert-` prefix would name the *plugin vendor*, which is not a boundary a model needs — the client already namespaces by server (`mcp__<server>__toolset-content`). It would be the third redundant namespace in one identifier.
2. **The prefix carries no discriminative signal** — it is constant across all thirteen, so it cannot help a model choose between them. What it *can* do is mislead: `devxpert-users` reads like "an Devxpert users ability" (one operation), where `toolset-users` reads like "the users toolset" (a container). That nudge matters at exactly the moment a model decides whether to send `action: discover`.

`devxpert-toolset-<group>` was offered as a branding compromise and declined.

**Tradeoffs**
- Gained: the thirteen dispatchers cluster under a prefix that states what they are, distinct from the ~450 topic-namespaced abilities they reach.
- Made harder: diverges from a widely-referenced reference implementation, so expect the question again.
- Reconsider: only on an explicit ask. Renaming is breaking for every connected MCP client with no back-compat alias, and is cheap only while the surface is unreleased.

**Evidence**
WordPress.com MCP tools reference, read 2026-09-11. This entry exists because Feature 100's planning brief called for it explicitly: without it "a later cleanup pass will 'correct' the slugs and silently rename every tool." Related: [[DEC-SLUG-CONVENTION-VERB-FIRST]], [[DEC-TOOLSET-DISPATCH-CONTRACT]].

---

### 2026-09-12 — An access control that blocks *registration* erases its own evidence (DEC-ACCESS-CONTROL-MUST-LEAVE-EVIDENCE)

**Status**
Active

**Why this is durable**
This is a design rule about where an access control may sit, not a fact about the feature that produced
it. It applies to any future gate over abilities, REST routes, menu items or MCP tools.

**Decision**
An access control MUST NOT work by preventing the controlled object from existing. It must let the
object register and then deny access to it, so the object stays listable with its state visible.

Feature 102 removed a gate that failed this test. The Ability Integrations screen's per-category switch
did not hide abilities — it skipped `wp_register_ability()` for them. Consequences, none of them
obvious from the switch:

- The abilities table lists *registered* abilities, so a switched-off category vanished from it
  entirely, with nothing on screen explaining why.
- Searching that table for one of those abilities returned "No abilities found" — indistinguishable
  from the ability not existing.
- REST and the MCP tool catalogue lost them too, because they read the same registry.
- Two independent off-switches existed for the same concern, and the upstream one was invisible to the
  downstream one.

Replaced by the per-ability `site_allowed` override, which registers everything and unregisters blocked
abilities afterwards at `wp_abilities_api_init` P100001. Same fail-closed outcome, one owner, and the
ability stays on screen reading **Force Block**.

**Tradeoffs**
- Gained: a single access model; blocked abilities remain discoverable and editable; the state is
  visible where the operator looks for it.
- Cost: everything registers, so the enforcement layer must be correct on every path — the PATH A/B
  split ([[ARCH-ADV-001]]) becomes load-bearing rather than incidental.
- Cost: migrating away from a registration-blocking gate is irreversible and unattended. Its own
  translation had to reproduce the retired rule exactly, including a `(bool)` coercion that reads worse
  than the strict comparison a fresh implementation would choose.
- Reconsider: only if an object is so expensive to register that registering-then-denying is
  measurably unaffordable. Cheapness of the block is never the justification — visibility is.

**References**:
- `includes/Modules/Library/Devxpert_Ability_Library_Processor.php:63-80` — the loop, and the comment
  recording why there is no gate in it.
- `tests/phpunit/Modules/Library/Test_Library_Processor_No_Gate.php` — mutation-verified guard against a
  gate returning.
- `specs/102-abilities-toolset-tabs/` — spec, plan and the translation.

---

### 2026-09-12 — A toolset claims only the ability prefixes its host actually registers (DEC-TOOLSET-PREFIX-CLAIM-ONLY-WHAT-EXISTS)

**Status**
Active

**Decision**
`Devxpert_Toolset_Integration::ability_prefixes()` exists to adopt abilities registered by the *host*
plugin, which carry none of our metadata. When the host registers none, the integration returns an
empty array — it does not claim its own namespace.

Contact Form 7 is the first case: verified across all 111 PHP files of v6.1.7, it registers no
abilities, so all 25 in the group are ours and already carry `meta.devxpert.tab_group`. Claiming the
`contact-form-7` prefix would file any ability CF7 adds in a future release under our label
automatically, with our description telling a client we provide it, and nobody deciding that.

The declaration still owns the group key, the display name and the MCP description, and still
generates the dispatcher — an empty prefix list costs nothing else.

**Tradeoffs**
- Gained: adopting a host's abilities stays a deliberate act, one release at a time, rather than a
  standing claim on a namespace.
- Made harder: if CF7 does ship abilities later they land in **Other** until someone adds the prefix.
  That is the intended failure — visible and in the catch-all, never silently mislabelled as ours.
- Reconsider: if a host announces an ability namespace it commits to, claiming the prefix up front
  becomes reasonable. Nothing here does.

**Where to look next**
`includes/Abilities/Integrations/Contact_Form_7.php`,
`includes/Abilities/Integrations/Devxpert_Toolset_Integrations.php` (`prefix_map()`, `CATCH_ALL_GROUP`).
