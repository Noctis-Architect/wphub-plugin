<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom analytics tables use fixed internal wphs_* names from WPHS_Schema::table(), never user input.

/**
 * Analytics history stored on this site ("On this site" mode) once the owner moves to the console.
 *
 * Switching storage never deletes anything. The owner chooses whether the earlier reports stay
 * here only, or are also uploaded to the console as per-day summaries (raw visits are not kept
 * locally, so summaries are all there is to send). Uploads run in the background in small batches.
 */
final class WPHS_History {

	const OPTION              = 'wphs_history';
	const HOOK                = 'wphs_history_upload';
	const DAYS_PER_BATCH      = 14;
	const MAX_BATCHES_PER_RUN = 4;

	/** Per-day caps on breakdown rows, so each day stays well inside the console limit. */
	const ROW_CAPS = array(
		'path'     => 150,
		'channel'  => 30,
		'referrer' => 50,
		'device'   => 15,
		'browser'  => 30,
		'country'  => 60,
	);

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( WPHS_Cloud::CRON, array( __CLASS__, 'run' ) );
	}

	/**
	 * Days of reports kept on this site.
	 *
	 * @return array{days:int,first:string,last:string}
	 */
	public static function summary() {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS days, MIN(day) AS first, MAX(day) AS last FROM %i', WPHS_Schema::table( 'totals' ) ) );

		return array(
			'days'  => $row ? (int) $row->days : 0,
			'first' => $row && $row->first ? (string) $row->first : '',
			'last'  => $row && $row->last ? (string) $row->last : '',
		);
	}

	public static function has_local_data() {
		return self::summary()['days'] > 0;
	}

	/**
	 * Status: kept, queued, sending, done, failed or unsupported. Null when the owner never chose.
	 */
	public static function state() {
		$state = get_option( self::OPTION, array() );

		return is_array( $state ) && ! empty( $state['status'] ) ? $state : null;
	}

	/**
	 * The owner moved to the console and wants the earlier reports to stay on this site only.
	 */
	public static function keep() {
		update_option(
			self::OPTION,
			array(
				'status' => 'kept',
				'at'     => time(),
			),
			false
		);
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Queues every stored day for upload; the first batch starts within a few seconds.
	 */
	public static function start() {
		global $wpdb;

		$until = current_time( 'Y-m-d' );
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE day <= %s', WPHS_Schema::table( 'totals' ), $until ) );

		update_option(
			self::OPTION,
			array(
				'status'  => $total > 0 ? 'queued' : 'done',
				'at'      => time(),
				'until'   => $until,
				'cursor'  => '',
				'total'   => $total,
				'sent'    => 0,
				'error'   => '',
				'retries' => 0,
				'done_at' => $total > 0 ? 0 : time(),
			),
			false
		);

		wp_clear_scheduled_hook( self::HOOK );

		if ( $total > 0 ) {
			wp_schedule_single_event( time() + 5, self::HOOK );
		}
	}

	public static function forget() {
		delete_option( self::OPTION );
		wp_clear_scheduled_hook( self::HOOK );
	}

	public static function is_sending( $state = null ) {
		$state = null === $state ? self::state() : $state;

		return $state && in_array( $state['status'], array( 'queued', 'sending' ), true );
	}

	/**
	 * Sends the next batches. Safe to call often: it does nothing unless an upload is pending.
	 */
	public static function run() {
		$state = self::state();

		if ( ! self::is_sending( $state ) || ! WPHS_Cloud::has_token() ) {
			return;
		}

		for ( $i = 0; $i < self::MAX_BATCHES_PER_RUN; $i++ ) {
			$days = self::next_days( (string) $state['cursor'], (string) $state['until'] );

			if ( ! $days ) {
				$state['status']  = 'done';
				$state['done_at'] = time();
				$state['error']   = '';
				break;
			}

			$payload = array(
				'schema'         => 1,
				'import_id'      => wp_generate_uuid4(),
				'site'           => home_url( '/' ),
				'plugin_version' => WPHS_VERSION,
				'timezone'       => wp_timezone_string(),
				'days'           => self::build_days( $days ),
			);

			$result = WPHS_Cloud::signed_post( 'api/v1/analytics/import', $payload, 30 );

			if ( ! $result['ok'] ) {
				$http           = (int) $result['http'];
				$state['error'] = (string) $result['message'];

				if ( 404 === $http || 405 === $http ) {
					// The console does not accept history yet; nothing will change by retrying now.
					$state['status'] = 'unsupported';
				} elseif ( 401 === $http || 403 === $http || ++$state['retries'] >= 20 ) {
					$state['status'] = 'failed';
				} else {
					$state['status'] = 'sending'; // Network error or busy console: the five-minute sync retries.
				}

				break;
			}

			$state['status']  = 'sending';
			$state['cursor']  = end( $days );
			$state['sent']    = min( (int) $state['total'], (int) $state['sent'] + count( $days ) );
			$state['error']   = '';
			$state['retries'] = 0;
		}

		update_option( self::OPTION, $state, false );

		if ( self::is_sending( $state ) && '' === $state['error'] ) {
			// More to send and the console is answering: continue soon instead of waiting for the next sync.
			wp_schedule_single_event( time() + 15, self::HOOK );
		}
	}

	private static function next_days( $cursor, $until ) {
		global $wpdb;

		return array_map(
			'strval',
			(array) $wpdb->get_col(
				$wpdb->prepare(
					'SELECT day FROM %i WHERE day > %s AND day <= %s ORDER BY day ASC LIMIT %d',
					WPHS_Schema::table( 'totals' ),
					'' === $cursor ? '1970-01-01' : $cursor,
					$until,
					self::DAYS_PER_BATCH
				)
			)
		);
	}

	/**
	 * Per-day summaries in the console import format.
	 *
	 * @param string[] $days Days in ascending order.
	 */
	private static function build_days( array $days ) {
		global $wpdb;

		$first = reset( $days );
		$last  = end( $days );
		$out   = array();

		foreach ( $days as $day ) {
			$out[ $day ] = array(
				'day'    => $day,
				'totals' => array(),
				'rows'   => array(),
			);
		}

		$graded = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT day, grade, pageviews, visitors, sessions, bounces, engaged FROM %i WHERE day BETWEEN %s AND %s',
				WPHS_Schema::table( 'totals_grade' ),
				$first,
				$last
			)
		);

		foreach ( (array) $graded as $row ) {
			if ( isset( $out[ $row->day ] ) ) {
				$out[ $row->day ]['totals'][] = self::total_row( $row, (string) $row->grade );
			}
		}

		// Days recorded before visit quality was tracked only have the plain total.
		$plain = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT day, pageviews, visitors, sessions, bounces, engaged FROM %i WHERE day BETWEEN %s AND %s',
				WPHS_Schema::table( 'totals' ),
				$first,
				$last
			)
		);

		foreach ( (array) $plain as $row ) {
			if ( isset( $out[ $row->day ] ) && ! $out[ $row->day ]['totals'] ) {
				$out[ $row->day ]['totals'][] = self::total_row( $row, '' );
			}
		}

		$columns = array(
			'path'     => 'p.path',
			'channel'  => 'm.channel',
			'referrer' => 'm.referrer_host',
			'device'   => 'm.device',
			'browser'  => 'm.browser',
			'country'  => 'm.country',
		);

		foreach ( $columns as $dim => $column ) {
			// $column comes from the fixed list above.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT d.day, m.grade, {$column} AS value, MAX(p.title) AS title, SUM(d.pageviews) AS pageviews, SUM(d.visitors) AS visitors
					FROM %i d INNER JOIN %i m ON m.id = d.dim_id LEFT JOIN %i p ON p.id = m.page_id
					WHERE d.day BETWEEN %s AND %s
					GROUP BY d.day, m.grade, {$column}
					ORDER BY d.day ASC, pageviews DESC",
					WPHS_Schema::table( 'daily' ),
					WPHS_Schema::table( 'dims' ),
					WPHS_Schema::table( 'pages' ),
					$first,
					$last
				)
			);

			$taken = array();

			foreach ( (array) $rows as $row ) {
				$value = (string) $row->value;

				if ( ! isset( $out[ $row->day ] ) || ( '' === $value && 'path' !== $dim ) ) {
					continue;
				}

				$taken[ $row->day ] = isset( $taken[ $row->day ] ) ? $taken[ $row->day ] + 1 : 1;

				if ( $taken[ $row->day ] > self::ROW_CAPS[ $dim ] ) {
					continue;
				}

				$item = array(
					'grade'     => (string) $row->grade,
					'dim'       => $dim,
					'value'     => '' === $value ? '/' : $value,
					'pageviews' => (int) $row->pageviews,
					'visitors'  => (int) $row->visitors,
				);

				if ( 'path' === $dim && '' !== (string) $row->title ) {
					$item['title'] = (string) $row->title;
				}

				$out[ $row->day ]['rows'][] = $item;
			}
		}

		return array_values( $out );
	}

	private static function total_row( $row, $grade ) {
		return array(
			'grade'     => $grade,
			'pageviews' => (int) $row->pageviews,
			'visitors'  => (int) $row->visitors,
			'sessions'  => (int) $row->sessions,
			'bounces'   => max( 0, (int) $row->bounces ),
			'engaged'   => (int) $row->engaged,
		);
	}
}
