<?php
/**
 * Login activity logging, querying, stats and pruning.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

/**
 * The activity log.
 */
class DFLS_Logger {

	const STATUS_FAILED  = 'failed';
	const STATUS_SUCCESS = 'success';
	const STATUS_LOCKOUT = 'lockout';
	const STATUS_BLOCKED = 'blocked';
	const STATUS_RESCUED = 'rescued';

	/**
	 * Record a login event.
	 *
	 * @param string      $status   One of the STATUS_* constants (or a Pro audit status).
	 * @param string      $username Attempted username (may be empty).
	 * @param string|null $ip       Auto-detected when omitted.
	 * @param array       $extra    source, score, signals (array or comma list), label.
	 * @return int Row ID.
	 */
	public function log( $status, $username = '', $ip = null, $extra = array() ) {
		global $wpdb;
		if ( null === $ip ) {
			$ip = DFLS_Plugin::get_ip();
		}
		$extra   = is_array( $extra ) ? $extra : array();
		$signals = isset( $extra['signals'] ) ? $extra['signals'] : '';
		if ( is_array( $signals ) ) {
			$signals = implode( ',', $signals );
		}
		$label = isset( $extra['label'] ) && in_array( $extra['label'], array( 'h', 'a' ), true ) ? $extra['label'] : '';

		$row     = array(
			'log_time'   => current_time( 'mysql' ),
			'ip'         => (string) $ip,
			'username'   => mb_substr( (string) $username, 0, 190 ),
			'status'     => (string) $status,
			'user_agent' => DFLS_Plugin::user_agent(),
			'source'     => substr( sanitize_key( isset( $extra['source'] ) ? (string) $extra['source'] : '' ), 0, 16 ),
			'signals'    => substr( (string) preg_replace( '/[^a-z0-9_:,-]/', '', strtolower( (string) $signals ) ), 0, 190 ),
			'label'      => $label,
		);
		$formats = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' );
		if ( isset( $extra['score'] ) && null !== $extra['score'] && '' !== $extra['score'] ) {
			$row['score'] = max( 0, min( 100, (int) $extra['score'] ) );
			$formats[]    = '%d';
		}
		$wpdb->insert( $wpdb->prefix . 'dfls_log', $row, $formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
		return (int) $wpdb->insert_id;
	}

	/** Delete log rows older than the configured retention window. */
	public function prune() {
		global $wpdb;
		$days = (int) DFLS_Plugin::get( 'log_retention_days', 30 );
		if ( $days < 1 ) {
			return; // 0 = keep forever.
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - ( $days * DAY_IN_SECONDS ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}dfls_log WHERE log_time < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
	}

	/**
	 * Fetch log rows for the admin list.
	 *
	 * @param array $args status, search, paged, per_page.
	 * @return array
	 */
	public function query( $args = array() ) {
		global $wpdb;
		$args     = wp_parse_args(
			$args,
			array(
				'status'   => '',
				'search'   => '',
				'paged'    => 1,
				'per_page' => 25,
			)
		);
		$status   = (string) $args['status'];
		$search   = trim( (string) $args['search'] );
		$like     = '%' . $wpdb->esc_like( $search ) . '%';
		$per_page = max( 1, (int) $args['per_page'] );
		$offset   = ( max( 1, (int) $args['paged'] ) - 1 ) * $per_page;

		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}dfls_log WHERE ( %s = '' OR status = %s ) AND ( %s = '' OR ip LIKE %s OR username LIKE %s ) ORDER BY log_time DESC, id DESC LIMIT %d OFFSET %d",
				$status,
				$status,
				$search,
				$like,
				$like,
				$per_page,
				$offset
			)
		);
	}

	/**
	 * @param array $args status, search.
	 * @return int
	 */
	public function count( $args = array() ) {
		global $wpdb;
		$args   = wp_parse_args(
			$args,
			array(
				'status' => '',
				'search' => '',
			)
		);
		$status = (string) $args['status'];
		$search = trim( (string) $args['search'] );
		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}dfls_log WHERE ( %s = '' OR status = %s ) AND ( %s = '' OR ip LIKE %s OR username LIKE %s )",
				$status,
				$status,
				$search,
				$like,
				$like
			)
		);
	}

	/**
	 * The latest wrong passwords, lockouts and blocks (for the Brain screen).
	 *
	 * @param int $n How many.
	 * @return array
	 */
	public function recent_security( $n = 12 ) {
		global $wpdb;
		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}dfls_log WHERE status IN ('failed','lockout','blocked') ORDER BY id DESC LIMIT %d",
				max( 1, (int) $n )
			)
		);
	}

	/**
	 * Dashboard statistics: one grouped query, memoised for the request.
	 *
	 * @return array
	 */
	public function stats() {
		static $memo = null;
		if ( null !== $memo ) {
			return $memo;
		}
		global $wpdb;
		$now   = strtotime( current_time( 'mysql' ) );
		$day   = gmdate( 'Y-m-d H:i:s', $now - DAY_IN_SECONDS );
		$week  = gmdate( 'Y-m-d H:i:s', $now - WEEK_IN_SECONDS );
		$today = gmdate( 'Y-m-d 00:00:00', $now );

		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; memoised for the request.
			$wpdb->prepare(
				"SELECT status,
					SUM(CASE WHEN log_time >= %s THEN 1 ELSE 0 END) AS c24,
					SUM(CASE WHEN log_time >= %s THEN 1 ELSE 0 END) AS c7d,
					SUM(CASE WHEN log_time >= %s THEN 1 ELSE 0 END) AS ctoday,
					COUNT(*) AS total
				 FROM {$wpdb->prefix}dfls_log GROUP BY status",
				$day,
				$week,
				$today
			),
			OBJECT_K
		);
		$rows  = is_array( $rows ) ? $rows : array();
		$pick  = function ( $status, $col ) use ( $rows ) {
			return isset( $rows[ $status ] ) ? (int) $rows[ $status ]->$col : 0;
		};
		$total = 0;
		foreach ( $rows as $r ) {
			$total += (int) $r->total;
		}

		$top_ips = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$wpdb->prepare(
				"SELECT ip, COUNT(*) AS hits FROM {$wpdb->prefix}dfls_log WHERE status = %s AND log_time >= %s AND ip <> '' GROUP BY ip ORDER BY hits DESC LIMIT 8",
				self::STATUS_FAILED,
				$week
			)
		);
		$last_ok = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$wpdb->prepare( "SELECT log_time, ip, username FROM {$wpdb->prefix}dfls_log WHERE status = %s ORDER BY log_time DESC, id DESC LIMIT 1", self::STATUS_SUCCESS )
		);

		$memo = array(
			'failed_24h'   => $pick( self::STATUS_FAILED, 'c24' ),
			'failed_today' => $pick( self::STATUS_FAILED, 'ctoday' ),
			'failed_7d'    => $pick( self::STATUS_FAILED, 'c7d' ),
			'success_24h'  => $pick( self::STATUS_SUCCESS, 'c24' ),
			'lockouts_24h' => $pick( self::STATUS_LOCKOUT, 'c24' ),
			'lockouts_7d'  => $pick( self::STATUS_LOCKOUT, 'c7d' ),
			'blocked_24h'  => $pick( self::STATUS_BLOCKED, 'c24' ),
			'blocked_7d'   => $pick( self::STATUS_BLOCKED, 'c7d' ),
			'total'        => $total,
			'top_ips'      => is_array( $top_ips ) ? $top_ips : array(),
			'last_success' => $last_ok ? $last_ok : null,
		);
		return $memo;
	}

	/**
	 * Daily failed-login counts for the last N days (for the dashboard chart).
	 *
	 * @param int $days Days.
	 * @return array date => count
	 */
	public function daily_failed( $days = 14 ) {
		global $wpdb;
		$days   = max( 1, (int) $days );
		$now    = strtotime( current_time( 'mysql' ) );
		$cutoff = gmdate( 'Y-m-d 00:00:00', $now - ( ( $days - 1 ) * DAY_IN_SECONDS ) );
		$rows   = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$wpdb->prepare(
				"SELECT DATE(log_time) AS d, COUNT(*) AS c FROM {$wpdb->prefix}dfls_log WHERE status = %s AND log_time >= %s GROUP BY DATE(log_time)",
				self::STATUS_FAILED,
				$cutoff
			),
			OBJECT_K
		);
		$out    = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$date         = gmdate( 'Y-m-d', $now - ( $i * DAY_IN_SECONDS ) );
			$out[ $date ] = isset( $rows[ $date ] ) ? (int) $rows[ $date ]->c : 0;
		}
		return $out;
	}

	/** Empty the log. */
	public function clear_all() {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}dfls_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, fixed statement.
	}

	/**
	 * Every row for the CSV export (newest first, capped).
	 *
	 * @return array
	 */
	public function export_rows() {
		global $wpdb;
		return (array) $wpdb->get_results( "SELECT log_time, status, username, ip, user_agent, score, signals FROM {$wpdb->prefix}dfls_log ORDER BY log_time DESC LIMIT 50000" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, fixed statement.
	}
}
