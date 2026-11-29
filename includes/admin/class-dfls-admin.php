<?php
/**
 * Admin UI: one branded, tabbed screen (Dashboard · Activity · Settings)
 * plus the action handlers behind it. The Pro add-on renders its own tabs
 * inside the same shell via DFLS_Admin::shell_open() / shell_close().
 *
 * Written for someone who is not technical and is possibly in a panic:
 * every screen leads with what is true right now and what to do about it.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

class DFLS_Admin {

	const PARENT        = 'dadsfam-login-security';
	const PAGE_ACTIVITY = 'dfls-log';
	const PAGE_SETTINGS = 'dfls-settings';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );

		// Action handlers (admin-post = works with or without JS).
		add_action( 'admin_post_dfls_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_dfls_clear_log', array( $this, 'handle_clear_log' ) );
		add_action( 'admin_post_dfls_export_log', array( $this, 'handle_export_log' ) );
		add_action( 'admin_post_dfls_unblock', array( $this, 'handle_unblock' ) );
		add_action( 'admin_post_dfls_unblock_all', array( $this, 'handle_unblock_all' ) );
		add_action( 'admin_post_dfls_block_ip', array( $this, 'handle_block_ip' ) );
		add_action( 'admin_post_dfls_allow_me', array( $this, 'handle_allow_me' ) );
		add_action( 'admin_post_dfls_apply_preset', array( $this, 'handle_apply_preset' ) );
		add_action( 'admin_post_dfls_watch', array( $this, 'handle_watch' ) );

		// AJAX (nicer UX; every action has a non-JS fallback above).
		add_action( 'wp_ajax_dfls_unblock', array( $this, 'ajax_unblock' ) );
		add_action( 'wp_ajax_dfls_live_stats', array( $this, 'ajax_live_stats' ) );

		add_action( 'wp_dashboard_setup', array( $this, 'dashboard_widget' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
	}

	/* ──────────────────────────────────────────────────────────────────
		Tabs + menus
		────────────────────────────────────────────────────────────────── */

	/**
	 * The tab bar. Each entry is a real admin page so the WordPress menu
	 * highlights correctly. Add-ons append via the filter.
	 *
	 * @return array slug => array( label, page, icon )
	 */
	public static function tabs() {
		$tabs = array(
			'dashboard' => array(
				'label' => __( 'Dashboard', 'dadsfam-login-security' ),
				'page'  => self::PARENT,
				'icon'  => 'dashicons-shield',
			),
			'brain'     => array(
				'label' => __( 'The Brain', 'dadsfam-login-security' ),
				'page'  => DFLS_Admin_Brain::PAGE_BRAIN,
				'icon'  => 'dashicons-lightbulb',
			),
			'activity'  => array(
				'label' => __( 'Activity', 'dadsfam-login-security' ),
				'page'  => self::PAGE_ACTIVITY,
				'icon'  => 'dashicons-list-view',
			),
			'settings'  => array(
				'label' => __( 'Settings', 'dadsfam-login-security' ),
				'page'  => self::PAGE_SETTINGS,
				'icon'  => 'dashicons-admin-generic',
			),
		);
		/**
		 * Filter the admin tabs. The Pro add-on appends its own.
		 *
		 * A tab's page slug must start with "dfls" (or be this plugin's own
		 * slug): own_screen() recognises our screens by that alone.
		 *
		 * @param array $tabs slug => array( 'label', 'page', 'icon' ).
		 */
		return (array) apply_filters( 'dfls_admin_tabs', $tabs );
	}

	public static function page_url( $page, $args = array() ) {
		$url = admin_url( 'admin.php?page=' . $page );
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	/** Every admin page slug that belongs to this screen family. */
	public static function page_slugs() {
		$out = array();
		foreach ( self::tabs() as $t ) {
			$out[] = $t['page'];
		}
		return array_unique( $out );
	}

	public function menu() {
		$cap = 'manage_options';

		add_menu_page(
			__( 'Login Security', 'dadsfam-login-security' ),
			__( 'Login Security', 'dadsfam-login-security' ),
			$cap,
			self::PARENT,
			array( $this, 'render_dashboard' ),
			DFLS_Mark::MENU_ICON,
			76
		);
		add_submenu_page( self::PARENT, __( 'Dashboard', 'dadsfam-login-security' ), __( 'Dashboard', 'dadsfam-login-security' ), $cap, self::PARENT, array( $this, 'render_dashboard' ) );
		add_submenu_page( self::PARENT, __( 'The Brain', 'dadsfam-login-security' ), __( 'The Brain', 'dadsfam-login-security' ), $cap, DFLS_Admin_Brain::PAGE_BRAIN, array( 'DFLS_Admin_Brain', 'render_brain' ) );
		add_submenu_page( self::PARENT, __( 'Activity', 'dadsfam-login-security' ), __( 'Activity', 'dadsfam-login-security' ), $cap, self::PAGE_ACTIVITY, array( $this, 'render_activity' ) );
		add_submenu_page( self::PARENT, __( 'Settings', 'dadsfam-login-security' ), __( 'Settings', 'dadsfam-login-security' ), $cap, self::PAGE_SETTINGS, array( $this, 'render_settings' ) );

		/**
		 * Let the Pro add-on (or others) register submenus under Login Security.
		 *
		 * @param string $parent_slug
		 */
		do_action( 'dfls_register_admin_pages', self::PARENT );
	}

	/* ──────────────────────────────────────────────────────────────────
		Assets
		────────────────────────────────────────────────────────────────── */

	/** Is the current admin request one of our pages? Returns the page slug or ''. */
	public static function current_page() {
		if ( ! self::own_screen() ) {
			return '';
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $page, self::page_slugs(), true ) ? $page : '';
	}

	/**
	 * A cheap first look at the screen, before anything else runs.
	 *
	 * Every page of ours, and of the Pro add-on, is this plugin's slug or
	 * starts with "dfls". On any other admin screen (another plugin's, the
	 * site's own) this says "not ours" from the address alone, so Login
	 * Security builds no tabs, runs no filters and borrows nothing from its
	 * other classes there. Whatever goes wrong inside Login Security can then
	 * only ever affect its own screens, never the rest of the admin.
	 * DFLS_Admin_Brain keeps its own copy of this check on purpose.
	 *
	 * @return bool
	 */
	private static function own_screen() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reading which screen this is.
		return '' !== $page && ( DFLS_SLUG === $page || 0 === strpos( $page, 'dfls' ) );
	}

	public function assets( $hook ) {
		$page = self::current_page();
		if ( '' === $page && 'index.php' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'dfls-admin', DFLS_URL . 'assets/css/admin.css', array( 'dashicons' ), DFLS_VERSION );

		if ( '' === $page ) {
			return; // wp dashboard widget only needs the stylesheet.
		}

		wp_enqueue_script( 'dfls-admin', DFLS_URL . 'assets/js/admin.js', array(), DFLS_VERSION, true );

		$on_dash = ( self::PARENT === $page );
		wp_localize_script(
			'dfls-admin',
			'DFLS',
			array(
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'dfls_unblock' ),
				'liveNonce' => wp_create_nonce( 'dfls_live' ),
				'live'      => $on_dash,
				'chart'     => $on_dash ? $this->chart_data() : array(),
				'myIp'      => DFLS_Plugin::get_ip(),
				'presets'   => $this->presets_for_js(),
				'i18n'      => array(
					'confirmUnblock' => __( 'Let this IP try again now?', 'dadsfam-login-security' ),
					'confirmClear'   => __( 'Delete the entire activity log? This cannot be undone.', 'dadsfam-login-security' ),
					'confirmBlock'   => __( 'Block this IP from signing in, permanently? You can remove it from the deny list later.', 'dadsfam-login-security' ),
					'unblock'        => __( 'Let them back in', 'dadsfam-login-security' ),
					'deny'           => __( 'Block for good', 'dadsfam-login-security' ),
					'noLock'         => __( 'Nobody is locked out right now.', 'dadsfam-login-security' ),
					'noIps'          => __( 'No failed sign-ins in the last 7 days.', 'dadsfam-login-security' ),
					'quiet'          => __( 'Nothing has happened yet. Sign-in attempts will show here as they happen.', 'dadsfam-login-security' ),
					'copied'         => __( 'Copied', 'dadsfam-login-security' ),
					'added'          => __( 'Added — click Save changes below.', 'dadsfam-login-security' ),
					'unsaved'        => __( 'You have unsaved changes', 'dadsfam-login-security' ),
					'already'        => __( 'Already on the list.', 'dadsfam-login-security' ),
					'custom'         => __( 'Custom', 'dadsfam-login-security' ),
					'events'         => array(
						'failed'  => __( 'Wrong password', 'dadsfam-login-security' ),
						'success' => __( 'Signed in', 'dadsfam-login-security' ),
						'lockout' => __( 'Locked out', 'dadsfam-login-security' ),
						'blocked' => __( 'Blocked', 'dadsfam-login-security' ),
					),
				),
			)
		);
	}

	private function presets_for_js() {
		$out = array();
		foreach ( DFLS_Plugin::presets() as $slug => $p ) {
			$out[ $slug ] = $p['values'];
		}
		return $out;
	}

	private function chart_data() {
		$daily = DFLS_Plugin::instance()->logger->daily_failed( 14 );
		$out   = array();
		foreach ( $daily as $date => $count ) {
			$out[] = array(
				'label' => date_i18n( 'D j', strtotime( $date ) ),
				'value' => (int) $count,
			);
		}
		return $out;
	}

	/* ──────────────────────────────────────────────────────────────────
		The shell (shared with Pro)
		────────────────────────────────────────────────────────────────── */

	/**
	 * Open the branded screen: masthead, tab bar, body. Call shell_close()
	 * when done. Public + static so the Pro add-on renders inside it.
	 *
	 * @param string $active_page Admin page slug of the active tab.
	 */
	public static function shell_open( $active_page ) {
		$tabs = self::tabs();
		echo '<div class="wrap dfls-wrap">';
		// A first heading for WordPress to hang its notices under (they are
		// moved below the first h1 by core JS). Visually hidden.
		echo '<h1 class="screen-reader-text">' . esc_html__( 'DadsFam Login Security', 'dadsfam-login-security' ) . '</h1>';

		echo '<div class="dfls-header">';
		echo '<div class="dfls-header-main">';
		echo '<span class="dfls-logo" aria-hidden="true">';
		DFLS_Mark::render( 46 );
		echo '</span>';
		echo '<div><div class="dfls-title">' . esc_html__( 'DadsFam Login Security', 'dadsfam-login-security' ) . '</div>';
		echo '<p class="dfls-subtitle">' . esc_html__( 'Keeps the wrong people out of your sign-in page — and tells you what it did.', 'dadsfam-login-security' ) . '</p></div>';
		echo '</div>';
		echo '<div class="dfls-header-side">';
		if ( DFLS_Plugin::pro_active() ) {
			echo '<span class="dfls-pro-tag">' . esc_html__( 'Pro', 'dadsfam-login-security' ) . '</span>';
		}
		echo '<span class="dfls-version">v' . esc_html( DFLS_VERSION ) . '</span>';
		echo '</div>';
		echo '</div>';

		echo '<nav class="dfls-tabs" aria-label="' . esc_attr__( 'Login Security sections', 'dadsfam-login-security' ) . '">';
		foreach ( $tabs as $slug => $t ) {
			$is = ( $t['page'] === $active_page );
			echo '<a href="' . esc_url( self::page_url( $t['page'] ) ) . '" class="dfls-tab' . ( $is ? ' is-active' : '' ) . '"' . ( $is ? ' aria-current="page"' : '' ) . '>';
			if ( ! empty( $t['icon'] ) ) {
				echo '<span class="dashicons ' . esc_attr( $t['icon'] ) . '" aria-hidden="true"></span>';
			}
			echo esc_html( $t['label'] ) . '</a>';
		}
		echo '</nav>';

		echo '<div class="dfls-body">';
		self::inline_notice();
	}

	public static function shell_close() {
		echo '</div>'; // body.
		echo '<p class="dfls-footer">' . esc_html__( 'DadsFam Login Security · Built in South Africa.', 'dadsfam-login-security' ) . ' <a href="https://dadsfam.co.za/" target="_blank" rel="noopener noreferrer">dadsfam.co.za</a></p>';
		echo '</div>'; // wrap.
	}

	/** Result banner for the last action, rendered inside the body. */
	private static function inline_notice() {
		$msg = isset( $_GET['dfls_msg'] ) ? sanitize_key( wp_unslash( $_GET['dfls_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $msg ) {
			return;
		}
		$map = array(
			'saved'         => array( 'ok', __( 'Settings saved.', 'dadsfam-login-security' ) ),
			'preset'        => array( 'ok', __( 'Protection level updated.', 'dadsfam-login-security' ) ),
			'cleared'       => array( 'ok', __( 'Activity log cleared.', 'dadsfam-login-security' ) ),
			'unblocked'     => array( 'ok', __( 'Done — that IP can try again.', 'dadsfam-login-security' ) ),
			'unblocked_all' => array( 'ok', __( 'Done — everyone can try again.', 'dadsfam-login-security' ) ),
			'blocked'       => array( 'ok', __( 'Blocked. That IP can no longer reach the sign-in page.', 'dadsfam-login-security' ) ),
			'allowed'       => array( 'ok', __( 'Done — your current IP can never be locked out.', 'dadsfam-login-security' ) ),
			'allow_noip'    => array( 'err', __( 'Could not work out your IP address, so nothing was changed.', 'dadsfam-login-security' ) ),
			'watch_ok'      => array( 'ok', __( 'Thanks — the Brain now knows that network belongs to them.', 'dadsfam-login-security' ) ),
			'watch_locked'  => array( 'ok', __( 'Locked down: signed out of every device, a new-password link emailed, and the address blocked.', 'dadsfam-login-security' ) ),
			'watch_gone'    => array( 'err', __( 'That sign-in is no longer on the list.', 'dadsfam-login-security' ) ),
		);
		/**
		 * Filter the inline result messages so add-ons can add their own.
		 *
		 * @param array $map key => array( 'ok'|'err', message ).
		 */
		$map = (array) apply_filters( 'dfls_admin_messages', $map );
		if ( ! isset( $map[ $msg ] ) ) {
			return;
		}
		list( $kind, $text ) = $map[ $msg ];
		echo '<div class="dfls-flash is-' . esc_attr( $kind ) . '" role="status"><span class="dashicons ' . ( 'ok' === $kind ? 'dashicons-yes-alt' : 'dashicons-warning' ) . '" aria-hidden="true"></span><span>' . esc_html( $text ) . '</span></div>';
	}

	/* ──────────────────────────────────────────────────────────────────
		Dashboard
		────────────────────────────────────────────────────────────────── */

	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$plugin = DFLS_Plugin::instance();
		$stats  = $plugin->logger->stats();
		$locks  = $plugin->protection->active_lockouts();

		self::shell_open( self::PARENT );

		$this->hero( $stats, $locks );
		DFLS_Admin_Brain::dashboard_strip();
		DFLS_Admin_Brain::ask_card();
		$this->setup_steps( $stats );
		$this->stat_tiles( $stats, count( $locks ) );

		echo '<div class="dfls-cols">';
		echo '<div class="dfls-col-main">';
		$this->chart_card();
		$this->watch_card();
		$this->needs_hand_card();
		$this->lockouts_card( $locks );
		echo '</div>';
		echo '<div class="dfls-col-side">';
		$this->recent_card();
		$this->top_ips_card( $stats['top_ips'] );
		echo '</div>';
		echo '</div>';

		$this->nav_tiles( $stats );
		$this->what_if();

		if ( ! DFLS_Plugin::pro_active() ) {
			$this->pro_card();
		}

		self::shell_close();
	}

	/**
	 * State of play, in one sentence. Green when quiet, amber when bots are
	 * knocking (and being turned away), red only when something is actually
	 * wrong with the setup.
	 */
	private function hero( $stats, $locks ) {
		$active   = count( $locks );
		$failed   = (int) $stats['failed_24h'];
		$lock24   = (int) $stats['lockouts_24h'];
		$my_ip    = DFLS_Plugin::get_ip();
		$disabled = DFLS_Protection::disabled();
		$cf_wrong = DFLS_Plugin::looks_like_cloudflare() && 'none' === DFLS_Plugin::get( 'proxy_mode', 'none' );

		if ( $disabled ) {
			$state    = 'risk';
			$headline = __( 'Lockouts are switched off', 'dadsfam-login-security' );
			$detail   = __( 'wp-config.php contains DFLS_DISABLE_LOCKOUTS. Bots can try passwords as often as they like. Remove that line once you are back in.', 'dadsfam-login-security' );
		} elseif ( $cf_wrong ) {
			$state    = 'risk';
			$headline = __( 'Lockouts may hit the wrong people', 'dadsfam-login-security' );
			$detail   = __( 'Your site is behind Cloudflare, but the plugin is reading Cloudflare’s address instead of the visitor’s. One bot could lock everyone out — including you. Fix it in Settings → “Where visitors’ addresses come from”.', 'dadsfam-login-security' );
		} elseif ( $failed >= 25 || $active >= 3 || DFLS_Autopilot::level() >= 1 ) {
			$state    = 'warn';
			$headline = __( 'Bots are knocking — and being turned away', 'dadsfam-login-security' );
			/* translators: 1: failed attempts, 2: lockouts. */
			$older = __( '%1$s wrong passwords and %2$s lockouts in the last 24 hours. That is the protection doing its job. Nothing to do, unless one of the locked-out addresses below is someone you know.', 'dadsfam-login-security' );
			/* translators: 1: wrong passwords, e.g. "1 wrong password"; 2: lockouts, e.g. "1 lockout". */
			$fresh  = __( '%1$s and %2$s in the last 24 hours. That is the protection doing its job. Nothing to do, unless one of the locked-out addresses below is someone you know.', 'dadsfam-login-security' );
			$detail = DFLS_Plugin::reads( $fresh, $older, 'in the last 24 hours' )
				? sprintf( $fresh, DFLS_Plugin::count_of( $failed, 'wrong' ), DFLS_Plugin::count_of( $lock24, 'lockout' ) )
				: sprintf( $older, number_format_i18n( $failed ), number_format_i18n( $lock24 ) );
		} else {
			$state    = 'safe';
			$headline = __( 'Your sign-in page is protected', 'dadsfam-login-security' );
			$detail   = $failed > 0
				? sprintf(
					/* translators: %s: failed attempts. */
					_n( 'All quiet. %s wrong password in the last 24 hours, and nobody unexpected got in.', 'All quiet. %s wrong passwords in the last 24 hours, and nobody unexpected got in.', $failed, 'dadsfam-login-security' ),
					number_format_i18n( $failed )
				)
				: __( 'All quiet. No wrong passwords in the last 24 hours, and nobody unexpected got in.', 'dadsfam-login-security' );
		}

		/**
		 * Filter the dashboard headline so add-ons can speak with fuller knowledge.
		 *
		 * @param array $hero array( 'state', 'headline', 'detail' ).
		 * @param array $ctx  array( 'stats', 'active' ).
		 */
		$hero     = (array) apply_filters(
			'dfls_protection_state',
			compact( 'state', 'headline', 'detail' ),
			array(
				'stats'  => $stats,
				'active' => $active,
			)
		);
		$state    = isset( $hero['state'] ) ? (string) $hero['state'] : 'safe';
		$headline = isset( $hero['headline'] ) ? (string) $hero['headline'] : '';
		$detail   = isset( $hero['detail'] ) ? (string) $hero['detail'] : '';

		$facts = array();
		if ( $active > 0 ) {
			/* translators: %s: number. */
			$facts[] = sprintf( _n( '%s address locked out right now', '%s addresses locked out right now', $active, 'dadsfam-login-security' ), number_format_i18n( $active ) );
		}
		if ( ! empty( $stats['last_success'] ) && ! empty( $stats['last_success']->log_time ) ) {
			$facts[] = sprintf(
				/* translators: 1: username, 2: time ago. */
				__( 'Last sign-in: %1$s, %2$s ago', 'dadsfam-login-security' ),
				$stats['last_success']->username ? $stats['last_success']->username : __( 'someone', 'dadsfam-login-security' ),
				human_time_diff( strtotime( $stats['last_success']->log_time ), strtotime( current_time( 'mysql' ) ) )
			);
		}
		$facts[] = sprintf(
			/* translators: %s: preset name. */
			__( 'Protection level: %s', 'dadsfam-login-security' ),
			$this->preset_label( DFLS_Plugin::current_preset() )
		);
		/**
		 * Filter the short facts under the headline (e.g. Pro adds the login address).
		 *
		 * @param string[] $facts
		 */
		$facts = (array) apply_filters( 'dfls_hero_facts', $facts );

		$meta   = array(
			'safe' => array( __( 'Protected', 'dadsfam-login-security' ), 'dashicons-shield-alt' ),
			'warn' => array( __( 'Under attack, holding', 'dadsfam-login-security' ), 'dashicons-flag' ),
			'risk' => array( __( 'Needs attention', 'dadsfam-login-security' ), 'dashicons-warning' ),
		);
		$chosen = isset( $meta[ $state ] ) ? $meta[ $state ] : $meta['safe'];
		?>
		<section class="dfls-hero is-<?php echo esc_attr( $state ); ?>" aria-label="<?php esc_attr_e( 'Protection status', 'dadsfam-login-security' ); ?>">
			<div class="dfls-hero-glow" aria-hidden="true"></div>
			<div class="dfls-hero-mark" aria-hidden="true">
				<svg viewBox="0 0 120 120" class="dfls-hero-ring" role="presentation" focusable="false">
					<circle class="dfls-ring-track" cx="60" cy="60" r="52" />
					<circle class="dfls-ring-arc" cx="60" cy="60" r="52" />
				</svg>
				<span class="dfls-hero-icon"><span class="dashicons <?php echo esc_attr( $chosen[1] ); ?>"></span></span>
			</div>
			<div class="dfls-hero-copy">
				<span class="dfls-hero-badge"><?php echo esc_html( $chosen[0] ); ?></span>
				<h2 class="dfls-hero-headline"><?php echo esc_html( $headline ); ?></h2>
				<p class="dfls-hero-detail"><?php echo esc_html( $detail ); ?></p>
				<?php if ( $facts ) : ?>
					<ul class="dfls-hero-facts" id="dfls-hero-facts">
						<?php foreach ( $facts as $f ) : ?>
							<li><?php echo esc_html( $f ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
			<div class="dfls-hero-action">
				<?php if ( '' === $my_ip ) : ?>
					<span class="dfls-hero-you"><?php esc_html_e( 'Your address could not be detected.', 'dadsfam-login-security' ); ?></span>
				<?php elseif ( DFLS_Plugin::is_whitelisted( $my_ip ) ) : ?>
					<span class="dfls-hero-you is-safe"><span class="dashicons dashicons-yes"></span> <?php esc_html_e( 'You can never be locked out', 'dadsfam-login-security' ); ?></span>
					<span class="dfls-hero-action-note"><?php echo esc_html( sprintf( /* translators: %s: IP. */ __( 'Your address %s is on the allow list.', 'dadsfam-login-security' ), $my_ip ) ); ?></span>
				<?php else : ?>
					<a class="dfls-hero-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dfls_allow_me' ), 'dfls_allow_me' ) ); ?>">
						<span class="dashicons dashicons-unlock"></span><span><?php esc_html_e( 'Never lock me out', 'dadsfam-login-security' ); ?></span>
					</a>
					<span class="dfls-hero-action-note"><?php echo esc_html( sprintf( /* translators: %s: IP. */ __( 'Puts your current address (%s) on the allow list.', 'dadsfam-login-security' ), $my_ip ) ); ?></span>
				<?php endif; ?>
			</div>
		</section>
		<?php
	}

	/**
	 * Guided setup. Disappears once everything is done — the whole point is
	 * to stop nagging.
	 */
	private function setup_steps( $stats ) {
		$s     = DFLS_Plugin::settings();
		$my_ip = DFLS_Plugin::get_ip();

		$steps = array(
			array(
				'key'    => 'alerts',
				'done'   => ! empty( $s['notify_admin'] ),
				'title'  => __( 'Get told when someone is locked out', 'dadsfam-login-security' ),
				'todo'   => __( 'One email per attacker, at most every 15 minutes. You will know about an attack without checking this page.', 'dadsfam-login-security' ),
				'did'    => __( 'Done — you will get an email.', 'dadsfam-login-security' ),
				'action' => __( 'Turn on alerts', 'dadsfam-login-security' ),
				'url'    => self::page_url( self::PAGE_SETTINGS ) . '#alerts',
			),
			array(
				'key'    => 'myip',
				'done'   => ( '' !== $my_ip && DFLS_Plugin::is_whitelisted( $my_ip ) ),
				'title'  => __( 'Make sure you can never lock yourself out', 'dadsfam-login-security' ),
				'todo'   => __( 'Mistype your password a few times and the plugin cannot tell you from a bot. Put your own address on the allow list and it will always let you through.', 'dadsfam-login-security' ),
				'did'    => __( 'Done — your address is on the allow list.', 'dadsfam-login-security' ),
				'action' => __( 'Never lock me out', 'dadsfam-login-security' ),
				'url'    => ( '' !== $my_ip ) ? wp_nonce_url( admin_url( 'admin-post.php?action=dfls_allow_me' ), 'dfls_allow_me' ) : self::page_url( self::PAGE_SETTINGS ) . '#access',
			),
			array(
				'key'    => 'admin_user',
				'done'   => ! username_exists( 'admin' ),
				'title'  => __( 'Retire the username “admin”', 'dadsfam-login-security' ),
				'todo'   => __( 'Every bot on earth tries “admin” first. Create a new administrator with a different name, sign in as them, then delete “admin” (WordPress will ask who should keep its posts).', 'dadsfam-login-security' ),
				'did'    => __( 'Done — there is no “admin” account to guess.', 'dadsfam-login-security' ),
				'action' => __( 'Open Users', 'dadsfam-login-security' ),
				'url'    => admin_url( 'users.php' ),
			),
			array(
				'key'    => 'bots',
				'done'   => ! empty( $s['block_bad_usernames'] ),
				'title'  => __( 'Slam the door on bot usernames', 'dadsfam-login-security' ),
				'todo'   => __( 'Anyone trying “admin”, “root” or “test” when no such account exists is a bot. Lock them out on the first try instead of the fifth.', 'dadsfam-login-security' ),
				'did'    => __( 'Done — bot usernames are locked out instantly.', 'dadsfam-login-security' ),
				'action' => __( 'Turn it on', 'dadsfam-login-security' ),
				'url'    => self::page_url( self::PAGE_SETTINGS ) . '#traps',
			),
			array(
				'key'    => 'pingback',
				'done'   => ! empty( $s['disable_pingback'] ),
				'title'  => __( 'Close the pingback side door', 'dadsfam-login-security' ),
				'todo'   => __( 'An old WordPress feature lets strangers use your site to attack other sites, and to guess passwords very fast. Almost nobody needs it.', 'dadsfam-login-security' ),
				'did'    => __( 'Done — pingbacks are off.', 'dadsfam-login-security' ),
				'action' => __( 'Close it', 'dadsfam-login-security' ),
				'url'    => self::page_url( self::PAGE_SETTINGS ) . '#doors',
			),
		);

		/**
		 * Filter the guided steps. The Pro add-on adds two-factor and the
		 * hidden login address.
		 *
		 * @param array $steps
		 * @param array $ctx   array( 'settings', 'stats' ).
		 */
		$steps = (array) apply_filters(
			'dfls_setup_steps',
			$steps,
			array(
				'settings' => $s,
				'stats'    => $stats,
			)
		);

		$total = count( $steps );
		$done  = 0;
		foreach ( $steps as $st ) {
			if ( ! empty( $st['done'] ) ) {
				++$done;
			}
		}
		if ( $total < 1 || $done >= $total ) {
			return;
		}
		$pct = (int) round( ( $done / $total ) * 100 );
		?>
		<section class="dfls-setup" aria-label="<?php esc_attr_e( 'Finish setting up', 'dadsfam-login-security' ); ?>">
			<div class="dfls-setup-head">
				<div>
					<h2><?php esc_html_e( 'Finish locking things down', 'dadsfam-login-security' ); ?></h2>
					<p><?php esc_html_e( 'A few one-click things and you are properly covered. Do them in any order — this list keeps track for you.', 'dadsfam-login-security' ); ?></p>
				</div>
				<div class="dfls-setup-count"><span class="dfls-setup-count-num"><?php echo esc_html( $done . '/' . $total ); ?></span><span class="dfls-setup-count-lbl"><?php esc_html_e( 'done', 'dadsfam-login-security' ); ?></span></div>
			</div>
			<div class="dfls-setup-track" role="presentation"><div class="dfls-setup-fill" style="width:<?php echo esc_attr( (string) $pct ); ?>%"></div></div>
			<ol class="dfls-setup-list">
				<?php
				$n = 0;
				foreach ( $steps as $st ) :
					++$n;
					$is_done = ! empty( $st['done'] );
					?>
					<li class="dfls-setup-step<?php echo $is_done ? ' is-done' : ''; ?>">
						<span class="dfls-setup-num" aria-hidden="true"><?php echo $is_done ? '<span class="dashicons dashicons-yes"></span>' : esc_html( (string) $n ); ?></span>
						<span class="dfls-setup-body"><strong><?php echo esc_html( $st['title'] ); ?></strong><em><?php echo esc_html( $is_done ? $st['did'] : $st['todo'] ); ?></em></span>
						<?php if ( ! $is_done && ! empty( $st['url'] ) ) : ?>
							<a class="dfls-setup-go" href="<?php echo esc_url( $st['url'] ); ?>"><?php echo esc_html( $st['action'] ); ?><span class="dashicons dashicons-arrow-right-alt2"></span></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>
		<?php
	}

	private function stat_tiles( $stats, $active ) {
		$tiles = array(
			array( 'failed_today', __( 'Wrong passwords today', 'dadsfam-login-security' ), (int) $stats['failed_today'], __( 'Since midnight', 'dadsfam-login-security' ), 'blue', __( 'Wrong password today', 'dadsfam-login-security' ), 'rong password' ),
			array( 'active', __( 'Locked out right now', 'dadsfam-login-security' ), (int) $active, __( 'Time-outs still running', 'dadsfam-login-security' ), 'amber' ),
			array( 'lockouts_7d', __( 'Lockouts this week', 'dadsfam-login-security' ), (int) $stats['lockouts_7d'], __( 'Last 7 days', 'dadsfam-login-security' ), 'violet', __( 'Lockout this week', 'dadsfam-login-security' ), 'ockout' ),
			array( 'blocked_7d', __( 'Blocked outright', 'dadsfam-login-security' ), (int) $stats['blocked_7d'], __( 'Deny list, bot traps · 7 days', 'dadsfam-login-security' ), 'red' ),
		);
		echo '<div class="dfls-stats" id="dfls-stats">';
		foreach ( $tiles as $t ) {
			echo '<div class="dfls-stat is-' . esc_attr( $t[4] ) . '" data-stat="' . esc_attr( $t[0] ) . '">';
			echo '<span class="dfls-stat-num" data-value="' . esc_attr( $t[2] ) . '">' . esc_html( number_format_i18n( $t[2] ) ) . '</span>';
			// Singular label for a count of one (when it reads in the language on screen); the script
			// switches between the two as the number updates live.
			$one = isset( $t[5] ) ? DFLS_Plugin::one_or_many( 1, $t[5], $t[1], $t[6] ) : '';
			echo '<span class="dfls-stat-lbl"' . ( '' !== $one ? ' data-one="' . esc_attr( $one ) . '" data-many="' . esc_attr( $t[1] ) . '"' : '' ) . '>' . esc_html( ( '' !== $one && 1 === (int) $t[2] ) ? $one : $t[1] ) . '</span>';
			echo '<span class="dfls-stat-sub">' . esc_html( $t[3] ) . '</span>';
			echo '</div>';
		}
		echo '</div>';
	}

	private function chart_card() {
		$data = $this->chart_data();
		$max  = 1;
		$sum  = 0;
		foreach ( $data as $d ) {
			$max  = max( $max, $d['value'] );
			$sum += $d['value'];
		}
		echo '<section class="dfls-card">';
		echo '<div class="dfls-card-head"><h2><span class="dashicons dashicons-chart-bar"></span>' . esc_html__( 'Wrong passwords, last 14 days', 'dadsfam-login-security' ) . '</h2>';
		echo '<span class="dfls-card-meta" id="dfls-chart-total">' . esc_html( sprintf( /* translators: %s: number. */ __( '%s in total', 'dadsfam-login-security' ), number_format_i18n( $sum ) ) ) . '</span></div>';
		echo '<div class="dfls-chart" id="dfls-chart" role="img" aria-label="' . esc_attr__( 'Bar chart of failed sign-ins per day', 'dadsfam-login-security' ) . '">';
		foreach ( $data as $d ) {
			$h = (int) round( ( $d['value'] / $max ) * 100 );
			echo '<div class="dfls-bar" title="' . esc_attr( $d['label'] . ': ' . number_format_i18n( $d['value'] ) ) . '">';
			echo '<span class="dfls-bar-val">' . esc_html( number_format_i18n( $d['value'] ) ) . '</span>';
			echo '<span class="dfls-bar-fill" style="height:' . esc_attr( max( 3, $h ) ) . '%"></span>';
			echo '<span class="dfls-bar-lbl">' . esc_html( $d['label'] ) . '</span>';
			echo '</div>';
		}
		echo '</div>';
		echo '</section>';
	}

	/** People who tried to sign in and did not get in, spotted before they have to phone you. */
	private function needs_hand_card() {
		if ( ! class_exists( 'DFLS_Assistant' ) ) {
			return;
		}
		$stuck  = DFLS_Assistant::people_stuck( 2 );
		$sorted = DFLS_Assistant::people_sorted( 2 );
		echo '<section class="dfls-card dfls-card-hand">';
		echo '<div class="dfls-card-head"><h2><span class="dashicons dashicons-sos"></span>' . esc_html__( 'Needs a hand', 'dadsfam-login-security' ) . '</h2>';
		echo '<a class="dfls-card-more" href="' . esc_url( self::page_url( 'dfls-brain', array( 'ask' => rawurlencode( __( 'Who is having trouble signing in?', 'dadsfam-login-security' ) ) ) ) ) . '">' . esc_html__( 'Ask the Brain', 'dadsfam-login-security' ) . '</a>';
		echo '</div>';
		echo '<p class="dfls-muted">' . esc_html__( 'People who tried to sign in over the last two days and did not get in. Bots guessing passwords are left out.', 'dadsfam-login-security' ) . '</p>';
		if ( ! $stuck ) {
			echo '<div class="dfls-empty"><span class="dashicons dashicons-smiley"></span>' . esc_html__( 'Nobody needs a hand right now.', 'dadsfam-login-security' ) . '</div>';
		} else {
			echo '<ul class="dfls-hand-list">';
			foreach ( array_slice( $stuck, 0, 5, true ) as $uid => $why ) {
				$who = get_userdata( (int) $uid );
				if ( ! $who ) {
					continue;
				}
				$name = $who->display_name ? $who->display_name : $who->user_login;
				/* translators: 1: name, 2: email address. */
				$q    = sprintf( __( 'Tell me about %1$s (%2$s)', 'dadsfam-login-security' ), $name, $who->user_email );
				$note = DFLS_Assistant::help_note( $who );
				echo '<li><span class="dfls-hand-who"><strong>' . esc_html( $name ) . '</strong><span>' . esc_html( $why . ( '' !== $note ? ' · ' . $note : '' ) ) . '</span></span>';
				echo '<a class="dfls-btn dfls-btn-soft" href="' . esc_url( self::page_url( 'dfls-brain', array( 'ask' => rawurlencode( $q ) ) ) ) . '">' . esc_html__( 'Ask the Brain', 'dadsfam-login-security' ) . '</a></li>';
			}
			echo '</ul>';
		}
		if ( $sorted ) {
			echo '<p class="dfls-hand-sorted"><span class="dashicons dashicons-yes-alt"></span><span>' . esc_html( __( 'Sorted since you helped:', 'dadsfam-login-security' ) . ' ' . implode( '; ', $sorted ) . '.' ) . '</span></p>';
		}
		echo '</section>';
	}

	private function lockouts_card( $locks ) {
		echo '<section class="dfls-card">';
		echo '<div class="dfls-card-head"><h2><span class="dashicons dashicons-lock"></span>' . esc_html__( 'Locked out right now', 'dadsfam-login-security' ) . '</h2>';
		if ( ! empty( $locks ) ) {
			echo '<a class="dfls-link-btn" id="dfls-unblock-all" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dfls_unblock_all' ), 'dfls_unblock_all' ) ) . '">' . esc_html__( 'Let everyone back in', 'dadsfam-login-security' ) . '</a>';
		}
		echo '</div>';
		echo '<p class="dfls-muted">' . esc_html__( 'Addresses serving a time-out for too many wrong passwords. If one of them is a real person, let them back in.', 'dadsfam-login-security' ) . '</p>';
		echo '<div id="dfls-lockouts">';
		$this->render_lockouts_table( $locks );
		echo '</div>';
		echo '</section>';
	}

	private function render_lockouts_table( $locks ) {
		if ( empty( $locks ) ) {
			echo '<div class="dfls-empty"><span class="dashicons dashicons-smiley"></span>' . esc_html__( 'Nobody is locked out right now.', 'dadsfam-login-security' ) . '</div>';
			return;
		}
		echo '<table class="dfls-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Address', 'dadsfam-login-security' ) . '</th>';
		echo '<th>' . esc_html__( 'Times locked', 'dadsfam-login-security' ) . '</th>';
		echo '<th>' . esc_html__( 'Free again', 'dadsfam-login-security' ) . '</th>';
		echo '<th class="dfls-th-actions"></th>';
		echo '</tr></thead><tbody>';
		foreach ( $locks as $row ) {
			$until = $row->locked_until ? human_time_diff( strtotime( current_time( 'mysql' ) ), strtotime( $row->locked_until ) ) : '—';
			echo '<tr data-ip="' . esc_attr( $row->ip ) . '">';
			echo '<td><code>' . esc_html( $row->ip ) . '</code></td>';
			echo '<td>' . esc_html( number_format_i18n( (int) $row->lockouts ) ) . '</td>';
			echo '<td>' . esc_html( sprintf( /* translators: %s: time. */ __( 'in %s', 'dadsfam-login-security' ), $until ) ) . '</td>';
			echo '<td class="dfls-td-actions">' . $this->unblock_button( $row->ip ) . ' ' . $this->deny_button( $row->ip ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	private function unblock_button( $ip ) {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=dfls_unblock&ip=' . rawurlencode( $ip ) ), 'dfls_unblock' );
		return '<a href="' . esc_url( $url ) . '" class="dfls-btn dfls-btn-soft dfls-unblock" data-ip="' . esc_attr( $ip ) . '">' . esc_html__( 'Let them back in', 'dadsfam-login-security' ) . '</a>';
	}

	private function deny_button( $ip ) {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=dfls_block_ip&ip=' . rawurlencode( $ip ) ), 'dfls_block_ip' );
		return '<a href="' . esc_url( $url ) . '" class="dfls-btn dfls-btn-danger dfls-deny" data-ip="' . esc_attr( $ip ) . '">' . esc_html__( 'Block for good', 'dadsfam-login-security' ) . '</a>';
	}

	private function recent_card() {
		echo '<section class="dfls-card dfls-card-live">';
		echo '<div class="dfls-card-head"><h2><span class="dashicons dashicons-visibility"></span>' . esc_html__( 'Happening now', 'dadsfam-login-security' ) . '</h2><span class="dfls-live" title="' . esc_attr__( 'Refreshes on its own', 'dadsfam-login-security' ) . '"><span class="dfls-live-dot"></span>' . esc_html__( 'Live', 'dadsfam-login-security' ) . '</span></div>';
		echo '<ul class="dfls-feed" id="dfls-feed">';
		$this->render_feed( $this->recent_events( 8 ) );
		echo '</ul>';
		echo '<a class="dfls-card-more" href="' . esc_url( self::page_url( self::PAGE_ACTIVITY ) ) . '">' . esc_html__( 'See everything', 'dadsfam-login-security' ) . ' <span class="dashicons dashicons-arrow-right-alt2"></span></a>';
		echo '</section>';
	}

	private function render_feed( $events ) {
		if ( empty( $events ) ) {
			echo '<li class="dfls-feed-empty">' . esc_html__( 'Nothing has happened yet. Sign-in attempts will show here as they happen.', 'dadsfam-login-security' ) . '</li>';
			return;
		}
		foreach ( $events as $e ) {
			echo '<li class="dfls-feed-item is-' . esc_attr( $e['s'] ) . '"><span class="dfls-feed-dot"></span><span class="dfls-feed-what">' . esc_html( $e['label'] ) . '</span><code>' . esc_html( $e['ip'] ) . '</code>' . ( $e['u'] ? '<span class="dfls-feed-user">' . esc_html( $e['u'] ) . '</span>' : '' ) . '<time>' . esc_html( $e['t'] ) . '</time></li>';
		}
	}

	private function top_ips_card( $top ) {
		echo '<section class="dfls-card">';
		echo '<div class="dfls-card-head"><h2><span class="dashicons dashicons-admin-site-alt3"></span>' . esc_html__( 'Worst offenders, 7 days', 'dadsfam-login-security' ) . '</h2></div>';
		echo '<div id="dfls-topips">';
		$this->render_top_ips( $top );
		echo '</div>';
		echo '</section>';
	}

	private function render_top_ips( $top ) {
		if ( empty( $top ) ) {
			echo '<div class="dfls-empty"><span class="dashicons dashicons-smiley"></span>' . esc_html__( 'No failed sign-ins in the last 7 days.', 'dadsfam-login-security' ) . '</div>';
			return;
		}
		$max = 1;
		foreach ( $top as $t ) {
			$max = max( $max, (int) $t->hits );
		}
		echo '<ul class="dfls-iplist">';
		foreach ( $top as $t ) {
			$pct    = (int) round( ( (int) $t->hits / $max ) * 100 );
			$denied = DFLS_Plugin::is_blacklisted( $t->ip );
			echo '<li>';
			echo '<div class="dfls-iprow"><code>' . esc_html( $t->ip ) . '</code><span>' . esc_html( sprintf( /* translators: %s: number. */ _n( '%s try', '%s tries', (int) $t->hits, 'dadsfam-login-security' ), number_format_i18n( (int) $t->hits ) ) ) . '</span></div>';
			echo '<div class="dfls-bar-track"><span style="width:' . esc_attr( $pct ) . '%"></span></div>';
			if ( $denied ) {
				echo '<span class="dfls-iplist-denied"><span class="dashicons dashicons-yes"></span>' . esc_html__( 'Blocked for good', 'dadsfam-login-security' ) . '</span>';
			} else {
				echo $this->deny_button( $t->ip ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Everything the plugin does, as things you press.
	 */
	private function nav_tiles( $stats ) {
		$today = (int) $stats['failed_today'] + (int) $stats['success_24h'];
		$tiles = array(
			array(
				'url'   => self::page_url( self::PAGE_ACTIVITY ),
				'icon'  => 'dashicons-list-view',
				'tone'  => 'blue',
				'title' => __( 'Activity', 'dadsfam-login-security' ),
				'state' => sprintf( /* translators: %s: number. */ _n( '%s sign-in attempt today', '%s sign-in attempts today', $today, 'dadsfam-login-security' ), number_format_i18n( $today ) ),
				'ok'    => true,
			),
			array(
				'url'   => self::page_url( self::PAGE_SETTINGS ),
				'icon'  => 'dashicons-admin-generic',
				'tone'  => 'slate',
				'title' => __( 'Settings', 'dadsfam-login-security' ),
				'state' => sprintf( /* translators: %s: preset. */ __( '%s protection · alerts · lists', 'dadsfam-login-security' ), $this->preset_label( DFLS_Plugin::current_preset() ) ),
				'ok'    => true,
			),
		);
		if ( ! DFLS_Plugin::pro_active() ) {
			$tiles[] = array(
				'url'   => 'https://plugins.dadsfam.co.za/dadsfam-login-security-free-and-pro/',
				'icon'  => 'dashicons-star-filled',
				'tone'  => 'amber',
				'title' => __( 'Two-factor & hidden login', 'dadsfam-login-security' ),
				'state' => __( 'Part of Pro', 'dadsfam-login-security' ),
				'ok'    => false,
			);
		}
		$tiles[] = array(
			'url'   => 'https://www.dadsfam.co.za/',
			'icon'  => 'dashicons-sos',
			'tone'  => 'teal',
			'title' => __( 'Get help', 'dadsfam-login-security' ),
			'state' => __( 'A real person, not a robot', 'dadsfam-login-security' ),
			'ok'    => true,
		);
		/**
		 * Filter the dashboard tiles so the Pro add-on can report its own state.
		 *
		 * @param array $tiles
		 */
		$tiles = (array) apply_filters( 'dfls_dashboard_tiles', $tiles );

		echo '<div class="dfls-tiles">';
		foreach ( $tiles as $t ) {
			$ext = ( 0 === strpos( $t['url'], 'http' ) && false === strpos( $t['url'], home_url() ) );
			echo '<a class="dfls-tile is-' . esc_attr( $t['tone'] ) . '" href="' . esc_url( $t['url'] ) . '"' . ( $ext ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>';
			echo '<span class="dfls-tile-icon" aria-hidden="true"><span class="dashicons ' . esc_attr( $t['icon'] ) . '"></span></span>';
			echo '<span class="dfls-tile-title">' . esc_html( $t['title'] ) . '</span>';
			echo '<span class="dfls-tile-state ' . ( ! empty( $t['ok'] ) ? 'is-ok' : 'is-off' ) . '">' . esc_html( $t['state'] ) . '</span>';
			echo '<span class="dfls-tile-go" aria-hidden="true"><span class="dashicons dashicons-arrow-right-alt2"></span></span>';
			echo '</a>';
		}
		echo '</div>';
	}

	/**
	 * Plain answers to the things that actually go wrong, written for
	 * somebody reading them in a panic.
	 */
	private function what_if() {
		$settings = self::page_url( self::PAGE_SETTINGS );
		$cases    = array(
			array(
				'icon' => 'dashicons-admin-users',
				'q'    => __( 'I have locked myself out', 'dadsfam-login-security' ),
				'a'    => self::wait_minutes( (int) DFLS_Plugin::get( 'lockout_duration', 15 ) ),
				'cta'  => '',
				'url'  => '',
			),
			array(
				'icon' => 'dashicons-groups',
				'q'    => __( 'A real person got locked out', 'dadsfam-login-security' ),
				'a'    => __( 'Find their address under “Locked out right now” above and press “Let them back in”. If it keeps happening (an office that shares one connection, say), put that address on the allow list in Settings.', 'dadsfam-login-security' ),
				'cta'  => __( 'Open Settings', 'dadsfam-login-security' ),
				'url'  => $settings . '#access',
			),
			array(
				'icon' => 'dashicons-cloud',
				'q'    => __( 'Everyone got locked out at once', 'dadsfam-login-security' ),
				'a'    => __( 'Your site is almost certainly behind Cloudflare or a proxy, so every visitor looks like the same address. Tell the plugin where the real address lives in Settings → “Where visitors’ addresses come from”, then press “Let everyone back in”.', 'dadsfam-login-security' ),
				'cta'  => __( 'Fix the address setting', 'dadsfam-login-security' ),
				'url'  => $settings . '#proxy',
			),
			array(
				'icon' => 'dashicons-hidden',
				'q'    => __( 'I want to hide my login page completely', 'dadsfam-login-security' ),
				'a'    => DFLS_Plugin::pro_active()
					? __( 'Pro can move your sign-in page to a secret address so bots cannot even find it. Turn it on under Pro → Login address — you will be emailed the new address, and there is a one-line rescue for wp-config.php if you ever forget it.', 'dadsfam-login-security' )
					: __( 'The free plugin keeps the door locked; Pro hides the door. It moves your sign-in page to a secret address, adds two-factor codes and CAPTCHA, and emails you a weekly report.', 'dadsfam-login-security' ),
				'cta'  => DFLS_Plugin::pro_active() ? __( 'Open Pro settings', 'dadsfam-login-security' ) : __( 'See Pro', 'dadsfam-login-security' ),
				'url'  => DFLS_Plugin::pro_active() ? self::page_url( 'dflsp-settings', array( 'section' => 'login_url' ) ) : 'https://plugins.dadsfam.co.za/dadsfam-login-security-free-and-pro/',
			),
		);
		/**
		 * Filter the "what if" cases.
		 *
		 * @param array $cases
		 */
		$cases = (array) apply_filters( 'dfls_what_if_cases', $cases );
		?>
		<section class="dfls-card dfls-whatif">
			<div class="dfls-card-head"><h2><span class="dashicons dashicons-editor-help"></span><?php esc_html_e( 'If something goes wrong', 'dadsfam-login-security' ); ?></h2></div>
			<p class="dfls-muted"><?php esc_html_e( 'The things people actually ask about, with the fix right here.', 'dadsfam-login-security' ); ?></p>
			<div class="dfls-whatif-grid">
				<?php foreach ( $cases as $c ) : ?>
					<div class="dfls-whatif-item">
						<span class="dfls-whatif-icon"><span class="dashicons <?php echo esc_attr( $c['icon'] ); ?>"></span></span>
						<h3><?php echo esc_html( $c['q'] ); ?></h3>
						<p><?php echo esc_html( $c['a'] ); ?></p>
						<?php if ( ! empty( $c['url'] ) && ! empty( $c['cta'] ) ) : ?>
							<a class="dfls-whatif-go" href="<?php echo esc_url( $c['url'] ); ?>"<?php echo ( 0 === strpos( $c['url'], 'http' ) && false === strpos( $c['url'], home_url() ) ) ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>><?php echo esc_html( $c['cta'] ); ?><span class="dashicons dashicons-arrow-right-alt2"></span></a>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
	}

	private function pro_card() {
		$feats = array(
			__( 'Two-factor codes (authenticator app, email, backup codes)', 'dadsfam-login-security' ),
			__( 'Passkeys — Face ID, Touch ID, Windows Hello', 'dadsfam-login-security' ),
			__( 'A secret sign-in address that bots cannot find', 'dadsfam-login-security' ),
			__( 'CAPTCHA, country blocking, breached-password checks', 'dadsfam-login-security' ),
			__( 'Sign in with Google, Microsoft, GitHub and more', 'dadsfam-login-security' ),
			__( 'A weekly report in your inbox', 'dadsfam-login-security' ),
		);
		echo '<section class="dfls-pro">';
		echo '<div class="dfls-pro-copy"><span class="dfls-pro-badge">' . esc_html__( 'DadsFam Login Security Pro', 'dadsfam-login-security' ) . '</span>';
		echo '<h2>' . esc_html__( 'Free keeps the door locked. Pro hides the door.', 'dadsfam-login-security' ) . '</h2><ul>';
		foreach ( $feats as $f ) {
			echo '<li><span class="dashicons dashicons-yes"></span>' . esc_html( $f ) . '</li>';
		}
		echo '</ul></div>';
		echo '<div class="dfls-pro-action"><a class="dfls-btn dfls-btn-gold" href="https://plugins.dadsfam.co.za/dadsfam-login-security-free-and-pro/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'See Pro', 'dadsfam-login-security' ) . '</a><span>' . esc_html__( 'Everything in Free stays free.', 'dadsfam-login-security' ) . '</span></div>';
		echo '</section>';
	}

	private function preset_label( $slug ) {
		$presets = DFLS_Plugin::presets();
		return isset( $presets[ $slug ] ) ? $presets[ $slug ]['label'] : __( 'Custom', 'dadsfam-login-security' );
	}

	/**
	 * Most recent log events for the live feed.
	 */
	private function recent_events( $n = 8 ) {
		$plugin = DFLS_Plugin::instance();
		$rows   = $plugin->logger->query(
			array(
				'per_page' => (int) $n * 4,
				'paged'    => 1,
			)
		);
		$login  = array( DFLS_Logger::STATUS_FAILED, DFLS_Logger::STATUS_SUCCESS, DFLS_Logger::STATUS_LOCKOUT, DFLS_Logger::STATUS_BLOCKED );
		$labels = $this->event_labels();
		$now    = strtotime( current_time( 'mysql' ) );
		$out    = array();
		foreach ( (array) $rows as $r ) {
			if ( ! in_array( $r->status, $login, true ) ) {
				continue;
			}
			$out[] = array(
				't'     => $r->log_time ? sprintf( /* translators: %s: time ago. */ __( '%s ago', 'dadsfam-login-security' ), human_time_diff( strtotime( $r->log_time ), $now ) ) : '',
				'ip'    => (string) $r->ip,
				'u'     => (string) $r->username,
				's'     => (string) $r->status,
				'label' => isset( $labels[ $r->status ] ) ? $labels[ $r->status ][0] : $r->status,
			);
			if ( count( $out ) >= $n ) {
				break;
			}
		}
		return $out;
	}

	/** status => array( plain label, tone ) */
	private function event_labels() {
		return array(
			DFLS_Logger::STATUS_FAILED  => array( __( 'Wrong password', 'dadsfam-login-security' ), 'warn' ),
			DFLS_Logger::STATUS_SUCCESS => array( __( 'Signed in', 'dadsfam-login-security' ), 'safe' ),
			DFLS_Logger::STATUS_LOCKOUT => array( __( 'Locked out', 'dadsfam-login-security' ), 'risk' ),
			DFLS_Logger::STATUS_BLOCKED => array( __( 'Blocked', 'dadsfam-login-security' ), 'violet' ),
			'2fa_enabled'               => array( __( 'Two-factor turned on', 'dadsfam-login-security' ), 'safe' ),
			'2fa_disabled'              => array( __( 'Two-factor turned off', 'dadsfam-login-security' ), 'warn' ),
			'device_trusted'            => array( __( 'Device trusted', 'dadsfam-login-security' ), 'blue' ),
			'device_removed'            => array( __( 'Device removed', 'dadsfam-login-security' ), 'slate' ),
			'devices_cleared'           => array( __( 'All devices cleared', 'dadsfam-login-security' ), 'slate' ),
			'codes_reset'               => array( __( 'Backup codes reset', 'dadsfam-login-security' ), 'blue' ),
			'passkey_added'             => array( __( 'Passkey added', 'dadsfam-login-security' ), 'safe' ),
			'passkey_removed'           => array( __( 'Passkey removed', 'dadsfam-login-security' ), 'slate' ),
			'passkey_login'             => array( __( 'Signed in with passkey', 'dadsfam-login-security' ), 'safe' ),
			'magic_login'               => array( __( 'Signed in with email link', 'dadsfam-login-security' ), 'safe' ),
			'rescued'                   => array( __( 'Unlocked by email', 'dadsfam-login-security' ), 'safe' ),
			'smart_check'               => array( __( 'Asked for an email code', 'dadsfam-login-security' ), 'blue' ),
			'session_hijack'            => array( __( 'Stopped a stolen session', 'dadsfam-login-security' ), 'risk' ),
		);
	}

	/* ──────────────────────────────────────────────────────────────────
		Activity
		────────────────────────────────────────────────────────────────── */

	public function render_activity() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$plugin = DFLS_Plugin::instance();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$per_page = 25;
		$args     = array(
			'status'   => $status,
			'search'   => $search,
			'paged'    => $paged,
			'per_page' => $per_page,
		);
		$rows     = $plugin->logger->query( $args );
		$total    = $plugin->logger->count( $args );
		$pages    = max( 1, (int) ceil( $total / $per_page ) );
		$stats    = $plugin->logger->stats();
		$labels   = $this->event_labels();

		self::shell_open( self::PAGE_ACTIVITY );

		echo '<div class="dfls-stats">';
		$mini = array(
			array( __( 'Signed in (24h)', 'dadsfam-login-security' ), $stats['success_24h'], 'green' ),
			array( DFLS_Plugin::one_or_many( $stats['failed_24h'], __( 'Wrong password (24h)', 'dadsfam-login-security' ), __( 'Wrong passwords (24h)', 'dadsfam-login-security' ), 'rong password' ), $stats['failed_24h'], 'blue' ),
			array( DFLS_Plugin::one_or_many( $stats['lockouts_7d'], __( 'Lockout (7d)', 'dadsfam-login-security' ), __( 'Lockouts (7d)', 'dadsfam-login-security' ), 'ockout' ), $stats['lockouts_7d'], 'amber' ),
			array( __( 'Everything on record', 'dadsfam-login-security' ), $stats['total'], 'slate' ),
		);
		foreach ( $mini as $m ) {
			echo '<div class="dfls-stat is-' . esc_attr( $m[2] ) . '"><span class="dfls-stat-num">' . esc_html( number_format_i18n( (int) $m[1] ) ) . '</span><span class="dfls-stat-lbl">' . esc_html( $m[0] ) . '</span></div>';
		}
		echo '</div>';

		echo '<section class="dfls-card">';
		echo '<div class="dfls-card-head"><h2><span class="dashicons dashicons-list-view"></span>' . esc_html__( 'Every sign-in attempt', 'dadsfam-login-security' ) . '</h2>';
		echo '<div class="dfls-card-tools">';
		echo '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dfls_export_log' ), 'dfls_export_log' ) ) . '" class="dfls-btn dfls-btn-soft"><span class="dashicons dashicons-download"></span>' . esc_html__( 'Download CSV', 'dadsfam-login-security' ) . '</a>';
		echo '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dfls_clear_log' ), 'dfls_clear_log' ) ) . '" class="dfls-btn dfls-btn-soft dfls-clear-log"><span class="dashicons dashicons-trash"></span>' . esc_html__( 'Clear log', 'dadsfam-login-security' ) . '</a>';
		echo '</div></div>';

		// Filters.
		$filters = array(
			''                          => __( 'Everything', 'dadsfam-login-security' ),
			DFLS_Logger::STATUS_FAILED  => __( 'Wrong password', 'dadsfam-login-security' ),
			DFLS_Logger::STATUS_SUCCESS => __( 'Signed in', 'dadsfam-login-security' ),
			DFLS_Logger::STATUS_LOCKOUT => __( 'Locked out', 'dadsfam-login-security' ),
			DFLS_Logger::STATUS_BLOCKED => __( 'Blocked', 'dadsfam-login-security' ),
		);
		echo '<div class="dfls-filterbar">';
		echo '<div class="dfls-pills">';
		foreach ( $filters as $val => $label ) {
			$url = self::page_url(
				self::PAGE_ACTIVITY,
				array_filter(
					array(
						'status' => $val,
						's'      => $search,
					)
				)
			);
			echo '<a href="' . esc_url( $url ) . '" class="dfls-pill' . ( $status === $val ? ' is-active' : '' ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</div>';
		echo '<form method="get" class="dfls-search"><input type="hidden" name="page" value="' . esc_attr( self::PAGE_ACTIVITY ) . '" />';
		if ( $status ) {
			echo '<input type="hidden" name="status" value="' . esc_attr( $status ) . '" />';
		}
		echo '<input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search address or username', 'dadsfam-login-security' ) . '" />';
		echo '<button class="dfls-btn dfls-btn-soft">' . esc_html__( 'Search', 'dadsfam-login-security' ) . '</button></form>';
		echo '</div>';

		echo '<table class="dfls-table dfls-table-log"><thead><tr>';
		echo '<th>' . esc_html__( 'When', 'dadsfam-login-security' ) . '</th>';
		echo '<th>' . esc_html__( 'What happened', 'dadsfam-login-security' ) . '</th>';
		echo '<th>' . esc_html__( 'Address', 'dadsfam-login-security' ) . '</th>';
		echo '<th>' . esc_html__( 'Username tried', 'dadsfam-login-security' ) . '</th>';
		echo '<th>' . esc_html__( 'Browser', 'dadsfam-login-security' ) . '</th>';
		echo '<th>' . esc_html__( 'The Brain', 'dadsfam-login-security' ) . '</th>';
		echo '<th class="dfls-th-actions"></th>';
		echo '</tr></thead><tbody>';

		if ( empty( $rows ) ) {
			echo '<tr><td colspan="7"><div class="dfls-empty"><span class="dashicons dashicons-search"></span>' . esc_html__( 'Nothing matches. Try “Everything” or a different search.', 'dadsfam-login-security' ) . '</div></td></tr>';
		} else {
			$bad = array( DFLS_Logger::STATUS_FAILED, DFLS_Logger::STATUS_LOCKOUT, DFLS_Logger::STATUS_BLOCKED );
			foreach ( $rows as $r ) {
				$lab = isset( $labels[ $r->status ] ) ? $labels[ $r->status ] : array( $r->status, 'slate' );
				echo '<tr>';
				echo '<td class="dfls-td-when"><strong>' . esc_html( date_i18n( 'j M', strtotime( $r->log_time ) ) ) . '</strong> ' . esc_html( date_i18n( 'H:i:s', strtotime( $r->log_time ) ) ) . '</td>';
				echo '<td><span class="dfls-badge is-' . esc_attr( $lab[1] ) . '">' . esc_html( $lab[0] ) . '</span></td>';
				echo '<td><code>' . esc_html( $r->ip ) . '</code></td>';
				echo '<td>' . esc_html( $r->username ) . '</td>';
				echo '<td class="dfls-td-ua" title="' . esc_attr( $r->user_agent ) . '">' . esc_html( $this->short_ua( $r->user_agent ) ) . '</td>';
				echo '<td class="dfls-td-brain">' . DFLS_Admin_Brain::verdict_cell( $r ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
				echo '<td class="dfls-td-actions">';
				if ( $r->ip && in_array( $r->status, $bad, true ) && ! DFLS_Plugin::is_blacklisted( $r->ip ) && ! DFLS_Plugin::is_whitelisted( $r->ip ) ) {
					echo $this->deny_button( $r->ip ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				echo '</td>';
				echo '</tr>';
			}
		}
		echo '</tbody></table>';

		if ( $pages > 1 ) {
			echo '<div class="dfls-pagination">';
			echo paginate_links( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				array(
					'base'      => add_query_arg(
						array(
							'page'   => self::PAGE_ACTIVITY,
							'status' => $status ? $status : false,
							's'      => $search ? $search : false,
							'paged'  => '%#%',
						),
						admin_url( 'admin.php' )
					),
					'format'    => '',
					'current'   => $paged,
					'total'     => $pages,
					'prev_text' => '‹',
					'next_text' => '›',
				)
			);
			echo '</div>';
		}
		echo '</section>';

		self::shell_close();
	}

	/** "Chrome on Windows" instead of 200 characters of user agent. */
	private function short_ua( $ua ) {
		$ua = (string) $ua;
		if ( '' === $ua ) {
			return '—';
		}
		$browser = __( 'Unknown browser', 'dadsfam-login-security' );
		$pairs   = array(
			'Edg/'       => 'Edge',
			'OPR/'       => 'Opera',
			'Firefox/'   => 'Firefox',
			'Chrome/'    => 'Chrome',
			'Safari/'    => 'Safari',
			'curl'       => 'curl',
			'python'     => 'Python script',
			'Go-http'    => 'Go script',
			'WordPress/' => 'WordPress',
			'MSIE'       => 'Internet Explorer',
			'Trident'    => 'Internet Explorer',
		);
		foreach ( $pairs as $needle => $name ) {
			if ( false !== stripos( $ua, $needle ) ) {
				$browser = $name;
				break;
			}
		}
		$os   = '';
		$oses = array(
			'Windows' => 'Windows',
			'Android' => 'Android',
			'iPhone'  => 'iPhone',
			'iPad'    => 'iPad',
			'Mac OS'  => 'Mac',
			'CrOS'    => 'ChromeOS',
			'Linux'   => 'Linux',
		);
		foreach ( $oses as $needle => $name ) {
			if ( false !== stripos( $ua, $needle ) ) {
				$os = $name;
				break;
			}
		}
		return $os ? sprintf( /* translators: 1: browser, 2: OS. */ __( '%1$s on %2$s', 'dadsfam-login-security' ), $browser, $os ) : $browser;
	}

	/* ──────────────────────────────────────────────────────────────────
		Settings
		────────────────────────────────────────────────────────────────── */

	public function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = DFLS_Plugin::settings();
		$my_ip = DFLS_Plugin::get_ip();
		$cur   = DFLS_Plugin::current_preset();

		self::shell_open( self::PAGE_SETTINGS );

		// Find a setting: filters every card on the page by a word in its label or description.
		echo '<label class="dfls-find" for="dfls-find"><span class="screen-reader-text">' . esc_html__( 'Find a setting', 'dadsfam-login-security' ) . '</span>'
			. '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 2a8 8 0 105.3 14l5.4 5.4 1.4-1.4-5.4-5.4A8 8 0 0010 2zm0 2a6 6 0 110 12 6 6 0 010-12z"/></svg>'
			. '<input type="search" id="dfls-find" placeholder="' . esc_attr__( 'Find a setting… e.g. XML-RPC, allow list, email', 'dadsfam-login-security' ) . '" autocomplete="off"></label>'
			. '<div class="dfls-find-empty" id="dfls-find-empty" hidden>' . esc_html__( 'No setting matches that. Try another word.', 'dadsfam-login-security' ) . '</div>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="dfls-settings" id="dfls-settings-form">';
		echo '<input type="hidden" name="action" value="dfls_save_settings" />';
		wp_nonce_field( 'dfls_save_settings' );
		echo '<input type="hidden" name="preset" id="dfls-preset" value="' . esc_attr( $cur ) . '" />';

		// ── Protection level ──
		echo '<section class="dfls-card" id="level">';
		echo '<div class="dfls-card-head"><h2><span class="dashicons dashicons-shield-alt"></span>' . esc_html__( 'How strict should it be?', 'dadsfam-login-security' ) . '</h2></div>';
		echo '<p class="dfls-muted">' . esc_html__( 'Pick one. Each level decides how many wrong passwords are allowed and how long the time-out lasts. You can fine-tune the numbers underneath if you really want to.', 'dadsfam-login-security' ) . '</p>';
		echo '<div class="dfls-presets" role="radiogroup">';
		foreach ( DFLS_Plugin::presets() as $slug => $p ) {
			$v = $p['values'];
			echo '<label class="dfls-preset' . ( $cur === $slug ? ' is-active' : '' ) . '" data-preset="' . esc_attr( $slug ) . '">';
			echo '<input type="radio" name="preset_pick" value="' . esc_attr( $slug ) . '"' . checked( $cur, $slug, false ) . ' />';
			echo '<span class="dfls-preset-name">' . esc_html( $p['label'] ) . ( 'balanced' === $slug ? ' <em>' . esc_html__( 'Recommended', 'dadsfam-login-security' ) . '</em>' : '' ) . '</span>';
			echo '<span class="dfls-preset-nums">' . esc_html( sprintf( /* translators: 1: tries, 2: minutes. */ __( '%1$d tries · %2$s time-out', 'dadsfam-login-security' ), $v['max_retries'], $this->minutes_human( $v['lockout_duration'] ) ) ) . '</span>';
			echo '<span class="dfls-preset-blurb">' . esc_html( $p['blurb'] ) . '</span>';
			echo '</label>';
		}
		echo '<label class="dfls-preset is-custom' . ( 'custom' === $cur ? ' is-active' : '' ) . '" data-preset="custom">';
		echo '<input type="radio" name="preset_pick" value="custom"' . checked( $cur, 'custom', false ) . ' />';
		echo '<span class="dfls-preset-name">' . esc_html__( 'Custom', 'dadsfam-login-security' ) . '</span>';
		echo '<span class="dfls-preset-nums" id="dfls-custom-nums">' . esc_html( sprintf( /* translators: 1: tries, 2: minutes. */ __( '%1$d tries · %2$s time-out', 'dadsfam-login-security' ), (int) $s['max_retries'], $this->minutes_human( (int) $s['lockout_duration'] ) ) ) . '</span>';
		echo '<span class="dfls-preset-blurb">' . esc_html__( 'Your own numbers, set below.', 'dadsfam-login-security' ) . '</span>';
		echo '</label>';
		echo '</div>';

		echo '<details class="dfls-details" id="dfls-numbers"' . ( 'custom' === $cur ? ' open' : '' ) . '><summary>' . esc_html__( 'The actual numbers', 'dadsfam-login-security' ) . '</summary>';
		echo '<div class="dfls-fields">';
		$this->number_field( 'max_retries', __( 'Wrong passwords allowed', 'dadsfam-login-security' ), $s['max_retries'], __( 'before the first time-out', 'dadsfam-login-security' ), 1, 50 );
		$this->number_field( 'lockout_duration', __( 'Time-out length', 'dadsfam-login-security' ), $s['lockout_duration'], __( 'minutes', 'dadsfam-login-security' ), 1, 100000 );
		$this->number_field( 'max_lockouts', __( 'Time-outs before the long ban', 'dadsfam-login-security' ), $s['max_lockouts'], __( 'repeat offenders get the ban below', 'dadsfam-login-security' ), 1, 100 );
		$this->number_field( 'extended_duration', __( 'Long ban length', 'dadsfam-login-security' ), $s['extended_duration'], __( 'minutes (1440 = a day)', 'dadsfam-login-security' ), 1, 100000 );
		$this->number_field( 'retry_window', __( 'Forget wrong passwords after', 'dadsfam-login-security' ), $s['retry_window'], __( 'minutes of quiet', 'dadsfam-login-security' ), 1, 100000 );
		echo '</div></details>';
		echo '</section>';

		// ── Bot traps ──
		echo '<section class="dfls-card" id="traps">';
		echo '<div class="dfls-card-head"><h2><span class="dashicons dashicons-buddicons-replies"></span>' . esc_html__( 'Bot traps', 'dadsfam-login-security' ) . '</h2></div>';
		echo '<p class="dfls-muted">' . esc_html__( 'Cheap tricks that catch most automated attacks before they even get to try a password. Safe to leave on.', 'dadsfam-login-security' ) . '</p>';
		$this->toggle_field( 'honeypot', __( 'Invisible trap field', 'dadsfam-login-security' ), $s['honeypot'], __( 'A hidden box on the sign-in form. People never see it; bots fill it in and get blocked.', 'dadsfam-login-security' ) );
		$this->toggle_field( 'generic_errors', __( 'Don’t say which part was wrong', 'dadsfam-login-security' ), $s['generic_errors'], __( 'Shows “username or password is incorrect” instead of telling attackers whether the username exists.', 'dadsfam-login-security' ) );
		$this->toggle_field( 'block_bad_usernames', __( 'Instant lockout for bot usernames', 'dadsfam-login-security' ), $s['block_bad_usernames'], __( 'If nobody on the site has that username, one try is enough. Real accounts with these names are never affected.', 'dadsfam-login-security' ), 'dfls-bad-usernames' );
		echo '<div class="dfls-sub" id="dfls-bad-usernames">';
		$this->textarea_field( 'bad_usernames', __( 'Usernames only bots try', 'dadsfam-login-security' ), $s['bad_usernames'], __( 'One per line.', 'dadsfam-login-security' ), 4 );
		echo '</div>';
		echo '</section>';

		// ── Side doors ──
		echo '<section class="dfls-card" id="doors">';
		echo '<div class="dfls-card-head"><h2><span class="dashicons dashicons-admin-home"></span>' . esc_html__( 'Close the side doors', 'dadsfam-login-security' ) . '</h2></div>';
		echo '<p class="dfls-muted">' . esc_html__( 'WordPress has a few old features that leak usernames or let bots guess passwords very fast. Most sites can close them all.', 'dadsfam-login-security' ) . '</p>';
		$this->toggle_field( 'block_user_enum', __( 'Hide the list of usernames', 'dadsfam-login-security' ), $s['block_user_enum'], __( 'Stops ?author=1 and the users API from revealing who has an account.', 'dadsfam-login-security' ) );
		$this->toggle_field( 'disable_pingback', __( 'Turn off pingbacks', 'dadsfam-login-security' ), $s['disable_pingback'], __( 'Closes the pingback trick used for password-guessing floods and for attacking other sites. Safe for almost everyone.', 'dadsfam-login-security' ) );
		$this->toggle_field( 'disable_xmlrpc', __( 'Turn off XML-RPC completely', 'dadsfam-login-security' ), $s['disable_xmlrpc'], __( 'Leave this OFF if you use the WordPress mobile app or Jetpack — they need it.', 'dadsfam-login-security' ) );
		echo '</section>';

		// ── Allow / deny ──
		echo '<section class="dfls-card" id="access">';
		echo '<div class="dfls-card-head"><h2><span class="dashicons dashicons-admin-network"></span>' . esc_html__( 'Always let in · never let in', 'dadsfam-login-security' ) . '</h2></div>';
		echo '<div class="dfls-youare">';
		if ( '' !== $my_ip ) {
			echo '<span>' . esc_html__( 'You are signing in from', 'dadsfam-login-security' ) . ' <code id="dfls-my-ip">' . esc_html( $my_ip ) . '</code></span>';
			if ( DFLS_Plugin::is_whitelisted( $my_ip ) ) {
				echo '<span class="dfls-youare-ok"><span class="dashicons dashicons-yes"></span>' . esc_html__( 'On the allow list — you can never be locked out.', 'dadsfam-login-security' ) . '</span>';
			} else {
				echo '<button type="button" class="dfls-btn dfls-btn-soft" id="dfls-add-me">' . esc_html__( 'Add my address to the allow list', 'dadsfam-login-security' ) . '</button><span class="dfls-youare-msg" id="dfls-add-me-msg" role="status"></span>';
			}
		} else {
			echo '<span>' . esc_html__( 'Your address could not be detected on this request.', 'dadsfam-login-security' ) . '</span>';
		}
		echo '</div>';
		echo '<div class="dfls-fields dfls-fields-2">';
		$this->textarea_field( 'whitelist', __( 'Allow list — never locked out', 'dadsfam-login-security' ), $s['whitelist'], __( 'Your home or office. These skip every check, so keep it short. One per line: 1.2.3.4, 1.2.3.* or 1.2.3.0/24. IPv6 works too.', 'dadsfam-login-security' ), 6 );
		$this->textarea_field( 'blacklist', __( 'Deny list — never allowed in', 'dadsfam-login-security' ), $s['blacklist'], __( 'Addresses that can never reach the sign-in page. “Block for good” on the dashboard adds to this list.', 'dadsfam-login-security' ), 6 );
		echo '</div>';
		echo '</section>';

		// ── Proxy ──
		$looks_cf = DFLS_Plugin::looks_like_cloudflare();
		echo '<section class="dfls-card" id="proxy">';
		echo '<div class="dfls-card-head"><h2><span class="dashicons dashicons-cloud"></span>' . esc_html__( 'Where visitors’ addresses come from', 'dadsfam-login-security' ) . '</h2></div>';
		echo '<p class="dfls-muted">' . esc_html__( 'If your site sits behind Cloudflare or a proxy, every visitor arrives from the proxy’s address. Left alone, one bot could get everyone locked out. Only change this if you know you use one — the wrong choice lets attackers fake their address.', 'dadsfam-login-security' ) . '</p>';
		if ( $looks_cf && 'none' === $s['proxy_mode'] ) {
			echo '<div class="dfls-callout is-warn"><span class="dashicons dashicons-warning"></span>' . esc_html__( 'This request came through Cloudflare. Choose “Cloudflare” below so lockouts hit the right people.', 'dadsfam-login-security' ) . '</div>';
		}
		echo '<div class="dfls-choices">';
		$modes = array(
			'none'       => array( __( 'Plain hosting (most sites)', 'dadsfam-login-security' ), __( 'Use the address the server sees. Cannot be faked.', 'dadsfam-login-security' ) ),
			'cloudflare' => array( __( 'Cloudflare', 'dadsfam-login-security' ), __( 'Read the real address from Cloudflare — only when the request genuinely came from Cloudflare.', 'dadsfam-login-security' ) ),
			'forwarded'  => array( __( 'Another proxy or load balancer', 'dadsfam-login-security' ), __( 'Trust the X-Forwarded-For header, but only from the proxy addresses you list below.', 'dadsfam-login-security' ) ),
		);
		foreach ( $modes as $val => $m ) {
			echo '<label class="dfls-choice' . ( $s['proxy_mode'] === $val ? ' is-active' : '' ) . '"><input type="radio" name="proxy_mode" value="' . esc_attr( $val ) . '"' . checked( $s['proxy_mode'], $val, false ) . ' /><span><strong>' . esc_html( $m[0] ) . '</strong><em>' . esc_html( $m[1] ) . '</em></span></label>';
		}
		echo '</div>';
		echo '<div class="dfls-sub" id="dfls-proxies">';
		$this->textarea_field( 'trusted_proxies', __( 'Your proxy’s addresses', 'dadsfam-login-security' ), $s['trusted_proxies'], __( 'One per line, CIDR allowed. Required for the “Another proxy” option.', 'dadsfam-login-security' ), 3 );
		echo '</div>';
		echo '</section>';

		DFLS_Admin_Brain::settings_card( $s );

		// ── Alerts ──
		echo '<section class="dfls-card" id="alerts">';
		echo '<div class="dfls-card-head"><h2><span class="dashicons dashicons-email-alt"></span>' . esc_html__( 'Emails', 'dadsfam-login-security' ) . '</h2></div>';
		$this->toggle_field( 'notify_admin', __( 'Email me when someone is locked out', 'dadsfam-login-security' ), $s['notify_admin'], __( 'At most one email per address every 15 minutes, so an attack cannot flood your inbox.', 'dadsfam-login-security' ) );
		$this->toggle_field( 'watch_email', __( 'Email me about possible break-ins', 'dadsfam-login-security' ), ! empty( $s['watch_email'] ), __( 'When the right password is used from a browser and a network the person has never used, while something points at a stranger. At most one email an hour per person.', 'dadsfam-login-security' ) );
		$this->toggle_field( 'notify_new_login', __( 'Email people when their account is used from a new place', 'dadsfam-login-security' ), $s['notify_new_login'], __( 'Each user gets a heads-up the first time their account signs in from an address it has not seen before.', 'dadsfam-login-security' ) );
		$this->text_field( 'notify_email', __( 'Send my alerts to', 'dadsfam-login-security' ), $s['notify_email'], get_option( 'admin_email' ), __( 'Leave blank to use the site admin email.', 'dadsfam-login-security' ), 'email' );
		echo '</section>';

		// ── Log ──
		echo '<section class="dfls-card" id="log">';
		echo '<div class="dfls-card-head"><h2><span class="dashicons dashicons-clock"></span>' . esc_html__( 'Keeping records', 'dadsfam-login-security' ) . '</h2></div>';
		$this->number_field( 'log_retention_days', __( 'Keep activity for', 'dadsfam-login-security' ), $s['log_retention_days'], __( 'days (0 = forever). Older entries are tidied up once a day.', 'dadsfam-login-security' ), 0, 3650 );
		echo '</section>';

		echo '<div class="dfls-savebar" id="dfls-savebar"><button type="submit" class="dfls-btn dfls-btn-primary dfls-btn-big"><span class="dashicons dashicons-saved"></span>' . esc_html__( 'Save changes', 'dadsfam-login-security' ) . '</button>'
			. '<span class="dfls-savebar-hint" id="dfls-savebar-hint">' . esc_html__( 'Changes only take effect when you save.', 'dadsfam-login-security' ) . '</span>';
		echo '<a class="dfls-link-btn" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dfls_apply_preset&preset=balanced' ), 'dfls_apply_preset' ) ) . '">' . esc_html__( 'Reset to recommended', 'dadsfam-login-security' ) . '</a></div>';
		echo '</form>';

		self::shell_close();
	}

	private function minutes_human( $m ) {
		$m = (int) $m;
		if ( $m >= 1440 && 0 === $m % 1440 ) {
			/* translators: %d: days. */
			return sprintf( _n( '%d day', '%d days', $m / 1440, 'dadsfam-login-security' ), $m / 1440 );
		}
		if ( $m >= 60 && 0 === $m % 60 ) {
			/* translators: %d: hours. */
			return sprintf( _n( '%d hour', '%d hours', $m / 60, 'dadsfam-login-security' ), $m / 60 );
		}
		/* translators: %d: minutes. */
		return sprintf( _n( '%d minute', '%d minutes', $m, 'dadsfam-login-security' ), $m );
	}

	/* ── Field helpers ── */

	private function toggle_field( $key, $label, $val, $desc, $controls = '' ) {
		echo '<label class="dfls-toggle"' . ( $controls ? ' data-controls="' . esc_attr( $controls ) . '"' : '' ) . '>';
		echo '<span class="dfls-toggle-text"><strong>' . esc_html( $label ) . '</strong>' . ( $desc ? '<em>' . esc_html( $desc ) . '</em>' : '' ) . '</span>';
		echo '<span class="dfls-switch"><input type="checkbox" name="' . esc_attr( $key ) . '" value="1"' . checked( (int) $val, 1, false ) . ' /><span class="dfls-slider"></span></span>';
		echo '</label>';
	}

	private function number_field( $key, $label, $val, $unit, $min = 0, $max = 100000 ) {
		echo '<div class="dfls-field"><label for="dfls-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label>';
		echo '<span class="dfls-field-input"><input type="number" id="dfls-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $val ) . '" min="' . esc_attr( $min ) . '" max="' . esc_attr( $max ) . '" /><em>' . esc_html( $unit ) . '</em></span></div>';
	}

	private function text_field( $key, $label, $val, $placeholder, $desc, $type = 'text' ) {
		echo '<div class="dfls-field dfls-field-wide"><label for="dfls-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label>';
		echo '<span class="dfls-field-input"><input type="' . esc_attr( $type ) . '" id="dfls-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $val ) . '" placeholder="' . esc_attr( $placeholder ) . '" /></span>';
		if ( $desc ) {
			echo '<p class="dfls-help">' . esc_html( $desc ) . '</p>';
		}
		echo '</div>';
	}

	private function textarea_field( $key, $label, $val, $desc, $rows = 5 ) {
		echo '<div class="dfls-field dfls-field-wide"><label for="dfls-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label>';
		echo '<textarea id="dfls-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" rows="' . esc_attr( $rows ) . '">' . esc_textarea( $val ) . '</textarea>';
		if ( $desc ) {
			echo '<p class="dfls-help">' . esc_html( $desc ) . '</p>';
		}
		echo '</div>';
	}

	/* ──────────────────────────────────────────────────────────────────
		Action handlers
		────────────────────────────────────────────────────────────────── */

	private function guard( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'dadsfam-login-security' ) );
		}
		check_admin_referer( $nonce_action );
	}

	public function handle_save_settings() {
		$this->guard( 'dfls_save_settings' );

		$in  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Missing -- check_admin_referer() runs above; each field is sanitised individually below.
		$out = array();

		$out['max_retries']       = max( 1, min( 50, (int) ( $in['max_retries'] ?? 5 ) ) );
		$out['lockout_duration']  = max( 1, min( 100000, (int) ( $in['lockout_duration'] ?? 15 ) ) );
		$out['max_lockouts']      = max( 1, min( 100, (int) ( $in['max_lockouts'] ?? 3 ) ) );
		$out['extended_duration'] = max( 1, min( 100000, (int) ( $in['extended_duration'] ?? 1440 ) ) );
		$out['retry_window']      = max( 1, min( 100000, (int) ( $in['retry_window'] ?? 60 ) ) );

		// A preset chosen in the UI wins over the numbers (JS keeps them in
		// sync, but a browser without JS should still get what was clicked).
		$pick    = isset( $in['preset_pick'] ) ? sanitize_key( $in['preset_pick'] ) : '';
		$presets = DFLS_Plugin::presets();
		if ( isset( $presets[ $pick ] ) ) {
			$out = array_merge( $out, $presets[ $pick ]['values'] );
		}

		foreach ( array( 'generic_errors', 'honeypot', 'block_user_enum', 'disable_xmlrpc', 'disable_pingback', 'notify_admin', 'notify_new_login', 'watch_email', 'block_bad_usernames', 'brain_enabled', 'trusted_browsers', 'brain_act', 'autopilot', 'rescue_email', 'self_repair', 'weekly_letter' ) as $flag ) {
			$out[ $flag ] = empty( $in[ $flag ] ) ? 0 : 1;
		}

		$email               = isset( $in['notify_email'] ) ? sanitize_email( $in['notify_email'] ) : '';
		$out['notify_email'] = ( $email && is_email( $email ) ) ? $email : '';

		$out['whitelist']       = $this->sanitize_ip_list( $in['whitelist'] ?? '' );
		$out['blacklist']       = $this->sanitize_ip_list( $in['blacklist'] ?? '' );
		$out['trusted_proxies'] = $this->sanitize_ip_list( $in['trusted_proxies'] ?? '' );

		$mode              = isset( $in['proxy_mode'] ) ? sanitize_key( $in['proxy_mode'] ) : 'none';
		$out['proxy_mode'] = in_array( $mode, array( 'none', 'cloudflare', 'forwarded' ), true ) ? $mode : 'none';
		if ( 'forwarded' === $out['proxy_mode'] && '' === $out['trusted_proxies'] ) {
			$out['proxy_mode'] = 'none'; // never trust headers from everyone.
		}

		$out['bad_usernames'] = $this->sanitize_username_list( $in['bad_usernames'] ?? '' );

		$out['log_retention_days'] = max( 0, min( 3650, (int) ( $in['log_retention_days'] ?? 30 ) ) );

		DFLS_Plugin::save( array_merge( DFLS_Plugin::settings(), $out ) );
		$out2           = DFLS_Plugin::settings();
		$out2['preset'] = DFLS_Plugin::current_preset();
		DFLS_Plugin::save( $out2 );

		$this->redirect_back( self::PAGE_SETTINGS, 'saved' );
	}

	public function handle_apply_preset() {
		$this->guard( 'dfls_apply_preset' );
		$pick    = isset( $_GET['preset'] ) ? sanitize_key( wp_unslash( $_GET['preset'] ) ) : 'balanced'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified by guard() on the previous line.
		$presets = DFLS_Plugin::presets();
		if ( isset( $presets[ $pick ] ) ) {
			DFLS_Plugin::save( array_merge( DFLS_Plugin::settings(), $presets[ $pick ]['values'], array( 'preset' => $pick ) ) );
		}
		$this->redirect_back( self::PAGE_SETTINGS, 'preset' );
	}

	/**
	 * Keep only valid-looking IP / wildcard / CIDR lines.
	 */
	private function sanitize_ip_list( $raw ) {
		$lines = preg_split( '/[\r\n,]+/', (string) $raw );
		$keep  = array();
		foreach ( $lines as $line ) {
			$line = trim( sanitize_text_field( $line ) );
			if ( '' === $line || ! preg_match( '#^[0-9a-fA-F:.*/]+$#', $line ) ) {
				continue;
			}
			$keep[ $line ] = true;
		}
		return implode( "\n", array_keys( $keep ) );
	}

	private function sanitize_username_list( $raw ) {
		$lines = preg_split( '/[\r\n,]+/', (string) $raw );
		$keep  = array();
		foreach ( $lines as $line ) {
			$line = strtolower( trim( sanitize_user( $line, true ) ) );
			if ( '' !== $line ) {
				$keep[ $line ] = true;
			}
		}
		return implode( "\n", array_keys( $keep ) );
	}

	public function handle_clear_log() {
		$this->guard( 'dfls_clear_log' );
		DFLS_Plugin::instance()->logger->clear_all();
		$this->redirect_back( self::PAGE_ACTIVITY, 'cleared' );
	}

	public function handle_export_log() {
		$this->guard( 'dfls_export_log' );

		$rows = DFLS_Plugin::instance()->logger->export_rows();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=login-activity-' . gmdate( 'Y-m-d' ) . '.csv' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, array( 'Time', 'Status', 'Username', 'IP', 'User agent', 'Brain score', 'Signals' ), ',', '"', '' );
		foreach ( (array) $rows as $r ) {
			$cells = array( $r->log_time, $r->status, $r->username, $r->ip, $r->user_agent, $r->score, $r->signals );
			foreach ( $cells as $i => $cell ) {
				$cell        = (string) $cell;
				$cells[ $i ] = ( '' !== $cell && false !== strpos( "=+-@\t\r", $cell[0] ) ) ? "'" . $cell : $cell; // Never a formula in Excel.
			}
			fputcsv( $out, $cells, ',', '"', '' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	public function handle_unblock() {
		$this->guard( 'dfls_unblock' );
		$ip = isset( $_GET['ip'] ) ? DFLS_Plugin::clean_ip( wp_unslash( $_GET['ip'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Recommended -- nonce verified by guard() on the previous line.
		if ( $ip ) {
			DFLS_Plugin::instance()->protection->clear( $ip );
		}
		$this->redirect_back( self::PARENT, 'unblocked' );
	}

	public function handle_unblock_all() {
		$this->guard( 'dfls_unblock_all' );
		DFLS_Plugin::instance()->protection->clear_all();
		DFLS_Autopilot::lift_all();
		$this->redirect_back( self::PARENT, 'unblocked_all' );
	}

	public function handle_block_ip() {
		$this->guard( 'dfls_block_ip' );
		$ip = isset( $_GET['ip'] ) ? DFLS_Plugin::clean_ip( wp_unslash( $_GET['ip'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Recommended -- nonce verified by guard() on the previous line.
		if ( $ip ) {
			$list = (string) DFLS_Plugin::get( 'blacklist', '' );
			if ( ! DFLS_Plugin::ip_in_list( $ip, $list ) ) {
				DFLS_Plugin::save( array_merge( DFLS_Plugin::settings(), array( 'blacklist' => trim( $list . "\n" . $ip ) ) ) );
			}
			DFLS_Plugin::instance()->protection->clear( $ip );
		}
		$this->redirect_back( wp_get_referer() && false !== strpos( wp_get_referer(), self::PAGE_ACTIVITY ) ? self::PAGE_ACTIVITY : self::PARENT, 'blocked' );
	}

	public function handle_allow_me() {
		$this->guard( 'dfls_allow_me' );
		$ip = DFLS_Plugin::get_ip();
		if ( '' === $ip ) {
			$this->redirect_back( self::PARENT, 'allow_noip' );
		}
		$list = (string) DFLS_Plugin::get( 'whitelist', '' );
		if ( ! DFLS_Plugin::ip_in_list( $ip, $list ) ) {
			DFLS_Plugin::save( array_merge( DFLS_Plugin::settings(), array( 'whitelist' => trim( $list . "\n" . $ip ) ) ) );
		}
		DFLS_Plugin::instance()->protection->clear( $ip );
		$this->redirect_back( self::PARENT, 'allowed' );
	}

	public function ajax_live_stats() {
		check_ajax_referer( 'dfls_live', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		$plugin = DFLS_Plugin::instance();
		$stats  = $plugin->logger->stats();
		$locks  = $plugin->protection->active_lockouts();

		ob_start();
		$this->render_lockouts_table( $locks );
		$lock_html = ob_get_clean();

		ob_start();
		$this->render_top_ips( $stats['top_ips'] );
		$top_html = ob_get_clean();

		ob_start();
		$this->render_feed( $this->recent_events( 8 ) );
		$feed_html = ob_get_clean();

		wp_send_json_success(
			array(
				'stats'    => array(
					'failed_today' => (int) $stats['failed_today'],
					'active'       => count( $locks ),
					'lockouts_7d'  => (int) $stats['lockouts_7d'],
					'blocked_7d'   => (int) $stats['blocked_7d'],
				),
				'chart'    => $this->chart_data(),
				'lockouts' => $lock_html,
				'topips'   => $top_html,
				'feed'     => $feed_html,
			)
		);
	}

	public function ajax_unblock() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'msg' => __( 'Permission denied.', 'dadsfam-login-security' ) ), 403 );
		}
		check_ajax_referer( 'dfls_unblock', 'nonce' );
		$ip = isset( $_POST['ip'] ) ? DFLS_Plugin::clean_ip( wp_unslash( $_POST['ip'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! $ip ) {
			wp_send_json_error( array( 'msg' => __( 'Invalid IP.', 'dadsfam-login-security' ) ) );
		}
		DFLS_Plugin::instance()->protection->clear( $ip );
		wp_send_json_success( array( 'ip' => $ip ) );
	}

	private function redirect_back( $page, $msg ) {
		wp_safe_redirect( self::page_url( $page, array( 'dfls_msg' => $msg ) ) );
		exit;
	}

	/**
	 * "That was them" / "Lock it down" from the break-in card.
	 */
	public function handle_watch() {
		$this->guard( DFLS_Watch::NONCE );
		$id  = isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified by guard() on the previous line.
		$do  = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified by guard() above.
		$res = 'lock' === $do ? DFLS_Watch::lock_down( $id ) : DFLS_Watch::it_was_them( $id );
		$this->redirect_back( self::PARENT, is_wp_error( $res ) ? 'watch_gone' : ( 'lock' === $do ? 'watch_locked' : 'watch_ok' ) );
	}

	/** The red card on the Dashboard while a worrying sign-in waits for you. */
	private function watch_card() {
		$open = DFLS_Watch::open();
		if ( ! $open ) {
			return;
		}
		echo '<section class="dfls-card dfls-card-watch" role="alert">';
		echo '<div class="dfls-card-head"><h2><span class="dashicons dashicons-warning"></span>' . esc_html( _n( 'Possible break-in', 'Possible break-ins', count( $open ), 'dadsfam-login-security' ) ) . '</h2></div>';
		echo '<p class="dfls-muted">' . esc_html__( 'The right password was used from a browser and a network the person has never used, and something else points at a stranger. Until you decide, the Brain learns nothing from it.', 'dadsfam-login-security' ) . '</p>';
		echo '<ul class="dfls-watch-list">';
		foreach ( array_slice( $open, 0, 5 ) as $w ) {
			$who  = get_userdata( (int) $w['u'] );
			$name = $who ? ( $who->display_name ? $who->display_name : $who->user_login ) : '';
			$ok   = wp_nonce_url( admin_url( 'admin-post.php?action=dfls_watch&do=ok&id=' . rawurlencode( (string) $w['id'] ) ), DFLS_Watch::NONCE );
			$lock = wp_nonce_url( admin_url( 'admin-post.php?action=dfls_watch&do=lock&id=' . rawurlencode( (string) $w['id'] ) ), DFLS_Watch::NONCE );
			echo '<li><p>' . esc_html( DFLS_Watch::describe( $w ) ) . '</p><span class="dfls-watch-actions">';
			/* translators: %s: name. */
			echo '<a class="dfls-btn dfls-btn-soft" href="' . esc_url( $ok ) . '"><span class="dashicons dashicons-yes" aria-hidden="true"></span>' . esc_html( sprintf( __( 'That was %s', 'dadsfam-login-security' ), $name ) ) . '</a>';
			/* translators: %s: name. */
			echo '<a class="dfls-btn dfls-btn-danger is-solid" href="' . esc_url( $lock ) . '" data-dfls-confirm="' . esc_attr( sprintf( __( 'Sign %s out of every device, email them a link to choose a new password, and block the address it came from?', 'dadsfam-login-security' ), $name ) ) . '"><span class="dashicons dashicons-lock" aria-hidden="true"></span>' . esc_html__( 'Lock it down', 'dadsfam-login-security' ) . '</a></span></li>';
		}
		echo '</ul></section>';
	}

	/* ──────────────────────────────────────────────────────────────────
		Notices
		────────────────────────────────────────────────────────────────── */

	public function notices() {
		if ( '' === self::current_page() ) {
			return;
		}
		// Conflict warning: two login-security / 2FA plugins fight each other.
		if ( class_exists( 'DFLSP_Admin' ) && method_exists( 'DFLSP_Admin', 'conflicting_plugins' ) ) {
			$conflicts = DFLSP_Admin::conflicting_plugins();
			if ( ! empty( $conflicts ) ) {
				echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Heads-up:', 'dadsfam-login-security' ) . '</strong> '
					. sprintf(
						/* translators: %s: plugin names. */
						esc_html__( '%s is also active. Two login-security plugins at once can break sign-in. Deactivate one of them.', 'dadsfam-login-security' ),
						'<strong>' . esc_html( implode( ', ', $conflicts ) ) . '</strong>'
					)
					. '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
	}

	/* ──────────────────────────────────────────────────────────────────
		WordPress dashboard widget
		────────────────────────────────────────────────────────────────── */

	public function dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget( 'dfls_widget', __( 'Login Security', 'dadsfam-login-security' ), array( $this, 'render_widget' ) );
	}

	/**
	 * The Login Security box on the WordPress Dashboard.
	 *
	 * The Dashboard belongs to the whole site, so this box must never be the
	 * reason it fails to open. It is built off-screen first; if anything in it
	 * goes wrong, one calm line with a link takes its place.
	 */
	public function render_widget() {
		ob_start();
		try {
			$this->render_widget_body();
		} catch ( \Throwable $e ) {
			ob_end_clean();
			echo '<p>' . esc_html__( 'The Login Security summary could not load just now.', 'dadsfam-login-security' ) . ' <a href="' . esc_url( self::page_url( DFLS_SLUG ) ) . '">' . esc_html__( 'Open Login Security', 'dadsfam-login-security' ) . '</a></p>';
			return;
		}
		echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every piece is escaped in render_widget_body().
	}

	/** What the Dashboard box shows. Always called through render_widget(). */
	private function render_widget_body() {
		$plugin = DFLS_Plugin::instance();
		$stats  = $plugin->logger->stats();
		$active = $plugin->protection->active_count();
		$failed = (int) $stats['failed_24h'];

		$dot  = '#12805c';
		$line = __( 'All quiet — nobody unexpected got in.', 'dadsfam-login-security' );
		if ( DFLS_Protection::disabled() ) {
			$dot  = '#b3261e';
			$line = __( 'Lockouts are switched off in wp-config.php.', 'dadsfam-login-security' );
		} elseif ( $failed >= 25 || $active >= 3 || DFLS_Autopilot::level() >= 1 ) {
			$dot  = '#a4620a';
			$line = __( 'Bots are knocking and being turned away.', 'dadsfam-login-security' );
		}

		echo '<div class="dfls-widget">';
		echo '<div class="dfls-widget-line"><span class="dfls-widget-dot" style="background:' . esc_attr( $dot ) . '"></span><strong>' . esc_html( $line ) . '</strong><span class="dfls-widget-mark" aria-hidden="true">';
		DFLS_Mark::render( 30 );
		echo '</span></div>';
		echo '<ul class="dfls-widget-stats">';
		echo '<li><strong>' . esc_html( number_format_i18n( $failed ) ) . '</strong><span>' . esc_html( DFLS_Plugin::one_or_many( $failed, __( 'wrong password, 24h', 'dadsfam-login-security' ), __( 'wrong passwords, 24h', 'dadsfam-login-security' ), 'rong password' ) ) . '</span></li>';
		echo '<li><strong>' . esc_html( number_format_i18n( $active ) ) . '</strong><span>' . esc_html__( 'locked out now', 'dadsfam-login-security' ) . '</span></li>';
		echo '<li><strong>' . esc_html( number_format_i18n( (int) $stats['lockouts_7d'] ) ) . '</strong><span>' . esc_html( DFLS_Plugin::one_or_many( $stats['lockouts_7d'], __( 'lockout, 7 days', 'dadsfam-login-security' ), __( 'lockouts, 7 days', 'dadsfam-login-security' ), 'ockout' ) ) . '</span></li>';
		echo '</ul>';
		DFLS_Admin_Brain::ask_card( true );
		echo '<p class="dfls-widget-links"><a href="' . esc_url( self::page_url( DFLS_Admin_Brain::PAGE_BRAIN ) ) . '" class="button button-primary">' . esc_html__( 'Open the Brain', 'dadsfam-login-security' ) . '</a> <a href="' . esc_url( self::page_url( self::PARENT ) ) . '" class="button button-secondary">' . esc_html__( 'Open Login Security', 'dadsfam-login-security' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * "Wait 15 minutes and try again ..." - "1 minute" when the time-out is one minute long.
	 *
	 * @param int $min Time-out length in minutes.
	 * @return string
	 */
	private static function wait_minutes( $min ) {
		/* translators: %d: minutes. */
		$older = __( 'Wait %d minutes and try again with the right password — the time-out ends on its own. In a hurry? Over FTP or your host’s file manager, add this line to wp-config.php and every lockout is switched off until you remove it: define( \'DFLS_DISABLE_LOCKOUTS\', true );', 'dadsfam-login-security' );
		/* translators: %s: how long, e.g. "1 minute" or "15 minutes". */
		$fresh = __( 'Wait %s and try again with the right password — the time-out ends on its own. In a hurry? Over FTP or your host’s file manager, add this line to wp-config.php and every lockout is switched off until you remove it: define( \'DFLS_DISABLE_LOCKOUTS\', true );', 'dadsfam-login-security' );
		return DFLS_Plugin::reads( $fresh, $older, 'and try again with the right password' ) ? sprintf( $fresh, DFLS_Plugin::count_of( $min, 'minute' ) ) : sprintf( $older, $min );
	}
}
