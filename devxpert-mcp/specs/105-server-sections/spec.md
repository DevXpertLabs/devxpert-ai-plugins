# Feature 105: Server sections and a plainer design

**Status**: Built 2026-12-22. Stage 2 of the redesign started in feature 103.

## Requirements

- **FR-001**: A server's page has six sections: Overview, Connect, Capabilities, Access, Activity, Settings. No tab, address or third-party tab is lost.
- **FR-002**: The server list shows name, description, status, address and three actions. Create asks for a name first and keeps the address fields folded.
- **FR-003**: The app follows the anti-slop guide. Reasons are in `DESIGN.md`.

## Anti-slop check (screens changed here)

- R-02 PASS: no em dash in the interface text of 8 checked screens, except tool descriptions written for AI clients.
- R-03 PASS: no sideways scroll on 19 screens at 375, 782 and 1280px.
- R-06, R-20 PASS: IBM Plex Sans confirmed loaded and used; reason in `DESIGN.md`.
- R-04, R-05, R-09, R-14 PASS on Home, Servers, Create, Overview and server Settings.
- R-25 PASS: no text under 4.5:1 on the 8 checked screens.
- R-32, R-39 PASS: phone menu opens from the keyboard, focus is visible, `header`, `nav` and `main` are present.
- R-35 PASS: toggle, create, bulk, save, password, checks, wizard and log out were run.

## Not done yet

Connect and the wizard, the Activity and Clients screens, and Tools keep their old inner layout. Abilities and Integrations belong to Devxpert Abilities Manager.
