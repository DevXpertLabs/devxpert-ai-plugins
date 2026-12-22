# Feature 102: Devxpertlabs brand and design tokens

**Status**: Implemented 2026-12-21, not released

## Why

Screens carried several blues, greens and purples as literal values in SCSS, PHP and JS. None of them came from Devxpertlabs, and changing one colour meant searching the whole plugin.

## Requirements

- **FR-001**: Every colour comes from `src/scss/_tokens.scss`. The standalone OAuth templates are the one exception (see `DESIGN.md`).
- **FR-002**: Brand styles apply only to this plugin's screens. On the shared Devxpert Settings page they apply only to the MCP and Import / Export tabs.
- **FR-003**: Modals and popovers that render outside the page wrapper are covered too.
- **FR-004**: Body text and controls meet WCAG AA contrast.
- **FR-005**: Keyboard focus is visible, and motion stops under `prefers-reduced-motion`.
- **FR-006**: No screen scrolls sideways at 375, 782 or 1280px.
- **FR-007**: The Overview tab leads with status and the MCP URL. Routing fields sit behind "Technical details".

## Out of scope

Features, REST routes, OAuth behaviour, the database, the logo, the WordPress.org banners, and the sibling Devxpert plugins.
