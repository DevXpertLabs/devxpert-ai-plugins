# Report

Checked 2026-12-21 on a throwaway WordPress 7.2 site with Devxpert Abilities Manager active.

## Automated checks

| Check | Result |
|---|---|
| ESLint, PHPStan level 8, `validate-packages`, build | Pass |
| PHPCS on changed PHP | 1 error and 8 warnings, all present before this feature |
| PHPUnit | Every suite passes except `activity-log-db` (1 error, 5 failures), which fails on the same tests without this feature |
| Stylelint | Fails with about 400 errors, up from 323. Most are the repository's class-naming style, repeated by the new wizard scoping |

## Click-through

Server list enable and disable; create (empty and valid), update and delete; copy URL; technical details; tools add, remove and the reset dialog; abilities search, expose and hide; access rule and permission override; application password; both client setup routes; all four wizard connection methods; wizard server creation; log tabs and details; troubleshoot; settings save; export; consent approve and deny; CLI approve. No JavaScript errors.

21 screens were loaded at 375, 782 and 1280px. None scrolls sideways. The abilities and log tables scroll inside their own box.

Not exercised: a real Claude or ChatGPT connection (needs a public https address), import of a file, the purge dialog, Fleet pairing, screen readers, and any browser other than Chromium.

## anti-slop

| Rules | Result | Note |
|---|---|---|
| R-01, R-04 to R-16, R-19 to R-21, R-29 to R-32, R-34, R-37 | PASS | Brand palette, no gradient or blur, reasons in `DESIGN.md`. Light only, to match wp-admin |
| R-02 em dashes | FAIL (older text) | None in text written here. About 65 older lines still have one; changing them invalidates translations |
| R-03 mobile | PARTIAL | No sideways scroll. Buttons follow wp-admin sizes, some under 44px. The gear icon on Logs is slightly clipped at 375px |
| R-17, R-36, R-38 | PASS | No invented numbers or claims |
| R-25 contrast | PASS | Main brand and status colours computed; see `DESIGN.md` |
| R-26, R-27, R-35, R-39 | PARTIAL | Evidence above, with the gaps listed there |
| R-33 patch scripts | PASS | No script rewrites styles at build or run time |
| R-40 performance | PASS | One small extra stylesheet, only on this plugin's screens |
| R-18, R-22 to R-24, R-28 | N/A | |

## Security review

New output is escaped. `is_branded_screen()` only reads `page` and `tab`, sanitizes them and compares against fixed lists. No nonce, capability, REST or SQL code changed.

## Found, not changed

With plain permalinks the wizard's state request returns 404, because `server_id` is encoded into the route. The code before this feature does the same.
