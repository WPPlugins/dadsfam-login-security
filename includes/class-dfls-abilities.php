<?php
/**
 * Remote control — the whole plugin as WordPress Abilities (WordPress 6.9+).
 *
 * An authorised assistant (Claude through a connector, or any MCP client) can
 * ask "is my login safe?", "who is locked out?", "why was this attempt
 * blocked?", "let that address back in", "run self-repair" or "switch the
 * Autopilot off", and have it done. Only an administrator can run any of it.
 * Nothing here can block the address the request came from.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers and runs the Login Security abilities.
 */
class DFLS_Abilities {

	const CATEGORY = 'dadsfam-login-security';
	const NS       = 'dadsfam-login-security/';

	/** Settings that may be changed remotely. */
	const WRITABLE = array( 'max_retries', 'lockout_duration', 'max_lockouts', 'extended_duration', 'retry_window', 'generic_errors', 'honeypot', 'block_user_enum', 'disable_xmlrpc', 'disable_pingback', 'notify_admin', 'notify_new_login', 'watch_email', 'notify_email', 'log_retention_days', 'block_bad_usernames', 'brain_enabled', 'brain_act', 'trusted_browsers', 'autopilot', 'self_repair', 'rescue_email', 'weekly_letter' );

	public static function init() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	public static function category() {
		if ( function_exists( 'wp_register_ability_category' ) ) {
			wp_register_ability_category(
				self::CATEGORY,
				array(
					'label'       => __( 'DadsFam Login Security', 'dadsfam-login-security' ),
					'description' => __( 'Sign-in protection: lockouts, the Brain, the Autopilot and self-repair.', 'dadsfam-login-security' ),
				)
			);
		}
	}

	/**
	 * @param array $props    Properties.
	 * @param array $required Required keys.
	 * @return array
	 */
	private static function obj( array $props = array(), array $required = array() ) {
		$schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
		);
		if ( $props ) {
			$schema['properties'] = $props;
		}
		if ( $required ) {
			$schema['required'] = $required;
		} else {
			$schema['default'] = array();
		}
		return $schema;
	}

	/** Everything that can be done remotely. */
	private static function catalogue() {
		$ip = array(
			'type'        => 'string',
			'description' => __( 'An IP address.', 'dadsfam-login-security' ),
		);
		return array(
			'ask'             => array(
				__( 'Ask the Brain', 'dadsfam-login-security' ),
				__( 'Ask a plain-English question about sign-in security (“is my site safe?”, “why was 203.0.113.7 blocked?”, “which accounts are being targeted?”) and get the Brain’s answer, with the actions it suggests.', 'dadsfam-login-security' ),
				self::obj(
					array(
						'question' => array(
							'type'        => 'string',
							'description' => __( 'The question, in plain English.', 'dadsfam-login-security' ),
						),
					),
					array( 'question' )
				),
				'read',
			),
			'get-status'      => array( __( 'Login security status', 'dadsfam-login-security' ), __( 'Whether the sign-in page is safe right now, in plain English, with the numbers behind it, what the Brain knows, the Autopilot level and what self-repair last did.', 'dadsfam-login-security' ), self::obj(), 'read' ),
			'get-activity'    => array(
				__( 'Sign-in activity', 'dadsfam-login-security' ),
				__( 'Recent sign-in attempts with the Brain’s verdict and reasons.', 'dadsfam-login-security' ),
				self::obj(
					array(
						'status' => array(
							'type' => 'string',
							'enum' => array( '', 'failed', 'success', 'lockout', 'blocked' ),
						),
						'search' => array( 'type' => 'string' ),
						'limit'  => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 200,
						),
					)
				),
				'read',
			),
			'list-lockouts'   => array( __( 'Who is locked out', 'dadsfam-login-security' ), __( 'Addresses serving a time-out right now, and networks the Autopilot is holding back.', 'dadsfam-login-security' ), self::obj(), 'read' ),
			'break-in-watch'  => array( __( 'Possible break-ins', 'dadsfam-login-security' ), __( 'Sign-ins the break-in watch worried about in the last 14 days: the right password from a browser and network the person had never used while something pointed at a stranger, and how each was settled.', 'dadsfam-login-security' ), self::obj(), 'read' ),
			'brain-report'    => array( __( 'What the Brain has learned', 'dadsfam-login-security' ), __( 'People and browsers it recognises, the signals it weighs most, and how many bots it stopped early.', 'dadsfam-login-security' ), self::obj(), 'read' ),
			'unlock-address'  => array( __( 'Let an address back in', 'dadsfam-login-security' ), __( 'Ends the lockout for one address.', 'dadsfam-login-security' ), self::obj( array( 'ip' => $ip ), array( 'ip' ) ), 'manage' ),
			'unlock-everyone' => array( __( 'Let everyone back in', 'dadsfam-login-security' ), __( 'Ends every lockout and lifts every Autopilot network block.', 'dadsfam-login-security' ), self::obj(), 'manage' ),
			'block-address'   => array( __( 'Block an address for good', 'dadsfam-login-security' ), __( 'Adds an address to the deny list. Refuses the address the request came from and anything on the allow list.', 'dadsfam-login-security' ), self::obj( array( 'ip' => $ip ), array( 'ip' ) ), 'manage' ),
			'allow-address'   => array( __( 'Never lock an address out', 'dadsfam-login-security' ), __( 'Adds an address to the allow list.', 'dadsfam-login-security' ), self::obj( array( 'ip' => $ip ), array( 'ip' ) ), 'manage' ),
			'lift-network'    => array(
				__( 'Lift an Autopilot network block', 'dadsfam-login-security' ),
				__( 'Lets a network the Autopilot blocked try again. It will not be blocked again for a week.', 'dadsfam-login-security' ),
				self::obj(
					array(
						'network' => array(
							'type'        => 'string',
							'description' => __( 'The blocked range, e.g. 203.0.113.0/24.', 'dadsfam-login-security' ),
						),
					),
					array( 'network' )
				),
				'manage',
			),
			'run-self-repair' => array( __( 'Run self-repair now', 'dadsfam-login-security' ), __( 'Checks the setup and fixes what is safe to fix, then says what it did.', 'dadsfam-login-security' ), self::obj(), 'manage' ),
			'get-settings'    => array( __( 'Login security settings', 'dadsfam-login-security' ), __( 'Every setting that can be changed remotely, with its current value.', 'dadsfam-login-security' ), self::obj(), 'read' ),
			'update-settings' => array(
				__( 'Change login security settings', 'dadsfam-login-security' ),
				__( 'Changes one or more settings. Unknown keys are ignored; numbers are kept within safe limits.', 'dadsfam-login-security' ),
				self::obj(
					array(
						'settings' => array(
							'type'                 => 'object',
							'additionalProperties' => true,
						),
					),
					array( 'settings' )
				),
				'manage',
			),
			'apply-preset'    => array(
				__( 'Choose a protection level', 'dadsfam-login-security' ),
				__( 'Relaxed, Balanced (recommended) or Strict.', 'dadsfam-login-security' ),
				self::obj(
					array(
						'preset' => array(
							'type' => 'string',
							'enum' => array( 'relaxed', 'balanced', 'strict' ),
						),
					),
					array( 'preset' )
				),
				'manage',
			),
		);
	}

	public static function register() {
		foreach ( self::catalogue() as $slug => $a ) {
			$method = 'run_' . str_replace( '-', '_', $slug );
			wp_register_ability(
				self::NS . $slug,
				array(
					'label'               => $a[0],
					'description'         => $a[1],
					'category'            => self::CATEGORY,
					'input_schema'        => $a[2],
					'output_schema'       => array( 'type' => 'object' ),
					'execute_callback'    => static function ( $input = null ) use ( $method ) {
						try {
							return call_user_func( array( __CLASS__, $method ), is_array( $input ) ? $input : array() );
						} catch ( \Throwable $e ) {
							return new WP_Error( 'dfls_ability_failed', $e->getMessage() );
						}
					},
					'permission_callback' => static function () {
						return current_user_can( 'manage_options' );
					},
					'meta'                => array(
						'show_in_rest' => true,
						'annotations'  => array(
							'readonly'    => 'read' === $a[3],
							'destructive' => false,
							'idempotent'  => 'read' === $a[3],
						),
					),
				)
			);
		}
	}

	/* ── Runners ── */

	public static function run_ask( $in ) {
		$a    = DFLS_Assistant::answer( isset( $in['question'] ) ? sanitize_text_field( (string) $in['question'] ) : '' );
		$acts = array();
		foreach ( $a['actions'] as $b ) {
			$acts[] = '' !== $b['url'] ? array(
				'label' => $b['label'],
				'open'  => $b['url'],
			) : array(
				'label'  => $b['label'],
				'action' => $b['act'],
				'value'  => $b['arg'],
			);
		}
		return array(
			'answer'            => $a['text'],
			'suggested_actions' => $acts,
			'follow_up'         => $a['suggest'],
		);
	}

	public static function run_get_status() {
		$plugin = DFLS_Plugin::instance();
		$stats  = $plugin->logger->stats();
		$ap     = DFLS_Autopilot::overview();
		$brain  = DFLS_Brain::summary();
		$doc    = DFLS_Doctor::summary();
		$locks  = $plugin->protection->active_count();
		if ( DFLS_Protection::disabled() ) {
			$say = __( 'Lockouts are switched off by DFLS_DISABLE_LOCKOUTS in wp-config.php.', 'dadsfam-login-security' );
		} elseif ( $ap['level'] >= 1 ) {
			/* translators: 1: level name, 2: explanation. */
			$say = sprintf( __( '%1$s. %2$s', 'dadsfam-login-security' ), $ap['label'], $ap['blurb'] );
		} else {
			$say = __( 'Protected and calm.', 'dadsfam-login-security' );
		}
		return array(
			'summary'             => $say,
			'wrong_passwords_24h' => (int) $stats['failed_24h'],
			'sign_ins_24h'        => (int) $stats['success_24h'],
			'lockouts_7d'         => (int) $stats['lockouts_7d'],
			'locked_out_now'      => $locks,
			'protection_level'    => DFLS_Plugin::current_preset(),
			'autopilot'           => array(
				'on'             => $ap['on'],
				'level'          => $ap['label'],
				'network_blocks' => count( $ap['bans'] ),
			),
			'brain'               => array(
				'on'                 => $brain['on'],
				'acting'             => $brain['acting'],
				'people_known'       => $brain['people'],
				'browsers_known'     => $brain['browsers'],
				'bots_stopped_early' => (int) $brain['stats']['sure'],
				'people_spared'      => (int) $brain['stats']['spared'],
			),
			'self_repair'         => array(
				'on'       => $doc['on'],
				'sentence' => $doc['sentence'],
				'advice'   => $doc['advice'],
			),
			'plugin_version'      => DFLS_VERSION,
		);
	}

	public static function run_get_activity( $in ) {
		$rows = DFLS_Plugin::instance()->logger->query(
			array(
				'status'   => isset( $in['status'] ) ? sanitize_key( $in['status'] ) : '',
				'search'   => isset( $in['search'] ) ? sanitize_text_field( $in['search'] ) : '',
				'per_page' => isset( $in['limit'] ) ? max( 1, min( 200, (int) $in['limit'] ) ) : 30,
				'paged'    => 1,
			)
		);
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$tokens = '' !== (string) $r->signals ? explode( ',', (string) $r->signals ) : array();
			$v      = DFLS_Brain::verdict( null === $r->score ? null : (int) $r->score, (string) $r->label );
			$out[]  = array(
				'id'       => (int) $r->id,
				'time'     => (string) $r->log_time,
				'status'   => (string) $r->status,
				'ip'       => (string) $r->ip,
				'username' => (string) $r->username,
				'verdict'  => $v[1],
				'why'      => $tokens ? DFLS_Brain::explain( $tokens ) : '',
			);
		}
		return array( 'attempts' => $out );
	}

	public static function run_break_in_watch() {
		$out = array();
		foreach ( DFLS_Watch::entries( 14 ) as $w ) {
			$who   = get_userdata( (int) $w['u'] );
			$out[] = array(
				'id'      => (string) $w['id'],
				'person'  => $who ? (string) $who->user_login : '',
				'when'    => wp_date( 'Y-m-d H:i:s', (int) $w['t'] ),
				'address' => (string) $w['ip'],
				'browser' => (string) $w['ua'],
				'status'  => (string) $w['st'],
				'proof'   => (string) $w['proof'],
				'story'   => DFLS_Watch::describe( $w ),
			);
		}
		return array(
			'open'    => count( DFLS_Watch::open() ),
			'entries' => $out,
		);
	}

	public static function run_list_lockouts() {
		$out = array();
		foreach ( DFLS_Plugin::instance()->protection->active_lockouts() as $r ) {
			$out[] = array(
				'ip'           => (string) $r->ip,
				'times_locked' => (int) $r->lockouts,
				'until'        => (string) $r->locked_until,
			);
		}
		$nets = array();
		foreach ( DFLS_Autopilot::bans() as $cidr => $b ) {
			$nets[] = array(
				'network' => $cidr,
				'until'   => gmdate( 'c', (int) $b['until'] ),
				'why'     => sprintf( '%d addresses, %d attacks', (int) $b['ips'], (int) $b['hits'] ),
			);
		}
		return array(
			'addresses' => $out,
			'networks'  => $nets,
		);
	}

	public static function run_brain_report() {
		$s      = DFLS_Brain::summary();
		$people = array();
		foreach ( DFLS_Brain::people( 20 ) as $p ) {
			$people[] = array(
				'user'      => $p['user']->user_login,
				'browsers'  => count( $p['profile']['devices'] ),
				'sign_ins'  => (int) $p['profile']['logins'],
				'last_seen' => $p['profile']['last'] ? gmdate( 'c', (int) $p['profile']['last'] ) : '',
			);
		}
		return array(
			'on'                => $s['on'],
			'acting'            => $s['acting'],
			'people'            => $people,
			'networks_known'    => $s['nets'],
			'learned_from'      => array(
				'real_sign_ins' => $s['learned_h'],
				'attacks'       => $s['learned_a'],
			),
			'strongest_signals' => $s['signals'],
			'counters'          => $s['stats'],
		);
	}

	/**
	 * @param array $in Input.
	 * @return string|WP_Error
	 */
	private static function ip_from( $in ) {
		$ip = isset( $in['ip'] ) ? DFLS_Plugin::clean_ip( (string) $in['ip'] ) : '';
		return '' === $ip ? new WP_Error( 'dfls_bad_ip', __( 'That is not a valid IP address.', 'dadsfam-login-security' ) ) : $ip;
	}

	public static function run_unlock_address( $in ) {
		$ip = self::ip_from( $in );
		if ( is_wp_error( $ip ) ) {
			return $ip;
		}
		DFLS_Plugin::instance()->protection->clear( $ip );
		DFLS_Autopilot::grant_pass( $ip );
		/* translators: %s: IP address. */
		return array( 'done' => sprintf( __( '%s can try again now.', 'dadsfam-login-security' ), $ip ) );
	}

	public static function run_unlock_everyone() {
		DFLS_Plugin::instance()->protection->clear_all();
		$n = DFLS_Autopilot::lift_all();
		/* translators: %s: number of network blocks. */
		return array( 'done' => sprintf( __( 'Every lockout ended, and %s network blocks lifted.', 'dadsfam-login-security' ), number_format_i18n( $n ) ) );
	}

	public static function run_block_address( $in ) {
		$ip = self::ip_from( $in );
		if ( is_wp_error( $ip ) ) {
			return $ip;
		}
		if ( DFLS_Plugin::get_ip() === $ip ) {
			return new WP_Error( 'dfls_self', __( 'Refused: that is the address this request came from.', 'dadsfam-login-security' ) );
		}
		if ( DFLS_Plugin::is_whitelisted( $ip ) ) {
			return new WP_Error( 'dfls_allowed', __( 'Refused: that address is on the allow list.', 'dadsfam-login-security' ) );
		}
		$list = (string) DFLS_Plugin::get( 'blacklist', '' );
		if ( ! DFLS_Plugin::ip_in_list( $ip, $list ) ) {
			DFLS_Plugin::save( array_merge( DFLS_Plugin::settings(), array( 'blacklist' => trim( $list . "\n" . $ip ) ) ) );
		}
		DFLS_Plugin::instance()->protection->clear( $ip );
		/* translators: %s: IP address. */
		return array( 'done' => sprintf( __( '%s is on the deny list.', 'dadsfam-login-security' ), $ip ) );
	}

	public static function run_allow_address( $in ) {
		$ip = self::ip_from( $in );
		if ( is_wp_error( $ip ) ) {
			return $ip;
		}
		$list = (string) DFLS_Plugin::get( 'whitelist', '' );
		if ( ! DFLS_Plugin::ip_in_list( $ip, $list ) ) {
			DFLS_Plugin::save( array_merge( DFLS_Plugin::settings(), array( 'whitelist' => trim( $list . "\n" . $ip ) ) ) );
		}
		DFLS_Plugin::instance()->protection->clear( $ip );
		/* translators: %s: IP address. */
		return array( 'done' => sprintf( __( '%s can never be locked out now.', 'dadsfam-login-security' ), $ip ) );
	}

	public static function run_lift_network( $in ) {
		$cidr = isset( $in['network'] ) ? sanitize_text_field( (string) $in['network'] ) : '';
		if ( ! DFLS_Autopilot::lift( $cidr ) ) {
			return new WP_Error( 'dfls_no_block', __( 'There is no Autopilot block on that network.', 'dadsfam-login-security' ) );
		}
		/* translators: %s: network. */
		return array( 'done' => sprintf( __( 'Lifted the block on %s.', 'dadsfam-login-security' ), $cidr ) );
	}

	public static function run_run_self_repair() {
		return DFLS_Doctor::run( false );
	}

	public static function run_get_settings() {
		$s   = DFLS_Plugin::settings();
		$out = array();
		foreach ( self::WRITABLE as $k ) {
			$out[ $k ] = isset( $s[ $k ] ) ? $s[ $k ] : null;
		}
		$out['protection_level'] = DFLS_Plugin::current_preset();
		return array( 'settings' => $out );
	}

	public static function run_update_settings( $in ) {
		$new     = isset( $in['settings'] ) && is_array( $in['settings'] ) ? $in['settings'] : array();
		$s       = DFLS_Plugin::settings();
		$changed = array();
		$limits  = array(
			'max_retries'        => array( 1, 50 ),
			'lockout_duration'   => array( 1, 100000 ),
			'max_lockouts'       => array( 1, 100 ),
			'extended_duration'  => array( 1, 100000 ),
			'retry_window'       => array( 1, 100000 ),
			'log_retention_days' => array( 0, 3650 ),
		);
		foreach ( $new as $k => $v ) {
			if ( ! in_array( $k, self::WRITABLE, true ) ) {
				continue;
			}
			if ( isset( $limits[ $k ] ) ) {
				$s[ $k ] = max( $limits[ $k ][0], min( $limits[ $k ][1], (int) $v ) );
			} elseif ( 'notify_email' === $k ) {
				$email   = sanitize_email( (string) $v );
				$s[ $k ] = is_email( $email ) ? $email : '';
			} else {
				$s[ $k ] = empty( $v ) ? 0 : 1;
			}
			$changed[] = $k;
		}
		DFLS_Plugin::save( $s );
		$s           = DFLS_Plugin::settings();
		$s['preset'] = DFLS_Plugin::current_preset();
		DFLS_Plugin::save( $s );
		return array( 'changed' => $changed );
	}

	public static function run_apply_preset( $in ) {
		$pick    = isset( $in['preset'] ) ? sanitize_key( $in['preset'] ) : '';
		$presets = DFLS_Plugin::presets();
		if ( ! isset( $presets[ $pick ] ) ) {
			return new WP_Error( 'dfls_bad_preset', __( 'Choose relaxed, balanced or strict.', 'dadsfam-login-security' ) );
		}
		DFLS_Plugin::save( array_merge( DFLS_Plugin::settings(), $presets[ $pick ]['values'], array( 'preset' => $pick ) ) );
		/* translators: %s: level name. */
		return array( 'done' => sprintf( __( 'Protection level set to %s.', 'dadsfam-login-security' ), $presets[ $pick ]['label'] ) );
	}
}
