<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ETB_LimoExpress {

    /**
     * Endpoint officiel LimoExpress
     */
    const API_ENDPOINT = 'https://api.limoexpress.me/api/integration/booking-with-fees/';

    /**
     * Clés de cache transient (préfixées pour éviter les collisions).
     */
    const CACHE_CLIENTS = 'etb_v1_limo_clients_cache';
    const CACHE_CLASSES = 'etb_v1_limo_classes_cache';
    const CACHE_TYPES   = 'etb_v1_limo_types_cache';
    const CACHE_STATUSES= 'etb_v1_limo_statuses_cache';

    /**
     * Branche le module LimoExpress sur le socle ETB (Hooks WordPress)
     */
    public static function init_hooks() {
        add_filter( 'etb_sanitize_dispatcher_settings', array( __CLASS__, 'sanitize_settings' ), 10, 2 );
        add_action( 'etb_render_dispatcher_settings', array( __CLASS__, 'render_settings' ) );
    }

    /**
     * Sauvegarde des réglages propres à LimoExpress
     */
    public static function sanitize_settings( $new_input, $raw_input ) {
        if ( isset( $new_input['active_dispatcher'] ) && 'limoexpress' === $new_input['active_dispatcher'] ) {
            $new_input['limo_api_token']          = ! empty( $raw_input['limo_api_token'] ) ? sanitize_text_field( trim( $raw_input['limo_api_token'] ) ) : '';
            $new_input['limo_client_id']          = ! empty( $raw_input['limo_client_id'] ) ? sanitize_text_field( trim( $raw_input['limo_client_id'] ) ) : '';
            $new_input['limo_booking_type_id']    = ! empty( $raw_input['limo_booking_type_id'] ) ? sanitize_text_field( trim( $raw_input['limo_booking_type_id'] ) ) : '';
            $new_input['limo_hourly_type_id']      = ! empty( $raw_input['limo_hourly_type_id'] ) ? sanitize_text_field( trim( $raw_input['limo_hourly_type_id'] ) ) : '';
            $new_input['limo_booking_status_id']  = ! empty( $raw_input['limo_booking_status_id'] ) ? sanitize_text_field( trim( $raw_input['limo_booking_status_id'] ) ) : '';

            // Purge automatique des caches
            delete_transient( self::CACHE_CLIENTS );
            delete_transient( self::CACHE_CLASSES );
            delete_transient( self::CACHE_TYPES );
            delete_transient( self::CACHE_STATUSES );
        } else {
            // ⚠️ Autre dispatcher actif (Kymark, none...) : les champs LimoExpress ne sont
            // pas rendus dans le formulaire et donc absents de $raw_input. Sans cette
            // préservation, chaque sauvegarde effacerait le token LimoExpress de la base
            // (bug : le pricing de /transfer dépend du jeton LimoExpress même sous Kymark).
            $existing = get_option( 'etb_general_settings', array() );
            foreach ( array( 'limo_api_token', 'limo_client_id', 'limo_booking_type_id', 'limo_hourly_type_id', 'limo_booking_status_id' ) as $limo_key ) {
                if ( ! array_key_exists( $limo_key, $new_input ) && isset( $existing[ $limo_key ] ) ) {
                    $new_input[ $limo_key ] = $existing[ $limo_key ];
                }
            }
        }
        return $new_input;
    }

    /**
     * Affiche l'interface de réglages LimoExpress dans WordPress
     */
    public static function render_settings( $options ) {
        if ( empty( $options['active_dispatcher'] ) || 'limoexpress' !== $options['active_dispatcher'] ) {
            return;
        }
        ?>
        <tr class="etb-dispatcher-row limoexpress-row">
            <th scope="row" colspan="2">
                <div style="background: #fff0f0; border-left: 4px solid #dc2626; padding: 12px; margin-top: 10px;">
                    <h4 style="margin: 0 0 5px 0; color: #991b1b;">🔴 Configuration LimoExpress</h4>
                    <p style="margin: 0; font-size: 13px;">Module connecté. Remplissez votre jeton pour charger automatiquement vos données.</p>
                </div>
            </th>
        </tr>
        <tr class="etb-dispatcher-row limoexpress-row">
            <th scope="row">Jeton API (Bearer Token)</th>
            <td>
                <input type="password" name="etb_general_settings[limo_api_token]" value="<?php echo esc_attr( $options['limo_api_token'] ?? '' ); ?>" class="regular-text" placeholder="Collez votre Token ici...">
                <p class="description">Généré dans LimoExpress (Administration &gt; Organization &gt; Advanced Settings &gt; API Integration).</p>
            </td>
        </tr>

        <?php 
        $limo_clients = self::get_clients();
        $current_client_id = $options['limo_client_id'] ?? '';
        ?>
        <tr class="etb-dispatcher-row limoexpress-row">
            <th scope="row">Client par défaut LimoExpress</th>
            <td>
                <?php if ( ! empty( $limo_clients ) ) : ?>
                    <select name="etb_general_settings[limo_client_id]" class="regular-text">
                        <option value="">-- Automatique (Détecté par LimoExpress) --</option>
                        <?php foreach ( $limo_clients as $client ) : ?>
                            <option value="<?php echo esc_attr( $client['id'] ); ?>" <?php selected( $current_client_id, $client['id'] ); ?>>
                                👤 <?php echo esc_html( $client['name'] ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php else : ?>
                    <input type="text" name="etb_general_settings[limo_client_id]" value="<?php echo esc_attr( $current_client_id ); ?>" class="regular-text">
                <?php endif; ?>
            </td>
        </tr>

      
       <?php 
        $limo_types        = self::get_booking_types();
        $current_type_id   = $options['limo_booking_type_id'] ?? '';
        $hourly_type_id    = $options['limo_hourly_type_id'] ?? '';
        $limo_statuses     = self::get_booking_statuses();
        $current_status_id = $options['limo_booking_status_id'] ?? '';
        ?>
        <tr class="etb-dispatcher-row limoexpress-row">
            <th scope="row">Type de réservation LimoExpress (Transfert standard)</th>
            <td>
                <?php if ( ! empty( $limo_types ) ) : ?>
                    <select name="etb_general_settings[limo_booking_type_id]" class="regular-text">
                        <?php foreach ( $limo_types as $type ) : ?>
                            <option value="<?php echo esc_attr( $type['id'] ); ?>" <?php selected( $current_type_id, $type['id'] ); ?>>
                                📋 <?php echo esc_html( $type['name'] ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php else : ?>
                    <input type="text" name="etb_general_settings[limo_booking_type_id]" value="<?php echo esc_attr( $current_type_id ); ?>" class="regular-text">
                <?php endif; ?>
                <p class="description">Utilisé pour les trajets simples Point A ➔ Point B (ex: One-way transfer).</p>
            </td>
        </tr>
        <tr class="etb-dispatcher-row limoexpress-row">
            <th scope="row">Type de réservation LimoExpress (Mise à disposition / À l'heure)</th>
            <td>
                <?php if ( ! empty( $limo_types ) ) : ?>
                    <select name="etb_general_settings[limo_hourly_type_id]" class="regular-text">
                        <option value="">-- Détection Automatique (Hourly) --</option>
                        <?php foreach ( $limo_types as $type ) : ?>
                            <option value="<?php echo esc_attr( $type['id'] ); ?>" <?php selected( $hourly_type_id, $type['id'] ); ?>>
                                ⏱️ <?php echo esc_html( $type['name'] ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php else : ?>
                    <input type="text" name="etb_general_settings[limo_hourly_type_id]" value="<?php echo esc_attr( $hourly_type_id ); ?>" class="regular-text">
                <?php endif; ?>
                <p class="description">Utilisé pour les réservations en mode By the hour (ex: Hourly rent).</p>
            </td>
        </tr>
        <tr class="etb-dispatcher-row limoexpress-row">
            <th scope="row">Statut initial LimoExpress</th>
            <td>
                <?php if ( ! empty( $limo_statuses ) ) : ?>
                    <select name="etb_general_settings[limo_booking_status_id]" class="regular-text">
                        <?php foreach ( $limo_statuses as $st ) : ?>
                            <option value="<?php echo esc_attr( $st['id'] ); ?>" <?php selected( $current_status_id, $st['id'] ); ?>>
                                ⏳ <?php echo esc_html( $st['name'] ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php else : ?>
                    <input type="text" name="etb_general_settings[limo_booking_status_id]" value="<?php echo esc_attr( $current_status_id ); ?>" class="regular-text">
                <?php endif; ?>
            </td>
        </tr>
        <?php
    }

    /**
     * Transmet une réservation WordPress vers LimoExpress
     */
    public static function send_booking( $booking_id, $data ) {
        $settings = get_option( 'etb_general_settings', array() );

        // 1. Contrôle d'activation (compatible Dispatcher Manager)
        $is_active = ( ! empty( $settings['active_dispatcher'] ) && 'limoexpress' === $settings['active_dispatcher'] )
                  || ( ! empty( $settings['limo_enabled'] ) && '1' === $settings['limo_enabled'] );

        if ( ! $is_active ) {
            update_post_meta( $booking_id, '_etb_limo_status', 'failed' );
            update_post_meta( $booking_id, '_etb_limo_error', 'LimoExpress n\'est pas sélectionné comme application active dans les réglages.' );
            return false;
        }

        $api_token = $settings['limo_api_token'] ?? '';
        if ( empty( $api_token ) ) {
            update_post_meta( $booking_id, '_etb_limo_status', 'failed' );
            update_post_meta( $booking_id, '_etb_limo_error', 'Jeton API LimoExpress manquant dans les réglages.' );
            return false;
        }

        // 2. Identification de la Classe de Véhicule LimoExpress
        $vehicle_class_id = '';
        if ( ! empty( $data['vehicles'] ) ) {
            foreach ( $data['vehicles'] as $v_id => $qty ) {
                if ( $qty > 0 ) {
                    $class_id = get_post_meta( $v_id, '_etb_limo_class_id', true );
                    if ( ! empty( $class_id ) ) {
                        $vehicle_class_id = trim( $class_id );
                        break;
                    }
                }
            }
        }

        if ( empty( $vehicle_class_id ) ) {
            update_post_meta( $booking_id, '_etb_limo_status', 'failed' );
            update_post_meta( $booking_id, '_etb_limo_error', 'Aucun ID de classe LimoExpress défini pour le véhicule réservé.' );
            return false;
        }

        // 2bis. Création ou détection automatique du client voyageur dans LimoExpress
        $client_id = self::get_or_create_client( $data, $settings, $booking_id );

        // 3. Gestion des dates, heures et durée
        $time_val           = ! empty( $data['time'] ) ? $data['time'] : '09:00';
        $start_datetime_sec = sprintf( '%s %s:00', $data['date'], substr( $time_val, 0, 5 ) );

        $duration_hours = floatval( $data['pricing']['duration_hours'] ?? 1 );
        $duration_sec   = round( $duration_hours * 3600 );
        $start_ts       = strtotime( $start_datetime_sec ) ?: time();
        $dropoff_time   = date( 'Y-m-d H:i:00', $start_ts + $duration_sec );

        $dur_h              = floor( $duration_hours );
        $dur_m              = round( ( $duration_hours - $dur_h ) * 60 );
        $duration_formatted = sprintf( '%02d:%02d', $dur_h, $dur_m );

        // 4. Extraction du nom client (Sans forcer aucun texte par défaut)
        $name_parts = explode( ' ', trim( $data['name'] ), 2 );
        $first_name = ! empty( $name_parts[0] ) ? $name_parts[0] : 'Client';
        $last_name  = ! empty( $name_parts[1] ) ? $name_parts[1] : '--';

        $prestation_label = ! empty( $data['option_id'] )
            ? ETB_Pricing_Engine::get_circuit_option_label( $data['option_id'], $data['circuit_id'] )
            : 'Transfert standard';

        // 5. Points de passage (Checkpoints / Timeline du circuit)
        $checkpoints = array();
        if ( ! empty( $data['option_id'] ) ) {
            $circuit_data = ETB_Pricing_Engine::find_circuit_option_data( $data['option_id'], $data['circuit_id'] );
            if ( ! empty( $circuit_data['timeline'] ) && is_array( $circuit_data['timeline'] ) ) {
                $base_time   = $circuit_data['departure_time'] ?? '09:00';
                $booked_time = ! empty( $data['time'] ) ? $data['time'] : $base_time;
                $delta_sec   = strtotime( $booked_time ) - strtotime( $base_time );
                $order_index = 1;

                foreach ( $circuit_data['timeline'] as $step ) {
                    $step_title = ! empty( $step['title'] ) ? trim( $step['title'] ) : '';
                    if ( empty( $step_title ) ) continue;

                    $step_raw_time = ! empty( $step['time'] ) ? $step['time'] : '09:00';
                    $step_ts       = strtotime( $step_raw_time );
                    $adjusted_hm   = $step_ts ? date( 'H:i', $step_ts + $delta_sec ) : substr( $step_raw_time, 0, 5 );

                    $checkpoints[] = array(
                        'location'     => array(
                            'name' => mb_substr( $step_title, 0, 100 ),
                        ),
                        'arrival_time' => $adjusted_hm,
                        'time'         => $adjusted_hm,
                        'order_number' => $order_index++,
                    );
                }
            }
        }

        // 6. Traitement des Extras & Sièges Enfants
        $baby_seat_count    = ! empty( $data['baby_seat_count'] ) ? absint( $data['baby_seat_count'] ) : 0;
        $booster_seat_count = ! empty( $data['booster_seat_count'] ) ? absint( $data['booster_seat_count'] ) : 0;
        $total_child_seats  = ! empty( $data['total_child_seats'] ) ? absint( $data['total_child_seats'] ) : ( $baby_seat_count + $booster_seat_count );
      
        $extras_summary     = '';
        $extra_fees         = array();

        // 1. Récupération des extras personnalisés
        if ( ! empty( $data['extras'] ) ) {
            foreach ( $data['extras'] as $e_id => $qty ) {
                if ( $qty > 0 ) {
                    $e_name     = get_the_title( $e_id );
                    $e_price    = floatval( get_post_meta( $e_id, '_etb_price', true ) );
                    $line_total = $e_price * $qty;

                    $extras_summary .= sprintf( '%s x %d, ', $e_name, $qty );

                    if ( stripos( $e_name, 'bébé' ) !== false || stripos( $e_name, 'bebe' ) !== false || stripos( $e_name, 'baby' ) !== false ) {
                        $baby_seat_count += $qty;
                    }

                    if ( $line_total > 0 ) {
                        $category_slug = str_replace( '-', '_', sanitize_title( $e_name ) );
                        $extra_fees[]  = array(
                            'category' => $category_slug,
                            'amount'   => (float) round( $line_total, 2 ),
                            'value'    => (float) round( $line_total, 2 ),
                            'active'   => true,
                        );
                    }
                }
            }
        }

        // 2. Fusion automatique et complète des frais standards (Sièges enfants + Pourboire) passés par le contrôleur Ajax
        if ( ! empty( $data['extra_fees'] ) && is_array( $data['extra_fees'] ) ) {
            foreach ( $data['extra_fees'] as $fee ) {
                $extra_fees[] = $fee;
            }
        }

        $extras_summary = rtrim( $extras_summary, ', ' );

        // 7. Gestion du Code Promo
        $grand_total     = floatval( $data['pricing']['grand_total'] ?? 0 );
        $discount_amount = floatval( $data['pricing']['discount_amount'] ?? 0 );
        $promo_code      = ! empty( $data['pricing']['promo_code'] ) ? $data['pricing']['promo_code'] : '';
        $currency_symbol = ! empty( $settings['currency'] ) ? sanitize_text_field( $settings['currency'] ) : '€';
        $promo_text      = '';

        if ( $discount_amount > 0 && ! empty( $promo_code ) ) {
            $promo_text = sprintf( "\n🏷️ Remise appliquée : %s (-%s %s)", $promo_code, $discount_amount, $currency_symbol );
        }

        // Préparation des résumés
        $vehicles_summary = '';
        if ( ! empty( $data['vehicles'] ) ) {
            foreach ( $data['vehicles'] as $v_id => $qty ) {
                if ( $qty > 0 ) {
                    $vehicles_summary .= get_the_title( $v_id ) . ' x ' . $qty . ', ';
                }
            }
            $vehicles_summary = rtrim( $vehicles_summary, ', ' );
        }

        $pickup_address   = ! empty( $data['pickup_address'] ) ? $data['pickup_address'] : 'Non spécifié';
        $dropoff_info     = ! empty( $data['dropoff_info'] ) ? $data['dropoff_info'] : $pickup_address;
        $total_passengers = intval( $data['adults'] ) + intval( $data['children'] );

        // Détail des bagages (Small + Medium + Large)
        $total_luggage_sum = intval( $data['luggage'] ?? 0 );
        $checked_luggage   = isset( $data['checked_luggage'] ) ? intval( $data['checked_luggage'] ) : $total_luggage_sum; // Large
        $medium_luggage    = isset( $data['medium_luggage'] ) ? intval( $data['medium_luggage'] ) : 0;
        $cabin_bags        = isset( $data['cabin_bags'] ) ? intval( $data['cabin_bags'] ) : 0; // Small

        $luggage_detail_str = (string) $total_luggage_sum;
        if ( $checked_luggage > 0 || $medium_luggage > 0 || $cabin_bags > 0 ) {
            $luggage_parts = array();
            if ( $cabin_bags > 0 ) {
                $luggage_parts[] = sprintf( '%d Small', $cabin_bags );
            }
            if ( $medium_luggage > 0 ) {
                $luggage_parts[] = sprintf( '%d Medium', $medium_luggage );
            }
            if ( $checked_luggage > 0 ) {
                $luggage_parts[] = sprintf( '%d Large', $checked_luggage );
            }
            $luggage_detail_str = sprintf( '%d (%s)', $total_luggage_sum, implode( ' + ', $luggage_parts ) );
        }
        
        $client_note      = ! empty( $data['client_note'] ) ? trim( $data['client_note'] ) : 'Aucune';
        $dispatcher_alert = ! empty( $data['dispatcher_alert'] ) ? trim( $data['dispatcher_alert'] ) . "\n" : '';

        $flight_info = ! empty( $data['flight_number'] ) ? "✈️ VOL : " . trim( $data['flight_number'] ) . "\n" : "";
        $ref_info    = ! empty( $data['cost_center'] ) ? "🏢 RÉF : " . trim( $data['cost_center'] ) . "\n" : "";

        // Mention détaillée précise des sièges enfants
        $seats_info  = '';
        if ( $baby_seat_count > 0 || $booster_seat_count > 0 ) {
            $seats_parts = array();
            if ( $baby_seat_count > 0 ) {
                $seats_parts[] = sprintf( '%d Siège Bébé (0-2 ans)'. "\n", $baby_seat_count );
            }
            if ( $booster_seat_count > 0 ) {
                $seats_parts[] = sprintf( '%d Booster (2-10 ans)'. "\n", $booster_seat_count );
            }
            $seats_info = "👶 SIÈGES ENFANTS : \n" . implode( '', $seats_parts ) . "\n";
        }

        $sign_info   = ! empty( $data['waiting_board_text'] ) ? "🪧 PANCARTE : " . trim( $data['waiting_board_text'] ) . "\n" : "";
        $promo_info  = ! empty( $promo_text ) ? $promo_text . "\n" : "";

        // BLOC OPÉRATIONNEL COMMUN (Tout le terrain, zéro finance)
        // BLOC OPÉRATIONNEL COMMUN (Tout le terrain, zéro finance)
        $operational_details = sprintf(
            " -------------\n " .
            "📍 Départ : %s\n" .
            "🏁 Arrivée : %s\n" .
            "🚘 Véhicule(s) : %s\n" .
            "👥 Passagers : %d\n" .
            "🧳 Bagages : %s\n" .
            "%s%s%s%s \n" .
            "⭐ Extras : %s\n" .
            "📝 Note client : %s\n",
        
            $pickup_address,
            $dropoff_info,
            $vehicles_summary ?: 'Non spécifié',
            $total_passengers,
            $luggage_detail_str,
            $seats_info,
            $flight_info,
            $sign_info,
            $ref_info,
            $extras_summary ?: 'Aucun',
            $client_note
        );

        // NOTE CHAUFFEUR : Uniquement l'opérationnel
        $note_for_driver = $operational_details;

        // Bloc Stripe officiel (déclaré et construit AVANT son utilisation)
        $stripe_block = '';
        if ( ! empty( $data['payment_intent_id'] ) ) {
            $stripe_mode = ( ! empty( $settings['stripe_mode'] ) && 'live' === $settings['stripe_mode'] ) ? 'live' : 'test';
            $stripe_url  = ( 'live' === $stripe_mode ) 
                ? 'https://dashboard.stripe.com/payments/' . $data['payment_intent_id']
                : 'https://dashboard.stripe.com/test/payments/' . $data['payment_intent_id'];

            $stripe_block = sprintf(
                "═PAIEMENT STRIPE (EMPREINTE)═\n" .
                "💳 ID Transaction : %s\n" .
                "🔗 LIEN DIRECT STRIPE :\n%s\n" .
                "\n\n",
                $data['payment_intent_id'],
                $stripe_url
            );
        }

        // NOTE RÉPARTITEUR : Alerte + Stripe + Opérationnel complet + Code Promo
        $dispatcher_note = $dispatcher_alert . $stripe_block . "═DÉTAILS RÉSERVATION═\n" . $operational_details . "\n" . $promo_info;

        // Résolution dynamique du Type de réservation stricte (Fini les transferts confondus avec l'horaire)
        $is_hourly_trip  = ( isset( $data['trip_mode'] ) && 'hourly' === $data['trip_mode'] );

        $booking_type_id = '';
        $available_types = self::get_booking_types();

        if ( $is_hourly_trip ) {
            // 1. Priorité au réglage manuel dans Tour Booking > Réglages
            if ( ! empty( $settings['limo_hourly_type_id'] ) ) {
                $booking_type_id = trim( $settings['limo_hourly_type_id'] );
            }
            
            // 2. Détection automatique : recherche du type "Hourly rent" ou "Hourly"
            if ( empty( $booking_type_id ) && ! empty( $available_types ) ) {
                foreach ( $available_types as $bt ) {
                    $bt_name = strtolower( $bt['name'] ?? '' );
                    if ( false !== strpos( $bt_name, 'hourly' ) || false !== strpos( $bt_name, 'rent' ) || false !== strpos( $bt_name, 'heure' ) ) {
                        $booking_type_id = $bt['id'];
                        break;
                    }
                }
            }
        } else {
            // Mode Transfert standard : recherche de "One-way transfer" ou type par défaut
            if ( ! empty( $settings['limo_booking_type_id'] ) ) {
                $booking_type_id = trim( $settings['limo_booking_type_id'] );
            }

            if ( empty( $booking_type_id ) && ! empty( $available_types ) ) {
                foreach ( $available_types as $bt ) {
                    $bt_name = strtolower( $bt['name'] ?? '' );
                    if ( false !== strpos( $bt_name, 'transfer' ) || false !== strpos( $bt_name, 'one-way' ) ) {
                        $booking_type_id = $bt['id'];
                        break;
                    }
                }
            }
        }

        // Repli de sécurité universel si non trouvé
        if ( empty( $booking_type_id ) && ! empty( $available_types[0]['id'] ) ) {
            $booking_type_id = $available_types[0]['id'];
        }

        // Résolution dynamique du Statut initial (Zéro-Hardcode)
        $booking_status_id = ! empty( $settings['limo_booking_status_id'] ) ? trim( $settings['limo_booking_status_id'] ) : '';
        if ( empty( $booking_status_id ) ) {
            $available_statuses = self::get_booking_statuses();
            foreach ( $available_statuses as $st ) {
                if ( stripos( $st['name'], 'pend' ) !== false || stripos( $st['name'], 'attent' ) !== false ) {
                    $booking_status_id = $st['id'];
                    break;
                }
            }
            if ( empty( $booking_status_id ) && ! empty( $available_statuses[0]['id'] ) ) {
                $booking_status_id = $available_statuses[0]['id'];
            }
        }

        if ( empty( $booking_type_id ) || empty( $booking_status_id ) ) {
            update_post_meta( $booking_id, '_etb_limo_status', 'failed' );
            update_post_meta( $booking_id, '_etb_limo_error', 'Impossible de déterminer le type ou statut de réservation LimoExpress.' );
            return false;
        }

        // 8. Passagers : client principal uniquement
        $passengers_array = array(
            array(
                'first_name' => $first_name,
                'last_name'  => $last_name,
                'email'      => $data['email'],
                'phone'      => ! empty( $data['phone'] ) ? $data['phone'] : '',
            ),
        );


        // Résolution propre du prix net de la course pour LimoExpress
        $tip_amount_val = ! empty( $data['tip_amount'] ) ? floatval( $data['tip_amount'] ) : 0.0;

        if ( isset( $data['pricing']['base_fare'] ) && '' !== $data['pricing']['base_fare'] ) {
            // Le tarif de base est déjà net de tout pourboire
            $base_ride_price = floatval( $data['pricing']['base_fare'] );
        } else {
            // Si seul le grand_total est fourni, on isole le transport en déduisant le pourboire
            $grand_val = floatval( $data['pricing']['grand_total'] ?? 0.0 );
            $base_ride_price = ( $tip_amount_val > 0 && $grand_val > $tip_amount_val ) ? ( $grand_val - $tip_amount_val ) : $grand_val;
        }

        // 9. Construction du Payload conforme au Swagger officiel
        $payload = array(
            'booking_type_id'        => (string) $booking_type_id,
            'booking_status_id'      => (string) $booking_status_id,
            'vehicle_class_id'       => $vehicle_class_id,
            'client_id'              => (string) $client_id,
            'pickup_time'            => $start_datetime_sec,
            'expected_drop_off_time' => $dropoff_time,
            'duration'               => $duration_formatted,
            'from_location'          => array( 'name' => $pickup_address ),
            'to_location'            => $is_hourly_trip ? array( 'name' => 'As Directed (À disposition)' ) : array( 'name' => $dropoff_info ),
            'price'                  => (float) round( $base_ride_price, 2 ),
            'price_type'             => 'NET',
           'passenger_count'        => (int) $total_passengers,
            'suitcase_count'         => (int) $data['luggage'],
            'baby_seat_count'        => (int) $total_child_seats, // Somme totale pour le champ officiel LimoExpress
            'round_trip'             => ! empty( $data['option_id'] ),
            'note'                   => $dispatcher_note,
            'note_for_driver'        => substr( $note_for_driver, 0, 500 ),
            'flight_number'          => ! empty( $data['flight_number'] ) ? substr( trim( $data['flight_number'] ), 0, 50 ) : '',
            'waiting_board_text'     => ! empty( $data['waiting_board_text'] ) ? substr( trim( $data['waiting_board_text'] ), 0, 50 ) : '',
            'passengers'             => $passengers_array,
            'checkpoints'            => $checkpoints,
            'extra_fees'             => $extra_fees,
            'paid'                   => ! empty( $data['paid'] ),
            'payment_logs'           => ! empty( $data['payment_logs'] ) && is_array( $data['payment_logs'] ) ? $data['payment_logs'] : array(),
        );

        // ─────────────────────────────────────────────────────────────
        // 10. ENVOI VERS LIMOEXPRESS (Création ou Mise à jour)
        // ─────────────────────────────────────────────────────────────
        $existing_uuid = get_post_meta( $booking_id, '_etb_limo_uuid', true );
        $is_update     = ! empty( $existing_uuid );

        if ( $is_update ) {
            // ── CAS 1 : MISE À JOUR (le booking existe déjà dans LimoExpress) ──
            $update_payload          = $payload;
            $update_payload['id']    = (string) $existing_uuid;
            // Le payload contient déjà les notes mises à jour ($dispatcher_note et $note_for_driver)

            $response = wp_remote_post( 'https://api.limoexpress.me/api/integration/bookings', array(
                'headers' => array(
                    'Content-Type'  => 'application/json',
                    'Accept'        => 'application/json',
                    'Authorization' => 'Bearer ' . $api_token,
                ),
                'body'    => wp_json_encode( $update_payload ),
                'timeout' => 15,
            ) );

            if ( is_wp_error( $response ) ) {
                update_post_meta( $booking_id, '_etb_limo_status', 'failed' );
                update_post_meta( $booking_id, '_etb_limo_error', 'Erreur WP HTTP (update): ' . $response->get_error_message() );
                return false;
            }

            $status_code = wp_remote_retrieve_response_code( $response );
            $raw_body    = wp_remote_retrieve_body( $response );
            $body        = json_decode( $raw_body, true );

            if ( $status_code >= 200 && $status_code < 300 ) {
                // Mise à jour réussie : on synchronise la note locale
                update_post_meta( $booking_id, '_etb_note', $dispatcher_note );
                delete_post_meta( $booking_id, '_etb_limo_error' );
                return true;
            } else {
                // Échec de la mise à jour : on extrait l'erreur
                $err_details = '';
                if ( isset( $body['errors'] ) && is_array( $body['errors'] ) ) {
                    $err_parts = array();
                    foreach ( $body['errors'] as $f => $m ) {
                        $err_parts[] = sprintf( '[%s: %s]', $f, is_array( $m ) ? implode( ', ', $m ) : $m );
                    }
                    $err_details = implode( ' ', $err_parts );
                } elseif ( isset( $body['message'] ) ) {
                    $err_details = $body['message'];
                } else {
                    $err_details = substr( strip_tags( $raw_body ), 0, 200 );
                }

                // ─────────────────────────────────────────────────────────────
                // AUTO-RÉPARATION : Si la résa a été supprimée dans LimoExpress (404)
                // ─────────────────────────────────────────────────────────────
                if ( 404 === $status_code || stripos( $err_details, 'not found' ) !== false || stripos( $err_details, 'does not exist' ) !== false ) {
                    
                    // 1. On nettoie les anciens identifiants locaux
                    delete_post_meta( $booking_id, '_etb_limo_uuid' );
                    delete_post_meta( $booking_id, '_etb_limo_booking_id' );
                    delete_post_meta( $booking_id, '_etb_limo_hex_id' );
                    delete_post_meta( $booking_id, '_etb_limo_client_id' ); // On force aussi la revérification du client

                    // 2. On relance la fonction en mode "Création" (maintenant que l'UUID est vide)
                    return self::send_booking( $booking_id, $data );
                }

                // Si c'est une autre erreur (ex: problème réseau), on log normalement
                update_post_meta( $booking_id, '_etb_limo_status', 'failed' );
                update_post_meta( $booking_id, '_etb_limo_error', sprintf( 'HTTP %s (update): %s', $status_code, $err_details ) );
                return false;
            }

        } else {
            // ── CAS 2 : CRÉATION (le booking n'existe pas encore dans LimoExpress) ──
            $response = wp_remote_request( self::API_ENDPOINT, array(
                'method'    => 'PUT',
                'headers'   => array(
                    'Content-Type'  => 'application/json',
                    'Accept'        => 'application/json',
                    'Authorization' => 'Bearer ' . $api_token,
                ),
                'body'      => wp_json_encode( $payload ),
                'timeout'   => 15,
                'sslverify' => true,
            ) );

            if ( is_wp_error( $response ) ) {
                update_post_meta( $booking_id, '_etb_limo_status', 'failed' );
                update_post_meta( $booking_id, '_etb_limo_error', 'Erreur WP HTTP: ' . $response->get_error_message() );
                return false;
            }

            $status_code = wp_remote_retrieve_response_code( $response );
            $raw_body    = wp_remote_retrieve_body( $response );
            $body        = json_decode( $raw_body, true );

            if ( $status_code >= 200 && $status_code < 300 ) {
                // Priorité absolue au format officiel LimoExpress (ex: 203/2026)
                $limo_id   = ! empty( $body['data']['internal_number'] ) ? sanitize_text_field( $body['data']['internal_number'] ) : ( $body['data']['number'] ?? $body['data']['id'] ?? 'OK' );
                $limo_uuid = ! empty( $body['data']['id'] ) ? sanitize_text_field( $body['data']['id'] ) : '';
                $limo_hex  = ! empty( $body['data']['number'] ) ? sanitize_text_field( $body['data']['number'] ) : '';

                update_post_meta( $booking_id, '_etb_limo_status', 'synced' );
                update_post_meta( $booking_id, '_etb_limo_booking_id', $limo_id ); // Enregistre "203/2026"
                if ( ! empty( $limo_hex ) ) {
                    update_post_meta( $booking_id, '_etb_limo_hex_id', $limo_hex );
                }
                if ( ! empty( $limo_uuid ) ) {
                    update_post_meta( $booking_id, '_etb_limo_uuid', $limo_uuid );
                }

                // Booking successfully created in LimoExpress.
                // We do NOT perform a secondary update POST request here to prevent duplicate "booking update" emails.
                delete_post_meta( $booking_id, '_etb_limo_error' );
                return true;
            } else {
                // Échec de la création : extraction de l'erreur
                $err_details = '';
                if ( isset( $body['errors'] ) && is_array( $body['errors'] ) ) {
                    $err_parts = array();
                    foreach ( $body['errors'] as $f => $m ) {
                        $err_parts[] = sprintf( '[%s: %s]', $f, is_array( $m ) ? implode( ', ', $m ) : $m );
                    }
                    $err_details = implode( ' ', $err_parts );
                } elseif ( isset( $body['message'] ) ) {
                    $err_details = $body['message'];
                } else {
                    $err_details = substr( strip_tags( $raw_body ), 0, 200 );
                }
                update_post_meta( $booking_id, '_etb_limo_status', 'failed' );
                update_post_meta( $booking_id, '_etb_limo_error', sprintf( 'HTTP %s: %s', $status_code, $err_details ) );
                return false;
            }
        }
    }

    /**
     * Récupère la liste des clients depuis LimoExpress (Simple GET propre)
     */
    public static function get_clients( $force_refresh = false ) {
        if ( ! $force_refresh ) {
            $cached = get_transient( self::CACHE_CLIENTS );
            if ( false !== $cached && is_array( $cached ) ) {
                return $cached;
            }
        }

        $settings = get_option( 'etb_general_settings', array() );
        $token    = $settings['limo_api_token'] ?? '';
        if ( empty( $token ) ) {
            return array();
        }

        $response = wp_remote_get( 'https://api.limoexpress.me/api/integration/clients?per_page=100', array(
            'headers' => array(
                'Accept'        => 'application/json',
                'Authorization' => 'Bearer ' . $token,
            ),
            'timeout' => 10,
        ) );

        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            return array();
        }

        $body    = json_decode( wp_remote_retrieve_body( $response ), true );
        $clients = array();

        if ( ! empty( $body['data'] ) && is_array( $body['data'] ) ) {
            foreach ( $body['data'] as $c ) {
                if ( ! empty( $c['id'] ) && ! empty( $c['name'] ) ) {
                    $clients[] = array(
                        'id'    => sanitize_text_field( $c['id'] ),
                        'name'  => sanitize_text_field( $c['name'] ),
                        'email' => ! empty( $c['email'] ) ? sanitize_email( $c['email'] ) : '',
                        'phone' => ! empty( $c['phone'] ) ? sanitize_text_field( $c['phone'] ) : '',
                    );
                }
            }
        }

        set_transient( self::CACHE_CLIENTS, $clients, HOUR_IN_SECONDS );
        return $clients;
    }

    /**
     * Récupère la liste des classes de véhicules depuis LimoExpress (Simple GET propre)
     */
    public static function get_vehicle_classes( $force_refresh = false ) {
        if ( ! $force_refresh ) {
            $cached = get_transient( self::CACHE_CLASSES );
            if ( false !== $cached && is_array( $cached ) ) {
                return $cached;
            }
        }

        $settings = get_option( 'etb_general_settings', array() );
        $token    = $settings['limo_api_token'] ?? '';
        if ( empty( $token ) ) {
            return array();
        }

        $response = wp_remote_get( 'https://api.limoexpress.me/api/integration/vehicle-classes', array(
            'headers' => array(
                'Accept'        => 'application/json',
                'Authorization' => 'Bearer ' . $token,
            ),
            'timeout' => 10,
        ) );

        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            return array();
        }

        $body    = json_decode( wp_remote_retrieve_body( $response ), true );
        $classes = array();

        if ( ! empty( $body['data'] ) && is_array( $body['data'] ) ) {
            foreach ( $body['data'] as $cls ) {
                if ( ! empty( $cls['id'] ) && ! empty( $cls['name'] ) ) {
                    $classes[] = array(
                        'id'   => sanitize_text_field( $cls['id'] ),
                        'name' => sanitize_text_field( $cls['name'] ),
                    );
                }
            }
        }

        set_transient( self::CACHE_CLASSES, $classes, HOUR_IN_SECONDS );
        return $classes;
    }

    /**
     * Récupère la liste des types de réservation depuis LimoExpress (Simple GET propre)
     */
    public static function get_booking_types( $force_refresh = false ) {
        if ( ! $force_refresh ) {
            $cached = get_transient( self::CACHE_TYPES );
            if ( false !== $cached && is_array( $cached ) ) {
                return $cached;
            }
        }

        $settings = get_option( 'etb_general_settings', array() );
        $token    = $settings['limo_api_token'] ?? '';
        if ( empty( $token ) ) {
            return array();
        }

        $response = wp_remote_get( 'https://api.limoexpress.me/api/integration/booking-types', array(
            'headers' => array(
                'Accept'        => 'application/json',
                'Authorization' => 'Bearer ' . $token,
            ),
            'timeout' => 10,
        ) );

        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            return array();
        }

        $body  = json_decode( wp_remote_retrieve_body( $response ), true );
        $types = array();

        if ( ! empty( $body['data'] ) && is_array( $body['data'] ) ) {
            foreach ( $body['data'] as $t ) {
                if ( ! empty( $t['id'] ) ) {
                    $types[] = array(
                        'id'   => sanitize_text_field( $t['id'] ),
                        'name' => sanitize_text_field( $t['name'] ?? $t['title'] ?? 'Standard' ),
                    );
                }
            }
        }

        set_transient( self::CACHE_TYPES, $types, HOUR_IN_SECONDS );
        return $types;
    }

    /**
     * Récupère la liste des statuts de réservation depuis LimoExpress (Simple GET propre)
     */
    public static function get_booking_statuses( $force_refresh = false ) {
        if ( ! $force_refresh ) {
            $cached = get_transient( self::CACHE_STATUSES );
            if ( false !== $cached && is_array( $cached ) ) {
                return $cached;
            }
        }

        $settings = get_option( 'etb_general_settings', array() );
        $token    = $settings['limo_api_token'] ?? '';
        if ( empty( $token ) ) {
            return array();
        }

        $response = wp_remote_get( 'https://api.limoexpress.me/api/integration/booking-statuses', array(
            'headers' => array(
                'Accept'        => 'application/json',
                'Authorization' => 'Bearer ' . $token,
            ),
            'timeout' => 10,
        ) );

        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            return array();
        }

        $body     = json_decode( wp_remote_retrieve_body( $response ), true );
        $statuses = array();

        if ( ! empty( $body['data'] ) && is_array( $body['data'] ) ) {
            foreach ( $body['data'] as $s ) {
                if ( ! empty( $s['id'] ) ) {
                    $statuses[] = array(
                        'id'   => sanitize_text_field( $s['id'] ),
                        'name' => sanitize_text_field( $s['name'] ?? $s['title'] ?? 'Statut' ),
                    );
                }
            }
        }

        set_transient( self::CACHE_STATUSES, $statuses, HOUR_IN_SECONDS );
        return $statuses;
    }

    /**
     * Recherche ou crée automatiquement le client voyageur dans LimoExpress (Méthode PUT officielle isolée)
     *
     * @param array $data       Données du formulaire
     * @param array $settings   Réglages généraux
     * @param int   $booking_id ID de la réservation WordPress
     * @return string UUID du client
     */
    public static function get_or_create_client( $data, $settings, $booking_id = 0 ) {
        $token = $settings['limo_api_token'] ?? '';
        
        // Client de secours par défaut (UNIQUEMENT s'il est configuré dans les réglages)
        $default_fallback_id = ! empty( $settings['limo_client_id'] ) ? trim( $settings['limo_client_id'] ) : '';
        if ( empty( $token ) || empty( $data['name'] ) ) {
            return $default_fallback_id;
        }

        // 1. Mémoire locale WordPress (Anti-doublon)
        if ( $booking_id ) {
            $saved_client_uuid = get_post_meta( $booking_id, '_etb_limo_client_id', true );
            if ( ! empty( $saved_client_uuid ) ) {
                return trim( $saved_client_uuid );
            }
        }

        $customer_email = ! empty( $data['email'] ) ? strtolower( trim( $data['email'] ) ) : '';
        $customer_phone = ! empty( $data['phone'] ) ? preg_replace( '/[^0-9]/', '', $data['phone'] ) : '';
        // On extrait les 9 derniers chiffres (pour matcher 06... avec +336...)
        $customer_phone_suffix = $customer_phone ? substr( $customer_phone, -9 ) : '';

        // 2. Recherche par e-mail OU téléphone dans la liste locale
        if ( ! empty( $customer_email ) || ! empty( $customer_phone_suffix ) ) {
            // On force le rafraîchissement de la liste (true)
            $existing_clients = self::get_clients( true ); 
            
            if ( ! empty( $existing_clients ) && is_array( $existing_clients ) ) {
                foreach ( $existing_clients as $client ) {
                    $c_email = ! empty( $client['email'] ) ? strtolower( trim( $client['email'] ) ) : '';
                    $c_phone = ! empty( $client['phone'] ) ? preg_replace( '/[^0-9]/', '', $client['phone'] ) : '';
                    $c_phone_suffix = $c_phone ? substr( $c_phone, -9 ) : '';

                    $email_match = ( ! empty( $customer_email ) && $c_email === $customer_email );
                    $phone_match = ( ! empty( $customer_phone_suffix ) && $c_phone_suffix === $customer_phone_suffix );

                    if ( $email_match || $phone_match ) {
                        $found_uuid = trim( $client['id'] );
                        if ( $booking_id ) {
                            update_post_meta( $booking_id, '_etb_limo_client_id', $found_uuid );
                        }
                        return $found_uuid;
                    }
                }
            }

            // 3. Si toujours pas trouvé, on interroge directement l'API LimoExpress par Email
            if ( ! empty( $customer_email ) ) {
                $search_url = 'https://api.limoexpress.me/api/integration/clients?search=' . urlencode( $customer_email );
                $search_res = wp_remote_get( $search_url, array(
                    'headers' => array(
                        'Accept'        => 'application/json',
                        'Authorization' => 'Bearer ' . $token,
                    ),
                    'timeout' => 10,
                ) );

                if ( ! is_wp_error( $search_res ) && 200 === wp_remote_retrieve_response_code( $search_res ) ) {
                    $search_body = json_decode( wp_remote_retrieve_body( $search_res ), true );
                    if ( ! empty( $search_body['data'] ) && is_array( $search_body['data'] ) ) {
                        foreach ( $search_body['data'] as $s_client ) {
                            if ( ! empty( $s_client['email'] ) && strtolower( trim( $s_client['email'] ) ) === $customer_email ) {
                                $found_uuid = trim( $s_client['id'] );
                                if ( $booking_id ) {
                                    update_post_meta( $booking_id, '_etb_limo_client_id', $found_uuid );
                                }
                                return $found_uuid;
                            }
                        }
                    }
                }
            }
        }

        // 3. Création du nouveau client via PUT /api/integration/clients
        $client_payload = array(
            'name'   => sanitize_text_field( $data['name'] ),
            'type'   => 'natural_person',
            'active' => true,
        );

        if ( ! empty( $data['email'] ) ) {
            $client_payload['email'] = sanitize_email( $data['email'] );
        }
        if ( ! empty( $data['phone'] ) ) {
            $client_payload['phone'] = sanitize_text_field( $data['phone'] );
        }
        if ( ! empty( $data['pickup_address'] ) ) {
            $client_payload['address'] = sanitize_text_field( $data['pickup_address'] );
        }

        $response = wp_remote_request( 'https://api.limoexpress.me/api/integration/clients', array(
            'method'  => 'PUT',
            'headers' => array(
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
                'Authorization' => 'Bearer ' . $token,
            ),
            'body'    => wp_json_encode( $client_payload ),
            'timeout' => 10,
        ) );

        if ( is_wp_error( $response ) ) {
            return $default_fallback_id;
        }

        $status_code = wp_remote_retrieve_response_code( $response );
        $raw_body    = wp_remote_retrieve_body( $response );
        $body        = json_decode( $raw_body, true );

        if ( $status_code >= 200 && $status_code < 300 && ! empty( $body['data']['id'] ) ) {
            $new_client_uuid = sanitize_text_field( $body['data']['id'] );
            delete_transient( self::CACHE_CLIENTS );
            if ( $booking_id ) {
                update_post_meta( $booking_id, '_etb_limo_client_id', $new_client_uuid );
            }
            return $new_client_uuid;
        }

        return $default_fallback_id;
    }

    /**
     * Interroge l'API LimoExpress pour récupérer le prix et le statut actuels d'une course
     * Utilisé par la page de paiement pour détecter en direct le prix fixé par le régulateur
     *
     * @param string $limo_booking_id ID ou UUID de la course dans LimoExpress
     * @return array { 'price' => float, 'paid' => bool, 'confirmed' => bool }
     */
    /**
     * Interroge l'API LimoExpress pour récupérer le prix et le statut actuels d'une course
     * Trié par ID décroissant pour matcher immédiatement les courses les plus récentes
     *
     * @param string $limo_booking_id Numéro (ex: 47fb34f1753e20) ou UUID
     * @param int    $wp_booking_id   ID du dossier WordPress pour matching de secours
     * @return array { 'price' => float, 'paid' => bool, 'confirmed' => bool, 'uuid' => string }
     */
    public static function get_booking_details( $limo_booking_id, $wp_booking_id = 0 ) {
        $result = array(
            'price'     => 0.0,
            'paid'      => false,
            'confirmed' => false,
            'uuid'      => '',
        );

        $settings = get_option( 'etb_general_settings', array() );
        $token    = $settings['limo_api_token'] ?? '';
        if ( empty( $token ) ) {
            return $result;
        }

        // Requête sur les 10 dernières réservations triées par ID décroissant
        $url = 'https://api.limoexpress.me/api/integration/bookings?order_by=id&order=desc&per_page=10';

        $response = wp_remote_get( $url, array(
            'headers' => array(
                'Accept'        => 'application/json',
                'Authorization' => 'Bearer ' . $token,
            ),
            'timeout' => 15,
        ) );

        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            return $result;
        }

        $body  = json_decode( wp_remote_retrieve_body( $response ), true );
        $items = $body['data'] ?? array();

        if ( ! empty( $items ) && is_array( $items ) ) {
            $target_num = trim( (string) $limo_booking_id );
            $wp_needle  = $wp_booking_id ? ( '#' . $wp_booking_id ) : '';

            foreach ( $items as $item ) {
                $item_id       = $item['id'] ?? '';
                $item_num      = $item['number'] ?? '';
                $item_internal = $item['internal_number'] ?? '';
                $item_note     = $item['note_for_driver'] ?? $item['note'] ?? '';

                // Matching par internal_number (ex: 203/2026), par number hexadécimal, par UUID, ou par tag WP #ID dans la note
                $is_match = ( ! empty( $target_num ) && ( $item_internal === $target_num || $item_num === $target_num || $item_id === $target_num ) )
                         || ( ! empty( $wp_needle ) && false !== strpos( $item_note, $wp_needle ) );

                if ( $is_match ) {
                    $result['price']     = floatval( $item['price'] ?? 0.0 );
                    $result['paid']      = ! empty( $item['paid'] );
                    $result['confirmed'] = ! empty( $item['confirmed'] );
                    $result['uuid']      = $item_id;
                    $result['limo_note'] = $item['note'] ?? ''; // <-- NOUVEAU: Récupération de la note LimoExpress
                    break;
                }
            }
        }

        return $result;
    }
}
