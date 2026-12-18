<?php
/**
 * Admin page for plugin settings
 *
 * @package SnippenBooking\Admin\Pages
 */

namespace SnippenBooking\Admin\Pages;

use SnippenBooking\Service\Notification\BookingReminderService;
use SnippenBooking\Service\Notification\NotificationManager;
use SnippenBooking\Service\Notification\SmsProviderInterface;
use SnippenBooking\Service\Sms\SmsTimeWindowService;
use SnippenBooking\Service\Vipps\VippsClient;
use SnippenBooking\Api\DoormanApiKeyApi;

/**
 * Settings Page
 */
class SettingsPage {

	/**
	 * Render the page
	 */
	public function render() {
		$this->handle_request();

		echo '<div class="snippen-booking-admin-wrap">';
		$this->render_header();
		$this->render_form();
		echo '</div>';
	}

	/**
	 * Render header
	 */
	private function render_header() {
		echo '<div class="snippen-admin-header">';
		echo '<h1>' . esc_html__( 'Innstillinger', 'snippen-booking' ) . '</h1>';
		echo '</div>';
	}

	/**
	 * Handle POST requests
	 */
	private function handle_request() {
		if ( ! isset( $_POST['snippen_settings_nonce'] ) || ! wp_verify_nonce( $_POST['snippen_settings_nonce'], 'snippen_save_settings' ) ) {
			return;
		}

		// Save General Settings
		$enable_door_code = isset( $_POST['snippen_enable_door_code'] ) ? 'yes' : 'no';
		update_option( 'snippen_enable_door_code', $enable_door_code );

		$door_code_hours_before = isset( $_POST['snippen_door_code_hours_before'] ) ? intval( $_POST['snippen_door_code_hours_before'] ) : 24;
		$door_code_hours_after  = isset( $_POST['snippen_door_code_hours_after'] ) ? intval( $_POST['snippen_door_code_hours_after'] ) : 2;
		update_option( 'snippen_door_code_hours_before', $door_code_hours_before );
		update_option( 'snippen_door_code_hours_after', $door_code_hours_after );

		// Save Yale Doorman API Settings
		$enable_doorman_api = isset( $_POST['snippen_enable_doorman_api'] ) ? 'yes' : 'no';
		update_option( 'snippen_enable_doorman_api', $enable_doorman_api );

		if ( isset( $_POST['snippen_doorman_api_keys'] ) && is_array( $_POST['snippen_doorman_api_keys'] ) ) {
			$raw_keys    = wp_unslash( $_POST['snippen_doorman_api_keys'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$parsed_keys = array();
			foreach ( $raw_keys as $key_item ) {
				if ( ! is_array( $key_item ) ) {
					continue;
				}
				$token        = isset( $key_item['token'] ) ? trim( sanitize_text_field( $key_item['token'] ) ) : '';
				$token_hash   = isset( $key_item['token_hash'] ) ? trim( sanitize_text_field( $key_item['token_hash'] ) ) : '';
				$masked_token = isset( $key_item['masked_token'] ) ? trim( sanitize_text_field( $key_item['masked_token'] ) ) : '';

				if ( '' !== $token ) {
					$token_hash   = DoormanApiKeyApi::hash_token( $token );
					$masked_token = DoormanApiKeyApi::mask_token( $token );
				}

				if ( '' === $token_hash ) {
					continue;
				}

				$name = isset( $key_item['name'] ) ? trim( sanitize_text_field( $key_item['name'] ) ) : '';
				if ( '' === $name ) {
					$name = __( 'Doorman-tjeneste', 'snippen-booking' );
				}
				$id = isset( $key_item['id'] ) && '' !== trim( sanitize_key( $key_item['id'] ) )
					? sanitize_key( $key_item['id'] )
					: 'key_' . wp_generate_password( 8, false );

				$created_at = isset( $key_item['created_at'] ) && '' !== trim( sanitize_text_field( $key_item['created_at'] ) )
					? sanitize_text_field( $key_item['created_at'] )
					: current_time( 'mysql' );

				$parsed_keys[] = array(
					'id'           => $id,
					'name'         => $name,
					'token_hash'   => $token_hash,
					'masked_token' => $masked_token,
					'created_at'   => $created_at,
				);
			}
			update_option( 'snippen_doorman_api_keys', $parsed_keys );
		} elseif ( isset( $_POST['snippen_doorman_api_token'] ) ) {
			$single_token = sanitize_text_field( wp_unslash( $_POST['snippen_doorman_api_token'] ) );
			update_option( 'snippen_doorman_api_token', $single_token );
			if ( '' !== $single_token ) {
				$existing_keys = get_option( 'snippen_doorman_api_keys', array() );
				if ( empty( $existing_keys ) ) {
					update_option(
						'snippen_doorman_api_keys',
						array(
							array(
								'id'           => 'key_' . wp_generate_password( 8, false ),
								'name'         => __( 'Standard Doorman-tjeneste', 'snippen-booking' ),
								'token_hash'   => DoormanApiKeyApi::hash_token( $single_token ),
								'masked_token' => DoormanApiKeyApi::mask_token( $single_token ),
								'created_at'   => current_time( 'mysql' ),
							),
						)
					);
				}
			}
		}

		$doorman_expose_hours = isset( $_POST['snippen_doorman_expose_hours_before'] ) ? intval( $_POST['snippen_doorman_expose_hours_before'] ) : 168;
		update_option( 'snippen_doorman_expose_hours_before', $doorman_expose_hours );

		$doorman_buffer_minutes = isset( $_POST['snippen_doorman_buffer_minutes_before'] ) ? intval( $_POST['snippen_doorman_buffer_minutes_before'] ) : 30;
		update_option( 'snippen_doorman_buffer_minutes_before', $doorman_buffer_minutes );

		$doorman_grace_minutes = isset( $_POST['snippen_doorman_grace_minutes_after'] ) ? intval( $_POST['snippen_doorman_grace_minutes_after'] ) : 120;
		update_option( 'snippen_doorman_grace_minutes_after', $doorman_grace_minutes );

		if ( isset( $_POST['snippen_doorman_booking_statuses'] ) ) {
			update_option( 'snippen_doorman_booking_statuses', sanitize_text_field( wp_unslash( $_POST['snippen_doorman_booking_statuses'] ) ) );
		}

		if ( isset( $_POST['snippen_doorman_offline_tolerance_minutes'] ) ) {
			$doorman_offline_tolerance = max( 0, intval( $_POST['snippen_doorman_offline_tolerance_minutes'] ) );
			update_option( \SnippenBooking\Service\Door\DoormanHealthService::OPTION_TOLERANCE_MINUTES, $doorman_offline_tolerance );
		}

		update_option( \SnippenBooking\Service\Door\DoorLockGuardService::OPTION_LOCK_ALERT_ENABLED, isset( $_POST['snippen_doorman_lock_alert_enabled'] ) ? 'yes' : 'no' );
		if ( isset( $_POST['snippen_doorman_lock_alert_cooldown_minutes'] ) ) {
			$doorman_lock_cooldown = max( 0, intval( $_POST['snippen_doorman_lock_alert_cooldown_minutes'] ) );
			update_option( \SnippenBooking\Service\Door\DoorLockGuardService::OPTION_LOCK_ALERT_COOLDOWN_MINUTES, $doorman_lock_cooldown );
		}

		// Run sync/clear door codes immediately when settings are saved
		\SnippenBooking\Service\DoorCodeService::update_approaching_bookings_door_codes();

		$dispatch_method = sanitize_text_field( $_POST['snippen_notification_dispatch_method'] ?? 'async' );
		update_option( 'snippen_notification_dispatch_method', $dispatch_method );

		$terms_url = isset( $_POST['snippen_terms_url'] ) ? esc_url_raw( $_POST['snippen_terms_url'] ) : '';
		update_option( 'snippen_terms_url', $terms_url );

		$horizon_weeks = isset( $_POST['snippen_booking_horizon_weeks'] ) ? intval( $_POST['snippen_booking_horizon_weeks'] ) : 52;
		update_option( 'snippen_booking_horizon_weeks', $horizon_weeks );

		$preserve_data = isset( $_POST['snippen_preserve_data_on_uninstall'] ) ? 'yes' : 'no';
		update_option( 'snippen_preserve_data_on_uninstall', $preserve_data );

		$disable_all_emails = isset( $_POST['snippen_disable_all_emails'] ) ? 'yes' : 'no';
		update_option( 'snippen_disable_all_emails', $disable_all_emails );

		$user_cancellation_days = isset( $_POST['snippen_user_cancellation_days'] ) ? intval( $_POST['snippen_user_cancellation_days'] ) : 14;
		update_option( 'snippen_user_cancellation_days', $user_cancellation_days );

		$cleaning_end_time = isset( $_POST['snippen_cleaning_end_time'] ) ? sanitize_text_field( wp_unslash( $_POST['snippen_cleaning_end_time'] ) ) : '11:00';
		if ( ! preg_match( '/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $cleaning_end_time ) ) {
			$cleaning_end_time = '11:00';
		}
		update_option( 'snippen_cleaning_end_time', $cleaning_end_time );

		// Save Payment Settings
		$payment_bank_account = isset( $_POST['snippen_payment_bank_account'] ) ? sanitize_text_field( wp_unslash( $_POST['snippen_payment_bank_account'] ) ) : '';
		update_option( 'snippen_payment_bank_account', $payment_bank_account );

		$payment_vipps_number = isset( $_POST['snippen_payment_vipps_number'] ) ? sanitize_text_field( wp_unslash( $_POST['snippen_payment_vipps_number'] ) ) : '';
		update_option( 'snippen_payment_vipps_number', $payment_vipps_number );

		$payment_instructions = isset( $_POST['snippen_payment_instructions'] ) ? sanitize_textarea_field( wp_unslash( $_POST['snippen_payment_instructions'] ) ) : '';
		update_option( 'snippen_payment_instructions', $payment_instructions );

		$payment_admin_emails = isset( $_POST['snippen_payment_admin_emails'] ) ? sanitize_text_field( wp_unslash( $_POST['snippen_payment_admin_emails'] ) ) : '';
		update_option( 'snippen_payment_admin_emails', $payment_admin_emails );

		$payment_notify_admin = isset( $_POST['snippen_payment_notify_admin'] ) ? 'yes' : 'no';
		update_option( 'snippen_payment_notify_admin', $payment_notify_admin );

		// Save Active Toggles per channel and type
		update_option( 'snippen_email_booking_confirmation_enabled', isset( $_POST['snippen_email_booking_confirmation_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_email_admin_booking_enabled', isset( $_POST['snippen_email_admin_booking_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_email_user_activation_enabled', isset( $_POST['snippen_email_user_activation_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_email_password_reset_enabled', isset( $_POST['snippen_email_password_reset_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_email_payment_reminder_enabled', isset( $_POST['snippen_email_payment_reminder_enabled'] ) ? 'yes' : 'no' );
		$email_receipt_uploaded = isset( $_POST['snippen_email_payment_receipt_uploaded_enabled'] ) ? 'yes' : 'no';
		update_option( 'snippen_email_payment_receipt_uploaded_enabled', $email_receipt_uploaded );
		update_option( 'snippen_payment_notify_admin', $email_receipt_uploaded );
		update_option( 'snippen_email_booking_confirmed_enabled', isset( $_POST['snippen_email_booking_confirmed_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_email_payment_received_enabled', isset( $_POST['snippen_email_payment_received_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_email_booking_rejected_enabled', isset( $_POST['snippen_email_booking_rejected_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_email_door_code_updated_enabled', isset( $_POST['snippen_email_door_code_updated_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_email_inbound_sms_enabled', isset( $_POST['snippen_email_inbound_sms_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_email_rental_feedback_enabled', isset( $_POST['snippen_email_rental_feedback_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_email_booking_reminder_enabled', isset( $_POST['snippen_email_booking_reminder_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_email_sms_gateway_alert_enabled', isset( $_POST['snippen_email_sms_gateway_alert_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_email_doorman_alert_enabled', isset( $_POST['snippen_email_doorman_alert_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_email_doorman_lock_alert_enabled', isset( $_POST['snippen_email_doorman_lock_alert_enabled'] ) ? 'yes' : 'no' );

		update_option( 'snippen_sms_booking_confirmation_enabled', isset( $_POST['snippen_sms_booking_confirmation_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_sms_admin_booking_enabled', isset( $_POST['snippen_sms_admin_booking_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_sms_user_activation_enabled', isset( $_POST['snippen_sms_user_activation_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_sms_password_reset_enabled', isset( $_POST['snippen_sms_password_reset_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_sms_payment_reminder_enabled', isset( $_POST['snippen_sms_payment_reminder_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_sms_payment_receipt_uploaded_enabled', isset( $_POST['snippen_sms_payment_receipt_uploaded_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_sms_booking_confirmed_enabled', isset( $_POST['snippen_sms_booking_confirmed_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_sms_payment_received_enabled', isset( $_POST['snippen_sms_payment_received_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_sms_booking_rejected_enabled', isset( $_POST['snippen_sms_booking_rejected_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_sms_door_code_updated_enabled', isset( $_POST['snippen_sms_door_code_updated_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_sms_inbound_sms_enabled', isset( $_POST['snippen_sms_inbound_sms_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_sms_rental_feedback_enabled', isset( $_POST['snippen_sms_rental_feedback_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_sms_booking_reminder_enabled', isset( $_POST['snippen_sms_booking_reminder_enabled'] ) ? 'yes' : 'no' );
		update_option( 'snippen_sms_doorman_lock_alert_enabled', isset( $_POST['snippen_sms_doorman_lock_alert_enabled'] ) ? 'yes' : 'no' );

		$reminder_days = isset( $_POST['snippen_payment_reminder_days'] ) ? sanitize_text_field( wp_unslash( $_POST['snippen_payment_reminder_days'] ) ) : '30, 21';
		update_option( 'snippen_payment_reminder_days', $reminder_days );

		if ( isset( $_POST['snippen_booking_reminder_days'] ) ) {
			update_option( 'snippen_booking_reminder_days', max( 0, intval( $_POST['snippen_booking_reminder_days'] ) ) );
		}

		// Save SMS send-time window settings (only overwrite if section was submitted, or always for checkbox when form submitted).
		if ( isset( $_POST['snippen_sms_time_window_submitted'] ) ) {
			update_option( 'snippen_sms_time_window_enabled', isset( $_POST['snippen_sms_time_window_enabled'] ) ? 'yes' : 'no' );
			$win_start = isset( $_POST['snippen_sms_time_window_start'] )
				? SmsTimeWindowService::sanitize_time( sanitize_text_field( wp_unslash( $_POST['snippen_sms_time_window_start'] ) ), SmsTimeWindowService::DEFAULT_START )
				: SmsTimeWindowService::DEFAULT_START;
			$win_end   = isset( $_POST['snippen_sms_time_window_end'] )
				? SmsTimeWindowService::sanitize_time( sanitize_text_field( wp_unslash( $_POST['snippen_sms_time_window_end'] ) ), SmsTimeWindowService::DEFAULT_END )
				: SmsTimeWindowService::DEFAULT_END;
			update_option( 'snippen_sms_time_window_start', $win_start );
			update_option( 'snippen_sms_time_window_end', $win_end );

			$raw_exempt   = isset( $_POST['snippen_sms_time_window_exempt_events'] ) && is_array( $_POST['snippen_sms_time_window_exempt_events'] )
				? wp_unslash( $_POST['snippen_sms_time_window_exempt_events'] )
				: array();
			$clean_exempt = array_values( array_unique( array_filter( array_map( 'sanitize_key', $raw_exempt ) ) ) );
			update_option( 'snippen_sms_time_window_exempt_events', $clean_exempt );
		}

		// Save Vipps ePayment Settings
		update_option( 'snippen_vipps_enabled', isset( $_POST['snippen_vipps_enabled'] ) ? 'yes' : 'no' );
		if ( ! VippsClient::is_defined_in_env( 'SNIPPEN_VIPPS_ENVIRONMENT', 'VIPPS_ENVIRONMENT' ) && isset( $_POST['snippen_vipps_environment'] ) ) {
			update_option( 'snippen_vipps_environment', sanitize_text_field( wp_unslash( $_POST['snippen_vipps_environment'] ) ) );
		}
		if ( ! VippsClient::is_defined_in_env( 'SNIPPEN_VIPPS_CLIENT_ID', 'VIPPS_CLIENT_ID' ) && isset( $_POST['snippen_vipps_client_id'] ) ) {
			update_option( 'snippen_vipps_client_id', sanitize_text_field( wp_unslash( $_POST['snippen_vipps_client_id'] ) ) );
		}
		if ( ! VippsClient::is_defined_in_env( 'SNIPPEN_VIPPS_CLIENT_SECRET', 'VIPPS_CLIENT_SECRET' ) ) {
			$raw_secret = isset( $_POST['snippen_vipps_client_secret'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['snippen_vipps_client_secret'] ) ) ) : '';
			if ( '' !== $raw_secret ) {
				update_option( 'snippen_vipps_client_secret', $raw_secret );
			}
		}
		if ( ! VippsClient::is_defined_in_env( 'SNIPPEN_VIPPS_SUBSCRIPTION_KEY', 'VIPPS_SUBSCRIPTION_KEY' ) ) {
			$raw_sub_key = isset( $_POST['snippen_vipps_subscription_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['snippen_vipps_subscription_key'] ) ) ) : '';
			if ( '' !== $raw_sub_key ) {
				update_option( 'snippen_vipps_subscription_key', $raw_sub_key );
			}
		}
		if ( ! VippsClient::is_defined_in_env( 'SNIPPEN_VIPPS_MSN', 'VIPPS_MSN' ) && isset( $_POST['snippen_vipps_msn'] ) ) {
			update_option( 'snippen_vipps_msn', sanitize_text_field( wp_unslash( $_POST['snippen_vipps_msn'] ) ) );
		}

		if ( isset( $_POST['snippen_active_notification_provider'] ) ) {
			update_option( 'snippen_active_notification_provider', sanitize_text_field( wp_unslash( $_POST['snippen_active_notification_provider'] ) ) );
		}

		// Save provider settings dynamically
		$manager = new NotificationManager();
		foreach ( $manager->get_providers() as $provider ) {
			foreach ( $provider->get_settings_schema() as $field ) {
				$key = $field['key'];
				if ( $field['type'] === 'checkbox' ) {
					$value = isset( $_POST[ $key ] ) ? 'yes' : 'no';
					update_option( $key, $value );
				} elseif ( isset( $_POST[ $key ] ) ) {
					if ( $field['type'] === 'email' ) {
						$value = sanitize_email( wp_unslash( $_POST[ $key ] ) );
					} elseif ( $field['type'] === 'number' ) {
						$value = intval( $_POST[ $key ] );
					} else {
						$value = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
					}
					update_option( $key, $value );
				}
			}
		}

		// Save AI SMS assistant settings.
		if ( isset( $_POST['snippen_ai_settings_submitted'] ) ) {
			update_option( 'snippen_ai_enabled', isset( $_POST['snippen_ai_enabled'] ) ? 'yes' : 'no' );

			$raw_api_key = isset( $_POST['snippen_ai_gemini_api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['snippen_ai_gemini_api_key'] ) ) ) : '';
			if ( '' !== $raw_api_key ) {
				update_option( 'snippen_ai_gemini_api_key', $raw_api_key );
			}

			$ai_model = isset( $_POST['snippen_ai_gemini_model'] ) ? sanitize_text_field( wp_unslash( $_POST['snippen_ai_gemini_model'] ) ) : 'gemini-3.8-flash';
			update_option( 'snippen_ai_gemini_model', '' !== trim( $ai_model ) ? trim( $ai_model ) : 'gemini-3.8-flash' );

			$raw_page_ids   = isset( $_POST['snippen_ai_context_page_ids'] ) && is_array( $_POST['snippen_ai_context_page_ids'] )
				? wp_unslash( $_POST['snippen_ai_context_page_ids'] )
				: array();
			$clean_page_ids = array_values( array_unique( array_filter( array_map( 'absint', $raw_page_ids ) ) ) );
			update_option( 'snippen_ai_context_page_ids', $clean_page_ids );

			$extra_context = isset( $_POST['snippen_ai_extra_context'] ) ? sanitize_textarea_field( wp_unslash( $_POST['snippen_ai_extra_context'] ) ) : '';
			update_option( 'snippen_ai_extra_context', $extra_context );
		}

		\SnippenBooking\Service\Sms\SmsGatewayHealthService::sync_cron_schedule();
		\SnippenBooking\Service\Door\DoormanHealthService::sync_cron_schedule();

		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Innstillinger lagret.', 'snippen-booking' ) . '</p></div>';
	}

	/**
	 * Render the form
	 */
	private function render_form() {
		$enable_door_code           = get_option( 'snippen_enable_door_code', 'no' );
		$door_code_hours_before     = get_option( 'snippen_door_code_hours_before', 24 );
		$door_code_hours_after      = get_option( 'snippen_door_code_hours_after', 2 );
		$enable_doorman_api         = get_option( 'snippen_enable_doorman_api', 'no' );
		$doorman_api_token          = get_option( 'snippen_doorman_api_token', '' );
		$doorman_api_keys           = DoormanApiKeyApi::get_keys();
		$doorman_expose_hours       = get_option( 'snippen_doorman_expose_hours_before', 168 );
		$doorman_buffer_minutes     = get_option( 'snippen_doorman_buffer_minutes_before', 30 );
		$doorman_grace_minutes      = get_option( 'snippen_doorman_grace_minutes_after', 120 );
		$doorman_statuses           = get_option( 'snippen_doorman_booking_statuses', 'confirmed' );
		$doorman_offline_tolerance  = \SnippenBooking\Service\Door\DoormanHealthService::get_tolerance_minutes();
		$doorman_lock_alert_enabled = get_option( \SnippenBooking\Service\Door\DoorLockGuardService::OPTION_LOCK_ALERT_ENABLED, 'yes' );
		$doorman_lock_cooldown      = \SnippenBooking\Service\Door\DoorLockGuardService::get_cooldown_minutes();
		$dispatch_method            = get_option( 'snippen_notification_dispatch_method', 'async' );
		$terms_url                  = get_option( 'snippen_terms_url', '' );
		$preserve_data              = get_option( 'snippen_preserve_data_on_uninstall', 'no' );
		$horizon_weeks              = get_option( 'snippen_booking_horizon_weeks', 52 );
		$disable_all_emails         = get_option( 'snippen_disable_all_emails', 'no' );

		$payment_bank_account   = get_option( 'snippen_payment_bank_account', '' );
		$payment_vipps_number   = get_option( 'snippen_payment_vipps_number', '' );
		$payment_instructions   = get_option( 'snippen_payment_instructions', '' );
		$payment_admin_emails   = get_option( 'snippen_payment_admin_emails', '' );
		$vipps_enabled          = get_option( 'snippen_vipps_enabled', 'no' );
		$vipps_environment      = ( new VippsClient() )->get_environment();
		$vipps_client_id        = get_option( 'snippen_vipps_client_id', '' );
		$vipps_client_secret    = get_option( 'snippen_vipps_client_secret', '' );
		$vipps_subscription_key = get_option( 'snippen_vipps_subscription_key', '' );
		$vipps_msn              = get_option( 'snippen_vipps_msn', '' );

		$email_booking            = get_option( 'snippen_email_booking_confirmation_enabled', 'yes' );
		$email_admin              = get_option( 'snippen_email_admin_booking_enabled', 'yes' );
		$email_activation         = get_option( 'snippen_email_user_activation_enabled', 'yes' );
		$email_password           = get_option( 'snippen_email_password_reset_enabled', 'yes' );
		$email_reminder           = get_option( 'snippen_email_payment_reminder_enabled', 'yes' );
		$email_receipt_uploaded   = get_option( 'snippen_email_payment_receipt_uploaded_enabled', 'yes' );
		$email_booking_confirmed  = get_option( 'snippen_email_booking_confirmed_enabled', 'yes' );
		$email_payment_received   = get_option( 'snippen_email_payment_received_enabled', 'yes' );
		$email_booking_rejected   = get_option( 'snippen_email_booking_rejected_enabled', 'yes' );
		$email_door_code_updated  = get_option( 'snippen_email_door_code_updated_enabled', 'yes' );
		$email_inbound_sms        = get_option( 'snippen_email_inbound_sms_enabled', 'yes' );
		$email_rental_feedback    = get_option( 'snippen_email_rental_feedback_enabled', 'yes' );
		$email_booking_reminder   = get_option( 'snippen_email_booking_reminder_enabled', 'yes' );
		$email_sms_gateway_alert  = get_option( 'snippen_email_sms_gateway_alert_enabled', 'yes' );
		$email_doorman_alert      = get_option( 'snippen_email_doorman_alert_enabled', 'yes' );
		$email_doorman_lock_alert = get_option( 'snippen_email_doorman_lock_alert_enabled', 'yes' );

		$sms_booking            = get_option( 'snippen_sms_booking_confirmation_enabled', 'no' );
		$sms_admin              = get_option( 'snippen_sms_admin_booking_enabled', 'no' );
		$sms_activation         = get_option( 'snippen_sms_user_activation_enabled', 'no' );
		$sms_password           = get_option( 'snippen_sms_password_reset_enabled', 'no' );
		$sms_reminder           = get_option( 'snippen_sms_payment_reminder_enabled', 'no' );
		$sms_receipt_uploaded   = get_option( 'snippen_sms_payment_receipt_uploaded_enabled', 'no' );
		$sms_booking_confirmed  = get_option( 'snippen_sms_booking_confirmed_enabled', 'no' );
		$sms_payment_received   = get_option( 'snippen_sms_payment_received_enabled', 'no' );
		$sms_booking_rejected   = get_option( 'snippen_sms_booking_rejected_enabled', 'no' );
		$sms_door_code_updated  = get_option( 'snippen_sms_door_code_updated_enabled', 'yes' );
		$sms_inbound_sms        = get_option( 'snippen_sms_inbound_sms_enabled', 'no' );
		$sms_rental_feedback    = get_option( 'snippen_sms_rental_feedback_enabled', 'yes' );
		$sms_booking_reminder   = get_option( 'snippen_sms_booking_reminder_enabled', 'yes' );
		$sms_doorman_lock_alert = get_option( 'snippen_sms_doorman_lock_alert_enabled', 'yes' );

		$payment_reminder_days = get_option( 'snippen_payment_reminder_days', '30, 21' );
		$booking_reminder_days = (int) get_option( 'snippen_booking_reminder_days', BookingReminderService::DEFAULT_DAYS_BEFORE );
		$sms_window_enabled    = SmsTimeWindowService::is_enabled();
		$sms_window            = SmsTimeWindowService::get_window();
		$sms_exempt_events     = SmsTimeWindowService::get_exempt_event_types();
		$active_provider       = get_option( 'snippen_active_notification_provider', 'keysms' );

		$manager              = new NotificationManager();
		$email_provider       = $manager->get_provider( 'email' );
		$keysms_provider      = $manager->get_provider( 'keysms' );
		$snippen_sms_provider = $manager->get_provider( 'snippen_sms_service' );

		echo '<div class="snippen-card" style="padding:0; background:none; border:none; box-shadow:none;"><form method="post" action="">';
		wp_nonce_field( 'snippen_save_settings', 'snippen_settings_nonce' );

		// Tabs navigation
		echo '<h2 class="nav-tab-wrapper" style="margin-bottom:20px; border-bottom:1px solid #ccd0d4; padding-left:0;">';
		echo '<a href="#" class="nav-tab nav-tab-active" data-tab="notifications">' . esc_html__( 'Varslinger', 'snippen-booking' ) . '</a>';
		echo '<a href="#" class="nav-tab" data-tab="email">' . esc_html__( 'E-post', 'snippen-booking' ) . '</a>';
		echo '<a href="#" class="nav-tab" data-tab="sms">' . esc_html__( 'SMS', 'snippen-booking' ) . '</a>';
		echo '<a href="#" class="nav-tab" data-tab="payment">' . esc_html__( 'Betaling', 'snippen-booking' ) . '</a>';
		echo '<a href="#" class="nav-tab" data-tab="doorman">' . esc_html__( 'Yale Doorman', 'snippen-booking' ) . '</a>';
		echo '<a href="#" class="nav-tab" data-tab="general">' . esc_html__( 'Generelt', 'snippen-booking' ) . '</a>';
		echo '</h2>';

		// 1. Varslinger tab content (Matrix + Schedules + SMS Time Window)
		$notification_rows = array(
			array(
				'group'      => __( 'Kundevarsler', 'snippen-booking' ),
				'email_name' => 'snippen_email_booking_confirmation_enabled',
				'email_val'  => $email_booking,
				'sms_name'   => 'snippen_sms_booking_confirmation_enabled',
				'sms_val'    => $sms_booking,
				'label'      => __( 'Ny reservasjon (manuell/gratis bookingforespørsel)', 'snippen-booking' ),
			),
			array(
				'group'      => __( 'Kundevarsler', 'snippen-booking' ),
				'email_name' => 'snippen_email_booking_confirmed_enabled',
				'email_val'  => $email_booking_confirmed,
				'sms_name'   => 'snippen_sms_booking_confirmed_enabled',
				'sms_val'    => $sms_booking_confirmed,
				'label'      => __( 'Godkjent reservasjon (Vipps direktebetaling eller godkjent av admin)', 'snippen-booking' ),
			),
			array(
				'group'      => __( 'Kundevarsler', 'snippen-booking' ),
				'email_name' => 'snippen_email_booking_rejected_enabled',
				'email_val'  => $email_booking_rejected,
				'sms_name'   => 'snippen_sms_booking_rejected_enabled',
				'sms_val'    => $sms_booking_rejected,
				'label'      => __( 'Avslått reservasjon', 'snippen-booking' ),
			),
			array(
				'group'      => __( 'Kundevarsler', 'snippen-booking' ),
				'email_name' => 'snippen_email_booking_reminder_enabled',
				'email_val'  => $email_booking_reminder,
				'sms_name'   => 'snippen_sms_booking_reminder_enabled',
				'sms_val'    => $sms_booking_reminder,
				'label'      => __( 'Påminnelse før bookingstart', 'snippen-booking' ),
			),
			array(
				'group'      => __( 'Kundevarsler', 'snippen-booking' ),
				'email_name' => 'snippen_email_payment_reminder_enabled',
				'email_val'  => $email_reminder,
				'sms_name'   => 'snippen_sms_payment_reminder_enabled',
				'sms_val'    => $sms_reminder,
				'label'      => __( 'Automatisk betalingspurring', 'snippen-booking' ),
			),
			array(
				'group'      => __( 'Kundevarsler', 'snippen-booking' ),
				'email_name' => 'snippen_email_payment_received_enabled',
				'email_val'  => $email_payment_received,
				'sms_name'   => 'snippen_sms_payment_received_enabled',
				'sms_val'    => $sms_payment_received,
				'label'      => __( 'Bekreftelse på mottatt betaling', 'snippen-booking' ),
			),
			array(
				'group'      => __( 'Kundevarsler', 'snippen-booking' ),
				'email_name' => 'snippen_email_door_code_updated_enabled',
				'email_val'  => $email_door_code_updated,
				'sms_name'   => 'snippen_sms_door_code_updated_enabled',
				'sms_val'    => $sms_door_code_updated,
				'label'      => __( 'Varsling om dørkode (tildelt/endret)', 'snippen-booking' ),
			),
			array(
				'group'      => __( 'Kundevarsler', 'snippen-booking' ),
				'email_name' => 'snippen_email_rental_feedback_enabled',
				'email_val'  => $email_rental_feedback,
				'sms_name'   => 'snippen_sms_rental_feedback_enabled',
				'sms_val'    => $sms_rental_feedback,
				'label'      => __( 'Spørreskjema etter leieforhold', 'snippen-booking' ),
			),
			array(
				'group'      => __( 'Konto & Tilgang', 'snippen-booking' ),
				'email_name' => 'snippen_email_user_activation_enabled',
				'email_val'  => $email_activation,
				'sms_name'   => 'snippen_sms_user_activation_enabled',
				'sms_val'    => $sms_activation,
				'label'      => __( 'Aktivere konto (bekreftelseskode)', 'snippen-booking' ),
			),
			array(
				'group'      => __( 'Konto & Tilgang', 'snippen-booking' ),
				'email_name' => 'snippen_email_password_reset_enabled',
				'email_val'  => $email_password,
				'sms_name'   => 'snippen_sms_password_reset_enabled',
				'sms_val'    => $sms_password,
				'label'      => __( 'Tilbakestilling av passord', 'snippen-booking' ),
			),
			array(
				'group'      => __( 'Administrator & Drift', 'snippen-booking' ),
				'email_name' => 'snippen_email_admin_booking_enabled',
				'email_val'  => $email_admin,
				'sms_name'   => 'snippen_sms_admin_booking_enabled',
				'sms_val'    => $sms_admin,
				'label'      => __( 'Varsel om ny booking til administratorer', 'snippen-booking' ),
			),
			array(
				'group'      => __( 'Administrator & Drift', 'snippen-booking' ),
				'email_name' => 'snippen_email_payment_receipt_uploaded_enabled',
				'email_val'  => $email_receipt_uploaded,
				'sms_name'   => 'snippen_sms_payment_receipt_uploaded_enabled',
				'sms_val'    => $sms_receipt_uploaded,
				'label'      => __( 'Varsel om opplastet betalingskvittering', 'snippen-booking' ),
			),
			array(
				'group'      => __( 'Administrator & Drift', 'snippen-booking' ),
				'email_name' => 'snippen_email_inbound_sms_enabled',
				'email_val'  => $email_inbound_sms,
				'sms_name'   => 'snippen_sms_inbound_sms_enabled',
				'sms_val'    => $sms_inbound_sms,
				'label'      => __( 'Varsel om innkommende SMS til administratorer', 'snippen-booking' ),
			),
			array(
				'group'      => __( 'Administrator & Drift', 'snippen-booking' ),
				'email_name' => 'snippen_email_sms_gateway_alert_enabled',
				'email_val'  => $email_sms_gateway_alert,
				'sms_name'   => null,
				'sms_val'    => 'no',
				'label'      => __( 'Varsel om problem med SMS-tjenesten', 'snippen-booking' ),
			),
			array(
				'group'      => __( 'Administrator & Drift', 'snippen-booking' ),
				'email_name' => 'snippen_email_doorman_alert_enabled',
				'email_val'  => $email_doorman_alert,
				'sms_name'   => null,
				'sms_val'    => 'no',
				'label'      => __( 'Varsel om offline Doorman-tjeneste', 'snippen-booking' ),
			),
			array(
				'group'      => __( 'Administrator & Drift', 'snippen-booking' ),
				'email_name' => 'snippen_email_doorman_lock_alert_enabled',
				'email_val'  => $email_doorman_lock_alert,
				'sms_name'   => 'snippen_sms_doorman_lock_alert_enabled',
				'sms_val'    => $sms_doorman_lock_alert,
				'label'      => __( 'Varsel om ulåst/åpen dør eller autolåsing utenom booking', 'snippen-booking' ),
			),
		);

		echo '<div class="tab-content" id="tab-notifications" style="display:block; background:#fff; padding:24px; border:1px solid #ccd0d4; border-radius:4px; box-shadow: 0 1px 1px rgba(0,0,0,.04);">';
		echo '<h3 style="margin-top:0;">' . esc_html__( 'Varslinger', 'snippen-booking' ) . '</h3>';
		echo '<p class="description" style="margin-bottom:16px;">' . esc_html__( 'Velg hvilke kanaler (E-post og/eller SMS) som skal brukes for hver varslingstype.', 'snippen-booking' ) . '</p>';

		echo '<table class="widefat striped" style="max-width:850px; margin-bottom:24px; border:1px solid #e2e8f0;">';
		echo '<thead><tr>';
		echo '<th style="width:80px; text-align:center; font-weight:700;">' . esc_html__( 'E-post', 'snippen-booking' ) . '</th>';
		echo '<th style="width:80px; text-align:center; font-weight:700;">' . esc_html__( 'SMS', 'snippen-booking' ) . '</th>';
		echo '<th style="font-weight:700;">' . esc_html__( 'Beskrivelse', 'snippen-booking' ) . '</th>';
		echo '</tr></thead><tbody>';

		$current_group = '';
		foreach ( $notification_rows as $row ) {
			if ( $row['group'] !== $current_group ) {
				$current_group = $row['group'];
				echo '<tr style="background:#f1f5f9;"><td colspan="3" style="font-weight:700; color:#334155; font-size:12px; text-transform:uppercase; letter-spacing:0.03em;">' . esc_html( $current_group ) . '</td></tr>';
			}
			echo '<tr>';
			echo '<td style="text-align:center; vertical-align:middle;">';
			echo '<input type="checkbox" name="' . esc_attr( $row['email_name'] ) . '" value="yes" ' . checked( $row['email_val'], 'yes', false ) . ' aria-label="' . esc_attr( $row['label'] . ' (E-post)' ) . '">';
			echo '</td>';
			echo '<td style="text-align:center; vertical-align:middle;">';
			if ( $row['sms_name'] ) {
				echo '<input type="checkbox" name="' . esc_attr( $row['sms_name'] ) . '" value="yes" ' . checked( $row['sms_val'], 'yes', false ) . ' aria-label="' . esc_attr( $row['label'] . ' (SMS)' ) . '">';
			} else {
				echo '<span style="color:#94a3b8;">&mdash;</span>';
			}
			echo '</td>';
			echo '<td style="vertical-align:middle; font-weight:500;">' . esc_html( $row['label'] ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		// Automated reminder timings
		echo '<div class="snippen-form-group" style="background:#f8fafc; border:1px solid #e2e8f0; padding:16px; border-radius:8px; margin-bottom:24px; max-width:850px;">';
		echo '<h4 style="margin:0 0 12px 0;">' . esc_html__( 'Tidspunkter for automatiske påminnelser', 'snippen-booking' ) . '</h4>';
		echo '<div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:16px;">';
		echo '<div>';
		echo '<label for="snippen_booking_reminder_days" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Påminnelse før bookingstart (dager)', 'snippen-booking' ) . '</label>';
		echo '<input type="number" name="snippen_booking_reminder_days" id="snippen_booking_reminder_days" value="' . esc_attr( $booking_reminder_days ) . '" class="small-text" min="0">';
		echo '<p class="description">' . esc_html__( 'Antall dager før bookingstart som påminnelsen sendes (standard: 14). Sett til 0 for å deaktivere.', 'snippen-booking' ) . '</p>';
		echo '</div>';
		echo '<div>';
		echo '<label for="snippen_payment_reminder_days" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Betalingspurring (dager før bookingstart)', 'snippen-booking' ) . '</label>';
		echo '<input type="text" name="snippen_payment_reminder_days" id="snippen_payment_reminder_days" value="' . esc_attr( $payment_reminder_days ) . '" class="regular-text" placeholder="30, 21">';
		echo '<p class="description">' . esc_html__( 'Kommaseparert liste over antall dager før bookingdato hvor automatisk betalingspurring sendes (f.eks. "30, 21").', 'snippen-booking' ) . '</p>';
		echo '</div>';
		echo '</div>';
		echo '</div>';

		// SMS Send-Time Window (Quiet Hours)
		$exempt_options = array(
			'user_activation'                 => __( 'Aktivere konto', 'snippen-booking' ),
			'password_reset'                  => __( 'Nytt passord / tilbakestilling', 'snippen-booking' ),
			'booking_confirmation'            => __( 'Ny reservasjon', 'snippen-booking' ),
			'booking_confirmed'               => __( 'Godkjent reservasjon', 'snippen-booking' ),
			'admin_sms_reply'                 => __( 'Manuelt svar fra SMS-innboks', 'snippen-booking' ),
			'sms_disambiguation_prompt'       => __( 'Valgforespørsel ved innkommende SMS', 'snippen-booking' ),
			'sms_disambiguation_confirmation' => __( 'Valgbekreftelse ved innkommende SMS', 'snippen-booking' ),
			'door_code_updated'               => __( 'Varsling om dørkode', 'snippen-booking' ),
			'booking_reminder'                => __( 'Påminnelse før bookingstart', 'snippen-booking' ),
			'payment_reminder'                => __( 'Automatisk betalingspurring', 'snippen-booking' ),
			'rental_feedback'                 => __( 'Spørreskjema etter leieforhold', 'snippen-booking' ),
		);

		echo '<div class="snippen-form-group" style="background:#f8fafc; border:1px solid #e2e8f0; padding:16px; border-radius:8px; margin-bottom:24px; max-width:850px;">';
		echo '<input type="hidden" name="snippen_sms_time_window_submitted" value="1">';
		echo '<h4 style="margin:0 0 12px 0;">' . esc_html__( 'Sendetidsvindu for SMS (stilletid)', 'snippen-booking' ) . '</h4>';
		echo '<label style="font-weight:600; display:flex; align-items:center; gap:8px; margin-bottom:12px;">';
		echo '<input type="checkbox" name="snippen_sms_time_window_enabled" value="yes" ' . checked( $sms_window_enabled, true, false ) . ' style="margin:0;">';
		echo esc_html__( 'Begrens utsendelse av SMS til dag-/kveldstid (meldinger utenom vinduet settes i kø til vinduet åpner)', 'snippen-booking' );
		echo '</label>';
		echo '<div style="display:flex; align-items:center; gap:16px; flex-wrap:wrap; margin-bottom:14px;">';
		echo '<label style="font-weight:600;">' . esc_html__( 'Fra:', 'snippen-booking' ) . ' <input type="time" name="snippen_sms_time_window_start" value="' . esc_attr( $sms_window['start'] ) . '"></label>';
		echo '<label style="font-weight:600;">' . esc_html__( 'Til:', 'snippen-booking' ) . ' <input type="time" name="snippen_sms_time_window_end" value="' . esc_attr( $sms_window['end'] ) . '"></label>';
		echo '<span class="description">' . esc_html__( 'Standard: 08:00 – 22:00 (lokal tid).', 'snippen-booking' ) . '</span>';
		echo '</div>';
		echo '<p style="font-weight:600; margin:0 0 8px 0;">' . esc_html__( 'Unntak (sendes umiddelbart uansett tidspunkt):', 'snippen-booking' ) . '</p>';
		echo '<div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:6px 16px;">';
		foreach ( $exempt_options as $ev_key => $ev_label ) {
			$checked = in_array( $ev_key, $sms_exempt_events, true ) ? ' checked="checked"' : '';
			echo '<label style="display:flex; align-items:center; gap:6px;">';
			echo '<input type="checkbox" name="snippen_sms_time_window_exempt_events[]" value="' . esc_attr( $ev_key ) . '"' . $checked . ' style="margin:0;">';
			echo esc_html( $ev_label );
			echo '</label>';
		}
		echo '</div>';
		echo '</div>';

		// Dispatch method
		echo '<div class="snippen-form-group" style="margin-bottom: 10px;">';
		echo '<label for="snippen_notification_dispatch_method" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Utsendelsesmetode ved booking', 'snippen-booking' ) . '</label>';
		echo '<select name="snippen_notification_dispatch_method" id="snippen_notification_dispatch_method" style="min-width:300px;">';
		echo '<option value="async" ' . selected( $dispatch_method, 'async', false ) . '>' . esc_html__( 'Asynkron (via WP-Cron - anbefalt)', 'snippen-booking' ) . '</option>';
		echo '<option value="sync" ' . selected( $dispatch_method, 'sync', false ) . '>' . esc_html__( 'Synkron (Send direkte ved booking)', 'snippen-booking' ) . '</option>';
		echo '</select>';
		echo '<p class="description" style="margin-top:4px;">' . esc_html__( 'Velg Synkron hvis WP-Cron er sperret eller ustabil på webhotellet.', 'snippen-booking' ) . '</p>';
		echo '</div>';
		echo '</div>';

		// 2. E-post tab content
		echo '<div class="tab-content" id="tab-email" style="display:none; background:#fff; padding:24px; border:1px solid #ccd0d4; border-radius:4px; box-shadow: 0 1px 1px rgba(0,0,0,.04);">';
		echo '<h3 style="margin-top:0;">' . esc_html__( 'E-postinnstillinger (SMTP)', 'snippen-booking' ) . '</h3>';

		if ( $email_provider ) {
			foreach ( $email_provider->get_settings_schema() as $field ) {
				$this->render_field( $field );
			}
		}

		echo '<hr style="margin:24px 0; border:0; border-top:1px solid #e2e8f0;">';
		echo '<div class="snippen-form-group" style="margin-bottom: 10px;">';
		echo '<label style="font-weight:700; display:flex; align-items:center; gap:8px;">';
		echo '<input type="checkbox" name="snippen_disable_all_emails" id="snippen_disable_all_emails" value="yes" ' . checked( $disable_all_emails, 'yes', false ) . ' style="margin:0;">';
		echo esc_html__( 'Deaktiver all e-postutsendelse fullstendig', 'snippen-booking' );
		echo '</label>';
		echo '<p class="description" style="margin:4px 0 0 24px;">' . esc_html__( 'Kryss av her hvis serveren mangler e-postoppsett for å unngå at systemet henger ved passordtilbakestilling og andre e-poster (løser #166).', 'snippen-booking' ) . '</p>';
		echo '</div>';
		echo '</div>';

		// 3. SMS tab content (Combined Gateway + KeySMS)
		echo '<div class="tab-content" id="tab-sms" style="display:none; background:#fff; padding:24px; border:1px solid #ccd0d4; border-radius:4px; box-shadow: 0 1px 1px rgba(0,0,0,.04);">';
		echo '<h3 style="margin-top:0;">' . esc_html__( 'SMS-innstillinger', 'snippen-booking' ) . '</h3>';

		echo '<div class="snippen-form-group" style="margin-bottom:24px; padding:12px 16px; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:6px;">';
		echo '<label for="snippen_active_notification_provider" style="display:block; font-weight:700; margin-bottom:6px;">' . esc_html__( 'Aktiv SMS-tilbyder i systemet:', 'snippen-booking' ) . '</label>';
		echo '<select name="snippen_active_notification_provider" id="snippen_active_notification_provider" style="min-width:300px;">';
		echo '<option value="keysms" ' . selected( $active_provider, 'keysms', false ) . '>' . esc_html__( 'KeySMS (Direkte API)', 'snippen-booking' ) . '</option>';
		echo '<option value="snippen_sms_service" ' . selected( $active_provider, 'snippen_sms_service', false ) . '>' . esc_html__( 'Snippen SMS Service (Gateway)', 'snippen-booking' ) . '</option>';
		echo '</select>';
		echo '<p class="description" style="margin-top:4px;">' . esc_html__( 'Velg hvilken SMS-tjeneste som skal benyttes ved utsendelse av SMS fra systemet.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '<h4>' . esc_html__( 'Snippen SMS Service (Gateway)', 'snippen-booking' ) . '</h4>';
		echo '<div class="snippen-form-group" style="margin-bottom:20px; padding:12px 16px; background:#eff6ff; border:1px solid #bfdbfe; border-radius:6px;">';
		echo '<p style="margin:0 0 6px 0; font-size:13px;"><strong>' . esc_html__( 'REST API Sync Endepunkt:', 'snippen-booking' ) . '</strong> <code style="background:#fff; padding:2px 6px; border:1px solid #cbd5e1; border-radius:3px;">' . esc_url( rest_url( 'snippen/v1/sms' ) ) . '</code></p>';
		echo '<p class="description" style="margin:0 0 6px 0;">' . esc_html__( 'Konfigurer SMS Gateway med SNIPPEN_SMS_API_URL satt til denne adressen og SNIPPEN_SMS_API_TOKEN satt til tokenet under.', 'snippen-booking' ) . '</p>';
		$last_poll_at   = \SnippenBooking\Service\Sms\SmsGatewayHealthService::get_last_poll_at();
		$last_poll_text = $last_poll_at
			? wp_date( 'Y-m-d H:i:s', $last_poll_at )
			: __( 'Aldri registrert', 'snippen-booking' );
		echo '<p style="margin:0; font-size:13px;"><strong>' . esc_html__( 'Siste registrerte polling:', 'snippen-booking' ) . '</strong> ' . esc_html( $last_poll_text ) . '</p>';
		echo '</div>';

		if ( $snippen_sms_provider ) {
			foreach ( $snippen_sms_provider->get_settings_schema() as $field ) {
				$this->render_field( $field );
			}
		}

		echo '<hr style="margin:28px 0; border:0; border-top:1px solid #e2e8f0;">';
		echo '<h4>' . esc_html__( 'KeySMS (Direkte API)', 'snippen-booking' ) . '</h4>';
		if ( $keysms_provider ) {
			foreach ( $keysms_provider->get_settings_schema() as $field ) {
				$this->render_field( $field );
			}
		}

		$this->render_ai_sms_settings_section();
		echo '</div>';

		// 4. Betaling tab content
		echo '<div class="tab-content" id="tab-payment" style="display:none; background:#fff; padding:24px; border:1px solid #ccd0d4; border-radius:4px; box-shadow: 0 1px 1px rgba(0,0,0,.04);">';
		echo '<h3 style="margin-top:0;">' . esc_html__( 'Betalingsinnstillinger', 'snippen-booking' ) . '</h3>';

		echo '<div class="snippen-form-group" style="margin-bottom:20px;">';
		echo '<label for="snippen_payment_bank_account" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Bankkontonummer for betaling', 'snippen-booking' ) . '</label>';
		echo '<input type="text" name="snippen_payment_bank_account" id="snippen_payment_bank_account" value="' . esc_attr( $payment_bank_account ) . '" class="regular-text" placeholder="1234.56.78901">';
		echo '<p class="description">' . esc_html__( 'Kontonummer som vises til kundene ved manuell betaling.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '<div class="snippen-form-group" style="margin-bottom:20px;">';
		echo '<label for="snippen_payment_vipps_number" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Vipps-nummer / Instruksjon', 'snippen-booking' ) . '</label>';
		echo '<input type="text" name="snippen_payment_vipps_number" id="snippen_payment_vipps_number" value="' . esc_attr( $payment_vipps_number ) . '" class="regular-text" placeholder="F.eks. #12345 (Snippen Samfunnshus)">';
		echo '<p class="description">' . esc_html__( 'Vipps-nummer eller Vipps-instruksjon for kundene.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		$payment_instructions_default = __( 'Vennligst overfør leiebeløpet innen 3 dager fra booking. Merk betalingen med ditt navn eller booking-ID.', 'snippen-booking' );
		$payment_instructions         = get_option( 'snippen_payment_instructions', $payment_instructions_default );

		echo '<div class="snippen-form-group" style="margin-bottom:20px;">';
		echo '<label for="snippen_payment_instructions" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Betalingsinstruksjoner / Betalingsfrist', 'snippen-booking' ) . '</label>';
		echo '<textarea name="snippen_payment_instructions" id="snippen_payment_instructions" class="large-text" rows="4" placeholder="' . esc_attr( $payment_instructions_default ) . '">' . esc_textarea( $payment_instructions ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Instruksjonstekst og betalingsfrist. Denne teksten vises ved bookingvisning for leietaker og er også tilgjengelig som plassholder ({{payment_instructions}}) i Bookingbekreftelse varslingsmalen.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		// Vipps ePayment API Section
		echo '<hr style="margin:28px 0; border:0; border-top:1px solid #e2e8f0;">';
		echo '<h3 style="margin-top:0;">' . esc_html__( 'Vipps MobilePay ePayment API (Mobilbetaling)', 'snippen-booking' ) . '</h3>';
		echo '<p class="description" style="margin-bottom:16px;">' . esc_html__( 'Integrasjon mot Vipps MobilePay moderne ePayment API v1. Når denne er aktivert, kan kunder betale direkte med Vipps. Dersom denne er slått av, benyttes manuell overføring og kvitteringsopplasting som 100 % fallback.', 'snippen-booking' ) . '</p>';

		$is_environment_env = VippsClient::is_defined_in_env( 'SNIPPEN_VIPPS_ENVIRONMENT', 'VIPPS_ENVIRONMENT' );
		$is_secret_env      = VippsClient::is_defined_in_env( 'SNIPPEN_VIPPS_CLIENT_SECRET', 'VIPPS_CLIENT_SECRET' );
		$is_sub_key_env     = VippsClient::is_defined_in_env( 'SNIPPEN_VIPPS_SUBSCRIPTION_KEY', 'VIPPS_SUBSCRIPTION_KEY' );
		$is_client_id_env   = VippsClient::is_defined_in_env( 'SNIPPEN_VIPPS_CLIENT_ID', 'VIPPS_CLIENT_ID' );
		$is_msn_env         = VippsClient::is_defined_in_env( 'SNIPPEN_VIPPS_MSN', 'VIPPS_MSN' );
		$is_env_mode        = $is_environment_env || $is_secret_env || $is_sub_key_env || $is_client_id_env || $is_msn_env;

		if ( $is_env_mode ) {
			echo '<div class="notice notice-info inline" style="margin:12px 0 20px 0; padding:10px 14px; background:#f0f9ff; border-left:4px solid #0284c7; border-radius:4px;">';
			echo '<p style="margin:0; font-weight:600; color:#0369a1;">';
			echo '🔒 ' . esc_html__( 'Konfigurert via miljøvariabler / wp-config.php (sikker modus)', 'snippen-booking' );
			echo '</p>';
			echo '<p class="description" style="margin:4px 0 0 0; color:#075985;">';
			echo esc_html__( 'Vipps-nøkler og hemmeligheter er konfigurert i miljøet. Sensitive felter er skrivebeskyttet for å forhindre utilsiktet overskriving.', 'snippen-booking' );
			echo '</p>';
			echo '</div>';
		}

		echo '<div class="snippen-form-group" style="margin-bottom:20px; background:#f0fdf4; border:1px solid #bbf7d0; padding:16px; border-radius:8px;">';
		echo '<label style="font-weight:700; color:#166534; display:flex; align-items:center; gap:8px;">';
		echo '<input type="checkbox" name="snippen_vipps_enabled" id="snippen_vipps_enabled" value="yes" ' . checked( $vipps_enabled, 'yes', false ) . ' style="margin:0;">';
		echo esc_html__( 'Aktiver Vipps ePayment i bookingflyten', 'snippen-booking' );
		echo '</label>';
		echo '<p class="description" style="margin:4px 0 0 24px;">' . esc_html__( 'Kryss av her for å aktivere Vipps som betalingsmetode. Ha denne deaktivert inntil du har verifisert API-tilkoblingen med testknappen under.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		$env_disabled = $is_environment_env ? ' disabled="disabled" style="min-width:300px; background-color:#f1f5f9; cursor:not-allowed;"' : ' style="min-width:300px;"';
		echo '<div class="snippen-form-group" style="margin-bottom:20px;">';
		echo '<label for="snippen_vipps_environment" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Miljø / API-endepunkt', 'snippen-booking' ) . '</label>';
		echo '<select name="snippen_vipps_environment" id="snippen_vipps_environment"' . $env_disabled . '>';
		echo '<option value="test" ' . selected( $vipps_environment, 'test', false ) . '>' . esc_html__( 'Test / Sandbox (MT) - https://apitest.vipps.no', 'snippen-booking' ) . '</option>';
		echo '<option value="prod" ' . selected( $vipps_environment, 'prod', false ) . '>' . esc_html__( 'Produksjon - https://api.vipps.no', 'snippen-booking' ) . '</option>';
		echo '</select>';
		if ( $is_environment_env ) {
			$source       = VippsClient::get_setting_source( 'snippen_vipps_environment', 'SNIPPEN_VIPPS_ENVIRONMENT', 'VIPPS_ENVIRONMENT' );
			$source_label = 'constant' === $source ? 'wp-config.php' : 'miljøvariabel (.env)';
			echo '<input type="hidden" name="snippen_vipps_environment" value="' . esc_attr( $vipps_environment ) . '">';
			echo '<p class="description">' . sprintf(
				/* translators: %s: configuration source label */
				esc_html__( '🔒 Styres av %s (sikker modus). Endre verdien der for å bytte miljø.', 'snippen-booking' ),
				esc_html( $source_label )
			) . '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'Bruk Test / Sandbox for å teste med Vipps MT-testbrukere før publisering i produksjon.', 'snippen-booking' ) . '</p>';
		}
		echo '</div>';

		$client_id_attrs = $is_client_id_env ? ' readonly="readonly" style="background-color:#f1f5f9; cursor:not-allowed;"' : '';
		echo '<div class="snippen-form-group" style="margin-bottom:20px;">';
		echo '<label for="snippen_vipps_client_id" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Client ID', 'snippen-booking' ) . '</label>';
		echo '<input type="text" name="snippen_vipps_client_id" id="snippen_vipps_client_id" value="' . esc_attr( $vipps_client_id ) . '" class="regular-text" placeholder="f.eks. 3fa85f64-5717-4562-b3fc-2c963f66afa6"' . $client_id_attrs . '>';
		if ( $is_client_id_env ) {
			echo '<p class="description">' . esc_html__( 'Styres av miljøvariabler / wp-config.php (sikker modus).', 'snippen-booking' ) . '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'Klient-ID fra Vipps Developer Portal.', 'snippen-booking' ) . '</p>';
		}
		echo '</div>';

		$secret_placeholder = '';
		$secret_attrs       = '';
		$secret_help        = '';
		if ( $is_secret_env ) {
			$secret_placeholder = __( '•••••••••••••••• (Definert i miljø / wp-config.php)', 'snippen-booking' );
			$secret_attrs       = ' readonly="readonly" style="background-color:#f1f5f9; cursor:not-allowed;"';
			$secret_help        = __( 'Styres av miljøvariabler / wp-config.php (sikker modus). Feltet er skrivebeskyttet.', 'snippen-booking' );
		} elseif ( ! empty( $vipps_client_secret ) ) {
			$secret_placeholder = '••••••••••••••••';
			$secret_help        = __( 'Klienthemmelighet er lagret og maskert. La feltet stå tomt for å beholde eksisterende verdi.', 'snippen-booking' );
		} else {
			$secret_placeholder = __( 'Lim inn Client Secret', 'snippen-booking' );
			$secret_help        = __( 'Klienthemmelighet fra Vipps Developer Portal.', 'snippen-booking' );
		}

		echo '<div class="snippen-form-group" style="margin-bottom:20px;">';
		echo '<label for="snippen_vipps_client_secret" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Client Secret', 'snippen-booking' ) . '</label>';
		echo '<input type="password" name="snippen_vipps_client_secret" id="snippen_vipps_client_secret" value="" class="regular-text" placeholder="' . esc_attr( $secret_placeholder ) . '" autocomplete="new-password"' . $secret_attrs . '>';
		echo '<p class="description">' . esc_html( $secret_help ) . '</p>';
		echo '</div>';

		$sub_key_placeholder = '';
		$sub_key_attrs       = '';
		$sub_key_help        = '';
		if ( $is_sub_key_env ) {
			$sub_key_placeholder = __( '•••••••••••••••• (Definert i miljø / wp-config.php)', 'snippen-booking' );
			$sub_key_attrs       = ' readonly="readonly" style="background-color:#f1f5f9; cursor:not-allowed;"';
			$sub_key_help        = __( 'Styres av miljøvariabler / wp-config.php (sikker modus). Feltet er skrivebeskyttet.', 'snippen-booking' );
		} elseif ( ! empty( $vipps_subscription_key ) ) {
			$sub_key_placeholder = '••••••••••••••••';
			$sub_key_help        = __( 'Abonnementsnøkkel er lagret og maskert. La feltet stå tomt for å beholde eksisterende verdi.', 'snippen-booking' );
		} else {
			$sub_key_placeholder = __( 'Lim inn Subscription Key', 'snippen-booking' );
			$sub_key_help        = __( 'Abonnementsnøkkel for API-produktet (ePayment) i Vipps Developer Portal.', 'snippen-booking' );
		}

		echo '<div class="snippen-form-group" style="margin-bottom:20px;">';
		echo '<label for="snippen_vipps_subscription_key" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Subscription Key (Ocp-Apim-Subscription-Key)', 'snippen-booking' ) . '</label>';
		echo '<input type="password" name="snippen_vipps_subscription_key" id="snippen_vipps_subscription_key" value="" class="regular-text" autocomplete="new-password" placeholder="' . esc_attr( $sub_key_placeholder ) . '"' . $sub_key_attrs . '>';
		echo '<p class="description">' . esc_html( $sub_key_help ) . '</p>';
		echo '</div>';

		$msn_attrs = $is_msn_env ? ' readonly="readonly" style="background-color:#f1f5f9; cursor:not-allowed;"' : '';
		echo '<div class="snippen-form-group" style="margin-bottom:20px;">';
		echo '<label for="snippen_vipps_msn" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Merchant Serial Number (MSN)', 'snippen-booking' ) . '</label>';
		echo '<input type="text" name="snippen_vipps_msn" id="snippen_vipps_msn" value="' . esc_attr( $vipps_msn ) . '" class="regular-text" placeholder="f.eks. 123456"' . $msn_attrs . '>';
		if ( $is_msn_env ) {
			echo '<p class="description">' . esc_html__( 'Styres av miljøvariabler / wp-config.php (sikker modus).', 'snippen-booking' ) . '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'Salgsstedsnummer / bedriftsnummer hos Vipps.', 'snippen-booking' ) . '</p>';
		}
		echo '</div>';

		echo '<div class="snippen-form-group" style="margin-top:20px;">';
		echo '<button type="button" id="snippen-vipps-test-btn" class="button button-secondary">' . esc_html__( 'Test tilkobling mot Vipps', 'snippen-booking' ) . '</button>';
		echo '<span id="snippen-vipps-test-spinner" class="spinner" style="float:none; margin:0 0 0 8px; vertical-align:middle;"></span>';
		echo '<div id="snippen-vipps-test-result" style="display:none; margin-top:12px; padding:10px 14px; border-radius:4px; max-width:600px;"></div>';
		echo '</div>';

		echo '</div>';

		// 5. Yale Doorman tab content
		echo '<div class="tab-content" id="tab-doorman" style="display:none; background:#fff; padding:24px; border:1px solid #ccd0d4; border-radius:4px; box-shadow: 0 1px 1px rgba(0,0,0,.04);">';
		echo '<h3 style="margin-top:0;">' . esc_html__( 'Yale Doorman Adgangskontroll (REST API)', 'snippen-booking' ) . '</h3>';

		echo '<div class="snippen-form-group" style="margin-bottom:20px; padding:12px 16px; background:#eff6ff; border:1px solid #bfdbfe; border-radius:6px;">';
		echo '<p style="margin:0 0 6px 0; font-size:13px;"><strong>' . esc_html__( 'REST API Endepunkter:', 'snippen-booking' ) . '</strong></p>';
		echo '<ul style="margin:0 0 8px 18px; list-style-type:disc; font-size:13px;">';
		echo '<li>' . esc_html__( 'Hente adgangsperioder / dørkoder:', 'snippen-booking' ) . ' <code style="background:#fff; padding:2px 6px; border:1px solid #cbd5e1; border-radius:3px;">GET ' . esc_url( rest_url( 'snippen/v1/door/bookings' ) ) . '</code></li>';
		echo '<li>' . esc_html__( 'Motta lås- og nodestatus:', 'snippen-booking' ) . ' <code style="background:#fff; padding:2px 6px; border:1px solid #cbd5e1; border-radius:3px;">POST ' . esc_url( rest_url( 'snippen/v1/door/status' ) ) . '</code></li>';
		echo '</ul>';
		echo '<p class="description" style="margin:0;">' . esc_html__( 'Doorman-nodene (snippen-doorman-service) må autentisere med en av de konfigurerte API-nøklene nedenfor som Bearer-token i Authorization-headeren eller i X-API-Key-headeren.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '<div class="snippen-form-group" style="margin-bottom: 20px;">';
		echo '<label style="font-weight:700; display:flex; align-items:center; gap:8px;">';
		echo '<input type="checkbox" name="snippen_enable_doorman_api" id="snippen_enable_doorman_api" value="yes" ' . checked( $enable_doorman_api, 'yes', false ) . ' style="margin:0;">';
		echo esc_html__( 'Aktiver Yale Doorman REST API (/wp-json/snippen/v1/door)', 'snippen-booking' );
		echo '</label>';
		echo '<p class="description" style="margin:4px 0 0 24px;">' . esc_html__( 'Når aktivert, kan snippen-doorman-service hente relevante reservasjoner og tildele dørkoder.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		$is_const_token = defined( 'SNIPPEN_DOORMAN_API_TOKEN' );
		echo '<div id="snippen-doorman-api-settings" style="' . ( 'yes' === $enable_doorman_api ? '' : 'display:none;' ) . '">';

		if ( $is_const_token ) {
			echo '<div class="notice notice-info inline" style="margin:12px 0 20px 0; padding:10px 14px; background:#f0fdf4; border-left:4px solid #16a34a; border-radius:4px;">';
			echo '<p style="margin:0; font-weight:600; color:#15803d;">';
			echo '🔒 ' . esc_html__( 'Konfigurert via konstant i wp-config.php (sikker modus)', 'snippen-booking' );
			echo '</p>';
			echo '<p class="description" style="margin:4px 0 0 0; color:#166534;">';
			echo esc_html__( 'SNIPPEN_DOORMAN_API_TOKEN er definert i wp-config.php og er aktiv som en gyldig nøkkel i tillegg til nøklene nedenfor.', 'snippen-booking' );
			echo '</p>';
			echo '</div>';
		}

		echo '<div class="snippen-form-group" style="margin-bottom: 25px;">';
		echo '<label style="display:block; font-weight:700; margin-bottom:6px; font-size:14px;">' . esc_html__( 'Doorman Services & API-nøkler (Personal Access Tokens)', 'snippen-booking' ) . '</label>';
		echo '<p class="description" style="margin-bottom:12px;">' . esc_html__( 'Definer sikre API-nøkler (PAT) for hver Doorman-service eller lokasjon. Nøklene vises kun én gang ved generering og lagres sikkert med enveis-hashing og salt.', 'snippen-booking' ) . '</p>';

		echo '<table class="widefat fixed striped" id="snippen-doorman-keys-table" style="max-width:900px; background:#fff; border:1px solid #ccd0d4; border-radius:4px;">';
		echo '<thead>';
		echo '<tr>';
		echo '<th style="width:30%; font-weight:600;">' . esc_html__( 'Tjeneste / Navn', 'snippen-booking' ) . '</th>';
		echo '<th style="width:40%; font-weight:600;">' . esc_html__( 'Maskert API-nøkkel', 'snippen-booking' ) . '</th>';
		echo '<th style="width:18%; font-weight:600;">' . esc_html__( 'Opprettet', 'snippen-booking' ) . '</th>';
		echo '<th style="width:12%; text-align:right; font-weight:600;">' . esc_html__( 'Handlinger', 'snippen-booking' ) . '</th>';
		echo '</tr>';
		echo '</thead>';
		echo '<tbody id="snippen-doorman-keys-body">';

		if ( empty( $doorman_api_keys ) ) {
			echo '<tr class="no-keys-row"><td colspan="4" style="text-align:center; padding:16px; color:#64748b;">' . esc_html__( 'Ingen API-nøkler opprettet ennå. Klikk på knappen under for å opprette en nøkkel.', 'snippen-booking' ) . '</td></tr>';
		} else {
			foreach ( $doorman_api_keys as $idx => $key_item ) {
				$key_id       = esc_attr( $key_item['id'] ?? ( 'key_' . $idx ) );
				$key_name     = esc_html( $key_item['name'] ?? '' );
				$masked_token = esc_html( $key_item['masked_token'] ?? ( ! empty( $key_item['token'] ) ? DoormanApiKeyApi::mask_token( $key_item['token'] ) : '••••••••••••••••' ) );
				$key_date     = esc_html( $key_item['created_at'] ?? '' );

				echo '<tr data-key-id="' . $key_id . '">';
				echo '<td><strong>' . $key_name . '</strong></td>';
				echo '<td><code style="background:#f1f5f9; padding:4px 8px; border-radius:4px; font-family:monospace; font-size:12px; color:#0f172a; border:1px solid #cbd5e1;">' . $masked_token . '</code></td>';
				echo '<td style="color:#64748b; font-size:13px;">' . $key_date . '</td>';
				echo '<td style="text-align:right;">';
				echo '<button type="button" class="button button-link-delete snippen-del-key-btn" data-key-id="' . $key_id . '" style="color:#d63638; text-decoration:none; padding:4px 8px;">' . esc_html__( 'Slett', 'snippen-booking' ) . '</button>';
				echo '</td>';
				echo '</tr>';
			}
		}

		echo '</tbody>';
		echo '</table>';

		echo '<div style="margin-top:12px;">';
		echo '<button type="button" class="button button-secondary" id="snippen-open-create-key-modal-btn">+ ' . esc_html__( 'Opprett ny API-nøkkel', 'snippen-booking' ) . '</button>';
		echo '</div>';

		// Modals
		echo '<div id="snippen-modal-create-key" style="display:none; position:fixed; z-index:100000; left:0; top:0; width:100%; height:100%; background:rgba(0,0,0,0.5); align-items:center; justify-content:center;">';
		echo '<div style="background:#fff; border-radius:8px; padding:24px; max-width:480px; width:90%; box-shadow:0 10px 25px rgba(0,0,0,0.2);">';
		echo '<h3 style="margin-top:0; font-size:18px; margin-bottom:12px;">' . esc_html__( 'Opprett ny Doorman API-nøkkel (PAT)', 'snippen-booking' ) . '</h3>';
		echo '<p class="description" style="margin-bottom:16px;">' . esc_html__( 'Angi et beskrivende navn for tjenesten eller lokasjonen (f.eks. "Hovedinngang Grendehus"). Nøkkelen genereres automatisk.', 'snippen-booking' ) . '</p>';
		echo '<div style="margin-bottom:16px;">';
		echo '<label for="snippen-new-key-name" style="display:block; font-weight:600; margin-bottom:6px;">' . esc_html__( 'Tjenestenavn / Beskrivelse:', 'snippen-booking' ) . '</label>';
		echo '<input type="text" id="snippen-new-key-name" class="regular-text" style="width:100%; padding:6px 10px;" placeholder="' . esc_attr__( 'F.eks. Hovedinngang Grendehus', 'snippen-booking' ) . '">';
		echo '</div>';
		echo '<div id="snippen-create-key-error" style="display:none; color:#dc2626; margin-bottom:12px; font-size:13px;"></div>';
		echo '<div style="display:flex; justify-content:flex-end; gap:8px;">';
		echo '<button type="button" class="button" id="snippen-cancel-create-key-btn">' . esc_html__( 'Avbryt', 'snippen-booking' ) . '</button>';
		echo '<button type="button" class="button button-primary" id="snippen-submit-create-key-btn">' . esc_html__( 'Generer nøkkel', 'snippen-booking' ) . '</button>';
		echo '</div>';
		echo '</div>';
		echo '</div>';

		echo '<div id="snippen-modal-reveal-key" style="display:none; position:fixed; z-index:100000; left:0; top:0; width:100%; height:100%; background:rgba(0,0,0,0.5); align-items:center; justify-content:center;">';
		echo '<div style="background:#fff; border-radius:8px; padding:24px; max-width:540px; width:90%; box-shadow:0 10px 25px rgba(0,0,0,0.2);">';
		echo '<h3 style="margin-top:0; font-size:18px; color:#15803d; margin-bottom:12px;">🎉 ' . esc_html__( 'Ny API-nøkkel generert', 'snippen-booking' ) . '</h3>';
		echo '<div style="background:#fef3c7; border:1px solid #f59e0b; color:#92400e; padding:12px 14px; border-radius:6px; margin-bottom:16px; font-size:13px; line-height:1.5;">';
		echo '<strong>⚠️ ' . esc_html__( 'Viktig sikkerhetsvarsel:', 'snippen-booking' ) . '</strong><br>';
		echo esc_html__( 'Kopier og ta vare på denne API-nøkkelen nå. Av sikkerhetsmessige årsaker lagres den kryptert og vil aldri vises igjen.', 'snippen-booking' );
		echo '</div>';
		echo '<div style="margin-bottom:16px;">';
		echo '<label for="snippen-reveal-token-input" style="display:block; font-weight:600; margin-bottom:6px;">' . esc_html__( 'Din API-nøkkel (Bearer token):', 'snippen-booking' ) . '</label>';
		echo '<div style="display:flex; gap:8px;">';
		echo '<input type="text" id="snippen-reveal-token-input" readonly style="font-family:monospace; font-size:13px; width:100%; padding:8px 10px; background:#f8fafc; font-weight:600; border:1px solid #cbd5e1; border-radius:4px;" value="">';
		echo '<button type="button" class="button button-primary" id="snippen-copy-token-btn" style="white-space:nowrap;">' . esc_html__( '📋 Kopier', 'snippen-booking' ) . '</button>';
		echo '</div>';
		echo '</div>';
		echo '<div style="display:flex; justify-content:flex-end;">';
		echo '<button type="button" class="button button-secondary" id="snippen-close-reveal-modal-btn">' . esc_html__( 'Jeg har lagret nøkkelen', 'snippen-booking' ) . '</button>';
		echo '</div>';
		echo '</div>';
		echo '</div>';

		echo '</div>';

		echo '<div class="snippen-form-group" style="margin-bottom: 20px;">';
		echo '<label for="snippen_doorman_expose_hours_before" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Eksponeringshorisont (timer før start)', 'snippen-booking' ) . '</label>';
		echo '<input type="number" name="snippen_doorman_expose_hours_before" id="snippen_doorman_expose_hours_before" value="' . esc_attr( $doorman_expose_hours ) . '" class="small-text" min="1">';
		echo '<p class="description" style="margin-top:4px;">' . esc_html__( 'Hvor mange timer før bookingstart skal reservasjonen dukke opp i Doorman API-listen. Standard er 168 timer (7 dager).', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '<div class="snippen-form-group" style="margin-bottom: 20px;">';
		echo '<label for="snippen_doorman_buffer_minutes_before" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Adgangsbuffer før start (minutter)', 'snippen-booking' ) . '</label>';
		echo '<input type="number" name="snippen_doorman_buffer_minutes_before" id="snippen_doorman_buffer_minutes_before" value="' . esc_attr( $doorman_buffer_minutes ) . '" class="small-text" min="0">';
		echo '<p class="description" style="margin-top:4px;">' . esc_html__( 'Hvor mange minutter før leietidens start skal koden være aktiv i låsen. Standard er 30 minutter.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '<div class="snippen-form-group" style="margin-bottom: 20px;">';
		echo '<label for="snippen_doorman_grace_minutes_after" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Grace-periode etter slutt (minutter)', 'snippen-booking' ) . '</label>';
		echo '<input type="number" name="snippen_doorman_grace_minutes_after" id="snippen_doorman_grace_minutes_after" value="' . esc_attr( $doorman_grace_minutes ) . '" class="small-text" min="0">';
		echo '<p class="description" style="margin-top:4px;">' . esc_html__( 'Hvor mange minutter etter leietidens slutt skal koden forbli aktiv i låsen (f.eks. for opprydding/gjenglemte ting). Standard er 120 minutter (2 timer).', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '<div class="snippen-form-group" style="margin-bottom: 20px;">';
		echo '<label for="snippen_doorman_booking_statuses" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Kvalifiserende bookingstatuser', 'snippen-booking' ) . '</label>';
		echo '<input type="text" name="snippen_doorman_booking_statuses" id="snippen_doorman_booking_statuses" value="' . esc_attr( $doorman_statuses ) . '" class="regular-text">';
		echo '<p class="description" style="margin-top:4px;">' . esc_html__( 'Kommaseparert liste over bookingstatuser som skal kvalifisere for dørkode (f.eks. confirmed).', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '<div class="snippen-form-group" style="margin-bottom: 20px;">';
		echo '<label for="snippen_doorman_offline_tolerance_minutes" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Varslingsterskel ved nedetid (minutter)', 'snippen-booking' ) . '</label>';
		echo '<input type="number" name="snippen_doorman_offline_tolerance_minutes" id="snippen_doorman_offline_tolerance_minutes" value="' . esc_attr( $doorman_offline_tolerance ) . '" class="small-text" min="0">';
		echo '<p class="description" style="margin-top:4px;">' . esc_html__( 'Hvor mange minutter uten statusrapport fra en Doorman-tjeneste før den regnes som offline og e-postvarsel sendes til booking-administratorer (én gang per nedetidsperiode). Standard er 60 minutter. Sett til 0 for å deaktivere e-postvarsling.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '<div class="snippen-form-group" style="margin-bottom: 20px;">';
		echo '<label style="font-weight:700; display:flex; align-items:center; gap:8px;">';
		echo '<input type="checkbox" name="snippen_doorman_lock_alert_enabled" id="snippen_doorman_lock_alert_enabled" value="yes" ' . checked( $doorman_lock_alert_enabled, 'yes', false ) . ' style="margin:0;">';
		echo esc_html__( 'Varsle administrator ved ulåst/åpen dør eller autolåsing utenom booking', 'snippen-booking' );
		echo '</label>';
		echo '<p class="description" style="margin:4px 0 0 24px;">' . esc_html__( 'Sender varsel til administratorer dersom en dør står ulåst/åpen utenom aktive bookinger og grace-perioder, eller måtte autolåses etter utløpt grace-periode.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '<div class="snippen-form-group" style="margin-bottom: 20px;">';
		echo '<label for="snippen_doorman_lock_alert_cooldown_minutes" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Dedupliseringsvindu for låsvarsler (minutter)', 'snippen-booking' ) . '</label>';
		echo '<input type="number" name="snippen_doorman_lock_alert_cooldown_minutes" id="snippen_doorman_lock_alert_cooldown_minutes" value="' . esc_attr( $doorman_lock_cooldown ) . '" class="small-text" min="0">';
		echo '<p class="description" style="margin-top:4px;">' . esc_html__( 'Minimum tid mellom gjentatte varsler for samme uløste låshendelse på samme lås. Standard er 360 minutter (6 timer). Nullstilles automatisk når døren låses.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '</div>'; // #snippen-doorman-api-settings

		echo '</div>'; // #tab-doorman

		// 6. Generelt tab content
		echo '<div class="tab-content" id="tab-general" style="display:none; background:#fff; padding:24px; border:1px solid #ccd0d4; border-radius:4px; box-shadow: 0 1px 1px rgba(0,0,0,.04);">';
		echo '<h3 style="margin-top:0;">' . esc_html__( 'Generelle innstillinger', 'snippen-booking' ) . '</h3>';

		echo '<div class="snippen-form-group" style="margin-bottom: 20px;">';
		echo '<label style="font-weight:700; display:flex; align-items:center; gap:8px;">';
		echo '<input type="checkbox" name="snippen_enable_door_code" id="snippen_enable_door_code" value="yes" ' . checked( $enable_door_code, 'yes', false ) . ' style="margin:0;">';
		echo esc_html__( 'Aktiver dørkode-system', 'snippen-booking' );
		echo '</label>';
		echo '<p class="description" style="margin:4px 0 0 24px;">' . esc_html__( 'Aktiver adgangskontroll og tildeling av dørkoder for reservasjoner.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '<div class="snippen-form-group" style="margin-bottom: 20px;">';
		echo '<label for="snippen_terms_url" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Lenke til vilkår/regler for leie', 'snippen-booking' ) . '</label>';
		echo '<input type="url" name="snippen_terms_url" id="snippen_terms_url" value="' . esc_url( $terms_url ) . '" class="regular-text" placeholder="https://...">';
		echo '<p class="description" style="margin-top:4px;">' . esc_html__( 'Hvis feltet er tomt, vises ikke akseptboksen i booking-skjemaet.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '<div class="snippen-form-group" style="margin-bottom: 20px;">';
		echo '<label for="snippen_booking_horizon_weeks" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Hvor mange uker frem i tid skal kalenderen vise?', 'snippen-booking' ) . '</label>';
		echo '<input type="number" name="snippen_booking_horizon_weeks" id="snippen_booking_horizon_weeks" value="' . esc_attr( $horizon_weeks ) . '" class="small-text" min="1" max="520">';
		echo '<p class="description" style="margin-top:4px;">' . esc_html__( 'Standard er 52 uker (1 år). Kalender-nedtrekksmenyen vil vise dette antallet uker frem i tid.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		$user_cancellation_days = get_option( 'snippen_user_cancellation_days', 14 );
		echo '<div class="snippen-form-group" style="margin-bottom: 20px;">';
		echo '<label for="snippen_user_cancellation_days" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Frist for avbestilling (dager før booking start)', 'snippen-booking' ) . '</label>';
		echo '<input type="number" name="snippen_user_cancellation_days" id="snippen_user_cancellation_days" value="' . esc_attr( $user_cancellation_days ) . '" class="small-text" min="0">';
		echo '<p class="description" style="margin-top:4px;">' . esc_html__( 'Antall dager før booking start at bruker kan slette egne ubekreftede og ubetalte bookinger. Standard er 14 dager.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		$cleaning_end_time = get_option( 'snippen_cleaning_end_time', '11:00' );
		if ( empty( $cleaning_end_time ) ) {
			$cleaning_end_time = '11:00';
		}
		echo '<div class="snippen-form-group" style="margin-bottom: 20px;">';
		echo '<label for="snippen_cleaning_end_time" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Varighet for utvask neste dag (sluttidspunkt)', 'snippen-booking' ) . '</label>';
		echo '<input type="time" name="snippen_cleaning_end_time" id="snippen_cleaning_end_time" value="' . esc_attr( $cleaning_end_time ) . '" class="small-text" style="min-width:120px;">';
		echo '<p class="description" style="margin-top:4px;">' . esc_html__( 'Klokkeslett neste formiddag som utvask-reservasjonen strekker seg fram til (f.eks. 11:00). Standard er 11:00.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '<div class="snippen-form-group" style="background:#fff1f2; border:1px solid #fecdd3; padding:16px; border-radius:8px; margin-top:20px;">';
		echo '<label style="font-weight:700; color:#9f1239; display: flex; align-items: center; gap:8px;">';
		echo '<input type="checkbox" name="snippen_preserve_data_on_uninstall" value="yes" ' . checked( $preserve_data, 'yes', false ) . ' style="margin:0;">';
		echo esc_html__( 'Behold data ved avinstallering', 'snippen-booking' );
		echo '</label>';
		echo '<p class="description" style="margin: 4px 0 0 24px;">' . esc_html__( 'Hvis dette ikke er krysset av, vil all data knyttet til Snippen Booking bli slettet når pluginen slettes.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '</div>';

		// Form actions
		echo '<div class="snippen-form-actions" style="margin-top:20px;">';
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Lagre innstillinger', 'snippen-booking' ) . '</button>';
		echo '</div>';

		echo '</form></div>';

		// Tab switcher & toggle script
		echo '<script>
		jQuery(document).ready(function($) {
			$(".nav-tab-wrapper a").on("click", function(e) {
				e.preventDefault();
				$(".nav-tab-wrapper a").removeClass("nav-tab-active");
				$(this).addClass("nav-tab-active");
				$(".tab-content").hide();
				$("#tab-" + $(this).data("tab")).show();
			});
			$("#snippen_enable_doorman_api").on("change", function() {
				if ($(this).is(":checked")) {
					$("#snippen-doorman-api-settings").show();
				} else {
					$("#snippen-doorman-api-settings").hide();
				}
			});

			var doormanDelConfirm = ' . wp_json_encode( __( 'Er du sikker på at du vil slette denne API-nøkkelen? Eventuelle Doorman-tjenester som bruker denne nøkkelen vil miste tilgangen.', 'snippen-booking' ) ) . ';
			var doormanEmptyMsg   = ' . wp_json_encode( __( 'Ingen API-nøkler opprettet ennå. Klikk på knappen under for å opprette en nøkkel.', 'snippen-booking' ) ) . ';
			var doormanCopyBtn    = ' . wp_json_encode( __( '📋 Kopier', 'snippen-booking' ) ) . ';
			var doormanCopiedBtn  = ' . wp_json_encode( __( 'Kopiert! ✓', 'snippen-booking' ) ) . ';
			var doormanDelText    = ' . wp_json_encode( __( 'Slett', 'snippen-booking' ) ) . ';
			var doormanAjaxUrl    = ' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ';
			var doormanNonce      = ' . wp_json_encode( wp_create_nonce( 'snippen_admin_nonce' ) ) . ';

			// Open modal to create key
			$("#snippen-open-create-key-modal-btn").on("click", function(e) {
				e.preventDefault();
				$("#snippen-new-key-name").val("");
				$("#snippen-create-key-error").hide().text("");
				$("#snippen-modal-create-key").css("display", "flex");
				$("#snippen-new-key-name").focus();
			});

			// Cancel create modal
			$("#snippen-cancel-create-key-btn").on("click", function(e) {
				e.preventDefault();
				$("#snippen-modal-create-key").hide();
			});

			// Submit create key via AJAX
			$("#snippen-submit-create-key-btn").on("click", function(e) {
				e.preventDefault();
				var $btn = $(this);
				var keyName = $("#snippen-new-key-name").val();

				$btn.prop("disabled", true);
				$("#snippen-create-key-error").hide().text("");

				$.post(doormanAjaxUrl, {
					action: "snippen_create_doorman_api_key",
					nonce: doormanNonce,
					name: keyName
				}, function(res) {
					$btn.prop("disabled", false);
					if (res && res.success && res.data && res.data.key) {
						$("#snippen-modal-create-key").hide();

						// Reveal plain token
						$("#snippen-reveal-token-input").val(res.data.key.plain_token);
						$("#snippen-copy-token-btn").text(doormanCopyBtn);
						$("#snippen-modal-reveal-key").css("display", "flex");

						// Add to table
						$("#snippen-doorman-keys-body .no-keys-row").remove();
						var $row = $("<tr data-key-id=\"" + res.data.key.id + "\"></tr>");
						var $tdName = $("<td></td>").append($("<strong></strong>").text(res.data.key.name));
						var $tdToken = $("<td></td>").append($("<code style=\"background:#f1f5f9; padding:4px 8px; border-radius:4px; font-family:monospace; font-size:12px; color:#0f172a; border:1px solid #cbd5e1;\"></code>").text(res.data.key.masked_token));
						var $tdDate = $("<td style=\"color:#64748b; font-size:13px;\"></td>").text(res.data.key.created_at);
						var $tdAction = $("<td style=\"text-align:right;\"></td>").append(
							$("<button type=\"button\" class=\"button button-link-delete snippen-del-key-btn\" style=\"color:#d63638; text-decoration:none; padding:4px 8px;\"></button>")
								.attr("data-key-id", res.data.key.id)
								.text(doormanDelText)
						);
						$row.append($tdName, $tdToken, $tdDate, $tdAction);
						$("#snippen-doorman-keys-body").append($row);
					} else {
						var msg = (res && res.data && res.data.message) ? res.data.message : "Kunne ikke opprette API-nøkkel.";
						$("#snippen-create-key-error").text(msg).show();
					}
				}).fail(function() {
					$btn.prop("disabled", false);
					$("#snippen-create-key-error").text("Tilkoblingsfeil mot serveren.").show();
				});
			});

			// Copy token to clipboard
			$("#snippen-copy-token-btn").on("click", function(e) {
				e.preventDefault();
				var tokenVal = $("#snippen-reveal-token-input").val();
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(tokenVal).then(function() {
						$("#snippen-copy-token-btn").text(doormanCopiedBtn);
					});
				} else {
					$("#snippen-reveal-token-input").select();
					document.execCommand("copy");
					$("#snippen-copy-token-btn").text(doormanCopiedBtn);
				}
			});

			// Close reveal modal
			$("#snippen-close-reveal-modal-btn").on("click", function(e) {
				e.preventDefault();
				$("#snippen-modal-reveal-key").hide();
				$("#snippen-reveal-token-input").val("");
			});

			// Delete key via AJAX
			$(document).on("click", ".snippen-del-key-btn", function(e) {
				e.preventDefault();
				if (!confirm(doormanDelConfirm)) {
					return;
				}
				var $btn = $(this);
				var keyId = $btn.attr("data-key-id");
				var $row = $btn.closest("tr");

				$btn.prop("disabled", true);

				$.post(doormanAjaxUrl, {
					action: "snippen_delete_doorman_api_key",
					nonce: doormanNonce,
					key_id: keyId
				}, function(res) {
					if (res && res.success) {
						$row.remove();
						if ($("#snippen-doorman-keys-body tr").length === 0) {
							var $emptyRow = $("<tr class=\"no-keys-row\"><td colspan=\"4\" style=\"text-align:center; padding:16px; color:#64748b;\"></td></tr>");
							$emptyRow.find("td").text(doormanEmptyMsg);
							$("#snippen-doorman-keys-body").append($emptyRow);
						}
					} else {
						$btn.prop("disabled", false);
						var msg = (res && res.data && res.data.message) ? res.data.message : "Kunne ikke slette nøkkel.";
						alert(msg);
					}
				}).fail(function() {
					$btn.prop("disabled", false);
					alert("Tilkoblingsfeil mot serveren.");
				});
			});
			$("#snippen-vipps-test-btn").on("click", function(e) {
				e.preventDefault();
				var $btn = $(this);
				var $spinner = $("#snippen-vipps-test-spinner");
				var $result = $("#snippen-vipps-test-result");

				$btn.prop("disabled", true);
				$spinner.addClass("is-active");
				$result.hide();

				var payload = {
					action: "snippen_vipps_test_connection",
					nonce: typeof snippenAdmin !== "undefined" ? snippenAdmin.nonce : "' . esc_js( wp_create_nonce( 'snippen_admin_nonce' ) ) . '",
					client_id: $("#snippen_vipps_client_id").val(),
					client_secret: $("#snippen_vipps_client_secret").val(),
					subscription_key: $("#snippen_vipps_subscription_key").val(),
					msn: $("#snippen_vipps_msn").val(),
					environment: $("#snippen_vipps_environment").val()
				};

				var ajaxUrl = typeof snippenAdmin !== "undefined" ? snippenAdmin.ajaxUrl : "' . esc_url( admin_url( 'admin-ajax.php' ) ) . '";

				$.post(ajaxUrl, payload, function(res) {
					$btn.prop("disabled", false);
					$spinner.removeClass("is-active");
					$result.show();
					if (res && res.success) {
						$result.css({ "background": "#f0fdf4", "border": "1px solid #86efac", "color": "#166534" })
							.html("<strong>✓ " + (res.data && res.data.message ? res.data.message : "Tilkobling vellykket!") + "</strong>");
					} else {
						var errMsg = (res && res.data && res.data.message) ? res.data.message : "Tilkobling feilet. Vennligst kontroller opplysningene.";
						$result.css({ "background": "#fef2f2", "border": "1px solid #fca5a5", "color": "#991b1b" })
							.html("<strong>✕ " + errMsg + "</strong>");
					}
				}).fail(function() {
					$btn.prop("disabled", false);
					$spinner.removeClass("is-active");
					$result.show().css({ "background": "#fef2f2", "border": "1px solid #fca5a5", "color": "#991b1b" })
						.html("<strong>✕ Kunne ikke nå serveren for test av tilkobling.</strong>");
				});
			});
		});
		</script>';
	}

	/**
	 * Helper to render settings field
	 */
	private function render_field( $field ) {
		$key      = $field['key'];
		$label    = $field['label'];
		$type     = $field['type'];
		$required = $field['required'] ?? false;
		$desc     = $field['description'] ?? '';
		$default  = $field['default'] ?? '';
		$value    = get_option( $key, $default );
		if ( '' === $value && '' !== $default ) {
			$value = $default;
		}
		$req_mark = $required ? ' <span style="color:#dc2626;">*</span>' : '';

		echo '<div class="snippen-form-group" style="margin-bottom: 20px;">';

		if ( 'checkbox' === $type ) {
			echo '<label style="font-weight:normal; display:flex; align-items:center; gap:8px;">';
			echo '<input type="checkbox" name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '" value="yes" ' . checked( $value, 'yes', false ) . ' style="margin:0;">';
			echo esc_html( $label ) . $req_mark;
			echo '</label>';
		} else {
			echo '<label for="' . esc_attr( $key ) . '" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html( $label ) . $req_mark . '</label>';
			if ( 'password' === $type ) {
				echo '<input type="password" name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" class="regular-text" autocomplete="new-password">';
			} elseif ( 'select' === $type ) {
				echo '<select name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '" style="min-width:300px;">';
				foreach ( $field['options'] as $opt_val => $opt_lbl ) {
					echo '<option value="' . esc_attr( $opt_val ) . '" ' . selected( $value, $opt_val, false ) . '>' . esc_html( $opt_lbl ) . '</option>';
				}
				echo '</select>';
			} elseif ( 'number' === $type ) {
				echo '<input type="number" name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" class="small-text">';
			} elseif ( 'email' === $type ) {
				echo '<input type="email" name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" class="regular-text">';
			} else {
				echo '<input type="text" name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" class="regular-text">';
			}
		}

		if ( ! empty( $desc ) ) {
			echo '<p class="description" style="margin-top:4px;">' . esc_html( $desc ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Render AI SMS assistant settings section inside the SMS tab.
	 */
	private function render_ai_sms_settings_section() {
		$ai_enabled     = get_option( 'snippen_ai_enabled', 'no' );
		$has_api_key    = '' !== trim( (string) get_option( 'snippen_ai_gemini_api_key', '' ) );
		$ai_model       = get_option( 'snippen_ai_gemini_model', 'gemini-3.8-flash' );
		$selected_pages = get_option( 'snippen_ai_context_page_ids', array() );
		if ( ! is_array( $selected_pages ) ) {
			$selected_pages = array();
		}
		$selected_pages = array_map( 'absint', $selected_pages );
		$extra_context  = get_option( 'snippen_ai_extra_context', '' );
		$pages          = get_pages( array( 'post_status' => 'publish' ) );
		$terms_url      = trim( (string) get_option( 'snippen_terms_url', '' ) );
		$terms_page_id  = ( '' !== $terms_url && function_exists( 'url_to_postid' ) ) ? (int) url_to_postid( $terms_url ) : 0;

		echo '<hr style="margin:28px 0; border:0; border-top:1px solid #e2e8f0;">';
		echo '<h4>' . esc_html__( 'AI-assistent for SMS-utkast (Google Gemini Free Tier)', 'snippen-booking' ) . '</h4>';
		echo '<input type="hidden" name="snippen_ai_settings_submitted" value="1">';

		echo '<div class="snippen-form-group" style="margin-bottom: 16px;">';
		echo '<label style="font-weight:700; display:flex; align-items:center; gap:8px;">';
		echo '<input type="checkbox" name="snippen_ai_enabled" id="snippen_ai_enabled" value="yes" ' . checked( $ai_enabled, 'yes', false ) . ' style="margin:0;">';
		echo esc_html__( 'Aktiver «Foreslå svar med AI» i manuelle SMS-dialoger', 'snippen-booking' );
		echo '</label>';
		echo '<p class="description" style="margin:4px 0 0 24px;">' . esc_html__( 'Lager kun utkast i tekstfeltet. Meldinger sendes aldri automatisk.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '<div class="snippen-form-group" style="margin-bottom: 16px;">';
		echo '<label for="snippen_ai_gemini_api_key" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Google Gemini API-nøkkel', 'snippen-booking' ) . '</label>';
		echo '<input type="password" name="snippen_ai_gemini_api_key" id="snippen_ai_gemini_api_key" value="" class="regular-text" autocomplete="new-password" placeholder="' . esc_attr( $has_api_key ? __( '•••••••• (lagret – la stå tom for å beholde)', 'snippen-booking' ) : 'AIza...' ) . '">';
		echo '<p class="description" style="margin-top:4px;">' . esc_html__( 'Gratis API-nøkkel hentes fra Google AI Studio (aistudio.google.com). Personopplysninger (navn, telefon, e-post, dørkoder) sendes ikke til API-et.', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '<div class="snippen-form-group" style="margin-bottom: 16px;">';
		echo '<label for="snippen_ai_gemini_model" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Gemini-modell', 'snippen-booking' ) . '</label>';
		echo '<input type="text" name="snippen_ai_gemini_model" id="snippen_ai_gemini_model" value="' . esc_attr( $ai_model ) . '" class="regular-text" placeholder="gemini-3.8-flash">';
		echo '<p class="description" style="margin-top:4px;">' . esc_html__( 'Standard: gemini-3.8-flash (anbefalt for gratisnivået).', 'snippen-booking' ) . '</p>';
		echo '</div>';

		echo '<div class="snippen-form-group" style="margin-bottom: 16px;">';
		echo '<label style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'WordPress-sider som kunnskapsbase', 'snippen-booking' ) . '</label>';
		if ( $terms_page_id > 0 ) {
			echo '<p class="description" style="margin:0 0 6px 0; color:#15803d;">' . esc_html__( 'Vilkårssiden fra «Lenke til vilkår/regler for leie» inkluderes automatisk.', 'snippen-booking' ) . '</p>';
		}
		if ( ! empty( $pages ) ) {
			echo '<div style="max-height:160px; overflow-y:auto; border:1px solid #cbd5e1; border-radius:4px; padding:8px 12px; background:#f8fafc; max-width:460px;">';
			foreach ( $pages as $page ) {
				$pid     = (int) $page->ID;
				$checked = in_array( $pid, $selected_pages, true ) ? ' checked' : '';
				echo '<label style="display:flex; align-items:center; gap:6px; margin-bottom:4px; font-weight:normal;">';
				echo '<input type="checkbox" name="snippen_ai_context_page_ids[]" value="' . esc_attr( $pid ) . '"' . $checked . ' style="margin:0;">';
				echo esc_html( $page->post_title );
				if ( $pid === $terms_page_id ) {
					echo ' <span style="font-size:11px; color:#15803d;">(' . esc_html__( 'Vilkår', 'snippen-booking' ) . ')</span>';
				}
				echo '</label>';
			}
			echo '</div>';
		} else {
			echo '<p class="description">' . esc_html__( 'Ingen publiserte WordPress-sider funnet.', 'snippen-booking' ) . '</p>';
		}
		echo '</div>';

		echo '<div class="snippen-form-group" style="margin-bottom: 16px;">';
		echo '<label for="snippen_ai_extra_context" style="display:block; font-weight:600; margin-bottom:5px;">' . esc_html__( 'Ekstra praktisk info / FAQ for AI', 'snippen-booking' ) . '</label>';
		echo '<textarea name="snippen_ai_extra_context" id="snippen_ai_extra_context" rows="4" class="large-text" style="max-width:600px;" placeholder="' . esc_attr__( 'F.eks. parkering, søppelhåndtering, wifi, kontaktperson i styret...', 'snippen-booking' ) . '">' . esc_textarea( $extra_context ) . '</textarea>';
		echo '</div>';
	}
}
