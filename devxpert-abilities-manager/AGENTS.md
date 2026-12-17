---
name: "Devxpert Abilities Manager"
description: "Agency standards for professional Devxpert Abilities Manager"
version: "1.0.0"
---

# Agency Standards

## Environment

```yaml
php_min_version: "8.1"
wordpress_min_version: "6.9"
node_version: "18.0"
npm_version: "9.0"
composer_version: "2.0"
```

## Plugin Configuration

```yaml
naming_prefix: "devxpert_"
coding_standard: "wpcs-strict"
multisite_support: false
```

## Security Requirements

```yaml
enforce_nonces: true
enforce_capabilities: true
sanitize_input: true
escape_output: true
sql_prepared_statements: true
file_upload_validation: true
```

## Code Quality

```yaml
phpcs_enabled: true
phpstan_level: 8
eslint_enabled: true
```

## Plugin Boilerplate Reference

All plugin development MUST follow the `wp-plugin-development` skill: `.agents/skills/wp-plugin-development/SKILL.md`

## Package Strategy

```yaml
prefer_wordpress_packages: true
validation_script: "npm run validate-packages"
package_hierarchy:
  tier_1: "@wordpress/* packages (official, always first)"
  tier_2: "npm packages (lodash, date-fns, etc.)"
  tier_3: "external frameworks (avoid duplicating React, Vue, etc.)"
```

## Before Commit Checklist

- [ ] PHPCS pass
- [ ] PHPStan pass
- [ ] All functions prefixed with "devxpert_"
- [ ] Nonces on all forms/AJAX
- [ ] Capabilities checked
- [ ] Input sanitized, output escaped
- [ ] No deprecated functions
- [ ] Package validation pass (npm run validate-packages)
- [ ] Plugin Check pass (WordPress/plugin-check-action)
- [ ] README.txt `== Description ==` under WordPress.org's 2,500-word cap (see Plugin Check & Code Quality Rules)

## Plugin Check & Code Quality Rules

- Plugin Check must scan the production plugin surface, not the full development repository. Exclude hidden files, Spec Kit files, docs, tests, source-only assets, and local tooling from Plugin Check CI via `--exclude-directories` / `--exclude-files` or a production staging directory.
- For dynamic SQL table identifiers, use `$wpdb->prepare()` with `%i`; do not interpolate table names into SQL strings.
- WordPress forbidden-function findings must be fixed by replacement/removal, not suppressed. `eval()`, `extract()`, and shell/process functions are not allowed in production plugin code.
- Plugin Check suppressions must be local and exact, and only for cases with no safe WordPress API replacement. Never use workflow-level ignore codes for one-line production-code findings.
- PHPCS is already configured through Composer (`composer run phpcs`) with WPCS, WordPress-Docs, and PHPCompatibility. Do not make repo-wide PHPCS a required PR gate until the existing baseline is fixed or the PHPCS config is scoped to the production plugin surface.
- **README.txt `== Description ==` has a hard WordPress.org limit of 2,500 words, or the directory truncates it on import** (warning: "The Description section is too long and was truncated"). The count is run by WordPress.org with `str_word_count()` on the *rendered HTML*, not the raw markdown — so every HTML tag name, link `href`, `rel="nofollow ugc"` attribute, and every word of a bare (auto-linked) URL counts, inflating a plain `wc -w` by ~20–30%. Keep bare URLs out of the Description (use `[short anchor](url)` instead of pasting the URL, since an auto-linked URL counts twice), avoid redundant per-item links when one hub link covers them, and keep a buffer below 2,500. A plain `wc -w` of roughly ≤ 1,700 on the Description body is a safe target.

## Ability Library

- Optional `args['sub_group']` on `Ability_Definition` subclasses is **display-only** — it adds a sub-heading inside the Library Specific panel. It MUST NOT change the saved `devxpert_library_config` shape (`{ enabled, mode, sub_keys }`) or the `sub_keys` slug-keyed map. Optional `args['sub_group_label']` overrides the auto-derived label.

---

# AI Engineering Rules

## Core Rules

- Follow WordPress Coding Standards
- Never perform broad refactors
- Never modify unrelated systems
- Execute one task at a time
- Read specs before implementation
- Update reports after implementation
- Update memory when new learnings are discovered
- Always run validation before completion

---

# Workflow

1. Read `.specify/memory/CONSTITUTION.md`
2. Read current feature spec
3. Read related memory
4. Read current task
5. Plan implementation
6. Execute scoped changes only
7. Run PHPCS
8. Run security validation
9. Run unit tests
10. Generate feature report
11. Update memory
12. Mark task complete

---

# WordPress Rules

- Escape output
- Sanitize input
- Use nonce validation
- Use capability checks
- Use wp_remote_get()
- Use wp_remote_post()
- Prefer Action Scheduler
- Avoid direct SQL unless required

---

# Testing Rules

Feature is NOT complete without:
- PHPCS validation
- Security review
- Unit tests

---

# Submodule Rules

Never modify files inside:

`.agents/tools/`

unless explicitly requested.

These repositories are external dependencies and must remain isolated from plugin implementation.

---

# Code Organization & Module Structure

Architecture and module structure are governed by the Constitution.
Read `.specify/memory/CONSTITUTION.md` for the canonical rules. Key rules summarised here:

**Directory layout**: `admin/Partials/` (admin classes), `includes/Utilities/` (shared logic), `includes/Modules/` (feature modules). There is NO `includes/Base/` directory and NO abstract module base class.

**Singleton pattern (plugin-wide convention)**: Every feature class MUST implement:
```php
protected static $_instance = null;
public static function instance(): self {
    if ( null === self::$_instance ) { self::$_instance = new self(); }
    return self::$_instance;
}
private function __construct() { /* dependencies via OtherClass::instance() only */ }
```

**Hook registration**: `includes/Main.php` is the ONLY file that calls `$this->loader->add_action()` / `$this->loader->add_filter()`. All hooks wire directly in `define_admin_hooks()` or `define_public_hooks()`. Singleton instances MUST be resolved to a named variable before being passed to `add_action` — never inline:
```php
// Correct
$rest_controller = MyClass::instance();
$this->loader->add_action( 'rest_api_init', $rest_controller, 'register_routes' );

// Wrong — inline ::instance() call
$this->loader->add_action( 'rest_api_init', MyClass::instance(), 'register_routes' );
```
There is NO `register_hooks( Loader $loader )` delegation pattern and NO module orchestrator class.

**REST controller split pattern**: When a REST controller exceeds ~400 lines or spans more than one user story, it MUST be decomposed into a **thin orchestrator** + per-domain sub-controllers. Sub-controllers live in `includes/Modules/<Feature>/Rest/` and each has exactly one handler group (e.g. read-only, overrides, bulk, MCP). The orchestrator keeps `REST_NAMESPACE`, `register_routes()` (delegates to sub-controllers), and `check_permission()` (shared permission callback). `Main.php` wires only the orchestrator. See `.specify/memory/CONSTITUTION.md` §REST Controller Pattern and `specs/002-rest-controller-modularization/` for the canonical reference implementation.

**Admin Partials Rule**: Classes that call `add_menu_page()`, enqueue assets, or render HTML live in `admin/Partials/`. Asset enqueue (`wp_enqueue_script/style`) MUST be in `Admin\Main::enqueue_scripts()/enqueue_styles()` only — never in Partials page classes or module classes.

**UI Contract**: `@wordpress/dataforms` for all admin forms; `@wordpress/dataviews` for all admin tables/lists.

See `.agents/skills/wp-plugin-development/SKILL.md` and `.agents/skills/wp-plugin-development/references/boot-flow.md` for full examples and anti-patterns.
