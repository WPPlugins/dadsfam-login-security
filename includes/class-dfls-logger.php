<?php
/**
 * Login activity logging, querying, stats and pruning.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

class DFLS_Logger {

	const STATUS_FAILED  = 'failed';
	const STATUS_SUCCESS = 'success';
	const STATUS_LOCKOUT = 'lockout';
	const STATUS_BLOCKED = 'blocked';

	private function table() {
		global $wpdb;
		return $wpdb->prefix . 'dfls_log';
	}

	/**
	 * Record a login event.
	 *
	 * @param string $status   one of the STATUS_* constants.
	 * @param string $username attempted username (may be empty).
	 * @param string $ip       optional; auto-detected when omitted.
	 */
	public function log( $status, $username = '', $ip = null ) {
		global $wpdb;

		if ( null === $ip ) {
			$ip = DFLS_Plugin::get_ip();
		}

		$wpdb->insert(
			$this->table(),
			array(
				'log_time'   => current_time( 'mysql' ),
				'ip'         => $ip,
				'username'   => mb_substr( (string) $username, 0, 190 ),
				'status'     => $status,
				'user_agent' => DFLS_Plugin::user_agent(),
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Delete log rows older than the configured retention window.
	 */
	public function prune() {
		global $wpdb;
		$days = (int) DFLS_Plugin::get( 'log_retention_days', 30 );
		if ( $days < 1 ) {
			return; // 0 = keep forever.
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - ( $days * DAY_IN_SECONDS ) );
		$wpdb->query(
			$wpdb->prepare( "DELETE FROM {$this->table()} WHERE log_time < %s", $cutoff ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed string; all values are prepared.
		);
	}

	/**
	 * Fetch log rows for the admin list.
	 *
	 * @param array $args status, search, paged, per_page
	 * @return array
	 */
	public function query( $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'status'   => '',
				'search'   => '',
				'paged'    => 1,
				'per_page' => 25,
			)
		);

		list( $where, $params ) = $this->build_where( $args['status'], $args['search'] );

		$per_page = max( 1, (int) $args['per_page'] );
		$offset   = ( max( 1, (int) $args['paged'] ) - 1 ) * $per_page;

		$sql      = "SELECT * FROM {$this->table()} {$where} ORDER BY log_time DESC, id DESC LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed string; all values are prepared.
		$params[] = $per_page;
		$params[] = $offset;

		return $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is a literal built above with placeholders only.
	}

	public function count( $args = array() ) {
		global $wpdb;
		$args = wp_parse_args( $args, array( 'status' => '', 'search' => '' ) );
		list( $where, $params ) = $this->build_where( $args['status'], $args['search'] );
		$sql = "SELECT COUNT(*) FROM {$this->table()} {$where}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed string; all values are prepared.
		if ( $params ) {
			return (int) $wpdb->get_var( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is a literal built above with placeholders only.
		}
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no user input in this branch; $where is empty.
	}

	private function build_where( $status, $search ) {
		$clauses = array();
		$params  = array();

		if ( '' !== $status ) {
			$clauses[] = 'status = %s';
			$params[]  = $status;
		}
		if ( '' !== trim( (string) $search ) ) {
			$like      = '%' . $GLOBALS['wpdb']->esc_like( trim( $search ) ) . '%';
			$clauses[] = '( ip LIKE %s OR username LIKE %s )';
			$params[]  = $like;
			$params[]  = $like;
		}

		$where = $clauses ? ( 'WHERE ' . implode( ' AND ', $clauses ) ) : '';
		return array( $where, $params );
	}

	/**
	 * Dashboard statistics. One grouped query instead of five, and the result
	 * is memoised for the request (the dashboard asks several times).
	 *
	 * @return array
	 */
	public function stats() {
		static $memo = null;
		if ( null !== $memo ) {
			return $memo;
		}
		global $wpdb;
		$t   = $this->table();
		$now = strtotime( current_time( 'mysql' ) );

		$day   = gmdate( 'Y-m-d H:i:s', $now - DAY_IN_SECONDS );
		$week  = gmdate( 'Y-m-d H:i:s', $now - WEEK_IN_SECONDS );
		$today = gmdate( 'Y-m-d 00:00:00', $now );

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT status,
					SUM(log_time >= %s) AS c24,
					SUM(log_time >= %s) AS c7d,
					SUM(log_time >= %s) AS ctoday,
					COUNT(*) AS total
				 FROM {$t} GROUP BY status", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed string; all values are prepared.
				$day,
				$week,
				$today
			),
			OBJECT_K
		);
		$rows = is_array( $rows ) ? $rows : array();

		$pick = function ( $status, $col ) use ( $rows ) {
			return isset( $rows[ $status ] ) ? (int) $rows[ $status ]->$col : 0;
		};

		$total = 0;
		foreach ( $rows as $r ) {
			$total += (int) $r->total;
		}

		$top_ips = $wpdb->get_results( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT ip, COUNT(*) AS hits FROM {$t} WHERE status=%s AND log_time>=%s AND ip<>'' GROUP BY ip ORDER BY hits DESC LIMIT 8", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed string; all values are prepared.
				self::STATUS_FAILED,
				$week
			)
		);

		$last_ok = $wpdb->get_row( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT log_time, ip, username FROM {$t} WHERE status=%s ORDER BY log_time DESC, id DESC LIMIT 1", self::STATUS_SUCCESS ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed string; all values are prepared.
		);

		$memo = array(
			'failed_24h'    => $pick( self::STATUS_FAILED, 'c24' ),
			'failed_today'  => $pick( self::STATUS_FAILED, 'ctoday' ),
			'failed_7d'     => $pick( self::STATUS_FAILED, 'c7d' ),
			'success_24h'   => $pick( self::STATUS_SUCCESS, 'c24' ),
			'lockouts_24h'  => $pick( self::STATUS_LOCKOUT, 'c24' ),
			'lockouts_7d'   => $pick( self::STATUS_LOCKOUT, 'c7d' ),
			'blocked_24h'   => $pick( self::STATUS_BLOCKED, 'c24' ),
			'blocked_7d'    => $pick( self::STATUS_BLOCKED, 'c7d' ),
			'total'         => $total,
			'top_ips'       => is_array( $top_ips ) ? $top_ips : array(),
			'last_success'  => $last_ok ? $last_ok : null,
		);
		return $memo;
	}

	/**
	 * Daily failed-login counts for the last N days (for the dashboard chart).
	 *
	 * @param int $days
	 * @return array date => count
	 */
	public function daily_failed( $days = 14 ) {
		global $wpdb;
		$days   = max( 1, (int) $days );
		$cutoff = gmdate( 'Y-m-d 00:00:00', strtotime( current_time( 'mysql' ) ) - ( ( $days - 1 ) * DAY_IN_SECONDS ) );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(log_time) AS d, COUNT(*) AS c FROM {$this->table()} WHERE status=%s AND log_time>=%s GROUP BY DATE(log_time)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix plus a fixed string; all values are prepared.
				self::STATUS_FAILED,
				$cutoff
			),
			OBJECT_K
		);

		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$date         = gmdate( 'Y-m-d', strtotime( current_time( 'mysql' ) ) - ( $i * DAY_IN_SECONDS ) );
			$out[ $date ] = isset( $rows[ $date ] ) ? (int) $rows[ $date ]->c : 0;
		}
		return $out;
	}

	public function clear_all() {
		global $wpdb;
		$wpdb->query( "TRUNCATE TABLE {$this->table()}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table name is $wpdb->prefix plus a fixed string; no values.
	}
}
