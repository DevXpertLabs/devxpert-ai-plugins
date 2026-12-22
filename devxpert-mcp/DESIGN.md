# Devxpert MCP design direction

Reading this as: a WordPress admin tool, for site administrators connecting AI clients, in a plain, WordPress-familiar language with Devxpertlabs ink, violet and amber.

Dial: ENERGY 1 / RHYTHM 1 / MOTION 1

## Palette

Source: the public devxpertlabs.com stylesheet, read 2026-12-21. Values live in `src/scss/_tokens.scss` and nowhere else.

- **Violet `#5E17EB`**: primary buttons, links, the active tab, selection and focus. 7.5:1 on white. The hover shade is darker (`#4A10BF`) rather than the website's lighter `#6D21F0`, because these screens are light and the website is dark.
- **Amber `#FABF28`**: "you are here" in the side menu, and focus there. Nothing else. Never as text on white (1.7:1).
- **Ink `#0B0C0F`**: the side menu. The website's own background colour, and a dark menu is what WordPress users already know.
- **Neutrals**: WordPress admin's own greys.
- **Green, dark amber and red**: status only. Never decoration.

## Decisions and reasons

- **Light page**: forms, tables and long text are read here for minutes at a time.
- **IBM Plex Sans**: the text face of devxpertlabs.com, bundled in the plugin so nothing loads from a font service. The website's Space Grotesk headings are left out on purpose: that face is a common AI default. Two weights, 400 and 600.
- **No cards**: sections are a heading under a rule. A box is only for something that is an object, such as a table or a field.
- **Motif**: the heavy ink rule above a section, and the amber edge on the open menu item.
- **One focal point**: Home shows a status sentence and one next step, not a numbered checklist.
- **No menu icons**: none of the available ones says more than its label.
- **Status is a word**: green or grey text, not a pill.
- **No em dashes in interface text.** Descriptions written for AI clients are not covered.
- **Solid colour, no gradients or glow**: nothing here needs more emphasis than one filled button.
- **Radius 2px and 4px**: controls and panels. Circles only for radio dots, step numbers, switches and status dots.
- **Sentence-case labels**: easier to scan than spaced capitals, and translations keep their own casing.
- **Motion is feedback only**, and is switched off under `prefers-reduced-motion`.
- **One primary button per view**: the filled violet button is the next step. Everything else is outlined or a link.

## Exceptions

- `templates/oauth/*.php` keep their CSS inline. They are standalone pages that load no other asset, so the values are repeated there; change them together with the tokens.
- Connector icons and the plugin logo keep their own colours.

## Choosing one of several

- **Joined rows, not cards**: one outline, a rule between options. The chosen one gets a grey fill plus either a violet radio dot (forms) or a heavy ink edge (links). Used by the Connect methods and the wizard.
- **Many options**: a plain list on the left, the content on the right (`devxpert-picker`). Two columns above the content on a phone.
- **"Recommended"** is a green word next to the name in lists of options.
- `src/scss/_connect.scss` holds these rules for both the Connect screen and the wizard.
- **Results as words**: a check's result is a coloured word in front of its name (Passed, Check this, Failed), never a filled badge or a tinted card.
- **Two-way switches**: joined buttons, the chosen one filled in ink, with `aria-pressed`. Violet stays for the one action per view.
- **One page width**: `.devxpert-app__content` is 1120px for every screen; sections fill it and stop at the same edge. Only paragraphs keep a shorter line length.
- **Tabs line up with the title**: tab links have no side padding; a 24px gap separates them.
- **Loading and saving**: a word ("Loading abilities…", "Saving…") above a thin sliding ink bar, from `src/scss/_loading.scss`. No logo, no pulse; it waits 200ms before showing and stands still for reduced motion.
- **Setup wizard**: a steps list on the left in the menu's ink (done steps show a tick and what you chose, and can be clicked to go back; the current step has an amber ring), the step in one 704px column, and a button bar fixed to the bottom with Back on the left and the main action on the right. Below 783px the list folds into a top bar with the count and a progress line.

