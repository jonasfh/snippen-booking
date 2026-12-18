<?php
/**
 * Central Placeholder Registry Service
 *
 * @package SnippenBooking\Service\Notification
 */

namespace SnippenBooking\Service\Notification;

use SnippenBooking\Service\Notification\Exception\UnknownPlaceholderException;
use SnippenBooking\Service\Notification\Exception\DisallowedPlaceholderException;
use SnippenBooking\Service\Notification\Exception\MissingPlaceholderValueException;

/**
 * Class PlaceholderRegistry
 */
class PlaceholderRegistry {

	/**
	 * Registered placeholders
	 *
	 * @var array
	 */
	private $placeholders = array();

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->register_default_placeholders();
	}

	/**
	 * Register default system placeholders
	 *
	 * @return void
	 */
	private function register_default_placeholders() {
		$this->register_placeholder(
			array(
				'name'         => 'user_name',
				'label'        => __( 'User / Customer name', 'snippen-booking' ),
				'description'  => __( 'Full name or display name of the user or customer.', 'snippen-booking' ),
				'connected_to' => array( 'user_activation', 'booking_confirmation', 'booking_confirmed', 'booking_rejected', 'admin_booking', 'password_reset', 'payment_reminder', 'payment_receipt_uploaded', 'payment_received', 'door_code_updated', 'inbound_sms_received', 'rental_feedback', 'booking_reminder' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'user_name', 'user.name', 'user.display_name' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'user_email',
				'label'        => __( 'Customer email', 'snippen-booking' ),
				'description'  => __( 'Email address of the user or customer.', 'snippen-booking' ),
				'connected_to' => array( 'admin_booking', 'booking_confirmation', 'booking_confirmed', 'booking_rejected', 'payment_reminder', 'payment_receipt_uploaded', 'payment_received', 'door_code_updated', 'inbound_sms_received', 'rental_feedback', 'booking_reminder' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'user_email', 'user.email', 'user.user_email' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'user_phone',
				'label'        => __( 'Customer phone number', 'snippen-booking' ),
				'description'  => __( 'Phone number of the user or customer.', 'snippen-booking' ),
				'connected_to' => array( 'admin_booking', 'booking_confirmation', 'booking_confirmed', 'booking_rejected', 'payment_reminder', 'payment_receipt_uploaded', 'payment_received', 'door_code_updated', 'inbound_sms_received', 'rental_feedback', 'booking_reminder' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'user_phone', 'user.phone', 'user.user_phone' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'confirmation_code',
				'label'        => __( '6-digit confirmation code', 'snippen-booking' ),
				'description'  => __( 'Account verification code.', 'snippen-booking' ),
				'connected_to' => array( 'user_activation' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'confirmation_code', 'user_activation.code' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'booking_objects',
				'label'        => __( 'Booked venue names', 'snippen-booking' ),
				'description'  => __( 'Names of booked venues or resources.', 'snippen-booking' ),
				'connected_to' => array( 'booking_confirmation', 'booking_confirmed', 'booking_rejected', 'admin_booking', 'payment_reminder', 'payment_receipt_uploaded', 'payment_received', 'door_code_updated', 'inbound_sms_received', 'rental_feedback', 'booking_reminder' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'booking_objects', 'booking.objects', 'booking.object_names' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'booking_date',
				'label'        => __( 'Booking date', 'snippen-booking' ),
				'description'  => __( 'Date for the booking.', 'snippen-booking' ),
				'connected_to' => array( 'booking_confirmation', 'booking_confirmed', 'booking_rejected', 'admin_booking', 'payment_reminder', 'payment_receipt_uploaded', 'payment_received', 'door_code_updated', 'inbound_sms_received', 'rental_feedback', 'booking_reminder' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'booking_date', 'booking.date' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'booking_time',
				'label'        => __( 'Booking time / time slot', 'snippen-booking' ),
				'description'  => __( 'Time slot or range for the booking.', 'snippen-booking' ),
				'connected_to' => array( 'booking_confirmation', 'booking_confirmed', 'booking_rejected', 'admin_booking', 'payment_reminder', 'payment_receipt_uploaded', 'payment_received', 'door_code_updated', 'inbound_sms_received', 'rental_feedback', 'booking_reminder' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'booking_time', 'booking.time' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'booking_description',
				'label'        => __( 'Booking description/notes', 'snippen-booking' ),
				'description'  => __( 'Customer notes or description for the booking.', 'snippen-booking' ),
				'connected_to' => array( 'admin_booking' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'booking_description', 'booking.description' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'booking_url',
				'label'        => __( 'Booking details URL', 'snippen-booking' ),
				'description'  => __( 'URL to view booking details.', 'snippen-booking' ),
				'connected_to' => array( 'booking_confirmation', 'booking_confirmed', 'booking_rejected', 'payment_reminder', 'payment_receipt_uploaded', 'payment_received', 'door_code_updated', 'inbound_sms_received', 'rental_feedback', 'booking_reminder' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'booking_url', 'booking.url' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'booking_price',
				'label'        => __( 'Booking total price', 'snippen-booking' ),
				'description'  => __( 'Total price for the booking.', 'snippen-booking' ),
				'connected_to' => array( 'booking_confirmation', 'booking_confirmed', 'booking_rejected', 'payment_reminder', 'payment_receipt_uploaded', 'payment_received' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'booking_price', 'booking.price' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'bank_account',
				'label'        => __( 'Payment bank account number', 'snippen-booking' ),
				'description'  => __( 'Bank account number for payment.', 'snippen-booking' ),
				'connected_to' => array( 'booking_confirmation', 'booking_confirmed', 'payment_reminder' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'bank_account', 'payment.bank_account' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'vipps_number',
				'label'        => __( 'Payment Vipps number / info', 'snippen-booking' ),
				'description'  => __( 'Vipps number for payment.', 'snippen-booking' ),
				'connected_to' => array( 'booking_confirmation', 'booking_confirmed', 'payment_reminder' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'vipps_number', 'payment.vipps_number' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'payment_instructions',
				'label'        => __( 'Payment instructions / deadline text', 'snippen-booking' ),
				'description'  => __( 'Payment instructions and deadline text from settings.', 'snippen-booking' ),
				'connected_to' => array( 'booking_confirmation', 'booking_confirmed', 'payment_reminder' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'payment_instructions', 'payment.instructions' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'door_code',
				'label'        => __( 'Door code / PIN', 'snippen-booking' ),
				'description'  => __( 'Access door code or PIN for the booking.', 'snippen-booking' ),
				'connected_to' => array( 'booking_confirmation', 'booking_confirmed', 'admin_booking', 'payment_reminder', 'payment_received', 'door_code_updated' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'door_code', 'booking.door_code' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'door_code_valid_from',
				'label'        => __( 'Door code valid from', 'snippen-booking' ),
				'description'  => __( 'Start of access window when the door code becomes active (including Doorman buffer).', 'snippen-booking' ),
				'connected_to' => array( 'door_code_updated', 'booking_confirmed', 'booking_confirmation' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'door_code_valid_from', 'booking.door_code_valid_from' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'door_code_valid_to',
				'label'        => __( 'Door code valid to', 'snippen-booking' ),
				'description'  => __( 'End of access window when the door code expires (including Doorman grace period).', 'snippen-booking' ),
				'connected_to' => array( 'door_code_updated', 'booking_confirmed', 'booking_confirmation' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'door_code_valid_to', 'booking.door_code_valid_to' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'door_code_validity_period',
				'label'        => __( 'Door code validity period', 'snippen-booking' ),
				'description'  => __( 'Combined formatted validity window for the door code.', 'snippen-booking' ),
				'connected_to' => array( 'door_code_updated', 'booking_confirmed', 'booking_confirmation' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'door_code_validity_period', 'booking.door_code_validity_period' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'reset_link',
				'label'        => __( 'Password reset URL', 'snippen-booking' ),
				'description'  => __( 'Password reset link URL.', 'snippen-booking' ),
				'connected_to' => array( 'password_reset' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'reset_link', 'password_reset.link' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'booking_type',
				'label'        => __( 'Booking type (Privat / Åpent arrangement)', 'snippen-booking' ),
				'description'  => __( 'Type reservasjon: Privat arrangement, Åpent arrangement eller Utvask.', 'snippen-booking' ),
				'connected_to' => array( 'booking_confirmation', 'booking_confirmed', 'booking_rejected', 'admin_booking', 'payment_reminder', 'payment_receipt_uploaded', 'payment_received' ),
				'resolver'     => function ( array $context ) {
					$raw = $this->resolve_path( $context, array( 'booking_type', 'booking.booking_type' ) );
					if ( 'open' === $raw ) {
						return __( 'Åpent arrangement', 'snippen-booking' );
					} elseif ( 'cleaning' === $raw ) {
						return __( 'Utvask', 'snippen-booking' );
					} elseif ( 'private' === $raw ) {
						return __( 'Privat arrangement', 'snippen-booking' );
					}
					return $raw ?: __( 'Privat arrangement', 'snippen-booking' );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'rejection_reason',
				'label'        => __( 'Rejection reason', 'snippen-booking' ),
				'description'  => __( 'Reason provided by administrator when rejecting a booking.', 'snippen-booking' ),
				'connected_to' => array( 'booking_rejected', 'admin_booking' ),
				'resolver'     => function ( array $context ) {
					$val = $this->resolve_path( $context, array( 'rejection_reason', 'booking.rejection_reason' ) );
					return ! empty( $val ) ? $val : __( 'Ingen begrunnelse oppgitt.', 'snippen-booking' );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'payment_method',
				'label'        => __( 'Payment method (Vipps / Bankoverføring / Fritatt)', 'snippen-booking' ),
				'description'  => __( 'Payment method: Vipps, Bankoverføring, or Fritatt.', 'snippen-booking' ),
				'connected_to' => array( 'booking_confirmation', 'booking_confirmed', 'booking_rejected', 'admin_booking', 'payment_reminder', 'payment_receipt_uploaded', 'payment_received' ),
				'resolver'     => function ( array $context ) {
					$raw = $this->resolve_path( $context, array( 'payment_method', 'booking.payment_method' ) );
					if ( ! empty( $raw ) ) {
						if ( in_array( $raw, array( 'Vipps', 'Bankoverføring', 'Fritatt' ), true ) ) {
							return $raw;
						}
						if ( 'vipps' === strtolower( (string) $raw ) ) {
							return __( 'Vipps', 'snippen-booking' );
						}
						if ( 'bank' === strtolower( (string) $raw ) || 'bankoverføring' === strtolower( (string) $raw ) ) {
							return __( 'Bankoverføring', 'snippen-booking' );
						}
						if ( 'exempt' === strtolower( (string) $raw ) || 'fritatt' === strtolower( (string) $raw ) ) {
							return __( 'Fritatt', 'snippen-booking' );
						}
						return $raw;
					}

					// Fallback to checking booking properties
					$b_type  = $this->resolve_path( $context, array( 'booking.booking_type', 'booking_type' ) );
					$b_price = $this->resolve_path( $context, array( 'booking.price', 'booking_price' ) );
					$b_notes = $this->resolve_path( $context, array( 'booking.payment_notes', 'payment_notes' ) );

					$clean_price = (float) str_replace( array( ' ', ',' ), array( '', '.' ), (string) $b_price );
					if ( 'open' === $b_type || $clean_price <= 0 ) {
						return __( 'Fritatt', 'snippen-booking' );
					}
					if ( ! empty( $b_notes ) && false !== stripos( (string) $b_notes, 'vipps' ) ) {
						return __( 'Vipps', 'snippen-booking' );
					}
					return __( 'Bankoverføring', 'snippen-booking' );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'incoming_message',
				'label'        => __( 'Incoming SMS message content', 'snippen-booking' ),
				'description'  => __( 'The text content of the received SMS message.', 'snippen-booking' ),
				'connected_to' => array( 'inbound_sms_received' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'incoming_message', 'message_body', 'message.body', 'message.text' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'message_body',
				'label'        => __( 'Incoming SMS message body (alias)', 'snippen-booking' ),
				'description'  => __( 'Alias for incoming_message.', 'snippen-booking' ),
				'connected_to' => array( 'inbound_sms_received' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'message_body', 'incoming_message', 'message.body', 'message.text' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'sender_phone',
				'label'        => __( 'Sender phone number', 'snippen-booking' ),
				'description'  => __( 'Phone number of the SMS sender.', 'snippen-booking' ),
				'connected_to' => array( 'inbound_sms_received' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'sender_phone', 'message.sender_phone', 'message.sender' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'inbox_url',
				'label'        => __( 'SMS Inbox URL', 'snippen-booking' ),
				'description'  => __( 'Direct admin URL to view the message in SMS Inbox.', 'snippen-booking' ),
				'connected_to' => array( 'inbound_sms_received' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'inbox_url', 'message.inbox_url' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'booking_id',
				'label'        => __( 'Booking ID', 'snippen-booking' ),
				'description'  => __( 'ID number of the booking.', 'snippen-booking' ),
				'connected_to' => array( 'booking_confirmation', 'booking_confirmed', 'booking_rejected', 'admin_booking', 'payment_reminder', 'payment_receipt_uploaded', 'payment_received', 'door_code_updated', 'inbound_sms_received', 'rental_feedback', 'booking_reminder' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'booking_id', 'booking.id' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'days_until_booking',
				'label'        => __( 'Days until booking starts', 'snippen-booking' ),
				'description'  => __( 'Number of days remaining until the booking starts.', 'snippen-booking' ),
				'connected_to' => array( 'booking_reminder', 'payment_reminder' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'days_until_booking', 'booking.days_until_booking' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'last_poll_time',
				'label'        => __( 'Last SMS gateway poll time', 'snippen-booking' ),
				'description'  => __( 'Formatted timestamp of the last recorded poll from snippen-sms-service.', 'snippen-booking' ),
				'connected_to' => array( 'sms_gateway_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'last_poll_time', 'gateway.last_poll_time' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'seconds_since_poll',
				'label'        => __( 'Seconds since last poll', 'snippen-booking' ),
				'description'  => __( 'Number of seconds elapsed since the last SMS gateway poll.', 'snippen-booking' ),
				'connected_to' => array( 'sms_gateway_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'seconds_since_poll', 'gateway.seconds_since_poll' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'minutes_since_poll',
				'label'        => __( 'Minutes since last poll', 'snippen-booking' ),
				'description'  => __( 'Rounded number of minutes elapsed since the last SMS gateway poll.', 'snippen-booking' ),
				'connected_to' => array( 'sms_gateway_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'minutes_since_poll', 'gateway.minutes_since_poll' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'tolerance_seconds',
				'label'        => __( 'Configured poll tolerance (seconds)', 'snippen-booking' ),
				'description'  => __( 'Configured tolerance in seconds before sending an alert.', 'snippen-booking' ),
				'connected_to' => array( 'sms_gateway_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'tolerance_seconds', 'gateway.tolerance_seconds' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'settings_url',
				'label'        => __( 'Settings URL', 'snippen-booking' ),
				'description'  => __( 'Direct admin URL to Snippen Booking settings.', 'snippen-booking' ),
				'connected_to' => array( 'sms_gateway_alert', 'doorman_alert', 'doorman_lock_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'settings_url', 'gateway.settings_url', 'doorman.settings_url' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'service_name',
				'label'        => __( 'Doorman service name', 'snippen-booking' ),
				'description'  => __( 'Human-readable name of the offline snippen-doorman-service node.', 'snippen-booking' ),
				'connected_to' => array( 'doorman_alert', 'doorman_lock_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'service_name', 'doorman.service_name' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'service_id',
				'label'        => __( 'Doorman service ID', 'snippen-booking' ),
				'description'  => __( 'Identifier of the offline snippen-doorman-service node.', 'snippen-booking' ),
				'connected_to' => array( 'doorman_alert', 'doorman_lock_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'service_id', 'doorman.service_id' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'last_seen_time',
				'label'        => __( 'Last Doorman status time', 'snippen-booking' ),
				'description'  => __( 'Formatted timestamp of the last recorded status report from snippen-doorman-service.', 'snippen-booking' ),
				'connected_to' => array( 'doorman_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'last_seen_time', 'doorman.last_seen_time' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'minutes_since_seen',
				'label'        => __( 'Minutes since last Doorman report', 'snippen-booking' ),
				'description'  => __( 'Rounded number of minutes elapsed since the last Doorman status report.', 'snippen-booking' ),
				'connected_to' => array( 'doorman_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'minutes_since_seen', 'doorman.minutes_since_seen' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'tolerance_minutes',
				'label'        => __( 'Configured Doorman tolerance (minutes)', 'snippen-booking' ),
				'description'  => __( 'Configured offline tolerance in minutes before sending an alert.', 'snippen-booking' ),
				'connected_to' => array( 'doorman_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'tolerance_minutes', 'doorman.tolerance_minutes' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'status_url',
				'label'        => __( 'Doorman status URL', 'snippen-booking' ),
				'description'  => __( 'Direct admin URL to the Doorman status page.', 'snippen-booking' ),
				'connected_to' => array( 'doorman_alert', 'doorman_lock_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'status_url', 'doorman.status_url' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'lock_name',
				'label'        => __( 'Door Lock Name', 'snippen-booking' ),
				'description'  => __( 'Name of the door lock involved in the event.', 'snippen-booking' ),
				'connected_to' => array( 'doorman_lock_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'lock_name', 'doorman.lock_name' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'event_summary',
				'label'        => __( 'Lock Event Summary', 'snippen-booking' ),
				'description'  => __( 'Human-readable summary of the lock event.', 'snippen-booking' ),
				'connected_to' => array( 'doorman_lock_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'event_summary', 'doorman.event_summary' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'lock_status',
				'label'        => __( 'Lock Status', 'snippen-booking' ),
				'description'  => __( 'Reported lock status (e.g. LOCKED, UNLOCKED).', 'snippen-booking' ),
				'connected_to' => array( 'doorman_lock_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'lock_status', 'doorman.lock_status' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'door_status',
				'label'        => __( 'Door Status', 'snippen-booking' ),
				'description'  => __( 'Reported door sensor status (e.g. OPEN, CLOSED).', 'snippen-booking' ),
				'connected_to' => array( 'doorman_lock_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'door_status', 'doorman.door_status' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'action_taken',
				'label'        => __( 'Action Taken', 'snippen-booking' ),
				'description'  => __( 'Action performed by Doorman (e.g. auto_locked, none).', 'snippen-booking' ),
				'connected_to' => array( 'doorman_lock_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'action_taken', 'doorman.action_taken' ) );
				},
			)
		);

		$this->register_placeholder(
			array(
				'name'         => 'occurred_at',
				'label'        => __( 'Event Timestamp', 'snippen-booking' ),
				'description'  => __( 'Local timestamp when the lock event occurred.', 'snippen-booking' ),
				'connected_to' => array( 'doorman_lock_alert' ),
				'resolver'     => function ( array $context ) {
					return $this->resolve_path( $context, array( 'occurred_at', 'doorman.occurred_at' ) );
				},
			)
		);
	}

	/**
	 * Register a new placeholder definition
	 *
	 * @param array $definition Placeholder metadata definition.
	 * @return void
	 */
	public function register_placeholder( array $definition ) {
		if ( empty( $definition['name'] ) ) {
			return;
		}

		$raw_connected = (array) ( $definition['connected_to'] ?? array() );
		$expanded      = array();
		foreach ( $raw_connected as $conn ) {
			$expanded[] = $conn;
			$expanded[] = self::normalize_context( $conn );
		}

		$this->placeholders[ $definition['name'] ] = array(
			'name'         => $definition['name'],
			'label'        => $definition['label'] ?? $definition['name'],
			'description'  => $definition['description'] ?? '',
			'connected_to' => array_values( array_unique( $expanded ) ),
			'resolver'     => $definition['resolver'] ?? null,
		);
	}

	/**
	 * Get all registered placeholders
	 *
	 * @return array
	 */
	public function get_registered_placeholders(): array {
		return $this->placeholders;
	}

	/**
	 * Get metadata for a specific placeholder
	 *
	 * @param string $name Placeholder name.
	 * @return array|null
	 */
	public function get_placeholder( string $name ): ?array {
		return $this->placeholders[ $name ] ?? null;
	}

	/**
	 * Normalize connected_to context string to canonical format
	 *
	 * @param string $context Context string (e.g. account-activation or user_activation).
	 * @return string
	 */
	public static function normalize_context( string $context ): string {
		$map = array(
			'user_activation'          => 'account-activation',
			'user-activation'          => 'account-activation',
			'account_activation'       => 'account-activation',
			'account-activation'       => 'account-activation',

			'booking_confirmation'     => 'booking-confirmation',
			'booking-confirmation'     => 'booking-confirmation',

			'admin_booking'            => 'admin-booking-alert',
			'admin-booking'            => 'admin-booking-alert',
			'admin_booking_alert'      => 'admin-booking-alert',
			'admin-booking-alert'      => 'admin-booking-alert',

			'password_reset'           => 'password-reset',
			'password-reset'           => 'password-reset',

			'payment_reminder'         => 'payment-reminder',
			'payment-reminder'         => 'payment-reminder',

			'payment_receipt_uploaded' => 'payment-receipt-uploaded',
			'payment-receipt-uploaded' => 'payment-receipt-uploaded',

			'booking_confirmed'        => 'booking-confirmed',
			'booking-confirmed'        => 'booking-confirmed',
			'reservation_confirmed'    => 'booking-confirmed',
			'reservation-confirmed'    => 'booking-confirmed',

			'payment_received'         => 'payment-received',
			'payment-received'         => 'payment-received',
			'payment_paid'             => 'payment-received',
			'payment-paid'             => 'payment-received',

			'booking_rejected'         => 'booking-rejected',
			'booking-rejected'         => 'booking-rejected',
			'reservation_rejected'     => 'booking-rejected',
			'reservation-rejected'     => 'booking-rejected',

			'door_code_updated'        => 'door-code-updated',
			'door-code-updated'        => 'door-code-updated',

			'inbound_sms_received'     => 'inbound-sms-received',
			'inbound-sms-received'     => 'inbound-sms-received',
			'inbound_sms'              => 'inbound-sms-received',
			'inbound-sms'              => 'inbound-sms-received',

			'rental_feedback'          => 'rental-feedback',
			'rental-feedback'          => 'rental-feedback',

			'booking_reminder'         => 'booking-reminder',
			'booking-reminder'         => 'booking-reminder',

			'sms_gateway_alert'        => 'sms-gateway-alert',
			'sms-gateway-alert'        => 'sms-gateway-alert',

			'doorman_alert'            => 'doorman-alert',
			'doorman-alert'            => 'doorman-alert',

			'doorman_lock_alert'       => 'doorman-lock-alert',
			'doorman-lock-alert'       => 'doorman-lock-alert',
		);

		return $map[ $context ] ?? $context;
	}

	/**
	 * Get placeholders allowed for a given connected_to context
	 *
	 * @param string $connected_to Context event type (e.g., booking_confirmation or booking-confirmation).
	 * @return array
	 */
	public function get_placeholders_for_context( string $connected_to ): array {
		if ( empty( $connected_to ) ) {
			return $this->placeholders;
		}

		$normalized = self::normalize_context( $connected_to );
		$filtered   = array();
		foreach ( $this->placeholders as $name => $definition ) {
			if ( in_array( $normalized, $definition['connected_to'], true ) || in_array( $connected_to, $definition['connected_to'], true ) ) {
				$filtered[ $name ] = $definition;
			}
		}

		return $filtered;
	}

	/**
	 * Extract placeholder names from a template string
	 *
	 * @param string $text Template text.
	 * @return array List of placeholder names without braces.
	 */
	public function extract_placeholders( string $text ): array {
		if ( empty( $text ) ) {
			return array();
		}

		preg_match_all( '/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', $text, $matches );

		if ( empty( $matches[1] ) ) {
			return array();
		}

		return array_values( array_unique( $matches[1] ) );
	}

	/**
	 * Validate a template string against registry and connected_to context
	 *
	 * @param string $text         Template text.
	 * @param string $connected_to Connected context (optional).
	 * @return array Array of validation error strings.
	 */
	public function validate_template( string $text, string $connected_to = '' ): array {
		$found      = $this->extract_placeholders( $text );
		$errors     = array();
		$normalized = self::normalize_context( $connected_to );

		foreach ( $found as $placeholder_name ) {
			$definition = $this->get_placeholder( $placeholder_name );
			if ( ! $definition ) {
				$errors[] = sprintf(
					/* translators: %s: Placeholder name */
					__( 'Ukjent placeholder: {{%s}} finnes ikke i registryet.', 'snippen-booking' ),
					$placeholder_name
				);
				continue;
			}

			if ( ! empty( $connected_to ) && ! in_array( $normalized, $definition['connected_to'], true ) && ! in_array( $connected_to, $definition['connected_to'], true ) ) {
				$errors[] = sprintf(
					/* translators: 1: Placeholder name, 2: Event context */
					__( 'Placeholder {{%1$s}} er ikke tillatt for hendelsen "%2$s".', 'snippen-booking' ),
					$placeholder_name,
					$connected_to
				);
			}
		}

		return $errors;
	}

	/**
	 * Resolve value for a single placeholder
	 *
	 * @param string $name         Placeholder name.
	 * @param string $connected_to Context event.
	 * @param array  $context      Context data map/objects.
	 * @return string Resolved value string.
	 *
	 * @throws UnknownPlaceholderException If placeholder is not registered.
	 * @throws DisallowedPlaceholderException If placeholder is not allowed for connected_to.
	 * @throws MissingPlaceholderValueException If value is missing in context.
	 */
	public function resolve( string $name, string $connected_to, array $context, bool $strict = true ): string {
		$definition = $this->get_placeholder( $name );
		if ( ! $definition ) {
			throw new UnknownPlaceholderException( $name );
		}

		$normalized = self::normalize_context( $connected_to );

		if ( ! empty( $connected_to ) && ! in_array( $normalized, $definition['connected_to'], true ) && ! in_array( $connected_to, $definition['connected_to'], true ) ) {
			throw new DisallowedPlaceholderException( $name, $connected_to );
		}

		$value = null;
		if ( is_callable( $definition['resolver'] ) ) {
			$value = call_user_func( $definition['resolver'], $context );
		}

		if ( null === $value || ( $strict && '' === $value ) ) {
			throw new MissingPlaceholderValueException( $name );
		}

		return (string) $value;
	}

	/**
	 * Render template string replacing placeholders
	 *
	 * @param string $text         Template text.
	 * @param string $connected_to Context event.
	 * @param array  $context      Data context.
	 * @param bool   $strict       Whether missing values throw exception or leave placeholder intact.
	 * @return string Rendered text.
	 *
	 * @throws UnknownPlaceholderException
	 * @throws DisallowedPlaceholderException
	 * @throws MissingPlaceholderValueException
	 */
	public function render_template( string $text, string $connected_to, array $context, bool $strict = true ): string {
		if ( empty( $text ) ) {
			return '';
		}

		$normalized = self::normalize_context( $connected_to );

		// First, check validation errors for unknown or disallowed placeholders
		$extracted = $this->extract_placeholders( $text );
		foreach ( $extracted as $name ) {
			$definition = $this->get_placeholder( $name );
			if ( ! $definition ) {
				throw new UnknownPlaceholderException( $name );
			}
			if ( ! empty( $connected_to ) && ! in_array( $normalized, $definition['connected_to'], true ) && ! in_array( $connected_to, $definition['connected_to'], true ) ) {
				throw new DisallowedPlaceholderException( $name, $connected_to );
			}
		}

		// Replace placeholders
		return preg_replace_callback(
			'/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/',
			function ( $matches ) use ( $connected_to, $context, $strict ) {
				$name = $matches[1];
				try {
					return $this->resolve( $name, $connected_to, $context, $strict );
				} catch ( MissingPlaceholderValueException $e ) {
					if ( $strict ) {
						throw $e;
					}
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log( sprintf( 'SnippenBooking PlaceholderRegistry: Missing value for placeholder "{{%s}}" in context "%s".', $name, $connected_to ) );
					return $matches[0];
				}
			},
			$text
		);
	}

	/**
	 * Helper function to resolve paths from flat or nested context
	 *
	 * @param array $context Data context.
	 * @param array $paths   Possible property paths.
	 * @return string|null
	 */
	private function resolve_path( array $context, array $paths ) {
		$found_empty = false;

		foreach ( $paths as $path ) {
			$keys = explode( '.', $path );
			$curr = $context;

			$found = true;
			foreach ( $keys as $key ) {
				if ( is_array( $curr ) && array_key_exists( $key, $curr ) ) {
					$curr = $curr[ $key ];
				} elseif ( is_object( $curr ) && isset( $curr->$key ) ) {
					$curr = $curr->$key;
				} else {
					$found = false;
					break;
				}
			}

			if ( $found && null !== $curr ) {
				if ( '' === $curr ) {
					$found_empty = true;
					continue;
				}

				return is_scalar( $curr ) || ( is_object( $curr ) && method_exists( $curr, '__toString' ) )
					? (string) $curr
					: null;
			}
		}

		return $found_empty ? '' : null;
	}
}
