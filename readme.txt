=== DadsFam Login Security ===
Contributors: dadsfam
Tags: login, security, brute force, lockout, limit login attempts
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Stops brute-force attacks with its own self-learning Brain that knows your real people, locks bots out fast and fixes its own setup.

== Description ==

**DadsFam Login Security** protects the most-attacked part of your WordPress site — the login form — without making you read a manual or fiddle with servers.

Most login plugins count wrong passwords and lock out whoever hits the number. That works on bots, and it also locks out your customer who mistyped twice on the same office connection a bot happens to be using. Version 2.0 gives the plugin its own Brain, running entirely on your site, so it can tell the two apart.

= The Brain (free, and it never phones home) =

* **Ask the Brain.** Type a question the way you would ask a person — "is my site safe?", "why can't Sarah sign in?", then "unlock her"; "how many attacks this month?", then "and last month?" — and it answers from your own site's data with the numbers, a small chart and the fix as one button. It forgives typos, understands Afrikaans as well as English, explains every feature, and lives on your dashboard and the WordPress dashboard. Its own language engine runs on your site; nothing is sent to an AI service.
* **Lost phone? One sentence.** "Who is signed in right now?" or "sign Sarah out of every device".
* **A heat-map of when attacks come**, and a diary of everything the Brain did by itself.
* **The Brain's weekly letter** (optional): its plain-English story of the week, emailed every Monday.
* **It learns your real people.** Every correct password teaches it what a real sign-in on your site looks like. Every attempt on a username that does not exist teaches it what a bot looks like. It only learns from facts, never from its own guesses.
* **It checks its own work.** When a real person it had doubted signs in, it notes the mistake; twice in a month and it demands more certainty before it acts.
* **It learns which usernames only bots use.** Once several different addresses try a name nobody on your site has, one try is enough to lock them out — never on a network your people use.
* **It learns from DadsFam AntiSpam.** An address caught spamming your forms is treated with suspicion if it then tries to sign in.
* **It shows which real accounts are being guessed**, and tells the week's story in plain English.
* **A browser that has signed in before is never locked out by its address.** Its typos do not count, even on a shared connection that is being attacked. (After a generous number of misses the normal rules apply again, in case a laptop is stolen.)
* **Obvious bots are locked out on the first try** — but only when it is almost certain and two hard clues agree, like a script with no browser posting straight at the form. A real browser cannot trip it.
* **Every attempt is explained in plain words:** "97% bot: posted straight at the sign-in form without opening it, no language setting."
* **Autopilot.** During an attack it raises the shields (strangers get half the tries and a longer time-out), keeps whole attacking networks away for a day, then three, then a week — and lowers everything again once it is quiet. Networks your people use are never touched.
* **Unlock by email.** A locked-out person can email themselves a one-time unlock link. It only ever goes to the account's own email address.
* **Self-repair.** Every day and after every update it checks its own setup and fixes what is safe to fix — like the Cloudflare setting that lets one bot lock everybody out — then tells you what it did.
* **Remote control.** On WordPress 6.9+ every action is available as a WordPress Ability, so an assistant you trust can check your login security or let someone back in.

= Everything else you get (free) =

* **Smart lockouts** — after too many wrong passwords an address is paused, and repeat offenders get a much longer time-out. Choose Relaxed, Balanced or Strict with one click.
* **Instant lockout for bot usernames** — "admin", "root" and friends lock a bot out on the first try, unless someone on your site really uses that name.
* **Never lock me out** — one click adds your own address to the allow list.
* **Allow and deny lists** — single addresses, ranges and wildcards.
* **Activity log** — every sign-in, wrong password, lockout and block, with the Brain's verdict, search, filters and CSV export.
* **Invisible bot trap and generic error messages** — bots cannot tell whether a username exists.
* **Hardening** — block username discovery, switch off XML-RPC and pingbacks.
* **Email alerts** — when someone is locked out, and (optionally) when a person signs in from a browser and network they have never used.
* **Cloudflare and proxy support** — reads the real visitor address, safely.
* **A recovery switch** — add DFLS_DISABLE_LOCKOUTS to wp-config.php and nobody is locked out until you remove it.

= Privacy =

Everything the Brain knows stays in your WordPress database. Nothing is sent to DadsFam, to an AI company or to any other service — the free plugin makes no outside requests at all.

It stores, per person, the browsers they have signed in with (as a random token matched by a scrambled fingerprint) and the networks they use (as one-way fingerprints that cannot be turned back into addresses). A recognised browser gets one first-party cookie, `dfls_tb`, which only your site can read. The activity log keeps the address, username and browser name of each attempt for 30 days by default. Uninstalling the plugin removes all of it.

= Pro features (DadsFam Login Security Pro add-on) =

Two-factor codes, a smart sign-in check that asks for an email code when a sign-in looks unusual to the Brain, a CAPTCHA, a hidden login address, breached-password checks, country blocking, sessions control and a full audit trail.

= A word about PRO =

Right, let me be straight with you, because I hate being sold to as much as you do.

Everything above is free and it stays free. The lockouts, the allow and deny lists, the activity log, the live dashboard, the email alerts, the bot traps and the hardening — none of those are premium features. Those are the things a login-security plugin should just do, and if I put them behind a paywall I would be taking the mickey.

There is a PRO add-on. It exists because I am a dad in Cape Town, and this is one of the things that puts food on the table at my house. That is the honest reason. Not "unlock your potential", not "supercharge your workflow". Just: if this plugin kept the bots off your login page and you can spare it, PRO helps me keep building.

What PRO adds is the second layer you reach for once the door is already locked — two-factor codes, a CAPTCHA, a hidden login address, breached-password checks, country blocking. That is extra security and convenience. It is not the plugin working properly, because the plugin already works properly.

So if the free one does everything you need, brilliant. Genuinely. Use it, and I hope your activity log stays boring. If you get to the point where a second factor or a hidden login would let you sleep better, PRO is at plugins.dadsfam.co.za.

Either way, thanks for using something I built. — Zak, DadsFam

== Installation ==

1. Upload the plugin through **Plugins → Add New → Upload Plugin**, or search for "DadsFam Login Security".
2. Activate it. Protection starts straight away with safe defaults, and the Brain starts learning from your next sign-in (it also reads your existing activity log if you are updating).
3. Open **Login Security** in the admin menu and click **Never lock me out**.

== Frequently Asked Questions ==

= Does the Brain send my data to an AI company? =

No. It is not a connection to ChatGPT, Claude or anything else. It is a small learning engine written into the plugin, and it runs on your own server. Ask the Brain works the same way: it understands your question with its own language engine and answers from your site's data. Nothing leaves your site.

= Will this lock me out of my own site? =

It is built not to. Add yourself to the allow list with the **Never lock me out** button, and once you have signed in once your browser is recognised and cannot be locked out by its address. If you are ever stuck, use the "Email me an unlock link" link on the lockout message, or add `define( 'DFLS_DISABLE_LOCKOUTS', true );` to wp-config.php, sign in, and remove the line again.

= Can the Brain lock out a real person by mistake? =

It is designed so it cannot. It only acts alone when it is almost certain and at least two hard clues agree — things a real browser in a person's hands does not do, like having no browser name at all. Recognised browsers and the networks your people use are excluded from that entirely.

= Does it work behind Cloudflare or a load balancer? =

Yes. Choose **Cloudflare** or **Another proxy or load balancer** under Settings → Where visitors' addresses come from, and it reads the real visitor address — only when the request really came through your proxy, so the header cannot be faked. Self-repair switches Cloudflare on for you when it detects Cloudflare.

= Is it compatible with WooCommerce login forms? =

Yes. The shop's account page is protected the same way as wp-login.php.

= Will disabling XML-RPC break anything? =

Only apps that still use XML-RPC, such as the old WordPress mobile app or some remote publishing tools. It is off by default.

== Screenshots ==

1. The dashboard: whether your sign-in page is safe, in one sentence, with the Brain on duty.
2. The Brain: what it decided and why, the clues it weighs, the Autopilot and self-repair.
3. The activity log with the Brain's verdict on every attempt.
4. Settings, with the Brain's switches and plain-English explanations.
5. Ask the Brain: plain-English questions, answered from your own site with numbers, a chart and the fix as one button.
6. The Brain on the WordPress dashboard: ask a question without leaving it.

== Changelog ==

= 2.2.0 =
* New: Ask the Brain is on your Login Security dashboard and on the WordPress dashboard too.
* New: it holds a real conversation — forgives typos, understands Afrikaans, remembers what you were talking about ("unlock her", "and last month?").
* New: answers with numbers, the trend and a small chart; the last attack, when attacks come, which usernames bots try, your own IP; plain-English explanations of every feature and how-tos with a button.
* New: "who is signed in right now?" and "sign Sarah out of every device" for lost or stolen phones.
* New: a heat-map of when attacks come, the Brain's diary, and an optional weekly letter by email.

= 2.1.0 =
* New: Ask the Brain. Ask in plain English and it answers from your site's own data, with the fix as one button. It runs on your site; nothing is sent to an AI service.
* New: it checks its own work and demands more certainty after doubting a real person, easing back after a clean month.
* New: it learns which usernames only bots use and locks them out on the first try (never on your people's networks).
* New: it learns from DadsFam AntiSpam, shows which accounts are being guessed, and tells the week's story in plain English.
* Fix: bots stopped by a CAPTCHA were never shown, so an attacked site could look quiet. They are now counted, never as a strike.

= 2.0.0 =
* New: the Brain. The plugin learns, on your site only, who your real people are and how bots behave, and explains every attempt in plain words.
* New: browsers that have signed in before are never locked out by their address, and their typos do not count.
* New: obvious bots are locked out on the first try when the Brain is almost certain and two hard clues agree.
* New: Autopilot raises the shields during attacks and blocks attacking networks for a while, never your people's networks.
* New: unlock by email, self-repair, smarter new-sign-in alerts, WordPress Abilities, and Support and What's new tabs.
* Fix: opening the sign-in page was counted as a wrong password (with "Don't say which part was wrong" on, the default), which could lock real people out. Fixed, the false records are removed on update, and anyone who had signed in successfully before is let back in.

= 1.7.1 =
* Removed the small "Powered by DadsFam" line from the bottom of the lockout and new-login emails. Those emails go to your users, and nothing of ours belongs in them unless you have asked for it.
* Corrected the plugin's homepage link in its header, which pointed at a page that no longer exists.

= 1.7.0 =
* New: find any setting. A search box above the Settings cards filters every switch and field by a word in its label or description, opens the "actual numbers" section when a match is inside it, and says plainly when nothing matches.
* New: the save bar tells you. It lights up the moment something on the page changes and the browser warns before you leave with unsaved changes.
* Readme: added the standing "A word about PRO" note — what stays free, why the optional add-on exists, and what it actually adds — and the line that nothing in the free plugin is disabled, blurred out, time-limited or reduced. Tested up to WordPress 7.1.

= 1.6.1 =
* Fixed: cleared every WordPress.org Plugin Check violation — six request values read without sanitising, a discouraged text-domain call, and a set of table-name and nonce false positives now carry the justification the checker needs. Zero violations.
* Fixed: a CAPTCHA refusal raised by another plugin was counted as a failed password. A visitor turned away by a bot check a few times was then locked out here as well — two plugins compounding one problem. Any error whose code mentions a CAPTCHA is now ignored when counting failed attempts, whichever plugin raised it. Wrong passwords still count exactly as before.

Older versions are listed in changelog.txt.

== Upgrade Notice ==
= 2.2.0 =
Ask the Brain everywhere: on your dashboards, typo-proof, English and Afrikaans, with memory, numbers and charts. Plus a heat-map, a diary and an optional weekly letter.


= 2.1.0 =
Ask the Brain in plain English, a Brain that checks its own work and learns bot usernames by itself, and bots stopped by a CAPTCHA now shown. Everything stays on your site.

= 2.0.0 =
Important fix: simply opening the sign-in page no longer counts as a wrong password. Adds the self-learning Brain, Autopilot, unlock by email and self-repair. Everything stays on your site.

= 1.7.1 =
Review fixes: no DadsFam branding in the emails your users receive, and the plugin homepage link is fixed.

= 1.7.0 =
Find any setting with the new search box, and a save bar that shows when something has changed.
