# Feature 106: Connect screen and wizard

**Status**: Built 2026-12-22. Stage 3 of the redesign started in feature 103.

## Requirements

- **FR-001**: Connect asks one question, "How do you want to connect?", with four answers that each say when to use them. Every `?method=`, `?panel=` and `?client=` address still works, and so does a method added by another plugin.
- **FR-002**: The clients of a method are one list beside the instructions. Connections, Approved Users and Settings sit under "Manage" in the same list.
- **FR-003**: The wizard uses the same names, list and styles as Connect. It shows the step number, and moves focus to the step heading.
- **FR-004**: A disabled connector stays in the list (DEC-CONNECTOR-TAB-VISIBILITY).

## Checked

- 9 Connect panels: no text under 4.5:1, no em dash, nothing wider than its container; no sideways scroll at 375 and 1280px.
- Wizard: all four methods, and creating then enabling a server, run in a browser.
- Client link, setup route switch, password creation, and turning a connector on and off were run.

## Not done yet

Clients, Activity, Troubleshoot and Tools content. The final security review is T009. No real Claude or ChatGPT connection was tried.
