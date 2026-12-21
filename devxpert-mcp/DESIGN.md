# Devxpert MCP design direction

Reading this as: a WordPress admin tool, for site administrators connecting AI clients, in the native wp-admin language with Devxpertlabs colour.

Dial: ENERGY 1 / RHYTHM 1 / MOTION 1

## Palette

Source: the public devxpertlabs.com stylesheet, read 2026-12-21. Values live in `src/scss/_tokens.scss` and nowhere else.

- **Violet `#5E17EB`**: primary buttons, links, the active tab, selection and focus. 7.5:1 on white. The hover shade is darker (`#4A10BF`) rather than the website's lighter `#6D21F0`, because these screens are light and the website is dark.
- **Amber `#FABF28`**: the "Recommended" badge only, with ink text (11.7:1). Never as text on white (1.7:1).
- **Neutrals**: WordPress admin's own greys, so panels look like part of wp-admin.
- **Green, dark amber and red**: status only. Never decoration.

## Decisions and reasons

- **Light theme**: these screens sit inside wp-admin, which is light. The website's dark theme would fight the frame around it.
- **System fonts**: match wp-admin and load nothing from a third party.
- **Solid colour, no gradients or glow**: nothing here needs more emphasis than one filled button.
- **Radius 2px and 4px**: controls and panels. Circles only for radio dots, step numbers, switches and status dots.
- **Sentence-case labels**: easier to scan than spaced capitals, and translations keep their own casing.
- **Motion is feedback only**, and is switched off under `prefers-reduced-motion`.
- **One primary button per view**: the filled violet button is the next step. Everything else is outlined or a link.

## Exceptions

- `templates/oauth/*.php` keep their CSS inline. They are standalone pages that load no other asset, so the values are repeated there; change them together with the tokens.
- Connector icons and the plugin logo keep their own colours.
