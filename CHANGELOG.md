# Changelog

## [2.62.0] - 2026-12-18
- (#430) [Feat] Låsestatus-overvåking, mottak av autolås-hendelser og admin-varsling (e-post og SMS):
  - **`DoorLockGuardService.php`**: Ny tjeneste som verifiserer om en lås har aktiv booking (inkl. `snippen_doorman_buffer_minutes_before` og `snippen_doorman_grace_minutes_after`), dedupliserer gjentatte varsler innenfor konfigurert cooldown (standard `360` min) og nullstiller tilstand når døren låses.
  - **`DoorLockApi.php`**: Nytt REST-endepunkt `POST /wp-json/snippen/v1/door/events` for låshendelser (`auto_locked_outside_booking`, `auto_lock_failed`, `door_open_outside_booking`, `unlocked_outside_booking`, `lock_resolved`), samt automatisk evaluering av `locks[]` i `POST /wp-json/snippen/v1/door/status`.
  - **`NotificationManager.php`, `NotificationTemplateService.php`, `NotificationTemplateInstall.php`, `PlaceholderRegistry.php` & `NotificationTemplatesPage.php`**: Lagt til varslingstypen `doorman_lock_alert` (`doorman-lock-alert`) med standardmaler for både e-post og SMS (begge aktivert som standard).
  - **`SettingsPage.php`**: Lagt til innstillinger for låsvarsling og deduplisering under **Doorman API**- og **Varslinger**-fanene.
  - **Tester**: Lagt til integrasjonstester i `tests/Integration/DoorLockGuardServiceTest.php`.

## [2.61.1] - 2026-11-26
- [Security] Oppdatert `brace-expansion` (`5.1.0`) og `minimatch` (`11.0.9`) i `package.json` / `package-lock.json` for å lukke Dependabot-varsler (#19, #20, #23).

## [2.61.0] - 2026-11-25
- [Feat] AI-assistert SMS-utkast («Foreslå svar med AI») via Google Gemini Free Tier:
  - **`AiContextBuilder.php` & `AiReplyService.php`**: Bygger anonymisert kontekst (vilkårsside, valgte WordPress-sider, ekstra FAQ, utleieregler, anonymisert bookingstatus og SMS-samtaletråd) uten PII/dørkoder, og genererer korte norske SMS-utkast via Gemini REST API (`generateContent`).
  - **`AiSmsReplyApi.php` & `Plugin.php`**: Nytt AJAX-endepunkt `wp_ajax_snippen_ai_suggest_sms_reply`.
  - **`SettingsPage.php`**: Innstillinger for aktivering, Gemini API-nøkkel, modellnavn, valg av WordPress-sider og ekstra FAQ under **SMS**-fanen.
  - **`SmsInboxPage.php`, `BookingsPage.php` & `js/admin.js`**: Knapp for AI-forslag og valgfritt stikkordfelt i både SMS Innboks-detaljmodalen og «Send SMS til kunde»-modalen.
  - **Tester**: Lagt til enhetstester i `AiReplyServiceTest.php`.

## [2.60.0] - 2026-11-24
- (#423) [Feat] Påminnelse før bookingstart (`booking_reminder`), konfigurerbart sendetidsvindu for SMS og ny **Varslinger**-fane i innstillinger:
  - **`BookingReminderService.php` & `Plugin.php`**: Daglig WP-Cron (`snippen_booking_daily_booking_reminders`) som sender påminnelse på SMS og e-post `X` dager (standard `14`, `0` deaktiverer) før bookingstart for `confirmed`-reservasjoner, med idempotens via `MessageLoggerService`.
  - **`SmsTimeWindowService.php`, `MessageLoggerService.php` & `NotificationManager.php`**: Konfigurerbart sendetidsvindu for utgående SMS (standard `08:00` – `22:00` lokal tid) med unntak for tidskritiske meldinger (`user_activation`, `password_reset`, `booking_confirmation`, `booking_confirmed`, `admin_sms_reply`, `sms_disambiguation_prompt`, `sms_disambiguation_confirmation`). Ikke-unntatte meldinger utenfor vinduet holdes i `queued`-status til vinduet åpner (både for `snippen_sms_service` outbox-polling og direkte-providere som `keysms` via `snippen_booking_flush_queued_sms`).
  - **`PlaceholderRegistry.php`, `NotificationTemplateService.php`, `NotificationTemplateInstall.php`, `NotificationTemplatesPage.php` & `BookingsPage.php`**: Lagt til plassholder `{{days_until_booking}}`, standardmaler for `booking_reminder` / `booking-reminder`, samt støtte i malredigering og meldingslogg.
  - **`SettingsPage.php`**: Ny fane **Varslinger** med matrise (`E-post | SMS | Beskrivelse`), innstilling for påminnelsesdager, sendetidsvindu og unntak for SMS, samt sammenslått **SMS**-fane (*Snippen SMS Service* + *KeySMS*).
  - **Tester**: Lagt til enhetstester i `SmsTimeWindowServiceTest.php` og `BookingReminderServiceTest.php` og oppdatert `PlaceholderRegistryTest.php` og `SettingsPageTest.php`.

## [2.59.0] - 2026-11-24
- (#421) [Feat] Lagt til e-postvarsling og konfigurerbar nedetidsterskel for `snippen-doorman-service`:
  - **`DoormanHealthService.php` & `Plugin.php`**: Periodisk helsesjekk via WP-Cron (`snippen_check_doorman_health`, hvert 15. minutt) når Doorman API er aktivert. Varsler booking-administratorer én gang per nedetidsperiode per node når statusrapport uteblir utover terskelen, og nullstilles automatisk når noden rapporterer via `POST /wp-json/snippen/v1/door/status` (`DoorLockApi::receive_status()`).
  - **`SettingsPage.php`**: Lagt til innstilling for varslingsterskel ved nedetid i minutter (`snippen_doorman_offline_tolerance_minutes`, standard `60` minutter; `0` deaktiverer varsling) under *Doorman*-fanen og e-postbryter (`snippen_email_doorman_alert_enabled`, standard `yes`) under *E-post*-fanen.
  - **Varslingsmal (`doorman_alert` / `doorman-alert`)**: Lagt til redigerbar standard e-postmal i `NotificationTemplateService.php`, `NotificationTemplateInstall.php` og `NotificationTemplatesPage.php`, plassholdere (`service_name`, `service_id`, `last_seen_time`, `minutes_since_seen`, `tolerance_minutes`, `status_url`, `settings_url`) i `PlaceholderRegistry.php`, samt `NotificationManager::send_doorman_alert()`.
  - **`DoorCodesPage.php` & `DoorLockApi.php`**: Bruker konfigurert terskel for offline-status og viser på statussiden (*Dørkoder & Adgangskontroll -> Status*) om e-postvarsel er sendt (med tidspunkt) for offline noder.
  - **Tester**: Lagt til integrasjons- og enhetstester i `DoormanHealthServiceTest.php`, `NotificationTemplateServiceTest.php` og `NotificationContextContractTest.php`.

## [2.58.0] - 2026-11-24
- (#416) [Feat] Filtrer koblingsmenyen i **SMS Innboks** (`SmsInboxPage.php`) på avsenderens normaliserte telefonnummer og forbedre visningen:
  - Viser som standard kun aktive reservasjoner som matcher avsenderens telefonnummer (normalisert via `PhoneHelper::normalize_phone()` / `SmsInboxResolverService::get_search_phones()`), med tydelig melding («Ingen reservasjoner for dette nummeret») når ingen matcher, samt valg for å vise alle reservasjoner ved behov.
  - Utvidet kolonne- og velgerbredde og beriket nedfallsmenyens etiketter med `#ID`, navn, dato og klokkeslett (`DD.MM.YYYY HH:MM–HH:MM`), booking-objekt(er) og status.
- (#417) [Fix] Skjuler nå all kommunikasjon som ikke er direkte mellom leietaker og tjenesten (inkludert `inbound_sms_received` og eventuelle fremtidige admin-/systemvarsler) som standard i kommunikasjonshistorikken på bookinger:
  - **`BookingsPage.php` (`is_filtered_message()`) & `js/admin.js` (`isSecondaryCommunication()`)**: Erstattet denylist-sjekken med en eksplisitt allowlist for direkte leietaker-kommunikasjon, samtidig som flervalgssvar fortsatt filtreres ut med mindre **Vis all kommunikasjon** er huket av.
  - **Tester**: Lagt til integrasjonstester i `SmsInboxPageTest.php` og `BookingsPageTest.php`.

## [2.57.0] - 2026-11-24
- (#419) [Feat] Overvåking av polling på `snippen-sms-service`-endepunktet og e-postvarsel til booking-administratorer ved nedetid:
  - **`SmsGatewayHealthService.php` & `SmsGatewayApi.php`**: Registrerer tidspunkt for siste gyldige polling (`snippen_sms_gateway_last_poll_at`) ved kall til `GET /outbox`, `POST /outbox/status` og `POST /inbox`, og sjekker periodisk via WP-Cron (`snippen_check_sms_gateway_health`, hvert 5. minutt) kun når `snippen-sms-service` er aktivert og konfigurert (`sync_cron_schedule()`).
  - **`SmsGatewayMonitorPage.php` & `AdminLoader.php`**: Lagt til egen admin-side **SMS Overvåking** (`snippen-booking-sms-monitor`) med sanntidsstatus, siste polling, cron-status, utboks-kø, manuell helsesjekk/nullstilling og varslingshistorikk.
  - **`SnippenSmsProvider.php` & `SettingsPage.php`**: Lagt til ny innstilling `snippen_sms_gateway_poll_tolerance_seconds` (standard: `900` sekunder / 15 minutter; `0` deaktiverer overvåking), visning av siste registrerte polling i *Snippen SMS (Gateway)*-fanen, samt e-postbryter `snippen_email_sms_gateway_alert_enabled` under *E-post*-fanen.
  - **Varslingsmal (`sms_gateway_alert` / `sms-gateway-alert`)**: Lagt til redigerbar standard e-postmal i `NotificationTemplateService.php`, `NotificationTemplateRepository.php`, `NotificationTemplateInstall.php` og `NotificationTemplatesPage.php`, plassholdere (`last_poll_time`, `seconds_since_poll`, `minutes_since_poll`, `tolerance_seconds`, `settings_url`) i `PlaceholderRegistry.php`, samt `NotificationManager::send_sms_gateway_alert()`.
  - **Tester & Dokumentasjon**: Lagt til integrasjons- og enhetstester i `SmsGatewayHealthServiceTest.php`, `NotificationTemplateServiceTest.php` og `NotificationContextContractTest.php`, samt oppdatert `README.md` og `DEV_README.md`.

## [2.56.0] - 2026-11-22
- (#412) [Feat] Lagt til **Utboks (Utgående)**-fane under **Snippen Booking > SMS Innboks** (`SmsInboxPage.php`):
  - **`MessageLoggerService.php`**: Lagt til `get_outbound_sms_messages()` og `count_outbound_sms_messages()` (samt felles `query_sms_messages()` / `build_sms_where()`), som henter utgående SMS (`channel = 'sms'` og `event_type != 'inbound_sms'`).
  - **`SmsInboxPage.php`**: Lagt til fanen *Utboks (Utgående)* med tellere for `queued` og `failed`, statusfilter (`queued`, `sent`, `failed`), visning av `event_type` og gateway-/feilmetadata, samt «Re-kø»-knapp for å legge feilede meldinger tilbake i kø.
  - **Tester**: Lagt til integrasjonstest i `SmsInboxPageTest.php`.

## [2.55.2] - 2026-11-22
- (#393) [Fix] Aggregerer nå `door_code_updated`-varslingsstatus på tvers av alle booking-ID-er i en kjede i `DoorCodesPage::get_notification_status_for_chain()`, slik at rader i **Dørkoder & Adgangskontroll** ikke vises som «Ikke varslet» når varselet ble logget på en sekundær booking i kjeden. Lagt til integrasjonstest i `DoorCodesPageTest.php`.

## [2.55.1] - 2026-11-22
- (#411) [Fix] Etablert konsekvent UTC-lagring for `wp_snippen_messages` og lokal visning i WordPress-tidssone (`Europe/Oslo`):
  - **`MessageLoggerService.php`**: Lagt til `normalize_utc_mysql()` og valgfri `$created_at`-parameter på `log_message()`, samt endret `created_at` og `modified_at` fra `current_time( 'mysql' )` (lokal tid) til `current_time( 'mysql', true )` (UTC).
  - **`SmsInboxResolverService.php`**: Viderefører `received_at` som normalisert UTC-tid til `MessageLoggerService::log_message()`, og sammenligner samtale-TTL eksplisitt i UTC.
  - **`BookingsPage.php`**: Formaterer meldingshistorikkens `created_at` via `get_date_from_gmt()` til lokal WordPress-tidssone.
  - **`bin/demo-gateway.php`**: Setter `timezone_string` til `Europe/Oslo` i testoppsettet.
  - **Tester**: Lagt til integrasjonstest i `SmsInboxResolverServiceTest.php`.

## [2.55.0] - 2026-11-15
- (#401) [Feat] Støtte for «Ikke rabattberettiget» (`exclude_from_discounts`) på prisregler med del-beregning av varighetsrabatt:
  - **Database (`Install.php`, `Migration_2_55_0.php`, `MigrationManager.php`)**: Lagt til kolonnen `exclude_from_discounts TINYINT(1) DEFAULT 0` på `wp_snippen_pricing_rules`.
  - **Pris- og rabattberegning (`PricingService.php`, `DiscountService.php`)**: Lagt til `PricingService::getPriceBreakdown()` og `DiscountService::applyDiscountWithBreakdown()` som holder blokker priset av regler med `exclude_from_discounts = 1` utenfor både varighetsberegning og rabattgrunnlag, og legger deres fastpris uendret tilbake på sluttprisen.
  - **API & Admin UI (`AvailabilityApi.php`, `BookingApi.php`, `PricingPreviewApi.php`, `PricingPage.php`)**: Oppdatert prisberegningen i alle API-er til å bruke del-beregning, lagt til avkrysningsboksen *«Ikke rabattberettiget (unntas fra varighetsrabatter)»* i prisregel-skjemaet samt «Uten rabatt»-badge i oversikten.
  - **Tester & Dokumentasjon**: Lagt til integrasjonstester i `PricingServiceTest.php` og `DiscountServiceTest.php`, samt oppdatert `README.md` og `DEV_README.md`.

## [2.54.1] - 2026-11-15
- (#399) [Fix] Fikset manglende `</div>` i Yale Doorman-fanen (`SettingsPage.php`) for `#snippen-doorman-api-settings`, som førte til at Generelt-fanen (`#tab-general`) og «Lagre innstillinger»-knappen ble nøstet inne i `#tab-doorman` og dermed skjult. Lagt til integrasjonstest i `SettingsPageTest.php`.

## [2.54.0] - 2026-11-14
- (#395) [Feat] Manuell utsendelse av spørreskjema etter avsluttet leieforhold (`rental_feedback`):
  - **Ny varslingshendelse & standardmaler (`NotificationTemplateService.php`, `NotificationTemplateRepository.php`, `NotificationTemplateInstall.php`, `PlaceholderRegistry.php`, `NotificationTemplatesPage.php`)**: Lagt til `rental_feedback` / `rental-feedback` med redigerbare standardmaler for både SMS og e-post (med `https://example.com` som plassholder-lenke til spørreskjema).
  - **Varslingsmotor & Innstillinger (`NotificationManager.php`, `SettingsPage.php`)**: Lagt til `NotificationManager::send_rental_feedback_notification()` og kanalinnstillingene `snippen_email_rental_feedback_enabled` / `snippen_sms_rental_feedback_enabled` (standard `'yes'`).
  - **Ett-klikks utsendelse i Booking Oversikt (`BookingsPage.php`, `BookingActionsApi.php`, `js/admin.js`)**: Lagt til knappen **«Send spørreskjema»** under *Booking-hjelper* på alle bookinger (via nytt AJAX-endepunkt `snippen_send_rental_feedback`), med statusmerke (`✓ Sendt`) når skjemaet allerede er sendt og bekreftelsesdialog ved gjentatt sending eller fremtidig leiedato. Malen er også tilgjengelig i den manuelle SMS/e-post-modalen.
  - **Tester & Dokumentasjon**: Lagt til enhets- og integrasjonstester i `NotificationTemplateServiceTest.php`, `NotificationContextContractTest.php` og `BookingActionsTest.php`, samt oppdatert `README.md` og `DEV_README.md`.

## [2.53.4] - 2026-11-14
- (#392) [Feat] Deteksjon av endret adgangsvindu og egen «Varsle»-knapp i Dørkoder & Adgangskontroll:
  - **Varslings-snapshot i meldingslogg (`NotificationManager.php`)**: Lagrer nå `door_code`, `calc_start`, `calc_end`, `door_code_valid_from` og `door_code_valid_to` i `metadata` på `wp_snippen_messages` ved utsending av `door_code_updated` (SMS og e-post).
  - **Deteksjon av tids- og kodeavvik (`DoorCodesPage.php`)**: Sammenligner siste varslede adgangsvindu og kode mot nåværende `DoorCodeService::get_access_window()`, og viser tydelig advarselsbadge (`⚠ Tid endret siden varsel` / `⚠ Kode endret siden varsel`) når reservasjonstid, buffer/grace-innstillinger eller kode har endret seg etter siste varsel. Bruker `wp_date()` for lokaltid på sendt-tidspunkt.
  - **Separert «Lagre» og «Varsle» (`DoorCodesPage.php` & `BookingActionsApi.php`)**: «Lagre»-knappen lagrer nå kun dørkoden uten å sende varsel, mens en egen **«Varsle»**-knapp (via nytt AJAX-endepunkt `snippen_notify_door_code`) lar administrator sende oppdatert varsel ved behov.
  - **Tester & Dokumentasjon**: Lagt til integrasjonstester i `DoorCodesPageTest.php` og oppdatert `DEV_README.md`.

## [2.53.3] - 2026-11-14
- (#390) [Fix] Konsistent placeholder-håndtering og kontraktstesting for SMS og e-post:
  - **Felles kontekstbygger (`BookingContextBuilder.php`)**: Ny tjeneste som samler bygging av booking-kontekst (inkludert `door_code_valid_from`, `door_code_valid_to`, `door_code_validity_period`, `booking_id`, `booking_type`, `payment_method` og `rejection_reason`) for både `NotificationManager` og `BookingActionsApi`.
  - **Enhetlig rendering (`BookingActionsApi.php`)**: Fjernet duplisert `get_booking_context()` og `replace_placeholders()` slik at manuell forhåndsvisning og utsending av SMS/e-post går gjennom `PlaceholderRegistry` / `NotificationTemplateService`.
  - **Trygg håndtering av tomme verdier (`PlaceholderRegistry.php`)**: Tomme strenger (`''`) som finnes i konteksten erstattes nå med `''` i ikke-streng modus (`$strict = false`) i stedet for å lekke rå `{{...}}`-tokens til mottaker, mens manglende nøkler logges.
  - **Kontraktstester (`NotificationContextContractTest.php` & `PlaceholderIntegrationTest.php`)**: Utvidet testsuiten til å dynamisk teste alle 26 registrerte placeholders, alle standardmaler (SMS og e-post) og faktiske kontekstbyggere på tvers av alle 11 varslingskontekster.

## [2.53.2] - 2026-11-14
- (#388) [Fix] Korrekt lokaltid i «Status i dørene & Doorman»-fanen (`DoorCodesPage.php`):
  - Erstattet `date_i18n( ..., strtotime( ... ) )` med `wp_date( ..., strtotime( ... ) )` via hjelpemetoden `DoorCodesPage::format_status_datetime()`, slik at ISO 8601 UTC-tidsstempler (`generated_at`, `last_received_at`, `last_seen`, `valid_from` og `valid_to`) konverteres til WordPress-nettstedets tidssone (f.eks. `Europe/Oslo`) i stedet for å vises som UTC.
  - Lagt til integrasjonstest `DoorCodesPageTest::test_status_tab_formats_utc_timestamps_in_site_timezone()` som verifiserer korrekt tidssonekonvertering for alle tidsstempler i statusfanen.

## [2.53.1] - 2026-11-10
- (#386) [Fix] Korrekt tidssone-håndtering i DoorLockApi (lokaltid konverteres til UTC):
  - **REST API (`DoorLockApi.php`)**:
    - Ny hjelpemetode `DoorLockApi::parse_booking_timestamps()` som tolker lokale booking-datoer og klokkeslett med WordPress-tidssonen (`wp_timezone()`), og konverterer dem til korrekte UTC Unix-timestamps før buffer og grace beregnes og returneres som ISO 8601 UTC-strenger (`start_time` og `end_time`).
    - Løser problemet der bookinger i norsk tid (Europe/Oslo / UTC+1 eller UTC+2) ble tolket direkte som UTC, som førte til feilaktige adgangsperioder i dørlåsen og at leietakere ble avvist i forhåndsbufferen.
    - Håndterer automatisk overganger over midnatt og sommertid/vintertid (DST).
    - Oppdatert kjede-gruppering (`build_contiguous_chains()`) og nabosøk (`find_adjacent_booking_ids()`) til å benytte samme tidssone-sikre logikk.
  - **Admin & Tjenester (`DoorCodesPage.php` & `DoorCodeService.php`)**:
    - Oppdatert `DoorCodesPage` og `DoorCodeService` til å bruke `DoorLockApi::parse_booking_timestamps()` og `wp_date()` i stedet for `date_i18n()` / `strtotime()`, for konsistent visning av lokale tidspunkter og beregning av adgangsvinduer.
  - **Tester**:
    - Utvidet `DoorLockApiTest.php` med tester for tidssonekonvertering med Europe/Oslo (både vanlig dag og midnattskryssing) og verifisering av eksakte UTC ISO-strenger.
    - Utvidet `DoorCodeServiceTest.php` med tester for adgangsvindu under Europe/Oslo-tidssone.

## [2.53.0] - 2026-11-09
- (#384) [Feature] Sikker håndtering av Doorman API-nøkler som Personal Access Tokens (PAT):
  - **Sikker token-håndtering & hashing**:
    - Doorman API-nøkler opprettes nå som hemmelige Personal Access Tokens med prefiks `sdo_` og 32 tilfeldige hex-tegn (`sdo_<32-hex>`).
    - Tokens lagres aldri i klartekst i databasen. Kun en salted kryptografisk enveis-hash beregnet med `hash_hmac('sha256', $token, wp_salt('auth'))` og en maskert representasjon lagres i `snippen_doorman_api_keys`.
    - Bakoverkompatibel automatisk migrering: Eksisterende klartekstnøkler i databasen migreres transparent til salted hash ved første gangs lesing/verifisering.
  - **Admin-grensesnitt (`SettingsPage.php`)**:
    - Nøkler i Doorman-fanen vises kun maskert (f.eks. `sdo_8f2a••••••••••••••••b4e1`). Ingen klartekstnøkler finnes i DOM eller input-felter.
    - Modal for opprettelse av ny nøkkel med tjenestenavn via AJAX.
    - Engangsvisning (One-time reveal modal) ved generering med "Kopier til utklippstavle"-knapp og tydelig sikkerhetsadvarsel om at nøkkelen aldri vises igjen.
    - Sikker sletting av nøkler via AJAX med bekreftelsesdialog.
  - **AJAX Endepunkter (`DoormanApiKeyApi.php`)**:
    - Lagt til `wp_ajax_snippen_create_doorman_api_key` for opprettelse av PAT.
    - Lagt til `wp_ajax_snippen_delete_doorman_api_key` for sletting av PAT.
    - Nonce- og rettighetsvalidering (`manage_snippen_bookings` / `manage_options`).
  - **REST API-autentisering (`DoorLockApi.php`)**:
    - `DoorLockApi::verify_token()` hasher innkommende Bearer / X-API-Key med `wp_salt('auth')` og sammenligner mot lagrede hasher med timing-safe `hash_equals()`.
  - **Tester**:
    - Lagt til `tests/Integration/DoormanApiKeyApiTest.php` som tester token-generering, hashing, maskering, auto-migrering, AJAX-opprettelse og sletting.
    - Oppdatert `tests/Integration/SettingsPageTest.php` for maskert nøkkelvisning og sikker lagring.
    - Oppdatert `tests/Integration/DoorLockApiTest.php` med tester for validering mot hashede PAT-nøkler.

## [2.52.1] - 2026-11-09
- (#382) [Fix] Fiks JavaScript-syntaksfeil i SettingsPage for Doorman-nøkler:
  - Rettet feil i jQuery selector-escaping som forårsaket `Uncaught SyntaxError: missing ) after argument list` på innstillingssiden og blokkerte fanebytte.
  - Benytter nå rene klassereferanser (`.doorman-name-input`) og `wp_json_encode` for lokaliserte tekster.
  - Lagt til automatisk syntakstest (`node -c`) for generert inline JavaScript i `SettingsPageTest`.

## [2.52.0] - 2026-11-09
- (#380) [Feature] Skille ut settings for Doorman-service og støtte flere API-nøkler:
  - **Admin Innstillinger (`SettingsPage.php`)**:
    - Skilt ut Yale Doorman-innstillinger i en egen fane (*Yale Doorman*, `tab-doorman`) i stedet for å ligge under *Generelt*.
    - Lagt til oversiktlig boks med Doorman REST API endepunkter (`/wp-json/snippen/v1/door/bookings` og `/wp-json/snippen/v1/door/status`).
    - Støtte for flere API-nøkler med dynamisk grensesnitt: tabell over noder/tjenester med felt for beskrivende navn (f.eks. "Hovedinngang Grendehus", "Utleiedel"), API-nøkkel (token), slett-knapp og tilfeldig nøkkelgenerator.
    - Lagrer nøkler strukturert i `snippen_doorman_api_keys` og holder legacy-opsjonen `snippen_doorman_api_token` synkronisert for 100% bakoverkompatibilitet.
    - Tydelig varsel når `SNIPPEN_DOORMAN_API_TOKEN` er definert via konstant i `wp-config.php`.
  - **REST API (`DoorLockApi.php`)**:
    - Utvidet `DoorLockApi::verify_token()` til å validere innkommende Bearer- og X-API-Key-tokens mot alle konfigurerte nøkler i `snippen_doorman_api_keys`, legacy-token `snippen_doorman_api_token` og miljøkonstant `SNIPPEN_DOORMAN_API_TOKEN`.
  - **Tester**:
    - Utvidet `SettingsPageTest.php` med tester for rendering av Doorman-fanen og lagring av flere API-nøkler.
    - Utvidet `DoorLockApiTest.php` med tester for autentisering med flere samtidige API-nøkler, Bearer og X-API-Key.

## [2.51.1] - 2026-11-09
- (#376) [Fix] Tydeliggjør at bekreftelseskode for kontobekreftelse sendes på e-post eller SMS:
  - **Kontobekreftelse (`AccountConfirmationShortcode.php` & `UserApi.php`)**:
    - Oppdatert instruksjonstekst og tilbakemeldinger til å opplyse om at bekreftelseskode mottas på «e-post eller SMS» («Skriv inn ditt telefonnummer for å motta en bekreftelseskode på e-post eller SMS.», «Vi har sendt en 6-sifret kode på e-post eller SMS.», og AJAX-svar «Bekreftelseskode er sendt på e-post eller SMS.»).
    - Fjernet feilaktig avhengighet til utdatert opsjon i visningslogikk, slik at brukere veiledes riktig uavhengig av om koden rutes til SMS, e-post eller begge deler.
    - Oppdatert oversettelser i `.pot`, `.po` og kompilert `.mo`.
  - **Tester**:
    - Oppdatert integrasjonstester i `AccountConfirmationShortcodeTest` og `AccountConfirmationTest` for å verifisere den nye ordlyden og API-respons.

## [2.51.0] - 2026-11-08
- (#370) [Feature] Admin Bar-snarvei med dynamisk teller for nye reservasjoner:
  - **Admin Bar-integrasjon (`AdminBar.php`)**:
    - Lagt til `hurtiglenke-booking`-node i WordPress Admin Bar tilgjengelig for brukere med `manage_snippen_bookings` eller `manage_options`.
    - Viser direktelenke til reservasjonslisten (`admin.php?page=snippen-booking`).
    - Dynamisk teller som henter antall nye/ubehandlede bookinger med status `pending` fra databasen.
    - Visuell varslingsbadge (`span.update-plugins`) som viser antallet når telleren er større enn 0, og skjules når telleren er 0.
    - Omdirigerer eventuelle forespørsler til `booking-oversikt` automatisk til `snippen-booking`.
  - **Ytelse & Caching**:
    - Cachet telleren med WordPress Transient API (`booking_nye_antall`) i 5 minutter for å unngå gjentatte spørringer ved sidelasting.
    - Automatisk ugyldiggjøring av transienten når reservasjoner opprettes (`BookingRepository::create()`), oppdateres (`BookingRepository::update()`) eller endrer status (`BookingActionsApi::update_status()`).
  - **Tester**:
    - Lagt til integrasjonstester i `tests/Integration/AdminBarTest.php` som verifiserer tilgangskontroll, visuell varslingsbadge, transient-caching, automatisk cache-invalidering og omdirigering.

## [2.50.1] - 2026-11-07
- (#28) [Fix] Demo setup and SetupWizard: Automatisk tilknytning av standard dørlås (`door_lock_id = 1`) til booking-objekter:
  - `bin/demo-gateway.php`: Sørger for at starter-dørlås (`wp_snippen_door_locks` ID 1) eksisterer og tilknytter alle opprettede lokaler (`wp_snippen_booking_objects`) med `door_lock_id = 1`.
  - `SetupWizard.php`: Sørger for at `create_starter_setup()` og `create_starter_setup_v2()` oppretter standardlokaler med `door_lock_id` satt til aktiv dørlås dersom tabellen eksisterer.

## [2.50.0] - 2026-11-07
- (#372) [Feature] Støtt flere Doorman-services: Håndter service_id, flåtestatus og vis samlet oversikt i WP Admin:
  - **REST API (`DoorLockApi.php`)**:
    - `POST /wp-json/snippen/v1/door/status`: Mottar og indekserer status per node via `service_id` og `service`-metadata (`id`, `name`, `version`, `hostname`, `ip_address`, `mac_address`, `lock_ids`).
    - Lagrer status per node i `snippen_door_status_<service_id>` og oppdaterer et felles register i `snippen_door_services_registry` med `last_seen`-tidsstempel, låsetelling og batteristatus.
    - `GET /wp-json/snippen/v1/door/status`: Uten parametere returneres samlet flåtestatus (`services`, `services_status`, `aggregated` og `doorman_status`). Med `?service_id=<id>` returneres status spesifikt for den forespurte noden.
    - Beregner `is_offline = true` og `status = 'offline'` for noder hvor `last_seen` er eldre enn 15 minutter.
  - **WP Admin (`DoorCodesPage.php`)**:
    - **Flåteoversikt:** Lagt til oversikt over tilknyttede Doorman-noder med Online/Offline-status, sist sett, IP-lenke til lokalt dashbord, tilknyttede dører og batterinivå.
    - **Offline-varsel:** Viser en synlig advarselsboks dersom en eller flere Doorman-noder er offline (> 15 minutter).
    - **Filter / Visning:** Støtter valg mellom samlet flåtevisning (standard) og filtrering på én spesifikk node, med tydelig merking av hvilken node hver lås og reservasjon tilhører.

## [2.49.0] - 2026-11-07
- (#368) [Feature] DoorLockApi & DoorCodeService: Eksponer og synkroniser manuelt satt dørkode konsekvent i API og sammenhengende kjeder:
  - **REST API (`DoorLockApi.php`)**:
    - Utvidet `GET /wp-json/snippen/v1/door/bookings` med `server_time`, `booking_ids`, `booking_objects` (`id`, `name`), `lock_ids` og `door_code_updated_at`.
    - Lagt til valgfritt query-parameter `include_expired_days` (standard `0`) for å inkludere nylig utløpte reservasjoner.
    - Ved sammenslåing av reservasjoner til sammenhengende kjeder (`build_contiguous_chains`), velges dørkoden med nyest `door_code_updated_at` (fallback til `modified_at`).
    - Oppdatert `PATCH /wp-json/snippen/v1/door/bookings/{id}/code` til å returnere `updated_booking_ids`, `door_code` og `door_code_updated_at`.
    - `find_adjacent_booking_ids` filtrerer ut kansellerte reservasjoner og benytter tidsrom fra `booking_snapshot`.
  - **Booking-redigering (`BookingEditApi.php`, `DoorCodeService.php`)**:
    - Validerer at dørkode i rediger-booking-modal er 4–6 numeriske sifre.
    - Propagerer dørkodeendring via `DoorCodeService::apply_door_code()` slik at `door_code_updated_at` oppdateres, endringen rulles ut til hele kjeden og leietaker varsles.
- (#369) [Feature] Dørkoder Admin & REST API: Status-endepunkt og status-side for aktive koder i dørene, Doorman-database og nylig utløpte koder:
  - **REST API (`DoorLockApi.php`)**:
    - Nytt endepunkt `POST /wp-json/snippen/v1/door/status` for mottak og persistering av komplett status-JSON fra `snippen-doorman-service` sikret med Bearer-token.
    - Nytt endepunkt `GET /wp-json/snippen/v1/door/status` som returnerer sist mottatte status beriket med booking-metadata (`customer_name`, `customer_phone`, `booking_objects`).
  - **Admin-grensesnitt (`DoorCodesPage.php`)**:
    - Utvidet *Snippen Booking > Dørkoder* med faner (*Administrer dørkoder* og *Status i dørene & Doorman*).
    - Fane 1 viser sanntids-statusmerke per fysiske dør (*Inngangsdør 1* / *Inngangsdør 2*) med tastaturspor, Doorman-status og kode-avviksadvarsel.
    - Fane 2 viser fysiske dørlåser (status, batteri, MAC-adresse, tastaturspor 3–9), koder i dørene nå (`provisioned_on_locks`), planlagte reservasjoner i Doorman (`reservations_in_db`) og nylig utløpte koder (`recently_expired`).

## [2.48.0] - 2026-10-21
- (#355) [Feature] Støtte for flere dørlåser og tilknytning til lokaler (GET /door/locks og lock_id parameter):
  - **Datamodell & Database-migrering (`Migration_2_48_0.php`, `Install.php`)**:
    - Ny tabell `wp_snippen_door_locks` for registrering av fysiske dørlåser (Yale Doorman-instanser) med `created_at` og `modified_at`.
    - Ny kolonne `door_lock_id` i `wp_snippen_booking_objects` som knytter lokaler til dørlås (1-til-mange).
    - Automatisk migrering med default-lås 'Hovedinngang' for eksisterende lokaler.
  - **Repository-lag (`DoorLockRepository.php`)**:
    - CRUD-operasjoner, myk sletting og relasjonsoppslag (`find_all_with_objects()`) for dørlåser og tilknyttede lokaler.
  - **REST API (`DoorLockApi.php`)**:
    - Nytt endepunkt `GET /wp-json/snippen/v1/door/locks` som lister alle aktive låser og hvilke lokaler de betjener.
    - Utvidelse av `GET /wp-json/snippen/v1/door/bookings` med query-parameter `lock_id`.
    - Robust validering: returnerer 400 (`missing_lock_id`) dersom det finnes flere låser og parameter utelates, 404 (`lock_not_found`) for ugyldig lås, og faller sømløst tilbake til default-lås når kun én lås er registrert.
  - **Admin-grensesnitt (`BookingObjectsPage.php`)**:
    - Ny fane *Dørlåser* under *Snippen Booking > Lokaler* for oppretting, redigering og sletting av låser.
    - Nedtrekksfelt i lokale-skjemaet for å knytte hvert lokale til ønsket dørlås.
  - **Tester & Dokumentasjon**:
    - Integrasjonstester i `DoorLockApiTest.php`, enhetstester i `DoorLockRepositoryTest.php` og admin-sidetester i `BookingObjectsPageTest.php`.
    - Oppdatert `README.md` og `DEV_README.md`.

## [2.47.1] - 2026-10-21
- (#330) [Lokal Utvikling] Håndter manglende sendmail og feil i wp_mail under lokal kjøring:
  - **Devcontainer & Docker-miljø**:
    - Konfigurert `ServerName localhost` for Apache i `.devcontainer/Dockerfile` og `docker-entrypoint.sh` for å fjerne `AH00558`-oppstartsadvarsel.
    - Installert en lokal dummy `sendmail`-fanger (`/usr/local/bin/sendmail-dummy`) med symlinker til `/usr/sbin/sendmail` og `/usr/lib/sendmail`. Lokale e-poster rutes til `/var/log/mail.log` uten feilmeldinger i Apache-loggen.
  - **E-posttjeneste & CLI (`EmailProvider.php`, `demo-mail.php`)**:
    - Forbedret feillogging i `EmailProvider::log_mail_failure()` med veiledende feilmelding dersom PHP `mail()` feiler.
    - Tydelig tilbakemelding i `composer demo:mail` om lokal fallback til `/var/log/mail.log` når SMTP er deaktivert.
  - **Tester & Dokumentasjon**:
    - Lagt til enhetstester for `EmailProvider` i `tests/Unit/Service/EmailProviderTest.php`.
    - Dokumentert lokal e-postfanger og loggfil i `DEV_README.md`.

## [2.47.0] - 2026-10-21
- (#348) Relay innkommende SMS til booking-administrator med metadata:
  - **Varslingsmaler & Plassholdere (`PlaceholderRegistry.php`, `NotificationTemplateService.php`, `NotificationTemplateInstall.php`, `NotificationTemplateRepository.php`, `NotificationTemplatesPage.php`)**:
    - Ny hendelsestype `inbound-sms-received` (alias `inbound_sms_received`) for SMS og e-post.
    - Nye malplassholdere:
      - `{{incoming_message}}` / `{{message_body}}`: Innholdet i mottatt SMS-melding.
      - `{{sender_phone}}`: Avsenderens telefonnummer.
      - `{{inbox_url}}`: Direkte lenke til visning av meldingen i SMS-innboksen i wp-admin.
      - `{{booking_id}}`: Tilknyttet booking-ID.
    - Støtte for eksisterende placeholders (`{{user_name}}`, `{{user_phone}}`, `{{booking_objects}}`, `{{booking_date}}`, etc.) når melding er tilknyttet en reservasjon eller registrert bruker.
    - Standard norske maler for både e-post og SMS.
  - **Innstillinger for kanalstyring (`SettingsPage.php`)**:
    - Nye konfigurasjonsvalg for aktivering av varsler til administratorer:
      - `snippen_email_inbound_sms_enabled` (E-post, standard: ja).
      - `snippen_sms_inbound_sms_enabled` (SMS, standard: nei).
  - **Varslingslogikk, regelfiltrering og loop-beskyttelse (`NotificationManager.php`, `SmsInboxResolverService.php`)**:
    - Ny utsendelsesmetode `send_inbound_sms_notification(...)` som henter administratorer med `Capabilities::MANAGE_BOOKINGS`.
    - Varsling trigges for reelle meldinger (`single_active_booking`, `multiple_active_bookings`, `registered_user_no_booking`, `unknown_sender` og `active_session`).
    - Støyreduksjon: Siffer-svar på flervalgsdialoger (`disambiguation_selection`) og STOPP-meldinger (`opt_out`) videresendes ikke.
    - Loop-beskyttelse: Forhindrer sending av SMS-relé tilbake til samme administrator som sendte meldingen, og ignorerer meldinger fra modemets eget nummer.
    - Alle utsendelser logges i `wp_snippen_messages` med `event_type = 'inbound_sms_received'`.
  - **Tester & Kvalitetssikring**:
    - Omfattende integrasjonstest `InboundSmsNotificationTest.php` som dekker e-post, SMS, deaktivering, loop-beskyttelse og booking-metadata.
    - Oppdaterte enhetstester i `NotificationTemplateServiceTest.php` og `PlaceholderRegistryTest.php`.

## [2.46.0] - 2026-10-13
- (#361) Dørkode: Admin-grensesnitt for manuell tildeling, varsling (SMS/e-post) og sanering av statisk kode:
  - **Admin-grensesnitt for dørkoder (`DoorCodesPage.php`, `AdminLoader.php`)**:
    - Ny administrativ side under Snippen Booking -> "Dørkoder" (`snippen-booking-door-codes`).
    - Viser oppkommende reservasjoner filtrert på tidshorisont (7, 14, 30, 60 dager) og status (alle, mangler kode, har tildelt kode).
    - Automatisk gruppering av sammenhengende reservasjoner for samme leietaker til felles kjede.
    - Viser leietakers navn/kontaktinfo, avtalt leietid og beregnet gyldig adgangsvindu tilsvarende Doorman-modellen (inkludert buffer før start og grace-periode etter slutt).
    - Individuell lagring og masselagring (bulk) av dørkoder via AJAX med umiddelbar status og varslingsindikator.
    - Valgfri avkryssing ("Varsle") for automatisk varsling til leietaker ved oppdatering av dørkode.
  - **Varslingsmaler & Plassholdere (`PlaceholderRegistry.php`, `NotificationTemplateService.php`, `NotificationManager.php`)**:
    - Ny hendelsestype `door_code_updated` for SMS og e-post.
    - Nye malplassholdere:
      - `{{door_code_valid_from}}` (f.eks. `14.10.2026 kl. 09:30`)
      - `{{door_code_valid_to}}` (f.eks. `14.10.2026 kl. 16:00`)
      - `{{door_code_validity_period}}` (f.eks. `14.10.2026 kl. 09:30 – 16:00`)
    - Standard norske maler for e-post og SMS med informasjon om adgangsperiode og PIN-kode.
    - Innstillingstoggles for aktivering av varsling lagt til i `SettingsPage.php`.
  - **Sanering av statisk dørkode & forenklet visning (`DoorCodeService.php`, `BookingObjectsPage.php`, `Plugin.php`, `BookingListShortcode.php`, `UserBookingsPage.php`)**:
    - Fjernet statisk dørkodefelt og tabellkolonne fra lokale-administrasjon (`BookingObjectsPage.php`).
    - Fjernet utdaterte time-begrensninger ("vis kode x timer før / y timer etter") fra innstillingssiden.
    - Forenklet innsyn for leietakere: Dørkoden vises for brukeren så snart den er tildelt på reservasjonen (`🔓 <code>`), eller vises som `Tildeles før leiestart` når den ikke er tildelt.
    - Ny sentral tjenestemetode `DoorCodeService::apply_door_code()` for konsistent tildeling, kjedeoppdatering og varsling på tvers av admin og Doorman API.

## [2.45.2] - 2026-10-12
- (#359) Raskere og mer robust container-oppstart i Docker:
  - Forhåndslastet WordPress 7.0 under image-bygging i `Dockerfile` til `/usr/src/wordpress` for umiddelbar oppstart uten ekstern nettverksnedlasting.
  - Lagt til automatisk kopiering fra cache og en robust retry-mekanisme (5 forsøk) med fallback i `.devcontainer/docker-entrypoint.sh` for å hindre at containeren krasjer ved forbigående DNS/nettverksforsinkelser.
  - Støtte for automatisk oppsett av Doorman API-innstillinger i `demo:gateway` via `SNIPPEN_DOORMAN_API_TOKEN`.

## [2.45.1] - 2026-10-09
- (#353) Minimalistisk REST API: Fjernet feltet `booking_ids` fra responsen i `GET /wp-json/snippen/v1/door/bookings` slik at eksterne tjenester som `snippen-doorman-service` utelukkende forholder seg til ren adgangsperiode-ID (`id`).

## [2.45.0] - 2026-10-09
- (#351) Minimalistisk REST API for Yale Doorman adgangskontroll (`/wp-json/snippen/v1/door`):
  - **REST API Endepunkter (`DoorLockApi.php`)**:
    - Implementert `GET /wp-json/snippen/v1/door/bookings`: Polles av Snippen Doorman Service for å hente den komplette listen over aktive adgangsperioder.
    - Beregner `start_time` og `end_time` med konfigurerbar buffer før start (standard: 30 min) og grace-periode etter slutt (standard: 120 min), formatert i ISO 8601 UTC (`YYYY-MM-DDTHH:MM:SSZ`).
    - Privacy by Design / GDPR: Ingen personopplysninger eksponeres (kun `id`, `start_time`, `end_time` og `door_code`).
    - (#353) Minimalistisk kontrakt: Fjernet unødvendig `booking_ids` fra responsen slik at eksterne tjenester kun forholder seg til ren adgangsperiode-ID.
    - Støtte for sammenhengende reservasjoner for samme leietaker (f.eks. helg/fest + utvask neste dag) slått sammen til én helhetlig adgangsperiode for låsen.
    - Implementert `PATCH /wp-json/snippen/v1/door/bookings/{id}/code`: Tar imot generert 4–6-sifret numerisk PIN-kode og oppdaterer bookingen samt alle dens tilknyttede reservasjoner.
  - **Sikkerhet & Autentisering**:
    - Felles token-autentisering via `Authorization: Bearer <token>` eller `X-API-Key: <token>` med timing-safe `hash_equals`. Støtter konstant `SNIPPEN_DOORMAN_API_TOKEN` i `wp-config.php` med fallback til WordPress-opsjon.
    - Feature-toggle: Styre av/på via `snippen_enable_doorman_api` slik at eksisterende installasjoner forblir 100% upåvirket inntil funksjonen aktiveres.
  - **Database & Skjema (`Migration_2_45_0.php` & `Install.php`)**:
    - Lagt til `door_code_updated_at DATETIME NULL` i `wp_snippen_bookings`.
    - Sikret i `DoorCodeService.php` at dynamisk tildelte koder ikke overskrives eller nullstilles av statiske lokalkoder.
  - **Varslinger & Malvariabler (`PlaceholderRegistry.php` & `NotificationManager.php`)**:
    - Registrert `door_code` som standard plassholder for SMS- og e-postvarsler (`{{door_code}}`).
  - **Administrasjonsgrensesnitt (`SettingsPage.php`)**:
    - Lagt til innstillinger for Doorman API (aktivering, API-token, eksponeringshorisont, tidsbuffer før start, grace-periode etter slutt og kvalifiserende statuser).

## [2.44.0] - 2026-09-30
- (#211) Tillat administratorer å redigere eksisterende bookinger med snapshot-historikk:
  - **Database & Snapshot-tabell (`wp_snippen_booking_snapshots`)**:
    - Opprettet tabellen `wp_snippen_booking_snapshots` med feltene `id`, `booking_id`, `revision`, `snapshot` (JSON), `changes_summary`, `modified_by`, `created_at` og `modified_at`.
    - Lagt til `Migration_2_44_0.php` som oppretter tabellen og automatisk migrerer/oppretter initial revisjon 1 snapshot for alle eksisterende bookinger.
    - Oppdatert `Install.php` med fullstendig skjemadefinisjon.
  - **Kjernelogikk & Repositorium (`BookingRepository.php` & `AvailabilityService.php`)**:
    - Utvidet `BookingRepository::create()` til automatisk å lagre initial revisjon 1 i snapshot-tabellen.
    - Implementert `BookingRepository::update()` som håndterer modifikasjoner, beregner oppdaterte tidsrom/blokker/lokaler, kontrollerer tilgjengelighet mot andre bookinger, øker revisjonsnummeret og logger snapshot med endringsbeskrivelse og administrator-ID.
    - Lagt til `get_snapshots()` og `get_latest_snapshot()` i `BookingRepository`.
    - Utvidet `AvailabilityService` (`areBlocksAvailable`, `isBlockAvailable`, `getUnavailableBlocks`, `isSlotAvailable`) med støtte for `$excludeBookingId` for å unngå falske kollisjonsfeil ved redigering av egen booking.
  - **Sikker AJAX API (`BookingEditApi.php` & `Plugin.php`)**:
    - Implementert sikre AJAX-endepunkter:
      - `snippen_get_booking_edit_data`: Henter fullstendige redigeringsdata (booking, tilknyttede blokker, lokaler og tilgjengelige valg).
      - `snippen_edit_booking`: Validerer og utfører oppdatering av dato, tidsblokker, lokaler, kundeopplysninger, pris, betalingsstatus og begrunnelse/endringssammendrag.
      - `snippen_get_booking_history`: Henter hele revisjonshistorikken med detaljerte feltendringer.
    - Streng tilgangskontroll (`Capabilities::can_manage_bookings()` og `manage_options`) og nonce-verifisering.
  - **Administrasjonsgrensesnitt (`BookingsPage.php`, `admin.js`, `admin.css`)**:
    - Lagt til «Rediger»-handlingsknapp i bookinglisten og i utvidet detaljvisning.
    - Implementert to-fane redigeringsmodal («Rediger opplysninger» og «Snapshot-historikk») med sanntids datavalg, sjekkbokser for blokker og lokaler, kundeinformasjon, betalingsfelter og obligatorisk endringsbegrunnelse.
    - Lagt til en sammenleggbar revisjonsvisning («Endringshistorikk») i bookingdetaljer som lister opp revisjoner kronologisk med tidsstempler, redigerende bruker og endringssammendrag.

## [2.43.0] - 2026-09-27
- (#346) Forbedret SMS-administrasjon i SMS Innboks & Karantene (søk, sletting, sortering, filtrering, detaljvisning og direkte svar):
  - **Fikse og forbedre søk (`MessageLoggerService.php` & `SmsInboxPage.php`)**:
    - Utvidet søkemotoren til å håndtere norske telefonnumre (både med og uten `+47`, formateringer med mellomrom, og delvise sifre).
    - Lagt til søk på full meldingstekst, booking-ID (`#123` eller `123`), brukernavn/visningsnavn og kundenavn fra reservasjoner.
    - Sikret at søkestreng og aktive filtre bevares ved sortering og paginering.
  - **Sortering og utvidet filtrering (`MessageLoggerService.php` & `SmsInboxPage.php`)**:
    - Lagt til klikkbare, sorterbare kolonneoverskrifter (stigende/fallende) med visuelle piler for tidspunkt (`created_at`), avsender (`recipient`), status og tilknyttet booking.
    - Implementert hurtigfaner for statuser (Alle, Karantene / Ukjent, Venter på valg, Uten booking, Koblet til reservasjon) med oppdaterte tellere.
    - Lagt til filter for koblingstilstand (Alle, Kun koblet til booking, Kun ukoblede) og datoperiode (I dag, Siste 7 dager, Siste 30 dager).
  - **Sletting av meldinger (`MessageLoggerService.php` & `SmsInboxPage.php`)**:
    - Lagt til metoder `delete_message()` og `delete_messages()` i `MessageLoggerService`.
    - Implementert enkeltvis sletting med bekreftelsesdialog og massehandlinger (bulk delete) via avkrysningsbokser med nonce- og tilgangskontroll (`manage_options`).
  - **Detaljvisning og samtalelogg (`MessageLoggerService.php` & `SmsInboxPage.php`)**:
    - Implementert detaljmodal for SMS som viser full meldingstekst, formaterte tidsstempler, avsenderinformasjon, koblet WP-bruker og tekniske metadata (`matched_rule`, `modem_message_id`, gateway metadata).
    - Lagt til `MessageLoggerService::get_conversation_thread()` som henter og viser full kronologisk samtalelogg mellom Snippen og telefonnummeret / bookingen i en responsiv chat-tråd.
  - **Mulighet til å svare direkte fra detaljvisning (`SmsInboxPage.php` & `NotificationManager.php`)**:
    - Lagt til metoden `get_active_sms_provider()` i `NotificationManager`.
    - Implementert svarskjema i detaljvisningen med sanntids tegnteller (160 tegn / delmeldinger) og utsending via aktiv SMS-leverandør (Snippen SMS Gateway eller KeySMS).
    - Automatisk logging av utgående administratorsvar i `wp_snippen_messages` (`admin_sms_reply`) og oppdatering av samtaleloggen.
  - **Tester og kvalitetssikring (`tests/Integration/SmsInboxPageTest.php` & `MessageLoggerServiceTest.php`)**:
    - Skrevet omfattende integrasjonstester for rendering, filtrering, søk, detaljmodal, sletting, massehandlinger og direkte SMS-svar.
    - Null feil og advarsler i PHPCS (`composer lint`).

## [2.42.3] - 2026-09-20
- (#343) Forenklet bakgrunnskjøring, Cloudflare Tunnel CLI og Snippen SMS Service miljøkonfigurasjon:
  - **Styring av bakgrunnstjenester (`docker-entrypoint.sh` & `composer.json`)**:
    - Utvidet `.devcontainer/docker-entrypoint.sh` med støtte for `start`, `stop`, `status` og `bg` slik at Apache og MariaDB kan startes i bakgrunnen uten å okkupere terminalen.
    - Lagt til `composer start`, `composer stop`, `composer server:start`, `composer server:stop` og `composer server:status` i `composer.json`.
  - **Revers-proxy & Cloudflare Tunnel HTTPS-støtte (`docker-entrypoint.sh`)**:
    - Flyttet dynamisk oppsett av `WP_HOME` og `WP_SITEURL` før `wp-settings.php` i `wp-config.php`.
    - Lagt til automatisk gjenkjenning av `HTTP_X_FORWARDED_PROTO` (HTTPS) og `HTTP_X_FORWARDED_HOST` for å eliminere Mixed Content-feil og redirect-løkker ved bruk av Cloudflare Tunnel, ngrok og port forwarding.
  - **Støtte for `snippen-sms-service` i `.env.example` og `composer demo` (`bin/demo-sms.php`)**:
    - Oppdatert `.env.example` med `SMS_PROVIDER`, `SNIPPEN_SMS_API_TOKEN` og `SNIPPEN_SMS_SENDER`.
    - Oppdatert `bin/demo-sms.php` slik at `composer demo` automatisk setter opp både KeySMS og Snippen SMS Service og aktiverer valgt leverandør.
  - **CLI-verktøy for Cloudflare Tunnel (`bin/tunnel.php` & `composer tunnel`)**:
    - Implementert `composer tunnel` (`bin/tunnel.php`) som kjører Cloudflare Tunnel i forgrunnen, filtrerer ut overflødig loggstøy og viser offentlig tunneladresse, WordPress-adresser og SMS-endepunkter i et oversiktlig sammendrag.
    - Lagt til automatisk helsesjekk som starter webserveren dersom den ikke kjører, samt ryddig prosesshåndtering ved avslutning (Ctrl+C).

## [2.42.2] - 2026-09-14
- (#340) Raskere lokale tester og optimalisert test-arbeidsflyt:
  - **MariaDB-optimalisering for Devcontainer (`docker-entrypoint.sh` & `99-test-performance.cnf`)**:
    - Konfigurert `innodb_flush_log_at_trx_commit = 2` i MariaDB, som fjerner unødvendig disk-fsync under testing og kutter I/O-ventetid med over 20 sekunder.
  - **PHPCS parallellisering og caching (`phpcs.xml`)**:
    - Aktivert `--parallel=4` og `.phpcs.cache` i `phpcs.xml`. Reduserer `composer lint` fra 12 sekunder til ~0,2 sekunder ved påfølgende kjøringer.
  - **Optimalisering av `DemoInboxTest` (`DemoInboxTest.php`)**:
    - Erstattet kjøring av ekstern CLI-bootstrap (`demo-gateway.php`) i `setUp()` per testmetode med målrettet, lazy oppsett. Reduserte kjøretiden for klassen fra ~15 sekunder til under 8 sekunder.
  - **Strukturering av Unit vs. Integration (`tests/Unit/` & `tests/Integration/`)**:
    - Flyttet databaseavhengige tester (`InstallTest`, `SetupWizardTest`, `PaymentTemplateTest`, `WashTimeTest`, `OverlapReproductionTest`, `SmsInboxResolverServiceTest`, etc.) til `tests/Integration/`.
    - `composer test:unit` og `composer test:fast` inneholder nå kun rene in-memory enhetstester og kjører på under 0,3 sekunder (80x raskere).
  - **Nytt verktøy for målrettet lokal testing (`bin/test-changed.sh` & `composer.json`)**:
    - Lagt til `composer test:changed` som automatisk oppdager endrede PHP-filer i git og utelukkende kjører de berørte testene.
  - **Retningslinjer og dokumentasjon (`AGENTS.md`, `DEV_README.md`, `.agents/TESTING.md`)**:
    - Oppdatert retningslinjer for utviklere og agenter for å oppmuntre til bruk av `composer test:changed` og `composer test:fast` for rask tilbakemelding under koding.

## [2.42.1] - 2026-09-14
- (#338) Skjul betalingsinformasjon dersom reservasjon er betalt:
  - **Skjul overføringsinformasjon for oppgjorte bookinger (`Plugin.php`, `BookingListShortcode.php`, `UserBookingsPage.php`)**:
    - Skjult seksjonen for betalingsinformasjon (bankkontonummer, Vipps-nummer og overføringsinstruksjoner) samt opplastingsskjema for kvittering i bookingdetaljer-modalen (`Plugin::render_booking_popup`) når reservasjonen allerede er betalt/oppgjort (`$payment_status->is_settled`).
    - Gjort slik at eventuell allerede opplastet kvittering fortsatt er tilgjengelig og kan vises selv om bookingen er betalt.
    - Lagt til visning av Vipps-transaksjonsreferanse i bookingdetaljer-modalen dersom tilgjengelig.
    - Tilpasset `BookingListShortcode` og `UserBookingsPage` slik at bankkontonummer, Vipps-nummer og betalingsinstruksjoner ikke vises for bookinger som allerede er oppgjort.
  - **Tester**:
    - Nye integrasjonstester i `BookingViewTest.php` som verifiserer at betalingsinformasjon og opplastingsskjema kun vises for ubetalte bookinger og skjules for betalte bookinger.

## [2.42.0] - 2026-09-14
- (#336) Administratorvarsling, innstillingsavklaring og meldingslogging ved Vipps-betaling:
  - **Administratorvarsling ved Vipps-betaling (`NotificationManager.php`, `VippsWebhookApi.php`, `BookingShortcode.php`)**:
    - Implementert `NotificationManager::send_admin_booking_notification( $booking_id, $uuid )` for dedikert utsendelse av administratormeldinger (`admin_booking`) på e-post og SMS.
    - Sørget for at administratorer automatisk varsles når en Vipps-betaling fanges og bekreftes (både via Vipps webhook og via retursiden).
  - **Idempotensbeskyttelse (`MessageLoggerService.php` & `NotificationManager.php`)**:
    - Lagt til `MessageLoggerService::has_message( $booking_id, $event_type, $channel, $status )`.
    - Sikret at verken administratorer eller kunder mottar duplikate varsler dersom både webhook og retursiden kjører samtidig.
  - **Avklaring av innstillinger og migrasjon (`SettingsPage.php` & `Migration_2_42_0.php`)**:
    - Tydeliggjort etiketter under e-post- og SMS-innstillinger slik at det fremgår klart hvilke som gjelder manuelle/gratis bookingforespørsler kontra godkjente/betalte bookinger (Vipps).
    - Lagt til `Migration_2_42_0` som sikrer at `snippen_sms_booking_confirmed_enabled` aktiveres automatisk dersom `snippen_sms_booking_confirmation_enabled` allerede er aktiv.
  - **Tester**:
    - Tester for `send_admin_booking_notification()`, `has_message()` og varslingsutsendelse ved Vipps webhook og checkout returside.

## [2.41.1] - 2026-09-12
- (#334) Fikse Vipps returnUrl, miljøvelger i WP Admin og feilsøkingslogging for bekreftelser:
  - **Sikret query-parametre i Vipps retur-URL (`VippsService.php`)**:
    - Rettet `create_booking_payment()` slik at den alltid kaller `self::build_return_url( $booking->uuid, $return_url )`. Dette sikrer at `booking_uuid` og `payment_provider=vipps` alltid inkluderes i retur-URL-en som sendes til Vipps ePayment API, selv når frontend angir en egendefinert `return_url`.
    - Løst problem der brukere som returnerte til nettstedet etter betaling ikke ble gjenkjent som returnerende Vipps-betalere.
  - **Korrekt visning og låsing av Vipps-miljø i WP Admin (`SettingsPage.php`)**:
    - Endret `vipps_environment` til å hente det faktiske, aktive miljøet direkte fra `VippsClient::get_environment()` i stedet for kun databasen.
    - Lagt til sikkerhetsmodus og `disabled`-visning for miljø-nedtrekksmenyen når `SNIPPEN_VIPPS_ENVIRONMENT` eller `VIPPS_ENVIRONMENT` er definert via miljøvariabler eller `wp-config.php`, med tydelig kildemerking (`wp-config.php` vs `.env`).
  - **Utvidet diagnostisk logging (`NotificationManager.php` & `BookingShortcode.php`)**:
    - Lagt til grundig logging i `NotificationManager::send_booking_confirmed_notification()` som sporer om SMS og e-post er aktivert, om mottaker mangler, og status/feil fra utsendelseskall.
    - Lagt til logging i `BookingShortcode::handle_and_render_vipps_return()` for kontroll av Vipps betalingsstatus, capture-kall og overgang til bekreftet booking.
  - **Tester**:
    - Nye integrasjonstester i `VippsCheckoutIntegrationTest.php` som verifiserer at `returnUrl` inneholder `booking_uuid` og `payment_provider=vipps`, samt bevaring av eksisterende query-parametre.
    - Ny integrasjonstest i `VippsSettingsIntegrationTest.php` for låsing og korrekt visning av miljø i WP Admin når satt via miljøvariabler.

## [2.41.0] - 2026-09-11
- (#327) Teknisk sikring av Vipps-hemmeligheter og produksjonsvalidering:
  - **Sikkerhet & hemmelighetshåndtering i WP Admin (`SettingsPage.php`)**:
    - Automatisk deteksjon av Vipps API-nøkler definert via miljøvariabler (`.env`) eller PHP-konstanter (`wp-config.php`).
    - Visning av sikker modus-indikator: *«🔒 Konfigurert via miljøvariabler / wp-config.php (sikker modus)»*.
    - Skrivebeskyttelse (`readonly`) av sensitive felter (`Client Secret`, `Subscription Key`, etc.) når de styres av miljøet for å forhindre utilsiktet overskriving.
    - Maskering av passordfelter i HTML-kildekoden: Råverdier forhåndsutfylles aldri i `value=""`, og maskert placeholder `••••••••••••••••` benyttes i stedet.
    - Bevaring av eksisterende lagrede hemmeligheter i databasen dersom feltet sendes tomt ved lagring.
  - **Maskering av hemmeligheter og tokens i logger (`VippsClient.php` & `VippsWebhookApi.php`)**:
    - Implementert `VippsClient::mask_headers()` for trygg maskering av `Authorization: Bearer ***`, `Ocp-Apim-Subscription-Key: ***`, og `client_secret`.
    - Implementert `VippsClient::sanitize_for_log()` for rensing av sensitive tokens (`Bearer ...`, `"access_token": "..."`), API-nøkler og feilmeldinger fra alle `error_log`-utskrifter.
    - Sikret webhook-logging i `VippsWebhookApi.php` under `WP_DEBUG` slik at headers og payload automatisk maskeres før loggføring.
  - **Produksjonsvalidering i CLI (`bin/vipps-webhook.php` & `composer.json`)**:
    - Ny kommando: `composer vipps:webhook:status` (eller `php bin/vipps-webhook.php status` / `verify`).
    - Viser aktivt miljø (`test`/`prod`), kilde for API-nøkler (miljø/konstanter vs WordPress-database), status for TLS 1.2+ og HTTPS, samt liste over aktive webhooks hos Vipps.
    - Streng validering i `register`-kommandoen: Nekter registrering av usikre `http://`-adresser mot Vipps produksjon (`api.vipps.no`).
    - Forbedret `.env`-laster (`bin/env-loader.php`) til å respektere eksisterende prosess-miljøvariabler.
  - **Tester & Dokumentasjon**:
    - Nye enhetstester i `VippsClientTest.php` for maskering, loggsanitering, kildedeteksjon og maskerte getters.
    - Nye integrasjonstester i `VippsSettingsIntegrationTest.php` for HTML-maskering, bevaring av hemmeligheter ved tom innsending, og sikker modus-oppførsel.
    - Nye integrasjonstester i `VippsWebhookCliTest.php` for CLI status-visning og avvisning av HTTP mot produksjon.

## [2.40.0] - 2026-09-09
- (#323) Støtte for offisielle Vipps ePayment v1 webhooks og CLI-administrasjonsverktøy:
  - **Vipps Webhook API (`VippsWebhookApi.php`)**:
    - Støtte for offisielle ePayment v1-hendelsesnavn: `epayments.payment.authorized.v1`, `epayments.payment.aborted.v1`, `epayments.payment.expired.v1`, `epayments.payment.terminated.v1`, og `epayments.payment.cancelled.v1`.
    - Bakoverkompatibel støtte for enkle hendelsesnavn og statuser (`AUTHORIZED`, `ABORTED`, `TERMINATED`, `EXPIRED`, `CANCELLED`).
    - Detaljert debug-logging av innkommende webhook headers, metoder og payload ved aktiv `WP_DEBUG`.
  - **VippsClient Webhooks API (`VippsClient.php`)**:
    - Implementert `list_webhooks()` for inspeksjon av aktive webhooks.
    - Implementert `register_webhook( $url, $events )` for automatisk opprettelse av abonnement på ePayment v1-hendelser.
    - Implementert `delete_webhook( $id )` for fjerning av utløpte eller midlertidige test-webhooks.
  - **CLI-verktøy (`bin/vipps-webhook.php` & Composer-oppgaver)**:
    - Nytt administrasjonsskript for Vipps webhooks med kommandoene `list`, `register <url>` og `delete <id>`.
    - Lagt til Composer-oppgaver: `composer vipps:webhook:list`, `composer vipps:webhook:register -- <url>` og `composer vipps:webhook:delete -- <id>`.
  - **Tester & Kvalitetssikring**:
    - Utvidede integrasjonstester i `VippsWebhookIntegrationTest.php` for offisielle `.v1`-formater og statuser.
    - Nye enhetstester i `VippsClientTest.php` for `list_webhooks`, `register_webhook` og `delete_webhook`.

## [2.39.0] - 2026-09-09
- (#321) Forbedre bookingtype-kort og forstørr Vipps-branding:
  - **Fjerning av radio-knapp visuelt (`booking.css`)**:
    - Skjult standard radio-sirkel i `.booking-type-card` med `position: absolute; opacity: 0; pointer-events: none;` for et rent og moderne kortbasert grensesnitt.
    - Kortene fungerer nå som rene knapper hvor aktivt valg tydelig indikeres med farget ramme og bakgrunn (`.selected`).
    - Støtte for fokusmarkering via `:focus-within` for universell utforming og tastaturnavigasjon.
  - **Forstørret Vipps-tag**:
    - Økt størrelse på Vipps-ikonet fra 13px til 18px og tekststørrelse til 13px fet skrift for økt synlighet og lesbarhet.
    - Forbedret padding og proporsjoner på `.vipps-tag`.

## [2.38.0] - 2026-09-09
- (#319) Vipps-branding og logo i booking-veiviser:
  - **Offisielle Vipps-merkevareressurser (`assets/images/`)**:
    - Lagt til `vipps-mark.svg` (offisiell oransje avrundet firkant med hvitt smil for lys bakgrunn) og `vipps-mark-white.svg` (hvitt smil for bruk på oransje knapp).
    - Følger offisielle Vipps MobilePay Brand Guidelines og Developer Design Guidelines med korrekte fargekoder (`#FF5B24`) og proporsjoner.
  - **Bookingveiviser (`BookingShortcode.php`)**:
    - «Privat arrangement»-valgkortet har fått en elegant `.vipps-tag` (SVG-logo + tekst) ved siden av tittelen når Vipps ePayment er aktivert.
    - Dynamisk og betinget visning: Skjules automatisk når Vipps er deaktivert eller hvis bookingtypen er «Åpent arrangement».
  - **Betalingsknapp & styling (`booking.css`)**:
    - Innsendingsknappen (`.booking-submit.vipps-submit-btn`) viser det offisielle Vipps-smileikonet før teksten «Betal med Vipps kr X,-\".
    - Responsiv flex-layout på `.booking-type-title-row` som tilpasser seg sømløst på både smale mobilskjermer og desktop.
  - **Tester**:
    - Ny integrasjonstest `BookingShortcodeVippsBrandingTest.php` som verifiserer rendering av Vipps-badge ved aktiv/inaktiv Vipps-konfigurasjon.

## [2.37.0] - 2026-09-09
- (#309) Varslingsmaler, plassholdere, dokumentasjon og versjonsoppdatering for Vipps & bookingtyper:
  - **Varslingsmaler & avslagsvarsel (`booking_rejected`)**:
    - Ny standard varslingsmal `booking_rejected` (E-post & SMS) som sendes til beboer når en åpen reservasjon avslås av styret eller status settes til kansellert med begrunnelse.
    - Integrert i `NotificationTemplateInstall.php`, `NotificationTemplateRepository.php` og `NotificationTemplateService.php`.
    - Tilgjengelig for redigering i administrasjonsgrensesnittet under **Snippen Booking > Varslingsmaler** (`NotificationTemplatesPage.php`).
    - Egne innstillingsbrytere under **Snippen Booking > Innstillinger** under E-post (`snippen_email_booking_rejected_enabled`) og SMS (`snippen_sms_booking_rejected_enabled`).
  - **Nye dynamiske plassholdere (`PlaceholderRegistry.php`)**:
    - `{{booking_type}}`: Erstattes med «Privat arrangement», «Åpent arrangement» eller «Utvask».
    - `{{rejection_reason}}`: Begrunnelse oppgitt av administrator ved avslag.
    - `{{payment_method}}`: Erstattes med «Vipps», «Bankoverføring» eller «Fritatt».
    - Tilgjengelig på tvers av relevante hendelseskontekster med sentral validering og resolverlogikk.
  - **Orkestrering i NotificationManager & BookingActionsApi**:
    - Lagt til `TYPE_BOOKING_REJECTED` og `send_booking_rejected_notification()`.
    - Etablert felles `build_booking_context()` i `NotificationManager` for konsistent oppsett av alle plassholdere på tvers av varslingstyper.
    - Automatisk utsendelse i `BookingActionsApi::update_status()` ved kansellering av reservasjoner.
  - **Omfattende dokumentasjon**:
    - `README.md` og `DEV_README.md` oppdatert med detaljert veiledning for Vipps ePayment-oppsett (MSN, Client ID, Client Secret, Subscription Key), forklaring av feature-switch og testmodus, samt bookingtyper, godkjenningsprosessen og varslingsmaler.
    - `.agents/ARCHITECTURE.md` oppdatert med Vipps ePayment og varslingsarkitektur.
  - **Tester**:
    - Utvidede enhetstester i `PlaceholderRegistryTest.php` for alle 17 standard plassholdere og nye kontekster.
    - Ny integrasjonstest `BookingRejectedNotificationTest.php` for avslagsvarsler, innstillinger og loggføring.

## [2.36.0] - 2026-09-09
- (#308) Beboeroversikt i «Mine bookinger»: Tydelig status, bookingtype, Vipps-transaksjon og håndtering av avslåtte åpne arrangementer:
  - **Bookingtype-merkelapper** (`BookingListShortcode.php`, `UserBookingsPage.php`, `booking.css`, `admin.css`):
    - Tydelige visuelle merkelapper for arrangementstype: `[Åpen for sameiet]` vs. `[Privat arrangement]` (og `[Utvask]`) i både shortcode-visningen (`[snippen_booking_list]`) og i administrasjonsmenyen for beboere («Mine bookinger» / `UserBookingsPage`).
  - **Vipps-transaksjon og betalingsstatus**:
    - For Vipps-betalte eller initierte reservasjoner: Viser Vipps-badge, sanntidsstatus (`Betalt med Vipps` eller `Venter på Vipps-betaling`) og transaksjonsreferanse.
    - Fjerner instruksjoner for manuell bankoverføring og skjema for manuell kvitteringsopplasting for Vipps-bookinger og gratis reservasjoner.
  - **Avslåtte åpne arrangementer**:
    - Infoboks (`.snippen-rejection-notice`) ved avslåtte/kansellerte åpne arrangementer med tittel «Forespørsel om åpent arrangement ble avslått».
    - Viser eventuell administratorbegrunnelse (`rejection_reason`) fra styret.
    - Viser veiledende tekst: «Hvis du fremdeles ønsker arrangementet kan det reserveres og betales privat.».
  - **Konsistent visning i admin og frontend**:
    - Samkjørt visningslogikk, filtre og statusvisning mellom shortcoden og «Mine bookinger» i WordPress admin.

## [2.35.0] - 2026-09-09
- (#307) Frontend Vipps checkout, REST webhook for betalingsbekreftelse og automatisk opprydding av ubetalte bookinger:
  - **Frontend Vipps Checkout** (`booking.js`, `booking.css`, `BookingShortcode.php`, `AssetLoader.php`):
    - Dynamisk innsendingsknapp «Betal med Vipps kr X,-» med offisiell Vipps-oransje styling (`#ff5b24`) når Vipps er aktivert, bookingtypen er privat og beløp > 0.
    - Automatisk omdirigering til Vipps Checkout URL (`redirect_url`) etter opprettelse av bookingforespørsel.
    - Håndtering av retur-URL (`booking_uuid` og `payment_provider=vipps`) med sanntidsstatus, automatisk capture dersom betalingen er autorisert, samt responsive bekreftelses- og kanselleringsbannere.
  - **Booking API** (`BookingApi.php`):
    - Setter bookingstatus til `pending_payment` («Venter på betaling») under Vipps-flyt, oppretter betalingsordre via `VippsService`, lagrer betalingsreferanse og holder tilbake bekreftelsesvarsler inntil betalingen er fullført.
    - Avbryter og kansellerer reservasjonen umiddelbart dersom Vipps API returnerer feil.
  - **REST Webhook Endepunkt** (`VippsWebhookApi.php`):
    - Registrert `POST /wp-json/snippen/v1/vipps/webhook` for asynkrone statusoppdateringer fra Vipps MobilePay ePayment v1.
    - Håndterer `epayments.payment.authorized` med automatisk `capture_payment()`, oppdatering til `confirmed` og `payment_status_id = 2` (BETALT), samt utsendelse av e-post og SMS-bekreftelser.
    - Håndterer `epayments.payment.terminated` med kansellering av reservasjon og frigjøring av tidsblokker.
    - Inkluderer full idempotens mot duplikate webhooks.
  - **Automatisk Opprydding via WP-Cron** (`VippsService.php`, `Plugin.php`):
    - Planlagt cron-jobb (`snippen_cleanup_unpaid_vipps_bookings`) hvert 15. minutt som automatisk kansellerer bookinger i `pending_payment` eldre enn 30 minutter, kaller Vipps `cancel_payment()` og frigjør låste lokaler.
  - **Admin- og Brukergrensesnitt** (`BookingsPage.php`, `UserBookingsPage.php`, `BookingListShortcode.php`):
    - Lagt til statusfilter og visuell badge for «Venter på betaling» (`pending_payment`) i adminoversikten og beboeroversikten.

## [2.34.0] - 2026-09-08
- (#314) Konfigurerbar varighet for utvask og frontend-valg i bookingskjema:
  - Introdusert innstilling for `snippen_cleaning_end_time` (standard `11:00`) under **Generelt** i admininnstillingene (`SettingsPage.php`), som styrer hvor lenge utvask neste dag varer.
  - Etablert `AvailabilityService::getCleaningBlockIds()` for dynamisk oppslag av relevante tidsblokker neste formiddag basert på den konfigurerte sluttiden.
  - Oppdatert `AvailabilityApi` og `BookingApi` til å benytte konfigurert sluttid for å evaluere ledighet og opprette den koblede utvask-reservasjonen.
  - Oppdatert bookingskjemaet (`BookingShortcode.php` og `booking.js`) med avkrysningsboks for `[ x ] Utvask til neste dag kl <n>`, som dynamisk viser konfigurert tidspunkt og kun vises dersom neste formiddag er ledig.
  - Tilpasset hjelpetekster i adminpanelet (`BookingBlocksPage.php`) for bookingblokker som støtter utvask.

## [2.33.1] - 2026-09-08
- (#312) Rette Vipps autentiseringsendepunkt og påkrev HTTP/1.1:
  - Rettet OAuth 2.0 token-endepunkt i `VippsClient` fra `/accesstoken/v1` (som returnerte 404 fra Vipps gateway) til Vipps sitt offisielle endepunkt `/accesstoken/get`.
  - Satt eksplisitt `'httpversion' => '1.1'`, `'Content-Length' => '0'` og tom body på token-forespørsler for å forhindre heng eller avvisning fra Vipps Kestrel/Azure gateway.
  - Påkrevd `'httpversion' => '1.1'` for samtlige ePayment API v1-kall (`create_payment`, `get_payment`, `capture_payment`, `cancel_payment`).
  - Oppdatert alle relaterte enhets- og integrasjonstester.

## [2.33.0] - 2026-09-08
- (#306) Vipps ePayment API-integrasjon, klienttjeneste og administrasjonsinnstillinger med feature-switch:
  - Introdusert `VippsClient` (`SnippenBooking\Service\Vipps\VippsClient`) for robust kommunikasjon mot Vipps MobilePay moderne ePayment API v1:
    - OAuth 2.0 access token henting (`POST /accesstoken/v1`) med caching i WordPress transients basert på `expires_in` og 60 sekunders sikkerhetsbuffer.
    - Betalingsopprettelse (`POST /epayment/v1/payments`) med `WEB_REDIRECT` og idempotency key (UUID v4).
    - Henting av betalingsdetaljer (`GET /epayment/v1/payments/{reference}`).
    - Capture av betaling (`POST /epayment/v1/payments/{reference}/capture`).
    - Cancel av betaling (`POST /epayment/v1/payments/{reference}/cancel`).
    - Tilkoblingstest (`test_connection`) med umiddelbar tilbakemelding.
  - Etablert `VippsService` (`SnippenBooking\Service\Vipps\VippsService`) for forretningslogikk:
    - Konvertering av leiebeløp fra NOK til øre (`format_amount_to_ore`).
    - Generering av unike betalingsreferanser som tilfredsstiller Vipps-krav (`^[a-zA-Z0-9_-]{1,50}$`).
    - Generering av retur-URL til bookingens visningsside.
    - Metoder for opprettelse, status, capture og kansellering av bookingbetalinger.
  - Administrasjonsinnstillinger i WordPress admin under fanen **Betaling** (`SettingsPage.php`):
    - Egen seksjon for **Vipps MobilePay ePayment API (Mobilbetaling)**.
    - Feature-switch toggle: `snippen_vipps_enabled` (`yes`/`no`, standard `no`).
    - Miljøvelger: `snippen_vipps_environment` (`test` / Sandbox MT vs. `prod` / Produksjon).
    - Konfigurasjonsfelter for Client ID, Client Secret, Subscription Key og Merchant Serial Number (MSN).
    - Knapp for «Test tilkobling mot Vipps» koblet til AJAX-endepunktet `snippen_vipps_test_connection` (`VippsTestConnectionApi`) med visuell spinner og sanntidsrespons.
  - Støtte for utviklingsmiljø via `.env` (`VIPPS_*`) og CLI-seeding via `bin/demo-vipps.php` (`composer demo:vipps` og `composer demo:env`).
  - 100 % bakoverkompatibilitet: Eksisterende manuell betalingsflyt forblir fullstendig uberørt når Vipps er deaktivert.

## [2.32.0] - 2026-09-08
- (#304) Støtte for bookingtyper (privat, åpen for sameiet, utvask) og administrativ godkjenning:
  - Introdusert bookingtyper (`booking_type`) i databasen og API:
    - `private`: Standard privat leie (avgiftsbelagt).
    - `open`: Åpen for sameiet (kostnadsfri `price=0`, `payment_status_id=3 (EXEMPT)`), krever administrativ godkjenning (`status='pending'`).
    - `cleaning`: Gratis utvask fram til kl. 11:00 neste formiddag for kveldsarrangementer.
  - Konfigurerbart flagg `supports_cleaning` på tidsblokker (`snippen_booking_blocks`) under **Bookingblokker**, som indikerer om blokken kvalifiserer for tilbud om utvask neste morgen.
  - Dynamisk avkrysningsboks for utvask i booking-skjemaet: Vises kun dersom valgt tidsblokk støtter utvask OG lokalet/lokalene faktisk er ledige neste formiddag (fram til kl. 11:00). Ved avkrysning opprettes en koblet gratis reservasjon for utvask automatisk.
  - Valg av type arrangement (Privat vs. Åpen for sameiet) i booking-veiviseren med informasjonsvarsel om administrativ godkjenning for åpne arrangementer.
  - Støtte for frivillig begrunnelse (`rejection_reason`) ved avslag/kansellering fra administrator i adminpanelet, med visning av begrunnelsen i bookingdetaljene.
  - Filter for bookingtyper (`private`, `open`, `cleaning`, `open_pending`) og tydelige fargekodede type-merker (`[Privat]`, `[Åpen for sameiet]`, `[Utvask]`) i adminoversikten.
  - Databasemigrasjon `Migration_2_32_0` for `booking_type` og `rejection_reason` i `snippen_bookings`, samt `supports_cleaning` i `snippen_booking_blocks`.

## [2.31.0] - 2026-09-06
- (#302) Send bekreftelsesmelding ved valg av reservasjon (SMS flervalg):
  - Automatisk utsending av bekreftelses-SMS til leietaker når et valg gjøres på en flervalgsdialog («Henvendelsen og kommende meldinger knyttes til reservasjon: Peisestuen (27.09.2026 kl. 11:00)»).
  - Ny konstant `EVENT_DISAMBIGUATION_CONFIRMATION` ('sms_disambiguation_confirmation') og standardiserte formateringshjelpere `format_booking_label()` og `format_disambiguation_confirmation()` i `SmsInboxResolverService`.
  - Støtte for `get_booking_summary()` for oppslag av ressursnavn og tidspunkter ved behov.
  - Lagt til etiketter for `sms_disambiguation_prompt` og `sms_disambiguation_confirmation` i `BookingsPage.php` og `admin.js`.
  - Oppdatert `bin/demo-inbox.php` til å vise bekreftelses-SMS i handlingsoppsummeringen.
  - Omfattende enhets- og integrasjonstester for bekreftelsesmelding og utbokskø.

## [2.30.0] - 2026-09-06
- (#300) Filtrer ut adminvarsler og svarnumre i kommunikasjonshistorikk:
  - Skjult administrative varsler (`admin_booking`, `manual_dispatch_admin`, `payment_receipt_uploaded` osv.) som standard i kommunikasjonshistorikken under booking-detaljer.
  - Skjult innkommende SMS som kun er et svarnummer på flervalgsforespørsel ("Hvilken booking gjelder dette") som standard.
  - Lagt til en ren og responsiv filter-avkrysningsboks øverst i kommunikasjonshistorikken for «Vis all kommunikasjon» med indikator for antall skjulte meldinger.
  - Implementert dynamisk oppdatering i både server-render (`BookingsPage.php`) og klientside-render / AJAX-oppdatering (`admin.js`).
  - Oppdatert stiler i `admin.css` for visning/skjuling og håndtering av tilfeller der alle meldinger er filtrert.
  - Oppdatert UI-fixtures, Jest-enhetstester, PHPUnit-integrasjonstester og Playwright visuelle regresjonstester.

## [2.29.0] - 2026-09-06
- (#278) CLI-verktøy for testing av innkommende SMS: `composer demo:inbox`:
  - Utviklet `bin/demo-inbox.php` for enkel simulering og testing av innkommende SMS mot toveis SMS-innboks (`POST /wp-json/snippen/v1/sms/inbox`).
  - Støtter normalisering av telefonnummer (f.eks. automatisk `+47`-prefiks ved 8-sifrede nummer) via `PhoneHelper`.
  - Støtter fleksibel API-tokenhåndtering (WordPress options, miljøvariabel `SNIPPEN_SMS_API_TOKEN`, auto-oppsett av `'test-integration-token'`, samt CLI-overstyring `--token=...` for testing av 401/403).
  - Støtter automatisk fallback til intern `rest_do_request()` dersom lokal webserver ikke kjører.
  - Strukturert og lettlest utskrift med oppløsningsstatus (`received`, `pending_selection`, `general_inquiry`, `quarantine`), oppløsningsregel, tilknyttet booking/bruker og generert valg-SMS i utboks.
  - Lagt til opsjon `--raw` for ren JSON-respons.
  - Opprettet omfattende integrasjonstester i `tests/Integration/DemoInboxTest.php`.
  - Rettet oppslag av leietaker på `snippen_phone` usermeta i `SmsInboxResolverService`.
  - Forbedret samtaleoppløsning (`active_session`): En pågående samtale avbrytes automatisk dersom brukeren oppretter en ny booking eller en annen booking endres etter siste meldingsaktivitet. Systemet ber da brukeren velge hvilken booking meldingen gjelder via flervalgsdialog, og etablerer deretter `active_session` på den valgte bookingen.

## [2.28.4] - 2026-09-06
- (#297) Bytt dropdown med radio buttons for betalingsadministrasjon i admin:
  - Erstattet `<select>` dropdown med radioknapper for valg av betalingsstatus under Betalingsadministrasjon i detaljvisningen (`BookingsPage`).
  - Lagt til stiler for `.payment-status-radio-group` og `.payment-status-radio-label` for ren oppstilling, god klikkeflate og hover-effekt.
  - Oppdatert `admin.js` til å hente valgt verdi fra radioknappene ved lagring av betalingsstatus.
  - Oppdatert UI-fixtures og Playwright visual snapshots.

## [2.28.3] - 2026-09-06
- (#295) Vis booking-status og betalings-status i kompakt mobilvisning i admin:
  - Lagt til booking-status og betalings-status badges i den kompakte 1-celles mobilvisningen i admin (`BookingsPage`).
  - Fjernet redundant status-visning langt nede i detaljvisningen.
  - Gjort statusoppdatering via AJAX i `admin.js` mer presis ved målrettet oppdatering av `.snippen-status-badge` uten å påvirke betalingsstatus.
  - Oppdatert UI-fixtures og Playwright visual snapshots for mobil.

## [2.28.2] - 2026-09-06
- (#293) Forbedre mobilvisning og kortvisning for booking-oversikten i admin:
  - Introdusert 1-celles sammendragsvisning på mobil som samler leietakers navn, tidsrom (dato og tid), booking-objekt og åpne/lukke-pil (`v`/`^`) i ett kompakt kort.
  - Skjult skrivebordskolonnene i sammenslått tilstand på mobil for å eliminere oppstykking i 6 separate linjer.
  - Etablert en tydelig markert kortramme og farget aksentlinje (`border-left: 4px solid var(--primary-color)`) rundt hele bookingen som sømløst omslutter både hovedkort og detaljseksjon når den utvides.
  - Handlingsknapper har fått distinkte farger (Avbryt: rød, Godkjenn: gul/grønn) med tekstetiketter i detaljseksjonen, slik at handlinger ikke forveksles med dialoglukking.
  - Oppdatert `UserBookingsPage` med tilsvarende 1-celles kortvisning for mobil.
  - Oppdatert Playwright-tester og golden snapshots for mobil- og desktopvisning.

## [2.28.1] - 2026-09-06
- (#291) Rettet fatal error ved opplasting av betalingskvittering:
  - Fjernet referanse til ikke-eksisterende klasse `BookingObjectRepository` i `NotificationManager::send_payment_receipt_uploaded_notification`.
  - Henter tilknyttede bookingobjekter via databasetabellene med fallback til `booking_snapshot`, tilsvarende øvrige varslingsmetoder i `NotificationManager`.
  - Henter formatert bookingtidspunkt fra snapshot/tidsslott.
  - Lagt til filter for overstyring av opplastingshåndtering i `UploadPaymentReceiptApi` for programmatic- og enhetstesting.
  - Opprettet integrasjonstester i `PaymentReceiptNotificationTest` og utvidet `PaymentApiTest`.

## [2.28.0] - 2026-09-06
- (#289) Melding til bruker når admin endrer bookingstatus:
  - Lagt til to nye connected_to-hendelser i varslingssystemet: `booking-confirmed` (Reservasjon bekreftet) og `payment-received` (Betalingsstatus: Betalt).
  - Opprettet standard e-post- og SMS-maler med plassholdere for {{booking_date}} {{booking_time}} og tilpasset ordlyd.
  - Lagt til innstillinger for å aktivere/deaktivere automatisk utsendelse av e-post og SMS for de nye hendelsene under admin-innstillinger.
  - Koblet automatisk utsendelse til kunden ved administrativ godkjenning av booking (`BookingActionsApi::update_status`) og ved registrering av betalingsstatus som "Betalt" (`UpdatePaymentStatusApi::update_payment_status`).
  - Opprettet migrasjon `Migration_2_28_0` for automatisk seeding av standardmaler i eksisterende installasjoner.

## [2.27.5] - 2026-09-06
- (#284) Oppdatert avhengigheter for å lukke kjente sårbarheter:
  - Utførte `npm audit fix` som oppdaterte `browserslist` (4.28.2 => 4.28.9) og tilknyttede pakker (`caniuse-lite`, `update-browserslist-db`, `electron-to-chromium`, `node-releases`, `baseline-browser-mapping`) for å eliminere sårbarheter (GHSA-c83g-rgw3-j3cx, GHSA-73wf-gq98-2v4g).
  - Oppdaterte Composer-avhengigheter (`composer update`) med tilgjengelige patch-oppdateringer for PHPUnit, PHPStan, php-parser, deep-copy og sebastian-biblioteker. Verifiserte at `composer audit` rapporterer 0 kjente sårbarheter.

## [2.27.4] - 2026-09-06
- (#286) Fjernet hendelsesfiltre i kommunikasjonshistorikken for booking-detaljer:
  - Droppet filterkontrollene (`.msg-filter-controls`) og tilhørende avkryssingsbokser for hendelsestyper i booking-detaljer i administrasjonen.
  - Viser all meldingshistorikk direkte og ufiltrert når kommunikasjonsseksjonen åpnes.
  - Ryddet bort tilhørende filterlogikk i JavaScript (`admin.js`) og CSS (`admin.css`).
  - Oppdatert tester og snapshots for visuell og funksjonell verifisering.

## [2.27.3] - 2026-09-06
- (#283) Forbedret mobilvisning for hurtiglenker i administrasjonens booking-oversikt:
  - Erstattet fastlåst inline flex-styling i `BookingsPage::render_quick_links` med responsive CSS-klasser (`.snippen-quick-links`, `.snippen-quick-links-header`, `.snippen-quick-links-list`, `.snippen-quick-link`).
  - Tillatt naturlig wrapping (`flex-wrap: wrap`) av hurtiglenker ved mange lenker, og stablet layout på mobil (`<= 768px`) uten forstyrrende horisontale `|` skilletegn.
  - Sikret at filtergrupper og inputs i booking-oversikten aldri overskrider skjermbredden på mobil.
  - Oppdatert booking-oversikt UI-tester og fixtures til å verifisere responsiv oppførsel og fravær av horisontal scrolling ved mange hurtiglenker.

## [2.27.2] - 2026-09-06
- (#281) Forbedret mobilvisning for prisregler og rabattregler i admin:
  - Fikset overlappende titteltekst i `.snippen-admin-header h1` med romslig linjehøyde (`line-height: 1.35;`) og fleksibel flyt/gap for handlingsknapper på smale skjermer.
  - Pakket tabeller inn i `.snippen-table-responsive` med jevn berøringsrulling (`-webkit-overflow-scrolling: touch;`), slik at tabeller med mange kolonner aldri flyter utenfor `.snippen-card` eller skjermkanten på mobil.
  - Forbedret `admin-table-filter.js` til å automatisk pakke filterbare tabeller i en responsiv rullekontainer, plassere filterkontroller over kontaineren, og unngå tomme filterrader når ingen filtre er definert.
  - Komprimerte tabell-headere, celler og filter-inputs på mobil (`<= 768px`) for bedre overblikk og plassutnyttelse.
  - Lagt til `data-filter-type` og `data-sort-type` på `DiscountPage` for full filtrering- og sorteringsstøtte.
  - Lagt til Playwright UI- og visuell regresjonstest for regeltabellene under desktop og mobil.

## [2.27.1] - 2026-09-06
- (#279) Forbedret mobilresponsivitet og kommunikasjonshistorikk i administrasjonens booking-oversikt:
  - Fikset bredde og layout for detaljvisning på mobil: erstattet fastlåste `grid-column: span`-regler med responsive klasser og lagt til eksplisitt breddekontroll (`100%`, `box-sizing: border-box`, `min-width: 0`) slik at ingen felt eller knapper havner utenfor skjermkanten.
  - Gjorde kommunikasjonshistorikken sammenleggbar som standard med en kompakt header og en "Vis kommunikasjon" / "Skjul kommunikasjon"-knapp for renere og mer oversiktlig detaljvisning.
  - Fjernet interne scrollbars på meldingsliste og enkeltmeldinger slik at hele meldingsteksten er lesbar og visningen utelukkende styres av sidens hoved-scroll.
  - Lagt til automatisk åpning av meldingshistorikken ved utsendelse av nye meldinger fra Booking-hjelperen.
  - Etablert UI- og visuell regresjonstest for booking-oversikten under desktop og mobil i Playwright.

## [2.27.0] - 2026-09-06
- (#259) Implemented two-way SMS inbox with rule-based booking resolution, quarantine management, and admin inbox UI:
  - Added `SmsInboxResolverService` (`inc/Service/Sms/`) with prioritized 6-rule resolution engine:
    - Rule 1 (Active session): Automatically associates replies within conversation TTL to the previous booking context.
    - Rule 2 (Disambiguation selection): Resolves tenant replies (numeric `1`, `2`, `nr. 1`, ordinals `første`, `andre`) to candidate bookings and updates awaiting quarantine messages.
    - Rule 3 (Single active booking): Unambiguous automatic matching to the active booking.
    - Rule 4 (Multiple active bookings): Places inbound SMS in quarantine (`pending_selection`) and enqueues an automated disambiguation prompt SMS listing candidates with numbers.
    - Rule 5 (Registered user without active booking): Links to `user_id` with `booking_id = NULL` under status `general_inquiry`.
    - Rule 6 (Unknown sender): Safely retains unlinked messages in quarantine (`quarantine`) for administrative handling.
  - Added dynamic admin settings in `SnippenSmsProvider`: `snippen_sms_active_booking_past_days` (default 2 days for paid bookings), `snippen_sms_unpaid_booking_past_days` (default 0 days for unpaid bookings), `snippen_sms_conversation_ttl_minutes` (default 120 mins), and `snippen_sms_auto_disambiguate` toggle.
  - Enhanced REST endpoints in `SmsGatewayApi`: `POST /wp-json/snippen/v1/sms/inbox` running the resolution engine with detailed results, and `GET /wp-json/snippen/v1/sms/inbox` for querying and filtering inbound SMS messages.
  - Added dedicated Admin page `SMS Innboks & Karantene` (`SmsInboxPage`) under Snippen Booking menu for inspecting inbound SMS, filtering by status, and manual single-click assignment to reservations.
  - Added helper methods in `MessageLoggerService` (`get_inbound_messages`, `count_inbound_messages`, `assign_message_to_booking`).
  - Added unit tests (`SmsInboxResolverServiceTest`) covering all 6 rules and payment status filtering, and integration tests (`SmsGatewayApiTest`) for `POST` and `GET /inbox`.

## [2.26.0] - 2026-09-05
- (#275) Established automated UI verification and visual regression testing tooling:
  - Configured Playwright with focused golden snapshot testing for desktop (1280px) and mobile (375px) viewports across critical frontend components (booking calendar week grid and booking details overlay).
  - Created isolated, lightweight HTML fixtures (`tests/ui/fixtures/`) executing against real plugin styles (`booking.css`) with zero backend/database startup overhead, achieving ~1.8s execution time.
  - Added targeted npm scripts: `npm run test:ui:fast` for quick local UI regression checks, `npm run test:ui` for full test suites, and `npm run test:ui:update` for golden snapshot baselines.
  - Added `.github/workflows/ui-tests.yml` for automated CI visual regression testing with artifact diff uploads on failure.
  - Pre-cached Chromium and Playwright system dependencies in DevContainer (`.devcontainer/Dockerfile` and `devcontainer.json`).
  - Added `.agents/node-agent-instructions` submodule and documented UI testing guidelines in `AGENTS.md`, `.agents/TESTING.md`, and `DEV_README.md`.

## [2.25.0] - 2026-09-05
- (#272) Improved mobile user experience and responsiveness across all modal and overlay views (single booking UUID popup, calendar booking info modal, rental terms iframe modal, and admin notification dispatch dialog):
  - Added background scroll locking (`body.snippen-modal-open`) preventing the underlying page from scrolling while overlays are active.
  - Constrained overlays within viewport bounds using dynamic viewport units (`100dvh` / `calc(100dvh - 32px)` with `vh` fallback) so modals never exceed screen height or width on mobile devices (including Safari and Android address bars and landscape orientations).
  - Structured modals with fixed headers and scrollable bodies (`overflow-y: auto`, `overscroll-behavior: contain`), ensuring the close button and title remain pinned and always accessible.
  - Added keyboard `Escape` key listeners to dismiss active modals cleanly across all views.
  - Optimized mobile touch targets and padding on small screens.

## [2.24.0] - 2026-09-05
- (#270) Enhanced demo and gateway setup scripts (`bin/demo-gateway.php`, `composer demo:gateway`) to automatically create and publish frontend booking demo pages (combined calendar, room booking pages, account activation), seed multiple resident test users (`test.guest` / `+4799887766`, `kari.nordmann` / `+4799887767`, `per.hansen` / `+4799887768`), and seed multiple bookings across rooms and dates for testing.

## [2.23.0] - 2026-09-03
- (#265) Supported automated headless provisioning and SMS gateway demo setup for Docker Compose integration testing alongside `snippen-testing` and `snippen-sms-service`.
  - Added `composer demo:gateway` and `composer demo:e2e` scripts (`bin/demo-gateway.php`) configuring API token (`SNIPPEN_SMS_API_TOKEN` / `test-integration-token`), active provider (`snippen_sms_service`), and seeding test resident user, confirmed booking, and queued outbound message for recognizable test phone `+4799887766`.
  - Added container healthcheck support (`bin/healthcheck.sh`, `composer healthcheck`) verifying both WordPress root HTTP responsiveness and `/wp-json/snippen/v1/sms/outbox` endpoint availability.
  - Enhanced `.devcontainer/docker-entrypoint.sh` and root `Dockerfile` with headless startup parameters (`INIT_GATEWAY`, `INIT_DEMO`, `AUTO_DEMO`), dynamic `WP_HOME` / `WP_SITEURL` multi-host resolution, non-interactive execution, and fixed Apache DocumentRoot rewrite configuration before setup exit.
  - Added `HEALTHCHECK` instructions and integration test `DemoGatewayTest`.

## [2.22.0] - 2026-09-01
- (#263) Added Snippen SMS Service provider (`snippen_sms_service`) and REST synchronization gateway endpoints (`/wp-json/snippen/v1/sms/outbox`, `/outbox/status`, `/inbox`, `/bookings`). Outbound SMS messages are queued in `snippen_messages` table for gateway edge dispatch, status transitions to `sent`/`failed` are reported back, and incoming tenant SMS messages are recorded in communication history. Added admin settings configuration for API token, sender name, active SMS provider toggle, and queue status badge in communication history.

## [2.21.0] - 2026-08-25

- (#247) Implemented automated payment reminder notifications for unpaid bookings with configurable interval days (e.g. 30 and 21 days before booking), idempotent database tracking table `snippen_booking_payment_reminders`, payment receipt upload exemption, extensible `snippen_booking_should_send_payment_reminder` filter, default SMS and Email notification templates under `payment-reminder` context, and daily WP-Cron scheduling.

## [2.20.0] - 2026-08-24
- (#250) Harmonized SMS and Email notification templates by consolidating storage into custom database table `snippen_notification_templates`, implementing `NotificationTemplateRepository`, updating Admin management UI with dynamic placeholder status styling, and adding idempotent `composer demo:templates` setup.
- (#251) Standardized template placeholders by introducing a central `PlaceholderRegistry` single source of truth, removing old hardcoded placeholder handling, adding template placeholder validation on Admin save, and creating unit and integration tests for all 14 placeholders.

## [2.19.4] - 2026-08-22
- (#245) Fixed Dependabot security alerts #3, #4, #5, #6, and #11 by updating `js-yaml` and `brace-expansion` npm dependencies.

## [2.19.3] - 2026-08-22
- (#243) Fixed Dependabot security alerts #1 and #2 by updating `wp-coding-standards/wpcs` to v3.4.1 (CVE-2026-45293) and `squizlabs/php_codesniffer` to v3.13.6 (CVE-2026-67434).

## [2.19.2] - 2026-08-21
- (#240) Resolved CodeQL JavaScript code-scanning alerts #3, #4, and #5 by removing unused local variables in `account-confirmation.js`, `admin.js`, and `admin-table-filter.test.js`.

## [2.19.1] - 2026-08-21
- (#234) Resolved PHPCS errors and warnings across the codebase, configured `phpcs.xml` for PSR-4 autoloading & WordPress security sniffs, and fixed sanitization/escaping and loose comparison issues.

## [2.19.0] - 2026-08-21
- (#232) Displayed booking time in HH:mm format alongside slot name in the "Dato / Tid" column of the admin booking overview page.

## [2.18.0] - 2026-08-21
- (#223) Added user communication message logging (`snippen_messages` database table, `MessageLoggerService`). Logged sent emails and SMS (both automatic notifications and manual dispatches) with metadata context, `user_id`, and `booking_id`. Added communication history display section under booking details on the admin booking overview page.

## [2.17.0] - 2026-08-21
- (#208) Removed legacy `TimeSlotsPage.php` class and integration test `TimeSlotsPageTest.php`, cleaning up dead code replaced by `BookingBlocksPage`.

## [2.16.0] - 2026-08-21
- (#228) Added support for configurable custom instructions (`custom_instructions`) on time slots and booking blocks. Updated Admin UI with a text input field to configure custom messages per block (e.g. for weekend wash-time next morning until 11:00), display an info badge in time slot list and admin bookings overview, and inform frontend users during wizard selection and summary confirmation when custom instructions are configured.

## [2.15.0] - 2026-08-20
- (#226) Enhanced notification manual dispatch modal in admin booking overview with template selector dropdown (defaulting to booking confirmation), interactive placeholder chips with clipboard copy and cursor insertion, user warning upon template switch if message content was modified, and server-side placeholder replacement when sending.

## [2.14.0] - 2026-08-20
- (#222) Harmonized available placeholders across all notification templates, moved placeholder overview box to the top of the Notification Templates admin page, and added `booking_time` placeholder for booking notifications.

## [2.13.0] - 2026-08-20
- (#219) Allowed users to delete/cancel their own unconfirmed and unpaid bookings prior to the configurable cancellation deadline (default 14 days before booking start). Added cancellation deadline setting to admin general settings tab, updated frontend booking list shortcode and admin user bookings page, and enforced server-side validation.

## [2.12.0] - 2026-08-11
- (#220) Simplified weekly calendar view to display per-object availability status badges ("Ledig", "Delvis opptatt", "Opptatt") for better clarity and responsive mobile UX, moving detailed block selection and admin booking info into the day wizard view.

## [2.11.1] - 2026-08-10
- (#216) Ensured inactive/deactivated discount rules are excluded from `DiscountRuleRepository::find_all()` by default and passed date parameter to `find_applicable_rule` in legacy booking API.

## [2.11.0] - 2026-08-10
- (#214) Added confirmation modal/dialog for customer email and SMS manual dispatch in admin booking overview, allowing admins to review and edit message text before sending.

## [2.10.2] - 2026-08-10
- (#212) Updated booking block listings in Pricing Rule UI (form checkboxes and price preview dropdown) to display block name, description, active status, and time range.

## [2.10.1] - 2026-08-10
- (#209) Fixed user booking list views (`UserBookingsPage` admin menu and `BookingListShortcode` shortcode) to parse and display time range and venue object names from `booking_snapshot`.

## [2.10.0] - 2026-08-09
- (#206) Added `isActive` (`is_active`) state and inline AJAX toggle switch to Time Slots, Discount Rules, and Pricing Rules in admin list views.
- (#206) Updated time slot overlap validation so that deactivated time slots do not trigger overlap errors, allowing overlapping time slots as long as no more than 1 of them is active.

## [2.9.0] - 2026-08-09
- (#204) Added `booking_snapshot` JSON column to `wp_snippen_bookings` and migration `Migration_2_9_0` to freeze booking details (times, objects, blocks) and prevent double bookings when block configurations change.

## [2.8.3] - 2026-08-09
- (#202) Fixed missing time range (`Tidsrom:`) in admin bookings list when using booking blocks.

## [2.8.2] - 2026-08-09
- (#108) Added `composer test:fast` script for fast unit testing, optimized `TestCase.php` to skip DB operations for non-DB unit tests, enabled PHPUnit result caching, and updated developer documentation.

## [2.8.1] - 2026-08-09
- (#187) Changed login form in `[snippen_booking_list login-form="1"]` shortcode to use AJAX authentication (`UserApi::login`) to resolve server 503 Service Unavailable errors on POST to `wp-login.php`.

## [2.8.0] - 2026-08-09
- (#197) Changed booking object tabs in booking shortcode to closed horizontal collapsible accordion drawers that toggle open/closed on click with indicator icons (v / ^).

## [2.7.1] - 2026-08-09
- Simplified CSS styling to align with active WordPress default theme (Twenty Twenty-Five) and added design guidelines to `AGENTS.md`.

## [2.7.0] - 2026-08-08
- (#187) Fixed login authentication for username and email identifiers by tuning authentication filter priority and handling in `PhoneHelper::normalize_phone`.
- (#194) Moved payment instructions/deadline to a dedicated Notification Template (`payment_instructions`) with placeholders (`{{bank_account}}`, `{{vipps_number}}`, `{{user_name}}`, `{{booking_objects}}`, `{{booking_date}}`, `{{booking_price}}`).

## [2.6.1] - 2026-08-08
- (#188-#192) Added `Migration_2_6_1` to clean up obsolete `PENDING_VERIFICATION` payment status from `wp_snippen_payment_statuses` table and re-index canonical statuses (`UNPAID`, `PAID`, `EXEMPT`).
- (#188-#192) Automatically confirm pending bookings when admin registers payment status as `PAID` or `EXEMPT`.
- (#188-#192) Isolate receipt uploads into unguessable directory structure `wp-content/uploads/userdata/booking_uuid_<uuid>/`.

## [2.6.0] - 2026-08-08
- (#188) Added database table `wp_snippen_payment_statuses` (`UNPAID`, `PENDING_VERIFICATION`, `PAID`, `EXEMPT`) with `is_settled` status tracking, and updated bookings schema for payment receipts and notes (`Migration_2_6_0`).
- (#189) Added admin payment settings tab for configuring bank account, Vipps instructions, payment terms, and admin email notification settings.
- (#190) Added frontend payment details and receipt image/PDF upload form (`UploadPaymentReceiptApi`) supporting both logged-in users and guest access via UUID token link.
- (#191) Added admin payment management controls to view receipt attachments, update payment status, and record transaction notes (`UpdatePaymentStatusApi`).
- (#192) Added payment status filtering (`UNPAID`, `PENDING_VERIFICATION`, `PAID`, `EXEMPT`, `settled`, `unsettled`) and payment status badges to admin booking overview list.

## [2.5.0] - 2026-08-05
- (#182) Updated Help admin page with documentation on tagging WordPress pages with `snippen-booking` for admin overview quick links.
- (#183) Added fixed price (`fixed_price`) discount type option in discount rules calculation and admin interface.
- (#184) Updated account confirmation shortcode to display a highlighted activation status notice with the user's name when logged in.
- (#185) Displayed actual time interval (e.g. `kl 16 - 23`) under timeslot names on calendar buttons and wizard.

## [2.4.0] - 2026-08-04
- (#180) Updated booking shortcode header to render individual object selector buttons and object descriptions interactively when multiple objects are shown in calendar.

## [2.3.0] - 2026-08-04
- (#178) Updated user booking list shortcode to show compact list layout, filter current/upcoming bookings by default (sorted ASC), and added archive toggle to view past bookings (sorted DESC).

## [2.2.1] - 2026-06-14
- (#174) Added a new setting to configure the booking horizon (how far ahead in time the calendar dropdown menu displays, default 52 weeks).

## [2.2.0] - 2026-06-13
- (#172) Added functionality to link door codes directly to bookings. Administrators can now easily filter and add door codes to bookings from the booking overview page.

## [2.1.9] - 2026-06-12
- (#170) Made the admin booking list and user bookings list responsive on mobile screens.

## [2.1.8] - 2026-06-11
- (#168) Added support for routing password reset notifications based on global settings regardless of input method.
- Added autocomplete="new-password" to KeySMS API Key field to prevent auto-fill.

## [2.1.7] - 2026-06-11
- (#166) Added setting to completely disable all email dispatching to prevent timeouts on environments without email configuration.

## [2.1.6] - 2026-06-10
- (#162) Added option to preserve user metadata and the resident role during plugin uninstallation, allowing safe data retention for reinstallations.

## [2.1.5] - 2026-06-10
- (#160) Added door code, discount, and specific start/end times to the booking details in the admin overview.

## [2.1.4] - 2026-06-09
- (#157) Removed price display from the calendar view to avoid confusion with dynamic pricing based on user selection.

## [2.1.3] - 2026-06-08
- (#155) Changed calendar rendering to visualize remaining booking capacity with a segment indicator instead of a binary available/unavailable status.

## [2.1.2] - 2026-06-07
- (#152) Updated English translation files (`en_US`) to cover new features like discount rules and wizard.

## [2.1.1] - 2026-06-07
- (#150) Fixed uninstall script to drop all missing `snippen_` tables.

## [2.1.0] - 2026-06-07
- (#147) Added duration-based discount rules for bookings

## [2.0.1] - 2026-06-07
### Added
- Feature (#144): Added `demo:wizard2` composer script and `create_starter_setup_v2` in SetupWizard to support a simpler, legacy-style variant with only 2 blocks per day (Dag and Kveld).
## [2.0.0] - 2026-06-06
### Changed
- Feature (#142): Changed shortcode `[snippen_booking]` to display all active booking objects when called without the `object_id` argument. Updated related documentation and help page.
### Added
- Feature (#130): Added Admin Management of Pricing Rules.
- Feature (#130): Added `PricingPreviewApi` and UI for admins to preview rules in real-time.
- Feature (#130): Upgraded the Pricing Rules Admin UI to support the new `is_active` toggle, day restrictions, date restrictions, and holiday overrides.
- Refactor (#130): Created `PricingRuleRepository` for CRUD and pricing resolution logic based on priority.
- Feature (#129): Added Admin Management of Booking Blocks.
- Feature (#129): Added a new backend view `BookingBlocksPage` with support for managing, filtering and viewing weekly setup.
- Feature (#129): Replaced `TimeSlotsPage` in admin dashboard with `BookingBlocksPage`.
- Feature (#128): Created a new modern interactive wizard-based frontend booking interface supporting block-based selections (`booking_blocks`).
- Feature (#128): Implemented week-based layout (Monday-Sunday) and responsive CSS to fold columns vertically on mobile.
- Feature (#128): Hid past/unbookable days on mobile view to optimize scrolling.
- Feature (#128): Enforced adjacent block selection and enabled live pricing calculations during room/block selection.
- Refactor (#128): Maintained 100% backward compatibility for legacy slot-based bookings in Booking API and Repositories.
- Redesign (#127): Redesigned core domain model to support flexible block-based selections (`booking_blocks`) and priority-based pricing rules (`pricing_rules`) instead of legacy slot-based systems.
- Feature (#127): Updated demo-data seeding within the Setup Wizard to support Mon-Thu hourly bookings (08-23), Friday hourly bookings (08-16) plus an evening block (16-23), and weekend/holiday Day (08-16) and Evening (16-23) blocks with matching pricing.
- Refactor (#127): Retained backward compatibility with slot-based tables and wrappers in Availability and Pricing services during transition.

## [1.23.5] - 2026-06-06
### Fixed
- Bug (#137): Skjuler nå fortidige dager (.day-column.past) på mobilvisning (skjermer under 600px bredde) i uke-kalenderen, for å unngå at brukeren må scrolle forbi dager som ikke er bookbare.

## [1.23.4] - 2026-06-06
### Fixed
- Bug (#134): Fikset et problem der `snippen-booking-list-container` brøt ut av sin egen div på grunn av et ekstra, feilaktig plassert `</div>`-element.

## [1.23.3] - 2026-06-06
### Fixed
- Bug (#133): Fikset problem med at Safari autofyll lagret SMS-kode som brukernavn ved å legge til et skjult brukernavnfelt og skjema under kontoaktivering.

## [1.23.2] - 2026-06-04
### Added
- Feature (#125): Lagt til avhukingsboks i innstillinger under fanen Generelt for å aktivere eller deaktivere dørkode-systemet.
- Feature (#125): Skjult dørkoder og tilhørende innstillinger/skjemaer fra alle administrative og offentlige visninger (SettingsPage, BookingObjectsPage, Plugin popup, UserBookingsPage, BookingListShortcode) dersom systemet er deaktivert.

## [1.23.1] - 2026-06-04
### Added
- Feature (#123): Lagt til egne avhukingsbokser (checkboxes) for varsling til administratorer om nye bookinger på både E-post og KeySMS (SMS).
- Feature (#123): Lagt til egne avhukingsbokser (checkboxes) for hver enkelt varslingstype (bookingbekreftelse, kontoregistrering, tilbakestilling av passord) under henholdsvis E-post og KeySMS. Gjør det mulig å sende varsler til både e-post og SMS samtidig.
- Refactor (#123): Refaktorert innstillingssiden (Settings UI) til et ryddig, fanebasert grensesnitt (E-post, KeySMS, Generelt) med egne "Aktiv"-valg for varslingskanaler.
- Refactor (#123): Forenklet varslingsrutingen slik at SMS (KeySMS) foretrekkes hvis den er aktivert og kunden har telefonnummer registrert, med automatisk fallback til e-post.
- Refactor (#123): Fjernet SMS Sandbox-modus og tilhørende innstillinger/logging.
- Feature (#123): Fullførte implementeringen av Booking-hjelperen (Booking Assistant) i administrasjonsgrensesnittet med knapper for manuell utsendelse av e-post til kunde, SMS til kunde og varsel til admin, komplett med tilhørende integrasjonstester.

## [1.23.0] - 2026-06-04
### Added
- Feature (#123): Implementerte synkron utsendelse av SMS/e-post via en dedikert "Booking Hjelper" (Booking Assistant) i administrasjonsgrensesnittet.

## [1.22.13] - 2026-06-03
### Added
- Feature (#120): Lagt til detaljert logging i `EmailProvider` og `NotificationManager` for å kunne spore nøyaktig hvor den synkrone utsendelsen stopper eller henger på produksjonsservere.

## [1.22.12] - 2026-06-03
### Added
- Feature (#120): Lagt til valg for utsendelsesmetode i Innstillinger. Tillater å velge mellom asynkron (WP-Cron) og synkron (direkte i AJAX-kallet) utsendelse av booking-varsler for å omgå loopback/WP-Cron problemer på delte webhotell (f.eks. ProISP).

## [1.22.11] - 2026-06-03
### Added
- Feature (#118): Lagt til detaljert feilsøkingslogging (verbose debug logging) i `KeySmsService` for å gjøre det enklere å spore og diagnostisere feil ved utsendelse av SMS på produksjonsservere.

## [1.22.10] - 2026-06-03
### Added
- Feature (#114): Viser nå tilknyttet pris i redigeringsvisningen for tidsluker som en skrivebeskyttet (read-only) tekst med en lenke direkte til den tilhørende prisregelen.
- Fikset colspan i tidsluketabellen når det ikke finnes noen tidsluker (endret fra 5 til 7).

## [1.22.9] - 2026-06-03
### Fixed
- Fixed booking filters permission error ("Sorry, you are not allowed to access this page") on the overview page (#116) by correcting the form's page slug parameter from `snippen-booking-oversikt` to the registered `snippen-booking`.

## [1.22.8] - 2026-06-03
### Changed
- Feature (#107): Optimalisert kjøring av integrasjonstester ved å ta i bruk databasetransaksjoner (`START TRANSACTION` / `ROLLBACK`). Dette reduserer kjøretiden for integrasjonstestene fra over ett minutt til under 10 sekunder (85% forbedring).

## [1.22.7] - 2026-06-03
### Changed
- Feature (#106): Lagt til `$requires_db` flagg i `TestCase` for å unngå unødvendig databasetømming og populering i enhetstester som ikke krever det. Dette reduserer kjøretiden for enhetstester med 50%.

## [1.22.6] - 2026-06-02
### Changed
- Kansellerte (avbrutte) bookinger skjules nå som standard i kalenderen, i "Booking Oversikt" og i "Mine Bookinger" (med mindre man spesifikt filtrerer på dem i admin-panelet).

## [1.22.5] - 2026-06-02
### Fixed
- Fikset et problem hvor treg SMTP-tilkobling for e-postutsending førte til at booking-forespørsler (AJAX) fikk timeout (Tilkoblingsfeil). Utsendelse av e-post og SMS er nå asynkron.

## [1.22.4] - 2026-06-02
### Changed
- Feature (#102): Oppdatert rekkefølge og default valg i admin-menyen slik at "Oversikt" er standard for booking-administratorer og "Hjelp / Manual" plasseres nederst. For vanlige innloggede brukere uten booking-administrator tilgang er "Hjelp / Manual" fortsatt standard.

## [1.22.3] - 2026-06-02
### Changed
- Slettet output som skaper støy i loggene når bruker blar i kalenderen.

## [1.22.2] - 2026-06-02
### Fixed
- Feature (#99): Fikset en feil i API-et og demo-data scriptet hvor bookinger med kombinasjons-tidsluker (f.eks. "Hele området") kunne bli lagret med kun ett enkelt booking-lokale, noe som skapte feil i administrasjonsvisningen.

## [1.22.1] - 2026-06-02
### Fixed
- Feature (#97): Kansellerte bookinger blokkerer ikke lenger tilgjengelighet for tidsluker.

## [1.22.0] - 2026-06-02
### Changed
- Changed relationship between Prices and Time Slots from 1-to-1 to 1-to-Many.
- Updated database schema to move `price_id` to `wp_snippen_time_slots` table.
- Revamped Pricing admin page UI to support assigning a single price to multiple time slots via checkboxes.
- Added "Tilknyttet Pris" column and "Uten pris" filter to Time Slots admin page.
- Added Julaften and Nyttårsaften as holidays for booking purposes.

## [1.21.0] - 2026-06-01
### Fixed
- Fikset en feil i `js/booking.js` som gjorde at ingen tidsluker ble vist i kalenderen (feil type-sjekk for slot.id).
- Lagt til `Migration_1_21_0` for å rette opp feil navn på tidsluker som ble med over fra forrige versjon.

### Changed
- Fjernet den separate "Gjelder kun helligdager"-bryteren i backend, og byttet dette ut med "Helligdag" som et av valgene i listen over ukedager (`days_of_week`). Dette tillater å merke tidsluker for både helg og helligdag, osv.

## [1.20.0] - 2026-06-01
### Added
- Innførte koblingstabell `snippen_time_slot_booking_objects` for å koble tidsluker direkte til spesifikke booking-objekter (f.eks. "Festsalen" eller "Peisestuen").
- Oppdaterte oppsettsveiviseren (SetupWizard) til å opprette unike tidsluker per rom/kombinasjon (totalt 21 start-luker i stedet for 9).

### Changed
- Fjernet funksjonalitet for `allow_multi_object` fra tidsluker. Tidsluker er nå konfigurert med checkboxes for valg av spesifikke rom i Admin UI.
- Fjernet koblingstabellen `snippen_price_booking_objects`. Pris er nå utelukkende knyttet til en tidsluke, noe som forenkler priskalkulering og fjerner tvetydighet.
- Oppdaterte AvailabilityService og PricingService til å reflektere den nye direktekoblingen mellom rom og tidsluker.
- Forbedret Admin UI for tidsluker (viser nå rom direkte i tabellen).
- Forenklet Admin UI for prisregler ved å fjerne visning og valg av rom, siden pris følger tidsluken.

## [1.19.0] - 2026-06-01
### Changed
- Feature (#95): Refactored availability rules from prices to time slots.
- Added database migration `Migration_1_19_0` to support the new schema.
- Updated pricing service and time slots UI to reflect new availability data structure.

## [1.18.0] - 2026-05-31
### Added
- Feature (#93): Added advanced filtering and sorting for Pricing Rules (Prisregler) in the admin dashboard.
- Built a reusable `admin-table-filter.js` component for easy extension to other admin tables.
- Added Jest and JSDOM to the project for JavaScript unit testing, and added tests for the new filter component.

## [1.17.1] - 2026-05-28
### Fixed
- **Password Reset**: Fixed an issue where the password reset link was not displayed on the login form for users logging in with their phone number.
- **Update help docs**: Updated help docs to include instructions on the booking-list shortcode.

## [1.17.0] - 2026-05-28
### Added
- Feature (#90): Implemented password reset via SMS. Users who log in using their phone number will now receive a password reset link via SMS instead of email.
- Added `password_reset` event type to Notification Templates, allowing customization of both SMS and Email password reset messages.


## [1.16.0] - 2026-05-29
### Added
- Feature (#84): Support SMS and Email channels with default templates
- Dynamic placeholder replacement (e.g. {{user_name}}, {{booking_date}})
- Reset templates to defaults functionality
- Integrate templates into NotificationManager for rendering
- Add comprehensive test coverage for template functionality
- Update version to 1.16.0 and changelog

## [1.15.0] - 2026-05-28
### Added
- Feature (#88): Require acceptance of rental terms upon booking. Added a new setting for the terms URL and a mandatory checkbox in the booking form.

## [1.13.3] - 2026-05-25

### Fixed
- **Resident Import**: Fixed an issue where the resident import script inadvertently overwrote the roles of existing administrators. Administrators are now excluded from being marked as deleted if they are not in the import list, and a warning is logged when this occurs.

## [1.13.2] - 2026-05-24

### Changed
- **Visual Adjustments**: Applied identical styling (padding, background, border-radius, shadow) to the "Mine bookinger" list container as the main reservation shortcode to ensure design consistency.
- **Form Refinements**: Reduced vertical padding and margins on booking form input fields and textareas to prevent overlapping with adjacent design elements and improve compactness.

## [1.13.1] - 2026-05-24

### Changed
- **Visual Refresh**: Redesigned the empty reservations state (`.snippen-empty-bookings-card`) to perfectly match the minimalist, typography-first WordPress theme. Removed noisy dashed borders, bright colors, and generic dashboard elements in favor of a clean, subtle layout featuring a monochrome SVG icon and elegant typography.

## [1.13.0] - 2026-05-24

### Changed
- **WordPress 7.0 Support**: Upgraded the local development environment and GitHub Actions test matrix to use WordPress 7.0 to ensure full compatibility with the latest core release.

## [1.12.0] - 2026-05-24

### Changed
- **Terminology Update**: Refactored the internal identifier and display name for residents. Renamed "Holmen Sameie Resident" to "Snippen Resident" across the codebase, translations, and documentation to better align with the plugin's branding.
- **Database Migration**: Added `Migration_1_12_0` to safely migrate any existing users with the `holmen_resident` role to the new `snippen_resident` role.

## [1.11.0] - 2026-05-23

### Added
- **Security Helper**: New centralized `SnippenBooking\Helper\Security` class providing reusable utilities for nonce verification, safe POST/GET access, and SQL LIKE escaping.

### Security
- **CSRF Protection**: Added nonce verification to all previously unprotected AJAX endpoints:
  - `AvailabilityApi::get_availability()` — verified for logged-in users (public read-only endpoint)
  - `UserApi::search_users()` — strict admin nonce verification
  - `UserApi::request_confirmation_code()` — confirmation nonce verification
  - `UserApi::verify_confirmation_code()` — confirmation nonce verification
- **XSS Prevention (PHP)**: Escaped all dynamic output in HTML attributes using `esc_attr()`:
  - `BookingShortcode` data attributes (`data-user-id`, `data-user-name`, `data-user-email`, `data-user-phone`)
  - `BookingsPage` and `UserBookingsPage` booking ID attributes
  - `Plugin.php` booking status CSS class and price output
- **XSS Prevention (JavaScript)**: Added `escHtml()` helper to `booking.js` to escape user data before rendering in:
  - Admin booking detail modal
  - User search results dropdown
- **SQL Injection Prevention**: Applied `$wpdb->esc_like()` to search term in `BookingsPage` LIKE clause to prevent wildcard injection.
- **Input Sanitization**: Sanitized `$_POST['action']` in `SetupWizardPage` form handler.
- **Output Escaping**: Escaped import log output with `esc_html()` in `ImportPage`.

## [1.10.0] - 2026-05-22

### Added
- **Pluggable Resident Import Architecture**: Refactored the resident import page to use a flexible, provider-based architecture.
- **Import Providers**: Split the existing "Line-by-line" and "TSV" parsing logic into their own independent provider classes for easier maintenance and future extensibility.
- **Provider UI Customization**: Allowed each import provider to render its own specific configuration fields within the import page.

## [1.9.0] - 2026-05-22

### Added
- **User Manual**: Added a dedicated "Hjelp / Manual" section in the WordPress admin interface.
- **Onboarding**: Improved discoverability after installation by providing built-in documentation about core concepts, shortcodes, and configuration.

## [1.8.0] - 2026-05-21

### Added
- **Uninstall Routine**: Added `uninstall.php` to clean up all database tables, options, and user meta when the plugin is deleted.
- **Uninstall Settings**: Added a new "Behold data ved avinstallering" option in Settings to preserve data when uninstalling, which is useful for temporary plugin deactivation.

## [1.7.1] - 2026-05-21

### Added
- **English Translation**: Added English translation (`en_US`) by generating the `.po` and `.mo` files for all user-facing strings.

## [1.7.0] - 2026-05-21

### Added
- **Full Internationalization (i18n)**: Implemented full translation support for the plugin to meet WordPress standards.
- **Text Domain**: Registered `snippen-booking` text domain with a placeholder `/languages` directory.
- **JavaScript Localization**: Passed translated PHP strings to JS via `wp_localize_script`, replacing all hardcoded Norwegian strings in `js/booking.js` and `js/account-confirmation.js`.
- **PHP Localization**: Audited and replaced raw strings in API responses, Shortcodes, Admin pages, and Services with translation functions (`__()`, `esc_html__()`, etc.).
- **Robust SMS/Email Notification Strings**: Updated `NotificationManager` subjects and messages to use `sprintf` and `__()` properly instead of raw concatenations.

### Fixed
- **Test Flakiness**: Fixed two flaky integration/unit tests (`SetupWizardTest` and `BookingsPageTest`) by ensuring clean database and post states before execution.
## [1.6.2] - 2026-05-21

### Changed
- **Capability-Based Authorization**: Replaced all hardcoded string checks for `manage_snippen_bookings` with the `Capabilities` helper class.
- **Admin Access**: Removed implicit `manage_options` mapping to `manage_snippen_bookings` capability for administrators. The capability must now be explicitly assigned.

## [1.6.1] - 2026-05-20

### Fixed
- **Test Suite**: Resolved massive test failures in `Unit` and `Integration` tests caused by the v1.6.0 removal of automatic database seeding.
  - Implemented dynamic seed data injection within the core `TestCase::setUp()` environment via `SetupWizard::create_starter_setup()`.
  - Added strict database table isolation using `TRUNCATE` instead of `DELETE` to ensure `AUTO_INCREMENT` values start cleanly at 1 for every test.
  - Updated legacy test assertions, capability checks (`manage_snippen_bookings`), and email subject matching strategies to pass under the newly decoupled architecture.
  - Mitigated test flakiness by forcing `uniqid()` on mock user creation routines.

## [1.6.0] - 2026-05-20

### Changed
- **Removed Automatic Seed Data on Activation**: Plugin activation no longer automatically creates demo booking objects, time slots, and pricing models. This aligns with WordPress.org plugin expectations and ensures production-safe deployments.
  - Plugin activation now only creates database schema, registers capabilities, and initializes required options.
  - Database remains empty after activation, preventing pollution of production environments.

### Added
- **Optional Setup Wizard**: Implemented a lightweight setup wizard accessible after first plugin activation or manually via admin menu (Snippen Booking > Setup Wizard).
  - **Onboarding Flow**: Guides administrators through optional configuration with the ability to create starter data.
  - **Skippable**: Administrators can skip the wizard entirely and configure everything manually later.
  - **Repeatable**: Setup wizard can be re-run at any time from the admin menu.
  - **Idempotent Creation**: Wizard prevents duplicate seed data creation if run multiple times.
  - **Smart Redirect**: Automatically redirects administrators to wizard after first activation (only once, only for single activation, respects bulk plugin activation).

- **SetupWizard Class**: New `SnippenBooking\Admin\SetupWizard` class providing:
  - `is_completed()` - Check if wizard has been completed
  - `mark_completed()` - Mark wizard as completed (stores version info for future migrations)
  - `reset()` - Reset wizard state for testing/re-running
  - `create_starter_setup()` - Create starter booking objects, time slots, and pricing (idempotent)

- **SetupWizardPage Admin Page**: New admin interface displaying:
  - Welcome screen with setup wizard overview
  - Button to create starter setup with 2 sample booking objects (Festsalen, Peisestuen), 3 time slots, and pricing for weekdays/weekends/holidays
  - Option to skip wizard for manual configuration
  - Information about what starter setup includes

- **Comprehensive Test Suite**:
  - `SetupWizardTest.php` - Unit tests for wizard state management and idempotent data creation
  - `SetupWizardPageTest.php` - Integration tests for admin page rendering and form submission
  - Updated `InstallTest.php` - Verification that activation no longer creates seed data

## [1.5.6] - 2026-05-20

### Added
- **Pluggable Notification Architecture**: Replaced tightly-coupled, hardcoded SMS and email fallback logic with an extensible, provider-based notification system registered via dynamic filters.
- **Delivery Channels Routing**: Added a configuration panel under "Innstillinger" allowing administrators to individually route each system notification type (`user_activation`, `booking_confirmation`, `admin_booking_notification`) to either **Kun E-post (Email only)** or **SMS (med e-post fallback)**.
- **SMS Sandbox / Utviklingsmodus**: Introduced a global settings sandbox checkbox. When enabled, all SMS notifications bypass actual sending and gracefully route to their email fallback, preventing unnecessary SMS fees during development and testing.
- **Status Badges & Dynamic Admin Forms**: Rendered premium provider selection cards displaying active indicators and real-time status badges (Configured vs Missing settings). Custom dynamic setting forms load fields dynamically based on provider schemas with fluid CSS fade-in animations.
- **Unit and Integration Tests**: Implemented a comprehensive suite of tests (`NotificationManagerTest.php` and `NotificationPluggableTest.php`) verifying dynamic provider registration, schema loading, sandbox mode interceptions, fallback routing, and legacy option migration pathways.

## [1.5.5] - 2026-05-20

### Added
- **Booking Management Capability**: Introduced the dedicated `manage_snippen_bookings` capability to decouple booking administration from the WordPress `administrator` role.
- **User Profile UI Field**: Added a new "Booking administrator" checkbox to the WordPress user profile screen (visible only to those who can edit users) to manually grant or revoke the capability.
- **Backward Compatibility Mapping**: Implemented a dynamic mapping filter on `user_has_cap` to automatically grant `manage_snippen_bookings` capability to existing site administrators (users with `manage_options`) without silent database modifications.
- **Notification email routing**: Updated email notification dispatching so booking request notifications are sent exclusively to users possessing the `manage_snippen_bookings` capability.
- **Integration Tests**: Created a full suite of integration tests in `BookingManagementCapabilityTest.php` covering dynamic user capability assignment, backwards compatibility, action access controls, and notification email routing.

## [1.5.4] - 2026-05-19

### Changed
- **Account Confirmation Shortcode**: Updated the `[snippen_account_confirmation]` shortcode to return an empty string when the user is already logged in, ensuring no redundant output is displayed.
- **Unit and Integration Tests**: Added a new integration test suite `AccountConfirmationShortcodeTest.php` to verify shortcode behavior for logged-in and guest users.


## [1.5.3] - 2026-05-19

### Removed
- **Vipps Login**: Removed all references, CSS styling, documentation, and buttons/links to Vipps login across the plugin UI and code.
- **Login Card Divider**: Removed the "eller" divider and Vipps login container from the guest login card.

### Changed
- **Modal and Calendar Login Buttons**: Replaced the Vipps login buttons in the booking details modal and the main calendar page with standard "Logg inn" buttons/links styled with primary brand color blue.

## [1.5.2] - 2026-05-19

### Added
- **Booking List Shortcode**: Created the `[snippen_booking_list]` shortcode to render the current user's booking history in a premium card list on the frontend.
  - Supports self-cancellation of bookings with responsive AJAX updates.
  - Displays dynamic secure door codes within the configurable time window.
  - Incorporates the `login-form` attribute to display a sleek, custom-designed login card and "Logg inn med Vipps" button to guests.
- **Demo Page Integration**: Automatically appended the booking list shortcode to the Account Confirmation demo page to showcase both user-facing actions in one view.
- **Unit and Integration Tests**: Implemented comprehensive unit and integration test coverage for the shortcode registration, guest-rendering, login box, and resident booking lists.

## [1.5.1] - 2026-05-19

### Added
- **Front Page Login Redirect for Residents**: Always redirect users with the custom role "Snippen Beboer" (`snippen_resident`) to the front page (`home_url('/')`) upon logging in. This improves user experience and avoids confusing backend redirects to WordPress profile page/WP Admin.
- **Integration Tests**: Added comprehensive PHPUnit integration tests in `LoginRedirectTest.php` to verify redirection behaviour for residents, regular users, and login errors.

## [1.5.0] - 2026-05-19

### Changed
- **Decoupled Time Slots Model**: Refactored the `snippen_time_slots` database model to make time slots global and shared, removing the direct `booking_object_id` relation.
  - Added a database migration (`Migration_1_5_0`) to deduplicate existing time slots (trimming and grouping by lowercase name), map all existing bookings and pricing configurations to the new canonical slot IDs, and safely drop the `booking_object_id` column and its index.
  - Refactored `Install.php` to seed global, shared time slots and individual/combined prices correctly.
  - Refactored `AvailabilityService` and `PricingService` fallback logic to support global slot validation.
  - Refactored `BookingApi` and `AvailabilityApi` controller AJAX endpoints to simplify slot validation, pricing lookups, and multi-object filters.
  - Simplified Admin UIs by removing the venue selector/filter from the **Tidsluker (Slots)** page and removing the venue grouping (`optgroup`) from the **Prisregler (Pricing)** rule creation form.

## [1.4.5] - 2026-05-18

### Fixed
- **Admin Redirection & Headers Warning**: Fixed the `Cannot modify header information - headers already sent` PHP warning when saving or deleting pricing rules, booking objects, or time slots.
  - Implemented the standard WordPress early-load action hook (`load-{$page_hook}`) to process form submissions (POST) and deletions (GET) before any HTML output or HTTP headers are sent.
  - Refactored `AdminLoader.php`, `PricingPage.php`, `BookingObjectsPage.php`, and `TimeSlotsPage.php` to follow the Post/Redirect/Get (PRG) pattern.
  - Handled early validation errors and success notices cleanly by passing query parameters and using custom notice render logic.

## [1.4.4] - 2026-05-18
### Added
- **SMTP Settings Page Fields**: Added premium SMTP setup fields under the plugin's "Innstillinger" dashboard.
  - **SMTP Configuration**: Enables configuring custom SMTP host, port, username, password, encryption type (None, SSL, TLS), and sender identity (From Email and From Name).
  - **Dynamic Saving**: Safely sanitizes, validates, and persists all SMTP preferences.
- **Midnight Crossing Door Code Bugfix**: Fixed a bug in `DoorCodeService::is_in_window()` where bookings/slots crossing midnight could calculate negative duration/incorrect window endpoints due to date mismatch, resolving test suite flaky failures under late-hour environments.
- **Integration & Unit Tests**: Added a new `SettingsPageTest.php` suite to assert the rendering and saving of SMTP settings, and verified the PHPMailer configuration action integration.

## [1.4.3] - 2026-05-17
### Added
- **Resident Import Page**: Implemented a new "Beboer Import" settings page under the admin dashboard for bulk importing resident accounts via copy-paste.
  - **Data Formats**: Supports both Line-by-Line ABBL format (Name, Email, Phone) and Tab-Separated Values (TSV) format with custom column mapping.
  - **Look-Ahead Shift Recovery**: Built a robust look-ahead parser for line-by-line format that automatically recovers from missing email or phone fields (data shifts) and logs detailed, clear error/warning skip lists.
  - **Custom User Role**: Imported/updated users are assigned the custom WordPress role `snippen_resident` ("Snippen Beboer") which inherits subscriber capabilities.
  - **Deletion Sync**: Automatically flags any `snippen_resident` not present in the current import list as deleted via `snippen_user_deleted = 'yes'` user metadata. Clears this flag for any imported users.
  - **Manual Deletion Toggle**: Added a manual "Slettet beboer" checkbox to the WP User Profile screen, enabling admins to manually mark or reactivate residents.
  - **Access & Deletion Enforcement**: Robust 4-layer enforcement blocking deleted users: prevents login via the `wp_authenticate_user` pipeline, blocks password reset via `allow_password_reset`, blocks API booking requests, and blocks SMS code verification requests.
- **Integration Tests**: Added comprehensive integration tests in `ImportPageTest.php` verifying parsing, look-ahead shifts, TSV mapping, phone normalization, custom role creation, deletion sync, login blocks, and manual toggles.

## [1.4.2] - 2026-05-17
### Added
- **SMS Fallback to Email**: Implemented a comprehensive email fallback for SMS when SMS options are disabled in WordPress settings.
  - **Account Confirmation**: If account confirmation SMS is disabled, the verification code is sent via email fallback. Step-by-step UI instructions and AJAX responses are dynamically updated to guide the user accordingly.
  - **Booking Confirmation**: If booking confirmation SMS is disabled, customers automatically receive their booking details and unique UUID link via email.
  - **Integration Tests**: Added `SmsFallbackTest` suite covering fallback notification scenarios for both account and booking processes.

## [1.4.1] - 2026-05-17
### Fixed
- **Norwegian Holiday Timezone Bug**: Resolved a timezone mismatch/DST transition bug in `HolidayService` where Easter-based moving holidays (such as 2. pinsedag / Whit Monday) would shift to the wrong date if the PHP default timezone was different from the system timezone (a common scenario in WordPress sites set to UTC). Implemented a robust, mathematically exact, and timezone-independent calculation using `easter_days()` and `DateTimeImmutable`.
- **Unit Tests**: Added complete test coverage for moving and fixed holidays across multiple years under mismatched timezone conditions.

## [1.4.0] - 2026-05-17
### Added
- **Door Code Support for Venues**: Added a `door_code` field to booking objects (rooms/venues) inside the Admin booking objects screen.
- **Configurable Door Code Time Window**: Introduced Admin configuration options under "Innstillinger" to customize how many hours before booking start (**x**) and how many hours after booking end (**y**) the door code should be active.
- **Secure Dynamic Synchronizer**: Built a robust `DoorCodeService` that synchronizes room door codes into active upcoming bookings within the active display window, while keeping them hidden and secure outside the window. Handles multiple assigned rooms, sanitizing and automatically deduplicating identical door codes to a single entry.
- **Front-End & Admin Displays**: Integrated beautiful door code displays within both the public front-end booking details modal overlay and the "Mine Bookinger" expanded row layouts, showing the code inside the active window and `<Koden er ikke tilgjengelig før nærmere booking start>` outside of it.
- **Unit and Integration Tests**: Implemented comprehensive unit and integration test coverage for settings options, time windows, multi-room code combinations, database migrations, and front-end rendering.

## [1.3.2] - 2026-05-17
### Added
- **Secure Single Booking Popup**: Implemented a secure read-only single booking popup overlay on the front-end when `booking_uuid` is detected in the URL query parameters.
- **Access Control & Redirect**: Restricts booking details access to only the booking owner or administrators, prompting guest visitors with a premium Vipps login overlay that redirects back seamlessly after login.
- **Database & Data Migration**: Added a unique `uuid` column to the bookings database table and automatically backfilled existing records with unique UUIDs.
- **SMS Integration**: Updated the booking confirmation SMS to include the direct, non-guessable popup link to their booking.
- **Demo Generator UUIDs**: Enforced secure UUID generation in `demo-bookings` creation script.

## [1.3.1] - 2026-05-17
### Added
- **Tagged Booking Pages**: Enabled tag (post_tag) support for WordPress pages. Pages tagged with `snippen-booking` will now display as quick links at the top of the Admin Booking overview page.

## [1.3.0] - 2026-05-17
### Added
- **User Account Confirmation**: Added functionality for users to confirm their accounts via a shortcode. Confirmed users can then create bookings.
- **Granular SMS Settings**: Added "SMS Innstillinger" page for enabling/disabling specific SMS notification types.
- **Booking Confirmation SMS**: Added SMS confirmation to users upon successful booking.

## [1.2.2] - 2026-05-16
### Added
- **Demo Commands**: Added `composer demo:sms`, `composer demo:me`, and `composer demo:env` for easier development setup.
- **Environment Support**: Added `.env` file support for demo scripts via `.env.example`.

## [1.2.1] - 2026-05-17
### Fixed
- **SMS Service**: Trim + form phone numbers before sending. SMS messages are now sent reliably.

## [1.2.0] - 2026-05-16
### Added
- **SMS Service**: Now working with KeySMS.

## [1.1.9] - 2026-05-16
### Added
- **SMS Service**: Integrated KeySMS API for automated SMS notifications.
- **Admin Settings**: Added a new "Innstillinger" page to manage SMS API keys and sender info.
- **Booking Notifications**: Automatic SMS confirmation to users upon successful booking.

## [1.1.8] - 2026-05-16
### Added
- Enable AI agents to solve GitHub issues directly.
- Added GitHub CLI (`gh`) to devcontainer.
- Updated `AGENTS.md` and `DEV_README.md` with GitHub issue workflow.

## [1.1.7] - 2026-05-15
### Added
- **My Bookings Page**: New admin page for users to view their own bookings and details.
- **Self-Cancellation**: Enabled users to cancel their own bookings directly from the "Mine Bookinger" page.
- **Security**: Implemented ownership verification for AJAX booking actions to prevent unauthorized cancellations.

## [1.14.0] - 2026-05-27
### Added
- Feature (#86): Support login and password reset using phone number.

## [1.13.3] - 2026-05-24
### Added
- **My Bookings Page**: New admin page for users to view their own bookings and details.
- **Self-Cancellation**: Enabled users to cancel their own bookings directly from the "Mine Bookinger" page.
- **Security**: Implemented ownership verification for AJAX booking actions to prevent unauthorized cancellations.

## [1.1.7] - 2026-05-16
### Added
- **My Bookings Page**: New admin page for users to view their own bookings and details.
- **Self-Cancellation**: Enabled users to cancel their own bookings directly from the "Mine Bookinger" page.
- **Security**: Implemented ownership verification for AJAX booking actions to prevent unauthorized cancellations.

## [1.1.6] - 2026-05-16
### Added
- **User Phone Numbers**: Integrated secure phone number handling linked to user profiles.
- **Admin User Editing**: Added a custom field to the WordPress user profile screen so admins can edit phone numbers.
- **Booking Security**: The phone number field in the booking form is now read-only and fetched securely from user metadata, E.164 standard (+47 prefix) format required.
- **Validation**: Prevented bookings from being submitted by users without a registered phone number.
- **Demo Data Enhancement**: Updated `demo:users` to generate random Norwegian phone numbers.
### Fixed
- **Form UI**: Improved form resetting and fixed aggressive "snap-back" when clearing the admin user search.
- **Validation**: Enforced phone number validation immediately upon form loading for all users.
- **Error Messages**: Ensured phone number validation errors are cleared correctly when an admin selects a different user or starts a new search.

## [1.1.5] - 2026-05-15
### Added
- **Admin Calendar Info**: Display associated locales/objects in the booking details modal.
### Fixed
- **AJAX Performance**: Optimized availability API to avoid duplicate booking rows and fetch object names efficiently.

## [1.1.5] - 2026-05-15
### Fixed
- **Pricing Admin**: Fixed a bug in the price list view where date-based conditions caused an "Undefined property" warning due to mismatched database column names.

## [1.1.4] - 2026-05-15
### Changed
- **Release Assets**: Updated GitHub Release workflow to name ZIP files with version numbers (e.g., `snippen-booking-v1.1.4.zip`).
- **Update Checker**: Configured PUC to use a regular expression (`/^snippen-booking-.*\.zip$/i`) to identify release assets, making it more robust against future naming changes.

## [1.1.3] - 2026-05-15
### Changed
- **Auto-Update**: Explicitly enabled GitHub Release assets in Plugin Update Checker configuration.

## [1.1.2] - 2026-05-15
### Fixed
- **Auto-Update Fix**: Removed `setBranch('main')` configuration. This ensures the update checker uses the correctly packaged GitHub Release ZIP assets instead of downloading the raw repository source, which was causing installation failures.

## [1.1.1] - 2026-05-15
### Fixed
- **Asset Caching**: Fixed an issue where old JS/CSS files remained cached in browsers after updates.
- **JS Attribute Safety**: Improved handling of special characters in customer names to prevent breaking calendar interactions.

## [1.1.0] - 2026-05-15
### Added
- **Admin Calendar Info**: Display customer names directly in the calendar for administrators.
- **Booking Detail Modal**: View complete booking information by clicking booked slots in the calendar (admin only).
- **Improved Bookings List**: Default sorting by date (ASC) and automatic 14-day history filtering.
- **History Toggle**: Easily show/hide older bookings in the admin dashboard.

## [1.0.0] - 2026-05-15
### Added
- **Admin Booking**: Admins can now create bookings on behalf of other residents directly from the calendar.
- **User Search**: Integrated a premium user search box in the booking form for admins.
- **Migration System**: New robust database migration system to handle schema and data updates.
- **Mandatory User ID**: All bookings are now linked to a registered WordPress user for better tracking.
- **Demo User Generation**: Added `php bin/demo-data.php users` command to generate subscriber users.
- **Enhanced Demo Data**: Generated bookings are now randomly assigned to subscriber users.

## [0.2.2] - 2026-05-15
### Fixed
- Fatal error `Class "Parsedown" not found` in `plugin-update-checker` by restoring missing dependency files.
### Added
- Forced update check trigger for development testing (`?check_booking_updates=1` query param when `WP_DEBUG` is on).
- Documented WordPress path and preferred testing commands in `AGENTS.md`.

## [0.2.1] - 2026-05-15

### Changed
- **Admin UI**: Removed the "Tøm demo-data" button from the Booking Overview page to prevent accidental data loss.
- **Mobile View**: Timeslots in the calendar are now visible by default on small screens, removing the need to click each day to check availability.
- **Calendar UX**: Removed the day-header click toggle on mobile for a more streamlined booking experience.

## [0.2.0] - 2026-05-10
- Initial beta release with core booking functionality.
