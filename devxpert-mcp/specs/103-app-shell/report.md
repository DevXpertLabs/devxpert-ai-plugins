# Report: app redesign (features 102 to 107)

**Date**: 2026-12-22. Branches `feature/102` to `feature/107`, each on top of the last. Nothing pushed.

## What changed

| Feature | Change |
|---|---|
| 102 | Brand tokens, one stylesheet of colours |
| 103 | App shell: side navigation, Home |
| 104 | Standalone app at `/devxpert-ai/` and the Devxpert AI role |
| 105 | Server list, create form, six sections; IBM Plex Sans; no cards |
| 106 | Connect: one choice of method, then one list of clients; wizard to match |
| 107 | Troubleshoot, Activity, Tools, Access, Fleet, Settings flattened; 29 unused class rules removed |

All `?page=`, `?tab=`, `?method=`, `?client=`, `?panel=` addresses still work.

## Final checks (2026-12-22)

- Every app page at 1280, 782 and 375px as the Devxpert AI user: status 200, one h1, no sideways scroll, no script errors.
- Subscriber sees "This account has no access" (403); administrators keep wp-admin; old wp-admin links land in the app.
- Connect screens (1280, 375) and every wizard path: no errors.
- PHPUnit: all suites pass except `activity-log-db` (1 error, 5 failures, same as on `main`). PHPStan level 8: no errors. ESLint: no errors. `validate-packages`: pass.
- Removed styles: compiled CSS before and after differs only by the 29 classes no plugin file mentions.
- Security review: `docs/security-reviews/2026-12-22-103-app-redesign-branch.md` (risk LOW).

## Not done

- No real Claude or ChatGPT connection (needs a public https site).
- The login-limit check in SEC-002 needs a live site.
- Devxpert Abilities Manager's own screens (Abilities, Integrations) still use their older look.
