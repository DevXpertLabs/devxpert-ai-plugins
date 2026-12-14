=== Zoctech Pro ===
Contributors: zoctech
Donate link: https://zoctech.com/
Tags: mcp, ai, abilities, access control, membership
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.11.3
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Membership-aware access control and 276 additional abilities for Zoctech MCP Manager.

== Description ==

The paid companion to [Zoctech MCP Manager](https://zoctech.com/). It adds two things:

**1. Membership-aware access control.** Ten providers let an MCP server be gated by membership or enrolment rather than only by WordPress role: BuddyBoss profile type, MemberPress, LearnDash group, LifterLMS, Paid Memberships Pro, Restrict Content Pro, WooCommerce Memberships, s2Member, WishList Member and Memberium.

**2. 276 additional abilities**, each active only when its host plugin is: **MailerPress** (89, plus 28 for MailerPress Pro), **LearnDash** (74), **BuddyBoss** (60) and **GeoDirectory** (25). These require the free [Zoctech Abilities Manager](https://wordpress.org/plugins/zoctech-abilities-manager/) add-on for the toolset layer they register into.

**One-click AI connectors and the OAuth 2.1 sign-in server are no longer part of this plugin.** They moved to Zoctech MCP Manager, which is free, and are described in its own readme. Connecting Claude, ChatGPT, Gemini, Grok or Cursor needs nothing paid. Existing connections were carried across and keep working.

**n8n.** The n8n integration is **currently unavailable**. The toggle under **Zoctech → Settings → Pro** is still present and still remembers your setting, but switching it on has no effect in this release: the tab does not appear and no tokens can be minted. This is a consequence of the move above and is being worked on separately — see issue #113. Tokens issued by earlier versions are unaffected and expire on their own schedule.

== Requirements ==

* WordPress 6.9 or later
* PHP 8.1 or later
* [Zoctech MCP Manager](https://zoctech.com/) **0.4.8 or later**. This is a soft dependency: the plugin activates without it and stays dormant, showing an install prompt rather than failing. 0.4.8 is the release in which MCP Manager gained the filter that lets this plugin add Fleet to the Zoctech server type’s defaults — on 0.4.7 the Fleet tool installs and works, but pressing “Reset to Type Defaults” drops it and nothing puts it back. (0.4.7 was the earlier floor, the release in which MCP Manager gained the Fleet half that lets a site be managed; 0.4.0 before that, when it took over the OAuth sign-in server this plugin relies on rather than providing.)
* [Zoctech Abilities Manager](https://wordpress.org/plugins/zoctech-abilities-manager/) 0.0.34 or later, but only for the 276 ability suites. Access control does not need it.

== Compatibility with security plugins and page caches ==

Both concerns now belong to Zoctech MCP Manager, which serves the MCP and
OAuth endpoints and raises its own reminder notices for them. In short: if you
enable Wordfence's per-IP rate limiting, or run any full-page cache, exclude
`/wp-json/*` and `/.well-known/*`. MCP Manager's readme carries the full list
of cache plugins and host-level caches this applies to, and the reasoning.

This plugin adds no endpoints of its own, so nothing here needs a cache or
firewall exception for it.

== Installation ==

1. Install and activate Zoctech MCP Manager (0.4.8 or later).
2. Upload this plugin's `.zip` via the WordPress plugins screen (or unpack into `wp-content/plugins/zoctech-pro/`).
3. Activate the plugin and activate your licence. Activation succeeds whether or not MCP Manager is present — if it is missing or too old, the plugin stays dormant and shows a prompt with a one-click install rather than failing.
4. Gate a server by membership on its **Access control** tab, and find the added abilities on its **Abilities** tab. Connecting an assistant is MCP Manager's **How would you like to connect?** tab and needs no licence.

Global options live under **Zoctech → Settings → Pro**: the n8n toggle, and whether to delete all data on uninstall (off by default — uninstalling preserves everything unless you opt in).

== Licensing (Freemius) ==

This is an **entirely premium** standalone plugin (single-build; no separate free tier). Licensing and auto-updates are handled by the Freemius SDK, which is bundled with this plugin via composer (`freemius/wordpress-sdk ^2.0`, installed to `vendor/freemius/wordpress-sdk/`). The plugin does not depend on any other Zoctech plugin providing the SDK. A **30-day trial requires no card**.

On unlicensed installs the plugin loads, but the licensed surfaces stay dark: no access-control provider is added and no ability suite registers. A license is activated from the shared **Zoctech → Pro** row (Freemius's account page at `admin.php?page=zoctech-pro-account`, relabeled). Account and license management is complemented by the self-hosted portal at https://acrossai.co/accounts/ — Downloads, Licenses, Subscriptions, Invoices, Profile, FAQ and Support are surfaced there.

For local development, add these constants to `wp-config.php`:

`define( 'WP_FS__DEV_MODE', true );`
`define( 'WP_FS__SKIP_EMAIL_ACTIVATION', true );`
`define( 'WP_FS__zoctech-pro_SECRET_KEY', 'undefined' );`

== Changelog ==

= 0.11.3 =

* **Fleet's tool now works like every other toolset: discover, info, execute.** In 0.11.2 `toolset/fleet` had its own vocabulary — `sites`, `tools`, `call`, `ask` — which existed nowhere else on the server, so an assistant that had already used `toolset-content` or `toolset-users` had no reason to think Fleet worked the same way. It now takes the same three actions with the same argument names as the rest. **This is a breaking change** if you have scripted the old action names: `sites` becomes `execute` with `fleet/list-sites`, `tools` becomes `fleet/site-tools`, `call` becomes `fleet/call-site` and `ask` becomes `fleet/ask-sites`. There is no alias, deliberately — a second code path for a feature one release old is a thing nobody would ever delete.
* **Seven named abilities instead of four actions, and they are visible.** `fleet/list-sites`, `fleet/site-tools`, `fleet/tool-info`, `fleet/call-site`, `fleet/ask-sites`, `fleet/add-site` and `fleet/remove-site`. `action=discover` lists all seven with what each one does and whether it reads, writes or destroys — so an assistant choosing between them knows before it picks, not after a refusal. It is still **one** tool in your assistant's tool list, because that list is fixed when the assistant connects and cannot be refreshed; seven entries would have been seven slots spent on one feature for ever.
* **New: your assistant can read a managed tool's input schema before calling it.** `fleet/tool-info` returns one tool's full schema from a managed site. Previously the only way to learn a tool's arguments was to call it and read the failure — against someone else's live site, where a malformed first attempt at a destructive tool is not a free question. The order to work in is now sites → tools → tool-info → call (one site) or ask (several).
* **Fixed: a write aimed at one site is now confirmed, as a write aimed at several already was.** The same destructive tool was held for confirmation through `ask` and went straight through on `call` — and `call` is the more obvious one to reach for with a single site in mind, so the unguarded path was the one an ordinary request found. A confirmation protects against the operation, not the headcount: dropping one client's database is not safer for being one client's. Reads are untouched and still go straight through.
* **Fixed: "Reset to Type Defaults" no longer drops the Fleet tool.** The Zoctech server type wrote fourteen tools over your curated list and Fleet was not among them, so every reset silently removed the one tool a managing site exists for and you had to re-tick it by hand. Fifteen now. This is what the new MCP Manager 0.4.8 requirement is for.
* **Fleet's tool is added automatically to servers created before you had it.** If you set up MCP Manager months ago, connected your assistant, and installed this plugin later, your server's tool list was written when the server was made and nothing re-reads it — so Fleet would have been installed, licensed, switched on and still invisible, with the only remedy a Reset button you had no reason to press. On the next admin page load the tool is added to each Zoctech server that lacks it. It runs once ever, so if you remove the tool on purpose it stays removed.
* **Internal: Zoctech MCP Manager must now be 0.4.8 or newer**, up from 0.4.7. 0.4.8 is the release that added the filter this plugin needs to put Fleet in the server type's defaults. On an older copy this plugin's features stay switched off and a notice offers a one-click Update; nothing is deactivated and nothing else stops working.
* **Internal: `ZOCTECH_PRO_VERSION` constant and `Stable tag` bumped to `0.11.3`** matching the plugin header. No database changes: this release adds no tables, alters none and runs no upgrade routine — the three fleet tables stay at schema 1.1.0, 1.0.0 and 1.0.0. `Tested up to`, `Requires at least` and `Requires PHP` are unchanged. The n8n integration remains unavailable, unchanged from 0.10.0.

= 0.11.2 =

* **Fleet's tool is now called `toolset/fleet`, and your assistant can ask a site what it can do.** The tool sat beside `toolset-content` and `toolset-diagnostics` under a different kind of name, so an assistant had no reason to think it worked the same way — it does. More importantly it now has a fourth action, **"tools"**, which asks one of your managed sites for its own tool list. Before this, the tool told your assistant to "ask a site for its own tool list first" and gave it no way to do so: it had to guess a name, and guessing wrong returned a connection error rather than "no such tool". The order to work in is now sites → tools → call (one site) or ask (several).
* **The reply says what each tool does and whether it is safe.** Alongside the name and description, each one carries what the managed site itself says about it — read-only, destructive, idempotent. Where a site publishes nothing for a tool, no flags are shown at all rather than a guess: a missing flag means that site said nothing, and must not be read as "safe".
* **Fleet now has its own tab on Zoctech → Abilities**, so the tool is findable on a screen listing hundreds of them. The tab needs Zoctech Abilities Manager 0.0.45 or newer; on an older copy Fleet works exactly as before, just without the tab.
* **A request across many sites can now be retried safely.** Pass an `idempotency_key` with "ask" and a repeat of the same call carries on the *same* job rather than starting a second one over the same sites. This matters because a call that times out at your assistant's end may well have started: retrying is the right thing to do, and without a key the right thing would have run the change twice.
* **Fixed: a plugin table could be marked up to date without ever being upgraded.** If a site kept its tables but lost its options — a partial restore, or a migration that copies tables and not settings — this plugin's job table was stamped as current while still having the old shape, and every later write failed with nothing explaining why. It now assumes the earliest version and re-runs its upgrades, each of which checks before changing anything. No action is needed on a healthy site.
* **Internal: the fleet job table moves to schema 1.1.0**, adding one column and one index for the idempotency key. It upgrades in place on the next admin page load; no other table is altered and no data is moved. The two other fleet tables are unchanged.
* **Internal: `ZOCTECH_PRO_VERSION` constant and `Stable tag` bumped to `0.11.2`** matching the plugin header. `Tested up to`, `Requires at least` and `Requires PHP` are unchanged, as is the Zoctech MCP Manager requirement of 0.4.7 or newer. The n8n integration remains unavailable, unchanged from 0.10.0.

= 0.11.1 =

* **Security: updates the bundled Freemius SDK from 2.13.4 to 2.13.5, which patches three reported vulnerabilities.** The one that matters most is rated High by Freemius: on a site with a licence activated, an unauthenticated visitor could use a specially crafted URL to plant a persistent admin notice, and malicious JavaScript in it would then run in an administrator's browser when they interacted with it. The other two are rated Low — a logged-in user could read WordPress, PHP and plugin version numbers even without opting in, and a crafted URL could make the pricing page display altered text or links without changing any actual pricing. Freemius reports that none of the three expose passwords, licence keys, payment details or database contents, and none allow SQL injection or server-side code execution. Their advice is to update regardless of your usual release schedule, so this release carries nothing else.
* **Internal: `ZOCTECH_PRO_VERSION` constant and `Stable tag` bumped to `0.11.1`** matching the plugin header. No database changes: this release adds no tables, alters none, and runs no upgrade routine. No plugin code changed — only the bundled dependency.

= 0.11.0 =

* **New: Fleet — manage other WordPress sites from this one.** Connect your assistant to this site once, and it can act on every client site you have paired. Ask "which plugins need updating across all my sites", or "install this on these four", and the answer comes back as one table. Set it up under **Zoctech → Fleet**: this site shows a security ID, the client's site pastes it in, and the pairing is done. Each client site keeps control — they can detach your access themselves at any time, without asking you. Off until you switch it on under **Zoctech → Settings**.
* **Nothing goes through us.** The managing site is your own WordPress install. There is no Zoctech server in the middle and no cloud service holding your clients' credentials — every request goes straight from your site to theirs, signed with a key only your site holds.
* **Anything that changes a site asks first, and names every site it would touch.** A count is the one thing nobody can check: "install on 5 of 10 sites" reads fine whether or not they are the five you meant. So the first answer lists them by name and does nothing until you agree.
* **Work too large for one request now carries on instead of failing.** Updating ten plugins on one site, or writing to thirty sites at once, cannot finish inside the time a single web request is allowed. Rather than timing out and leaving you guessing, Fleet does as much as it can, records exactly which sites are done, and picks up where it left off when asked again. A site that already succeeded is never touched a second time — so carrying on cannot install something twice.
* **If a site's reply never arrives, you are told it is unknown rather than failed.** Found the hard way: ten plugin updates ran past the time limit and were reported as failed, when in fact all ten had been applied. Calling that a failure invites you to try again, and repeating a change that already happened can do real harm. Those sites are now listed separately, with a note to check them rather than retry.
* **Unfinished requests are visible after the fact.** If the conversation ends halfway through a job, **Zoctech → Fleet** shows what it was, how far it got, and which sites failed — so a half-applied change is something you can see rather than something you discover later. You can cancel it there to stop anything further being sent.
* **New: the `[zoctech_mcp_servers]` shortcode and the connection-guide engine now live here.** 0.11.0 moved the embed screens into this plugin but had to leave the engine behind in the free Zoctech MCP Manager, so both plugins carried a copy. The engine is here now. Nothing you configured changes, and the free plugin's copy keeps working while the two are reconciled.
* **Zoctech MCP Manager must now be 0.4.7 or newer.** That is the release in which it gained the half that lets a site *be* managed — without it, Fleet here has nothing to pair with. On an older copy this plugin's features stay switched off and a notice offers a one-click Update; nothing is deactivated and nothing else stops working. MCP Manager updates itself from WordPress.org.
* **New: publish connection guides on your site, so people can connect their own AI client without wp-admin.** Pick a server, choose which connection methods to show, and put them on any page with the new **MCP Connection Guide** block or the `[zoctech_mcp_embed]` shortcode. Useful for membership sites, agencies and teams — someone signs in, opens a page, and sets up their own editor or assistant. Switch it on under **Zoctech → Settings → Pro**, then per server on that server's **Embeds** tab. Both are off until you turn them on, so nothing becomes public by accident. This moved here from the free Zoctech MCP Manager plugin, which no longer provides it; if you had it configured there, your settings carry over untouched.
* **Fixed, and worth reading if you use tags: adding a tag to a contact silently cleared their name.** Updating a MailerPress contact through an AI assistant sent an empty name alongside whatever you actually changed, and MailerPress saved the empty value — so asking an assistant to "tag this person" wiped their first and last name. Confirmed on a real contact. Names are now only ever written when you actually supply one.
* **Fixed: adding or removing tags and lists on a contact did not work at all.** Every attempt failed with a generic error and changed nothing, because the tag and list identifiers were sent in a format MailerPress does not accept. Single and bulk updates both work now.
* **Fixed: campaign lists came back empty.** Asking an assistant to list your campaigns returned nothing at all, on every site, no matter how many campaigns existed.
* **Fixed: the template list quietly stopped at 20.** It reported itself as the complete list while leaving the rest out, so an assistant working from it could not see templates you had.
* **Fixed: retrying failed automation jobs did nothing unless you named one specific job.** Retrying all of them hit an error inside MailerPress itself; they are now retried one at a time so the whole operation works.
* **Fixed: connection guides ignored your access rules.** The check that decides who may see a server's details never ran, so a guide could be shown to someone with no right to that server. It is enforced now. This affected the version of this feature that used to live in MCP Manager.
* **Changed: when a MailerPress action fails, the reason is now written to your site's debug log.** Previously these failures reported a generic message and recorded nothing, which is why several of the problems above went unnoticed for weeks. The message shown to the assistant is unchanged and still carries no internal detail.
* **Internal: this release adds three database tables** — the fleet roster, and two that record the progress of a multi-site job. They are created on upgrade and removed on uninstall only if you have ticked the "delete data" option. No existing table is altered. The roster holds one encrypted key per paired site; add `ZOCTECH_PRO_FLEET_KEY` to `wp-config.php` and the **Zoctech → Fleet** screen will stop warning you and give you the line to paste.
* **Internal: `ZOCTECH_PRO_VERSION` constant and `Stable tag` are `0.11.0`** matching the plugin header. `Tested up to`, `Requires at least` and `Requires PHP` are unchanged. This is the first published 0.11.0: the version was prepared earlier and never released, so everything above ships together in one step up from 0.10.0. The n8n integration remains unavailable, unchanged from 0.10.0.

= 0.10.0 =

* **Connecting an AI assistant is now free, and this plugin no longer carries its own copy of it.** One-click connectors for Claude, ChatGPT, Gemini, Grok and Cursor, along with the whole OAuth sign-in server behind them, moved to the free Zoctech MCP Manager plugin. Both plugins had been shipping the same code for several releases, with this one's copy switched off — except it was not fully off, and that is what this release fixes. On a site running both, some warnings appeared twice, the Quick Connect wizard could list every assistant twice, and Site Health ran the same timezone check twice. None of it broke anything, and none of it was visible from either plugin on its own. Around 15,400 lines of duplicated code are gone. **Nothing you can do changes, no connection needs re-making, and no setting moved.**
* **Zoctech MCP Manager must now be 0.4.0 or newer.** That is the release where it took over the sign-in server this plugin now relies on. On an older copy, this plugin's features stay switched off and a notice offers a one-click Update — nothing is deactivated and nothing else stops working. Most sites will already be past this; MCP Manager updates itself from WordPress.org.
* **The n8n integration is unavailable in this release.** Its toggle under **Zoctech → Settings → Pro** is still there and still remembers your setting, but switching it on currently does nothing: the n8n tab does not appear and no new tokens can be generated. This is a known consequence of the move above rather than a removal — the feature and its settings are intact and the work to switch it back on is tracked separately. Bearer tokens generated by earlier versions are untouched; they keep working until they expire, up to 90 days. If you depend on n8n today, hold off on this update.
* **Nothing was deleted from your database.** The four tables this plugin created for sign-in data are left exactly as they are, because they are the fallback if the move to MCP Manager ever needs undoing. They are no longer read or written. A later release will clear them up once that fallback is no longer needed; uninstalling with "Delete all data" switched on still removes them.
* **Unchanged:** the 276 abilities for MailerPress, LearnDash, BuddyBoss and GeoDirectory, and all ten membership-aware access control providers. Those are what the licence is for and none of them were touched.

= 0.9.16 =

* **New: a heads-up in Firefox, where tracking protection can block an assistant from connecting.** Firefox's Enhanced Tracking Protection can stop the connection part-way through — the connector is added, sign-in opens, and then nothing completes, with no error shown anywhere to explain it. Opening the AI Connectors screen in Firefox now shows a note explaining this and how to get past it: click the shield icon to the left of the address bar and switch Enhanced Tracking Protection off for this site, then connect again. The setting is remembered per site, affects nothing else you browse, and can be switched back on once the connection is working. The note appears only in Firefox — nobody using Chrome, Safari or Edge will see it — and it can be dismissed.
* **Fixed: on some sites, sign-in credentials were dead the instant they were issued.** If another plugin on your site changes the site's timezone in a way it is not supposed to — LearnDash does this, and so do some custom plugins — every sign-in code and access token this plugin stored was written with the wrong time on it, off by your timezone's distance from UTC. In India that is five and a half hours, which meant a sign-in code that is supposed to last ten minutes was recorded as having expired five hours *before* it was created. The AI assistant then got "invalid grant" the moment it tried to complete sign-in, and no connector could be connected at all. Times are now recorded in UTC no matter what any other plugin has done to the site's clock. Nothing about how you connect changes, and no setting is involved.
* **The same fault was silently doing the opposite in the Americas.** West of UTC the error runs the other way and *extends* access instead of ending it — tokens stayed usable for hours past the point they should have stopped working, with nothing to show anything was wrong. That is fixed by the same change. Tokens already stored on an affected site are left alone: they expire on their own, and the plugin removes them once they do. If you want to be certain nothing over-lived its expiry, revoke the connections on the AI Connectors tab and reconnect.
* **New: Site Health now tells you when another plugin has changed the site's timezone.** Under Tools → Site Health, a check reports whether PHP's timezone is still the UTC that WordPress sets at startup. This plugin no longer depends on it, but other plugins on your site may — this is how you find out, and how you identify which plugin is responsible.
* **ChatGPT can now be given credentials, like every other assistant.** The ChatGPT tab was the only one with no **Generate credentials** button — it said manual credentials were impossible and offered nothing but the server address. That was a misreading of how ChatGPT works. ChatGPT picks its sign-in return address based on the site it is connecting to: a site it cannot verify the identity of gets a one-off address invented per connection, which nothing can register in advance; a site it *can* verify gets a fixed one. This plugin has always been in the second group — it publishes the identity proof ChatGPT looks for and includes it in every sign-in response — so the fixed address applies and credentials work. The tab now offers **Generate credentials** and the steps to use them. Nothing about the existing route changes: leaving ChatGPT's OAuth fields blank still lets it register itself, and that is still the simpler path.
* **The ChatGPT instructions had gone out of date with ChatGPT.** They walked you to "Settings → Connectors → Add custom connector", a dialog OpenAI retired when Connectors became Plugins in mid-2026 — the how-to panel further down the same tab already described the current screens. The steps shown alongside generated credentials now match it, say plainly that the credentials are optional, and end with what to do if ChatGPT rejects the return address: clear the two fields and let it register itself, which also tells you another plugin is likely answering this site's sign-in address (see 0.9.12).

= 0.9.15 =

* **Every MailerPress ability now says whether it reads, changes or destroys.** All 117 MailerPress and MailerPress Pro abilities were silent on this - an AI client asks three questions before running anything (is it safe to try, safe to retry, safe to run without asking) and got no answer to any of them. A missing answer is not read as "unknown"; it is read as "not destructive", which is the wrong way round to be wrong. `List Campaigns` described itself as "Read-only" in its own text while telling a caller nothing. Each ability now states all three, judged from what it actually does rather than from its name - the HTTP method it sends to MailerPress, or its direct database calls.
* **Fixed: counts came back as text.** `List Campaigns` returned `"count": "0"` - the digit zero as a string rather than a number, so a caller comparing it numerically could get the wrong answer. MailerPress returns that field as text from one of its queries and this plugin passed the payload straight through. Counts, page numbers, and per-campaign figures like opens and clicks are now returned as numbers wherever they arrive as whole-number text. Identifiers are deliberately left alone: MailerPress uses both plain numbers and long reference codes for those, and forcing one type would break the other.

= 0.9.14 =

* **New — BuddyBoss Platform support: 60 abilities.** An AI assistant can now work with a BuddyBoss community the way an administrator would — members and profiles, social groups and their membership, activity feeds, forum discussions, private messages, photos and documents, notifications, connections and invitations, plus reports on how the community is doing. Everything runs through BuddyBoss's own permission checks rather than around them, so a site that has tightened its rules keeps them. Anything that destroys data asks you to confirm a detail it looks up itself first — a group's exact name and member count, the number of comments a post would take with it — so a request aimed at the wrong record is refused rather than carried out.
* **BuddyBoss answers questions the way an administrator asked them, not the way a public page would.** Several of BuddyBoss's own defaults are written for rendering a directory and quietly mislead when an administrator asks the same question. Asking who is in a group hid its organizers and anyone banned — on a five-person group that returned one person. Asking for a member's connections returned the requests they had not answered yet, rather than the people they are actually connected to. Listing forums left out every sub-forum. Listing notifications showed only unread ones. Reading messages or notifications without naming a member returned *your own*. Searching activity hid spam — from the one tool meant to find it. Each of those now answers the question that was asked, and every list says which scope it used, so an empty result can be told apart from an empty community.
* **New — LearnDash support: 74 abilities.** Courses and the lessons, topics and quizzes they are built from; enrolment and progress; groups and group leaders; reporting; and the Achievements, Certificate Builder, Notifications, WooCommerce Integration, Integrity and Elementor add-ons, each appearing only when that add-on is installed.
* **Fix — disabling a connector now actually disables it, and says so.** Turning off a connector such as Grok or Cursor hid nothing and stopped nothing: the tab still appeared with no indication it was off, and — more seriously — a disabled connector could still issue credentials, because the check that was meant to prevent it was only consulted in one place. Disabled connectors now show a clear warning on their tab and are refused wherever credentials are issued.
* **Fix — the abilities this plugin adds were visible but unreachable by any AI assistant.** MailerPress, MailerPress Pro and GeoDirectory abilities registered correctly and appeared in the Custom Abilities table, but none was reachable through an MCP client, because each group needs a declared toolset behind it and this plugin declared none. Nothing reported the gap: no error, no warning, and every test passed. Each integration now declares its own toolset and gets its own MCP tool and tab, appearing only when the matching plugin is active.
* **The toolsets are named properly.** Left to derive names from internal keys, the tabs would have read "Mailerpress", "Mailerpress Pro" and "Geodirectory". Each now states its own name and carries a description written for an assistant choosing between tools — what the group contains, which operations send real email or delete records permanently, and which sub-groups exist to narrow a search.
* **Internal — toolset declarations are registered through the abilities manager's public `zoctech_toolset_integrations` filter**, so this plugin owns its own integrations and the manager needs no knowledge of MailerPress, GeoDirectory, LearnDash or BuddyBoss. The `composer run test:toolsets` suite fails if any future integration creates an ability group without declaring a toolset for it, and if the filter is ever left unattached.
* **Minimum versions for the companion plugins have moved.** Zoctech MCP Manager must now be **0.3.4 or newer**, and Zoctech Abilities Manager **0.0.34 or newer** — the first floor that has ever been set for Abilities Manager. Every ability suite is built on a base class that plugin provides, so an older copy leaves the abilities registered against something that has since changed. If either is out of date after upgrading, that plugin's features stay switched off and an admin notice offers an Update link; nothing is deactivated and nothing else stops working.
* **Internal: `ZOCTECH_PRO_VERSION` constant and `Stable tag` bumped to `0.9.14`** matching the plugin header. `Tested up to: 7.1`, `Requires at least: 6.9` and `Requires PHP: 8.1` are unchanged from 0.9.13. No database changes: this release adds no tables, alters none, and runs no upgrade routine.

= 0.9.13 =

* **Fix — this plugin was answering other plugins' OAuth discovery requests (regression in 0.9.12).** 0.9.12 added a second discovery address so that each of your MCP servers could be described individually. One half of that change was too broad: any request to `/.well-known/oauth-authorization-server/` followed by *anything* was answered with this site's own sign-in details, whatever had actually been asked for. On a site where another plugin runs its own MCP server — Bit CRM, for example — that meant we could answer on its behalf and hand an AI assistant the wrong sign-in addresses. Which plugin won depended on the order WordPress happened to have cached its URL rules in, so it came and went unpredictably. That address is no longer claimed. It never applied to this plugin in the first place: the form only exists for sites whose sign-in service lives under a sub-path, and ours never does. Nothing about per-server discovery changes — the address AI assistants actually use is untouched, and the multi-server fix from 0.9.12 is unaffected.
* **New — Grok Business and Enterprise accounts can now be connected.** Grok has two places to add a connector, and they behave differently. On an individual `grok.com` account, Grok registers itself and you leave the OAuth fields blank. On the Business / Enterprise admin surface at `console.x.ai`, that self-registration does not happen and the form demands OAuth credentials — which this plugin previously refused to issue for Grok, leaving those accounts with no way to connect at all. The Grok tab now offers **Generate credentials**, and the instructions list every value the form asks for, including the Authorization Endpoint, Token Endpoint, Scopes and Token Auth Method. Those endpoint addresses were missing before, so even an operator who obtained credentials elsewhere could not complete the form.
* **Fix — the Grok instructions no longer contradict themselves.** The "leave the Advanced OAuth fields empty" step now says plainly that it applies to `grok.com` only, and the Team / Enterprise steps say that surface needs the generated credentials. Following the old wording on `console.x.ai` could not succeed.
* **Fix — generated OAuth credentials now appear directly under the Generate button.** They were being rendered at the bottom of the connector card, below the whole "How to connect" section — so after clicking Generate you had to scroll past a page of setup steps to find the client secret, which is only ever shown once. Affects every connector tab, not just Grok.
* **Internal: `ZOCTECH_PRO_VERSION` constant + `Stable tag` bumped to `0.9.13` matching the plugin header.** `Tested up to: 7.1` and `Requires at least: 6.9` unchanged from 0.9.12. The bump is required rather than routine: removing a URL rule only takes effect once WordPress rebuilds its cached rules, which happens on a version change. Without it an upgraded site would keep claiming the address described above.

= 0.9.12 =

* **New — GeoDirectory ability suite: 25 abilities, including page building (#90).** AI assistants can now read your directory, create and edit listings, and — the part that motivated the work — build the pages around them: assign directory pages, add and reorder listing tabs, manage custom fields, and manage sort options. Location Manager and Pricing Manager abilities appear only when those add-ons are active. A note on how this differs from the MailerPress suite: GeoDirectory's most useful operations have no REST endpoint at all, so each ability uses whichever mechanism its own operation actually supports rather than one mechanism for the whole integration.
* **New — 5 further MailerPress abilities closing the remaining field-report gaps (#93).** `update-workflow-step` edits one node of an automation without touching the rest; the existing whole-workflow update is not a partial update at all — it deletes and re-creates every node, and destroys the campaigns belonging to any step left out of the request. Also added: read a campaign's compiled send HTML, check whether a campaign is actually ready to send, bulk-prune email logs, and find which automations use a given tag or list. One requested item was not built: a server-side recompile of campaign content is not possible, because compilation happens only in the browser editor. `check-campaign-send-readiness` reports that condition before a send instead of failing during one.
* **Fix — a second MCP server can now be connected from an AI assistant's connector screen (#96).** On a site with more than one enabled MCP server, only the first could be connected; the second stalled at sign-in indefinitely, with nothing written to the log. A hand-written `mcp.json` entry worked for every server, which is what made this look like a problem on the assistant's side. Four things were wrong, each enough on its own. Discovery was reachable at only one address, so an assistant asking about a specific server got a 404 and fell back to a document that always described the *first* server. Client registration then treated every assistant's registration as interchangeable — and every assistant registers identical details — so the second connector silently reused the first one's registration, permanently attached to the first server. Finally, sign-in trusted that attachment rather than the server actually being requested, so the permission checks that ran belonged to the wrong server and the issued credential was scoped to the wrong address. That last one is why this is more than a connection bug: **a restriction placed on one server could be applied in place of another's.** Discovery is now per-server and follows the specification AI assistants implement, registrations are kept separate per server, and the server named in the request decides both which permissions apply and what the credential is scoped to.
* **Fix — another plugin could silently take over this site's OAuth sign-in setup, breaking every connector (#96).** The `wp-media/mcp-oauth` library is bundled inside several unrelated plugins — Rank Math SEO and Enable Abilities for MCP among them — and starts itself with no setting to turn it on. It claims the same two addresses this plugin serves, and whichever copy loads first wins for the whole site. Its version describes a single fixed server and omits the registration address entirely, so AI assistants had nothing to register against and no connector could complete sign-in. Zoctech Pro now takes those addresses back and tells you it has. To keep the other implementation instead: `add_filter( 'zoctech_pro_take_over_oauth_discovery', '__return_false' );` — note that doing so re-breaks connector sign-in for this plugin.
* **Fix — MCP servers using a custom route namespace now tell callers where to sign in (#96).** The authentication challenge was only sent for routes beginning with `/mcp`, so a server created with any other namespace returned a bare refusal with no indication of where to authenticate. It was also being sent for unrelated site addresses that merely began with the same letters. Both are now resolved against your actual server list.
* **Fix — Site Health no longer reports OAuth discovery as healthy when another plugin is answering (#96).** The check only looked for a valid response, which a competing implementation also returns. It now verifies the response is the one this plugin serves. A green result during an outage was the most misleading signal in diagnosing the above.
* **Fix — 5 MailerPress ability defects reported from production use (#91).** All five shared one shape: the ability returned a plausible success while doing nothing, or the wrong thing. `create-template` saved a 0-byte template while returning a template ID; `delete-campaign` deleted nothing, because that address only accepts reads and updates. Verified against MailerPress 2.0.7.
* **Internal: corrected the MCP exposure rule in the bundled ability-authoring reference (#95).** As of mcp-adapter 0.6.0 an ability with `meta.public => true` and no `meta.mcp` block *is* exposed to MCP; the reference still described the 0.5.x rule, which misled in both directions. Documentation only — this plugin has no adapter coupling, and the adapter's hook surface is unchanged between 0.5.0 and 0.6.1.
* **Internal: OAuth discovery regression suite (#96).** 63 tests covering the four defects above, running in CI on every pull request without needing a live site. They replace a set of assertions that could not have caught any of them.
* **Internal: `ZOCTECH_PRO_VERSION` constant + `Stable tag` bumped to `0.9.12` matching the plugin header.** `Tested up to: 7.1` and `Requires at least: 6.9` unchanged from 0.9.11. **This bump is required, not routine:** the discovery addresses added in #96 are served through URL routing rules, and those are only refreshed when the version changes. Shipping #96 without it would leave upgraded sites running the new code against stale rules, with the new addresses returning 404 until an operator re-saves permalinks.

= 0.9.11 =

* **Fix — the Connectors panel is no longer unstyled when you land on it without picking a method (#88).** Opening the **How would you like to connect?** tab goes straight to the Connectors panel, but the panel's stylesheet only loaded when the address named a connection method explicitly. The result was a broken-looking screen: no card around the panel, an oversized icon, and half-width fields — while the "How to connect" instructions, whose styles are printed separately, still looked correct. The panel now loads its styles on that address too. Only affected live sites: on local installs the tab defaults to a different method, which is why it never surfaced in testing.
* **Internal: release-plumbing fix — the deploy pipeline builds again (#87).** The Freemius deploy stopped working entirely on 2026-09-07 for reasons unrelated to this plugin: it relied on a third-party action whose container is built on Debian 11, whose package metadata expired, and which has had no release since 2024. Because that container is built before any step runs, the whole deploy was skipped. The three Freemius API calls it performed now run directly on the PHP the workflow already installs, so there is no container to build and nothing left to expire. Failed uploads now fail the build — the previous path reported success even when Freemius rejected the upload, which is how a broken deploy went unnoticed in 0.5.0.
* **Internal: `ZOCTECH_PRO_VERSION` constant + `Stable tag` bumped to `0.9.11` matching the plugin header.** `Tested up to: 7.1` and `Requires at least: 6.9` unchanged from 0.9.10.

= 0.9.10 =

* **New — Zoctech MCP Manager 0.3.3 is now enforced as a minimum, not merely assumed (#84).** Sibling plugins stay optional: this plugin activates cleanly and keeps working when MCP Manager (or Abilities Manager) is absent. What is new is the other half of that contract — when a sibling IS installed but is older than the version this release integrates against, the features that target it stay dormant and an admin notice offers a one-click Update instead of letting the integration break silently. Nothing is ever deactivated and the site never fatals; the Settings tab stays reachable throughout so "Delete all data on uninstall" is never stranded. Abilities Manager is wired into the same mechanism with no floor set yet, so one can be introduced later without touching any call site. This is distinct from the Connect-tab detection described below, which remains a capability probe — the two answer different questions: *can the host do X?* versus *is the host new enough to integrate with at all?*
* **UI — connectors now follow a curated order and the tab opens on Claude (#85).** The AI Connectors tab listed connectors alphabetically (ChatGPT, Claude, Cursor, Gemini, Grok), which was an accident of spelling rather than a decision. The order is now **Claude, ChatGPT, Gemini, Grok, Cursor**, followed by Connections, Approved Users and Settings. Opening the tab without a specific panel now lands on the first connector rather than the server-wide Connections panel — setting a connector up is what the tab is for. Order is expressed as a per-connector priority following the host's own convention for clients, tabs and connect methods, so third-party connectors get a predictable position and can claim any slot by declaring one. The same order now also drives the Settings panel's checkboxes and the connector list in MCP Manager's Quick Connect wizard; MCP Manager's promo tab was aligned to match in zoctech-mcp-manager#115.
* **New — Connectors and n8n now live inside the host's Connect tab (Feature 020, #78).** Zoctech MCP Manager 0.3.3 merged its five per-server connection tabs into a single **How would you like to connect?** tab with a second-level row. This release registers **Connectors/Integrations/Plugins** and **n8n** as choices inside that row rather than as separate top-level tabs. **Requires Zoctech MCP Manager 0.3.3+** to take effect; against an older host this plugin detects the difference and registers its tabs exactly as before, so nothing breaks either way — the detection is a capability probe, never a version comparison. Both panels keep their own third-level navigation and every existing bookmark keeps working.
* **Security — the two admin asset gates now require `manage_options` (Feature 020).** The AI Connectors and n8n admin bundles were enqueued on the server-edit screen without checking the visitor's capability. They now require the same capability the screen itself demands. No known exploit — the screen was already capability-gated — but the bundles should never have been loading without it.
* **UI — the Connectors tab is now labelled "Connectors/Integrations/Plugins" (#79, #80).** Matches the host's label exactly; the two must stay identical or the tab appears to rename itself when this plugin activates.
* **UI — every browser-facing OAuth error page is now styled (Feature 019, #77).** Previously some error paths rendered unstyled browser default text.
* **New — per-grant Connections panel (Feature 018, #76).** One row per authorization grant rather than per user/connector pair, so a user who authorized twice from two accounts shows two independently revocable rows.
* **Internal: `ZOCTECH_PRO_VERSION` constant + `Stable tag` bumped to `0.9.10` matching the plugin header.** `Tested up to: 7.1` and `Requires at least: 6.9` unchanged from 0.9.9.

= 0.9.9 =

**Hotfix: release zips shipped a polluted Jetpack autoloader classmap that fataled MemberPress + BuddyBoss sites.**

The 0.9.8 release zip (and earlier) contained 37 entries in `vendor/composer/jetpack_autoload_classmap.php` pointing into the `tests/` directory — a directory the release build correctly excludes. Three of those entries were global-namespace unit-test stub classes (`MeprUser`, `RcpTestCustomer`, `RcpTestMembership`) declared in `tests/Unit/AccessControl/bootstrap.php`. On any site running the real MemberPress alongside BuddyBoss/BuddyPress, autoloading `MeprUser` (triggered by `MeprUtils::get_currentuserinfo()` during `bp_setup_nav`) resolved through the shared Jetpack autoloader to the nonexistent bootstrap file and fataled the entire site: `Fatal error: Failed opening required '.../zoctech-pro/tests/Unit/AccessControl/bootstrap.php'`. Sites without MemberPress never touched the entry, so the failure looked environment-specific when it was present in every shipped zip.

**Root cause.** Jetpack Autoloader v5 merges the root package's `autoload-dev` into its generated classmap even under `composer install --no-dev` (`AutoloadGenerator::parseAutoloadsType()` merges `getDevAutoload()` unconditionally for the main package). Composer's own `autoload_classmap.php` respected `--no-dev` and stayed clean — only the Jetpack manifest leaked, and the Jetpack manifest is the one consulted at runtime by every plugin sharing the autoloader. The stubs' `class_exists()` runtime guards were irrelevant: Composer's classmap scanner is a tokenizer and records top-level `class` declarations regardless of surrounding conditionals.

**Fix ([PR #74](https://github.com/zoctechco/zoctech-pro/pull/74)).** Three parts: (1) `composer.json` drops `autoload-dev` entirely — the test suites run via explicit `phpunit --bootstrap ... --no-configuration <dir>` invocations and never needed PSR-4 resolution for test classes; (2) the three stub classes are now declared via `eval()` (invisible to the tokenizer scan), matching the pattern already used for the `AbstractProvider` stub — which was, tellingly, the only stub absent from the shipped classmap; (3) the Freemius deploy workflow gains a guard step that fails the build if any generated `vendor/composer/*.php` file references a `tests/` path, converting any future regression of this class into a red deploy instead of a customer-site fatal.

**Verification.** Regenerated autoloader with full dev dependencies installed (a stricter case than the CI `--no-dev` build) contains zero `tests/` references and no `MeprUser` entry. All four unit suites pass: AccessControl 113, QuickSetup 42, MailerPress 457, MailerPress Pro 185. Durable memory captured as BUG-JETPACK-AUTOLOAD-DEV-LEAK (B16).

**Operator note.** If your site fataled with `Failed opening required '.../zoctech-pro/tests/Unit/AccessControl/bootstrap.php'`, updating to 0.9.9 is the complete fix — the stale classmap is replaced by the update. The interim workaround (deactivating `memberpress-buddypress` or zoctech-pro itself) is no longer needed after updating.

= 0.9.8 =

**Hotfix: activation-time fatal when `zoctech-abilities-manager` sibling plugin is inactive.**

Any site that had zoctech-pro 0.9.5+ active WITHOUT the sibling `zoctech-abilities-manager` also active would fatal on `plugins_loaded @ 20` with `Fatal error: Uncaught Error: Class "Zoctech_Abilities_Manager\Includes\Modules\Library\Ability_Definition" not found` — thrown from any ability file (Contacts/List_Contacts.php was the first to load). The fatal was caused by `Zoctech_Pro_Abilities_Bootstrap::register_abilities()` iterating its Integration_Bootstrap registry and instantiating ability classes via `new SomeAbility()`, which triggered the Jetpack autoloader, which loaded the ability file, which fatal-errored on its `extends Ability_Definition` clause because the base class lives in the (inactive) sibling plugin.

**Fix.** Added a static `has_abilities_manager()` probe on `Zoctech_Pro_Abilities_Bootstrap` that checks `class_exists('\Zoctech_Abilities_Manager\Includes\Modules\Library\Ability_Definition')`. Both `register_abilities()` and `register_category_callbacks()` early-return on its negation — the plugin now activates cleanly and no-ops its ability suite entirely when the sibling is absent, matching DEC-DEPENDENCY-NOTICE-NOT-DIE (established 0.9.3 for the same-shape missing-mcp-manager scenario). Reference implementation: `includes/Abilities/Zoctech_Pro_Abilities_Bootstrap.php`.

**Test coverage.** Added `test_bootstrap_guards_register_abilities_on_abilities_manager_presence` in `tests/Unit/MailerPress/AbilityShapeTest.php` — four source-content assertions locking in (a) the `has_abilities_manager()` probe method signature, (b) the LEADING-BACKSLASH invariant on the probe FQN (without it, `class_exists` resolves namespace-relative and always returns false, silently no-op'ing every ability suite even when the sibling IS active), (c) the guard as the FIRST statement of `register_abilities()`, (d) symmetric guard on `register_category_callbacks()`. Suite: 454 → 455 tests, 1657 → 1663 assertions.

**Zero effect on happy-path installs.** Sites that already have both plugins active see no behavioural change — `has_abilities_manager()` returns true, both bootstrap methods proceed exactly as before. The guard is a pure early-return; no runtime overhead beyond one `class_exists` call per method (memoized by PHP's internal class table).

**Operator note.** If you saw this fatal, the workaround was "activate zoctech-abilities-manager" — same as the fix, but now automatic. Once you update to 0.9.8 you can safely deactivate the sibling plugin without taking the site down; the ability suite silently no-ops and reactivating the sibling brings it back with no data loss.

= 0.9.7 =

**Feature 017: MailerPress workflow (automation) abilities — 15 new agent-facing abilities across READ + WRITE surfaces + 3 durable memory captures + 7 lifecycle workflow blueprints. MailerPress goes from 69 → 84 abilities; combined free+Pro from 97 → 112.**

Feature 017 closes the workflow coverage gap left by Features 014/016. MailerPress workflows (their term for email automations) power sequence-based sends triggered by contact events — trial started, license purchased, license activated, tag added, custom hook fired, etc. Prior to F017 agents could create + edit campaigns and contacts but couldn't compose or deploy the automations that wire them together into lifecycle sequences. F017 ships both the READ surface (discover triggers/actions/conditions + inspect existing workflows) and the WRITE surface (create/update/delete/enable/retry) as separate PRs so the read side landed first and could be validated in isolation.

**READ abilities (9 new — [PR #67](https://github.com/zoctechco/zoctech-pro/pull/67)).** Composition metadata for agents authoring workflows: `list-workflow-triggers` (every registered trigger key + settings_schema + output_fields), `list-workflow-actions` (every action handler + settings), `list-workflow-conditions` (operators + condition-builder fields). Workflow CRUD reads: `list-workflows` (paginated, filterable by status/trigger_type/search, sortable), `get-workflow` (full node graph). Per-workflow analytics: `get-workflow-stats` (throughput + failed/completed job counts), `get-workflow-logs` (per-job execution log, status enum FAILED/COMPLETED), `get-workflow-ab-test-results` (A/B test metrics per version, winner declared, winning_criteria — bare-array response wrapped as `{ab_tests: [...]}`). Cross-workflow operational: `list-failed-workflow-jobs` (global failed-job list capped at 500 rows by MailerPress, filterable by `interval` days).

**WRITE abilities (6 new — [PR #70](https://github.com/zoctechco/zoctech-pro/pull/70) supersedes closed #68).** Single-entity writes: `create-workflow` + `update-workflow` (atomic `{automation, nodes[]}` payload — see A12 for the shape), `update-workflow-status` (bulk activate/deactivate/draft via ids array or literal `"all"`). Operational side-effect: `retry-failed-workflow-jobs` (one job via `job_id` or all failed jobs for the workflow). Destructive-tier: `delete-workflow` (single-entity `confirm_name` guardrail — server-side fetch → strict name match → dispatch), `delete-all-workflows` (**double** guardrail — `confirm_count` matched against live workflow count fetched inside `execute()` PLUS `confirm_phrase` matched against the literal string `DELETE ALL WORKFLOWS`, case-sensitive, enforced at both JSON-schema and runtime layers per new DEC-DESTRUCTIVE-DOUBLE-GUARDRAIL).

**3 durable memory captures established.** ARC-MAILERPRESS-WORKFLOW-NODE-GRAPH documents the create/update payload shape, node wiring semantics (`step_id` string handles + `next_step_id`/`alternative_step_id` pointers), CONDITION rule shape (`{combinator, rules:[{field, operator, value}]}`), DELAY/SEND_EMAIL/`custom_trigger` settings shapes, and the Pro-gate on non-template workflows. DEC-DESTRUCTIVE-DOUBLE-GUARDRAIL formalizes the three-tier guardrail model surfaced across F014–F017 (single-entity → bulk → wipe-everything, with escalating confirmation friction). WORKLOG W13 records the milestone including the first live end-to-end 16-node workflow deployed atomically via one `create-workflow` MCP call.

**7 lifecycle workflow blueprints under `docs/examples/lifecycle-workflows/`.** Full-fidelity `{automation, nodes[]}` JSON payloads for the complete SaaS lifecycle map: purchase→activation (16 nodes), activated→first-connection (14 nodes), 30-day trial (32 nodes, 3 phases, dual-exit design), free→paid (14 nodes), renewal reminders (6 nodes), failed-payment dunning (6 nodes), win-back (10 nodes). 98 nodes total, deployed atomically as an integration test via 7 parallel `create-workflow` MCP calls with zero failures. Any operator can `json.load()` a file and pass it to `mailerpress/create-workflow` to redeploy the same map.

**Endpoint-drift bug caught during code review.** `list-failed-workflow-jobs` initially advertised an `automation_id` filter param, but source-trace of MailerPress `Workflows::getFailedJobs` at line 4004 revealed the endpoint reads only `interval` — the request param was silently ignored. Fifth instance of BUG-ENDPOINT-DRIFT-PATTERNS. Removed from schema before merge; description now guides callers to client-side post-filter the returned `failed_jobs[]` array.

**Test coverage delta.** Started F017 at 377 MailerPress unit tests / 1376 assertions (post-0.9.6). Ended at **454 tests / 1657 assertions** — a +77 test / +281 assertion expansion covering every new ability's shape invariants plus two new destructive-tier regression tests (`test_delete_workflow_requires_confirm_name_matching_id`, `test_delete_all_workflows_requires_double_guardrail`). Full suite runs in ~150 ms via `composer test:mailerpress`.

**Operator note.** Both MailerPress + MailerPress Pro suites now register a combined 112 abilities (84 free + 28 Pro) — up from 97 at 0.9.6. All 15 new abilities appear automatically on the abilities-manager Integrations page's MailerPress tab under a new `workflows` sub-group. No database schema changes; no runtime migration. Companion `zoctech-mcp-manager` version parity unchanged.

= 0.9.6 =

**Feature 016: comprehensive MailerPress coverage — 54 new agent-facing abilities across 4 domains (Campaigns, Contacts, Templates + Media, Dashboard + Settings). MailerPress goes from 15 → 69 abilities.**

Feature 016 was scoped in response to a user question about `mailerpress/create-campaign` being missing from the Feature 014 MVP — a gap analysis of every remaining MailerPress REST endpoint surfaced 54 more that agents could productively wrap. All 54 shipped in a single 0.9.6 release across 4 sequential PRs and were verified end-to-end via MCP execution before merge.

**Campaigns (21 new).** Full campaign lifecycle for AI agents: `create-campaign` (POST /campaigns), `update-campaign` (PUT /campaign/{id}), `update-campaign-settings` (PUT /campaign/{id}/settings), `save-campaign-content` (PUT /campaign/save-content/{id}), `update-campaign-status` (bulk-shaped: accepts single id / array / comma-separated / 'all' with optional filter), `send-test-email` (POST /campaign/send_test — external side-effect), `create-campaign-batch` + `pause-campaign-batch` + `resume-campaign-batch` (send-queue controls), `get-campaign-logs` + `get-campaign-email-logs` (per-recipient delivery detail), `count-campaign-audience` (pre-send validation), `get-campaign-batches` + `get-batch-chunks` (operational dashboard + Action Scheduler debug), `get-campaign-status-summary` (bulk multi-campaign snapshot), `list-campaign-opened-contacts` + `list-campaign-clicked-contacts` + `list-campaign-unsubscribed-contacts` (post-send engagement pivots), `list-sent-campaigns` (historical archive), `format-campaign-html` (pre-send lint), `preview-campaign-for-contact` (personalization preview).

**Contacts (12 new).** Batch import + progress polling (`import-contacts`, `track-import-progress`, `retry-import-batch`), `export-contacts` (async ZIP delivery), engagement/campaign cross-ref (`get-contact-activity`, `get-contact-campaign-history`, `get-contact-stats`), free-plugin custom-field CRUD (`list-free-custom-fields`, `create-free-custom-field` — distinct from Pro's `mailerpress-pro/*-custom-fields` on plural `/custom-fields` route), `check-email-validity` (pre-import dedup), `send-confirmation-email` (double-opt-in resend), `bulk-delete-contacts` (confirm_count guardrail mirroring Feature 014's bulk-update).

**Templates + Media (7 new).** Full template CRUD — `list-templates`, `get-template`, `create-template`, `update-template`, `save-template-content`, `delete-template` (with confirm_name guardrail). `upload-campaign-image` accepts either a fully-qualified URL or a `data:image/*;base64,…` data URI and returns the WP attachment id + all standard image sizes for use in campaign HTML.

**Dashboard + Consolidated Settings (8 new).** Five thin dashboard-read wrappers: `get-dashboard-campaigns`, `get-dashboard-contacts`, `get-dashboard-email-performance`, `get-dashboard-recent-campaigns`, `get-dashboard-contact-growth`. Three omnibus settings abilities (12 underlying endpoints compressed via an `action` enum): `manage-settings` covers active-provider read + connect/disconnect/set-primary + export/import, `manage-api-keys` covers the full 6-action key lifecycle (list/create/update/revoke/reactivate/hard-delete with confirm_id guardrail), and `send-raw-email` stays as its own ability because it's an active send with external side-effect. See DEC-OMNIBUS-ABILITY-ACTION-ENUM for the consolidation rationale.

**Also new — CRUD symmetry finishers (7).** Filling in obvious holes from the Feature 014 MVP: `list-tags` (was missing — blocked tag-referencing workflows), `delete-list` + `delete-tag` (both with confirm_name guardrails; both dispatch to bulk-shaped `DELETE /list` and `DELETE /tag` endpoints with single-id ability wrappers), `rename-list` + `rename-tag` + `set-default-list`.

**5 endpoint-drift bug patterns codified.** MCP end-to-end execution testing (all 54 abilities exercised before merge) surfaced 5 distinct drift patterns that only appear at runtime, not at PHP-lint / static-analysis / unit-test time: bare-scalar / bare-array responses failing `data: object` output_schema, WP REST route matcher normalizing trailing slashes off during dispatch, non-standard / legacy param names on target endpoints, PHP strict-string TypeError on omitted null params, and bulk-shaped endpoints taking `ids` arrays where a single id is being passed. All 5 patterns are captured in `docs/memory/BUGS.md` under BUG-ENDPOINT-DRIFT-PATTERNS as a systematic pre-verification checklist for future integrations, plus a full regression-test suite locking in the specific fixes (`tests/Unit/MailerPress/DispatchDriftTest.php`).

**Test coverage delta.** Started F016 at 135 MailerPress unit tests / 495 assertions (post-0.9.5). Ended at **377 tests / 1376 assertions** — a +242 test / +881 assertion expansion covering every new ability's shape invariants + 11 dispatch-drift regressions. Full suite runs in ~100 ms via `composer test:mailerpress`.

**Operator note.** Both MailerPress + MailerPress Pro suites now register a combined 97 abilities (69 free + 28 Pro) — up from 43 at 0.9.5. All 54 new abilities appear automatically on the abilities-manager Integrations page's MailerPress tab and on every MCP server's Abilities table. No database schema changes; no runtime migration. Companion `zoctech-mcp-manager` version parity unchanged.

**Deferred (backlog, tracked in GitHub issue #61).** 5 MailerPress Pro embed abilities (revoke/activate embed-key + validate-embed-key / get-embed-form-config / submit-embed-contact — public embed-form API). These warrant their own security-review pass since the public-form endpoints open a distinct agent-use pattern (programmatic form submission from Airtable/Zapier flows) — scoped out of F016 to keep this release focused on the free-plugin coverage sweep.

= 0.9.5 =

**Two new ability suites for MailerPress + MailerPress Pro, first-of-kind admin-issued OAuth bearer tokens for n8n integrations (marked Beta), and a per-integration Bootstrap pattern that makes future host-plugin ability suites a one-class + one-line change.**

**MailerPress + MailerPress Pro ability suites (43 abilities).** Two new host-plugin integrations expose the MailerPress email marketing plugin family to AI agents through the abilities-manager Library. **MailerPress** (free) ships 15 abilities: contacts CRUD + engagement notes, campaign reads + rename + delete, list & tag CRUD, plus bulk contact mutation guarded by an explicit `confirm_count` field the caller must ack. **MailerPress Pro** ships 28 abilities: segments CRUD + runtime condition metadata, custom-field CRUD, WordPress and WooCommerce transactional-email overrides with send-test, curated webhook CRUD, and embed-key CRUD. All 6 destructive-tier abilities require a `confirm_*` guardrail field (e.g. `confirm_email` for delete-contact, `confirm_name` for delete-segment) that the ability's runtime cross-checks against the target's actual value before dispatching — an AI caller cannot delete a record from id alone. The 4 WooCommerce-Emails abilities register only when WooCommerce is active on the site (nested `class_exists('WooCommerce')` gate, mirror of the Elementor Free → Elementor Pro pattern in `zoctech-abilities-manager`).

Both suites mount through a new **Integration_Bootstrap pattern** — every host-plugin integration ships a three-method contract (`is_available` + `register_category` + `register_abilities`), the top-level `Zoctech_Pro_Abilities_Bootstrap` iterates a filterable registry, and third-party plugins can inject their own bootstraps via the `zoctech_pro_ability_integrations` filter. Adding a new integration (BuddyBoss, WooCommerce, MailPoet, ...) is a one-class + one-line change; hook wiring stays untouched.

Every ability's dispatch goes through internal `rest_do_request()` with the two fixes that make internal REST auth work: an `X-WP-Nonce` header (satisfies MailerPress's `Api\Permissions::checkAuthentication` which demands one for cookie auth) and a JSON body attached for non-GET methods (endpoints reading `$request->get_json_params()` need the body — `set_param()` alone yields a null-body silent no-op). Same helper for both free and Pro suites. Every ability's `execute()` short-circuits on the host-plugin availability probe and wraps its dispatch in `try/catch (\Throwable)` returning a stable error envelope, so ability failures never leak stack traces into the agent-facing response body.

**n8n Integration (Beta).** Each MCP server admin screen now has an **n8n** tab with three sub-panels: **Bearer Auth** (mint a scoped OAuth access token for the MCP server, TTL 1 / 7 / 30 / 90 days), **Header Auth** (walk-through for wiring the token into n8n's HTTP Header credential type), and **Connections** (list this server's active AI-connector tokens filtered to n8n workflows). The tab is hidden by default; operators opt in via the new **Zoctech Settings → Pro → n8n Integration** toggle (or via the `zoctech_n8n_enabled` / `zoctech_pro_n8n_enabled` filter for programmatic override). Admin-issued tokens flow through the existing `zoctech_mcp_manager_oauth_token_issued` audit action extended with a trailing `array $metadata = []` positional arg — existing 4-arg subscribers unaffected (WP `$accepted_args` semantics), new subscribers filter on `$metadata['flow'] === 'n8n_admin'` to isolate n8n fires from unrelated OAuth events. The feature is **marked Beta on the Pro settings tab**: token issuance + audit paths pass SEC-021 review with 93 tests / 264 assertions, but real-world workflow integrations across self-hosted / cloud / team n8n deployments are still being validated. Feature complete, not yet SLA-covered.

**MailerPress + MailerPress Pro tabs on the abilities-manager Integrations page.** The two new integrations expose their own tabs on `?page=zoctech-abilities-integrations` (43 new ability rows visible under `mailerpress/*` and `mailerpress-pro/*` on the mcp-manager Abilities table). Ability ids use the plugin-native prefix (`mailerpress-pro/list-segments`, not `zoctech-mailerpress-pro/list-segments`) for agent-facing readability; the brand-prefixed slug lives on the category grouping instead.

**Operator note.** Both ability suites register with WordPress core's Abilities API on the correct dual init hooks (`wp_abilities_api_categories_init` for categories, `wp_abilities_api_init` for abilities — WP core silently discards category registration outside the categories hook). Every ability's Library-side `tab_group` + `sub_group` live under `args.meta.zoctech` per the Feature 041 hard cut in `zoctech-abilities-manager`. Ships with 278 tests / 912 assertions covering shape invariants (`composer test:mailerpress` + `composer test:mailerpress-pro`) so regressions to any of these contracts are caught at CI time. No database schema changes; no runtime migration.

= 0.9.4 =

**Quick Connect Step 10 in Zoctech MCP Manager now renders the per-connector "How to connect" walkthrough panels this plugin already ships on its own tab.**

Since 0.9.3, every connector card (Claude, ChatGPT, Cursor, Gemini, Grok) leads with a rich onboarding panel — Claude's has three sub-sections for Web / Team-Enterprise / Claude Code CLI; ChatGPT's covers the Plugins tab rename and Developer Mode prerequisite; Cursor's has the paid-plan gate + three surfaces; Gemini's splits Business / Standard-Plus flows and calls out the `httpUrl` field name; Grok's splits individual / team admin. Until now those panels only rendered on this plugin's per-server **AI Connectors** admin tab. Operators walking through mcp-manager's **Quick Connect** wizard saw a bare fallback notice ("Dynamic Client Registration only…") at Step 10 instead.

0.9.4 exposes the same walkthrough HTML to mcp-manager via a new discovery filter — `zoctech_mcp_manager_discovery_ai_connector_instructions` — that mirrors the existing `zoctech_mcp_manager_discovery_ai_connectors` producer/consumer pattern. `DiscoveryConnectorAdapter::provide_ai_connector_instructions()` iterates `ConnectorProfileRegistry::get_profiles()` and returns a `{slug => html}` map, calling each profile's existing `get_mcp_url_setup_html( '__ZOCTECH_MCP_URL__' )` and wrapping the output in `wp_kses_post`. The `__ZOCTECH_MCP_URL__` sentinel is substituted client-side by mcp-manager's Step 10 with the wizard's currently-selected server URL (HTML-escaped) just before `dangerouslySetInnerHTML`.

Single source of truth preserved: `*ConnectorProfile::get_mcp_url_setup_html()` remains the sole author of the walkthrough HTML — this plugin's own AI Connectors tab and mcp-manager's Quick Connect Step 10 both consume it through the same method. If a vendor changes their onboarding flow, one edit updates both surfaces.

Zero changes to the existing `provide_ai_connectors()` DTO, `get_mcp_url_setup_html()` signature, or any admin surface in this plugin. Pairs with `zoctech-mcp-manager` at the F082 companion release; older mcp-manager versions ignore the new filter (harmless).

**Operator note.** No `vendor/` rebuild required — the new adapter method sits on an existing class file already covered by the current classmap.

= 0.9.3 =

**No more activation dead-end when MCP Manager is missing; new Quick Connect wizard; verified "How to connect" panels on every connector card**

Three changes ship in this release. Full detail below.

**Missing-mcp-manager no longer blocks activation, and a full-screen Quick Connect wizard offers to install it**

Activating Zoctech Pro without `zoctech-mcp-manager` present used to fail two ways — a `Requires Plugins` header refused activation at the plugin list, and a `wp_die()` inside `includes/Activator.php` deactivated the plugin with a plain "install it first" message. Both are gone. Activation now succeeds cleanly whether or not the sibling is present; the existing `class_exists` guards on premium-feature registration already no-op when it isn't.

In place of the dead-end, two surfaces guide the operator to the sibling. First, a persistent, non-dismissible red admin notice on every admin screen (site + network admin under multisite) gated on Freemius `can_use_premium_code()` — so it never competes with the opt-in screen. The button branches on install state: **Install and activate Zoctech MCP Manager** (WordPress.org install URL) when uninstalled, **Activate Zoctech MCP Manager** (`plugins.php?action=activate`) when installed-but-inactive. Users without `install_plugins` / `activate_plugins` see the notice text without the button.

Second, a full-screen **Quick Connect** wizard at `admin.php?page=zoctech-pro-setup` that pops on the first admin page load after license activation. Plain PHP, hand-authored stylesheet, no build step, and no fork of mcp-manager's React Quick Setup shell. Triggered by a state-based `admin_init` guard against persistent `zoctech_pro_setup_wizard_shown` + `_dismissed` options plus a bounded retry transient — the `_shown` option is written by the render endpoint (not the redirector), so a failed hand-off retries on the next page view instead of burning the permanent one-shot forever.

The wizard's header reads **Quick Connect** to disambiguate from mcp-manager's own **Quick Setup** wizard. Internal file paths, PHP class names, CSS selectors, and the persistent option keys stay on `quick-setup` / `setup_wizard_*` so we don't need an upgrade migration for installs that had already run the wizard from `main`. See PRs #50 and #52.

**Verified "How to connect" panels below every connector card**

Every per-connector tab (Claude, ChatGPT, Cursor, Gemini, Grok) now leads its card body with a purpose-built onboarding panel — visible before the operator clicks **Generate credentials**, not a JS-injected result-area afterthought. Coverage is per vendor and matches each vendor's current shape today, not the same four "Add custom connector" bullets repeated five times:

* **Claude** — individual Pro/Max flow (Customize → Connectors → + Add custom connector), Team/Enterprise flow with an italic callout that regular members won't see the Add option and only Owners can add, and Claude Code CLI (`claude mcp add --transport http`).
* **ChatGPT** — the section renamed from *Connectors* to *Plugins* mid-2026, with the Developer Mode prerequisite under Settings → Security and login and the workspace-admin gate for Business/Enterprise/Edu.
* **Cursor** — paid-plan gate stated up front (Hobby doesn't have MCP), three surfaces (editor Settings → Features → MCP, cursor.com/agents Cloud Agents, and the `.cursor/mcp.json` config) with the correct `url`-only schema (no fabricated `type` field).
* **Gemini** — consumer `gemini.google.com` explicitly called out as *not* supporting custom MCP (Spark connectors are partnership-only). The CLI section uses the actual `httpUrl` field name, not `url`. Two Enterprise flows split: Business Edition via `business.gemini.google` and Standard/Plus/Frontline via Google Cloud Console → Data stores → Custom MCP Server. StreamableHTTP-only noted, post-create *Enable Actions* step called out.
* **Grok** — individual `grok.com/connectors` flow (works on the free tier where the feature is currently enabled) and the team `console.x.ai` admin flow, both with the italic callout for the members-can't-add semantics.

Every panel ends with a docs-link footnote to `zoctech.co/<vendor>-connectors/` — an escape hatch for when a vendor's UI labels drift again.

Under the hood, a new `AbstractConnectorProfile::print_setup_styles()` static helper prints the scoped stylesheet once per request and carries a full-width `max-width: none !important` override for every `.zoctech-mcp-ai-connectors__panel--{slug}` selector. The panels now span the full content area to match the Connections tab layout, past the 720px cap the base bundle applies for narrow tabs.

Sources verified against 2026 official docs (help.openai.com, support.claude.com, cursor.com/docs, support.google.com, docs.x.ai) plus the google-gemini/gemini-cli GitHub docs. See PR #51.

**Unit tests + CI restored (closes the 0.9.2 follow-up on issue #48)**

The 0.9.2 changelog flagged that the test suite never runs — no `phpunit.xml`, no CI job, `ClaudeConnectorProfileTest` had rotted. This release lands `.github/workflows/unit-tests.yml` and a first regression suite at `tests/Unit/QuickSetup/ActivationRedirectTest.php` covering every guard on the wizard redirect (AJAX / cron / REST / XML-RPC / autosave short-circuits, GET-only + core non-viewable admin endpoint skips, one-shot idempotency, retry bound). The workflow runs on PHP 8.4 for the dev toolchain (`phpunit ^13.2@dev` transitively requires 8.4); the plugin-check job stays on the 8.1 production floor.

**Operator note — rebuild `vendor/` when deploying from source.** This release adds new class files under `admin/Partials/QuickSetup/` and a new method on `AbstractConnectorProfile`. The Jetpack Autoloader resolves this plugin's classes from a static classmap generated at `composer dump-autoload` time (there is no PSR-4 fallback map, per the 0.9.2 note); a source checkout whose `vendor/` predates this release will fatal with `Class "Zoctech_Pro\Admin\Partials\QuickSetup\ActivationRedirect" not found` (or a sibling class). Run `composer install --no-dev -o` (or `composer dump-autoload --no-dev -o`) after updating. Installs updating through Freemius are unaffected — the release pipeline regenerates the classmap before packaging.

= 0.9.2 =

**New connector profile — Cursor; and the tab no longer renames itself on activation**

Two changes ship in this release: Cursor joins the connector catalogue, and the per-server tab keeps a stable name whether or not this plugin is active. Full detail below.

**Tab renamed to "Connectors/Integrations" — stop the label changing on activation**

`zoctech-mcp-manager` ships a placeholder tab (`AIConnectorsPromoTab`) on every MCP server's edit screen labelled **Connectors/Integrations**. This plugin registered the real tab under the same slug (`ai-connectors`) at the same priority (35) but labelled it **AI Connectors** — so activating Zoctech Pro swapped the tab in place and the name appeared to change out from under the operator.

Every user-visible occurrence is now **Connectors/Integrations**: the server-tab label injected via `zoctech_mcp_manager_server_tabs`, `AIConnectorsTab::label()`, the tab on the shared Zoctech Settings page, the `zoctech-pro` landing submenu's page + menu titles, the admin-notice `source` labels and the Wordfence rate-limiting notice title, and the "Connect until you revoke access from the … tab" copy in the Claude, ChatGPT, Grok, and Gemini connector profiles.

Display strings only. Class names and slugs (`ai-connectors`, `pro`) are unchanged, so no admin URLs, hooks, or filters move. Translators: the affected strings are new msgids and need re-translating. See PR #46.

**New connector profile — Cursor**

Adds `CursorConnectorProfile` (slug `cursor`), the fifth profile alongside Claude, ChatGPT, Gemini, and Grok. It surfaces automatically wherever the registry is consumed: its own tab in the per-server tab strip, consent-screen branding and icon, a Settings checkbox, and a real name in the Connections panel instead of the "Other (OAuth)" bucket.

Cursor publishes two **fixed** OAuth callbacks (see [Cursor's MCP docs](https://cursor.com/docs/mcp), § "Static redirect URL"), both of which the profile whitelists:

* `https://www.cursor.com/agents/mcp/oauth/callback` — Web and Cursor Agents
* `http://localhost:8787/callback` — desktop IDE and CLI

Cursor multiplexes every MCP server through these two endpoints and disambiguates via the OAuth `state` parameter, so they are not per-site values. Both already pass `ClientRegistrationController::is_valid_redirect_uri()` unchanged — `https` for the web callback, and the existing loopback exemption for the desktop one. The desktop entry is plain `http` on purpose: RFC 8252 §7.3 makes that correct for a native-app callback.

**`cursor://` is obsolete — the 0.8.3 filter is NOT needed here.** Until roughly July 2026 the desktop IDE used the private-use scheme `cursor://anysphere.cursor-mcp/oauth/callback`; Cursor moved off it to loopback (staff-confirmed 2026-07-08). Operators do **not** need to enable `zoctech_pro_native_app_redirect_schemes` for Cursor, and any third-party guide still saying to whitelist `cursor://` is stale.

Cursor's default path is Dynamic Client Registration — paste only the MCP URL into `~/.cursor/mcp.json` (or a project-local `.cursor/mcp.json`) and it registers itself. Because Cursor exposes no GUI for OAuth credentials, the static-credential fallback is a hand-edited `auth` block; the whitelist above keeps the admin **Generate credentials** button available for that case, and the generated setup instructions render the exact `mcp.json` snippet to copy. The client secret is not inlined into that snippet — it stays behind the existing Reveal control.

DCR attribution (`matches_dcr_client()`) checks Cursor-owned redirect hosts first, then the desktop loopback callback matched on host **and** port 8787 **and** path `/callback`, then a whole-word `cursor` fallback on `client_name`. The loopback check deliberately requires all three components: matching a bare `localhost` host would misattribute every other native OAuth client on the site (Claude Code, Gemini CLI, Codex) as Cursor.

Troubleshooting note for operators: Cursor's desktop sign-in listens on a hard-coded port 8787. If another local process holds that port the callback lands in the wrong process and authentication fails with no useful error. See PR #47.

**Operator note — rebuild `vendor/` when deploying from source.** This release adds a new class file (`includes/CursorConnectorProfile.php`), and the Jetpack Autoloader resolves this plugin's classes from a static classmap generated at `composer dump-autoload` time (there is no PSR-4 fallback map). A source checkout whose `vendor/` predates this release will fatal with `Class "Zoctech_Pro\Includes\CursorConnectorProfile" not found`. Run `composer install --no-dev -o` (or `composer dump-autoload --no-dev -o`) after updating. Installs updating through Freemius are unaffected — the release pipeline regenerates the classmap before packaging.

= 0.9.1 =

**Critical fix — exclude `tests/` from the Jetpack Autoloader classmap**

Live 0.9.0 sites hosting the newly-supported membership plugins (MemberPress in particular) could hit a PHP fatal on plugin bootstrap:

`Failed opening required '.../zoctech-pro/tests/Unit/AccessControl/bootstrap.php' in vendor/jetpack-autoloader/class-php-autoloader.php`

Root cause: the Brain/Monkey unit-test bootstrap added in 0.9.0 declares plain-global-namespace stub classes (`MeprUser`, `RcpTestCustomer`, and function shims for the 10 dependency plugins) used to drive test fixtures. Jetpack Autoloader scans the entire plugin tree at `composer dump-autoload` time to build a cross-plugin conflict-resolution classmap — that scan ignores composer's PSR-4 boundaries by design and picked up the test-stub `MeprUser`, mapping it to the test bootstrap file. Deployed `vendor/` shipped that classmap, and when MemberPress tried to autoload `MeprUser` on production, the autoloader tried to require the test bootstrap — which isn't part of the distribution → fatal.

Fix: add `"exclude-from-classmap": ["/tests/"]` to `composer.json`'s `autoload` block. Jetpack Autoloader honors this and skips `tests/` during the classmap scan.

**Operator action required after upgrading**: rebuild the plugin's `vendor/` before deploying (composer.json only ships in this update; `vendor/` is gitignored). Run `composer install --no-dev -o` on the build/staging machine.

**Immediate mitigation for an already-affected live site**: either delete `vendor/composer/jetpack_autoload_classmap.php` on production (Jetpack regenerates it on the next request) or run `composer dump-autoload --no-dev -o` on the server.

See PR #44.

= 0.9.0 =

**Access Control — absorb 10 providers from the retired `user-access-pro` add-on**

Rolls back the two-product SKU plan: `user-access-pro` was planned as a separately-sold companion; instead its 10 providers ship inside Zoctech Pro under a single premium umbrella. Providers surface automatically in every consumer's "Who can access" dropdown via the GLOBAL `wpb_access_control_register_providers` filter (wpb-access-control v3+). Auto-detection uses `class_exists` / `function_exists` at `is_available()` time — each provider appears when its underlying plugin is active and stays hidden otherwise. No new AccessControlManager instantiation on this side: `zoctech-mcp-manager` continues to own the consumer, this plugin only contributes providers.

Providers shipped: **BuddyBoss Profile Type** (`zoctech_pro_bb_profile_type`) · **MemberPress** (`zoctech_pro_mepr`) · **LearnDash Group** (`zoctech_pro_ld_group`) · **LifterLMS Membership** (`zoctech_pro_llms`) · **Paid Memberships Pro** (`zoctech_pro_pmpro`) · **Restrict Content Pro** (`zoctech_pro_rcp`) · **WooCommerce Memberships** (`zoctech_pro_wc`) · **s2Member Level** (`zoctech_pro_s2`) · **Wishlist Member Level** (`zoctech_pro_wlm`) · **Memberium Membership** (`zoctech_pro_memberium`).

Every provider exposes two filters for site customisation: `zoctech_pro_<slug>_options` (the option list rendered in the dropdown) and `zoctech_pro_<slug>_has_access` (the boolean access-check result for a given user + selected options).

Two runtime guards keep this dormant when unwanted: (1) Freemius premium gate — unlicensed installs contribute zero providers; (2) `class_exists( \WPBoilerplate\AccessControl\AbstractProvider )` — silent no-op when `zoctech-mcp-manager` (which ships the vendor library) is missing/deactivated. Match semantics per provider: ANY (OR) — a user is allowed when they hold at least one of the selected values.

Ships with 113 PHPUnit tests (Brain/Monkey mocked) covering the Registrar and all 10 providers. See PR #42.

= 0.8.3 =

**OAuth — opt-in native-app custom URI schemes for redirect_uri (RFC 8252 §7.1)**

Adds a **default-off** filter `zoctech_pro_native_app_redirect_schemes` that lets operators enable RFC 8252 §7.1 private-use URI schemes (e.g. `cursor://`, `vscode://`) for OAuth redirect URIs. Before this, `ClientRegistrationController::is_valid_redirect_uri()` rejected everything that wasn't `https:` or loopback — which blocked DCR for IDE-based MCP clients (Cursor, VS Code, Windsurf, Zed) that receive the OAuth callback into a running desktop app via a system-registered URL scheme.

Per DEC-OAUTH-DEFAULT-OFF-CAPABILITY (D6), the filter defaults to empty; operators opt in per scheme:

`add_filter( 'zoctech_pro_native_app_redirect_schemes', static function ( $schemes ) { return array_merge( (array) $schemes, array( 'cursor', 'vscode' ) ); } );`

Curated well-known IDE schemes as a starting point: `cursor`, `vscode`, `vscode-insiders`, `windsurf`, `zed`. The existing block-list (`javascript:`, `data:`, `file:`, `ftp:`, `gopher:`, `mailto:`, `about:`, `chrome:`, `chrome-extension:`) is still enforced first and cannot be bypassed by filter contents. See PR #40.

= 0.8.2 =

**Fix — Connections panel per-user Revoke / Delete client buttons now respond**

Feature 010 (0.7.2) added per-user **Revoke** and **Delete client** buttons to the Connections panel and extended `src/js/ai-connectors.js`'s dispatcher `else if` chain to handle them — but the outer `ev.target.closest()` **whitelist** was not updated to include the new class names (`.zoctech-mcp-connector-panel__revoke-user-btn`, `.zoctech-mcp-connector-panel__delete-user-btn`). Every click resolved to `target = null` and the handler returned before dispatching, so the buttons appeared clickable but did nothing — no confirmation dialog, no network call, no debug.log entry. Bug shipped in 0.7.2 and inherited through 0.8.0 and 0.8.1. See PR #38.

= 0.8.1 =

**OAuth DCR — auto-bind to the advertised default server (multi-server sites)**

Real MCP hosts (Claude.ai, Grok, ChatGPT, Cursor) do NOT send an RFC 8707 `resource` parameter in Dynamic Client Registration bodies — RFC 7591 does not carry that field; `resource` is only an authorize/token concept. The 0.8.0 DCR handler required `resource` on any site with 2+ MCP server rows and returned `400 invalid_target` when the client omitted it. Real clients hit this instantly and surfaced a generic client-side "Couldn't register" / "Unable to authorize app" error, with **no WP debug.log signal** because DCR returns 4xx JSON, not a PHP error.

`DiscoveryController::default_server_row()` is now the single source of truth for "the default MCP server for anonymous clients". `ClientRegistrationController::handle_register()` auto-binds unresolved DCR requests to that same row, so DCR and `.well-known/oauth-protected-resource` stay in lock-step. Existing admin-generated clients (with an explicit `server_id`) are unaffected. See PR #35 and durable memory [B8](docs/memory/BUGS.md) + [A7](docs/memory/ARCHITECTURE.md).

**Discovery — contribute AI-connector DTOs via filter-inversion (paired with mcp-manager)**

Adds `DiscoveryConnectorAdapter` bound to the `zoctech_mcp_manager_discovery_ai_connectors` filter. Reads every registered `ConnectorProfile` from the local registry and emits one DTO per profile under the `ai_connector` category. Replaces the pre-0.8.0 `class_exists` probe on this plugin's namespace root that mcp-manager relied on to discover profiles — that probe broke when the namespace renamed from `Zoctech_AI_Connectors` to `Zoctech_Pro` in 0.8.0 (D10 hard-break). Filter-inversion is the BC-safe replacement: mcp-manager fires the filter unconditionally; this plugin contributes DTOs when premium code is active (Freemius gating enforced upstream in the `zoctech_pro_profiles` filter — unlicensed installs contribute zero DTOs). Requires a paired `zoctech-mcp-manager` release that fires the filter; ships dormant on older mcp-manager. See PR #36.

= 0.8.0 =

**Rebrand — `zoctech-ai-connectors` → `zoctech-pro`**

The plugin is renamed to **Zoctech Pro**. Directory becomes `zoctech-pro/`, main file becomes `zoctech-pro.php`. The Freemius product ID (`34763`) is unchanged, so existing licenses continue to authenticate and updates flow through the same channel. See PR #<n> and `docs/plannings/011-rename-to-zoctech-pro.md`.

**Breaking changes (hard break — no BC shims ship)**

- Admin bookmark URLs move: `?page=zoctech-ai-connectors-account` → `?page=zoctech-pro-account`. Old bookmarks 404.
- The six public plugin-local filters/actions (`zoctech_ai_connectors_load`, `_profiles`, `_loaded`, `_cimd_enabled`, `_cimd_trusted_publishers`, `_ownership_taken`) rename to `zoctech_pro_*`. **Old names are never fired again** — third-party integrations must update to the new names or their callbacks silently stop running.
- PHP namespace root renames from `Zoctech_AI_Connectors\` to `Zoctech_Pro\`. **No `class_alias()` bridge** — third-party code with hard imports of the old namespace will fatal on class-not-found until updated.
- Plugin constants rename from `ZOCTECH_AI_CONNECTORS_*` to `ZOCTECH_PRO_*`. Text domain renames from `zoctech-ai-connectors` to `zoctech-pro`.

**Data loss on upgrade (no migration ships with this release)**

- The four OAuth tables rename at the source level from `wp_zoctech_mcp_oauth_*` to `wp_zoctech_pro_mcp_oauth_*`. On upgrade, BerlinDB creates fresh empty tables under the new names; the pre-0.8.0 populated tables sit orphaned and are NOT auto-dropped. **All existing DCR client registrations, OAuth access tokens, and refresh tokens become inaccessible** — every connected assistant must re-authorize.
- Plugin-local options (`zoctech_aic_*`) and server-scoped settings (`_zoctech_aic_*`) similarly rename to the `zoctech_pro_*` / `_zoctech_pro_*` prefix at the source level. Per-server "enabled connectors" toggles, approved-user allowlists, and the "delete data on uninstall" opt-in all reset to defaults on upgrade.
- Operators who want a clean row set should manually `DROP` the legacy `wp_zoctech_mcp_oauth_*` tables and `DELETE FROM wp_options WHERE option_name LIKE 'zoctech_aic_%' OR option_name LIKE 'zoctech_mcp_%'` after confirming the plugin is running healthily.

**Preserved (no action needed)**

- The `/wp-json/zoctech-mcp-manager/v1/*` REST namespace and endpoints.
- The `zoctech_mcp_manager_oauth_cleanup` cron hook and all cross-plugin hooks under `zoctech_mcp_manager_*`.
- Existing Freemius license and update channel (same product ID).

**Known follow-up — mcp-manager release required**

- `zoctech-mcp-manager` (unchanged sibling) probes `class_exists('\Zoctech_AI_Connectors\Includes\Connectors\ConnectorProfileRegistry')` to detect us. Without a `class_alias()` bridge on our side, that probe returns false and mcp-manager's AI Connectors tab shows no connectors — Claude/Grok/ChatGPT/Gemini won't appear on the tab until an mcp-manager release switches the probe FQCN to the `Zoctech_Pro\...` namespace.
- Similarly, mcp-manager's "install AI Connectors" promo tab and addon installer key off the pre-rename folder path `zoctech-ai-connectors`, so both promo surfaces will keep showing even when `zoctech-pro` is active until the same mcp-manager release updates the sibling-slug detection.

= 0.7.2 =

**Admin surface — Per-(user × connector) Connections panel; per-connector tabs removed**

The AI Connectors → Connections panel is rewritten as a flat list of `(user × connector)` authorizations, sorted by most-recent join. A user with three assistants (Claude + Grok + ChatGPT) shows up as three rows. The per-connector tab strip (Claude / ChatGPT / Grok / Gemini / Others) is removed — the identical "Generate credentials" panel behind each was noise post-DCR. See PR #<n> and `docs/plannings/010-per-user-connections-panel.md`.

* **New aggregate query** `AccessTokenRepository::group_by_user_and_connector_for_server()` — LEFT JOINs `oauth_tokens` to `oauth_clients`, groups by `(user_id, effective_slug)` in PHP with a DCR-slug inference fallback (via `ConnectorProfileRegistry::matches_dcr_client()`) for legacy rows with empty `connector_slug`. Sorted by `MAX(created_at) DESC`. Cached per client_id inside the loop so repeated tokens for the same client don't re-run inference.
* **Per-row Revoke** — revokes every non-revoked token for this `user_id` on this `(connector_slug, server_id)` pairing. Iterates the group's `client_ids`, calls `POST /oauth/revoke-client-tokens` with `{ client_id, server_id, user_id }` for each. Other users of the same client_id stay unaffected.
* **Per-row Delete client** — for each `client_id` in the pairing, calls `POST /oauth/delete-client` with `{ client_id, server_id, user_id }`. If any OTHER user still has non-revoked tokens on the same client_id, backend revokes this user's tokens only and preserves the client row (new `revoked_only: true` response flag). UI surfaces a notice when any call returns `revoked_only`.
* **Optional `user_id` on existing REST endpoints** — `POST /oauth/revoke-client-tokens` and `POST /oauth/delete-client` gain an OPTIONAL `user_id` param. Present → per-user scope. Absent → pre-F010 client-wide behavior (backward compatible with any external caller).
* **Removed** `AIConnectorsTab::render_generate_panel()` and `render_others_panel()` — ~150 LOC of per-connector Generate/Others UI. The per-connector tab strip is dropped; `render_top_tabs()` reduced to `[ Connections | Approved Users | Settings ]`. Default panel is now Connections.
* **URL back-compat** — legacy bookmarks like `?panel=claude` or `?panel=generate&connector=grok` silently redirect to `?panel=connections`. No 404, no orphan tab.
* **Deleted-user fallback** — rows whose `user_id` no longer resolves to a `WP_User` render as `(deleted user #N)` instead of getting silently hidden.
* **Removed** the per-row "Revoke from all servers" nuclear button (client-level op, doesn't fit the per-user view).
* No schema changes. No new options or meta keys. No new capabilities. `ZOCTECH_AI_CONNECTORS_VERSION` constant synced to 0.7.2.

= 0.7.1 =

**Housekeeping — WordPress compatibility bump + plugin media refresh**

* **Tested up to: 7.0.2** — WP compatibility tag bumped from 7.0 (verified locally). No code changes vs 0.7.0. See PR #29.
* **Plugin icons/banners refresh** — replaced the four rasterized `.wordpress-org/` assets (`banner-1544x500.jpg`, `banner-772x250.jpg`, `icon-128x128.jpg`, `icon-256x256.jpg`) with a single vector `icon.svg` (scales crisply at every rendering size, no retina/@2x maintenance), then added fresh `banner-1544x500.png` + `banner-772x250.png` for the Freemius product page + wp.org plugin directory card. See PRs #30 + #31.
* No functional plugin changes. No schema changes. No new capabilities. Upgrade is a runtime no-op.

= 0.7.0 =

**Admin surface — Collapse to a single "Connectors" submenu row**

The Zoctech → AI Connectors submenu is consolidated from four rows (custom landing + Freemius Account + Contact + Pricing) into a single **Connectors** row (Freemius account page, relabeled). Account-portal features (Downloads, Licenses, Subscriptions, Invoices, Profile, FAQ, Support) are delegated to the self-hosted portal at https://acrossai.co/accounts/, surfaced via an admin notice on the Connectors screen. See PR #28.

* **Removed** the custom landing page at `admin.php?page=zoctech-ai-connectors` (the 3-card page with MCP Manager / Account & license / Contact & support). Its render logic (`Admin\Partials\Menu::main_menu` + `render`), enqueue methods (`Admin\Main::enqueue_styles` + `enqueue_scripts`), the `LANDING_HOOK` constant, `src/scss/admin-landing.scss`, the built CSS artifacts, and the `css/admin-landing` webpack entry are all deleted.
* **Renamed** the Freemius Account row from "Account" to "Connectors" — the single visible entry point for this plugin under the shared **Zoctech** menu. Rename done in-place by extending `Includes\Main::group_freemius_under_connectors_header` at `admin_menu PHP_INT_MAX` (no supported Freemius filter exists for this label).
* **Contact page unregistered** via `menu.contact => false` in the SDK config — no internal Freemius links point to it, so unregistering is safe.
* **Pricing + base-slug rows hidden via admin CSS**, both URLs remain reachable — Freemius's own "Upgrade" and trial-flow CTAs link to `?page=zoctech-ai-connectors-pricing`, and Freemius's activation-mode `override_submenu_action` still needs to find the base slug in `$submenu['zoctech']` to swap in the opt-in / license form. Hide-only pattern via `#adminmenu .wp-submenu li:has(> a[href="…"]) {display:none;}` in `Includes\Main::print_pricing_hide_css` — mirrors `zoctech-co/main-menu`'s `MenuRegistrar::print_notices_hide_css` for consistency across Zoctech plugins. `remove_submenu_page()` was deliberately avoided: WordPress's `get_admin_page_parent()` scans `$submenu` (not `$_registered_pages`) to resolve the parent for URL routing, so removing an entry from `$submenu` breaks `user_can_access_admin_page()` even when the hookname is still registered.
* **First-activation flow preserved.** Freemius's after-opt-in redirect targets `?page=zoctech-ai-connectors`; `Includes\Main::register_legacy_landing_redirect` registers that URL under the `zoctech` parent (at `admin_menu` priority 20 so Freemius sees it) with a `__return_null` render callback and binds `redirect_legacy_landing_page` on `load-{$hookname}`. That hook fires at `wp-admin/admin.php:242` — BEFORE `admin-header.php` is included at line 251 — so `wp_safe_redirect()` can still set headers (fixes the "headers already sent" trap that catches redirects hooked on the page-render callback). The handler bails when `$fs->is_activation_mode()` returns true so Freemius's opt-in renders correctly on first activation; post-activation, it redirects to `-account`.
* **Admin notice** on the Connectors screen links out to https://acrossai.co/accounts/ for Downloads · Licenses · Subscriptions · Invoices · Profile · FAQ · Support. Gated to `get_current_screen()->id === 'zoctech_page_zoctech-ai-connectors-account'`.
* **Plugins-screen "Settings" action link retargeted** from the deleted landing URL to `?page=zoctech-ai-connectors-account`.
* **`ZOCTECH_AI_CONNECTORS_VERSION` constant synced to `0.7.0`** — was drifting at `0.6.2` (guarded against by [B5](docs/memory/BUGS.md#2026-08-01---static-version-constant-drifts-from-plugin-header-version--first-run-migration-silently-no-ops-on-upgrade)).
* No functional changes to OAuth, connector profiles, or the AI Connectors tab. No schema changes, no new options, no new capabilities. Established [D9](docs/memory/DECISIONS.md#2026-08-06---collapse-ai-connectors-submenu-to-a-single-connectors-row-hide-freemius-pages-via-admin-css-dec-submenu-collapse-070) (submenu collapse decision) and [B7](docs/memory/BUGS.md#2026-08-06---admin-page-url-routing-user_can_access_admin_page-uses-submenu-not-_registered_pages-to-resolve-parent--dying-before-admin_init) (admin-page URL-routing bug pattern).

= 0.6.2 =

**Housekeeping — page cache compatibility**

* **New "Compatibility with page caches" section** in the README, parallel to the Wordfence section. Documents the two URL patterns (`/wp-json/*` and `/.well-known/*`) that must be excluded from any full-page cache — those responses carry per-request OAuth state (nonces, `client_id`, PKCE challenges, bearer tokens, echoed RFC 8707 `resource` params) that must never be served from cache. Covers both plugin caches (LiteSpeed, WP Rocket, W3TC, WP Super Cache, Cache Enabler, Hummingbird, SG Optimizer, Swift Performance) and host / edge caches (Kinsta, WP Engine, Cloudways, NGINX FastCGI, Varnish, Cloudflare). Cross-references the 0.5.0 `CacheHeaders` defense so operators understand what per-request cache-busting is already in place. See PR #24.
* **New admin notice `zoctech_ai_connectors_page_cache_exclusions_required`** fires (via the shared `zoctech_notices` filter) when `WP_CACHE === true` — the WordPress-core-defined gate that every plugin-based full-page cache installer sets in `wp-config.php` (`wp-settings.php` only loads `wp-content/advanced-cache.php` when this constant is truthy). One probe catches every current and future plugin-based cache instead of an eight-item allowlist that would need maintenance. Dismissible per-user via the main-menu fingerprint mechanism once exclusions are in place. Edge / host caches (Cloudflare / NGINX FastCGI / Varnish / Kinsta / WP Engine) don't set `WP_CACHE` and remain in the manual-config bucket covered by the README. See PRs #24 + #25.
* No functional plugin changes vs 0.6.1. No schema changes. No new capabilities.

= 0.6.1 =

**Bug fix — Gemini DCR attribution**

* Fixed Google Gemini's DCR-registered clients being classified as "Others" instead of "Gemini" on the AI Connectors → Connections panel. Gemini's custom-MCP-connector flow registers callbacks under `oauth-redirect.googleusercontent.com` (plus its `-sandbox` and `-test` variants), and Google's DCR body carries `client_name = "Google"` — neither the previous three-host allowlist nor the `\bgemini\b` name-regex fallback matched, so the client fell through to the "Others" bucket. This was a UI-vs-enforcement mismatch: even after the visual "Others" surfaced, `AuthorizationController`'s per-connector gating read the stored empty `connector_slug` and treated the client as an unclassified OAuth client (subject to the default-OFF "Any other OAuth-compliant MCP client" toggle + forced per-user admin approval).
* `GeminiConnectorProfile::DCR_HOSTS` extended with the three `oauth-redirect(*).googleusercontent.com` hosts. Future Gemini DCR registrations attribute correctly at write-time; the display-time fallback re-attributes existing "Others" rows on next page load. Operators with an already-registered Google client whose stored `connector_slug` is empty can either revoke + re-register the client, or run: `UPDATE wp_zoctech_mcp_oauth_clients SET connector_slug='gemini' WHERE client_name='Google' AND connector_slug=''` to backfill enforcement to match display.
* No schema changes. No new hosts / capabilities beyond the three Google-owned proxies. Upgrade is a runtime no-op for Claude / ChatGPT / Grok. Non-Google clients that happen to register with `googleusercontent.com` hosts (none known) would newly attribute to Gemini — that's Google's own OAuth proxy so the attribution is correct by construction.

= 0.6.0 =

**New capabilities — Feature 008: Server-wide AI Connectors UI + Others bucket + Gemini profile**

* **Server-wide admin UI** — the per-server AI Connectors tab is refactored from N per-connector sub-tabs into a two-row layout: `[ ChatGPT | Claude | Gemini | Grok | Others ]` connector selector on top, `[ Connections | Approved Users | Settings ]` server-wide sub-tabs on the bottom. Settings collapses N per-slug forms into one server-wide form. New nuclear **"Revoke all connections on this server"** button on the Settings tab revokes every outstanding token and approval for the current server in one action.
* **Google Gemini connector profile** — new `GeminiConnectorProfile` registers Gemini against `zoctech_ai_connectors_profiles` with a two-callback redirect URI whitelist (`vertexaisearch.cloud.google.com` + `antigravity.google`) and a three-host DCR matcher. Gemini CLI's ephemeral-port loopback callback is covered by the new RFC 8252 §7.3 loopback matcher (see below).
* **Others bucket** — new server-wide **"Any other OAuth-compliant MCP client"** toggle (default OFF) admits DCR clients whose `connector_slug` is empty or unclaimed by a registered profile (e.g. Frog AI, other RFC 7591 clients). Others bucket **force-requires per-user admin approval**, even when the server-wide approval toggle is off.
* **Server-scoped per-connector config** — server-wide settings migrated from per-slug `wp_options` keys onto two `meta_key` rows on `wp_zoctech_mcp_servers_meta` via `MCPServerMeta\Query`. Rows cascade-clean when a server is deleted. Read-path soft migration seeds the new record from legacy `wp_options` keys on first load; nothing writes back to `wp_options`, and no schema changes ship.

**Security — Feature 008**

* **[SECURITY-P1] Closed the Gemini bypass at `/authorize`.** Enforcement gates guarded by `if ( '' !== $slug )` silently fell through for DCR clients whose `connector_slug` was empty or unclaimed — the class of client the new "Others" bucket now models. Unrecognized DCR clients hit an unconditional gate at `AuthorizationController::handle_get`; the "Others" toggle (default OFF) is the sole admission path.
* **[SECURITY-P2] DCR client attribution hardened** — `matches_dcr_client()` rewritten to prefer redirect URI **host matching** over `client_name` substring matching. ChatGPT + Grok are now DCR-only (empty manual whitelist → generate-credentials UI hidden + `409` on direct POST). Claude whitelist adds `claude.com` alongside `claude.ai` for Anthropic forward-compat.
* **[SECURITY-P2] RFC 8252 §7.3 loopback exception** — `AuthorizationController::assert_redirect_uri_or_die` gains a scoped loopback fallback: `127.0.0.1` / `::1` / `localhost` URIs accept any port variance (native CLI clients bind an ephemeral port per invocation). Non-loopback URIs stay strict byte-match. Fixes silent connect failures for Claude Code, Gemini CLI, Codex, Cursor, and other native OAuth CLIs.

**New public surface**

* `POST /oauth/server-settings` — save the server-wide settings blob.
* `POST /oauth/approve-server-pending` — approve a user server-wide for the current server.
* `POST /oauth/deny-server-pending` — remove a user from the server-wide pending list.
* `POST /oauth/revoke-server-approval` — server-wide approval revoke + cascade.
* `POST /oauth/revoke-server-tokens` — nuclear revoke of every token on the current server.
* New filter contribution: `zoctech_ai_connectors_profiles` now also contributes `GeminiConnectorProfile`.
* New sentinel: `ConnectorApprovedUsersQuery::SERVER_WIDE_SLUG = '*'` marks approvals that apply to any connector on a server.

**Preserved contracts**

* No schema changes.
* No new `wp_options` keys.
* No new composer runtime dependencies.
* Public plugin-load filter `zoctech_ai_connectors_load` untouched.
* Upgrade is a runtime no-op for existing Claude / ChatGPT / Grok connections — no re-auth required, no data migration, table names and hook action strings preserved byte-for-byte.

Full spec-kit layout in `specs/008-server-wide-ai-connectors-ui/` (spec.md, plan.md, tasks.md, research.md, data-model.md, quickstart.md, checklists/requirements.md). Short pointer in `docs/plannings/008-server-wide-ai-connectors-ui.md`.

= 0.5.3 =

**Wordfence compatibility**

* Documented required Wordfence rate-limiting whitelist URLs (`/wp-json/mcp/*`, `/wp-json/zoctech-mcp-manager/v1/oauth/*`) in the new "Compatibility with security plugins" section. Only needed when the operator enables **Wordfence → Firewall → Rate Limiting** (off by default); MCP polling and OAuth token exchanges are bursty enough to trip default throttle thresholds silently. Wordfence WAF signature rules do NOT false-positive on OAuth bearer tokens, PKCE strings, or base64url state/nonce parameters, so no other Wordfence configuration is required.
* New admin notice `zoctech_ai_connectors_wordfence_rate_limit_enabled` fires (via the shared `zoctech_notices` filter added in 0.5.2) when Wordfence is active AND at least one of `maxGlobalRequests` / `maxRequestsHumans` / `maxRequestsCrawlers` is not set to `'DISABLED'`. Detection is defensive — `class_exists( '\\wfConfig' )` guarded, so installs without Wordfence pay zero runtime cost. Dismissible per-user via the main-menu fingerprint mechanism once the whitelist is in place.
* No functional plugin changes vs 0.5.2.

= 0.5.2 =

**Housekeeping — consolidated admin notices**

* The two OAuth-operational admin warnings ("HTTPS is not configured" + "WP-Cron is disabled") now register through the shared `zoctech_notices` filter provided by Zoctech MCP Manager (via the bundled `zoctech-co/main-menu` package) instead of this plugin's own `admin_notices` action. Warnings now appear in the shared **Notices** submenu plus a top-of-page dismissible summary alongside MCP Manager's own dependency warnings, with per-user dismissal (fingerprint-based, auto-resets when the notice set changes) rather than persistent re-rendering on every admin page load. Capability gating (`manage_options`) is now enforced by the shared render layer.
* Firing conditions are unchanged — HTTPS notice still fires when neither `is_ssl()` nor `FORCE_SSL_ADMIN` is set; WP-Cron notice still fires when `DISABLE_WP_CRON === true`. IDs are prefixed (`zoctech_ai_connectors_oauth_https_missing`, `zoctech_ai_connectors_wp_cron_disabled`) so main-menu's first-wins dedup keeps them distinct from any MCP Manager notice.
* No functional plugin changes vs 0.5.1.

= 0.5.1 =

**Release plumbing — no runtime code change**

* Fixed a Freemius deploy pipeline bug: `uninstall.php` is now excluded from the built release zip (via both `.distignore` and the `deploy-freemius.yml` rsync exclude list). The v0.5.0 deploy attempt was silently rejected by Freemius with HTTP 400 `uninstall_script` — Freemius requires uninstall logic to be wired via its `after_uninstall` hook rather than a root-level `uninstall.php` (see DECISIONS.md D3 for the architectural rationale, originally documented but not re-enforced after the Feature-003 uninstall.php addition).
* Added a symmetrical build-time guard in `deploy-freemius.yml`: the build step now fails loudly with an actionable error message if `uninstall.php` is present in the staged tree, mirroring the existing guard that checks for the vendored Freemius SDK. Closes the class of bug where the deploy action reported success while Freemius silently rejected the upload.
* **Trade-off**: the "Delete all data on uninstall" opt-in checkbox (introduced in 0.5.0 / Feature 003) does not fire on Freemius-distributed installs until the uninstall handler is migrated to the Freemius `after_uninstall` hook. Follow-up work tracked; the checkbox continues to work on GitHub / manual-zip installs.
* No functional plugin changes vs 0.5.0.

= 0.5.0 =

**Security fixes**

* **[SECURITY] Defend OAuth endpoints against full-page cache poisoning.** Full-page caches (LiteSpeed Cache verified against 7.8.1 source; WP Rocket, W3 Total Cache, WP Super Cache, host-level FastCGI caches) DO NOT honor arbitrary `Cache-Control: no-store` response headers — they gate on `define( 'DONOTCACHEPAGE', true )`. LSC additionally does not vary its cache by query string, so `/authorize?client_id=X` and `/authorize?client_id=Y` were treated as the same cached URL, potentially serving one OAuth client's consent page (nonce + client_id in the form) to a subsequent request from a different client. New `includes/OAuth/CacheHeaders.php` utility centralizes the three-pronged defense (DONOTCACHEPAGE + `Cache-Control: no-store, no-cache, must-revalidate, private` + `Pragma: no-cache`) and is wired into every OAuth response path: `AuthorizationController::render_consent` / `render_pending_approval` / `render_inline_error` / rate-limit; `TokenController::respond_token_success` / `respond_error` / rate-limit; `ClientRegistrationController` DCR + admin-generate returns. `DiscoveryController.php` intentionally NOT touched — `.well-known/oauth-*` endpoints are meant to be edge-cached (`Cache-Control: public, max-age=3600`).

**New capabilities**

* **CIMD (Client ID Metadata Document) client trust layer** — additive OAuth 2.1 client-trust path alongside RFC 7591 Dynamic Client Registration. Adapted from `wp-media/mcp-oauth` (GPL-3). Publisher-verified clients (Claude bundled: `claude.ai` host, two pinned `client_ids`) can identify themselves with an HTTPS URL as their `client_id`; the server dereferences the URL, validates the document, verifies the publisher against a pinned allowlist, and persists a public + PKCE client in the existing `oauth_clients` table (no schema change — reuses `metadata_fingerprint` column as implicit CIMD-vs-DCR source discriminator). **Gated behind a default-OFF kill switch** — the 0.4.0 → 0.5.0 upgrade is a runtime no-op for the CIMD path until an operator opts in with `add_filter( 'zoctech_ai_connectors_cimd_enabled', '__return_true' )`. Security posture: three-layer SSRF hardening (URL shape → trusted-host allowlist → `wp_safe_remote_get`), 5KB response cap, redirects disabled, `token_endpoint_auth_method='none'` hard-enforced at persist, `hash_equals` byte-match on `client_id` ↔ URL, failures never cached. Feature-006 H4 default `require_admin_approval=ON` kept for CIMD too (Option A, security-first). Trusted-publisher list extendable via `zoctech_ai_connectors_cimd_trusted_publishers` filter. See `docs/plannings/007-cimd-client-trust-layer.md`.
* **Discovery Site Health check** — new `direct` Site Health test at **Tools → Site Health → Status** named "MCP OAuth discovery documents". Loopback-fetches both `.well-known/oauth-*` documents and reports one combined status. Distinguishes the acme-challenge interception fingerprint (bare 404 with no WordPress-originated headers → `critical` — the Trac #37201 wontfix pattern seen on OVH / cPanel-AutoSSL / Plesk / most managed-WP hosts) from ambiguous failures (`recommended`). Adapted from `wp-media/mcp-oauth` (GPL-3). Always on; no configuration required. 5-minute transient cache. Short-circuits to `recommended` when pretty permalinks are disabled.

**Bug fixes — Feature-003 runtime**

* Fixed OAuth-operational admin notices (HTTPS + `DISABLE_WP_CRON` warnings) being suppressed on installs where mcp-manager still owns the OAuth code path. Notices are now wired via `define_admin_hooks()` regardless of runtime-code ownership (previously wired inside `bootstrap_oauth_hooks()` where the probe guard silently suppressed them).
* Fixed `class_exists` FQN reference in `Main::maybe_log_missing_registry()` pointing at a moved class location. Post-refactor FQN drift caught + repaired.
* Fixed `Loader::add_action` component-vs-callback footgun where passing `array( $this, 'method' )` as the component argument fatal-ed at fire time.
* Fixed `ZOCTECH_AI_CONNECTORS_VERSION` constant drift from the plugin-header `Version:` field. Both are now aligned at 0.5.0 with grep-based drift-detection guarded in `specs/004-feature-003-runtime-fixes/tasks.md`.
* Root `.mcp.json` now gitignored (would otherwise commit MCP client credentials).

**Feature 003 — Import AI Connectors + OAuth 2.1 stack from `zoctech-mcp-manager`**

* Relocated ~41 files (Connectors framework, OAuth server, BerlinDB modules, admin tab, JS/CSS, consent template) into this plugin with namespace-only edits. Table names, option keys, cron hook (`zoctech_mcp_manager_oauth_cleanup`), REST namespace (`zoctech-mcp-manager/v1`), and hook action strings all preserved byte-for-byte — zero data migration, zero re-auth for existing Claude/ChatGPT/Grok connections. Ships DORMANT via a `class_exists( '\Zoctech_MCP_Manager\Includes\OAuth\AuthorizationController' )` probe: every OAuth wiring path early-returns while mcp-manager still owns OAuth. When mcp-manager's Feature 039 cleanup PR lands and deletes that class, ownership transfers atomically on the next request — no operator action, no downtime.
* **BC filter bridge** — third-party plugins that still hook the legacy `zoctech_mcp_manager_connector_profiles` filter continue to appear on the AI Connectors tab. Their profiles are cascaded through a new `zoctech_ai_connectors_profiles` filter and merged dedup-by-slug (later contribution wins). Test coverage: 5-case suite in `tests/Unit/ConnectorProfileRegistryTest.php` verifying legacy-only, new-only, both-filters-distinct, same-slug-later-wins, and sort-by-slug-ascending contracts. Legacy filter WILL remain supported indefinitely; new integrations SHOULD prefer `zoctech_ai_connectors_profiles`.
* **New settings tab** on the shared `?page=zoctech-settings` page (priority 30, after mcp-manager's MCP tab). Ships one setting — **"Delete all data on uninstall"** — saved to option `zoctech_aic_uninstall_delete_data` (default 0). The `uninstall.php` reader implements a **dual gate**: the destructive DROP only runs when BOTH the opt-in checkbox is ticked AND mcp-manager has completed its Feature 039 cleanup (probe returns false). This safety gate protects against destroying mcp-manager's still-live OAuth data when an operator opts in ahead of the Feature 039 landing.
* **⚠ Coupled-rollback policy** — once `zoctech-mcp-manager` Feature 039 has landed, this plugin can only be rolled back by also rolling back mcp-manager (both plugins revert together, or neither). Fixes to bugs after Feature 039 are forward-only via hotfix release. See `docs/plannings/003-import-ai-connectors-from-mcp-manager.md` for the coordination rationale.
* Added composer dep `berlindb/core: ^3.0.0` (Jetpack Autoloader deduplicates with mcp-manager's identical declaration). No new PSR-4 map entries — existing `Zoctech_AI_Connectors\\Includes\\` + `Zoctech_AI_Connectors\\Admin\\` roots cover every new sub-folder.

= 0.4.0 =

* Refactor: the AI Connectors landing page (`?page=zoctech-ai-connectors`) moved out of `includes/AdminLandingRenderer.php` (deleted) into a WPBoilerplate-shaped admin surface — `\Zoctech_AI_Connectors\Admin\Main` owns the hook-gated enqueues (`enqueue_styles` + `enqueue_scripts`), and `\Zoctech_AI_Connectors\Admin\Partials\Menu` owns the submenu registration (`main_menu`), the landing-page render (`render`), and the Plugins-screen action link (`plugin_action_links`). Wired from `\Zoctech_AI_Connectors\Includes\Main::define_admin_hooks` via the Loader.
* Added a **Settings** link on this plugin's Plugins-screen row that jumps straight to the AI Connectors landing page (`plugin_action_links` filter, priority 1000).
* Landing hero copy updated to name the three shipped connectors — Claude, ChatGPT, and Grok — up-front instead of only in the About section.
* Added a webpack build pipeline via `@wordpress/scripts`. Landing CSS now lives in `src/scss/admin-landing.scss` and compiles to `build/css/admin-landing.css` + its `.asset.php` sidecar. `admin/Main::enqueue_styles` reads the sidecar for the content-hash version and hook-gates to `zoctech_page_zoctech-ai-connectors` so we don't leak our stylesheet onto every admin page. Missing-build behaviour is graceful: `file_exists` guard silently no-ops instead of fataling.
* Composer PSR-4 map extended with `Zoctech_AI_Connectors\\Admin\\ → admin/` so both new classes autoload.
* Enabled the Freemius support forum surface (`menu.support => true` in `fs_dynamic_init`) — carried forward from an in-tree change that missed the 0.3.0 cut.
* `build/` artifacts (compiled CSS + JS + asset.php sidecars) are now committed so installs work out of the box without requiring `npm install && npm run build`.

= 0.3.0 =

* Added `GrokConnectorProfile` — registers Grok against `zoctech-mcp-manager`'s `zoctech_mcp_manager_connector_profiles` filter with slug `grok`, name, icon, redirect URI whitelist, setup instructions, consent branding, DCR client matcher (matches `grok` / `xai`), and Grok-branded MCP URL setup HTML. **Heads-up:** the redirect URI is a placeholder (`https://grok.com/api/mcp/auth_callback`) pending confirmation from xAI's docs.
* Added `ChatGPTConnectorProfile` — registers ChatGPT against the same filter with slug `chatgpt`, name, icon, setup instructions, consent branding, DCR client matcher (matches `chatgpt` / `openai`), and ChatGPT-branded MCP URL setup HTML. **Heads-up:** the redirect URI is currently the literal placeholder string `TODO_CHATGPT_OAUTH_CALLBACK_URL` — set this to OpenAI's real MCP OAuth callback before shipping to users, or ChatGPT connect attempts will fail the whitelist check.
* Updated `Main::load_hooks` to register all three profiles (Claude, Grok, ChatGPT) when Freemius `can_use_premium_code()` is true and the base plugin's `AbstractConnectorProfile` is loaded.
* Updated the AI Connectors landing page (`?page=zoctech-ai-connectors`) copy to reflect the three shipped profiles.
* Updated `Main::maybe_log_missing_registry` to iterate over all three slugs when emitting the WP_DEBUG diagnostic.
* Enabled the Freemius support forum surface (`menu.support => true` in `fs_dynamic_init`).

= 0.2.6 =

* Fixed: the Freemius Pricing submenu (`?page=zoctech-ai-connectors-pricing`) was landing between "MCP" and "Settings" in the Zoctech sidebar instead of grouped with the other connector-plugin rows. Root cause: `Main::group_freemius_under_connectors_header` used a hardcoded three-slug list (`base`, `-account`, `-contact`) that didn't include `-pricing`. Fix: switched to prefix-match — any `$submenu` entry whose slug is `zoctech-ai-connectors` or starts with `zoctech-ai-connectors-` is now grouped automatically. A preferred-order list controls display order for known suffixes (base → Account → Contact → Pricing → Support → Affiliation → Add-ons); unknown Freemius suffixes get appended at the end so no future Freemius addition falls out of the reorder.

= 0.2.5 =

* Added 30-day free trial to Freemius config (`trial => [days: 30, is_require_payment: false]`). Users can start a trial from the license entry form without providing a payment method. After 30 days the trial expires, `can_use_premium_code()` returns false, and the connector profiles silently deregister — matching the existing premium-gate behavior for unlicensed installs. Trial must also be enabled on the Freemius product dashboard for the "Start Trial" button to appear.

= 0.2.4 =

* Fixed: restored Freemius license activation / opt-in flow on first activation. 0.2.3's `add_submenu_page` ran too late (at `PHP_INT_MAX`, after Freemius' `override_submenu_action`), so Freemius couldn't swap in its license entry form and users had no way to activate a license. `Main::group_freemius_under_connectors_header` was split into `Main::register_landing_page` (hooked at `admin_menu` priority 20 — BEFORE Freemius) and `Main::group_freemius_under_connectors_header` (still at `PHP_INT_MAX`, reorder-only). Post-activation, Freemius stops overriding and our styled landing renders again.

= 0.2.3 =

* Fixed (real fix): first-activation "Sorry, you are not allowed to access this page" at `?page=zoctech-ai-connectors`. The 0.2.1 hookname-binding fix was insufficient — WordPress' `$_registered_pages` check runs BEFORE any hookname action fires, and Freemius' custom-parent code path doesn't call `add_submenu_page` for the base slug (it uses `override_submenu_action` which only overrides existing pages). `Main::group_freemius_under_connectors_header` now calls `add_submenu_page` for slug `zoctech-ai-connectors` with `AdminLandingRenderer::render` as the callback — populates `$_registered_pages` and gives the page a real callback.
* Side effect (bonus): Freemius' first-run anonymous-usage opt-in modal is now suppressed, because our `add_submenu_page` runs after Freemius' `_prepare_admin_menu` and Freemius' opt-in override finds no page to override. Users still reach license activation via the Account submenu row from the landing page. Matches paid-only ecosystem preference.

= 0.2.2 =

* Removed `premium_suffix: 'Paid Plans'` from Freemius `fs_dynamic_init` config. It was appending "(Paid Plans)" to the plugin name in some Freemius-hosted surfaces. Caveat: Freemius' internal default when this key is empty/unset is the literal `(Premium)` — see the header comment in `includes/freemius-init.php`. To fully eliminate any suffix appended anywhere, also clear the corresponding field on the Freemius product dashboard.

= 0.2.1 =

* Fixed: on first activation, Freemius redirected to `?page=claude-connector` which showed "Sorry, you are not allowed to access this page" because Freemius' own add_submenu_page for that slug used an empty callback. Fix: aligned `menu.slug` to `zoctech-ai-connectors` (matching the plugin folder / identifier) and bound `AdminLandingRenderer::render` to the page's hookname via `add_action` in `Main::group_freemius_under_connectors_header`.
* Changed: Freemius URLs now follow the plugin identifier — `admin.php?page=zoctech-ai-connectors`, `-account`, `-contact` (previously `claude-connector`, `-account`, `-contact`).
* The separate `claude-connector-section` submenu row from 0.1.0/0.2.0 is gone — the base page Freemius registers now IS the landing page (via the hookname bind).

= 0.2.0 =

* Fixed: removed root `uninstall.php` — the Freemius deploy API rejects any plugin zip containing a root-level `uninstall.php` (HTTP 400 `uninstall_script`) because it wants to own the uninstall event for its telemetry. The removed file was a WPBoilerplate skeleton with zero cleanup logic (the plugin is stateless — all OAuth state lives in zoctech-mcp-manager), so there is no replacement to write. If cleanup logic is ever needed, wire it via Freemius' `after_uninstall` action or `register_uninstall_hook()` in the main plugin file, NOT a root `uninstall.php`.
* Freemius config: added `premium_suffix: 'Paid Plans'` (display-only suffix after the plugin name in the WP-Admin plugins list) and explicitly set `has_addons: false` for clarity. `has_premium_version` stays `false`, `is_org_compliant` stays `false`, and no `wp_org_gatekeeper` is set — those apply only to the freemium two-build WordPress.org distribution model, which this plugin does not use.

= 0.1.0 =

* Added `ClaudeConnectorProfile` — registers Claude against `zoctech-mcp-manager`'s `zoctech_mcp_manager_connector_profiles` filter with slug `claude`, name, icon, redirect URI whitelist (`https://claude.ai/api/mcp/auth_callback`), setup instructions, and consent branding.
* Added `render_tab_section` for the AI Connectors tab with copy-URL, client credentials (masked-with-reveal via `<input type="password">`), Generate/Regenerate buttons capability-gated to `manage_options`.
* Added activation guard — refuses to activate without `zoctech-mcp-manager` active; declares `Requires Plugins: zoctech-mcp-manager` for WordPress 6.9+ automatic dependency handling.
* Added bundled MIT-licensed generic AI/chat SVG icon (Bootstrap Icons `chat-square-dots`) — no proprietary Anthropic logo shipped.
* Bumped `Requires PHP` to 8.1 (matches the base plugin floor).
* Added first PHPUnit unit test covering `ClaudeConnectorProfile`.
* Added Freemius licensing and auto-updates as an entirely-premium standalone single-build plugin (product `34763`). SDK is bundled via composer (`freemius/wordpress-sdk ^2.0`); no dependency on any other Zoctech plugin providing the SDK.
* Added premium gate: `ClaudeConnectorProfile` is registered against MCP Manager's connector-profile filter only when the Freemius license is active (`can_use_premium_code()`). Unlicensed installs load without error but register no connector.
* Added public action `zoctech_ai_connectors_loaded` fired after Freemius init.
* Wrapped the main plugin bootstrap in the Freemius free/paid swap guard.
* Added a landing-page grouping submenu under the shared Zoctech top-level menu with a self-contained landing page. Freemius Account / Contact rows are repositioned to sit immediately after this row for visual grouping; Freemius' own labels and icons are preserved untouched.

= 0.0.1 =

* Initial import + Feature 001: strip WPBoilerplate scaffolding to `includes/`-only layout.

== Credits ==

Zoctech Pro is based on AcrossAI Pro by AcrossAI, licensed GPL-2.0-or-later. This modified version is distributed under the same licence. Licences are still issued and managed by AcrossAI at https://acrossai.co/accounts/.
