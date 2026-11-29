<?php
/**
 * Ask the Brain — a plain-English assistant built into the plugin.
 *
 * Ask the way you would ask a person — "is my site safe?", "why can't Sarah
 * sign in?", "unlock her", "how many attacks this month?", "and last week?",
 * "what is the Autopilot?", "sign Sarah out of every device" — and it answers
 * from what the plugin itself knows, with the numbers, a small chart where it
 * helps, and the fix as one button.
 *
 * It understands questions with its own small language engine: it works out
 * what you mean from the words you use (English or Afrikaans), forgives typos,
 * picks names, addresses and time spans out of the sentence, and remembers
 * what you were just talking about. Nothing is sent to any AI service; it
 * works on every site, offline.
 *
 * Nothing changes until the administrator presses a button, and every button
 * goes through the same safety checks as the plugin's own screens: it will
 * never block the address you are using, or anything on the allow list.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

/**
 * Understands plain-English questions about sign-in security.
 */
class DFLS_Assistant {

	const NONCE = 'dfls_assistant';

	const PRO_URL = 'https://plugins.dadsfam.co.za/dadsfam-login-security-free-and-pro/';

	/** Answers that can follow on from the last one with a new time span. */
	const FOLLOWS = array( 'attackers', 'people', 'summary', 'count', 'targeted', 'rhythm', 'usernames', 'diary' );

	/** Longest question the Brain reads. Nobody types more, and it keeps every answer fast, whoever is asking. */
	const MAX_QUESTION = 500;

	/** Keyword matches scoring under this are weak enough for the meaning layer to have a say. */
	const WEAK_RULE = 2.6;

	/** Answers that offer to change something: the meaning layer never chooses or overrides these. */
	const ACTS = array( 'block', 'unlock', 'allow', 'signout', 'settings', 'undo', 'letter', 'repair', 'cant', 'chat', 'frustrated' );

	/** Option: who an admin helped from the Brain, and when (for "how did it go?"). */
	const HELPED = 'dfls_brain_helped';

	/** Option: ways the admin taught the Brain to ask things (question => answer). */
	const PHRASES = 'dfls_brain_phrases';

	/** Option: who the admin meant by a first name that fits several people. */
	const NAMES = 'dfls_brain_meant';

	/** The other people a learned first name could have meant, for this one answer. */
	private static $name_alternates = array();

	/** Log rows that are real sign-ins. */
	const SIGNED_IN = array( 'success', 'rescued', 'passkey_login', 'magic_login' );

	/** Log rows that prove the real person was at that address (sign-ins, and what only they can do). */
	const THEM = array( 'success', 'rescued', 'passkey_login', 'magic_login', 'device_trusted', 'passkey_added' );

	/**
	 * Real words that are also everyday slips of a word the Brain knows. Each is fixed
	 * only where the slip is plain: "this weak" is "this week", "a weak password" is not.
	 * word => array( fix, neighbour to check ('prev' or 'next'), pattern the neighbour must match ).
	 */
	const SLIPS = array(
		'weak'   => array( 'week', 'prev', '/^(this|last|next|past|per|every|each|one)$/' ),
		'mouth'  => array( 'month', 'prev', '/^(this|last|next|past|per|every|each|one)$/' ),
		'look'   => array( 'lock', 'next', '/^out$/' ),
		'looked' => array( 'locked', 'next', '/^out$/' ),
	);

	/**
	 * Everyday English words that sit a letter or two away from a word the Brain knows,
	 * so the typo-fixer must leave them alone. Rebuilt by tools/regen_real_words.sh.
	 */
	const REAL_WORDS = 'accounted achieve acres activate activist activists actor actress addressed aligned allen'
		. ' alley allies almighty amounts andrews anger archive artwork assigned attempted attract'
		. ' attracted backed bake bank bankers bargain bark batch bats battery batting bean bearing'
		. ' beating becoming beef beer bees begging beijing bell bend bets betting between beverly bits'
		. ' bitter black blast bless blessed blessing blogs boats boeing bombers bombing bone booking'
		. ' boots bore boss both bout boys bread breathing breeding brewing brian bright brighter bring'
		. ' britain broader broke broker brother brothers buck buddies burn burning business butter buys'
		. ' cafe cake camping cannon carried cast cave ceiling cell chat checked cheek chen chick chuck'
		. ' clause clean cleaned cleaner cleaning cleared clearer clock closing cock coding combine'
		. ' commanded commander commanders comments commons compact company compass compete comprised'
		. ' concealed conceived concerns condemned cone controller converted cooking cooling core'
		. ' correctly cost court cracked creating cried crying cunt currency cutting dairy dancer'
		. ' dancers dave dawn dealing dean decent decides deep deer defines delayed dense descent'
		. ' designed desires despair diagnosis dick dies disk district dock dogs doin dome dong dont'
		. ' dope dose doses dots dozen drain dreaming dressed dresses dressing dried drone drying dying'
		. ' earned earning easiest east eight empathy estates ever exploit faction factory fake fast'
		. ' fastest feeds fees fell fever fight fighter fighters fist fitting flee food fool foot'
		. ' forcing fork form forming founder four freak freaking fred freight fried frog fuels gain'
		. ' games gave gift glowing goes gold gone gore gown grain growing guns guts hack hair hall'
		. ' halls halo happens hatch hate heading healing hear hearing hearted heath heating heck heels'
		. ' held hell here herself history hitting hood horse host immense incoming insecure insight'
		. ' iphone jack jackets jake james jean jeep jews joining keen kirk knew knight knights knocked'
		. ' knot knox lack lacked lake largest latter leading leak lean leaning learning learns least'
		. ' leather leaving lecture left legs lend lens lessons lets letting lick life light lighter'
		. ' lime lisa located locker locking logan logic logo lone looking lose loser loss lots lottery'
		. ' luck lust manager mann manning mark markers marking married mary mask match matter matters'
		. ' meal meat meet meeting meetings megan melt melting members mere mess messing meter mick'
		. ' might mild mission missions mock mode mold mood moon moore moss mount mounting move must'
		. ' named nets newer newport nick none noon nothing nowhere nuclear nuts obsession offline older'
		. ' ongoing opening order outline oven oversight overweight owen pack packed packers parking'
		. ' passion passport past patch pattern pearson peer pension pensions percent persian pick'
		. ' polling popping pork post posting pots pour pouring praying present pressed pressing prevent'
		. ' production projected projection prom prone prosecution protecting protective protects'
		. ' proving putting rack rain ranger rangers reactor reading receipt recognizes register related'
		. ' relates replaced resigned resort resorts resting restrict reverse rick rise rock rocking'
		. ' rust sack sacked sage sake sale same sand save scoring scratch sean season seasons seating'
		. ' seats section sections seed seek seen seizure sell sense sent service services setting'
		. ' settling shallow shave shaw shelf shocked shoe shop shot sick sight sister sisters sitting'
		. ' slam slip slow snow soon sore sorry sour speak speaking spend stake staring stars start'
		. ' starts startup state states statistical statue statute staying stays stiff store storm'
		. ' strange strength striker string strings strong stronger stuff suffers summers suspicion'
		. ' swallow swim taken tale tall tape targets tate tearing teen tend tense tension tensions'
		. ' testing thai than theatre thee theme then these thin thread threads three throat thrust'
		. ' thunder thus tick tide tied tight tightly tile till tire tired toes token toll tone tonight'
		. ' torn tory tour town tracked tracking tractor trading train trained treason treat treating'
		. ' tree trent tries turf turning twitch twitter uber unable unclear unto upcoming upright used'
		. ' uses ussr varying vast verbal very visible visions wake walking walter warming warning watch'
		. ' water wave wealth wealthy wear wearing weather weed well wheat whore witch wonder wonders'
		. ' wood word wore workout worm worn worries worrying worst wright wyoming yell york zone';

	/** Words that never name a person. */
	const STOP = array( 'the', 'and', 'for', 'why', 'who', 'what', 'when', 'where', 'how', 'can', 'cannot', 'not', 'sign', 'signed', 'signing', 'into', 'out', 'back', 'let', 'unlock', 'block', 'ban', 'allow', 'are', 'was', 'were', 'did', 'does', 'this', 'that', 'with', 'from', 'site', 'please', 'locked', 'lock', 'our', 'you', 'your', 'them', 'they', 'him', 'her', 'user', 'users', 'account', 'address', 'happened', 'today', 'yesterday', 'week', 'night', 'last', 'brain', 'autopilot', 'everyone', 'everybody', 'all', 'people', 'safe', 'attack', 'attacks', 'attacking', 'blocked', 'still', 'getting', 'keeps', 'keep', 'help', 'there', 'any', 'have', 'has', 'been', 'show', 'tell', 'give', 'about', 'more', 'less', 'make', 'turn', 'switch', 'off', 'strict', 'stricter', 'relaxed', 'balanced', 'check', 'fix', 'again', 'now', 'right', 'just', 'wrong', 'password', 'passwords', 'trying', 'tried', 'try', 'being', 'should', 'would', 'could', 'will', 'shall', 'done', 'doing', 'get', 'got', 'its', 'it', 'is', 'am', 'an', 'a', 'to', 'of', 'in', 'on', 'at', 'by', 'or', 'if', 'so', 'do', 'be', 'me', 'my', 'i', 'we', 'us', 'many', 'much', 'month', 'every', 'device', 'devices', 'phone', 'lost', 'online', 'time', 'times', 'day', 'days', 'most', 'which', 'many', 'wie', 'wat', 'hoekom', 'waarom', 'hoe', 'kan', 'nie', 'die', 'het', 'van', 'vir', 'en', 'sy', 'hy', 'haar', 'hom', 'dit', 'daardie', 'hierdie', 'vandag', 'gister', 'ons', 'jy', 'jou', 'ek', 'almal', 'nou', 'aan', 'af', 'uit', 'op', 'inteken', 'aanmeld', 'webwerf', 'veilig', 'hoeveel', 'weer', 'elke', 'toestel', 'toestelle', 'daarvoor', 'daarvan', 'vertel', 'meer', 'oral', 'teken', 'laat', 'maak', 'sal', 'moet', 'ook', 'net', 'nog', 'baie', 'hier', 'daar', 'goed', 'kyk', 'sien', 'gee', 'kry', 'wys', 'werk', 'verlede', 'gebeur', 'hulle', 'val', 'aanval', 'aanvalle', 'wanneer', 'waar', 'laaste', 'mense', 'maand', 'dae', 'dag', 'asseblief', 'dankie', 'strenger', 'ontsluit', 'blokkeer', 'uitgesluit', 'ingeteken', 'probeer', 'stuur', 'weeklikse', 'verslag', 'brein', 'foon', 'verloor', 'gesteel', 'gedoen', 'self', 'watter', 'besigste', 'aanlyn' );

	public static function init() {
		add_action( 'wp_ajax_dfls_ask', array( __CLASS__, 'ajax_ask' ) );
		add_action( 'wp_ajax_dfls_do', array( __CLASS__, 'ajax_do' ) );
	}

	/** A question from an Ask the Brain box. */
	public static function ajax_ask() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'text' => __( 'Only administrators can ask the Brain.', 'dadsfam-login-security' ) ), 403 );
		}
		$q   = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		$ctx = isset( $_POST['ctx'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['ctx'] ) ), true ) : array();
		wp_send_json_success( self::answer( $q, is_array( $ctx ) ? $ctx : array() ) );
	}

	/** A button pressed under one of its answers. */
	public static function ajax_do() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'text' => __( 'Only administrators can do that.', 'dadsfam-login-security' ) ), 403 );
		}
		$act    = isset( $_POST['act'] ) ? sanitize_key( wp_unslash( $_POST['act'] ) ) : '';
		$arg    = isset( $_POST['arg'] ) ? sanitize_text_field( wp_unslash( $_POST['arg'] ) ) : '';
		$lang   = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : '';
		$af     = ( 'af' === $lang ) && self::afrikaans( true );
		$before = DFLS_Plugin::settings();
		$res    = self::perform( $act, $arg );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'text' => $res->get_error_message() ) );
		}
		$undo = self::undo_button( $act, $arg, $before );
		$out  = array(
			'text'    => $res,
			'actions' => $undo ? array( $undo ) : array(),
			'suggest' => array( __( 'Is my site safe?', 'dadsfam-login-security' ), __( 'Who is locked out?', 'dadsfam-login-security' ) ),
			'context' => array( 'lang' => $af ? 'af' : 'en' ),
		);
		if ( $af ) {
			self::afrikaans( false );
		}
		wp_send_json_success( $out );
	}

	/* ──────────────────────────────────────────────────────────────────
		Understanding the question
		────────────────────────────────────────────────────────────────── */

	/** @return array intent => phrases that point to it (English and Afrikaans). */
	private static function intents() {
		static $map = null;
		if ( null === $map ) {
			$map = array(
				'help'      => array( 'help', 'hi', 'hiya', 'howzit', 'what can you do', 'what can i ask', 'how does this work', 'what do you do', 'commands', 'hello', 'hey', 'hi there', 'good morning', 'good evening', 'hallo', 'goeie more', 'goeie middag', 'goeienaand', 'wat kan jy doen' ),
				'unlock'    => array( 'unlock', 'let in', 'let back', 'back in', 'unblock', 'lift', 'cannot sign in', 'locked out', 'free up', 'release', 'let them in', 'let him in', 'let her in', 'ontsluit', 'laat in', 'laat hom in', 'laat haar in', 'nie inteken', 'nie inkom', 'uitgesluit' ),
				'why'       => array( 'why', 'reason', 'what happened to', 'what did', 'who is', 'tell me about', 'tell me more', 'hoekom', 'waarom', 'vertel my meer', 'vertel my van' ),
				'block'     => array( 'block', 'ban', 'deny', 'blacklist', 'keep out', 'get rid of', 'blokkeer', 'verban', 'hou uit' ),
				'allow'     => array( 'allow', 'whitelist', 'trust', 'never lock', 'allow list', 'safe list', 'vertrou', 'nooit uitsluit' ),
				'status'    => array( 'safe', 'status', 'under attack', 'how are we', 'how is it going', 'anything wrong', 'threat', 'danger', 'shields', 'protected', 'secure', 'all good', 'getting hacked', 'been hacked', 'being hacked', 'am i hacked', 'feels wrong', 'something wrong', 'is it safe', 'how bad', 'worried', 'worry', 'everything ok', 'everything okay', 'everything alright', 'suspicious', 'concerned', 'veilig', 'onder aanval', 'hoe gaan dit', 'alles reg', 'beskerm' ),
				'attackers' => array( 'who is attacking', 'attackers', 'attacking', 'bots', 'hackers', 'where are the attacks', 'networks', 'coming from', 'botnet', 'breaking in', 'break in', 'break-in', 'trying to get in', 'tried to get in', 'keeps trying', 'keep trying', 'log in as me', 'login as me', 'baddies', 'bad guys', 'who attacked', 'who attacks', 'wie val', 'aanvallers', 'kuberkrakers' ),
				'lockouts'  => array( 'who is locked', 'locked out now', 'lockouts', 'who got locked', 'locked right now', 'currently locked', 'time-out', 'timeout', 'wie is uitgesluit', 'uitsluitings' ),
				'summary'   => array( 'what happened', 'happening', 'going on', 'summary', 'report', 'last night', 'today', 'yesterday', 'this week', 'overnight', 'recap', 'news', 'update me', 'catch me up', 'been attacked', 'any attacks', 'any attempts', 'attack me', 'attacked me', 'get attacked', 'wat het gebeur', 'opsomming', 'verslag', 'gisteraand', 'vandag', 'gister', 'hierdie week', 'nuus' ),
				'people'    => array( 'who signed in', 'sign ins', 'sign-ins', 'people', 'users', 'browsers', 'devices', 'who has been in', 'visitors', 'staff', 'wie het ingeteken', 'wie het aangemeld', 'mense', 'gebruikers' ),
				'settings'  => array( 'strict', 'stricter', 'tighter', 'relaxed', 'looser', 'balanced', 'turn on', 'turn off', 'switch on', 'switch off', 'enable', 'disable', 'protection level', 'settings', 'strenger', 'streng', 'ontspanne', 'skakel aan', 'skakel af', 'aanskakel', 'afskakel', 'instellings' ),
				'repair'    => array( 'fix', 'repair', 'check everything', 'health', 'doctor', 'broken', 'problem', 'not working', 'self repair', 'check yourself', 'diagnose', 'herstel', 'regmaak', 'maak reg', 'kontroleer', 'probleem' ),
				'brain'     => array( 'how smart', 'accuracy', 'accurate', 'learned', 'learnt', 'mistake', 'false alarm', 'what do you know', 'clever', 'hoe slim', 'akkuraat', 'geleer' ),
				'targeted'  => array( 'targeted', 'which accounts', 'guessing', 'which users', 'most attacked', 'being guessed', 'accounts at risk', 'at risk', 'geteiken', 'watter rekeninge' ),
				'count'     => array( 'how many', 'number of', 'count', 'trend', 'compare', 'getting worse', 'getting better', 'statistics', 'stats', 'numbers', 'more or less', 'up or down', 'hoeveel', 'syfers', 'statistiek' ),
				'last'      => array( 'last attack', 'latest attack', 'last attempt', 'most recent', 'when was the last', 'laaste aanval', 'laaste poging' ),
				'rhythm'    => array( 'when do they', 'what time', 'busiest', 'peak', 'quietest', 'which day', 'which hour', 'wanneer val', 'watter tyd', 'besigste' ),
				'myip'      => array( 'my ip', 'my address', 'what is my ip', 'my own address', 'wat is my ip', 'my adres' ),
				'usernames' => array( 'which usernames', 'what usernames', 'usernames', 'user names', 'names do bots', 'gebruikersname' ),
				'online'    => array( 'signed in now', 'online', 'who is in', 'sessions', 'active sessions', 'nou ingeteken', 'aanlyn' ),
				'signout'   => array( 'sign out', 'kick out', 'end session', 'end sessions', 'lost phone', 'lost my phone', 'stolen phone', 'stolen laptop', 'lost laptop', 'every device', 'all devices', 'teken uit', 'meld af', 'foon verloor', 'foon gesteel' ),
				'explain'   => array( 'what is', 'what does', 'what are', 'how does', 'meaning of', 'what do you mean', 'explain', 'wat is', 'wat beteken', 'verduidelik' ),
				'howto'     => array( 'how do i', 'how can i', 'how to', 'where do i', 'where can i', 'show me the log', 'show the log', 'open the log', 'see the log', 'activity log', 'clear the log', 'clear log', 'delete the log', 'delete all logs', 'delete the logs', 'empty the log', 'hoe kan ek', 'hoe doen ek', 'waar kan ek' ),
				'diary'     => array( 'what did you do', 'what have you done', 'by yourself', 'on your own', 'diary', 'what have you been doing', 'wat het jy gedoen', 'self gedoen' ),
				'letter'    => array( 'weekly email', 'weekly report', 'email me', 'send me', 'every monday', 'weekly letter', 'weekly story', 'weeklikse', 'e-pos my' ),
				'undo'      => array( 'undo', 'take that back', 'take it back', 'revert' ),
				'trouble'   => array( 'trouble', 'struggling' ),
			);
		}
		return $map;
	}

	/**
	 * @param string $text Question.
	 * @return string Lower case, plain punctuation, contractions expanded.
	 */
	private static function normalise( $text ) {
		$t = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text ) : strtolower( (string) $text );
		$t = str_replace( array( '’', '‘', '`' ), "'", $t );
		$t = preg_replace( "/\b(can't|cant|can not|couldn't|couldnt|won't|wont)\b/", 'cannot', $t );
		$t = preg_replace( "/\b(isn't|isnt|aren't|arent|doesn't|doesnt|didn't|didnt)\b/", 'not', $t );
		$t = preg_replace( "/\b(what|who|where|how|that|it)'s\b/", '$1 is', $t );
		$t = preg_replace( '/\b(whats)\b/', 'what is', $t );
		$t = preg_replace( '/\b(whos)\b/', 'who is', $t );
		$t = preg_replace( '/\b(log ?out|log-out|sign-out|signout|logged out|log off)\b/', 'sign out', $t );
		$t = preg_replace( '/\b(logged in)\b/', 'signed in', $t );
		$t = preg_replace( '/\b(log ?ins|log-ins|logins|signins)\b/', 'sign ins', $t );
		$t = preg_replace( '/\b(log ?in|log-in|log on|login|logging in|sign on|sign-in|signin)\b/', 'sign in', $t );
		$t = preg_replace( '/\b(e-mail)\b/', 'email', $t );
		$t = preg_replace( '/\b(2fa|2-fa|two-factor)\b/', 'two factor', $t );
		$t = preg_replace( "/[^a-z0-9@.:\/_' -]+/u", ' ', $t );
		return trim( preg_replace( '/\s+/', ' ', $t ) );
	}

	/** @return array Every keyword (4+ letters), for correcting typos. */
	private static function vocabulary() {
		static $v = null;
		if ( null !== $v ) {
			return $v;
		}
		$v             = array();
		$lists         = self::intents();
		$lists['more'] = array( 'attack', 'attacks', 'password', 'passwords', 'yesterday', 'today', 'month', 'week', 'address', 'addresses', 'autopilot', 'brain', 'lockout', 'lockouts', 'browser', 'browsers', 'captcha', 'honeypot', 'recognised', 'recognized', 'everyone', 'everybody', 'network', 'networks', 'username', 'usernames', 'session', 'sessions', 'signed', 'strict', 'relaxed', 'blocked', 'unlocked', 'people', 'weekly', 'email', 'letter', 'factor', 'passkey', 'version', 'account', 'accounts', 'hacked', 'compromised', 'openai', 'chatgpt', 'authenticator', 'country', 'baddies', 'stranger', 'breaking', 'claude', 'gemini', 'copilot' );
		foreach ( $lists as $words ) {
			foreach ( $words as $phrase ) {
				foreach ( explode( ' ', $phrase ) as $w ) {
					if ( strlen( $w ) >= 4 && ! preg_match( '/[^a-z]/', $w ) ) {
						$v[ $w ] = true;
					}
				}
			}
		}
		return $v;
	}

	/**
	 * Everyday English words that sit a letter or two away from a word the Brain
	 * knows. They are never "corrected": "strong" is not "strict", "offline" is not
	 * "online", "ever" is not "never". Checked against the 10,000 most common English
	 * words by the test suite, and rebuilt whenever the Brain learns new words.
	 *
	 * @return array Word => true.
	 */
	private static function real_words() {
		static $w = null;
		if ( null === $w ) {
			$w = array_flip( preg_split( '/\s+/', trim( self::REAL_WORDS ) ) );
		}
		return $w;
	}

	/**
	 * Typo distance where swapping two letters counts as one slip.
	 *
	 * @param string $a   Word.
	 * @param string $b   Word.
	 * @param int    $max Largest distance of interest.
	 * @return int Distance, or $max + 1 when further.
	 */
	private static function close( $a, $b, $max ) {
		$d = levenshtein( $a, $b );
		if ( $d === $max + 1 && strlen( $a ) === strlen( $b ) && strlen( $a ) <= 24 ) {
			$la = strlen( $a );
			$t  = array();
			for ( $i = 0; $i <= $la; $i++ ) {
				$t[ $i ]    = array_fill( 0, $la + 1, 0 );
				$t[ $i ][0] = $i;
			}
			for ( $j = 0; $j <= $la; $j++ ) {
				$t[0][ $j ] = $j;
			}
			for ( $i = 1; $i <= $la; $i++ ) {
				for ( $j = 1; $j <= $la; $j++ ) {
					$t[ $i ][ $j ] = min( $t[ $i - 1 ][ $j ] + 1, $t[ $i ][ $j - 1 ] + 1, $t[ $i - 1 ][ $j - 1 ] + ( $a[ $i - 1 ] === $b[ $j - 1 ] ? 0 : 1 ) );
					if ( $i > 1 && $j > 1 && $a[ $i - 1 ] === $b[ $j - 2 ] && $a[ $i - 2 ] === $b[ $j - 1 ] ) {
						$t[ $i ][ $j ] = min( $t[ $i ][ $j ], $t[ $i - 2 ][ $j - 2 ] + 1 );
					}
				}
			}
			$d = $t[ $la ][ $la ];
		}
		return min( $d, $max + 1 );
	}

	/**
	 * @param string $w Word.
	 * @return bool Within one slip of a keyword.
	 */
	private static function near_vocab( $w ) {
		foreach ( self::vocabulary() as $cand => $unused ) {
			if ( abs( strlen( $cand ) - strlen( $w ) ) <= 1 && self::close( $w, $cand, 1 ) <= 1 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Fix typos in the words it knows: "unlok" → "unlock", "atackers" →
	 * "attackers". Names, numbers and addresses are left alone.
	 *
	 * @param string $q    Normalised question.
	 * @param array  $keep Words never to change (a person's name).
	 * @return string
	 */
	private static function correct( $q, array $keep ) {
		$vocab = self::vocabulary();
		$real  = self::real_words();
		$slips = self::SLIPS;
		$words = explode( ' ', $q );
		$out   = array();
		foreach ( $words as $i => $w ) {
			$len = strlen( $w );
			if ( isset( $slips[ $w ] ) ) {
				$near  = 'next' === $slips[ $w ][1] ? ( isset( $words[ $i + 1 ] ) ? $words[ $i + 1 ] : '' ) : ( $i > 0 ? $words[ $i - 1 ] : '' );
				$out[] = preg_match( $slips[ $w ][2], $near ) ? $slips[ $w ][0] : $w;
				continue;
			}
			if ( $len < 4 || isset( $vocab[ $w ] ) || isset( $keep[ $w ] ) || isset( $real[ $w ] ) || preg_match( '/[^a-z]/', $w ) || in_array( $w, self::STOP, true ) ) {
				$out[] = $w;
				continue;
			}
			$max  = $len >= 7 ? 2 : 1;
			$best = '';
			$bd   = $max + 1;
			foreach ( $vocab as $cand => $unused ) {
				if ( abs( strlen( $cand ) - $len ) > $max ) {
					continue;
				}
				$d = self::close( $w, $cand, $max );
				if ( $d < $bd ) {
					$bd   = $d;
					$best = $cand;
				}
			}
			$out[] = ( '' !== $best && $bd <= $max ) ? $best : $w;
		}
		return implode( ' ', $out );
	}

	/**
	 * Pull addresses, ranges and a time span out of the sentence.
	 *
	 * @param string       $raw  Original question.
	 * @param string       $q    Normalised, corrected question.
	 * @param WP_User|null $user Person named in it.
	 * @return array
	 */
	private static function entities( $raw, $q, $user ) {
		$ips = array();
		if ( preg_match_all( '/(?<![\d.])(?:\d{1,3}\.){3}\d{1,3}(?![\d.])/', $raw, $m ) ) {
			foreach ( $m[0] as $ip ) {
				if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
					$ips[] = $ip;
				}
			}
		}
		if ( preg_match_all( '/(?<![\w:])[0-9a-f]{0,4}(?::[0-9a-f]{0,4}){2,7}(?![\w:])/i', $raw, $m ) ) {
			foreach ( $m[0] as $ip ) {
				if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
					$ips[] = strtolower( $ip );
				}
			}
		}
		$range = '';
		if ( preg_match( '#(?<![\d.])((?:\d{1,3}\.){3}\d{1,3})/(\d{1,2})(?!\d)#', $raw, $m ) && filter_var( $m[1], FILTER_VALIDATE_IP ) && (int) $m[2] >= 8 && (int) $m[2] <= 32 ) {
			$range = $m[1] . '/' . (int) $m[2];
		}
		if ( '' === $range && preg_match( '/(?<![\d.])(\d{1,3}\.\d{1,3}\.\d{1,3})\.(?:x|\*)(?![\w.])/i', $raw, $m ) && filter_var( $m[1] . '.0', FILTER_VALIDATE_IP ) ) {
			$range = $m[1] . '.0/24';
		}
		if ( '' !== $range ) {
			$ips = array_diff( $ips, array( strtok( $range, '/' ) ) ); // The network, not the single address it starts at.
		}
		$days = 7;
		$set  = true;
		if ( preg_match( '/\b(?:last|past|previous|laaste) (\d{1,2}) (?:days?|dae)\b/', $q, $m ) ) {
			$days = max( 1, min( 90, (int) $m[1] ) );
		} elseif ( preg_match( '/\b(today|last 24 hours|past 24 hours|last day|vandag)\b/', $q ) ) {
			$days = 1;
		} elseif ( preg_match( '/\b(last night|overnight|yesterday|gisteraand|gister)\b/', $q ) ) {
			$days = 2;
		} elseif ( preg_match( '/\b(month|30 days|maand)\b/', $q ) ) {
			$days = 30;
		} elseif ( preg_match( '/\b(this year|last year|ever|all time|so far|jaar)\b/', $q ) ) {
			$days = 90;
		} elseif ( ! preg_match( '/\b(week|7 days)\b/', $q ) ) {
			$set = false;
		}
		// "The week before", "the previous month": the window before this one.
		$offset = ( $set && preg_match( '/\b(week|month|maand|days|dae) (before|daarvoor)\b|\b(previous|prior|vorige)\b|\bbefore that\b/', $q ) ) ? $days : 0;
		return array(
			'ips'      => array_values( array_unique( $ips ) ),
			'range'    => $range,
			'user'     => $user,
			'days'     => $days,
			'days_set' => $set,
			'offset'   => $offset,
			'me'       => (bool) preg_match( '/\b(me|myself|my own|my address|my ip|i am|mine|my eie)\b/', $q ) || ( 'af' === self::language( $q, 'en' ) && preg_match( '/\b(my|ek)\b/', $q ) ),
			'all'      => (bool) preg_match( '/\b(everyone|everybody|all of them|all addresses|every one|almal|all)\b/', $q ),
		);
	}

	/**
	 * A person named in the question (username, email or display name),
	 * forgiving one wrong letter.
	 *
	 * @param string $raw Original question.
	 * @param string $q   Normalised question.
	 * @return WP_User|null
	 */
	private static function find_user( $raw, $q ) {
		self::$people_found = array();
		self::$people_word  = '';
		$sets               = array();
		if ( preg_match( '/[\w.+-]+@[\w-]+\.[\w.-]+/', $raw, $m ) ) {
			$u = get_user_by( 'email', $m[0] );
			if ( $u ) {
				return $u;
			}
		}
		$words = array();
		foreach ( preg_split( '/[\s,?!]+/', $q ) as $w ) {
			$w = trim( $w, " .:'\"" );
			$w = preg_replace( "/'s$/", '', $w );
			if ( strlen( $w ) >= 2 && ! in_array( $w, self::STOP, true ) && ! preg_match( '/^[\d.:\/]+$/', $w ) ) {
				$words[] = $w;
			}
		}
		$words = array_slice( array_unique( $words ), 0, 5 );
		foreach ( $words as $w ) {
			$u = get_user_by( 'login', $w );
			if ( ! $u ) {
				$u = get_user_by( 'slug', sanitize_title( $w ) );
			}
			if ( ! $u && strlen( $w ) >= 3 && ! isset( self::vocabulary()[ $w ] ) ) {
				$found = self::people_named( $w );
				if ( 1 === count( $found ) ) {
					$u = $found[0];
				} elseif ( $found ) {
					$u = self::name_pick( $w, $found ); // Who you meant last time, if still one of them.
					if ( ! $u ) {
						$sets[ $w ] = $found;
					}
				}
			}
			if ( $u ) {
				return $u;
			}
		}
		if ( $sets ) {
			// Several people fit a word: let the other words decide ("Rene Swanepoel"), else ask which.
			$ids = null;
			foreach ( $sets as $set ) {
				$these = wp_list_pluck( $set, 'ID' );
				$ids   = null === $ids ? $these : array_values( array_intersect( $ids, $these ) );
			}
			if ( 1 === count( $ids ) ) {
				return get_userdata( (int) $ids[0] );
			}
			self::$people_found = array_slice( reset( $sets ), 0, 5 );
			self::$people_word  = (string) key( $sets );
			return null;
		}
		// One letter off a real person's name ("Sarha" → Sarah).
		$cands = array();
		foreach ( $words as $w ) {
			if ( strlen( $w ) >= 4 && ! isset( self::vocabulary()[ $w ] ) && ! self::near_vocab( $w ) ) {
				$cands[] = $w;
			}
		}
		if ( ! $cands ) {
			return null;
		}
		$people = get_users(
			array(
				'number'  => 300,
				'fields'  => array( 'ID', 'user_login', 'display_name' ),
				'orderby' => 'ID',
			)
		);
		$best   = 0;
		$tie    = false;
		foreach ( $people as $p ) {
			$names = array_merge( array( strtolower( (string) $p->user_login ) ), preg_split( '/\s+/', strtolower( (string) $p->display_name ) ) );
			foreach ( $names as $n ) {
				if ( strlen( $n ) < 4 ) {
					continue;
				}
				foreach ( $cands as $w ) {
					if ( self::close( $w, $n, 1 ) <= 1 ) {
						if ( $best && (int) $p->ID !== $best ) {
							$tie = true;
						}
						$best = (int) $p->ID;
					}
				}
			}
		}
		return ( $best && ! $tie ) ? get_userdata( $best ) : null;
	}

	/**
	 * What the person wants, from the words they used.
	 *
	 * @param string $q    Normalised question.
	 * @param array  $e    Entities.
	 * @return string
	 */
	private static function intent( $q, array $e ) {
		self::$rule_best = 0.0;
		$score           = array();
		foreach ( self::intents() as $intent => $words ) {
			foreach ( $words as $w ) {
				if ( preg_match( '/\b' . preg_quote( $w, '/' ) . '\b/', $q ) ) {
					$score[ $intent ] = ( isset( $score[ $intent ] ) ? $score[ $intent ] : 0 ) + 1 + strlen( $w ) / 6;
				}
			}
		}
		// Sentences that keywords alone miss.
		// "What have you learned?": the ways you taught it, and what it learned by itself.
		if ( preg_match( '/\bwhat (have|did) you (learned?|learnt)\b|\bwhat have i taught you\b|\bwhat did i teach you\b/', $q ) ) {
			$score['learned'] = ( isset( $score['learned'] ) ? $score['learned'] : 0 ) + 7;
		}
		// "How accurate are you?", "can I trust you?": its own track record.
		if ( preg_match( '/\bhow (accurate|reliable) are you\b|\bhow often are you (wrong|right)\b|\bdo you (ever )?make mistakes\b|\bcan i trust you\b|\bare you ever wrong\b|\byour (accuracy|track record)\b/', $q ) ) {
			$score['brain'] = ( isset( $score['brain'] ) ? $score['brain'] : 0 ) + 7;
		}
		// "What have you noticed?", "anything I should know?": the Brain's own observations.
		if ( preg_match( '/\bwhat (have|did) you (notice|noticed|spot|spotted|see|seen|find|found)\b|\banything (i|we) (should|need to) know\b|\bwhat should (i|we) know\b|\banything (important|worrying|to worry about)\b|\bany (concerns|worries)\b/', $q ) ) {
			$score['noticed'] = ( isset( $score['noticed'] ) ? $score['noticed'] : 0 ) + 6;
		}
		// "Is anyone stuck?", "who never finished signing in?": people who need a hand. A pattern,
		// not keywords, so these words never teach the typo-fixer to "correct" hard into hand.
		// Only about other people: "I'm stuck, I can't get in" is the admin's own lock-out.
		if ( ! preg_match( '/\b(i|me|my|myself|ek|my eie)\b/', $q )
			&& ( $e['user'] || preg_match( '/\b(who|anyone|anybody|someone|somebody|people|users|members|customers|clients|breeders|staff|they|them)\b/', $q ) )
			&& preg_match( '/\b(stuck|struggling|trouble|need(s|ing)? (a )?hand|need(s|ing)? help|never finish(ed)?|did not finish|not finished|(having|have|has) problems?|problems? (signing|logging|getting)|(cannot|can not|could not|did not|never) (get|got|getting) in|not getting in)\b/', $q ) ) {
			$score['trouble'] = ( isset( $score['trouble'] ) ? $score['trouble'] : 0 ) + 4
				+ ( preg_match( '/\b(sign|log)(ging|ed)? ?in\b|\blogin\b/', $q ) ? 3 : 0 );
		}
		if ( preg_match( '/\b(sign|kick|throw) (\w+ ){1,2}out\b|\bteken (\S+ ){1,4}uit\b/', $q ) ) {
			$score['signout'] = ( isset( $score['signout'] ) ? $score['signout'] : 0 ) + 3;
		}
		if ( preg_match( '/\b(turn|switch|skakel|sit) (\S+ ){0,3}(on|off|aan|af)\b/', $q ) ) {
			$score['settings'] = ( isset( $score['settings'] ) ? $score['settings'] : 0 ) + 2.5;
		}
		if ( preg_match( '/\blaat (\S+ ){1,3}in\b/', $q ) ) {
			$score['unlock'] = ( isset( $score['unlock'] ) ? $score['unlock'] : 0 ) + 3;
		}
		if ( preg_match( '/\bwho is (signed in|online)\b|\bwho is (on|in)( right now| now| at the moment| here)?\s*$|\b(signed|still) in (right )?now\b/', $q ) ) {
			$score['online'] = ( isset( $score['online'] ) ? $score['online'] : 0 ) + 3;
		}
		// "Did someone get into my account?" — a worried compromise check.
		if ( ( preg_match( '/\b(hacked|compromised|breached)\b/', $q ) && preg_match( '/\b(account|profile|login|me|my)\b/', $q ) )
			|| preg_match( '/\b(someone|somebody|stranger|hacker|they)\b.{0,24}\b(got|get|getting|is|logged|signed|broke|break)\b.{0,16}\b(in|into|account)\b/', $q )
			|| preg_match( '/\b(got|get|getting|logged|signed|broke|break)\b.{0,16}\binto (my )?account\b/', $q )
			|| preg_match( '/\bmy account\b.{0,20}\b(hacked|safe|compromised|breached|broken|stolen)\b/', $q )
			|| preg_match( '/\bunauthori[sz]ed\b|\bsomeone (is|got) in\b|\bhacked my\b|\bbroke into\b/', $q ) ) {
			$score['breach'] = ( isset( $score['breach'] ) ? $score['breach'] : 0 ) + 6;
		}
		// "Are you an AI? Do you send my data to OpenAI? What version is this?" — trust, privacy, version.
		if ( preg_match( '/\b(are|is) (you|this|it)\b.{0,14}\bai\b|\bchat ?gpt\b|\bopen ?ai\b|\bclaude\b|\bgemini\b|\bcopilot\b|\bllm\b|\blanguage model\b|\bartificial intelligence\b|\bwho are you\b|\b(send|sending|sent|share|leak|store|steal)\b.{0,16}\bdata\b|\bphone home\b|\bto the cloud\b|\bmy data\b|\bdo you spy\b/', $q )
			|| preg_match( '/\bwhat version\b|\bwhich version\b|\bversion (is|number|are|of)\b|\bwhat is the version\b/', $q ) ) {
			$score['trust'] = ( isset( $score['trust'] ) ? $score['trust'] : 0 ) + 6;
		}
		// Things it politely cannot do, or that live in PRO.
		if ( preg_match( '/\bcaptcha\b|\bhuman check\b|\bare you human\b/', $q )
			|| preg_match( '/\b(change|reset|new|forgot|forgotten)\b.{0,14}\bpassword\b|\bpassword\b.{0,14}\b(change|reset)\b/', $q )
			|| preg_match( '/\bpasswords?\b.{0,24}\b(strong|stronger|weak|strength|secure|good enough|safe enough)\b|\b(strong|stronger|weak|secure)\b.{0,12}\bpasswords?\b/', $q )
			|| preg_match( '/\bgeo.?block\b|\bby country\b|\bblock\b.{0,16}\b(china|russia|country|countries|nation|region)\b/', $q ) ) {
			$score['cant'] = ( isset( $score['cant'] ) ? $score['cant'] : 0 ) + 6;
		}
		// Two-factor / passkeys are a real Pro feature — use the canonical explanation, not a denial.
		if ( preg_match( '/\btwo.?factor\b|\b2fa\b|\bmfa\b|\bauthenticator\b|\bpasskeys?\b|\botp\b/', $q ) ) {
			$score['explain'] = ( isset( $score['explain'] ) ? $score['explain'] : 0 ) + 6;
		}
		// "What is new?": this version's release notes (not "what is new today?", which is a summary).
		if ( ! $e['days_set'] && preg_match( '/\bwhat is new\b|\bwhat (has )?changed\b|\bnew features?\b|\bchange ?log\b|\blatest (update|version|release)\b|\brelease notes\b/', $q ) ) {
			$score['whatsnew'] = ( isset( $score['whatsnew'] ) ? $score['whatsnew'] : 0 ) + 6;
		}
		// "Forget Sarah's browsers": the lost-phone clean-up, not a list of sign-ins.
		if ( preg_match( '/\bforget\b.{0,30}\b(browsers?|devices?|phones?|laptops?)\b/', $q ) ) {
			$score['signout'] = ( isset( $score['signout'] ) ? $score['signout'] : 0 ) + 3;
		}
		// "Is the Autopilot on?", "is XML-RPC blocked?": the state of one switch.
		if ( preg_match( '/\b(is|are) (the |my )?(\S+ ){0,3}(on|off|enabled|disabled|active|running|working|blocked|switched on|switched off)\b/', $q )
			&& preg_match( '/\bauto ?pilot\b|\bshields?\b|\bunlock links?\b|\brescue\b|\bself ?repair\b|\b(recognised|recognized|trusted) browsers?\b|\bxml ?rpc\b|\bweekly\b|\b(alerts?|emails?)\b|\bbrain\b/', $q ) ) {
			$score['settings'] = ( isset( $score['settings'] ) ? $score['settings'] : 0 ) + 4;
		}
		// "Which addresses are blocked?": the deny list, the Autopilot's networks and the time-outs.
		if ( ! $e['ips'] && '' === $e['range'] && ! isset( $score['settings'] )
			&& preg_match( '/\b(blocked|banned|denied)\b.{0,12}\b(ips?|addresses|networks?|list)\b|\b(ips?|addresses|networks?)\b.{0,16}\b(blocked|banned)\b|\b(what|who|which|anyone|anybody|anything) (is |are |has been |have been |got )?(being )?(blocked|banned)\b|\b(deny|block|ban) ?list\b/', $q ) ) {
			$score['blocked'] = ( isset( $score['blocked'] ) ? $score['blocked'] : 0 ) + 5;
		}
		// "Any suspicious sign-ins?": who actually got in.
		if ( preg_match( '/\bbreak ?ins?\b|\bbroken in(to)?\b|\b(was|were|am|are|is|has|have) (i|we|my site|the site|anyone|someone|somebody|my account)( been)? (hacked|compromised|breached)\b|\b(anyone|somebody|someone) (hacked|compromised)\b|\b(suspicious|strange|unknown|odd|weird)\b.{0,20}\b(sign ins?|devices?)\b|\bsign ins?\b.{0,20}\b(suspicious|strange|odd|weird)\b/', $q ) ) {
			$score['breach'] = ( isset( $score['breach'] ) ? $score['breach'] : 0 ) + 6;
		}
		// "Thanks", "ok", "bye": a friendly word back, not "I did not catch that".
		if ( count( explode( ' ', $q ) ) <= 5 && preg_match( '/^(ok|okay|cool|great|nice|perfect|awesome|brilliant|excellent|lovely|super|got it|noted|sure|alright|fine|good|thanks?|thank (you|u)|thanks a lot|many thanks|cheers|good job|well done|nice one|great job|good work|bye|goodbye|good bye|see you|see ya|later|good night|goodnight)( (so much|a lot|very much|mate|buddy|again))?[ .]*$/', $q ) ) {
			$score['chat'] = ( isset( $score['chat'] ) ? $score['chat'] : 0 ) + 6;
		}
		// "You are useless": own it, and help them say it another way.
		if ( preg_match( '/\b(useless|stupid|dumb|rubbish|pathetic|not helpful|unhelpful|wrong answer|that is wrong|not what i (asked|meant|wanted)|you do not understand|you don.?t understand|makes no sense|that is not right)\b/', $q ) ) {
			$score['frustrated'] = ( isset( $score['frustrated'] ) ? $score['frustrated'] : 0 ) + 6;
		}
		// "Don't lock me out" is "never lock me out"; "lock them out" blocks whoever we were talking about.
		if ( preg_match( '/\b(dont|don.?t|do not)\b.{0,6}\block (me|us)\b/', $q ) ) {
			$score['allow'] = ( isset( $score['allow'] ) ? $score['allow'] : 0 ) + 4;
		}
		if ( preg_match( '/\block (it|them|that one|this one|that address|those|these|the bots?|the attackers?) out\b/', $q ) ) {
			$score['block'] = ( isset( $score['block'] ) ? $score['block'] : 0 ) + 3;
		}
		if ( preg_match( '/\block (him|her) out\b/', $q ) ) {
			$score['cant'] = ( isset( $score['cant'] ) ? $score['cant'] : 0 ) + 6;
		}
		// "Lock Sarah out": lockouts are by address, so say how to keep a person out.
		if ( ! $e['ips'] && '' === $e['range'] && ! preg_match( '/\b(never|dont|don.?t|do not|stop|won.?t)\b.{0,12}\block\b/', $q )
			&& ( ( $e['user'] && preg_match( '/\block (\S+ ){1,2}out\b/', $q ) ) || preg_match( '/\block out (a |this |that |the )?(user|person|account|member)\b|\b(ban|block) (this |that |the )?(user|person|account|member)\b/', $q ) ) ) {
			$score['cant'] = ( isset( $score['cant'] ) ? $score['cant'] : 0 ) + 6;
		}
		if ( empty( $score ) ) {
			if ( $e['ips'] || $e['range'] ) {
				return 'why';
			}
			return $e['user'] ? 'user' : 'unknown';
		}
		if ( isset( $score['explain'] ) ) {
			if ( '' !== self::explain_topic( $q ) ) {
				$score['explain'] += 3;
			} elseif ( ! preg_match( '/\b(explain|verduidelik)\b/', $q ) ) {
				unset( $score['explain'] );
			}
		}
		if ( isset( $score['why'], $score['unlock'] ) ) {
			$score['unlock'] += 1;
		}
		if ( isset( $score['status'], $score['attackers'] ) ) {
			$score['attackers'] += 0.5;
		}
		if ( isset( $score['explain'] ) && ( isset( $score['myip'] ) || isset( $score['last'] ) || isset( $score['rhythm'] ) || isset( $score['count'] ) ) ) {
			unset( $score['explain'] );
		}
		if ( isset( $score['count'] ) ) {
			$score['count'] += 1;
		}
		if ( isset( $score['howto'] ) ) {
			$score['howto'] += 1.5;
		}
		if ( empty( $score ) ) {
			return $e['user'] ? 'user' : ( ( $e['ips'] || $e['range'] ) ? 'why' : 'unknown' );
		}
		$order = array( 'howto', 'signout', 'unlock', 'block', 'allow', 'settings', 'letter', 'online', 'count', 'last', 'rhythm', 'myip', 'usernames', 'lockouts', 'why', 'targeted', 'attackers', 'people', 'diary', 'summary', 'brain', 'repair', 'explain', 'status', 'help' );
		arsort( $score );
		$best            = (float) reset( $score );
		self::$rule_best = $best;
		foreach ( $order as $intent ) {
			if ( isset( $score[ $intent ] ) && abs( (float) $score[ $intent ] - $best ) < 0.01 ) {
				return ( 'why' === $intent && ! $e['ips'] && ! $e['range'] && $e['user'] ) ? 'user' : $intent;
			}
		}
		return (string) key( $score );
	}

	/**
	 * @param mixed $c Context sent back by the browser.
	 * @return array Checked context.
	 */
	private static function clean_ctx( $c ) {
		$c   = is_array( $c ) ? $c : array();
		$out = array(
			'lang'    => ( isset( $c['lang'] ) && 'af' === $c['lang'] ) ? 'af' : 'en',
			'intent'  => '',
			'days'    => 7,
			'ip'      => '',
			'user'    => 0,
			'focus'   => '',
			'miss'    => '',
			'mt'      => 0,
			'offer'   => array(),
			'which'   => '',
			'wt'      => 0,
			'offered' => array(),
		);
		if ( isset( $c['intent'] ) && is_string( $c['intent'] ) && isset( self::intents()[ $c['intent'] ] ) ) {
			$out['intent'] = $c['intent'];
		}
		if ( isset( $c['days'] ) ) {
			$out['days'] = max( 1, min( 90, (int) $c['days'] ) );
		}
		if ( ! empty( $c['ip'] ) && is_string( $c['ip'] ) && filter_var( $c['ip'], FILTER_VALIDATE_IP ) ) {
			$out['ip'] = $c['ip'];
		}
		if ( ! empty( $c['user'] ) && get_userdata( (int) $c['user'] ) ) {
			$out['user'] = (int) $c['user'];
		}
		if ( isset( $c['focus'] ) && in_array( $c['focus'], array( 'ip', 'user' ), true ) ) {
			$out['focus'] = $c['focus'];
		}
		if ( ! empty( $c['miss'] ) && is_string( $c['miss'] ) && ! empty( $c['mt'] ) ) {
			$out['miss']  = self::norm_q( $c['miss'] );
			$out['mt']    = (int) $c['mt'];
			$out['offer'] = isset( $c['offer'] ) && is_array( $c['offer'] ) ? array_values( array_filter( array_map( 'strval', $c['offer'] ), array( __CLASS__, 'learnable' ) ) ) : array();
		}
		if ( ! empty( $c['which'] ) && is_string( $c['which'] ) && ! empty( $c['wt'] ) ) {
			$out['which']   = substr( strtolower( sanitize_text_field( $c['which'] ) ), 0, 40 );
			$out['wt']      = (int) $c['wt'];
			$out['offered'] = isset( $c['offered'] ) && is_array( $c['offered'] ) ? array_map( 'intval', $c['offered'] ) : array();
		}
		return $out;
	}

	/* ──────────────────────────────────────────────────────────────────
		Language: answer in Afrikaans when asked in Afrikaans
		────────────────────────────────────────────────────────────────── */

	/** @var PO|null The Brain's Afrikaans (loaded once). */
	private static $af = null;

	/** How strongly the keyword rules matched the last question (0 when they found nothing). */
	private static $rule_best = 0.0;

	/** People one word could mean, when it fitted more than one ("Rene"). @var WP_User[] */
	private static $people_found = array();

	/** The word that fitted them. @var string */
	private static $people_word = '';

	/** The language of the question being answered ('en' or 'af'). */
	private static $lang_now = 'en';

	/** @var bool Speaking Afrikaans right now. */
	private static $af_on = false;

	/**
	 * @param string $q        Normalised question.
	 * @param string $fallback Language when the words give no clue ("41.13.200.7?").
	 * @return string 'af' or 'en'.
	 */
	private static function language( $q, $fallback ) {
		$af = preg_match_all( '/\b(wie|wat|hoekom|waarom|hoeveel|wanneer|waar|nie|die|het|hierdie|gister|vandag|maand|dae|ek|jy|jou|kan|laat|ontsluit|blokkeer|aanval|aanvalle|aanvallers|inteken|ingeteken|aanmeld|webwerf|veilig|gebeur|uitgesluit|instellings|skakel|verslag|opsomming|mense|gebruikers|gebruikersname|geteiken|rekeninge|laaste|verlede|besigste|tyd|aanlyn|foon|verloor|gesteel|beteken|verduidelik|asseblief|dankie|goeie|hallo|haar|hom|hulle|vir|van|en|sal|moet|ons|almal|nou|hoe|daarvoor|daarvan|toestel|oral|uit|aan|af|maak|strenger|dit|val|probeer|weer|elke|vertel|meer|stuur|weeklikse|brein|teken|watter|gedoen|self)\b/', $q );
		$en = preg_match_all( '/\b(the|what|who|why|how|when|where|are|were|did|does|do|can|cannot|please|show|tell|locked|lock|attack|attacks|attacking|people|sign|signed|her|him|them|this|that|and|you|your|many|much|last|today|yesterday|month|safe|unlock|block|of|to|for|with|from|me|out|it|everyone|email|turn|switch|make)\b/', $q );
		if ( $af > $en ) {
			return 'af';
		}
		return $en > 0 ? 'en' : $fallback;
	}

	/**
	 * Speak Afrikaans for the rest of this request, or stop: the plugin's own
	 * Afrikaans for everything the Brain says, with Afrikaans time spans, day
	 * names and a 24-hour clock.
	 *
	 * @param bool $on Start or stop.
	 * @return bool Whether it is now speaking Afrikaans.
	 */
	private static function afrikaans( $on ) {
		$hooks = array(
			array( 'gettext_dadsfam-login-security', 'af_gettext', 2 ),
			array( 'ngettext_dadsfam-login-security', 'af_ngettext', 4 ),
			array( 'human_time_diff', 'af_since', 2 ),
			array( 'date_i18n', 'af_date', 3 ),
		);
		if ( ! $on ) {
			foreach ( $hooks as $h ) {
				remove_filter( $h[0], array( __CLASS__, $h[1] ), 10 );
			}
			self::$af_on = false;
			return false;
		}
		if ( null === self::$af ) {
			$file = DFLS_DIR . 'languages/dadsfam-login-security-af.po';
			if ( ! is_readable( $file ) ) {
				return false;
			}
			if ( ! class_exists( 'PO' ) ) {
				require_once ABSPATH . WPINC . '/pomo/po.php';
			}
			$po = new PO();
			if ( ! $po->import_from_file( $file ) ) {
				return false;
			}
			self::$af = $po;
		}
		foreach ( $hooks as $h ) {
			add_filter( $h[0], array( __CLASS__, $h[1] ), 10, $h[2] );
		}
		self::$af_on = true;
		return true;
	}

	/**
	 * @param string $translation What WordPress found.
	 * @param string $text        Original.
	 * @return string
	 */
	public static function af_gettext( $translation, $text ) {
		$t = self::$af ? self::$af->translate( $text ) : $text;
		return $t !== $text ? $t : $translation;
	}

	/**
	 * @param string $translation What WordPress found.
	 * @param string $single      Singular.
	 * @param string $plural      Plural.
	 * @param int    $number      Count.
	 * @return string
	 */
	public static function af_ngettext( $translation, $single, $plural, $number ) {
		$t = self::$af ? self::$af->translate_plural( $single, $plural, $number ) : $single;
		return ( $t !== $single && $t !== $plural ) ? $t : $translation;
	}

	/**
	 * Re-tell a sentence the plugin stored in English (the Autopilot's
	 * journal, self-repair notes) in Afrikaans, by recognising which of its
	 * own sentences it was and filling the same values into the Afrikaans.
	 *
	 * @param string $text Stored sentence.
	 * @return string
	 */
	private static function retell( $text ) {
		if ( ! self::$af_on || ! self::$af ) {
			return $text;
		}
		$best = null;
		$most = 11;
		foreach ( self::$af->entries as $entry ) {
			$forms = array( $entry->singular );
			if ( $entry->is_plural ) {
				$forms[] = $entry->plural;
			}
			foreach ( $forms as $i => $form ) {
				$tr = isset( $entry->translations[ $i ] ) ? (string) $entry->translations[ $i ] : '';
				if ( '' === $tr ) {
					continue;
				}
				if ( false === strpos( $form, '%' ) ) {
					if ( $form === $text ) {
						return $tr;
					}
					continue;
				}
				$parts = preg_split( '/(%(?:\d+\$)?[sd])/', $form, -1, PREG_SPLIT_DELIM_CAPTURE );
				$re    = '';
				$lit   = 0;
				$pos   = array();
				$next  = 0;
				foreach ( $parts as $k => $part ) {
					if ( 1 === $k % 2 ) {
						$re   .= '(.+?)';
						$pos[] = preg_match( '/^%(\d+)\$/', $part, $m ) ? (int) $m[1] : ++$next;
					} else {
						$part = str_replace( '%%', '%', $part );
						$lit += strlen( $part );
						$re  .= preg_quote( $part, '/' );
					}
				}
				// The most specific sentence wins; bare shapes like "%1$s. %2$s" never do.
				if ( $lit > $most && preg_match( '/^' . $re . '$/su', $text, $m ) ) {
					$args = array();
					foreach ( $pos as $j => $n ) {
						$args[ $n ] = $m[ $j + 1 ];
					}
					ksort( $args );
					$best = vsprintf( $tr, array_values( $args ) );
					$most = $lit;
				}
			}
		}
		return null !== $best ? $best : $text;
	}

	/**
	 * "5 minute", "2 uur", "3 dae" instead of "5 mins", "2 hours", "3 days".
	 *
	 * @param string $since Formatted by WordPress.
	 * @param int    $diff  Seconds.
	 * @return string
	 */
	public static function af_since( $since, $diff ) {
		$d     = max( 1, (int) $diff );
		$steps = array(
			array( MINUTE_IN_SECONDS, 1, 'sekonde', 'sekondes' ),
			array( HOUR_IN_SECONDS, MINUTE_IN_SECONDS, 'minuut', 'minute' ),
			array( DAY_IN_SECONDS, HOUR_IN_SECONDS, 'uur', 'uur' ),
			array( WEEK_IN_SECONDS, DAY_IN_SECONDS, 'dag', 'dae' ),
			array( MONTH_IN_SECONDS, WEEK_IN_SECONDS, 'week', 'weke' ),
			array( YEAR_IN_SECONDS, MONTH_IN_SECONDS, 'maand', 'maande' ),
			array( PHP_INT_MAX, YEAR_IN_SECONDS, 'jaar', 'jaar' ),
		);
		foreach ( $steps as $st ) {
			if ( $d < $st[0] ) {
				$n = max( 1, (int) round( $d / $st[1] ) );
				return $n . ' ' . ( 1 === $n ? $st[2] : $st[3] );
			}
		}
		return $since;
	}

	/**
	 * Afrikaans day names and a 24-hour clock ("Maandag", "14:00").
	 *
	 * @param string $date      Formatted by WordPress.
	 * @param string $format    Format.
	 * @param int    $timestamp Time.
	 * @return string
	 */
	public static function af_date( $date, $format, $timestamp ) {
		if ( 'ga' === $format ) {
			return gmdate( 'H:00', (int) $timestamp );
		}
		return strtr(
			$date,
			array(
				'Monday'    => 'Maandag',
				'Tuesday'   => 'Dinsdag',
				'Wednesday' => 'Woensdag',
				'Thursday'  => 'Donderdag',
				'Friday'    => 'Vrydag',
				'Saturday'  => 'Saterdag',
				'Sunday'    => 'Sondag',
				'Mon'       => 'Ma',
				'Tue'       => 'Di',
				'Wed'       => 'Wo',
				'Thu'       => 'Do',
				'Fri'       => 'Vr',
				'Sat'       => 'Sa',
				'Sun'       => 'So',
			)
		);
	}

	/* ──────────────────────────────────────────────────────────────────
		Answering
		────────────────────────────────────────────────────────────────── */

	/**
	 * Answer one question.
	 *
	 * @param string $question What was asked ('' for the opening message).
	 * @param array  $ctx      What the conversation was about (from the last answer).
	 * @return array text, actions, suggest, stats, spark, context
	 */
	public static function answer( $question, $ctx = array() ) {
		$ctx      = self::clean_ctx( $ctx );
		$question = self::trim_question( $question );
		$q0       = self::normalise( $question );
		if ( '' === $q0 ) {
			$af = ( 0 === strpos( get_user_locale(), 'af' ) ) && self::afrikaans( true );
			$g  = self::greeting();
			if ( $af ) {
				self::afrikaans( false );
				$g['context'] = array( 'lang' => 'af' );
			}
			return $g;
		}
		$lang           = self::language( $q0, $ctx['lang'] );
		self::$lang_now = $lang;
		$af             = ( 'af' === $lang ) && self::afrikaans( true );
		$r              = self::respond( $question, $q0, $ctx );
		if ( $af ) {
			self::afrikaans( false );
		}
		$r['context']['lang'] = $af ? 'af' : 'en';
		return $r;
	}

	/**
	 * Nobody types a question longer than a few sentences, so anything past that is
	 * trimmed before the Brain reads it: a huge paste, whoever sends it, stays quick.
	 *
	 * @param mixed $question Question as typed or sent.
	 * @return string
	 */
	private static function trim_question( $question ) {
		$question = is_scalar( $question ) ? (string) $question : '';
		if ( strlen( $question ) > self::MAX_QUESTION ) {
			$question = function_exists( 'mb_substr' ) ? mb_substr( $question, 0, self::MAX_QUESTION ) : substr( $question, 0, self::MAX_QUESTION );
		}
		return $question;
	}

	/**
	 * @param string $question Original question.
	 * @param string $q0       Normalised question.
	 * @param array  $ctx      Checked conversation memory.
	 * @return array
	 */
	private static function respond( $question, $q0, array $ctx ) {
		$user = self::find_user( $question, $q0 );
		$keep = array();
		if ( $user ) {
			foreach ( preg_split( '/\s+/', strtolower( $user->user_login . ' ' . $user->display_name ) ) as $w ) {
				$keep[ $w ] = true;
			}
		}
		$q        = self::correct( $q0, $keep );
		$e        = self::entities( $question, $q, $user );
		$intent   = self::intent( $q, $e );
		$followed = false;

		// "And yesterday?", "what about this month?": same question, new span.
		if ( $e['days_set'] && in_array( $ctx['intent'], self::FOLLOWS, true ) && ! in_array( $intent, array( 'unlock', 'block', 'allow', 'settings', 'signout', 'howto', 'count' ), true ) && ( count( explode( ' ', $q ) ) <= 4 || preg_match( '/^(and|what about|how about|en|wat van)\b/', $q ) ) ) {
			$intent   = $ctx['intent'];
			$followed = true;
			// "How many this month?" then "and last month?": the one before.
			if ( $ctx['days'] === $e['days'] && preg_match( '/\b(last|verlede) (week|month|maand)\b|\bvorige\b/', $q ) ) {
				$e['offset'] = $e['days'];
			}
		}
		// Understanding by meaning (English): when the rules found nothing - or only a weak,
		// generic match - and the question names no address or person, look at what the words
		// mean. It only ever picks something to show you; actions still need exact words and a click.
		$understood = '';
		$guess      = array();
		if ( ! $followed && 'af' !== self::$lang_now && ! $e['ips'] && ! $e['user'] && '' === $e['range']
			&& ! ( ( '' !== $ctx['ip'] || $ctx['user'] ) && preg_match( '/\b(him|her|them|they|it|that one|this one|that address|that person)\b/', $q ) )
			&& ( 'unknown' === $intent || 'why' === $intent || ( self::$rule_best < self::WEAK_RULE && ! in_array( $intent, self::ACTS, true ) ) ) ) {
			$m   = DFLS_Meaning::classify( self::meaning_text( $q0, $q ) );
			$top = $m['topics'] ? (string) key( $m['topics'] ) : '';
			if ( $m['about'] && '' !== $top && $m['topics'][ $top ] >= 0.7 && $top !== $intent ) {
				$intent     = $top;
				$understood = 'meaning';
			} elseif ( 'unknown' === $intent && $m['about'] && '' !== $top && $m['topics'][ $top ] >= 0.35 ) {
				$intent     = 'guess';
				$guess      = $m['topics'];
				$understood = 'guess';
			}
		}
		// Words you taught it: a question it once missed, then you rephrased it or picked one of
		// its guesses. It only ever chooses what to show you; actions still need a click.
		$taught = '';
		if ( in_array( $intent, array( 'unknown', 'guess' ), true ) && 'af' !== self::$lang_now && ! $e['ips'] && ! $e['user'] && '' === $e['range'] ) {
			$taught = self::taught_intent( $q0 );
			if ( '' !== $taught ) {
				$intent     = $taught;
				$guess      = array();
				$understood = 'taught';
			}
		}
		// "Unlock her", "block it", "why?": carry on with whoever it was about.
		if ( ! $e['ips'] && ! $e['user'] && '' === $e['range'] && ! $e['all'] ) {
			$pron  = (bool) preg_match( '/\b(him|her|them|they|it|that one|this one|that address|that person|hom|haar|dit|daardie een|hulle|daarvan|daaroor)\b/', $q );
			$needs = in_array( $intent, array( 'unlock', 'block', 'allow', 'why', 'signout' ), true );
			if ( $pron || $needs ) {
				$want_ip = in_array( $intent, array( 'block', 'allow' ), true ) || ( 'ip' === $ctx['focus'] && 'signout' !== $intent );
				if ( $want_ip && '' !== $ctx['ip'] ) {
					$e['ips'] = array( $ctx['ip'] );
				} elseif ( $ctx['user'] ) {
					$e['user'] = get_userdata( $ctx['user'] );
				} elseif ( '' !== $ctx['ip'] && 'signout' !== $intent ) {
					$e['ips'] = array( $ctx['ip'] );
				}
			}
		}
		if ( 'unknown' === $intent ) {
			$intent = $e['user'] ? 'user' : ( $e['ips'] ? 'why' : 'unknown' );
		}
		// A named person with "can't sign in", "stuck", "help", "what happened": the diagnosis
		// answers that. Only a plain "unlock them / let them back in" stays an unlock.
		$plain_unlock = preg_match( '/\b(unlock|unblock|release|let (\S+ ){0,2}(in|back)|ontsluit|deblokkeer|laat (\S+ ){0,3}in)\b/', $q );
		$trouble_talk = preg_match( '/\b(why|cannot|can not|unable|trouble|struggling|stuck|problems?|help|happened|wrong|ok|okay|fine|hoekom|waarom|kan nie|sukkel)\b/', $q );
		if ( $e['user'] && ! $plain_unlock
			&& ( in_array( $intent, array( 'trouble', 'status', 'people', 'summary' ), true ) || ( 'unlock' === $intent && $trouble_talk ) ) ) {
			$intent = 'user';
		}
		// "How do you know?" right after an answer about someone: the evidence behind it.
		if ( ! $e['user'] && ! empty( $ctx['user'] ) && preg_match( '/\bhow (do|did|can) you (know|tell)\b|\bwhy do you (say|think)\b|\bwhat makes you (say|think)\b|\bshow me (the )?(evidence|proof|why)\b|\bprove it\b|\bwhat is that based on\b|\bare you sure\b/', $q ) ) {
			$e['user'] = get_userdata( (int) $ctx['user'] );
			$intent    = $e['user'] ? 'evidence' : $intent;
		}
		// A whole network ("146.70.255.0/24", "146.70.255.x"): its story, not one address's.
		if ( '' !== $e['range'] && 'af' !== self::$lang_now && ! in_array( $intent, self::ACTS, true ) && ! in_array( $intent, array( 'unblock', 'allow', 'block' ), true ) ) {
			$intent = 'network';
		}
		// One word fitted several people ("Rene"): ask which one.
		if ( ! $e['user'] && self::$people_found && in_array( $intent, array( 'why', 'user', 'unlock', 'trouble', 'unknown' ), true ) ) {
			$intent = 'which';
		}

		// "Which Rene?" then "Tell me about Mrs. R Swanepoel": remember who you meant by "Rene".
		if ( $e['user'] && '' !== $ctx['which'] && (int) $ctx['wt'] > time() - 180 && in_array( (int) $e['user']->ID, $ctx['offered'], true ) ) {
			self::learn_name( $ctx['which'], (int) $e['user']->ID );
		}
		// Learn from a miss: within three minutes you picked one of its guesses, or asked again
		// in words that share something with what it missed. Never from addresses or numbers.
		$learned_now = '';
		if ( '' !== $ctx['miss'] && (int) $ctx['mt'] > time() - 180 && '' === $taught && self::learnable( $intent ) && ! preg_match( '/[0-9@]/', $ctx['miss'] ) ) {
			if ( in_array( $intent, $ctx['offer'], true ) || array_intersect( self::words( $ctx['miss'] ), self::words( self::norm_q( $q0 ) ) ) ) {
				self::learn_phrase( $ctx['miss'], $intent );
				$learned_now = $ctx['miss'];
			}
		}
		switch ( $intent ) {
			case 'help':
				$r = self::help();
				break;
			case 'unlock':
				$r = self::unlock( $e, $q );
				break;
			case 'why':
				$r = $e['ips'] ? self::about_ip( $e['ips'][0] ) : ( $e['user'] ? self::about_user( $e['user'] ) : self::lockouts() );
				break;
			case 'user':
				$r = self::about_user( $e['user'] );
				break;
			case 'block':
				$r = self::block( $e );
				break;
			case 'allow':
				$r = self::allow( $e );
				break;
			case 'status':
				$r = self::status( $q );
				break;
			case 'attackers':
				$r = self::attackers( $e['days'] );
				break;
			case 'lockouts':
				$r = self::lockouts();
				break;
			case 'summary':
				$r = $e['offset'] ? self::count_answer( $e['days'], $e['offset'] ) : self::summary( $e['days'] );
				break;
			case 'people':
				$r = self::people( $e['days'] );
				break;
			case 'settings':
				$r = self::settings( $q );
				break;
			case 'repair':
				$r = self::repair();
				break;
			case 'brain':
				$r = self::brain();
				break;
			case 'targeted':
				$r = self::targeted( $e['days'] );
				break;
			case 'count':
				$r = self::count_answer( $e['days'], $e['offset'] );
				break;
			case 'last':
				$r = self::last_attack();
				break;
			case 'rhythm':
				$r = self::rhythm();
				break;
			case 'myip':
				$r = self::myip();
				break;
			case 'usernames':
				$r = self::usernames( $e['days'] );
				break;
			case 'online':
				$r = self::online();
				break;
			case 'signout':
				$r = self::signout( $e, $q );
				break;
			case 'explain':
				$r = self::explain( $q );
				break;
			case 'howto':
				$r = self::howto( $q );
				break;
			case 'diary':
				$r = self::diary( $e['days_set'] ? $e['days'] : 7 );
				break;
			case 'letter':
				$r = self::letter();
				break;
			case 'breach':
				$r = self::breach();
				break;
			case 'trust':
				$r = self::trust( $q );
				break;
			case 'cant':
				$r = self::cant( $q, $e );
				break;
			case 'whatsnew':
				$r = self::whatsnew();
				break;
			case 'undo':
				$r = self::undo_hint();
				break;
			case 'blocked':
				$r = self::blocked();
				break;
			case 'chat':
				$r = self::small_talk( $q );
				break;
			case 'frustrated':
				$r = self::frustrated();
				break;
			case 'guess':
				$r = self::did_you_mean( $guess );
				break;
			case 'learned':
				$r = self::learned();
				break;
			case 'network':
				$r = self::net_answer( $e['range'] );
				break;
			case 'noticed':
				$r = self::noticed();
				break;
			case 'evidence':
				$r = self::evidence( $e['user'] );
				break;
			case 'trouble':
				$r = self::people_in_trouble( 2 );
				break;
			case 'which':
				$r = self::which_person( self::$people_found, self::$people_word );
				break;
			default:
				$r = self::reply( __( 'I did not quite catch that. I know about sign-ins, lockouts, attacks, your people and everything this plugin does. Try one of these:', 'dadsfam-login-security' ), array(), self::starters() );
		}

		if ( self::$name_alternates ) {
			$r['suggest'] = isset( $r['suggest'] ) && is_array( $r['suggest'] ) ? $r['suggest'] : array();
			foreach ( self::$name_alternates as $alt ) {
				/* translators: 1: name, 2: email address. */
				array_unshift( $r['suggest'], sprintf( __( 'Tell me about %1$s (%2$s)', 'dadsfam-login-security' ), $alt->display_name ? $alt->display_name : $alt->user_login, $alt->user_email ) );
			}
			$r['suggest'] = array_slice( array_values( array_unique( $r['suggest'] ) ), 0, 6 );
		}
		if ( '' !== $learned_now ) {
			/* translators: %s: what you asked before. */
			$r['text'] = (string) $r['text'] . "\n" . sprintf( __( 'Got it: next time, “%s” means this.', 'dadsfam-login-security' ), $learned_now );
		}
		// Remember what this was about, for "unlock her", "block it", "and yesterday?".
		$focus = isset( $r['focus'] ) ? $r['focus'] : array();
		unset( $r['focus'] );
		$ip           = isset( $focus['ip'] ) ? (string) $focus['ip'] : ( $e['ips'] ? $e['ips'][0] : $ctx['ip'] );
		$uid          = isset( $focus['user'] ) ? (int) $focus['user'] : ( $e['user'] ? (int) $e['user']->ID : $ctx['user'] );
		$key          = isset( $focus['ip'] ) ? 'ip' : ( isset( $focus['user'] ) ? 'user' : ( $e['ips'] ? 'ip' : ( $e['user'] ? 'user' : $ctx['focus'] ) ) );
		$r['context'] = array(
			'intent' => $intent,
			'days'   => $e['days'],
			'ip'     => $ip,
			'user'   => $uid,
			'focus'  => $key,
		);
		if ( '' !== $understood ) {
			$r['context']['understood'] = $understood;
		}
		if ( 'which' === $intent && self::$people_found ) {
			$r['context']['which']   = strtolower( (string) self::$people_word );
			$r['context']['wt']      = time();
			$r['context']['offered'] = array_map( 'intval', wp_list_pluck( self::$people_found, 'ID' ) );
		}
		// A miss: remember it for one more question, so a rephrase or a picked guess can teach it.
		if ( in_array( $intent, array( 'unknown', 'guess' ), true ) && 'af' !== self::$lang_now && ! preg_match( '/[0-9@]/', (string) $q0 ) ) {
			$r['context']['miss']  = self::norm_q( $q0 );
			$r['context']['mt']    = time();
			$r['context']['offer'] = 'guess' === $intent ? array_slice( array_keys( (array) $guess ), 0, 3 ) : array();
		}
		return $r;
	}

	/** Questions to offer as chips. */
	public static function starters() {
		return array(
			__( 'Is my site safe?', 'dadsfam-login-security' ),
			__( 'How many attacks this month?', 'dadsfam-login-security' ),
			__( 'Who is attacking me?', 'dadsfam-login-security' ),
			__( 'When do they attack?', 'dadsfam-login-security' ),
			__( 'Who is signed in right now?', 'dadsfam-login-security' ),
			__( 'What did you do by yourself?', 'dadsfam-login-security' ),
		);
	}

	/**
	 * @param string $text    Answer.
	 * @param array  $actions Buttons.
	 * @param array  $suggest Follow-up questions.
	 * @param array  $extra   stats, spark, focus.
	 * @return array
	 */
	private static function reply( $text, array $actions = array(), array $suggest = array(), array $extra = array() ) {
		return array_merge(
			array(
				'text'    => $text,
				'actions' => $actions,
				'suggest' => $suggest,
				'stats'   => array(),
				'spark'   => null,
			),
			$extra
		);
	}

	/**
	 * @param string     $label   Button text.
	 * @param string     $act     Action.
	 * @param string|int $arg     Argument.
	 * @param string     $confirm Question to confirm, '' for none.
	 * @param string     $tone    'danger' for a button that undoes someone's access.
	 * @return array
	 */
	private static function button( $label, $act, $arg = '', $confirm = '', $tone = '' ) {
		$b = array(
			'label'   => $label,
			'act'     => $act,
			'arg'     => (string) $arg,
			'confirm' => $confirm,
			'url'     => '',
		);
		if ( 'danger' === $tone ) {
			$b['tone'] = 'danger';
		}
		return $b;
	}

	/**
	 * @param string $label Button text.
	 * @param string $url   Where it goes.
	 * @return array
	 */
	private static function link( $label, $url ) {
		return array(
			'label'   => $label,
			'act'     => '',
			'arg'     => '',
			'confirm' => '',
			'url'     => $url,
		);
	}

	/**
	 * @param string $page Admin page slug.
	 * @param string $frag Anchor.
	 * @return string
	 */
	private static function url( $page, $frag = '' ) {
		return admin_url( 'admin.php?page=' . $page ) . $frag;
	}

	/**
	 * @param string $label Button text when Pro is installed.
	 * @return array Link to Pro's settings, or to Pro when it is not installed.
	 */
	private static function pro_link( $label ) {
		if ( class_exists( 'DFLSP_Admin' ) && defined( 'DFLSP_Admin::SETTINGS_SLUG' ) ) {
			return self::link( $label, self::url( DFLSP_Admin::SETTINGS_SLUG ) );
		}
		return self::link( __( 'See Login Security Pro', 'dadsfam-login-security' ), self::PRO_URL );
	}

	/**
	 * @param string     $label Label.
	 * @param int|string $value Number.
	 * @param string     $tone  good|bad|neutral.
	 * @param string     $trend "+12%".
	 * @return array
	 */
	private static function stat( $label, $value, $tone = 'neutral', $trend = '' ) {
		return array(
			'label' => $label,
			'value' => is_int( $value ) ? number_format_i18n( $value ) : (string) $value,
			'tone'  => $tone,
			'trend' => $trend,
		);
	}

	/**
	 * @param int $now  This period.
	 * @param int $then The period before.
	 * @return string "+12%", "−30%", "new" or "".
	 */
	private static function trend( $now, $then ) {
		if ( $then <= 0 ) {
			return '';
		}
		$p = (int) round( ( $now - $then ) * 100 / $then );
		return 0 === $p ? '±0%' : ( $p > 0 ? '+' : '−' ) . abs( $p ) . '%';
	}

	/**
	 * @param int $now  This period.
	 * @param int $then The period before.
	 * @return string "190%".
	 */
	private static function pct( $now, $then ) {
		return $then > 0 ? number_format_i18n( abs( round( ( $now - $then ) * 100 / $then ) ) ) . '%' : '';
	}

	/**
	 * @param int $days Span.
	 * @return string "week", "month", "5 days".
	 */
	private static function noun( $days ) {
		if ( 1 === $days ) {
			return __( 'day', 'dadsfam-login-security' );
		}
		if ( 7 === $days ) {
			return __( 'week', 'dadsfam-login-security' );
		}
		if ( 30 === $days ) {
			return __( 'month', 'dadsfam-login-security' );
		}
		/* translators: %s: number of days. */
		return sprintf( __( '%s days', 'dadsfam-login-security' ), number_format_i18n( $days ) );
	}

	/**
	 * @param int $days Span.
	 * @return string "This week".
	 */
	private static function span( $days ) {
		if ( 1 === $days ) {
			return __( 'In the last 24 hours', 'dadsfam-login-security' );
		}
		if ( 2 === $days ) {
			return __( 'Since yesterday', 'dadsfam-login-security' );
		}
		if ( 7 === $days ) {
			return __( 'This week', 'dadsfam-login-security' );
		}
		/* translators: %s: number of days. */
		return sprintf( __( 'In the last %s days', 'dadsfam-login-security' ), number_format_i18n( $days ) );
	}

	/**
	 * @param int $days Span.
	 * @return string "the week before".
	 */
	private static function before( $days ) {
		if ( 1 === $days ) {
			return __( 'the day before', 'dadsfam-login-security' );
		}
		if ( 7 === $days ) {
			return __( 'the week before', 'dadsfam-login-security' );
		}
		if ( 30 === $days ) {
			return __( 'the month before', 'dadsfam-login-security' );
		}
		/* translators: %s: number of days. */
		return sprintf( __( 'the %s days before', 'dadsfam-login-security' ), number_format_i18n( $days ) );
	}

	/**
	 * @param string $mysql_time Site-time timestamp.
	 * @return string "5 minutes ago".
	 */
	private static function ago( $mysql_time ) {
		/* translators: %s: time span. */
		return sprintf( __( '%s ago', 'dadsfam-login-security' ), human_time_diff( (int) strtotime( (string) $mysql_time ), (int) strtotime( current_time( 'mysql' ) ) ) );
	}

	/**
	 * @param int $days Days to show.
	 * @return array|null Break-in attempts per day, for a small chart.
	 */
	private static function daily_spark( $days ) {
		$r    = DFLS_Brain::rhythm();
		$vals = array_slice( array_values( $r['daily'] ), -1 * max( 2, min( 30, (int) $days ) ) );
		if ( array_sum( $vals ) < 1 ) {
			return null;
		}
		return array(
			/* translators: %s: number of days. */
			'label'  => sprintf( __( 'Break-in attempts per day, last %s days', 'dadsfam-login-security' ), number_format_i18n( count( $vals ) ) ),
			'values' => array_map( 'intval', $vals ),
		);
	}

	/**
	 * @param array $n DFLS_Brain::numbers().
	 * @return array Four stat chips.
	 */
	private static function week_stats( array $n ) {
		return array(
			self::stat( __( 'Break-in attempts', 'dadsfam-login-security' ), (int) $n['attacks'], $n['attacks'] ? 'bad' : 'good' ),
			self::stat( __( 'Stopped on the first try', 'dadsfam-login-security' ), (int) $n['first_try'], 'good' ),
			self::stat( __( 'Sign-ins by your people', 'dadsfam-login-security' ), (int) $n['ok'], 'good' ),
			self::stat( __( 'Real people locked out', 'dadsfam-login-security' ), (int) $n['locked'], $n['locked'] ? 'bad' : 'good' ),
		);
	}

	private static function greeting() {
		$story   = DFLS_Brain::story( 7 );
		$text    = __( 'Hi! I am the Brain. Ask me anything about who is trying to get into your site — plain English or Afrikaans, typos and all.', 'dadsfam-login-security' ) . "\n" . $story['text'];
		$actions = array();
		$suggest = self::starters();
		// It opens with what it noticed by itself (English only, like the rest of the new parts).
		$seen = 0 === strpos( get_user_locale(), 'af' ) ? array() : self::insights();
		if ( $seen ) {
			$text .= "\n" . __( 'What I noticed:', 'dadsfam-login-security' );
			foreach ( $seen as $n ) {
				$text .= "\n• " . $n['text'];
				if ( ! empty( $n['button'] ) ) {
					$actions[] = $n['button'];
				}
				if ( ! empty( $n['buttons'] ) ) {
					$actions = array_merge( $actions, $n['buttons'] );
				}
				if ( ! empty( $n['ask'] ) ) {
					array_unshift( $suggest, $n['ask'] );
				}
			}
			$suggest = array_slice( array_values( array_unique( $suggest ) ), 0, 6 );
		}
		return self::reply(
			$text,
			$actions,
			$suggest,
			array(
				'stats' => self::week_stats( $story['numbers'] ),
				'spark' => self::daily_spark( 14 ),
			)
		);
	}

	/** The opening message for the small box on the WordPress dashboard. */
	public static function greeting_short() {
		$af    = ( 0 === strpos( get_user_locale(), 'af' ) ) && self::afrikaans( true );
		$story = DFLS_Brain::story( 7 );
		$r     = self::reply( $story['text'], array(), array_slice( self::starters(), 0, 3 ), $af ? array( 'context' => array( 'lang' => 'af' ) ) : array() );
		if ( $af ) {
			self::afrikaans( false );
		}
		return $r;
	}

	private static function help() {
		$lines = array(
			__( 'Ask me the way you would ask a person — I understand English and Afrikaans, forgive typos and remember what we were talking about. For example:', 'dadsfam-login-security' ),
			'• ' . __( '“Is my site safe?”, “How many attacks this month?”, “And last week?”', 'dadsfam-login-security' ),
			'• ' . __( '“Why can’t Sarah sign in?” then “Unlock her”', 'dadsfam-login-security' ),
			'• ' . __( '“When was the last attack?” then “Block it”', 'dadsfam-login-security' ),
			'• ' . __( '“Who is signed in right now?”, “Sarah lost her phone — sign her out everywhere”', 'dadsfam-login-security' ),
			'• ' . __( '“When do they attack?”, “Which usernames do bots try?”', 'dadsfam-login-security' ),
			'• ' . __( '“What is the Autopilot?”, “How do I unlock myself?”', 'dadsfam-login-security' ),
			'• ' . __( '“Make it stricter”, “Email me a report every Monday”, “What did you do by yourself?”', 'dadsfam-login-security' ),
			__( 'I answer from what this plugin knows about your site. Nothing changes until you press a button.', 'dadsfam-login-security' ),
		);
		return self::reply( implode( "\n", $lines ), array(), self::starters() );
	}

	/**
	 * Is the site safe? Worried questions ("should I be worried?") get an answer that
	 * does not start with "yes".
	 *
	 * @param string $q Normalised question.
	 * @return array
	 */
	private static function status( $q = '' ) {
		$plugin = DFLS_Plugin::instance();
		$stats  = $plugin->logger->stats();
		$ap     = DFLS_Autopilot::overview();
		$locks  = $plugin->protection->active_count();
		if ( DFLS_Protection::disabled() ) {
			$lead = __( 'Careful: lockouts are switched off by the DFLS_DISABLE_LOCKOUTS line in wp-config.php, so nobody is being locked out. Remove that line once you are back in.', 'dadsfam-login-security' );
		} elseif ( 2 === $ap['level'] ) {
			$lead = __( 'You are being attacked right now, and it is being handled: the shields are up, so strangers get half the usual tries and a longer time-out. Your own people are not affected.', 'dadsfam-login-security' );
		} elseif ( 1 === $ap['level'] ) {
			$lead = __( 'You are safe, but there is more knocking than usual, so I am keeping a closer eye on it.', 'dadsfam-login-security' );
		} elseif ( preg_match( '/\b(worried|worry|concerned|how bad|suspicious|wrong|danger|dangerous|hacked|hacking|hack|under attack|being attacked|threats?|problem)\b/', $q ) ) {
			$lead = (int) $stats['failed_24h'] > 0
				? __( 'No need to worry: you are safe. Bots are knocking, as they do on every website, and they are being turned away.', 'dadsfam-login-security' )
				: __( 'No need to worry: you are safe, and it is calm.', 'dadsfam-login-security' );
		} elseif ( (int) $stats['failed_24h'] > 0 ) {
			$lead = __( 'Yes, you are safe. Bots are knocking, as they do on every website, and they are being turned away.', 'dadsfam-login-security' );
		} else {
			$lead = __( 'Yes, you are safe. It is calm.', 'dadsfam-login-security' );
		}
		$lines   = array( $lead );
		$actions = array();
		if ( $locks > 0 ) {
			/* translators: %s: number of addresses. */
			$lines[]   = sprintf( _n( '%s address is serving a time-out right now.', '%s addresses are serving a time-out right now.', $locks, 'dadsfam-login-security' ), number_format_i18n( $locks ) );
			$actions[] = self::button( __( 'Let everyone back in', 'dadsfam-login-security' ), 'unlock_all', '', __( 'End every lockout and lift every Autopilot block?', 'dadsfam-login-security' ) );
		}
		if ( ! empty( $ap['bans'] ) ) {
			/* translators: %s: number of networks. */
			$lines[] = sprintf( _n( 'The Autopilot is keeping %s attacking network away.', 'The Autopilot is keeping %s attacking networks away.', count( $ap['bans'] ), 'dadsfam-login-security' ), number_format_i18n( count( $ap['bans'] ) ) );
		}
		return self::reply(
			implode( "\n", $lines ),
			$actions,
			array( __( 'Who is attacking me?', 'dadsfam-login-security' ), __( 'How many attacks this month?', 'dadsfam-login-security' ) ),
			array(
				'stats' => array(
					self::stat( __( 'Wrong passwords, 24h', 'dadsfam-login-security' ), (int) $stats['failed_24h'], $stats['failed_24h'] ? 'bad' : 'good' ),
					self::stat( __( 'Lockouts, 24h', 'dadsfam-login-security' ), (int) $stats['lockouts_24h'], 'neutral' ),
					self::stat( __( 'Sign-ins by your people, 24h', 'dadsfam-login-security' ), (int) $stats['success_24h'], 'good' ),
					self::stat( __( 'Locked out now', 'dadsfam-login-security' ), (int) $locks, $locks ? 'bad' : 'good' ),
				),
			)
		);
	}

	/**
	 * @param int $days Span.
	 */
	private static function summary( $days ) {
		$story = DFLS_Brain::story( $days );
		return self::reply(
			$story['text'],
			array(),
			array( __( 'And the week before?', 'dadsfam-login-security' ), __( 'Who is attacking me?', 'dadsfam-login-security' ), __( 'What did you do by yourself?', 'dadsfam-login-security' ) ),
			array(
				'stats' => self::week_stats( $story['numbers'] ),
				'spark' => $days >= 7 ? self::daily_spark( $days ) : null,
			)
		);
	}

	/**
	 * Numbers and the trend against the period before.
	 *
	 * @param int $days   Span.
	 * @param int $offset 0 for the latest window, $days for the one before it.
	 */
	private static function count_answer( $days, $offset = 0 ) {
		$a     = DFLS_Brain::numbers( $days, $offset );
		$b     = DFLS_Brain::numbers( $days, $offset + $days );
		$lines = array(
			sprintf(
				/* translators: 1: time span, 2: "12 break-in attempts", 3: number stopped on the first try. */
				__( '%1$s: %2$s, and %3$s of them stopped on the very first try.', 'dadsfam-login-security' ),
				$offset ? ucfirst( self::before( $days ) ) : self::span( $days ),
				/* translators: %s: number. */
				sprintf( _n( '%s break-in attempt', '%s break-in attempts', $a['attacks'], 'dadsfam-login-security' ), number_format_i18n( $a['attacks'] ) ),
				number_format_i18n( $a['first_try'] )
			),
		);
		if ( $offset ) {
			$latest = DFLS_Brain::numbers( $days, 0 );
			$tr     = self::trend( $latest['attacks'], $a['attacks'] );
			/* translators: %s: number. */
			$phrase  = sprintf( _n( '%s break-in attempt', '%s break-in attempts', $latest['attacks'], 'dadsfam-login-security' ), number_format_i18n( $latest['attacks'] ) );
			$lines[] = '' !== $tr
				/* translators: 1: number of break-in attempts with its noun, 2: the word week or month, 3: change in percent. */
				? sprintf( __( 'Compare: %1$s in the latest %2$s (%3$s).', 'dadsfam-login-security' ), $phrase, self::noun( $days ), $tr )
				/* translators: 1: number of break-in attempts with its noun, 2: the word week or month. */
				: sprintf( __( 'Compare: %1$s in the latest %2$s.', 'dadsfam-login-security' ), $phrase, self::noun( $days ) );
		} elseif ( 0 === $b['attacks'] && $a['attacks'] > 0 ) {
			/* translators: %s: "the week before". */
			$lines[] = sprintf( __( 'There were none %s.', 'dadsfam-login-security' ), self::before( $days ) );
		} elseif ( $b['attacks'] > 0 ) {
			if ( $a['attacks'] >= $b['attacks'] * 1.2 ) {
				/* translators: 1: "the week before", 2: percent. */
				$lines[] = sprintf( __( 'That is more than %1$s (up %2$s). The Autopilot raises the shields by itself if it spikes.', 'dadsfam-login-security' ), self::before( $days ), self::pct( $a['attacks'], $b['attacks'] ) );
			} elseif ( $a['attacks'] <= $b['attacks'] * 0.8 ) {
				/* translators: 1: "the week before", 2: percent. */
				$lines[] = sprintf( __( 'That is fewer than %1$s (down %2$s).', 'dadsfam-login-security' ), self::before( $days ), self::pct( $a['attacks'], $b['attacks'] ) );
			} else {
				/* translators: %s: "the week before". */
				$lines[] = sprintf( __( 'About the same as %s.', 'dadsfam-login-security' ), self::before( $days ) );
			}
		}
		$lines[] = sprintf(
			/* translators: 1: number of sign-ins with its noun, 2: number of typos with its noun. */
			__( 'Your people signed in %1$s, and I forgave %2$s.', 'dadsfam-login-security' ),
			/* translators: %s: number. */
			sprintf( _n( '%s time', '%s times', $a['ok'], 'dadsfam-login-security' ), number_format_i18n( $a['ok'] ) ),
			/* translators: %s: number. */
			sprintf( _n( '%s typo', '%s typos', $a['forgiven'], 'dadsfam-login-security' ), number_format_i18n( $a['forgiven'] ) )
		);
		$stats = array(
			self::stat( __( 'Break-in attempts', 'dadsfam-login-security' ), (int) $a['attacks'], $a['attacks'] ? 'bad' : 'good', self::trend( $a['attacks'], $b['attacks'] ) ),
			self::stat( __( 'Stopped on the first try', 'dadsfam-login-security' ), (int) $a['first_try'], 'good' ),
			self::stat( __( 'Sign-ins by your people', 'dadsfam-login-security' ), (int) $a['ok'], 'good', self::trend( $a['ok'], $b['ok'] ) ),
			self::stat( __( 'Typos forgiven', 'dadsfam-login-security' ), (int) $a['forgiven'], 'neutral' ),
		);
		if ( $a['captcha'] > 0 ) {
			$stats[] = self::stat( __( 'Stopped by the human check', 'dadsfam-login-security' ), (int) $a['captcha'], 'good' );
		}
		return self::reply(
			implode( "\n", $lines ),
			array(),
			array( __( 'And the month before?', 'dadsfam-login-security' ), __( 'When do they attack?', 'dadsfam-login-security' ), __( 'Who is attacking me?', 'dadsfam-login-security' ) ),
			array(
				'stats' => $stats,
				'spark' => self::daily_spark( $offset ? min( 30, $days * 2 ) : max( 7, $days ) ),
			)
		);
	}

	/**
	 * @param int $days Span.
	 */
	private static function attackers( $days ) {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - ( max( 1, (int) $days ) * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, on request.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ip, COUNT(*) AS c FROM {$wpdb->prefix}dfls_log WHERE status IN ('failed','lockout','blocked') AND label <> 'h' AND ip <> '' AND log_time >= %s GROUP BY ip ORDER BY c DESC LIMIT 400", $since ) );
		if ( empty( $rows ) ) {
			/* translators: %s: time span. */
			return self::reply( sprintf( __( 'Nobody. %s there have been no break-in attempts.', 'dadsfam-login-security' ), self::span( $days ) ), array(), array( __( 'Is my site safe?', 'dadsfam-login-security' ) ) );
		}
		$nets = array();
		foreach ( $rows as $r ) {
			$cidr = DFLS_Autopilot::cidr_of( (string) $r->ip );
			$cidr = '' === $cidr ? (string) $r->ip : $cidr;
			if ( ! isset( $nets[ $cidr ] ) ) {
				$nets[ $cidr ] = array(
					'c'   => 0,
					'ips' => 0,
					'top' => (string) $r->ip,
				);
			}
			$nets[ $cidr ]['c'] += (int) $r->c;
			++$nets[ $cidr ]['ips'];
		}
		uasort(
			$nets,
			function ( $x, $y ) {
				return $y['c'] <=> $x['c'];
			}
		);
		$bans = DFLS_Autopilot::bans();
		/* translators: 1: time span, 2: addresses, 3: networks. */
		$older = __( '%1$s, %2$s addresses in %3$s networks attacked your sign-in page. The busiest:', 'dadsfam-login-security' );
		/* translators: 1: time span, e.g. "This week"; 2: addresses, e.g. "1 address"; 3: networks, e.g. "2 networks". */
		$fresh   = __( '%1$s, %2$s in %3$s attacked your sign-in page. The busiest:', 'dadsfam-login-security' );
		$lines   = array(
			DFLS_Plugin::reads( $fresh, $older, 'attacked your sign-in page' )
				? sprintf( $fresh, self::span( $days ), DFLS_Plugin::count_of( count( $rows ), 'address' ), DFLS_Plugin::count_of( count( $nets ), 'network' ) )
				: sprintf( $older, self::span( $days ), number_format_i18n( count( $rows ) ), number_format_i18n( count( $nets ) ) ),
		);
		$actions = array();
		foreach ( array_slice( $nets, 0, 5, true ) as $cidr => $n ) {
			$state = '';
			if ( isset( $bans[ $cidr ] ) ) {
				/* translators: %s: time left. */
				$state = ' — ' . sprintf( __( 'the Autopilot is holding it back for %s', 'dadsfam-login-security' ), human_time_diff( time(), (int) $bans[ $cidr ]['until'] ) );
			}
			$lines[] = '• ' . sprintf(
				/* translators: 1: network, 2: number of attempts phrase, 3: number of addresses phrase. */
				__( '%1$s: %2$s %3$s', 'dadsfam-login-security' ),
				$cidr,
				/* translators: %s: number. */
				sprintf( _n( '%s attempt', '%s attempts', $n['c'], 'dadsfam-login-security' ), number_format_i18n( $n['c'] ) ),
				/* translators: %s: number. */
				sprintf( _n( 'from %s address', 'from %s addresses', $n['ips'], 'dadsfam-login-security' ), number_format_i18n( $n['ips'] ) )
			) . $state;
			if ( ! isset( $bans[ $cidr ] ) && count( $actions ) < 2 && false !== strpos( $cidr, '/' ) && ! DFLS_Autopilot::never_touch( $cidr ) && DFLS_Brain::net_trust( $n['top'] ) < 1 ) {
				/* translators: %s: network. */
				$actions[] = self::button( sprintf( __( 'Block %s for good', 'dadsfam-login-security' ), $cidr ), 'block_range', $cidr, __( 'Add this whole network to the deny list?', 'dadsfam-login-security' ) );
			}
		}
		$lines[] = __( 'None of these networks is one your own people use.', 'dadsfam-login-security' );
		$top     = reset( $nets );
		return self::reply(
			implode( "\n", $lines ),
			$actions,
			array( __( 'When do they attack?', 'dadsfam-login-security' ), __( 'Which usernames do bots try?', 'dadsfam-login-security' ) ),
			array( 'focus' => array( 'ip' => $top['top'] ) )
		);
	}

	private static function lockouts() {
		$locks = DFLS_Plugin::instance()->protection->active_lockouts();
		if ( empty( $locks ) ) {
			return self::reply( __( 'Nobody is locked out right now.', 'dadsfam-login-security' ), array(), array( __( 'Is my site safe?', 'dadsfam-login-security' ), __( 'What happened this week?', 'dadsfam-login-security' ) ) );
		}
		$lines   = array(
			/* translators: %s: number of addresses. */
			sprintf( _n( '%s address is locked out:', '%s addresses are locked out:', count( $locks ), 'dadsfam-login-security' ), number_format_i18n( count( $locks ) ) ),
		);
		$actions = array();
		foreach ( array_slice( $locks, 0, 6 ) as $r ) {
			$who     = self::last_username( (string) $r->ip );
			$lines[] = '• ' . sprintf(
				/* translators: 1: IP address, 2: username, 3: time left. */
				__( '%1$s (tried “%2$s”) — free again in %3$s', 'dadsfam-login-security' ),
				$r->ip,
				'' !== $who ? $who : '?',
				human_time_diff( (int) strtotime( current_time( 'mysql' ) ), (int) strtotime( (string) $r->locked_until ) )
			);
			if ( count( $actions ) < 2 ) {
				/* translators: %s: IP address. */
				$actions[] = self::button( sprintf( __( 'Let %s back in', 'dadsfam-login-security' ), $r->ip ), 'unlock_ip', (string) $r->ip );
			}
		}
		$actions[] = self::button( __( 'Let everyone back in', 'dadsfam-login-security' ), 'unlock_all', '', __( 'End every lockout and lift every Autopilot block?', 'dadsfam-login-security' ) );
		$first     = reset( $locks );
		return self::reply( implode( "\n", $lines ), $actions, array( __( 'Who is attacking me?', 'dadsfam-login-security' ) ), array( 'focus' => array( 'ip' => (string) $first->ip ) ) );
	}

	/**
	 * @param string $ip Address.
	 * @return string Last username tried from it.
	 */
	private static function last_username( $ip ) {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT username FROM {$wpdb->prefix}dfls_log WHERE ip = %s AND username <> '' ORDER BY id DESC LIMIT 1", $ip ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, on request.
	}

	/**
	 * Everything known about one address.
	 *
	 * @param string $ip Address.
	 */
	private static function about_ip( $ip ) {
		global $wpdb;
		$protection = DFLS_Plugin::instance()->protection;
		$rows       = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}dfls_log WHERE ip = %s ORDER BY id DESC LIMIT 5", $ip ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, on request.
		$lines      = array();
		$actions    = array();
		$mine       = DFLS_Plugin::get_ip() === $ip;
		if ( $mine ) {
			$lines[] = __( 'That is the address you are using right now.', 'dadsfam-login-security' );
		}
		if ( DFLS_Plugin::is_whitelisted( $ip ) ) {
			$lines[] = __( 'It is on your allow list, so it can never be locked out.', 'dadsfam-login-security' );
		} elseif ( DFLS_Plugin::is_blacklisted( $ip ) ) {
			$lines[] = __( 'It is on your deny list, so it is turned away every time.', 'dadsfam-login-security' );
		}
		if ( $protection->is_locked( $ip ) ) {
			/* translators: %s: time left. */
			$lines[]   = sprintf( __( 'It is locked out for another %s.', 'dadsfam-login-security' ), human_time_diff( time(), time() + $protection->remaining( $ip ) ) );
			$actions[] = self::button( __( 'Let it back in', 'dadsfam-login-security' ), 'unlock_ip', $ip );
		}
		$ban = DFLS_Autopilot::banned( $ip );
		if ( $ban ) {
			/* translators: %s: network. */
			$lines[]   = sprintf( __( 'Its network %s is being held back by the Autopilot.', 'dadsfam-login-security' ), $ban['cidr'] );
			$actions[] = self::button( __( 'Lift the network block', 'dadsfam-login-security' ), 'lift_network', (string) $ban['cidr'] );
		}
		$trust = DFLS_Brain::net_trust( $ip );
		if ( 2 === $trust ) {
			$lines[] = __( 'Your own people sign in from this network.', 'dadsfam-login-security' );
		} elseif ( 1 === $trust ) {
			$lines[] = __( 'It belongs to the same provider some of your people use.', 'dadsfam-login-security' );
		}
		if ( DFLS_Brain::is_spam_source( $ip ) ) {
			$lines[] = __( 'DadsFam AntiSpam caught it sending spam to your forms in the last two weeks.', 'dadsfam-login-security' );
		}
		if ( empty( $rows ) ) {
			$lines[] = __( 'It has not tried to sign in here.', 'dadsfam-login-security' );
		} else {
			$lines[] = __( 'What it did lately:', 'dadsfam-login-security' );
			foreach ( $rows as $r ) {
				list( , $badge, $say ) = DFLS_Brain::row_story( $r );
				$lines[]               = '• ' . self::ago( $r->log_time ) . ': ' . ( '' !== $badge ? $badge : $r->status ) . ( $r->username ? ' (' . $r->username . ')' : '' ) . ( '' !== $say ? ' — ' . $say : '' );
			}
		}
		if ( ! $mine && ! DFLS_Plugin::is_whitelisted( $ip ) && ! DFLS_Plugin::is_blacklisted( $ip ) && count( $actions ) < 3 ) {
			/* translators: %s: IP address. */
			$actions[] = self::button( sprintf( __( 'Block %s for good', 'dadsfam-login-security' ), $ip ), 'block_ip', $ip, __( 'Add this address to the deny list?', 'dadsfam-login-security' ) );
			/* translators: %s: IP address. */
			$actions[] = self::button( sprintf( __( 'Never lock %s out', 'dadsfam-login-security' ), $ip ), 'allow_ip', $ip, __( 'Add this address to the allow list? It will never be locked out.', 'dadsfam-login-security' ) );
		}
		return self::reply( implode( "\n", $lines ), array_slice( $actions, 0, 3 ), array( __( 'Who is locked out?', 'dadsfam-login-security' ) ), array( 'focus' => array( 'ip' => $ip ) ) );
	}

	/**
	 * Everything known about one person, leading with why they cannot get in.
	 *
	 * @param WP_User $user Person.
	 */
	private static function about_user( $user ) {
		global $wpdb;
		$name  = $user->display_name ? $user->display_name : $user->user_login;
		$p     = DFLS_Brain::profile( $user->ID );
		$lines = array();
		if ( (int) $p['logins'] > 0 ) {
			/* translators: %s: time span. */
			$ago = $p['last'] ? sprintf( __( '%s ago', 'dadsfam-login-security' ), human_time_diff( (int) $p['last'], time() ) ) : '—';
			/* translators: 1: name, 2: sign-ins, 3: browsers, 4: time ago. */
			$older = __( '%1$s has signed in %2$s times from %3$s recognised browsers, last %4$s.', 'dadsfam-login-security' );
			/* translators: 1: name; 2: how many times, e.g. "1 time"; 3: browsers, e.g. "1 recognised browser"; 4: time ago. */
			$fresh   = __( '%1$s has signed in %2$s from %3$s, last %4$s.', 'dadsfam-login-security' );
			$lines[] = DFLS_Plugin::reads( $fresh, $older, 'has signed in' )
				? sprintf( $fresh, $name, DFLS_Plugin::count_of( $p['logins'], 'time' ), DFLS_Plugin::count_of( count( $p['devices'] ), 'browser' ), $ago )
				: sprintf( $older, $name, number_format_i18n( (int) $p['logins'] ), number_format_i18n( count( $p['devices'] ) ), $ago );
		} else {
			/* translators: %s: name. */
			$lines[] = sprintf( __( 'I have not seen %s sign in yet, so I do not know their browsers.', 'dadsfam-login-security' ), $name );
		}
		$since      = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - DAY_IN_SECONDS );
		$rows       = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, on request.
			$wpdb->prepare(
				"SELECT ip, status, label, score, user_agent, log_time FROM {$wpdb->prefix}dfls_log WHERE ( username = %s OR username = %s ) AND status IN ('failed','lockout','success','blocked') AND log_time >= %s ORDER BY id DESC LIMIT 60",
				$user->user_login,
				$user->user_email,
				$since
			)
		);
		$c          = self::classify( (array) $rows );
		$protection = DFLS_Plugin::instance()->protection;
		$locked     = array();
		foreach ( array_keys( $c['theirs'] ) as $ip ) {
			if ( $protection->is_locked( (string) $ip ) ) {
				$locked[] = (string) $ip;
			}
		}
		$actions = array();
		if ( $locked ) {
			$where = array();
			foreach ( $locked as $ip ) {
				$where[] = $ip . ( isset( $c['ua'][ $ip ] ) ? ' (' . DFLS_Brain::family_label( DFLS_Brain::ua_family( $c['ua'][ $ip ] ) ) . ')' : '' );
			}
			array_unshift(
				$lines,
				sprintf(
					/* translators: 1: name, 2: addresses and browsers, 3: time left. */
					__( '%1$s is locked out at %2$s after too many wrong passwords — free again in %3$s, or let them in now.', 'dadsfam-login-security' ),
					$name,
					implode( ', ', $where ),
					human_time_diff( time(), time() + $protection->remaining( $locked[0] ) )
				)
			);
			/* translators: %s: name. */
			$actions[] = self::button( sprintf( __( 'Let %s back in', 'dadsfam-login-security' ), $name ), 'unlock_user', (string) $user->ID );
		}
		if ( $c['bad'] > 0 ) {
			$lines[] = sprintf(
				/* translators: 1: wrong passwords phrase, 2: number of addresses phrase. */
				__( 'In the last 24 hours this account had %1$s %2$s.', 'dadsfam-login-security' ),
				/* translators: %s: number. */
				sprintf( _n( '%s wrong password', '%s wrong passwords', $c['bad'], 'dadsfam-login-security' ), number_format_i18n( $c['bad'] ) ),
				/* translators: %s: number. */
				sprintf( _n( 'from %s address', 'from %s addresses', count( $c['ips'] ), 'dadsfam-login-security' ), number_format_i18n( count( $c['ips'] ) ) )
			);
			if ( count( $c['strangers'] ) >= 3 ) {
				$lines[] = __( 'Most came from strangers, so someone is guessing this password. Make sure it is a strong one; with Pro you can also switch on two-factor codes.', 'dadsfam-login-security' );
			}
			if ( ! $locked ) {
				$lines[] = __( 'None of the addresses they use is locked out.', 'dadsfam-login-security' );
			}
		} else {
			$lines[] = __( 'Nobody has typed a wrong password for this account in the last 24 hours.', 'dadsfam-login-security' );
		}
		if ( ! empty( $p['devices'] ) ) {
			/* translators: %s: name. */
			$actions[] = self::button( sprintf( __( 'Forget %s’s browsers', 'dadsfam-login-security' ), $name ), 'forget_browsers', (string) $user->ID, __( 'Forget every browser this person has signed in with? Use this if a phone or laptop was lost.', 'dadsfam-login-security' ) );
		}
		// The diagnosis: one plain sentence on top saying what is really going on, then the
		// two-factor facts and fixes Pro adds. These new parts are English only, so an answer
		// in Afrikaans keeps exactly the lines it always had (no English leaks in).
		if ( 'af' !== self::$lang_now ) {
			$story = self::story( $user, $p, $locked );
			if ( '' !== $story['verdict'] ) {
				array_unshift( $lines, $story['verdict'] );
			}
			// Closing the loop: how it went after you last helped them. A help that did not work
			// always shows; "Sorted" only while nothing is wrong now. The lock-out or verdict leads.
			$helped = self::help_outcome( $user );
			if ( $helped && ( ! $helped['sorted'] || ( ! $locked && empty( $story['trouble'] ) ) ) ) {
				array_splice( $lines, min( 1, count( $lines ) ), 0, array( $helped['line'] ) );
			}
			$lines   = array_merge( $lines, $story['lines'] );
			$actions = array_merge( $story['actions'], $actions );
			// The break-in watch leads when it is worried about this person.
			$watch = DFLS_Watch::open( (int) $user->ID );
			if ( $watch ) {
				array_unshift( $lines, __( 'Possible break-in:', 'dadsfam-login-security' ) . ' ' . DFLS_Watch::describe( $watch[0] ) );
				$actions = array_merge( self::watch_buttons( $watch[0] ), $actions );
			}
		}
		/* translators: %s: name. */
		$suggest = array( sprintf( __( 'Is %s signed in right now?', 'dadsfam-login-security' ), $name ), __( 'Which accounts are being targeted?', 'dadsfam-login-security' ) );
		return self::reply( implode( "\n", $lines ), $actions, $suggest, array( 'focus' => array( 'user' => (int) $user->ID ) ) );
	}

	/**
	 * What is really going on with one person's sign-ins, in one plain sentence (what an admin
	 * means by "why can't Rene sign in?"), plus the fix that fits. Pro adds the two-factor side.
	 *
	 * @param WP_User $user   Person.
	 * @param array   $p      Their sign-in profile.
	 * @param array   $locked Their addresses that are locked out now.
	 * @return array verdict, lines, actions
	 */
	private static function story( $user, array $p, array $locked ) {
		global $wpdb;
		$name    = $user->display_name ? $user->display_name : $user->user_login;
		$since   = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - 7 * DAY_IN_SECONDS );
		$rows    = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, only when asked about a person.
			$wpdb->prepare(
				"SELECT ip, status, label, score, user_agent, log_time FROM {$wpdb->prefix}dfls_log WHERE ( username = %s OR username = %s ) AND status IN ('failed','lockout','success','rescued') AND log_time >= %s ORDER BY id ASC",
				$user->user_login,
				$user->user_email,
				$since
			)
		);
		$last_ok = null;
		$after   = array();
		foreach ( (array) $rows as $r ) {
			if ( in_array( (string) $r->status, self::SIGNED_IN, true ) ) {
				$last_ok = $r;
				$after   = array();
			} else {
				$after[] = $r;
			}
		}
		$c    = self::classify( $after );
		$mine = array();
		foreach ( $after as $r ) {
			if ( 'failed' === (string) $r->status && isset( $c['theirs'][ (string) $r->ip ] ) ) {
				$mine[] = $r;
			}
		}
		// Someone brand new has no "own" browser yet, and a new network or email sign-in can
		// score them like a bot. Their wrong tries from a real phone or computer, never marked
		// as an attack, are still worth naming - carefully.
		$maybe = array();
		if ( ! $mine && ! $last_ok ) {
			foreach ( $after as $r ) {
				if ( 'failed' === (string) $r->status && 'a' !== (string) $r->label && 0 !== strpos( DFLS_Brain::ua_family( (string) $r->user_agent ), 'other' ) ) {
					$maybe[] = $r;
				}
			}
		}
		$blank = array(
			'verdict' => '',
			'lines'   => array(),
			'actions' => array(),
		);
		$pro   = apply_filters( 'dfls_person_report', $blank, $user, $last_ok ? (string) $last_ok->log_time : '' );
		$pro   = wp_parse_args( is_array( $pro ) ? $pro : array(), $blank );
		// Pro saw them type the right password (a code screen): wrong tries before that do not count.
		$pw_ok = isset( $pro['password_ok'] ) ? (string) $pro['password_ok'] : '';
		if ( '' !== $pw_ok ) {
			$later = static function ( $r ) use ( $pw_ok ) {
				return (string) $r->log_time > $pw_ok;
			};
			$mine  = array_values( array_filter( $mine, $later ) );
			$maybe = array_values( array_filter( $maybe, $later ) );
		}
		$reset = self::button(
			/* translators: %s: name. */
			sprintf( __( 'Email %s a link to choose a new password', 'dadsfam-login-security' ), $name ),
			'reset_link',
			(string) $user->ID,
			/* translators: 1: name, 2: email address. */
			sprintf( __( 'Send %1$s an email (to %2$s) with a link to choose a new password?', 'dadsfam-login-security' ), $name, $user->user_email )
		);
		$verdict = '';
		$actions = array();
		$trouble = false;
		if ( $locked ) {
			$verdict = ''; // The lock-out line already leads, with its button.
		} elseif ( '' !== (string) $pro['verdict'] ) {
			$verdict = (string) $pro['verdict'];
			$trouble = true;
		} elseif ( $mine ) {
			$trouble = true;
			$first   = reset( $mine );
			$verdict = sprintf(
				/* translators: 1: name, 2: e.g. "3 wrong tries", 3: browser, 4: time ago. */
				__( 'In short: %1$s’s password is not working: %2$s from their own %3$s, the first %4$s, and no successful sign-in since. A link to choose a new password will sort it.', 'dadsfam-login-security' ),
				$name,
				/* translators: %s: number. */
				sprintf( _n( '%s wrong try', '%s wrong tries', count( $mine ), 'dadsfam-login-security' ), number_format_i18n( count( $mine ) ) ),
				self::their_browser( (string) $first->user_agent ),
				self::ago( (string) $first->log_time )
			);
			$actions[] = $reset;
		} elseif ( $maybe ) {
			$trouble = true;
			$first   = reset( $maybe );
			$verdict = sprintf(
				/* translators: 1: name, 2: e.g. "3 wrong tries", 3: browser, 4: time ago. */
				__( 'In short: %1$s has not got in yet: %2$s on their account from a %3$s, the first %4$s. If that was them, a link to choose a new password will sort it.', 'dadsfam-login-security' ),
				$name,
				/* translators: %s: number. */
				sprintf( _n( '%s wrong try', '%s wrong tries', count( $maybe ), 'dadsfam-login-security' ), number_format_i18n( count( $maybe ) ) ),
				self::their_browser( (string) $first->user_agent ),
				self::ago( (string) $first->log_time )
			);
			$actions[] = $reset;
		} elseif ( $last_ok ) {
			$net = $c['strangers'] ? self::one_network( $after, $c ) : null;
			if ( $net ) {
				$actions[] = $net;
			}
			$verdict = $c['strangers']
				/* translators: 1: name, 2: time ago. */
				? sprintf( __( 'In short: %1$s is fine. They signed in %2$s; the wrong passwords since came from strangers guessing, not from them.', 'dadsfam-login-security' ), $name, self::ago( (string) $last_ok->log_time ) )
				/* translators: 1: name, 2: time ago, 3: browser. */
				: sprintf( __( 'In short: %1$s is fine. They signed in %2$s from their %3$s, and nothing has gone wrong since.', 'dadsfam-login-security' ), $name, self::ago( (string) $last_ok->log_time ), DFLS_Brain::family_label( DFLS_Brain::ua_family( (string) $last_ok->user_agent ) ) );
		} elseif ( '' !== $pw_ok ) {
			$trouble = true;
			/* translators: 1: name, 2: time ago. */
			$verdict = sprintf( __( 'In short: %1$s knows their password (they got it right %2$s) but has not finished signing in yet.', 'dadsfam-login-security' ), $name, self::ago( $pw_ok ) );
		} elseif ( $c['strangers'] && ! $last_ok && self::stranger_tries( $after, $c ) >= 3 ) {
			$tries   = self::stranger_tries( $after, $c );
			$verdict = sprintf(
				/* translators: 1: name, 2: e.g. "16 tries", 3: e.g. "8 addresses". */
				__( 'In short: strangers are guessing %1$s’s password: %2$s from %3$s, and none of them got in. Nothing is wrong with %1$s’s own sign-in.', 'dadsfam-login-security' ),
				$name,
				/* translators: %s: number. */
				sprintf( _n( '%s try', '%s tries', $tries, 'dadsfam-login-security' ), number_format_i18n( $tries ) ),
				/* translators: %s: number. */
				sprintf( _n( '%s address', '%s addresses', count( $c['strangers'] ), 'dadsfam-login-security' ), number_format_i18n( count( $c['strangers'] ) ) )
			);
			$net = self::one_network( $after, $c );
			if ( $net ) {
				$actions[] = $net;
			}
		} elseif ( (int) $p['logins'] > 0 ) {
			/* translators: %s: name. */
			$verdict = sprintf( __( 'In short: %s has not tried to sign in this week, so nothing is wrong on this side.', 'dadsfam-login-security' ), $name );
		} else {
			$trouble = true;
			$verdict = sprintf(
				/* translators: 1: name, 2: time ago, 3: email address. */
				__( 'In short: %1$s’s account was made %2$s and they have not signed in yet. If they say it does not work, check they use this email: %3$s, or send them a link to choose a password.', 'dadsfam-login-security' ),
				$name,
				self::ago( get_date_from_gmt( (string) $user->user_registered ) ),
				$user->user_email
			);
			$actions[] = $reset;
		}
		return array(
			'verdict' => $verdict,
			'trouble' => $trouble,
			'lines'   => (array) $pro['lines'],
			'actions' => array_merge( $actions, (array) $pro['actions'] ),
		);
	}

	/**
	 * Everyone one word could mean: their name, username, email, first or last name. A word
	 * that is a whole part of someone's name beats a word that only appears inside it.
	 *
	 * @param string $w Lower-case word from the question.
	 * @return WP_User[]
	 */
	private static function people_named( $w ) {
		$by_id = array();
		$named = get_users(
			array(
				'search'         => '*' . $w . '*',
				'search_columns' => array( 'display_name', 'user_login', 'user_nicename', 'user_email' ),
				'number'         => 8,
			)
		);
		$meta  = get_users(
			array(
				'number'     => 8,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only when the Brain is asked about a person.
					'relation' => 'OR',
					array(
						'key'     => 'first_name',
						'value'   => $w,
						'compare' => 'LIKE',
					),
					array(
						'key'     => 'last_name',
						'value'   => $w,
						'compare' => 'LIKE',
					),
				),
			)
		);
		foreach ( array_merge( $named, $meta ) as $u ) {
			$by_id[ (int) $u->ID ] = $u;
		}
		$whole = array();
		foreach ( $by_id as $id => $u ) {
			$local = strstr( (string) $u->user_email, '@', true );
			$text  = implode( ' ', array( $u->display_name, $u->user_login, (string) $local, (string) get_user_meta( $id, 'first_name', true ), (string) get_user_meta( $id, 'last_name', true ) ) );
			if ( in_array( $w, preg_split( '/[^a-z0-9]+/', strtolower( $text ) ), true ) ) {
				$whole[] = $u;
			}
		}
		return $whole ? $whole : array_values( $by_id );
	}

	/**
	 * "Rene" fitted more than one person: ask which.
	 *
	 * @param WP_User[] $users People it could be.
	 * @param string    $word  The word that fitted them.
	 * @return array
	 */
	private static function which_person( array $users, $word ) {
		$suggest = array();
		foreach ( $users as $u ) {
			/* translators: 1: name, 2: email address. */
			$suggest[] = sprintf( __( 'Tell me about %1$s (%2$s)', 'dadsfam-login-security' ), $u->display_name ? $u->display_name : $u->user_login, $u->user_email );
		}
		return self::reply(
			/* translators: 1: number of people, 2: the word. */
			sprintf( __( 'I found %1$s people who could be “%2$s”. Which one do you mean?', 'dadsfam-login-security' ), number_format_i18n( count( $users ) ), $word ),
			array(),
			$suggest
		);
	}

	/**
	 * Everyone who seems stuck: wrong passwords of their own and no sign-in since, or locked
	 * out. Bots guessing a password do not count. Pro adds people who never finish the code.
	 *
	 * @param int $days How far back to look.
	 * @return array
	 */
	private static function people_in_trouble( $days = 2 ) {
		global $wpdb;
		$days  = max( 1, (int) $days );
		$found = self::people_stuck( $days );
		if ( ! $found ) {
			$sorted = self::people_sorted( $days );
			return self::reply(
				/* translators: %s: e.g. "2 days". */
				sprintf( __( 'Nobody seems stuck: everyone who tried to sign in over the last %s got in, apart from bots guessing.', 'dadsfam-login-security' ), sprintf( _n( '%s day', '%s days', $days, 'dadsfam-login-security' ), number_format_i18n( $days ) ) )
					. ( $sorted ? "\n" . __( 'Sorted since you helped:', 'dadsfam-login-security' ) . ' ' . implode( '; ', $sorted ) . '.' : '' ),
				array(),
				array( __( 'Who signed in today?', 'dadsfam-login-security' ) )
			);
		}
		$lines   = array( __( 'These people may need a hand signing in:', 'dadsfam-login-security' ) );
		$suggest = array();
		foreach ( array_slice( $found, 0, 8, true ) as $uid => $why ) {
			$u = get_userdata( (int) $uid );
			if ( ! $u ) {
				continue;
			}
			$name    = $u->display_name ? $u->display_name : $u->user_login;
			$helped  = self::help_outcome( $u );
			$lines[] = '• ' . $name . ' — ' . $why . ( $helped && ! $helped['sorted'] ? ' · ' . $helped['short'] : '' );
			if ( count( $suggest ) < 4 ) {
				/* translators: 1: name, 2: email address. */
				$suggest[] = sprintf( __( 'Tell me about %1$s (%2$s)', 'dadsfam-login-security' ), $name, $u->user_email );
			}
		}
		$sorted = self::people_sorted( $days );
		if ( $sorted ) {
			$lines[] = __( 'Sorted since you helped:', 'dadsfam-login-security' ) . ' ' . implode( '; ', $sorted ) . '.';
		}
		return self::reply( implode( "\n", $lines ), array(), $suggest );
	}

	/**
	 * A button under an answer, for Pro's answers (pressing it comes back through the
	 * dfls_brain_perform filter).
	 *
	 * @param string $label   Button text.
	 * @param string $act     Action.
	 * @param string $arg     Argument.
	 * @param string $confirm Optional "are you sure" question.
	 * @return array
	 */
	public static function action_button( $label, $act, $arg = '', $confirm = '' ) {
		return self::button( $label, $act, $arg, $confirm );
	}

	/**
	 * Everyone who seems stuck signing in, as uid => reason, for the Brain and the Dashboard.
	 *
	 * @param int $days How far back to look.
	 * @return array
	 */
	public static function people_stuck( $days = 2 ) {
		global $wpdb;
		$days   = max( 1, (int) $days );
		$since  = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - $days * DAY_IN_SECONDS );
		$rows   = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, on request.
			$wpdb->prepare(
				"SELECT username, ip, status, label, score, user_agent, log_time FROM {$wpdb->prefix}dfls_log WHERE status IN ('failed','lockout','success','rescued') AND username <> '' AND log_time >= %s ORDER BY id ASC LIMIT 5000",
				$since
			)
		);
		$who    = array();
		$people = array();
		foreach ( (array) $rows as $r ) {
			$key = strtolower( (string) $r->username );
			if ( ! array_key_exists( $key, $who ) ) {
				$who[ $key ] = DFLS_Brain::user_for( (string) $r->username );
			}
			$u = $who[ $key ];
			if ( ! $u ) {
				continue;
			}
			if ( in_array( (string) $r->status, self::SIGNED_IN, true ) ) {
				$people[ (int) $u->ID ] = array(); // They got in: only what came after counts.
				continue;
			}
			$people[ (int) $u->ID ][] = $r;
		}
		$protection = DFLS_Plugin::instance()->protection;
		$found      = array();
		foreach ( $people as $uid => $after ) {
			if ( ! $after ) {
				continue;
			}
			$c    = self::classify( $after );
			$mine = 0;
			$last = '';
			foreach ( $after as $r ) {
				if ( 'failed' === (string) $r->status && isset( $c['theirs'][ (string) $r->ip ] ) ) {
					++$mine;
					$last = (string) $r->log_time;
				}
			}
			$locked = false;
			foreach ( array_keys( $c['theirs'] ) as $ip ) {
				$locked = $locked || $protection->is_locked( (string) $ip );
			}
			// A brand-new member who never got in: their wrong tries from a real browser count,
			// even if the Brain scored them high (new network, signing in by email).
			$new_user = get_userdata( (int) $uid );
			if ( ! $mine && $new_user && (int) DFLS_Brain::profile( $uid )['logins'] < 1 && strtotime( (string) $new_user->user_registered . ' UTC' ) > time() - 14 * DAY_IN_SECONDS ) {
				foreach ( $after as $r ) {
					if ( 'failed' === (string) $r->status && 'a' !== (string) $r->label && 0 !== strpos( DFLS_Brain::ua_family( (string) $r->user_agent ), 'other' ) ) {
						++$mine;
						$last = (string) $r->log_time;
					}
				}
			}
			if ( $locked ) {
				$found[ $uid ] = __( 'locked out after too many wrong passwords', 'dadsfam-login-security' );
			} elseif ( $mine ) {
				$found[ $uid ] = sprintf(
					/* translators: 1: e.g. "3 wrong passwords", 2: time ago. */
					__( '%1$s, the last %2$s, and not in since', 'dadsfam-login-security' ),
					/* translators: %s: number. */
					sprintf( _n( '%s wrong password', '%s wrong passwords', $mine, 'dadsfam-login-security' ), number_format_i18n( $mine ) ),
					self::ago( $last )
				);
			}
		}
		$found = (array) apply_filters( 'dfls_people_in_trouble', $found, $since );
		return $found;
	}

	/**
	 * Remember that an admin helped someone from the Brain, so it can say later how it went.
	 *
	 * @param int    $uid Person helped.
	 * @param string $act reset, unlock or clear.
	 */
	private static function remember_help( $uid, $act ) {
		$list = array();
		foreach ( (array) get_option( self::HELPED, array() ) as $h ) {
			if ( is_array( $h ) && isset( $h['t'] ) && (int) $h['t'] > time() - 14 * DAY_IN_SECONDS ) {
				$list[] = $h;
			}
		}
		$list[] = array(
			'u' => (int) $uid,
			'a' => (string) $act,
			't' => time(),
		);
		update_option( self::HELPED, array_slice( $list, -50 ), false );
	}

	/**
	 * How it went after the last time an admin helped this person (last 14 days), or null.
	 *
	 * @param WP_User $user Person.
	 * @return array|null sorted, line, short
	 */
	private static function help_outcome( $user ) {
		global $wpdb;
		$last = null;
		foreach ( (array) get_option( self::HELPED, array() ) as $h ) {
			if ( is_array( $h ) && isset( $h['u'], $h['a'], $h['t'] ) && (int) $h['u'] === (int) $user->ID && (int) $h['t'] > time() - 14 * DAY_IN_SECONDS ) {
				$last = $h;
			}
		}
		if ( ! $last ) {
			return null;
		}
		$name  = $user->display_name ? $user->display_name : $user->user_login;
		$since = wp_date( 'Y-m-d H:i:s', (int) $last['t'] );
		$what  = array(
			'reset'  => __( 'sent them a link to choose a new password', 'dadsfam-login-security' ),
			'unlock' => __( 'let them back in', 'dadsfam-login-security' ),
			'clear'  => __( 'cleared their waiting sign-in', 'dadsfam-login-security' ),
		);
		$did   = isset( $what[ $last['a'] ] ) ? $what[ $last['a'] ] : __( 'helped them', 'dadsfam-login-security' );
		/* translators: %s: time span. */
		$ago = sprintf( __( '%s ago', 'dadsfam-login-security' ), human_time_diff( (int) $last['t'], time() ) );
		$in  = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, on request.
			$wpdb->prepare( "SELECT log_time FROM {$wpdb->prefix}dfls_log WHERE ( username = %s OR username = %s ) AND status IN ('success','rescued','passkey_login','magic_login') AND log_time >= %s ORDER BY id ASC LIMIT 1", $user->user_login, $user->user_email, $since )
		);
		if ( $in ) {
			$later = human_time_diff( (int) $last['t'], (int) strtotime( get_gmt_from_date( (string) $in ) . ' UTC' ) );
			return array(
				'sorted' => true,
				/* translators: 1: what you did, 2: time ago, 3: name, 4: time span. */
				'line'   => sprintf( __( 'Sorted: you %1$s %2$s, and %3$s signed in %4$s later.', 'dadsfam-login-security' ), $did, $ago, $name, $later ),
				/* translators: 1: name, 2: time span, 3: what you did. */
				'short'  => sprintf( __( '%1$s signed in %2$s after you %3$s', 'dadsfam-login-security' ), $name, $later, $did ),
			);
		}
		$tries = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, on request.
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}dfls_log WHERE ( username = %s OR username = %s ) AND status = 'failed' AND log_time > %s", $user->user_login, $user->user_email, $since )
		);
		return array(
			'sorted' => false,
			'line'   => $tries
				/* translators: 1: what you did, 2: time ago, 3: name, 4: e.g. "2 times". */
				? sprintf( __( 'You %1$s %2$s; since then %3$s tried %4$s without getting in.', 'dadsfam-login-security' ), $did, $ago, $name, sprintf( /* translators: %s: number. */ _n( '%s time', '%s times', $tries, 'dadsfam-login-security' ), number_format_i18n( $tries ) ) )
				/* translators: 1: what you did, 2: time ago, 3: name. */
				: sprintf( __( 'You %1$s %2$s; %3$s has not tried since.', 'dadsfam-login-security' ), $did, $ago, $name ),
			/* translators: 1: what you did, 2: time ago. */
			'short'  => sprintf( __( 'you %1$s %2$s', 'dadsfam-login-security' ), $did, $ago ),
		);
	}

	/**
	 * What an admin already did for someone that has not worked yet ("you sent them a link
	 * 2 hours ago"), or '' - so nobody gets helped twice without knowing.
	 *
	 * @param WP_User $user Person.
	 * @return string
	 */
	public static function help_note( $user ) {
		$outcome = $user ? self::help_outcome( $user ) : null;
		return ( $outcome && ! $outcome['sorted'] ) ? $outcome['short'] : '';
	}

	/**
	 * People an admin helped lately who have since signed in (uid => sentence), newest first.
	 *
	 * @param int $days How far back.
	 * @return array
	 */
	public static function people_sorted( $days = 2 ) {
		$seen = array();
		$out  = array();
		foreach ( array_reverse( (array) get_option( self::HELPED, array() ) ) as $h ) {
			if ( ! is_array( $h ) || ! isset( $h['u'], $h['t'] ) || (int) $h['t'] < time() - max( 1, (int) $days ) * DAY_IN_SECONDS || isset( $seen[ (int) $h['u'] ] ) ) {
				continue;
			}
			$seen[ (int) $h['u'] ] = true;
			$user                  = get_userdata( (int) $h['u'] );
			$outcome               = $user ? self::help_outcome( $user ) : null;
			if ( $outcome && $outcome['sorted'] ) {
				$out[ (int) $h['u'] ] = $outcome['short'];
			}
			if ( count( $out ) >= 5 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * What the Brain noticed by itself, without being asked: a real account whose password is
	 * being worked through slowly, new members who cannot get in, help that has not worked.
	 * Each item: text, optional button, optional follow-up question.
	 *
	 * @return array
	 */
	public static function insights() {
		// Cached for two minutes, but anything that changes what it would say (a new log row,
		// the watch, your help, a block) makes a fresh one at once.
		global $wpdb;
		$stamp = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}dfls_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, primary key, cheap.
		$key   = 'dfls_insights_' . md5( $stamp . '|' . wp_json_encode( array( get_option( DFLS_Watch::OPT ), get_option( self::HELPED ), get_option( 'dfls_ap_bans' ), get_option( 'dfls_ap_journal' ) ) ) );
		$hit   = get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$out = (array) apply_filters( 'dfls_brain_insights', self::insights_fresh() );
		set_transient( $key, $out, 2 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Buttons that settle a worrying sign-in.
	 *
	 * @param array $w Watch entry.
	 * @return array
	 */
	private static function watch_buttons( array $w ) {
		$who  = get_userdata( (int) $w['u'] );
		$name = $who ? ( $who->display_name ? $who->display_name : $who->user_login ) : '';
		return array(
			/* translators: %s: name. */
			self::button( sprintf( __( 'That was %s', 'dadsfam-login-security' ), $name ), 'watch_ok', (string) $w['id'] ),
			self::button(
				/* translators: %s: name. */
				sprintf( __( 'Lock %s’s account down', 'dadsfam-login-security' ), $name ),
				'watch_lock',
				(string) $w['id'],
				/* translators: %s: name. */
				sprintf( __( 'Sign %s out of every device, email them a link to choose a new password, and block the address it came from?', 'dadsfam-login-security' ), $name ),
				'danger'
			),
		);
	}

	/**
	 * What the Brain noticed, worked out now.
	 *
	 * @return array
	 */
	private static function insights_fresh() {
		global $wpdb;
		$out = array();
		foreach ( array_slice( DFLS_Watch::open(), 0, 3 ) as $w ) {
			$out[] = array(
				'text'    => __( 'Possible break-in:', 'dadsfam-login-security' ) . ' ' . DFLS_Watch::describe( $w ),
				'buttons' => self::watch_buttons( $w ),
				'ask'     => __( 'Did someone get into my account?', 'dadsfam-login-security' ),
			);
		}
		foreach ( array_slice( DFLS_Autopilot::by_myself( 7 ), 0, 2, true ) as $cidr => $ban ) {
			$out[] = array(
				/* translators: 1: what it did and why, 2: time ago. */
				'text'   => sprintf( __( '%1$s (%2$s ago)', 'dadsfam-login-security' ), (string) $ban['why'], human_time_diff( (int) $ban['at'], time() ) ),
				'button' => self::button(
					/* translators: %s: network. */
					sprintf( __( 'Undo: unblock %s', 'dadsfam-login-security' ), $cidr ),
					'lift_network',
					$cidr,
					/* translators: %s: network. */
					sprintf( __( 'Lift the block on %s? It will not be blocked again for a week.', 'dadsfam-login-security' ), $cidr )
				),
				'ask'    => __( 'What did you do by yourself?', 'dadsfam-login-security' ),
			);
		}
		$since = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - 7 * DAY_IN_SECONDS );
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, on request.
			$wpdb->prepare( "SELECT username, COUNT(*) AS tries, COUNT(DISTINCT ip) AS ips FROM {$wpdb->prefix}dfls_log WHERE status = 'failed' AND username <> '' AND log_time >= %s GROUP BY username HAVING tries >= 8 AND ips >= 4 ORDER BY tries DESC LIMIT 5", $since )
		);
		foreach ( (array) $rows as $r ) {
			$user = DFLS_Brain::user_for( (string) $r->username );
			if ( ! $user ) {
				continue;
			}
			$ips  = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, on request.
				$wpdb->prepare( "SELECT ip FROM {$wpdb->prefix}dfls_log WHERE status = 'failed' AND username = %s AND log_time >= %s", (string) $r->username, $since )
			);
			$nets = array();
			foreach ( $ips as $ip ) {
				if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
					$net          = implode( '.', array_slice( explode( '.', $ip ), 0, 3 ) );
					$nets[ $net ] = ( isset( $nets[ $net ] ) ? $nets[ $net ] : 0 ) + 1;
				}
			}
			if ( $ips && DFLS_Autopilot::banned( (string) reset( $ips ) ) ) {
				continue; // Already blocked, by you or by itself.
			}
			arsort( $nets );
			$top  = (string) key( $nets );
			$most = $nets ? (int) reset( $nets ) : 0;
			$name = $user->display_name ? $user->display_name : $user->user_login;
			$item = array(
				'text' => sprintf(
					/* translators: 1: name, 2: e.g. "16 tries", 3: e.g. "8 addresses". */
					__( 'Someone is working slowly through %1$s’s password: %2$s this week from %3$s.', 'dadsfam-login-security' ),
					$name,
					/* translators: %s: number. */
					sprintf( _n( '%s try', '%s tries', (int) $r->tries, 'dadsfam-login-security' ), number_format_i18n( (int) $r->tries ) ),
					/* translators: %s: number. */
					sprintf( _n( '%s address', '%s addresses', (int) $r->ips, 'dadsfam-login-security' ), number_format_i18n( (int) $r->ips ) )
				),
				'ask'  => __( 'Which accounts are being targeted?', 'dadsfam-login-security' ),
			);
			if ( '' !== $top && $most >= max( 4, (int) ceil( 0.6 * (int) $r->tries ) ) ) {
				$range = $top . '.0/24';
				/* translators: 1: number, 2: network, e.g. 146.70.255.x. */
				$item['text']  .= ' ' . sprintf( __( '%1$s of them came from one network, %2$s.', 'dadsfam-login-security' ), number_format_i18n( $most ), $top . '.x' );
				$item['button'] = self::button(
					/* translators: %s: network, e.g. 146.70.255.0/24. */
					sprintf( __( 'Block %s', 'dadsfam-login-security' ), $range ),
					'block_range',
					$range,
					/* translators: %s: network. */
					sprintf( __( 'Block every address in %s from your sign-in page?', 'dadsfam-login-security' ), $range )
				);
			}
			$out[] = $item;
			break; // The worst one is enough to open with.
		}
		$new = array();
		foreach ( array_keys( self::people_stuck( 7 ) ) as $uid ) {
			$user = get_userdata( (int) $uid );
			if ( $user && strtotime( (string) $user->user_registered . ' UTC' ) > time() - 7 * DAY_IN_SECONDS ) {
				$new[] = $user;
			}
		}
		$stuck = self::people_stuck( 2 );
		if ( count( $new ) >= 2 ) {
			$out[] = array(
				/* translators: %s: number of people. */
				'text' => sprintf( __( '%s people who joined this week have not managed to sign in yet. The welcome email or the password step may be confusing them.', 'dadsfam-login-security' ), number_format_i18n( count( $new ) ) ),
				'ask'  => __( 'Who is having trouble signing in?', 'dadsfam-login-security' ),
			);
		} elseif ( $stuck ) {
			$out[] = array(
				/* translators: %s: number of people. */
				'text' => sprintf( _n( '%s person may need a hand signing in.', '%s people may need a hand signing in.', count( $stuck ), 'dadsfam-login-security' ), number_format_i18n( count( $stuck ) ) ),
				'ask'  => __( 'Who is having trouble signing in?', 'dadsfam-login-security' ),
			);
		}
		$seen  = array();
		$shown = 0;
		foreach ( array_reverse( (array) get_option( self::HELPED, array() ) ) as $h ) {
			if ( ! is_array( $h ) || ! isset( $h['u'], $h['t'] ) || isset( $seen[ (int) $h['u'] ] ) || (int) $h['t'] > time() - 12 * HOUR_IN_SECONDS || (int) $h['t'] < time() - 7 * DAY_IN_SECONDS ) {
				continue;
			}
			$seen[ (int) $h['u'] ] = true;
			$user                  = get_userdata( (int) $h['u'] );
			$outcome               = $user ? self::help_outcome( $user ) : null;
			if ( $outcome && ! $outcome['sorted'] ) {
				$out[] = array(
					'text' => $outcome['line'] . ' ' . __( 'A phone call may help.', 'dadsfam-login-security' ),
					/* translators: 1: name, 2: email address. */
					'ask'  => sprintf( __( 'Tell me about %1$s (%2$s)', 'dadsfam-login-security' ), $user->display_name ? $user->display_name : $user->user_login, $user->user_email ),
				);
				if ( ++$shown >= 2 ) {
					break;
				}
			}
		}
		// A leaked-password list being worked through: many usernames from many addresses.
		$day   = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - DAY_IN_SECONDS );
		$names = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT username) FROM {$wpdb->prefix}dfls_log WHERE status = 'failed' AND username <> '' AND log_time >= %s", $day ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, cached above.
		if ( $names >= 20 ) {
			$ips  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT ip) FROM {$wpdb->prefix}dfls_log WHERE status = 'failed' AND username <> '' AND log_time >= %s", $day ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, cached above.
			$real = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT l.username) FROM {$wpdb->prefix}dfls_log l INNER JOIN {$wpdb->users} u ON ( u.user_login = l.username OR u.user_email = l.username ) WHERE l.status = 'failed' AND l.log_time >= %s", $day ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table joined to users, cached above.
			if ( $ips >= 5 ) {
				$out[] = array(
					'text' => sprintf(
						/* translators: 1: number of usernames, 2: number of addresses, 3: percent, 4: number of real accounts. */
						__( 'Someone is working through a list of usernames, the way leaked-password lists are used: %1$s different names from %2$s addresses today. %3$s%% of them do not exist here; %4$s match real accounts, and the break-in watch is keeping an eye on those.', 'dadsfam-login-security' ),
						number_format_i18n( $names ),
						number_format_i18n( $ips ),
						number_format_i18n( (int) round( 100 * ( $names - min( $real, $names ) ) / max( 1, $names ) ) ),
						number_format_i18n( $real )
					),
					'ask'  => __( 'Which accounts are being targeted?', 'dadsfam-login-security' ),
				);
			}
		}
		return $out;
	}

	/**
	 * "What have you noticed?" - the Brain's own observations, or that all is quiet.
	 *
	 * @return array
	 */
	private static function noticed() {
		$seen = self::insights();
		if ( ! $seen ) {
			return self::reply( __( 'Nothing needs you right now: no sign-in looks like a break-in, no real account is under slow attack, nobody is stuck signing in, and every bit of help you gave worked.', 'dadsfam-login-security' ), array(), array( __( 'Is my site safe?', 'dadsfam-login-security' ) ) );
		}
		$lines   = array( __( 'What I noticed:', 'dadsfam-login-security' ) );
		$actions = array();
		$suggest = array();
		foreach ( $seen as $n ) {
			$lines[] = '• ' . $n['text'];
			if ( ! empty( $n['button'] ) ) {
				$actions[] = $n['button'];
			}
			if ( ! empty( $n['buttons'] ) ) {
				$actions = array_merge( $actions, $n['buttons'] );
			}
			if ( ! empty( $n['ask'] ) ) {
				$suggest[] = $n['ask'];
			}
		}
		return self::reply( implode( "\n", $lines ), $actions, array_values( array_unique( $suggest ) ) );
	}

	/**
	 * "How do you know?" after an answer about a person: the evidence behind the verdict.
	 *
	 * @param WP_User $user Person.
	 * @return array
	 */
	private static function evidence( $user ) {
		global $wpdb;
		$name   = $user->display_name ? $user->display_name : $user->user_login;
		$since  = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - 7 * DAY_IN_SECONDS );
		$rows   = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, on request.
			$wpdb->prepare(
				"SELECT ip, status, label, score, user_agent, log_time FROM {$wpdb->prefix}dfls_log WHERE ( username = %s OR username = %s ) AND status IN ('failed','lockout','success','rescued') AND log_time >= %s ORDER BY id ASC",
				$user->user_login,
				$user->user_email,
				$since
			)
		);
		$c      = self::classify( $rows );
		$ok     = array();
		$mine   = 0;
		$others = 0;
		foreach ( $rows as $r ) {
			if ( in_array( (string) $r->status, self::SIGNED_IN, true ) ) {
				$ok[] = $r;
			} elseif ( 'failed' === (string) $r->status ) {
				if ( isset( $c['theirs'][ (string) $r->ip ] ) ) {
					++$mine;
				} else {
					++$others;
				}
			}
		}
		/* translators: %s: name. */
		$lines = array( sprintf( __( 'Here is what I looked at for %s over the last 7 days:', 'dadsfam-login-security' ), $name ) );
		if ( $ok ) {
			$last    = end( $ok );
			$lines[] = '• ' . sprintf(
				/* translators: 1: e.g. "3 sign-ins", 2: time ago, 3: browser. */
				__( 'Sign-ins: %1$s, the last %2$s from their %3$s.', 'dadsfam-login-security' ),
				/* translators: %s: number. */
				sprintf( _n( '%s sign-in', '%s sign-ins', count( $ok ), 'dadsfam-login-security' ), number_format_i18n( count( $ok ) ) ),
				self::ago( (string) $last->log_time ),
				DFLS_Brain::family_label( DFLS_Brain::ua_family( (string) $last->user_agent ) )
			);
		} else {
			$lines[] = '• ' . __( 'Sign-ins: none this week.', 'dadsfam-login-security' );
		}
		$lines[] = '• ' . ( $mine || $others
			? sprintf(
				/* translators: 1: e.g. "2 wrong passwords", 2: e.g. "5 wrong passwords". */
				__( 'Wrong passwords: %1$s from addresses they use (it looked like a person typing), %2$s from strangers (new addresses that scored like bots).', 'dadsfam-login-security' ),
				/* translators: %s: number. */
				sprintf( _n( '%s wrong password', '%s wrong passwords', $mine, 'dadsfam-login-security' ), number_format_i18n( $mine ) ),
				/* translators: %s: number. */
				sprintf( _n( '%s wrong password', '%s wrong passwords', $others, 'dadsfam-login-security' ), number_format_i18n( $others ) )
			)
			: __( 'Wrong passwords: none.', 'dadsfam-login-security' ) );
		$locked = array();
		foreach ( array_keys( $c['theirs'] ) as $ip ) {
			if ( DFLS_Plugin::instance()->protection->is_locked( (string) $ip ) ) {
				$locked[] = (string) $ip;
			}
		}
		/* translators: %s: addresses. */
		$lines[] = '• ' . ( $locked ? sprintf( __( 'Locked out: yes, at %s.', 'dadsfam-login-security' ), implode( ', ', $locked ) ) : __( 'Locked out: no.', 'dadsfam-login-security' ) );
		$story   = self::story( $user, DFLS_Brain::profile( $user->ID ), $locked );
		foreach ( (array) $story['lines'] as $line ) {
			$lines[] = '• ' . $line;
		}
		$helped = self::help_outcome( $user );
		if ( $helped ) {
			$lines[] = '• ' . $helped['line'];
		}
		/* translators: %s: time ago. */
		$lines[] = '• ' . sprintf( __( 'Account made %s.', 'dadsfam-login-security' ), self::ago( get_date_from_gmt( (string) $user->user_registered ) ) );
		if ( '' !== $story['verdict'] ) {
			/* translators: %s: the conclusion. */
			$lines[] = sprintf( __( 'That is how I got to: %s', 'dadsfam-login-security' ), preg_replace( '/^In short: /', '', $story['verdict'] ) );
		}
		return self::reply(
			implode( "\n", $lines ),
			$story['actions'],
			array(),
			array( 'focus' => array( 'user' => (int) $user->ID ) )
		);
	}

	/**
	 * A question boiled down for remembering: lower case, plain words, one space.
	 *
	 * @param string $q Question.
	 * @return string
	 */
	private static function norm_q( $q ) {
		$q = strtolower( wp_strip_all_tags( (string) $q ) );
		$q = preg_replace( '/[^a-z0-9@\.\s]+/', ' ', str_replace( array( '’', "'" ), '', $q ) );
		return substr( trim( preg_replace( '/\s+/', ' ', (string) $q ) ), 0, 160 );
	}

	/**
	 * The words that carry meaning (no "the", "is", "what"...).
	 *
	 * @param string $norm Boiled-down question.
	 * @return array
	 */
	private static function words( $norm ) {
		$stop = array( 'a', 'an', 'the', 'is', 'are', 'was', 'were', 'be', 'been', 'do', 'does', 'did', 'i', 'me', 'my', 'we', 'our', 'us', 'you', 'your', 'it', 'its', 'of', 'to', 'in', 'on', 'at', 'for', 'and', 'or', 'with', 'what', 'whats', 'who', 'whos', 'how', 'why', 'when', 'where', 'which', 'this', 'that', 'there', 'here', 'can', 'could', 'would', 'should', 'please', 'tell', 'show', 'give', 'any', 'anything', 'someone', 'something', 'brain', 'hey', 'hi', 'so', 'just', 'about', 'all', 'some', 'get', 'got', 'have', 'has', 'had', 'from', 'up', 'out', 'now', 'today', 'lately', 'right' );
		return array_values( array_diff( array_unique( array_filter( explode( ' ', (string) $norm ), 'strlen' ) ), $stop ) );
	}

	/**
	 * Ways the admin taught the Brain to ask things: boiled-down question => intent, time, uses.
	 *
	 * @return array
	 */
	private static function phrases() {
		$p = get_option( self::PHRASES, array() );
		return is_array( $p ) ? $p : array();
	}

	/**
	 * Remember that a question it missed means an answer it knows.
	 *
	 * @param string $norm   Boiled-down question.
	 * @param string $intent What it means.
	 */
	private static function learn_phrase( $norm, $intent ) {
		$p = self::phrases();
		unset( $p[ $norm ] );
		$p[ $norm ] = array(
			'i' => (string) $intent,
			't' => time(),
			'n' => 0,
		);
		update_option( self::PHRASES, array_slice( $p, -200, null, true ), false );
	}

	/**
	 * What a question means, if the admin taught it: the same words, or nearly all of them.
	 *
	 * @param string $q Question as asked.
	 * @return string Intent, or ''.
	 */
	private static function taught_intent( $q ) {
		$norm = self::norm_q( $q );
		$p    = self::phrases();
		$hit  = '';
		if ( isset( $p[ $norm ] ) ) {
			$hit = $norm;
		} else {
			$mine = self::words( $norm );
			foreach ( $p as $text => $x ) {
				$theirs = self::words( (string) $text );
				$both   = count( array_intersect( $mine, $theirs ) );
				$either = count( array_unique( array_merge( $mine, $theirs ) ) );
				if ( count( $theirs ) >= 2 && $either && $both / $either >= 0.75 ) {
					$hit = (string) $text;
					break;
				}
			}
		}
		if ( '' === $hit || ! self::learnable( (string) $p[ $hit ]['i'] ) ) {
			return '';
		}
		++$p[ $hit ]['n'];
		update_option( self::PHRASES, $p, false );
		return (string) $p[ $hit ]['i'];
	}

	/**
	 * Answers a taught question may lead to: plain questions only, never actions.
	 *
	 * @param string $intent Intent.
	 * @return bool
	 */
	private static function learnable( $intent ) {
		return '' !== self::topic_question( $intent ) && ! in_array( $intent, array( 'help', 'myip', 'trust', 'learned' ), true );
	}

	/**
	 * "What have you learned?" - the ways you taught it to ask, and what it learned by itself.
	 *
	 * @return array
	 */
	private static function learned() {
		$p     = self::phrases();
		$lines = array();
		if ( $p ) {
			/* translators: %s: number. */
			$lines[] = sprintf( _n( 'You taught me %s way of asking:', 'You taught me %s ways of asking:', count( $p ), 'dadsfam-login-security' ), number_format_i18n( count( $p ) ) );
			foreach ( array_slice( array_reverse( $p, true ), 0, 8, true ) as $text => $x ) {
				/* translators: 1: what you asked, 2: the answer it now gives. */
				$lines[] = '• ' . sprintf( __( '“%1$s” now gets “%2$s”', 'dadsfam-login-security' ), $text, self::topic_question( (string) $x['i'] ) );
			}
		} else {
			$lines[] = __( 'You have not had to teach me any new ways of asking yet. When I do not understand you and you rephrase it, or pick one of my guesses, I remember it for next time.', 'dadsfam-login-security' );
		}
		$meant = get_option( self::NAMES, array() );
		$meant = is_array( $meant ) ? $meant : array();
		foreach ( array_slice( array_reverse( $meant, true ), 0, 5, true ) as $word => $x ) {
			$who = get_userdata( (int) $x['u'] );
			if ( $who ) {
				/* translators: 1: a first name, 2: full name. */
				$lines[] = '• ' . sprintf( __( '“%1$s” means %2$s', 'dadsfam-login-security' ), $word, $who->display_name ? $who->display_name : $who->user_login );
			}
		}
		$care = DFLS_Autopilot::caution();
		if ( $care ) {
			/* translators: 1: number of undone blocks, 2: number of tries, 3: number of addresses. */
			$lines[] = sprintf( __( 'You undid %1$s of my blocks on slow guessers, so I now wait for %2$s tries from %3$s addresses before blocking one.', 'dadsfam-login-security' ), number_format_i18n( $care ), number_format_i18n( 10 + 4 * $care ), number_format_i18n( 4 + $care ) );
		}
		$names = DFLS_Brain::learned_names();
		if ( $names ) {
			/* translators: %s: number. */
			$lines[] = sprintf( _n( 'By myself I have learned %s username that only bots use here.', 'By myself I have learned %s usernames that only bots use here.', count( $names ), 'dadsfam-login-security' ), number_format_i18n( count( $names ) ) );
		}
		/* translators: %s: number out of 100. */
		$lines[] = sprintf( __( 'I call a sign-in a bot from %s out of 100, and I move that line myself when I get one wrong.', 'dadsfam-login-security' ), number_format_i18n( DFLS_Brain::likely_line() ) );
		$actions = ( $p || $meant ) ? array( self::button( __( 'Forget what you taught me', 'dadsfam-login-security' ), 'forget_phrases', '', __( 'Forget the ways you taught me to ask things, and who you meant by which name?', 'dadsfam-login-security' ) ) ) : array();
		return self::reply( implode( "\n", $lines ), $actions, array( __( 'How smart are you?', 'dadsfam-login-security' ), __( 'What did you do by yourself?', 'dadsfam-login-security' ) ) );
	}

	/**
	 * How many wrong passwords came from strangers' addresses.
	 *
	 * @param array $rows Log rows.
	 * @param array $c    classify() result.
	 * @return int
	 */
	private static function stranger_tries( array $rows, array $c ) {
		$n = 0;
		foreach ( $rows as $r ) {
			if ( 'failed' === (string) $r->status && isset( $c['strangers'][ (string) $r->ip ] ) ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * A "Block 146.70.255.0/24" button when most strangers' tries came from one network.
	 *
	 * @param array $rows Log rows.
	 * @param array $c    classify() result.
	 * @return array|null
	 */
	private static function one_network( array $rows, array $c ) {
		$nets = array();
		$all  = 0;
		foreach ( $rows as $r ) {
			$ip = (string) $r->ip;
			if ( 'failed' !== (string) $r->status || ! isset( $c['strangers'][ $ip ] ) || ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
				continue;
			}
			++$all;
			$net          = implode( '.', array_slice( explode( '.', $ip ), 0, 3 ) );
			$nets[ $net ] = ( isset( $nets[ $net ] ) ? $nets[ $net ] : 0 ) + 1;
		}
		if ( ! $nets ) {
			return null;
		}
		arsort( $nets );
		$top = (string) key( $nets );
		if ( (int) reset( $nets ) < max( 4, (int) ceil( 0.6 * $all ) ) || DFLS_Autopilot::banned( $top . '.1' ) ) {
			return null;
		}
		$range = $top . '.0/24';
		return self::button(
			/* translators: %s: network. */
			sprintf( __( 'Block %s', 'dadsfam-login-security' ), $range ),
			'block_range',
			$range,
			/* translators: %s: network. */
			sprintf( __( 'Block every address in %s from your sign-in page?', 'dadsfam-login-security' ), $range )
		);
	}

	/**
	 * "Safari on Mac", or just "browser" when it cannot tell (never "their own An unknown browser").
	 *
	 * @param string $ua User agent.
	 * @return string
	 */
	private static function their_browser( $ua ) {
		$family = DFLS_Brain::ua_family( (string) $ua );
		return ( '' === (string) $ua || 0 === strpos( $family, 'other' ) ) ? __( 'browser', 'dadsfam-login-security' ) : DFLS_Brain::family_label( $family );
	}

	/**
	 * "Why is 146.70.255.0/24 trying to sign in?" - the story of a whole network, with what the
	 * Brain did about it and the right button.
	 *
	 * @param string $cidr Network, e.g. 146.70.255.0/24.
	 * @return array
	 */
	private static function net_answer( $cidr ) {
		global $wpdb;
		list( $base, $bits ) = array_pad( explode( '/', $cidr, 2 ), 2, '32' );
		$bits                = max( 8, min( 32, (int) $bits ) );
		$net                 = ip2long( $base ) & ( -1 << ( 32 - $bits ) );
		$pre                 = implode( '.', array_slice( explode( '.', $base ), 0, (int) floor( $bits / 8 ) ) ) . '.';
		$rows                = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, on request.
			$wpdb->prepare(
				"SELECT ip, username, status, score, label, log_time FROM {$wpdb->prefix}dfls_log WHERE ip LIKE %s AND log_time >= %s ORDER BY id ASC",
				$wpdb->esc_like( $pre ) . '%',
				gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - 30 * DAY_IN_SECONDS )
			)
		);
		$ips                 = array();
		$who                 = array();
		$tries               = 0;
		$in                  = 0;
		$bots                = 0;
		$none                = 0;
		$first               = '';
		$last                = '';
		foreach ( $rows as $r ) {
			if ( ! filter_var( $r->ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) || ( ip2long( $r->ip ) & ( -1 << ( 32 - $bits ) ) ) !== $net ) {
				continue;
			}
			$ips[ (string) $r->ip ] = true;
			$first                  = '' === $first ? (string) $r->log_time : $first;
			$last                   = (string) $r->log_time;
			if ( in_array( (string) $r->status, self::SIGNED_IN, true ) ) {
				++$in;
			} elseif ( 'failed' === (string) $r->status ) {
				++$tries;
				$who[ (string) $r->username ] = ( isset( $who[ (string) $r->username ] ) ? $who[ (string) $r->username ] : 0 ) + 1;
				if ( 'a' === (string) $r->label || ( null !== $r->score && '' !== $r->score && (int) $r->score >= DFLS_Brain::likely_line() ) ) {
					++$bots;
				} elseif ( '' === (string) $r->label && ( null === $r->score || '' === $r->score || 0 === (int) $r->score ) ) {
					++$none;
				}
			}
		}
		$lines = array();
		if ( ! $ips ) {
			/* translators: %s: network. */
			$lines[] = sprintf( __( 'Nothing from %s has tried to sign in here in the last 30 days.', 'dadsfam-login-security' ), $cidr );
		} elseif ( ! $tries ) {
			$lines[] = sprintf(
				/* translators: 1: network, 2: e.g. "5 sign-ins", 3: e.g. "5 addresses". */
				__( '%1$s over the last 30 days: %2$s from %3$s, and nobody typed a wrong password.', 'dadsfam-login-security' ),
				$cidr,
				/* translators: %s: number. */
				sprintf( _n( '%s sign-in', '%s sign-ins', $in, 'dadsfam-login-security' ), number_format_i18n( $in ) ),
				/* translators: %s: number. */
				sprintf( _n( '%s address', '%s addresses', count( $ips ), 'dadsfam-login-security' ), number_format_i18n( count( $ips ) ) )
			);
		} else {
			arsort( $who );
			$lines[] = sprintf(
				/* translators: 1: network, 2: e.g. "16 wrong passwords", 3: e.g. "8 addresses", 4: e.g. "1 account", 5: names. */
				__( '%1$s over the last 30 days: %2$s from %3$s, aimed at %4$s (%5$s).', 'dadsfam-login-security' ),
				$cidr,
				/* translators: %s: number. */
				sprintf( _n( '%s wrong password', '%s wrong passwords', $tries, 'dadsfam-login-security' ), number_format_i18n( $tries ) ),
				/* translators: %s: number. */
				sprintf( _n( '%s address', '%s addresses', count( $ips ), 'dadsfam-login-security' ), number_format_i18n( count( $ips ) ) ),
				/* translators: %s: number. */
				sprintf( _n( '%s account', '%s accounts', count( $who ), 'dadsfam-login-security' ), number_format_i18n( count( $who ) ) ),
				implode( ', ', array_slice( array_keys( $who ), 0, 3 ) )
			);
			/* translators: 1: time ago, 2: time ago. */
			$lines[] = sprintf( __( 'First seen %1$s, last %2$s.', 'dadsfam-login-security' ), self::ago( $first ), self::ago( $last ) );
			$lines[] = $in
				/* translators: %s: number. */
				? sprintf( _n( '%s sign-in from there succeeded, so a real person may use this network.', '%s sign-ins from there succeeded, so real people may use this network.', $in, 'dadsfam-login-security' ), number_format_i18n( $in ) )
				: __( 'None of them got in.', 'dadsfam-login-security' );
			if ( $tries ) {
				$lines[] = sprintf(
					/* translators: 1: number, 2: number, 3: number. */
					__( 'Of the wrong passwords, %1$s scored like a bot, %2$s I could not score, and %3$s looked like a person typing.', 'dadsfam-login-security' ),
					number_format_i18n( $bots ),
					number_format_i18n( $none ),
					number_format_i18n( max( 0, $tries - $bots - $none ) )
				);
			}
		}
		$actions = array();
		$ban     = DFLS_Autopilot::banned( long2ip( $net + 1 ) );
		$mine    = '';
		foreach ( (array) get_option( 'dfls_ap_journal', array() ) as $j ) {
			if ( is_array( $j ) && isset( $j['text'], $j['t'] ) && 'block' === (string) $j['kind'] && false !== strpos( (string) $j['text'], $cidr ) ) {
				$mine = sprintf(
					/* translators: 1: what it did and why, 2: time ago. */
					__( '%1$s (%2$s ago)', 'dadsfam-login-security' ),
					(string) $j['text'],
					human_time_diff( (int) $j['t'], time() )
				);
				break;
			}
		}
		if ( $ban ) {
			$lines[] = sprintf(
				/* translators: %s: time span. */
				__( 'Blocked right now by me, for another %s.', 'dadsfam-login-security' ),
				human_time_diff( time(), (int) $ban['until'] )
			);
			$actions[] = self::button(
				/* translators: %s: network. */
				sprintf( __( 'Undo: unblock %s', 'dadsfam-login-security' ), $cidr ),
				'lift_network',
				$cidr,
				/* translators: %s: network. */
				sprintf( __( 'Lift the block on %s? It will not be blocked again for a week.', 'dadsfam-login-security' ), $cidr )
			);
		} elseif ( DFLS_Plugin::is_blacklisted( long2ip( $net + 1 ) ) ) {
			$lines[] = __( 'Blocked for good: it is on your deny list.', 'dadsfam-login-security' );
		} elseif ( $ips && $in ) {
			$lines[] = __( 'Not blocked, and I would not block it: real people sign in from there.', 'dadsfam-login-security' );
		} elseif ( $ips ) {
			$lines[]   = __( 'Not blocked right now.', 'dadsfam-login-security' );
			$actions[] = self::button(
				/* translators: %s: network. */
				sprintf( __( 'Block %s', 'dadsfam-login-security' ), $cidr ),
				'block_range',
				$cidr,
				/* translators: %s: network. */
				sprintf( __( 'Block every address in %s from your sign-in page?', 'dadsfam-login-security' ), $cidr )
			);
		}
		if ( '' !== $mine ) {
			$lines[] = $mine;
		}
		return self::reply( implode( "\n", $lines ), $actions, array( __( 'Which accounts are being targeted?', 'dadsfam-login-security' ), __( 'What did you do by yourself?', 'dadsfam-login-security' ) ) );
	}

	/**
	 * The person the admin picked last time this first name was ambiguous, if still among them.
	 *
	 * @param string $word  The name as typed.
	 * @param array  $found Matching users.
	 * @return WP_User|null
	 */
	private static function name_pick( $word, array $found ) {
		$names = get_option( self::NAMES, array() );
		$key   = strtolower( trim( (string) $word ) );
		if ( ! is_array( $names ) || empty( $names[ $key ]['u'] ) ) {
			return null;
		}
		foreach ( $found as $u ) {
			if ( (int) $u->ID === (int) $names[ $key ]['u'] ) {
				$others = array();
				foreach ( $found as $x ) {
					if ( (int) $x->ID !== (int) $u->ID ) {
						$others[] = $x;
					}
				}
				self::$name_alternates = $others;
				++$names[ $key ]['n'];
				update_option( self::NAMES, $names, false );
				return $u;
			}
		}
		return null;
	}

	/**
	 * Remember who the admin meant by a first name.
	 *
	 * @param string $word Name as typed.
	 * @param int    $uid  Person.
	 */
	private static function learn_name( $word, $uid ) {
		$names = get_option( self::NAMES, array() );
		$names = is_array( $names ) ? $names : array();
		$key   = strtolower( trim( (string) $word ) );
		unset( $names[ $key ] );
		$names[ $key ] = array(
			'u' => (int) $uid,
			't' => time(),
			'n' => 0,
		);
		update_option( self::NAMES, array_slice( $names, -100, null, true ), false );
	}

	/**
	 * Sort a person's recent log rows into their own addresses and strangers'.
	 * An address is theirs if they signed in from it, or if its wrong
	 * passwords looked like a person typing — never one the Brain judged a bot.
	 *
	 * @param array $rows Log rows (ip, status, label, score, user_agent).
	 * @return array bad, ips, theirs, strangers, ua
	 */
	private static function classify( array $rows ) {
		$own    = array();
		$scored = array();
		$ips    = array();
		$bot    = array();
		$ua     = array();
		$bad    = 0;
		foreach ( $rows as $r ) {
			$ip = (string) $r->ip;
			if ( '' === $ip ) {
				continue;
			}
			if ( ! isset( $ua[ $ip ] ) && ! empty( $r->user_agent ) && 0 !== strpos( DFLS_Brain::ua_family( (string) $r->user_agent ), 'other' ) ) {
				$ua[ $ip ] = (string) $r->user_agent;
			}
			if ( in_array( (string) $r->status, self::THEM, true ) || 'h' === (string) $r->label ) {
				$own[ $ip ] = true;
			} elseif ( 'failed' === (string) $r->status ) {
				++$bad;
				$ips[ $ip ] = true;
				if ( null !== $r->score && '' !== $r->score && (int) $r->score > 0 ) {
					$scored[ $ip ] = true; // The Brain judged it (it was not left unscored).
				}
				if ( 'a' === (string) $r->label || ( null !== $r->score && '' !== $r->score && (int) $r->score >= DFLS_Brain::likely_line() ) ) {
					$bot[ $ip ] = true;
				}
			}
		}
		// A wrong try is theirs only with evidence: an address they used, or a browser they used.
		// Tries from one or two addresses that the Brain judged and found person-like get the
		// benefit of the doubt (a new phone), whatever strangers did meanwhile; with no history at
		// all, so do unjudged ones. Unjudged tries rotating through many addresses never do.
		$fam = array();
		foreach ( $rows as $r ) {
			if ( isset( $own[ (string) $r->ip ] ) && ! empty( $r->user_agent ) ) {
				$fam[ DFLS_Brain::ua_family( (string) $r->user_agent ) ] = true;
			}
		}
		$human  = array_diff_key( $ips, $bot );
		$judged = array_intersect_key( $human, $scored ); // Only addresses the Brain judged person-like.
		$theirs = $own;
		foreach ( array_keys( $human ) as $ip ) {
			$f = isset( $ua[ $ip ] ) ? DFLS_Brain::ua_family( (string) $ua[ $ip ] ) : '';
			if ( ( '' !== $f && isset( $fam[ $f ] ) ) || ( isset( $scored[ $ip ] ) && count( $judged ) <= 2 ) || ( ! $own && count( $human ) <= 2 ) ) {
				$theirs[ $ip ] = true;
			}
		}
		return array(
			'bad'       => $bad,
			'ips'       => $ips,
			'theirs'    => $theirs,
			'strangers' => array_diff_key( $ips, $theirs ),
			'ua'        => $ua,
		);
	}

	/**
	 * @param array  $e Entities.
	 * @param string $q Normalised question.
	 */
	private static function unlock( array $e, $q = '' ) {
		if ( $e['ips'] ) {
			$ip = $e['ips'][0];
			$r  = self::about_ip( $ip );
			if ( ! DFLS_Plugin::instance()->protection->is_locked( $ip ) && ! DFLS_Autopilot::banned( $ip ) ) {
				/* translators: %s: IP address. */
				$r['text'] = sprintf( __( '%s is not locked out, so it can already try again.', 'dadsfam-login-security' ), $ip ) . "\n" . $r['text'];
			}
			return $r;
		}
		if ( $e['user'] ) {
			// "Why can't Sarah sign in?" wants the story; "unlock her" wants the button.
			return preg_match( '/\b(why|how come|what|hoekom|waarom|wat)\b/', $q ) ? self::about_user( $e['user'] ) : self::unlock_person( $e['user'] );
		}
		if ( $e['all'] ) {
			return self::reply(
				__( 'I can end every lockout and lift every Autopilot block at once. Real attackers will simply be locked out again if they keep going.', 'dadsfam-login-security' ),
				array( self::button( __( 'Let everyone back in', 'dadsfam-login-security' ), 'unlock_all' ) )
			);
		}
		return self::lockouts();
	}

	/**
	 * Short and to the point: where they are locked out, and the button.
	 *
	 * @param WP_User $user Person.
	 */
	private static function unlock_person( $user ) {
		global $wpdb;
		$name  = $user->display_name ? $user->display_name : $user->user_login;
		$since = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - DAY_IN_SECONDS );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT ip, status, label, score, user_agent FROM {$wpdb->prefix}dfls_log WHERE ( username = %s OR username = %s ) AND status IN ('failed','lockout','success','blocked') AND log_time >= %s ORDER BY id DESC LIMIT 60", $user->user_login, $user->user_email, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, on request.
		$c     = self::classify( (array) $rows );
		$where = array();
		foreach ( array_keys( $c['theirs'] ) as $ip ) {
			if ( DFLS_Plugin::instance()->protection->is_locked( (string) $ip ) ) {
				$where[] = $ip . ( isset( $c['ua'][ $ip ] ) ? ' (' . DFLS_Brain::family_label( DFLS_Brain::ua_family( $c['ua'][ $ip ] ) ) . ')' : '' );
			}
		}
		$focus = array( 'focus' => array( 'user' => (int) $user->ID ) );
		if ( ! $where ) {
			/* translators: %s: name. */
			return self::reply( sprintf( __( '%s is not locked out anywhere, so they can sign in right now. If it still does not work, it is the password: the “Lost your password?” link on the sign-in page sends a new one.', 'dadsfam-login-security' ), $name ), array(), array(), $focus );
		}
		return self::reply(
			/* translators: 1: name, 2: addresses and browsers. */
			sprintf( __( 'Ready: this lets %1$s back in at %2$s straight away. Bots that were guessing the password stay locked out.', 'dadsfam-login-security' ), $name, implode( ', ', $where ) ),
			/* translators: %s: name. */
			array( self::button( sprintf( __( 'Let %s back in', 'dadsfam-login-security' ), $name ), 'unlock_user', (string) $user->ID ) ),
			array(),
			$focus
		);
	}

	/**
	 * @param array $e Entities.
	 */
	private static function block( array $e ) {
		if ( $e['range'] ) {
			/* translators: %s: network. */
			return self::reply( sprintf( __( 'Block the whole network %s? Nobody from it will be able to try your sign-in page. I will refuse if your own address or anything on your allow list is inside it.', 'dadsfam-login-security' ), $e['range'] ), array( self::button( __( 'Block it for good', 'dadsfam-login-security' ), 'block_range', $e['range'] ) ) );
		}
		if ( $e['ips'] ) {
			$ip = $e['ips'][0];
			if ( DFLS_Plugin::get_ip() === $ip ) {
				return self::reply( __( 'That is the address you are using right now, so I will not block it — you would lock yourself out.', 'dadsfam-login-security' ) );
			}
			if ( DFLS_Plugin::is_whitelisted( $ip ) ) {
				return self::reply( __( 'That address is on your allow list. Take it off the allow list first if you really want to block it.', 'dadsfam-login-security' ) );
			}
			/* translators: %s: IP address. */
			return self::reply( sprintf( __( 'Block %s for good? It will be turned away every time, before a password is even checked.', 'dadsfam-login-security' ), $ip ), array( self::button( __( 'Block it', 'dadsfam-login-security' ), 'block_ip', $ip ) ), array(), array( 'focus' => array( 'ip' => $ip ) ) );
		}
		return self::reply( __( 'Tell me which address or network to block, for example “block 45.155.205.233” or “block 45.155.205.0/24”.', 'dadsfam-login-security' ), array(), array( __( 'Who is attacking me?', 'dadsfam-login-security' ) ) );
	}

	/**
	 * @param array $e Entities.
	 */
	private static function allow( array $e ) {
		$ip = $e['ips'] ? $e['ips'][0] : ( $e['me'] ? DFLS_Plugin::get_ip() : '' );
		if ( '' === $ip ) {
			return self::reply( __( 'Tell me which address to trust, for example “never lock 203.0.113.7 out” — or say “never lock me out” for the address you are using now.', 'dadsfam-login-security' ) );
		}
		if ( DFLS_Plugin::is_whitelisted( $ip ) ) {
			/* translators: %s: IP address. */
			return self::reply( sprintf( __( '%s is already on your allow list, so it can never be locked out.', 'dadsfam-login-security' ), $ip ) );
		}
		/* translators: %s: IP address. */
		return self::reply( sprintf( __( 'Put %s on your allow list? It will never be locked out, whatever happens.', 'dadsfam-login-security' ), $ip ), array( self::button( __( 'Never lock it out', 'dadsfam-login-security' ), 'allow_ip', $ip ) ), array(), array( 'focus' => array( 'ip' => $ip ) ) );
	}

	/**
	 * @param string $q Normalised question.
	 */
	private static function settings( $q ) {
		$current = DFLS_Plugin::current_preset();
		if ( preg_match( '/\b(strict|stricter|tighter|harder|tougher|strenger|streng)\b/', $q ) ) {
			return self::reply( self::level_text( 'strict' ) . ' ' . __( 'Recognised browsers are still never locked out, so your people are safe either way.', 'dadsfam-login-security' ), array( self::button( __( 'Switch to Strict', 'dadsfam-login-security' ), 'preset', 'strict' ) ) );
		}
		if ( preg_match( '/\b(relaxed|looser|softer|easier|gentler|ontspanne)\b/', $q ) ) {
			return self::reply( self::level_text( 'relaxed' ) . ' ' . __( 'Good for sites where people often forget passwords.', 'dadsfam-login-security' ), array( self::button( __( 'Switch to Relaxed', 'dadsfam-login-security' ), 'preset', 'relaxed' ) ) );
		}
		if ( preg_match( '/\b(balanced|normal|default|recommended)\b/', $q ) ) {
			return self::reply( self::level_text( 'balanced' ) . ' ' . __( 'It is what most sites need.', 'dadsfam-login-security' ), array( self::button( __( 'Switch to Balanced', 'dadsfam-login-security' ), 'preset', 'balanced' ) ) );
		}
		$features = array(
			'autopilot'        => array( '/\bauto ?pilot\b|\bshields?\b/', __( 'the Autopilot', 'dadsfam-login-security' ) ),
			'brain_act'        => array( '/\block (bots )?out sooner\b|\bfirst try\b|\bact\b/', __( 'locking obvious bots out on the first try', 'dadsfam-login-security' ) ),
			'rescue_email'     => array( '/\bunlock links?\b|\bemail links?\b|\brescue\b|\bontsluitskakels?\b/', __( 'unlock links by email', 'dadsfam-login-security' ) ),
			'self_repair'      => array( '/\bself ?repair\b|\bfix (problems|itself)\b|\bselfherstel\b/', __( 'self-repair', 'dadsfam-login-security' ) ),
			'trusted_browsers' => array( '/\b(recognised|recognized|trusted) browsers?\b|\bherkende blaaiers?\b/', __( 'recognised browsers', 'dadsfam-login-security' ) ),
			'disable_xmlrpc'   => array( '/\bxml ?rpc\b/', __( 'blocking XML-RPC', 'dadsfam-login-security' ) ),
			'weekly_letter'    => array( '/\bweekly\b|\bmonday\b|\bweeklikse\b|\bmaandag\b/', __( 'the weekly email', 'dadsfam-login-security' ) ),
			'notify_admin'     => array( '/\b(lockout )?(alerts?|emails?)\b|e-posse\b/', __( 'lockout emails', 'dadsfam-login-security' ) ),
			'brain_enabled'    => array( '/\bbrain\b|\bbrein\b/', __( 'the Brain', 'dadsfam-login-security' ) ),
		);
		$off      = (bool) preg_match( '/\b(disable|stop|pause|no more|afskakel)\b|\b(turn|switch|skakel|sit) (\S+ ){0,3}(off|af)\b/', $q );
		$on       = (bool) preg_match( '/\b(enable|start|resume|aanskakel)\b|\b(turn|switch|skakel|sit) (\S+ ){0,3}(on|aan)\b/', $q );
		foreach ( $features as $key => $f ) {
			if ( preg_match( $f[0], $q ) && ( $on || $off ) ) {
				$want = $on;
				$now  = (bool) DFLS_Plugin::get( $key, 0 );
				if ( $now === $want ) {
					return self::reply(
						$want
							/* translators: %s: feature. */
							? sprintf( __( 'Nothing to do: %s is already on.', 'dadsfam-login-security' ), $f[1] )
							/* translators: %s: feature. */
							: sprintf( __( 'Nothing to do: %s is already off.', 'dadsfam-login-security' ), $f[1] )
					);
				}
				return self::reply(
					$want
						/* translators: %s: feature. */
						? sprintf( __( 'Switch %s on?', 'dadsfam-login-security' ), $f[1] )
						/* translators: %s: feature. */
						: sprintf( __( 'Switch %s off? I recommend keeping it on — it only ever protects real people.', 'dadsfam-login-security' ), $f[1] ),
					array( self::button( $want ? __( 'Switch it on', 'dadsfam-login-security' ) : __( 'Switch it off', 'dadsfam-login-security' ), 'setting', $key . ':' . ( $want ? '1' : '0' ) ) )
				);
			}
		}
		// "Is the Autopilot on?": say how it is, and offer to switch on what is off.
		if ( preg_match( '/\b(is|are) (the |my )?(\S+ ){0,3}(on|off|enabled|disabled|active|running|working|blocked|switched on|switched off)\b/', $q ) ) {
			foreach ( $features as $key => $f ) {
				if ( preg_match( $f[0], $q ) ) {
					if ( (bool) DFLS_Plugin::get( $key, 0 ) ) {
						/* translators: %s: feature. */
						return self::reply( sprintf( __( 'Yes. Switched on: %s.', 'dadsfam-login-security' ), $f[1] ) );
					}
					return self::reply(
						/* translators: %s: feature. */
						sprintf( __( 'No. Switched off: %s.', 'dadsfam-login-security' ), $f[1] ),
						array( self::button( __( 'Switch it on', 'dadsfam-login-security' ), 'setting', $key . ':1' ) )
					);
				}
			}
		}
		$labels = array(
			'relaxed'  => __( 'Relaxed', 'dadsfam-login-security' ),
			'balanced' => __( 'Balanced', 'dadsfam-login-security' ),
			'strict'   => __( 'Strict', 'dadsfam-login-security' ),
			'custom'   => __( 'Custom', 'dadsfam-login-security' ),
		);
		return self::reply(
			/* translators: %s: protection level. */
			sprintf( __( 'Your protection level is %s. Say “make it stricter”, “switch to relaxed”, or “turn off the Autopilot” and I will set it up.', 'dadsfam-login-security' ), isset( $labels[ $current ] ) ? $labels[ $current ] : $current ),
			array( self::link( __( 'Open the settings', 'dadsfam-login-security' ), self::url( 'dfls-settings' ) ) ),
			array( __( 'Make it stricter', 'dadsfam-login-security' ), __( 'What is the Autopilot?', 'dadsfam-login-security' ) )
		);
	}

	/**
	 * @param string $slug Preset.
	 * @return string What that protection level does, in numbers.
	 */
	private static function level_text( $slug ) {
		$presets = DFLS_Plugin::presets();
		if ( ! isset( $presets[ $slug ] ) ) {
			return '';
		}
		$v = $presets[ $slug ]['values'];
		return sprintf(
			/* translators: 1: level, 2: tries, 3: minutes, 4: minutes, 5: time-outs, 6: long time-out. */
			__( '%1$s: %2$s wrong passwords within %3$s minutes gives a %4$s-minute time-out; after %5$s time-outs it lasts %6$s.', 'dadsfam-login-security' ),
			$presets[ $slug ]['label'],
			number_format_i18n( (int) $v['max_retries'] ),
			number_format_i18n( (int) $v['retry_window'] ),
			number_format_i18n( (int) $v['lockout_duration'] ),
			number_format_i18n( (int) $v['max_lockouts'] ),
			human_time_diff( 0, (int) $v['extended_duration'] * MINUTE_IN_SECONDS )
		);
	}

	private static function repair() {
		$doc = DFLS_Doctor::summary();
		return self::reply(
			$doc['sentence'] . "\n" . __( 'I can check everything again now and fix what is safe to fix by myself.', 'dadsfam-login-security' ),
			array( self::button( __( 'Check everything now', 'dadsfam-login-security' ), 'repair' ) )
		);
	}

	private static function brain() {
		$sum   = DFLS_Brain::summary();
		$check = DFLS_Brain::self_check();
		/* translators: 1: sign-ins, 2: attacks, 3: people, 4: browsers. */
		$many = __( 'I have learned from %1$s real sign-ins and %2$s attacks on this site, and I recognise %3$s people and %4$s of their browsers.', 'dadsfam-login-security' );
		/* translators: 1: sign-ins, 2: attacks, 3: people (always one), 4: browsers. */
		$one = __( 'I have learned from %1$s real sign-ins and %2$s attacks on this site, and I recognise %3$s person and %4$s of their browsers.', 'dadsfam-login-security' );
		// "1 person" wherever the singular reads in the language in use; otherwise keep the translated sentence.
		$use_one = 1 === (int) $sum['people'] && ( 0 !== strpos( $one, 'I have learned from' ) || 0 === strpos( $many, 'I have learned from' ) );
		/* translators: 1: real sign-ins, e.g. "1 real sign-in"; 2: attacks, e.g. "1 attack"; 3: people, e.g. "1 person"; 4: browsers. */
		$fresh = __( 'I have learned from %1$s and %2$s on this site, and I recognise %3$s and %4$s of their browsers.', 'dadsfam-login-security' );
		$lines = array(
			DFLS_Plugin::reads( $fresh, $many, 'I have learned from' )
				? sprintf( $fresh, DFLS_Plugin::count_of( $sum['learned_h'], 'real_signin' ), DFLS_Plugin::count_of( $sum['learned_a'], 'attack' ), DFLS_Plugin::count_of( $sum['people'], 'person' ), number_format_i18n( $sum['browsers'] ) )
				: sprintf( $use_one ? $one : $many, number_format_i18n( $sum['learned_h'] ), number_format_i18n( $sum['learned_a'] ), number_format_i18n( $sum['people'] ), number_format_i18n( $sum['browsers'] ) ),
			$check['sentence'],
		);
		$names = DFLS_Brain::learned_names();
		if ( $names ) {
			/* translators: %s: usernames. */
			$lines[] = sprintf( __( 'Usernames I worked out that only bots use: %s.', 'dadsfam-login-security' ), implode( ', ', array_slice( array_keys( $names ), 0, 8 ) ) );
		}
		$taught = 'af' !== self::$lang_now ? count( self::phrases() ) : 0; // English only: no English in an Afrikaans answer.
		if ( $taught ) {
			/* translators: %s: number. */
			$lines[] = sprintf( _n( 'You taught me %s new way of asking, and I remember it.', 'You taught me %s new ways of asking, and I remember them.', $taught, 'dadsfam-login-security' ), number_format_i18n( $taught ) );
		}
		$top = array();
		foreach ( $sum['signals'] as $s ) {
			if ( $s['weight'] > 0 && count( $top ) < 3 ) {
				$top[] = $s['label'];
			}
		}
		if ( $top ) {
			/* translators: %s: signals. */
			$lines[] = sprintf( __( 'The strongest signs of a bot on this site: %s.', 'dadsfam-login-security' ), implode( '; ', $top ) );
		}
		return self::reply(
			implode( "\n", $lines ),
			array(),
			'af' !== self::$lang_now
				? array( __( 'What did you do by yourself?', 'dadsfam-login-security' ), __( 'What have you learned?', 'dadsfam-login-security' ), __( 'Which accounts are being targeted?', 'dadsfam-login-security' ) )
				: array( __( 'What did you do by yourself?', 'dadsfam-login-security' ), __( 'Which accounts are being targeted?', 'dadsfam-login-security' ) ),
			array(
				'stats' => array(
					self::stat( __( 'Attempts judged', 'dadsfam-login-security' ), (int) $check['judged'], 'neutral' ),
					self::stat( __( 'Real people doubted', 'dadsfam-login-security' ), (int) $check['false_alarms'], $check['false_alarms'] ? 'bad' : 'good' ),
					self::stat( __( 'People it knows', 'dadsfam-login-security' ), (int) $sum['people'], 'good' ),
					/* translators: %s: percent. */
					self::stat( __( 'Certainty before it acts', 'dadsfam-login-security' ), sprintf( __( '%s%%', 'dadsfam-login-security' ), number_format_i18n( $check['likely'] ) ), 'neutral' ),
				),
			)
		);
	}

	/**
	 * @param int $days Span.
	 */
	private static function targeted( $days ) {
		$list = DFLS_Brain::targeted_accounts( $days, 5 );
		if ( empty( $list ) ) {
			/* translators: %s: time span. */
			return self::reply( sprintf( __( '%s none of your real accounts had its password guessed. Bots only tried usernames that do not exist here.', 'dadsfam-login-security' ), self::span( $days ) ) );
		}
		/* translators: %s: time span. */
		$lines = array( sprintf( __( '%s these real accounts had their passwords guessed:', 'dadsfam-login-security' ), self::span( $days ) ) );
		foreach ( $list as $t ) {
			$lines[] = '• ' . sprintf(
				/* translators: 1: name, 2: wrong passwords phrase, 3: number of addresses phrase. */
				__( '%1$s: %2$s %3$s', 'dadsfam-login-security' ),
				$t['name'],
				/* translators: %s: number. */
				sprintf( _n( '%s wrong password', '%s wrong passwords', $t['tries'], 'dadsfam-login-security' ), number_format_i18n( $t['tries'] ) ),
				/* translators: %s: number. */
				sprintf( _n( 'from %s address', 'from %s addresses', $t['ips'], 'dadsfam-login-security' ), number_format_i18n( $t['ips'] ) )
			);
		}
		$lines[] = __( 'Recognised browsers keep these people getting in. Give these accounts strong passwords; with Pro, switch on two-factor codes or the smart sign-in check for them.', 'dadsfam-login-security' );
		$first   = reset( $list );
		return self::reply( implode( "\n", $lines ), array( self::pro_link( __( 'Set up two-factor', 'dadsfam-login-security' ) ) ), array(), array( 'focus' => array( 'user' => (int) $first['user']->ID ) ) );
	}

	/**
	 * @param int $days Span.
	 */
	private static function people( $days ) {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - ( max( 1, (int) $days ) * DAY_IN_SECONDS ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT username, ip, user_agent, log_time FROM {$wpdb->prefix}dfls_log WHERE status = 'success' AND log_time >= %s ORDER BY id DESC LIMIT 30", $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, on request.
		if ( empty( $rows ) ) {
			return self::reply( __( 'Nobody has signed in during that time.', 'dadsfam-login-security' ) );
		}
		$seen  = array();
		$lines = array( __( 'Who signed in:', 'dadsfam-login-security' ) );
		foreach ( $rows as $r ) {
			$key = strtolower( (string) $r->username );
			if ( isset( $seen[ $key ] ) || count( $seen ) >= 8 ) {
				continue;
			}
			$seen[ $key ] = true;
			$u            = DFLS_Brain::user_for( (string) $r->username );
			$lines[]      = '• ' . sprintf(
				/* translators: 1: name, 2: time ago, 3: browser, 4: address. */
				__( '%1$s — %2$s, %3$s, from %4$s', 'dadsfam-login-security' ),
				$u ? ( $u->display_name ? $u->display_name : $u->user_login ) : $r->username,
				self::ago( $r->log_time ),
				DFLS_Brain::family_label( DFLS_Brain::ua_family( (string) $r->user_agent ) ),
				$r->ip
			);
		}
		return self::reply( implode( "\n", $lines ), array(), array( __( 'Who is signed in right now?', 'dadsfam-login-security' ) ) );
	}

	/** The most recent break-in attempt. */
	private static function last_attack() {
		global $wpdb;
		$r = $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}dfls_log WHERE status IN ('failed','lockout','blocked') AND label <> 'h' ORDER BY id DESC LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, no user input.
		if ( ! $r ) {
			return self::reply( __( 'There has not been a single break-in attempt since the activity log started. Quiet is good.', 'dadsfam-login-security' ) );
		}
		list( , , $say ) = DFLS_Brain::row_story( $r );
		$lines           = array(
			sprintf(
				/* translators: 1: time ago, 2: IP address, 3: username. */
				__( 'The last one was %1$s: %2$s tried “%3$s”.', 'dadsfam-login-security' ),
				self::ago( $r->log_time ),
				$r->ip,
				'' !== (string) $r->username ? $r->username : '?'
			),
		);
		if ( '' !== $say ) {
			$lines[] = $say;
		}
		$actions = array();
		$ip      = (string) $r->ip;
		if ( DFLS_Plugin::instance()->protection->is_locked( $ip ) ) {
			$lines[] = __( 'It is still locked out.', 'dadsfam-login-security' );
		} elseif ( DFLS_Autopilot::banned( $ip ) ) {
			$lines[] = __( 'Its whole network is being held back by the Autopilot.', 'dadsfam-login-security' );
		}
		if ( '' !== $ip && DFLS_Plugin::get_ip() !== $ip && ! DFLS_Plugin::is_whitelisted( $ip ) && ! DFLS_Plugin::is_blacklisted( $ip ) ) {
			/* translators: %s: IP address. */
			$actions[] = self::button( sprintf( __( 'Block %s for good', 'dadsfam-login-security' ), $ip ), 'block_ip', $ip, __( 'Add this address to the deny list?', 'dadsfam-login-security' ) );
		}
		return self::reply( implode( "\n", $lines ), $actions, array( __( 'Tell me more about it', 'dadsfam-login-security' ), __( 'When do they attack?', 'dadsfam-login-security' ) ), array( 'focus' => array( 'ip' => $ip ) ) );
	}

	/** When the attacks come. */
	private static function rhythm() {
		$r = DFLS_Brain::rhythm();
		if ( $r['total'] < 10 ) {
			return self::reply( __( 'There have not been enough break-in attempts in the last month to see a pattern. Quiet is good — and I watch around the clock either way.', 'dadsfam-login-security' ) );
		}
		$day   = date_i18n( 'l', mktime( 0, 0, 0, 1, 5 + (int) $r['peak_day'], 2026 ) );
		$hour  = date_i18n( 'ga', mktime( (int) $r['peak_hour'], 0, 0, 1, 1, 2026 ) );
		$quiet = date_i18n( 'ga', mktime( (int) $r['quiet_hour'], 0, 0, 1, 1, 2026 ) );
		$lines = array(
			/* translators: 1: day of the week, 2: time of day, 3: time of day. */
			sprintf( __( 'Most attempts come on %1$s, and around %2$s on any day. The quietest time is around %3$s.', 'dadsfam-login-security' ), $day, $hour, $quiet ),
			__( 'Bots run on timers, so this pattern tends to repeat. I watch around the clock either way, and the Autopilot raises the shields by itself when a wave starts.', 'dadsfam-login-security' ),
		);
		$hours = array();
		for ( $h = 0; $h < 24; $h++ ) {
			$sum = 0;
			for ( $d = 0; $d < 7; $d++ ) {
				$sum += (int) $r['grid'][ $d ][ $h ];
			}
			$hours[] = $sum;
		}
		return self::reply(
			implode( "\n", $lines ),
			array( self::link( __( 'See the heat-map', 'dadsfam-login-security' ), self::url( 'dfls-brain', '#dfls-rhythm' ) ) ),
			array( __( 'Who is attacking me?', 'dadsfam-login-security' ) ),
			array(
				'spark' => array(
					'label'  => __( 'Break-in attempts by hour of the day (midnight → midnight), last 4 weeks', 'dadsfam-login-security' ),
					'values' => $hours,
				),
			)
		);
	}

	/** The address this administrator is using. */
	private static function myip() {
		$ip    = DFLS_Plugin::get_ip();
		$lines = array(
			/* translators: %s: IP address. */
			sprintf( __( 'You are using %s.', 'dadsfam-login-security' ), '' !== $ip ? $ip : '?' ),
		);
		$acts  = array();
		if ( DFLS_Plugin::is_whitelisted( $ip ) ) {
			$lines[] = __( 'It is on your allow list, so you can never be locked out from here.', 'dadsfam-login-security' );
		} else {
			$lines[] = __( 'Your browser is recognised, so your own typos never lock you out — but if you want to be extra safe from here, put this address on the allow list.', 'dadsfam-login-security' );
			$acts[]  = self::button( __( 'Never lock me out from here', 'dadsfam-login-security' ), 'allow_ip', 'me' );
		}
		if ( 2 === DFLS_Brain::net_trust( $ip ) ) {
			$lines[] = __( 'Your people sign in from this network, so the Autopilot will never block it.', 'dadsfam-login-security' );
		}
		return self::reply( implode( "\n", $lines ), $acts, array(), array( 'focus' => array( 'ip' => $ip ) ) );
	}

	/**
	 * @param int $days Span.
	 */
	private static function usernames( $days ) {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - ( max( 1, (int) $days ) * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, on request.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT username, COUNT(*) AS c FROM {$wpdb->prefix}dfls_log WHERE status IN ('failed','lockout') AND label <> 'h' AND username <> '' AND log_time >= %s GROUP BY username ORDER BY c DESC LIMIT 8", $since ) );
		if ( empty( $rows ) ) {
			/* translators: %s: time span. */
			return self::reply( sprintf( __( '%s no bot tried any username here.', 'dadsfam-login-security' ), self::span( $days ) ) );
		}
		/* translators: %s: time span. */
		$lines = array( sprintf( __( '%s, the usernames tried most:', 'dadsfam-login-security' ), self::span( $days ) ) );
		$real  = array();
		foreach ( $rows as $r ) {
			$u = DFLS_Brain::user_for( (string) $r->username );
			if ( $u ) {
				$real[] = (string) $r->username;
			}
			$lines[] = '• ' . sprintf(
				/* translators: 1: username, 2: number of tries phrase, 3: note. */
				__( '%1$s — %2$s%3$s', 'dadsfam-login-security' ),
				$r->username,
				/* translators: %s: number. */
				sprintf( _n( '%s try', '%s tries', (int) $r->c, 'dadsfam-login-security' ), number_format_i18n( (int) $r->c ) ),
				$u ? ' ' . __( '(a real account here)', 'dadsfam-login-security' ) : ''
			);
		}
		$lines[] = $real
			? __( 'Some of these are real accounts, so give them strong passwords — or two-factor codes with Pro.', 'dadsfam-login-security' )
			: __( 'None of them is a real account here, so those tries could never work.', 'dadsfam-login-security' );
		$learned = DFLS_Brain::learned_names();
		if ( $learned ) {
			/* translators: %s: usernames. */
			$lines[] = sprintf( __( 'Names I worked out only bots use (one try locks them out): %s.', 'dadsfam-login-security' ), implode( ', ', array_slice( array_keys( $learned ), 0, 8 ) ) );
		}
		return self::reply( implode( "\n", $lines ), array(), array( __( 'Which accounts are being targeted?', 'dadsfam-login-security' ) ) );
	}

	/**
	 * People with a live sign-in session.
	 *
	 * @return array list of user, count, since, ua, ip
	 */
	private static function online_people() {
		$users = get_users(
			array(
				'meta_key'     => 'session_tokens', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small admin-only lookup, capped at 200.
				'meta_compare' => 'EXISTS',
				'number'       => 200,
				'fields'       => array( 'ID', 'user_login', 'display_name' ),
			)
		);
		$out   = array();
		foreach ( $users as $u ) {
			$sessions = WP_Session_Tokens::get_instance( (int) $u->ID )->get_all();
			if ( empty( $sessions ) ) {
				continue;
			}
			$latest = array( 'login' => 0 );
			foreach ( $sessions as $s ) {
				if ( isset( $s['login'] ) && (int) $s['login'] > (int) $latest['login'] ) {
					$latest = $s;
				}
			}
			$out[] = array(
				'user'  => $u,
				'name'  => $u->display_name ? $u->display_name : $u->user_login,
				'count' => count( $sessions ),
				'since' => (int) $latest['login'],
				'ua'    => isset( $latest['ua'] ) ? (string) $latest['ua'] : '',
				'ip'    => isset( $latest['ip'] ) ? (string) $latest['ip'] : '',
			);
		}
		usort(
			$out,
			function ( $x, $y ) {
				return $y['since'] <=> $x['since'];
			}
		);
		return $out;
	}

	private static function online() {
		$list = self::online_people();
		$me   = get_current_user_id();
		if ( empty( $list ) ) {
			return self::reply( __( 'Nobody is signed in right now.', 'dadsfam-login-security' ) );
		}
		/* translators: %s: number of people. */
		$lines   = array( sprintf( _n( '%s person is signed in right now:', '%s people are signed in right now:', count( $list ), 'dadsfam-login-security' ), number_format_i18n( count( $list ) ) ) );
		$actions = array();
		foreach ( array_slice( $list, 0, 8 ) as $o ) {
			$lines[] = '• ' . sprintf(
				/* translators: 1: name, 2: number of devices phrase, 3: time ago, 4: browser. */
				__( '%1$s — %2$s, since %3$s ago (%4$s)', 'dadsfam-login-security' ),
				(int) $o['user']->ID === $me ? __( 'You', 'dadsfam-login-security' ) : $o['name'],
				/* translators: %s: number. */
				sprintf( _n( '%s device', '%s devices', $o['count'], 'dadsfam-login-security' ), number_format_i18n( $o['count'] ) ),
				human_time_diff( $o['since'], time() ),
				DFLS_Brain::family_label( DFLS_Brain::ua_family( $o['ua'] ) )
			);
			if ( (int) $o['user']->ID !== $me && count( $actions ) < 2 ) {
				/* translators: %s: name. */
				$actions[] = self::button( sprintf( __( 'Sign %s out everywhere', 'dadsfam-login-security' ), $o['name'] ), 'signout_user', (string) $o['user']->ID, __( 'End every session this person has, on every device?', 'dadsfam-login-security' ) );
			}
		}
		return self::reply( implode( "\n", $lines ), $actions, array( __( 'Who signed in today?', 'dadsfam-login-security' ) ) );
	}

	/**
	 * "Sarah lost her phone — sign her out everywhere."
	 *
	 * @param array  $e Entities.
	 * @param string $q Normalised question.
	 */
	private static function signout( array $e, $q ) {
		$user = $e['user'];
		if ( ! $user && ( $e['me'] || preg_match( '/\b(my|i)\b/', $q ) ) ) {
			$user = wp_get_current_user();
		}
		if ( ! $user || ! $user->ID ) {
			return self::reply( __( 'Tell me who, for example “sign Sarah out of every device”. Use it when a phone or laptop is lost or stolen.', 'dadsfam-login-security' ), array(), array( __( 'Who is signed in right now?', 'dadsfam-login-security' ) ) );
		}
		$name     = $user->display_name ? $user->display_name : $user->user_login;
		$sessions = count( WP_Session_Tokens::get_instance( $user->ID )->get_all() );
		$self     = get_current_user_id() === (int) $user->ID;
		$lines    = array(
			$self
				/* translators: %s: number of devices phrase. */
				? sprintf( __( 'You are signed in on %s. I can sign you out everywhere except this browser.', 'dadsfam-login-security' ), sprintf( _n( '%s device', '%s devices', $sessions, 'dadsfam-login-security' ), number_format_i18n( $sessions ) ) )
				/* translators: 1: name, 2: number of devices phrase. */
				: sprintf( __( '%1$s is signed in on %2$s. I can end every one of those sessions now.', 'dadsfam-login-security' ), $name, sprintf( _n( '%s device', '%s devices', $sessions, 'dadsfam-login-security' ), number_format_i18n( $sessions ) ) ),
			__( 'If a phone or laptop was stolen, also change the password — and forget its browsers so it is treated as a stranger.', 'dadsfam-login-security' ),
		);
		$actions  = array(
			self::button( $self ? __( 'Sign me out everywhere else', 'dadsfam-login-security' ) : __( 'Sign out of every device', 'dadsfam-login-security' ), 'signout_user', (string) $user->ID, __( 'End these sessions now?', 'dadsfam-login-security' ) ),
			$self
				? self::button( __( 'Forget my browsers', 'dadsfam-login-security' ), 'forget_browsers', (string) $user->ID, __( 'Forget every browser this person has signed in with?', 'dadsfam-login-security' ) )
				/* translators: %s: name. */
				: self::button( sprintf( __( 'Forget %s’s browsers', 'dadsfam-login-security' ), $name ), 'forget_browsers', (string) $user->ID, __( 'Forget every browser this person has signed in with?', 'dadsfam-login-security' ) ),
		);
		return self::reply( implode( "\n", $lines ), $actions, array(), array( 'focus' => array( 'user' => (int) $user->ID ) ) );
	}

	/** @return array topic => array( pattern, plain-English explanation ). */
	private static function kb() {
		return array(
			'autopilot'  => array( '/auto ?pilot|shields?|skilde/', __( 'The Autopilot watches the whole site, not one address. When attacks spike it raises the shields — strangers get half the usual tries and a longer time-out — and keeps attacking networks away for a while. Once it has been quiet for an hour it lowers everything again by itself. Networks your people use are never blocked.', 'dadsfam-login-security' ) ),
			'names'      => array( '/bot (user)?names|usernames only bots|learned names|botname/', __( 'When several different addresses try a username nobody here has, I learn that only bots use it, and from then on one try locks them out. Never on a network your people use, and never a name close to a real person’s.', 'dadsfam-login-security' ) ),
			'brain'      => array( '/\bbrain\b|\bai\b|artificial|intelligence|\byou\b|\bbrein\b|\bjy\b|\bki\b/', __( 'I am this plugin’s own intelligence, running on your site. I learn what your real people look like (their browsers and networks) and what bots do, judge every wrong password, forgive real people’s typos, lock obvious bots out on the first try and check my own work. Nothing is ever sent to an AI service.', 'dadsfam-login-security' ) ),
			'lockout'    => array( '/lock ?outs?|locked|time-?outs?|uitsluitings?/', __( 'A lockout is a time-out for one address after too many wrong passwords. It ends by itself; a second one lasts much longer. A browser that has signed in here before is never locked out by its address, and a locked-out person can email themselves an unlock link.', 'dadsfam-login-security' ) ),
			'browser'    => array( '/recogni[sz]ed|trusted browser|browsers?|blaaiers?|herkende/', __( 'When someone signs in with the right password, I remember that browser as a private fingerprint. From then on their typos never count against their address, and a lockout on a shared connection does not stop them.', 'dadsfam-login-security' ) ),
			'xmlrpc'     => array( '/xml ?-?rpc|pingbacks?/', __( 'XML-RPC is an old back door into WordPress. The WordPress app and Jetpack use it — and so do bots that try hundreds of passwords in one request. Pingbacks misuse it. Turn XML-RPC off if you use neither the app nor Jetpack; pingbacks can almost always go.', 'dadsfam-login-security' ) ),
			'twofactor'  => array( '/two factor|passkeys?|authenticator|second step|tweefaktor/', __( 'Two-factor sign-in asks for a second thing after the password — a code from an app or email, or a passkey — so a guessed or stolen password is not enough on its own. It is part of Login Security Pro.', 'dadsfam-login-security' ) ),
			'levels'     => array( '/strict|relaxed|balanced|levels?|presets?|streng|ontspanne|gebalanseer|vlakke?/', self::level_text( 'relaxed' ) . ' ' . self::level_text( 'balanced' ) . ' ' . self::level_text( 'strict' ) ),
			'rescue'     => array( '/unlock links?|rescue|ontsluitskakels?/', __( 'When an address is locked out, the sign-in page offers “Email me an unlock link”. The link goes only to the email address of the account being signed in to, works once, expires soon and only ever unlocks its owner.', 'dadsfam-login-security' ) ),
			'repair'     => array( '/self ?-?repair|doctor|fix(es)? itself|selfherstel/', __( 'Every day and after every update the plugin checks its own setup — missing tables, damaged settings, a proxy setting that makes every visitor look like one address — and fixes what is safe to fix by itself. Anything that needs you is shown with one button.', 'dadsfam-login-security' ) ),
			'lists'      => array( '/allow ?list|whitelist|deny ?list|blacklist|toelaatlys|weierlys/', __( 'The allow list holds addresses that can never be locked out — say “never lock me out”. The deny list holds addresses and networks that are turned away before a password is even checked — say “block 45.155.205.233”.', 'dadsfam-login-security' ) ),
			'honeypot'   => array( '/honey ?pot|trap|lokval/', __( 'An invisible trap field on the sign-in form. People never see it; bots fill in every box, fall in and are blocked.', 'dadsfam-login-security' ) ),
			'captcha'    => array( '/captcha|human check|recaptcha|turnstile|mensetoets/', __( 'A human check (reCAPTCHA, Turnstile and friends) stops scripts before a password is even checked. It is in Login Security Pro. Bots it stops now show up here, and never count against anyone.', 'dadsfam-login-security' ) ),
			'antispam'   => array( '/anti ?spam/', __( 'With DadsFam AntiSpam installed too, I learn from the spammers it catches on your forms: an address caught spamming is treated with suspicion if it then tries to sign in.', 'dadsfam-login-security' ) ),
			'privacy'    => array( '/privacy|popia|gdpr|phone home|my data|what do you store|privaatheid/', __( 'Everything stays on your server. I keep one-way fingerprints of browsers and networks, and the activity log you can see. Nothing is sent to DadsFam, an AI company or anyone else.', 'dadsfam-login-security' ) ),
			'guard'      => array( '/session guard|stolen session|cookie|sessiewag/', __( 'The session guard (Pro) ends a signed-in session the moment it turns up in a different browser on a different network — what a stolen sign-in cookie looks like. The person is emailed straight away.', 'dadsfam-login-security' ) ),
			'smartcheck' => array( '/smart (sign in )?check|email(ed)? code|slim (inteken)?toets/', __( 'The smart sign-in check (Pro) asks for an emailed code only when a sign-in looks unusual — a new browser on a new network, or right after someone was guessing that account’s password. Everyone else just signs in.', 'dadsfam-login-security' ) ),
		);
	}

	/**
	 * @param string $q Normalised question.
	 * @return string The feature it asks about, or ''.
	 */
	private static function explain_topic( $q ) {
		foreach ( self::kb() as $topic => $item ) {
			if ( preg_match( $item[0], $q ) ) {
				return $topic;
			}
		}
		return '';
	}

	/**
	 * What a feature is, in plain English.
	 *
	 * @param string $q Normalised question.
	 */
	private static function explain( $q ) {
		$pro = defined( 'DFLSP_VERSION' );
		$kb  = self::kb();
		foreach ( $kb as $topic => $item ) {
			if ( preg_match( $item[0], $q ) ) {
				$acts = array();
				if ( in_array( $topic, array( 'twofactor', 'captcha', 'guard', 'smartcheck' ), true ) ) {
					$acts[] = self::pro_link( $pro ? __( 'Open Pro settings', 'dadsfam-login-security' ) : __( 'See Login Security Pro', 'dadsfam-login-security' ) );
				} elseif ( 'lists' === $topic || 'lockout' === $topic ) {
					$acts[] = self::button( __( 'Never lock me out from here', 'dadsfam-login-security' ), 'allow_ip', 'me' );
				} elseif ( 'levels' === $topic ) {
					$acts[] = self::link( __( 'Change the level', 'dadsfam-login-security' ), self::url( 'dfls-settings' ) );
				}
				return self::reply( $item[1], $acts, array( __( 'What else can you explain?', 'dadsfam-login-security' ) ) );
			}
		}
		return self::reply(
			__( 'I can explain anything in this plugin: the Brain, the Autopilot, lockouts, recognised browsers, unlock links, self-repair, the allow and deny lists, the invisible trap, XML-RPC, protection levels, and Pro’s two-factor, human check, smart check and session guard. Ask “what is …?”.', 'dadsfam-login-security' ),
			array(),
			array( __( 'What is the Autopilot?', 'dadsfam-login-security' ), __( 'What is a recognised browser?', 'dadsfam-login-security' ) )
		);
	}

	/**
	 * How to do something, with a button to the right place.
	 *
	 * @param string $q Normalised question.
	 */
	private static function howto( $q ) {
		if ( preg_match( '/lock(ed)? (my ?self|me) out|get (back )?in|locked out|cannot sign in|lost access|forgot|uitgesluit|unlock (my ?self|me)|ontsluit/', $q ) ) {
			$acts = array();
			if ( ! DFLS_Plugin::is_whitelisted( DFLS_Plugin::get_ip() ) ) {
				$acts[] = self::button( __( 'Never lock me out from here', 'dadsfam-login-security' ), 'allow_ip', 'me' );
			}
			$lines = array(
				__( 'If you are ever locked out:', 'dadsfam-login-security' ),
				'• ' . __( 'Press “Email me an unlock link” on the lockout message — it goes to your account’s email.', 'dadsfam-login-security' ),
				'• ' . __( 'Or wait: the time-out ends by itself.', 'dadsfam-login-security' ),
				'• ' . __( 'Or, with access to the files, add define( \'DFLS_DISABLE_LOCKOUTS\', true ); to wp-config.php, sign in, then remove it again.', 'dadsfam-login-security' ),
				__( 'Your recognised browsers are never locked out by address in the first place.', 'dadsfam-login-security' ),
			);
			return self::reply( implode( "\n", $lines ), $acts );
		}
		if ( preg_match( '/(sign in|login) (url|address|page)|hide|secret|custom (sign in|url)|change (the )?(sign in|url)/', $q ) ) {
			return self::reply( __( 'Login Security Pro can move your sign-in page to a secret address of your choice, so bots never even find it. Visitors to the old address get a “page not found”.', 'dadsfam-login-security' ), array( self::pro_link( __( 'Open Pro settings', 'dadsfam-login-security' ) ) ) );
		}
		if ( preg_match( '/two factor|passkeys?|authenticator|second step/', $q ) ) {
			return self::reply( __( 'Two-factor sign-in is in Login Security Pro: each person can use an app code, an emailed code or a passkey, and you can make it compulsory for administrators.', 'dadsfam-login-security' ), array( self::pro_link( __( 'Set up two-factor', 'dadsfam-login-security' ) ) ) );
		}
		if ( preg_match( '/export|download|csv|spreadsheet|uitvoer|aflaai/', $q ) ) {
			return self::reply( __( 'The Activity page has an “Export CSV” button: every sign-in attempt, with the Brain’s verdict for each.', 'dadsfam-login-security' ), array( self::link( __( 'Open Activity', 'dadsfam-login-security' ), self::url( 'dfls-log' ) ) ) );
		}
		if ( preg_match( '/\b(clear|delete|empty|erase|wipe|remove)\b.{0,16}\b(logs?|activity|history)\b/', $q ) ) {
			$days = (int) DFLS_Plugin::get( 'log_retention_days', 30 );
			return self::reply(
				$days > 0
					/* translators: %s: number of days. */
					? sprintf( _n( 'The Activity page has a “Clear log” button at the top. Entries older than %s day also tidy themselves away once a day.', 'The Activity page has a “Clear log” button at the top. Entries older than %s days also tidy themselves away once a day.', $days, 'dadsfam-login-security' ), number_format_i18n( $days ) )
					: __( 'The Activity page has a “Clear log” button at the top. Right now entries are kept forever; you can change that under Settings, “Keep activity for”.', 'dadsfam-login-security' ),
				array( self::link( __( 'Open Activity', 'dadsfam-login-security' ), self::url( 'dfls-log' ) ) )
			);
		}
		if ( preg_match( '/\b(see|who tried|log|history|activity|attempts)\b/', $q ) ) {
			return self::reply( __( 'Every sign-in attempt is on the Activity page, each with a plain-English verdict. Or just ask me — “what happened today?”.', 'dadsfam-login-security' ), array( self::link( __( 'Open Activity', 'dadsfam-login-security' ), self::url( 'dfls-log' ) ) ) );
		}
		if ( preg_match( '/reset|start (again|over|afresh)|forget everything/', $q ) ) {
			return self::reply( __( 'At the bottom of the Brain page there is “Start the Brain afresh”. It forgets what it learned about bots; your people can be kept.', 'dadsfam-login-security' ), array( self::link( __( 'Open the Brain page', 'dadsfam-login-security' ), self::url( 'dfls-brain' ) ) ) );
		}
		if ( preg_match( '/weekly|report|monday/', $q ) ) {
			return self::letter();
		}
		if ( preg_match( '/email|alert|notif/', $q ) ) {
			return self::reply( __( 'Lockout emails and new-sign-in emails are under Settings → Emails. Or say “turn on lockout emails”.', 'dadsfam-login-security' ), array( self::link( __( 'Open the settings', 'dadsfam-login-security' ), self::url( 'dfls-settings' ) ) ) );
		}
		if ( preg_match( '/\b(whitelist|white list|allow ?list|safe ?list|never lock|trust)\b/', $q ) ) {
			if ( DFLS_Plugin::is_whitelisted( DFLS_Plugin::get_ip() ) ) {
				return self::reply( __( 'The address you are using now is already on the allow list, so it is never locked out. For another address, just tell me — for example “trust 203.0.113.7”.', 'dadsfam-login-security' ) );
			}
			return self::reply(
				__( 'Press the button and the address you are using now goes on the allow list, so it is never locked out. For another address, just tell me — for example “trust 203.0.113.7”.', 'dadsfam-login-security' ),
				array( self::button( __( 'Never lock me out from here', 'dadsfam-login-security' ), 'allow_ip', 'me' ) )
			);
		}
		if ( preg_match( '/block|unblock|allow|deny|ban|unlock/', $q ) ) {
			return self::reply( __( 'Just tell me: “block 45.155.205.233”, “unlock 203.0.113.7”, “let everyone back in” or “never lock me out”. I show you the button, you press it.', 'dadsfam-login-security' ), array(), array( __( 'Who is locked out?', 'dadsfam-login-security' ) ) );
		}
		return self::reply( __( 'Tell me what you want to do in plain words and I will do it or take you there — for example “how do I unlock myself?” or “how do I export the log?”.', 'dadsfam-login-security' ), array( self::link( __( 'Open the settings', 'dadsfam-login-security' ), self::url( 'dfls-settings' ) ) ) );
	}

	/**
	 * What it did without being asked.
	 *
	 * @param int $days Span.
	 */
	private static function diary( $days ) {
		$items = DFLS_Brain::diary( $days, 8 );
		$check = DFLS_Brain::self_check();
		if ( empty( $items ) ) {
			/* translators: %s: time span. */
			$text = sprintf( __( '%s nothing needed doing by itself: no repairs, and the Autopilot stayed calm.', 'dadsfam-login-security' ), self::span( $days ) ) . ' ' . $check['sentence'];
			return self::reply( $text );
		}
		$lines = array( __( 'What I did by myself — nobody asked me to:', 'dadsfam-login-security' ) );
		foreach ( $items as $it ) {
			/* translators: %s: time span. */
			$lines[] = '• ' . sprintf( __( '%s ago', 'dadsfam-login-security' ), human_time_diff( (int) $it['t'], time() ) ) . ' — ' . self::retell( $it['text'] );
		}
		$lines[] = $check['sentence'];
		return self::reply( implode( "\n", $lines ), array(), array( __( 'How accurate are you?', 'dadsfam-login-security' ) ) );
	}

	/** The weekly letter. */
	private static function letter() {
		$on = (bool) DFLS_Plugin::get( 'weekly_letter', 0 );
		$to = DFLS_Letter::recipient();
		if ( $on ) {
			/* translators: %s: email address. */
			$text = sprintf( __( 'The weekly letter is on: every Monday morning I email my plain-English story of the week to %s.', 'dadsfam-login-security' ), $to );
			$acts = array(
				self::button( __( 'Send one now', 'dadsfam-login-security' ), 'send_letter' ),
				self::button( __( 'Switch it off', 'dadsfam-login-security' ), 'setting', 'weekly_letter:0' ),
			);
		} else {
			/* translators: %s: email address. */
			$text = sprintf( __( 'I can email you my plain-English story every Monday morning: how many attacks, how many I stopped on the first try, what I did by myself, and whether any real person was locked out. It goes to %s.', 'dadsfam-login-security' ), $to );
			$acts = array(
				self::button( __( 'Yes, email me every Monday', 'dadsfam-login-security' ), 'setting', 'weekly_letter:1' ),
				self::button( __( 'Send me one now to see', 'dadsfam-login-security' ), 'send_letter' ),
			);
		}
		return self::reply( $text, $acts );
	}

	/* ──────────────────────────────────────────────────────────────────
		Doing it
		────────────────────────────────────────────────────────────────── */

	/**
	 * Carry out a button press.
	 *
	 * @param string $act Action.
	 * @param string $arg Argument.
	 * @return string|WP_Error What was done.
	 */
	public static function perform( $act, $arg ) {
		$pick = function ( $r ) {
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			return isset( $r['done'] ) ? (string) $r['done'] : __( 'Done.', 'dadsfam-login-security' );
		};
		switch ( $act ) {
			case 'unlock_ip':
				return $pick( DFLS_Abilities::run_unlock_address( array( 'ip' => $arg ) ) );
			case 'unlock_all':
				return $pick( DFLS_Abilities::run_unlock_everyone() );
			case 'block_ip':
				return $pick( DFLS_Abilities::run_block_address( array( 'ip' => $arg ) ) );
			case 'allow_ip':
				return $pick( DFLS_Abilities::run_allow_address( array( 'ip' => 'me' === $arg ? DFLS_Plugin::get_ip() : $arg ) ) );
			case 'lift_network':
				return $pick( DFLS_Abilities::run_lift_network( array( 'network' => $arg ) ) );
			case 'preset':
				return $pick( DFLS_Abilities::run_apply_preset( array( 'preset' => $arg ) ) );
			case 'block_range':
				return self::block_range( $arg );
			case 'forget_phrases':
				delete_option( self::PHRASES );
				delete_option( self::NAMES );
				return __( 'Done. I forgot the ways you taught me to ask things.', 'dadsfam-login-security' );
			case 'unlock_user':
				$done = self::unlock_user( (int) $arg );
				if ( ! is_wp_error( $done ) ) {
					self::remember_help( (int) $arg, 'unlock' );
				}
				return $done;
			case 'reset_link':
				$who = get_userdata( (int) $arg );
				if ( ! $who ) {
					return new WP_Error( 'dfls_no_user', __( 'That person no longer exists.', 'dadsfam-login-security' ) );
				}
				// An administrator pressed this on purpose: the anonymous flood guard (five
				// reset requests per address per half hour) steps aside for this one call.
				$guard = array( DFLS_Plugin::instance()->protection, 'guard_lost_password' );
				$prio  = has_action( 'lostpassword_post', $guard );
				if ( false !== $prio ) {
					remove_action( 'lostpassword_post', $guard, $prio );
				}
				$sent = retrieve_password( $who->user_login );
				if ( false !== $prio ) {
					add_action( 'lostpassword_post', $guard, $prio, 2 );
				}
				if ( is_wp_error( $sent ) ) {
					return $sent;
				}
				self::remember_help( (int) $who->ID, 'reset' );
				/* translators: 1: name, 2: email address. */
				return sprintf( __( 'Sent. %1$s has an email at %2$s with a link to choose a new password.', 'dadsfam-login-security' ), $who->display_name ? $who->display_name : $who->user_login, $who->user_email );
			case 'signout_user':
				return self::signout_user( (int) $arg );
			case 'watch_ok':
				return DFLS_Watch::it_was_them( (string) $arg );
			case 'watch_lock':
				return DFLS_Watch::lock_down( (string) $arg );
			case 'undo_list':
				$parts = explode( '|', $arg, 2 );
				$list  = sanitize_key( $parts[0] );
				$entry = isset( $parts[1] ) ? trim( $parts[1] ) : '';
				$lines = in_array( $list, array( 'blacklist', 'whitelist' ), true ) ? self::lines( DFLS_Plugin::get( $list, '' ) ) : array();
				$keep  = array_values( array_diff( $lines, array( $entry ) ) );
				if ( '' === $entry || count( $keep ) === count( $lines ) ) {
					return new WP_Error( 'dfls_undo', __( 'There is nothing to undo any more.', 'dadsfam-login-security' ) );
				}
				DFLS_Plugin::save( array_merge( DFLS_Plugin::settings(), array( $list => implode( "\n", $keep ) ) ) );
				return 'blacklist' === $list
					/* translators: %s: IP address or network. */
					? sprintf( __( 'Undone — %s is off the deny list again.', 'dadsfam-login-security' ), $entry )
					/* translators: %s: IP address. */
					: sprintf( __( 'Undone — %s is off the allow list again.', 'dadsfam-login-security' ), $entry );
			case 'undo_settings':
				$key = 'dfls_undo_' . get_current_user_id();
				$old = get_transient( $key );
				if ( ! is_array( $old ) || ! $old ) {
					return new WP_Error( 'dfls_undo', __( 'There is nothing to undo any more.', 'dadsfam-login-security' ) );
				}
				delete_transient( $key );
				DFLS_Plugin::save( array_merge( DFLS_Plugin::settings(), $old ) );
				return __( 'Undone — the settings are back to what they were.', 'dadsfam-login-security' );
			case 'send_letter':
				return DFLS_Letter::send()
					/* translators: %s: email address. */
					? sprintf( __( 'Sent to %s. Have a look in your inbox.', 'dadsfam-login-security' ), DFLS_Letter::recipient() )
					: new WP_Error( 'dfls_mail', __( 'WordPress could not send the email. Check that your site can send email (an SMTP plugin helps).', 'dadsfam-login-security' ) );
			case 'forget_browsers':
				$u = get_userdata( (int) $arg );
				if ( ! $u ) {
					return new WP_Error( 'dfls_no_user', __( 'That person no longer exists.', 'dadsfam-login-security' ) );
				}
				DFLS_Brain::forget_browsers( $u->ID );
				return __( 'Done. Their browsers will be recognised again after their next sign-in.', 'dadsfam-login-security' );
			case 'setting':
				$parts = explode( ':', $arg );
				$key   = sanitize_key( $parts[0] );
				$allow = array( 'autopilot', 'brain_act', 'rescue_email', 'self_repair', 'trusted_browsers', 'disable_xmlrpc', 'notify_admin', 'brain_enabled', 'weekly_letter' );
				if ( ! in_array( $key, $allow, true ) ) {
					return new WP_Error( 'dfls_bad_setting', __( 'I cannot change that setting from here.', 'dadsfam-login-security' ) );
				}
				DFLS_Abilities::run_update_settings( array( 'settings' => array( $key => ( isset( $parts[1] ) && '1' === $parts[1] ) ? 1 : 0 ) ) );
				return __( 'Done — the setting is saved.', 'dadsfam-login-security' );
			case 'repair':
				$r = DFLS_Doctor::run( true );
				if ( empty( $r['fixed'] ) && empty( $r['advice'] ) ) {
					return __( 'I checked everything: all healthy, nothing needed fixing.', 'dadsfam-login-security' );
				}
				$out = array();
				foreach ( $r['fixed'] as $f ) {
					$out[] = '• ' . $f;
				}
				foreach ( $r['advice'] as $a ) {
					$out[] = '• ' . __( 'Needs you:', 'dadsfam-login-security' ) . ' ' . $a;
				}
				return implode( "\n", $out );
		}
		// Pro's own buttons (two-factor) are answered here too.
		$more = apply_filters( 'dfls_brain_perform', null, $act, $arg );
		if ( null !== $more ) {
			if ( 'clear_waiting' === $act && ! is_wp_error( $more ) ) {
				self::remember_help( (int) $arg, 'clear' );
			}
			return $more;
		}
		return new WP_Error( 'dfls_unknown', __( 'I do not know how to do that.', 'dadsfam-login-security' ) );
	}

	/**
	 * @param string $s A list setting.
	 * @return string[] Its entries.
	 */
	private static function lines( $s ) {
		return array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) $s ) ) ) );
	}

	/**
	 * An Undo button for what was just done, where undoing makes sense.
	 *
	 * @param string $act    Action.
	 * @param string $arg    Argument.
	 * @param array  $before Settings before it.
	 * @return array|null
	 */
	private static function undo_button( $act, $arg, array $before ) {
		$label = __( 'Undo', 'dadsfam-login-security' );
		if ( in_array( $act, array( 'block_ip', 'block_range', 'allow_ip' ), true ) ) {
			$list  = 'allow_ip' === $act ? 'whitelist' : 'blacklist';
			$entry = ( 'allow_ip' === $act && 'me' === $arg ) ? DFLS_Plugin::get_ip() : trim( $arg );
			$had   = in_array( $entry, self::lines( isset( $before[ $list ] ) ? $before[ $list ] : '' ), true );
			$has   = in_array( $entry, self::lines( DFLS_Plugin::get( $list, '' ) ), true );
			return ( '' !== $entry && ! $had && $has ) ? self::button( $label, 'undo_list', $list . '|' . $entry ) : null;
		}
		if ( in_array( $act, array( 'preset', 'setting' ), true ) ) {
			$after   = DFLS_Plugin::settings();
			$changed = array();
			foreach ( $before as $k => $v ) {
				if ( array_key_exists( $k, $after ) && $after[ $k ] !== $v ) {
					$changed[ $k ] = $v;
				}
			}
			if ( ! $changed ) {
				return null;
			}
			set_transient( 'dfls_undo_' . get_current_user_id(), $changed, HOUR_IN_SECONDS );
			return self::button( $label, 'undo_settings' );
		}
		return null;
	}

	/**
	 * Deny a whole network, never one that holds you or your allow list.
	 *
	 * @param string $cidr Range.
	 * @return string|WP_Error
	 */
	private static function block_range( $cidr ) {
		if ( ! preg_match( '#^((?:\d{1,3}\.){3}\d{1,3})/(\d{1,2})$#', $cidr, $m ) || ! filter_var( $m[1], FILTER_VALIDATE_IP ) || (int) $m[2] < 8 || (int) $m[2] > 32 ) {
			return new WP_Error( 'dfls_bad_range', __( 'That is not a network I can block.', 'dadsfam-login-security' ) );
		}
		$me = DFLS_Plugin::get_ip();
		if ( '' !== $me && DFLS_Plugin::cidr_match( $me, $cidr ) ) {
			return new WP_Error( 'dfls_self', __( 'Refused: the address you are using is inside that network.', 'dadsfam-login-security' ) );
		}
		if ( DFLS_Autopilot::never_touch( $cidr ) || DFLS_Brain::net_trust( $m[1] ) >= 1 ) {
			return new WP_Error( 'dfls_protected', __( 'Refused: your own people, your server or your allow list are in that network.', 'dadsfam-login-security' ) );
		}
		$list = (string) DFLS_Plugin::get( 'blacklist', '' );
		if ( ! in_array( $cidr, array_map( 'trim', preg_split( '/[\r\n]+/', $list ) ), true ) ) {
			DFLS_Plugin::save( array_merge( DFLS_Plugin::settings(), array( 'blacklist' => trim( $list . "\n" . $cidr ) ) ) );
		}
		/* translators: %s: network. */
		return sprintf( __( 'Done — %s is on the deny list. Nobody from it can try your sign-in page.', 'dadsfam-login-security' ), $cidr );
	}

	/**
	 * Let a person back in wherever they are locked out — only from their
	 * own addresses, never a bot's that happened to guess their name.
	 *
	 * @param int $uid User ID.
	 * @return string|WP_Error
	 */
	private static function unlock_user( $uid ) {
		global $wpdb;
		$u = get_userdata( $uid );
		if ( ! $u ) {
			return new WP_Error( 'dfls_no_user', __( 'That person no longer exists.', 'dadsfam-login-security' ) );
		}
		$since = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - WEEK_IN_SECONDS );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT ip, status, label, score, user_agent FROM {$wpdb->prefix}dfls_log WHERE ( username = %s OR username = %s ) AND ip <> '' AND log_time >= %s ORDER BY id DESC LIMIT 200", $u->user_login, $u->user_email, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, on request.
		$c     = self::classify( (array) $rows );
		$n     = 0;
		foreach ( array_keys( $c['theirs'] ) as $ip ) {
			if ( DFLS_Plugin::instance()->protection->is_locked( (string) $ip ) ) {
				++$n;
			}
			DFLS_Plugin::instance()->protection->clear( (string) $ip );
			DFLS_Autopilot::grant_pass( (string) $ip );
		}
		$name = $u->display_name ? $u->display_name : $u->user_login;
		/* translators: 1: name, 2: number of addresses. */
		return sprintf( _n( 'Done — %1$s can sign in again (%2$s address was unlocked).', 'Done — %1$s can sign in again (%2$s addresses were unlocked).', $n, 'dadsfam-login-security' ), $name, number_format_i18n( $n ) );
	}

	/**
	 * End someone's sessions on every device (yours: every one but this).
	 *
	 * @param int $uid User ID.
	 * @return string|WP_Error
	 */
	private static function signout_user( $uid ) {
		$u = get_userdata( $uid );
		if ( ! $u ) {
			return new WP_Error( 'dfls_no_user', __( 'That person no longer exists.', 'dadsfam-login-security' ) );
		}
		$manager = WP_Session_Tokens::get_instance( $u->ID );
		$before  = count( $manager->get_all() );
		if ( get_current_user_id() === (int) $u->ID ) {
			$manager->destroy_others( wp_get_session_token() );
			$ended = max( 0, $before - 1 );
			/* translators: %s: number of sessions. */
			return sprintf( _n( 'Done — %s other session ended. This browser stays signed in.', 'Done — %s other sessions ended. This browser stays signed in.', $ended, 'dadsfam-login-security' ), number_format_i18n( $ended ) );
		}
		$manager->destroy_all();
		$name = $u->display_name ? $u->display_name : $u->user_login;
		/* translators: 1: name, 2: number of sessions. */
		return sprintf( _n( 'Done — %1$s is signed out everywhere (%2$s session ended).', 'Done — %1$s is signed out everywhere (%2$s sessions ended).', $before, 'dadsfam-login-security' ), $name, number_format_i18n( $before ) );
	}

	/**
	 * "Did someone get into my account?" — show who actually signed in and offer a clean sign-out.
	 *
	 * @return array
	 */
	private static function breach() {
		$r       = self::breach_list();
		$lead    = array();
		$actions = array();
		$found   = DFLS_Watch::entries( 14 );
		$proved  = 0;
		foreach ( $found as $w ) {
			if ( 'open' === $w['st'] && count( $actions ) < 6 ) {
				$lead[]  = __( 'Possible break-in:', 'dadsfam-login-security' ) . ' ' . DFLS_Watch::describe( $w );
				$actions = array_merge( $actions, self::watch_buttons( $w ) );
			} elseif ( 'proved' === $w['st'] ) {
				++$proved;
			}
		}
		if ( ! $actions ) {
			$lead[] = __( 'My break-in watch found nothing worrying: no account was signed into from a new browser and network while anything pointed at a stranger.', 'dadsfam-login-security' );
		}
		if ( $proved ) {
			/* translators: %s: number of sign-ins. */
			$lead[] = sprintf( _n( '%s unusual sign-in proved it was the real person with a second check.', '%s unusual sign-ins proved it was the real person with a second check.', $proved, 'dadsfam-login-security' ), number_format_i18n( $proved ) );
		}
		$r['text']    = implode( "\n", $lead ) . "\n" . $r['text'];
		$r['actions'] = array_merge( $actions, isset( $r['actions'] ) ? (array) $r['actions'] : array() );
		return $r;
	}

	/**
	 * Everyone who actually signed in lately.
	 *
	 * @return array
	 */
	private static function breach_list() {
		global $wpdb;
		$since   = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - ( 14 * DAY_IN_SECONDS ) );
		$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT username, ip, user_agent, log_time FROM {$wpdb->prefix}dfls_log WHERE status = 'success' AND log_time >= %s ORDER BY id DESC LIMIT 30", $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, on request.
		$me      = get_current_user_id();
		$signout = array(
			'label'   => __( 'Sign me out of my other devices', 'dadsfam-login-security' ),
			'act'     => 'signout_user',
			'arg'     => (string) $me,
			'confirm' => __( 'End every other session on your account? Your other devices will have to sign in again.', 'dadsfam-login-security' ),
			'url'     => '',
		);
		if ( empty( $rows ) ) {
			return self::reply(
				__( 'Nobody has signed in successfully in the last 14 days — so nobody got in. If you would still like to be sure, you can end every other session on your account and change your password.', 'dadsfam-login-security' ),
				array( $signout ),
				array( __( 'Is my site safe?', 'dadsfam-login-security' ), __( 'Who is attacking me?', 'dadsfam-login-security' ) )
			);
		}
		$seen  = array();
		$lines = array( __( 'Here is everyone who actually signed in over the last 14 days — this is who got in. If you recognise them all, nothing slipped past:', 'dadsfam-login-security' ) );
		foreach ( $rows as $r ) {
			$key = strtolower( (string) $r->username . '|' . (string) $r->ip );
			if ( isset( $seen[ $key ] ) || count( $seen ) >= 8 ) {
				continue;
			}
			$seen[ $key ] = true;
			$u            = DFLS_Brain::user_for( (string) $r->username );
			$lines[]      = '• ' . sprintf(
				/* translators: 1: name, 2: time ago, 3: browser, 4: address. */
				__( '%1$s — %2$s, %3$s, from %4$s', 'dadsfam-login-security' ),
				$u ? ( $u->display_name ? $u->display_name : $u->user_login ) : $r->username,
				self::ago( $r->log_time ),
				DFLS_Brain::family_label( DFLS_Brain::ua_family( (string) $r->user_agent ) ),
				$r->ip
			);
		}
		$lines[] = __( 'See a sign-in you do not recognise? Press the button below, then change that account’s password.', 'dadsfam-login-security' );
		return self::reply( implode( "\n", $lines ), array( $signout ), array( __( 'Who is signed in right now?', 'dadsfam-login-security' ), __( 'Is my site safe?', 'dadsfam-login-security' ) ) );
	}

	/**
	 * Trust, privacy and version questions — answered plainly and confidently.
	 *
	 * @param string $q Normalised question.
	 * @return array
	 */
	private static function trust( $q ) {
		if ( preg_match( '/\bversion\b/', $q ) ) {
			return self::reply(
				/* translators: %s: version number. */
				sprintf( __( 'This is DadsFam Login Security, version %s.', 'dadsfam-login-security' ), DFLS_VERSION ),
				array(),
				array( __( 'What is new?', 'dadsfam-login-security' ), __( 'Is my site safe?', 'dadsfam-login-security' ) )
			);
		}
		if ( preg_match( '/\b(send|sending|sent|share|sharing|leak|store|steal|spy)\b|\bmy data\b|\bphone home\b|\bcloud\b/', $q ) ) {
			return self::reply(
				__( 'No. Nothing you type here ever leaves your website — it is not sent to OpenAI, ChatGPT or any other AI company. I run entirely inside your own WordPress, and my answers come only from your own site’s records.', 'dadsfam-login-security' ),
				array(),
				array( __( 'What are you?', 'dadsfam-login-security' ), __( 'Is my site safe?', 'dadsfam-login-security' ) )
			);
		}
		return self::reply(
			__( 'I am this plugin’s own intelligence: a small learning engine written into the plugin and running on your own server. I am not ChatGPT, Claude or any cloud service, and nothing you type here is sent to an AI company.', 'dadsfam-login-security' ),
			array(),
			array( __( 'What can you do?', 'dadsfam-login-security' ), __( 'How smart are you?', 'dadsfam-login-security' ) )
		);
	}

	/**
	 * Things it cannot do (or that live in PRO) — a kind redirect, never a shrug.
	 *
	 * @param string $q Normalised question.
	 * @param array  $e Who or what the question is about.
	 * @return array
	 */
	private static function cant( $q, array $e = array() ) {
		if ( ! preg_match( '/\b(never|dont|don.?t|do not|stop|won.?t)\b.{0,12}\block\b/', $q ) && preg_match( '/\block (\S+ ){1,2}out\b|\block out (a |this |that |the )?(user|person|account|member)\b|\b(ban|block) (this |that |the )?(user|person|account|member)\b/', $q ) ) {
			if ( ! empty( $e['user'] ) && $e['user'] instanceof WP_User ) {
				$who = $e['user'];
				return self::reply(
					/* translators: %s: person's name. */
					sprintf( __( 'I lock out addresses, not people — %s could sign in from anywhere. To keep them out: sign them out of every device now, then change their password or remove their account under Users.', 'dadsfam-login-security' ), $who->display_name ? $who->display_name : $who->user_login ),
					array( self::button( __( 'Sign out of every device', 'dadsfam-login-security' ), 'signout_user', (string) $who->ID, __( 'End these sessions now?', 'dadsfam-login-security' ) ) )
				);
			}
			return self::reply(
				__( 'I lock out addresses, not people — a person could sign in from anywhere. To keep someone out: tell me “sign Sarah out of every device”, then change their password or remove their account under Users.', 'dadsfam-login-security' ),
				array(),
				array( __( 'Who is signed in right now?', 'dadsfam-login-security' ) )
			);
		}
		if ( preg_match( '/\bcaptcha\b|human check|are you human/', $q ) ) {
			return self::reply(
				__( 'A human check (CAPTCHA) at the sign-in form is a Login Security Pro feature. It makes a bot prove it is human before a password is even tried, so most automated attacks never reach your login at all.', 'dadsfam-login-security' ),
				array( self::pro_link( __( 'Set up the human check', 'dadsfam-login-security' ) ) ),
				array( __( 'Is my site safe?', 'dadsfam-login-security' ), __( 'Who is attacking me?', 'dadsfam-login-security' ) )
			);
		}
		if ( preg_match( '/\bpasswords?\b/', $q ) && preg_match( '/\b(strong|stronger|weak|strength|secure|good enough|safe enough)\b/', $q ) ) {
			return self::reply(
				__( 'I cannot see anyone’s password — WordPress stores them scrambled, so nobody can read them, me included. What I can show you is whether anyone has been guessing it. Login Security Pro can also insist on strong passwords and check them against known leaks.', 'dadsfam-login-security' ),
				array( self::pro_link( __( 'See password rules in Pro', 'dadsfam-login-security' ) ) ),
				array( __( 'Which accounts are being guessed?', 'dadsfam-login-security' ), __( 'Is my site safe?', 'dadsfam-login-security' ) )
			);
		}
		if ( preg_match( '/\bpassword\b/', $q ) ) {
			return self::reply(
				__( 'I cannot change passwords — WordPress does that under Users, then your Profile. But I can lock out anyone caught guessing your password, and show you every address that has tried.', 'dadsfam-login-security' ),
				array(),
				array( __( 'Who is attacking me?', 'dadsfam-login-security' ), __( 'Which accounts are being guessed?', 'dadsfam-login-security' ) )
			);
		}
		return self::reply(
			__( 'Blocking a whole country is a Login Security Pro feature — Pro can turn away sign-ins from the countries you choose. In the free version I block by address or network range instead; tell me which, for example “block 45.155.205.0/24”.', 'dadsfam-login-security' ),
			array( self::pro_link( __( 'See country blocking', 'dadsfam-login-security' ) ) ),
			array( __( 'Who is attacking me?', 'dadsfam-login-security' ) )
		);
	}

	/**
	 * "What is new?": this version's release notes, from the same list as the What's new screen.
	 *
	 * @return array
	 */
	private static function whatsnew() {
		$all   = DFLS_Changelog::versions();
		$v     = $all[0];
		$lines = array(
			/* translators: 1: version number, 2: the release's name. */
			sprintf( __( 'New in version %1$s — “%2$s”:', 'dadsfam-login-security' ), $v[0], $v[2] ),
		);
		foreach ( $v[3] as $item ) {
			$lines[] = '• ' . $item;
		}
		if ( $v[4] ) {
			/* translators: %s: number of fixes. */
			$lines[] = sprintf( _n( 'Plus %s fix.', 'Plus %s fixes.', count( $v[4] ), 'dadsfam-login-security' ), number_format_i18n( count( $v[4] ) ) );
		}
		return self::reply(
			implode( "\n", $lines ),
			array( self::link( __( 'See everything that is new', 'dadsfam-login-security' ), self::url( DFLS_Changelog::PAGE ) ) ),
			array( __( 'What can you do?', 'dadsfam-login-security' ), __( 'Is my site safe?', 'dadsfam-login-security' ) )
		);
	}

	/**
	 * Typed "undo": offer the real Undo button when there is something to undo.
	 *
	 * @return array
	 */
	private static function undo_hint() {
		if ( get_transient( 'dfls_undo_' . get_current_user_id() ) ) {
			return self::reply(
				__( 'I can put your settings back the way they were before my last change.', 'dadsfam-login-security' ),
				array( self::button( __( 'Undo my last change', 'dadsfam-login-security' ), 'undo_settings' ) )
			);
		}
		return self::reply(
			__( 'There is nothing I can undo right now. The Undo button appears right under each change I make for you.', 'dadsfam-login-security' ),
			array(),
			array( __( 'Who is locked out?', 'dadsfam-login-security' ), __( 'Is my site safe?', 'dadsfam-login-security' ) )
		);
	}

	/**
	 * "Which addresses are blocked?": the deny list, the Autopilot's networks and the time-outs.
	 *
	 * @return array
	 */
	private static function blocked() {
		$deny = array();
		foreach ( preg_split( '/[\r\n]+/', (string) DFLS_Plugin::get( 'blacklist', '' ) ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line && '#' !== $line[0] ) {
				$deny[] = $line;
			}
		}
		$lines = array();
		if ( $deny ) {
			/* translators: %s: number of entries. */
			$lines[] = sprintf( _n( 'Blocked for good (your deny list): %s entry.', 'Blocked for good (your deny list): %s entries.', count( $deny ), 'dadsfam-login-security' ), number_format_i18n( count( $deny ) ) );
			foreach ( array_slice( $deny, 0, 8 ) as $d ) {
				$lines[] = '• ' . $d;
			}
		} else {
			$lines[] = __( 'Nothing is on your deny list, so no address is blocked for good.', 'dadsfam-login-security' );
		}
		$bans = DFLS_Autopilot::bans();
		if ( $bans ) {
			/* translators: %s: number of networks. */
			$lines[] = sprintf( _n( 'The Autopilot is keeping %s attacking network away.', 'The Autopilot is keeping %s attacking networks away.', count( $bans ), 'dadsfam-login-security' ), number_format_i18n( count( $bans ) ) );
			foreach ( array_slice( $bans, 0, 5, true ) as $cidr => $b ) {
				/* translators: 1: network, 2: time left. */
				$lines[] = '• ' . sprintf( __( '%1$s — for another %2$s', 'dadsfam-login-security' ), $cidr, human_time_diff( time(), (int) $b['until'] ) );
			}
		}
		$locks = DFLS_Plugin::instance()->protection->active_count();
		if ( $locks > 0 ) {
			/* translators: %s: number of addresses. */
			$lines[] = sprintf( _n( '%s address is serving a time-out right now.', '%s addresses are serving a time-out right now.', $locks, 'dadsfam-login-security' ), number_format_i18n( $locks ) );
		}
		return self::reply(
			implode( "\n", $lines ),
			array( self::link( __( 'Open the settings', 'dadsfam-login-security' ), self::url( 'dfls-settings' ) ) ),
			array( __( 'Who is locked out?', 'dadsfam-login-security' ), __( 'Who is attacking me?', 'dadsfam-login-security' ) )
		);
	}

	/**
	 * "Thanks", "ok", "bye".
	 *
	 * @param string $q Normalised question.
	 * @return array
	 */
	private static function small_talk( $q ) {
		if ( preg_match( '/\b(thanks?|thank|cheers|job|done|one|work)\b/', $q ) ) {
			return self::reply( __( 'You are welcome. I will keep watching your sign-in page.', 'dadsfam-login-security' ) );
		}
		if ( preg_match( '/\b(bye|goodbye|see|later|night|goodnight)\b/', $q ) ) {
			return self::reply( __( 'Goodbye. I will keep watching your sign-in page while you are away.', 'dadsfam-login-security' ) );
		}
		return self::reply( __( 'Good. Ask me anything else whenever you like.', 'dadsfam-login-security' ), array(), array_slice( self::starters(), 0, 3 ) );
	}

	/**
	 * "You are useless": own it and help them rephrase.
	 *
	 * @return array
	 */
	private static function frustrated() {
		return self::reply( __( 'Sorry, I did not get that right. Tell me in a few plain words what you want to know or do — or pick one of these:', 'dadsfam-login-security' ), array(), self::starters() );
	}

	/**
	 * The question as the meaning layer should read it: the typo-fixed word, except where the
	 * original is a word the Brain already understands ("burglars" is not a typo).
	 *
	 * @param string $q0 Normalised question.
	 * @param string $q  Typo-fixed question.
	 * @return string
	 */
	private static function meaning_text( $q0, $q ) {
		$a = explode( ' ', $q0 );
		$b = explode( ' ', $q );
		if ( count( $a ) !== count( $b ) ) {
			return $q0;
		}
		foreach ( $a as $i => $w ) {
			if ( $w !== $b[ $i ] && ! DFLS_Meaning::knows( $w ) ) {
				$a[ $i ] = $b[ $i ];
			}
		}
		return implode( ' ', $a );
	}

	/**
	 * Not sure, but close: offer the likely questions as buttons instead of giving up.
	 *
	 * @param array $topics Topic => likelihood, highest first.
	 * @return array
	 */
	private static function did_you_mean( array $topics ) {
		$chips = array();
		foreach ( array_slice( $topics, 0, 3, true ) as $topic => $p ) {
			$chip = self::topic_question( $topic );
			if ( $p >= 0.08 && '' !== $chip ) {
				$chips[] = $chip;
			}
		}
		return self::reply( __( 'I am not quite sure what you mean. Is it one of these?', 'dadsfam-login-security' ), array(), $chips ? $chips : self::starters() );
	}

	/**
	 * The plain question that best asks for a topic (each one is answered by the keyword rules).
	 *
	 * @param string $topic Topic.
	 * @return string
	 */
	private static function topic_question( $topic ) {
		$q = array(
			'status'    => __( 'Is my site safe?', 'dadsfam-login-security' ),
			'attackers' => __( 'Who is attacking me?', 'dadsfam-login-security' ),
			'lockouts'  => __( 'Who is locked out?', 'dadsfam-login-security' ),
			'summary'   => __( 'What happened today?', 'dadsfam-login-security' ),
			'people'    => __( 'Who signed in today?', 'dadsfam-login-security' ),
			'online'    => __( 'Who is signed in right now?', 'dadsfam-login-security' ),
			'count'     => __( 'How many attacks this month?', 'dadsfam-login-security' ),
			'rhythm'    => __( 'When do they attack?', 'dadsfam-login-security' ),
			'last'      => __( 'When was the last attack?', 'dadsfam-login-security' ),
			'targeted'  => __( 'Which accounts are being targeted?', 'dadsfam-login-security' ),
			'usernames' => __( 'Which usernames do bots try?', 'dadsfam-login-security' ),
			'diary'     => __( 'What did you do by yourself?', 'dadsfam-login-security' ),
			'brain'     => __( 'How smart are you?', 'dadsfam-login-security' ),
			'breach'    => __( 'Did someone get into my account?', 'dadsfam-login-security' ),
			'blocked'   => __( 'Which addresses are blocked?', 'dadsfam-login-security' ),
			'whatsnew'  => __( 'What is new?', 'dadsfam-login-security' ),
			'trust'     => __( 'What are you?', 'dadsfam-login-security' ),
			'myip'      => __( 'What is my IP address?', 'dadsfam-login-security' ),
			'help'      => __( 'What can you do?', 'dadsfam-login-security' ),
			'trouble'   => __( 'Who is having trouble signing in?', 'dadsfam-login-security' ),
			'noticed'   => __( 'What have you noticed?', 'dadsfam-login-security' ),
			'learned'   => __( 'What have you learned?', 'dadsfam-login-security' ),
		);
		return isset( $q[ $topic ] ) ? $q[ $topic ] : '';
	}
}
