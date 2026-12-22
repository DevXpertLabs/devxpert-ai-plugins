---
document_type: security-review
review_type: branch
assessment_date: 2026-12-22
codebase_analyzed: devxpert-mcp / main..feature/107-screen-content (features 102 to 107)
total_files_analyzed: 78
total_findings: 3
overall_risk: LOW
critical_count: 0
high_count: 0
medium_count: 0
low_count: 1
informational_count: 2
owasp_categories: [A01, A07]
cwe_ids: [CWE-307, CWE-269]
---

# Security review: app redesign (features 102 to 107)

## Scope

Every PHP file changed between `main` and `feature/107-screen-content` (78 files, tests excluded).
Most of the changes are wording and markup; the new attack surface is `Public\Partials\AppPage`
(a login form and a document that runs admin page callbacks at `/devxpert-ai/`) and `Includes\Utilities\AppRole`.

## Checked and sound

- **Login form**: nonce checked before `wp_signon()`; one message for a wrong name or password; the error is escaped; `nocache_headers()`, `noindex`, frame options and an https redirect when `FORCE_SSL_ADMIN` is on.
- **Per-page permissions**: the app checks `manage_options`, then fires `admin_menu`. `add_submenu_page()` attaches a page callback only when the user has that page's capability, and the app redirects to Home when no callback is attached, so each page's own capability still applies.
- **Redirects**: all use `wp_safe_redirect()` to the app address or `site_url()`; the carried query string goes through `http_build_query()` and `esc_url()`.
- **Output**: new markup uses `esc_html`/`esc_attr`/`esc_url`; inline script values go through `wp_json_encode( ..., JSON_HEX_TAG )`.
- **Sniffs**: WordPress.Security and PreparedSQL sniffs report 14 findings, all on lines already on `main` (each compares with a fixed value or sanitizes later). See SEC-003.

## Findings

### SEC-001: Devxpert AI accounts are full administrators (informational)

- **location**: `includes/Utilities/AppRole.php:ensure()`
- **cwe**: CWE-269: Improper Privilege Management
- **owasp_category**: A01:2025-Broken Access Control

The role copies every administrator capability, as asked. Keeping these users out of wp-admin is an interface
choice: they can still use the REST API, `options.php`, `admin-post.php` and application passwords with full
rights, including creating administrators. Give the role only to people you would make administrators. D67 records this.

### SEC-002: The app login may skip protections tied to wp-login.php (low)

- **location**: `public/Partials/AppPage.php:maybe_log_in()`
- **cwe**: CWE-307: Improper Restriction of Excessive Authentication Attempts
- **owasp_category**: A07:2025-Authentication Failures
- **cvss_score**: 3.7

`wp_signon()` runs the `authenticate` filters and fires `wp_login_failed`, and the form fires `login_form`, so
plugins that work through those hooks (most login limiters, captcha and two-factor plugins) apply. Rules that
match the path `wp-login.php` (host or firewall rate limits, `.htaccess` blocks) or plugins that only act when
`$pagenow` is `wp-login.php` do not cover `/devxpert-ai/`.

**What to do**: on a live site, try five wrong passwords at `/devxpert-ai/` and confirm the site's security
plugin blocks it, and add `/devxpert-ai/` to any host rule written for `wp-login.php`.

### SEC-003: Older unsanitized-input sniff findings (informational)

`admin/Main.php` 263, 347, 365; `admin/Partials/Settings.php` 786, 844; `admin/Partials/ImportExportTab.php`
591, 847, 849; `includes/OAuth/AuthorizationController.php` 693. All predate this work and none reaches output or
SQL unsanitized. Left as they are, so this branch stays a redesign.
