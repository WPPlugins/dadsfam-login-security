<?php
/**
 * What is new in each version: one hand-written list, read by the What's new
 * screen and by the Brain ("what is new?"). Keep in step with readme.txt.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

/**
 * Release notes.
 */
final class DFLS_Changelog {

	/** The admin page that shows the full list. */
	const PAGE = 'dfls-whats-new';

	/**
	 * Newest first: array( version, date, name, new items, fixed items ).
	 *
	 * @return array
	 */
	public static function versions() {
		return array(
			array(
				'3.2.0',
				__( '28 November 2026', 'dadsfam-login-security' ),
				__( 'The Brain stands guard', 'dadsfam-login-security' ),
				array(
					__( 'Break-in watch. When the right password is used from a browser and a network the person has never used, and something else points at a stranger (someone was guessing that password, the same address was trying other accounts, it got the password wrong like a bot first, or the sign-in looked automated), you get a “Possible break-in” email and a red card on the Dashboard. “That was them” teaches the Brain their new place; “Lock it down” signs them out of every device, emails a new-password link and blocks the address.', 'dadsfam-login-security' ),
					__( 'Until you say it was them, the Brain learns nothing from a sign-in like that, so an intruder can never teach it that their bot was a person. Sign-ins that passed a second check with the Pro add-on are noted and left alone.', 'dadsfam-login-security' ),
					__( 'It learns from your answers: each “that was them” this month makes the watch ask for a little more before it worries.', 'dadsfam-login-security' ),
					__( 'The Brain spots leaked-password lists being worked through: many usernames from many addresses, and how many match real accounts.', 'dadsfam-login-security' ),
					__( '“Did someone get into my account?” now leads with what the break-in watch concluded, and a new “Possible break-ins” ability lets your Plugin Manager hub check it remotely.', 'dadsfam-login-security' ),
					__( 'Login Security has its own animated mark: a shield with a glowing keyhole mind that draws itself in, scans, and thinks faster while the Brain works on an answer. The admin menu has a matching icon, and everything stands still for anyone who has switched off animations.', 'dadsfam-login-security' ),
					__( 'A fresh coat of paint: a slow aurora in the header, a shimmering top edge, glowing active tabs and cards.', 'dadsfam-login-security' ),
					__( 'Faster answers about a person on sites with a big activity log, and the Brain’s own observations are worked out once and reused for two minutes.', 'dadsfam-login-security' ),
				),
				array(
					__( 'In 3.1, “who you meant by a first name” was saved in the same place as the Brain’s learned bot usernames. A daily tidy-up quietly forgot your name picks, saving a pick could trim the list of bot usernames, “Forget what you taught me” also wiped that list, and a bot trying one of those first names as a username could make that sign-in attempt fail with an error. Each now has its own place; your picks are moved over on update.', 'dadsfam-login-security' ),
				),
			),
			array(
				'3.1.1',
				__( '26 October 2026', 'dadsfam-login-security' ),
				__( 'Never in the way of the rest of your admin', 'dadsfam-login-security' ),
				array(),
				array(
					__( 'A short server glitch made one small check inside Login Security fail. That check ran on every admin screen, so for a few minutes every admin page of the site stopped with an error, not only Login Security’s own. Login Security now does nothing at all on admin screens that are not its own, so a problem inside it can no longer affect another plugin’s screens.', 'dadsfam-login-security' ),
					__( 'The Ask the Brain helper and the Login Security box on the WordPress Dashboard now step aside quietly if they ever cannot load. The screen still opens, just without them.', 'dadsfam-login-security' ),
					__( 'Nothing about how sign-ins are protected has changed.', 'dadsfam-login-security' ),
				),
			),
			array(
				'3.1.0',
				__( '6 October 2026', 'dadsfam-login-security' ),
				__( 'The Brain learns from you', 'dadsfam-login-security' ),
				array(
					__( 'Ask about a whole network (“Why is 146.70.255.0/24 trying to sign in?”) and get its story: tries, addresses, accounts targeted, first and last seen, whether the Brain blocked it by itself and why, with Block or Undo.', 'dadsfam-login-security' ),
					__( 'When a first name fits several people and you say which one, it remembers who you meant and does not ask again. The others stay one tap away.', 'dadsfam-login-security' ),
					__( 'It learns from your Undo: each self-made block you undo makes it wait for more tries from more addresses before blocking a slow guesser again, and it tells you so.', 'dadsfam-login-security' ),
				),
				array(),
			),
			array(
				'3.0.1',
				__( '3 October 2026', 'dadsfam-login-security' ),
				__( 'Never mistakes an attacker for the owner', 'dadsfam-login-security' ),
				array(),
				array(
					__( 'Wrong passwords from many rotating addresses were counted as the account owner’s own when the Brain had not seen the owner sign in lately, so it said their password was “not working”. It now needs evidence (an address or browser the person really used) and says plainly that strangers are guessing, with a button to block their network.', 'dadsfam-login-security' ),
					__( '“Device trusted” and “passkey added” now count as proof of the person’s own address.', 'dadsfam-login-security' ),
					__( 'Slow guessing the Brain could not score is now blocked by itself too, but only when spread over six hours or more; tries that look like a person never count.', 'dadsfam-login-security' ),
				),
			),
			array(
				'3.0.0',
				__( '3 October 2026', 'dadsfam-login-security' ),
				__( 'The self-learning Brain', 'dadsfam-login-security' ),
				array(
					__( 'The Brain learns your words. When it does not understand you, it says what it thinks you mean; when you rephrase it or pick one of its guesses, it remembers and understands that wording next time. Ask “What have you learned?” to see it all, and forget it with one tap.', 'dadsfam-login-security' ),
					__( 'It defends by itself against slow guessing: a network working through a real account’s password a few tries a day, too slowly for the usual rules. It tells you what it did, with an Undo button.', 'dadsfam-login-security' ),
					__( 'Ask “How accurate are you?” or “Can I trust you?” for its own track record.', 'dadsfam-login-security' ),
				),
				array(),
			),
			array(
				'2.9.0',
				__( '3 October 2026', 'dadsfam-login-security' ),
				__( 'The Brain notices things', 'dadsfam-login-security' ),
				array(
					__( 'The Brain opens with what it noticed by itself: a real account whose password is being worked through slowly (with a one-tap block when the tries come from one network), people who joined this week and cannot get in, and help you gave that has not worked yet.', 'dadsfam-login-security' ),
					__( 'Ask “What have you noticed?” or “Anything I should know?” any time.', 'dadsfam-login-security' ),
					__( 'After an answer about a person, ask “How do you know?” and the Brain shows its evidence (their sign-ins, which wrong passwords came from them and which from strangers, lock-outs, the two-factor side and your help) and the conclusion it reached.', 'dadsfam-login-security' ),
				),
				array(),
			),
			array(
				'2.8.0',
				__( '3 October 2026', 'dadsfam-login-security' ),
				__( 'The Brain closes the loop', 'dadsfam-login-security' ),
				array(
					__( 'When you help someone from the Brain (a link to choose a new password, letting them back in, clearing a waiting sign-in), it remembers and tells you how it went: “Sorted: you sent them a link 2 hours ago, and Rene signed in 10 minutes later”, or that they have not tried since.', 'dadsfam-login-security' ),
					__( 'A new “Needs a hand” card on the Dashboard shows anyone stuck signing in right now, with the reason, before they have to phone you, and who got sorted since you helped.', 'dadsfam-login-security' ),
					__( '“Ask the Brain” buttons open the Brain with the question already answered.', 'dadsfam-login-security' ),
				),
				array(),
			),
			array(
				'2.7.0',
				__( '3 October 2026', 'dadsfam-login-security' ),
				__( 'The Brain helps one person sign in', 'dadsfam-login-security' ),
				array(
					__( 'Ask “Why can’t Rene sign in?” and the Brain looks at that one person and says, in one plain sentence, what is really going on (locked out, password not working, someone else guessing, account never used, or simply fine) and offers the fix. With Pro it also sees the two-factor side.', 'dadsfam-login-security' ),
					__( 'It finds people the way you ask: first name, surname, username or part of their email. When two people fit, it asks which one.', 'dadsfam-login-security' ),
					__( 'A new button emails someone a link to choose a new password, straight from the answer.', 'dadsfam-login-security' ),
					__( 'Ask “Who is having trouble signing in?” for everyone stuck right now, with the reason for each. Bots guessing passwords are left out.', 'dadsfam-login-security' ),
					__( 'The Sign in button can’t be pressed twice: after the first tap it says “Signing you in…”.', 'dadsfam-login-security' ),
				),
				array(),
			),
			array(
				'2.6.2',
				__( '3 October 2026', 'dadsfam-login-security' ),
				__( 'Usernames stay hidden', 'dadsfam-login-security' ),
				array(),
				array(
					__( 'On sites with normal web addresses, WordPress’s own redirect ran before “Hide the list of usernames”, so /?author=1 led straight to the admin’s author page and showed their username. The protection now runs first.', 'dadsfam-login-security' ),
					__( 'Author pages (their address is the username) now send visitors, and signed-in customers or members who can’t write posts, to the home page. Made-up author addresses do the same, so nothing confirms that a username exists. Authors, editors and admins still see author pages.', 'dadsfam-login-security' ),
					__( 'The user sitemap, which listed every author page, is left out, and comments by registered users no longer carry the username as a hidden label.', 'dadsfam-login-security' ),
				),
			),
			array(
				'2.6.1',
				__( '30 September 2026', 'dadsfam-login-security' ),
				__( 'Says “1 address”, not “1 addresses”', 'dadsfam-login-security' ),
				array(),
				array(
					__( 'When something happened exactly once, the Brain and the screens said “1 addresses in 1 networks”, “signed in 1 times from 1 recognised browsers”, “1 real sign-ins” and “1 lockouts”. Every count now uses the singular for one.', 'dadsfam-login-security' ),
					__( 'The Dashboard tiles switch between “Lockout” and “Lockouts” as their numbers update live, and the lockout page says “Wait 1 minute” when the time-out is one minute.', 'dadsfam-login-security' ),
				),
			),
			array(
				'2.6.0',
				__( '30 September 2026', 'dadsfam-login-security' ),
				__( 'It understands what you mean', 'dadsfam-login-security' ),
				array(
					__( 'The Brain now understands questions by their meaning, not just the words it was taught: “who are the burglars?”, “anyone in the penalty box?” and “give me the rundown” all get the right answer.', 'dadsfam-login-security' ),
					__( 'When it is not sure, it asks “Is it one of these?” and shows the likely questions as buttons, instead of giving up.', 'dadsfam-login-security' ),
					__( 'It all runs on your own site: a thesaurus, example questions and a table of word meanings ship inside the plugin as plain text, and nothing is sent anywhere.', 'dadsfam-login-security' ),
					__( 'Safe by design: understanding by meaning only ever chooses what to show you. Blocking, unlocking or changing a setting still needs the exact words and your click.', 'dadsfam-login-security' ),
				),
				array(
					__( '“Who is …?” and “What did …?” questions without an address or a name were answered with the lockout list. They now get the answer they asked for.', 'dadsfam-login-security' ),
					__( '“Who is on the …?” and “Who is in …?” questions were taken to mean “who is online”.', 'dadsfam-login-security' ),
				),
			),
			array(
				'2.5.0',
				__( '29 September 2026', 'dadsfam-login-security' ),
				__( 'Ask it anything', 'dadsfam-login-security' ),
				array(
					__( 'The Brain understands far more everyday questions — “has anyone tried breaking in?”, “show me the baddies”, “something feels wrong”.', 'dadsfam-login-security' ),
					__( '“I think someone got into my account” gets a real answer: everyone who actually signed in over the last 14 days, and a button that signs you out of your other devices.', 'dadsfam-login-security' ),
					__( 'Ask “do you send my data to OpenAI?”, “what are you?”, “what version is this?” or “what is new?” and it answers plainly.', 'dadsfam-login-security' ),
					__( 'Type “undo” to take back your last settings change, or “forget Sarah’s browsers” after a lost phone.', 'dadsfam-login-security' ),
				),
				array(
					__( 'The typo-fixer rewrote real words — “strong” was read as “strict”, “offline” as “online”, “ever” as “never”. It now leaves real words alone.', 'dadsfam-login-security' ),
					__( 'Questions about two-factor, CAPTCHA, country blocking and password strength now get the right answer about what Pro adds.', 'dadsfam-login-security' ),
					__( 'Very long pasted text is trimmed before the Brain reads it, so it always answers quickly.', 'dadsfam-login-security' ),
				),
			),
			array(
				'2.4.0',
				__( '29 September 2026', 'dadsfam-login-security' ),
				__( 'Locked tight', 'dadsfam-login-security' ),
				array(
					__( 'When strangers from several addresses guess one real account’s password, every further stranger is locked out on the first wrong try. Your own people are never affected.', 'dadsfam-login-security' ),
					__( '“Lost your password?” can no longer flood anyone’s inbox, and it never reveals whether an account exists.', 'dadsfam-login-security' ),
					__( 'Wrong application passwords over the REST API now count toward lockouts.', 'dadsfam-login-security' ),
				),
				array(
					__( 'Many guesses fired at the same moment could slip past the limit. Strikes are now counted in one database step.', 'dadsfam-login-security' ),
					__( 'An IPv6 attacker could hop to a fresh address after each lockout. Lockouts now cover the whole /64 block.', 'dadsfam-login-security' ),
					__( 'The Activity CSV export could carry spreadsheet formulas typed in as usernames.', 'dadsfam-login-security' ),
				),
			),
			array(
				'2.3.0',
				__( '29 September 2026', 'dadsfam-login-security' ),
				__( 'Praat Afrikaans', 'dadsfam-login-security' ),
				array(
					__( 'Ask the Brain in Afrikaans and it answers in Afrikaans — the answers, the buttons, the numbers and the times. Switch language mid-conversation and it follows you.', 'dadsfam-login-security' ),
					__( 'An Undo button after blocking or trusting an address, changing the protection level or flipping a switch from the chat.', 'dadsfam-login-security' ),
					__( 'The Dashboard and Ask the Brain now fit a phone screen: no sideways scrolling, full-width answers.', 'dadsfam-login-security' ),
				),
				array(
					__( 'The lost-phone answer for your own account said “Forget my’s browsers”.', 'dadsfam-login-security' ),
				),
			),
			array(
				'2.2.0',
				__( '29 September 2026', 'dadsfam-login-security' ),
				__( 'The Brain, everywhere', 'dadsfam-login-security' ),
				array(
					__( 'Ask the Brain is now on your Login Security dashboard and in a box on the WordPress dashboard itself — the first thing you see after signing in.', 'dadsfam-login-security' ),
					__( 'It holds a real conversation: it forgives typos, understands Afrikaans as well as English, and remembers what you were talking about — “why can’t Sarah sign in?” then “unlock her”, “how many attacks this month?” then “and last month?”.', 'dadsfam-login-security' ),
					__( 'Answers come with the numbers, the trend against the period before and a small chart: “when was the last attack?”, “when do they attack?”, “which usernames do bots try?”, “what is my IP?”.', 'dadsfam-login-security' ),
					__( 'It explains every feature in plain English (“what is the Autopilot?”) and answers how-to questions with a button to the right screen (“how do I unlock myself?”).', 'dadsfam-login-security' ),
					__( 'Lost phone? Ask “who is signed in right now?” or “sign Sarah out of every device”.', 'dadsfam-login-security' ),
					__( 'A heat-map on the Brain page shows when the attacks come, and the Brain keeps a diary of everything it did by itself.', 'dadsfam-login-security' ),
					__( 'The Brain’s weekly letter: its plain-English story of the week, emailed every Monday. Off until you switch it on.', 'dadsfam-login-security' ),
				),
				array(),
			),
			array(
				'2.1.0',
				__( '29 September 2026', 'dadsfam-login-security' ),
				__( 'Ask the Brain', 'dadsfam-login-security' ),
				array(
					__( 'Ask the Brain: type a question in plain English — “is my site safe?”, “why can’t Sarah sign in?”, “unlock 203.0.113.7”, “make it stricter” — and it answers from what it knows about your site, with the fix as one button. Its own language engine runs on your site; nothing is sent to an AI service.', 'dadsfam-login-security' ),
					__( 'It checks its own work. When a real person it had doubted signs in, it notes the mistake; twice in a month and it demands more certainty before acting, then eases back after a clean month.', 'dadsfam-login-security' ),
					__( 'It works out by itself which usernames only bots use — once several different addresses try a name nobody here has — and locks them out on the first try. Never on a network your people use.', 'dadsfam-login-security' ),
					__( 'It learns from DadsFam AntiSpam: an address caught sending spam to your forms is treated with suspicion if it then tries to sign in.', 'dadsfam-login-security' ),
					__( 'It shows which real accounts are having their passwords guessed. With Pro, the smart sign-in check now also asks for a code when someone signs in straight after a guessing spree on that account.', 'dadsfam-login-security' ),
					__( 'A weekly story in plain English: attacks, bots stopped on the first try, typos forgiven, and whether any real person was locked out.', 'dadsfam-login-security' ),
				),
				array(
					__( 'Bots stopped by a CAPTCHA never showed up here, so a site under attack could look quiet. They are now counted, and never as a strike against anyone.', 'dadsfam-login-security' ),
				),
			),
			array(
				'2.0.0',
				__( '28 September 2026', 'dadsfam-login-security' ),
				__( 'Its own Brain', 'dadsfam-login-security' ),
				array(
					__( 'The Brain: the plugin now learns, on your site and nowhere else, who your real people are and how bots behave — and explains every sign-in attempt in plain words (“97% bot: posted straight at the form without opening it, no language setting”).', 'dadsfam-login-security' ),
					__( 'Recognised browsers: a browser that has signed in before is never locked out by its address again, and its typos do not count against it — so a customer on the same connection as a bot, or a family sharing one line, keeps getting in.', 'dadsfam-login-security' ),
					__( 'Obvious bots are locked out on their first wrong password, but only when the Brain is almost certain and two hard clues agree. Real browsers can never trip it.', 'dadsfam-login-security' ),
					__( 'Autopilot: raises the shields during an attack (strangers get half the tries), keeps attacking networks away for a day, three days, then a week, and lowers everything again once it is quiet. Networks your people use are never touched.', 'dadsfam-login-security' ),
					__( 'Unlock by email: the lockout message now offers an unlock link that goes to the account’s own email address.', 'dadsfam-login-security' ),
					__( 'Self-repair: fixes the Cloudflare and proxy settings that let one bot lock everybody out, rebuilds missing tables, stops the site locking itself out, and says what it did.', 'dadsfam-login-security' ),
					__( 'Smarter new-sign-in emails: only when both the browser and the network are new to that person, not every time a phone changes address.', 'dadsfam-login-security' ),
					__( 'Remote control through WordPress Abilities, a Support tab and this What’s new tab.', 'dadsfam-login-security' ),
				),
				array(
					__( 'Opening the sign-in page was being counted as a wrong password. With “Don’t say which part was wrong” switched on (the default), WordPress’s harmless “the fields are empty” answer was turned into “incorrect password”, so every visit to the page cost a strike — enough on its own to lock a real person out on the Strict setting. Fixed at the source, the phantom records are removed on update, and anyone who signed in successfully and was still locked out is let back in.', 'dadsfam-login-security' ),
				),
			),
			array(
				'1.7.1',
				__( '13 September 2026', 'dadsfam-login-security' ),
				__( 'Review fixes', 'dadsfam-login-security' ),
				array(),
				array(
					__( 'Removed our branding from the emails the plugin sends to your users, and fixed the plugin’s homepage link.', 'dadsfam-login-security' ),
				),
			),
			array(
				'1.7.0',
				__( '10 September 2026', 'dadsfam-login-security' ),
				__( 'Find any setting', 'dadsfam-login-security' ),
				array(
					__( 'A search box that filters every setting, and a save bar that lights up when something has changed.', 'dadsfam-login-security' ),
				),
				array(),
			),
			array(
				'1.6.0',
				__( '1 September 2026', 'dadsfam-login-security' ),
				__( 'New dashboard', 'dadsfam-login-security' ),
				array(
					__( 'The DadsFam dashboard, “Never lock me out”, instant lockout for bot usernames, protection levels, Cloudflare and proxy support, and the DFLS_DISABLE_LOCKOUTS recovery switch.', 'dadsfam-login-security' ),
				),
				array(),
			),
		);
	}
}
