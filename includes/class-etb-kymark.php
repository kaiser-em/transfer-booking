<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Intégration Kymark — Application de dispatch tierce.
 *
 * Calquée sur ETB_LimoExpress. Appelle l'API publique Kymark :
 *   Base URL : https://api.kymark.app/functions/v1/public-api/v1
 *   Auth     : header X-API-Key (pas de Bearer)
 *   Create   : POST /v1/shuttle_bookings  (body JSON)
 *
 * TODO (à affiner une fois l'API Kymark testée en vrai) :
 *  - Confirmer les noms exacts des champs de réponse (id / reference / booking_id / trip_id)
 *  - Confirmer s'il faut envoyer trip_id ou si Kymark le génère
 *  - Ajouter GET /v1/shuttle_bookings/{id} pour get_booking_details()
 *  - Lier véhicules WordPress ↔ véhicules Kymark (méta _etb_kymark_vehicle_id)
 */
class ETB_Kymark {

    /**
     * Endpoint API Kymark — création de réservation (shuttle booking)
     */
    const API_ENDPOINT = 'https://api.kymark.app/functions/v1/public-api/v1/shuttle_bookings';

    /**
     * Base de l'API publique Kymark (toutes les ressources : pricing_zones,
     * zone_pricing_routes, vehicles, trips, shuttle_bookings...)
     */
    const API_BASE = 'https://api.kymark.app/functions/v1/public-api/v1';

    /**
     * Durée du cache des listes de pricing (zones, routes tarifaires, véhicules, rates).
     * 6 h : les données ne changent que quand la config Kymark est modifiée,
     * et chaque refresh coûte 6 crédits GET (1 par ressource).
     */
    const CACHE_TTL = 6 * HOUR_IN_SECONDS;

    /** Cache des règles de majoration (surge) et de leurs liens pricing groups. */
    const SURGE_CACHE_KEY = 'etb_v1_kymark_surge_cache';

    /** Clés de cache transient (préfixées pour éviter les collisions). */
    const CACHE_CLIENTS    = 'etb_v1_kymark_clients_cache';
    const CACHE_CLASSES    = 'etb_v1_kymark_classes_cache';
    const CACHE_TYPES      = 'etb_v1_kymark_types_cache';
    const CACHE_STATUSES   = 'etb_v1_kymark_statuses_cache';
    const CACHE_ZONES      = 'etb_v1_kymark_zones_cache';
    const CACHE_ROUTES     = 'etb_v1_kymark_routes_cache';
    const CACHE_VEHICLES   = 'etb_v1_kymark_vehicles_cache';
    const CACHE_RATES      = 'etb_v1_kymark_rates_cache';
    const CACHE_FEES_DISC  = 'etb_v1_kymark_fees_discounts_cache';

    /**
     * Mode simulation : si true, aucune requête HTTP n'est envoyée à Kymark.
     * À passer à false une fois les vrais endpoints validés.
     * Peut être surchargé via le filtre 'etb_kymark_simulate' ou la constante d'env ETB_KYMARK_SIMULATE.
     */
    const SIMULATE = false;

    /**
     * Retourne si le mode simulation est actif.
     * Priorité : 1) Filtre 'etb_kymark_simulate' 2) Constante d'env ETB_KYMARK_SIMULATE 3) Constante de classe SIMULATE
     */
    protected static function is_simulate() {
        $filter_val = apply_filters( 'etb_kymark_simulate', null );
        if ( null !== $filter_val ) {
            return (bool) $filter_val;
        }
        if ( defined( 'ETB_KYMARK_SIMULATE' ) ) {
            return (bool) ETB_KYMARK_SIMULATE;
        }
        return self::SIMULATE;
    }

    /**
     * Branche le module Kymark sur le socle ETB (Hooks WordPress)
     */
    public static function init_hooks() {
        add_filter( 'etb_sanitize_dispatcher_settings', array( __CLASS__, 'sanitize_settings' ), 10, 2 );
        add_action( 'etb_render_dispatcher_settings', array( __CLASS__, 'render_settings' ) );
    }

    /**
     * Sauvegarde des réglages propres à Kymark
     */
    public static function sanitize_settings( $new_input, $raw_input ) {
        if ( isset( $new_input['active_dispatcher'] ) && 'kymark' === $new_input['active_dispatcher'] ) {
            $new_input['kymark_api_token']          = ! empty( $raw_input['kymark_api_token'] ) ? sanitize_text_field( trim( $raw_input['kymark_api_token'] ) ) : '';
            $new_input['kymark_client_id']          = ! empty( $raw_input['kymark_client_id'] ) ? sanitize_text_field( trim( $raw_input['kymark_client_id'] ) ) : '';
            $new_input['kymark_booking_type_id']    = ! empty( $raw_input['kymark_booking_type_id'] ) ? sanitize_text_field( trim( $raw_input['kymark_booking_type_id'] ) ) : '';
            $new_input['kymark_booking_status_id']  = ! empty( $raw_input['kymark_booking_status_id'] ) ? sanitize_text_field( trim( $raw_input['kymark_booking_status_id'] ) ) : '';
            $new_input['kymark_simulate']                = ! empty( $raw_input['kymark_simulate'] ) ? '1' : '0';
            $new_input['kymark_hourly_pricing_enabled']  = ! empty( $raw_input['kymark_hourly_pricing_enabled'] ) ? '1' : '0';
            $new_input['kymark_company_id']              = ! empty( $raw_input['kymark_company_id'] ) ? sanitize_text_field( trim( $raw_input['kymark_company_id'] ) ) : '';

            // Purge automatique des caches
            delete_transient( self::CACHE_CLIENTS );
            delete_transient( self::CACHE_CLASSES );
            delete_transient( self::CACHE_TYPES );
            delete_transient( self::CACHE_STATUSES );

            // Purge du cache pricing (zones / routes / véhicules / tarifs horaires)
            self::refresh_pricing_cache();
        }
        return $new_input;
    }

    /**
     * Indique si les tarifs horaires / forfaits Kymark sont activés comme source de vérité.
     * Par défaut actif lorsque Kymark est le dispatcher actif ; peut être désactivé
     * depuis les réglages pour rollback immédiat vers les tarifs WordPress.
     */
    public static function is_hourly_pricing_enabled() {
        $settings = get_option( 'etb_general_settings', array() );
        if ( empty( $settings['active_dispatcher'] ) || 'kymark' !== $settings['active_dispatcher'] ) {
            return false;
        }

        $enabled = ! isset( $settings['kymark_hourly_pricing_enabled'] )
            || '1' === (string) $settings['kymark_hourly_pricing_enabled'];

        return (bool) apply_filters( 'etb_kymark_hourly_pricing_enabled', $enabled, $settings );
    }

    /**
     * Affiche l'interface de réglages Kymark dans WordPress
     */
    public static function render_settings( $options ) {
        if ( empty( $options['active_dispatcher'] ) || 'kymark' !== $options['active_dispatcher'] ) {
            return;
        }

        // Bouton « Rafraîchir les données Kymark » (6 crédits GET : zones + routes
        // + véhicules + rates horaires/forfaits + règles de majoration + liens pricing groups)
        $kymark_refreshed = false;
        $kymark_refresh_error = '';
        if ( ! empty( $_GET['refresh_kymark'] ) ) {
            $refresh_nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
            if ( wp_verify_nonce( $refresh_nonce, 'etb_refresh_kymark' ) ) {
                self::refresh_pricing_cache();
                $zones_check = self::get_zones( true );
                if ( is_wp_error( $zones_check ) ) {
                    $kymark_refresh_error = $zones_check->get_error_message();
                } else {
                    $routes_check   = self::get_routes( true );
                    $vehicles_check = self::get_vehicles( true );
                    $rates_check    = self::get_pricing_group_rates( true );
                    self::get_surge_rules( true );

                    foreach ( array( $routes_check, $vehicles_check, $rates_check ) as $res_check ) {
                        if ( is_wp_error( $res_check ) ) {
                            $kymark_refresh_error = $res_check->get_error_message();
                            break;
                        }
                    }

                    if ( empty( $kymark_refresh_error ) ) {
                        $kymark_refreshed = true;
                    }
                }
            }
        }
        $kymark_refresh_url = wp_nonce_url( add_query_arg( 'refresh_kymark', '1' ), 'etb_refresh_kymark' );
        $hourly_pricing_enabled = ! isset( $options['kymark_hourly_pricing_enabled'] ) || '1' === (string) $options['kymark_hourly_pricing_enabled'];
        ?>
        <tr class="etb-dispatcher-row kymark-row">
            <th scope="row" colspan="2">
                <div style="background: #fff8ec; border-left: 4px solid #ba6827; padding: 12px; margin-top: 10px;">
                    <h4 style="margin: 0 0 5px 0; color: #92400e;">🟠 Configuration Kymark</h4>
                    <p style="margin: 0; font-size: 13px;">Module connecté. Renseignez votre clé API depuis le dashboard admin Kymark.</p>
                </div>
            </th>
        </tr>
        <tr class="etb-dispatcher-row kymark-row">
            <th scope="row">Données de tarification</th>
            <td>
                <?php if ( $kymark_refreshed ) : ?>
                    <p style="color: #166534; margin-top: 0;">✅ Cache Kymark rafraîchi (zones, routes tarifaires, véhicules, tarifs horaires/forfaits, règles de majoration).</p>
                <?php elseif ( ! empty( $kymark_refresh_error ) ) : ?>
                    <p style="color: #991b1b; margin-top: 0;">⚠️ Erreur Kymark : <?php echo esc_html( $kymark_refresh_error ); ?></p>
                <?php endif; ?>
                <a href="<?php echo esc_url( $kymark_refresh_url ); ?>" class="button button-secondary">
                    🔄 Rafraîchir les données Kymark
                </a>
                <p class="description">Recharge les zones tarifaires, les routes A→B, les véhicules, les tarifs horaires/forfaits et les règles de majoration (surge) depuis l'API Kymark. Coût : 6 crédits GET (1 par ressource). Cache valable 6 h — les visiteurs du site ne consomment aucun crédit.</p>
            </td>
        </tr>
        <tr class="etb-dispatcher-row kymark-row">
            <th scope="row">Tarifs horaires &amp; forfaits Kymark</th>
            <td>
                <label>
                    <input type="checkbox" name="etb_general_settings[kymark_hourly_pricing_enabled]" value="1" <?php checked( $hourly_pricing_enabled ); ?>>
                    Utiliser Kymark comme source de vérité pour la mise à disposition à l'heure
                </label>
                <p class="description">Activé par défaut : les tarifs horaires, durées minimales, pas et forfaits proviennent de Kymark (<code>/pricing_group_rates</code>). Décochez pour revenir aux tarifs WordPress (secours / rollback immédiat).</p>
            </td>
        </tr>
        <tr class="etb-dispatcher-row kymark-row">
            <th scope="row">Clé API Kymark</th>
            <td>
                <input type="password" name="etb_general_settings[kymark_api_token]" value="<?php echo esc_attr( $options['kymark_api_token'] ?? '' ); ?>" class="regular-text" placeholder="Clé API Kymark...">
                <p class="description">À récupérer dans le dashboard admin Kymark. Envoyée dans l'en-tête X-API-Key.</p>
            </td>
        </tr>
        <tr class="etb-dispatcher-row kymark-row">
            <th scope="row">Company ID Kymark</th>
            <td>
                <input type="text" name="etb_general_settings[kymark_company_id]" value="<?php echo esc_attr( $options['kymark_company_id'] ?? '' ); ?>" class="regular-text" placeholder="Company ID Kymark...">
                <p class="description">ID de votre entreprise Kymark (ex: 18ec7eff-69b6-4aee-89ff-65b79dbddec6). Utilisé pour rattacher les frais de siège bébé/rehausseur au bon compte. Si laissé vide, le champ company_id des frais sera envoyé vide.</p>
            </td>
        </tr>
        <tr class="etb-dispatcher-row kymark-row">
            <th scope="row">Client par défaut Kymark</th>
            <td>
                <input type="text" name="etb_general_settings[kymark_client_id]" value="<?php echo esc_attr( $options['kymark_client_id'] ?? '' ); ?>" class="regular-text" placeholder="Optionnel">
                <p class="description">ID du client par défaut dans Kymark (laissé vide = détection automatique).</p>
            </td>
        </tr>
        <tr class="etb-dispatcher-row kymark-row">
            <th scope="row">Type de réservation Kymark</th>
            <td>
                <input type="text" name="etb_general_settings[kymark_booking_type_id]" value="<?php echo esc_attr( $options['kymark_booking_type_id'] ?? '' ); ?>" class="regular-text" placeholder="ID du type de résa">
                <p class="description">Type utilisé pour les trajets standards (à adapter selon le dashboard Kymark).</p>
            </td>
        </tr>
        <tr class="etb-dispatcher-row kymark-row">
            <th scope="row">Statut initial Kymark</th>
            <td>
                <input type="text" name="etb_general_settings[kymark_booking_status_id]" value="<?php echo esc_attr( $options['kymark_booking_status_id'] ?? '' ); ?>" class="regular-text" placeholder="ID du statut initial">
                <p class="description">Statut attribué à une nouvelle réservation envoyée à Kymark.</p>
            </td>
        </tr>
        <tr class="etb-dispatcher-row kymark-row">
            <th scope="row">Mode simulation (développement)</th>
            <td>
                <label>
                    <input type="checkbox" name="etb_general_settings[kymark_simulate]" value="1" <?php checked( ! empty( $options['kymark_simulate'] ) && '1' === $options['kymark_simulate'] ); ?>>
                    Activer la simulation (aucune requête HTTP vers Kymark)
                </label>
                <p class="description">À cocher tant que les vrais endpoints Kymark ne sont pas validés en production.</p>
            </td>
        </tr>
        <?php
    }

    /**
     * Transmet une réservation WordPress vers Kymark
     *
     * @param int   $booking_id ID de la réservation WordPress
     * @param array $data       Données de réservation (vehicles, pricing, passenger, etc.)
     * @return bool
     */
    public static function send_booking( $booking_id, $data ) {
        $settings = get_option( 'etb_general_settings', array() );

        // 1. Contrôle d'activation
        $is_active = ( ! empty( $settings['active_dispatcher'] ) && 'kymark' === $settings['active_dispatcher'] );
        if ( ! $is_active ) {
            update_post_meta( $booking_id, '_etb_kymark_status', 'failed' );
            update_post_meta( $booking_id, '_etb_kymark_error', 'Kymark n\'est pas sélectionné comme application active.' );
            return false;
        }

        $api_token = $settings['kymark_api_token'] ?? '';
        $simulate  = ( ! empty( $settings['kymark_simulate'] ) && '1' === $settings['kymark_simulate'] ) || self::is_simulate();
        $currency_symbol = ! empty( $settings['currency'] ) ? sanitize_text_field( $settings['currency'] ) : '€';

        if ( empty( $api_token ) && ! $simulate ) {
            update_post_meta( $booking_id, '_etb_kymark_status', 'failed' );
            update_post_meta( $booking_id, '_etb_kymark_error', 'Clé API Kymark manquante dans les réglages.' );
            return false;
        }

        // 2. Mode simulation : succès factice pour développement
        if ( $simulate ) {
            $fake_id = 'KYM-' . wp_rand( 10000, 99999 );
            update_post_meta( $booking_id, '_etb_kymark_status', 'synced' );
            update_post_meta( $booking_id, '_etb_kymark_booking_id', $fake_id );
            update_post_meta( $booking_id, '_etb_kymark_uuid', $fake_id );
            delete_post_meta( $booking_id, '_etb_kymark_error' );
            return true;
        }

        // 4. Données de réservation (passager et éventuel booker)
        $explicit_first = trim( (string) ( $data['first_name'] ?? '' ) );
        $explicit_last  = trim( (string) ( $data['last_name'] ?? '' ) );
        $name_parts     = explode( ' ', trim( (string) ( $data['name'] ?? '' ) ), 2 );
        $first_name     = '' !== $explicit_first ? $explicit_first : ( ! empty( $name_parts[0] ) ? $name_parts[0] : 'Client' );
        $last_name      = '' !== $explicit_last ? $explicit_last : ( ! empty( $name_parts[1] ) ? trim( $name_parts[1] ) : '' );
        $rider_name     = trim( $first_name . ( '' !== $last_name ? ' ' . $last_name : '' ) );
        $rider_email    = ! empty( $data['email'] ) ? trim( (string) $data['email'] ) : '';
        $rider_phone    = ! empty( $data['phone'] ) ? trim( (string) $data['phone'] ) : '';

        // 👤 « Booking for someone else » : le booker devient le customer Kymark
        // et le passager est enregistré dans /v1/customer_passengers + /v1/trip_passengers.
        $booker_type       = trim( (string) ( $data['booker_type'] ?? '' ) );
        $booker_first_name = trim( (string) ( $data['booker_first_name'] ?? '' ) );
        $booker_last_name  = trim( (string) ( $data['booker_last_name'] ?? '' ) );
        $booker_name       = trim( (string) ( $data['booker_name'] ?? '' ) );
        if ( '' === $booker_name ) {
            $booker_name = trim( $booker_first_name . ' ' . $booker_last_name );
        }
        $booker_email = trim( (string) ( $data['booker_email'] ?? '' ) );
        $booker_phone = trim( (string) ( $data['booker_phone'] ?? '' ) );

        $has_booker = ( 'guest' === $booker_type && ( '' !== $booker_email || '' !== $booker_name ) );

        $total_passengers = intval( $data['adults'] ?? 0 ) + intval( $data['children'] ?? 0 );
        if ( $total_passengers <= 0 ) {
            $total_passengers = 1;
        }

        $tip_amount_val = ! empty( $data['tip_amount'] ) ? floatval( $data['tip_amount'] ) : 0.0;
        if ( isset( $data['pricing']['base_fare'] ) && '' !== $data['pricing']['base_fare'] ) {
            $base_ride_price = floatval( $data['pricing']['base_fare'] );
        } else {
            $grand_val = floatval( $data['pricing']['grand_total'] ?? 0.0 );
            $base_ride_price = ( $tip_amount_val > 0 && $grand_val > $tip_amount_val ) ? ( $grand_val - $tip_amount_val ) : $grand_val;
        }
        $grand_total = floatval( $data['pricing']['grand_total'] ?? 0.0 );

        // 5. Notes opérationnelles (comme LimoExpress : tout le terrain, zéro finance)
        $notes = ! empty( $data['client_note'] ) ? trim( $data['client_note'] ) : '';
        if ( ! empty( $data['waiting_board_text'] ) ) {
            $notes .= "\n🪧 PANCARTE : " . trim( $data['waiting_board_text'] );
        }
        if ( ! empty( $data['flight_number'] ) ) {
            $notes .= "\n✈️ VOL : " . trim( $data['flight_number'] );
        }
        if ( ! empty( $data['cost_center'] ) ) {
            $notes .= "\n🏢 RÉF : " . trim( $data['cost_center'] );
        }

        // 👶 Sièges bébé / rehausseurs
        $baby_seat_count   = absint( $data['baby_seat_count'] ?? 0 );
        $booster_seat_count = absint( $data['booster_seat_count'] ?? 0 );
        if ( $baby_seat_count > 0 || $booster_seat_count > 0 ) {
            $seats_parts = array();
            if ( $baby_seat_count > 0 ) {
                $seats_parts[] = $baby_seat_count . ' siège(s) bébé';
            }
            if ( $booster_seat_count > 0 ) {
                $seats_parts[] = $booster_seat_count . ' rehausseur(s)';
            }
            $notes .= "\n👶 SIÈGES BÉBÉ : " . implode( ', ', $seats_parts );
        }

        // 🎁 Extras / options sélectionnés (transmis dans les notes opérationnelles)
        $extra_fees = (array) ( $data['extra_fees'] ?? array() );
        if ( ! empty( $extra_fees ) ) {
            $extra_lines = array();
            foreach ( $extra_fees as $fee ) {
                if ( ! empty( $fee['active'] ) && ! empty( $fee['category'] ) ) {
                    $amount = isset( $fee['amount'] ) ? floatval( $fee['amount'] ) : 0;
                    $extra_lines[] = sprintf( '%s : %s %s', ucfirst( sanitize_text_field( $fee['category'] ) ), number_format( $amount, 2 ), $currency_symbol );
                }
            }
            if ( ! empty( $extra_lines ) ) {
                $notes .= "\n🎁 EXTRAS : " . implode( ', ', $extra_lines );
            }
        }

        // Facturation (Société / Adresse) si renseignée
        $billing_parts = array();
        if ( ! empty( $data['billing_company'] ) ) {
            $billing_parts[] = trim( $data['billing_company'] );
        }
        if ( ! empty( $data['billing_address'] ) ) {
            $billing_parts[] = trim( $data['billing_address'] );
        }
        if ( ! empty( $billing_parts ) ) {
            $notes .= "\n🧾 BILLING : " . implode( ' | ', $billing_parts );
        }

        // 6. Résolution véhicule WP → véhicule Kymark (type de course)
        $vehicle_type        = '';
        $kymark_vehicle_uuid = '';
        $wp_vehicle_ids      = array_keys( (array) ( $data['vehicles'] ?? array() ) );
        $wp_vehicle_id       = ! empty( $wp_vehicle_ids[0] ) ? absint( $wp_vehicle_ids[0] ) : 0;
        if ( $wp_vehicle_id ) {
            $kymark_vehicle_uuid = trim( get_post_meta( $wp_vehicle_id, '_etb_kymark_vehicle_id', true ) );
        }
        if ( ! empty( $kymark_vehicle_uuid ) ) {
            $kymark_vehicles = self::get_vehicles();
            if ( ! is_wp_error( $kymark_vehicles ) ) {
                foreach ( $kymark_vehicles as $kv ) {
                    if ( ( $kv['id'] ?? '' ) === $kymark_vehicle_uuid ) {
                        $vehicle_type = (string) ( $kv['type'] ?? '' );
                        break;
                    }
                }
            }
        }

        // 7. Date/heure de pickup au format ISO 8601 (timezone du site)
        $pickup_date_raw = trim( (string) ( $data['date'] ?? '' ) );
        $pickup_time_raw = trim( (string) ( $data['time'] ?? '' ) );
        $pickup_iso      = '';
        if ( $pickup_date_raw ) {
            $tz = self::get_plugin_timezone();
            if ( $pickup_time_raw && preg_match( '/^\d{1,2}:\d{2}/', $pickup_time_raw ) ) {
                $pickup_dt = DateTime::createFromFormat( 'Y-m-d H:i', $pickup_date_raw . ' ' . substr( $pickup_time_raw, 0, 5 ), $tz );
            } else {
                $pickup_dt = DateTime::createFromFormat( 'Y-m-d', $pickup_date_raw, $tz );
            }
            if ( $pickup_dt ) {
                $pickup_iso = $pickup_dt->format( 'c' );
            }
        }

        $pickup_address  = trim( (string) ( $data['pickup_address'] ?? '' ) );
        $dropoff_address = trim( (string) ( $data['dropoff_info'] ?? '' ) );

        if ( empty( $pickup_iso ) || empty( $pickup_address ) || empty( $dropoff_address ) ) {
            update_post_meta( $booking_id, '_etb_kymark_status', 'failed' );
            update_post_meta( $booking_id, '_etb_kymark_error', 'Données de course incomplètes pour Kymark (adresse ou date/heure).' );
            return false;
        }

        $is_paid = ! empty( $data['paid'] ) || ! empty( $data['payment_intent_id'] );

        // Détection du type de demande (sans toucher au flux Booking standard)
        $is_urgent_booking = ! empty( $data['is_urgent_booking'] );
        $is_upon_request   = ! empty( $data['is_upon_request'] );
        $is_custom_quote   = ! empty( $data['is_custom_quote'] );
        $is_submit_request = ! empty( $data['is_submit_request'] );
        $is_standard       = ! $is_urgent_booking && ! $is_upon_request && ! $is_custom_quote && ! $is_submit_request;

        // 8. ÉTAPE 1 — Création de la course : POST /v1/trips
        //    Le 'price' inclut uniquement le tarif de transport (base_fare).
        //    Les sièges bébé / rehausseurs sont envoyés séparément via
        //    POST /v1/trip_fees_discounts pour éviter le double comptage.
        //    Le tip est envoyé séparément via 'gratuity'. Le total client reste
        //    dans le shuttle_booking (total_price).
        //    Le flux Booking standard est inchangé (status confirmed). Les autres types
        //    (urgent / upon request / custom quote) sont envoyés en statut pending ou quote
        //    sans paiement immédiat.
        $trip_payload = array(
            'pickup_address'          => $pickup_address,
            'dropoff_address'         => $dropoff_address,
            'pickup_date'             => $pickup_iso,
            'passenger_count'         => $total_passengers,
            'price'                   => (float) round( (float) ( $data['pricing']['base_fare'] ?? $grand_total ), 2 ),
            'status'                  => $is_standard ? 'confirmed' : 'quote',
            'payment_status'          => $is_standard ? ( $is_paid ? 'paid' : 'unpaid' ) : 'unpaid',
            'pricing_model'           => 'flat_rate',
            'quiet_customer_messages' => false,
            'notes'                   => '',
        );
        if ( ! empty( $data['occasion'] ) ) {
            $trip_payload['occasion'] = sanitize_text_field( $data['occasion'] );
        }
        if ( ! empty( $vehicle_type ) ) {
            $trip_payload['vehicle_type'] = $vehicle_type;
        }
        // Assignation du véhicule de flotte Kymark (bloc « Vehicle » du trip dans le
        // dashboard). Champ writable confirmé dans la doc POST /v1/trips : « ID of an
        // existing record in /v1/vehicles ». Sans lui, le trip reste « No vehicle yet ».
        if ( ! empty( $kymark_vehicle_uuid ) ) {
            $trip_payload['vehicle_id'] = $kymark_vehicle_uuid;
        }

        // 💰 Pourboire transmis à Kymark (champ gratuity sur /v1/trips)
        $tip_amount_val = ! empty( $data['tip_amount'] ) ? floatval( $data['tip_amount'] ) : 0.0;
        if ( $tip_amount_val > 0 ) {
            $trip_payload['gratuity'] = (float) round( $tip_amount_val, 2 );
        }

        // Paiement réservé (pas de paiement immédiat) pour les types non standards
        if ( ! $is_standard ) {
            $trip_payload['shuttle_payment_mode'] = 'reserve';
        }

        // trip_type = Mode de trajet • Type de demande
        // Mode : 'transfer' -> 'One Way', 'hourly' -> 'By the hour'
        // Type : Standard, Urgent (Needs Confirmation), Upon Request, Custom Quote
        $trip_mode      = isset( $data['trip_mode'] ) ? $data['trip_mode'] : 'transfer';
        $mode_label     = ( 'hourly' === $trip_mode ) ? 'By the hour' : 'One Way';
        $type_label     = '';
        if ( $is_urgent_booking ) {
            $type_label = 'Urgent (Needs Confirmation)';
        } elseif ( $is_submit_request ) {
            $type_label = 'Request';
        } elseif ( $is_custom_quote ) {
            $type_label = 'Custom Quote';
        } elseif ( $is_upon_request ) {
            $type_label = 'Upon Request';
        } else {
            $type_label = 'Standard';
        }
        $trip_payload['trip_type'] = $mode_label . ' • ' . $type_label;

        // 8bis. Customer Kymark rattaché au trip.
        // - Mode standard : le passager est le customer (comportement inchangé).
        // - « Booking for someone else » : le booker devient le customer (avec la
        //   facturation), et le passager est lié séparément via /v1/customer_passengers
        //   et /v1/trip_passengers (étape 8bis-2).
        if ( $has_booker ) {
            $customer_data = array(
                'name'            => $booker_name,
                'first_name'      => $booker_first_name,
                'last_name'       => $booker_last_name,
                'email'           => $booker_email,
                'phone'           => $booker_phone,
                'billing_company' => $data['billing_company'] ?? '',
                'billing_address' => $data['billing_address'] ?? '',
            );
            $trip_payload['communication_contact'] = 'customer';
        } else {
            $customer_data = array(
                'name'            => $rider_name,
                'first_name'      => $first_name,
                'last_name'       => $last_name,
                'email'           => $rider_email,
                'phone'           => $rider_phone,
                'billing_company' => $data['billing_company'] ?? '',
                'billing_address' => $data['billing_address'] ?? '',
            );
        }

        $customer_record_id = self::get_or_create_customer( $customer_data, $settings );
        if ( ! empty( $customer_record_id ) ) {
            $trip_payload['customer_record_id'] = $customer_record_id;
            update_post_meta( $booking_id, '_etb_kymark_customer_id', $customer_record_id );
            update_post_meta( $booking_id, '_etb_kymark_customer_role', $has_booker ? 'booker' : 'passenger' );
        }

        $trip_res = self::api_request( 'POST', '/trips', $trip_payload );
        if ( is_wp_error( $trip_res ) ) {
            update_post_meta( $booking_id, '_etb_kymark_status', 'failed' );
            update_post_meta( $booking_id, '_etb_kymark_error', 'Création du trip Kymark : ' . $trip_res->get_error_message() );
            return false;
        }

        $trip_uuid = (string) ( $trip_res['data']['id'] ?? '' );
        if ( empty( $trip_uuid ) ) {
            update_post_meta( $booking_id, '_etb_kymark_status', 'failed' );
            update_post_meta( $booking_id, '_etb_kymark_error', 'Trip Kymark créé mais sans ID retourné.' );
            return false;
        }
        update_post_meta( $booking_id, '_etb_kymark_trip_uuid', $trip_uuid );
        if ( ! empty( $trip_res['data']['trip_number'] ) ) {
            update_post_meta( $booking_id, '_etb_kymark_trip_number', (string) $trip_res['data']['trip_number'] );
        }

        // 8bis-2. Passager Kymark : en mode « Booking for someone else », le
        // passager est distinct du customer (le booker). On l'enregistre dans
        // /v1/customer_passengers (sous le customer du booker) puis on crée le
        // /v1/trip_passengers rattaché au trip (avec customer_passenger_id).
        if ( $has_booker ) {
            $customer_passenger_uuid = '';
            if ( ! empty( $customer_record_id ) ) {
                $customer_passenger_uuid = self::get_or_create_customer_passenger(
                    $customer_record_id,
                    array(
                        'full_name'  => $rider_name,
                        'first_name' => $first_name,
                        'last_name'  => $last_name,
                        'email'      => $rider_email,
                        'phone'      => $rider_phone,
                    ),
                    $settings,
                    $booking_id
                );
                if ( '' !== $customer_passenger_uuid ) {
                    update_post_meta( $booking_id, '_etb_kymark_customer_passenger_id', $customer_passenger_uuid );
                }
            }

            $passenger_payload = array(
                'trip_id'    => $trip_uuid,
                'first_name' => $first_name,
            );
            if ( '' !== $last_name ) {
                $passenger_payload['last_name'] = $last_name;
            }
            if ( '' !== $rider_email ) {
                $passenger_payload['email'] = $rider_email;
            }
            if ( '' !== $rider_phone ) {
                $passenger_payload['phone']      = $rider_phone;
                $passenger_payload['phone_type'] = 'mobile';
            }
            if ( '' !== $customer_passenger_uuid ) {
                $passenger_payload['customer_passenger_id'] = $customer_passenger_uuid;
            } else {
                $passenger_payload['save_for_future'] = true;
            }

            $passenger_res = self::api_request( 'POST', '/trip_passengers', $passenger_payload );
            if ( is_wp_error( $passenger_res ) ) {
                update_post_meta( $booking_id, '_etb_kymark_passenger_error', $passenger_res->get_error_message() );
            } else {
                delete_post_meta( $booking_id, '_etb_kymark_passenger_error' );
                $passenger_data = $passenger_res['data'] ?? $passenger_res;
                if ( isset( $passenger_data[0] ) && is_array( $passenger_data[0] ) ) {
                    $passenger_data = $passenger_data[0];
                }
                $passenger_uuid = (string) ( $passenger_data['id'] ?? '' );
                if ( '' !== $passenger_uuid ) {
                    update_post_meta( $booking_id, '_etb_kymark_passenger_id', $passenger_uuid );
                }
            }
        }

        // Détection direction vol : pickup à aéroport = arrival, dropoff à aéroport = departure
        $is_pickup_airport  = (bool) preg_match( '/\b(airport|aeroport|aéroport|terminal|cdg|nce|ory|jfk|heathrow|gatwick)\b/i', $pickup_address );
        $is_dropoff_airport = (bool) preg_match( '/\b(airport|aeroport|aéroport|terminal|cdg|nce|ory|jfk|heathrow|gatwick)\b/i', $dropoff_address );
        if ( $is_dropoff_airport && ! $is_pickup_airport ) {
            $flight_direction     = 'departure';
            $effective_flight     = trim( $data['flight_number_dropoff'] ?? '' );
        } else {
            $flight_direction     = 'arrival';
            $effective_flight     = trim( $data['flight_number'] ?? '' );
        }

        // 8ter. ÉTAPE 2bis — Segment de trajet : POST /v1/trip_segments
        // Conforme doc API Kymark : /v1/trip_segments n'accepte PAS de champ adresse
        // (pickup_address/dropoff_address vivent sur le trip parent /v1/trips).
        // Le segment ne porte que : trip_id (requis), dates, vol, bagages, sort_order.
        $segment_payload = array(
            'trip_id'      => $trip_uuid,
            'pickup_date'  => $pickup_iso,
            'sort_order'   => 1,
        );
        if ( ! empty( $effective_flight ) ) {
            $segment_payload['flight_number'] = $effective_flight;
        }
        $large_bags  = absint( $data['checked_luggage'] ?? 0 );
        $medium_bags = absint( $data['medium_luggage'] ?? 0 );
        $small_bags  = absint( $data['cabin_bags'] ?? 0 );
        // Toujours envoyer les 3 compteurs (même 0) car Kymark applique un défaut DB à 1 si omis.
        $segment_payload['large_bags']  = $large_bags;
        $segment_payload['medium_bags'] = $medium_bags;
        $segment_payload['small_bags']  = $small_bags;
        $seg_res = self::api_request( 'POST', '/trip_segments', $segment_payload );
        if ( is_wp_error( $seg_res ) ) {
            // Non bloquant : le trip est déjà créé, le shuttle_booking suit.
            update_post_meta( $booking_id, '_etb_kymark_segment_error', $seg_res->get_error_message() );
        } else {
            delete_post_meta( $booking_id, '_etb_kymark_segment_error' );
            $seg_id = (string) ( $seg_res['data']['id'] ?? $seg_res['id'] ?? '' );
            if ( ! empty( $seg_id ) ) {
                update_post_meta( $booking_id, '_etb_kymark_segment_id', $seg_id );

                // 8quater. ÉTAPE 2ter — Adresses du segment : POST /trip_segment_addresses
                // Ressource séparée (pas sur /v1/trip_segments) pour attacher pickup/dropoff au segment.
                $segment_addresses = array(
                    array(
                        'segment_id'  => $seg_id,
                        'address'     => $pickup_address,
                        'address_type'=> 'pickup',
                        'sort_order'  => 0,
                    ),
                    array(
                        'segment_id'  => $seg_id,
                        'address'     => $dropoff_address,
                        'address_type'=> 'dropoff',
                        'sort_order'  => 1,
                    ),
                );
                foreach ( $segment_addresses as $addr_payload ) {
                    $addr_res = self::api_request( 'POST', '/trip_segment_addresses', $addr_payload );
                    if ( is_wp_error( $addr_res ) ) {
                        // Non bloquant : le segment existe, l'adresse peut être ajoutée plus tard.
                        update_post_meta( $booking_id, '_etb_kymark_segment_address_error', $addr_res->get_error_message() );
                    } else {
                        delete_post_meta( $booking_id, '_etb_kymark_segment_address_error' );
                    }
                }

                // 8cinq. ÉTAPE 3 — Lien vol vers le segment : POST /v1/trip_flight_links
                // Lie le numéro de vol au segment S1 pour suivi temps réel dans Kymark
                // (ex: AF 7306 affiché dans l'itinéraire du segment).
                // flight_number + flight_date sont transmis pour que Kymark puisse
                // requêter aerodatabox et peupler tracked_flights.raw (horaires, terminal, statut…).
                if ( ! empty( $effective_flight ) ) {
                    $flight_date = '';
                    if ( ! empty( $pickup_iso ) ) {
                        $flight_date = substr( $pickup_iso, 0, 10 );
                    }
                    $flight_link_payload = array(
                        'trip_id'      => $trip_uuid,
                        'segment_id'   => $seg_id,
                        'direction'    => $flight_direction,
                        'flight_number'=> trim( $effective_flight ),
                        'flight_date'  => $flight_date,
                    );
                    $flight_res = self::api_request( 'POST', '/trip_flight_links', $flight_link_payload );
                    if ( is_wp_error( $flight_res ) ) {
                        // Non bloquant : le segment et les adresses sont déjà créés.
                        update_post_meta( $booking_id, '_etb_kymark_flight_link_error', $flight_res->get_error_message() );
                    } else {
                        delete_post_meta( $booking_id, '_etb_kymark_flight_link_error' );
                    }
                }
            }
        }

        // 9. ÉTAPE 2 — Réservation des sièges rattachée au trip : POST /v1/shuttle_bookings
        //    Champs validés : trip_id, rider_*, seat_*, total_price obligatoires
        //    Le flux Booking standard est inchangé (status confirmed). Les autres types
        //    sont en statut pending, validation manuelle côté Kymark.
        $payload = array(
            'trip_id'        => $trip_uuid,
            'rider_name'     => $rider_name,
            'rider_email'    => $rider_email,
            'rider_phone'    => $rider_phone,
            'seat_count'     => $total_passengers,
            'seat_price'     => (float) round( $base_ride_price, 2 ),
            'total_price'    => (float) round( $grand_total, 2 ),
            'status'         => 'confirmed',
            'payment_status' => $is_standard ? ( $is_paid ? 'paid' : 'pending' ) : 'pending',
            'notes'          => '',
        );
        if ( ! empty( $data['payment_intent_id'] ) ) {
            $payload['stripe_payment_intent_id'] = (string) $data['payment_intent_id'];
            $payload['stripe_charge_id']         = (string) $data['payment_intent_id'];
        }

        $res = self::api_request( 'POST', '/shuttle_bookings', $payload );
        if ( is_wp_error( $res ) ) {
            update_post_meta( $booking_id, '_etb_kymark_status', 'failed' );
            update_post_meta( $booking_id, '_etb_kymark_error', 'Réservation Kymark : ' . $res->get_error_message() );
            return false;
        }

        $kymark_id = (string) ( $res['data']['id'] ?? '' );
        update_post_meta( $booking_id, '_etb_kymark_status', 'synced' );
        update_post_meta( $booking_id, '_etb_kymark_booking_id', ! empty( $kymark_id ) ? $kymark_id : 'KYM-' . $booking_id );
        if ( ! empty( $kymark_id ) ) {
            update_post_meta( $booking_id, '_etb_kymark_uuid', $kymark_id );
        }

        // 👶 Sièges bébé / rehausseurs — frais structurés sur le shuttle_booking Kymark (point 7)
        $baby_seat_count   = absint( $data['baby_seat_count'] ?? 0 );
        $booster_seat_count = absint( $data['booster_seat_count'] ?? 0 );
        if ( ( $baby_seat_count > 0 || $booster_seat_count > 0 ) && ! empty( $kymark_id ) ) {
            // Règles de gratuité du plugin (identiques à class-etb-ajax.php ligne 736)
            // 1er bébé gratuit, 2 premiers boosters gratuits, prix unitaire 50 €
            $paid_baby    = max( 0, $baby_seat_count - 1 );
            $paid_booster = max( 0, $booster_seat_count - 2 );
            $price_per_seat = 50.0;

            $stack = 0;
            $seat_types = array(
                'baby'     => array(
                    'paid_count' => $paid_baby,
                    'free_count' => max( 0, $baby_seat_count - $paid_baby ),
                    'label'      => 'Child seat: Rear-facing seat',
                ),
                'booster'  => array(
                    'paid_count' => $paid_booster,
                    'free_count' => max( 0, $booster_seat_count - $paid_booster ),
                    'label'      => 'Child seat: Booster seat',
                ),
            );

            foreach ( $seat_types as $type => $info ) {
                // Un POST par ligne de frais (l'API n'accepte pas les tableaux)
                // booking_id = ID du trip (/v1/trips), endpoint sur API_BASE
                // On envoie toujours :
                // - une ligne pour les sièges payants (value = 50 €, quantity = nb payants)
                // - une ligne pour les sièges gratuits (value = 0 €, quantity = nb gratuits)
                // afin que la quantité des gratuits soit visible dans Kymark.

                // Ligne sièges payants
                if ( $info['paid_count'] > 0 ) {
                    $fee_payload = array(
                        'booking_id'     => $trip_uuid,
                        'fee_discount_id'=> null,
                        'source'         => 'one_off_fee',
                        'label'          => $info['label'],
                        'applied_value'  => 0,
                        'stack_order'    => $stack++,
                        'base_mode'      => 'flat',
                        'base_item_ids'  => array(),
                        'value'          => (float) $price_per_seat,
                        'value_type'     => 'fixed',
                        'quantity'       => absint( $info['paid_count'] ),
                        'gst_free'       => false,
                    );
                    $fee_res = self::api_request( 'POST', '/trip_fees_discounts', $fee_payload );
                    if ( is_wp_error( $fee_res ) ) {
                        $err_msg = $fee_res->get_error_message();
                        update_post_meta( $booking_id, '_etb_kymark_fees_error', $err_msg );
                        update_post_meta( $booking_id, '_etb_kymark_fees_response', json_encode( array( 'error' => $err_msg, 'payload' => $fee_payload ) ) );
                    } else {
                        delete_post_meta( $booking_id, '_etb_kymark_fees_error' );
                        update_post_meta( $booking_id, '_etb_kymark_fees_response', json_encode( array( 'success' => true, 'response' => $fee_res, 'payload' => $fee_payload ) ) );
                    }
                }

                // Ligne sièges gratuits (value = 0 pour afficher la quantité)
                if ( $info['free_count'] > 0 ) {
                    $fee_payload = array(
                        'booking_id'     => $trip_uuid,
                        'fee_discount_id'=> null,
                        'source'         => 'one_off_fee',
                        'label'          => $info['label'],
                        'applied_value'  => 0,
                        'stack_order'    => $stack++,
                        'base_mode'      => 'flat',
                        'base_item_ids'  => array(),
                        'value'          => 0.0,
                        'value_type'     => 'fixed',
                        'quantity'       => absint( $info['free_count'] ),
                        'gst_free'       => false,
                    );
                    $fee_res = self::api_request( 'POST', '/trip_fees_discounts', $fee_payload );
                    if ( is_wp_error( $fee_res ) ) {
                        $err_msg = $fee_res->get_error_message();
                        update_post_meta( $booking_id, '_etb_kymark_fees_error', $err_msg );
                        update_post_meta( $booking_id, '_etb_kymark_fees_response', json_encode( array( 'error' => $err_msg, 'payload' => $fee_payload ) ) );
                    } else {
                        delete_post_meta( $booking_id, '_etb_kymark_fees_error' );
                        update_post_meta( $booking_id, '_etb_kymark_fees_response', json_encode( array( 'success' => true, 'response' => $fee_res, 'payload' => $fee_payload ) ) );
                    }
                }
            }
        }

        // 📝 ÉTAPE 4 — Notes structurées vers Kymark : POST /v1/trip_comments
        // Deux blocs distincts : Internal Notes et Booking Form Notes
        $internal_parts = array();
        if ( ! empty( $data['waiting_board_text'] ) ) {
            $internal_parts[] = '🪧 PANCARTE : ' . trim( $data['waiting_board_text'] );
        }
        if ( ! empty( $data['flight_number'] ) ) {
            $internal_parts[] = '✈️ VOL : ' . trim( $data['flight_number'] );
        }
        if ( $baby_seat_count > 0 || $booster_seat_count > 0 ) {
            $seats_parts = array();
            if ( $baby_seat_count > 0 ) {
                $seats_parts[] = $baby_seat_count . ' siège(s) bébé';
            }
            if ( $booster_seat_count > 0 ) {
                $seats_parts[] = $booster_seat_count . ' rehausseur(s)';
            }
            $internal_parts[] = '👶 SIÈGES BÉBÉ : ' . implode( ', ', $seats_parts );
        }
        $extra_parts = array();
        $child_seat_fee_trip = 0.0;
        $extra_fees_trip = (array) ( $data['extra_fees'] ?? array() );
        foreach ( $extra_fees_trip as $fee ) {
            if ( ! empty( $fee['active'] ) && ! empty( $fee['category'] ) && 'child_seat_fee' === $fee['category'] ) {
                $child_seat_fee_trip = floatval( $fee['amount'] ?? 0 );
            }
        }
        if ( $child_seat_fee_trip > 0 ) {
            $extra_parts[] = 'Child_seat_fee : ' . number_format( $child_seat_fee_trip, 2 ) . ' €';
        }
        $tip_amount_val = ! empty( $data['tip_amount'] ) ? floatval( $data['tip_amount'] ) : 0.0;
        if ( $tip_amount_val > 0 ) {
            $extra_parts[] = 'Gratuity_amount : ' . number_format( $tip_amount_val, 2 ) . ' €';
        }
        if ( ! empty( $extra_parts ) ) {
            $internal_parts[] = '🎁 EXTRAS : ' . implode( ', ', $extra_parts );
        }
        $internal_content = implode( "\n", $internal_parts );

        $booking_form_parts = array();
        if ( ! empty( $data['client_note'] ) ) {
            $booking_form_parts[] = trim( $data['client_note'] );
        }
        $booking_form_content = implode( "\n", $booking_form_parts );

        // Envoi note Internal
        if ( ! empty( $internal_content ) ) {
            $comment_res = self::api_request( 'POST', '/trip_comments', array(
                'trip_id' => $trip_uuid,
                'kind'    => 'internal',
                'body'    => $internal_content,
            ) );
            if ( is_wp_error( $comment_res ) ) {
                update_post_meta( $booking_id, '_etb_kymark_comment_internal_error', $comment_res->get_error_message() );
            } else {
                delete_post_meta( $booking_id, '_etb_kymark_comment_internal_error' );
            }
        }

        // Envoi note Booking Form
        if ( ! empty( $booking_form_content ) ) {
            $comment_res = self::api_request( 'POST', '/trip_comments', array(
                'trip_id' => $trip_uuid,
                'kind'    => 'booking_form',
                'body'    => $booking_form_content,
            ) );
            if ( is_wp_error( $comment_res ) ) {
                update_post_meta( $booking_id, '_etb_kymark_comment_booking_form_error', $comment_res->get_error_message() );
            } else {
                delete_post_meta( $booking_id, '_etb_kymark_comment_booking_form_error' );
            }
        }

        delete_post_meta( $booking_id, '_etb_kymark_error' );
        return true;
    }

    /**
     * Requête GET / POST / PATCH sur l'API Kymark.
     *
     * @param string      $method   'GET', 'POST' ou 'PATCH'
     * @param string      $path     Chemin après la base (ex: '/trips')
     * @param array       $payload  Body JSON (ignoré en GET)
     * @param string|null $base_url Base URL optionnelle
     * @return array|WP_Error Body décodé ou erreur (message d'API Kymark inclus)
     */
    private static function api_request( $method, $path, $payload = array(), $base_url = null ) {
        $settings = get_option( 'etb_general_settings', array() );
        $token    = $settings['kymark_api_token'] ?? '';
        if ( empty( $token ) ) {
            return new WP_Error( 'etb_kymark_no_token', 'Clé API Kymark manquante dans les réglages.' );
        }

        $base   = $base_url ?? self::API_BASE;
        $method = strtoupper( (string) $method );

        if ( 'GET' === $method ) {
            $response = wp_remote_get( $base . $path, array(
                'headers' => array(
                    'Accept'    => 'application/json',
                    'X-API-Key' => $token,
                ),
                'timeout' => 15,
            ) );
        } else {
            $args = array(
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                    'X-API-Key'    => $token,
                ),
                'body'    => wp_json_encode( $payload ),
                'timeout' => 15,
            );

            if ( 'PATCH' === $method ) {
                $response = wp_remote_request( $base . $path, array_merge( $args, array( 'method' => 'PATCH' ) ) );
            } else {
                $response = wp_remote_post( $base . $path, $args );
            }
        }

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code( $response );
        $raw_body    = wp_remote_retrieve_body( $response );
        $body        = json_decode( $raw_body, true );

        if ( $status_code < 200 || $status_code >= 300 ) {
            $err_details = '';
            if ( ! empty( $body['error'] ) ) {
                $err_details = $body['error'];
            } elseif ( ! empty( $body['message'] ) ) {
                $err_details = $body['message'];
            } elseif ( ! empty( $body['fields'] ) && is_array( $body['fields'] ) ) {
                $parts = array();
                foreach ( $body['fields'] as $f ) {
                    $parts[] = ( $f['field'] ?? '' ) . ': ' . ( $f['message'] ?? '' );
                }
                $err_details = implode( '; ', $parts );
            } else {
                $err_details = substr( strip_tags( $raw_body ), 0, 200 );
            }
            return new WP_Error( 'etb_kymark_api', 'HTTP ' . $status_code . ( $err_details ? ' : ' . $err_details : '' ) );
        }

        return is_array( $body ) ? $body : array();
    }

    /**
     * Après paiement Stripe : PATCH /v1/shuttle_bookings/{id}
     * payment_status 'paid' + status 'confirmed' + IDs Stripe.
     *
     * @param int    $booking_id      Réservation WordPress
     * @param string $stripe_intent_id PaymentIntent Stripe (optionnel)
     * @return array { success: bool, message: string }
     */
    public static function mark_booking_paid( $booking_id, $stripe_intent_id = '' ) {
        $booking_id = absint( $booking_id );
        if ( ! $booking_id ) {
            return array( 'success' => false, 'message' => 'Réservation WordPress invalide.' );
        }

        $settings = get_option( 'etb_general_settings', array() );
        $simulate = ( ! empty( $settings['kymark_simulate'] ) && '1' === $settings['kymark_simulate'] ) || self::is_simulate();

        // Devise explicite pour les trip_payments Kymark : sans ce champ, Kymark
        // applique son défaut base (USD), alors que le site facture en EUR.
        $kymark_currency_map = array( '€' => 'EUR', '$' => 'USD', '£' => 'GBP', 'CHF' => 'CHF' );
        $site_currency_sym   = ! empty( $settings['currency'] ) ? trim( (string) $settings['currency'] ) : '€';
        $kymark_currency     = $kymark_currency_map[ $site_currency_sym ] ?? 'EUR';

        if ( $simulate ) {
            update_post_meta( $booking_id, '_etb_kymark_payment_status', 'paid (simulation)' );
            return array( 'success' => true, 'message' => 'Mode simulation : paiement Kymark simulé.' );
        }

        $booking_uuid = get_post_meta( $booking_id, '_etb_kymark_uuid', true );
        if ( empty( $booking_uuid ) ) {
            update_post_meta( $booking_id, '_etb_kymark_error', 'Aucun ID shuttle_booking Kymark à mettre à jour.' );
            return array( 'success' => false, 'message' => 'Aucun ID Kymark enregistré pour cette réservation.' );
        }

        $payload = array(
            'payment_status' => 'paid',
            'status'         => 'confirmed',
        );
        if ( ! empty( $stripe_intent_id ) ) {
            $payload['stripe_payment_intent_id'] = (string) $stripe_intent_id;
            $payload['stripe_charge_id']         = (string) $stripe_intent_id;
        }

        $res = self::api_request( 'PATCH', '/shuttle_bookings/' . rawurlencode( $booking_uuid ), $payload );
        if ( is_wp_error( $res ) ) {
            update_post_meta( $booking_id, '_etb_kymark_status', 'failed' );
            update_post_meta( $booking_id, '_etb_kymark_error', 'Mise à jour paiement Kymark : ' . $res->get_error_message() );
            return array( 'success' => false, 'message' => $res->get_error_message() );
        }

        update_post_meta( $booking_id, '_etb_kymark_payment_status', 'paid' );
        delete_post_meta( $booking_id, '_etb_kymark_error' );

        $trip_uuid = get_post_meta( $booking_id, '_etb_kymark_trip_uuid', true );

        // 8bis. CRÉATION DU PAIEMENT DANS KYMARK (POST /v1/trip_payments)
        // C'est cet enregistrement qui alimente le bloc "Payments / Total Due"
        // du trip dans le dashboard Kymark. Le PATCH payment_status seul ne suffit pas.
        // Doc : amount + payment_source_name + trip_id requis.
        if ( ! empty( $trip_uuid ) ) {
            $payment_uuid = get_post_meta( $booking_id, '_etb_kymark_trip_payment_uuid', true );

            if ( ! empty( $payment_uuid ) ) {
                // Déjà créé (idempotence) — ne pas recréer pour éviter un doublon.
                delete_post_meta( $booking_id, '_etb_kymark_trip_payment_error' );
            } else {
                // Montant réellement payé par le client : total WP (inclut sièges bébé + tip + extras),
                // avec repli sur base + tip si le total n'est pas renseigné.
                $paid_amount = floatval( get_post_meta( $booking_id, '_etb_total_price', true ) );
                if ( $paid_amount <= 0 ) {
                    $paid_amount = floatval( get_post_meta( $booking_id, '_etb_base_price', true ) )
                        + floatval( get_post_meta( $booking_id, '_etb_tip_amount', true ) );
                }

                $payment_payload = array(
                    'amount'              => (float) round( $paid_amount, 2 ),
                    'currency'            => $kymark_currency,
                    'payment_source_name' => 'Stripe',
                    'trip_id'             => (string) $trip_uuid,
                    'notes'               => 'Paiement en ligne via WordPress (Elite Transfer Booking)',
                );
                if ( ! empty( $stripe_intent_id ) ) {
                    $payment_payload['stripe_payment_intent_id'] = (string) $stripe_intent_id;
                    $payment_payload['stripe_charge_id']         = (string) $stripe_intent_id;
                }

                $payment_res = self::api_request( 'POST', '/trip_payments', $payment_payload );
                if ( is_wp_error( $payment_res ) ) {
                    // Non bloquant : les statuts (patchs ci-dessous) sont quand même poussés.
                    update_post_meta( $booking_id, '_etb_kymark_trip_payment_error', 'Création trip_payment Kymark : ' . $payment_res->get_error_message() );
                } else {
                    delete_post_meta( $booking_id, '_etb_kymark_trip_payment_error' );
                    $new_payment_uuid = '';
                    if ( is_array( $payment_res ) ) {
                        $new_payment_uuid = (string) ( $payment_res['data']['id'] ?? $payment_res['id'] ?? '' );
                    }
                    if ( ! empty( $new_payment_uuid ) ) {
                        update_post_meta( $booking_id, '_etb_kymark_trip_payment_uuid', $new_payment_uuid );
                    }
                    // Débogage : réponse brute de la création du paiement
                    update_post_meta( $booking_id, '_etb_kymark_trip_payment_response', wp_json_encode( $payment_res ) );
                }
            }
        }

        // 8ter. Marquer aussi le trip comme payé (PATCH /v1/trips/{id})
        // NOTE : stripe_payment_intent_id / stripe_charge_id ne sont PAS writable
        // sur /v1/trips (seulement sur /v1/shuttle_bookings et /v1/trip_payments).
        // On ne les garde que sur le shuttle_booking et le trip_payment.
        if ( ! empty( $trip_uuid ) ) {
            $trip_payload = array(
                'payment_status' => 'paid',
                'status'         => 'confirmed',
            );
            $trip_res = self::api_request( 'PATCH', '/trips/' . rawurlencode( $trip_uuid ), $trip_payload );
            if ( is_wp_error( $trip_res ) ) {
                update_post_meta( $booking_id, '_etb_kymark_trip_patch_error', $trip_res->get_error_message() );
            } else {
                delete_post_meta( $booking_id, '_etb_kymark_trip_patch_error' );
                // Débogage : stocker la réponse brute du PATCH trip
                update_post_meta( $booking_id, '_etb_kymark_trip_patch_response', wp_json_encode( $trip_res ) );
                update_post_meta( $booking_id, '_etb_kymark_trip_patch_code', '200' );
            }
        }

        return array( 'success' => true, 'message' => 'Paiement synchronisé vers Kymark.' );
    }

    /**
     * Référence client affichable pour une réservation : le numéro de trip Kymark
     * (ex: 1016) si dispo, sinon '' (l'appelant retombe sur sa référence par défaut).
     *
     * @param int $booking_id ID du dossier WP.
     * @return string Numéro de trip Kymark ou ''.
     */
    public static function get_display_ref( $booking_id ) {
        $number = get_post_meta( absint( $booking_id ), '_etb_kymark_trip_number', true );
        $number = trim( (string) $number );
        return ( '' !== $number ) ? $number : '';
    }

    /**
     * Récupère ou crée le client voyageur dans Kymark
     */
    public static function get_or_create_client( $data, $settings, $booking_id = 0 ) {
        $token      = $settings['kymark_api_token'] ?? '';
        $fallback_id = ! empty( $settings['kymark_client_id'] ) ? trim( $settings['kymark_client_id'] ) : '';

        if ( empty( $token ) && ! self::is_simulate() ) {
            return $fallback_id;
        }

        // Mémoire locale WordPress (anti-doublon)
        if ( $booking_id ) {
            $saved = get_post_meta( $booking_id, '_etb_kymark_client_id', true );
            if ( ! empty( $saved ) ) {
                return trim( $saved );
            }
        }

        // À ADAPTER : recherche / création client via l'API Kymark
        // Exemple : GET /v1/customers?search={email} puis POST /v1/customers si absent

        return $fallback_id;
    }

    /**
     * Recherche, met à jour (PATCH /v1/customers/{id}) ou crée (POST /v1/customers)
     * un customer Kymark avec ses coordonnées et informations de facturation.
     * Retourne l'ID du customer (ou '' si échec non bloquant).
     *
     * @param array $data     Données de réservation (name, email, phone, billing_company, billing_address)
     * @param array $settings Réglages WP (contient kymark_api_token)
     * @return string UUID du customer ou ''
     */
    public static function get_or_create_customer( $data, $settings ) {
        $token = $settings['kymark_api_token'] ?? '';
        $email = ! empty( $data['email'] ) ? trim( (string) $data['email'] ) : '';
        $name  = ! empty( $data['name'] ) ? trim( (string) $data['name'] ) : '';
        $phone = ! empty( $data['phone'] ) ? trim( (string) $data['phone'] ) : '';

        // Split name into first/last (priorité aux champs explicites si fournis)
        $first_name = ! empty( $data['first_name'] ) ? trim( (string) $data['first_name'] ) : '';
        $last_name  = ! empty( $data['last_name'] ) ? trim( (string) $data['last_name'] ) : '';
        if ( '' === $first_name && '' !== $name ) {
            $name_parts = explode( ' ', $name, 2 );
            $first_name = ! empty( $name_parts[0] ) ? $name_parts[0] : '';
            if ( '' === $last_name && ! empty( $name_parts[1] ) ) {
                $last_name = trim( $name_parts[1] );
            }
        }

        if ( empty( $token ) || ( '' === $email && '' === $first_name ) ) {
            return '';
        }
        if ( '' === $first_name ) {
            $first_name = 'Client';
        }

        $customer_payload = array(
            'first_name' => $first_name,
        );
        if ( '' !== $email ) {
            $customer_payload['email'] = $email;
        }
        if ( '' !== $last_name ) {
            $customer_payload['last_name'] = $last_name;
        }
        if ( '' !== $phone ) {
            $customer_payload['primary_phone'] = $phone;
        }
        if ( ! empty( $data['billing_company'] ) ) {
            $customer_payload['company'] = sanitize_text_field( (string) $data['billing_company'] );
        }
        if ( ! empty( $data['billing_address'] ) ) {
            $customer_payload['company_address'] = sanitize_text_field( (string) $data['billing_address'] );
        }

        // 1. Recherche par email (paramètre ?search= confirmé fonctionnel)
        if ( '' !== $email ) {
            $search = self::api_request( 'GET', '/customers?search=' . rawurlencode( $email ), array() );
            if ( ! is_wp_error( $search ) && ! empty( $search['data'] ) && is_array( $search['data'] ) ) {
                foreach ( $search['data'] as $c ) {
                    if ( ! empty( $c['email'] ) && 0 === strcasecmp( $c['email'], $email ) ) {
                        $existing_id = (string) ( $c['id'] ?? '' );
                        if ( ! empty( $existing_id ) ) {
                            // Mise à jour partielle PATCH /v1/customers/{id}
                            $patch_payload = $customer_payload;
                            unset( $patch_payload['email'] );
                            if ( ! empty( $patch_payload ) ) {
                                self::api_request( 'PATCH', '/customers/' . rawurlencode( $existing_id ), $patch_payload );
                            }
                            return $existing_id;
                        }
                    }
                }
            }
        }

        // 2. Création du customer (POST /v1/customers)
        $create = self::api_request( 'POST', '/customers', $customer_payload );
        if ( is_wp_error( $create ) ) {
            return '';
        }
        return (string) ( $create['data']['id'] ?? $create['id'] ?? '' );
    }

    /**
     * Recherche, met à jour ou crée un passager rattaché à un customer Kymark
     * (/v1/customer_passengers) afin de lier customer_passenger_id sur /v1/trip_passengers.
     *
     * @param string $customer_id    UUID du customer Kymark (le booker)
     * @param array  $passenger_data Coordonnées du passager (full_name, first_name, last_name, email, phone)
     * @param array  $settings       Réglages WP (contient kymark_api_token)
     * @param int    $booking_id     ID réservation WP optionnel (méta d'erreur non bloquante)
     * @return string UUID du customer_passenger ou ''
     */
    public static function get_or_create_customer_passenger( $customer_id, $passenger_data, $settings, $booking_id = 0 ) {
        $token       = $settings['kymark_api_token'] ?? '';
        $customer_id = trim( (string) $customer_id );
        $first_name  = trim( (string) ( $passenger_data['first_name'] ?? '' ) );
        $last_name   = trim( (string) ( $passenger_data['last_name'] ?? '' ) );
        $full_name   = trim( (string) ( $passenger_data['full_name'] ?? '' ) );
        if ( '' === $full_name ) {
            $full_name = trim( $first_name . ( '' !== $last_name ? ' ' . $last_name : '' ) );
        }
        $email = trim( (string) ( $passenger_data['email'] ?? '' ) );
        $phone = trim( (string) ( $passenger_data['phone'] ?? '' ) );

        if ( empty( $token ) || '' === $customer_id || '' === $full_name ) {
            return '';
        }

        $payload = array(
            'customer_id' => $customer_id,
            'full_name'   => $full_name,
        );
        if ( '' !== $first_name ) {
            $payload['first_name'] = $first_name;
        }
        if ( '' !== $last_name ) {
            $payload['last_name'] = $last_name;
        }
        if ( '' !== $email ) {
            $payload['email'] = $email;
        }
        if ( '' !== $phone ) {
            $payload['phone']      = $phone;
            $payload['phone_type'] = 'mobile';
        }

        $search_term = '' !== $email ? $email : $full_name;
        $search      = self::api_request( 'GET', '/customer_passengers?search=' . rawurlencode( $search_term ), array() );
        if ( ! is_wp_error( $search ) && ! empty( $search['data'] ) && is_array( $search['data'] ) ) {
            foreach ( $search['data'] as $cp ) {
                if ( (string) ( $cp['customer_id'] ?? '' ) !== $customer_id ) {
                    continue;
                }
                $email_match = ( '' !== $email && ! empty( $cp['email'] ) && 0 === strcasecmp( $cp['email'], $email ) );
                $name_match  = ( ! empty( $cp['full_name'] ) && 0 === strcasecmp( trim( (string) $cp['full_name'] ), $full_name ) );
                if ( $email_match || $name_match ) {
                    $existing_id = (string) ( $cp['id'] ?? '' );
                    if ( '' !== $existing_id ) {
                        $patch_payload = $payload;
                        unset( $patch_payload['customer_id'] );
                        if ( ! empty( $patch_payload ) ) {
                            self::api_request( 'PATCH', '/customer_passengers/' . rawurlencode( $existing_id ), $patch_payload );
                        }
                        if ( $booking_id ) {
                            delete_post_meta( $booking_id, '_etb_kymark_customer_passenger_error' );
                        }
                        return $existing_id;
                    }
                }
            }
        }

        $create = self::api_request( 'POST', '/customer_passengers', $payload );
        if ( is_wp_error( $create ) ) {
            if ( $booking_id ) {
                update_post_meta( $booking_id, '_etb_kymark_customer_passenger_error', $create->get_error_message() );
            }
            return '';
        }

        if ( $booking_id ) {
            delete_post_meta( $booking_id, '_etb_kymark_customer_passenger_error' );
        }
        $created_data = $create['data'] ?? $create;
        if ( isset( $created_data[0] ) && is_array( $created_data[0] ) ) {
            $created_data = $created_data[0];
        }
        return (string) ( $created_data['id'] ?? '' );
    }

    /**
     * Récupère le détail d'une réservation Kymark (prix, statut, confirmation)
     * À ADAPTER : endpoint GET /v1/shuttle_bookings/{id} à confirmer
     */
    public static function get_booking_details( $kymark_booking_id, $wp_booking_id = 0 ) {
        $result = array(
            'price'     => 0.0,
            'paid'      => false,
            'confirmed' => false,
            'reference' => '',
        );

        $settings = get_option( 'etb_general_settings', array() );
        $token    = $settings['kymark_api_token'] ?? '';
        if ( empty( $token ) && ! self::is_simulate() ) {
            return $result;
        }

        // À ADAPTER : appel GET sur l'API Kymark

        return $result;
    }

    /**
     * Listes de référence Kymark (clients, classes, types, statuts) — avec cache 1h
     * À ADAPTER selon les endpoints disponibles dans le dashboard Kymark.
     */
    public static function get_clients( $force_refresh = false ) {
        if ( ! $force_refresh ) {
            $cached = get_transient( self::CACHE_CLIENTS );
            if ( false !== $cached && is_array( $cached ) ) {
                return $cached;
            }
        }
        set_transient( self::CACHE_CLIENTS, array(), HOUR_IN_SECONDS );
        return array();
    }

    public static function get_vehicle_classes( $force_refresh = false ) {
        if ( ! $force_refresh ) {
            $cached = get_transient( self::CACHE_CLASSES );
            if ( false !== $cached && is_array( $cached ) ) {
                return $cached;
            }
        }
        set_transient( self::CACHE_CLASSES, array(), HOUR_IN_SECONDS );
        return array();
    }

    public static function get_booking_types( $force_refresh = false ) {
        if ( ! $force_refresh ) {
            $cached = get_transient( self::CACHE_TYPES );
            if ( false !== $cached && is_array( $cached ) ) {
                return $cached;
            }
        }
        set_transient( self::CACHE_TYPES, array(), HOUR_IN_SECONDS );
        return array();
    }

    public static function get_booking_statuses( $force_refresh = false ) {
        if ( ! $force_refresh ) {
            $cached = get_transient( self::CACHE_STATUSES );
            if ( false !== $cached && is_array( $cached ) ) {
                return $cached;
            }
        }
        set_transient( self::CACHE_STATUSES, array(), HOUR_IN_SECONDS );
        return array();
    }

    /* ════════════════════════════════════════════════════════════════════
     *  MODULE PRICING — tarifs de transfert A→B depuis l'API Kymark
     *
     *  Modèle de données Kymark (confirmé par l'API réelle) :
     *   - /v1/pricing_zones       : zones géographiques avec polygones (zone_data.polygon)
     *   - /v1/zone_pricing_routes : prix par (pricing_group_id, from_zone_id, to_zone_id)
     *   - /v1/vehicles            : véhicules, chacun lié à un pricing_group_id
     *
     *  Une adresse (lat/lng) → zone par point-dans-polygone → prix de la route
     *  pour le pricing group du véhicule. Aucun calcul local : les prix viennent
     *  exclusivement de Kymark, toujours synchronisés.
     * ════════════════════════════════════════════════════════════════════ */

    /**
     * Requête GET paginée sur une ressource Kymark (1 crédit par page).
     *
     * @param string $resource Ex: 'pricing_zones', 'zone_pricing_routes', 'vehicles'
     * @return array|WP_Error  Lignes brutes ou erreur
     */
    private static function api_list_all( $resource ) {
        $settings = get_option( 'etb_general_settings', array() );
        $token    = $settings['kymark_api_token'] ?? '';
        if ( empty( $token ) ) {
            return new WP_Error( 'etb_kymark_no_token', 'Clé API Kymark manquante dans les réglages.' );
        }

        $all  = array();
        $page = 1;
        do {
            $response = wp_remote_get( self::API_BASE . '/' . $resource . '?page=' . $page . '&per_page=100', array(
                'headers' => array(
                    'Accept'    => 'application/json',
                    'X-API-Key' => $token,
                ),
                'timeout' => 15,
            ) );

            if ( is_wp_error( $response ) ) {
                return $response;
            }

            $status_code = wp_remote_retrieve_response_code( $response );
            $raw_body    = wp_remote_retrieve_body( $response );
            $body        = json_decode( $raw_body, true );

            if ( $status_code < 200 || $status_code >= 300 ) {
                $msg = '';
                if ( ! empty( $body['error'] ) ) {
                    $msg = $body['error'];
                } elseif ( ! empty( $body['message'] ) ) {
                    $msg = $body['message'];
                }
                return new WP_Error( 'etb_kymark_api', 'HTTP ' . $status_code . ( $msg ? ' : ' . $msg : '' ) );
            }

            $rows = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();
            foreach ( $rows as $row ) {
                $all[] = $row;
            }
            $page++;
        } while ( count( $rows ) >= 100 && $page <= 20 );

        return $all;
    }

    /**
     * Cache générique pour les listes de pricing (6 h)
     *
     * @param string $transient Clé du transient
     * @param string $resource  Ressource Kymark
     * @param bool   $force_refresh Forcer le re-fetch (bouton Rafraîchir)
     * @return array|WP_Error
     */
    private static function fetch_list_cached( $transient, $resource, $force_refresh = false ) {
        $err_transient = $transient . '_err';

        if ( ! $force_refresh ) {
            $cached = get_transient( $transient );
            if ( false !== $cached && is_array( $cached ) ) {
                return $cached;
            }

            if ( ! defined( 'ETB_TESTS' ) ) {
                $cached_err = get_transient( $err_transient );
                if ( is_string( $cached_err ) && '' !== $cached_err ) {
                    return new WP_Error( 'etb_kymark_cached_error', $cached_err );
                }
            }
        }

        $items = self::api_list_all( $resource );
        if ( is_wp_error( $items ) ) {
            if ( ! defined( 'ETB_TESTS' ) && 'etb_kymark_no_token' !== $items->get_error_code() ) {
                set_transient( $err_transient, $items->get_error_message(), 5 * MINUTE_IN_SECONDS );
            }
            if ( class_exists( 'ETB_Logger' ) ) {
                ETB_Logger::error( sprintf( 'Ressource Kymark "%s" indisponible : %s', $resource, $items->get_error_message() ), 'kymark' );
            }
            return $items;
        }

        delete_transient( $err_transient );
        set_transient( $transient, $items, self::CACHE_TTL );
        return $items;
    }

    /** Zones tarifaires Kymark (polygones lat/lng) — cache 6 h */
    public static function get_zones( $force_refresh = false ) {
        return self::fetch_list_cached( self::CACHE_ZONES, 'pricing_zones', $force_refresh );
    }

    /** Routes tarifaires A→B par pricing group — cache 6 h */
    public static function get_routes( $force_refresh = false ) {
        return self::fetch_list_cached( self::CACHE_ROUTES, 'zone_pricing_routes', $force_refresh );
    }

    /** Véhicules Kymark (liés à un pricing group) — cache 6 h */
    public static function get_vehicles( $force_refresh = false ) {
        return self::fetch_list_cached( self::CACHE_VEHICLES, 'vehicles', $force_refresh );
    }

    /** Tarifs des groupes de tarification Kymark (hourly, package…) — cache 6 h */
    public static function get_pricing_group_rates( $force_refresh = false ) {
        return self::fetch_list_cached( self::CACHE_RATES, 'pricing_group_rates', $force_refresh );
    }

    /**
     * Retourne les rates Kymark indexés par pricing_group_id (normalisé en minuscule).
     *
     * @param bool $force_refresh
     * @return array|WP_Error  [ group_id_lower => array<rate> ] ou WP_Error
     */
    public static function get_rates_by_group( $force_refresh = false ) {
        $rates = self::get_pricing_group_rates( $force_refresh );
        if ( is_wp_error( $rates ) ) {
            return $rates;
        }

        $indexed = array();
        foreach ( $rates as $rate ) {
            if ( ! is_array( $rate ) ) {
                continue;
            }
            if ( ( isset( $rate['enabled'] ) && ! $rate['enabled'] ) || ( isset( $rate['is_active'] ) && ! $rate['is_active'] ) ) {
                continue;
            }
            $group_id = strtolower( trim( (string) ( $rate['pricing_group_id'] ?? '' ) ) );
            if ( '' === $group_id ) {
                continue;
            }
            $indexed[ $group_id ][] = $rate;
        }

        return $indexed;
    }

    /**
     * Résout le pricing_group_id Kymark à partir d'un ID véhicule Kymark (_etb_kymark_vehicle_id).
     *
     * @param string $kymark_vehicle_id
     * @param bool   $force_refresh
     * @return string|WP_Error  pricing_group_id (ou '' si introuvable) ou WP_Error si l'API échoue
     */
    public static function get_vehicle_pricing_group_id( $kymark_vehicle_id, $force_refresh = false ) {
        $target_id = strtolower( trim( (string) $kymark_vehicle_id ) );
        if ( '' === $target_id ) {
            return '';
        }

        $vehicles = self::get_vehicles( $force_refresh );
        if ( is_wp_error( $vehicles ) ) {
            return $vehicles;
        }

        foreach ( $vehicles as $vehicle ) {
            if ( ! is_array( $vehicle ) ) {
                continue;
            }
            $vid = strtolower( trim( (string) ( $vehicle['id'] ?? '' ) ) );
            if ( $vid === $target_id ) {
                return trim( (string) ( $vehicle['pricing_group_id'] ?? '' ) );
            }
        }

        return '';
    }

    /** Frais / réductions Kymark (templates « Baby Seat », « Booster »…) — cache 6 h */
    public static function get_fees_discounts( $force_refresh = false ) {
        return self::fetch_list_cached( self::CACHE_FEES_DISC, 'fees_discounts', $force_refresh );
    }

    /** Purge manuelle du cache pricing (bouton dans les réglages) */
    public static function refresh_pricing_cache() {
        $keys = array(
            self::CACHE_ZONES,
            self::CACHE_ROUTES,
            self::CACHE_VEHICLES,
            self::CACHE_RATES,
            self::CACHE_FEES_DISC,
        );
        foreach ( $keys as $key ) {
            delete_transient( $key );
            delete_transient( $key . '_err' );
        }
        delete_transient( self::SURGE_CACHE_KEY );
    }

    /* ════════════════════════════════════════════════════════════════════
     *  MODULE SURGE — majorations de prix (événements, périodes, jours…)
     *
     *  Kymark applique des règles de majoration aux prix des véhicules.
     *  L'API publique ne renvoie que la définition des règles :
     *   - /v1/surge_pricing_rules        : la règle (type, valeur, période)
     *   - /v1/surge_rule_pricing_groups  : les pricing groups ciblés
     *
     *  Moteur volontairement extensible :
     *   - nouveau `rule_type`  → ajouter un case dans surge_rule_matches()
     *   - nouveau `surge_type` → ajouter un case dans get_surge_modifier()
     *   - règle exotique gérée par un module externe → filtres
     *     `etb_kymark_surge_rule_matches` / `etb_kymark_surge_modifier`
     *
     *  Règles de combinaison (par défaut, surchargeables par filtre) :
     *   - multiplicateurs : cumulés (1.25 × 1.10)
     *   - montants fixes  : additionnés
     *   - prix final      = prix_route × multiplicateur + montant_fixe
     * ════════════════════════════════════════════════════════════════════ */

    /**
     * Règles de majoration + liens vers les pricing groups (cache 6 h).
     *
     * @param bool $force_refresh
     * @return array|WP_Error  Règles normalisées
     */
    public static function get_surge_rules( $force_refresh = false ) {
        if ( ! $force_refresh ) {
            $cached = get_transient( self::SURGE_CACHE_KEY );
            if ( is_array( $cached ) ) {
                return $cached;
            }
        }

        $raw_rules = self::api_list_all( 'surge_pricing_rules' );
        if ( is_wp_error( $raw_rules ) ) {
            // Fail-open : en cas d'incident API on ne bloque pas les ventes.
            // Cache court pour éviter de consommer un crédit à chaque visiteur.
            set_transient( self::SURGE_CACHE_KEY, array(), 10 * MINUTE_IN_SECONDS );
            if ( class_exists( 'ETB_Logger' ) ) {
                ETB_Logger::error( 'Surge rules Kymark indisponibles : ' . $raw_rules->get_error_message(), 'kymark' );
            }
            return array();
        }

        // Les liens sont optionnels : sans lien, la règle est globale.
        $links = self::api_list_all( 'surge_rule_pricing_groups' );
        if ( is_wp_error( $links ) ) {
            $links = array();
        }

        // Indexation tolérante : les noms exacts des colonnes de lien ne sont pas
        // documentés, on accepte les variantes plausibles.
        $groups_by_rule = array();
        foreach ( $links as $link ) {
            if ( ! is_array( $link ) ) {
                continue;
            }
            $rule_id  = (string) ( $link['surge_rule_id'] ?? $link['surge_pricing_rule_id'] ?? $link['rule_id'] ?? '' );
            $group_id = (string) ( $link['pricing_group_id'] ?? $link['pricing_group'] ?? $link['group_id'] ?? '' );
            if ( '' !== $rule_id && '' !== $group_id ) {
                $groups_by_rule[ $rule_id ][] = $group_id;
            }
        }

        $normalized = array();
        foreach ( $raw_rules as $rule ) {
            if ( ! is_array( $rule ) || empty( $rule['id'] ) ) {
                continue;
            }
            $id = (string) $rule['id'];

            $normalized[] = array(
                'id'           => $id,
                'name'         => (string) ( $rule['name'] ?? '' ),
                'enabled'      => ! empty( $rule['enabled'] ),
                'surge_type'   => strtolower( (string) ( $rule['surge_type'] ?? 'multiplier' ) ),
                'surge_value'  => (float) ( $rule['surge_value'] ?? 0 ),
                'rule_type'    => strtolower( (string) ( $rule['rule_type'] ?? '' ) ),
                'start_date'   => (string) ( $rule['start_date'] ?? '' ),
                'end_date'     => (string) ( $rule['end_date'] ?? '' ),
                'start_time'   => (string) ( $rule['start_time'] ?? '' ),
                'end_time'     => (string) ( $rule['end_time'] ?? '' ),
                'days_of_week' => array_values( array_map( 'intval', (array) ( $rule['days_of_week'] ?? array() ) ) ),
                'group_ids'    => $groups_by_rule[ $id ] ?? array(),
                'is_demo'      => ! empty( $rule['is_demo'] ),
            );
        }

        set_transient( self::SURGE_CACHE_KEY, $normalized, self::CACHE_TTL );
        return $normalized;
    }

    /** Purge ciblée du cache surge */
    public static function refresh_surge_cache() {
        delete_transient( self::SURGE_CACHE_KEY );
    }

    /**
     * Retourne le fuseau horaire à utiliser pour les calculs de date/heure du plugin.
     * Priorité : réglage dédié etb_general_settings['timezone'], sinon fuseau WordPress.
     *
     * @return DateTimeZone
     */
    private static function get_plugin_timezone() {
        $settings = get_option( 'etb_general_settings', array() );
        $tz_name  = $settings['timezone'] ?? '';
        if ( ! empty( $tz_name ) && in_array( $tz_name, timezone_identifiers_list(), true ) ) {
            return new DateTimeZone( $tz_name );
        }
        return wp_timezone();
    }

    /**
     * Convertit une date + heure de prise en charge (fuseau du site) en timestamp.
     * Accepte "09:00 PM" (sélecteur 12 h du widget) comme "21:00".
     */
    public static function parse_pickup_timestamp( $date, $time = '' ) {
        $date = trim( (string) $date );
        $time = trim( (string) $time );

        if ( '' === $date ) {
            return time();
        }
        if ( '' === $time ) {
            $time = '00:00';
        }

        try {
            $dt = new DateTimeImmutable( $date . ' ' . $time, self::get_plugin_timezone() );
            return $dt->getTimestamp();
        } catch ( Exception $e ) {
            return time();
        }
    }

    /**
     * Modificateur applicable à un pricing group à un instant donné.
     *
     * @param string   $group_id  Pricing group du véhicule
     * @param int|null $timestamp Prise en charge (défaut : maintenant)
     * @param array|null $rules   Règles pré-chargées (évite N lectures de cache)
     * @return array{ multiplier: float, surcharge: float, applied: array }
     */
    public static function get_surge_modifier( $group_id, $timestamp = null, $rules = null ) {
        $modifier = array(
            'multiplier' => 1.0,
            'surcharge'  => 0.0,
            'applied'    => array(),
        );

        if ( null === $rules ) {
            $rules = self::get_surge_rules();
        }
        if ( is_wp_error( $rules ) || empty( $rules ) ) {
            return $modifier;
        }

        $timestamp = ! empty( $timestamp ) ? (int) $timestamp : time();

        foreach ( $rules as $rule ) {
            if ( ! self::surge_rule_matches( $rule, $timestamp, $group_id ) ) {
                continue;
            }

            $value = (float) $rule['surge_value'];
            if ( $value <= 0 ) {
                continue;
            }

            switch ( $rule['surge_type'] ) {
                case 'multiplier':
                case 'factor':
                    $modifier['multiplier'] *= $value;
                    break;

                case 'percentage':
                case 'percent':
                    $modifier['multiplier'] *= ( 1 + ( $value / 100 ) );
                    break;

                case 'fixed':
                case 'amount':
                case 'fixed_amount':
                case 'surcharge':
                    $modifier['surcharge'] += $value;
                    break;

                default:
                    // Type inconnu → ignoré (jamais de surtaxe par erreur)
                    continue 2;
            }

            $modifier['applied'][] = array(
                'id'    => $rule['id'],
                'name'  => $rule['name'],
                'type'  => $rule['surge_type'],
                'value' => $value,
            );
        }

        return apply_filters( 'etb_kymark_surge_modifier', $modifier, $group_id, $timestamp );
    }

    /** Applique un modificateur à un prix de route. */
    public static function apply_surge( $price, $modifier ) {
        $price = (float) $price;
        if ( $price <= 0 || ! is_array( $modifier ) ) {
            return $price;
        }

        $multiplier = isset( $modifier['multiplier'] ) ? (float) $modifier['multiplier'] : 1.0;
        $surcharge  = isset( $modifier['surcharge'] ) ? (float) $modifier['surcharge'] : 0.0;

        if ( $multiplier <= 0 ) {
            $multiplier = 1.0;
        }

        return (float) round( ( $price * $multiplier ) + $surcharge, 2 );
    }

    /**
     * Une règle s'applique-t-elle à ce pricing group à cet instant ?
     * Chaque `rule_type` est isolé pour que l'ajout d'un nouveau type soit trivial.
     */
    private static function surge_rule_matches( $rule, $timestamp, $group_id ) {
        if ( empty( $rule['enabled'] ) ) {
            return false;
        }

        // Périmètre : règle liée à des pricing groups → uniquement ceux-là.
        // Aucun lien → règle globale (comportement observé : la règle Cannes Lions
        // s'applique alors que surge_rule_pricing_groups est vide).
        if ( ! empty( $rule['group_ids'] ) && ! in_array( (string) $group_id, $rule['group_ids'], true ) ) {
            return false;
        }

        $dt = ( new DateTimeImmutable( '@' . (int) $timestamp ) )->setTimezone( self::get_plugin_timezone() );

        switch ( $rule['rule_type'] ) {
            case 'specific_dates':
            case 'date_range':
            case 'dates':
                $matched = self::surge_match_date_range( $rule, $dt );
                break;

            case 'days_of_week':
            case 'weekly':
                $matched = self::surge_match_days( $rule, $dt );
                break;

            case 'time_range':
            case 'time':
                $matched = self::surge_match_time( $rule, $dt );
                break;

            case 'always':
            case 'all':
                $matched = true;
                break;

            default:
                $matched = false;
                break;
        }

        return (bool) apply_filters( 'etb_kymark_surge_rule_matches', $matched, $rule, $timestamp, $group_id );
    }

    /** Période de dates (bornes incluses) + éventuelle plage horaire. */
    private static function surge_match_date_range( $rule, DateTimeImmutable $dt ) {
        $start = (string) $rule['start_date'];
        if ( '' === $start ) {
            return false;
        }
        $end  = '' !== (string) $rule['end_date'] ? (string) $rule['end_date'] : $start;
        $date = $dt->format( 'Y-m-d' );

        if ( $date < $start || $date > $end ) {
            return false;
        }
        return self::surge_match_time( $rule, $dt );
    }

    /** Jours de la semaine (0-6 dimanche=0, ou 1-7 ISO) + dates/plage horaire. */
    private static function surge_match_days( $rule, DateTimeImmutable $dt ) {
        $days = (array) $rule['days_of_week'];

        if ( ! empty( $days ) ) {
            $iso = false;
            foreach ( $days as $d ) {
                if ( (int) $d >= 7 ) {
                    $iso = true;
                    break;
                }
            }
            $today = (int) $dt->format( 'w' ); // 0 = dimanche
            $match = false;
            foreach ( $days as $d ) {
                $normalized = $iso ? ( (int) $d % 7 ) : (int) $d;
                if ( $normalized === $today ) {
                    $match = true;
                    break;
                }
            }
            if ( ! $match ) {
                return false;
            }
        }

        // Si une période de dates est également renseignée, elle reste prioritaire.
        if ( '' !== (string) $rule['start_date'] ) {
            $end  = '' !== (string) $rule['end_date'] ? (string) $rule['end_date'] : (string) $rule['start_date'];
            $date = $dt->format( 'Y-m-d' );
            if ( $date < $rule['start_date'] || $date > $end ) {
                return false;
            }
        }

        return self::surge_match_time( $rule, $dt );
    }

    /** Plage horaire optionnelle (gère le chevauchement minuit). */
    private static function surge_match_time( $rule, DateTimeImmutable $dt ) {
        $start = (string) $rule['start_time'];
        $end   = (string) $rule['end_time'];

        if ( '' === $start && '' === $end ) {
            return true; // pas de restriction horaire → toute la journée
        }

        $now   = $dt->format( 'H:i:s' );
        $start = '' !== $start ? $start : '00:00:00';
        $end   = '' !== $end ? $end : '23:59:59';

        if ( $start <= $end ) {
            return ( $now >= $start && $now <= $end );
        }
        return ( $now >= $start || $now <= $end );
    }

    /**
     * Test point-dans-polygone (ray casting) sur un polygone Kymark
     * polygon = [ { lat, lng }, ... ]
     */
    private static function point_in_polygon( $lat, $lng, $polygon ) {
        if ( empty( $polygon ) || ! is_array( $polygon ) ) {
            return false;
        }
        $inside = false;
        $n      = count( $polygon );
        for ( $i = 0, $j = $n - 1; $i < $n; $j = $i++ ) {
            $lat_i = (float) $polygon[ $i ]['lat'];
            $lng_i = (float) $polygon[ $i ]['lng'];
            $lat_j = (float) $polygon[ $j ]['lat'];
            $lng_j = (float) $polygon[ $j ]['lng'];

            if ( ( ( $lat_i > $lat ) !== ( $lat_j > $lat ) ) &&
                 ( $lng < ( $lng_j - $lng_i ) * ( $lat - $lat_i ) / ( $lat_j - $lat_i ) + $lng_i ) ) {
                $inside = ! $inside;
            }
        }
        return $inside;
    }

    /**
     * Trouve la zone Kymark contenant un point (lat/lng)
     *
     * @return array|null La zone (id, name...) ou null si hors zone
     */
    public static function resolve_zone( $lat, $lng, $zones ) {
        if ( ! is_array( $zones ) ) {
            return null;
        }
        foreach ( $zones as $zone ) {
            $zone_data = isset( $zone['zone_data'] ) && is_array( $zone['zone_data'] ) ? $zone['zone_data'] : array();
            $polygon   = isset( $zone_data['polygon'] ) && is_array( $zone_data['polygon'] ) ? $zone_data['polygon'] : array();
            if ( self::point_in_polygon( (float) $lat, (float) $lng, $polygon ) ) {
                return $zone;
            }
        }
        return null;
    }

    /**
     * Tarifs de transfert A→B pour tous les véhicules Kymark.
     *
     * @param float $from_lat / $from_lng / $to_lat / $to_lng
     * @param int|null $pickup_ts Timestamp de prise en charge (pour les règles de majoration)
     * @return array {
     *     zone_found: bool — false si un point est hors des zones Kymark,
     *     from_zone / to_zone: noms des zones résolues,
     *     surge_active: bool — au moins une règle de majoration appliquée,
     *     vehicles: [ { kymark_vehicle_id, name, capacity, type, base_price, price, surge }, ... ]
     * }
     * @return WP_Error en cas d'échec API
     */
    public static function get_transfer_quote( $from_lat, $from_lng, $to_lat, $to_lng, $pickup_ts = null ) {
        $zones    = self::get_zones();
        if ( is_wp_error( $zones ) ) {
            return $zones;
        }
        $routes   = self::get_routes();
        if ( is_wp_error( $routes ) ) {
            return $routes;
        }
        $vehicles = self::get_vehicles();
        if ( is_wp_error( $vehicles ) ) {
            return $vehicles;
        }

        $result = array(
            'zone_found'   => false,
            'from_zone'    => '',
            'to_zone'      => '',
            'surge_active' => false,
            'vehicles'     => array(),
        );

        $from_zone = self::resolve_zone( $from_lat, $from_lng, $zones );
        $to_zone   = self::resolve_zone( $to_lat, $to_lng, $zones );
        if ( empty( $from_zone ) || empty( $to_zone ) ) {
            return $result; // Hors zone → l'appelant bascule en mode Devis / Upon Request
        }

        $result['zone_found'] = true;
        $result['from_zone']  = $from_zone['name'] ?? '';
        $result['to_zone']    = $to_zone['name'] ?? '';

        // Prix par pricing group pour la route (from_zone → to_zone)
        $prices_by_group = array();
        foreach ( $routes as $route ) {
            if ( ( $route['from_zone_id'] ?? '' ) === $from_zone['id'] && ( $route['to_zone_id'] ?? '' ) === $to_zone['id'] ) {
                $group_id = $route['pricing_group_id'] ?? '';
                $price    = floatval( $route['price'] ?? 0 );
                if ( $group_id && $price > 0 ) {
                    $prices_by_group[ $group_id ] = $price;
                }
            }
        }

        // Véhicules disponibles — TOUS sont renvoyés (même sans tarif pour cette route) :
        // ceux avec un prix Kymark sont tarifés, ceux à 0 sont gérés côté JS
        // (affichés « Upon Request » si la carte WP est marquée data-transfer-quote-only,
        // sinon masqués). Un véhicule sans tarif ne doit jamais disparaître s'il est
        // forcé « Upon Request » dans l'admin WP.
        // Règles de majoration chargées une seule fois pour tout le devis
        // (cache 6 h ; fail-open : en cas d'erreur, aucun supplément appliqué).
        $surge_rules = self::get_surge_rules();
        if ( is_wp_error( $surge_rules ) ) {
            $surge_rules = array();
        }
        $pickup_ts = ! empty( $pickup_ts ) ? (int) $pickup_ts : time();

        foreach ( $vehicles as $vehicle ) {
            if ( strtolower( (string) ( $vehicle['status'] ?? '' ) ) !== 'available' ) {
                continue;
            }
            $group_id  = $vehicle['pricing_group_id'] ?? '';
            $base_price = isset( $prices_by_group[ $group_id ] ) ? (float) $prices_by_group[ $group_id ] : 0.0;

            // Majoration éventuelle (événement, période, jour de la semaine…)
            $modifier = self::get_surge_modifier( $group_id, $pickup_ts, $surge_rules );
            $price    = self::apply_surge( $base_price, $modifier );

            if ( ! empty( $modifier['applied'] ) && $base_price > 0 ) {
                $result['surge_active'] = true;
            }

            $result['vehicles'][] = array(
                'kymark_vehicle_id' => $vehicle['id'] ?? '',
                'name'              => $vehicle['name'] ?? '',
                'capacity'          => intval( $vehicle['capacity'] ?? 0 ),
                'type'              => $vehicle['type'] ?? '',
                'base_price'        => $base_price,
                'price'             => $price,
                'surge'             => ! empty( $modifier['applied'] ) ? $modifier : null,
            );
        }

        return $result;
    }

}
