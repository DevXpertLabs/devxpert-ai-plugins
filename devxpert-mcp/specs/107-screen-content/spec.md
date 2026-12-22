# Feature 107: Screen content

**Status**: Built 2026-12-22. Stage 4 of the redesign started in feature 103.

## Requirements

- **FR-001**: Troubleshoot is one ruled list. Each check starts with its result as a coloured word (Passed, Check this, Failed), not a boxed badge on a card.
- **FR-002**: Activity drops its outer card. The figures sit under a heavy rule; Requests or Abilities is a joined two-button switch, with the chosen one in ink and marked `aria-pressed`.
- **FR-003**: Tools, Abilities and Access lose their grey panels; policy and override states are words, not pills.
- **FR-004**: Fleet sections are ruled, not carded. Its two ways of joining are joined rows like Connect, and "Recommended" is a green word.
- **FR-005**: The shared Settings page tabs look like the server sections.
- **FR-006**: An ability description shows at most three lines; the full text is in its tooltip.

## Checked

- Nine screens at 1280 and 375px: no sideways scroll, no page errors.
- No text under 4.5:1 on Activity, Troubleshoot, Tools, Access, Fleet and Settings.
- The Activity switch changes the list and its pressed state.
- PHPUnit suites, PHPStan and ESLint give the same results as before. Stylelint adds no new kinds of error.

## Not done yet

Unused styles are not removed yet (left for T009 with the security review, so they can be checked against every screen at once).
