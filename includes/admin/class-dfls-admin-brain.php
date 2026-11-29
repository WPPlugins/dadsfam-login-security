<?php
/**
 * Admin screens for the Brain, the Autopilot and self-repair, plus the
 * Support and What's New tabs. They render inside the same branded shell as
 * the rest of the plugin (DFLS_Admin::shell_open / shell_close).
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Brain tab and friends.
 */
class DFLS_Admin_Brain {

	const PAGE_BRAIN     = 'dfls-brain';
	const PAGE_SUPPORT   = 'dfls-support';
	const PAGE_CHANGELOG = DFLS_Changelog::PAGE;

	public static function init() {
		add_filter( 'dfls_admin_tabs', array( __CLASS__, 'late_tabs' ), 99 );
		add_action( 'dfls_register_admin_pages', array( __CLASS__, 'late_pages' ), 99 );
		add_filter( 'dfls_hero_facts', array( __CLASS__, 'hero_facts' ), 5 );
		add_filter( 'dfls_dashboard_tiles', array( __CLASS__, 'tiles' ), 5 );
		add_filter( 'dfls_what_if_cases', array( __CLASS__, 'what_if' ) );
		add_filter( 'dfls_admin_messages', array( __CLASS__, 'messages' ) );
		add_action( 'admin_post_dfls_doctor_run', array( __CLASS__, 'handle_doctor' ) );
		add_action( 'admin_post_dfls_ap_lift', array( __CLASS__, 'handle_lift' ) );
		add_action( 'admin_post_dfls_forget_browsers', array( __CLASS__, 'handle_forget' ) );
		add_action( 'admin_post_dfls_brain_reset', array( __CLASS__, 'handle_reset' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * The Ask the Brain script: on the Brain page, our Dashboard tab and the
	 * WordPress Dashboard.
	 *
	 * This hook fires on every admin screen of the site. It decides with what
	 * it has to hand (the screen address and this plugin's own slug) before it
	 * touches anything else, and borrows nothing from another class to decide.
	 * Found on a live site: a server glitch once made a value this check used
	 * to borrow from DFLS_Admin unreadable, and every admin screen stopped with
	 * an error, not just ours.
	 *
	 * @param string $hook Admin screen hook.
	 */
	public static function assets( $hook = '' ) {
		$wpd = ( 'index.php' === $hook );
		if ( ! $wpd && ! self::own_screen() ) {
			return; // Not the WordPress Dashboard and not one of our screens: touch nothing.
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only choosing which script to load.
		if ( ! $wpd && ! in_array( $page, array( self::PAGE_BRAIN, DFLS_SLUG ), true ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// The helper is a nice extra. If it cannot be prepared, the screen still
		// opens without it. Everything is prepared before anything is queued, so
		// a failure never leaves a script on the page without its settings.
		try {
			$settings = array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( DFLS_Assistant::NONCE ),
				'greeting' => $wpd ? null : DFLS_Assistant::answer( '' ),
				'short'    => $wpd ? DFLS_Assistant::greeting_short() : null,
				'admin'    => admin_url(),
				'i18n'     => array(
					'error'   => __( 'Something went wrong. Please try again.', 'dadsfam-login-security' ),
					'working' => __( 'Working…', 'dadsfam-login-security' ),
				),
			);
		} catch ( \Throwable $e ) {
			return;
		}
		wp_enqueue_script( 'dfls-assistant', DFLS_URL . 'assets/js/assistant.js', array(), DFLS_VERSION, true );
		wp_localize_script( 'dfls-assistant', 'dflsAssistant', $settings );
	}

	/**
	 * Is this one of Login Security's own screens? Answered from the address
	 * alone. A deliberate twin of DFLS_Admin::own_screen(): this class does
	 * not lean on another one for a check that runs on every admin screen.
	 *
	 * @return bool
	 */
	private static function own_screen() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reading which screen this is.
		return '' !== $page && ( DFLS_SLUG === $page || 0 === strpos( $page, 'dfls' ) );
	}

	/**
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function late_tabs( $tabs ) {
		$tabs['support']   = array(
			'label' => __( 'Support', 'dadsfam-login-security' ),
			'page'  => self::PAGE_SUPPORT,
			'icon'  => 'dashicons-sos',
		);
		$tabs['whats_new'] = array(
			'label' => __( 'What’s new', 'dadsfam-login-security' ),
			'page'  => self::PAGE_CHANGELOG,
			'icon'  => 'dashicons-megaphone',
		);
		return $tabs;
	}

	/**
	 * @param string $parent_slug Parent menu slug.
	 */
	public static function late_pages( $parent_slug ) {
		add_submenu_page( $parent_slug, __( 'Support', 'dadsfam-login-security' ), __( 'Support', 'dadsfam-login-security' ), 'manage_options', self::PAGE_SUPPORT, array( __CLASS__, 'render_support' ) );
		add_submenu_page( $parent_slug, __( 'What’s new', 'dadsfam-login-security' ), __( 'What’s new', 'dadsfam-login-security' ), 'manage_options', self::PAGE_CHANGELOG, array( __CLASS__, 'render_changelog' ) );
	}

	/**
	 * @param string[] $facts Facts under the dashboard headline.
	 * @return string[]
	 */
	public static function hero_facts( $facts ) {
		if ( DFLS_Brain::enabled() ) {
			$c       = DFLS_Brain::counts();
			$facts[] = sprintf(
				/* translators: 1: people, 2: browsers. */
				_n( 'The Brain recognises %1$s person and %2$s of their browsers', 'The Brain recognises %1$s people and %2$s of their browsers', (int) $c['people'], 'dadsfam-login-security' ),
				number_format_i18n( $c['people'] ),
				number_format_i18n( $c['browsers'] )
			);
		}
		return $facts;
	}

	/**
	 * @param array $tiles Dashboard tiles.
	 * @return array
	 */
	public static function tiles( $tiles ) {
		$ap = DFLS_Autopilot::overview();
		array_unshift(
			$tiles,
			array(
				'url'   => DFLS_Admin::page_url( self::PAGE_BRAIN ),
				'icon'  => 'dashicons-lightbulb',
				'tone'  => 'violet',
				'title' => __( 'The Brain', 'dadsfam-login-security' ),
				'state' => DFLS_Brain::enabled() ? sprintf(
					/* translators: %s: autopilot level. */
					__( 'Learning · Autopilot: %s', 'dadsfam-login-security' ),
					$ap['label']
				) : __( 'Switched off', 'dadsfam-login-security' ),
				'ok'    => DFLS_Brain::enabled(),
			)
		);
		return $tiles;
	}

	/**
	 * @param array $cases What-if cases.
	 * @return array
	 */
	public static function what_if( $cases ) {
		array_splice(
			$cases,
			2,
			0,
			array(
				array(
					'icon' => 'dashicons-email-alt',
					'q'    => __( 'Someone is locked out and I am not around', 'dadsfam-login-security' ),
					'a'    => __( 'They can let themselves back in. The lockout message has an “Email me an unlock link” button; the link goes to the account’s own email address, works once, and stops that browser being locked out again.', 'dadsfam-login-security' ),
					'cta'  => __( 'See the Brain', 'dadsfam-login-security' ),
					'url'  => DFLS_Admin::page_url( self::PAGE_BRAIN ),
				),
			)
		);
		return $cases;
	}

	/**
	 * @param array $map Result messages.
	 * @return array
	 */
	public static function messages( $map ) {
		$map['doctor_ok']    = array( 'ok', __( 'Self-repair finished — everything is healthy.', 'dadsfam-login-security' ) );
		$map['doctor_fixed'] = array( 'ok', __( 'Self-repair finished and fixed what it could. The list below says what it did.', 'dadsfam-login-security' ) );
		$map['ap_lifted']    = array( 'ok', __( 'Lifted. That network can try again, and will not be blocked again for a week.', 'dadsfam-login-security' ) );
		$map['forgot']       = array( 'ok', __( 'Done. Those browsers will have to sign in normally again before they are recognised.', 'dadsfam-login-security' ) );
		$map['brain_reset']  = array( 'ok', __( 'The Brain now knows only what it knew on day one. It starts learning again from the next sign-in.', 'dadsfam-login-security' ) );
		return $map;
	}

	/* ──────────────────────────────────────────────────────────────────
		Handlers
		────────────────────────────────────────────────────────────────── */

	/**
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'dadsfam-login-security' ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * @param string $msg Message key.
	 */
	private static function back( $msg ) {
		wp_safe_redirect( DFLS_Admin::page_url( self::PAGE_BRAIN, array( 'dfls_msg' => $msg ) ) );
		exit;
	}

	public static function handle_doctor() {
		self::guard( 'dfls_doctor_run' );
		$r = DFLS_Doctor::run( true );
		self::back( empty( $r['fixed'] ) ? 'doctor_ok' : 'doctor_fixed' );
	}

	public static function handle_lift() {
		self::guard( 'dfls_ap_lift' );
		$cidr = isset( $_GET['cidr'] ) ? sanitize_text_field( wp_unslash( $_GET['cidr'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified by guard() above.
		DFLS_Autopilot::lift( $cidr );
		self::back( 'ap_lifted' );
	}

	public static function handle_forget() {
		self::guard( 'dfls_forget_browsers' );
		$uid = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified by guard() above.
		if ( $uid ) {
			DFLS_Brain::forget_browsers( $uid );
		}
		self::back( 'forgot' );
	}

	public static function handle_reset() {
		self::guard( 'dfls_brain_reset' );
		DFLS_Brain::reset( false );
		self::back( 'brain_reset' );
	}

	/* ──────────────────────────────────────────────────────────────────
		Shared bits
		────────────────────────────────────────────────────────────────── */

	/**
	 * The animated "brain" picture. Pure SVG + CSS, no script.
	 *
	 * @param string $extra_class Extra class.
	 */
	public static function neural( $extra_class = '' ) {
		$nodes = array( array( 38, 52 ), array( 92, 22 ), array( 156, 42 ), array( 178, 104 ), array( 152, 160 ), array( 96, 180 ), array( 36, 150 ), array( 20, 98 ) );
		$links = array( array( 0, 1 ), array( 1, 2 ), array( 2, 3 ), array( 3, 4 ), array( 4, 5 ), array( 5, 6 ), array( 6, 7 ), array( 7, 0 ), array( 0, 2 ), array( 3, 5 ), array( 6, 1 ) );
		echo '<svg class="dfls-neural ' . esc_attr( $extra_class ) . '" viewBox="0 0 200 200" aria-hidden="true" focusable="false">';
		echo '<defs><radialGradient id="dfls-core-g" cx="50%" cy="45%" r="55%"><stop offset="0%" stop-color="#ffffff"/><stop offset="40%" stop-color="#9cc8ff"/><stop offset="100%" stop-color="#2563eb"/></radialGradient></defs>';
		echo '<circle class="dfls-n-halo" cx="100" cy="100" r="86"/><circle class="dfls-n-halo is-2" cx="100" cy="100" r="64"/>';
		echo '<g class="dfls-n-links">';
		foreach ( $nodes as $n ) {
			echo '<line x1="100" y1="100" x2="' . esc_attr( $n[0] ) . '" y2="' . esc_attr( $n[1] ) . '"/>';
		}
		foreach ( $links as $l ) {
			echo '<line class="is-mesh" x1="' . esc_attr( $nodes[ $l[0] ][0] ) . '" y1="' . esc_attr( $nodes[ $l[0] ][1] ) . '" x2="' . esc_attr( $nodes[ $l[1] ][0] ) . '" y2="' . esc_attr( $nodes[ $l[1] ][1] ) . '"/>';
		}
		echo '</g><g class="dfls-n-nodes">';
		foreach ( $nodes as $n ) {
			echo '<circle cx="' . esc_attr( $n[0] ) . '" cy="' . esc_attr( $n[1] ) . '" r="5.5"/>';
		}
		echo '</g><circle class="dfls-n-core" cx="100" cy="100" r="21"/></svg>';
	}

	/**
	 * What happened on one log row, in plain words.
	 *
	 * @param object $r Log row.
	 * @return array array( band, badge, sentence )
	 */
	public static function row_story( $r ) {
		return DFLS_Brain::row_story( $r );
	}

	/**
	 * The Brain column in the Activity table.
	 *
	 * @param object $r Log row.
	 * @return string HTML.
	 */
	public static function verdict_cell( $r ) {
		if ( ! in_array( (string) $r->status, array( 'failed', 'success', 'lockout', 'blocked' ), true ) ) {
			return '';
		}
		list( $band, $badge, $say ) = self::row_story( $r );
		if ( '' === $badge ) {
			return '<span class="dfls-muted">—</span>';
		}
		return '<span class="dfls-verdict is-' . esc_attr( $band ) . '" title="' . esc_attr( $say ) . '">' . esc_html( $badge ) . '</span>';
	}

	/* ──────────────────────────────────────────────────────────────────
		Dashboard strip
		────────────────────────────────────────────────────────────────── */

	public static function dashboard_strip() {
		$ap  = DFLS_Autopilot::overview();
		$doc = DFLS_Doctor::summary();
		$on  = DFLS_Brain::enabled();
		$c   = DFLS_Brain::counts();
		$st  = DFLS_Brain::stats();
		echo '<section class="dfls-brainstrip is-' . esc_attr( $on ? $ap['slug'] : 'off' ) . '">';
		self::neural( 'is-mini' );
		echo '<div class="dfls-brainstrip-copy"><strong>' . esc_html( $on ? __( 'The Brain is on duty', 'dadsfam-login-security' ) : __( 'The Brain is switched off', 'dadsfam-login-security' ) ) . '</strong>';
		if ( $on ) {
			echo '<span>' . esc_html(
				implode(
					' · ',
					array(
						/* translators: %s: autopilot level. */
						sprintf( __( 'Autopilot: %s', 'dadsfam-login-security' ), $ap['label'] ),
						/* translators: %s: number of people. */
						sprintf( _n( 'knows %s person', 'knows %s people', (int) $c['people'], 'dadsfam-login-security' ), number_format_i18n( $c['people'] ) ),
						/* translators: %s: number of bots. */
						sprintf( _n( 'stopped %s bot on the first try', 'stopped %s bots on the first try', (int) $st['sure'], 'dadsfam-login-security' ), number_format_i18n( (int) $st['sure'] ) ),
						/* translators: %s: number of lockouts. */
						sprintf( _n( 'spared real people %s lockout', 'spared real people %s lockouts', (int) $st['spared'], 'dadsfam-login-security' ), number_format_i18n( (int) $st['spared'] ) ),
					)
				)
			) . '</span>';
			echo '<span class="dfls-brainstrip-doc">' . esc_html( $doc['sentence'] ) . '</span>';
		} else {
			echo '<span>' . esc_html__( 'Switch it on under Settings → The Brain. It only ever makes lockouts less likely for real people.', 'dadsfam-login-security' ) . '</span>';
		}
		echo '</div><a class="dfls-brainstrip-go" href="' . esc_url( '#dfls-ask' ) . '"><span class="dashicons dashicons-format-chat"></span>' . esc_html__( 'Ask the Brain', 'dadsfam-login-security' ) . '</a>';
		echo '</section>';
	}

	/* ──────────────────────────────────────────────────────────────────
		The Brain page
		────────────────────────────────────────────────────────────────── */

	public static function render_brain() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( DFLS_Doctor::enabled() && DFLS_Doctor::summary()['last'] < time() - ( 12 * HOUR_IN_SECONDS ) ) {
			DFLS_Doctor::run( true );
		}
		$sum = DFLS_Brain::summary();
		$ap  = DFLS_Autopilot::overview();
		$doc = DFLS_Doctor::summary();

		DFLS_Admin::shell_open( self::PAGE_BRAIN );
		self::hero( $sum, $ap );
		self::ask_card();
		echo '<div class="dfls-cols"><div class="dfls-col-main">';
		self::rhythm_card();
		self::decisions_card();
		self::signals_card( $sum );
		echo '</div><div class="dfls-col-side">';
		self::autopilot_card( $ap );
		self::doctor_card( $doc );
		self::selfwork_card();
		echo '</div></div>';
		self::people_card();
		self::privacy_card();
		DFLS_Admin::shell_close();
	}

	/**
	 * @param array $sum Brain summary.
	 * @param array $ap  Autopilot overview.
	 */
	private static function hero( $sum, $ap ) {
		$st = $sum['stats'];
		if ( ! $sum['on'] ) {
			$state    = 'off';
			$headline = __( 'The Brain is switched off', 'dadsfam-login-security' );
			$detail   = __( 'Lockouts still work the old way — by counting wrong passwords. Switch the Brain on under Settings and it starts recognising your real people straight away.', 'dadsfam-login-security' );
		} elseif ( 2 === $ap['level'] ) {
			$state    = 'shields';
			$headline = __( 'Shields up — an attack is being held off', 'dadsfam-login-security' );
			$detail   = $ap['blurb'];
		} elseif ( 1 === $ap['level'] ) {
			$state    = 'watchful';
			$headline = __( 'Watchful — more knocking than usual', 'dadsfam-login-security' );
			$detail   = $ap['blurb'];
		} else {
			$state    = 'calm';
			$headline = __( 'Calm. It knows your people and is watching for bots.', 'dadsfam-login-security' );
			/* translators: 1: real sign-ins learned from, 2: attacks learned from. */
			$older = __( 'It has learned from %1$s real sign-ins and %2$s attacks on this site. A browser that has signed in before is never locked out by its address, and nothing it knows ever leaves this site.', 'dadsfam-login-security' );
			/* translators: 1: real sign-ins, e.g. "1 real sign-in"; 2: attacks, e.g. "1 attack". */
			$fresh  = __( 'It has learned from %1$s and %2$s on this site. A browser that has signed in before is never locked out by its address, and nothing it knows ever leaves this site.', 'dadsfam-login-security' );
			$detail = DFLS_Plugin::reads( $fresh, $older, 'It has learned from' )
				? sprintf( $fresh, DFLS_Plugin::count_of( $sum['learned_h'], 'real_signin' ), DFLS_Plugin::count_of( $sum['learned_a'], 'attack' ) )
				: sprintf( $older, number_format_i18n( $sum['learned_h'] ), number_format_i18n( $sum['learned_a'] ) );
		}
		$mode = ! $sum['on'] ? __( 'Off', 'dadsfam-login-security' ) : ( $sum['acting'] ? __( 'Learning and acting', 'dadsfam-login-security' ) : __( 'Learning, advising only', 'dadsfam-login-security' ) );
		echo '<section class="dfls-brain-hero is-' . esc_attr( $state ) . '" aria-label="' . esc_attr__( 'The Brain', 'dadsfam-login-security' ) . '">';
		echo '<div class="dfls-brain-art">';
		self::neural();
		echo '</div><div class="dfls-brain-copy">';
		echo '<div class="dfls-brain-pills"><span class="dfls-pill is-level">' . esc_html( $sum['on'] ? $ap['label'] : __( 'Off', 'dadsfam-login-security' ) ) . '</span><span class="dfls-pill">' . esc_html( $mode ) . '</span></div>';
		echo '<h2>' . esc_html( $headline ) . '</h2><p>' . esc_html( $detail ) . '</p>';
		echo '<div class="dfls-brain-stats">';
		$tiles = array(
			array( $sum['people'], _n( 'person it recognises', 'people it recognises', (int) $sum['people'], 'dadsfam-login-security' ) ),
			array( $sum['browsers'], _n( 'browser it trusts', 'browsers it trusts', (int) $sum['browsers'], 'dadsfam-login-security' ) ),
			array( (int) $st['sure'], _n( 'bot stopped on the first try', 'bots stopped on the first try', (int) $st['sure'], 'dadsfam-login-security' ) ),
			array( (int) $st['spared'] + (int) $st['rescued'], _n( 'lockout real people were spared', 'lockouts real people were spared', (int) $st['spared'] + (int) $st['rescued'], 'dadsfam-login-security' ) ),
		);
		foreach ( $tiles as $t ) {
			echo '<div><strong>' . esc_html( number_format_i18n( (int) $t[0] ) ) . '</strong><span>' . esc_html( $t[1] ) . '</span></div>';
		}
		echo '</div></div></section>';
	}

	/**
	 * The plain-English assistant. The conversation is drawn by assistant.js.
	 *
	 * @param bool $mini The small version for the WordPress dashboard.
	 */
	public static function ask_card( $mini = false ) {
		echo '<section class="dfls-card dfls-ask' . ( $mini ? ' is-mini' : '' ) . '" id="' . esc_attr( $mini ? 'dfls-ask-mini' : 'dfls-ask' ) . '" data-greeting="' . esc_attr( $mini ? 'short' : 'full' ) . '" aria-label="' . esc_attr__( 'Ask the Brain', 'dadsfam-login-security' ) . '">';
		echo '<div class="dfls-ask-head"><span class="dfls-ask-avatar" aria-hidden="true">';
		DFLS_Mark::render( $mini ? 30 : 46 );
		echo '</span><div><h2>' . esc_html__( 'Ask the Brain', 'dadsfam-login-security' ) . '</h2>';
		if ( ! $mini ) {
			echo '<p>' . esc_html__( 'Ask in plain English or Afrikaans — typos welcome. It answers from what it knows about your site, remembers what you were talking about, and offers the fix as one button. It runs right here on your site, not on an AI service.', 'dadsfam-login-security' ) . '</p>';
		}
		echo '</div></div>';
		echo '<div class="dfls-ask-log" role="log" aria-live="polite"></div>';
		echo '<form class="dfls-ask-form" autocomplete="off"><label class="screen-reader-text" for="dfls-ask-input">' . esc_html__( 'Your question', 'dadsfam-login-security' ) . '</label>';
		echo '<input type="text" id="dfls-ask-input" class="dfls-ask-input" maxlength="200" placeholder="' . esc_attr__( 'Ask anything… e.g. why can’t Sarah sign in?', 'dadsfam-login-security' ) . '" />';
		echo '<button type="submit" class="dfls-btn dfls-btn-primary dfls-ask-send"><span class="dashicons dashicons-arrow-right-alt"></span>' . esc_html__( 'Ask', 'dadsfam-login-security' ) . '</button></form>';
		echo '<noscript><p class="dfls-ask-noscript">' . esc_html__( 'Ask the Brain needs JavaScript switched on.', 'dadsfam-login-security' ) . '</p></noscript>';
		echo '</section>';
	}

	/** What the Brain worked out without being told. */
	private static function selfwork_card() {
		$check   = DFLS_Brain::self_check();
		$names   = DFLS_Brain::learned_names();
		$targets = DFLS_Brain::targeted_accounts( 7, 4 );
		echo '<section class="dfls-card dfls-selfwork"><div class="dfls-card-head"><h2><span class="dashicons dashicons-superhero"></span>' . esc_html__( 'Worked out by itself', 'dadsfam-login-security' ) . '</h2></div>';
		echo '<p class="dfls-selfcheck' . ( $check['false_alarms'] ? ' is-tuned' : '' ) . '"><span class="dashicons dashicons-yes-alt"></span><span>' . esc_html( $check['sentence'] ) . '</span></p>';
		echo '<h3 class="dfls-mini-h">' . esc_html__( 'Usernames only bots use', 'dadsfam-login-security' ) . '</h3>';
		if ( $names ) {
			echo '<div class="dfls-namechips">';
			foreach ( array_slice( array_keys( $names ), 0, 12 ) as $name ) {
				echo '<code>' . esc_html( $name ) . '</code>';
			}
			echo '</div>';
		} else {
			echo '<p class="dfls-muted">' . esc_html__( 'None yet. When several different addresses try a username nobody here has, it learns that only bots use it — and locks them out on the first try.', 'dadsfam-login-security' ) . '</p>';
		}
		echo '<h3 class="dfls-mini-h">' . esc_html__( 'Accounts being guessed this week', 'dadsfam-login-security' ) . '</h3>';
		if ( $targets ) {
			echo '<ul class="dfls-targets">';
			foreach ( $targets as $t ) {
				/* translators: %s: number of wrong passwords. */
				echo '<li><span>' . esc_html( $t['name'] ) . '</span><em>' . esc_html( sprintf( _n( '%s wrong password', '%s wrong passwords', $t['tries'], 'dadsfam-login-security' ), number_format_i18n( $t['tries'] ) ) ) . '</em></li>';
			}
			echo '</ul>';
		} else {
			echo '<p class="dfls-muted">' . esc_html__( 'None of your real accounts is being guessed. Bots only tried usernames that do not exist here.', 'dadsfam-login-security' ) . '</p>';
		}
		echo '<h3 class="dfls-mini-h">' . esc_html__( 'Help from DadsFam AntiSpam', 'dadsfam-login-security' ) . '</h3>';
		if ( defined( 'DFSAS_VERSION' ) ) {
			$n = DFLS_Brain::spam_count();
			/* translators: %s: number of addresses. */
			echo '<p class="dfls-muted">' . esc_html( sprintf( _n( 'Knows %s address that sent spam to your forms in the last two weeks, and treats it with suspicion if it tries to sign in.', 'Knows %s addresses that sent spam to your forms in the last two weeks, and treats them with suspicion if they try to sign in.', $n, 'dadsfam-login-security' ), number_format_i18n( $n ) ) ) . '</p>';
		} else {
			echo '<p class="dfls-muted">' . esc_html__( 'When DadsFam AntiSpam is installed too, the Brain also learns from the spammers it catches on your forms.', 'dadsfam-login-security' ) . '</p>';
		}
		echo '</section>';
	}

	/** When the attacks come: a heat-map of the last four weeks. */
	private static function rhythm_card() {
		$r = DFLS_Brain::rhythm();
		echo '<section class="dfls-card dfls-rhythm" id="dfls-rhythm"><div class="dfls-card-head"><h2><span class="dashicons dashicons-clock"></span>' . esc_html__( 'When they come', 'dadsfam-login-security' ) . '</h2><span class="dfls-muted">' . esc_html__( 'Last 4 weeks', 'dadsfam-login-security' ) . '</span></div>';
		if ( $r['total'] < 10 ) {
			echo '<p class="dfls-muted">' . esc_html__( 'Not enough break-in attempts yet to show a pattern. Quiet is good.', 'dadsfam-login-security' ) . '</p></section>';
			return;
		}
		$day   = date_i18n( 'l', mktime( 0, 0, 0, 1, 5 + (int) $r['peak_day'], 2026 ) );
		$hour  = date_i18n( 'ga', mktime( (int) $r['peak_hour'], 0, 0, 1, 1, 2026 ) );
		$quiet = date_i18n( 'ga', mktime( (int) $r['quiet_hour'], 0, 0, 1, 1, 2026 ) );
		/* translators: 1: day of the week, 2: time of day, 3: time of day. */
		$caption = sprintf( __( 'Darker squares mean more break-in attempts. Busiest: %1$s, and around %2$s on any day. Quietest: around %3$s.', 'dadsfam-login-security' ), $day, $hour, $quiet );
		$max     = max( 1, (int) $r['max'] );
		echo '<div class="dfls-heat" role="img" aria-label="' . esc_attr( $caption ) . '"><span></span>';
		for ( $h = 0; $h < 24; $h++ ) {
			echo '<span class="dfls-heat-h">' . ( 0 === $h % 6 ? esc_html( date_i18n( 'ga', mktime( $h, 0, 0, 1, 1, 2026 ) ) ) : '' ) . '</span>';
		}
		for ( $d = 0; $d < 7; $d++ ) {
			$dname = date_i18n( 'D', mktime( 0, 0, 0, 1, 5 + $d, 2026 ) );
			echo '<b>' . esc_html( $dname ) . '</b>';
			for ( $h = 0; $h < 24; $h++ ) {
				$n    = (int) $r['grid'][ $d ][ $h ];
				$peak = ( $d === (int) $r['cell'][0] && $h === (int) $r['cell'][1] );
				/* translators: 1: day, 2: time of day, 3: number of attempts. */
				$tip = sprintf( _n( '%1$s around %2$s: %3$s attempt', '%1$s around %2$s: %3$s attempts', $n, 'dadsfam-login-security' ), $dname, date_i18n( 'ga', mktime( $h, 0, 0, 1, 1, 2026 ) ), number_format_i18n( $n ) );
				echo '<i style="' . esc_attr( '--v:' . round( $n / $max, 3 ) . ';--d:' . ( $d * 24 + $h ) ) . '"' . ( $peak ? ' class="is-peak"' : '' ) . ' title="' . esc_attr( $tip ) . '"></i>';
			}
		}
		echo '</div><p class="dfls-rhythm-caption">' . esc_html( $caption ) . '</p></section>';
	}

	private static function decisions_card() {
		$rows = DFLS_Plugin::instance()->logger->recent_security( 12 );
		echo '<section class="dfls-card"><div class="dfls-card-head"><h2><span class="dashicons dashicons-visibility"></span>' . esc_html__( 'What it decided, and why', 'dadsfam-login-security' ) . '</h2>';
		echo '<a class="dfls-link-btn" href="' . esc_url( DFLS_Admin::page_url( DFLS_Admin::PAGE_ACTIVITY ) ) . '">' . esc_html__( 'Everything', 'dadsfam-login-security' ) . '</a></div>';
		if ( empty( $rows ) ) {
			echo '<div class="dfls-empty"><span class="dashicons dashicons-smiley"></span>' . esc_html__( 'No wrong passwords or blocked attempts yet. When they come, each one is explained here in plain words.', 'dadsfam-login-security' ) . '</div></section>';
			return;
		}
		$now = strtotime( current_time( 'mysql' ) );
		echo '<ul class="dfls-decisions">';
		foreach ( $rows as $r ) {
			list( $band, $badge, $say ) = self::row_story( $r );
			echo '<li class="is-' . esc_attr( $band ) . '"><span class="dfls-verdict is-' . esc_attr( $band ) . '">' . esc_html( '' !== $badge ? $badge : __( 'Wrong password', 'dadsfam-login-security' ) ) . '</span>';
			echo '<div class="dfls-decision-body"><div class="dfls-decision-top"><code>' . esc_html( $r->ip ) . '</code>' . ( $r->username ? '<span class="dfls-feed-user">' . esc_html( $r->username ) . '</span>' : '' ) . '<time>' . esc_html( sprintf( /* translators: %s: time ago. */ __( '%s ago', 'dadsfam-login-security' ), human_time_diff( strtotime( $r->log_time ), $now ) ) ) . '</time></div>';
			if ( '' !== $say ) {
				echo '<p>' . esc_html( $say ) . '</p>';
			}
			echo '</div></li>';
		}
		echo '</ul></section>';
	}

	/**
	 * @param array $sum Brain summary.
	 */
	private static function signals_card( $sum ) {
		echo '<section class="dfls-card"><div class="dfls-card-head"><h2><span class="dashicons dashicons-chart-bar"></span>' . esc_html__( 'What it pays attention to', 'dadsfam-login-security' ) . '</h2></div>';
		echo '<p class="dfls-muted">' . esc_html__( 'How strongly each clue points to a bot (red) or to a real person (green) on this site right now. It started with sensible knowledge and sharpens it with every sign-in.', 'dadsfam-login-security' ) . '</p>';
		echo '<ul class="dfls-signals">';
		foreach ( $sum['signals'] as $s ) {
			$bot = $s['weight'] > 0;
			$pct = (int) min( 100, max( 6, round( abs( $s['weight'] ) / 4 * 100 ) ) );
			echo '<li class="' . ( $bot ? 'is-bot' : 'is-person' ) . '"><span class="dfls-signal-label">' . esc_html( ucfirst( $s['label'] ) ) . '</span>';
			echo '<span class="dfls-signal-track"><span style="width:' . esc_attr( (string) $pct ) . '%"></span></span>';
			echo '<span class="dfls-signal-side">' . esc_html( $bot ? __( 'bot', 'dadsfam-login-security' ) : __( 'person', 'dadsfam-login-security' ) ) . '</span></li>';
		}
		echo '</ul></section>';
	}

	/**
	 * @param array $ap Autopilot overview.
	 */
	private static function autopilot_card( $ap ) {
		echo '<section class="dfls-card dfls-apcard is-' . esc_attr( $ap['slug'] ) . '"><div class="dfls-card-head"><h2><span class="dashicons dashicons-airplane"></span>' . esc_html__( 'Autopilot', 'dadsfam-login-security' ) . '</h2>';
		echo '<span class="dfls-ap-level is-' . esc_attr( $ap['on'] ? $ap['slug'] : 'off' ) . '">' . esc_html( $ap['on'] ? $ap['label'] : __( 'Off', 'dadsfam-login-security' ) ) . '</span></div>';
		echo '<p class="dfls-muted">' . esc_html( $ap['on'] ? $ap['blurb'] : __( 'Switched off. Turn it on under Settings → The Brain.', 'dadsfam-login-security' ) ) . '</p>';
		if ( ! empty( $ap['bans'] ) ) {
			echo '<h3 class="dfls-mini-h">' . esc_html__( 'Networks it is holding back', 'dadsfam-login-security' ) . '</h3><ul class="dfls-bans">';
			foreach ( $ap['bans'] as $cidr => $b ) {
				$url = wp_nonce_url( admin_url( 'admin-post.php?action=dfls_ap_lift&cidr=' . rawurlencode( $cidr ) ), 'dfls_ap_lift' );
				echo '<li><code>' . esc_html( $cidr ) . '</code><span>' . esc_html( sprintf( /* translators: %s: time left. */ __( 'for %s more', 'dadsfam-login-security' ), human_time_diff( time(), (int) $b['until'] ) ) ) . '</span>';
				echo '<a class="dfls-btn dfls-btn-soft" data-dfls-confirm="' . esc_attr__( 'Let this network try again now?', 'dadsfam-login-security' ) . '" href="' . esc_url( $url ) . '">' . esc_html__( 'Lift', 'dadsfam-login-security' ) . '</a></li>';
			}
			echo '</ul>';
		}
		if ( ! empty( $ap['journal'] ) ) {
			echo '<h3 class="dfls-mini-h">' . esc_html__( 'What it did lately', 'dadsfam-login-security' ) . '</h3><ul class="dfls-journal">';
			foreach ( array_slice( $ap['journal'], 0, 5 ) as $j ) {
				echo '<li class="is-' . esc_attr( $j['kind'] ) . '"><time>' . esc_html( sprintf( /* translators: %s: time ago. */ __( '%s ago', 'dadsfam-login-security' ), human_time_diff( (int) $j['t'], time() ) ) ) . '</time>' . esc_html( $j['text'] ) . '</li>';
			}
			echo '</ul>';
		} elseif ( $ap['on'] ) {
			echo '<div class="dfls-empty is-small"><span class="dashicons dashicons-yes-alt"></span>' . esc_html__( 'Nothing to do so far. It springs into action the moment an attack starts.', 'dadsfam-login-security' ) . '</div>';
		}
		echo '</section>';
	}

	/**
	 * @param array $doc Self-repair summary.
	 */
	private static function doctor_card( $doc ) {
		echo '<section class="dfls-card dfls-doccard"><div class="dfls-card-head"><h2><span class="dashicons dashicons-admin-tools"></span>' . esc_html__( 'Self-repair', 'dadsfam-login-security' ) . '</h2></div>';
		echo '<p class="dfls-doc-line' . ( empty( $doc['recent'] ) && empty( $doc['advice'] ) ? ' is-ok' : '' ) . '">' . esc_html( $doc['on'] ? $doc['sentence'] : __( 'Switched off — it will not fix anything by itself.', 'dadsfam-login-security' ) ) . '</p>';
		if ( ! empty( $doc['recent'] ) ) {
			echo '<ul class="dfls-doc-list">';
			foreach ( array_slice( $doc['recent'], 0, 5 ) as $f ) {
				echo '<li><span class="dashicons dashicons-yes"></span>' . esc_html( $f['what'] ) . '</li>';
			}
			echo '</ul>';
		}
		if ( ! empty( $doc['advice'] ) ) {
			echo '<h3 class="dfls-mini-h">' . esc_html__( 'Needs you', 'dadsfam-login-security' ) . '</h3><ul class="dfls-doc-list is-advice">';
			foreach ( $doc['advice'] as $a ) {
				echo '<li><span class="dashicons dashicons-warning"></span>' . esc_html( $a ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<a class="dfls-btn dfls-btn-primary" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dfls_doctor_run' ), 'dfls_doctor_run' ) ) . '"><span class="dashicons dashicons-update"></span>' . esc_html__( 'Check everything now', 'dadsfam-login-security' ) . '</a>';
		echo '</section>';
	}

	private static function people_card() {
		$people = DFLS_Brain::people( 12 );
		echo '<section class="dfls-card"><div class="dfls-card-head"><h2><span class="dashicons dashicons-groups"></span>' . esc_html__( 'People it recognises', 'dadsfam-login-security' ) . '</h2></div>';
		echo '<p class="dfls-muted">' . esc_html__( 'Everyone who has signed in with the right password. Their browsers are recognised, so their typos never lock them out — even on a shared connection that a bot is also using.', 'dadsfam-login-security' ) . '</p>';
		if ( empty( $people ) ) {
			echo '<div class="dfls-empty"><span class="dashicons dashicons-admin-users"></span>' . esc_html__( 'Nobody yet. Each person is recognised from their next successful sign-in.', 'dadsfam-login-security' ) . '</div></section>';
			return;
		}
		echo '<ul class="dfls-people">';
		foreach ( $people as $p ) {
			$u    = $p['user'];
			$pr   = $p['profile'];
			$name = $u->display_name ? $u->display_name : $u->user_login;
			$init = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 1 ) : substr( $name, 0, 1 );
			$devs = array();
			foreach ( $pr['devices'] as $d ) {
				$devs[] = $d['label'];
			}
			echo '<li><span class="dfls-avatar" aria-hidden="true">' . esc_html( strtoupper( $init ) ) . '</span><div class="dfls-person">';
			echo '<strong>' . esc_html( $name ) . '</strong>';
			echo '<span>' . esc_html(
				self::seen_line( (int) $pr['logins'], count( $pr['devices'] ), $pr['last'] ? human_time_diff( (int) $pr['last'], time() ) : '—' )
			) . '</span>';
			if ( $devs ) {
				echo '<em>' . esc_html( implode( ' · ', array_unique( $devs ) ) ) . '</em>';
			}
			echo '</div>';
			if ( $pr['devices'] ) {
				$url = wp_nonce_url( admin_url( 'admin-post.php?action=dfls_forget_browsers&user=' . (int) $u->ID ), 'dfls_forget_browsers' );
				echo '<a class="dfls-btn dfls-btn-soft" data-dfls-confirm="' . esc_attr__( 'Forget this person’s browsers? They will be recognised again after their next sign-in.', 'dadsfam-login-security' ) . '" href="' . esc_url( $url ) . '">' . esc_html__( 'Forget browsers', 'dadsfam-login-security' ) . '</a>';
			}
			echo '</li>';
		}
		echo '</ul></section>';
	}

	private static function privacy_card() {
		echo '<section class="dfls-card dfls-privacy"><div class="dfls-card-head"><h2><span class="dashicons dashicons-privacy"></span>' . esc_html__( 'Where this knowledge lives', 'dadsfam-login-security' ) . '</h2>';
		echo '<a class="dfls-link-btn" data-dfls-confirm="' . esc_attr__( 'Make the Brain forget everything it has learned about bots and sign-ins? The people it recognises are kept.', 'dadsfam-login-security' ) . '" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dfls_brain_reset' ), 'dfls_brain_reset' ) ) . '">' . esc_html__( 'Start the Brain afresh', 'dadsfam-login-security' ) . '</a></div>';
		echo '<p>' . esc_html__( 'On this site, and nowhere else. No outside service, no AI company, no account. The networks your people sign in from are stored only as scrambled fingerprints that cannot be turned back into addresses, and a recognised browser carries a signed cookie that only this site can read.', 'dadsfam-login-security' ) . '</p>';
		echo '</section>';
	}

	/* ──────────────────────────────────────────────────────────────────
		Settings card (on the Settings page)
		────────────────────────────────────────────────────────────────── */

	/**
	 * @param array $s Settings.
	 */
	public static function settings_card( $s ) {
		$rows = array(
			array( 'brain_enabled', __( 'Switch the Brain on', 'dadsfam-login-security' ), __( 'Learns who your real people are and how bots behave, and explains every sign-in attempt in plain words. Nothing is ever sent anywhere.', 'dadsfam-login-security' ) ),
			array( 'trusted_browsers', __( 'Never lock out a browser that has signed in here before', 'dadsfam-login-security' ), __( 'A real person’s browser is recognised after they sign in. Their typos do not count against their address, and a lockout on a shared connection does not stop them.', 'dadsfam-login-security' ) ),
			array( 'brain_act', __( 'Let the Brain lock obvious bots out sooner', 'dadsfam-login-security' ), __( 'When it is almost certain an attempt is a bot — a script, no browser, dozens of usernames — one wrong password is enough. Never applies to recognised browsers or your people’s networks.', 'dadsfam-login-security' ) ),
			array( 'autopilot', __( 'Autopilot', 'dadsfam-login-security' ), __( 'Raises the shields during an attack and keeps attacking networks away for a while, then lowers everything again once it is quiet. Networks your people use are never blocked.', 'dadsfam-login-security' ) ),
			array( 'rescue_email', __( 'Offer an unlock link by email', 'dadsfam-login-security' ), __( 'The lockout message gets an “Email me an unlock link” button. The link goes to the account’s own email address and only ever unlocks its owner.', 'dadsfam-login-security' ) ),
			array( 'self_repair', __( 'Fix problems by itself', 'dadsfam-login-security' ), __( 'Checks its own setup every day and after every update, and fixes what is safe to fix — like the Cloudflare setting that lets one bot lock everybody out.', 'dadsfam-login-security' ) ),
			array( 'weekly_letter', __( 'Email me the Brain’s weekly letter', 'dadsfam-login-security' ), __( 'Every Monday morning: the week’s story in plain English — attacks, bots stopped on the first try, what it did by itself, and whether any real person was locked out. Goes to your notification email.', 'dadsfam-login-security' ) ),
		);
		echo '<section class="dfls-card dfls-card-brain" id="brain">';
		echo '<div class="dfls-card-head"><h2><span class="dashicons dashicons-lightbulb"></span>' . esc_html__( 'The Brain', 'dadsfam-login-security' ) . '</h2><a class="dfls-link-btn" href="' . esc_url( DFLS_Admin::page_url( self::PAGE_BRAIN ) ) . '">' . esc_html__( 'See what it knows', 'dadsfam-login-security' ) . '</a></div>';
		echo '<p class="dfls-muted">' . esc_html__( 'The plugin’s own intelligence, running entirely on your site. Everything here except the weekly letter is on by default and safe to leave on — each switch makes lockouts smarter, never harsher on real people.', 'dadsfam-login-security' ) . '</p>';
		foreach ( $rows as $r ) {
			echo '<label class="dfls-toggle"><span class="dfls-toggle-text"><strong>' . esc_html( $r[1] ) . '</strong><em>' . esc_html( $r[2] ) . '</em></span>';
			echo '<span class="dfls-switch"><input type="checkbox" name="' . esc_attr( $r[0] ) . '" value="1"' . checked( ! empty( $s[ $r[0] ] ), true, false ) . ' /><span class="dfls-slider"></span></span></label>';
		}
		echo '</section>';
	}

	/* ──────────────────────────────────────────────────────────────────
		Support
		────────────────────────────────────────────────────────────────── */

	public static function render_support() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wp_version;
		$env = sprintf(
			'DadsFam Login Security %1$s%2$s · WordPress %3$s · PHP %4$s · %5$s',
			DFLS_VERSION,
			defined( 'DFLSP_VERSION' ) ? ' + Pro ' . DFLSP_VERSION : '',
			$wp_version,
			PHP_VERSION,
			is_multisite() ? 'multisite' : 'single site'
		);
		DFLS_Admin::shell_open( self::PAGE_SUPPORT );
		echo '<section class="dfls-card dfls-support-hero"><div class="dfls-card-head"><h2><span class="dashicons dashicons-sos"></span>' . esc_html__( 'Stuck? A real person will help.', 'dadsfam-login-security' ) . '</h2></div>';
		echo '<p class="dfls-muted">' . esc_html__( 'Most answers are in “If something goes wrong” on the Dashboard. If yours is not, write in — plain words are perfect.', 'dadsfam-login-security' ) . '</p>';
		echo '<div class="dfls-support-routes">';
		$routes = array(
			array( 'dashicons-email', __( 'Email us', 'dadsfam-login-security' ), 'support@dadsfam.co.za', 'mailto:support@dadsfam.co.za' ),
			array( 'dashicons-format-chat', __( 'Ask the community', 'dadsfam-login-security' ), 'forum.dadsfam.co.za', 'https://forum.dadsfam.co.za/' ),
			array( 'dashicons-wordpress', __( 'WordPress.org support forum', 'dadsfam-login-security' ), 'wordpress.org/support/plugin/dadsfam-login-security', 'https://wordpress.org/support/plugin/dadsfam-login-security/' ),
		);
		foreach ( $routes as $r ) {
			echo '<a class="dfls-route" href="' . esc_url( $r[3] ) . '" target="_blank" rel="noopener noreferrer"><span class="dashicons ' . esc_attr( $r[0] ) . '"></span><strong>' . esc_html( $r[1] ) . '</strong><em>' . esc_html( $r[2] ) . '</em></a>';
		}
		echo '</div></section>';

		echo '<section class="dfls-card"><div class="dfls-card-head"><h2><span class="dashicons dashicons-clipboard"></span>' . esc_html__( 'When you write in, include this line', 'dadsfam-login-security' ) . '</h2></div>';
		echo '<div class="dfls-envline"><code>' . esc_html( $env ) . '</code><button type="button" class="dfls-btn dfls-btn-soft" data-copy="' . esc_attr( $env ) . '">' . esc_html__( 'Copy', 'dadsfam-login-security' ) . '</button></div>';
		echo '<p class="dfls-help">' . esc_html__( 'It tells us exactly what you are running, so we can help on the first reply instead of the third.', 'dadsfam-login-security' ) . '</p></section>';

		$more = array(
			array( __( 'DadsFam Backups', 'dadsfam-login-security' ), __( 'Automatic backups to Google Drive or OneDrive, with one-click restore.', 'dadsfam-login-security' ), 'https://wordpress.org/plugins/dadsfam-backups/', 'dashicons-backup' ),
			array( __( 'DadsFam Cache', 'dadsfam-login-security' ), __( 'Makes WordPress lekker fast with plain-English page caching.', 'dadsfam-login-security' ), 'https://wordpress.org/plugins/dadsfam-cache/', 'dashicons-performance' ),
			array( __( 'DadsFam SEO', 'dadsfam-login-security' ), __( 'Scores every page and tells you exactly what to fix.', 'dadsfam-login-security' ), 'https://wordpress.org/plugins/dadsfam-seo/', 'dashicons-search' ),
			array( __( 'DadsFam Email SMTP', 'dadsfam-login-security' ), __( 'Makes sure your site’s emails actually arrive — lockout alerts included.', 'dadsfam-login-security' ), 'https://wordpress.org/plugins/dadsfam-email-smtp/', 'dashicons-email-alt' ),
			array( __( 'DadsFam Invoice Manager', 'dadsfam-login-security' ), __( 'Tidy PDF invoices for WooCommerce, done for you.', 'dadsfam-login-security' ), 'https://wordpress.org/plugins/dadsfam-invoice-manager/', 'dashicons-media-spreadsheet' ),
			array( __( 'DadsFam AntiSpam', 'dadsfam-login-security' ), __( 'Stops form and comment spam without puzzles, with its own self-learning brain.', 'dadsfam-login-security' ), 'https://plugins.dadsfam.co.za/dadsfam-anti-spam-free-and-pro/', 'dashicons-shield' ),
		);
		echo '<section class="dfls-card dfls-more"><div class="dfls-card-head"><h2><span class="dashicons dashicons-heart"></span>' . esc_html__( 'More from DadsFam', 'dadsfam-login-security' ) . '</h2></div>';
		echo '<p class="dfls-muted">' . esc_html__( 'The same plain-English, nothing-held-back approach, for the rest of your site. All free.', 'dadsfam-login-security' ) . '</p><div class="dfls-more-grid">';
		foreach ( $more as $m ) {
			echo '<a class="dfls-more-item" href="' . esc_url( $m[2] ) . '" target="_blank" rel="noopener noreferrer"><span class="dfls-more-icon"><span class="dashicons ' . esc_attr( $m[3] ) . '"></span></span><span><strong>' . esc_html( $m[0] ) . '</strong><em>' . esc_html( $m[1] ) . '</em></span></a>';
		}
		echo '</div></section>';
		DFLS_Admin::shell_close();
	}

	/* ──────────────────────────────────────────────────────────────────
		What's new (hand-written; keep in step with readme.txt)
		────────────────────────────────────────────────────────────────── */

	public static function render_changelog() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$versions = DFLS_Changelog::versions();
		DFLS_Admin::shell_open( self::PAGE_CHANGELOG );
		echo '<div class="dfls-changelog">';
		foreach ( $versions as $v ) {
			echo '<section class="dfls-card dfls-cl"><div class="dfls-cl-head"><span class="dfls-cl-num">' . esc_html( $v[0] ) . '</span><span class="dfls-cl-date">' . esc_html( $v[1] ) . '</span><span class="dfls-cl-tag">' . esc_html( $v[2] ) . '</span></div>';
			if ( $v[3] ) {
				echo '<h3 class="dfls-cl-group is-new">' . esc_html__( 'New', 'dadsfam-login-security' ) . '</h3><ul>';
				foreach ( $v[3] as $li ) {
					echo '<li>' . esc_html( $li ) . '</li>';
				}
				echo '</ul>';
			}
			if ( $v[4] ) {
				echo '<h3 class="dfls-cl-group is-fixed">' . esc_html__( 'Fixed', 'dadsfam-login-security' ) . '</h3><ul>';
				foreach ( $v[4] as $li ) {
					echo '<li>' . esc_html( $li ) . '</li>';
				}
				echo '</ul>';
			}
			echo '</section>';
		}
		echo '<p class="dfls-muted">' . esc_html__( 'Older versions are listed on the plugin’s WordPress.org page.', 'dadsfam-login-security' ) . '</p></div>';
		DFLS_Admin::shell_close();
	}

	/**
	 * "3 sign-ins · 2 recognised browsers · last seen 5 mins ago" - with the singular for one.
	 *
	 * @param int    $logins  Sign-ins.
	 * @param int    $devices Recognised browsers.
	 * @param string $ago     How long ago.
	 * @return string
	 */
	private static function seen_line( $logins, $devices, $ago ) {
		/* translators: 1: sign-ins, 2: browsers, 3: time ago. */
		$older = __( '%1$s sign-ins · %2$s recognised browsers · last seen %3$s ago', 'dadsfam-login-security' );
		/* translators: 1: sign-ins, e.g. "1 sign-in"; 2: browsers, e.g. "1 recognised browser"; 3: time ago. */
		$fresh = __( '%1$s · %2$s · last seen %3$s ago', 'dadsfam-login-security' );
		return DFLS_Plugin::reads( $fresh, $older, 'last seen' )
			? sprintf( $fresh, DFLS_Plugin::count_of( $logins, 'signin' ), DFLS_Plugin::count_of( $devices, 'browser' ), $ago )
			: sprintf( $older, number_format_i18n( $logins ), number_format_i18n( $devices ), $ago );
	}
}
