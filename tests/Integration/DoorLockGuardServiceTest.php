<?php
/**
 * Integration tests for DoorLockGuardService and POST /wp-json/snippen/v1/door/events.
 *
 * @package SnippenBooking\Tests\Integration
 */

namespace SnippenBooking\Tests\Integration;

use SnippenBooking\Api\DoorLockApi;
use SnippenBooking\Helper\Capabilities;
use SnippenBooking\Service\Door\DoorLockGuardService;
use SnippenBooking\Service\Notification\EmailProvider;
use SnippenBooking\Service\Notification\NotificationManager;
use SnippenBooking\Service\Notification\SmsProviderInterface;
use SnippenBooking\Tests\TestCase;

/**
 * Class DoorLockGuardServiceTest
 */
class DoorLockGuardServiceTest extends TestCase {

	/**
	 * Captured wp_mail calls.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $sent_emails = array();

	/**
	 * Captured SMS calls.
	 *
	 * @var array<int,array{to:string,message:string}>
	 */
	private array $sent_sms = array();

	/**
	 * Admin user ID created for tests.
	 *
	 * @var int
	 */
	private int $admin_id = 0;

	public function setUp(): void {
		parent::setUp();
		$this->sent_emails = array();
		$this->sent_sms    = array();

		add_filter(
			'pre_wp_mail',
			function ( $null, $atts ) {
				$this->sent_emails[] = $atts;
				return true;
			},
			10,
			2
		);

		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}

		$user_id = wp_insert_user(
			array(
				'user_login' => 'lock_guard_admin_' . wp_generate_password( 6, false ),
				'user_pass'  => 'password',
				'user_email' => 'lock-guard-admin@example.com',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $user_id );
		$this->admin_id = $user_id;
		$user           = get_user_by( 'id', $user_id );
		if ( $user ) {
			$user->add_cap( Capabilities::MANAGE_BOOKINGS );
		}
		update_user_meta( $user_id, 'snippen_phone', '+4799887766' );

		update_option( 'snippen_enable_doorman_api', 'yes' );
		update_option( DoorLockGuardService::OPTION_LOCK_ALERT_ENABLED, 'yes' );
		update_option( DoorLockGuardService::OPTION_LOCK_ALERT_COOLDOWN_MINUTES, 360 );
		update_option( 'snippen_email_doorman_lock_alert_enabled', 'yes' );
		update_option( 'snippen_sms_doorman_lock_alert_enabled', 'yes' );
		update_option( 'snippen_disable_all_emails', 'no' );
		update_option( 'snippen_doorman_buffer_minutes_before', 30 );
		update_option( 'snippen_doorman_grace_minutes_after', 120 );
		update_option( 'snippen_doorman_booking_statuses', 'confirmed' );
		DoorLockGuardService::reset_alert_state();
	}

	public function tearDown(): void {
		DoorLockGuardService::reset_alert_state();
		if ( $this->admin_id > 0 ) {
			wp_delete_user( $this->admin_id );
		}
		parent::tearDown();
	}

	/**
	 * Build a NotificationManager with a fake SMS provider capturing sent messages.
	 *
	 * @return NotificationManager
	 */
	private function create_notification_manager(): NotificationManager {
		$sent_sms_ref = &$this->sent_sms;
		$fake_sms     = new class( $sent_sms_ref ) implements SmsProviderInterface {
			/** @var array */
			private $log;

			public function __construct( &$log ) {
				$this->log = &$log;
			}

			public function get_id(): string {
				return 'fake_sms';
			}

			public function get_name(): string {
				return 'Fake SMS';
			}

			public function send_sms( string $phone, string $message ): bool {
				$this->log[] = array(
					'to'      => $phone,
					'message' => $message,
				);
				return true;
			}

			public function is_configured(): bool {
				return true;
			}

			public function get_settings_schema(): array {
				return array();
			}
		};

		$manager = $this->getMockBuilder( NotificationManager::class )
			->onlyMethods( array( 'get_provider' ) )
			->getMock();

		$email_provider = new EmailProvider();
		$manager->method( 'get_provider' )->willReturnCallback(
			function ( string $type ) use ( $email_provider, $fake_sms ) {
				if ( 'email' === $type ) {
					return $email_provider;
				}
				if ( 'sms' === $type ) {
					return $fake_sms;
				}
				return null;
			}
		);

		return $manager;
	}

	public function test_auto_locked_event_sends_email_and_sms_outside_booking(): void {
		$manager = $this->create_notification_manager();
		$now     = time();

		$res = DoorLockGuardService::process_lock_event(
			array(
				'service_id'   => 'node_1',
				'service_name' => 'Hovedinngang',
				'lock_id'      => '1',
				'lock_name'    => 'Hoveddør',
				'event_type'   => DoorLockGuardService::EVENT_AUTO_LOCKED_OUTSIDE_BOOKING,
				'lock_status'  => 'LOCKED',
				'door_status'  => 'CLOSED',
				'action_taken' => 'auto_locked',
			),
			$now,
			$manager
		);

		$this->assertSame( 'alert_sent', $res['status'] );
		$this->assertTrue( $res['alert_sent'] );
		$this->assertCount( 1, $this->sent_emails );
		$this->assertCount( 1, $this->sent_sms );
		$this->assertSame( '+4799887766', $this->sent_sms[0]['to'] );
		$this->assertStringContainsString( 'Hoveddør', $this->sent_sms[0]['message'] );
	}

	public function test_event_ignored_when_active_booking_or_grace_covers_now(): void {
		global $wpdb;

		$now          = time();
		$booking_date = wp_date( 'Y-m-d', $now );
		$start_time   = wp_date( 'H:i:s', $now - 3600 );
		$end_time     = wp_date( 'H:i:s', $now - 1800 ); // Ended 30m ago, still inside 120m grace!

		$wpdb->insert(
			$wpdb->prefix . 'snippen_door_locks',
			array(
				'id'          => 91,
				'name'        => 'Testlås 91',
				'created_at'  => current_time( 'mysql' ),
				'modified_at' => current_time( 'mysql' ),
			)
		);
		$wpdb->insert(
			$wpdb->prefix . 'snippen_booking_objects',
			array(
				'id'           => 91,
				'name'         => 'Peisestuen',
				'door_lock_id' => 91,
				'created_at'   => current_time( 'mysql' ),
				'modified_at'  => current_time( 'mysql' ),
			)
		);
		$wpdb->insert(
			$wpdb->prefix . 'snippen_bookings',
			array(
				'id'               => 9101,
				'booking_date'     => $booking_date,
				'status'           => 'confirmed',
				'customer_email'   => 'guest@example.com',
				'booking_snapshot' => wp_json_encode(
					array(
						'start_time' => $start_time,
						'end_time'   => $end_time,
					)
				),
				'created_at'       => current_time( 'mysql' ),
				'modified_at'      => current_time( 'mysql' ),
			)
		);
		$wpdb->insert(
			$wpdb->prefix . 'snippen_booking_booking_objects',
			array(
				'booking_id'        => 9101,
				'booking_object_id' => 91,
				'created_at'        => current_time( 'mysql' ),
				'modified_at'       => current_time( 'mysql' ),
			)
		);

		$manager = $this->create_notification_manager();
		$res     = DoorLockGuardService::process_lock_event(
			array(
				'lock_id'    => '91',
				'lock_name'  => 'Testlås 91',
				'event_type' => DoorLockGuardService::EVENT_UNLOCKED_OUTSIDE_BOOKING,
			),
			$now,
			$manager
		);

		$this->assertSame( 'ignored_active_booking', $res['status'] );
		$this->assertFalse( $res['alert_sent'] );
		$this->assertCount( 0, $this->sent_emails );
		$this->assertCount( 0, $this->sent_sms );
	}

	public function test_deduplication_and_resolution_reset(): void {
		$manager = $this->create_notification_manager();
		$now     = time();

		$event = array(
			'lock_id'     => '55',
			'lock_name'   => 'Boddør',
			'event_type'  => DoorLockGuardService::EVENT_DOOR_OPEN_OUTSIDE_BOOKING,
			'lock_status' => 'UNLOCKED',
			'door_status' => 'OPEN',
		);

		$first = DoorLockGuardService::process_lock_event( $event, $now, $manager );
		$this->assertSame( 'alert_sent', $first['status'] );

		// Same event 30 minutes later is deduplicated
		$second = DoorLockGuardService::process_lock_event( $event, $now + 1800, $manager );
		$this->assertSame( 'deduplicated', $second['status'] );
		$this->assertCount( 1, $this->sent_emails );

		// Resolved resets state
		$resolved = DoorLockGuardService::process_lock_event(
			array(
				'lock_id'    => '55',
				'event_type' => DoorLockGuardService::EVENT_LOCK_RESOLVED,
			),
			$now + 2000,
			$manager
		);
		$this->assertSame( 'resolved', $resolved['status'] );

		// Subsequent incident alerts again
		$third = DoorLockGuardService::process_lock_event( $event, $now + 2400, $manager );
		$this->assertSame( 'alert_sent', $third['status'] );
		$this->assertCount( 2, $this->sent_emails );
	}

	public function test_rest_events_endpoint_requires_event_type_and_processes_event(): void {
		$bad_req = new \WP_REST_Request( 'POST', '/snippen/v1/door/events' );
		$bad_req->set_header( 'Content-Type', 'application/json' );
		$bad_req->set_body( wp_json_encode( array( 'lock_id' => '1' ) ) );
		$bad_res = DoorLockApi::receive_lock_event( $bad_req );
		$this->assertInstanceOf( \WP_Error::class, $bad_res );

		$ok_req = new \WP_REST_Request( 'POST', '/snippen/v1/door/events' );
		$ok_req->set_header( 'Content-Type', 'application/json' );
		$ok_req->set_body(
			wp_json_encode(
				array(
					'service_id'   => 'pi_1',
					'lock_id'      => '1',
					'lock_name'    => 'Hoveddør',
					'event_type'   => DoorLockGuardService::EVENT_UNLOCKED_OUTSIDE_BOOKING,
					'lock_status'  => 'UNLOCKED',
					'door_status'  => 'CLOSED',
					'action_taken' => 'none',
				)
			)
		);
		$ok_res = DoorLockApi::receive_lock_event( $ok_req );
		$this->assertInstanceOf( \WP_REST_Response::class, $ok_res );
		$data = $ok_res->get_data();
		$this->assertTrue( $data['success'] );
		$this->assertSame( 'alert_sent', $data['status'] );
	}
}
