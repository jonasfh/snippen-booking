<?php
/**
 * Central Notification Manager Orchestrator
 *
 * @package SnippenBooking\Service\Notification
 */

namespace SnippenBooking\Service\Notification;

use SnippenBooking\Helper\Capabilities;
use SnippenBooking\Helper\PhoneHelper;
use SnippenBooking\Service\Sms\SmsTimeWindowService;

/**
 * Class NotificationManager
 */
class NotificationManager {

	/**
	 * Notification type: User account activation
	 */
	const TYPE_USER_ACTIVATION = 'user_activation';

	/**
	 * Notification type: Customer booking request confirmation
	 */
	const TYPE_BOOKING_CONFIRMATION = 'booking_confirmation';

	/**
	 * Notification type: Admin booking request alert
	 */
	const TYPE_ADMIN_BOOKING = 'admin_booking';

	/**
	 * Notification type: Password Reset
	 */
	const TYPE_PASSWORD_RESET = 'password_reset';

	/**
	 * Notification type: Payment Reminder
	 */
	const TYPE_PAYMENT_REMINDER = 'payment_reminder';

	/**
	 * Notification type: Payment Receipt Uploaded Alert
	 */
	const TYPE_PAYMENT_RECEIPT_UPLOADED = 'payment_receipt_uploaded';

	/**
	 * Notification type: Booking confirmed (approved by admin)
	 */
	const TYPE_BOOKING_CONFIRMED = 'booking_confirmed';

	/**
	 * Notification type: Payment received (marked as PAID)
	 */
	const TYPE_PAYMENT_RECEIVED = 'payment_received';

	/**
	 * Notification type: Booking rejected / cancelled by admin
	 */
	const TYPE_BOOKING_REJECTED = 'booking_rejected';

	/**
	 * Notification type: Door code updated
	 */
	const TYPE_DOOR_CODE_UPDATED = 'door_code_updated';

	/**
	 * Notification type: Inbound SMS received alert
	 */
	const TYPE_INBOUND_SMS_RECEIVED = 'inbound_sms_received';

	/**
	 * Notification type: Post-rental feedback questionnaire
	 */
	const TYPE_RENTAL_FEEDBACK = 'rental_feedback';

	/**
	 * Notification type: Upcoming booking reminder (X days before start)
	 */
	const TYPE_BOOKING_REMINDER = 'booking_reminder';

	/**
	 * Notification type: SMS gateway polling health alert
	 */
	const TYPE_SMS_GATEWAY_ALERT = 'sms_gateway_alert';

	/**
	 * Notification type: Doorman service offline health alert
	 */
	const TYPE_DOORMAN_ALERT = 'doorman_alert';

	/**
	 * Notification type: Doorman lock status / auto-lock alert
	 */
	const TYPE_DOORMAN_LOCK_ALERT = 'doorman_lock_alert';

	/**
	 * Get all registered notification providers.
	 *
	 * @return NotificationProviderInterface[]
	 */
	public function get_providers(): array {
		$providers = array(
			new EmailProvider(),
			new KeySmsProvider(),
			new SnippenSmsProvider(),
		);

		return apply_filters( 'snippen_booking_notification_providers', $providers );
	}

	/**
	 * Get a provider by its unique ID.
	 *
	 * @param string $id Provider ID.
	 * @return NotificationProviderInterface|null
	 */
	public function get_provider( string $id ): ?NotificationProviderInterface {
		foreach ( $this->get_providers() as $provider ) {
			if ( $provider->get_id() === $id ) {
				return $provider;
			}
		}
		return null;
	}

	/**
	 * Get the currently active SMS provider.
	 *
	 * @return SmsProviderInterface|null Active SMS provider or null if not found.
	 */
	public function get_active_sms_provider(): ?SmsProviderInterface {
		$provider_id = get_option( 'snippen_sms_provider', '' );
		if ( empty( $provider_id ) ) {
			$provider_id = get_option( 'snippen_active_notification_provider', 'keysms' );
		}
		$provider = $this->get_provider( $provider_id );

		return ( $provider instanceof SmsProviderInterface ) ? $provider : null;
	}

	/**
	 * Determine initial logged status for an SMS dispatch attempt.
	 *
	 * @param bool   $success     Whether the provider accepted/sent the SMS.
	 * @param string $provider_id ID of the active provider.
	 * @return string 'queued', 'sent', or 'failed'.
	 */
	private function get_sms_initial_status( bool $success, string $provider_id ): string {
		if ( ! $success ) {
			return 'failed';
		}
		if ( 'snippen_sms_service' === $provider_id ) {
			return 'queued';
		}
		return 'sent';
	}

	/**
	 * Dispatch or queue an outbound SMS while respecting the SMS send-time window.
	 *
	 * @param int|null $booking_id Booking ID, if any.
	 * @param int|null $user_id    User ID, if any.
	 * @param string   $phone      Recipient phone number.
	 * @param string   $message    SMS body.
	 * @param string   $event_type Notification event type.
	 * @param array    $metadata   Optional extra metadata for MessageLoggerService.
	 * @return bool True if dispatched or queued for later dispatch, false on failure/unconfigured.
	 */
	public function dispatch_sms(
		?int $booking_id,
		?int $user_id,
		string $phone,
		string $message,
		string $event_type,
		array $metadata = array()
	): bool {
		if ( empty( $phone ) || empty( $message ) ) {
			return false;
		}

		$provider = $this->get_active_sms_provider();
		if ( ! $provider || ! $provider->is_configured() ) {
			return false;
		}

		$provider_id = $provider->get_id();

		// Direct providers (e.g. KeySMS) defer sending via 'queued' when outside the send-time window.
		if ( 'snippen_sms_service' !== $provider_id && ! SmsTimeWindowService::can_send_now( $event_type ) ) {
			MessageLoggerService::log_message(
				$booking_id,
				$user_id,
				'sms',
				$phone,
				null,
				$message,
				$event_type,
				'queued',
				array_merge(
					$metadata,
					array(
						'provider'                => $provider_id,
						'deferred_outside_window' => true,
					)
				)
			);
			return true;
		}

		$sms_sent = $provider->send_sms( $phone, $message );
		MessageLoggerService::log_message(
			$booking_id,
			$user_id,
			'sms',
			$phone,
			null,
			$message,
			$event_type,
			$this->get_sms_initial_status( $sms_sent, $provider_id ),
			array_merge( $metadata, array( 'provider' => $provider_id ) )
		);

		if ( ! $sms_sent ) {
			error_log( sprintf( 'NotificationManager: Failed to dispatch %s SMS via %s.', $event_type, $provider_id ) );
		}

		return $sms_sent;
	}

	/**
	 * Flush queued outbound SMS messages for direct providers (e.g. KeySMS) when inside the send-time window.
	 *
	 * @param int $limit Maximum messages to process per run.
	 * @return int Number of messages successfully sent.
	 */
	public function flush_queued_direct_sms( int $limit = 50 ): int {
		$provider = $this->get_active_sms_provider();
		if ( ! $provider || ! $provider->is_configured() || 'snippen_sms_service' === $provider->get_id() ) {
			return 0;
		}

		$messages = MessageLoggerService::get_pending_outbox( $limit );
		$sent     = 0;

		foreach ( $messages as $msg ) {
			$event_type = (string) ( $msg->event_type ?? '' );
			if ( ! SmsTimeWindowService::can_send_now( $event_type ) ) {
				continue;
			}

			$ok = $provider->send_sms( (string) $msg->recipient, (string) $msg->message );
			MessageLoggerService::update_message_status(
				(int) $msg->id,
				$ok ? 'sent' : 'failed',
				array(
					'provider'       => $provider->get_id(),
					'flushed_at_utc' => gmdate( 'c' ),
				)
			);

			if ( $ok ) {
				++$sent;
			}
		}

		return $sent;
	}

	/**
	 * Send an account confirmation verification code to a user.
	 *
	 * @param int    $user_id User ID.
	 * @param string $code    The 6-digit confirmation code.
	 * @return bool True on success, false on failure.
	 */
	public function send_account_confirmation( int $user_id, string $code ): bool {
		$phone = get_user_meta( $user_id, 'snippen_phone', true );
		$user  = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}

		$template_service = new NotificationTemplateService();
		$context          = array(
			'user_name'         => $user->display_name ?: $user->user_login,
			'confirmation_code' => $code,
		);
		$rendered_sms     = $template_service->render_template( 'user_activation', 'sms', $context );
		$rendered_email   = $template_service->render_template( 'user_activation', 'email', $context );

		$sms_enabled   = 'yes' === get_option( 'snippen_sms_user_activation_enabled', 'no' );
		$email_enabled = 'yes' === get_option( 'snippen_email_user_activation_enabled', 'yes' );

		$sms_sent   = false;
		$email_sent = false;

		// 1. Process SMS transport if active and configured
		if ( $sms_enabled && ! empty( $phone ) ) {
			$provider_id = get_option( 'snippen_active_notification_provider', 'keysms' );
			$provider    = $this->get_provider( $provider_id );

			if ( $provider instanceof SmsProviderInterface && $provider->is_configured() ) {
				$sms_sent = $provider->send_sms( $phone, $rendered_sms['body'] );
				MessageLoggerService::log_message(
					null,
					$user_id,
					'sms',
					$phone,
					null,
					$rendered_sms['body'],
					self::TYPE_USER_ACTIVATION,
					$this->get_sms_initial_status( $sms_sent, $provider_id ),
					array( 'provider' => $provider_id )
				);
				if ( ! $sms_sent ) {
					error_log( sprintf( 'NotificationManager: Failed to dispatch SMS via %s.', $provider_id ) );
				}
			}
		}

		// 2. Email fallback or direct Email transport.
		if ( $email_enabled || ( $sms_enabled && ! $sms_sent ) ) {
			$email_provider = $this->get_provider( 'email' );
			if ( $email_provider instanceof EmailProviderInterface && ! empty( $user->user_email ) ) {
				$subject    = ! empty( $rendered_email['subject'] ) ? $rendered_email['subject'] : __( 'Bekreftelseskode for Snippen Booking', 'snippen-booking' );
				$email_sent = $email_provider->send_email( $user->user_email, $subject, $rendered_email['body'] );
				MessageLoggerService::log_message(
					null,
					$user_id,
					'email',
					$user->user_email,
					$subject,
					$rendered_email['body'],
					self::TYPE_USER_ACTIVATION,
					$email_sent ? 'sent' : 'failed'
				);
			}
		}

		return $sms_sent || $email_sent;
	}

	/**
	 * Send admin notification alerts (email/SMS) for a booking.
	 *
	 * @param int    $booking_id Booking ID.
	 * @param string $uuid       Booking UUID.
	 * @return bool True if admin notifications were processed or skipped due to settings/idempotency, false on error.
	 */
	public function send_admin_booking_notification( int $booking_id, string $uuid ): bool {
		global $wpdb;

		if ( MessageLoggerService::has_message( $booking_id, self::TYPE_ADMIN_BOOKING ) ) {
			error_log( sprintf( 'NotificationManager: Admin booking alert already sent for booking ID %d. Skipping.', $booking_id ) );
			return true;
		}

		$table_bookings = $wpdb->prefix . 'snippen_bookings';
		$table_junction = $wpdb->prefix . 'snippen_bookings_booking_objects';
		$table_objects  = $wpdb->prefix . 'snippen_booking_objects';

		$booking = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_bookings} WHERE id = %d", $booking_id ) );
		if ( ! $booking ) {
			error_log( sprintf( 'NotificationManager Error: Booking ID %d not found for admin alert.', $booking_id ) );
			return false;
		}

		$email_admin       = 'yes' === get_option( 'snippen_email_admin_booking_enabled', 'yes' );
		$sms_admin_enabled = 'yes' === get_option( 'snippen_sms_admin_booking_enabled', 'no' );

		if ( ! $email_admin && ! $sms_admin_enabled ) {
			return true;
		}

		// Fetch associated locales/objects
		$objs                 = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT o.name 
				 FROM {$table_junction} bo 
				 JOIN {$table_objects} o ON bo.booking_object_id = o.id 
				 WHERE bo.booking_id = %d",
				$booking_id
			)
		);
		$object_names         = implode( ' og ', $objs );
		$booking_time         = $this->get_booking_time( $booking );
		$sms_link             = add_query_arg( 'booking_uuid', $uuid, home_url( '/' ) );
		$admin_context        = $this->build_booking_context( $booking, $object_names, $booking_time, $sms_link );
		$template_service     = new NotificationTemplateService();
		$rendered_admin_email = $template_service->render_template( 'admin_booking', 'email', $admin_context );
		$rendered_admin_sms   = $template_service->render_template( 'admin_booking', 'sms', $admin_context );

		// Retrieve all admin users
		$admin_users = get_users(
			array(
				'capability' => Capabilities::MANAGE_BOOKINGS,
			)
		);

		$email_provider = $this->get_provider( 'email' );

		// 1. Send admin notification email alerts
		if ( $email_admin && $email_provider instanceof EmailProviderInterface && ! empty( $admin_users ) ) {
			$admin_emails = array();
			foreach ( $admin_users as $admin ) {
				if ( ! empty( $admin->user_email ) ) {
					$admin_emails[] = $admin->user_email;
				}
			}
			error_log( sprintf( 'NotificationManager: Active admins found for email alert: %d (%s)', count( $admin_emails ), implode( ', ', $admin_emails ) ) );

			if ( ! empty( $admin_emails ) ) {
				$subject = ! empty( $rendered_admin_email['subject'] ) ? $rendered_admin_email['subject'] : sprintf( __( 'Ny Bookingforespørsel - %s', 'snippen-booking' ), $object_names );
				$message = $rendered_admin_email['body'];

				foreach ( $admin_emails as $admin_email ) {
					try {
						error_log( sprintf( 'NotificationManager: Sending admin email to %s...', $admin_email ) );
						$sent = $email_provider->send_email( $admin_email, $subject, $message );
						MessageLoggerService::log_message(
							$booking_id,
							$booking->user_id ? (int) $booking->user_id : null,
							'email',
							$admin_email,
							$subject,
							$message,
							self::TYPE_ADMIN_BOOKING,
							$sent ? 'sent' : 'failed'
						);
						error_log( sprintf( 'NotificationManager: Admin email call finished for %s', $admin_email ) );
					} catch ( \Exception $e ) {
						error_log( 'NotificationManager Exception during admin email send: ' . $e->getMessage() );
					} catch ( \Throwable $t ) {
						error_log( 'NotificationManager Throwable during admin email send: ' . $t->getMessage() );
					}
				}
			}
		}

		// 2. Send admin notification SMS alerts
		if ( $sms_admin_enabled && ! empty( $admin_users ) ) {
			$provider_id  = get_option( 'snippen_active_notification_provider', 'keysms' );
			$sms_provider = $this->get_provider( $provider_id );

			if ( $sms_provider instanceof SmsProviderInterface && $sms_provider->is_configured() ) {
				$admin_phones = array();
				foreach ( $admin_users as $admin ) {
					$admin_phone = get_user_meta( $admin->ID, 'snippen_phone', true );
					if ( ! empty( $admin_phone ) ) {
						$admin_phones[] = $admin_phone;
					}
				}
				error_log( sprintf( 'NotificationManager: Active admins found for SMS alert: %d (%s)', count( $admin_phones ), implode( ', ', $admin_phones ) ) );

				if ( ! empty( $admin_phones ) ) {
					$admin_sms_message = $rendered_admin_sms['body'];

					foreach ( $admin_phones as $admin_phone ) {
						try {
							error_log( sprintf( 'NotificationManager: Sending admin SMS to %s...', $admin_phone ) );
							$sms_res = $sms_provider->send_sms( $admin_phone, $admin_sms_message );
							MessageLoggerService::log_message(
								$booking_id,
								$booking->user_id ? (int) $booking->user_id : null,
								'sms',
								$admin_phone,
								null,
								$admin_sms_message,
								self::TYPE_ADMIN_BOOKING,
								$this->get_sms_initial_status( $sms_res, $provider_id ),
								array( 'provider' => $provider_id )
							);
						} catch ( \Exception $e ) {
							error_log( 'NotificationManager Exception during admin SMS send: ' . $e->getMessage() );
						} catch ( \Throwable $t ) {
							error_log( 'NotificationManager Throwable during admin SMS send: ' . $t->getMessage() );
						}
					}
				}
			}
		}

		return true;
	}

	/**
	 * Send booking request notifications (to admins and the customer).
	 *
	 * @param int    $booking_id Booking ID.
	 * @param string $uuid       Booking UUID.
	 * @return bool True if customer notification succeeds, false otherwise.
	 */
	public function send_booking_notifications( int $booking_id, string $uuid ): bool {
		error_log( sprintf( 'NotificationManager: Preparing notifications for booking ID %d, UUID %s', $booking_id, $uuid ) );
		global $wpdb;

		$table_bookings = $wpdb->prefix . 'snippen_bookings';
		$table_junction = $wpdb->prefix . 'snippen_bookings_booking_objects';
		$table_objects  = $wpdb->prefix . 'snippen_booking_objects';

		$booking = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_bookings WHERE id = %d", $booking_id ) );
		if ( ! $booking ) {
			error_log( sprintf( 'NotificationManager Error: Booking ID %d not found.', $booking_id ) );
			return false;
		}

		// Fetch associated locales/objects
		$objs         = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT o.name 
				 FROM $table_junction bo 
				 JOIN $table_objects o ON bo.booking_object_id = o.id 
				 WHERE bo.booking_id = %d",
				$booking_id
			)
		);
		$object_names = implode( ' og ', $objs );
		error_log( sprintf( 'NotificationManager: Booking objects: %s', $object_names ) );

		$sms_enabled   = 'yes' === get_option( 'snippen_sms_booking_confirmation_enabled', 'no' );
		$email_enabled = 'yes' === get_option( 'snippen_email_booking_confirmation_enabled', 'yes' );

		// 1. Send admin notification alerts
		$this->send_admin_booking_notification( $booking_id, $uuid );

		// 2. Send customer confirmation using booking_confirmation NotificationTemplateService
		$booking_time = $this->get_booking_time( $booking );
		$sms_link     = add_query_arg( 'booking_uuid', $uuid, home_url( '/' ) );
		$sms_sent     = false;
		$email_sent   = false;

		$template_service = new NotificationTemplateService();
		$context          = $this->build_booking_context( $booking, $object_names, $booking_time, $sms_link );

		$rendered_sms   = $template_service->render_template( 'booking_confirmation', 'sms', $context );
		$rendered_email = $template_service->render_template( 'booking_confirmation', 'email', $context );

		if ( $sms_enabled && ! empty( $booking->customer_phone ) ) {
			$sms_message = $rendered_sms['body'];

			$provider_id = get_option( 'snippen_active_notification_provider', 'keysms' );
			$provider    = $this->get_provider( $provider_id );
			error_log( sprintf( 'NotificationManager: Active SMS sending starting with provider %s. Configured: %s', $provider_id, $provider && $provider->is_configured() ? 'yes' : 'no' ) );

			if ( $provider instanceof SmsProviderInterface && $provider->is_configured() ) {
				error_log( sprintf( 'NotificationManager: Sending SMS to %s...', $booking->customer_phone ) );
				$sms_sent = $provider->send_sms( $booking->customer_phone, $sms_message );
				MessageLoggerService::log_message(
					$booking_id,
					$booking->user_id ? (int) $booking->user_id : null,
					'sms',
					$booking->customer_phone,
					null,
					$sms_message,
					self::TYPE_BOOKING_CONFIRMATION,
					$this->get_sms_initial_status( $sms_sent, $provider_id ),
					array( 'provider' => $provider_id )
				);
				error_log( sprintf( 'NotificationManager: SMS send call returned %s', $sms_sent ? 'true' : 'false' ) );
				if ( ! $sms_sent ) {
					error_log( sprintf( 'NotificationManager: Failed to dispatch SMS via %s.', $provider_id ) );
				}
			}
		}

		// Customer Email Fallback/Direct
		if ( $email_enabled || ( $sms_enabled && ! $sms_sent ) ) {
			$email_provider = $this->get_provider( 'email' );
			if ( $email_provider instanceof EmailProviderInterface ) {
				$subject      = ! empty( $rendered_email['subject'] ) ? $rendered_email['subject'] : __( 'Bekreftelse på din bookingforespørsel', 'snippen-booking' );
				$mail_message = $rendered_email['body'];

				$recipient = $booking->customer_email;
				if ( empty( $recipient ) ) {
					$user = get_userdata( $booking->user_id );
					if ( $user ) {
						$recipient = $user->user_email;
					}
				}
				error_log( sprintf( 'NotificationManager: Attempting customer email fallback/direct to recipient %s', $recipient ?: 'not set' ) );

				if ( ! empty( $recipient ) ) {
					try {
						error_log( sprintf( 'NotificationManager: Sending customer email fallback/direct to %s...', $recipient ) );
						$email_sent = $email_provider->send_email( $recipient, $subject, $mail_message );
						MessageLoggerService::log_message(
							$booking_id,
							$booking->user_id ? (int) $booking->user_id : null,
							'email',
							$recipient,
							$subject,
							$mail_message,
							self::TYPE_BOOKING_CONFIRMATION,
							$email_sent ? 'sent' : 'failed'
						);
						error_log( sprintf( 'NotificationManager: Customer email call finished with result: %s', $email_sent ? 'true' : 'false' ) );
					} catch ( \Exception $e ) {
						error_log( 'NotificationManager Exception during customer email fallback: ' . $e->getMessage() );
					} catch ( \Throwable $t ) {
						error_log( 'NotificationManager Throwable during customer email fallback: ' . $t->getMessage() );
					}
				}
			}
		}

		return $sms_sent || $email_sent;
	}

	/**
	 * Send payment reminder notification to customer for a booking.
	 *
	 * @param int $booking_id  Booking ID.
	 * @param int $days_before Interval days before booking date (optional).
	 * @return bool True if SMS or email was sent successfully, false otherwise.
	 */
	public function send_payment_reminder( int $booking_id, int $days_before = 0 ): bool {
		error_log( sprintf( 'NotificationManager: Preparing payment reminder for booking ID %d (%d days before)', $booking_id, $days_before ) );
		global $wpdb;

		$table_bookings = $wpdb->prefix . 'snippen_bookings';
		$table_junction = $wpdb->prefix . 'snippen_bookings_booking_objects';
		$table_objects  = $wpdb->prefix . 'snippen_booking_objects';

		$booking = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_bookings} WHERE id = %d", $booking_id ) );
		if ( ! $booking ) {
			error_log( sprintf( 'NotificationManager Error: Booking ID %d not found for payment reminder.', $booking_id ) );
			return false;
		}

		// Fetch associated locales/objects
		$objs         = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT o.name 
				 FROM {$table_junction} bo 
				 JOIN {$table_objects} o ON bo.booking_object_id = o.id 
				 WHERE bo.booking_id = %d",
				$booking_id
			)
		);
		$object_names = implode( ' og ', $objs );

		$sms_enabled   = 'yes' === get_option( 'snippen_sms_payment_reminder_enabled', 'no' );
		$email_enabled = 'yes' === get_option( 'snippen_email_payment_reminder_enabled', 'yes' );

		$email_provider   = $this->get_provider( 'email' );
		$template_service = new NotificationTemplateService();

		// Fetch booking time string
		$booking_time = '';
		if ( ! empty( $booking->booking_snapshot ) ) {
			$snapshot = json_decode( $booking->booking_snapshot, true );
			if ( is_array( $snapshot ) && ! empty( $snapshot['time_range_formatted'] ) ) {
				$booking_time = $snapshot['time_range_formatted'];
			}
		}
		if ( empty( $booking_time ) && ! empty( $booking->slot_id ) ) {
			$table_slots = $wpdb->prefix . 'snippen_time_slots';
			$slot        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_slots} WHERE id = %d", $booking->slot_id ) );
			if ( $slot ) {
				$booking_time = sprintf( '%s - %s', date_i18n( 'H:i', strtotime( $slot->start_time ) ), date_i18n( 'H:i', strtotime( $slot->end_time ) ) );
			}
		}

		$booking_url = add_query_arg( 'booking_uuid', $booking->uuid, home_url( '/' ) );
		$context     = $this->build_booking_context( $booking, $object_names, $booking_time, $booking_url );

		$rendered_sms   = $template_service->render_template( 'payment_reminder', 'sms', $context );
		$rendered_email = $template_service->render_template( 'payment_reminder', 'email', $context );

		$sms_sent   = false;
		$email_sent = false;

		// 1. Send SMS reminder
		if ( $sms_enabled && ! empty( $booking->customer_phone ) ) {
			$sms_sent = $this->dispatch_sms(
				$booking_id,
				$booking->user_id ? (int) $booking->user_id : null,
				$booking->customer_phone,
				$rendered_sms['body'],
				self::TYPE_PAYMENT_REMINDER,
				array( 'days_before' => $days_before )
			);
		}

		// 2. Send Email reminder
		if ( $email_enabled || ( $sms_enabled && ! $sms_sent ) ) {
			if ( $email_provider instanceof EmailProviderInterface ) {
				$recipient = $booking->customer_email;
				if ( empty( $recipient ) && ! empty( $booking->user_id ) ) {
					$user = get_userdata( $booking->user_id );
					if ( $user ) {
						$recipient = $user->user_email;
					}
				}

				if ( ! empty( $recipient ) ) {
					$subject    = ! empty( $rendered_email['subject'] ) ? $rendered_email['subject'] : __( 'Betalingspåminnelse for din booking', 'snippen-booking' );
					$email_sent = $email_provider->send_email( $recipient, $subject, $rendered_email['body'] );
					MessageLoggerService::log_message(
						$booking_id,
						$booking->user_id ? (int) $booking->user_id : null,
						'email',
						$recipient,
						$subject,
						$rendered_email['body'],
						self::TYPE_PAYMENT_REMINDER,
						$email_sent ? 'sent' : 'failed',
						array( 'days_before' => $days_before )
					);
				}
			}
		}

		return $sms_sent || $email_sent;
	}

	/**
	 * Send notification to admins when a user uploads payment receipt
	 *
	 * @param int $booking_id Booking ID.
	 * @return bool True if at least one notification sent successfully.
	 */
	public function send_payment_receipt_uploaded_notification( int $booking_id ): bool {
		global $wpdb;

		$table_bookings = $wpdb->prefix . 'snippen_bookings';
		$table_junction = $wpdb->prefix . 'snippen_bookings_booking_objects';
		$table_objects  = $wpdb->prefix . 'snippen_booking_objects';

		$booking = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_bookings} WHERE id = %d AND deleted_at IS NULL", $booking_id ) );

		if ( ! $booking ) {
			return false;
		}

		$email_enabled = get_option( 'snippen_email_payment_receipt_uploaded_enabled', 'yes' ) === 'yes';
		$sms_enabled   = get_option( 'snippen_sms_payment_receipt_uploaded_enabled', 'no' ) === 'yes';

		if ( ! $email_enabled && ! $sms_enabled ) {
			return false;
		}

		// Fetch associated locales/objects
		$objs = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT o.name 
				 FROM {$table_junction} bo 
				 JOIN {$table_objects} o ON bo.booking_object_id = o.id 
				 WHERE bo.booking_id = %d",
				$booking_id
			)
		);

		if ( empty( $objs ) ) {
			$table_booking_objects = $wpdb->prefix . 'snippen_booking_booking_objects';
			$objs                  = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT o.name 
					 FROM {$table_booking_objects} bo 
					 JOIN {$table_objects} o ON bo.booking_object_id = o.id 
					 WHERE bo.booking_id = %d",
					$booking_id
				)
			);
		}

		if ( empty( $objs ) && ! empty( $booking->booking_snapshot ) ) {
			$snapshot = json_decode( $booking->booking_snapshot, true );
			if ( is_array( $snapshot ) && ! empty( $snapshot['objects'] ) ) {
				$objs = array_column( $snapshot['objects'], 'name' );
			}
		}

		$object_names = implode( ' og ', $objs );

		// Fetch booking time string
		$booking_time = '';
		if ( ! empty( $booking->booking_snapshot ) ) {
			$snapshot = json_decode( $booking->booking_snapshot, true );
			if ( is_array( $snapshot ) && ! empty( $snapshot['time_range_formatted'] ) ) {
				$booking_time = $snapshot['time_range_formatted'];
			}
		}
		if ( empty( $booking_time ) && ! empty( $booking->slot_id ) ) {
			$table_slots = $wpdb->prefix . 'snippen_time_slots';
			$slot        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_slots} WHERE id = %d", $booking->slot_id ) );
			if ( $slot ) {
				$booking_time = sprintf( '%s - %s', date_i18n( 'H:i', strtotime( $slot->start_time ) ), date_i18n( 'H:i', strtotime( $slot->end_time ) ) );
			}
		}

		$booking_url = add_query_arg( 'booking_uuid', $booking->uuid, home_url( '/' ) );
		$context     = $this->build_booking_context( $booking, $object_names, $booking_time, $booking_url );

		$template_service = new NotificationTemplateService();
		$rendered_sms     = $template_service->render_template( 'payment_receipt_uploaded', 'sms', $context );
		$rendered_email   = $template_service->render_template( 'payment_receipt_uploaded', 'email', $context );

		$admin_emails = get_option( 'snippen_payment_admin_emails', '' );
		if ( empty( $admin_emails ) ) {
			$admin_emails = get_option( 'admin_email' );
		}

		$admin_email_list = array_filter( array_map( 'trim', explode( ',', (string) $admin_emails ) ) );

		$sms_sent   = false;
		$email_sent = false;

		// 1. Email notification
		if ( $email_enabled && ! empty( $admin_email_list ) ) {
			$email_provider = $this->get_provider( 'email' );
			if ( $email_provider instanceof EmailProviderInterface ) {
				$subject = ! empty( $rendered_email['subject'] ) ? $rendered_email['subject'] : __( 'Ny betalingskvittering lastet opp', 'snippen-booking' );
				foreach ( $admin_email_list as $admin_email ) {
					$sent = $email_provider->send_email( $admin_email, $subject, $rendered_email['body'] );
					MessageLoggerService::log_message(
						$booking_id,
						$booking->user_id ? (int) $booking->user_id : null,
						'email',
						$admin_email,
						$subject,
						$rendered_email['body'],
						self::TYPE_PAYMENT_RECEIPT_UPLOADED,
						$sent ? 'sent' : 'failed'
					);
					if ( $sent ) {
						$email_sent = true;
					}
				}
			}
		}

		// 2. SMS notification
		if ( $sms_enabled ) {
			$admin_users  = get_users( array( 'role' => 'administrator' ) );
			$admin_phones = array();
			foreach ( $admin_users as $admin ) {
				$phone = get_user_meta( $admin->ID, 'snippen_phone', true );
				if ( ! empty( $phone ) ) {
					$admin_phones[] = $phone;
				}
			}

			if ( ! empty( $admin_phones ) ) {
				$provider_id  = get_option( 'snippen_active_notification_provider', 'keysms' );
				$sms_provider = $this->get_provider( $provider_id );
				if ( $sms_provider instanceof SmsProviderInterface && $sms_provider->is_configured() ) {
					foreach ( $admin_phones as $admin_phone ) {
						$sent = $sms_provider->send_sms( $admin_phone, $rendered_sms['body'] );
						MessageLoggerService::log_message(
							$booking_id,
							$booking->user_id ? (int) $booking->user_id : null,
							'sms',
							$admin_phone,
							null,
							$rendered_sms['body'],
							self::TYPE_PAYMENT_RECEIPT_UPLOADED,
							$this->get_sms_initial_status( $sent, $provider_id ),
							array( 'provider' => $provider_id )
						);
						if ( $sent ) {
							$sms_sent = true;
						}
					}
				}
			}
		}

		return $email_sent || $sms_sent;
	}

	/**
	 * Send notification to customer when booking is confirmed/approved by admin.
	 *
	 * @param int $booking_id Booking ID.
	 * @return bool True if at least one notification was sent successfully.
	 */
	public function send_booking_confirmed_notification( int $booking_id ): bool {
		global $wpdb;

		$table_bookings = $wpdb->prefix . 'snippen_bookings';
		$table_junction = $wpdb->prefix . 'snippen_bookings_booking_objects';
		$table_objects  = $wpdb->prefix . 'snippen_booking_objects';

		$booking = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_bookings} WHERE id = %d AND deleted_at IS NULL", $booking_id ) );
		if ( ! $booking ) {
			return false;
		}

		if ( MessageLoggerService::has_message( $booking_id, self::TYPE_BOOKING_CONFIRMED ) ) {
			error_log( sprintf( 'NotificationManager: booking_confirmed notification already sent for booking ID %d. Skipping.', $booking_id ) );
			return true;
		}

		$sms_enabled   = 'yes' === get_option( 'snippen_sms_booking_confirmed_enabled', 'no' );
		$email_enabled = 'yes' === get_option( 'snippen_email_booking_confirmed_enabled', 'yes' );

		error_log( sprintf( 'NotificationManager: Preparing booking_confirmed notification for booking ID %d, UUID %s', $booking_id, $booking->uuid ) );
		error_log( sprintf( 'NotificationManager: booking_confirmed settings - SMS enabled: %s, Email enabled: %s', $sms_enabled ? 'yes' : 'no', $email_enabled ? 'yes' : 'no' ) );

		if ( ! $sms_enabled && ! $email_enabled ) {
			error_log( sprintf( 'NotificationManager: Both SMS and email disabled for booking_confirmed (booking ID %d). Skipping.', $booking_id ) );
			return false;
		}

		// Fetch associated locales/objects
		$objs         = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT o.name 
				 FROM {$table_junction} bo 
				 JOIN {$table_objects} o ON bo.booking_object_id = o.id 
				 WHERE bo.booking_id = %d",
				$booking_id
			)
		);
		$object_names = implode( ' og ', $objs );

		// Fetch booking time string
		$booking_time = '';
		if ( ! empty( $booking->booking_snapshot ) ) {
			$snapshot = json_decode( $booking->booking_snapshot, true );
			if ( is_array( $snapshot ) && ! empty( $snapshot['time_range_formatted'] ) ) {
				$booking_time = $snapshot['time_range_formatted'];
			}
		}
		if ( empty( $booking_time ) && ! empty( $booking->slot_id ) ) {
			$table_slots = $wpdb->prefix . 'snippen_time_slots';
			$slot        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_slots} WHERE id = %d", $booking->slot_id ) );
			if ( $slot ) {
				$booking_time = sprintf( '%s - %s', date_i18n( 'H:i', strtotime( $slot->start_time ) ), date_i18n( 'H:i', strtotime( $slot->end_time ) ) );
			}
		}

		$booking_url = add_query_arg( 'booking_uuid', $booking->uuid, home_url( '/' ) );
		$context     = $this->build_booking_context( $booking, $object_names, $booking_time, $booking_url );

		$template_service = new NotificationTemplateService();
		$rendered_sms     = $template_service->render_template( 'booking_confirmed', 'sms', $context );
		$rendered_email   = $template_service->render_template( 'booking_confirmed', 'email', $context );

		$sms_sent   = false;
		$email_sent = false;

		$phone = ! empty( $booking->customer_phone ) ? $booking->customer_phone : '';
		if ( empty( $phone ) && ! empty( $booking->user_id ) ) {
			$phone = (string) get_user_meta( $booking->user_id, 'snippen_phone', true );
		}

		if ( $sms_enabled && ! empty( $phone ) ) {
			$provider_id  = get_option( 'snippen_active_notification_provider', 'keysms' );
			$sms_provider = $this->get_provider( $provider_id );
			error_log( sprintf( 'NotificationManager: Active booking_confirmed SMS sending starting with provider %s. Configured: %s', $provider_id, $sms_provider && $sms_provider->is_configured() ? 'yes' : 'no' ) );
			if ( $sms_provider instanceof SmsProviderInterface && $sms_provider->is_configured() ) {
				error_log( sprintf( 'NotificationManager: Sending booking_confirmed SMS to %s...', $phone ) );
				$sms_sent = $sms_provider->send_sms( $phone, $rendered_sms['body'] );
				MessageLoggerService::log_message(
					$booking_id,
					$booking->user_id ? (int) $booking->user_id : null,
					'sms',
					$phone,
					null,
					$rendered_sms['body'],
					self::TYPE_BOOKING_CONFIRMED,
					$this->get_sms_initial_status( $sms_sent, $provider_id ),
					array( 'provider' => $provider_id )
				);
				error_log( sprintf( 'NotificationManager: booking_confirmed SMS send call returned %s', $sms_sent ? 'true' : 'false' ) );
				if ( ! $sms_sent ) {
					error_log( sprintf( 'NotificationManager: Failed to dispatch booking_confirmed SMS via %s.', $provider_id ) );
				}
			} else {
				error_log( sprintf( 'NotificationManager: SMS provider %s not configured or invalid.', $provider_id ) );
			}
		} elseif ( $sms_enabled && empty( $phone ) ) {
			error_log( sprintf( 'NotificationManager: booking_confirmed SMS skipped - missing phone number for booking ID %d', $booking_id ) );
		}

		$recipient = ! empty( $booking->customer_email ) ? $booking->customer_email : '';
		if ( empty( $recipient ) && ! empty( $booking->user_id ) ) {
			$user = get_userdata( $booking->user_id );
			if ( $user ) {
				$recipient = $user->user_email;
			}
		}

		if ( $email_enabled && ! empty( $recipient ) ) {
			$email_provider = $this->get_provider( 'email' );
			if ( $email_provider instanceof EmailProviderInterface ) {
				$subject = ! empty( $rendered_email['subject'] ) ? $rendered_email['subject'] : __( 'Din reservasjon er godkjent og bekreftet', 'snippen-booking' );
				error_log( sprintf( 'NotificationManager: Sending booking_confirmed email to %s...', $recipient ) );
				$email_sent = $email_provider->send_email( $recipient, $subject, $rendered_email['body'] );
				MessageLoggerService::log_message(
					$booking_id,
					$booking->user_id ? (int) $booking->user_id : null,
					'email',
					$recipient,
					$subject,
					$rendered_email['body'],
					self::TYPE_BOOKING_CONFIRMED,
					$email_sent ? 'sent' : 'failed'
				);
				error_log( sprintf( 'NotificationManager: booking_confirmed email send call returned %s', $email_sent ? 'true' : 'false' ) );
			}
		} elseif ( $email_enabled && empty( $recipient ) ) {
			error_log( sprintf( 'NotificationManager: booking_confirmed email skipped - missing email recipient for booking ID %d', $booking_id ) );
		}

		return $sms_sent || $email_sent;
	}

	/**
	 * Send notification to customer when payment is registered as PAID.
	 *
	 * @param int $booking_id Booking ID.
	 * @return bool True if at least one notification was sent successfully.
	 */
	public function send_payment_received_notification( int $booking_id ): bool {
		global $wpdb;

		$table_bookings = $wpdb->prefix . 'snippen_bookings';
		$table_junction = $wpdb->prefix . 'snippen_bookings_booking_objects';
		$table_objects  = $wpdb->prefix . 'snippen_booking_objects';

		$booking = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_bookings} WHERE id = %d AND deleted_at IS NULL", $booking_id ) );
		if ( ! $booking ) {
			return false;
		}

		$sms_enabled   = 'yes' === get_option( 'snippen_sms_payment_received_enabled', 'no' );
		$email_enabled = 'yes' === get_option( 'snippen_email_payment_received_enabled', 'yes' );

		if ( ! $sms_enabled && ! $email_enabled ) {
			return false;
		}

		// Fetch associated locales/objects
		$objs         = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT o.name 
				 FROM {$table_junction} bo 
				 JOIN {$table_objects} o ON bo.booking_object_id = o.id 
				 WHERE bo.booking_id = %d",
				$booking_id
			)
		);
		$object_names = implode( ' og ', $objs );

		// Fetch booking time string
		$booking_time = '';
		if ( ! empty( $booking->booking_snapshot ) ) {
			$snapshot = json_decode( $booking->booking_snapshot, true );
			if ( is_array( $snapshot ) && ! empty( $snapshot['time_range_formatted'] ) ) {
				$booking_time = $snapshot['time_range_formatted'];
			}
		}
		if ( empty( $booking_time ) && ! empty( $booking->slot_id ) ) {
			$table_slots = $wpdb->prefix . 'snippen_time_slots';
			$slot        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_slots} WHERE id = %d", $booking->slot_id ) );
			if ( $slot ) {
				$booking_time = sprintf( '%s - %s', date_i18n( 'H:i', strtotime( $slot->start_time ) ), date_i18n( 'H:i', strtotime( $slot->end_time ) ) );
			}
		}

		$booking_url = add_query_arg( 'booking_uuid', $booking->uuid, home_url( '/' ) );
		$context     = $this->build_booking_context( $booking, $object_names, $booking_time, $booking_url );

		$template_service = new NotificationTemplateService();
		$rendered_sms     = $template_service->render_template( 'payment_received', 'sms', $context );
		$rendered_email   = $template_service->render_template( 'payment_received', 'email', $context );

		$sms_sent   = false;
		$email_sent = false;

		$phone = ! empty( $booking->customer_phone ) ? $booking->customer_phone : '';
		if ( empty( $phone ) && ! empty( $booking->user_id ) ) {
			$phone = (string) get_user_meta( $booking->user_id, 'snippen_phone', true );
		}

		if ( $sms_enabled && ! empty( $phone ) ) {
			$provider_id  = get_option( 'snippen_active_notification_provider', 'keysms' );
			$sms_provider = $this->get_provider( $provider_id );
			if ( $sms_provider instanceof SmsProviderInterface && $sms_provider->is_configured() ) {
				$sms_sent = $sms_provider->send_sms( $phone, $rendered_sms['body'] );
				MessageLoggerService::log_message(
					$booking_id,
					$booking->user_id ? (int) $booking->user_id : null,
					'sms',
					$phone,
					null,
					$rendered_sms['body'],
					self::TYPE_PAYMENT_RECEIVED,
					$this->get_sms_initial_status( $sms_sent, $provider_id ),
					array( 'provider' => $provider_id )
				);
			}
		}

		$recipient = ! empty( $booking->customer_email ) ? $booking->customer_email : '';
		if ( empty( $recipient ) && ! empty( $booking->user_id ) ) {
			$user = get_userdata( $booking->user_id );
			if ( $user ) {
				$recipient = $user->user_email;
			}
		}

		if ( $email_enabled && ! empty( $recipient ) ) {
			$email_provider = $this->get_provider( 'email' );
			if ( $email_provider instanceof EmailProviderInterface ) {
				$subject    = ! empty( $rendered_email['subject'] ) ? $rendered_email['subject'] : __( 'Betaling bekreftet', 'snippen-booking' );
				$email_sent = $email_provider->send_email( $recipient, $subject, $rendered_email['body'] );
				MessageLoggerService::log_message(
					$booking_id,
					$booking->user_id ? (int) $booking->user_id : null,
					'email',
					$recipient,
					$subject,
					$rendered_email['body'],
					self::TYPE_PAYMENT_RECEIVED,
					$email_sent ? 'sent' : 'failed'
				);
			}
		}

		return $sms_sent || $email_sent;
	}

	/**
	 * Build common placeholder context array for a booking.
	 *
	 * @param object $booking          Booking database row.
	 * @param string $object_names     Comma/and-separated object names.
	 * @param string $booking_time     Formatted booking time range.
	 * @param string $booking_url      Full booking URL.
	 * @param string $rejection_reason Optional rejection reason.
	 * @return array
	 */
	private function build_booking_context( $booking, string $object_names, string $booking_time, string $booking_url, string $rejection_reason = '' ): array {
		return BookingContextBuilder::build(
			$booking,
			array(
				'object_names'     => $object_names,
				'booking_time'     => $booking_time,
				'booking_url'      => $booking_url,
				'rejection_reason' => $rejection_reason,
			)
		);
	}

	/**
	 * Get formatted booking time string.
	 *
	 * @param object $booking Booking DB object.
	 * @return string Formatted time range or empty string.
	 */
	private function get_booking_time( $booking ): string {
		global $wpdb;

		$booking_time = '';
		if ( ! empty( $booking->booking_snapshot ) ) {
			$snapshot = json_decode( $booking->booking_snapshot, true );
			if ( is_array( $snapshot ) && ! empty( $snapshot['time_range_formatted'] ) ) {
				$booking_time = $snapshot['time_range_formatted'];
			}
		}
		if ( empty( $booking_time ) && ! empty( $booking->slot_id ) ) {
			$table_slots = $wpdb->prefix . 'snippen_time_slots';
			$slot        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_slots} WHERE id = %d", $booking->slot_id ) );
			if ( $slot ) {
				$booking_time = sprintf( '%s - %s', date_i18n( 'H:i', strtotime( $slot->start_time ) ), date_i18n( 'H:i', strtotime( $slot->end_time ) ) );
			}
		}

		return $booking_time;
	}

	/**
	 * Send notification to customer when booking is rejected by admin/board.
	 *
	 * @param int    $booking_id       Booking ID.
	 * @param string $rejection_reason Optional rejection reason.
	 * @return bool True if at least one notification was sent successfully.
	 */
	public function send_booking_rejected_notification( int $booking_id, string $rejection_reason = '' ): bool {
		global $wpdb;

		$table_bookings = $wpdb->prefix . 'snippen_bookings';
		$table_junction = $wpdb->prefix . 'snippen_bookings_booking_objects';
		$table_objects  = $wpdb->prefix . 'snippen_booking_objects';

		$booking = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_bookings} WHERE id = %d AND deleted_at IS NULL", $booking_id ) );
		if ( ! $booking ) {
			return false;
		}

		$sms_enabled   = 'yes' === get_option( 'snippen_sms_booking_rejected_enabled', 'no' );
		$email_enabled = 'yes' === get_option( 'snippen_email_booking_rejected_enabled', 'yes' );

		if ( ! $sms_enabled && ! $email_enabled ) {
			return false;
		}

		// Fetch associated locales/objects
		$objs = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT o.name 
				 FROM {$table_junction} bo 
				 JOIN {$table_objects} o ON bo.booking_object_id = o.id 
				 WHERE bo.booking_id = %d",
				$booking_id
			)
		);
		if ( empty( $objs ) ) {
			$table_booking_objects = $wpdb->prefix . 'snippen_booking_booking_objects';
			$objs                  = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT o.name 
					 FROM {$table_booking_objects} bo 
					 JOIN {$table_objects} o ON bo.booking_object_id = o.id 
					 WHERE bo.booking_id = %d",
					$booking_id
				)
			);
		}
		if ( empty( $objs ) && ! empty( $booking->booking_snapshot ) ) {
			$snapshot = json_decode( $booking->booking_snapshot, true );
			if ( is_array( $snapshot ) && ! empty( $snapshot['objects'] ) ) {
				$objs = array_column( $snapshot['objects'], 'name' );
			}
		}
		$object_names = implode( ' og ', $objs );

		// Fetch booking time string
		$booking_time = '';
		if ( ! empty( $booking->booking_snapshot ) ) {
			$snapshot = json_decode( $booking->booking_snapshot, true );
			if ( is_array( $snapshot ) && ! empty( $snapshot['time_range_formatted'] ) ) {
				$booking_time = $snapshot['time_range_formatted'];
			}
		}
		if ( empty( $booking_time ) && ! empty( $booking->slot_id ) ) {
			$table_slots = $wpdb->prefix . 'snippen_time_slots';
			$slot        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_slots} WHERE id = %d", $booking->slot_id ) );
			if ( $slot ) {
				$booking_time = sprintf( '%s - %s', date_i18n( 'H:i', strtotime( $slot->start_time ) ), date_i18n( 'H:i', strtotime( $slot->end_time ) ) );
			}
		}

		$booking_url = add_query_arg( 'booking_uuid', $booking->uuid, home_url( '/' ) );
		$context     = $this->build_booking_context( $booking, $object_names, $booking_time, $booking_url, $rejection_reason );

		$template_service = new NotificationTemplateService();
		$rendered_sms     = $template_service->render_template( 'booking_rejected', 'sms', $context );
		$rendered_email   = $template_service->render_template( 'booking_rejected', 'email', $context );

		$sms_sent   = false;
		$email_sent = false;

		$phone = ! empty( $booking->customer_phone ) ? $booking->customer_phone : '';
		if ( empty( $phone ) && ! empty( $booking->user_id ) ) {
			$phone = (string) get_user_meta( $booking->user_id, 'snippen_phone', true );
		}

		if ( $sms_enabled && ! empty( $phone ) ) {
			$provider_id  = get_option( 'snippen_active_notification_provider', 'keysms' );
			$sms_provider = $this->get_provider( $provider_id );
			if ( $sms_provider instanceof SmsProviderInterface && $sms_provider->is_configured() ) {
				$sms_sent = $sms_provider->send_sms( $phone, $rendered_sms['body'] );
				MessageLoggerService::log_message(
					$booking_id,
					$booking->user_id ? (int) $booking->user_id : null,
					'sms',
					$phone,
					null,
					$rendered_sms['body'],
					self::TYPE_BOOKING_REJECTED,
					$this->get_sms_initial_status( $sms_sent, $provider_id ),
					array( 'provider' => $provider_id )
				);
			}
		}

		$recipient = ! empty( $booking->customer_email ) ? $booking->customer_email : '';
		if ( empty( $recipient ) && ! empty( $booking->user_id ) ) {
			$user = get_userdata( $booking->user_id );
			if ( $user ) {
				$recipient = $user->user_email;
			}
		}

		if ( $email_enabled && ! empty( $recipient ) ) {
			$email_provider = $this->get_provider( 'email' );
			if ( $email_provider instanceof EmailProviderInterface ) {
				$subject    = ! empty( $rendered_email['subject'] ) ? $rendered_email['subject'] : __( 'Reservasjonsforespørsel avslått', 'snippen-booking' );
				$email_sent = $email_provider->send_email( $recipient, $subject, $rendered_email['body'] );
				MessageLoggerService::log_message(
					$booking_id,
					$booking->user_id ? (int) $booking->user_id : null,
					'email',
					$recipient,
					$subject,
					$rendered_email['body'],
					self::TYPE_BOOKING_REJECTED,
					$email_sent ? 'sent' : 'failed'
				);
			}
		}

		return $sms_sent || $email_sent;
	}

	/**
	 * Send notification to customer when door code is updated.
	 *
	 * @param int    $booking_id
	 * @param string $door_code
	 * @param string $old_code
	 * @return bool
	 */
	public function send_door_code_updated_notification( int $booking_id, string $door_code, string $old_code = '' ): bool {
		global $wpdb;

		$table_bookings = $wpdb->prefix . 'snippen_bookings';
		$booking        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_bookings} WHERE id = %d AND deleted_at IS NULL", $booking_id ) );
		if ( ! $booking ) {
			return false;
		}

		$sms_enabled   = 'yes' === get_option( 'snippen_sms_door_code_updated_enabled', 'yes' );
		$email_enabled = 'yes' === get_option( 'snippen_email_door_code_updated_enabled', 'yes' );

		if ( ! $sms_enabled && ! $email_enabled ) {
			return false;
		}

		$object_names = $this->get_booking_object_names( $booking_id, $booking );
		$booking_time = $this->get_booking_time( $booking );
		$booking_url  = add_query_arg( 'booking_uuid', $booking->uuid, home_url( '/' ) );

		$window                               = \SnippenBooking\Service\DoorCodeService::get_access_window( $booking );
		$context                              = $this->build_booking_context( $booking, $object_names, $booking_time, $booking_url );
		$context['door_code']                 = $door_code;
		$context['door_code_valid_from']      = $window['valid_from'];
		$context['door_code_valid_to']        = $window['valid_to'];
		$context['door_code_validity_period'] = $window['validity_period'];

		$template_service = new NotificationTemplateService();
		$rendered_sms     = $template_service->render_template( 'door_code_updated', 'sms', $context );
		$rendered_email   = $template_service->render_template( 'door_code_updated', 'email', $context );

		$log_metadata = array(
			'door_code'            => $door_code,
			'calc_start'           => isset( $window['calc_start'] ) ? (int) $window['calc_start'] : 0,
			'calc_end'             => isset( $window['calc_end'] ) ? (int) $window['calc_end'] : 0,
			'door_code_valid_from' => (string) ( $window['valid_from'] ?? '' ),
			'door_code_valid_to'   => (string) ( $window['valid_to'] ?? '' ),
		);

		$sms_sent   = false;
		$email_sent = false;

		$phone = ! empty( $booking->customer_phone ) ? $booking->customer_phone : '';
		if ( empty( $phone ) && ! empty( $booking->user_id ) ) {
			$user = get_userdata( $booking->user_id );
			if ( $user ) {
				$phone = get_user_meta( $user->ID, 'phone', true ) ?: ( get_user_meta( $user->ID, 'billing_phone', true ) ?: '' );
			}
		}

		if ( $sms_enabled && ! empty( $phone ) && ! empty( $rendered_sms['body'] ) ) {
			$sms_sent = $this->dispatch_sms(
				$booking_id,
				$booking->user_id ? (int) $booking->user_id : null,
				$phone,
				$rendered_sms['body'],
				self::TYPE_DOOR_CODE_UPDATED,
				$log_metadata
			);
		}

		$recipient = ! empty( $booking->customer_email ) ? $booking->customer_email : '';
		if ( empty( $recipient ) && ! empty( $booking->user_id ) ) {
			$user = get_userdata( $booking->user_id );
			if ( $user ) {
				$recipient = $user->user_email;
			}
		}

		if ( $email_enabled && ! empty( $recipient ) && ! empty( $rendered_email['body'] ) ) {
			$email_provider = $this->get_provider( 'email' );
			if ( $email_provider instanceof EmailProviderInterface ) {
				$subject    = ! empty( $rendered_email['subject'] ) ? $rendered_email['subject'] : sprintf( __( 'Dørkode for din booking - %s', 'snippen-booking' ), $object_names );
				$email_sent = $email_provider->send_email( $recipient, $subject, $rendered_email['body'] );

				MessageLoggerService::log_message(
					$booking_id,
					$booking->user_id ? (int) $booking->user_id : null,
					'email',
					$recipient,
					$subject,
					$rendered_email['body'],
					self::TYPE_DOOR_CODE_UPDATED,
					$email_sent ? 'sent' : 'failed',
					$log_metadata
				);
			}
		}

		return $sms_sent || $email_sent;
	}

	/**
	 * Send post-rental feedback questionnaire to customer via SMS and/or email.
	 *
	 * @param int $booking_id Booking ID.
	 * @return array{sent: bool, sms_sent: bool, email_sent: bool} Dispatch result per channel.
	 */
	public function send_rental_feedback_notification( int $booking_id ): array {
		global $wpdb;

		$result = array(
			'sent'       => false,
			'sms_sent'   => false,
			'email_sent' => false,
		);

		$table_bookings = $wpdb->prefix . 'snippen_bookings';
		$booking        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_bookings} WHERE id = %d AND deleted_at IS NULL", $booking_id ) );
		if ( ! $booking ) {
			return $result;
		}

		$sms_enabled   = 'yes' === get_option( 'snippen_sms_rental_feedback_enabled', 'yes' );
		$email_enabled = 'yes' === get_option( 'snippen_email_rental_feedback_enabled', 'yes' );

		if ( ! $sms_enabled && ! $email_enabled ) {
			return $result;
		}

		$object_names = $this->get_booking_object_names( $booking_id, $booking );
		$booking_time = $this->get_booking_time( $booking );
		$booking_url  = add_query_arg( 'booking_uuid', $booking->uuid, home_url( '/' ) );
		$context      = $this->build_booking_context( $booking, $object_names, $booking_time, $booking_url );

		$template_service = new NotificationTemplateService();
		$rendered_sms     = $template_service->render_template( self::TYPE_RENTAL_FEEDBACK, 'sms', $context );
		$rendered_email   = $template_service->render_template( self::TYPE_RENTAL_FEEDBACK, 'email', $context );

		$phone = ! empty( $booking->customer_phone ) ? $booking->customer_phone : '';
		if ( empty( $phone ) && ! empty( $booking->user_id ) ) {
			$user = get_userdata( $booking->user_id );
			if ( $user ) {
				$phone = get_user_meta( $user->ID, 'snippen_phone', true ) ?: ( get_user_meta( $user->ID, 'phone', true ) ?: ( get_user_meta( $user->ID, 'billing_phone', true ) ?: '' ) );
			}
		}

		if ( $sms_enabled && ! empty( $phone ) && ! empty( $rendered_sms['body'] ) ) {
			$result['sms_sent'] = $this->dispatch_sms(
				$booking_id,
				$booking->user_id ? (int) $booking->user_id : null,
				$phone,
				$rendered_sms['body'],
				self::TYPE_RENTAL_FEEDBACK
			);
		}

		$recipient = ! empty( $booking->customer_email ) ? $booking->customer_email : '';
		if ( empty( $recipient ) && ! empty( $booking->user_id ) ) {
			$user = get_userdata( $booking->user_id );
			if ( $user ) {
				$recipient = $user->user_email;
			}
		}

		if ( $email_enabled && ! empty( $recipient ) && ! empty( $rendered_email['body'] ) ) {
			$email_provider = $this->get_provider( 'email' );
			if ( $email_provider instanceof EmailProviderInterface ) {
				$subject              = ! empty( $rendered_email['subject'] ) ? $rendered_email['subject'] : sprintf( __( 'Tilbakemelding på ditt leieforhold - %s', 'snippen-booking' ), $object_names );
				$email_sent           = $email_provider->send_email( $recipient, $subject, $rendered_email['body'] );
				$result['email_sent'] = $email_sent;

				MessageLoggerService::log_message(
					$booking_id,
					$booking->user_id ? (int) $booking->user_id : null,
					'email',
					$recipient,
					$subject,
					$rendered_email['body'],
					self::TYPE_RENTAL_FEEDBACK,
					$email_sent ? 'sent' : 'failed'
				);
			}
		}

		$result['sent'] = $result['sms_sent'] || $result['email_sent'];

		return $result;
	}

	/**
	 * Send upcoming booking reminder to customer X days before booking start.
	 *
	 * @param int $booking_id         Booking ID.
	 * @param int $days_until_booking Number of days until booking starts.
	 * @return bool True if at least one channel succeeded/queued.
	 */
	public function send_booking_reminder( int $booking_id, int $days_until_booking ): bool {
		global $wpdb;

		$table_bookings = $wpdb->prefix . 'snippen_bookings';
		$booking        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_bookings} WHERE id = %d AND deleted_at IS NULL", $booking_id ) );
		if ( ! $booking ) {
			return false;
		}

		$sms_enabled   = 'yes' === get_option( 'snippen_sms_booking_reminder_enabled', 'yes' );
		$email_enabled = 'yes' === get_option( 'snippen_email_booking_reminder_enabled', 'yes' );

		if ( ! $sms_enabled && ! $email_enabled ) {
			return false;
		}

		$object_names                  = $this->get_booking_object_names( $booking_id, $booking );
		$booking_time                  = $this->get_booking_time( $booking );
		$booking_url                   = add_query_arg( 'booking_uuid', $booking->uuid, home_url( '/' ) );
		$context                       = $this->build_booking_context( $booking, $object_names, $booking_time, $booking_url );
		$context['days_until_booking'] = (string) $days_until_booking;

		$template_service = new NotificationTemplateService();
		$rendered_sms     = $template_service->render_template( self::TYPE_BOOKING_REMINDER, 'sms', $context );
		$rendered_email   = $template_service->render_template( self::TYPE_BOOKING_REMINDER, 'email', $context );

		$sms_sent   = false;
		$email_sent = false;

		$phone = ! empty( $booking->customer_phone ) ? $booking->customer_phone : '';
		if ( empty( $phone ) && ! empty( $booking->user_id ) ) {
			$user = get_userdata( $booking->user_id );
			if ( $user ) {
				$phone = get_user_meta( $user->ID, 'snippen_phone', true ) ?: ( get_user_meta( $user->ID, 'phone', true ) ?: ( get_user_meta( $user->ID, 'billing_phone', true ) ?: '' ) );
			}
		}

		if ( $sms_enabled && ! empty( $phone ) && ! empty( $rendered_sms['body'] ) ) {
			$sms_sent = $this->dispatch_sms(
				$booking_id,
				$booking->user_id ? (int) $booking->user_id : null,
				$phone,
				$rendered_sms['body'],
				self::TYPE_BOOKING_REMINDER,
				array( 'days_before' => $days_until_booking )
			);
		}

		$recipient = ! empty( $booking->customer_email ) ? $booking->customer_email : '';
		if ( empty( $recipient ) && ! empty( $booking->user_id ) ) {
			$user = get_userdata( $booking->user_id );
			if ( $user ) {
				$recipient = $user->user_email;
			}
		}

		if ( $email_enabled && ! empty( $recipient ) && ! empty( $rendered_email['body'] ) ) {
			$email_provider = $this->get_provider( 'email' );
			if ( $email_provider instanceof EmailProviderInterface ) {
				$subject    = ! empty( $rendered_email['subject'] ) ? $rendered_email['subject'] : sprintf( __( 'Påminnelse: Din reservasjon av %1$s starter om %2$d dager', 'snippen-booking' ), $object_names, $days_until_booking );
				$email_sent = $email_provider->send_email( $recipient, $subject, $rendered_email['body'] );
				MessageLoggerService::log_message(
					$booking_id,
					$booking->user_id ? (int) $booking->user_id : null,
					'email',
					$recipient,
					$subject,
					$rendered_email['body'],
					self::TYPE_BOOKING_REMINDER,
					$email_sent ? 'sent' : 'failed',
					array( 'days_before' => $days_until_booking )
				);
			}
		}

		return $sms_sent || $email_sent;
	}

	/**
	 * Send relay notification to administrators when an inbound SMS is received.
	 *
	 * @param int      $logged_id    Logged message ID in logger table.
	 * @param string   $sender_phone Sender phone number.
	 * @param string   $body         SMS text content.
	 * @param int|null $booking_id   Associated booking ID if resolved.
	 * @param int|null $user_id      Associated user ID if resolved.
	 * @param string   $rule         Matched inbox resolver rule.
	 * @return bool True if at least one notification sent successfully.
	 */
	public function send_inbound_sms_notification(
		int $logged_id,
		string $sender_phone,
		string $body,
		?int $booking_id = null,
		?int $user_id = null,
		string $rule = ''
	): bool {
		$email_enabled = 'yes' === get_option( 'snippen_email_inbound_sms_enabled', 'yes' );
		$sms_enabled   = 'yes' === get_option( 'snippen_sms_inbound_sms_enabled', 'no' );

		if ( ! $email_enabled && ! $sms_enabled ) {
			return false;
		}

		$norm_sender = PhoneHelper::normalize_phone( $sender_phone ) ?: $sender_phone;

		// Loop protection: Do not relay if sender is the gateway's own number.
		$gateway_sender = get_option( 'snippen_sms_service_sender' );
		if ( ! empty( $gateway_sender ) ) {
			$norm_gw = PhoneHelper::normalize_phone( $gateway_sender ) ?: $gateway_sender;
			if ( $norm_gw === $norm_sender ) {
				error_log( 'NotificationManager: Inbound SMS sender matches gateway sender number. Skipping relay notification to prevent loop.' );
				return false;
			}
		}

		$inbox_url = admin_url( 'admin.php?page=snippen-booking-sms-inbox&view_message=' . $logged_id );

		// Base context
		$context = array(
			'incoming_message' => $body,
			'message_body'     => $body,
			'sender_phone'     => $sender_phone,
			'inbox_url'        => $inbox_url,
			'booking_id'       => $booking_id ? (string) $booking_id : '',
			'booking_objects'  => __( 'Ingen tilknyttet booking', 'snippen-booking' ),
			'booking_date'     => '',
			'booking_time'     => '',
			'booking_url'      => '',
			'user_name'        => __( 'Ukjent avsender', 'snippen-booking' ),
			'user_email'       => '',
			'user_phone'       => $sender_phone,
		);

		// If booking is attached, enrich context
		if ( $booking_id ) {
			global $wpdb;
			$table_bookings = $wpdb->prefix . 'snippen_bookings';
			$booking        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_bookings} WHERE id = %d AND deleted_at IS NULL", $booking_id ) );

			if ( $booking ) {
				$object_names = $this->get_booking_object_names( $booking_id, $booking );
				$booking_time = $this->get_booking_time( $booking );
				$booking_url  = ! empty( $booking->uuid ) ? add_query_arg( 'booking_uuid', $booking->uuid, home_url( '/' ) ) : '';
				$b_context    = $this->build_booking_context( $booking, $object_names, $booking_time, $booking_url );

				$context                     = array_merge( $context, $b_context );
				$context['incoming_message'] = $body;
				$context['message_body']     = $body;
				$context['sender_phone']     = $sender_phone;
				$context['inbox_url']        = $inbox_url;
				$context['booking_id']       = (string) $booking_id;

				if ( empty( $user_id ) && ! empty( $booking->user_id ) ) {
					$user_id = (int) $booking->user_id;
				}
			}
		}

		// If user is attached (and not fully populated by booking), enrich context
		if ( $user_id && ( empty( $context['user_email'] ) || empty( $context['user_name'] ) || __( 'Ukjent avsender', 'snippen-booking' ) === $context['user_name'] ) ) {
			$user = get_userdata( $user_id );
			if ( $user ) {
				$context['user_name']  = ! empty( $user->display_name ) ? $user->display_name : $user->user_login;
				$context['user_email'] = $user->user_email;
				$u_phone               = get_user_meta( $user_id, 'snippen_phone', true );
				if ( ! empty( $u_phone ) ) {
					$context['user_phone'] = $u_phone;
				}
			}
		}

		$template_service = new NotificationTemplateService();
		$rendered_sms     = $template_service->render_template( 'inbound_sms_received', 'sms', $context );
		$rendered_email   = $template_service->render_template( 'inbound_sms_received', 'email', $context );

		$admin_users = get_users(
			array(
				'capability' => Capabilities::MANAGE_BOOKINGS,
			)
		);

		if ( empty( $admin_users ) ) {
			return false;
		}

		$email_sent = false;
		$sms_sent   = false;

		// 1. Email notification
		if ( $email_enabled ) {
			$email_provider = $this->get_provider( 'email' );
			if ( $email_provider instanceof EmailProviderInterface ) {
				$subject = ! empty( $rendered_email['subject'] )
					? $rendered_email['subject']
					: sprintf( __( 'Ny SMS mottatt fra %s', 'snippen-booking' ), $sender_phone );
				$message = $rendered_email['body'];

				foreach ( $admin_users as $admin ) {
					if ( empty( $admin->user_email ) ) {
						continue;
					}
					try {
						$sent = $email_provider->send_email( $admin->user_email, $subject, $message );
						MessageLoggerService::log_message(
							$booking_id,
							$user_id,
							'email',
							$admin->user_email,
							$subject,
							$message,
							self::TYPE_INBOUND_SMS_RECEIVED,
							$sent ? 'sent' : 'failed',
							array(
								'inbound_message_id' => $logged_id,
								'rule'               => $rule,
							)
						);
						if ( $sent ) {
							$email_sent = true;
						}
					} catch ( \Throwable $t ) {
						error_log( 'NotificationManager Exception during inbound SMS admin email send: ' . $t->getMessage() );
					}
				}
			}
		}

		// 2. SMS notification (with loop protection)
		if ( $sms_enabled ) {
			$provider_id  = get_option( 'snippen_active_notification_provider', 'keysms' );
			$sms_provider = $this->get_provider( $provider_id );

			if ( $sms_provider instanceof SmsProviderInterface && $sms_provider->is_configured() ) {
				$sms_message = $rendered_sms['body'];

				foreach ( $admin_users as $admin ) {
					$admin_phone = get_user_meta( $admin->ID, 'snippen_phone', true );
					if ( empty( $admin_phone ) ) {
						continue;
					}

					// Loop protection: Do not relay SMS back to the admin who sent it!
					$norm_admin_phone = PhoneHelper::normalize_phone( $admin_phone ) ?: $admin_phone;
					if ( $norm_admin_phone === $norm_sender ) {
						error_log( sprintf( 'NotificationManager: Skipping SMS relay to %s (matches sender phone %s to prevent loop).', $admin_phone, $sender_phone ) );
						continue;
					}

					try {
						$sms_res = $sms_provider->send_sms( $admin_phone, $sms_message );
						MessageLoggerService::log_message(
							$booking_id,
							$user_id,
							'sms',
							$admin_phone,
							null,
							$sms_message,
							self::TYPE_INBOUND_SMS_RECEIVED,
							$this->get_sms_initial_status( $sms_res, $provider_id ),
							array(
								'provider'           => $provider_id,
								'inbound_message_id' => $logged_id,
								'rule'               => $rule,
							)
						);
						if ( $sms_res ) {
							$sms_sent = true;
						}
					} catch ( \Throwable $t ) {
						error_log( 'NotificationManager Exception during inbound SMS admin SMS send: ' . $t->getMessage() );
					}
				}
			}
		}

		return $email_sent || $sms_sent;
	}

	/**
	 * Send email alert to booking administrators when snippen-sms-service stops polling.
	 *
	 * @param int      $seconds_since_poll Seconds elapsed since last poll (or monitoring baseline).
	 * @param int      $tolerance_seconds  Configured poll tolerance in seconds.
	 * @param int|null $last_poll_at       Unix timestamp of last poll, or null if never polled.
	 * @return bool True if at least one administrator email was sent.
	 */
	public function send_sms_gateway_alert( int $seconds_since_poll, int $tolerance_seconds, ?int $last_poll_at = null ): bool {
		if ( 'yes' !== get_option( 'snippen_email_sms_gateway_alert_enabled', 'yes' ) ) {
			return false;
		}

		$email_provider = $this->get_provider( 'email' );
		if ( ! ( $email_provider instanceof EmailProviderInterface ) ) {
			return false;
		}

		$admin_users = get_users(
			array(
				'capability' => Capabilities::MANAGE_BOOKINGS,
			)
		);
		if ( empty( $admin_users ) ) {
			$admin_users = get_users(
				array(
					'role' => 'administrator',
				)
			);
		}
		if ( empty( $admin_users ) ) {
			return false;
		}

		$last_poll_time = $last_poll_at
			? wp_date( 'Y-m-d H:i:s', $last_poll_at )
			: __( 'Aldri registrert', 'snippen-booking' );

		$context = array(
			'last_poll_time'     => $last_poll_time,
			'seconds_since_poll' => (string) $seconds_since_poll,
			'minutes_since_poll' => (string) max( 1, (int) round( $seconds_since_poll / 60 ) ),
			'tolerance_seconds'  => (string) $tolerance_seconds,
			'settings_url'       => admin_url( 'admin.php?page=snippen-booking-settings' ),
		);

		$template_service = new NotificationTemplateService();
		$rendered_email   = $template_service->render_template( self::TYPE_SMS_GATEWAY_ALERT, 'email', $context );

		$subject = ! empty( $rendered_email['subject'] )
			? $rendered_email['subject']
			: __( 'Advarsel: Snippen SMS-tjeneste svarer ikke', 'snippen-booking' );
		$message = $rendered_email['body'];

		$email_sent = false;
		foreach ( $admin_users as $admin ) {
			if ( empty( $admin->user_email ) ) {
				continue;
			}
			try {
				$sent = $email_provider->send_email( $admin->user_email, $subject, $message );
				MessageLoggerService::log_message(
					null,
					null,
					'email',
					$admin->user_email,
					$subject,
					$message,
					self::TYPE_SMS_GATEWAY_ALERT,
					$sent ? 'sent' : 'failed',
					array(
						'seconds_since_poll' => $seconds_since_poll,
						'tolerance_seconds'  => $tolerance_seconds,
						'last_poll_at'       => $last_poll_at,
					)
				);
				if ( $sent ) {
					$email_sent = true;
				}
			} catch ( \Throwable $t ) {
				error_log( 'NotificationManager Exception during SMS gateway alert email send: ' . $t->getMessage() );
			}
		}

		return $email_sent;
	}

	/**
	 * Send email alert to booking administrators when a snippen-doorman-service node stops reporting.
	 *
	 * @param string   $service_id         Service ID (or 'global').
	 * @param string   $service_name       Human-readable service name.
	 * @param int      $seconds_since_seen Seconds elapsed since last status report (or monitoring baseline).
	 * @param int      $tolerance_minutes  Configured offline tolerance in minutes.
	 * @param int|null $last_seen_at       Unix timestamp of last status report, or null if never seen.
	 * @return bool True if at least one administrator email was sent.
	 */
	public function send_doorman_alert( string $service_id, string $service_name, int $seconds_since_seen, int $tolerance_minutes, ?int $last_seen_at = null ): bool {
		if ( 'yes' !== get_option( 'snippen_email_doorman_alert_enabled', 'yes' ) ) {
			return false;
		}

		$email_provider = $this->get_provider( 'email' );
		if ( ! ( $email_provider instanceof EmailProviderInterface ) ) {
			return false;
		}

		$admin_users = get_users(
			array(
				'capability' => Capabilities::MANAGE_BOOKINGS,
			)
		);
		if ( empty( $admin_users ) ) {
			$admin_users = get_users(
				array(
					'role' => 'administrator',
				)
			);
		}
		if ( empty( $admin_users ) ) {
			return false;
		}

		$last_seen_time = $last_seen_at
			? wp_date( 'Y-m-d H:i:s', $last_seen_at )
			: __( 'Aldri registrert', 'snippen-booking' );

		$context = array(
			'service_id'         => $service_id,
			'service_name'       => $service_name,
			'last_seen_time'     => $last_seen_time,
			'minutes_since_seen' => (string) max( 1, (int) round( $seconds_since_seen / 60 ) ),
			'tolerance_minutes'  => (string) $tolerance_minutes,
			'status_url'         => admin_url( 'admin.php?page=snippen-booking-door-codes&tab=status' ),
			'settings_url'       => admin_url( 'admin.php?page=snippen-booking-settings' ),
		);

		$template_service = new NotificationTemplateService();
		$rendered_email   = $template_service->render_template( self::TYPE_DOORMAN_ALERT, 'email', $context );

		$subject = ! empty( $rendered_email['subject'] )
			? $rendered_email['subject']
			: sprintf(
				/* translators: %s: Doorman service name */
				__( 'Advarsel: Doorman-tjeneste (%s) er offline', 'snippen-booking' ),
				$service_name
			);
		$message = $rendered_email['body'];

		$email_sent = false;
		foreach ( $admin_users as $admin ) {
			if ( empty( $admin->user_email ) ) {
				continue;
			}
			try {
				$sent = $email_provider->send_email( $admin->user_email, $subject, $message );
				MessageLoggerService::log_message(
					null,
					null,
					'email',
					$admin->user_email,
					$subject,
					$message,
					self::TYPE_DOORMAN_ALERT,
					$sent ? 'sent' : 'failed',
					array(
						'service_id'         => $service_id,
						'service_name'       => $service_name,
						'seconds_since_seen' => $seconds_since_seen,
						'tolerance_minutes'  => $tolerance_minutes,
						'last_seen_at'       => $last_seen_at,
					)
				);
				if ( $sent ) {
					$email_sent = true;
				}
			} catch ( \Throwable $t ) {
				error_log( 'NotificationManager Exception during Doorman alert email send: ' . $t->getMessage() );
			}
		}

		return $email_sent;
	}

	/**
	 * Send email and/or SMS alert to booking administrators for Doorman lock/door events
	 * (e.g. door left unlocked/open outside active booking + grace, or auto-locked).
	 *
	 * @param array<string,mixed> $event_data Normalized lock event data.
	 * @return bool True if at least one email or SMS alert was sent.
	 */
	public function send_doorman_lock_alert( array $event_data ): bool {
		$email_enabled = 'yes' === get_option( 'snippen_email_doorman_lock_alert_enabled', 'yes' );
		$sms_enabled   = 'yes' === get_option( 'snippen_sms_doorman_lock_alert_enabled', 'yes' );

		if ( ! $email_enabled && ! $sms_enabled ) {
			return false;
		}

		$admin_users = get_users(
			array(
				'capability' => Capabilities::MANAGE_BOOKINGS,
			)
		);
		if ( empty( $admin_users ) ) {
			$admin_users = get_users(
				array(
					'role' => 'administrator',
				)
			);
		}
		if ( empty( $admin_users ) ) {
			return false;
		}

		$event_type  = (string) ( $event_data['event_type'] ?? '' );
		$summary_map = array(
			'door_open_outside_booking'   => __( 'Dør står fysisk åpen utenom aktiv booking og grace-periode', 'snippen-booking' ),
			'unlocked_outside_booking'    => __( 'Dør står ulåst utenom aktiv booking og grace-periode', 'snippen-booking' ),
			'auto_locked_outside_booking' => __( 'Dør sto ulåst etter utløpt grace-periode og ble autolåst', 'snippen-booking' ),
			'auto_lock_failed'            => __( 'Dør sto ulåst utenom aktiv booking, men autolåsing feilet', 'snippen-booking' ),
		);
		$action_map  = array(
			'auto_locked'               => __( 'Autolåst av Doorman', 'snippen-booking' ),
			'lock_attempted_not_locked' => __( 'Forsøkt autolåst, men fortsatt ulåst', 'snippen-booking' ),
			'lock_error'                => __( 'Autolåsing feilet', 'snippen-booking' ),
			'none'                      => __( 'Ingen (manuell kontroll nødvendig)', 'snippen-booking' ),
		);

		$raw_action    = (string) ( $event_data['action_taken'] ?? 'none' );
		$event_summary = $summary_map[ $event_type ] ?? $event_type;
		$action_label  = $action_map[ $raw_action ] ?? $raw_action;

		$context = array(
			'service_id'    => (string) ( $event_data['service_id'] ?? 'default' ),
			'service_name'  => (string) ( $event_data['service_name'] ?? 'Doorman' ),
			'lock_name'     => (string) ( $event_data['lock_name'] ?? __( 'Hoveddør', 'snippen-booking' ) ),
			'event_summary' => $event_summary,
			'lock_status'   => (string) ( $event_data['lock_status'] ?? 'UNKNOWN' ),
			'door_status'   => (string) ( $event_data['door_status'] ?? 'UNKNOWN' ),
			'action_taken'  => $action_label,
			'occurred_at'   => (string) ( $event_data['occurred_at'] ?? wp_date( 'Y-m-d H:i:s' ) ),
			'status_url'    => admin_url( 'admin.php?page=snippen-booking-door-codes&tab=status' ),
			'settings_url'  => admin_url( 'admin.php?page=snippen-booking-settings' ),
		);

		$template_service = new NotificationTemplateService();
		$any_sent         = false;

		if ( $email_enabled ) {
			$email_provider = $this->get_provider( 'email' );
			if ( $email_provider instanceof EmailProviderInterface ) {
				$rendered_email = $template_service->render_template( self::TYPE_DOORMAN_LOCK_ALERT, 'email', $context );
				$subject        = ! empty( $rendered_email['subject'] )
					? $rendered_email['subject']
					: sprintf(
						/* translators: 1: Lock name, 2: Event summary */
						__( 'Varsel: Dørlås «%1$s» — %2$s', 'snippen-booking' ),
						$context['lock_name'],
						$event_summary
					);
				$message = $rendered_email['body'];

				foreach ( $admin_users as $admin ) {
					if ( empty( $admin->user_email ) ) {
						continue;
					}
					try {
						$sent = $email_provider->send_email( $admin->user_email, $subject, $message );
						MessageLoggerService::log_message(
							null,
							null,
							'email',
							$admin->user_email,
							$subject,
							$message,
							self::TYPE_DOORMAN_LOCK_ALERT,
							$sent ? 'sent' : 'failed',
							$event_data
						);
						if ( $sent ) {
							$any_sent = true;
						}
					} catch ( \Throwable $t ) {
						error_log( 'NotificationManager Exception during Doorman lock alert email send: ' . $t->getMessage() );
					}
				}
			}
		}

		if ( $sms_enabled ) {
			$sms_provider = $this->get_active_sms_provider();
			if ( $sms_provider instanceof SmsProviderInterface ) {
				$rendered_sms = $template_service->render_template( self::TYPE_DOORMAN_LOCK_ALERT, 'sms', $context );
				$sms_message  = $rendered_sms['body'];

				if ( ! empty( $sms_message ) ) {
					foreach ( $admin_users as $admin ) {
						$admin_phone = get_user_meta( $admin->ID, 'snippen_phone', true );
						if ( empty( $admin_phone ) ) {
							continue;
						}
						try {
							$sent = $sms_provider->send_sms( (string) $admin_phone, $sms_message );
							MessageLoggerService::log_message(
								null,
								null,
								'sms',
								(string) $admin_phone,
								'',
								$sms_message,
								self::TYPE_DOORMAN_LOCK_ALERT,
								$this->get_sms_initial_status( $sent, $sms_provider->get_id() ),
								$event_data
							);
							if ( $sent ) {
								$any_sent = true;
							}
						} catch ( \Throwable $t ) {
							error_log( 'NotificationManager Exception during Doorman lock alert SMS send: ' . $t->getMessage() );
						}
					}
				}
			}
		}

		return $any_sent;
	}

	/**
	 * Helper to get object names for a booking.
	 *
	 * @param int         $booking_id
	 * @param object|null $booking
	 * @return string
	 */
	private function get_booking_object_names( int $booking_id, $booking = null ): string {
		global $wpdb;
		$table_junction = $wpdb->prefix . 'snippen_bookings_booking_objects';
		$table_objects  = $wpdb->prefix . 'snippen_booking_objects';

		$objs = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT o.name 
				 FROM {$table_junction} bo 
				 JOIN {$table_objects} o ON bo.booking_object_id = o.id 
				 WHERE bo.booking_id = %d",
				$booking_id
			)
		);
		if ( empty( $objs ) ) {
			$table_booking_objects = $wpdb->prefix . 'snippen_booking_booking_objects';
			$objs                  = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT o.name 
					 FROM {$table_booking_objects} bo 
					 JOIN {$table_objects} o ON bo.booking_object_id = o.id 
					 WHERE bo.booking_id = %d",
					$booking_id
				)
			);
		}
		if ( empty( $objs ) && ! empty( $booking->booking_snapshot ) ) {
			$snapshot = json_decode( $booking->booking_snapshot, true );
			if ( is_array( $snapshot ) && ! empty( $snapshot['objects'] ) ) {
				$objs = array_column( $snapshot['objects'], 'name' );
			}
		}

		return ! empty( $objs ) ? implode( ' og ', $objs ) : '';
	}
}
