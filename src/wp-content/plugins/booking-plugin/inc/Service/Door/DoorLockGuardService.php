<?php
/**
 * Doorman Lock Guard Service
 *
 * Evaluates lock/door events and periodic lock status snapshots from snippen-doorman-service,
 * verifies whether a lock is currently covered by an active booking (including buffer and grace
 * periods), deduplicates alerts, and notifies booking administrators.
 *
 * @package SnippenBooking\Service\Door
 */

namespace SnippenBooking\Service\Door;

use SnippenBooking\Api\DoorLockApi;
use SnippenBooking\Database\Repository\DoorLockRepository;
use SnippenBooking\Service\Notification\NotificationManager;

/**
 * Class DoorLockGuardService
 */
class DoorLockGuardService {

	/**
	 * Option enabling/disabling lock status & auto-lock alerts.
	 */
	const OPTION_LOCK_ALERT_ENABLED = 'snippen_doorman_lock_alert_enabled';

	/**
	 * Option storing alert deduplication cooldown in minutes.
	 */
	const OPTION_LOCK_ALERT_COOLDOWN_MINUTES = 'snippen_doorman_lock_alert_cooldown_minutes';

	/**
	 * Default alert cooldown in minutes (360 minutes / 6 hours).
	 */
	const DEFAULT_COOLDOWN_MINUTES = 360;

	/**
	 * Option storing per-lock alert state for deduplication.
	 */
	const OPTION_LOCK_ALERT_STATE = 'snippen_doorman_lock_alert_state';

	/**
	 * Supported lock event types.
	 */
	const EVENT_UNLOCKED_OUTSIDE_BOOKING    = 'unlocked_outside_booking';
	const EVENT_DOOR_OPEN_OUTSIDE_BOOKING   = 'door_open_outside_booking';
	const EVENT_AUTO_LOCKED_OUTSIDE_BOOKING = 'auto_locked_outside_booking';
	const EVENT_AUTO_LOCK_FAILED            = 'auto_lock_failed';
	const EVENT_LOCK_RESOLVED               = 'lock_resolved';

	/**
	 * Check whether lock guard alerting is currently active.
	 *
	 * @return bool
	 */
	public static function is_monitoring_active(): bool {
		return ( 'yes' === get_option( 'snippen_enable_doorman_api', 'no' ) )
			&& ( 'yes' === get_option( self::OPTION_LOCK_ALERT_ENABLED, 'yes' ) );
	}

	/**
	 * Get configured deduplication cooldown in minutes.
	 *
	 * @return int Cooldown in minutes.
	 */
	public static function get_cooldown_minutes(): int {
		$raw = get_option( self::OPTION_LOCK_ALERT_COOLDOWN_MINUTES, self::DEFAULT_COOLDOWN_MINUTES );
		if ( '' === $raw || false === $raw ) {
			return self::DEFAULT_COOLDOWN_MINUTES;
		}
		return max( 0, (int) $raw );
	}

	/**
	 * Get the per-lock alert state map.
	 *
	 * @return array<string,array{event_type:string,last_alert_at:int}>
	 */
	public static function get_alert_state(): array {
		$raw = get_option( self::OPTION_LOCK_ALERT_STATE, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Reset stored lock alert deduplication state.
	 *
	 * @return void
	 */
	public static function reset_alert_state(): void {
		delete_option( self::OPTION_LOCK_ALERT_STATE );
	}

	/**
	 * Determine whether a lock is currently within an active booking window
	 * (including configured buffer before start and grace period after end).
	 *
	 * @param int      $lock_id Door lock ID (0 resolves single-lock setup or checks all locks).
	 * @param int|null $now     Optional Unix timestamp for testing.
	 * @return bool
	 */
	public static function has_active_booking_for_lock( int $lock_id, ?int $now = null ): bool {
		global $wpdb;

		$now            = $now ?? time();
		$buffer_minutes = intval( get_option( 'snippen_doorman_buffer_minutes_before', 30 ) );
		$grace_minutes  = intval( get_option( 'snippen_doorman_grace_minutes_after', 120 ) );
		$buffer_seconds = max( 0, $buffer_minutes ) * MINUTE_IN_SECONDS;
		$grace_seconds  = max( 0, $grace_minutes ) * MINUTE_IN_SECONDS;

		$configured_statuses = get_option( 'snippen_doorman_booking_statuses', 'confirmed' );
		if ( is_array( $configured_statuses ) ) {
			$statuses = $configured_statuses;
		} else {
			$statuses = array_filter( array_map( 'trim', explode( ',', (string) $configured_statuses ) ) );
		}
		if ( empty( $statuses ) ) {
			$statuses = array( 'confirmed' );
		}

		$lock_repo        = new DoorLockRepository();
		$all_active_locks = $lock_repo->find_all();
		if ( $lock_id <= 0 && 1 === count( $all_active_locks ) ) {
			$lock_id = (int) $all_active_locks[0]->id;
		}

		$table_bookings = $wpdb->prefix . 'snippen_bookings';
		$table_bb       = $wpdb->prefix . 'snippen_booking_booking_blocks';
		$table_blocks   = $wpdb->prefix . 'snippen_booking_blocks';
		$table_slots    = $wpdb->prefix . 'snippen_time_slots';
		$table_bbo      = $wpdb->prefix . 'snippen_booking_booking_objects';
		$table_objects  = $wpdb->prefix . 'snippen_booking_objects';

		$status_placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$query_params        = $statuses;

		$lock_filter_sql = '';
		if ( $lock_id > 0 ) {
			if ( count( $all_active_locks ) > 1 ) {
				$lock_filter_sql = " AND (
					b.id IN (
						SELECT bbo.booking_id FROM {$table_bbo} bbo
						INNER JOIN {$table_objects} bo ON bbo.booking_object_id = bo.id
						WHERE bo.door_lock_id = %d AND bo.deleted_at IS NULL
					)
				)";
			} else {
				$lock_filter_sql = " AND (
					b.id IN (
						SELECT bbo.booking_id FROM {$table_bbo} bbo
						INNER JOIN {$table_objects} bo ON bbo.booking_object_id = bo.id
						WHERE bo.door_lock_id = %d AND bo.deleted_at IS NULL
					)
					OR NOT EXISTS (SELECT 1 FROM {$table_bbo} bbo_check WHERE bbo_check.booking_id = b.id)
				)";
			}
			$query_params[] = $lock_id;
		}

		// Filter roughly by date window (+/- 2 days around now) to keep query fast.
		$min_date       = wp_date( 'Y-m-d', $now - ( 2 * DAY_IN_SECONDS ) );
		$max_date       = wp_date( 'Y-m-d', $now + ( 2 * DAY_IN_SECONDS ) );
		$query_params[] = $min_date;
		$query_params[] = $max_date;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$query = $wpdb->prepare(
			"SELECT b.id, b.user_id, b.customer_phone, b.customer_email, b.booking_date, b.status,
			        b.door_code, b.door_code_updated_at, b.modified_at, b.booking_snapshot,
			        COALESCE(MIN(s.start_time), ts.start_time, '00:00:00') as block_start,
			        COALESCE(MAX(s.end_time), ts.end_time, '23:59:59') as block_end
			 FROM {$table_bookings} b
			 LEFT JOIN {$table_bb} bb ON b.id = bb.booking_id
			 LEFT JOIN {$table_blocks} s ON bb.booking_block_id = s.id
			 LEFT JOIN {$table_slots} ts ON b.slot_id = ts.id
			 WHERE b.deleted_at IS NULL AND b.status IN ({$status_placeholders})
			 {$lock_filter_sql}
			 AND b.booking_date BETWEEN %s AND %s
			 GROUP BY b.id
			 ORDER BY b.booking_date ASC, block_start ASC, b.id ASC",
			...$query_params
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$raw_bookings = $wpdb->get_results( $query );
		if ( empty( $raw_bookings ) || ! is_array( $raw_bookings ) ) {
			return false;
		}

		$normalized = array();
		foreach ( $raw_bookings as $b ) {
			$start_time = $b->block_start ?: '00:00:00';
			$end_time   = $b->block_end ?: '23:59:59';

			if ( ! empty( $b->booking_snapshot ) ) {
				$snap = json_decode( $b->booking_snapshot, true );
				if ( is_array( $snap ) ) {
					if ( ! empty( $snap['start_time'] ) ) {
						$start_time = $snap['start_time'];
					}
					if ( ! empty( $snap['end_time'] ) ) {
						$end_time = $snap['end_time'];
					}
				}
			}

			$timestamps = DoorLockApi::parse_booking_timestamps( $b->booking_date, $start_time, $end_time );

			if ( ! empty( $b->user_id ) && (int) $b->user_id > 0 ) {
				$tenant_key = 'user_' . (int) $b->user_id;
			} elseif ( ! empty( $b->customer_phone ) ) {
				$tenant_key = 'phone_' . preg_replace( '/[^0-9]/', '', (string) $b->customer_phone );
			} else {
				$tenant_key = 'email_' . strtolower( trim( (string) $b->customer_email ) );
			}

			$normalized[] = array(
				'id'                   => (int) $b->id,
				'booking_date'         => $b->booking_date,
				'door_code'            => $b->door_code,
				'door_code_updated_at' => $b->door_code_updated_at,
				'modified_at'          => $b->modified_at,
				'tenant_key'           => $tenant_key,
				'real_start'           => $timestamps['start_ts'],
				'real_end'             => $timestamps['end_ts'],
				'booking_objects'      => array(),
				'lock_ids'             => $lock_id > 0 ? array( $lock_id ) : array(),
			);
		}

		$chains = DoorLockApi::build_contiguous_chains( $normalized );
		foreach ( $chains as $chain ) {
			$window_start = $chain['group_start'] - $buffer_seconds;
			$window_end   = $chain['group_end'] + $grace_seconds;
			if ( $now >= $window_start && $now <= $window_end ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Process a single lock/door event from snippen-doorman-service.
	 *
	 * @param array<string,mixed>      $event                Event payload.
	 * @param int|null                 $now                  Optional current Unix timestamp.
	 * @param NotificationManager|null $notification_manager Optional NotificationManager for testing.
	 * @return array{status:string,alert_sent:bool,event_type:string}
	 */
	public static function process_lock_event(
		array $event,
		?int $now = null,
		?NotificationManager $notification_manager = null
	): array {
		$now        = $now ?? time();
		$event_type = sanitize_key( (string) ( $event['event_type'] ?? '' ) );
		$service_id = sanitize_key( (string) ( $event['service_id'] ?? 'default' ) );
		if ( empty( $service_id ) ) {
			$service_id = 'default';
		}

		$raw_lock_id = (string) ( $event['lock_id'] ?? 'default' );
		$lock_id_int = is_numeric( $raw_lock_id ) ? (int) $raw_lock_id : 0;
		$lock_key    = $lock_id_int > 0
			? 'lock_' . $lock_id_int
			: sanitize_key( (string) ( $event['lock_address'] ?? $raw_lock_id ) );
		if ( empty( $lock_key ) ) {
			$lock_key = 'default';
		}

		$state = self::get_alert_state();

		if ( self::EVENT_LOCK_RESOLVED === $event_type ) {
			if ( isset( $state[ $lock_key ] ) ) {
				unset( $state[ $lock_key ] );
				update_option( self::OPTION_LOCK_ALERT_STATE, $state, false );
			}
			return array(
				'status'     => 'resolved',
				'alert_sent' => false,
				'event_type' => $event_type,
			);
		}

		$supported_alerts = array(
			self::EVENT_UNLOCKED_OUTSIDE_BOOKING,
			self::EVENT_DOOR_OPEN_OUTSIDE_BOOKING,
			self::EVENT_AUTO_LOCKED_OUTSIDE_BOOKING,
			self::EVENT_AUTO_LOCK_FAILED,
		);
		if ( ! in_array( $event_type, $supported_alerts, true ) ) {
			return array(
				'status'     => 'unknown_event',
				'alert_sent' => false,
				'event_type' => $event_type,
			);
		}

		if ( ! self::is_monitoring_active() ) {
			return array(
				'status'     => 'inactive',
				'alert_sent' => false,
				'event_type' => $event_type,
			);
		}

		if ( self::has_active_booking_for_lock( $lock_id_int, $now ) ) {
			return array(
				'status'     => 'ignored_active_booking',
				'alert_sent' => false,
				'event_type' => $event_type,
			);
		}

		$cooldown_seconds = self::get_cooldown_minutes() * MINUTE_IN_SECONDS;
		if ( isset( $state[ $lock_key ] ) && is_array( $state[ $lock_key ] ) ) {
			$prev_type = (string) ( $state[ $lock_key ]['event_type'] ?? '' );
			$prev_ts   = (int) ( $state[ $lock_key ]['last_alert_at'] ?? 0 );
			if ( $prev_type === $event_type && $cooldown_seconds > 0 && ( $now - $prev_ts ) < $cooldown_seconds ) {
				return array(
					'status'     => 'deduplicated',
					'alert_sent' => false,
					'event_type' => $event_type,
				);
			}
		}

		$lock_name = sanitize_text_field( (string) ( $event['lock_name'] ?? '' ) );
		if ( empty( $lock_name ) && $lock_id_int > 0 ) {
			$lock_repo = new DoorLockRepository();
			$lock_row  = $lock_repo->find( $lock_id_int );
			if ( $lock_row && ! empty( $lock_row->name ) ) {
				$lock_name = (string) $lock_row->name;
			}
		}
		if ( empty( $lock_name ) ) {
			$lock_name = __( 'Hoveddør', 'snippen-booking' );
		}

		$service_name = sanitize_text_field( (string) ( $event['service_name'] ?? $service_id ) );
		$lock_status  = strtoupper( sanitize_text_field( (string) ( $event['lock_status'] ?? 'UNKNOWN' ) ) );
		$door_status  = strtoupper( sanitize_text_field( (string) ( $event['door_status'] ?? 'UNKNOWN' ) ) );
		$action_taken = sanitize_text_field( (string) ( $event['action_taken'] ?? 'none' ) );
		$occurred_iso = sanitize_text_field( (string) ( $event['occurred_at'] ?? '' ) );
		$occurred_ts  = $occurred_iso ? (int) strtotime( $occurred_iso ) : $now;
		if ( $occurred_ts <= 0 ) {
			$occurred_ts = $now;
		}

		$manager = $notification_manager ?: new NotificationManager();
		$sent    = $manager->send_doorman_lock_alert(
			array(
				'service_id'   => $service_id,
				'service_name' => $service_name,
				'lock_id'      => $raw_lock_id,
				'lock_name'    => $lock_name,
				'event_type'   => $event_type,
				'lock_status'  => $lock_status,
				'door_status'  => $door_status,
				'action_taken' => $action_taken,
				'occurred_at'  => wp_date( 'Y-m-d H:i:s', $occurred_ts ),
				'details'      => sanitize_text_field( (string) ( $event['details'] ?? '' ) ),
			)
		);

		if ( $sent ) {
			$state[ $lock_key ] = array(
				'event_type'    => $event_type,
				'last_alert_at' => $now,
			);
			update_option( self::OPTION_LOCK_ALERT_STATE, $state, false );
		}

		return array(
			'status'     => $sent ? 'alert_sent' : 'alert_failed',
			'alert_sent' => $sent,
			'event_type' => $event_type,
		);
	}

	/**
	 * Evaluate the locks array from a periodic POST /door/status payload.
	 *
	 * @param string                   $service_id           Service ID.
	 * @param array<int,mixed>         $locks                Locks array from status payload.
	 * @param int|null                 $now                  Optional current Unix timestamp.
	 * @param NotificationManager|null $notification_manager Optional NotificationManager for testing.
	 * @return array<int,array{status:string,alert_sent:bool,event_type:string}>
	 */
	public static function evaluate_status_locks(
		string $service_id,
		array $locks,
		?int $now = null,
		?NotificationManager $notification_manager = null
	): array {
		$results = array();
		if ( ! self::is_monitoring_active() ) {
			return $results;
		}

		foreach ( $locks as $lock ) {
			if ( ! is_array( $lock ) ) {
				continue;
			}
			$lock_status = strtoupper( (string) ( $lock['lock_status'] ?? 'UNKNOWN' ) );
			$door_status = strtoupper( (string) ( $lock['door_status'] ?? 'UNKNOWN' ) );

			if ( 'OPEN' === $door_status ) {
				$event_type = self::EVENT_DOOR_OPEN_OUTSIDE_BOOKING;
			} elseif ( 'UNLOCKED' === $lock_status ) {
				$event_type = self::EVENT_UNLOCKED_OUTSIDE_BOOKING;
			} elseif ( 'LOCKED' === $lock_status ) {
				$event_type = self::EVENT_LOCK_RESOLVED;
			} else {
				continue;
			}

			$results[] = self::process_lock_event(
				array(
					'service_id'   => $service_id,
					'lock_id'      => $lock['lock_id'] ?? 'default',
					'lock_address' => $lock['address'] ?? '',
					'lock_name'    => $lock['name'] ?? '',
					'event_type'   => $event_type,
					'lock_status'  => $lock_status,
					'door_status'  => $door_status,
					'action_taken' => 'none',
					'occurred_at'  => $lock['last_seen'] ?? '',
				),
				$now,
				$notification_manager
			);
		}

		return $results;
	}
}
