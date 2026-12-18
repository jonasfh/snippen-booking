<?php
/**
 * Unit Tests for PlaceholderRegistry
 *
 * @package SnippenBooking\Tests\Unit
 */

namespace SnippenBooking\Tests\Unit;

use SnippenBooking\Tests\TestCase;
use SnippenBooking\Service\Notification\PlaceholderRegistry;
use SnippenBooking\Service\Notification\Exception\UnknownPlaceholderException;
use SnippenBooking\Service\Notification\Exception\DisallowedPlaceholderException;
use SnippenBooking\Service\Notification\Exception\MissingPlaceholderValueException;

/**
 * Class PlaceholderRegistryTest
 */
class PlaceholderRegistryTest extends TestCase {

	/**
	 * Does not require database
	 */
	protected $requires_db = false;

	/**
	 * Registry instance
	 *
	 * @var PlaceholderRegistry
	 */
	private $registry;

	/**
	 * Set up test environment
	 */
	public function setUp(): void {
		parent::setUp();
		$this->registry = new PlaceholderRegistry();
	}

	/**
	 * Test that all standard placeholders are registered
	 */
	public function test_all_standard_placeholders_registered() {
		$placeholders = $this->registry->get_registered_placeholders();

		$this->assertCount( 44, $placeholders );

		$expected_keys = array(
			'user_name',
			'user_email',
			'user_phone',
			'confirmation_code',
			'booking_objects',
			'booking_date',
			'booking_time',
			'booking_description',
			'booking_url',
			'booking_price',
			'days_until_booking',
			'bank_account',
			'vipps_number',
			'payment_instructions',
			'door_code',
			'door_code_valid_from',
			'door_code_valid_to',
			'door_code_validity_period',
			'reset_link',
			'booking_type',
			'rejection_reason',
			'payment_method',
			'incoming_message',
			'message_body',
			'sender_phone',
			'inbox_url',
			'booking_id',
			'last_poll_time',
			'seconds_since_poll',
			'minutes_since_poll',
			'tolerance_seconds',
			'settings_url',
			'service_name',
			'service_id',
			'last_seen_time',
			'minutes_since_seen',
			'tolerance_minutes',
			'status_url',
			'lock_name',
			'event_summary',
			'lock_status',
			'door_status',
			'action_taken',
			'occurred_at',
		);

		foreach ( $expected_keys as $key ) {
			$this->assertArrayHasKey( $key, $placeholders );
			$this->assertNotEmpty( $placeholders[ $key ]['label'] );
			$this->assertNotEmpty( $placeholders[ $key ]['connected_to'] );
		}
	}

	/**
	 * Test filtering placeholders by connected_to context
	 */
	public function test_get_placeholders_for_context() {
		$user_act_ph = $this->registry->get_placeholders_for_context( 'user_activation' );
		$this->assertArrayHasKey( 'user_name', $user_act_ph );
		$this->assertArrayHasKey( 'confirmation_code', $user_act_ph );
		$this->assertArrayNotHasKey( 'reset_link', $user_act_ph );

		$pass_reset_ph = $this->registry->get_placeholders_for_context( 'password_reset' );
		$this->assertArrayHasKey( 'user_name', $pass_reset_ph );
		$this->assertArrayHasKey( 'reset_link', $pass_reset_ph );
		$this->assertArrayNotHasKey( 'confirmation_code', $pass_reset_ph );
	}

	/**
	 * Test extracting placeholders from template string
	 */
	public function test_extract_placeholders() {
		$text      = 'Hello {{user_name}}, date is {{booking_date}} and total is {{booking_price}}';
		$extracted = $this->registry->extract_placeholders( $text );

		$this->assertEquals( array( 'user_name', 'booking_date', 'booking_price' ), $extracted );
	}

	/**
	 * Test validating template strings
	 */
	public function test_validate_template() {
		$valid_text = 'Hello {{user_name}}, code is {{confirmation_code}}';
		$errors     = $this->registry->validate_template( $valid_text, 'user_activation' );
		$this->assertEmpty( $errors );

		$unknown_text = 'Hello {{unknown_token}}';
		$errors       = $this->registry->validate_template( $unknown_text, 'user_activation' );
		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( 'Ukjent placeholder', $errors[0] );

		$disallowed_text = 'Reset password link {{reset_link}}';
		$errors          = $this->registry->validate_template( $disallowed_text, 'user_activation' );
		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( 'ikke tillatt', $errors[0] );
	}

	/**
	 * Test validating template strings with hyphenated context names
	 */
	public function test_validate_template_hyphenated_context() {
		$booking_conf_text = 'Hello {{user_name}}, booking for {{booking_objects}} on {{booking_date}}. Total: {{booking_price}} kr. {{payment_instructions}} {{booking_url}}';
		$errors_hyphen     = $this->registry->validate_template( $booking_conf_text, 'booking-confirmation' );
		$this->assertEmpty( $errors_hyphen );

		$errors_underscore = $this->registry->validate_template( $booking_conf_text, 'booking_confirmation' );
		$this->assertEmpty( $errors_underscore );
	}

	/**
	 * Test resolving values from flat array context
	 */
	public function test_resolve_flat_context() {
		$context = array(
			'user_name'    => 'Alice',
			'booking_date' => '2026-10-15',
		);

		$res = $this->registry->resolve( 'user_name', 'booking_confirmation', $context );
		$this->assertEquals( 'Alice', $res );

		$res_date = $this->registry->resolve( 'booking_date', 'booking_confirmation', $context );
		$this->assertEquals( '2026-10-15', $res_date );
	}

	/**
	 * Test resolving values from nested object/array context
	 */
	public function test_resolve_nested_context() {
		$context = array(
			'user'    => array(
				'display_name' => 'Bob Builder',
			),
			'booking' => array(
				'date' => '2026-12-01',
			),
		);

		$res_name = $this->registry->resolve( 'user_name', 'booking_confirmation', $context );
		$this->assertEquals( 'Bob Builder', $res_name );

		$res_date = $this->registry->resolve( 'booking_date', 'booking_confirmation', $context );
		$this->assertEquals( '2026-12-01', $res_date );
	}

	/**
	 * Test exception when resolving missing value in strict mode
	 */
	public function test_strict_render_missing_value_throws_exception() {
		$this->expectException( MissingPlaceholderValueException::class );

		$text    = 'Hello {{user_name}}';
		$context = array(); // user_name missing

		$this->registry->render_template( $text, 'user_activation', $context, true );
	}

	/**
	 * Test validating template strings for booking-confirmed and payment-received contexts
	 */
	public function test_validate_template_booking_confirmed_and_payment_received_contexts() {
		$confirmed_text = 'Hello {{user_name}}, booking for {{booking_objects}} on {{booking_date}} {{booking_time}} is confirmed: {{booking_url}}';
		$this->assertEmpty( $this->registry->validate_template( $confirmed_text, 'booking-confirmed' ) );
		$this->assertEmpty( $this->registry->validate_template( $confirmed_text, 'booking_confirmed' ) );

		$payment_text = 'Tusen takk for mottatt betaling for reservasjon ({{booking_objects}}, {{booking_date}} {{booking_time}}). Beløp: {{booking_price}} kr. Se: {{booking_url}}';
		$this->assertEmpty( $this->registry->validate_template( $payment_text, 'payment-received' ) );
		$this->assertEmpty( $this->registry->validate_template( $payment_text, 'payment_received' ) );

		// Disallowed placeholder in payment-received context (e.g., reset_link)
		$invalid_payment = 'Paid for booking {{booking_objects}} {{reset_link}}';
		$errors          = $this->registry->validate_template( $invalid_payment, 'payment-received' );
		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( 'ikke tillatt', $errors[0] );
	}

	/**
	 * Test validating template strings for booking-rejected context
	 */
	public function test_validate_template_booking_rejected_context() {
		$rejected_text = 'Hello {{user_name}}, booking for {{booking_objects}} on {{booking_date}} of type {{booking_type}} was rejected: {{rejection_reason}}. Method: {{payment_method}}';
		$this->assertEmpty( $this->registry->validate_template( $rejected_text, 'booking-rejected' ) );
		$this->assertEmpty( $this->registry->validate_template( $rejected_text, 'booking_rejected' ) );

		// Disallowed placeholder in booking-rejected context (e.g., confirmation_code)
		$invalid_rejected = 'Booking rejected with code {{confirmation_code}}';
		$errors           = $this->registry->validate_template( $invalid_rejected, 'booking-rejected' );
		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( 'ikke tillatt', $errors[0] );
	}

	/**
	 * Test resolving booking_type, rejection_reason, and payment_method placeholders
	 */
	public function test_resolve_new_placeholders() {
		// Test booking_type conversion
		$context_open = array( 'booking_type' => 'open' );
		$this->assertEquals( 'Åpent arrangement', $this->registry->resolve( 'booking_type', 'booking_rejected', $context_open ) );

		$context_clean = array( 'booking_type' => 'cleaning' );
		$this->assertEquals( 'Utvask', $this->registry->resolve( 'booking_type', 'booking_rejected', $context_clean ) );

		$context_private = array( 'booking_type' => 'private' );
		$this->assertEquals( 'Privat arrangement', $this->registry->resolve( 'booking_type', 'booking_rejected', $context_private ) );

		// Test rejection_reason
		$context_reason = array( 'rejection_reason' => 'Arrangementet kolliderer med dugnad.' );
		$this->assertEquals( 'Arrangementet kolliderer med dugnad.', $this->registry->resolve( 'rejection_reason', 'booking_rejected', $context_reason ) );

		$context_empty_reason = array();
		$this->assertEquals( 'Ingen begrunnelse oppgitt.', $this->registry->resolve( 'rejection_reason', 'booking_rejected', $context_empty_reason ) );

		// Test payment_method
		$this->assertEquals( 'Vipps', $this->registry->resolve( 'payment_method', 'booking_confirmation', array( 'payment_method' => 'vipps' ) ) );
		$this->assertEquals( 'Bankoverføring', $this->registry->resolve( 'payment_method', 'booking_confirmation', array( 'payment_method' => 'bank' ) ) );
		$this->assertEquals( 'Fritatt', $this->registry->resolve( 'payment_method', 'booking_confirmation', array( 'payment_method' => 'exempt' ) ) );

		// Test fallback detection from booking object
		$booking_vipps = (object) array(
			'price'         => '500',
			'payment_notes' => 'Vipps ref: snippen-123',
			'booking_type'  => 'private',
		);
		$this->assertEquals( 'Vipps', $this->registry->resolve( 'payment_method', 'booking_confirmation', array( 'booking' => $booking_vipps ) ) );

		$booking_free = (object) array(
			'price'         => 0,
			'payment_notes' => null,
			'booking_type'  => 'open',
		);
		$this->assertEquals( 'Fritatt', $this->registry->resolve( 'payment_method', 'booking_confirmation', array( 'booking' => $booking_free ) ) );

		$booking_bank = (object) array(
			'price'         => '1000',
			'payment_notes' => null,
			'booking_type'  => 'private',
		);
		$this->assertEquals( 'Bankoverføring', $this->registry->resolve( 'payment_method', 'booking_confirmation', array( 'booking' => $booking_bank ) ) );
	}

	/**
	 * Test resolving door_code placeholder
	 */
	public function test_resolve_door_code() {
		$context = array( 'door_code' => '482910' );
		$this->assertEquals( '482910', $this->registry->resolve( 'door_code', 'booking_confirmation', $context ) );

		$booking = (object) array( 'door_code' => '592814' );
		$this->assertEquals( '592814', $this->registry->resolve( 'door_code', 'booking_confirmed', array( 'booking' => $booking ) ) );
	}

	/**
	 * Test resolving door code validity placeholders and door_code_updated context
	 */
	public function test_resolve_door_code_validity_placeholders() {
		$context = array(
			'user_name'                 => 'Test Leietaker',
			'door_code'                 => '123456',
			'door_code_valid_from'      => '14.10.2026 kl. 09:30',
			'door_code_valid_to'        => '14.10.2026 kl. 20:00',
			'door_code_validity_period' => '14.10.2026 kl. 09:30 – 20:00',
		);

		$this->assertEquals( '123456', $this->registry->resolve( 'door_code', 'door_code_updated', $context ) );
		$this->assertEquals( '14.10.2026 kl. 09:30', $this->registry->resolve( 'door_code_valid_from', 'door_code_updated', $context ) );
		$this->assertEquals( '14.10.2026 kl. 20:00', $this->registry->resolve( 'door_code_valid_to', 'door_code_updated', $context ) );
		$this->assertEquals( '14.10.2026 kl. 09:30 – 20:00', $this->registry->resolve( 'door_code_validity_period', 'door_code_updated', $context ) );

		$allowed = $this->registry->get_placeholders_for_context( 'door_code_updated' );
		$this->assertArrayHasKey( 'door_code', $allowed );
		$this->assertArrayHasKey( 'door_code_valid_from', $allowed );
		$this->assertArrayHasKey( 'door_code_valid_to', $allowed );
		$this->assertArrayHasKey( 'door_code_validity_period', $allowed );
		$this->assertArrayHasKey( 'user_name', $allowed );
		$this->assertArrayHasKey( 'booking_objects', $allowed );
		$this->assertArrayHasKey( 'booking_url', $allowed );
	}

	/**
	 * Test resolving inbound SMS placeholders and inbound_sms_received context
	 */
	public function test_resolve_inbound_sms_placeholders() {
		$context = array(
			'incoming_message' => 'Hei, vi trenger mer info om nøkkel.',
			'message_body'     => 'Hei, vi trenger mer info om nøkkel.',
			'sender_phone'     => '+4799887766',
			'inbox_url'        => 'https://example.com/wp-admin/admin.php?page=snippen-booking-sms-inbox&view_message=12',
			'booking_id'       => 123,
		);

		$this->assertEquals( 'Hei, vi trenger mer info om nøkkel.', $this->registry->resolve( 'incoming_message', 'inbound_sms_received', $context ) );
		$this->assertEquals( 'Hei, vi trenger mer info om nøkkel.', $this->registry->resolve( 'message_body', 'inbound_sms_received', $context ) );
		$this->assertEquals( '+4799887766', $this->registry->resolve( 'sender_phone', 'inbound_sms_received', $context ) );
		$this->assertEquals( 'https://example.com/wp-admin/admin.php?page=snippen-booking-sms-inbox&view_message=12', $this->registry->resolve( 'inbox_url', 'inbound_sms_received', $context ) );
		$this->assertEquals( '123', $this->registry->resolve( 'booking_id', 'inbound_sms_received', $context ) );

		$allowed = $this->registry->get_placeholders_for_context( 'inbound_sms_received' );
		$this->assertArrayHasKey( 'incoming_message', $allowed );
		$this->assertArrayHasKey( 'message_body', $allowed );
		$this->assertArrayHasKey( 'sender_phone', $allowed );
		$this->assertArrayHasKey( 'inbox_url', $allowed );
		$this->assertArrayHasKey( 'booking_id', $allowed );
		$this->assertArrayHasKey( 'user_name', $allowed );
		$this->assertArrayHasKey( 'booking_objects', $allowed );
	}
}
