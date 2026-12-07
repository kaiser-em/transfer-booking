<?php
if ( ! defined( 'ABSPATH' ) ) exit;

$gen_settings = get_option( 'etb_general_settings', array() );

// 1. Récupération des infos entreprise partagées
$company = etb_get_company_info();
$currency_symbol = $company['currency_symbol'];
$company_legal_name = $company['legal_name'];
$company_subtitle   = $company['subtitle'];
$company_addr_1     = $company['address_line1'];
$company_addr_2     = $company['address_line2'];

// Jetons de sécurité anti-spam
$sec_token = class_exists( 'ETB_Security' ) ? ETB_Security::generate_timestamp_token() : array( 'time' => time(), 'token' => '' );

// 2. Lecture sécurisée du Quote Token (?ref=q_XXXX)
$ref_token  = ! empty( $_GET['ref'] ) ? sanitize_key( wp_unslash( $_GET['ref'] ) ) : '';
$quote_data = ! empty( $ref_token ) ? get_transient( 'etb_quote_' . $ref_token ) : false;

$has_quote = ( is_array( $quote_data ) && ! empty( $quote_data['vehicle_id'] ) );

// Détection anticipée du mode édition (retour depuis la page de paiement) afin
// de pouvoir reconstruire le contexte si le Quote Token ?ref= a expiré ou manque.
$etb_edit_ref        = ! empty( $_GET['edit_ref'] ) ? sanitize_key( wp_unslash( $_GET['edit_ref'] ) ) : '';
$etb_edit_nonce      = ! empty( $_GET['edit_nonce'] ) ? sanitize_key( wp_unslash( $_GET['edit_nonce'] ) ) : '';
$etb_edit_booking_id = 0;
$etb_is_editing      = false;

if ( ! empty( $etb_edit_ref ) && ! empty( $etb_edit_nonce ) ) {
	$pay_data = get_transient( 'etb_pay_' . $etb_edit_ref );

	if ( is_array( $pay_data )
		 && ! empty( $pay_data['edit_nonce'] )
		 && hash_equals( $pay_data['edit_nonce'], $etb_edit_nonce ) ) {

		$candidate_id = absint( $pay_data['booking_id'] );
		$stored_email = $pay_data['client_email'] ?? '';
		$stored_phone = $pay_data['client_phone'] ?? '';

		if ( $candidate_id > 0
			 && 'tour_booking' === get_post_type( $candidate_id )
			 && 'pending' === get_post_status( $candidate_id ) ) {
			$etb_edit_booking_id = $candidate_id;
			$etb_is_editing      = true;
		}
	}
}

// Détection prioritaire du panier Multi-Trajets (Quote Token ou repli édition)
$is_multi_trip = ( $has_quote && ! empty( $quote_data['is_multi_trip'] ) && ! empty( $quote_data['trips'] ) );
$trips_list    = $is_multi_trip ? (array) $quote_data['trips'] : array();
if ( ! $is_multi_trip && $etb_is_editing && '1' === (string) get_post_meta( $etb_edit_booking_id, '_etb_is_multi_trip', true ) ) {
	$saved_trips = get_post_meta( $etb_edit_booking_id, '_etb_order_trips', true );
	if ( is_array( $saved_trips ) && ! empty( $saved_trips ) ) {
		$is_multi_trip = true;
		$trips_list    = $saved_trips;
	}
}

// Paramètres URL en repli si le Quote Token est absent, invalide ou incomplet
$get_str = function ( $key, $default = '' ) {
	return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $default;
};

// Données socles : Quote Token > Repli booking édité > Paramètres URL > Défauts
$edit_vehicles = $etb_is_editing ? (array) get_post_meta( $etb_edit_booking_id, '_etb_vehicles', true ) : array();
$edit_vid      = $etb_is_editing && ! empty( $edit_vehicles ) ? absint( array_key_first( $edit_vehicles ) ) : 0;

$trip_mode    = $has_quote && ! empty( $quote_data['mode'] ) ? $quote_data['mode'] : ( $etb_is_editing ? ( get_post_meta( $etb_edit_booking_id, '_etb_service_type', true ) ?: $get_str( 'mode', 'transfer' ) ) : $get_str( 'mode', 'transfer' ) );
$pickup_addr  = $has_quote && ! empty( $quote_data['pickup'] ) ? $quote_data['pickup'] : ( $etb_is_editing ? (string) get_post_meta( $etb_edit_booking_id, '_etb_pickup_address', true ) : $get_str( 'pickup' ) );
$dropoff_addr = $has_quote && isset( $quote_data['dropoff'] ) && '' !== $quote_data['dropoff'] ? $quote_data['dropoff'] : ( $etb_is_editing ? (string) get_post_meta( $etb_edit_booking_id, '_etb_dropoff_info', true ) : $get_str( 'dropoff' ) );
$duration_val = $has_quote && ! empty( $quote_data['duration'] ) ? $quote_data['duration'] : ( $etb_is_editing ? ( get_post_meta( $etb_edit_booking_id, '_etb_duration_hours', true ) ?: $get_str( 'duration', 4 ) ) : $get_str( 'duration', 4 ) );
$date_val     = $has_quote && ! empty( $quote_data['date'] ) ? $quote_data['date'] : ( $etb_is_editing ? (string) get_post_meta( $etb_edit_booking_id, '_etb_booking_date', true ) : $get_str( 'date' ) );
$time_val     = $has_quote && ! empty( $quote_data['time'] ) ? $quote_data['time'] : ( $etb_is_editing ? (string) get_post_meta( $etb_edit_booking_id, '_etb_booking_time', true ) : $get_str( 'time' ) );
$vehicle_id   = $has_quote && ! empty( $quote_data['vehicle_id'] ) ? absint( $quote_data['vehicle_id'] ) : ( $edit_vid ?: absint( $_GET['vehicle_id'] ?? 0 ) );
$vehicle_name = $has_quote && ! empty( $quote_data['vehicle_name'] ) ? $quote_data['vehicle_name'] : '';
$vehicle_img  = $has_quote && ! empty( $quote_data['vehicle_img'] ) ? $quote_data['vehicle_img'] : '';
if ( '' === $vehicle_name && $vehicle_id > 0 && 'tour_vehicle' === get_post_type( $vehicle_id ) ) {
	$v_label      = class_exists( 'ETB_Vehicle_Labels' ) ? ETB_Vehicle_Labels::get_by_id( $vehicle_id ) : array( 'name' => get_the_title( $vehicle_id ) );
	$vehicle_name = $v_label['name'] ?? get_the_title( $vehicle_id );
	if ( '' === $vehicle_img ) {
		$vehicle_img = get_the_post_thumbnail_url( $vehicle_id, 'full' ) ?: '';
	}
}
if ( '' === $vehicle_name ) {
	$vehicle_name = 'Mercedes-Benz Fleet';
}
$pax_count    = $has_quote ? ( $quote_data['pax'] ?? 3 ) : ( $vehicle_id > 0 ? absint( get_post_meta( $vehicle_id, '_etb_max_pax', true ) ?: 3 ) : 3 );
$bag_count    = $has_quote ? ( $quote_data['bag'] ?? 2 ) : ( $vehicle_id > 0 ? absint( get_post_meta( $vehicle_id, '_etb_max_baggage', true ) ?: 2 ) : 2 );
$price_val    = $has_quote && isset( $quote_data['price'] ) ? $quote_data['price'] : ( $etb_is_editing ? ( '1' === (string) get_post_meta( $etb_edit_booking_id, '_etb_is_quote', true ) ? 'Custom Quote' : get_post_meta( $etb_edit_booking_id, '_etb_base_price', true ) ) : $get_str( 'price', 0 ) );

$formatted_price = ( 'Custom Quote' === $price_val || floatval( $price_val ) <= 0 )
	? ETB_I18n::t( 'Custom Quote' )
	: ( number_format_i18n( floatval( $price_val ), 2 ) . ' ' . $currency_symbol );

// Formatage de la date du premier trajet (fuseau du plugin)
$formatted_datetime_display = '—';
if ( ! empty( $date_val ) ) {
	$dt_timestamp = function_exists( 'etb_parse_pickup_timestamp' ) ? etb_parse_pickup_timestamp( $date_val, $time_val ?: '09:00' ) : strtotime( $date_val );
	$formatted_datetime_display = $dt_timestamp ? ETB_I18n::date( 'd M. Y', $dt_timestamp ) : $date_val;
	if ( ! empty( $time_val ) ) {
		$formatted_datetime_display .= ETB_I18n::t( ' at ' ) . $time_val;
	}
}

// 3. DÉTECTION D'URGENCE (< min_delay), UPON REQUEST & CUSTOM QUOTE SUR TOUT LE PANIER
$min_delay_hours   = function_exists( 'etb_get_min_delay_hours' ) ? etb_get_min_delay_hours() : ( ! empty( $gen_settings['min_delay'] ) ? absint( $gen_settings['min_delay'] ) : 24 );
$is_urgent_booking = ( '1' === $get_str( 'is_urgent' ) ) || ( $etb_is_editing && '1' === (string) get_post_meta( $etb_edit_booking_id, '_etb_is_urgent', true ) );
$is_upon_request   = ( $has_quote && ! empty( $quote_data['is_upon_request'] ) )
	|| ( '1' === $get_str( 'is_upon_request' ) )
	|| ( function_exists( 'etb_is_vehicle_upon_request' ) && etb_is_vehicle_upon_request( $vehicle_id, $trip_mode ) );
$is_custom_quote   = ( 'Custom Quote' === $price_val || floatval( $price_val ) <= 0 );
$now_timestamp     = time();

if ( $is_multi_trip && ! empty( $trips_list ) ) {
	// Analyse de chaque course du panier
	foreach ( $trips_list as $t ) {
		$t_date = $t['date'] ?? '';
		$t_time = ! empty( $t['time'] ) ? trim( $t['time'] ) : '09:00';
		if ( ! empty( $t_date ) && function_exists( 'etb_is_pickup_urgent' ) && etb_is_pickup_urgent( $t_date, $t_time, $min_delay_hours, $now_timestamp ) ) {
			$is_urgent_booking = true;
		}
		$t_vid  = absint( $t['vehicle_id'] ?? 0 );
		$t_mode = $t['mode'] ?? $trip_mode;
		if ( ! empty( $t['is_upon_request'] ) || ( function_exists( 'etb_is_vehicle_upon_request' ) && etb_is_vehicle_upon_request( $t_vid, $t_mode ) ) ) {
			$is_upon_request = true;
		}
		if ( 'Custom Quote' === ( $t['price'] ?? '' ) || ! empty( $t['is_quote'] ) || floatval( $t['price'] ?? 0 ) <= 0 ) {
			$is_custom_quote = true;
		}
	}
} elseif ( ! empty( $date_val ) ) {
	$time_raw = ! empty( $time_val ) ? trim( $time_val ) : '09:00';
	if ( function_exists( 'etb_is_pickup_urgent' ) && etb_is_pickup_urgent( $date_val, $time_raw, $min_delay_hours, $now_timestamp ) ) {
		$is_urgent_booking = true;
	}
}

// Flux de validation manuelle : désactive paiement immédiat, pourboires et bouton "Book & Pay"
$is_manual_approval_flow = ( $is_urgent_booking || $is_upon_request || $is_custom_quote );
$hide_tip_section        = $is_manual_approval_flow;

// 4. TEMPS D'ATTENTE GRATUIT DYNAMIQUE (Valeur par défaut garantie)
$dynamic_wait_time_text = ETB_I18n::t( '15 min free wait time included' );
$airport_regex          = '/\b(airport|aeroport|aéroport|terminal|aeropuerto|flughafen|nce|cdg|ory|heathrow|gatwick|jfk)\b/iu';
$has_airport_pickup     = false;
$has_airport_dropoff    = false;
$has_city_pickup        = false;
$has_city_dropoff       = false;
$is_airport_to_airport  = false;

if ( $is_multi_trip && ! empty( $trips_list ) ) {
    foreach ( $trips_list as $t ) {
        $p = $t['pickup'] ?? '';
        $d = $t['dropoff'] ?? '';
        if ( preg_match( $airport_regex, $p ) ) {
            $has_airport_pickup = true;
        } else {
            $has_city_pickup = true;
        }
        if ( preg_match( $airport_regex, $d ) ) {
            $has_airport_dropoff = true;
        } else {
            $has_city_dropoff = true;
        }
    }
} else {
    $has_airport_pickup  = (bool) preg_match( $airport_regex, $pickup_addr );
    $has_airport_dropoff = (bool) preg_match( $airport_regex, $dropoff_addr );
    $has_city_pickup     = ! $has_airport_pickup;
    $has_city_dropoff    = ! $has_airport_dropoff;
}

$is_airport_to_airport = $has_airport_pickup && $has_airport_dropoff;

if ( $is_airport_to_airport ) {
    $dynamic_wait_time_text = ETB_I18n::t( 'Flight tracking + 1 hour free wait (airport to airport)' );
} elseif ( $has_airport_pickup && ! $has_city_pickup ) {
    $dynamic_wait_time_text = ETB_I18n::t( 'Flight tracking + 1 hour free wait' );
} elseif ( $has_airport_pickup && $has_city_pickup ) {
    $dynamic_wait_time_text = ETB_I18n::t( '1 hour for airport pickups · 15 min for city transfers' );
} else {
    $dynamic_wait_time_text = ETB_I18n::t( '15 min free wait time included' );
}

// 5. DÉLAI D'ANNULATION GRATUITE SELON LE(S) VÉHICULE(S) ET LE MODE (Transfert / À l'heure)
// Multi-trajets : on retient le délai le plus restrictif (minimum) du panier.
// Chaque véhicule est évalué selon son propre mode (transfer / hourly).
$free_cancel_hours  = 2;
$cancel_vehicle_ids = array();
$trip_modes         = array(); // vehicle_id => mode

if ( $is_multi_trip && ! empty( $trips_list ) ) {
    foreach ( $trips_list as $t ) {
        $vid = absint( $t['vehicle_id'] ?? 0 );
        $md  = isset( $t['mode'] ) ? sanitize_text_field( $t['mode'] ) : $trip_mode;
        if ( $vid ) {
            $cancel_vehicle_ids[] = $vid;
            $trip_modes[$vid]     = $md;
        }
    }
}
if ( empty( $cancel_vehicle_ids ) && $vehicle_id ) {
    $cancel_vehicle_ids[] = absint( $vehicle_id );
    $trip_modes[absint( $vehicle_id )] = $trip_mode;
}
$cancel_vehicle_ids = array_unique( $cancel_vehicle_ids );
if ( ! empty( $cancel_vehicle_ids ) ) {
    $cancel_vals = array();
    foreach ( $cancel_vehicle_ids as $vid ) {
        $trip_md  = isset( $trip_modes[$vid] ) ? $trip_modes[$vid] : $trip_mode;
        $meta_key = ( 'hourly' === $trip_md ) ? '_etb_free_cancel_hours_hourly' : '_etb_free_cancel_hours_transfer';
        $m        = get_post_meta( $vid, $meta_key, true );
        // Fallback sur l'ancienne clé pour la rétrocompatibilité
        if ( '' === $m ) {
            $m = get_post_meta( $vid, '_etb_free_cancel_hours', true );
        }
        $cancel_vals[] = ( '' === $m ) ? 2 : max( 0, absint( $m ) );
    }
    $free_cancel_hours = min( $cancel_vals );
}

// ($etb_is_editing et $etb_edit_booking_id déjà résolus plus haut pour le repli)
$etb_fill = array();
if ( $etb_is_editing ) {
    $customer_full = get_post_meta( $etb_edit_booking_id, '_etb_customer_name', true );
    $name_parts    = explode( ' ', $customer_full, 2 );
    $etb_fill['first_name'] = $name_parts[0] ?? '';
    $etb_fill['last_name']  = $name_parts[1] ?? '';
    $etb_fill['email']      = get_post_meta( $etb_edit_booking_id, '_etb_customer_email', true );
    $etb_fill['phone']      = get_post_meta( $etb_edit_booking_id, '_etb_customer_phone', true );
    $etb_fill['flight']     = get_post_meta( $etb_edit_booking_id, '_etb_flight_number', true );
    $etb_fill['sign']       = get_post_meta( $etb_edit_booking_id, '_etb_waiting_board_text', true );
    $etb_fill['occasion']   = get_post_meta( $etb_edit_booking_id, '_etb_occasion', true );

    // Note : on repart de la note brute du client. Les anciennes réservations n'ont que
    // `_etb_note`, qui contient aussi les mentions ajoutées automatiquement (pourboire,
    // sièges enfants) : on les retire pour ne pas les dupliquer à la re-soumission.
    $etb_raw_note = (string) get_post_meta( $etb_edit_booking_id, '_etb_customer_note', true );
    if ( '' === trim( $etb_raw_note ) ) {
        $etb_raw_note = (string) get_post_meta( $etb_edit_booking_id, '_etb_note', true );
        $etb_raw_note = preg_replace( '/\n?💸\s*POURBOIRE CHAUFFEUR INCLUS\s*:[^\n]*/u', '', $etb_raw_note );
        $etb_raw_note = preg_replace( '/\n?👶\s*SIÈGES ENFANTS REQUIS\s*:[^\n]*/u', '', $etb_raw_note );
        $etb_raw_note = trim( (string) $etb_raw_note );
    }
    $etb_fill['notes']      = $etb_raw_note;

    // Pourboire choisi (0 = None, 10/15/20 = pourcentage)
    $etb_fill['tip']        = absint( get_post_meta( $etb_edit_booking_id, '_etb_tip_percentage', true ) );
    $etb_fill['pax']        = get_post_meta( $etb_edit_booking_id, '_etb_adults', true );
    $etb_fill['bag']        = get_post_meta( $etb_edit_booking_id, '_etb_checked_luggage', true );
    $etb_fill['medium']     = get_post_meta( $etb_edit_booking_id, '_etb_medium_luggage', true );
    $etb_fill['cabin']      = get_post_meta( $etb_edit_booking_id, '_etb_cabin_bags', true );
    $etb_fill['baby']       = get_post_meta( $etb_edit_booking_id, '_etb_baby_seat_count', true );
    $etb_fill['booster']    = get_post_meta( $etb_edit_booking_id, '_etb_booster_seat_count', true );
}
?>

<div class="etb-checkout-wrapper" id="etb-checkout-app">
    
    <!-- En-tête de retour & Switcher Thème -->
    <div class="etb-checkout-top-nav" style="display: flex; justify-content: space-between; align-items: flex-start;">
        <div>
            <?php
            // IMPORTANT : esc_url() supprime les URL "javascript:" (href vide => rechargement
            // du checkout et perte des champs). On utilise donc toujours une URL réelle.
            $etb_transfer_url = class_exists( 'Elite_Transfer_Booking' )
                ? Elite_Transfer_Booking::get_transfer_page_url()
                : home_url( '/' );

            // En mode édition, on transmet le jeton de devis (?ref=...) pour que la page
            // de transfert pré-remplisse pickup, dropoff, date, heure, durée et véhicule.
            // On transmet aussi le contexte d'édition (edit_ref + edit_nonce) pour que la
            // nouvelle soumission mette à jour la réservation existante au lieu d'en créer une.
            $etb_back_url = $etb_transfer_url;
            if ( $etb_is_editing ) {
                $etb_back_url = add_query_arg(
                    array(
                        'ref'        => $ref_token,
                        'edit_ref'   => $etb_edit_ref,
                        'edit_nonce' => $etb_edit_nonce,
                    ),
                    $etb_transfer_url
                );
            }

            $etb_back_label = ( $etb_is_editing ) ? ETB_I18n::t( 'Back to Vehicle Selection' ) : ETB_I18n::t( 'Edit Ride Details' );

            // Hors mode édition : on garde le retour arrière quand c'est possible,
            // avec une URL de secours valide si l'historique est vide.
            $etb_back_onclick = $etb_is_editing ? '' : 'if (window.history.length > 1) { window.history.back(); return false; }';
            ?>
            <a href="<?php echo esc_url( $etb_back_url ); ?>" class="etb-checkout-back-link" aria-label="<?php echo esc_attr( $etb_back_label ); ?>"<?php echo $etb_back_onclick ? ' onclick="' . esc_attr( $etb_back_onclick ) . '"' : ''; ?>>
                <svg class="etb-back-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
                <span><?php echo esc_html( $etb_back_label ); ?></span>
            </a>
            <h1 class="etb-checkout-page-title"><?php echo esc_html( ETB_I18n::t( 'Finalize Your Reservation' ) ); ?></h1>
        </div>

        <!-- BOUTON SWITCHER THÈME (PILULE COULISSANTE VIP) -->
        <button type="button" class="etb-theme-toggle-btn etb-theme-switch" aria-label="<?php echo esc_attr( ETB_I18n::t( 'Toggle theme' ) ); ?>">
            <span class="etb-switch-track">
                <svg class="etb-icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line>
                </svg>
                <svg class="etb-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
                </svg>
                <span class="etb-switch-thumb"></span>
            </span>
        </button>
    </div>

    <!-- Formulaire englobant les 2 colonnes -->
    <form id="etb-checkout-form" onsubmit="return false;">

        <!-- Champs de sécurité invisibles immunisés contre l'Autofill -->
        <div style="position: absolute !important; left: -9999px !important; opacity: 0 !important; width: 0 !important; height: 0 !important; overflow: hidden !important;" aria-hidden="true">
            <?php echo class_exists( 'ETB_Security' ) ? ETB_Security::get_honeypot_html() : ''; ?>
            <input type="text" name="etb_antibot_check" value="" tabindex="-1" autocomplete="new-password" aria-hidden="true">
            <input type="hidden" name="etb_sec_time" value="<?php echo esc_attr( $sec_token['time'] ); ?>">
            <input type="hidden" name="etb_sec_token" value="<?php echo esc_attr( $sec_token['token'] ); ?>">
        </div>

        <!-- Données de trajet scellées côté serveur -->
        <input type="hidden" name="etb_quote_ref" id="etb-chk-quote-ref" value="<?php echo esc_attr( $ref_token ); ?>">
        <input type="hidden" name="etb_trip_mode" id="etb-chk-mode" value="<?php echo esc_attr( $trip_mode ); ?>">
        <input type="hidden" name="etb_pickup_address" id="etb-chk-pickup" value="<?php echo esc_attr( $pickup_addr ); ?>">
        <input type="hidden" name="etb_dropoff_address" id="etb-chk-dropoff" value="<?php echo esc_attr( $dropoff_addr ); ?>">
        <input type="hidden" name="etb_duration" id="etb-chk-duration" value="<?php echo esc_attr( $duration_val ); ?>">
        <input type="hidden" name="etb_date" id="etb-chk-date" value="<?php echo esc_attr( $date_val ); ?>">
        <input type="hidden" name="etb_time" id="etb-chk-time" value="<?php echo esc_attr( $time_val ); ?>">
        <input type="hidden" name="etb_vehicle_id" id="etb-chk-vehicle-id" value="<?php echo esc_attr( $vehicle_id ); ?>">
        <input type="hidden" name="etb_calculated_price" id="etb-chk-price" value="<?php echo esc_attr( $price_val ); ?>">
        <input type="hidden" name="etb_is_urgent" id="etb-chk-is-urgent" value="<?php echo $is_urgent_booking ? '1' : '0'; ?>">
        <input type="hidden" name="etb_is_upon_request" id="etb-chk-is-upon-request" value="<?php echo $is_upon_request ? '1' : '0'; ?>">
        <input type="hidden" name="etb_is_multi_trip" id="etb-chk-is-multi-trip" value="<?php echo $is_multi_trip ? '1' : '0'; ?>">
        <?php if ( $etb_is_editing ) : ?>
        <input type="hidden" name="etb_edit_ref" id="etb-chk-edit-ref" value="<?php echo esc_attr( $etb_edit_ref ); ?>">
        <input type="hidden" name="etb_edit_nonce" id="etb-chk-edit-nonce" value="<?php echo esc_attr( $etb_edit_nonce ); ?>">
        <?php endif; ?>
        <!-- ============================================================== -->
        <!-- LE CONTENEUR 2 COLONNES (CSS GRID)                             -->
        <!-- ============================================================== -->
        <div class="etb-checkout-layout">
            
            <!-- ────────────────────────────────────────────────────────── -->
            <!-- COLONNE 1 : GAUCHE (Formulaire en 2 Étapes in-place)       -->
            <!-- ────────────────────────────────────────────────────────── -->
            <div class="etb-checkout-left-col">
                
                <!-- ══════════════════════════════════════════════════════════ -->
                <!-- ÉTAPE 1 : COORDONNÉES, VOL ET DEMANDES DU PASSAGER         -->
                <!-- ══════════════════════════════════════════════════════════ -->
                <div class="etb-chk-step-panel" id="etb-chk-step-1">
                    
                    <!-- SECTION 1 : ACCUEIL AÉROPORT INTELLIGENT -->
                    <div class="etb-checkout-card" id="etb-chk-airport-card" style="display: none;">
                        <div class="etb-checkout-card-header">
                            <span class="etb-chk-badge-icon">
                                <!-- Avion qui atterrit : Airport Arrival -->
                                <span class="etb-chk-airport-ico etb-chk-airport-ico--arrival">
                                    <svg width="35" height="35" viewBox="-18.4 -18.7 136.8 136.8" fill="currentColor" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                                        <path d="m96.875 81.25c0 0.82812-0.32812 1.625-0.91406 2.2109-0.58594 0.58594-1.3828 0.91406-2.2109 0.91406h-56.25c-1.7266 0-3.125-1.3984-3.125-3.125s1.3984-3.125 3.125-3.125h56.25c0.82812 0 1.625 0.32812 2.2109 0.91406 0.58594 0.58594 0.91406 1.3828 0.91406 2.2109zm-13.578-9.4922-66.789-14.809v0.003906c-3.2344-0.70312-6.1484-2.4336-8.3125-4.9375-2.1641-2.5-3.4531-5.6367-3.6797-8.9375l-1.3711-18.668c-0.14453-1.9492 0.64062-3.8516 2.1211-5.1328 1.4805-1.2773 3.4766-1.7812 5.3867-1.3555l7.9297 1.7539-0.003906 0.003907c0.96094 0.21094 1.7656 0.86328 2.1719 1.7578l5.6641 12.508 8.7812 1.9453-2.582-13.672h-0.003906c-0.38281-2.043 0.28125-4.1406 1.7734-5.5898 1.4922-1.4453 3.6133-2.0469 5.6445-1.5977l7.4141 1.6445v0.003907c0.89062 0.19531 1.6523 0.77344 2.0781 1.5781l12.605 23.605 14.559 3.2266h-0.003906c3.9766 0.88281 7.4414 3.3086 9.6289 6.7461 2.1914 3.4336 2.9258 7.5977 2.043 11.578l-1.3242 5.9727c-0.31641 1.4258-1.5859 2.4453-3.0508 2.4453-0.22656 0-0.45703-0.023437-0.67969-0.074219zm-2.2578-16.566c-1.293-2.043-3.3477-3.4805-5.7109-4l-15.961-3.5352c-0.88672-0.19922-1.6484-0.77734-2.0781-1.582l-12.605-23.605-6.0117-1.332 3.543 18.254c0.19531 1.0312-0.14062 2.0898-0.89453 2.8203-0.75391 0.73437-1.8242 1.0352-2.8516 0.80859l-14.93-3.3086c-0.96094-0.21094-1.7656-0.86328-2.1719-1.7578l-5.6641-12.512-6.4102-1.418 1.4531 18.598c0.27734 4.0195 3.1758 7.3711 7.1133 8.2266l63.742 14.133 0.64844-2.9219h-0.003906c0.53125-2.3594 0.097656-4.832-1.207-6.8672z"/>
                                    </svg>
                                </span>
                                <!-- Avion qui décolle : Airport Drop-off -->
                                <span class="etb-chk-airport-ico etb-chk-airport-ico--departure">
                                    <svg width="35" height="35" viewBox="-100 -100 2200 2200" fill="currentColor" stroke="currentColor" stroke-width="32" stroke-linejoin="round" stroke-linecap="round" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                                        <path d="M282.27,1235.8l314.52,178.25c10.51,5.95,22.14,8.88,33.75,8.88c14.43,0,28.81-4.55,40.87-13.52L1712,635.15c37.09-27.58,45.3-80.56,18.32-118.09c-12.24-17.04-30.28-28.92-50.74-33.47c-128.76-28.53-263.3,0.25-369.09,78.96l-270.68,200.46L588.05,612.95c-19.32-6.42-40.55-3-56.79,9.14l-74.8,55.65c-9.85,7.33-15.38,19.04-14.77,31.3c0.6,12.27,7.23,23.37,17.74,29.71l339.48,204.79l-241.79,187.32c-3.35,2.58-7.72,3.34-11.76,1.98l-108.33-36.54c-23.06-7.81-48.52-3.76-68.05,10.78l-90.53,67.36c-9.99,7.42-15.47,19.27-14.71,31.69C264.52,1218.56,271.44,1229.64,282.27,1235.8z M391.76,1137.7c6.31-4.68,13.88-7.13,21.54-7.13c3.88,0,7.77,0.63,11.54,1.89L533.15,1169c16.19,5.44,33.85,2.46,47.34-7.98l252.65-195.74c7.59-5.65,11.85-14.65,11.4-24.1c-0.46-9.45-5.56-18.02-13.68-22.93l-351.63-209.9l74.82-55.66c6.26-4.68,14.46-6.04,21.97-3.52l451.76,150.07c12.31,4.08,25.94,1.92,36.4-5.86l269.08-200.21c96.91-72.1,220.16-98.41,338.05-72.31c11.3,2.5,21.26,9.06,28.02,18.47c14.89,20.72,10.36,49.98-10.12,65.2L648.64,1378.8c-9.61,7.16-22.55,7.97-33.03,2.04l-314.37-175.78L391.76,1137.7z"/>
                                        <path d="M1753.53,1489.02H246.47c-10.54,0-19.08,8.54-19.08,19.08c0,10.54,8.54,19.08,19.08,19.08h1507.06c10.54,0,19.08-8.54,19.08-19.08C1772.61,1497.56,1764.07,1489.02,1753.53,1489.02z"/>
                                    </svg>
                                </span>
                            </span>
                            <div>
                                <h3 id="etb-chk-airport-title"><?php echo esc_html( ETB_I18n::t( 'Airport Arrival' ) ); ?></h3>
                                <p id="etb-chk-airport-desc"><?php echo esc_html( ETB_I18n::t( 'Real-time flight tracking included.' ) ); ?></p>
                            </div>
                        </div>
                        
                        <div id="etb-chk-airport-grid" class="etb-chk-grid-2">
                            <!-- Champ vol Pickup -->
                            <div id="etb-chk-flight-field-pickup">
                                <div class="etb-floating-field">
                                    <label for="etb-flight-number" id="etb-chk-flight-label"><?php echo esc_html( ETB_I18n::t( 'Flight Number' ) ); ?></label>
                                    <input type="text" name="etb_flight_number" id="etb-flight-number" placeholder="<?php echo esc_attr( ETB_I18n::t( 'e.g: DL0024' ) ); ?>" autocomplete="off">
                                </div>
                                <small class="etb-chk-hint" id="etb-chk-flight-hint"><?php echo esc_html( ETB_I18n::t( '1 hour free waiting time included after landing.' ) ); ?></small>
                            </div>
                            <!-- Champ vol Drop-off -->
                            <div id="etb-chk-flight-field-dropoff">
                                <div class="etb-floating-field">
                                    <label for="etb-flight-number-dropoff" id="etb-chk-flight-label-dropoff"><?php echo esc_html( ETB_I18n::t( 'Flight Number' ) ); ?></label>
                                    <input type="text" name="etb_flight_number_dropoff" id="etb-flight-number-dropoff" placeholder="<?php echo esc_attr( ETB_I18n::t( 'e.g. DL0024 or Terminal 2' ) ); ?>" autocomplete="off">
                                </div>
                                <small class="etb-chk-hint" id="etb-chk-flight-hint-dropoff"><?php echo esc_html( ETB_I18n::t( '1 hour free waiting time included after landing.' ) ); ?></small>
                            </div>
                        </div>
                    </div>

                    <!-- SECTION 1B : OCCASIONS (affichée quand la carte aéroport est masquée) -->
                    <div class="etb-checkout-card" id="etb-chk-occasion-card">
                        <div class="etb-checkout-card-header">
                            <span class="etb-chk-badge-icon">
                                <svg width="22" height="22" viewBox="0 0 1024 1024" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><g id="SVGRepo_iconCarrier"><path d="M589.24 201h180.72c50.83 0 92.03 41.2 92.03 92.03v180.72c0 24.41-9.7 47.82-26.96 65.08L543.5 830.36c-25.61 25.61-67.12 25.61-92.73 0L232.62 612.21c-25.61-25.61-25.61-67.12 0-92.73l291.53-291.53a92.04 92.04 0 0 1 65.08-26.96z" fill="currentColor"></path><path d="M701.8 361.2m-70.61 0a70.61 70.61 0 1 0 141.22 0 70.61 70.61 0 1 0-141.22 0Z" fill="#FFFFFF"></path><path d="M415.09 284.68L236.85 462.92c-4.74 4.74-12.74 3.36-15.62-2.69l-20.79-43.74c-12.52-26.34-0.79-57.83 25.93-69.54l177.98-78.02c9.82-4.31 18.34 8.16 10.75 15.74z" fill="currentColor"></path></g></svg>
                            </span>
                            <div>
                                <h3 id="etb-chk-occasion-title"><?php echo esc_html( ETB_I18n::t( 'Occasions' ) ); ?></h3>
                                <p id="etb-chk-occasion-desc"><?php echo esc_html( ETB_I18n::t( 'Optional' ) ); ?></p>
                            </div>
                        </div>
                        
                        <select name="etb_occasion" id="etb-chk-occasion-select" class="etb-chk-occasion-select etb-chk-occasion-native-select" aria-hidden="true" tabindex="-1">
                            <option value="" disabled selected><?php echo esc_html( ETB_I18n::t( 'Select occasion...' ) ); ?></option>
                            <option value="Other"><?php echo esc_html( ETB_I18n::t( 'Other' ) ); ?></option>
                            <option value="Airport"><?php echo esc_html( ETB_I18n::t( 'Airport' ) ); ?></option>
                            <option value="Transfer"><?php echo esc_html( ETB_I18n::t( 'Transfer' ) ); ?></option>
                            <option value="Tour"><?php echo esc_html( ETB_I18n::t( 'Tour' ) ); ?></option>
                            <option value="Corporate"><?php echo esc_html( ETB_I18n::t( 'Corporate' ) ); ?></option>
                            <option value="Wedding"><?php echo esc_html( ETB_I18n::t( 'Wedding' ) ); ?></option>
                            <option value="Bachelor"><?php echo esc_html( ETB_I18n::t( 'Bachelor' ) ); ?></option>
                            <option value="Anniversary"><?php echo esc_html( ETB_I18n::t( 'Anniversary' ) ); ?></option>
                            <option value="Sightseeing"><?php echo esc_html( ETB_I18n::t( 'Sightseeing' ) ); ?></option>
                            <option value="Wine Tour"><?php echo esc_html( ETB_I18n::t( 'Wine Tour' ) ); ?></option>
                            <option value="Perfume tours"><?php echo esc_html( ETB_I18n::t( 'Perfume tours' ) ); ?></option>
                            <option value="Shuttle"><?php echo esc_html( ETB_I18n::t( 'Shuttle' ) ); ?></option>
                            <option value="Other">Other</option>
                            <option value="Airport">Airport</option>
                            <option value="Transfer">Transfer</option>
                            <option value="Tour">Tour</option>
                            <option value="Corporate">Corporate</option>
                            <option value="Wedding">Wedding</option>
                            <option value="Bachelor">Bachelor</option>
                            <option value="Anniversary">Anniversary</option>
                            <option value="Sightseeing">Sightseeing</option>
                            <option value="Wine Tour">Wine Tour</option>
                            <option value="Perfume tours">Perfume tours</option>
                            <option value="Shuttle">Shuttle</option>
                        </select>

                        <?php
                        $etb_occasion_items = array(
                            array(
                                'value' => 'Other',
                                'label' => ETB_I18n::t( 'Other' ),
                                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.9 5.8a1 1 0 0 0 .6.6L20.3 11l-5.8 1.6a1 1 0 0 0-.6.6L12 19l-1.9-5.8a1 1 0 0 0-.6-.6L3.7 11l5.8-1.6a1 1 0 0 0 .6-.6L12 3z"/><circle cx="19" cy="5" r="1"/></svg>',
                            ),
                            array(
                                'value' => 'Airport',
                                'label' => ETB_I18n::t( 'Airport' ),
                                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M17.8 19.2 16 11l3.5-3.5C21 6 21.5 4 21 3c-1-.5-3 0-4.5 1.5L13 8 4.8 6.2c-.5-.1-.9.1-1.1.5l-.3.5c-.2.5-.1 1 .3 1.3L9 12l-2 3H4l-1 1 3 2 2 3 1-1v-3l3-2 3.5 5.3c.3.4.8.5 1.3.3l.5-.2c.4-.3.6-.7.5-1.2z"/></svg>',
                            ),
                            array(
                                'value' => 'Transfer',
                                'label' => ETB_I18n::t( 'Transfer' ),
                                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="18.5" r="2.5"/><circle cx="18" cy="5.5" r="2.5"/><path d="M8.5 18.5H15a3.5 3.5 0 0 0 0-7H9a3.5 3.5 0 0 1 0-7h6.5"/></svg>',
                            ),
                            array(
                                'value' => 'Tour',
                                'label' => ETB_I18n::t( 'Tour' ),
                                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9.5"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg>',
                            ),
                            array(
                                'value' => 'Corporate',
                                'label' => ETB_I18n::t( 'Corporate' ),
                                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8h16v12H4z"/><path d="M10 8v2a1 1 0 0 0 1 1h2a1 1 0 0 0 1-1V8"/><path d="M11 11v1M13 11v1"/></svg>',
                            ),
                            array(
                                'value' => 'Wedding',
                                'label' => ETB_I18n::t( 'Wedding' ),
                                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="9.25" cy="14" r="4.75"/><circle cx="14.75" cy="14" r="4.75"/><path d="M12 6.5 13.75 4 12 2l-1.75 2L12 6.5z"/></svg>',
                            ),
                            array(
                                'value' => 'Bachelor',
                                'label' => ETB_I18n::t( 'Bachelor' ),
                                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M8 21h8"/><path d="M12 14v7"/><path d="M5 4h14l-1.5 6.2A5.5 5.5 0 0 1 12 14a5.5 5.5 0 0 1-5.5-3.8L5 4z"/><path d="M7.5 8h9"/></svg>',
                            ),
                            array(
                                'value' => 'Anniversary',
                                'label' => ETB_I18n::t( 'Anniversary' ),
                                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M19.5 12.572 12 20l-7.5-7.428A5 5 0 1 1 12 6.006a5 5 0 1 1 7.5 6.566z"/></svg>',
                            ),
                            array(
                                'value' => 'Sightseeing',
                                'label' => ETB_I18n::t( 'Sightseeing' ),
                                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3.25"/></svg>',
                            ),
                            array(
                                'value' => 'Wine Tour',
                                'label' => ETB_I18n::t( 'Wine Tour' ),
                                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M8 22h8"/><path d="M12 15v7"/><path d="M12 15a5 5 0 0 0 5-5c0-2-.5-4-2-7H9c-1.5 3-2 5-2 7a5 5 0 0 0 5 5Z"/><path d="M7.3 10h9.4"/></svg>',
                            ),
                            array(
                                'value' => 'Perfume tours',
                                'label' => ETB_I18n::t( 'Perfume tours' ),
                                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22v-5"/><path d="M10 17h4"/><path d="M12 3v5"/><ellipse cx="12" cy="15.5" rx="5" ry="3.5"/><path d="M7 15.5a5 3.5 0 0 1 10 0"/></svg>',
                            ),
                            array(
                                'value' => 'Shuttle',
                                'label' => ETB_I18n::t( 'Shuttle' ),
                                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M8 6v5"/><path d="M14 6v5"/><path d="M2 11h19.5"/><path d="M18 17h2.5a1.5 1.5 0 0 0 1.5-1.5v-2.2a3 3 0 0 0-.4-1.5l-1.9-3.6A3 3 0 0 0 17 6.5H4a2 2 0 0 0-2 2V15a2 2 0 0 0 2 2h1.5"/><circle cx="7.5" cy="17" r="2"/><path d="M9.5 17h5"/><circle cx="16.5" cy="17" r="2"/></svg>',
                            ),
                        );
                        ?>

                        <div class="etb-occasion-select" id="etb-occasion-custom-select" data-placeholder="<?php echo esc_attr( ETB_I18n::t( 'Select occasion...' ) ); ?>" style="min-height: 52px; margin-bottom: 10px;">
                            <button type="button"
                                    class="etb-occasion-trigger"
                                    id="etb-occasion-trigger"
                                    role="combobox"
                                    aria-haspopup="listbox"
                                    aria-expanded="false"
                                    aria-controls="etb-occasion-listbox"
                                    aria-labelledby="etb-chk-occasion-title">
                                <span class="etb-occasion-trigger-main">
                                    <span class="etb-occasion-icon-badge" id="etb-occasion-trigger-icon" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                                    </span>
                                    <span class="etb-occasion-trigger-label is-placeholder" id="etb-occasion-trigger-label"><?php echo esc_html( ETB_I18n::t( 'Select occasion...' ) ); ?></span>
                                </span>
                                <span class="etb-occasion-chevron" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                                </span>
                            </button>

                            <div class="etb-occasion-options" id="etb-occasion-listbox" role="listbox" aria-labelledby="etb-chk-occasion-title">
                                <?php foreach ( $etb_occasion_items as $occ ) : ?>
                                    <button type="button"
                                            class="etb-occasion-option"
                                            role="option"
                                            aria-selected="false"
                                            data-val="<?php echo esc_attr( $occ['value'] ); ?>">
                                        <span class="etb-occasion-option-icon" aria-hidden="true"><?php echo $occ['svg']; ?></span>
                                        <span class="etb-occasion-option-label"><?php echo esc_html( $occ['label'] ); ?></span>
                                        <span class="etb-occasion-option-check" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                        </span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- SECTION 2 : WHO IS RIDING? -->
                    <div class="etb-checkout-card">
                        <div class="etb-checkout-card-header">
                            <span class="etb-chk-badge-icon">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/>
                                    <circle cx="12" cy="7" r="4"/>
                                </svg>
                            </span>
                            <div>
                                <h4 style="color: var(--etb-accent-gold); font-size: 13px; text-transform: lowercase; margin: 0 0 10px 0;"><?php echo esc_html( ETB_I18n::t( 'Passenger Information' ) ); ?></h4>
                                
                            </div>
                        </div>

                        <!-- Bascule Myself vs Guest -->
                        <div class="etb-chk-booker-toggle">
                            <label class="etb-chk-radio-pill active" id="etb-toggle-myself">
                                <input type="radio" name="etb_booker_type" value="myself" checked>
                                <span class="dashicons dashicons-admin-users"></span>
                                <span><?php echo esc_html( ETB_I18n::t( 'I am the passenger' ) ); ?></span>
                            </label>
                            <label class="etb-chk-radio-pill" id="etb-toggle-guest">
                                <input type="radio" name="etb_booker_type" value="guest">
                                <span class="dashicons dashicons-businessman"></span>
                                <span><?php echo esc_html( ETB_I18n::t( 'Booking for someone else' ) ); ?></span>
                            </label>
                        </div>

                        <!-- Coordonnées passager principal (Style Flottant Premium) -->
                        <div class="etb-chk-grid-2" style="margin-top: 18px;">
                            <div>
                                <div class="etb-floating-field">
                                    <label for="etb-passenger-first-name"><?php echo esc_html( ETB_I18n::t( 'First Name *' ) ); ?></label>
                                    <input type="text" name="etb_first_name" id="etb-passenger-first-name" placeholder="<?php echo esc_attr( ETB_I18n::t( 'e.g. Donald' ) ); ?>" required>
                                </div>
                            </div>
                            <div>
                                <div class="etb-floating-field">
                                    <label for="etb-passenger-last-name"><?php echo esc_html( ETB_I18n::t( 'Last Name *' ) ); ?></label>
                                    <input type="text" name="etb_last_name" id="etb-passenger-last-name" placeholder="<?php echo esc_attr( ETB_I18n::t( 'e.g. TRUMP' ) ); ?>" required>
                                </div>
                            </div>
                        </div>

                        <div class="etb-chk-grid-2" style="margin-top: 4px;">
                            <div>
                                <div class="etb-floating-field">
                                    <label for="etb-passenger-email"><?php echo esc_html( ETB_I18n::t( 'Email Address *' ) ); ?></label>
                                    <input type="email" name="etb_email" id="etb-passenger-email" placeholder="email@domain.com" required>
                                </div>
                                <small class="etb-chk-hint"><?php echo esc_html( ETB_I18n::t( 'Ride confirmation and invoice sent here.' ) ); ?></small>
                            </div>
                            <div>
                                <div class="etb-floating-field">
                                    <label for="etb-passenger-phone"><?php echo esc_html( ETB_I18n::t( 'Mobile Phone *' ) ); ?></label>
                                    <input type="tel" name="etb_phone" id="etb-passenger-phone" class="etb-phone-field" placeholder="6 12 34 56 78" required>
                                </div>
                                <small class="etb-chk-hint"><?php echo esc_html( ETB_I18n::t( 'Chauffeur SMS or call before arrival.' ) ); ?></small>
                            </div>
                        </div>

                        <!-- Champ Pancarte Chauffeur (Greeting Sign) calé à 50% sous la colonne Email -->
                        <div class="etb-chk-grid-2">
                            <div class="etb-chk-field" id="etb-chk-sign-field" style="display: none; margin-top: 6px;">
                                <label for="etb-pickup-sign"><?php echo esc_html( ETB_I18n::t( 'Name on Chauffeur Greeting Sign' ) ); ?></label>
                                <input type="text" name="etb_pickup_sign" id="etb-pickup-sign" placeholder="<?php echo esc_attr( ETB_I18n::t( 'e.g. Mr. Bruce Wayne, Acme Corp...' ) ); ?>" autocomplete="off">
                                <small class="etb-chk-hint"><?php echo esc_html( ETB_I18n::t( 'Name displayed on the welcome sign at arrival.' ) ); ?></small>
                            </div>
                        </div>

                        <!-- Bloc Billing Information (toujours visible) + Booker Information (si Guest) -->
                        <div id="etb-guest-booker-fields" style="border-top: 1px dashed var(--etb-border-light); padding-top: 16px; margin-top: 14px;">
                            <h4 id="etb-booker-billing-heading" style="color: var(--etb-accent-gold); font-size: 13px; margin: 0 0 12px 0;"><?php echo esc_html( ETB_I18n::t( 'Billing Information' ) ); ?></h4>

                            <input type="hidden" name="etb_booker_name" id="etb-booker-name" value="">

                            <!-- Champs Booker (affichés uniquement en mode "Booking for someone else") -->
                            <div id="etb-guest-only-fields" style="display: none;">
                                <div class="etb-chk-grid-2">
                                    <div>
                                        <div class="etb-floating-field">
                                            <label for="etb-booker-first-name"><?php echo esc_html( ETB_I18n::t( 'First Name *' ) ); ?></label>
                                            <input type="text" name="etb_booker_first_name" id="etb-booker-first-name" placeholder="<?php echo esc_attr( ETB_I18n::t( 'e.g. Donald' ) ); ?>">
                                        </div>
                                    </div>
                                    <div>
                                        <div class="etb-floating-field">
                                            <label for="etb-booker-last-name"><?php echo esc_html( ETB_I18n::t( 'Last Name *' ) ); ?></label>
                                            <input type="text" name="etb_booker_last_name" id="etb-booker-last-name" placeholder="<?php echo esc_attr( ETB_I18n::t( 'e.g. TRUMP' ) ); ?>">
                                        </div>
                                    </div>
                                </div>

                                <div class="etb-chk-grid-2" style="margin-top: 4px;">
                                    <div>
                                        <div class="etb-floating-field">
                                            <label for="etb-booker-email"><?php echo esc_html( ETB_I18n::t( 'Email Address *' ) ); ?></label>
                                            <input type="email" name="etb_booker_email" id="etb-booker-email" placeholder="email@domain.com">
                                        </div>
                                    </div>
                                    <div>
                                        <div class="etb-floating-field">
                                            <label for="etb-booker-phone"><?php echo esc_html( ETB_I18n::t( 'Mobile Phone *' ) ); ?></label>
                                            <input type="tel" name="etb_booker_phone" id="etb-booker-phone" class="etb-phone-field" placeholder="6 12 34 56 78">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Champs Billing (toujours visibles : Myself et Guest) -->
                            <div id="etb-billing-common-fields" class="etb-chk-grid-2" style="margin-top: 4px;">
                                <div>
                                    <div class="etb-floating-field">
                                        <label for="etb-billing-company"><?php echo esc_html( ETB_I18n::t( 'Company (optional)' ) ); ?></label>
                                        <input type="text" name="etb_billing_company" id="etb-billing-company" placeholder="<?php echo esc_attr( ETB_I18n::t( 'e.g. Acme Corp...' ) ); ?>">
                                    </div>
                                </div>
                                <div>
                                    <div class="etb-floating-field">
                                        <label for="etb-billing-address"><?php echo esc_html( ETB_I18n::t( 'Billing address (optional)' ) ); ?></label>
                                        <input type="text" name="etb_billing_address" id="etb-billing-address" placeholder="<?php echo esc_attr( ETB_I18n::t( 'e.g. 123 Main Street, Paris...' ) ); ?>">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <?php if ( ! empty( $is_multi_trip ) && ! empty( $trips_list ) && count( $trips_list ) > 1 ) : ?>
                            <!-- CONSIGNES DE CONCIERGERIE VIP AU-DESSUS DES ONGLETS (Empilé pour Mobile) -->
                            <div style="display: flex; flex-direction: column; gap: 4px; margin-top: 24px; margin-bottom: 12px;">
                                <span style="font-size: 11.5px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em; color: var(--etb-accent-gold, #fbac18);">
                                    <?php echo esc_html( ETB_I18n::t( 'Configure Each Transfer' ) ); ?>
                                </span>
                                <span style="font-size: 11.5px; color: var(--etb-text-secondary, #94a3b8); line-height: 1.4;">
                                    <?php echo esc_html( ETB_I18n::t( 'Select a trip below to adjust passengers & luggage for that specific vehicle.' ) ); ?>
                                </span>
                            </div>

                            <!-- 1. RANGÉE D'ONGLETS COMPACTS ENRICHIE -->
                            <div class="etb-chk-leg-tabs" id="etb-chk-leg-tabs" style="display: flex; gap: 8px; margin-bottom: 12px; overflow-x: auto; padding-bottom: 4px;">
                                <?php foreach ( $trips_list as $l_idx => $leg ) : 
                                    $route_label = ( 'hourly' === $leg['mode'] ) ? sprintf( ETB_I18n::t( 'By the hour (%sh)' ), $leg['duration'] ) : ( $leg['pickup'] . ' → ' . $leg['dropoff'] );
                                    $leg_ts = strtotime( $leg['date'] );
                                    $leg_date_formatted = ( $leg_ts ? ETB_I18n::date( 'D, d M Y', $leg_ts ) : $leg['date'] ) . ( ! empty( $leg['time'] ) ? ' • ' . $leg['time'] : '' );
                                ?>
                                    <button type="button" class="etb-chk-leg-tab-btn <?php echo ( 0 === $l_idx ) ? 'active' : ''; ?>" 
                                            data-leg-index="<?php echo esc_attr( $l_idx ); ?>"
                                            data-vehicle="<?php echo esc_attr( $leg['vehicle_name'] ); ?>"
                                            data-route="<?php echo esc_attr( $route_label ); ?>"
                                            data-date="<?php echo esc_attr( $leg_date_formatted ); ?>"
                                            data-raw-date="<?php echo esc_attr( $leg['date'] ?? '' ); ?>"
                                            data-raw-time="<?php echo esc_attr( $leg['time'] ?? '' ); ?>"
                                            data-max-pax="<?php echo esc_attr( $leg['pax'] ); ?>"
                                            data-max-bag="<?php echo esc_attr( $leg['bag'] ); ?>"
                                            data-mode="<?php echo esc_attr( $leg['mode'] ?? 'transfer' ); ?>"
                                            data-duration="<?php echo esc_attr( $leg['duration'] ?? 4 ); ?>"
                                            data-pickup="<?php echo esc_attr( $leg['pickup'] ?? '' ); ?>"
                                            data-dropoff="<?php echo esc_attr( $leg['dropoff'] ?? '' ); ?>">
                                        <?php echo esc_html( ETB_I18n::t( 'Trip #' ) ); ?><?php echo esc_html( $l_idx + 1 ); ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                            <input type="hidden" name="etb_legs_data" id="etb-chk-legs-data" value="">

                            <!-- 2. BANDEAU DE CONTEXTE DÉTAILLÉ DU TRAJET ACTIF (Empilé sur 3 lignes pour Mobile) -->
                            <?php 
                            $first_leg = $trips_list[0];
                            $first_ts  = strtotime( $first_leg['date'] );
                            $first_date_formatted = ( $first_ts ? ETB_I18n::date( 'D, d M Y', $first_ts ) : $first_leg['date'] ) . ( ! empty( $first_leg['time'] ) ? ' • ' . $first_leg['time'] : '' );
                            ?>
                            <div id="etb-chk-active-leg-info" style="display: flex; flex-direction: column; gap: 6px; background: rgba(255,255,255,0.02); border: 1px solid var(--etb-border-light, rgba(255,255,255,0.08)); border-radius: 8px; padding: 12px 14px; margin-bottom: 16px;">
                                <!-- Ligne 1 : Véhicule -->
                                <strong id="etb-chk-leg-info-vehicle" style="color: var(--etb-text-primary, #ffffff); font-size: 14px;">
                                    <?php echo esc_html( $first_leg['vehicle_name'] ); ?>
                                </strong>
                                
                                <!-- Ligne 2 : Itinéraire sur 2 lignes distinctes (Pickup & Drop-off) -->
                                <div id="etb-chk-leg-info-route" style="display: flex; flex-direction: column; gap: 4px; margin: 2px 0; overflow: hidden;">
                                    <?php if ( 'hourly' === $first_leg['mode'] ) : ?>
                                        <div style="display: flex; align-items: center; gap: 6px; font-size: 11.5px; color: var(--etb-accent-gold, #fbac18);">
                                            <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                            <strong><?php echo esc_html( sprintf( ETB_I18n::t( 'By the hour (%s Hours Charter)' ), $first_leg['duration'] ) ); ?></strong>
                                        </div>
                                        <div style="display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--etb-text-secondary, #64748b); overflow: hidden;">
                                            <span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: var(--etb-success); flex-shrink: 0;" title="<?php echo esc_attr( ETB_I18n::t( 'Pickup' ) ); ?>"></span>
                                            <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?php echo esc_html( $first_leg['pickup'] ); ?></span>
                                        </div>
                                    <?php else : ?>
                                        <div style="display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--etb-text-secondary, #64748b); overflow: hidden;">
                                            <span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: var(--etb-success); flex-shrink: 0;" title="<?php echo esc_attr( ETB_I18n::t( 'Pickup' ) ); ?>"></span>
                                            <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?php echo esc_html( $first_leg['pickup'] ); ?></span>
                                        </div>
                                        <div style="display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--etb-text-secondary, #64748b); overflow: hidden;">
                                            <span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: var(--etb-accent-gold, #fbac18); flex-shrink: 0;" title="<?php echo esc_attr( ETB_I18n::t( 'Drop-off' ) ); ?>"></span>
                                            <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?php echo esc_html( $first_leg['dropoff'] ); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Ligne 3 : Date et Heure -->
                                <span id="etb-chk-leg-info-date" style="color: var(--etb-accent-gold, #fbac18); font-size: 11.5px; display: inline-flex; align-items: center; gap: 6px; margin-top: 2px;">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                        <line x1="16" y1="2" x2="16" y2="6"></line>
                                        <line x1="8" y1="2" x2="8" y2="6"></line>
                                        <line x1="3" y1="10" x2="21" y2="10"></line>
                                    </svg>
                                    <span><?php echo esc_html( $first_date_formatted ); ?></span>
                                </span>
                            </div>
                        <?php endif; ?>

                        <!-- Sélecteur 2 colonnes : Passengers (custom dropdown) | Bags (popup 3 types) -->
                        <div class="etb-chk-capacity-box etb-chk-capacity-2col" style="margin-top: 15px;">

                            <!-- 1. Passengers : dropdown personnalisé plafonné par la capacité du véhicule -->
                            <div class="etb-chk-cap-item etb-chk-pax-card">
                                <span class="etb-cap-svg-wrap" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path>
                                        <circle cx="9" cy="7" r="4"></circle>
                                        <path d="M22 21v-2a4 4 0 0 0-3-3.87"></path>
                                        <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                                    </svg>
                                </span>
                                <div class="etb-chk-cap-info">
                                    <div class="etb-chk-cap-title-row">
                                        <span id="etb-chk-pax-label" class="etb-chk-cap-title"><?php echo esc_html( ETB_I18n::t( 'Passengers' ) ); ?></span>
                                        <span class="etb-chk-cap-sub" id="etb-chk-max-pax-hint"><?php echo esc_html( ETB_I18n::t( 'Max:' ) ); ?> <?php echo esc_html( $pax_count ); ?></span>
                                    </div>
                                </div>
                                <input type="hidden" name="etb_passengers_count" id="etb-chk-pax-input" value="1" data-max="<?php echo esc_attr( max( 1, (int) $pax_count ) ); ?>">
                                <div class="etb-luxury-select etb-pax-custom-select" data-value="1">
                                    <button type="button" id="etb-chk-pax-trigger" class="etb-luxury-select-trigger" aria-haspopup="listbox" aria-expanded="false" aria-labelledby="etb-chk-pax-label">
                                        <span class="etb-luxury-select-value">1</span>
                                        <span class="etb-luxury-select-chevron" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
                                        </span>
                                    </button>
                                    <div class="etb-luxury-select-menu" role="listbox" aria-labelledby="etb-chk-pax-label" hidden>
                                        <?php for ( $pax_opt = 1; $pax_opt <= max( 1, (int) $pax_count ); $pax_opt++ ) : ?>
                                            <button type="button" role="option" data-value="<?php echo esc_attr( $pax_opt ); ?>" aria-selected="<?php echo ( 1 === $pax_opt ) ? 'true' : 'false'; ?>" class="etb-luxury-select-option<?php echo ( 1 === $pax_opt ) ? ' is-selected' : ''; ?>">
                                                <span class="etb-luxury-select-opt-label"><?php echo esc_html( $pax_opt ); ?></span>
                                                <svg class="etb-luxury-select-check" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                            </button>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- 2. Bags : bouton + popup de sélection (Small / Large) -->
                            <div class="etb-chk-cap-item etb-chk-bags-card">
                                <span class="etb-cap-svg-wrap" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="6" y="7" width="12" height="13" rx="2"></rect>
                                        <path d="M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3"></path>
                                        <line x1="10" y1="11" x2="10" y2="16"></line>
                                        <line x1="14" y1="11" x2="14" y2="16"></line>
                                    </svg>
                                </span>
                                <div class="etb-chk-cap-info">
                                    <div class="etb-chk-cap-title-row">
                                        <span class="etb-chk-cap-title"><?php echo esc_html( ETB_I18n::t( 'Bags' ) ); ?></span>
                                        <span class="etb-chk-cap-sub"><?php echo esc_html( ETB_I18n::t( 'Small / Large' ) ); ?></span>
                                    </div>
                                </div>
                                <button type="button" id="etb-chk-bags-trigger" class="etb-chk-bags-trigger is-empty" aria-haspopup="dialog" aria-controls="etb-bags-modal">
                                    <span class="etb-chk-bags-trigger-empty"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg> <?php echo esc_html( ETB_I18n::t( 'Add Bags' ) ); ?></span>
                                    <span class="etb-chk-bags-preview" id="etb-chk-bags-preview" hidden></span>
                                    <span class="etb-chk-bags-edit" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1l1-4l9.5-9.5z"></path></svg>
                                    </span>
                                </button>
                            </div>

                        </div>

                        <!-- Champs cachés : les 2 types de bagages (soumis avec le formulaire) -->
                        <input type="hidden" name="etb_cabin_bag_count" id="etb-chk-cabin-bag-input" value="0">
                        <input type="hidden" name="etb_medium_bag_count" id="etb-chk-medium-bag-input" value="0">
                        <input type="hidden" name="etb_luggage_count" id="etb-chk-bag-input" value="0">

                        <!-- ══════════ POPUP SÉLECTION DES BAGAGES ══════════ -->
                        <div class="etb-bags-modal" id="etb-bags-modal" role="dialog" aria-modal="true" aria-labelledby="etb-bags-modal-title" hidden>
                            <div class="etb-bags-modal-backdrop" data-etb-bags-close></div>
                            <div class="etb-bags-modal-panel">
                                <div class="etb-bags-modal-header">
                                    <span class="etb-bags-modal-icon" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                            <rect x="4" y="7" width="16" height="13" rx="2"></rect>
                                            <path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"></path>
                                            <path d="M4 12h16"></path>
                                        </svg>
                                    </span>
                                    <div class="etb-bags-modal-heading">
                                        <strong id="etb-bags-modal-title"><?php echo esc_html( ETB_I18n::t( 'Baggage' ) ); ?></strong>
                                        <small id="etb-bags-modal-segment" hidden></small>
                                    </div>
                                    <button type="button" class="etb-bags-modal-close" data-etb-bags-close aria-label="<?php echo esc_attr( ETB_I18n::t( 'Close' ) ); ?>">
                                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                    </button>
                                </div>

                                <div class="etb-bags-modal-body">
                                    <?php
                                    $etb_bag_types = array(
                                        'large'  => array( 'label' => 'Large Bags',  'hint' => 'Checked' ),
                                        'small'  => array( 'label' => 'Small Bags',  'hint' => 'Cabin' ),
                                    );
                                    ?>
                                    <?php foreach ( $etb_bag_types as $etb_bag_key => $etb_bag_meta ) : ?>
                                        <div class="etb-bags-row" data-bag-type="<?php echo esc_attr( $etb_bag_key ); ?>">
                                            <span class="etb-bags-row-icon" aria-hidden="true">
                                                <?php if ( 'small' === $etb_bag_key ) : ?>
                                                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round">
                                                        <rect x="3" y="8" width="18" height="12" rx="2"></rect>
                                                        <path d="M8 8V6a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                                        <path d="M3 13h18"></path>
                                                    </svg>
                                                <?php else : ?>
                                                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round">
                                                        <rect x="4" y="6" width="16" height="14" rx="2.5"></rect>
                                                        <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"></path>
                                                        <line x1="8.5" y1="10" x2="8.5" y2="16"></line>
                                                        <line x1="12" y1="10" x2="12" y2="16"></line>
                                                        <line x1="15.5" y1="10" x2="15.5" y2="16"></line>
                                                    </svg>
                                                <?php endif; ?>
                                            </span>
                                            <span class="etb-bags-row-text">
                                                <strong><?php echo esc_html( ETB_I18n::t( $etb_bag_meta['label'] ) ); ?></strong>
                                                <small><?php echo esc_html( ETB_I18n::t( $etb_bag_meta['hint'] ) ); ?></small>
                                            </span>
                                            <span class="etb-bags-row-qty">
                                                <div class="etb-luxury-select etb-bags-custom-select" data-bag-type="<?php echo esc_attr( $etb_bag_key ); ?>" data-value="0">
                                                    <button type="button" class="etb-luxury-select-trigger" aria-haspopup="listbox" aria-expanded="false" aria-label="<?php echo esc_attr( ETB_I18n::t( $etb_bag_meta['label'] ) ); ?>">
                                                        <span class="etb-luxury-select-value">0</span>
                                                        <span class="etb-luxury-select-chevron" aria-hidden="true">
                                                            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
                                                        </span>
                                                    </button>
                                                    <div class="etb-luxury-select-menu" role="listbox" aria-label="<?php echo esc_attr( ETB_I18n::t( $etb_bag_meta['label'] ) ); ?>" hidden>
                                                        <?php for ( $etb_bag_q = 0; $etb_bag_q <= 20; $etb_bag_q++ ) : ?>
                                                            <button type="button" role="option" data-value="<?php echo esc_attr( $etb_bag_q ); ?>" aria-selected="<?php echo ( 0 === $etb_bag_q ) ? 'true' : 'false'; ?>" class="etb-luxury-select-option<?php echo ( 0 === $etb_bag_q ) ? ' is-selected' : ''; ?>">
                                                                <span class="etb-luxury-select-opt-label"><?php echo esc_html( $etb_bag_q ); ?></span>
                                                                <svg class="etb-luxury-select-check" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                                            </button>
                                                        <?php endfor; ?>
                                                    </div>
                                                </div>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <div class="etb-bags-modal-footer">
                                    <span class="etb-bags-total" id="etb-bags-total"><strong>0</strong> <?php echo esc_html( ETB_I18n::t( 'Bags' ) ); ?></span>
                                    <div class="etb-bags-footer-actions">
                                        <button type="button" class="etb-bags-btn etb-bags-btn-clear" id="etb-bags-clear"><?php echo esc_html( ETB_I18n::t( 'Clear' ) ); ?></button>
                                        <button type="button" class="etb-bags-btn etb-bags-btn-save" id="etb-bags-save"><?php echo esc_html( ETB_I18n::t( 'Save & Close' ) ); ?></button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div> <!-- Fin .etb-checkout-card (Section 2) qui manquait ! -->

                    <!-- SECTION 3 : SPECIAL REQUESTS & CHILD SEATS -->
                    <div class="etb-checkout-card">
                        <div class="etb-checkout-card-header">
                            <span class="etb-chk-badge-icon">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                                </svg>
                            </span>
                            <div>
                                <h3><?php echo esc_html( ETB_I18n::t( 'Requests &  Notes' ) ); ?></h3>
                                
                            </div>
                        </div>

                        <!-- Sièges enfants : 1. Baby Seat & 2. Booster Seat en 2 colonnes (Structure 2 Niveaux) -->
                        <div class="etb-chk-grid-2 etb-chk-seats-wrapper" style="margin-bottom: 16px;">
                            
                            <!-- 1. Baby Seat (0-2 yrs) : 1er gratuit, puis 50€ -->
                            <div class="etb-chk-child-seats-box">
                                <div class="etb-chk-seat-top-row">
                                    <div class="etb-chk-seat-info">
                                        <span class="etb-seat-svg-icon" aria-hidden="true" style="display: flex; align-items: center; justify-content: center; width: 28px; height: 28px; color: var(--etb-accent-gold); flex-shrink: 0;">
                                            <svg viewBox="0 0 100 100" width="22" height="22" fill="currentColor">
                                                <path d="M 72.317,5.001 A 9.686,9.686 0 0 0 62.784,15.594 c 0.514,0.178 1.013,0.368 1.513,0.605 7.244,3.44 10.383,12.198 6.961,19.445 -1.041,2.187 -2.619,3.946 -4.464,5.296 l 13.052,-6.999 2.27,4.237 -15.624,8.398 c 1.599,2.867 1.884,6.389 0.378,9.571 -1.102,2.344 -6.844,14.419 -8.058,16.948 -0.833,1.747 -1.931,3.298 -3.216,4.615 l 2.459,5.372 -4.388,2.005 -2.005,-4.388 c -4.748,2.666 -10.657,3.089 -15.927,0.605 l -2.856,-1.379 c -2.856,-1.379 -4.97,-3.408 -6.62,-5.485 -1.611,-2.034 -2.391,-4.336 -3.026,-6.469 -2.387,1.562 -4.899,3.184 -6.166,4.086 -2.445,1.706 -5.524,1.91 -8.134,0.832 a 9.695,9.695 0 0 0 2.005,8.474 l 7.301,8.739 a 9.686,9.686 0 0 0 7.453,3.48 l 27.276,0 a 9.686,9.686 0 0 0 8.739,-5.561 l 24.552,-51.904 a 9.686,9.686 0 0 0 0.189,-7.869 L 81.434,11.054 A 9.686,9.686 0 0 0 72.317,5.001 z M 57.45,18.431 c -3.886,0.216 -7.558,2.522 -9.344,6.28 -2.598,5.489 -0.233,12.017 5.258,14.603 5.471,2.603 11.2,0.246 14.603,-5.221 2.588,-5.481 0.261,-11.2 -5.221,-14.603 -1.71,-0.81 -3.53,-1.157 -5.296,-1.059 z M 34.486,28.683 c -0.612,0.05 -1.2,0.225 -1.778,0.53 -2.326,1.203 -3.216,4.04 -2.005,6.356 l 5.561,10.706 c 0.604,1.149 1.628,1.989 2.875,2.345 l 5.675,1.665 -1.665,3.367 16.494,-8.852 c -0.132,-0.057 -0.275,-0.107 -0.416,-0.151 0,0 -12.451,-3.643 -15.511,-4.54 -1.289,-2.48 -4.615,-8.928 -4.615,-8.928 -0.912,-1.728 -2.779,-2.646 -4.615,-2.497 z M 63.389,48.279 46.214,57.51 53.894,74.155 c 0.623,-0.792 1.177,-1.66 1.627,-2.61 1.174,-2.446 6.977,-14.65 8.058,-16.948 0.994,-2.102 0.839,-4.424 -0.189,-6.318 z M 28.812,52.403 c -1.244,0.029 -2.496,0.402 -3.594,1.173 0,0 -9.617,6.54 -13.089,8.966 -2.181,1.55 -2.73,4.579 -1.173,6.772 1.545,2.191 4.579,2.703 6.772,1.173 2.412,-1.717 8.236,-5.39 10.517,-6.999 0,0 1.461,7.322 3.632,10.063 1.432,1.803 3.149,3.429 5.372,4.502 4.288,2.021 9.075,1.668 12.862,-0.567 L 41.031,57.926 38.307,63.449 34.222,55.127 C 32.935,53.289 30.885,52.355 28.812,52.403 z"/>
                                            </svg>
                                        </span>
                                        <div class="etb-chk-seat-text">
                                            <strong><?php echo esc_html( ETB_I18n::t( 'Baby Seat' ) ); ?></strong>
                                            <span class="etb-chk-seat-age"><?php echo esc_html( ETB_I18n::t( '0–2 years' ) ); ?></span>
                                        </div>
                                    </div>
                                    <div class="etb-chk-seat-select-wrap">
                                        <input type="hidden" name="etb_baby_seat_count" id="etb-chk-baby-seats" value="0" data-max="2">
                                        <div class="etb-luxury-select etb-baby-seat-custom-select" data-value="0">
                                            <button type="button" id="etb-chk-baby-seat-trigger" class="etb-luxury-select-trigger" aria-haspopup="listbox" aria-expanded="false" aria-label="<?php echo esc_attr( ETB_I18n::t( 'Baby Seat' ) ); ?>">
                                                <span class="etb-luxury-select-value">0</span>
                                                <span class="etb-luxury-select-chevron" aria-hidden="true">
                                                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
                                                </span>
                                            </button>
                                            <div class="etb-luxury-select-menu" role="listbox" aria-label="<?php echo esc_attr( ETB_I18n::t( 'Baby Seat' ) ); ?>" hidden>
                                                <?php for ( $seat_opt = 0; $seat_opt <= 2; $seat_opt++ ) : ?>
                                                    <button type="button" role="option" data-value="<?php echo esc_attr( $seat_opt ); ?>" aria-selected="<?php echo ( 0 === $seat_opt ) ? 'true' : 'false'; ?>" class="etb-luxury-select-option<?php echo ( 0 === $seat_opt ) ? ' is-selected' : ''; ?>">
                                                        <span class="etb-luxury-select-opt-label"><?php echo esc_html( $seat_opt ); ?></span>
                                                        <svg class="etb-luxury-select-check" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                                    </button>
                                                <?php endfor; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="etb-chk-seat-pricing-row">
                                    <span class="etb-chk-seat-badge-free"><?php echo esc_html( ETB_I18n::t( '1 Free' ) ); ?></span>
                                    <span class="etb-chk-seat-badge-extra"><?php echo esc_html( ETB_I18n::t( '+50 € per extra' ) ); ?></span>
                                </div>
                            </div>

                            <!-- 2. Booster / Child Seat (2-10 yrs) : 2 gratuits, puis 50€ -->
                            <div class="etb-chk-child-seats-box">
                                <div class="etb-chk-seat-top-row">
                                    <div class="etb-chk-seat-info">
                                        <span class="etb-seat-svg-icon" aria-hidden="true" style="display: flex; align-items: center; justify-content: center; width: 28px; height: 28px; color: var(--etb-accent-gold); flex-shrink: 0;">
                                            <svg viewBox="0 0 100 100" width="22" height="22" fill="currentColor">
                                                <path d="M50.673,29.234c7.425-0.008,13.452-6.03,13.452-13.451c0-7.443-6.025-13.468-13.452-13.451 C43.236,2.316,37.214,8.34,37.219,15.784C37.214,23.205,43.236,29.226,50.673,29.234z"/>
                                                <path d="M50.673,57.383H36.41V47.062L25.55,58.029c-4.921,4.921-11.581-1.379-6.645-6.32l17.989-18.043 c1.47-1.438,3.068-2.359,5.62-2.38h8.159l0,0h7.995c2.521,0.021,4.229,0.916,5.726,2.38L82.6,51.924 c4.684,4.665-2.157,11.024-6.644,6.267L64.771,47.009v10.373L50.673,57.383z M69,21.086L20.952,65.308 l3.946,4.287l48.05-44.221L69,21.086z"/>
                                                <path d="M75.764,69.482c-16.016-8.113-34.926-8.059-50.867,0.108c-0.788-1.539-1.577-3.076-2.366-4.613 c17.418-8.924,38.077-8.983,55.574-0.122C77.325,66.398,76.545,67.94,75.764,69.482z"/>
                                                <path d="M39.219,65.945l7.887,7.886l-7.831,7.83l8.048,8.053c4.731,4.739-1.815,11.53-6.701,6.645l-12.75-13.234 c-2.721-2.801-3.476-7.944-0.539-10.858c0-0.011,1.96-1.982,4.06-4.092C31.393,68.174,35.177,66.692,39.219,65.945z"/>
                                                <path d="M69.791,68.174c2.099,2.109,4.06,4.081,4.06,4.092c2.935,2.914,2.183,8.058-0.539,10.858L60.561,96.358 c-4.885,4.886-11.432-1.905-6.7-6.645l8.048-8.053l-7.831-7.83l7.886-7.886C66.006,66.692,69.791,68.174,69.791,68.174z"/>
                                                <path d="M21.251,72.781c-0.491,0.429-1.236,0.378-1.664-0.115l-2.284-2.619c-0.428-0.49-0.377-1.235,0.114-1.664 l2.241-1.953c0.491-0.429,0.649-0.419,1.078,0.074l2.83,3.246c0.428,0.491,0.417,0.649-0.073,1.077L21.251,72.781z M22.132,70.187 c0.259-0.229,0.286-0.62,0.06-0.878l-1.204-1.383c-0.226-0.259-0.62-0.286-0.879-0.061l-1.016,0.887 c-0.259,0.225-0.287,0.619-0.06,0.878l1.204,1.382c0.226,0.26,0.62,0.286,0.878,0.061L22.132,70.187z"/>
                                            </svg>
                                        </span>
                                        <div class="etb-chk-seat-text">
                                            <strong><?php echo esc_html( ETB_I18n::t( 'Booster' ) ); ?></strong>
                                            <span class="etb-chk-seat-age"><?php echo esc_html( ETB_I18n::t( '2–10 years' ) ); ?></span>
                                        </div>
                                    </div>
                                    <div class="etb-chk-seat-select-wrap">
                                        <input type="hidden" name="etb_booster_seat_count" id="etb-chk-booster-seats" value="0" data-max="3">
                                        <div class="etb-luxury-select etb-booster-seat-custom-select" data-value="0">
                                            <button type="button" id="etb-chk-booster-seat-trigger" class="etb-luxury-select-trigger" aria-haspopup="listbox" aria-expanded="false" aria-label="<?php echo esc_attr( ETB_I18n::t( 'Booster Seat' ) ); ?>">
                                                <span class="etb-luxury-select-value">0</span>
                                                <span class="etb-luxury-select-chevron" aria-hidden="true">
                                                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
                                                </span>
                                            </button>
                                            <div class="etb-luxury-select-menu" role="listbox" aria-label="<?php echo esc_attr( ETB_I18n::t( 'Booster Seat' ) ); ?>" hidden>
                                                <?php for ( $seat_opt = 0; $seat_opt <= 3; $seat_opt++ ) : ?>
                                                    <button type="button" role="option" data-value="<?php echo esc_attr( $seat_opt ); ?>" aria-selected="<?php echo ( 0 === $seat_opt ) ? 'true' : 'false'; ?>" class="etb-luxury-select-option<?php echo ( 0 === $seat_opt ) ? ' is-selected' : ''; ?>">
                                                        <span class="etb-luxury-select-opt-label"><?php echo esc_html( $seat_opt ); ?></span>
                                                        <svg class="etb-luxury-select-check" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                                    </button>
                                                <?php endfor; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="etb-chk-seat-pricing-row">
                                    <span class="etb-chk-seat-badge-free"><?php echo esc_html( ETB_I18n::t( '2 Free' ) ); ?></span>
                                    <span class="etb-chk-seat-badge-extra"><?php echo esc_html( ETB_I18n::t( '+50 € per extra' ) ); ?></span>
                                </div>
                            </div>

                        </div>

                        <div class="etb-chk-field" style="margin-top: 15px;">
                            <label for="etb-chauffeur-notes"><?php echo esc_html( ETB_I18n::t( 'Notes for the Chauffeur' ) ); ?></label>
                            <textarea name="etb_notes" id="etb-chauffeur-notes" rows="3" placeholder="<?php echo esc_attr( ETB_I18n::t( 'Hotel room number, gate entry code, assistance with heavy luggage...' ) ); ?>"></textarea>
                        </div>

                        <div class="etb-chk-field" hidden>
                            <label for="etb-cost-center"><?php echo esc_html( ETB_I18n::t( 'Billing Reference / Cost Center (Optional)' ) ); ?></label>
                            <input type="text" name="etb_cost_center" id="etb-cost-center" placeholder="<?php echo esc_attr( ETB_I18n::t( 'e.g. PO-84920, Project Alpha...' ) ); ?>">
                            <small class="etb-chk-hint"><?php echo esc_html( ETB_I18n::t( 'Will appear on your official printable PDF invoice.' ) ); ?></small>
                        </div>
                    </div>

                </div> <!-- Fin #etb-chk-step-1 -->

                <!-- ══════════════════════════════════════════════════════════ -->
                <!-- ÉTAPE 2 : MODULE DE PAIEMENT STRIPE (SANS SUMMARY GAUCHE)  -->
                <!-- ══════════════════════════════════════════════════════════ -->
                <div class="etb-chk-step-panel" id="etb-chk-step-2" style="display: none;">
                    
                    <a href="#" class="etb-chk-step-back-link" id="etb-chk-back-to-step1">
                        <span class="dashicons dashicons-arrow-left-alt2"></span>
                        <span><?php echo esc_html( ETB_I18n::t( 'Back to Passenger Details' ) ); ?></span>
                    </a>

                    <div class="etb-checkout-card">
                        
                        <!-- En-tête entreprise -->
                        <div class="etb-payment-company-header">
                            <div class="etb-payment-logo-wrap">
                                <span class="etb-payment-brand-title"><?php echo esc_html( $company_legal_name ); ?></span>
                                <?php if ( $company_subtitle ) : ?>
                                    <span class="etb-payment-brand-sub"><?php echo esc_html( $company_subtitle ); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="etb-payment-company-address">
                                <?php if ( $company_addr_1 ) : ?><p><?php echo esc_html( $company_addr_1 ); ?></p><?php endif; ?>
                                <?php if ( $company_addr_2 ) : ?><p><?php echo esc_html( $company_addr_2 ); ?></p><?php endif; ?>
                            </div>
                        </div>

                        <!-- Formulaire Carte Bancaire -->
                        <div class="etb-payment-card-fields" style="margin-top: 15px;">
                            <h3 class="etb-payment-section-title"><?php echo esc_html( ETB_I18n::t( 'Credit Card Information' ) ); ?></h3>
                            
                            <!-- Nom sur la carte (Name on Card) -->
                            <div class="etb-chk-field">
                                <label for="etb-cardholder-name"><?php echo esc_html( ETB_I18n::t( 'Name on Card *' ) ); ?></label>
                                <input type="text" id="etb-cardholder-name" name="etb_cardholder_name" placeholder="<?php echo esc_attr( ETB_I18n::t( 'e.g. Bruce Wayne' ) ); ?>" autocomplete="cc-name" required>
                            </div>

                            <!-- Boîtier sécurisé Stripe Elements -->
                            <div class="etb-chk-field">
                                <div class="etb-card-label-row">
                                    <label><?php echo esc_html( ETB_I18n::t( 'Credit or Debit Card *' ) ); ?></label>
                                    <div class="etb-card-brand-icons">
                                        <span class="etb-brand-badge visa">VISA</span>
                                        <span class="etb-brand-badge mc">MC</span>
                                        <span class="etb-brand-badge amex">AMEX</span>
                                    </div>
                                </div>
                                <div id="etb-stripe-card-mount" class="etb-stripe-mount-box"></div>
                            </div>

                            <!-- Sélecteur Pays Custom (100% Dark Mode) -->
                            <div class="etb-chk-field">
                                <label><?php echo esc_html( ETB_I18n::t( 'Billing Country *' ) ); ?></label>
                                <input type="hidden" name="etb_card_country" id="etb-card-country" value="FR">
                                
                                <div class="etb-custom-select" id="etb-country-custom-select">
                                    <div class="etb-custom-select-trigger">
                                        <span id="etb-country-selected-label"><?php echo esc_html( ETB_I18n::t( 'France' ) ); ?></span>
                                        <span class="dashicons dashicons-arrow-down-alt2"></span>
                                    </div>
                                    <div class="etb-custom-select-options">
                                        <div class="etb-custom-option selected" data-val="FR"><?php echo esc_html( ETB_I18n::t( 'France' ) ); ?></div>
                                        <div class="etb-custom-option" data-val="MC"><?php echo esc_html( ETB_I18n::t( 'Monaco' ) ); ?></div>
                                        <div class="etb-custom-option" data-val="US"><?php echo esc_html( ETB_I18n::t( 'United States' ) ); ?></div>
                                        <div class="etb-custom-option" data-val="GB"><?php echo esc_html( ETB_I18n::t( 'United Kingdom' ) ); ?></div>
                                        <div class="etb-custom-option" data-val="CH"><?php echo esc_html( ETB_I18n::t( 'Switzerland' ) ); ?></div>
                                        <div class="etb-custom-option" data-val="DE"><?php echo esc_html( ETB_I18n::t( 'Germany' ) ); ?></div>
                                        <div class="etb-custom-option" data-val="IT"><?php echo esc_html( ETB_I18n::t( 'Italy' ) ); ?></div>
                                        <div class="etb-custom-option" data-val="BE"><?php echo esc_html( ETB_I18n::t( 'Belgium' ) ); ?></div>
                                        <div class="etb-custom-option" data-val="LU"><?php echo esc_html( ETB_I18n::t( 'Luxembourg' ) ); ?></div>
                                        <div class="etb-custom-option" data-val="AE"><?php echo esc_html( ETB_I18n::t( 'United Arab Emirates' ) ); ?></div>
                                        <div class="etb-custom-option" data-val="CA"><?php echo esc_html( ETB_I18n::t( 'Canada' ) ); ?></div>
                                    </div>
                                </div>
                            </div>

                            <!-- Mandat d'autorisation différée -->
                            <div class="etb-payment-mandate-box">
                                <label class="etb-mandate-label">
                                    <input type="checkbox" name="etb_save_card" value="1" checked>
                                    <span><strong><?php echo esc_html( ETB_I18n::t( 'Setup payments for future usage & incidentals' ) ); ?></strong></span>
                                </label>
                                <p class="etb-mandate-legal-text">
                                    <?php echo esc_html( ETB_I18n::t( 'By providing your payment card information, you authorize' ) ); ?> <strong><?php echo esc_html( $company_legal_name ); ?></strong> <?php echo esc_html( ETB_I18n::t( 'to charge your card for this service as well as any approved additional charges (extra hours, wait time, unforeseen tolls) in accordance with its terms and conditions.' ) ); ?>
                                </p>
                            </div>
                        </div>

                    </div>
                </div> <!-- Fin #etb-chk-step-2 -->

            </div> <!-- FIN .etb-checkout-left-col (COLONNE GAUCHE) -->

            <!-- ────────────────────────────────────────────────────────── -->
            <!-- COLONNE 2 : DROITE (STICKY RIDE SUMMARY CARD)              -->
            <!-- ────────────────────────────────────────────────────────── -->
            <div class="etb-checkout-right-col">
                <div class="etb-chk-sticky-card">
                    
                    <h3 class="etb-chk-summary-title">
                        <?php echo $is_multi_trip ? esc_html( sprintf( ETB_I18n::t( 'Trip Summary (%d Transfers)' ), count( $trips_list ) ) ) : esc_html( ETB_I18n::t( 'Ride Summary' ) ); ?>
                    </h3>

                    <?php if ( $is_multi_trip ) : ?>
                        <!-- ══════════════════════════════════════════════════════════ -->
                        <!-- AFFICHAGE MULTI-TRAJETS ÉLÉGANT                          -->
                        <!-- ══════════════════════════════════════════════════════════ -->
                        <div class="etb-chk-multi-trips-list" style="display: flex; flex-direction: column; gap: 12px; margin-bottom: 20px;">
                            <?php foreach ( $trips_list as $idx => $t ) : 
                                $t_dt_display = '—';
                                if ( ! empty( $t['date'] ) ) {
                                    $t_ts = strtotime( $t['date'] );
                                    $t_dt_display = $t_ts ? ETB_I18n::date( 'd M. Y', $t_ts ) : $t['date'];
                                    if ( ! empty( $t['time'] ) ) {
                                        $t_dt_display .= ETB_I18n::t( ' at ' ) . $t['time'];
                                    }
                                }
                                $t_price_display = ( 'Custom Quote' === $t['price'] || floatval( $t['price'] ) <= 0 ) 
                                    ? ETB_I18n::t( 'Custom Quote') 
                                    : ( number_format_i18n( floatval( $t['price'] ), 2 ) . ' ' . $currency_symbol );
                            ?>
                                <div class="etb-chk-multi-trip-card" style="background: var(--etb-bg-input); border: 1px solid var(--etb-border-main); border-radius: 10px; padding: 12px 14px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                                        <div style="display: flex; align-items: center; gap: 8px;">
                                            <span style="background: var(--etb-brand); color: var(--etb-on-brand); font-size: 11px; font-weight: 800; padding: 2px 7px; border-radius: 4px;">#<?php echo esc_html( $idx + 1 ); ?></span>
                                            <strong style="color: var(--etb-text-primary); font-size: 13.5px;"><?php echo esc_html( $t['vehicle_name'] ); ?></strong>
                                        </div>
                                        <span style="color: var(--etb-accent-gold); font-weight: 800; font-size: 13.5px;"><?php echo esc_html( $t_price_display ); ?></span>
                                    </div>
                                    <div style="font-size: 12px; color: var(--etb-text-secondary); margin-bottom: 5px; display: flex; align-items: center; gap: 5px;">
                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="var(--etb-accent-gold, #fbac18)" stroke-width="2" style="flex-shrink:0;"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                                        <span style="font-weight: bold; color: var(--etb-text-primary);"><?php echo esc_html( $t_dt_display ); ?></span>
                                    </div>
                                    <div style="font-size: 12px; color: var(--etb-text-secondary); line-height: 1.45;">
                                        <?php if ( 'hourly' === $t['mode'] ) : ?>
                                            <div style="display: flex; align-items: center; gap: 6px;">
                                                <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="var(--etb-accent-gold, #fbac18)" stroke-width="2" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                                <strong style="color: var(--etb-text-secondary)"><?php echo esc_html( sprintf( ETB_I18n::t( 'By the hour (%sh)' ), $t['duration'] ) ); ?></strong> — <?php echo esc_html( $t['pickup'] ); ?>
                                            </div>
                                        <?php else : ?>
                                            <div style="display: flex; align-items: center; gap: 6px;">
                                                <span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: var(--etb-success); flex-shrink: 0;"></span>
                                                <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: var(--etb-text-secondary)"><?php echo esc_html( $t['pickup'] ); ?></span>
                                            </div>
                                            <div style="display: flex; align-items: center; gap: 6px; margin-top: 2px;">
                                                <span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: var(--etb-accent-gold, #fbac18); flex-shrink: 0;"></span>
                                                <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: var(--etb-text-secondary)"><?php echo esc_html( $t['dropoff'] ); ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else : ?>
                        <!-- ══════════════════════════════════════════════════════════ -->
                        <!-- APERÇU STANDARD 1 TRAJET (MONO-BOOKING CLASSIQUE)          -->
                        <!-- ══════════════════════════════════════════════════════════ -->
                        <div class="etb-chk-summary-hero">
                            <img src="<?php echo esc_url( $vehicle_img ); ?>" id="etb-chk-summary-img" alt="<?php echo esc_attr( $vehicle_name ); ?>" style="<?php echo empty( $vehicle_img ) ? 'display: none;' : ''; ?>">
                            <div class="etb-chk-summary-vehicle-meta">
                                <h4 id="etb-chk-summary-vehicle-name"><?php echo esc_html( $vehicle_name ); ?></h4>
                                <div class="etb-chk-summary-specs" id="etb-chk-summary-specs">
                                    <span class="etb-summary-spec-item">
                                        <svg viewBox="0 0 100 95" width="20" height="20" fill="currentColor" style="color: var(--etb-accent-gold);">
                                            <path d="m88.484 31.117c0 8.0312-6.5117 14.539-14.539 14.539-8.0312 0-14.543-6.5078-14.543-14.539s6.5117-14.539 14.543-14.543c8.0273 0 14.539 6.5117 14.539 14.543z"></path>
                                            <path d="m0.90234 73.273c-3.0547 6.2812 2.0391 15.633 9.6914 17.562 16.133 3.6016 32.57 3.6016 48.703 0 7.6562-1.9336 12.75-11.281 9.6914-17.562-5.7109-11.867-18.844-22.293-34.047-22.391-15.203 0.10156-28.336 10.523-34.047 22.391z"></path>
                                            <path d="m54.445 25.965c0 10.77-8.7305 19.504-19.5 19.504-10.77 0-19.504-8.7344-19.504-19.504 0-10.77 8.7344-19.5 19.504-19.5 10.77-0.003906 19.5 8.7305 19.5 19.5z"></path>
                                            <path d="m99.328 66.391c-4.2578-8.8516-14.051-16.625-25.383-16.695-5.1719 0.03125-10.023 1.6719-14.176 4.2812 6.0273 4.4648 11.02 10.426 14.141 16.91 1.5391 3.1641 1.8438 6.8906 0.93359 10.605 5.7734-0.0625 11.539-0.73047 17.258-2.0078 5.707-1.4414 9.5078-8.4141 7.2266-13.094z"></path>
                                        </svg>
                                        <span><strong id="etb-chk-pax-count"><?php echo esc_html( $pax_count ); ?></strong> <span class="etb-spec-long"><?php echo esc_html( ETB_I18n::t( 'Passengers' ) ); ?></span><span class="etb-spec-short"><?php echo esc_html( ETB_I18n::t( 'Pax' ) ); ?></span></span>
                                    </span>
                                   
                                    <span class="etb-summary-spec-item">
                                        <svg viewBox="20 8 60 88" width="20" height="20" fill="currentColor" style="color: var(--etb-accent-gold);">
                                            <path d="M70.75,26.75H60.028l1.056,5.476c2.108-0.315,4.109,1.073,4.517,3.185l0.868,4.5c0.418,2.169-1.001,4.267-3.171,4.685 l-1.227,0.237c-2.169,0.418-4.268-1.001-4.686-3.17l-0.867-4.5c-0.408-2.113,0.936-4.146,3.01-4.637l-1.113-5.775H54.75v-14 c0-0.019-0.01-0.034-0.011-0.052c0.002-0.032,0.01-0.062,0.01-0.095c0-0.773-0.626-1.397-1.397-1.397h-6.705 c-0.771,0-1.397,0.624-1.397,1.397c0,0.034,0.008,0.065,0.01,0.098c0,0.017-0.01,0.031-0.01,0.049v14h-16c-2.209,0-4,1.791-4,4v59 c0,2.209,1.791,4,4,4h6V94c0,0.69,0.559,1.25,1.25,1.25c0.689,0,1.25-0.56,1.25-1.25v-0.25h24.5V94c0,0.69,0.559,1.25,1.25,1.25 c0.689,0,1.25-0.56,1.25-1.25v-0.25h6c2.209,0,4-1.791,4-4v-59C74.75,28.541,72.959,26.75,70.75,26.75z M47.75,14h4.5v12.75h-4.5V14 z M63.39,84.078h-26.78c-1.027,0-1.86-0.834-1.86-1.859c0-1.028,0.833-1.859,1.86-1.859h26.78c1.026,0,1.859,0.831,1.859,1.859 C65.249,83.244,64.416,84.078,63.39,84.078z"/>
                                        </svg>
                                       <span><strong id="etb-chk-bag-count"><?php echo esc_html( $bag_count ); ?></strong> <span class="etb-spec-long"><?php echo esc_html( ETB_I18n::t( 'Luggage' ) ); ?></span><span class="etb-spec-short"><?php echo esc_html( ETB_I18n::t( 'Luggage' ) ); ?></span></span>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Détails Itinéraire & Horaires (Date en 1er puis Trajet) -->
                        <div class="etb-chk-summary-timeline">
                            <div class="etb-chk-timeline-item" id="etb-chk-timeline-date-row">
                                <span class="etb-chk-calendar-icon">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                        <line x1="16" y1="2" x2="16" y2="6"></line>
                                        <line x1="8" y1="2" x2="8" y2="6"></line>
                                        <line x1="3" y1="10" x2="21" y2="10"></line>
                                    </svg>
                                </span>
                                <div class="etb-chk-timeline-text">
                                    <small><?php echo esc_html( ETB_I18n::t( 'DATE & TIME' ) ); ?></small>
                                    <strong id="etb-chk-summary-datetime"><?php echo esc_html( $formatted_datetime_display ); ?></strong>
                                </div>
                            </div>
                            <div class="etb-chk-timeline-item" id="etb-chk-timeline-pickup-row">
                                <span class="etb-chk-bullet etb-bullet-pickup"></span>
                                <div class="etb-chk-timeline-text">
                                    <small><?php echo esc_html( ETB_I18n::t( 'PICKUP' ) ); ?></small>
                                    <strong id="etb-chk-summary-pickup"><?php echo esc_html( $pickup_addr ?: '—' ); ?></strong>
                                </div>
                            </div>
                            <div class="etb-chk-timeline-item" id="etb-chk-timeline-dropoff-row">
                                <span class="etb-chk-bullet etb-bullet-dropoff"></span>
                                <div class="etb-chk-timeline-text">
                                    <small><?php echo esc_html( ETB_I18n::t( 'DROP-OFF' ) ); ?></small>
                                    <strong id="etb-chk-summary-dropoff"><?php echo esc_html( $dropoff_addr ?: '—' ); ?></strong>
                                </div>
                            </div>
                            <div class="etb-chk-timeline-item" id="etb-chk-timeline-duration-row" style="display: none;">
                                <span class="etb-chk-bullet etb-bullet-hourly"></span>
                                <div class="etb-chk-timeline-text">
                                    <small><?php echo esc_html( ETB_I18n::t( 'DURATION' ) ); ?></small>
                                    <strong id="etb-chk-summary-duration">—</strong>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Engagements de service Blacklane -->
                    <div class="etb-chk-guarantees">
                        <?php if ( $free_cancel_hours > 0 ) : ?>
                        <div class="etb-chk-guarantee-line">
                            <span class="dashicons dashicons-yes"></span>
                            <span><?php echo esc_html( sprintf( ETB_I18n::t( 1 === $free_cancel_hours ? 'Free cancellation up to %s hours' : 'Free cancellation up to %s hours' ), $free_cancel_hours ) ); ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="etb-chk-guarantee-line">
                            <span class="dashicons dashicons-clock"></span>
                            <span id="etb-chk-wait-time-text"><?php echo esc_html( $dynamic_wait_time_text ); ?></span>
                        </div>
                        <div class="etb-chk-guarantee-line">
                            <span class="dashicons dashicons-shield"></span>
                            <span><?php echo esc_html( ETB_I18n::t( 'Taxes, tolls, fuel & insurance included' ) ); ?></span>
                        </div>
                    </div>

                    <!-- Sélecteur de Pourboire chauffeur -->
                    <div class="etb-chk-tip-section" style="<?php echo $hide_tip_section ? 'display: none;' : ''; ?>">
                        <label class="etb-chk-tip-title"><?php echo esc_html( ETB_I18n::t( 'Driver Tip (Optional)' ) ); ?></label>
                        <div class="etb-chk-tip-pills">
                            <label class="etb-tip-pill active" data-tip="0">
                                <input type="radio" name="etb_driver_tip" value="0" checked>
                                <span><?php echo esc_html( ETB_I18n::t( 'None' ) ); ?></span>
                            </label>
                            <label class="etb-tip-pill" data-tip="10">
                                <input type="radio" name="etb_driver_tip" value="10">
                                <span>10%</span>
                            </label>
                            <label class="etb-tip-pill" data-tip="15">
                                <input type="radio" name="etb_driver_tip" value="15">
                                <span>15%</span>
                            </label>
                            <label class="etb-tip-pill" data-tip="20">
                                <input type="radio" name="etb_driver_tip" value="20">
                                <span>20%</span>
                            </label>
                        </div>

                        <!-- Émoji persistant (s'anime puis se fige, réactif au survol) -->
                        <div class="etb-tip-persistent-badge" style="display: none; cursor: pointer;" title="<?php echo esc_attr( ETB_I18n::t( 'Hover to animate' ) ); ?>">
                            <img class="etb-tip-badge-img" src="" alt="tip-emoji">
                        </div>

                        <input type="hidden" name="etb_tip_amount" id="etb-chk-tip-amount" value="0">
                    </div>

                    <!-- Total Prix Net Garanti -->
                    <div class="etb-chk-price-breakdown">
                        <div class="etb-chk-price-row">
                            <span><?php echo esc_html( ETB_I18n::t( 'Base Fare' ) ); ?></span>
                            <span id="etb-chk-breakdown-base"><?php echo esc_html( $formatted_price ); ?></span>
                        </div>

                        <div class="etb-chk-price-row" id="etb-chk-tip-row" style="display: none; color: var(--etb-success);">
                            <span><?php echo esc_html( ETB_I18n::t( 'Driver Tip' ) ); ?> (<strong id="etb-chk-tip-percent">10%</strong>)</span>
                            <span id="etb-chk-breakdown-tip">+ 0 €</span>
                        </div>
                        <!-- Lignes dynamiques distinctes : Baby Seat et Booster Seat -->
                        <div class="etb-chk-price-row" id="etb-chk-baby-seats-row" style="display: none; color: var(--etb-accent-gold);">
                            <span id="etb-chk-baby-seats-label"><?php echo esc_html( ETB_I18n::t( 'Extra Baby Seat' ) ); ?></span>
                            <span id="etb-chk-breakdown-baby-seats">+ 0 €</span>
                        </div>
                        <div class="etb-chk-price-row" id="etb-chk-booster-seats-row" style="display: none; color: var(--etb-accent-gold);">
                            <span id="etb-chk-booster-seats-label"><?php echo esc_html( ETB_I18n::t( 'Extra Booster Seat' ) ); ?></span>
                            <span id="etb-chk-breakdown-booster-seats">+ 0 €</span>
                        </div>
                        <div class="etb-chk-price-row total-row">
                            <span><?php echo esc_html( ETB_I18n::t( 'Total (All Inclusive)' ) ); ?></span>
                            <strong id="etb-chk-total-price"><?php echo esc_html( $formatted_price ); ?></strong>
                        </div>
                    </div>

                    <!-- Message d'erreur / Feedback avant envoi -->
                    <div class="etb-chk-feedback" id="etb-chk-feedback" style="display: none;"></div>

                    <!-- Bandeau de réservation urgente (< min_delay) pilotable en PHP & JS -->
                    <?php
                    $urgent_heading_txt = function_exists( 'etb_get_urgent_pickup_heading' )
                        ? etb_get_urgent_pickup_heading( $min_delay_hours )
                        : ETB_I18n::t( 'Pickup in less than 24h?' );
                    ?>
                    <div id="etb-chk-urgent-notice-box" style="<?php echo $is_urgent_booking ? 'display: block;' : 'display: none;'; ?> background: var(--etb-danger-bg); border: 1px solid var(--etb-danger-border); border-radius: 10px; padding: 12px 14px; margin-bottom: 14px; font-size: 12px; font-weight: 500; color: var(--etb-text-primary); line-height: 1.45; text-align:center;">
                        <strong style="color: var(--etb-danger); display: block; margin-bottom: 2px;"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align: -2px; margin-right: 5px;"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg><?php echo esc_html( $urgent_heading_txt ); ?></strong>
                        <?php echo esc_html( ETB_I18n::t( 'We confirm availability first and reply within 1h (8 AM – 9 PM). Pay only once confirmed.' ) ); ?>
                    </div>
                    <!-- Bandeau Upon Request (Disponibilité à confirmer) -->
                    <div id="etb-chk-upon-request-notice" style="<?php echo $is_upon_request ? 'display: block;' : 'display: none;'; ?> background: var(--etb-brand-soft); border: 1px solid var(--etb-brand); border-radius: 10px; padding: 12px 14px; margin-bottom: 14px; font-size: 12px; font-weight: 500; color: var(--etb-text-primary); line-height: 1.45; text-align:center;">
                        <strong style="color: var(--etb-brand-ink); display: block; margin-bottom: 2px;">⭐ <?php echo esc_html( ETB_I18n::t( 'Limited Availability' ) ); ?></strong>
                        <?php echo esc_html( ETB_I18n::t( 'Rare vehicle, confirmed manually' ) ); ?><br>
                        <?php echo esc_html( ETB_I18n::t( 'Reply within 1h (8 AM – 9 PM)' ) ); ?>
                    </div>
                    
                    <!-- Option "Pay Later" (masquée si devis, upon request ou réservation urgente) - LEGACY, kept for JS compatibility -->
                    <div id="etb-chk-pay-later-wrap" style="text-align: center; margin-bottom: 12px; <?php echo $is_manual_approval_flow ? 'display: none;' : ''; ?>">
                        <a href="#" id="etb-chk-pay-later-link" style="display: none; font-size: 13px; font-weight: 700; color: var(--etb-text-secondary, #94a3b8); text-decoration: underline; transition: color 0.2s ease;">
                            <?php echo esc_html( ETB_I18n::t( 'Or book now and Pay Later ➔' ) ); ?>
                        </a>
                    </div>

                    <!-- Boutons d'action principaux -->
                    <div class="etb-chk-action-buttons" >
                        <?php
                        $whatsapp_number = ! empty( $gen_settings['company_whatsapp'] )
                            ? preg_replace( '/[^0-9]/', '', $gen_settings['company_whatsapp'] )
                            : '';
                        ?>
                        <?php if ( ! $is_manual_approval_flow ) : ?>
                            <!-- Réservation standard : TROIS boutons visibles -->
                            <!-- 1. Book & Pay (Direct payment flow) -->
                            <button type="button" class="etb-chk-submit-btn" id="etb-chk-submit-btn">
                                <span id="etb-chk-submit-text"><?php echo esc_html( ETB_I18n::t( 'Book & Pay' ) ); ?></span>
                                <span class="etb-chk-subtitle"><?php echo esc_html( ETB_I18n::t( 'Instant confirmation' ) ); ?></span>
                                <span class="dashicons dashicons-lock"></span>
                            </button>
                            <!-- 2. Submit Request (Quote flow) -->
                            <button type="button" class="etb-chk-submit-btn etb-chk-submit-btn--secondary" id="etb-chk-submit-quote-btn">
                                <span><?php echo esc_html( ETB_I18n::t( 'Submit Request' ) ); ?></span>
                                <span class="etb-chk-subtitle"><?php echo esc_html( ETB_I18n::t( 'No payment, no commitment' ) ); ?></span>
                               
                            </button>
                            <!-- 3. WhatsApp Us (réglementation) -->
                            <?php if ( ! empty( $whatsapp_number ) ) : ?>
                            <a href="<?php echo esc_url( 'https://wa.me/' . ltrim( $whatsapp_number, '+' ) ); ?>" target="_blank" rel="noopener" class="etb-chk-submit-btn etb-chk-submit-btn--secondary etb-chk-whatsapp-btn" id="etb-chk-whatsapp-btn" aria-label="<?php echo esc_attr( ETB_I18n::t( 'WhatsApp Us' ) ); ?>">
                                <span><?php echo esc_html( ETB_I18n::t( 'WhatsApp Us' ) ); ?></span>
                                <span class="dashicons dashicons-whatsapp"></span>
                            </a>
                            <?php endif; ?>
                        <?php else : ?>
                            <!-- Urgent / Upon Request / Custom Quote : AUCUN bouton Book & Pay ; uniquement Demande + WhatsApp -->
                            <button type="button" class="etb-chk-submit-btn etb-chk-request-btn" id="etb-chk-request-btn">
                                <span id="etb-chk-request-text">
                                    <?php
                                    if ( $is_urgent_booking ) {
                                        echo esc_html( ETB_I18n::t( 'Request Urgent Booking' ) );
                                    } else {
                                        echo esc_html( ETB_I18n::t( 'Submit Request' ) );
                                    }
                                    ?>
                                </span>
                                <span class="etb-chk-subtitle"><?php echo esc_html( ETB_I18n::t( 'Reply within 1h' ) ); ?></span>
                                <span class="dashicons dashicons-arrow-right-alt2"></span>
                            </button>
                            <?php if ( ! empty( $whatsapp_number ) ) : ?>
                            <a href="<?php echo esc_url( 'https://wa.me/' . ltrim( $whatsapp_number, '+' ) ); ?>" target="_blank" rel="noopener" class="etb-chk-submit-btn etb-chk-submit-btn--secondary etb-chk-whatsapp-btn" id="etb-chk-whatsapp-btn" aria-label="<?php echo esc_attr( ETB_I18n::t( 'WhatsApp Us' ) ); ?>">
                                <span><?php echo esc_html( ETB_I18n::t( 'WhatsApp Us' ) ); ?></span>
                                <span class="dashicons dashicons-whatsapp"></span>
                            </a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    

                </div>
            </div> <!-- FIN .etb-checkout-right-col (COLONNE 2) -->

        </div> <!-- FIN .etb-checkout-layout (FIN DU GRID 2 COLONNES) -->
    </form>

    <!-- Configuration WhatsApp : données côté serveur injectées en JS -->
    <script>
    window.etbCheckoutWhatsapp = {
        company_name: <?php echo json_encode( $company_legal_name ); ?>,
        vehicle_name: <?php echo json_encode( $vehicle_name ); ?>,
        pickup_addr: <?php echo json_encode( $pickup_addr ); ?>,
        dropoff_addr: <?php echo json_encode( $dropoff_addr ); ?>,
        formatted_datetime_display: <?php echo json_encode( $formatted_datetime_display ); ?>,
        currency_symbol: <?php echo json_encode( $currency_symbol ); ?>,
        price_val: <?php echo json_encode( $price_val ); ?>,
        is_urgent: <?php echo $is_urgent_booking ? 'true' : 'false'; ?>,
        is_upon_request: <?php echo $is_upon_request ? 'true' : 'false'; ?>,
        is_custom_quote: <?php echo $is_custom_quote ? 'true' : 'false'; ?>,
    };
    </script>

    <script>
    (function() {
        function el(id) { return document.getElementById(id); }
        function txt(id) { var e = el(id); return e ? e.textContent.trim() : ''; }

        document.addEventListener('DOMContentLoaded', function() {
            var btn = el('etb-chk-whatsapp-btn');
            if ( ! btn ) return;

            // Numéro de base : l'URL est réécrite à chaque clic avec le message prérempli.
            var number = ( btn.getAttribute('href') || '' ).replace( 'https://wa.me/', '' ).split('?')[0];

            btn.addEventListener('click', function(e) {
                var data = window.etbCheckoutWhatsapp || {};

                var firstName = el( 'etb-passenger-first-name' ) ? el( 'etb-passenger-first-name' ).value.trim() : '';
                var lastName  = el( 'etb-passenger-last-name' )  ? el( 'etb-passenger-last-name' ).value.trim()  : '';
                var email     = el( 'etb-passenger-email' )     ? el( 'etb-passenger-email' ).value.trim()     : '';
                var phoneEl   = el( 'etb-passenger-phone' );
                var phone     = ( phoneEl && phoneEl.iti && typeof phoneEl.iti.getNumber === 'function' )
                    ? ( phoneEl.iti.getNumber() || phoneEl.value.trim() )
                    : ( phoneEl ? phoneEl.value.trim() : '' );

                var pax    = el( 'etb-chk-pax-input' )    ? el( 'etb-chk-pax-input' ).value    : '1';
                var bag    = el( 'etb-chk-bag-input' )    ? el( 'etb-chk-bag-input' ).value    : '0';
                var cabin  = el( 'etb-chk-cabin-bag-input' ) ? el( 'etb-chk-cabin-bag-input' ).value : '0';
                var baby   = el( 'etb-chk-baby-seats' )   ? el( 'etb-chk-baby-seats' ).value   : '0';
                var booster= el( 'etb-chk-booster-seats' ) ? el( 'etb-chk-booster-seats' ).value : '0';

                var tipPct = '0';
                var activePill = document.querySelector( '.etb-tip-pill.active' );
                if ( activePill ) tipPct = activePill.getAttribute( 'data-tip' ) || '0';

                var lines = [];
                // En-tête contextuel selon l'état de la course (urgent / dispo / devis)
                var isUrgent = el('etb-chk-is-urgent') ? el('etb-chk-is-urgent').value === '1' : !!data.is_urgent;
                var isUpon   = el('etb-chk-is-upon-request') ? el('etb-chk-is-upon-request').value === '1' : !!data.is_upon_request;
                var isQuote  = !!data.is_custom_quote;
                var header   = 'New reservation';
                if ( isUrgent ) header = '🔴 URGENT BOOKING REQUEST 🔴';
                else if ( isUpon ) header = '⭐ LIMITED AVAILABILITY REQUEST ⭐';
                else if ( isQuote ) header = '📝 CUSTOM QUOTE REQUEST';
                lines.push( header + ' - ' + ( data.company_name || '' ) );
                lines.push( '' );
                lines.push( '● Passenger : ' + firstName + ' ' + lastName );
                if ( email ) lines.push( '●  Email : ' + email );
                if ( phone ) lines.push( '●  Phone : ' + phone );
                lines.push( '' );
                lines.push( '● Vehicle : ' + ( data.vehicle_name || '—' ) );
                lines.push( '● Pickup : ' + ( data.pickup_addr || '—' ) );
                lines.push( '● Drop-off : ' + ( data.dropoff_addr || '—' ) );
                lines.push( '● Date & Time : ' + ( data.formatted_datetime_display || '—' ) );
                lines.push( '' );
                lines.push( '● Passengers : ' + pax );
                lines.push( '● Small Bags : ' + cabin );
                lines.push( '● Large Bags : ' + bag );

                if ( parseInt( baby, 10 ) > 0 ) {
                    lines.push( '● Baby Seat : ' + baby + ' ' + txt( 'etb-chk-breakdown-baby-seats' ) );
                }
                if ( parseInt( booster, 10 ) > 0 ) {
                    lines.push( '● Booster Seat : ' + booster + ' ' + txt( 'etb-chk-breakdown-booster-seats' ) );
                }

                lines.push( '' );
                lines.push( '● Base Fare : ' + txt( 'etb-chk-breakdown-base' ) );
                if ( parseInt( tipPct, 10 ) > 0 ) {
                    lines.push( '● Driver Tip : ' + tipPct + '% ' + txt( 'etb-chk-breakdown-tip' ) );
                }
                lines.push( '' );
                lines.push( '● Total : ' + txt( 'etb-chk-total-price' ) );

                var message = lines.join( '\n' );
                // On réécrit le lien avec le message prérempli puis on laisse
                // la navigation par défaut s'effectuer (target="_blank").
                btn.href = 'https://wa.me/' + number + '?text=' + encodeURIComponent( message );
            });
        });
    })();
    </script>

    <?php if ( $etb_is_editing ) : ?>
    <script>
    (function(){
        var fill = <?php echo json_encode( $etb_fill ); ?>;
        var map = {
            'first_name': 'etb-passenger-first-name',
            'last_name':  'etb-passenger-last-name',
            'email':      'etb-passenger-email',
            'phone':      'etb-passenger-phone',
            'flight':     'etb-flight-number',
            'sign':       'etb-pickup-sign',
            'occasion':   'etb-chk-occasion-select',
            'notes':      'etb-chauffeur-notes',
            'pax':        'etb-chk-pax-input',
            'bag':        'etb-chk-bag-input',
            'medium':     'etb-chk-medium-bag-input',
            'cabin':      'etb-chk-cabin-bag-input',
            'baby':       'etb-chk-baby-seats',
            'booster':    'etb-chk-booster-seats'
        };
        for ( var key in map ) {
            if ( ! Object.prototype.hasOwnProperty.call( fill, key ) ) continue;
            var el = document.getElementById( map[key] );
            if ( el ) el.value = fill[key] != null ? fill[key] : '';
        }

        // Le select Passagers doit contenir l'option restaurée (plafond véhicule)
        var paxSel = document.getElementById( 'etb-chk-pax-input' );
        if ( paxSel && fill.pax ) {
            var opt = paxSel.querySelector( 'option[value="' + parseInt( fill.pax, 10 ) + '"]' );
            if ( ! opt ) {
                var maxPax = parseInt( fill.pax, 10 ) || 1;
                var html = '';
                for ( var i = 1; i <= maxPax; i++ ) html += '<option value="' + i + '">' + i + '</option>';
                paxSel.innerHTML = html;
            }
            paxSel.value = String( parseInt( fill.pax, 10 ) || 1 );
        }

        // Rafraîchit l'aperçu du bouton Bags ("9S, 3M, 4L") après restauration
        window.addEventListener( 'load', function () {
            setTimeout( function () {
                if ( typeof window.etbRefreshBagsPreview === 'function' ) window.etbRefreshBagsPreview();
            }, 350 );
        } );

        // Restauration du pourboire : on coche la bonne pilule (None / 10% / 15% / 20%)
        // Cela met à jour aussi le total affiché via recalculateTotalWithTip().
        window.addEventListener('load', function () {
            setTimeout(function () {
                var tipPct = parseInt( fill.tip, 10 ) || 0;
                var targetPill = document.querySelector('.etb-tip-pill[data-tip="' + tipPct + '"]');
                if ( targetPill ) {
                    document.querySelectorAll('.etb-tip-pill').forEach(function(p){ p.classList.remove('active'); });
                    targetPill.classList.add('active');
                    var radio = targetPill.querySelector('input[type="radio"]');
                    if ( radio ) radio.checked = true;
                    // Déclenche le recalcul du total (le JS du checkout expose recalculateTotalWithTip)
                    if ( typeof recalculateTotalWithTip === 'function' ) {
                        recalculateTotalWithTip( tipPct );
                    }
                }
            }, 300);
        });

        // Le formatage intl-tel-input v29 du téléphone pré-rempli est géré à l'initialisation dans 02-phone-intl.js.
    })();
    </script>
    <?php endif; ?>

</div>
