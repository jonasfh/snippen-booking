<?php
/**
 * Notification Template Service
 *
 * Manages notification template storage, retrieval, and rendering with placeholders.
 *
 * @package SnippenBooking\Service\Notification
 */

namespace SnippenBooking\Service\Notification;

use SnippenBooking\Database\Repository\NotificationTemplateRepository;

/**
 * Class NotificationTemplateService
 */
class NotificationTemplateService {

	/**
	 * Template repository instance
	 *
	 * @var NotificationTemplateRepository
	 */
	private $repository;

	/**
	 * Placeholder registry instance
	 *
	 * @var PlaceholderRegistry
	 */
	private $registry;

	/**
	 * Constructor
	 *
	 * @param PlaceholderRegistry|null            $registry   Optional custom registry.
	 * @param NotificationTemplateRepository|null $repository Optional custom repository.
	 */
	public function __construct( ?PlaceholderRegistry $registry = null, ?NotificationTemplateRepository $repository = null ) {
		$this->registry   = $registry ?: new PlaceholderRegistry();
		$this->repository = $repository ?: new NotificationTemplateRepository();
	}

	/**
	 * Get repository instance
	 *
	 * @return NotificationTemplateRepository
	 */
	public function get_repository(): NotificationTemplateRepository {
		return $this->repository;
	}

	/**
	 * Get all templates organized by event type and channel
	 *
	 * @return array
	 */
	public function get_all_templates(): array {
		$templates = array();

		$event_types = array( 'user_activation', 'booking_confirmation', 'admin_booking', 'password_reset', 'payment_reminder', 'payment_receipt_uploaded', 'booking_confirmed', 'payment_received', 'booking_rejected', 'door_code_updated', 'inbound_sms_received', 'rental_feedback', 'booking_reminder', 'sms_gateway_alert', 'doorman_alert', 'doorman_lock_alert' );
		$channels    = array( 'sms', 'email' );

		foreach ( $event_types as $event_type ) {
			$templates[ $event_type ] = array();
			foreach ( $channels as $channel ) {
				$templates[ $event_type ][ $channel ] = $this->get_template( $event_type, $channel );
			}
		}

		return $templates;
	}

	/**
	 * Get a template by event type and channel
	 *
	 * @param string $event_type Event type.
	 * @param string $channel    Channel (sms/email).
	 * @return array Template data with keys: subject, body, is_default.
	 */
	public function get_template( string $event_type, string $channel ): array {
		$db_row = $this->repository->find_by_connected_and_type( $event_type, $channel );

		if ( $db_row ) {
			return array(
				'id'         => (int) $db_row->id,
				'subject'    => $db_row->title ?: '',
				'body'       => $db_row->message,
				'is_default' => false,
			);
		}

		$default               = $this->get_default_template( $event_type, $channel );
		$default['is_default'] = true;

		return $default;
	}

	/**
	 * Get default template for an event and channel
	 *
	 * @param string $event_type Event type.
	 * @param string $channel    Channel (sms/email).
	 * @return array
	 */
	public function get_default_template( string $event_type, string $channel ): array {
		$norm_type = PlaceholderRegistry::normalize_context( $event_type );

		$defaults = array(
			'account-activation'       => array(
				'sms'   => array(
					'subject' => '',
					'body'    => __( 'Din bekreftelseskode for Snippen Booking er: {{confirmation_code}}. Koden er gyldig i 15 minutter.', 'snippen-booking' ),
				),
				'email' => array(
					'subject' => __( 'Bekreftelseskode for Snippen Booking', 'snippen-booking' ),
					'body'    => __( "Hallo {{user_name}},\n\nDin bekreftelseskode for Snippen Booking er: {{confirmation_code}}\n\nKoden er gyldig i 15 minutter.\n\nVennligst enter koden på siden for å bekrefte kontoen din.", 'snippen-booking' ),
				),
			),
			'booking-confirmation'     => array(
				'sms'   => array(
					'subject' => '',
					'body'    => __( 'Takk for din bookingforespørsel for {{booking_objects}} den {{booking_date}}. Betaling: Bank {{bank_account}}, Vipps {{vipps_number}} ({{booking_price}} kr). {{payment_instructions}} Se detaljer: {{booking_url}}', 'snippen-booking' ),
				),
				'email' => array(
					'subject' => __( 'Bekreftelse på din bookingforespørsel', 'snippen-booking' ),
					'body'    => __( "Hallo {{user_name}},\n\nTakk for din bookingforespørsel for {{booking_objects}} den {{booking_date}}.\n\nBetalingsinformasjon:\nBankkontonr: {{bank_account}}\nVipps: {{vipps_number}}\nBeløp: {{booking_price}} kr\n\n{{payment_instructions}}\n\nDu kan se detaljer om din booking her: {{booking_url}}\n\nVed spørsmål, kontakt oss.", 'snippen-booking' ),
				),
			),
			'admin-booking-alert'      => array(
				'sms'   => array(
					'subject' => '',
					'body'    => __( 'Ny bookingforespørsel for {{booking_objects}} den {{booking_date}} fra {{user_name}}.', 'snippen-booking' ),
				),
				'email' => array(
					'subject' => __( 'Ny Bookingforespørsel - {{booking_objects}}', 'snippen-booking' ),
					'body'    => __( "Ny bookingforespørsel mottatt:\n\nLokale: {{booking_objects}}\nDato: {{booking_date}}\nNavn: {{user_name}}\nEmail: {{user_email}}\nTelefon: {{user_phone}}\nBeskrivelse: {{booking_description}}\n\nVennligst logg inn i administrasjonsgrensesnittet for å håndtere denne forespørselen.", 'snippen-booking' ),
				),
			),
			'password-reset'           => array(
				'sms'   => array(
					'subject' => '',
					'body'    => __( 'For å tilbakestille passordet ditt, trykk på denne lenken: {{reset_link}}', 'snippen-booking' ),
				),
				'email' => array(
					'subject' => __( 'Tilbakestill passord', 'snippen-booking' ),
					'body'    => __( "Hallo {{user_name}},\n\nNoen har bedt om å tilbakestille passordet for din konto.\n\nHvis dette var en feiltakelse, kan du se bort fra denne e-posten.\n\nFor å tilbakestille passordet ditt, trykk på denne lenken:\n{{reset_link}}", 'snippen-booking' ),
				),
			),
			'payment-reminder'         => array(
				'sms'   => array(
					'subject' => '',
					'body'    => __( 'Påminnelse: Betaling for {{booking_objects}} den {{booking_date}} ({{booking_price}} kr) mangler. Bank: {{bank_account}}, Vipps: {{vipps_number}}. Last opp kvittering/skjermbilde her: {{booking_url}}', 'snippen-booking' ),
				),
				'email' => array(
					'subject' => __( 'Betalingspåminnelse for din booking', 'snippen-booking' ),
					'body'    => __( "Hallo {{user_name}},\n\nDette er en påminnelse om at betaling for din booking ({{booking_objects}} den {{booking_date}}) ennå ikke er registrert.\n\nBeløp: {{booking_price}} kr\nBankkontonr: {{bank_account}}\nVipps: {{vipps_number}}\n\nNår du har gjennomført betalingen, vennligst gå til bookinglenken og last opp kvittering eller skjermbilde fra betalingen:\n{{booking_url}}\n\n{{payment_instructions}}\n\nVed spørsmål, kontakt oss.", 'snippen-booking' ),
				),
			),
			'payment-receipt-uploaded' => array(
				'sms'   => array(
					'subject' => '',
					'body'    => __( 'Ny betalingskvittering lastet opp for {{booking_objects}} den {{booking_date}} ({{booking_price}} kr). Kunde: {{user_name}}. Se detaljer: {{booking_url}}', 'snippen-booking' ),
				),
				'email' => array(
					'subject' => __( 'Ny betalingskvittering lastet opp - {{booking_objects}}', 'snippen-booking' ),
					'body'    => __( "Hallo Admin,\n\nDet har blitt lastet opp ny betalingsdokumentasjon (kvittering/skjermbilde) for en booking.\n\nKunde: {{user_name}} ({{user_email}})\nBooking: {{booking_objects}} den {{booking_date}}\nBeløp: {{booking_price}} kr\n\nDu kan se bookingdetaljer og opplastet fil her:\n{{booking_url}}", 'snippen-booking' ),
				),
			),
			'booking-confirmed'        => array(
				'sms'   => array(
					'subject' => '',
					'body'    => __( 'Din reservasjon for {{booking_objects}} den {{booking_date}} {{booking_time}} er nå godkjent og bekreftet! Se detaljer: {{booking_url}}', 'snippen-booking' ),
				),
				'email' => array(
					'subject' => __( 'Din reservasjon er godkjent og bekreftet - {{booking_objects}}', 'snippen-booking' ),
					'body'    => __( "Hallo {{user_name}},\n\nDin reservasjon for {{booking_objects}} den {{booking_date}} {{booking_time}} er nå godkjent og bekreftet.\n\nDu kan se detaljer om din booking her:\n{{booking_url}}\n\nVelkommen til oss!", 'snippen-booking' ),
				),
			),
			'payment-received'         => array(
				'sms'   => array(
					'subject' => '',
					'body'    => __( 'Tusen takk for mottatt betaling for reservasjon ({{booking_objects}}, {{booking_date}} {{booking_time}}). Se detaljer: {{booking_url}}', 'snippen-booking' ),
				),
				'email' => array(
					'subject' => __( 'Betaling bekreftet - {{booking_objects}}', 'snippen-booking' ),
					'body'    => __( "Hallo {{user_name}},\n\nTusen takk for mottatt betaling for reservasjon ({{booking_objects}}, {{booking_date}} {{booking_time}}).\n\nBeløp: {{booking_price}} kr\n\nDu kan se oppdatert bookingstatus her:\n{{booking_url}}\n\nVennlig hilsen,\nSnippen", 'snippen-booking' ),
				),
			),
			'booking-rejected'         => array(
				'sms'   => array(
					'subject' => '',
					'body'    => __( 'Din reservasjonsforespørsel for {{booking_objects}} den {{booking_date}} har dessverre blitt avslått. Begrunnelse: {{rejection_reason}}. Se detaljer: {{booking_url}}', 'snippen-booking' ),
				),
				'email' => array(
					'subject' => __( 'Reservasjonsforespørsel avslått - {{booking_objects}}', 'snippen-booking' ),
					'body'    => __( "Hallo {{user_name}},\n\nDin reservasjonsforespørsel for {{booking_objects}} den {{booking_date}} {{booking_time}} har dessverre blitt avslått av styret.\n\nBegrunnelse:\n{{rejection_reason}}\n\nDu kan se detaljer om din reservasjon her:\n{{booking_url}}\n\nTa gjerne kontakt med styret ved spørsmål.\n\nVennlig hilsen,\nSnippen", 'snippen-booking' ),
				),
			),
			'door-code-updated'        => array(
				'sms'   => array(
					'subject' => '',
					'body'    => __( 'Hei {{user_name}}! Din dørkode for {{booking_objects}} er {{door_code}}. Koden er gyldig fra {{door_code_valid_from}} til {{door_code_valid_to}}. Se detaljer: {{booking_url}}', 'snippen-booking' ),
				),
				'email' => array(
					'subject' => __( 'Dørkode for din booking - {{booking_objects}}', 'snippen-booking' ),
					'body'    => __( "Hei {{user_name}},\n\nHer er din dørkode for leie av {{booking_objects}}:\n\nDørkode: {{door_code}}\n\nKoden er aktiv og gyldig i følgende tidsrom:\nFra: {{door_code_valid_from}}\nTil:  {{door_code_valid_to}}\n(Dette inkluderer adgang før start for forberedelser og etter slutt for rydding/låsing).\n\nAvtalt leietid: {{booking_date}} {{booking_time}}\n\nDu kan også se oppdatert bookinginformasjon på din side:\n{{booking_url}}\n\nVennlig hilsen,\nSnippen", 'snippen-booking' ),
				),
			),
			'inbound-sms-received'     => array(
				'sms'   => array(
					'subject' => '',
					'body'    => __( '[Snippen] Ny SMS fra {{sender_phone}}: "{{incoming_message}}". Se innboks: {{inbox_url}}', 'snippen-booking' ),
				),
				'email' => array(
					'subject' => __( 'Ny SMS mottatt fra {{sender_phone}}', 'snippen-booking' ),
					'body'    => __( "Hei!\n\nDet er mottatt en ny innkommende SMS på Snippen SMS-tjeneste.\n\nAvsender: {{sender_phone}}\nKunde: {{user_name}}\nTilknyttet booking: {{booking_objects}} ({{booking_date}})\n\nMeldingstekst:\n--------------------------------------------------\n{{incoming_message}}\n--------------------------------------------------\n\nDu kan behandle og svare på henvendelsen i SMS-innboksen:\n{{inbox_url}}", 'snippen-booking' ),
				),
			),
			'rental-feedback'          => array(
				'sms'   => array(
					'subject' => '',
					'body'    => __( 'Hei {{user_name}}! Takk for at du leide {{booking_objects}} den {{booking_date}}. Vi setter stor pris på om du vil gi oss en kort tilbakemelding på leieforholdet her: https://example.com', 'snippen-booking' ),
				),
				'email' => array(
					'subject' => __( 'Tilbakemelding på ditt leieforhold - {{booking_objects}}', 'snippen-booking' ),
					'body'    => __( "Hei {{user_name}},\n\nTakk for at du leide {{booking_objects}} den {{booking_date}} ({{booking_time}}).\n\nVi håper dere hadde et fint opphold! For at vi skal kunne forbedre tilbudet vårt, setter vi stor pris på om du tar deg tid til å svare på et kort spørreskjema om leieforholdet:\nhttps://example.com\n\nDu kan også se detaljer om din booking her:\n{{booking_url}}\n\nVennlig hilsen,\nSnippen", 'snippen-booking' ),
				),
			),
			'booking-reminder'         => array(
				'sms'   => array(
					'subject' => '',
					'body'    => __( "Din reservasjon av {{booking_objects}} starter om {{days_until_booking}} dager. Hvis du lurer på noe i den forbindelse, kan du svare på denne meldingen.\nMvh Snippen", 'snippen-booking' ),
				),
				'email' => array(
					'subject' => __( 'Påminnelse: Din reservasjon av {{booking_objects}} starter om {{days_until_booking}} dager', 'snippen-booking' ),
					'body'    => __( "Hei {{user_name}},\n\nDin reservasjon av {{booking_objects}} den {{booking_date}} ({{booking_time}}) starter om {{days_until_booking}} dager.\n\nDu kan se detaljer om din reservasjon her:\n{{booking_url}}\n\nHvis du lurer på noe i den forbindelse, kan du svare på denne meldingen.\n\nMvh Snippen", 'snippen-booking' ),
				),
			),
			'sms-gateway-alert'        => array(
				'sms'   => array(
					'subject' => '',
					'body'    => '',
				),
				'email' => array(
					'subject' => __( 'Advarsel: Snippen SMS-tjeneste svarer ikke', 'snippen-booking' ),
					'body'    => __( "Hei Admin,\n\nSnippen SMS-tjeneste (snippen-sms-service) har ikke pollet booking-endepunktet innenfor konfigurert toleranse.\n\nSiste registrerte polling: {{last_poll_time}}\nTid siden siste polling: {{minutes_since_poll}} minutter ({{seconds_since_poll}} sekunder)\nKonfigurert toleranse: {{tolerance_seconds}} sekunder\n\nVennligst kontroller at SMS-tjenesten (snippen-sms-service) kjører og har nettverkstilgang.\n\nInnstillinger for SMS-tjenesten:\n{{settings_url}}", 'snippen-booking' ),
				),
			),
			'doorman-alert'            => array(
				'sms'   => array(
					'subject' => '',
					'body'    => '',
				),
				'email' => array(
					'subject' => __( 'Advarsel: Doorman-tjeneste ({{service_name}}) er offline', 'snippen-booking' ),
					'body'    => __( "Hei Admin,\n\nDoorman-tjenesten «{{service_name}}» (ID: {{service_id}}) har ikke rapportert status innenfor konfigurert toleranse.\n\nSist sett: {{last_seen_time}}\nTid siden siste rapport: {{minutes_since_seen}} minutter\nKonfigurert terskel: {{tolerance_minutes}} minutter\n\nVennligst kontroller at snippen-doorman-service kjører og har nettverkstilgang.\n\nStatusside for Doorman:\n{{status_url}}\n\nInnstillinger:\n{{settings_url}}", 'snippen-booking' ),
				),
			),
			'doorman-lock-alert'       => array(
				'sms'   => array(
					'subject' => '',
					'body'    => __( 'Snippen Dørlås-varsel ({{lock_name}}): {{event_summary}}. Lås: {{lock_status}}, Dør: {{door_status}}. Handling: {{action_taken}} ({{occurred_at}}).', 'snippen-booking' ),
				),
				'email' => array(
					'subject' => __( 'Varsel: Dørlås «{{lock_name}}» — {{event_summary}}', 'snippen-booking' ),
					'body'    => __( "Hei Admin,\n\nDet er registrert en låshendelse utenom aktiv booking og grace-periode for «{{lock_name}}»:\n\nHendelse: {{event_summary}}\nLåsestatus: {{lock_status}}\nDørstatus: {{door_status}}\nUtført handling: {{action_taken}}\nTidspunkt: {{occurred_at}}\nDoorman-node: {{service_name}} ({{service_id}})\n\nStatusside for Doorman:\n{{status_url}}\n\nInnstillinger:\n{{settings_url}}", 'snippen-booking' ),
				),
			),
		);

		return $defaults[ $norm_type ][ $channel ] ?? array(
			'subject' => '',
			'body'    => '',
		);
	}

	/**
	 * Save a custom template
	 *
	 * @param string      $event_type Event type / connected_to.
	 * @param string      $channel    Channel (sms/email).
	 * @param string|null $subject    Subject (optional for SMS).
	 * @param string      $body       Message body.
	 * @return bool
	 */
	public function save_template( string $event_type, string $channel, ?string $subject, string $body ): bool {
		$existing = $this->repository->find_by_connected_and_type( $event_type, $channel );

		if ( $existing ) {
			return $this->repository->update(
				(int) $existing->id,
				array(
					'title'   => $subject ?: null,
					'message' => $body,
				)
			);
		}

		$inserted = $this->repository->create(
			array(
				'name'         => sprintf( '%s (%s)', ucfirst( str_replace( '_', ' ', $event_type ) ), strtoupper( $channel ) ),
				'type'         => $channel,
				'title'        => $subject ?: null,
				'message'      => $body,
				'connected_to' => $event_type,
			)
		);

		return false !== $inserted;
	}

	/**
	 * Reset a template to its default
	 *
	 * @param string $event_type Event type.
	 * @param string $channel    Channel.
	 * @return bool
	 */
	public function reset_template_to_default( string $event_type, string $channel ): bool {
		$existing = $this->repository->find_by_connected_and_type( $event_type, $channel );

		if ( $existing ) {
			return $this->repository->delete( (int) $existing->id );
		}

		return true;
	}

	/**
	 * Get the central placeholder registry
	 *
	 * @return PlaceholderRegistry
	 */
	public function get_registry(): PlaceholderRegistry {
		return $this->registry;
	}

	/**
	 * Render a template with placeholder replacements
	 *
	 * @param string $event_type Event type.
	 * @param string $channel    Channel.
	 * @param array  $context    Context data for placeholder replacement.
	 * @return array With keys: subject, body.
	 */
	public function render_template( string $event_type, string $channel, array $context ): array {
		$template = $this->get_template( $event_type, $channel );

		$subject = $this->registry->render_template( $template['subject'], $event_type, $context, false );
		$body    = $this->registry->render_template( $template['body'], $event_type, $context, false );

		return array(
			'subject' => $subject,
			'body'    => $body,
		);
	}

	/**
	 * Get all available placeholders and their descriptions
	 *
	 * @return array Placeholder => Description pairs.
	 */
	public function get_all_placeholders(): array {
		$result       = array();
		$placeholders = $this->registry->get_registered_placeholders();

		foreach ( $placeholders as $name => $definition ) {
			$result[ $name ] = $definition['label'];
		}

		return $result;
	}

	/**
	 * Get available placeholders for a given event type
	 *
	 * @param string $event_type Event type (optional).
	 * @return array Placeholder => Description pairs.
	 */
	public function get_available_placeholders( string $event_type = '' ): array {
		$result       = array();
		$placeholders = $this->registry->get_placeholders_for_context( $event_type );

		foreach ( $placeholders as $name => $definition ) {
			$result[ $name ] = $definition['label'];
		}

		return $result;
	}
}
