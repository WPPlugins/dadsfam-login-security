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
	const PAGE_CHANGELOG = 'dfls-whats-new';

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
				__( 'The Brain recognises %1$s people and %2$s of their browsers', 'dadsfam-login-security' ),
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
		$signals = '' !== (string) $r->signals ? explode( ',', (string) $r->signals ) : array();
		$score   = ( isset( $r->score ) && null !== $r->score && '' !== $r->score ) ? (int) $r->score : null;
		switch ( (string) $r->status ) {
			case DFLS_Logger::STATUS_BLOCKED:
				$why = array(
					'honeypot'       => __( 'Fell into the invisible bot trap.', 'dadsfam-login-security' ),
					'deny_list'      => __( 'On your deny list.', 'dadsfam-login-security' ),
					'network_block'  => __( 'Its whole network is blocked by the Autopilot.', 'dadsfam-login-security' ),
					'shields_xmlrpc' => __( 'Tried the XML-RPC door while the shields were up.', 'dadsfam-login-security' ),
				);
				$say = __( 'Turned away before a password was checked.', 'dadsfam-login-security' );
				foreach ( $signals as $s ) {
					if ( isset( $why[ $s ] ) ) {
						$say = $why[ $s ];
					}
				}
				return array( 'bot', __( 'Blocked', 'dadsfam-login-security' ), $say );
			case DFLS_Logger::STATUS_LOCKOUT:
				if ( in_array( 'brain', $signals, true ) ) {
					return array( 'bot', __( 'Locked out', 'dadsfam-login-security' ), __( 'Locked out on the first try — the Brain was sure it was a bot.', 'dadsfam-login-security' ) );
				}
				if ( in_array( 'bot_username', $signals, true ) ) {
					return array( 'bot', __( 'Locked out', 'dadsfam-login-security' ), __( 'Locked out on the first try — it used a username only bots use.', 'dadsfam-login-security' ) );
				}
				return array( 'likely', __( 'Locked out', 'dadsfam-login-security' ), __( 'Too many wrong passwords.', 'dadsfam-login-security' ) );
			case DFLS_Logger::STATUS_SUCCESS:
				return array( 'person', __( 'Real person', 'dadsfam-login-security' ), __( 'Signed in with the right password.', 'dadsfam-login-security' ) );
		}
		$v = DFLS_Brain::verdict( $score, (string) $r->label );
		if ( 'h' === (string) $r->label ) {
			return array( 'person', __( 'Real person', 'dadsfam-login-security' ), __( 'A typo — the right password followed soon after.', 'dadsfam-login-security' ) );
		}
		if ( 'a' === (string) $r->label ) {
			return array( 'bot', __( 'Attack', 'dadsfam-login-security' ), __( 'Tried a username that does not exist here.', 'dadsfam-login-security' ) . ( $signals ? ' ' . DFLS_Brain::explain( $signals ) : '' ) );
		}
		return array( $v[0], $v[1], $signals ? DFLS_Brain::explain( $signals ) : '' );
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
				sprintf(
					/* translators: 1: autopilot level, 2: people, 3: bots stopped, 4: people spared. */
					__( 'Autopilot: %1$s · knows %2$s people · stopped %3$s bots on the first try · spared real people %4$s lockouts', 'dadsfam-login-security' ),
					$ap['label'],
					number_format_i18n( $c['people'] ),
					number_format_i18n( (int) $st['sure'] ),
					number_format_i18n( (int) $st['spared'] )
				)
			) . '</span>';
			echo '<span class="dfls-brainstrip-doc">' . esc_html( $doc['sentence'] ) . '</span>';
		} else {
			echo '<span>' . esc_html__( 'Switch it on under Settings → The Brain. It only ever makes lockouts less likely for real people.', 'dadsfam-login-security' ) . '</span>';
		}
		echo '</div><a class="dfls-brainstrip-go" href="' . esc_url( DFLS_Admin::page_url( self::PAGE_BRAIN ) ) . '">' . esc_html__( 'Open the Brain', 'dadsfam-login-security' ) . '<span class="dashicons dashicons-arrow-right-alt2"></span></a>';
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
		echo '<div class="dfls-cols"><div class="dfls-col-main">';
		self::decisions_card();
		self::signals_card( $sum );
		echo '</div><div class="dfls-col-side">';
		self::autopilot_card( $ap );
		self::doctor_card( $doc );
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
			$detail   = sprintf(
				/* translators: 1: real sign-ins learned from, 2: attacks learned from. */
				__( 'It has learned from %1$s real sign-ins and %2$s attacks on this site. A browser that has signed in before is never locked out by its address, and nothing it knows ever leaves this site.', 'dadsfam-login-security' ),
				number_format_i18n( $sum['learned_h'] ),
				number_format_i18n( $sum['learned_a'] )
			);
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
			array( $sum['people'], __( 'people it recognises', 'dadsfam-login-security' ) ),
			array( $sum['browsers'], __( 'browsers it trusts', 'dadsfam-login-security' ) ),
			array( (int) $st['sure'], __( 'bots stopped on the first try', 'dadsfam-login-security' ) ),
			array( (int) $st['spared'] + (int) $st['rescued'], __( 'lockouts real people were spared', 'dadsfam-login-security' ) ),
		);
		foreach ( $tiles as $t ) {
			echo '<div><strong>' . esc_html( number_format_i18n( (int) $t[0] ) ) . '</strong><span>' . esc_html( $t[1] ) . '</span></div>';
		}
		echo '</div></div></section>';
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
				sprintf(
					/* translators: 1: sign-ins, 2: browsers, 3: time ago. */
					__( '%1$s sign-ins · %2$s recognised browsers · last seen %3$s ago', 'dadsfam-login-security' ),
					number_format_i18n( (int) $pr['logins'] ),
					number_format_i18n( count( $pr['devices'] ) ),
					$pr['last'] ? human_time_diff( (int) $pr['last'], time() ) : '—'
				)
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
		);
		echo '<section class="dfls-card dfls-card-brain" id="brain">';
		echo '<div class="dfls-card-head"><h2><span class="dashicons dashicons-lightbulb"></span>' . esc_html__( 'The Brain', 'dadsfam-login-security' ) . '</h2><a class="dfls-link-btn" href="' . esc_url( DFLS_Admin::page_url( self::PAGE_BRAIN ) ) . '">' . esc_html__( 'See what it knows', 'dadsfam-login-security' ) . '</a></div>';
		echo '<p class="dfls-muted">' . esc_html__( 'The plugin’s own intelligence, running entirely on your site. Everything here is on by default and safe to leave on — each switch makes lockouts smarter, never harsher on real people.', 'dadsfam-login-security' ) . '</p>';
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
		$versions = array(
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
}
