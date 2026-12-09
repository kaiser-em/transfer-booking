<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ETB_Ajax {
    public function __construct() {

        add_action( 'wp_ajax_etb_resync_booking', array( $this, 'handle_resync_booking' ) );


        // Nouvelle route AJAX pour le calcul de prix en direct (Point A -> Point B)
        add_action( 'wp_ajax_etb_quick_pricing', array( $this, 'handle_quick_pricing' ) );
        add_action( 'wp_ajax_nopriv_etb_quick_pricing', array( $this, 'handle_quick_pricing' ) );

       // Route AJAX pour le Checkout Blacklane ([etb_checkout])
        add_action( 'wp_ajax_etb_submit_checkout', array( $this,'handle_submit_checkout' ) );
        add_action( 'wp_ajax_nopriv_etb_submit_checkout', array( $this, 'handle_submit_checkout' ) );

        /// Route AJAX pour générer un jeton de devis scellé (Quote Token Handoff)
        add_action( 'wp_ajax_etb_create_quote', array( $this, 'handle_create_quote' ) );
        add_action( 'wp_ajax_nopriv_etb_create_quote', array( $this, 'handle_create_quote' ) );

        // Route AJAX légère pour renouveler le nonce public (pages mises en cache / sessions expirées)
        add_action( 'wp_ajax_etb_refresh_nonce', array( $this, 'handle_refresh_nonce' ) );
        add_action( 'wp_ajax_nopriv_etb_refresh_nonce', array( $this, 'handle_refresh_nonce' ) );

        // Route AJAX pour initialiser le paiement ou l'empreinte bancaire Stripe
        add_action( 'wp_ajax_etb_create_payment_intent', array( $this, 'handle_create_payment_intent' ) );
        add_action( 'wp_ajax_nopriv_etb_create_payment_intent', array( $this, 'handle_create_payment_intent' ) );

        // Route AJAX pour le règlement d'un devis validé ([etb_payment])
        add_action( 'wp_ajax_etb_settle_quote_payment', array( $this, 'handle_settle_quote_payment' ) );
        add_action( 'wp_ajax_nopriv_etb_settle_quote_payment', array( $this, 'handle_settle_quote_payment' ) );

        // Route AJAX : Checker de vol OAG (état du vol en temps réel)
        add_action( 'wp_ajax_etb_check_flight', array( $this, 'handle_check_flight' ) );
        add_action( 'wp_ajax_nopriv_etb_check_flight', array( $this, 'handle_check_flight' ) );

        // Événement automatique de relance en arrière-plan (Panier abandonné +1h)
        add_action( 'etb_check_abandoned_payment', array( $this, 'handle_abandoned_payment_reminder' ), 10, 1 );

        // Route pour les webhooks Stripe (legacy admin-ajax - kept for backward compat)
        add_action( 'wp_ajax_etb_stripe_webhook', array( $this, 'handle_stripe_webhook' ) );
        add_action( 'wp_ajax_nopriv_etb_stripe_webhook', array( $this, 'handle_stripe_webhook' ) );

        // Route REST dédiée pour les webhooks Stripe (recommandée)
        add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
    }


    /**
     * Enregistre les endpoints REST API du plugin.
     */
    public function register_rest_routes() {
        register_rest_route( 'etb/v1', '/stripe/webhook', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'handle_stripe_webhook_rest' ),
            'permission_callback' => '__return_true', // Public endpoint, secured by Stripe signature verification
            'args'                => array(),
        ) );
    }


    /**
     * Traite un webhook Stripe via l'API REST (endpoint recommandé).
     * Partage la logique de traitement avec handle_stripe_webhook() via process_stripe_webhook().
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function handle_stripe_webhook_rest( $request ) {
        $payload    = $request->get_body();
        $sig_header = $request->get_header( 'stripe-signature' );
        $secret     = ETB_Stripe::get_webhook_secret();

        if ( empty( $secret ) ) {
            ETB_Logger::error( 'Stripe webhook (REST) reçu mais secret de signature (whsec_) manquant', 'stripe' );
            return new WP_REST_Response( array( 'message' => 'Configuration Stripe incomplète' ), 400 );
        }

        if ( ! ETB_Stripe::verify_webhook_signature( $payload, $sig_header, $secret ) ) {
            ETB_Logger::error( 'Signature Stripe invalide ou expirée (REST)', 'stripe' );
            return new WP_REST_Response( array( 'message' => 'Signature invalide' ), 403 );
        }

        $event = json_decode( $payload, true );
        if ( ! is_array( $event ) || empty( $event['type'] ) ) {
            return new WP_REST_Response( array( 'message' => 'Payload Stripe invalide' ), 400 );
        }

        $this->process_stripe_webhook_event( $event );

        return new WP_REST_Response( array( 'received' => true ), 200 );
    }


    /**
     * Traite un webhook Stripe via admin-ajax (legacy - maintenu pour compatibilité).
     */
    public function handle_stripe_webhook() {
        $payload    = file_get_contents( 'php://input' );
        $sig_header = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
        $secret     = ETB_Stripe::get_webhook_secret();

        if ( empty( $secret ) ) {
            ETB_Logger::error( 'Stripe webhook reçu mais secret de signature (whsec_) manquant', 'stripe' );
            wp_send_json_error( array( 'message' => 'Configuration Stripe incomplète' ), 400 );
        }

        if ( ! ETB_Stripe::verify_webhook_signature( $payload, $sig_header, $secret ) ) {
            ETB_Logger::error( 'Signature Stripe invalide ou expirée', 'stripe' );
            wp_send_json_error( array( 'message' => 'Signature invalide' ), 403 );
        }

        $event = json_decode( $payload, true );
        if ( ! is_array( $event ) || empty( $event['type'] ) ) {
            wp_send_json_error( array( 'message' => 'Payload Stripe invalide' ), 400 );
        }

        $this->process_stripe_webhook_event( $event );

        wp_send_json_success( array( 'received' => true ) );
    }


    /**
     * Logique métier partagée pour le traitement des événements Stripe.
     * Appelé par handle_stripe_webhook() (admin-ajax) et handle_stripe_webhook_rest() (REST).
     *
     * @param array $event Événement Stripe décodé
     */
    private function process_stripe_webhook_event( $event ) {
        $object   = $event['data']['object'] ?? array();
        $event_id = sanitize_text_field( $event['id'] ?? '' );

        // Idempotence : Stripe peut rejouer ou dupliquer un même événement (réessais, livraisons concurrentes).
        if ( '' !== $event_id ) {
            if ( get_transient( 'etb_wh_done_' . md5( $event_id ) ) ) {
                ETB_Logger::info( 'Stripe webhook déjà traité (ignoré) : ' . $event_id, 'stripe' );
                return;
            }
            if ( ! ETB_Security::acquire_lock( 'wh_' . $event_id, 120 ) ) {
                ETB_Logger::info( 'Stripe webhook en cours de traitement (ignoré) : ' . $event_id, 'stripe' );
                return;
            }
        }

        try {
        switch ( $event['type'] ) {
            case 'payment_intent.succeeded':
                $this->handle_payment_success( $object );
                break;

            case 'payment_intent.payment_failed':
                $this->handle_payment_failure( $object );
                break;

            case 'charge.refunded':
                $this->handle_refund( $object );
                break;

            case 'payment_intent.canceled':
                $this->handle_payment_canceled( $object );
                break;

            case 'payment_intent.amount_capturable_updated':
                $this->handle_payment_authorized( $object );
                break;

            default:
                // Événement non géré : on log pour traçabilité mais on répond 200 à Stripe
                ETB_Logger::info( 'Stripe webhook event non traité : ' . $event['type'], 'stripe' );
                break;
        }

            if ( '' !== $event_id ) {
                set_transient( 'etb_wh_done_' . md5( $event_id ), 1, 3 * DAY_IN_SECONDS );
            }
        } finally {
            if ( '' !== $event_id ) {
                ETB_Security::release_lock( 'wh_' . $event_id );
            }
        }
    }


    /**
     * Traitement AJAX du bouton "Transférer vers LimoExpress"
     */
    public function handle_resync_booking() {
        // Validation de sécurité standardisée (check_ajax_referer inclut wp_verify_nonce + wp_die)
        $booking_id = absint( $_POST['booking_id'] ?? 0 );
        check_ajax_referer( 'etb_booking_nonce', 'nonce' );

        if ( ! current_user_can( 'edit_post', $booking_id ) ) {
            ETB_Logger::ajax_error( 'resync_booking', 'Autorisation refusée', array( 'booking_id' => $booking_id ) );
            wp_send_json_error( array( 'message' => 'Autorisation refusée.' ) );
        }

        // Reconstitution des données de la réservation depuis la base WordPress
        $pricing = get_post_meta( $booking_id, '_etb_pricing_details', true );
        if ( ! is_array( $pricing ) ) {
            $pricing = array(
                'grand_total'     => floatval( get_post_meta( $booking_id, '_etb_total_price', true ) ),
                'duration_hours'  => floatval( get_post_meta( $booking_id, '_etb_duration_hours', true ) ?: 1 ),
                'discount_amount' => floatval( get_post_meta( $booking_id, '_etb_discount_amount', true ) ?: 0 ),
                'promo_code'      => get_post_meta( $booking_id, '_etb_promo_code', true ) ?: '',
            );
        }

        // Récupération des données exhaustives du Checkout & Circuit
        $baby_seat_count    = absint( get_post_meta( $booking_id, '_etb_baby_seat_count', true ) );
        $booster_seat_count = absint( get_post_meta( $booking_id, '_etb_booster_seat_count', true ) );
        $total_child_seats  = absint( get_post_meta( $booking_id, '_etb_total_child_seats', true ) ?: ($baby_seat_count + $booster_seat_count) );
        $tip_amount         = floatval( get_post_meta( $booking_id, '_etb_tip_amount', true ) );
        $child_seat_fee     = floatval( get_post_meta( $booking_id, '_etb_child_seat_fee', true ) );
        $payment_intent_id  = get_post_meta( $booking_id, '_etb_stripe_payment_intent_id', true );
        $status             = get_post_meta( $booking_id, '_etb_status', true );
        $is_paid            = ( 'confirmed' === $status || ! empty( $payment_intent_id ) );

        $extra_fees = array();
        if ( $child_seat_fee > 0 ) {
            $extra_fees[] = array(
                'category' => 'child_seat_fee',
                'amount'   => (float) round( $child_seat_fee, 2 ),
                'value'    => (float) round( $child_seat_fee, 2 ),
                'active'   => true,
            );
        }
        if ( $tip_amount > 0 ) {
            $extra_fees[] = array(
                'category' => 'gratuity_amount',
                'amount'   => (float) round( $tip_amount, 2 ),
                'value'    => (float) round( $tip_amount, 2 ),
                'active'   => true,
            );
        }

        $data = array(
            'vehicles'           => get_post_meta( $booking_id, '_etb_vehicles', true ) ?: array(),
            'adults'             => absint( get_post_meta( $booking_id, '_etb_adults', true ) ),
            'children'           => absint( get_post_meta( $booking_id, '_etb_children', true ) ),
            'pickup_id'          => absint( get_post_meta( $booking_id, '_etb_pickup_id', true ) ),
            'pickup_address'     => get_post_meta( $booking_id, '_etb_pickup_address', true ) ?: '',
            'dropoff_info'       => get_post_meta( $booking_id, '_etb_dropoff_info', true ) ?: '',
            'option_id'          => get_post_meta( $booking_id, '_etb_circuit_option_id', true ) ?: '',
            'circuit_id'         => absint( get_post_meta( $booking_id, '_etb_circuit_id', true ) ),
            'extras'             => get_post_meta( $booking_id, '_etb_extras', true ) ?: array(),
            'name'               => get_post_meta( $booking_id, '_etb_customer_name', true ) ?: '',
            'first_name'         => get_post_meta( $booking_id, '_etb_customer_first_name', true ) ?: '',
            'last_name'          => get_post_meta( $booking_id, '_etb_customer_last_name', true ) ?: '',
            'email'              => get_post_meta( $booking_id, '_etb_customer_email', true ) ?: '',
            'phone'              => get_post_meta( $booking_id, '_etb_customer_phone', true ) ?: '',
            'date'               => get_post_meta( $booking_id, '_etb_booking_date', true ) ?: '',
            'time'               => get_post_meta( $booking_id, '_etb_booking_time', true ) ?: '',
            'luggage'            => absint( get_post_meta( $booking_id, '_etb_luggage', true ) ),
            'checked_luggage'    => absint( get_post_meta( $booking_id, '_etb_checked_luggage', true ) ),
            'medium_luggage'     => absint( get_post_meta( $booking_id, '_etb_medium_luggage', true ) ),
            'cabin_bags'         => absint( get_post_meta( $booking_id, '_etb_cabin_bags', true ) ),
            'baby_seat_count'    => $baby_seat_count,
            'booster_seat_count' => $booster_seat_count,
            'total_child_seats'  => $total_child_seats,
            'tip_amount'         => $tip_amount,
            'extra_fees'         => $extra_fees,
            'paid'               => $is_paid,
            'payment_logs'       => get_post_meta( $booking_id, '_etb_payment_logs', true ) ?: array(),
            'payment_intent_id'  => $payment_intent_id,
            'flight_number'      => get_post_meta( $booking_id, '_etb_flight_number', true ) ?: '',
            'waiting_board_text' => get_post_meta( $booking_id, '_etb_waiting_board_text', true ) ?: '',
            'cost_center'        => get_post_meta( $booking_id, '_etb_cost_center', true ) ?: '',
            'occasion'         => get_post_meta( $booking_id, '_etb_occasion', true ) ?: '',
            'booker_name'       => get_post_meta( $booking_id, '_etb_booker_name', true ) ?: '',
            'booker_first_name' => get_post_meta( $booking_id, '_etb_booker_first_name', true ) ?: '',
            'booker_last_name'  => get_post_meta( $booking_id, '_etb_booker_last_name', true ) ?: '',
            'booker_email'      => get_post_meta( $booking_id, '_etb_booker_email', true ) ?: '',
            'booker_phone'     => get_post_meta( $booking_id, '_etb_booker_phone', true ) ?: '',
            'booker_type'      => get_post_meta( $booking_id, '_etb_booker_type', true ) ?: '',
            'billing_company'  => get_post_meta( $booking_id, '_etb_billing_company', true ) ?: '',
            'billing_address'  => get_post_meta( $booking_id, '_etb_billing_address', true ) ?: '',
            'note'               => get_post_meta( $booking_id, '_etb_note', true ) ?: '',
            'pricing'            => $pricing,
        );

        if ( ! class_exists( 'ETB_Dispatcher_Manager' ) ) {
            ETB_Logger::ajax_error( 'resync_booking', 'Gestionnaire de dispatch introuvable', array( 'booking_id' => $booking_id ) );
            wp_send_json_error( array( 'message' => 'Gestionnaire de dispatch introuvable.' ) );
        }

        $dispatch_result = ETB_Dispatcher_Manager::dispatch_booking( $booking_id, $data );

        if ( $dispatch_result['success'] ) {
            $gen_settings    = get_option( 'etb_general_settings', array() );
            $active_dispatcher = $gen_settings['active_dispatcher'] ?? 'none';

            if ( 'kymark' === $active_dispatcher ) {
                $kymark_id   = get_post_meta( $booking_id, '_etb_kymark_booking_id', true );
                $kymark_uuid = get_post_meta( $booking_id, '_etb_kymark_uuid', true );
                wp_send_json_success( array(
                    'kymark_id'   => $kymark_id,
                    'kymark_uuid' => $kymark_uuid,
                ) );
            } else {
                $limo_id      = get_post_meta( $booking_id, '_etb_limo_booking_id', true );
                $client_debug = get_post_meta( $booking_id, '_etb_limo_client_debug', true );
                wp_send_json_success( array(
                    'limo_id'      => $limo_id,
                    'client_debug' => $client_debug,
                ) );
            }
        } else {
            wp_send_json_error( array( 'message' => $dispatch_result['message'] ) );
        }
    }

    /**
     * Traite un paiement réussi (payment_intent.succeeded)
     */
    private function handle_payment_success( $intent ) {
        $booking_id = absint( $intent['metadata']['booking_id'] ?? 0 );
        $intent_id  = sanitize_text_field( $intent['id'] ?? '' );

        if ( empty( $booking_id ) ) {
            ETB_Logger::error( sprintf( 'PaymentIntent sans booking_id: %s', $intent_id ), 'stripe' );
            return;
        }

        // 1. Mise à jour du statut de la réservation
        update_post_meta( $booking_id, '_etb_payment_status', 'confirmed' );
        update_post_meta( $booking_id, '_etb_stripe_payment_intent_id', $intent_id );

        // 2. Si c'est un flux "Book & Pay" (statut awaiting_payment), dispatcher vers Kymark/LimoExpress MAINTENANT
        $current_status = get_post_meta( $booking_id, '_etb_status', true );
        if ( 'awaiting_payment' === $current_status ) {
            // Verrou par réservation : évite un double dispatch (et des sous-réservations en double en multi-trajets)
            // si deux livraisons du webhook, ou le webhook et le règlement navigateur, se croisent.
            $lock_key = 'dispatch_' . $booking_id;
            if ( ETB_Security::acquire_lock( $lock_key, 300 ) ) {
                try {
                    wp_cache_delete( $booking_id, 'post_meta' );
                    if ( 'awaiting_payment' === get_post_meta( $booking_id, '_etb_status', true ) ) {
                        $this->dispatch_booking_after_payment( $booking_id, $intent_id );
                    }
                } finally {
                    ETB_Security::release_lock( $lock_key );
                }
            }
        }

        // 3. Log structuré
        ETB_Logger::payment_log(
            $booking_id,
            'payment_success',
            floatval( $intent['amount'] ?? 0 ) / 100,
            strtoupper( $intent['currency'] ?? '' ),
            'completed',
            sprintf( 'Stripe PaymentIntent %s', $intent_id )
        );
    }

    /**
     * Dispatch une réservation vers Kymark/LimoExpress après paiement réussi (flux Book & Pay)
     */
    private function dispatch_booking_after_payment( $booking_id, $payment_intent_id ) {
        // Reconstruction des données de dispatch depuis les métadonnées WordPress
        $full_name        = get_post_meta( $booking_id, '_etb_customer_name', true );
        $first_name       = get_post_meta( $booking_id, '_etb_customer_first_name', true ) ?: '';
        $last_name        = get_post_meta( $booking_id, '_etb_customer_last_name', true ) ?: '';
        $email            = get_post_meta( $booking_id, '_etb_customer_email', true );
        $phone            = get_post_meta( $booking_id, '_etb_customer_phone', true );
        $date             = get_post_meta( $booking_id, '_etb_booking_date', true );
        $time             = get_post_meta( $booking_id, '_etb_booking_time', true );
        $pickup           = get_post_meta( $booking_id, '_etb_pickup_address', true );
        $dropoff          = get_post_meta( $booking_id, '_etb_dropoff_info', true );
        $mode             = get_post_meta( $booking_id, '_etb_service_type', true ) ?: 'transfer';
        $vehicle_ids      = get_post_meta( $booking_id, '_etb_vehicles', true ) ?: array();
        $passengers_count = absint( get_post_meta( $booking_id, '_etb_adults', true ) );
        $checked_luggage  = absint( get_post_meta( $booking_id, '_etb_checked_luggage', true ) );
        $medium_luggage   = absint( get_post_meta( $booking_id, '_etb_medium_luggage', true ) );
        $cabin_bags       = absint( get_post_meta( $booking_id, '_etb_cabin_bags', true ) );
        $total_luggage    = $checked_luggage + $medium_luggage + $cabin_bags;
        $baby_seat_count  = absint( get_post_meta( $booking_id, '_etb_baby_seat_count', true ) );
        $booster_seat_count = absint( get_post_meta( $booking_id, '_etb_booster_seat_count', true ) );
        $total_child_seats  = $baby_seat_count + $booster_seat_count;
        $tip_amount       = floatval( get_post_meta( $booking_id, '_etb_tip_amount', true ) );
        $child_seat_fee   = floatval( get_post_meta( $booking_id, '_etb_child_seat_fee', true ) );
        $notes            = get_post_meta( $booking_id, '_etb_customer_note', true );
        $flight_number    = get_post_meta( $booking_id, '_etb_flight_number', true );
        $pickup_sign      = get_post_meta( $booking_id, '_etb_waiting_board_text', true );
        $cost_center      = get_post_meta( $booking_id, '_etb_cost_center', true );
        $occasion         = get_post_meta( $booking_id, '_etb_occasion', true ) ?: '';
        $booker_type      = get_post_meta( $booking_id, '_etb_booker_type', true ) ?: '';
        $booker_name        = get_post_meta( $booking_id, '_etb_booker_name', true ) ?: '';
        $booker_first_name  = get_post_meta( $booking_id, '_etb_booker_first_name', true ) ?: '';
        $booker_last_name   = get_post_meta( $booking_id, '_etb_booker_last_name', true ) ?: '';
        $booker_email       = get_post_meta( $booking_id, '_etb_booker_email', true ) ?: '';
        $booker_phone     = get_post_meta( $booking_id, '_etb_booker_phone', true ) ?: '';
        $billing_company  = get_post_meta( $booking_id, '_etb_billing_company', true ) ?: '';
        $billing_address  = get_post_meta( $booking_id, '_etb_billing_address', true ) ?: '';
        $base_fare        = floatval( get_post_meta( $booking_id, '_etb_base_price', true ) );
        $grand_total      = floatval( get_post_meta( $booking_id, '_etb_total_price', true ) );
        $is_multi_trip    = ( '1' === (string) get_post_meta( $booking_id, '_etb_is_multi_trip', true ) );
        $order_trips      = get_post_meta( $booking_id, '_etb_order_trips', true ) ?: array();

        $extra_fees = array();
        if ( $child_seat_fee > 0 ) {
            $extra_fees[] = array(
                'category' => 'child_seat_fee',
                'amount'   => (float) round( $child_seat_fee, 2 ),
                'value'    => (float) round( $child_seat_fee, 2 ),
                'active'   => true,
            );
        }
        if ( $tip_amount > 0 ) {
            $extra_fees[] = array(
                'category' => 'gratuity_amount',
                'amount'   => (float) round( $tip_amount, 2 ),
                'value'    => (float) round( $tip_amount, 2 ),
                'active'   => true,
            );
        }

        $dispatch_data = array(
            'name'               => $full_name,
            'first_name'         => $first_name,
            'last_name'          => $last_name,
            'email'              => $email,
            'phone'              => $phone,
            'date'               => $date,
            'time'               => $time,
            'pickup_address'     => $pickup,
            'dropoff_info'       => ( 'hourly' === $mode ) ? sprintf( 'By the hour (%sh - As Directed)', get_post_meta( $booking_id, '_etb_duration_hours', true ) ?: 1.0 ) : $dropoff,
            'trip_mode'          => $mode,
            'vehicles'           => $vehicle_ids,
            'adults'             => $passengers_count,
            'children'           => 0,
            'luggage'            => $total_luggage,
            'checked_luggage'    => $checked_luggage,
            'medium_luggage'     => $medium_luggage,
            'cabin_bags'         => $cabin_bags,
            'baby_seat_count'    => $baby_seat_count,
            'booster_seat_count' => $booster_seat_count,
            'total_child_seats'  => $total_child_seats,
            'tip_amount'         => $tip_amount,
            'extra_fees'         => $extra_fees,
            'paid'               => true,
            'payment_logs'       => array(),
            'payment_intent_id'  => $payment_intent_id,
            'is_quote'           => false,
            'is_urgent_booking'  => false,
            'is_upon_request'    => false,
            'is_custom_quote'    => false,
            'client_note'        => $notes,
            'dispatcher_alert'   => "═ PAIEMENT CONFIRMÉ ═\nPaymentIntent: $payment_intent_id\n\n" . $notes,
            'note'               => "═ PAIEMENT CONFIRMÉ ═\nPaymentIntent: $payment_intent_id\n\n" . $notes,
            'note_for_driver'    => $notes,
            'flight_number'      => $flight_number,
            'waiting_board_text' => $pickup_sign,
            'cost_center'        => $cost_center,
            'occasion'           => $occasion,
            'booker_type'        => $booker_type,
            'booker_first_name'  => $booker_first_name,
            'booker_last_name'   => $booker_last_name,
            'booker_name'        => $booker_name,
            'booker_email'       => $booker_email,
            'booker_phone'       => $booker_phone,
            'billing_company'    => $billing_company,
            'billing_address'    => $billing_address,
            'pricing'            => array(
                'grand_total'    => $grand_total,
                'base_fare'      => $base_fare,
                'duration_hours' => ( 'hourly' === $mode ) ? floatval( get_post_meta( $booking_id, '_etb_duration_hours', true ) ?: 1.0 ) : 1.0,
            ),
        );

        if ( ! class_exists( 'ETB_Dispatcher_Manager' ) ) {
            require_once ETB_PATH . 'includes/class-etb-dispatcher-manager.php';
        }

        // Dispatch (multi-trip ou mono-trip)
        if ( $is_multi_trip && count( $order_trips ) > 1 ) {
            // Pour le multi-trip, on réutilise la logique existante de handle_submit_checkout
            // mais simplifiée ici car le paiement est déjà fait
            $legs_data_raw = get_post_meta( $booking_id, '_etb_legs_data', true ) ?: array();
            foreach ( $order_trips as $leg_idx => $leg ) {
                $child_id = wp_insert_post( array(
                    'post_title'  => sprintf( 'Sous-trajet #%d - %s (%s)', $leg_idx + 1, $full_name, $date ),
                    'post_type'   => 'tour_booking',
                    'post_status' => 'confirmed',
                ) );
                if ( is_wp_error( $child_id ) || ! $child_id ) continue;

                $leg_meta     = is_array( $legs_data_raw ) ? ( $legs_data_raw[ $leg_idx ] ?? array() ) : array();
                $leg_occasion = ! empty( $leg_meta['occasions'] ) ? sanitize_text_field( $leg_meta['occasions'] ) : $occasion;
                $leg_pax      = ! empty( $leg_meta['pax'] ) ? absint( $leg_meta['pax'] ) : $passengers_count;
                $leg_large    = isset( $leg_meta['large'] ) ? absint( $leg_meta['large'] ) : ( ! empty( $leg_meta['checked'] ) ? absint( $leg_meta['checked'] ) : $checked_luggage );
                $leg_medium   = isset( $leg_meta['medium'] ) ? absint( $leg_meta['medium'] ) : $medium_luggage;
                $leg_small    = isset( $leg_meta['small'] ) ? absint( $leg_meta['small'] ) : ( ! empty( $leg_meta['cabin'] ) ? absint( $leg_meta['cabin'] ) : $cabin_bags );
                $leg_tot_bag  = $leg_large + $leg_medium + $leg_small;
                $leg_flight   = ! empty( $leg_meta['flightNumber'] ) ? sanitize_text_field( $leg_meta['flightNumber'] ) : $flight_number;
                $leg_sign     = ! empty( $leg_meta['greetingSign'] ) ? sanitize_text_field( $leg_meta['greetingSign'] ) : $pickup_sign;

                update_post_meta( $child_id, '_etb_occasion', $leg_occasion );
                update_post_meta( $child_id, '_etb_customer_name', $full_name );
                update_post_meta( $child_id, '_etb_customer_first_name', $first_name );
                update_post_meta( $child_id, '_etb_customer_last_name', $last_name );
                update_post_meta( $child_id, '_etb_customer_email', $email );
                update_post_meta( $child_id, '_etb_customer_phone', $phone );
                update_post_meta( $child_id, '_etb_booker_type', $booker_type );
                update_post_meta( $child_id, '_etb_booker_first_name', $booker_first_name );
                update_post_meta( $child_id, '_etb_booker_last_name', $booker_last_name );
                update_post_meta( $child_id, '_etb_booker_name', $booker_name );
                update_post_meta( $child_id, '_etb_booker_email', $booker_email );
                update_post_meta( $child_id, '_etb_booker_phone', $booker_phone );
                update_post_meta( $child_id, '_etb_billing_company', $billing_company );
                update_post_meta( $child_id, '_etb_billing_address', $billing_address );
                update_post_meta( $child_id, '_etb_adults', $leg_pax );
                update_post_meta( $child_id, '_etb_luggage', $leg_tot_bag );
                update_post_meta( $child_id, '_etb_checked_luggage', $leg_large );
                update_post_meta( $child_id, '_etb_medium_luggage', $leg_medium );
                update_post_meta( $child_id, '_etb_cabin_bags', $leg_small );
                update_post_meta( $child_id, '_etb_flight_number', $leg_flight );
                update_post_meta( $child_id, '_etb_waiting_board_text', $leg_sign );

                $leg_dispatch_data = $dispatch_data;
                $leg_dispatch_data['occasion']           = $leg_occasion;
                $leg_dispatch_data['adults']             = $leg_pax;
                $leg_dispatch_data['checked_luggage']    = $leg_large;
                $leg_dispatch_data['medium_luggage']     = $leg_medium;
                $leg_dispatch_data['cabin_bags']         = $leg_small;
                $leg_dispatch_data['luggage']            = $leg_tot_bag;
                $leg_dispatch_data['flight_number']      = $leg_flight;
                $leg_dispatch_data['waiting_board_text'] = $leg_sign;
                $leg_dispatch_data['pickup_address']     = $leg['pickup'] ?? $pickup;
                $leg_dispatch_data['dropoff_info']   = ( 'hourly' === ( $leg['mode'] ?? $mode ) )
                    ? sprintf( 'By the hour (%sh - As Directed)', $leg['duration'] ?? 1.0 )
                    : ( $leg['dropoff'] ?? $dropoff );
                $leg_dispatch_data['trip_mode']      = $leg['mode'] ?? $mode;
                $leg_dispatch_data['pricing']['grand_total'] = floatval( $leg['price'] ?? $grand_total );
                $leg_dispatch_data['pricing']['base_fare']   = floatval( $leg['price'] ?? $grand_total );
                $leg_dispatch_data['pricing']['duration_hours'] = floatval( $leg['duration'] ?? 1.0 );

                ETB_Dispatcher_Manager::dispatch_booking( $child_id, $leg_dispatch_data );
                update_post_meta( $child_id, '_etb_parent_booking_id', $booking_id );
            }
            update_post_meta( $booking_id, '_etb_status', 'confirmed' );
            update_post_meta( $booking_id, '_etb_kymark_status', 'synced' );
            update_post_meta( $booking_id, '_etb_limo_status', 'synced' );
        } else {
            $dispatch_result = ETB_Dispatcher_Manager::dispatch_booking( $booking_id, $dispatch_data );
            if ( $dispatch_result['success'] ) {
                $gen_settings = get_option( 'etb_general_settings', array() );
                $active_dispatcher = $gen_settings['active_dispatcher'] ?? 'none';
                if ( 'kymark' === $active_dispatcher ) {
                    update_post_meta( $booking_id, '_etb_kymark_status', 'synced' );
                } else {
                    update_post_meta( $booking_id, '_etb_limo_status', 'synced' );
                }
                update_post_meta( $booking_id, '_etb_status', 'confirmed' );
            } else {
                ETB_Logger::error( 'Dispatch after payment failed: ' . $dispatch_result['message'], 'stripe' );
            }
        }
    }

    /**
     * Traite un paiement échoué (payment_intent.payment_failed)
     */
    private function handle_payment_failure( $intent ) {
        $booking_id = absint( $intent['metadata']['booking_id'] ?? 0 );
        $intent_id  = sanitize_text_field( $intent['id'] ?? '' );

        if ( empty( $booking_id ) ) {
            ETB_Logger::error( sprintf( 'PaymentIntent échoué sans booking_id: %s', $intent_id ), 'stripe' );
            return;
        }

        // 1. Mise à jour du statut
        update_post_meta( $booking_id, '_etb_payment_status', 'failed' );

        // 2. Log structuré
        $error_msg = sanitize_text_field( $intent['last_payment_error']['message'] ?? 'Erreur Stripe inconnue' );
        ETB_Logger::payment_log(
            $booking_id,
            'payment_failed',
            floatval( $intent['amount'] ?? 0 ) / 100,
            strtoupper( $intent['currency'] ?? '' ),
            'failed',
            sprintf( 'Stripe PaymentIntent %s - %s', $intent_id, $error_msg )
        );
    }

    /**
     * Traite une annulation de PaymentIntent (payment_intent.canceled).
     * Cette méthode était appelée par le routeur de webhook mais n'existait pas (erreur fatale PHP).
     */
    private function handle_payment_canceled( $intent ) {
        $booking_id = absint( $intent['metadata']['booking_id'] ?? 0 );
        $intent_id  = sanitize_text_field( $intent['id'] ?? '' );

        if ( empty( $booking_id ) || 'tour_booking' !== get_post_type( $booking_id ) ) {
            ETB_Logger::error( sprintf( 'PaymentIntent annulé sans réservation valide: %s', $intent_id ), 'stripe' );
            return;
        }

        // Une annulation tardive ne doit pas écraser un paiement déjà confirmé pour ce même intent
        $stored_intent = get_post_meta( $booking_id, '_etb_stripe_payment_intent_id', true );
        if ( 'confirmed' === get_post_meta( $booking_id, '_etb_payment_status', true ) && $stored_intent === $intent_id ) {
            return;
        }

        update_post_meta( $booking_id, '_etb_payment_status', 'canceled' );

        ETB_Logger::payment_log(
            $booking_id,
            'payment_canceled',
            floatval( $intent['amount'] ?? 0 ) / 100,
            strtoupper( $intent['currency'] ?? '' ),
            'canceled',
            sprintf( 'Stripe PaymentIntent %s - %s', $intent_id, sanitize_text_field( $intent['cancellation_reason'] ?? '' ) )
        );
    }

    /**
     * Pré-autorisation obtenue (payment_intent.amount_capturable_updated) : les fonds sont bloqués.
     * On le trace sans confirmer la réservation (la capture/confirmation reste pilotée par le règlement).
     */
    private function handle_payment_authorized( $intent ) {
        $booking_id = absint( $intent['metadata']['booking_id'] ?? 0 );
        $intent_id  = sanitize_text_field( $intent['id'] ?? '' );

        if ( empty( $booking_id ) || 'tour_booking' !== get_post_type( $booking_id ) ) {
            return;
        }

        if ( 'confirmed' !== get_post_meta( $booking_id, '_etb_payment_status', true ) ) {
            update_post_meta( $booking_id, '_etb_payment_status', 'authorized' );
        }

        ETB_Logger::payment_log(
            $booking_id,
            'payment_authorized',
            floatval( $intent['amount_capturable'] ?? 0 ) / 100,
            strtoupper( $intent['currency'] ?? '' ),
            'authorized',
            sprintf( 'Stripe PaymentIntent %s (fonds bloqués, capture en attente)', $intent_id )
        );
    }

    /**
     * Traite un remboursement (charge.refunded)
     */
    private function handle_refund( $charge ) {
        $booking_id = absint( $charge['metadata']['booking_id'] ?? 0 );
        $charge_id  = sanitize_text_field( $charge['id'] ?? '' );

        if ( empty( $booking_id ) ) {
            ETB_Logger::error( sprintf( 'Remboursement sans booking_id: %s', $charge_id ), 'stripe' );
            return;
        }

        $refunded = floatval( $charge['amount_refunded'] ?? 0 );
        $charged  = floatval( $charge['amount'] ?? 0 );

        // Remboursement partiel ≠ remboursement total
        update_post_meta( $booking_id, '_etb_payment_status', ( $charged > 0 && $refunded < $charged ) ? 'partially_refunded' : 'refunded' );
        $percent  = $charged > 0 ? ( $refunded * 100 / $charged ) : 0;

        ETB_Logger::payment_log(
            $booking_id,
            'refund',
            $refunded / 100,
            strtoupper( $charge['currency'] ?? '' ),
            'refunded',
            sprintf( 'Stripe Charge %s - Remboursement: %d%%', $charge_id, $percent )
        );
    }

    /**
     * Vérifie le nonce public et retourne une erreur JSON structurée (HTTP 403)
     * au lieu d'un simple « -1 » texte brut pour permettre la reprise côté client.
     */
    private function verify_booking_nonce_json() {
        if ( function_exists( 'nocache_headers' ) ) {
            nocache_headers();
        }

        if ( ! check_ajax_referer( 'etb_booking_nonce', 'nonce', false ) ) {
            wp_send_json_error(
                array(
                    'code'    => 'invalid_nonce',
                    'message' => 'Your session has expired. Please reload the page and try again.',
                ),
                403
            );
        }
    }

    /**
     * Renouvelle le nonce public pour les widgets Transfer et Price Checker
     * lorsque la page a été mise en cache ou laissée ouverte longtemps.
     */
    public function handle_refresh_nonce() {
        if ( function_exists( 'nocache_headers' ) ) {
            nocache_headers();
        }

        if ( ! ETB_Security::check_rate_limit( 'refresh_nonce', 30, 60 ) ) {
            wp_send_json_error(
                array(
                    'code'    => 'rate_limited',
                    'message' => 'Too many requests. Please wait a moment.',
                ),
                429
            );
        }

        wp_send_json_success(
            array(
                'nonce' => wp_create_nonce( 'etb_booking_nonce' ),
            )
        );
    }

    /**
     * Traitement AJAX : Calcul du prix de transfert via l'API LimoExpress
     */
    public function handle_quick_pricing() {
        $this->verify_booking_nonce_json();

        // Protection Anti-Abus : Max 80 estimations de prix par tranche de 10 minutes par IP
        if ( ! ETB_Security::check_rate_limit( 'quick_pricing', 80, 600 ) ) {
            wp_send_json_error(
                array(
                    'code'    => 'rate_limited',
                    'message' => 'Trop de demandes de calcul de tarif. Veuillez patienter quelques instants avant de réessayer.',
                ),
                429
            );
        }
        
                $from_lat = floatval( $_POST['from_lat'] ?? 0 );
        $from_lng = floatval( $_POST['from_lng'] ?? 0 );
        $to_lat   = floatval( $_POST['to_lat'] ?? 0 );
        $to_lng   = floatval( $_POST['to_lng'] ?? 0 );

        if ( empty( $from_lat ) || empty( $from_lng ) || empty( $to_lat ) || empty( $to_lng ) ) {
            wp_send_json_error( array( 'message' => 'Coordonnées GPS incomplètes pour calculer le trajet.' ) );
        }

        // (#23) Validation stricte de la plage lat/lng + validation géographique
        // Empêche l'envoi de valeurs aberrantes (ex: lat=9999) à l'API LimoExpress.
        // Bornes standards : lat ∈ [-90, 90] et lng ∈ [-180, 180].
        if (
            $from_lat < -90.0  || $from_lat > 90.0  ||
            $to_lat   < -90.0  || $to_lat   > 90.0  ||
            $from_lng < -180.0 || $from_lng > 180.0 ||
            $to_lng   < -180.0 || $to_lng   > 180.0
        ) {
            wp_send_json_error( array( 'message' => 'Coordonnées GPS invalides.' ) );
        }

        // Validation géographique : vérifier que les coordonnées sont dans une zone plausible
        // Europe élargie : lat 35-72°N, lng -10-40°E (couvre EU, UK, Scandinavie, Turquie)
        $is_from_valid = ( $from_lat >= 35.0 && $from_lat <= 72.0 && $from_lng >= -10.0 && $from_lng <= 40.0 );
        $is_to_valid   = ( $to_lat >= 35.0 && $to_lat <= 72.0 && $to_lng >= -10.0 && $to_lng <= 40.0 );

        if ( ! $is_from_valid || ! $is_to_valid ) {
            wp_send_json_error( array( 'message' => 'Coordonnées hors zone de service (Europe).' ) );
        }

        // Validation distance : max 1000 km (formule Haversine simplifiée)
        $earth_radius = 6371; // km
        $d_lat = deg2rad( $to_lat - $from_lat );
        $d_lng = deg2rad( $to_lng - $from_lng );
        $a = sin( $d_lat / 2 ) * sin( $d_lat / 2 ) +
             cos( deg2rad( $from_lat ) ) * cos( deg2rad( $to_lat ) ) *
             sin( $d_lng / 2 ) * sin( $d_lng / 2 );
        $c = 2 * atan2( sqrt( $a ), sqrt( 1 - $a ) );
        $distance = $earth_radius * $c;

        if ( $distance > 1000 ) {
            wp_send_json_error( array( 'message' => 'Distance maximale dépassée (1000 km).' ) );
        }

        $settings = get_option( 'etb_general_settings', array() );
        $active_dispatcher = $settings['active_dispatcher'] ?? 'none';

        // ─── Branche Kymark : tarifs de transfert depuis l'API Kymark ───
        // Zones tarifaires (polygones) + routes A→B par pricing group. Cache 6 h :
        // les visiteurs ne consomment aucun crédit Kymark.
        if ( 'kymark' === $active_dispatcher ) {
            if ( ! class_exists( 'ETB_Kymark' ) ) {
                wp_send_json_error( array( 'message' => 'Module Kymark indisponible.' ) );
            }

            $quote = ETB_Kymark::get_transfer_quote(
                $from_lat,
                $from_lng,
                $to_lat,
                $to_lng,
                ETB_Kymark::parse_pickup_timestamp(
                    sanitize_text_field( wp_unslash( $_POST['pickup_date'] ?? '' ) ),
                    sanitize_text_field( wp_unslash( $_POST['pickup_time'] ?? '' ) )
                )
            );
            if ( is_wp_error( $quote ) ) {
                wp_send_json_error( array( 'message' => 'Erreur de connexion à Kymark : ' . $quote->get_error_message() ) );
            }

            wp_send_json_success( array(
                'dispatcher'   => 'kymark',
                'zone_found'   => ! empty( $quote['zone_found'] ),
                'surge_active' => ! empty( $quote['surge_active'] ),
                'vehicles'     => $quote['vehicles'],
            ) );
        }

        // ─── Branche LimoExpress : matrice de pricing historique (inchangée) ───
        $token    = $settings['limo_api_token'] ?? '';
        
        if ( empty( $token ) ) {
            wp_send_json_error( array( 'message' => 'Jeton API LimoExpress non configuré.' ) );
        }

        // Cache partagé avec get_limo_pricing_matrix() (10 min) : les visiteurs ne consomment pas le quota API à chaque frappe.
        $px_cache_key = 'etb_price_mx_' . md5( sprintf( '%.5f|%.5f|%.5f|%.5f', $from_lat, $from_lng, $to_lat, $to_lng ) );
        $px_cached    = get_transient( $px_cache_key );
        if ( is_array( $px_cached ) ) {
            wp_send_json_success( array( 'pricing_data' => $px_cached ) );
        }

        // On interroge LimoExpress pour récupérer la matrice de prix A -> B
        $api_url = sprintf(
            'https://api.limoexpress.me/api/integration/pricing?from_latitude=%s&from_longitude=%s&to_latitude=%s&to_longitude=%s',
            rawurlencode( number_format( $from_lat, 6, '.', '' ) ),
            rawurlencode( number_format( $from_lng, 6, '.', '' ) ),
            rawurlencode( number_format( $to_lat, 6, '.', '' ) ),
            rawurlencode( number_format( $to_lng, 6, '.', '' ) )
        );

        $response = wp_remote_get( $api_url, array(
            'headers' => array(
                'Accept'        => 'application/json',
                'Authorization' => 'Bearer ' . $token,
            ),
            'timeout' => 15,
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => 'Erreur de connexion au serveur de tarification.' ) );
        }

        $status_code = wp_remote_retrieve_response_code( $response );
        $body        = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $status_code >= 200 && $status_code < 300 && isset( $body['data'] ) ) {
            if ( ! empty( $body['data'] ) && is_array( $body['data'] ) ) {
                set_transient( $px_cache_key, $body['data'], 10 * MINUTE_IN_SECONDS );
            }
            wp_send_json_success( array(
                'pricing_data' => $body['data']
            ) );
        } else {
            $error_msg = isset( $body['message'] ) ? $body['message'] : 'Impossible d\'obtenir un tarif pour cet itinéraire.';
            wp_send_json_error( array( 'message' => $error_msg ) );
        }
    }


    /**
     * Traitement AJAX : Soumission du Checkout Blacklane ([etb_checkout])
     */
    public function handle_submit_checkout() {
        check_ajax_referer( 'etb_booking_nonce', 'nonce' );

        // Anti-abus : cet endpoint crée des réservations, envoie des e-mails et appelle des API externes
        // pour des visiteurs anonymes (le nonce est public). Plafond par IP, ajustable via filtre.
        $submit_limit = max( 1, (int) apply_filters( 'etb_submit_checkout_rate_limit', 12 ) );
        if ( ! ETB_Security::check_rate_limit( 'submit_checkout', $submit_limit, 600 ) ) {
            wp_send_json_error( array( 'message' => 'Too many requests. Please wait a few minutes and try again.' ) );
        }

        // Anti-bot : honeypot + vélocité de soumission (les champs sont émis par checkout-view.php)
        if ( ! ETB_Security::verify_honeypot() ) {
            wp_send_json_error( array( 'message' => 'Security check failed.' ) );
        }
        if ( ! ETB_Security::verify_timestamp_token( $_POST['etb_sec_time'] ?? '', $_POST['etb_sec_token'] ?? '', 3 ) ) {
            wp_send_json_error( array( 'message' => 'Security token expired. Please reload the page.' ) );
        }

        // WordPress ajoute des antislashs à $_POST (magic quotes émulées) : « l'Opéra » deviendrait « l\'Opéra »
        // dans les e-mails et le dispatch. On retire ces antislashs une fois pour toutes pour ce gestionnaire.
        $_POST = wp_unslash( $_POST );

        // Initialisation globale des réglages et de la devise
        $gen_settings    = get_option( 'etb_general_settings', array() );
        $currency_symbol = ! empty( $gen_settings['currency'] ) ? sanitize_text_field( $gen_settings['currency'] ) : '€';

        // 2. Récupération et assainissement des données du formulaire
        $mode            = in_array( ( $_POST['etb_trip_mode'] ?? 'transfer' ), array( 'transfer', 'hourly' ), true ) ? $_POST['etb_trip_mode'] : 'transfer';
        $pickup          = sanitize_text_field( $_POST['etb_pickup_address'] ?? '' );
        $dropoff         = sanitize_text_field( $_POST['etb_dropoff_address'] ?? '' );
        $duration        = min( 240.0, max( 0.25, floatval( $_POST['etb_duration'] ?? 4 ) ) );
        $date            = sanitize_text_field( $_POST['etb_date'] ?? '' );
        $time            = sanitize_text_field( $_POST['etb_time'] ?? '' );
        $vehicle_id      = absint( $_POST['etb_vehicle_id'] ?? 0 );
        $raw_price       = sanitize_text_field( $_POST['etb_calculated_price'] ?? '0' );
        $quote_ref       = sanitize_key( $_POST['etb_quote_ref'] ?? '' );
        // Défini ici (et non plus bas) : il est lu dès la construction des lignes d'e-mail (variable indéfinie sinon).
        $is_submit_request = ! empty( $_POST['etb_submit_request'] );

        // Quand on revient modifier une réservation existante depuis le paiement,
        // identification sécurisée : edit_ref (pay_token) + edit_nonce + email + téléphone.
        $edit_ref    = sanitize_key( $_POST['etb_edit_ref'] ?? '' );
        $edit_nonce  = sanitize_key( $_POST['etb_edit_nonce'] ?? '' );
        $is_editing  = false;
        $edit_booking_id = 0;

        if ( ! empty( $edit_ref ) && ! empty( $edit_nonce ) ) {
            $pay_data = get_transient( 'etb_pay_' . $edit_ref );

            if ( is_array( $pay_data ) 
                 && ! empty( $pay_data['edit_nonce'] ) 
                 && hash_equals( $pay_data['edit_nonce'], $edit_nonce ) ) {

                $candidate_id   = absint( $pay_data['booking_id'] );
                $stored_email   = $pay_data['client_email'] ?? '';
                $stored_phone   = $pay_data['client_phone'] ?? '';
                $form_email     = sanitize_email( $_POST['etb_email'] ?? '' );
                $form_phone     = sanitize_text_field( $_POST['etb_phone'] ?? '' );

                // Normalisation du téléphone : intl-tel-input peut renvoyer un format
                // légèrement différent (indicatif, espaces, 0 initial). On compare les
                // 9 derniers chiffres, ce qui reste unique en pratique et évite qu'un
                // simple changement de format bloque la modification.
                $norm_phone = function ( $p ) {
                    $digits = preg_replace( '/\D+/', '', (string) $p );
                    return strlen( $digits ) > 9 ? substr( $digits, -9 ) : $digits;
                };

                $email_ok = ( '' !== $form_email && '' !== $stored_email && 0 === strcasecmp( $form_email, $stored_email ) );
                $phone_ok = ( '' !== $norm_phone( $form_phone ) && $norm_phone( $form_phone ) === $norm_phone( $stored_phone ) );

                // Vérification double : email ET téléphone doivent correspondre au booking
                if ( $candidate_id > 0 
                     && 'tour_booking' === get_post_type( $candidate_id ) 
                     && 'pending' === get_post_status( $candidate_id )
                     && $email_ok
                     && $phone_ok ) {
                    $edit_booking_id = $candidate_id;
                    $is_editing      = true;
                }
            }
        }

        $flight_number        = sanitize_text_field( $_POST['etb_flight_number'] ?? '' );
        $flight_number_dropoff= sanitize_text_field( $_POST['etb_flight_number_dropoff'] ?? '' );
        $pickup_sign          = sanitize_text_field( $_POST['etb_pickup_sign'] ?? '' );
        $occasion        = sanitize_text_field( $_POST['etb_occasion'] ?? '' );
        $booker_type     = sanitize_text_field( $_POST['etb_booker_type'] ?? 'myself' );
        $first_name      = sanitize_text_field( $_POST['etb_first_name'] ?? '' );
        $last_name       = sanitize_text_field( $_POST['etb_last_name'] ?? '' );
        $email           = sanitize_email( $_POST['etb_email'] ?? '' );
        $phone           = sanitize_text_field( $_POST['etb_phone'] ?? '' );
        $booker_first_name  = sanitize_text_field( $_POST['etb_booker_first_name'] ?? '' );
        $booker_last_name   = sanitize_text_field( $_POST['etb_booker_last_name'] ?? '' );
        $booker_name        = sanitize_text_field( $_POST['etb_booker_name'] ?? '' );
        if ( empty( $booker_name ) && ( ! empty( $booker_first_name ) || ! empty( $booker_last_name ) ) ) {
            $booker_name = trim( $booker_first_name . ' ' . $booker_last_name );
        }
        $booker_email       = sanitize_email( $_POST['etb_booker_email'] ?? '' );
        $booker_phone       = sanitize_text_field( $_POST['etb_booker_phone'] ?? '' );
        $billing_company    = sanitize_text_field( $_POST['etb_billing_company'] ?? '' );
        $billing_address    = sanitize_text_field( $_POST['etb_billing_address'] ?? '' );
        // Plafonds officiels : Max 2 sièges bébé et Max 3 rehausseurs
        $baby_seat_count    = min( 2, absint( $_POST['etb_baby_seat_count'] ?? 0 ) );
        $booster_seat_count = min( 3, absint( $_POST['etb_booster_seat_count'] ?? 0 ) );
        $total_child_seats  = $baby_seat_count + $booster_seat_count;

        // 1. Rétablissement du calcul officiel des tarifs (qui avait disparu)
        $paid_baby_seats    = max( 0, $baby_seat_count - 1 );
        $paid_booster_seats = max( 0, $booster_seat_count - 2 );
        $child_seat_fee     = (float) ( ( $paid_baby_seats + $paid_booster_seats ) * 50.0 );

        // 2. Préparation des lignes individuelles pour les e-mails (après détermination du mode devis)
        $notes              = sanitize_textarea_field( $_POST['etb_notes'] ?? '' );
        $cost_center        = sanitize_text_field( $_POST['etb_cost_center'] ?? '' );

        // Lecture anticipée du Quote Token pour vérification serveur d'urgence et Upon Request
        $quote_data = ! empty( $quote_ref ) ? get_transient( 'etb_quote_' . $quote_ref ) : false;

        // Calcul d'urgence serveur infaillible (< min_delay_hours, fuseau du plugin)
        $min_delay_hours = function_exists( 'etb_get_min_delay_hours' )
            ? etb_get_min_delay_hours()
            : ( ! empty( $gen_settings['min_delay'] ) ? absint( $gen_settings['min_delay'] ) : 24 );

        $clean_time        = trim( (string) $time );
        $now_ts            = time();
        $is_urgent_by_time = function_exists( 'etb_is_pickup_urgent' )
            ? etb_is_pickup_urgent( $date, $clean_time, $min_delay_hours, $now_ts )
            : false;

        if ( ! $is_urgent_by_time && is_array( $quote_data ) && ! empty( $quote_data['trips'] ) ) {
            foreach ( (array) $quote_data['trips'] as $q_trip ) {
                $q_d = $q_trip['date'] ?? '';
                $q_t = ! empty( $q_trip['time'] ) ? $q_trip['time'] : '09:00';
                if ( ! empty( $q_d ) && function_exists( 'etb_is_pickup_urgent' ) && etb_is_pickup_urgent( $q_d, $q_t, $min_delay_hours, $now_ts ) ) {
                    $is_urgent_by_time = true;
                    break;
                }
            }
        }

        // Prise en compte du flag envoyé par le formulaire validé par le navigateur
        $is_urgent_by_post = ( isset( $_POST['etb_is_urgent'] ) && '1' === (string) $_POST['etb_is_urgent'] );

        $is_urgent = ( $is_urgent_by_time || $is_urgent_by_post );

        $is_upon_request = ( isset( $_POST['etb_is_upon_request'] ) && '1' === (string) $_POST['etb_is_upon_request'] )
            || ( is_array( $quote_data ) && ! empty( $quote_data['is_upon_request'] ) )
            || ( function_exists( 'etb_is_vehicle_upon_request' ) && etb_is_vehicle_upon_request( $vehicle_id, $mode ) );
        if ( ! $is_upon_request && is_array( $quote_data ) && ! empty( $quote_data['trips'] ) ) {
            foreach ( (array) $quote_data['trips'] as $q_trip ) {
                $q_vid  = absint( $q_trip['vehicle_id'] ?? 0 );
                $q_mode = $q_trip['mode'] ?? $mode;
                if ( ! empty( $q_trip['is_upon_request'] ) || ( function_exists( 'etb_is_vehicle_upon_request' ) && etb_is_vehicle_upon_request( $q_vid, $q_mode ) ) ) {
                    $is_upon_request = true;
                    break;
                }
            }
        }
        // On regroupe les deux conditions nécessitant une validation manuelle
        $requires_manual_approval = ( $is_urgent || $is_upon_request );

       // Nouveautés : Passagers, Bagages (Small + Medium + Large) et Pourboire chauffeur
        $passengers_count   = max( 1, absint( $_POST['etb_passengers_count'] ?? 1 ) );
        $checked_luggage    = max( 0, absint( $_POST['etb_luggage_count'] ?? 0 ) );      // Large bags
        $medium_luggage     = max( 0, absint( $_POST['etb_medium_bag_count'] ?? 0 ) );   // Medium bags
        $cabin_bags         = max( 0, absint( $_POST['etb_cabin_bag_count'] ?? 0 ) );    // Small bags
        $total_luggage_sum  = $checked_luggage + $medium_luggage + $cabin_bags;

        // Récapitulatif lisible des bagages : "3 Small, 2 Medium, 4 Large"
        $luggage_summary_parts = array();
        if ( $cabin_bags > 0 )     $luggage_summary_parts[] = sprintf( '%d Small', $cabin_bags );
        if ( $medium_luggage > 0 ) $luggage_summary_parts[] = sprintf( '%d Medium', $medium_luggage );
        if ( $checked_luggage > 0 ) $luggage_summary_parts[] = sprintf( '%d Large', $checked_luggage );
        $luggage_summary = ! empty( $luggage_summary_parts ) ? implode( ', ', $luggage_summary_parts ) : '0';
        $tip_percentage     = max( 0, absint( $_POST['etb_driver_tip'] ?? 0 ) );
        $tip_amount         = max( 0.0, floatval( $_POST['etb_tip_amount'] ?? 0.0 ) );
        
                // ── LECTURE DES DONNÉES SPÉCIFIQUES PAR TRAJET (Onglets du Checkout) ──
        // Validation stricte : on attend un tableau JSON. Toute valeur null, scalaire
        // ou JSON invalide est remplacée par un tableau vide pour éviter les
        // "Trying to access array offset on value of type null" en aval.
        $legs_data_raw = array();
        if ( ! empty( $_POST['etb_legs_data'] ) ) {
            $decoded_legs = json_decode( $_POST['etb_legs_data'], true );
            if ( is_array( $decoded_legs ) ) {
                $legs_data_raw = $decoded_legs;
            }
        }

        $full_name = trim( $first_name . ' ' . $last_name );

        // 3. Validations obligatoires
        if ( empty( $full_name ) ) {
            wp_send_json_error( array( 'message' => 'Please enter the passenger first and last name.' ) );
        }
        if ( empty( $email ) || ! is_email( $email ) ) {
            wp_send_json_error( array( 'message' => 'A valid email address is required.' ) );
        }
        if ( empty( $phone ) ) {
            wp_send_json_error( array( 'message' => 'A mobile phone number is required.' ) );
        }
        if ( empty( $pickup ) ) {
            wp_send_json_error( array( 'message' => 'Pickup location is missing.' ) );
        }
        if ( 'transfer' === $mode && empty( $dropoff ) ) {
            wp_send_json_error( array( 'message' => 'Drop-off location is missing.' ) );
        }
        if ( empty( $date ) || empty( $time ) ) {
            wp_send_json_error( array( 'message' => 'Date and time are required.' ) );
        }

        // Contrôle anti-heure passée (Marge 3 minutes, fuseau horaire du plugin)
        $pickup_ts = function_exists( 'etb_parse_pickup_timestamp' )
            ? etb_parse_pickup_timestamp( $date, $time )
            : strtotime( $date . ' ' . trim( $time ) );
        if ( $pickup_ts && $pickup_ts < ( time() - 180 ) ) {
            wp_send_json_error( array( 'message' => 'The pickup date and time cannot be in the past.' ) );
        }
        if ( ! $vehicle_id || get_post_type( $vehicle_id ) !== 'tour_vehicle' ) {
            wp_send_json_error( array( 'message' => 'Invalid vehicle selected.' ) );
        }

        // 4. Détection blindée du mode devis (Custom Quote) et verrouillage serveur anti-fraude
        $is_quote_ride = false;
        $final_price   = 0.0;

        if ( 'hourly' === $mode ) {
            // Pour une mise à disposition horaire, le prix fait foi par le calcul serveur strict
            if ( class_exists( 'ETB_Pricing_Engine' ) ) {
                $final_price = (float) round( ETB_Pricing_Engine::calculate_vehicle_price( $vehicle_id, $duration ), 2 );
            }
            $is_quote_ride = ( $final_price <= 0 );
        } elseif ( is_array( $quote_data ) && isset( $quote_data['price'] ) ) {
            // Vérification de concordance d'intégrité : le véhicule soumis doit être celui du devis scellé
            $quoted_vehicle_id = absint( $quote_data['vehicle_id'] ?? 0 );
            if ( $quoted_vehicle_id !== $vehicle_id ) {
                wp_send_json_error( array( 'message' => 'Devis invalide : incohérence entre le devis scellé et le véhicule choisi.' ) );
            }

            if ( 'Custom Quote' === $quote_data['price'] || floatval( $quote_data['price'] ) <= 0 ) {
                $is_quote_ride = true;
                $final_price   = 0.0;
            } else {
                // Montant garanti par la session serveur
                $final_price   = (float) round( floatval( $quote_data['price'] ), 2 );
                $is_quote_ride = false;
            }
        } else {
            // Le devis a expiré (> 30 min) ou n'a jamais été scellé :
            // Sécurité absolue : on refuse d'accepter aveuglément un prix arbitraire injecté côté client
            $raw_price_clean = trim( (string) $raw_price );
            $is_explicit_quote = ( empty( $raw_price_clean ) 
                || '0' === $raw_price_clean 
                || floatval( $raw_price_clean ) <= 0 
                || false !== stripos( $raw_price_clean, 'quote' ) );

            if ( $is_explicit_quote ) {
                $is_quote_ride = true;
                $final_price   = 0.0;
            } else {
                // Devis expiré avec tentative d'achat direct : on force le passage en devis sur-mesure
                // pour vérification par le régulateur avant tout encaissement
                $is_quote_ride = true;
                $final_price   = 0.0;
            }
        }

        // Ajout du supplément sièges enfants et du pourboire au total final (précision centimes)
        $base_fare_with_seats = $is_quote_ride ? 0.0 : ( $final_price + $child_seat_fee );
        $grand_total_with_tip = $is_quote_ride ? 0.0 : (float) round( $base_fare_with_seats + $tip_amount, 2 );

        // Lignes sièges enfants pour les e-mails (calculées après verrouillage du mode devis)
        $baby_row_html    = '';
        $booster_row_html = '';
        if ( ! $is_quote_ride || $is_submit_request ) {
            if ( $baby_seat_count > 0 ) {
                $fee_baby  = $paid_baby_seats * 50;
                $price_txt = $fee_baby > 0 ? '+' . number_format_i18n( $fee_baby, 2 ) . ' ' . $currency_symbol : 'Free';
                $color     = $fee_baby > 0 ? '#0f172a' : '#16a34a';
                $baby_row_html = '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Baby Seat (x' . $baby_seat_count . '):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: ' . $color . ';">' . $price_txt . '</td></tr>';
            }
            if ( $booster_seat_count > 0 ) {
                $fee_booster = $paid_booster_seats * 50;
                $price_txt   = $fee_booster > 0 ? '+' . number_format_i18n( $fee_booster, 2 ) . ' ' . $currency_symbol : 'Free';
                $color       = $fee_booster > 0 ? '#0f172a' : '#16a34a';
                $booster_row_html = '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Booster Seat (x' . $booster_seat_count . '):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: ' . $color . ';">' . $price_txt . '</td></tr>';
            }
        }


        $vehicle_label = class_exists( 'ETB_Vehicle_Labels' )
            ? ETB_Vehicle_Labels::get_by_id( $vehicle_id )
            : array( 'name' => get_the_title( $vehicle_id ), 'type' => '' );
        $vehicle_title = $vehicle_label['name'];
        $max_pax       = absint( get_post_meta( $vehicle_id, '_etb_max_pax', true ) ?: 1 );
        $max_bag       = absint( get_post_meta( $vehicle_id, '_etb_max_baggage', true ) ?: 0 );

        // 5. Détection du mode multi-trajets
        $is_multi_trip_order = ( is_array( $quote_data ) && ! empty( $quote_data['is_multi_trip'] ) && ! empty( $quote_data['trips'] ) );
        $order_trips         = $is_multi_trip_order ? $quote_data['trips'] : array();

        // Création du dossier principal de commande dans WordPress (tour_booking)
        $post_title = $is_multi_trip_order 
            ? sprintf( 'Commande Multi-Trajets (%d) #%s - %s', count( $order_trips ), $full_name, $date )
            : sprintf( 'Réservation #%s - %s', $full_name, $date );

        if ( $is_editing ) {
            // Modification d'une réservation existante : on met à jour ce même booking,
            // aucune nouvelle réservation n'est créée (pas de doublon).
            $booking_id = $edit_booking_id;
            wp_update_post( array(
                'ID'          => $booking_id,
                'post_title'  => $post_title,
                'post_status' => 'pending',
            ) );
        } else {
            $booking_id = wp_insert_post( array(
                'post_title'  => $post_title,
                'post_type'   => 'tour_booking',
                'post_status' => 'pending',
            ) );

            if ( is_wp_error( $booking_id ) || ! $booking_id ) {
                wp_send_json_error( array( 'message' => 'Could not save reservation in database.' ) );
            }
        }

        update_post_meta( $booking_id, '_etb_is_multi_trip', $is_multi_trip_order ? '1' : '0' );
        if ( $is_multi_trip_order ) {
            update_post_meta( $booking_id, '_etb_order_trips', $order_trips );
            if ( ! empty( $legs_data_raw ) ) {
                update_post_meta( $booking_id, '_etb_legs_data', $legs_data_raw );
            }
        }

        // Enregistrement des métadonnées
        update_post_meta( $booking_id, '_etb_customer_name', $full_name );
        update_post_meta( $booking_id, '_etb_customer_first_name', $first_name );
        update_post_meta( $booking_id, '_etb_customer_last_name', $last_name );
        update_post_meta( $booking_id, '_etb_customer_email', $email );
        update_post_meta( $booking_id, '_etb_customer_phone', $phone );
        update_post_meta( $booking_id, '_etb_booking_date', $date );
        update_post_meta( $booking_id, '_etb_booking_time', $time );
        update_post_meta( $booking_id, '_etb_pickup_address', $pickup );
        update_post_meta( $booking_id, '_etb_dropoff_info', ( 'hourly' === $mode ) ? sprintf( 'By the hour (%sh)', $duration ) : $dropoff );
        update_post_meta( $booking_id, '_etb_duration_hours', ( 'hourly' === $mode ) ? $duration : 1.0 );
        update_post_meta( $booking_id, '_etb_adults', $passengers_count );
        update_post_meta( $booking_id, '_etb_luggage', $total_luggage_sum ); // Total cumulé
        update_post_meta( $booking_id, '_etb_checked_luggage', $checked_luggage );
        update_post_meta( $booking_id, '_etb_medium_luggage', $medium_luggage );
        update_post_meta( $booking_id, '_etb_cabin_bags', $cabin_bags );
        update_post_meta( $booking_id, '_etb_child_seat_fee', $child_seat_fee );
        update_post_meta( $booking_id, '_etb_vehicles', array( $vehicle_id => 1 ) );
        update_post_meta( $booking_id, '_etb_base_price', $final_price );
        update_post_meta( $booking_id, '_etb_tip_amount', $tip_amount );
        update_post_meta( $booking_id, '_etb_tip_percentage', $tip_percentage );
        update_post_meta( $booking_id, '_etb_total_price', $grand_total_with_tip );
        update_post_meta( $booking_id, '_etb_is_quote', $is_quote_ride ? '1' : '0' );
        update_post_meta( $booking_id, '_etb_is_urgent', $is_urgent ? '1' : '0' );

        // Délai d'annulation gratuite appliqué (selon le mode et le véhicule)
        $free_cancel_meta_key = ( 'hourly' === $mode ) ? '_etb_free_cancel_hours_hourly' : '_etb_free_cancel_hours_transfer';
        $applied_cancel_hours = get_post_meta( $vehicle_id, $free_cancel_meta_key, true );
        if ( '' === $applied_cancel_hours ) {
            $applied_cancel_hours = get_post_meta( $vehicle_id, '_etb_free_cancel_hours', true );
        }
        $applied_cancel_hours = ( '' === $applied_cancel_hours ) ? 2 : max( 0, absint( $applied_cancel_hours ) );
        update_post_meta( $booking_id, '_etb_free_cancel_hours_applied', $applied_cancel_hours );
        update_post_meta( $booking_id, '_etb_service_type', $mode );

        // Mention du pourboire dans la note chauffeur LimoExpress
        $tip_driver_note = '';
        if ( $tip_amount > 0 ) {
            $tip_driver_note = sprintf( "\n💸 POURBOIRE CHAUFFEUR INCLUS : %s € (%d%%)", number_format_i18n( $tip_amount, 2 ), $tip_percentage );
        }


        // Métadonnées exclusives Blacklane (Enregistre la pancarte UNIQUEMENT si saisie)
        update_post_meta( $booking_id, '_etb_flight_number', $flight_number );
        update_post_meta( $booking_id, '_etb_flight_number_dropoff', $flight_number_dropoff );
        update_post_meta( $booking_id, '_etb_waiting_board_text', $pickup_sign );
        update_post_meta( $booking_id, '_etb_occasion', $occasion );
        update_post_meta( $booking_id, '_etb_booker_type', $booker_type );
        update_post_meta( $booking_id, '_etb_booker_first_name', $booker_first_name );
        update_post_meta( $booking_id, '_etb_booker_last_name', $booker_last_name );
        update_post_meta( $booking_id, '_etb_booker_name', $booker_name );
        update_post_meta( $booking_id, '_etb_booker_email', $booker_email );
        update_post_meta( $booking_id, '_etb_booker_phone', $booker_phone );
        update_post_meta( $booking_id, '_etb_billing_company', $billing_company );
        update_post_meta( $booking_id, '_etb_billing_address', $billing_address );
        update_post_meta( $booking_id, '_etb_baby_seat_count', $baby_seat_count );
        update_post_meta( $booking_id, '_etb_booster_seat_count', $booster_seat_count );
        update_post_meta( $booking_id, '_etb_total_child_seats', $total_child_seats );
        update_post_meta( $booking_id, '_etb_cost_center', $cost_center );

        // Mention détaillée des sièges pour le chauffeur et le dispatch (2-10 ans)
        $seats_detail_note = '';
        if ( $baby_seat_count > 0 || $booster_seat_count > 0 ) {
            $seats_list = array();
            if ( $baby_seat_count > 0 ) {
                $seats_list[] = sprintf( '%d Siège(s) Bébé (0-2 ans)', $baby_seat_count );
            }
            if ( $booster_seat_count > 0 ) {
                $seats_list[] = sprintf( '%d Rehausseur(s) / Booster (2-10 ans)', $booster_seat_count );
            }
            $seats_detail_note = "\n👶 SIÈGES ENFANTS REQUIS : " . implode( ' + ', $seats_list );
        }

        // Note brute du client, sans les suffixes automatiques (pourboire, sièges).
        // Elle sert à pré-remplir le formulaire quand le client revient modifier sa réservation,
        // sinon les mentions ajoutées automatiquement seraient dupliquées à chaque passage.
        update_post_meta( $booking_id, '_etb_customer_note', $notes );
        update_post_meta( $booking_id, '_etb_note', $notes . $tip_driver_note . $seats_detail_note );

        // Construction des logs de paiement conformes au Swagger LimoExpress avec lien Stripe
        // NOTE SÉCURITÉ : aucun statut "payé" n'est accepté depuis le POST. Le paiement
        // est confirmé exclusivement par le webhook Stripe ou handle_settle_quote_payment().
        $payment_logs   = array();
        $is_paid_status = false;
        $intent_id      = '';
        $stripe_url     = '';

        // 6. Préparation des données et génération systématique du jeton de paiement scellé
              // 16 octets (128 bits d'entropie) encodés en hexadécimal = 32 caractères.
        // Le token de paiement a une durée de vie longue (14 jours) : l'entropie
        // renforcée est indispensable pour prévenir toute énumération.
        try {
            $pay_token = 'q_pay_' . bin2hex( random_bytes( 16 ) );
        } catch ( \Exception $e ) {
            wp_send_json_error( array( 'message' => 'Server entropy unavailable. Please retry.' ) );
            return;
        }

        $gen_settings = get_option( 'etb_general_settings', array() );
        $checkout_base_url = ! empty( $gen_settings['checkout_page_url'] ) ? esc_url( $gen_settings['checkout_page_url'] ) : home_url( '/checkout/' );

        // Jeton de modification à usage unique (nonce), non prévisible, lié à cette réservation
        $edit_nonce = bin2hex( random_bytes( 16 ) ); // aléatoire par réservation (wp_create_nonce était identique pour tous les anonymes)

        $checkout_url = ! empty( $quote_ref )
            ? add_query_arg( array(
                'ref'       => $quote_ref,
                'edit_ref'  => $pay_token,
                'edit_nonce'=> $edit_nonce,
            ), $checkout_base_url )
            : $checkout_base_url;

        $pay_transient_data = array(
            'booking_id'      => $booking_id,
            'client_name'     => $full_name,
            'client_email'    => $email,
            'client_phone'    => $phone,
            'pickup'          => $pickup,
            'dropoff'         => ( 'hourly' === $mode ) ? sprintf( 'By the hour (%sh)', $duration ) : $dropoff,
            'date'            => $date,
            'time'            => $time,
            'amount'          => $is_quote_ride ? 0.0 : floatval( $grand_total_with_tip ),
            // Jeton de modification et données de vérification (email + téléphone)
            'edit_nonce'      => $edit_nonce,
            'checkout_url'    => $checkout_url,
        );
        set_transient( 'etb_pay_' . $pay_token, $pay_transient_data, 14 * DAY_IN_SECONDS );
        update_post_meta( $booking_id, '_etb_pay_token', $pay_token );

        $payment_base_url = ! empty( $gen_settings['payment_page_url'] ) ? esc_url_raw( $gen_settings['payment_page_url'] ) : home_url( '/payment/' );
        $payment_link_url = add_query_arg( 'ref', $pay_token, $payment_base_url );

        // Détection du flux : Quote Request (Submit Request) vs Direct Payment (Book & Pay)
        // etb_pay_later = 1 -> Submit Request (quote flow)
        // etb_pay_later = 0 -> Book & Pay (direct payment flow)
        $is_pay_later       = ! empty( $_POST['etb_pay_later'] );
        $is_submit_request  = ! empty( $_POST['etb_submit_request'] );
        $is_quote_request   = $is_pay_later; // Alias explicite pour la lisibilité
        $is_book_and_pay    = ! $is_pay_later && ! $is_quote_ride && ! $requires_manual_approval;

        // Pour le flux Quote Request : on force le mode devis (envoi à Kymark en status 'quote')
        if ( $is_quote_request ) {
            $is_quote_ride = true;
            // Pour le flux "Submit Request" (bouton dédié) : on envoie tous les détails
            // (prix, tips, notes, sièges enfants) comme une réservation standard,
            // seul le statut Kymark passe en 'quote'. Le flux "Pay Later" classique
            // (upon request / custom quote / urgent) garde les prix à zéro.
            if ( ! $is_submit_request ) {
                $final_price   = 0.0;
                $base_fare_with_seats = 0.0;
                $grand_total_with_tip = 0.0;
            }
        }

        // Pour le flux Book & Pay : on NE dispatch PAS vers Kymark/LimoExpress maintenant
        // Le dispatch aura lieu APRÈS le paiement réussi (webhook Stripe)
        $skip_dispatch = $is_book_and_pay;

        // Si le client va payer en ligne (flux classique ou Book & Pay), on programme un contrôle d'abandon
        if ( ! $is_pay_later && ! $is_quote_ride && ! $requires_manual_approval && ! $skip_dispatch ) {
            wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'etb_check_abandoned_payment', array( $booking_id ) );
        }


        $quote_alert_note = '';
        if ( $requires_manual_approval && ! $is_quote_ride ) {
            $alert_title = $is_upon_request ? "⭐ UPON REQUEST (CHAUFFEUR PRIVÉ) — VÉRIFICATION REQUISE" : "🚨 COURSE URGENTE (< 24H) — VÉRIFICATION REQUISE";
            $quote_alert_note = "\n═ " . $alert_title . " ═\n"
                . "Prise en charge prévue le : " . $date . " à " . $time . "\n"
                . "Montant fixé : " . number_format_i18n( $grand_total_with_tip, 2 ) . ' ' . $currency_symbol . "\n"
                . "Action : Valider la disponibilité de ce véhicule premium avant d'encaisser.\n"
                . "🔗 Lien de paiement prêt à transmettre :\n"
                . "👉 " . $payment_link_url . "\n"
                . "════════════\n\n";
        } elseif ( $is_quote_ride ) {
            $quote_alert_note = "\n═ 🚨 DEVIS SUR MESURE REÇU DEPUIS LE SITE ═\n"
                . "1. Fixez votre tarif dans cette fiche LimoExpress (ex: 2 400 €).\n"
                . "2. Transmettez ce lien unique au client (WhatsApp ou E-mail) :\n"
                . "👉 " . $payment_link_url . "\n"
                . "(Le lien s'activera automatiquement dès que vous aurez saisi le prix ci-dessus !)\n"
                . "════════════\n\n";
        } elseif ( $is_pay_later || ! $is_paid_status ) {
            $formatted_total_due = number_format_i18n( $grand_total_with_tip, 2 ) . ' ' . $currency_symbol;
            $tip_info_text       = ( $tip_amount > 0 ) ? ' (incluant ' . number_format_i18n( $tip_amount, 2 ) . ' ' . $currency_symbol . ' de pourboire)' : '';

            $quote_alert_note = "\n═⏳ RÈGLEMENT EN ATTENTE ═\n"
                . "Statut : en attente de paiement en ligne.\n"
                . "Montant à régler : " . $formatted_total_due . $tip_info_text . "\n"
                . "🔗 LIEN DE PAIEMENT SÉCURISÉ PRÊT À TRANSMETTRE :\n"
                . "👉 " . $payment_link_url . "\n"
                . "══════════\n\n";
        }


        // Construction de la note chauffeur opérationnelle pure (SANS lien de paiement ni consigne financière)
        $clean_driver_note = $notes; // Contient uniquement les remarques du voyageur et la mention du pourboire
        // On isole les alertes financières pour le répartiteur, et on garde la note brute pour le chauffeur
        $dispatcher_alert  = $quote_alert_note . $tip_driver_note;
        $clean_driver_note = trim( $notes );

                $extra_fees_checkout = array();
        if ( ! $is_quote_ride || $is_submit_request ) {
            // 💡 On envoie une seule ligne avec le montant total (Baby + Booster) 
            // car l'API n'accepte qu'une seule catégorie 'child_seat_fee'
            if ( $child_seat_fee > 0 ) {
                $extra_fees_checkout[] = array(
                    'category' => 'child_seat_fee',
                    'amount'   => (float) round( $child_seat_fee, 2 ),
                    'value'    => (float) round( $child_seat_fee, 2 ),
                    'active'   => true,
                );
            }
            // Ligne Pourboire
            if ( $tip_amount > 0 ) {
                $extra_fees_checkout[] = array(
                    'category' => 'gratuity_amount',
                    'amount'   => (float) round( $tip_amount, 2 ),
                    'value'    => (float) round( $tip_amount, 2 ),
                    'active'   => true,
                );
            }
        }

        $dispatch_data = array(
            'name'               => $full_name,
            'first_name'         => $first_name,
            'last_name'          => $last_name,
            'email'              => $email,
            'phone'              => $phone,
            'date'               => $date,
            'time'               => $time,
            'pickup_address'     => $pickup,
            'dropoff_info'       => ( 'hourly' === $mode ) ? sprintf( 'By the hour (%sh - As Directed)', $duration ) : $dropoff,
            'trip_mode'          => $mode,
            'vehicles'           => array( $vehicle_id => 1 ),
            'adults'             => $passengers_count,
            'children'           => 0,
            'luggage'            => $total_luggage_sum, // Total envoyé au champ suitcase_count de LimoExpress
            'checked_luggage'    => $checked_luggage,   // Large bags
            'medium_luggage'     => $medium_luggage,    // Medium bags
            'cabin_bags'         => $cabin_bags,        // Small bags
            'baby_seat_count'    => $baby_seat_count,
            'booster_seat_count' => $booster_seat_count,
            'total_child_seats'  => $total_child_seats,
            'tip_amount'         => ( $is_quote_ride && ! $is_submit_request ) ? 0.0 : $tip_amount,
            'extra_fees'         => $extra_fees_checkout,
            'paid'               => $is_quote_ride ? false : $is_paid_status,
            'payment_logs'       => $is_quote_ride ? array() : $payment_logs,
            'payment_intent_id'  => $intent_id,
            'is_quote'           => $is_quote_ride,
            'is_urgent_booking'    => $is_urgent,
            'is_upon_request'      => $is_upon_request,
            'is_custom_quote'      => $is_quote_ride && ! $is_submit_request,
            'is_submit_request'    => $is_submit_request,
            'client_note'        => $clean_driver_note, // La note brute du client
            'dispatcher_alert'   => $dispatcher_alert,  // Les infos de paiement
            'note'               => $dispatcher_alert . "\n" . $clean_driver_note,
            'note_for_driver'    => $clean_driver_note, // N'envoie QUE la note client au chauffeur
            'flight_number'      => $flight_number,
            'flight_number_dropoff'=> $flight_number_dropoff,
            'waiting_board_text' => $pickup_sign, // PAS de forçage si le champ est vide
            'cost_center'        => $cost_center,
            'occasion'           => $occasion,
            'booker_type'        => $booker_type,
            'booker_first_name'  => $booker_first_name,
            'booker_last_name'   => $booker_last_name,
            'booker_name'        => $booker_name,
            'booker_email'       => $booker_email,
            'booker_phone'       => $booker_phone,
            'billing_company'    => $billing_company,
            'billing_address'    => $billing_address,
            'pricing'            => array(
                'grand_total'    => ( $is_quote_ride && ! $is_submit_request ) ? 0.0 : $grand_total_with_tip,
                'base_fare'      => ( $is_quote_ride && ! $is_submit_request ) ? 0.0 : $final_price,
                'duration_hours' => ( 'hourly' === $mode ) ? $duration : 1.0,
            ),
        );

        if ( ! class_exists( 'ETB_Dispatcher_Manager' ) ) {
            require_once ETB_PATH . 'includes/class-etb-dispatcher-manager.php';
        }

        $child_booking_ids = array();
        $limo_ids_list     = array();
        $limo_uuids_list   = array();

        // Initialisation rétrocompatible : sera renseigné par la branche mono-trajet
        // (ou laissé vide en multi-trajets, où $combined_limo_ref fait foi).
        $limo_official_id = '';
        // Numéro de trip Kymark pour la référence client (mono-trajet uniquement).
        $kymark_trip_number = '';

        // Flux Book & Pay : on NE dispatch PAS maintenant (dispatch après paiement via webhook)
        if ( ! $skip_dispatch ) {

        if ( $is_multi_trip_order && count( $order_trips ) > 1 ) {
            // ── MULTI-TRAJETS : ENVOI D'UNE RÉSERVATION PAR TRAJET DANS LIMOEXPRESS ──
            $total_legs = count( $order_trips );

            // ─────────────────────────────────────────────────────────────────────
            // Pré-construction des variables partagées par chaque sous-trajet.
            // Évite les "Undefined variable" dans $leg_op_details et dans le
            // dispatcher_alert construit plus bas.
            // ─────────────────────────────────────────────────────────────────────

            // 1. Détail textuel des sièges enfants (partagé pour toute la commande)
            $seats_info = '';
            if ( $baby_seat_count > 0 || $booster_seat_count > 0 ) {
                $seats_parts = array();
                if ( $baby_seat_count > 0 ) {
                    $seats_parts[] = sprintf( '%d Siège(s) Bébé (0-2 ans)', $baby_seat_count );
                }
                if ( $booster_seat_count > 0 ) {
                    $seats_parts[] = sprintf( '%d Rehausseur(s) / Booster (2-10 ans)', $booster_seat_count );
                }
                $seats_info = "👶 SIÈGES ENFANTS : " . implode( ' + ', $seats_parts ) . "\n";
            }

            // 2. Référence de facturation (Cost Center)
            $ref_info = ! empty( $cost_center ) ? "🏢 RÉF : " . trim( $cost_center ) . "\n" : '';

            // 3. Extras — Flux Checkout Blacklane : aucun extra par trajet
            $extras_summary = '';

            // 4. Bloc Stripe (lien direct vers la transaction dans le Dashboard)
            $stripe_block = '';
            if ( ! empty( $intent_id ) && ! empty( $stripe_url ) ) {
                $stripe_block = sprintf(
                    "═PAIEMENT STRIPE (EMPREINTE)═\n" .
                    "💳 ID Transaction : %s\n" .
                    "🔗 LIEN DIRECT STRIPE :\n%s\n" .
                    "\n\n",
                    $intent_id,
                    $stripe_url
                );
            }

            // 5. Info promo — Flux Checkout Blacklane : pas de code promo
            $promo_info = '';

            foreach ( $order_trips as $leg_idx => $leg ) {
                $leg_num = $leg_idx + 1;

                // Extraction des données de cet onglet précis (Capacités, Vol, Pancarte)
                $leg_meta    = $legs_data_raw[ $leg_idx ] ?? array();
                $leg_pax     = ! empty( $leg_meta['pax'] ) ? absint( $leg_meta['pax'] ) : $passengers_count;
                // 3 types de bagages par segment (Small / Medium / Large).
                // Repli rétrocompatible sur les anciennes clés "checked" / "cabin".
                $leg_large   = isset( $leg_meta['large'] ) ? absint( $leg_meta['large'] ) : ( ! empty( $leg_meta['checked'] ) ? absint( $leg_meta['checked'] ) : $checked_luggage );
                $leg_medium  = isset( $leg_meta['medium'] ) ? absint( $leg_meta['medium'] ) : $medium_luggage;
                $leg_small   = isset( $leg_meta['small'] ) ? absint( $leg_meta['small'] ) : ( ! empty( $leg_meta['cabin'] ) ? absint( $leg_meta['cabin'] ) : $cabin_bags );
                $leg_checked = $leg_large; // Alias historique (Kymark : large_bags)
                $leg_cabin   = $leg_small;  // Alias historique (Kymark : small_bags)
                $leg_flight   = ! empty( $leg_meta['flightNumber'] ) ? sanitize_text_field( $leg_meta['flightNumber'] ) : '';
                $leg_sign     = ! empty( $leg_meta['greetingSign'] ) ? sanitize_text_field( $leg_meta['greetingSign'] ) : '';
                $leg_occasion = ! empty( $leg_meta['occasions'] ) ? sanitize_text_field( $leg_meta['occasions'] ) : $occasion;
                $leg_tot_bag  = $leg_large + $leg_medium + $leg_small;

                // Création d'un sous-dossier enfant dans WordPress
                $child_title = sprintf( 'Trajet %d/%d #%s (%s)', $leg_num, $total_legs, $full_name, $leg['date'] );
                $child_id    = wp_insert_post( array(
                    'post_title'  => $child_title,
                    'post_type'   => 'tour_booking',
                    'post_status' => 'pending',
                ) );

                if ( ! is_wp_error( $child_id ) && $child_id ) {
                    update_post_meta( $child_id, '_etb_parent_booking_id', $booking_id );
                    update_post_meta( $child_id, '_etb_leg_number', $leg_num );
                    update_post_meta( $child_id, '_etb_customer_name', $full_name );
                    update_post_meta( $child_id, '_etb_customer_first_name', $first_name );
                    update_post_meta( $child_id, '_etb_customer_last_name', $last_name );
                    update_post_meta( $child_id, '_etb_customer_email', $email );
                    update_post_meta( $child_id, '_etb_customer_phone', $phone );
                    update_post_meta( $child_id, '_etb_booker_type', $booker_type );
                    update_post_meta( $child_id, '_etb_booker_first_name', $booker_first_name );
                    update_post_meta( $child_id, '_etb_booker_last_name', $booker_last_name );
                    update_post_meta( $child_id, '_etb_booker_name', $booker_name );
                    update_post_meta( $child_id, '_etb_booker_email', $booker_email );
                    update_post_meta( $child_id, '_etb_booker_phone', $booker_phone );
                    update_post_meta( $child_id, '_etb_billing_company', $billing_company );
                    update_post_meta( $child_id, '_etb_billing_address', $billing_address );
                    update_post_meta( $child_id, '_etb_booking_date', $leg['date'] );
                    update_post_meta( $child_id, '_etb_booking_time', $leg['time'] );
                    update_post_meta( $child_id, '_etb_pickup_address', $leg['pickup'] );
                    update_post_meta( $child_id, '_etb_dropoff_info', $leg['dropoff'] );
                    update_post_meta( $child_id, '_etb_vehicles', array( $leg['vehicle_id'] => 1 ) );
                    update_post_meta( $child_id, '_etb_total_price', floatval( $leg['price'] ) );
                    
                    // Enregistrement des capacités spécifiques en base
                    update_post_meta( $child_id, '_etb_adults', $leg_pax );
                    update_post_meta( $child_id, '_etb_luggage', $leg_tot_bag );
                    update_post_meta( $child_id, '_etb_checked_luggage', $leg_large );
                    update_post_meta( $child_id, '_etb_medium_luggage', $leg_medium );
                    update_post_meta( $child_id, '_etb_cabin_bags', $leg_small );
                    update_post_meta( $child_id, '_etb_flight_number', $leg_flight );
                    update_post_meta( $child_id, '_etb_waiting_board_text', $leg_sign );
                    update_post_meta( $child_id, '_etb_occasion', $leg_occasion );
                update_post_meta( $child_id, '_etb_customer_name', $full_name );
                update_post_meta( $child_id, '_etb_customer_first_name', $first_name );
                update_post_meta( $child_id, '_etb_customer_last_name', $last_name );
                update_post_meta( $child_id, '_etb_customer_email', $email );
                update_post_meta( $child_id, '_etb_customer_phone', $phone );
                update_post_meta( $child_id, '_etb_booker_type', $booker_type );
                update_post_meta( $child_id, '_etb_booker_first_name', $booker_first_name );
                update_post_meta( $child_id, '_etb_booker_last_name', $booker_last_name );
                update_post_meta( $child_id, '_etb_booker_name', $booker_name );
                update_post_meta( $child_id, '_etb_booker_email', $booker_email );
                update_post_meta( $child_id, '_etb_booker_phone', $booker_phone );
                update_post_meta( $child_id, '_etb_billing_company', $billing_company );
                update_post_meta( $child_id, '_etb_billing_address', $billing_address );

                    // Re-génération de la note opérationnelle propre à CE trajet
                    $leg_flight_info = ! empty( $leg_flight ) ? "✈️ VOL : " . $leg_flight . "\n" : "";
                    $leg_sign_info   = ! empty( $leg_sign ) ? "🪧 PANCARTE : " . $leg_sign . "\n" : "";
                    
                    $leg_luggage_str = (string) $leg_tot_bag;
                    if ( $leg_large > 0 || $leg_medium > 0 || $leg_small > 0 ) {
                        $l_parts = array();
                        if ( $leg_small > 0 )  $l_parts[] = sprintf( '%d Small', $leg_small );
                        if ( $leg_medium > 0 ) $l_parts[] = sprintf( '%d Medium', $leg_medium );
                        if ( $leg_large > 0 )  $l_parts[] = sprintf( '%d Large', $leg_large );
                        $leg_luggage_str = sprintf( '%d (%s)', $leg_tot_bag, implode( ' + ', $l_parts ) );
                    }

                    $leg_op_details = sprintf(
                        "📋 SOUS-DOSSIER #%d (Groupe #%d)\n📍 Départ : %s\n🏁 Arrivée : %s\n🚘 Véhicule : %s\n👥 Passagers : %d\n🧳 Bagages : %s\n%s%s%s%s⭐ Extras : %s\n📝 Note client : %s\n",
                        $child_id,
                        $booking_id,
                        $leg['pickup'],
                        ( 'hourly' === $leg['mode'] ) ? sprintf( 'By the hour (%sh)', $leg['duration'] ) : $leg['dropoff'],
                        $leg['vehicle_name'],
                        $leg_pax,
                        $leg_luggage_str,
                        $seats_info, // Ligne globale des sièges bébés
                        $leg_flight_info,
                        $leg_sign_info,
                        $ref_info,
                        $extras_summary ?: 'Aucun',
                        $clean_driver_note
                    );

                   // Calcul équitable des frais annexes pour éviter de facturer en double à LimoExpress !
                    $leg_tip      = (float) round( floatval( $leg['price'] ) * ( $tip_percentage / 100 ), 2 );
                    $leg_seat_fee = (float) round( $child_seat_fee / $total_legs, 2 );

                    $leg_extra_fees = array();
                    if ( $leg_seat_fee > 0 ) {
                        $leg_extra_fees[] = array( 'category' => 'child_seat_fee', 'amount' => $leg_seat_fee, 'value' => $leg_seat_fee, 'active' => true );
                    }
                    if ( $leg_tip > 0 ) {
                        $leg_extra_fees[] = array( 'category' => 'gratuity_amount', 'amount' => $leg_tip, 'value' => $leg_tip, 'active' => true );
                    }

                    // Données de dispatch propres à ce trajet précis
                    $leg_dispatch_data = $dispatch_data;
                    $leg_dispatch_data['extra_fees']         = $leg_extra_fees;
                    $leg_dispatch_data['tip_amount']         = $leg_tip;
                    $leg_dispatch_data['date']               = $leg['date'];
                    $leg_dispatch_data['time']               = $leg['time'];
                    $leg_dispatch_data['pickup_address']     = $leg['pickup'];
                    $leg_dispatch_data['dropoff_info']       = $leg['dropoff'];
                    $leg_dispatch_data['trip_mode']          = $leg['mode'];
                    $leg_dispatch_data['vehicles']           = array( $leg['vehicle_id'] => 1 );
                    $leg_dispatch_data['adults']             = $leg_pax;
                    $leg_dispatch_data['checked_luggage']    = $leg_large;
                    $leg_dispatch_data['medium_luggage']     = $leg_medium;
                    $leg_dispatch_data['cabin_bags']         = $leg_small;
                    $leg_dispatch_data['luggage']            = $leg_tot_bag;
                    $leg_dispatch_data['flight_number']      = $leg_flight;
                    $leg_dispatch_data['waiting_board_text'] = $leg_sign;
                    $leg_dispatch_data['occasion']           = $leg_occasion;
                    $leg_dispatch_data['note_for_driver']    = $leg_op_details;
                    
                    $leg_dispatch_data['dispatcher_alert'] = sprintf( "═ TRAJET %d/%d (COMMANDE GROUPÉE #%d) ═\n", $leg_num, $total_legs, $booking_id ) . $dispatcher_alert;
                    $leg_dispatch_data['note']             = $leg_dispatch_data['dispatcher_alert'] . $stripe_block . "═DÉTAILS RÉSERVATION═\n" . $leg_op_details . "\n" . $promo_info;

                    $leg_dispatch_data['pricing'] = array(
                        'grand_total'    => floatval( $leg['price'] ),
                        'base_fare'      => floatval( $leg['price'] ),
                        'duration_hours' => floatval( $leg['duration'] ?? 1.0 ),
                    );

                    // Envoi individuel à LimoExpress
                    $leg_result = ETB_Dispatcher_Manager::dispatch_booking( $child_id, $leg_dispatch_data );

                    if ( $leg_result['success'] ) {
                        $leg_limo_id   = get_post_meta( $child_id, '_etb_limo_booking_id', true );
                        $leg_limo_uuid = get_post_meta( $child_id, '_etb_limo_uuid', true );
                        if ( ! empty( $leg_limo_id ) )   $limo_ids_list[]   = $leg_limo_id;
                        if ( ! empty( $leg_limo_uuid ) ) $limo_uuids_list[] = $leg_limo_uuid;
                    }

                    $child_booking_ids[] = $child_id;
                }
            }

            // Mémorisation des liaisons sur le dossier maître
            $combined_limo_ref = ! empty( $limo_ids_list ) ? implode( ' & ', $limo_ids_list ) : '';

            update_post_meta( $booking_id, '_etb_child_booking_ids', $child_booking_ids );
            update_post_meta( $booking_id, '_etb_limo_booking_ids', $limo_ids_list );
            update_post_meta( $booking_id, '_etb_limo_booking_id', $combined_limo_ref );
            update_post_meta( $booking_id, '_etb_limo_uuids', $limo_uuids_list );
            update_post_meta( $booking_id, '_etb_limo_status', ! empty( $limo_ids_list ) ? 'synced' : 'failed' );

            $booking_ref = ! empty( $combined_limo_ref ) ? $combined_limo_ref : (string) $booking_id;
        } else {
            // ── MONO-TRAJET : DISPATCH CLASSIQUE INTACT (ZÉRO RÉGRESSION) ──
            $gen_settings    = get_option( 'etb_general_settings', array() );
            $active_dispatcher = $gen_settings['active_dispatcher'] ?? 'none';

            $dispatch_result = ETB_Dispatcher_Manager::dispatch_booking( $booking_id, $dispatch_data );

            if ( $dispatch_result['success'] ) {
                if ( 'kymark' === $active_dispatcher ) {
                    update_post_meta( $booking_id, '_etb_kymark_status', 'synced' );
                } else {
                    update_post_meta( $booking_id, '_etb_limo_status', 'synced' );
                }
            } else {
                if ( 'kymark' === $active_dispatcher ) {
                    update_post_meta( $booking_id, '_etb_kymark_status', 'failed' );
                    update_post_meta( $booking_id, '_etb_kymark_error', $dispatch_result['message'] );
                } else {
                    update_post_meta( $booking_id, '_etb_limo_status', 'failed' );
                    update_post_meta( $booking_id, '_etb_limo_error', $dispatch_result['message'] );
                }
            }

            $limo_official_id  = get_post_meta( $booking_id, '_etb_limo_booking_id', true );
            // Référence client = numéro de trip Kymark (affiché tel quel dans Kymark),
            // sinon l'ID LimoExpress, sinon l'ID WP. Zéro changement pour LimoExpress.
            $kymark_trip_number = ( class_exists( 'ETB_Kymark' ) && 'kymark' === $active_dispatcher )
                ? ETB_Kymark::get_display_ref( $booking_id ) : '';
            $booking_ref       = ! empty( $kymark_trip_number ) ? $kymark_trip_number :
                                 ( ( ! empty( $limo_official_id ) && 'OK' !== $limo_official_id ) ? $limo_official_id : ( '#' . $booking_id ) );
        }

        } // Fin if ( ! $skip_dispatch )

        // Flux Book & Pay : pas de dispatch maintenant, on met un statut local
        if ( $skip_dispatch ) {
            $booking_ref = '#' . $booking_id;
            update_post_meta( $booking_id, '_etb_status', 'awaiting_payment' );
            update_post_meta( $booking_id, '_etb_kymark_status', 'pending_payment' );
            update_post_meta( $booking_id, '_etb_limo_status', 'pending_payment' );
        }

        // Mise à jour du titre du dossier WordPress avec la référence officielle du dispatcher
        if ( ! empty( $kymark_trip_number ) ) {
            wp_update_post( array(
                'ID'         => $booking_id,
                'post_title' => sprintf( 'Mission #%s - %s (%s)', $kymark_trip_number, $full_name, $date ),
            ) );
        } elseif ( ! empty( $limo_official_id ) && 'OK' !== $limo_official_id ) {
            wp_update_post( array(
                'ID'         => $booking_id,
                'post_title' => sprintf( 'Mission #%s - %s (%s)', $limo_official_id, $full_name, $date ),
            ) );
        }

        // 7. Envoi des e-mails (Client + Administrateur)
        $gen_settings    = get_option( 'etb_general_settings', array() );
        $currency_symbol = ! empty( $gen_settings['currency'] ) ? sanitize_text_field( $gen_settings['currency'] ) : '€';
        
        // Récupération sécurisée de l'e-mail administrateur
        $admin_email = ! empty( $gen_settings['admin_email'] ) && is_email( $gen_settings['admin_email'] ) 
            ? sanitize_email( $gen_settings['admin_email'] ) 
            : get_option( 'admin_email' );
            
        $company_name = ! empty( $gen_settings['company_subtitle'] ) ? sanitize_text_field( $gen_settings['company_subtitle'] ) : get_bloginfo( 'name' );

        $contacts = self::get_booking_contacts( $booking_id );
        $has_booker_contact = ! empty( $contacts['has_booker'] );
        $client_parties_html = $has_booker_contact ? self::build_parties_html( $contacts, false ) : '';
        $admin_parties_html  = self::build_parties_html( $contacts, true );

        // Nettoyage sécurisé du nom pour les sujets d'e-mails
        $subject_person = $contacts['primary_name'] ?: $full_name;
        $clean_name = preg_replace( '/[^\p{L}\p{N}\s\-\.]/u', '', $subject_person );
        $clean_name = trim( preg_replace( '/\s+/', ' ', $clean_name ) );

        // Lien WhatsApp admin/company (réglage company_whatsapp) — affiché dans les e-mails client après Total Amount
        $admin_whatsapp_btn = self::build_whatsapp_button_html( $gen_settings['company_whatsapp'] ?? '', 'Whatsapp Us', '0 0 18px 0', true );

        // En-têtes officiels stricts pour tous les envois (Client et Admin)
        $headers_client = ETB_Settings::get_mail_headers( $admin_email, $company_name );
        $headers_admin  = ETB_Settings::get_mail_headers( $contacts['primary_email'] ?: $email, $contacts['primary_name'] ?: $full_name );

        // Formatage de la date en "03 Oct 2026"
        $date_ts       = strtotime( $date );
        $formatted_dt  = $date_ts ? date( 'd M Y', $date_ts ) : $date;
        $dropoff_label = ( 'hourly' === $mode ) ? sprintf( 'By the hour (%sh)', $duration ) : $dropoff;
        $total_display = number_format_i18n( $grand_total_with_tip, 2 ) . ' ' . $currency_symbol;

        // ── CONSTRUCTION UNIFIÉE DU TABLEAU D'ITINÉRAIRE (PARTAGÉ PAR TOUS LES E-MAILS) ──
        $itinerary_table_html = '';

        if ( $is_multi_trip_order && ! empty( $order_trips ) && count( $order_trips ) > 1 ) {
            $itinerary_table_html .= '<div style="margin-bottom: 22px;">';
            foreach ( $order_trips as $l_idx => $leg ) {
                $leg_num = $l_idx + 1;
                $leg_ts  = strtotime( $leg['date'] );
                $leg_dt  = ( $leg_ts ? date( 'D, d M Y', $leg_ts ) : $leg['date'] ) . ( ! empty( $leg['time'] ) ? ' • ' . $leg['time'] : '' );
                $leg_flight = ! empty( $legs_data_raw[$l_idx]['flightNumber'] ) ? $legs_data_raw[$l_idx]['flightNumber'] : '';
                $leg_price_formatted = ( 'Custom Quote' === $leg['price'] || floatval( $leg['price'] ) <= 0 )
                    ? '<span style="color: #d97706; font-weight: 700;">Custom Quote</span>'
                    : ( number_format_i18n( floatval( $leg['price'] ), 2 ) . ' ' . $currency_symbol );

                        // 💡 NOUVEAU : Préparation des lignes séparées pour les sièges enfants
                $baby_row_html = '';
                $booster_row_html = '';

                if ( ! $is_quote_ride || $is_submit_request ) {
                    // Ligne Baby Seat
                    if ( $baby_seat_count > 0 ) {
                        $paid_baby = max( 0, $baby_seat_count - 1 );
                        $fee_baby = $paid_baby * 50;
                        $price_txt = $fee_baby > 0 ? '+' . number_format_i18n( $fee_baby, 2 ) . ' ' . $currency_symbol : 'Free';
                        $color = $fee_baby > 0 ? '#0f172a' : '#16a34a'; // Vert si c'est gratuit
                        $baby_row_html = '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Baby Seat (x' . $baby_seat_count . '):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: ' . $color . ';">' . $price_txt . '</td></tr>';
                    }

                    // Ligne Booster Seat
                    if ( $booster_seat_count > 0 ) {
                        $paid_booster = max( 0, $booster_seat_count - 2 );
                        $fee_booster = $paid_booster * 50;
                        $price_txt = $fee_booster > 0 ? '+' . number_format_i18n( $fee_booster, 2 ) . ' ' . $currency_symbol : 'Free';
                        $color = $fee_booster > 0 ? '#0f172a' : '#16a34a'; // Vert si c'est gratuit
                        $booster_row_html = '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Booster Seat (x' . $booster_seat_count . '):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: ' . $color . ';">' . $price_txt . '</td></tr>';
                    }
                }

                $itinerary_table_html .= '<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 14px; margin-bottom: 10px;">'
                    . '<table style="width: 100%; border-collapse: collapse; font-size: 13px;">'
                    . '<tr>'
                    . '<td style="padding: 2px 0;"><span style="background: #0f172a; color: #fbac18; font-size: 10px; font-weight: 800; padding: 2px 6px; border-radius: 4px; text-transform: uppercase;">Transfer #' . $leg_num . '</span> <strong style="color: #0f172a; margin-left: 6px;">' . esc_html( $leg['vehicle_name'] ) . '</strong></td>'
                    . '<td style="padding: 2px 0; text-align: right; font-weight: 800; color: #0f172a;">' . $leg_price_formatted . '</td>'
                    . '</tr>'
                    . '<tr><td colspan="2" style="padding: 4px 0 2px 0; color: #64748b; font-size: 11.5px;">📅 ' . esc_html( $leg_dt ) . '</td></tr>'
                    . '<tr><td colspan="2" style="padding: 2px 0; color: #334155; font-size: 12px;">📍 ' . esc_html( $leg['pickup'] ) . '</td></tr>'
                    . '<tr><td colspan="2" style="padding: 2px 0; color: #334155; font-size: 12px;">🏁 ' . esc_html( ( 'hourly' === $leg['mode'] ) ? sprintf( 'By the hour (%sh)', $leg['duration'] ) : $leg['dropoff'] ) . '</td></tr>'
                    . ( ! empty( $leg_flight ) ? '<tr><td colspan="2" style="padding: 2px 0; color: #0284c7; font-size: 11.5px;">✈️ Flight: <strong>' . esc_html( $leg_flight ) . '</strong></td></tr>' : '' )
                    . '</table>'
                    . '</div>';
            }

            // Lignes de totaux adaptées (Devis VS Prix fixé)
            $itinerary_table_html .= '<table style="width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 13.5px;">'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Total Passengers:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $passengers_count ) . ' Pax</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Total Luggage:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $luggage_summary ) . '</td></tr>'
                . ( $final_price > 0 ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Base Fare:</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . number_format_i18n( $final_price, 2 ) . ' ' . $currency_symbol . '</td></tr>' : '' )
                . $baby_row_html
                . $booster_row_html
                . ( ($tip_amount > 0) && ( ! $is_quote_ride || $is_submit_request ) ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Driver Tip (' . $tip_percentage . '%):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #16a34a;">+' . number_format_i18n( $tip_amount, 2 ) . ' ' . $currency_symbol . '</td></tr>' : '' )
                . '<tr style="border-top: 2px solid #0f172a;"><td style="padding: 12px 0; font-size: 14px; font-weight: 800; color: #0f172a;">' . ( ($is_quote_ride && ! $is_submit_request) ? 'Estimated Rate:' : 'Total Amount:' ) . '</td><td style="padding: 12px 0; text-align: right; font-size: 18px; font-weight: 900; color: #e65a15;">' . ( ($is_quote_ride && ! $is_submit_request) ? '<span style="color: #d97706;">Custom Quote</span>' : $total_display ) . '</td></tr>'
                . '</table></div>';
        } else {
             // Mono-trajet classique (Avec TOUS les détails)
            $itinerary_table_html = '<table style="width: 100%; border-collapse: collapse; margin-bottom: 22px; font-size: 13.5px;">'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Vehicle:</td><td style="padding: 10px 0; text-align: right; font-weight: 700; color: #0f172a;">' . esc_html( $vehicle_title ) . '</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Pickup:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $pickup ) . '</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Drop-off:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $dropoff_label ) . '</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Date & Time:</td><td style="padding: 10px 0; text-align: right; font-weight: 700; color: #0f172a;">' . esc_html( $formatted_dt ) . ' at ' . esc_html( $time ) . '</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Passengers:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $passengers_count ) . ' Pax</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Luggage:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $luggage_summary ) . '</td></tr>'
                . ( $flight_number ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Flight:</td><td style="padding: 10px 0; text-align: right; font-weight: 700; color: #0f172a;">' . esc_html( $flight_number ) . '</td></tr>' : '' )
                . ( $pickup_sign ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Greeting Sign:</td><td style="padding: 10px 0; text-align: right; font-weight: 700; color: #0f172a;">' . esc_html( $pickup_sign ) . '</td></tr>' : '' )
                . ( ! empty( $notes ) ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Requests:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #e65a15; font-style: italic;">' . esc_html( $notes ) . '</td></tr>' : '' )
                . ( $final_price > 0 ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Base Fare:</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . number_format_i18n( $final_price, 2 ) . ' ' . $currency_symbol . '</td></tr>' : '' )
                . $baby_row_html
                . $booster_row_html
                . ( ($tip_amount > 0) && ( ! $is_quote_ride || $is_submit_request ) ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Driver Tip (' . $tip_percentage . '%):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #16a34a;">+' . number_format_i18n( $tip_amount, 2 ) . ' ' . $currency_symbol . '</td></tr>' : '' )
                . '<tr style="border-bottom: 2px solid #0f172a;"><td style="padding: 12px 0; font-size: 14px; font-weight: 700; color: #0f172a;">' . ( ($is_quote_ride && ! $is_submit_request) ? 'Estimated Rate:' : 'Total Amount:' ) . '</td><td style="padding: 12px 0; text-align: right; font-size: 18px; font-weight: 900; color: #e65a15;">' . ( ($is_quote_ride && ! $is_submit_request) ? '<span style="color: #d97706;">Custom Quote</span>' : $total_display ) . '</td></tr>'
                . '</table>';

        }
        if ( $requires_manual_approval && ! $is_quote_ride ) {
            // ─────────────────────────────────────────────────────────────
            // EMAIL : URGENT OU UPON REQUEST - VALIDATION MANUELLE
            // ─────────────────────────────────────────────────────────────
            $email_type_title = $is_upon_request ? "Premium Vehicle Request Received" : "Urgent Booking Request Received";
            $subject_client = $email_type_title . ' #' . $booking_ref . ' — ' . $company_name;
            $build_urgent_client_msg = function( $recipient_name, $role = 'passenger' ) use ( $company_name, $booking_ref, $formatted_dt, $contacts, $client_parties_html, $admin_whatsapp_btn, $itinerary_table_html ) {
                $is_passenger_for_other = self::is_passenger_for_other( $role, $contacts );
                $booker_name_html       = '<strong>' . esc_html( self::get_booker_display_name( $contacts ) ) . '</strong>';
                $opening_html = self::build_client_email_opening_html(
                    $recipient_name,
                    $role,
                    $contacts,
                    'We have received your request for pickup on ' . esc_html( $formatted_dt ) . '.',
                    '{booker} has requested a transfer booking in your name with ' . esc_html( $company_name ) . ' for pickup on ' . esc_html( $formatted_dt ) . '.',
                    $client_parties_html
                );
                $availability_text = $is_passenger_for_other
                    ? 'Our dispatch team is verifying availability. The payment link will be sent to ' . $booker_name_html . ' within <strong>1 hour during business hours.</strong>'
                    : 'Our dispatch team is verifying availability. You will receive your payment link within <strong>1 hour during business hours.</strong>';
                $no_charge_html = $is_passenger_for_other
                    ? ''
                    : '<p style="font-size: 12px; color: #64748b; margin: 0;">No charge will be made until chauffeur availability is formally secured.</p>';
                return '<div style="background-color: #f1f5f9; padding: 30px 15px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Arial, sans-serif; line-height: 1.6; color: #1e293b;">'
                    . '<div style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.06);">'
                    . '<div style="background: #0f172a; padding: 25px 30px;">'
                    . '<h1 style="margin: 0; color: #fbac18; font-size: 20px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em;">' . esc_html( $company_name ) . '</h1>'
                    . '<p style="margin: 4px 0 0 0; font-size: 12px; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.08em;">Urgent Reservation #' . $booking_ref . '</p>'
                    . '</div>'
                    . '<div style="padding: 30px;">'
                    . $opening_html
                    . '<div style="background: #fffbeb; border-left: 4px solid #f59e0b; padding: 14px 16px; border-radius: 6px; margin: 16px 0 22px 0;">'
                    . '<strong style="color: #92400e; font-size: 13px; display: block; margin-bottom: 3px;">⏱️ Availability Check</strong>'
                    . '<p style="margin: 0; font-size: 13px; color: #78350f;">' . $availability_text . '</p>'
                    . '</div>'
                    . $itinerary_table_html
                    . $admin_whatsapp_btn
                    . $no_charge_html
                    . '</div>'
                    . '<div style="background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 16px 30px; text-align: center; font-size: 11.5px; color: #64748b;">'
                    . '<p style="margin: 0;">' . esc_html( $company_name ) . '</p>'
                    . '</div>'
                    . '</div>'
                    . '</div>';
            };

            // E-mail Administrateur pour course urgente
            $admin_edit_url = admin_url( 'post.php?post=' . $booking_id . '&action=edit' );
            $subject_admin  = $is_upon_request ? '⭐ [UPON REQUEST] Order to Confirm #' . $booking_ref . ' - ' . $clean_name : '🚨 [URGENT < 24H] Short-Notice Order to Confirm #' . $booking_ref . ' - ' . $clean_name;
            $message_admin  = '<div style="background-color: #f1f5f9; padding: 30px 15px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Arial, sans-serif; line-height: 1.6; color: #1e293b;">'
                . '<div style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.08);">'
                . '<div style="background: #991b1b; padding: 22px 28px;">'
                . '<h1 style="margin: 0; color: #ffffff; font-size: 20px; font-weight: 800;">🚨 Urgent Order Scheduled in &lt; 24h</h1>'
                . '<p style="margin: 4px 0 0 0; color: #fecaca; font-size: 12px;">Order #' . $booking_ref . ' — Dispatch Verification</p>'
                . '</div>'
                . '<div style="padding: 28px;">'
                . $admin_parties_html
                . '<div style="margin: 18px 0;">' . $itinerary_table_html . '</div>'
                . '<div style="background: #fffbeb; border: 1px solid #fef3c7; border-radius: 8px; padding: 16px; margin-bottom: 22px;">'
                . '<strong style="font-size: 13px; color: #92400e; display: block; margin-bottom: 6px;">👉 Dispatch Procedure:</strong>'
                . '<p style="margin: 0 0 10px 0; font-size: 12.5px; color: #78350f;">Verify chauffeur availability. Once assigned, send this secure settlement link to the ' . ( $has_booker_contact ? 'booker / payer' : 'passenger' ) . ':</p>'
                . '<a href="' . esc_url( $payment_link_url ) . '" style="background: #fbac18; color: #0f172a; padding: 10px 20px; border-radius: 50px; text-decoration: none; font-size: 13px; font-weight: 800; display: inline-block;">🔗 Open Payment Link ➔</a>'
                . '</div>'
                . '</div>'
                . '</div>'
                . '</div>';

            self::send_client_emails_for_booking( $contacts, $subject_client, $build_urgent_client_msg, $headers_client );
            wp_mail( $admin_email, $subject_admin, $message_admin, $headers_admin );

        } elseif ( $is_submit_request ) {
            // ─────────────────────────────────────────────────────────────
            // EMAIL 2: SUBMIT REQUEST (FULL DETAILS + PRICE)
            // ─────────────────────────────────────────────────────────────
            $subject_client = 'Submit Request Received #' . $booking_ref . ' — ' . $company_name;
            $build_submit_req_client_msg = function( $recipient_name, $role = 'passenger' ) use ( $company_name, $booking_ref, $contacts, $admin_whatsapp_btn, $itinerary_table_html ) {
                $is_passenger_for_other = self::is_passenger_for_other( $role, $contacts );
                $opening_html = self::build_client_email_opening_html(
                    $recipient_name,
                    $role,
                    $contacts,
                    'Thank you for your booking request. We have received your transfer details and the total amount below.',
                    '{booker} has requested a transfer booking in your name with ' . esc_html( $company_name ) . '. We have received the transfer details and the total amount below.',
                    self::build_parties_html( $contacts, false )
                );
                $review_notice_text = $is_passenger_for_other
                    ? 'Our dispatch team will review this booking request and confirm availability within <strong>1 hour during business hours (8:00 AM – 9:00 PM).</strong>'
                    : 'Our dispatch team will review your request and confirm availability within <strong>1 hour during business hours (8:00 AM – 9:00 PM).</strong>';
                return '<div style="background-color: #f1f5f9; padding: 30px 15px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Arial, sans-serif; line-height: 1.6; color: #1e293b;">'
                    . '<div style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.06);">'
                    . '<div style="background: #0f172a; padding: 25px 30px;">'
                    . '<h1 style="margin: 0; color: #fbac18; font-size: 20px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em;">' . esc_html( $company_name ) . '</h1>'
                    . '<p style="margin: 4px 0 0 0; font-size: 12px; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.08em;">Submit Request #' . $booking_ref . '</p>'
                    . '</div>'
                    . '<div style="padding: 30px;">'
                    . $opening_html
                    . $itinerary_table_html
                    . $admin_whatsapp_btn
                    . '<div style="background: #f8fafc; border-left: 4px solid #fbac18; padding: 14px 16px; border-radius: 6px; margin-bottom: 20px;">'
                    . '<p style="margin: 0; font-size: 13px; color: #334155;">' . $review_notice_text . '</p>'
                    . '</div>'
                    . '</div>'
                    . '<div style="background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 16px 30px; text-align: center; font-size: 11.5px; color: #64748b;">'
                    . '<p style="margin: 0;">' . esc_html( $company_name ) . '</p>'
                    . '</div>'
                    . '</div>'
                    . '</div>';
            };

            // E-mail Administrateur pour demande de réservation
            $admin_edit_url = admin_url( 'post.php?post=' . $booking_id . '&action=edit' );
            $subject_admin  = '📋 [SUBMIT REQUEST] Order #' . $booking_ref . ' - ' . $clean_name;
            $message_admin  = '<div style="background-color: #f1f5f9; padding: 30px 15px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Arial, sans-serif; line-height: 1.6; color: #1e293b;">'
                . '<div style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.08);">'
                . '<div style="background: #9a3412; padding: 22px 28px;">'
                . '<h1 style="margin: 0; color: #ffffff; font-size: 20px; font-weight: 800;">📋 New Submit Request</h1>'
                . '<p style="margin: 4px 0 0 0; color: #fed7aa; font-size: 12px;">Order #' . $booking_ref . ' — Details and price included</p>'
                . '</div>'
                . '<div style="padding: 28px;">'
                . $admin_parties_html
                . '<div style="margin: 18px 0;">' . $itinerary_table_html . '</div>'
                . '<div style="background: #fffbeb; border: 1px solid #fef3c7; border-radius: 8px; padding: 14px; margin-bottom: 20px; font-size: 12.5px; color: #78350f;">'
                . '<strong>👉 Action:</strong> Review the details and price, then send the secure payment link to the client.'
                . '</div>'
                . '</div>'
                . '</div>'
                . '</div>';

            self::send_client_emails_for_booking( $contacts, $subject_client, $build_submit_req_client_msg, $headers_client );
            wp_mail( $admin_email, $subject_admin, $message_admin, $headers_admin );

        } elseif ( $is_quote_ride ) {
            // ─────────────────────────────────────────────────────────────
            // EMAIL 2: CUSTOM QUOTE REQUEST (TAILORED ROUTE)
            // ─────────────────────────────────────────────────────────────
            $subject_client = 'Custom Quote Request Received #' . $booking_ref . ' — ' . $company_name;
            $build_quote_client_msg = function( $recipient_name, $role = 'passenger' ) use ( $company_name, $booking_ref, $contacts, $admin_whatsapp_btn, $itinerary_table_html ) {
                $is_passenger_for_other = self::is_passenger_for_other( $role, $contacts );
                $booker_name_html       = '<strong>' . esc_html( self::get_booker_display_name( $contacts ) ) . '</strong>';
                $opening_html = self::build_client_email_opening_html(
                    $recipient_name,
                    $role,
                    $contacts,
                    'Thank you for your inquiry. Our dispatch regulation is currently calculating your tailored quotation for your planned itinerary.',
                    '{booker} has requested a transfer quote in your name with ' . esc_html( $company_name ) . '. Our dispatch regulation is currently calculating the tailored quotation for the planned itinerary.',
                    self::build_parties_html( $contacts, false )
                );
                $quote_notice_text = $is_passenger_for_other
                    ? 'Our team will transmit the final quotation and settlement link to ' . $booker_name_html . ' within <strong>1 hour during business hours (8:00 AM – 9:00 PM).</strong>'
                    : 'Our team will transmit your final quotation with a direct settlement link within <strong>1 hour during business hours (8:00 AM – 9:00 PM).</strong>.';
                return '<div style="background-color: #f1f5f9; padding: 30px 15px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Arial, sans-serif; line-height: 1.6; color: #1e293b;">'
                    . '<div style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.06);">'
                    . '<div style="background: #0f172a; padding: 25px 30px;">'
                    . '<h1 style="margin: 0; color: #fbac18; font-size: 20px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em;">' . esc_html( $company_name ) . '</h1>'
                    . '<p style="margin: 4px 0 0 0; font-size: 12px; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.08em;">Custom Quote Request #' . $booking_ref . '</p>'
                    . '</div>'
                    . '<div style="padding: 30px;">'
                    . $opening_html
                    . $itinerary_table_html
                    . $admin_whatsapp_btn
                    . '<div style="background: #f8fafc; border-left: 4px solid #fbac18; padding: 14px 16px; border-radius: 6px; margin-bottom: 20px;">'
                    . '<p style="margin: 0; font-size: 13px; color: #334155;">' . $quote_notice_text . '</p>'
                    . '</div>'
                    . '</div>'
                    . '<div style="background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 16px 30px; text-align: center; font-size: 11.5px; color: #64748b;">'
                    . '<p style="margin: 0;">' . esc_html( $company_name ) . '</p>'
                    . '</div>'
                    . '</div>'
                    . '</div>';
            };

            // E-mail Administrateur pour devis sur-mesure
            $admin_edit_url = admin_url( 'post.php?post=' . $booking_id . '&action=edit' );
            $subject_admin  = '📋 [NEW QUOTE REQUEST] Order #' . $booking_ref . ' - ' . $clean_name;
            $message_admin  = '<div style="background-color: #f1f5f9; padding: 30px 15px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Arial, sans-serif; line-height: 1.6; color: #1e293b;">'
                . '<div style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.08);">'
                . '<div style="background: #9a3412; padding: 22px 28px;">'
                . '<h1 style="margin: 0; color: #ffffff; font-size: 20px; font-weight: 800;">📋 New Custom Quote Request</h1>'
                . '<p style="margin: 4px 0 0 0; color: #fed7aa; font-size: 12px;">Order #' . $booking_ref . ' — Itinerary to Price</p>'
                . '</div>'
                . '<div style="padding: 28px;">'
                . $admin_parties_html
                . '<div style="margin: 18px 0;">' . $itinerary_table_html . '</div>'
                . '<div style="background: #fffbeb; border: 1px solid #fef3c7; border-radius: 8px; padding: 14px; margin-bottom: 20px; font-size: 12.5px; color: #78350f;">'
                . '<strong>👉 Action:</strong> Price the route(s) and send the payment link to the client.'
                . '</div>'
                . '</div>'
                . '</div>'
                . '</div>';

            self::send_client_emails_for_booking( $contacts, $subject_client, $build_quote_client_msg, $headers_client );
            wp_mail( $admin_email, $subject_admin, $message_admin, $headers_admin );

        } else {
            // ─────────────────────────────────────────────────────────────
            // EMAIL 3: PAY LATER OPTION (PENDING PAYMENT)
            // ─────────────────────────────────────────────────────────────
           

            // Construction du tableau d'itinéraire (Multi-trajets exhaustif ou Mono-trajet)
            $itinerary_table_html = '';

            if ( $is_multi_trip_order && ! empty( $order_trips ) && count( $order_trips ) > 1 ) {
                $itinerary_table_html .= '<div style="margin-bottom: 22px;">';
                foreach ( $order_trips as $l_idx => $leg ) {
                    $leg_num = $l_idx + 1;
                    $leg_ts  = strtotime( $leg['date'] );
                    $leg_dt  = ( $leg_ts ? date( 'D, d M Y', $leg_ts ) : $leg['date'] ) . ( ! empty( $leg['time'] ) ? ' • ' . $leg['time'] : '' );
                    $leg_flight = ! empty( $legs_data_raw[$l_idx]['flightNumber'] ) ? $legs_data_raw[$l_idx]['flightNumber'] : '';
                    $leg_price_formatted = ( 'Custom Quote' === $leg['price'] || floatval( $leg['price'] ) <= 0 )
                        ? 'Custom Quote'
                        : ( number_format_i18n( floatval( $leg['price'] ), 2 ) . ' ' . $currency_symbol );

                    $itinerary_table_html .= '<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 14px; margin-bottom: 10px;">'
                        . '<table style="width: 100%; border-collapse: collapse; font-size: 13px;">'
                        . '<tr>'
                        . '<td style="padding: 2px 0;"><span style="background: #0f172a; color: #fbac18; font-size: 10px; font-weight: 800; padding: 2px 6px; border-radius: 4px; text-transform: uppercase;">Transfer #' . $leg_num . '</span> <strong style="color: #0f172a; margin-left: 6px;">' . esc_html( $leg['vehicle_name'] ) . '</strong></td>'
                        . '<td style="padding: 2px 0; text-align: right; font-weight: 800; color: #0f172a;">' . esc_html( $leg_price_formatted ) . '</td>'
                        . '</tr>'
                        . '<tr><td colspan="2" style="padding: 4px 0 2px 0; color: #64748b; font-size: 11.5px;">📅 ' . esc_html( $leg_dt ) . '</td></tr>'
                        . '<tr><td colspan="2" style="padding: 2px 0; color: #334155; font-size: 12px;">📍 ' . esc_html( $leg['pickup'] ) . '</td></tr>'
                        . '<tr><td colspan="2" style="padding: 2px 0; color: #334155; font-size: 12px;">🏁 ' . esc_html( ( 'hourly' === $leg['mode'] ) ? sprintf( 'By the hour (%sh)', $leg['duration'] ) : $leg['dropoff'] ) . '</td></tr>'
                        . ( ! empty( $leg_flight ) ? '<tr><td colspan="2" style="padding: 2px 0; color: #0284c7; font-size: 11.5px;">✈️ Flight: <strong>' . esc_html( $leg_flight ) . '</strong></td></tr>' : '' )
                        . '</table>'
                        . '</div>';
                }

                $itinerary_table_html .= '<table style="width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 13.5px;">'
                    . $baby_row_html
                    . $booster_row_html
                    . ( $tip_amount > 0 ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Driver Tip (' . $tip_percentage . '%):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #16a34a;">+' . number_format_i18n( $tip_amount, 2 ) . ' ' . $currency_symbol . '</td></tr>' : '' )
                    . '<tr style="border-top: 2px solid #0f172a;"><td style="padding: 12px 0; font-size: 14px; font-weight: 800; color: #0f172a;">Total to Pay:</td><td style="padding: 12px 0; text-align: right; font-size: 18px; font-weight: 900; color: #e65a15;">' . $total_display . '</td></tr>'
                    . '</table></div>';
            } else {
                $itinerary_table_html = '<table style="width: 100%; border-collapse: collapse; margin-bottom: 22px; font-size: 13.5px;">'
                    . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Vehicle:</td><td style="padding: 10px 0; text-align: right; font-weight: 700; color: #0f172a;">' . esc_html( $vehicle_title ) . '</td></tr>'
                    . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Pickup:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $pickup ) . '</td></tr>'
                    . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Drop-off:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $dropoff_label ) . '</td></tr>'
                    . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Date & Time:</td><td style="padding: 10px 0; text-align: right; font-weight: 700; color: #0f172a;">' . esc_html( $formatted_dt ) . ' at ' . esc_html( $time ) . '</td></tr>'
                    . ( $flight_number ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Flight:</td><td style="padding: 10px 0; text-align: right; font-weight: 700; color: #0f172a;">' . esc_html( $flight_number ) . '</td></tr>' : '' )
                    . $baby_row_html
                    . $booster_row_html
                    . ( $tip_amount > 0 ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Driver Tip (' . $tip_percentage . '%):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #16a34a;">+' . number_format_i18n( $tip_amount, 2 ) . ' ' . $currency_symbol . '</td></tr>' : '' )
                    . '<tr style="border-bottom: 2px solid #0f172a;"><td style="padding: 12px 0; font-size: 14px; font-weight: 700; color: #0f172a;">Total to Pay:</td><td style="padding: 12px 0; text-align: right; font-size: 18px; font-weight: 800; color: #e65a15;">' . $total_display . '</td></tr>'
                    . '</table>';
            }

            if ( $is_pay_later ) {
                $subject_client = 'Complete Your Reservation #' . $booking_ref . ' — ' . $company_name;
                $build_pay_later_client_msg = function( $recipient_name, $role = 'passenger' ) use ( $company_name, $booking_ref, $contacts, $client_parties_html, $itinerary_table_html, $payment_link_url ) {
                    $is_passenger_for_other = self::is_passenger_for_other( $role, $contacts );
                    $booker_name_html       = '<strong>' . esc_html( self::get_booker_display_name( $contacts ) ) . '</strong>';
                    $opening_html = self::build_client_email_opening_html(
                        $recipient_name,
                        $role,
                        $contacts,
                        'Thank you for booking with us. Your transfer reservation has been registered and is currently awaiting online settlement.',
                        '{booker} has registered a transfer reservation in your name with ' . esc_html( $company_name ) . ', which is currently awaiting online settlement.',
                        $client_parties_html ? '<div style="margin-bottom: 16px;">' . $client_parties_html . '</div>' : ''
                    );
                    $payment_footer_html = $is_passenger_for_other
                        ? '<div style="background: #f8fafc; border-left: 4px solid #fbac18; padding: 14px 16px; border-radius: 6px; margin-top: 20px;">'
                            . '<p style="margin: 0; font-size: 13px; color: #334155;">Payment is handled by ' . $booker_name_html . ' and must be completed prior to pickup to confirm the booking.</p>'
                            . '</div>'
                        : '<div style="text-align: center; margin: 26px 0 16px 0;">'
                            . '<a href="' . esc_url( $payment_link_url ) . '" style="background: #fbac18; color: #0f172a; padding: 14px 32px; text-decoration: none; border-radius: 50px; font-weight: 800; font-size: 14px; display: inline-block;">Proceed to Payment to Confirm ➔</a>'
                            . '</div>'
                            . '<p style="font-size: 12px; color: #64748b; text-align: center; margin-bottom: 0;">You can complete your payment online anytime prior to pickup.</p>';
                    return '<div style="background-color: #f1f5f9; padding: 30px 15px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Arial, sans-serif; line-height: 1.6; color: #1e293b;">'
                        . '<div style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.06);">'
                        . '<div style="background: #0f172a; padding: 25px 30px;">'
                        . '<h1 style="margin: 0; color: #fbac18; font-size: 20px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em;">' . esc_html( $company_name ) . '</h1>'
                        . '<p style="margin: 4px 0 0 0; font-size: 12px; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.08em;">Superior Drive — Order #' . $booking_ref . ' (Payment Pending)</p>'
                        . '</div>'
                        . '<div style="padding: 30px;">'
                        . $opening_html
                        . $itinerary_table_html
                        . $payment_footer_html
                        . '</div>'
                        . '<div style="background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 16px 30px; text-align: center; font-size: 11.5px; color: #64748b;">'
                        . '<p style="margin: 0;">' . esc_html( $company_name ) . '</p>'
                        . '</div>'
                        . '</div>'
                        . '</div>';
                };

                // Admin Email for Pay Later (English)
                $admin_edit_url = admin_url( 'post.php?post=' . $booking_id . '&action=edit' );
                $subject_admin  = '⏳ [PAY LATER] New Reservation Pending Payment #' . $booking_ref . ' - ' . $clean_name;
                $message_admin  = '<div style="background-color: #f1f5f9; padding: 30px 15px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Arial, sans-serif; line-height: 1.6; color: #1e293b;">'
                    . '<div style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.08);">'
                    . '<div style="background: #0f172a; padding: 22px 28px;">'
                    . '<h1 style="margin: 0; color: #fbac18; font-size: 20px; font-weight: 800;">⏳ Pay Later Reservation Registered</h1>'
                    . '<p style="margin: 4px 0 0 0; color: #94a3b8; font-size: 12px;">Booking #' . $booking_ref . ' — Transmitted to dispatch</p>'
                    . '</div>'
                    . '<div style="padding: 28px;">'
                    . $admin_parties_html
                    . '<p style="margin: 4px 0;"><strong>Vehicle:</strong> ' . esc_html( $vehicle_title ) . '</p>'
                    . '<p style="margin: 4px 0;"><strong>Route:</strong> ' . esc_html( $pickup ) . ' ➔ ' . esc_html( $dropoff_label ) . '</p>'
                    . '<p style="margin: 4px 0;"><strong>Date & Time:</strong> ' . esc_html( $formatted_dt ) . ' at ' . esc_html( $time ) . '</p>'
                    . '<p style="margin: 4px 0;"><strong>Amount Due:</strong> ' . $total_display . '</p>'
                    . '<div style="background: #fffbeb; border: 1px solid #fef3c7; border-radius: 6px; padding: 12px 14px; margin: 16px 0;">'
                    . '<p style="margin: 0; font-size: 12px; color: #92400e;">Payment link sent to client. You may also forward it manually:</p>'
                    . '<a href="' . esc_url( $payment_link_url ) . '" style="color: #ea580c; font-weight: bold; word-break: break-all; font-size: 12px;">' . esc_html( $payment_link_url ) . '</a>'
                    . '</div>'
                    . '<div style="margin-top: 15px; text-align: center;">'
                    . '<a href="' . esc_url( $admin_edit_url ) . '" style="background: #0f172a; color: #ffffff; padding: 10px 20px; text-decoration: none; border-radius: 50px; font-weight: 700; font-size: 13px; display:none;">View in WordPress</a>'
                    . '</div>'
                    . '</div>'
                    . '</div>'
                    . '</div>';

                self::send_client_emails_for_booking( $contacts, $subject_client, $build_pay_later_client_msg, $headers_client );
                wp_mail( $admin_email, $subject_admin, $message_admin, $headers_admin );
            }
        }

        // 8. Réponse JSON de succès - comportement selon le flux
        $response_data = array(
            'booking_id'  => $booking_id,
            'booking_ref' => ! empty( $booking_ref ) ? ltrim( $booking_ref, '#' ) : (string) $booking_id,
            'limo_id'     => ! empty( $limo_ids_list ) ? implode( ' & ', $limo_ids_list ) : ( $limo_official_id ?: 'SYNCED' ),
            'is_quote'    => $is_quote_ride,
        );

        if ( $is_quote_request ) {
            // Flux "Submit Request" : quote request envoyée à Kymark, pas de redirection paiement
            $response_data['message'] = 'Quote request sent to dispatch.';
            // Pas de payment_url -> le JS n'effectuera pas de redirection
        } elseif ( $requires_manual_approval || $is_quote_ride ) {
            // Flux Urgent / Upon Request / Custom Quote : validation manuelle requise,
            // jamais de redirection paiement immédiate côté client.
            $response_data['requires_manual_approval'] = true;
            $response_data['message'] = $is_quote_ride ? 'Quote request registered.' : 'Availability request sent to dispatch.';
        } elseif ( $is_book_and_pay ) {
            // Flux "Book & Pay" : redirection vers page de paiement
            $response_data['payment_url'] = $payment_link_url;
            $response_data['message'] = 'Reservation created, redirecting to payment...';
        } else {
            // Flux classique Pay Later
            $response_data['payment_url'] = $payment_link_url;
            $response_data['message'] = 'Reservation created, redirecting to payment...';
        }

        wp_send_json_success( $response_data );
    }

    /**
     * Traitement AJAX : Génération d'un devis scellé serveur avec jeton temporaire (Quote Token)
     * Compatible Réservation Unique ET Panier Multi-Trajets (Cart System)
     */
    /**
     * Récupère la matrice tarifaire LimoExpress pour un itinéraire (cache 10 min).
     * Retourne un tableau de classes/prix ou WP_Error.
     */
    private function get_limo_pricing_matrix( $from_lat, $from_lng, $to_lat, $to_lng ) {
        $from_lat = floatval( $from_lat );
        $from_lng = floatval( $from_lng );
        $to_lat   = floatval( $to_lat );
        $to_lng   = floatval( $to_lng );

        if ( ! $from_lat || ! $from_lng || ! $to_lat || ! $to_lng ) {
            return new WP_Error( 'etb_no_coords', 'Coordonnées GPS incomplètes.' );
        }

        if (
            $from_lat < -90.0  || $from_lat > 90.0  ||
            $to_lat   < -90.0  || $to_lat   > 90.0  ||
            $from_lng < -180.0 || $from_lng > 180.0 ||
            $to_lng   < -180.0 || $to_lng   > 180.0
        ) {
            return new WP_Error( 'etb_bad_coords', 'Coordonnées GPS invalides.' );
        }

        $settings = get_option( 'etb_general_settings', array() );
        $token    = $settings['limo_api_token'] ?? '';
        if ( empty( $token ) ) {
            return new WP_Error( 'etb_no_token', 'Jeton API LimoExpress non configuré.' );
        }

        $cache_key = 'etb_price_mx_' . md5( sprintf( '%.5f|%.5f|%.5f|%.5f', $from_lat, $from_lng, $to_lat, $to_lng ) );
        $cached    = get_transient( $cache_key );
        if ( is_array( $cached ) ) {
            return $cached;
        }

        $api_url = sprintf(
            'https://api.limoexpress.me/api/integration/pricing?from_latitude=%s&from_longitude=%s&to_latitude=%s&to_longitude=%s',
            rawurlencode( $from_lat ),
            rawurlencode( $from_lng ),
            rawurlencode( $to_lat ),
            rawurlencode( $to_lng )
        );

        $response = wp_remote_get( $api_url, array(
            'headers' => array(
                'Accept'        => 'application/json',
                'Authorization' => 'Bearer ' . $token,
            ),
            'timeout' => 15,
        ) );

        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'etb_pricing_http', 'Erreur de connexion au serveur de tarification.' );
        }

        $status_code = wp_remote_retrieve_response_code( $response );
        $body        = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $status_code < 200 || $status_code >= 300 || empty( $body['data'] ) || ! is_array( $body['data'] ) ) {
            return new WP_Error( 'etb_pricing_api', $body['message'] ?? 'Tarif indisponible pour cet itinéraire.' );
        }

        set_transient( $cache_key, $body['data'], 10 * MINUTE_IN_SECONDS );
        return $body['data'];
    }

    /**
     * Recalcule côté serveur le prix d'un transfert.
     * Priorité : matrice LimoExpress (coordonnées + classe liée) puis tarif de base du véhicule.
     * Retourne 0.0 si le prix ne peut pas être vérifié (le trajet devient un devis sur mesure).
     */
    private function resolve_server_transfer_price( $vehicle_id, $trip ) {
        // ─── Branche Kymark : prix depuis les zones/routes Kymark (cohérence avec le front) ───
        // Aucun calcul local : si Kymark n'a pas de tarif pour cette route, on renvoie 0
        // et l'appelant bascule en mode devis (is_quote).
        $dispatcher_settings = get_option( 'etb_general_settings', array() );
        if ( 'kymark' === ( $dispatcher_settings['active_dispatcher'] ?? 'none' ) && class_exists( 'ETB_Kymark' ) ) {
            $kymark_vehicle_uuid = trim( (string) get_post_meta( $vehicle_id, '_etb_kymark_vehicle_id', true ) );
            $km_from_lat = floatval( $trip['pickup_lat'] ?? $trip['from_lat'] ?? 0 );
            $km_from_lng = floatval( $trip['pickup_lng'] ?? $trip['from_lng'] ?? 0 );
            $km_to_lat   = floatval( $trip['dropoff_lat'] ?? $trip['to_lat'] ?? 0 );
            $km_to_lng   = floatval( $trip['dropoff_lng'] ?? $trip['to_lng'] ?? 0 );

            if ( $kymark_vehicle_uuid && $km_from_lat && $km_from_lng && $km_to_lat && $km_to_lng ) {
                $km_quote = ETB_Kymark::get_transfer_quote(
                    $km_from_lat,
                    $km_from_lng,
                    $km_to_lat,
                    $km_to_lng,
                    ETB_Kymark::parse_pickup_timestamp( $trip['date'] ?? '', $trip['time'] ?? '' )
                );
                if ( ! is_wp_error( $km_quote ) && ! empty( $km_quote['zone_found'] ) ) {
                    foreach ( $km_quote['vehicles'] as $km_v ) {
                        if ( ( $km_v['kymark_vehicle_id'] ?? '' ) === $kymark_vehicle_uuid && floatval( $km_v['price'] ?? 0 ) > 0 ) {
                            return (float) round( floatval( $km_v['price'] ), 2 );
                        }
                    }
                }
            }
            return 0.0;
        }

        $from_lat = floatval( $trip['pickup_lat'] ?? $trip['from_lat'] ?? 0 );
        $from_lng = floatval( $trip['pickup_lng'] ?? $trip['from_lng'] ?? 0 );
        $to_lat   = floatval( $trip['dropoff_lat'] ?? $trip['to_lat'] ?? 0 );
        $to_lng   = floatval( $trip['dropoff_lng'] ?? $trip['to_lng'] ?? 0 );
        $class_id = trim( (string) get_post_meta( $vehicle_id, '_etb_limo_class_id', true ) );

        if ( $class_id && $from_lat && $from_lng && $to_lat && $to_lng ) {
            $matrix = $this->get_limo_pricing_matrix( $from_lat, $from_lng, $to_lat, $to_lng );

            if ( ! is_wp_error( $matrix ) ) {
                foreach ( $matrix as $item ) {
                    $item_class = isset( $item['vehicle_class']['id'] ) ? trim( (string) $item['vehicle_class']['id'] ) : '';
                    $item_price = isset( $item['prices'][0]['price'] ) ? floatval( $item['prices'][0]['price'] ) : 0.0;

                    if ( '' !== $item_class && 0 === strcasecmp( $item_class, $class_id ) && $item_price > 0 ) {
                        return (float) round( $item_price, 2 );
                    }
                }
            }
        }

        // Repli : tarif forfaitaire de base du véhicule (transfert simple).
        // SÉCURITÉ : les coordonnées viennent du navigateur. Si un dispatcher fournit les prix (LimoExpress/Kymark),
        // l'absence de coordonnées ou de tarif vérifiable ne doit jamais se traduire par un forfait de base :
        // le trajet bascule en devis. Le repli reste actif en mode autonome ('none'). Ajustable via filtre.
        $fallback_allowed = ( 'none' === ( $dispatcher_settings['active_dispatcher'] ?? 'none' ) );
        $fallback_allowed = (bool) apply_filters( 'etb_allow_base_price_fallback', $fallback_allowed, $vehicle_id, $trip );
        if ( ! $fallback_allowed ) {
            return 0.0;
        }
        $base_price = floatval( get_post_meta( $vehicle_id, '_etb_base_price', true ) );
        return $base_price > 0 ? (float) round( $base_price, 2 ) : 0.0;
    }

    /**
     * Aligne le prix de référence WordPress sur la course LimoExpress.
     * Appelé uniquement dans un contexte POST (création de PaymentIntent),
     * jamais pendant le rendu d'une page.
     */
    private function sync_limo_reference_price( $booking_id ) {
        $settings = get_option( 'etb_general_settings', array() );
        if ( 'limoexpress' !== ( $settings['active_dispatcher'] ?? 'none' ) || ! class_exists( 'ETB_LimoExpress' ) ) {
            return;
        }

        $limo_id   = get_post_meta( $booking_id, '_etb_limo_booking_id', true );
        $limo_uuid = get_post_meta( $booking_id, '_etb_limo_uuid', true );
        $search_id = ! empty( $limo_uuid ) ? $limo_uuid : $limo_id;

        if ( empty( $search_id ) ) {
            return;
        }

        $details = ETB_LimoExpress::get_booking_details( $search_id, $booking_id );
        if ( ! is_array( $details ) || ! isset( $details['price'] ) ) {
            return;
        }

        $live_price = floatval( $details['price'] );
        if ( $live_price <= 0 ) {
            return;
        }

        $child_seats = floatval( get_post_meta( $booking_id, '_etb_child_seat_fee', true ) );
        update_post_meta( $booking_id, '_etb_base_price', $live_price );
        update_post_meta( $booking_id, '_etb_total_price', $live_price + $child_seats );

        if ( ! empty( $details['uuid'] ) ) {
            update_post_meta( $booking_id, '_etb_limo_uuid', sanitize_text_field( $details['uuid'] ) );
        }
    }

    public function handle_create_quote() {
        $this->verify_booking_nonce_json();

        // 1. Rate Limiting Anti-Abus (Max 20 devis / 10 minutes par IP)
        if ( ! ETB_Security::check_rate_limit( 'create_quote', 20, 600 ) ) {
            wp_send_json_error(
                array(
                    'code'    => 'rate_limited',
                    'message' => 'Too many requests. Please wait a moment.',
                ),
                429
            );
        }

        // 2. Traitement du panier multi-trajets si présent
        $raw_trips = ! empty( $_POST['trips'] ) ? json_decode( wp_unslash( $_POST['trips'] ), true ) : null;
        if ( is_array( $raw_trips ) ) {
            // Plafond : chaque trajet peut déclencher un appel API de tarification (amplification sinon)
            $raw_trips = array_slice( array_values( $raw_trips ), 0, max( 1, (int) apply_filters( 'etb_max_cart_trips', 10 ) ) );
        }
        $sanitized_trips         = array();
        $has_quote_in_cart       = false;
        $has_upon_request_in_cart = false;
        $total_cart_price        = 0.0;

        if ( is_array( $raw_trips ) && count( $raw_trips ) > 0 ) {
            foreach ( $raw_trips as $index => $t ) {
                if ( ! is_array( $t ) ) {
                    continue;
                }

                $t_mode       = in_array( ( $t['mode'] ?? 'transfer' ), array( 'transfer', 'hourly' ), true ) ? $t['mode'] : 'transfer';
                $t_pickup     = sanitize_text_field( $t['pickup'] ?? '' );
                $t_dropoff    = sanitize_text_field( $t['dropoff'] ?? '' );
                $t_duration   = min( 240.0, max( 0.25, floatval( $t['duration'] ?? 4 ) ) );
                $t_date       = sanitize_text_field( $t['date'] ?? '' );
                $t_time       = sanitize_text_field( $t['time'] ?? '' );
                $t_vehicle_id = absint( $t['vehicle_id'] ?? 0 );
                $t_raw_price  = sanitize_text_field( $t['price'] ?? '0' );
                $t_is_upon_request = ! empty( $t['isUponRequest'] )
                    || ( function_exists( 'etb_is_vehicle_upon_request' ) && etb_is_vehicle_upon_request( $t_vehicle_id, $t_mode ) );

                if ( empty( $t_pickup ) || empty( $t_date ) || empty( $t_time ) ) {
                    continue;
                }
                if ( 'transfer' === $t_mode && empty( $t_dropoff ) ) {
                    continue;
                }
                if ( ! $t_vehicle_id || get_post_type( $t_vehicle_id ) !== 'tour_vehicle' ) {
                    continue;
                }

                // Vérification et recalcul serveur du prix (le prix client n'est JAMAIS retenu)
                $t_is_quote     = ( 'Custom Quote' === $t_raw_price || ! empty( $t['isQuote'] ) || floatval( $t_raw_price ) <= 0 );
                $t_locked_price = 0.0;

                if ( ! $t_is_quote ) {
                    if ( 'hourly' === $t_mode && class_exists( 'ETB_Pricing_Engine' ) ) {
                        $t_locked_price = (float) round( ETB_Pricing_Engine::calculate_vehicle_price( $t_vehicle_id, $t_duration ), 2 );
                    } else {
                        $t_locked_price = $this->resolve_server_transfer_price( $t_vehicle_id, $t );
                    }

                    if ( $t_locked_price <= 0 ) {
                        $t_is_quote = true;
                    }
                }

                if ( $t_is_quote ) {
                    $has_quote_in_cart = true;
                    $t_locked_price    = 0.0;
                } else {
                    $total_cart_price += $t_locked_price;
                }

                $v_label = class_exists( 'ETB_Vehicle_Labels' )
                    ? ETB_Vehicle_Labels::get_by_id( $t_vehicle_id )
                    : array( 'name' => get_the_title( $t_vehicle_id ), 'type' => '' );
                $v_title = $v_label['name'];
                $v_img   = get_the_post_thumbnail_url( $t_vehicle_id, 'full' ) ?: '';
                $v_pax   = absint( get_post_meta( $t_vehicle_id, '_etb_max_pax', true ) ?: 1 );
                $v_bag   = absint( get_post_meta( $t_vehicle_id, '_etb_max_baggage', true ) ?: 0 );

                if ( $t_is_upon_request ) {
                    $has_upon_request_in_cart = true;
                }

                $sanitized_trips[] = array(
                    'index'        => $index + 1,
                    'mode'         => $t_mode,
                    'pickup'       => $t_pickup,
                    'dropoff'      => ( 'hourly' === $t_mode ) ? sprintf( 'By the hour (%sh)', $t_duration ) : $t_dropoff,
                    'duration'     => $t_duration,
                    'date'         => $t_date,
                    'time'         => $t_time,
                    // Coordonnées GPS conservées pour pouvoir restaurer le devis
                    // sur la page de transfert (recalcul des prix sans re-géocodage).
                    'pickup_lat'   => sanitize_text_field( $t['pickup_lat'] ?? '' ),
                    'pickup_lng'   => sanitize_text_field( $t['pickup_lng'] ?? '' ),
                    'dropoff_lat'  => sanitize_text_field( $t['dropoff_lat'] ?? '' ),
                    'dropoff_lng'  => sanitize_text_field( $t['dropoff_lng'] ?? '' ),
                    'vehicle_id'   => $t_vehicle_id,
                    'vehicle_name' => $v_title,
                    'vehicle_img'  => $v_img,
                    'pax'          => $v_pax,
                    'bag'          => $v_bag,
                    'price'        => $t_is_quote ? 'Custom Quote' : $t_locked_price,
                    'is_quote'     => $t_is_quote,
                    'is_upon_request' => $t_is_upon_request,
                );
            }
        }

        // Si aucun panier valide n'a été décodé, on utilise le mode mono-trajet classique
        if ( empty( $sanitized_trips ) ) {
            $mode       = in_array( wp_unslash( $_POST['mode'] ?? 'transfer' ), array( 'transfer', 'hourly' ), true ) ? wp_unslash( $_POST['mode'] ) : 'transfer';
            $pickup     = sanitize_text_field( wp_unslash( $_POST['pickup'] ?? '' ) );
            $dropoff    = sanitize_text_field( wp_unslash( $_POST['dropoff'] ?? '' ) );
            $duration   = min( 240.0, max( 0.25, floatval( $_POST['duration'] ?? 4 ) ) );
            $date       = sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) );
            $time       = sanitize_text_field( wp_unslash( $_POST['time'] ?? '' ) );
            $vehicle_id = absint( $_POST['vehicle_id'] ?? 0 );
            $raw_price  = sanitize_text_field( wp_unslash( $_POST['price'] ?? '0' ) );

            if ( empty( $pickup ) ) {
                wp_send_json_error( array( 'message' => 'Pickup location is required.' ) );
            }
            if ( 'transfer' === $mode && empty( $dropoff ) ) {
                wp_send_json_error( array( 'message' => 'Drop-off location is required.' ) );
            }
            if ( empty( $date ) || empty( $time ) ) {
                wp_send_json_error( array( 'message' => 'Date and time are required.' ) );
            }
            if ( ! $vehicle_id || get_post_type( $vehicle_id ) !== 'tour_vehicle' ) {
                wp_send_json_error( array( 'message' => 'Invalid vehicle selected.' ) );
            }

            $is_quote_ride = ( 'Custom Quote' === $raw_price || floatval( $raw_price ) <= 0 );
            $locked_price  = 0.0;

            if ( ! $is_quote_ride ) {
                if ( 'hourly' === $mode && class_exists( 'ETB_Pricing_Engine' ) ) {
                    $locked_price = (float) round( ETB_Pricing_Engine::calculate_vehicle_price( $vehicle_id, $duration ), 2 );
                } else {
                    $locked_price = $this->resolve_server_transfer_price( $vehicle_id, array(
                        'pickup_lat'   => sanitize_text_field( wp_unslash( $_POST['pickup_lat'] ?? '' ) ),
                        'pickup_lng'   => sanitize_text_field( wp_unslash( $_POST['pickup_lng'] ?? '' ) ),
                        'dropoff_lat'  => sanitize_text_field( wp_unslash( $_POST['dropoff_lat'] ?? '' ) ),
                        'dropoff_lng'  => sanitize_text_field( wp_unslash( $_POST['dropoff_lng'] ?? '' ) ),
                        'date'         => $date,
                        'time'         => $time,
                    ) );
                }

                if ( $locked_price <= 0 ) {
                    $is_quote_ride = true;
                }
            }

            $vehicle_label = class_exists( 'ETB_Vehicle_Labels' )
                ? ETB_Vehicle_Labels::get_by_id( $vehicle_id )
                : array( 'name' => get_the_title( $vehicle_id ), 'type' => '' );
            $vehicle_name  = $vehicle_label['name'];
            $vehicle_img   = get_the_post_thumbnail_url( $vehicle_id, 'full' ) ?: '';
            $max_pax      = absint( get_post_meta( $vehicle_id, '_etb_max_pax', true ) ?: 1 );
            $max_bag      = absint( get_post_meta( $vehicle_id, '_etb_max_baggage', true ) ?: 0 );

            $sanitized_trips[] = array(
                'index'        => 1,
                'segments'     => array(
                    array(
                        'id'         => 'S1',
                        'sort_order' => 1,
                    ),
                ),
                'mode'         => $mode,
                'pickup'       => $pickup,
                'dropoff'      => ( 'hourly' === $mode ) ? sprintf( 'By the hour (%sh)', $duration ) : $dropoff,
                'duration'     => $duration,
                'date'         => $date,
                'time'         => $time,
                'pickup_lat'   => sanitize_text_field( wp_unslash( $_POST['pickup_lat'] ?? '' ) ),
                'pickup_lng'   => sanitize_text_field( wp_unslash( $_POST['pickup_lng'] ?? '' ) ),
                'dropoff_lat'  => sanitize_text_field( wp_unslash( $_POST['dropoff_lat'] ?? '' ) ),
                'dropoff_lng'  => sanitize_text_field( wp_unslash( $_POST['dropoff_lng'] ?? '' ) ),
                'vehicle_id'   => $vehicle_id,
                'vehicle_name' => $vehicle_name,
                'vehicle_img'  => $vehicle_img,
                'pax'          => $max_pax,
                'bag'          => $max_bag,
                'price'        => $is_quote_ride ? 'Custom Quote' : $locked_price,
                'is_quote'     => $is_quote_ride,
                'is_upon_request' => ! empty( $_POST['isUponRequest'] ) || ! empty( $_POST['etb_is_upon_request'] ) || ( function_exists( 'etb_is_vehicle_upon_request' ) && etb_is_vehicle_upon_request( $vehicle_id, $mode ) ),
            );

            $has_quote_in_cart        = $is_quote_ride;
            $has_upon_request_in_cart = ! empty( $sanitized_trips[0]['is_upon_request'] );
            $total_cart_price         = $locked_price;
        }

        // 3. Premier trajet comme référence socle (rétrocompatibilité garantie)
        $primary_trip = $sanitized_trips[0];
        $final_price  = $has_quote_in_cart ? 'Custom Quote' : (float) round( $total_cart_price, 2 );

                // 4. Génération du jeton aléatoire cryptographiquement sûr.
        // 16 octets (128 bits d'entropie) encodés en hexadécimal = 32 caractères.
        // Conforme OWASP pour les tokens anti-CSRF / anti-replay à usage unique.
        try {
            $token = 'q_' . bin2hex( random_bytes( 16 ) );
        } catch ( \Exception $e ) {
            // Fallback improbable si random_bytes indisponible (PHP < 7.0) :
            // on abandonne la génération (mieux vaut refuser que servir un token faible).
            wp_send_json_error( array( 'message' => 'Server entropy unavailable. Please retry.' ) );
            return;
        }

        // 5. Enregistrement du devis complet scellé dans la mémoire WordPress (Transient 30 minutes)
        $quote_data = array(
            'ref'           => $token,
            'is_multi_trip' => ( count( $sanitized_trips ) > 1 ),
            'trips_count'   => count( $sanitized_trips ),
            'trips'         => $sanitized_trips,
            // Clés directes de secours (compatibilité 100% avec l'ancien modèle)
            'mode'          => $primary_trip['mode'],
            'pickup'        => $primary_trip['pickup'],
            'dropoff'       => $primary_trip['dropoff'],
            'duration'      => $primary_trip['duration'],
            'date'          => $primary_trip['date'],
            'time'          => $primary_trip['time'],
            'pickup_lat'    => $primary_trip['pickup_lat'] ?? '',
            'pickup_lng'    => $primary_trip['pickup_lng'] ?? '',
            'dropoff_lat'   => $primary_trip['dropoff_lat'] ?? '',
            'dropoff_lng'   => $primary_trip['dropoff_lng'] ?? '',
            'vehicle_id'    => $primary_trip['vehicle_id'],
            'vehicle_name'  => $primary_trip['vehicle_name'],
            'vehicle_img'   => $primary_trip['vehicle_img'],
            'pax'           => $primary_trip['pax'],
            'bag'           => $primary_trip['bag'],
            'price'         => $final_price,
            // Note (Modif #8) : time() = vrai Unix timestamp UTC (audit interne uniquement).
            'created_at'    => time(),
            'is_upon_request' => $has_upon_request_in_cart,
        );

        set_transient( 'etb_quote_' . $token, $quote_data, 30 * MINUTE_IN_SECONDS );

        // 6. Construction de l'URL de redirection propre
        $gen_settings = get_option( 'etb_general_settings', array() );
        $checkout_url = ! empty( $gen_settings['checkout_page_url'] ) ? esc_url_raw( $gen_settings['checkout_page_url'] ) : home_url( '/checkout/' );
        $redirect_args = array( 'ref' => $token );

        // Contexte d'édition : si le client modifie une réservation existante, on transporte
        // edit_ref + edit_nonce jusqu'au checkout pour que la soumission finale mette à jour
        // la réservation au lieu d'en créer une nouvelle (pas de doublon).
        $req_edit_ref   = ! empty( $_POST['edit_ref'] ) ? sanitize_key( wp_unslash( $_POST['edit_ref'] ) ) : '';
        $req_edit_nonce = ! empty( $_POST['edit_nonce'] ) ? sanitize_key( wp_unslash( $_POST['edit_nonce'] ) ) : '';

        if ( ! empty( $req_edit_ref ) && ! empty( $req_edit_nonce ) ) {
            $edit_pay_data = get_transient( 'etb_pay_' . $req_edit_ref );
            if ( is_array( $edit_pay_data )
                 && ! empty( $edit_pay_data['edit_nonce'] )
                 && hash_equals( $edit_pay_data['edit_nonce'], $req_edit_nonce ) ) {
                $redirect_args['edit_ref']   = $req_edit_ref;
                $redirect_args['edit_nonce'] = $req_edit_nonce;
            }
        }

        $redirect_url = add_query_arg( $redirect_args, $checkout_url );

        wp_send_json_success( array(
            'ref'          => $token,
            'redirect_url' => $redirect_url,
        ) );
    }

    /**
     * Traitement AJAX : Initialisation du PaymentIntent Stripe (Modèle Blacklane avec capture différée)
     */
    public function handle_create_payment_intent() {
        check_ajax_referer( 'etb_booking_nonce', 'nonce' );

        // 1. Contrôle Anti-Abus (Max 10 tentatives / 10 minutes par IP)
        if ( ! ETB_Security::check_rate_limit( 'stripe_intent', 10, 600 ) ) {
            wp_send_json_error( array( 'message' => 'Too many payment attempts. Please wait a few minutes.' ) );
        }

        // 2. Vérification que Stripe est activé et configuré
        $settings = get_option( 'etb_general_settings', array() );
        $stripe_enabled = ! empty( $settings['stripe_enabled'] ) && '1' === $settings['stripe_enabled'];
        $secret_key     = ! empty( $settings['stripe_secret_key'] ) ? trim( $settings['stripe_secret_key'] ) : '';

        if ( ! $stripe_enabled || empty( $secret_key ) ) {
            wp_send_json_error( array( 'message' => 'Stripe payment gateway is not active.' ) );
        }

        if ( ! class_exists( 'ETB_Stripe' ) ) {
            require_once ETB_PATH . 'includes/class-etb-stripe.php';
        }

        // 3. Récupération et assainissement des données de transaction
        $name           = sanitize_text_field( $_POST['name'] ?? 'Customer' );
        $email          = sanitize_email( $_POST['email'] ?? '' );
        $phone          = sanitize_text_field( $_POST['phone'] ?? '' );
        $country        = sanitize_text_field( $_POST['country'] ?? 'FR' );
        $client_amount  = max( 0.0, floatval( $_POST['amount'] ?? 0.0 ) );
        $currency       = sanitize_text_field( $_POST['currency'] ?? 'eur' );
        $route_info     = sanitize_text_field( $_POST['route'] ?? 'Ride' );
        $car_name       = sanitize_text_field( $_POST['vehicle_name'] ?? 'Chauffeured Vehicle' );
        $booking_id     = absint( $_POST['booking_id'] ?? 0 );
        $tip_percentage = absint( $_POST['tip_percentage'] ?? 0 );
        $client_tip     = max( 0.0, floatval( $_POST['tip_amount'] ?? 0.0 ) );

        // SÉCURITÉ : le nonce AJAX est public et booking_id est un entier séquentiel. Seul le porteur du lien de
        // paiement (page validée par ?ref= ou signature) reçoit le jeton d'accès de la réservation.
        if ( ! ETB_Security::verify_booking_access_token( $booking_id, sanitize_text_field( wp_unslash( $_POST['access_token'] ?? '' ) ) ) ) {
            ETB_Logger::ajax_error( 'create_payment_intent', 'Jeton d\'accès réservation invalide', array( 'booking_id' => $booking_id ) );
            wp_send_json_error( array( 'message' => 'Your payment session is invalid or has expired. Please reopen your secure payment link.' ) );
        }

        // ──────────────────────────────────────────────────────────────────────
        // Sous-étape 1.2 : Calcul serveur du montant officiel (anti-fraude).
        // Le montant envoyé par le client ($client_amount) est désormais
        // considéré comme purement indicatif. Le montant réellement transmis à
        // Stripe est recalculé depuis les données en base (source de vérité),
        // en y ajoutant le pourboire volontaire du client.
        // ──────────────────────────────────────────────────────────────────────
        $amount = 0.0;

        if ( $booking_id > 0 && get_post_type( $booking_id ) === 'tour_booking' ) {

            // 0. Synchronisation LimoExpress avant verrouillage du montant officiel.
            $this->sync_limo_reference_price( $booking_id );

            // 1. Tarif de base (ou total de secours si base non ventilée)
            $db_base_price  = floatval( get_post_meta( $booking_id, '_etb_base_price', true ) );
            $db_total_price = floatval( get_post_meta( $booking_id, '_etb_total_price', true ) );
            $child_seat_fee = floatval( get_post_meta( $booking_id, '_etb_child_seat_fee', true ) );

            // Reproduction exacte de la logique de handle_settle_quote_payment()
            $expected_base = ( $db_base_price > 0 )
                ? ( $db_base_price + $child_seat_fee )
                : $db_total_price;

            if ( $expected_base <= 0 ) {
                wp_send_json_error( array(
                    'message' => 'Payment cannot be initialized: the booking amount is not set yet.',
                ) );
            }

            // 2. Validation stricte du pourboire (whitelist des pourcentages autorisés)
            $allowed_tip_percentages = array( 0, 10, 15, 20 );
            if ( ! in_array( $tip_percentage, $allowed_tip_percentages, true ) ) {
                $tip_percentage = 0;
            }

            // 3. Recalcul serveur du pourboire — on ne fait JAMAIS confiance au POST
            $server_tip_amount = ( $tip_percentage > 0 )
                ? (float) round( $db_base_price * ( $tip_percentage / 100 ), 2 )
                : 0.0;

            // 4. Montant officiel final
            $amount = (float) round( $expected_base + $server_tip_amount, 2 );

            // 5. Journalisation en cas d'écart significatif avec le client (> 1 centime)
            //    Utile pour détecter les tentatives de manipulation en production.
            if ( abs( $client_amount - $amount ) > 0.01 ) {
                ETB_Logger::info( sprintf(
                    '[ETB Security] PaymentIntent amount mismatch on booking #%d — client: %.2f, server: %.2f (tip: %d%%)',
                    $booking_id,
                    $client_amount,
                    $amount,
                    $tip_percentage
                ), 'payment' );
            }

        } elseif ( $booking_id > 0 ) {
            // booking_id fourni mais le post n'est pas un tour_booking → rejet
            wp_send_json_error( array( 'message' => 'Invalid booking reference.' ) );

        } else {
            // Le montant ne doit jamais provenir du client : booking_id obligatoire.
            wp_send_json_error( array( 'message' => 'Missing booking reference. Please reload the payment page.' ) );
        }

        // Validation finale
        if ( $amount <= 0 ) {
            wp_send_json_error( array( 'message' => 'Invalid payment amount.' ) );
        }

        if ( empty( $email ) || ! is_email( $email ) ) {
            wp_send_json_error( array( 'message' => 'A valid email address is required.' ) );
        }

        // 4. Création / réutilisation du client Stripe (dédoublonnage par email :
        //    un seul profil client, celui qui porte la carte enregistrée, pour que
        //    Kymark retrouve toujours la même fiche et la même carte).
        $customer_res = class_exists( 'ETB_Stripe' ) && method_exists( 'ETB_Stripe', 'find_or_create_customer' )
            ? ETB_Stripe::find_or_create_customer( $name, $email, $phone, $country )
            : ETB_Stripe::create_customer( $name, $email, $phone, $country );
        $customer_id  = '';
        if ( ! is_wp_error( $customer_res ) && ! empty( $customer_res['id'] ) ) {
            $customer_id = $customer_res['id'];
        }

        // 5. Méthode de prélèvement : 'manual' (Modèle Blacklane) ou 'automatic' (Débit direct)
        $capture_method = ( isset( $settings['stripe_capture_method'] ) && 'immediate' === $settings['stripe_capture_method'] ) ? 'automatic' : 'manual';

        // Métadonnées visibles dans votre Dashboard Stripe
        $metadata = array(
            'booking_id'    => (string) $booking_id,
            'customer_name' => $name,
            'customer_email'=> $email,
            'customer_phone'=> $phone,
            'vehicle'       => $car_name,
            'route'         => substr( $route_info, 0, 200 ),
            'source'        => ( ! empty( $settings['company_legal_name'] ) ? $settings['company_legal_name'] : 'Checkout' ) . ' - Checkout Funnel',
        );

        // 6. Création du PaymentIntent officiel auprès de Stripe
        //    $save_card = true : la carte est vaultée sur le customer (off_session)
        //    pour permettre une surcharge post-course depuis Kymark / le plugin.
        $intent_res = ETB_Stripe::create_payment_intent( $amount, $currency, $customer_id, $metadata, $capture_method, true );

        if ( is_wp_error( $intent_res ) ) {
            wp_send_json_error( array( 'message' => $intent_res->get_error_message() ) );
        }

        if ( empty( $intent_res['client_secret'] ) ) {
            wp_send_json_error( array( 'message' => 'Could not initialize payment with Stripe.' ) );
        }

        // 7. Transmission du client_secret au navigateur pour sécurisation 3D Secure
               wp_send_json_success( array(
            'client_secret'     => $intent_res['client_secret'],
            'payment_intent_id' => $intent_res['id'],
            'capture_method'    => $capture_method,
            // Diagnostics : montant recalculé côté serveur (identique à celui
            // transmis à Stripe). Visible par le client, mais déjà connu de lui
            // via l'interface Stripe.js. Utilisé principalement pour les tests.
            'computed_amount'   => $amount,
            'booking_id'        => $booking_id,
        ) );
    }

    /**
     * Traitement AJAX : Règlement d'un devis sur la page de paiement dédiée ([etb_payment])
     * Met à jour la commande WordPress et appelle l'API LimoExpress pour passer la course en PAID
     */
    /**
     * Traitement AJAX : Règlement d'un devis sur la page de paiement dédiée ([etb_payment])
     * Met à jour la commande WordPress et appelle l'API LimoExpress pour passer la course en PAID
     */
    public function handle_settle_quote_payment() {
        check_ajax_referer( 'etb_booking_nonce', 'nonce' );

        // 1. Anti-Abus Rate Limiting (Max 15 règlements / 10 minutes par IP)
        if ( ! ETB_Security::check_rate_limit( 'settle_payment', 15, 600 ) ) {
            wp_send_json_error( array( 'message' => 'Trop de tentatives de règlement. Veuillez patienter quelques minutes.' ) );
        }

        $booking_id     = absint( $_POST['booking_id'] ?? 0 );
        $intent_id      = sanitize_text_field( $_POST['payment_intent_id'] ?? '' );
        $card_last4     = sanitize_text_field( $_POST['card_last4'] ?? '4242' );
        $card_brand     = sanitize_text_field( $_POST['card_brand'] ?? 'card' );
        $card_exp       = sanitize_text_field( $_POST['card_exp'] ?? '' );
        $tip_amount     = max( 0.0, floatval( $_POST['tip_amount'] ?? 0.0 ) );
        $tip_percentage = max( 0, absint( $_POST['tip_percentage'] ?? 0 ) );

        if ( ! $booking_id || get_post_type( $booking_id ) !== 'tour_booking' ) {
            wp_send_json_error( array( 'message' => 'Dossier de réservation introuvable.' ) );
        }

        // SÉCURITÉ : même contrôle d'accès que la création du PaymentIntent
        if ( ! ETB_Security::verify_booking_access_token( $booking_id, sanitize_text_field( wp_unslash( $_POST['access_token'] ?? '' ) ) ) ) {
            ETB_Logger::ajax_error( 'settle_quote_payment', 'Jeton d\'accès réservation invalide', array( 'booking_id' => $booking_id ) );
            wp_send_json_error( array( 'message' => 'Votre session de paiement est invalide ou a expiré. Veuillez rouvrir votre lien de paiement sécurisé.' ) );
        }

        // 2. Anti-Rejeu : vérifier que la course n'est pas DÉJÀ confirmée / payée
        $current_status = get_post_meta( $booking_id, '_etb_status', true );
        $existing_intent = get_post_meta( $booking_id, '_etb_stripe_payment_intent_id', true );
        if ( 'confirmed' === $current_status && ! empty( $existing_intent ) && $existing_intent !== $intent_id ) {
            wp_send_json_error( array( 'message' => 'Cette réservation a déjà été réglée et confirmée.' ) );
        }

        // 3. Calcul serveur strict du montant dû (Tarif de base + Sièges enfants + Pourboire)
        $db_base_price   = floatval( get_post_meta( $booking_id, '_etb_base_price', true ) );
        $child_seat_fee  = floatval( get_post_meta( $booking_id, '_etb_child_seat_fee', true ) );
        $db_total_price  = floatval( get_post_meta( $booking_id, '_etb_total_price', true ) );

        // Si le tarif de base n'est pas encore ventilé, on utilise le total de référence enregistré
        $expected_base = ( $db_base_price > 0 ) ? ( $db_base_price + $child_seat_fee ) : $db_total_price;

        if ( $expected_base <= 0 ) {
            wp_send_json_error( array( 'message' => 'Le montant de cette réservation n\'a pas encore été fixé par le régulateur.' ) );
        }

        // Le montant total officiel = tarif base garanti en base + pourboire validé
        $official_grand_total = (float) round( $expected_base + $tip_amount, 2 );
        // 4. Définition des réglages généraux et devise
        $gen_settings   = get_option( 'etb_general_settings', array() );
        $stripe_enabled = ! empty( $gen_settings['stripe_enabled'] ) && '1' === $gen_settings['stripe_enabled'];
        $stripe_mode    = ( isset( $gen_settings['stripe_mode'] ) && 'live' === $gen_settings['stripe_mode'] ) ? 'live' : 'test';

        // SÉCURITÉ : ce point d'entrée ne sert qu'à régler via Stripe. Sans Stripe actif, toute la vérification du
        // paiement était sautée et la réservation passait « payée/confirmée » sur simple appel public.
        if ( ! $stripe_enabled ) {
            wp_send_json_error( array( 'message' => 'Online payment is not enabled.' ) );
        }
        $currency_sym   = ! empty( $gen_settings['currency'] ) ? sanitize_text_field( $gen_settings['currency'] ) : '€';

        // ─────────────────────────────────────────────────────────────────
        // #14 : Recalcul de l'urgence à la confirmation finale.
        // Le flag _etb_is_urgent peut avoir été défini à la création (ex: J+7),
        // alors que le pickup est maintenant imminent (< 24h). On le met à jour
        // pour refléter la réalité au moment du paiement et garantir l'intégrité
        // des données (meta box admin, rapports, futurs traitements automatisés).
        // ─────────────────────────────────────────────────────────────────
        $booking_date_recalc = get_post_meta( $booking_id, '_etb_booking_date', true );
        $booking_time_recalc = get_post_meta( $booking_id, '_etb_booking_time', true ) ?: '09:00';
        $is_urgent_now       = function_exists( 'etb_is_pickup_urgent' )
            ? etb_is_pickup_urgent( $booking_date_recalc, $booking_time_recalc )
            : false;

        $old_urgent_flag = (string) get_post_meta( $booking_id, '_etb_is_urgent', true );
        $new_urgent_flag = $is_urgent_now ? '1' : '0';

        // Mise à jour du flag d'urgence si nécessaire
        if ( $new_urgent_flag !== $old_urgent_flag ) {
            update_post_meta( $booking_id, '_etb_is_urgent', $new_urgent_flag );
            ETB_Logger::info( sprintf( 'Flag d\'urgence mis à jour pour la réservation #%d: %s → %s', $booking_id, $old_urgent_flag, $new_urgent_flag ), 'payment' );
        }

        // 5. Contrôle d'intégrité Stripe serveur
        $amount        = 0.0;
        $intent_status = '';

        if ( $stripe_enabled ) {
            if ( empty( $intent_id ) ) {
                wp_send_json_error( array( 'message' => 'Identifiant de transaction Stripe manquant.' ) );
            }

            // Anti-Rejeu de transaction : vérifier que cet intent Stripe n'est pas utilisé sur un autre dossier
            $replay_check = get_posts( array(
                'post_type'      => 'tour_booking',
                'meta_key'       => '_etb_stripe_payment_intent_id',
                'meta_value'     => $intent_id,
                'exclude'        => array( $booking_id ),
                'fields'         => 'ids',
                'posts_per_page' => 1,
            ) );

            if ( ! empty( $replay_check ) ) {
                ETB_Logger::ajax_error( 'settle_quote_payment', 'Transaction Stripe déjà utilisée sur un autre dossier', array( 'booking_id' => $booking_id, 'intent_id' => $intent_id ) );
                wp_send_json_error( array( 'message' => 'Sécurité : cette transaction Stripe a déjà été utilisée sur un autre dossier.' ) );
            }

            if ( ! class_exists( 'ETB_Stripe' ) ) {
                require_once ETB_PATH . 'includes/class-etb-stripe.php';
            }

            $intent_check = ETB_Stripe::retrieve_payment_intent( $intent_id );

            if ( is_wp_error( $intent_check ) ) {
                wp_send_json_error( array( 'message' => 'Échec de vérification bancaire : ' . $intent_check->get_error_message() ) );
            }

            $valid_statuses = array( 'succeeded', 'requires_capture' );
            $intent_status  = $intent_check['status'] ?? '';

            if ( ! in_array( $intent_status, $valid_statuses, true ) ) {
                wp_send_json_error( array( 'message' => 'La transaction Stripe n\'est pas autorisée (Statut : ' . esc_html( $intent_status ) . ').' ) );
            }

            // L'intention doit appartenir à ce dossier (protection anti-rejeu inter-dossiers)
            $intent_booking_id = absint( $intent_check['metadata']['booking_id'] ?? 0 );
            if ( $intent_booking_id && $intent_booking_id !== $booking_id ) {
                update_post_meta( $booking_id, '_etb_security_alert', 'intent_booking_mismatch' );
                ETB_Logger::ajax_error( 'settle_quote_payment', 'PaymentIntent lié à un autre dossier', array(
                    'booking_id'        => $booking_id,
                    'intent_booking_id' => $intent_booking_id,
                    'intent_id'         => $intent_id,
                ) );
                wp_send_json_error( array( 'message' => 'Sécurité : cette transaction Stripe appartient à un autre dossier.' ) );
            }

            // Comparaison obligatoire : le prélèvement Stripe réel vs le montant officiel serveur (et non $_POST['amount'] !)
            $stripe_cents = (int) ( $intent_check['amount'] ?? 0 );

            // ─────────────────────────────────────────────────────────────────
            // Sous-étape 1.3 : Vérification croisée du montant encaissé.
            // On compare le montant réellement débité par Stripe avec le montant
            // officiel recalculé en base (transport + sièges + pourboire validé).
            // Toute différence > 1 centime bloque la confirmation de la mission
            // et lève une alerte de sécurité pour investigation manuelle.
            // ─────────────────────────────────────────────────────────────────
            if ( $stripe_cents > 0 ) {
                $stripe_amount_decimal = (float) ( $stripe_cents / 100 );
                $amount_delta          = abs( $stripe_amount_decimal - $official_grand_total );

                // Tolérance = 1 centime (absorbe les arrondis flottants PHP/Stripe)
                if ( $amount_delta > 0.01 ) {

                    // 1. Marquage pour investigation manuelle
                    update_post_meta( $booking_id, '_etb_security_alert', 'amount_mismatch' );
                    update_post_meta( $booking_id, '_etb_security_alert_at', current_time( 'mysql' ) );
                    update_post_meta( $booking_id, '_etb_security_alert_details', sprintf(
                        'Stripe encaissé : %s %s | Attendu serveur : %s %s | Écart : %s %s',
                        number_format_i18n( $stripe_amount_decimal, 2 ),
                        $currency_sym,
                        number_format_i18n( $official_grand_total, 2 ),
                        $currency_sym,
                        number_format_i18n( $amount_delta, 2 ),
                        $currency_sym
                    ) );

                    // 2. Journalisation serveur (détection de patterns de fraude)
                    ETB_Logger::error( sprintf(
                        '[ETB Security] Settlement amount mismatch on booking #%d — stripe: %.2f, expected: %.2f, delta: %.2f',
                        $booking_id,
                        $stripe_amount_decimal,
                        $official_grand_total,
                        $amount_delta
                    ), 'payment' );

                    // 3. Rejet — la mission n'est PAS confirmée dans WordPress ni dispatchée
                    wp_send_json_error( array(
                        'message' => 'Payment verification failed. The charged amount does not match the booking. Please contact support with your booking reference.',
                    ) );
                }

                // Cohérence confirmée : on synchronise sur le montant réel Stripe
                $amount = $stripe_amount_decimal;
            }

            // Récupération des détails de carte depuis l'objet Stripe
            $charge_obj = $intent_check['charges']['data'][0] ?? $intent_check['latest_charge'] ?? null;
            if ( is_array( $charge_obj ) && ! empty( $charge_obj['payment_method_details']['card'] ) ) {
                $stripe_card = $charge_obj['payment_method_details']['card'];
                $card_last4  = ! empty( $stripe_card['last4'] ) ? sanitize_text_field( $stripe_card['last4'] ) : $card_last4;
                $card_brand  = ! empty( $stripe_card['brand'] ) ? sanitize_text_field( $stripe_card['brand'] ) : $card_brand;
                if ( ! empty( $stripe_card['exp_month'] ) && ! empty( $stripe_card['exp_year'] ) ) {
                    $card_exp = sprintf( '%02d/%02d', $stripe_card['exp_month'], substr( (string) $stripe_card['exp_year'], -2 ) );
                }
            }

            // Vault de carte : customer Stripe + méthode de paiement réutilisable
            // (setup_future_usage = off_session) pour une éventuelle surcharge post-course.
            if ( is_array( $intent_check ) ) {
                $stripe_customer_vault = ! empty( $intent_check['customer'] ) ? sanitize_text_field( (string) $intent_check['customer'] ) : '';
                $stripe_pm_vault       = ! empty( $intent_check['payment_method'] ) ? sanitize_text_field( (string) $intent_check['payment_method'] ) : '';
                if ( ! empty( $stripe_customer_vault ) ) {
                    update_post_meta( $booking_id, '_etb_stripe_customer_id', $stripe_customer_vault );
                }
                if ( ! empty( $stripe_pm_vault ) ) {
                    update_post_meta( $booking_id, '_etb_stripe_pm_id', $stripe_pm_vault );
                }

                // Rattachement explicite + carte par défaut du profil client.
                // Indispensable pour que Kymark (Stored Cards) considère la carte
                // comme enregistrée, même si Stripe l'a déjà attachée via
                // setup_future_usage.
                if ( ! empty( $stripe_customer_vault ) && ! empty( $stripe_pm_vault ) && class_exists( 'ETB_Stripe' ) ) {
                    $vault_ok = ETB_Stripe::register_saved_card( $stripe_customer_vault, $stripe_pm_vault );
                    update_post_meta( $booking_id, '_etb_stripe_card_saved', $vault_ok ? '1' : '0' );
                }
            }
        }

        // Si le montant final est toujours 0, on récupère le montant de référence enregistré en base
        if ( $amount <= 0 ) {
            $amount = floatval( get_post_meta( $booking_id, '_etb_total_price', true ) );
        }

        // Capture effective des pré-autorisations (mode "manual"), sinon les fonds sont relâchés à l'expiration.
        if ( $stripe_enabled && 'requires_capture' === $intent_status && $amount > 0 ) {
            $capture_res = ETB_Stripe::capture_payment_intent( $intent_id, $amount );
            if ( is_wp_error( $capture_res ) ) {
                ETB_Logger::error( sprintf( 'Échec de capture Stripe pour le dossier #%d : %s', $booking_id, $capture_res->get_error_message() ), 'payment' );
                wp_send_json_error( array( 'message' => 'Le paiement a été autorisé mais la capture a échoué. Veuillez contacter le support.' ) );
            }
            ETB_Logger::info( sprintf( 'Capture Stripe confirmée pour le dossier #%d (%.2f)', $booking_id, $amount ), 'payment' );
        }

        $stripe_url = ! empty( $intent_id )
            ? ( 'live' === $stripe_mode 
                ? 'https://dashboard.stripe.com/payments/' . $intent_id 
                : 'https://dashboard.stripe.com/test/payments/' . $intent_id )
            : '';

        // 3. Mise à jour de la réservation WordPress
        update_post_meta( $booking_id, '_etb_status', 'confirmed' );
        update_post_meta( $booking_id, '_etb_total_price', (float) round( $amount, 2 ) );
        update_post_meta( $booking_id, '_etb_tip_amount', (float) round( $tip_amount, 2 ) );
        update_post_meta( $booking_id, '_etb_tip_percentage', $tip_percentage );
        update_post_meta( $booking_id, '_etb_stripe_payment_intent_id', $intent_id );
        update_post_meta( $booking_id, '_etb_paid_at', current_time( 'mysql' ) );

        // Confirmation en cascade de tous les sous-trajets (si panier multi-trajets)
        $child_booking_ids = get_post_meta( $booking_id, '_etb_child_booking_ids', true );
        if ( ! empty( $child_booking_ids ) && is_array( $child_booking_ids ) ) {
            foreach ( $child_booking_ids as $child_id ) {
                update_post_meta( $child_id, '_etb_status', 'confirmed' );
                update_post_meta( $child_id, '_etb_stripe_payment_intent_id', $intent_id );
                update_post_meta( $child_id, '_etb_paid_at', current_time( 'mysql' ) );
            }
        }

        $payment_log = array(
            'amount'         => (float) round( $amount, 2 ),
            'method'         => 'card',
            'last_4_digits'  => substr( $card_last4, -4 ),
            'brand'          => strtolower( $card_brand ),
            'expire_date'    => $card_exp,
            'receipt_number' => $intent_id,
            'remark'         => $stripe_url,
            'paid_at'        => current_time( 'mysql' ),
        );
        update_post_meta( $booking_id, '_etb_payment_logs', array( $payment_log ) );

        // 4. Construction du tampon de paiement et nettoyage de l'ancienne note
        $paid_date_formatted = wp_date( 'd M Y \a\t H:i' );
        $tip_stamp_line      = ( $tip_amount > 0 ) ? sprintf( "💸 Driver tip included: %s %s (%d%%)\n", number_format_i18n( $tip_amount, 2 ), $currency_sym, $tip_percentage ) : "";

        $paid_stamp = "\n═ ✅ ONLINE PAYMENT COLLECTED ═\n"
            . "💳 Amount Paid: " . number_format_i18n( $amount, 2 ) . " " . $currency_sym . "\n"
            . $tip_stamp_line
            . "💳 Method: " . ucfirst( $card_brand ) . " •••• " . substr( $card_last4, -4 ) . "\n"
            . "📅 Paid on: " . $paid_date_formatted . "\n";
        if ( ! empty( $stripe_url ) ) {
            $paid_stamp .= "🔗 DIRECT STRIPE LINK:\n" . $stripe_url . "\n";
        }
        $paid_stamp .= "═══════════════════════════════\n\n";

        // Nettoyage et uniformisation de la note avec la référence officielle du dispatcher
        $paid_limo_id = get_post_meta( $booking_id, '_etb_limo_booking_id', true );
        $kymark_paid_ref = ( class_exists( 'ETB_Kymark' ) ) ? ETB_Kymark::get_display_ref( $booking_id ) : '';
        $final_ref    = ! empty( $kymark_paid_ref ) ? ( '#' . $kymark_paid_ref )
                        : ( ( ! empty( $paid_limo_id ) && 'OK' !== $paid_limo_id ) ? ( '#' . $paid_limo_id ) : ( '#' . $booking_id ) );

        $raw_note   = get_post_meta( $booking_id, '_etb_note', true );
        $clean_note = preg_replace( '/[=═]{1,}\s*[⏳🚨✅].*?[=═]{1,}.*?[=═]{5,}[\r\n\s]*/us', '', (string) $raw_note );
        $clean_note = preg_replace( '/[\r\n]*💸\s*(POURBOIRE CHAUFFEUR INCLUS|Driver tip included)\s*:.*?(?=\r|\n|$)/ui', '', $clean_note );
        // Remplacement de l'ancien DOSSIER #425 par MISSION #205/2026
        //$clean_note = str_replace( sprintf( 'Booking #%d', $booking_id ), sprintf( 'MISSION %s', $final_ref ), (string) $clean_note );
        $clean_note = trim( $clean_note );

        $final_dispatcher_note = $paid_stamp . $clean_note;
        update_post_meta( $booking_id, '_etb_note', $final_dispatcher_note );

       // 5. Résolution de l'identifiant UUID officiel LimoExpress
        $limo_uuid  = get_post_meta( $booking_id, '_etb_limo_uuid', true );
        $limo_id    = get_post_meta( $booking_id, '_etb_limo_booking_id', true );
        $limo_token = $gen_settings['limo_api_token'] ?? '';
        $limo_synced = false;

        // Si l'UUID n'est pas encore stocké localement, on le retrouve via le numéro
        if ( empty( $limo_uuid ) && ! empty( $limo_id ) && class_exists( 'ETB_LimoExpress' ) ) {
            $limo_info = ETB_LimoExpress::get_booking_details( $limo_id, $booking_id );
            if ( ! empty( $limo_info['uuid'] ) ) {
                $limo_uuid = $limo_info['uuid'];
                update_post_meta( $booking_id, '_etb_limo_uuid', $limo_uuid );
            }
        }

        $target_uuid = ! empty( $limo_uuid ) ? $limo_uuid : $limo_id;

        // 6. Mise à jour officielle de la course dans LimoExpress (POST /api/integration/bookings)
        $active_dispatcher = $gen_settings['active_dispatcher'] ?? 'none';
        if ( 'limoexpress' === $active_dispatcher && ! empty( $limo_token ) && ! empty( $target_uuid ) ) {
            $headers = array(
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
                'Authorization' => 'Bearer ' . $limo_token,
            );

            $pickup_addr  = get_post_meta( $booking_id, '_etb_pickup_address', true ) ?: 'Pickup Location';
            $dropoff_addr = get_post_meta( $booking_id, '_etb_dropoff_info', true ) ?: $pickup_addr;
            $booking_dt   = get_post_meta( $booking_id, '_etb_booking_date', true );
            $booking_tm   = get_post_meta( $booking_id, '_etb_booking_time', true ) ?: '09:00';
            $pickup_iso   = sprintf( '%s %s:00', $booking_dt, substr( $booking_tm, 0, 5 ) );

            // Type de réservation (Standard vs Hourly) - Détection stricte par le label
            $type_id = $gen_settings['limo_booking_type_id'] ?? '';
            $dropoff_info = get_post_meta( $booking_id, '_etb_dropoff_info', true ) ?: '';
            if ( strpos( $dropoff_info, 'By the hour' ) !== false && ! empty( $gen_settings['limo_hourly_type_id'] ) ) {
                $type_id = $gen_settings['limo_hourly_type_id'];
            }
            if ( empty( $type_id ) && class_exists( 'ETB_LimoExpress' ) ) {
                $available_types = ETB_LimoExpress::get_booking_types();
                if ( ! empty( $available_types[0]['id'] ) ) {
                    $type_id = (string) $available_types[0]['id'];
                }
            }

            // Récupération des suppléments enregistrés
            $child_seat_fee = floatval( get_post_meta( $booking_id, '_etb_child_seat_fee', true ) );
            $stored_base    = floatval( get_post_meta( $booking_id, '_etb_base_price', true ) );

                        // 💡 NOUVEAU : Détail séparé des sièges pour LimoExpress
            $baby_seat_count    = absint( get_post_meta( $booking_id, '_etb_baby_seat_count', true ) );
            $booster_seat_count = absint( get_post_meta( $booking_id, '_etb_booster_seat_count', true ) );
            
            // Règle métier : 1er baby gratuit, 2 premiers boosters gratuits
            $paid_baby    = max( 0, $baby_seat_count - 1 );
            $paid_booster = max( 0, $booster_seat_count - 2 );

            // Construction de la liste des extra_fees
            $extra_fees       = array();
            $total_extra_fees = 0.0;

            // 💡 On envoie une seule ligne avec le montant total (Baby + Booster)
            if ( $child_seat_fee > 0 ) {
                $extra_fees[] = array(
                    'category' => 'child_seat_fee',
                    'value'    => (float) round( $child_seat_fee, 2 ),
                    'amount'   => (float) round( $child_seat_fee, 2 ),
                    'active'   => true,
                );
                $total_extra_fees += $child_seat_fee;
            }

            // Ligne Pourboire
            if ( $tip_amount > 0 ) {
                $clean_tip    = (float) round( $tip_amount, 2 );
                $extra_fees[] = array(
                    'category' => 'gratuity_amount',
                    'value'    => $clean_tip,
                    'amount'   => $clean_tip,
                    'active'   => true,
                );
                $total_extra_fees += $clean_tip;
            }

            // Calcul du tarif transport pur (hors sièges et hors pourboire)
            if ( $stored_base > 0 ) {
                $net_ride_price = $stored_base;
            } else {
                $net_ride_price = max( 0.0, $amount - $total_extra_fees );
            }

            // Moyen de paiement Carte dans LimoExpress
            $card_method_id = get_transient( 'etb_limo_card_method_id' );
            if ( false === $card_method_id ) {
                $pm_res = wp_remote_get( 'https://api.limoexpress.me/api/integration/payment-methods', array(
                    'headers' => array(
                        'Accept'        => 'application/json',
                        'Authorization' => 'Bearer ' . $limo_token,
                    ),
                    'timeout' => 10,
                ) );
                if ( ! is_wp_error( $pm_res ) && 200 === wp_remote_retrieve_response_code( $pm_res ) ) {
                    $pm_data = json_decode( wp_remote_retrieve_body( $pm_res ), true );
                    if ( ! empty( $pm_data['data'] ) && is_array( $pm_data['data'] ) ) {
                        foreach ( $pm_data['data'] as $method ) {
                            $m_name = strtolower( $method['name'] ?? '' );
                            if ( strpos( $m_name, 'card' ) !== false || strpos( $m_name, 'carte' ) !== false || strpos( $m_name, 'stripe' ) !== false || strpos( $m_name, 'online' ) !== false ) {
                                $card_method_id = (string) $method['id'];
                                set_transient( 'etb_limo_card_method_id', $card_method_id, 12 * HOUR_IN_SECONDS );
                                break;
                            }
                        }
                    }
                }
            }

            // Classe de véhicule LimoExpress
            $vehicle_class_id = '';
            $booked_vehicles  = get_post_meta( $booking_id, '_etb_vehicles', true );
            if ( ! empty( $booked_vehicles ) && is_array( $booked_vehicles ) ) {
                foreach ( $booked_vehicles as $v_id => $qty ) {
                    if ( $qty > 0 ) {
                        $v_class = get_post_meta( $v_id, '_etb_limo_class_id', true );
                        if ( ! empty( $v_class ) ) {
                            $vehicle_class_id = trim( $v_class );
                            break;
                        }
                    }
                }
            }

            // Devise Euro UUID LimoExpress
            $currency_uuid = '3cf48cef-5da3-4fa9-bc05-66b96350ecec';

            // Résolution dynamique du statut "Started" (Zéro-Hardcode avec fallback)
            $started_status_id = 'f2beb67e-8f8b-4248-8083-3bc72ee23ea6';
            if ( class_exists( 'ETB_LimoExpress' ) ) {
                $available_statuses = ETB_LimoExpress::get_booking_statuses();
                if ( ! empty( $available_statuses ) && is_array( $available_statuses ) ) {
                    foreach ( $available_statuses as $st ) {
                        $st_name = strtolower( $st['name'] ?? '' );
                        if ( strpos( $st_name, 'start' ) !== false || strpos( $st_name, 'démarr' ) !== false || strpos( $st_name, 'demarr' ) !== false ) {
                            $started_status_id = (string) $st['id'];
                            break;
                        }
                    }
                }
            }

            $update_payload = array(
                'id'                 => (string) $target_uuid,
                'booking_type_id'    => (string) $type_id,
                'booking_status_id'  => (string) $started_status_id,
                'from_location'      => array( 'name' => $pickup_addr ),
                'to_location'        => array( 'name' => $dropoff_addr ),
                'pickup_time'        => $pickup_iso,
                'price'              => (float) round( $net_ride_price, 2 ),
                'price_type'         => 'NET',
                'currency_id'        => $currency_uuid,
                'note'               => $final_dispatcher_note,
                'paid'               => true,
                'confirmed'          => true,
                'extra_fees'         => $extra_fees,
                'driving_extra_fees' => $extra_fees,
            );

            if ( ! empty( $vehicle_class_id ) ) {
                $update_payload['vehicle_class_id'] = $vehicle_class_id;
            }
            if ( ! empty( $card_method_id ) ) {
                $update_payload['payment_method_id'] = (string) $card_method_id;
            }

            // ÉTAPE 1 : Mise à jour des données (POST /api/integration/bookings)
            $update_res = wp_remote_post( 'https://api.limoexpress.me/api/integration/bookings', array(
                'headers' => $headers,
                'body'    => wp_json_encode( $update_payload ),
                'timeout' => 15,
            ) );

           
            $up_code = ! is_wp_error( $update_res ) ? wp_remote_retrieve_response_code( $update_res ) : 500;
            $up_body = ! is_wp_error( $update_res ) ? wp_remote_retrieve_body( $update_res ) : $update_res->get_error_message();
            
            // Enregistrement du diagnostic uniquement dans les métadonnées WP (sans polluer debug.log)
            update_post_meta( $booking_id, '_etb_limo_debug_response', 'HTTP ' . $up_code . ' : ' . $up_body );

                       // ÉTAPE 2 : Déclenchement formel des statuts Payé et Confirmé (pour la course et ses sous-trajets)
            $all_uuids_to_confirm = array( (string) $target_uuid );
            $stored_child_uuids   = get_post_meta( $booking_id, '_etb_limo_uuids', true );
            if ( ! empty( $stored_child_uuids ) && is_array( $stored_child_uuids ) ) {
                foreach ( $stored_child_uuids as $c_uuid ) {
                    if ( ! empty( $c_uuid ) && ! in_array( (string) $c_uuid, $all_uuids_to_confirm, true ) ) {
                        $all_uuids_to_confirm[] = (string) $c_uuid;
                    }
                }
            }

            // Suivi granulaire du succès de chaque appel HTTP pour tous les UUIDs
            $all_status_updates_ok = true;
            $status_update_errors  = array();

            foreach ( $all_uuids_to_confirm as $uuid_item ) {
                // Appel 1 : mark-booking-as-paid
                $paid_res = wp_remote_post( 'https://api.limoexpress.me/api/integration/mark-booking-as-paid', array(
                    'headers' => $headers,
                    'body'    => wp_json_encode( array( 'id' => $uuid_item ) ),
                    'timeout' => 15,
                ) );

                $paid_code = is_wp_error( $paid_res ) ? 500 : wp_remote_retrieve_response_code( $paid_res );
                if ( $paid_code < 200 || $paid_code >= 300 ) {
                    $all_status_updates_ok = false;
                    $status_update_errors[] = sprintf( 'mark-paid [%s] HTTP %d', $uuid_item, $paid_code );
                }

                // Appel 2 : mark-booking-as-confirmed
                $confirmed_res  = wp_remote_post( 'https://api.limoexpress.me/api/integration/mark-booking-as-confirmed', array(
                    'headers' => $headers,
                    'body'    => wp_json_encode( array( 'id' => $uuid_item ) ),
                    'timeout' => 15,
                ) );

                $confirmed_code = is_wp_error( $confirmed_res ) ? 500 : wp_remote_retrieve_response_code( $confirmed_res );
                if ( $confirmed_code < 200 || $confirmed_code >= 300 ) {
                    $all_status_updates_ok = false;
                    $status_update_errors[] = sprintf( 'mark-confirmed [%s] HTTP %d', $uuid_item, $confirmed_code );
                }
            }

            // Décision finale : succès si la mise à jour du payload ET tous les changements de statut ont réussi
            if ( $up_code >= 200 && $up_code < 300 && $all_status_updates_ok ) {
                $limo_synced = true;
                update_post_meta( $booking_id, '_etb_limo_status', 'synced' );
                update_post_meta( $booking_id, '_etb_limo_paid_synced', '1' );
                delete_post_meta( $booking_id, '_etb_limo_error' );
            } else {
                $err_msg = ! is_wp_error( $update_res ) ? wp_remote_retrieve_body( $update_res ) : $update_res->get_error_message();
                if ( ! empty( $status_update_errors ) ) {
                    $err_msg .= ' | Statuts: ' . implode( ', ', $status_update_errors );
                }
                update_post_meta( $booking_id, '_etb_limo_status', 'failed' );
                update_post_meta( $booking_id, '_etb_limo_error', 'LimoExpress update error: ' . $err_msg );
            }
        }

        // ─── Kymark : synchronisation du paiement (PATCH payment_status/status + IDs Stripe) ───
        if ( 'kymark' === ( $gen_settings['active_dispatcher'] ?? 'none' ) && class_exists( 'ETB_Kymark' ) ) {
            // Si la réservation n'a pas encore été envoyée à Kymark (flux "Book & Pay" avec skip_dispatch),
            // on la crée d'abord avant de marquer le paiement.
            if ( empty( get_post_meta( $booking_id, '_etb_kymark_uuid', true ) ) ) {
                $this->dispatch_booking_after_payment( $booking_id, $intent_id );
            }
            $kymark_pay_result = ETB_Kymark::mark_booking_paid( $booking_id, $intent_id );
            if ( ! empty( $kymark_pay_result['success'] ) ) {
                $limo_synced = true; // Indicateur générique de synchro dispatcher (consommé par le front)
            }
        }

        // 9. Envoi du reçu officiel au client avec le récapitulatif détaillé ("Things paid for")
        $customer_email = get_post_meta( $booking_id, '_etb_customer_email', true );
        $customer_name  = get_post_meta( $booking_id, '_etb_customer_name', true ) ?: 'Client';
        $company_name   = ! empty( $gen_settings['company_subtitle'] ) ? sanitize_text_field( $gen_settings['company_subtitle'] ) : get_bloginfo( 'name' );

        $paid_limo_id   = get_post_meta( $booking_id, '_etb_limo_booking_id', true );
        $kymark_paid_ref = ( class_exists( 'ETB_Kymark' ) ) ? ETB_Kymark::get_display_ref( $booking_id ) : '';
        $final_ref      = ! empty( $kymark_paid_ref ) ? $kymark_paid_ref
                        : ( ( ! empty( $paid_limo_id ) && 'OK' !== $paid_limo_id ) ? $paid_limo_id : ( '#' . $booking_id ) );
        $is_multi_order = ( '1' === (string) get_post_meta( $booking_id, '_etb_is_multi_trip', true ) );
        $paid_trips     = get_post_meta( $booking_id, '_etb_order_trips', true );

        // Récupération des extras et du pourboire enregistrés
        $stored_tip_amount = floatval( get_post_meta( $booking_id, '_etb_tip_amount', true ) );
        $stored_tip_pct    = absint( get_post_meta( $booking_id, '_etb_tip_percentage', true ) );
        $stored_child_fee  = floatval( get_post_meta( $booking_id, '_etb_child_seat_fee', true ) );

        // Lignes comptables pour les extras
        $stored_baby_count    = absint( get_post_meta( $booking_id, '_etb_baby_seat_count', true ) );
        $stored_booster_count = absint( get_post_meta( $booking_id, '_etb_booster_seat_count', true ) );
        $paid_baby            = max( 0, $stored_baby_count - 1 );
        $paid_booster         = max( 0, $stored_booster_count - 2 );

        $extras_rows_html = '';
        if ( $stored_baby_count > 0 ) {
            $fee_baby = $paid_baby * 50;
            $price_txt = $fee_baby > 0 ? '+' . number_format_i18n( $fee_baby, 2 ) . ' ' . $currency_sym : 'Free';
            $color = $fee_baby > 0 ? '#0f172a' : '#16a34a';
            $extras_rows_html .= '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Baby Seat (x' . $stored_baby_count . '):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: ' . $color . ';">' . $price_txt . '</td></tr>';
        }
        if ( $stored_booster_count > 0 ) {
            $fee_booster = $paid_booster * 50;
            $price_txt = $fee_booster > 0 ? '+' . number_format_i18n( $fee_booster, 2 ) . ' ' . $currency_sym : 'Free';
            $color = $fee_booster > 0 ? '#0f172a' : '#16a34a';
            $extras_rows_html .= '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Booster Seat (x' . $stored_booster_count . '):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: ' . $color . ';">' . $price_txt . '</td></tr>';
        }
        if ( $stored_tip_amount > 0 ) {
            $extras_rows_html .= '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Driver Gratuity (' . $stored_tip_pct . '%):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #16a34a;">+' . number_format_i18n( $stored_tip_amount, 2 ) . ' ' . $currency_sym . '</td></tr>';
        }

        // Construction de la liste des prestations acquittées (Itinéraire payé)
        $paid_items_html = '';

                // Récupération des infos passagers/bagages/sièges pour le reçu
        $paid_pax       = get_post_meta( $booking_id, '_etb_adults', true ) ?: 1;
        $paid_checked   = get_post_meta( $booking_id, '_etb_checked_luggage', true ) ?: 0;
        $paid_medium    = get_post_meta( $booking_id, '_etb_medium_luggage', true ) ?: 0;
        $paid_cabin     = get_post_meta( $booking_id, '_etb_cabin_bags', true ) ?: 0;
        $paid_baby      = get_post_meta( $booking_id, '_etb_baby_seat_count', true ) ?: 0;
        $paid_booster   = get_post_meta( $booking_id, '_etb_booster_seat_count', true ) ?: 0;
        $paid_tip       = get_post_meta( $booking_id, '_etb_tip_amount', true ) ?: 0;
        $paid_tip_pct   = get_post_meta( $booking_id, '_etb_tip_percentage', true ) ?: 0;

        // Récapitulatif bagages (Small / Medium / Large) pour le reçu
        $paid_bag_parts = array();
        if ( $paid_cabin > 0 )    $paid_bag_parts[] = sprintf( '%d Small', $paid_cabin );
        if ( $paid_medium > 0 )   $paid_bag_parts[] = sprintf( '%d Medium', $paid_medium );
        if ( $paid_checked > 0 )  $paid_bag_parts[] = sprintf( '%d Large', $paid_checked );
        $paid_luggage_summary = ! empty( $paid_bag_parts ) ? implode( ', ', $paid_bag_parts ) : '0';

        $paid_items_html = '';

        if ( $is_multi_order && ! empty( $paid_trips ) && is_array( $paid_trips ) && count( $paid_trips ) > 1 ) {
            $paid_items_html .= '<div style="margin-bottom: 24px;">'
                . '<h3 style="font-size: 13px; text-transform: uppercase; letter-spacing: 0.08em; color: #0f172a; margin: 0 0 12px 0; border-bottom: 2px solid #e2e8f0; padding-bottom: 6px;">Paid Transfers (' . count( $paid_trips ) . ' Scheduled)</h3>';

            $child_ids = get_post_meta( $booking_id, '_etb_child_booking_ids', true );

            foreach ( $paid_trips as $l_idx => $leg ) {
                $leg_num = $l_idx + 1;
                $leg_ts  = strtotime( $leg['date'] );
                $leg_dt  = ( $leg_ts ? date( 'D, d M Y', $leg_ts ) : $leg['date'] ) . ( ! empty( $leg['time'] ) ? ' • ' . $leg['time'] : '' );
                $leg_price_formatted = number_format_i18n( floatval( $leg['price'] ), 2 ) . ' ' . $currency_sym;
                
                $leg_flight = '';
                if ( ! empty( $child_ids[ $l_idx ] ) ) {
                    $leg_flight = get_post_meta( $child_ids[ $l_idx ], '_etb_flight_number', true );
                }

                $paid_items_html .= '<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 14px; margin-bottom: 10px;">'
                    . '<table style="width: 100%; border-collapse: collapse; font-size: 13px;">'
                    . '<tr><td style="padding: 2px 0;"><span style="background: #0f172a; color: #fbac18; font-size: 10px; font-weight: 800; padding: 2px 6px; border-radius: 4px; text-transform: uppercase;">Transfer #' . $leg_num . '</span> <strong style="color: #0f172a; margin-left: 6px;">' . esc_html( $leg['vehicle_name'] ) . '</strong></td><td style="padding: 2px 0; text-align: right; font-weight: 800; color: #166534;">' . $leg_price_formatted . '</td></tr>'
                    . '<tr><td colspan="2" style="padding: 4px 0 2px 0; color: #64748b; font-size: 11.5px;">📅 ' . esc_html( $leg_dt ) . '</td></tr>'
                    . '<tr><td colspan="2" style="padding: 2px 0; color: #334155; font-size: 12px;">📍 ' . esc_html( $leg['pickup'] ) . '</td></tr>'
                    . '<tr><td colspan="2" style="padding: 2px 0; color: #334155; font-size: 12px;">🏁 ' . esc_html( ( 'hourly' === $leg['mode'] ) ? sprintf( 'By the hour (%sh)', $leg['duration'] ) : $leg['dropoff'] ) . '</td></tr>'
                    . ( ! empty( $leg_flight ) ? '<tr><td colspan="2" style="padding: 2px 0; color: #0284c7; font-size: 11.5px;">✈️ Flight: <strong>' . esc_html( $leg_flight ) . '</strong></td></tr>' : '' )
                    . '</table></div>';
            }

            // Totaux globaux pour le multi-trajets
            $paid_items_html .= '<table style="width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 13px;">'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Total Passengers:</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $paid_pax ) . ' Pax</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Total Luggage:</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $paid_luggage_summary ) . '</td></tr>';
            
            // Ajout des sièges et du pourboire
            $paid_items_html .= $extras_rows_html; 

            $paid_items_html .= '</table></div>';
        } else {
            // Mono-trajet
            $single_pickup  = get_post_meta( $booking_id, '_etb_pickup_address', true ) ?: '—';
            $single_dropoff = get_post_meta( $booking_id, '_etb_dropoff_info', true ) ?: '—';
            $single_date    = get_post_meta( $booking_id, '_etb_booking_date', true );
            $single_time    = get_post_meta( $booking_id, '_etb_booking_time', true );
            $single_ts      = strtotime( $single_date );
            $single_dt      = ( $single_ts ? date( 'D, d M Y', $single_ts ) : $single_date ) . ( ! empty( $single_time ) ? ' • ' . $single_time : '' );
            $single_flight  = get_post_meta( $booking_id, '_etb_flight_number', true );
            $single_vehs    = get_post_meta( $booking_id, '_etb_vehicles', true ) ?: array();
            $single_v_title = 'Chauffeured Vehicle';
            if ( ! empty( $single_vehs ) && is_array( $single_vehs ) ) {
                foreach ( $single_vehs as $v_id => $q ) {
                    if ( $q > 0 ) { $single_v_title = get_the_title( $v_id ); break; }
                }
            }

            $paid_items_html = '<div style="margin-bottom: 24px;">'
                . '<h3 style="font-size: 13px; text-transform: uppercase; letter-spacing: 0.08em; color: #0f172a; margin: 0 0 12px 0; border-bottom: 2px solid #e2e8f0; padding-bottom: 6px;">Paid Transfer Details</h3>'
                . '<table style="width: 100%; border-collapse: collapse; font-size: 13px;">'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Vehicle:</td><td style="padding: 8px 0; text-align: right; font-weight: 700; color: #0f172a;">' . esc_html( $single_v_title ) . '</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Date & Time:</td><td style="padding: 8px 0; text-align: right; font-weight: 700; color: #0f172a;">' . esc_html( $single_dt ) . '</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Pickup:</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $single_pickup ) . '</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Drop-off:</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $single_dropoff ) . '</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Passengers:</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $paid_pax ) . ' Pax</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Luggage:</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $paid_luggage_summary ) . '</td></tr>'
                . ( ! empty( $single_flight ) ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Flight:</td><td style="padding: 8px 0; text-align: right; font-weight: 700; color: #0284c7;">' . esc_html( $single_flight ) . '</td></tr>' : '' )
                . $extras_rows_html
                . '</table>'
                . '</div>';
        }

        // Récapitulatif détaillé pour le reçu client (Base Fare + extras + Total)
        $base_fare = floatval( get_post_meta( $booking_id, '_etb_base_price', true ) );
        $summary_rows_html = '';
        if ( $base_fare > 0 ) {
            $summary_rows_html .= '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Base Fare:</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . number_format_i18n( $base_fare, 2 ) . ' ' . esc_html( $currency_sym ) . '</td></tr>';
        }
        if ( $stored_baby_count > 0 ) {
            $fee_baby = max( 0, $stored_baby_count - 1 ) * 50;
            $price_txt = $fee_baby > 0 ? '+' . number_format_i18n( $fee_baby, 2 ) . ' ' . $currency_sym : 'Free';
            $summary_rows_html .= '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Baby Seat (x' . $stored_baby_count . '):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . $price_txt . '</td></tr>';
        }
        if ( $stored_booster_count > 0 ) {
            $fee_booster = max( 0, $stored_booster_count - 2 ) * 50;
            $price_txt = $fee_booster > 0 ? '+' . number_format_i18n( $fee_booster, 2 ) . ' ' . $currency_sym : 'Free';
            $summary_rows_html .= '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Booster Seat (x' . $stored_booster_count . '):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . $price_txt . '</td></tr>';
        }
        if ( $stored_tip_amount > 0 ) {
            $summary_rows_html .= '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Driver Gratuity (' . $stored_tip_pct . '%):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #16a34a;">+' . number_format_i18n( $stored_tip_amount, 2 ) . ' ' . $currency_sym . '</td></tr>';
        }
        $summary_rows_html .= '<tr style="border-top: 2px solid #0f172a;"><td style="padding: 12px 0; font-size: 14px; font-weight: 800; color: #0f172a;">Total Amount:</td><td style="padding: 12px 0; text-align: right; font-size: 18px; font-weight: 900; color: #e65a15;">' . number_format_i18n( $amount, 2 ) . ' ' . esc_html( $currency_sym ) . '</td></tr>';

        $contacts = self::get_booking_contacts( $booking_id );
        $client_parties_html = ! empty( $contacts['has_booker'] ) ? self::build_parties_html( $contacts, false ) : '';
        $gen_settings_rcpt = get_option( 'etb_general_settings', array() );
        $admin_whatsapp_btn_rcpt = self::build_whatsapp_button_html( $gen_settings_rcpt['company_whatsapp'] ?? '', 'Whatsapp Us', '18px 0', true );

        if ( ! empty( $contacts['primary_email'] ) && is_email( $contacts['primary_email'] ) ) {
            $subject = 'Official Payment Receipt #' . $final_ref . ' — ' . $company_name;
            $build_receipt_msg = function( $recipient_name, $role = 'passenger' ) use ( $company_name, $final_ref, $amount, $currency_sym, $card_brand, $card_last4, $card_exp, $intent_id, $contacts, $client_parties_html, $admin_whatsapp_btn_rcpt, $paid_items_html, $summary_rows_html ) {
                $opening_html = self::build_client_email_opening_html(
                    $recipient_name,
                    $role,
                    $contacts,
                    'Your payment has been successfully authorized and confirmed. Your mission is locked in dispatch.',
                    '{booker} has completed payment for a transfer booking in your name with ' . esc_html( $company_name ) . '. Your mission is locked in dispatch.',
                    $client_parties_html ? '<div style="margin-bottom: 18px;">' . $client_parties_html . '</div>' : ''
                );
                return '<div style="background-color: #f1f5f9; padding: 30px 15px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Arial, sans-serif; line-height: 1.6; color: #1e293b;">'
                    . '<div style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.06);">'
                    . '<div style="background: #0f172a; padding: 25px 30px;">'
                    . '<h1 style="margin: 0; color: #fbac18; font-size: 20px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em;">' . esc_html( $company_name ) . '</h1>'
                    . '<p style="margin: 4px 0 0 0; font-size: 12px; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.08em;">Official Paid Receipt #' . esc_html( $final_ref ) . '</p>'
                    . '</div>'
                    . '<div style="padding: 30px;">'
                    . $opening_html
                    . '<div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 20px; margin-bottom: 24px;">'
                    . '<div style="margin-bottom: 14px;">'
                    . '<p style="margin: 0 0 4px 0; font-size: 13px; color: #166534;">Total Amount Paid:</p>'
                    . '<p style="margin: 0; font-size: 26px; font-weight: 900; color: #15803d;">' . number_format_i18n( $amount, 2 ) . ' ' . esc_html( $currency_sym ) . '</p>'
                    . '</div>'
                    . '<div style="margin-bottom: 14px; padding-top: 14px; border-top: 1px solid #dcfce7;">'
                    . '<p style="margin: 0 0 4px 0; font-size: 13px; color: #166534;">Payment Method:</p>'
                    . '<p style="margin: 0; font-size: 15px; font-weight: 700; color: #15803d;">' . ucfirst( esc_html( $card_brand ) ) . ' •••• ' . esc_html( substr( $card_last4, -4 ) ) . ( ! empty( $card_exp ) ? ' (Exp: ' . esc_html( $card_exp ) . ')' : '' ) . '</p>'
                    . '</div>'
                    . '<div style="padding-top: 14px; border-top: 1px solid #dcfce7;">'
                    . '<p style="margin: 0 0 4px 0; font-size: 13px; color: #166534;">Transaction ID:</p>'
                    . '<p style="margin: 0; font-size: 12px; font-family: monospace; color: #15803d; word-break: break-all; overflow-wrap: break-word;">' . esc_html( $intent_id ) . '</p>'
                    . '</div>'
                    . '</div>'
                    . $paid_items_html
                    . '<table style="width: 100%; border-collapse: collapse; margin-top: 24px; font-size: 13px;">'
                    . '<tr style="border-bottom: 2px solid #0f172a;"><td style="padding: 12px 0; font-size: 14px; font-weight: 800; color: #0f172a; text-transform: uppercase;">Payment Summary</td></tr>'
                    . $summary_rows_html
                    . '</table>'
                    . $admin_whatsapp_btn_rcpt
                    . '<p style="font-size: 13px; color: #475569; margin: 0;">Your chauffeur will send an SMS update prior to pickup. Thank you for your trust.</p>'
                    . '</div>'
                    . '<div style="background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 16px 30px; text-align: center; font-size: 11.5px; color: #64748b;">'
                    . '<p style="margin: 0;">' . esc_html( $company_name ) . '</p>'
                    . '</div>'
                    . '</div>'
                    . '</div>';
            };

            $admin_email    = ! empty( $gen_settings['admin_email'] ) && is_email( $gen_settings['admin_email'] ) ? sanitize_email( $gen_settings['admin_email'] ) : get_option( 'admin_email' );
            $headers_client = ETB_Settings::get_mail_headers( $admin_email, $company_name );
            self::send_client_emails_for_booking( $contacts, $subject, $build_receipt_msg, $headers_client );
        }

        // 10. Alerte d'encaissement instantanée pour l'administrateur (English)
        $admin_email = ! empty( $gen_settings['admin_email'] ) && is_email( $gen_settings['admin_email'] ) ? sanitize_email( $gen_settings['admin_email'] ) : get_option( 'admin_email' );
        if ( ! empty( $admin_email ) && is_email( $admin_email ) ) {
            $subject_admin  = sprintf( '💰 [PAYMENT RECEIVED] %s %s collected for Mission #%s — %s', number_format_i18n( $amount, 2 ), $currency_sym, $final_ref, $contacts['primary_name'] ?: $customer_name );
            $admin_edit_url = admin_url( 'post.php?post=' . $booking_id . '&action=edit' );
            $headers_admin  = ETB_Settings::get_mail_headers( $contacts['primary_email'] ?: $customer_email, $contacts['primary_name'] ?: $customer_name );
            $admin_parties_html = self::build_parties_html( $contacts, true );

                        $message_admin  = '<div style="background-color: #f1f5f9; padding: 30px 15px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Arial, sans-serif; line-height: 1.6; color: #1e293b;">'
                . '<div style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.08);">'
                . '<div style="background: #15803d; padding: 22px 28px;">'
                . '<span style="background: rgba(255,255,255,0.2); color: #ffffff; font-size: 11px; font-weight: 800; padding: 3px 8px; border-radius: 4px; text-transform: uppercase; letter-spacing: 0.08em; display: inline-block; margin-bottom: 6px;">Payment Authorized</span>'
                . '<h1 style="margin: 0; color: #ffffff; font-size: 20px; font-weight: 800;">💰 Payment Successfully Collected Online</h1>'
                . '<p style="margin: 4px 0 0 0; color: #bbf7d0; font-size: 12px;">Mission #' . esc_html( $final_ref ) . ' — Online Settlement Confirmation</p>'
                . '</div>'
                . '<div style="padding: 28px;">'
                . '<div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 16px; margin-bottom: 22px;">'
                . '<p style="margin: 0; font-size: 13px; color: #166534;">Total Amount Paid:</p>'
                . '<p style="margin: 2px 0 0 0; font-size: 26px; font-weight: 900; color: #15803d;">' . number_format_i18n( $amount, 2 ) . ' ' . esc_html( $currency_sym ) . '</p>'
                . '<p style="margin: 6px 0 0 0; font-size: 12px; color: #166534;">Card: ' . ucfirst( esc_html( $card_brand ) ) . ' •••• ' . esc_html( substr( $card_last4, -4 ) ) . ' (Exp: ' . esc_html( $card_exp ) . ')</p>'
                . '</div>'
                . $admin_parties_html
                . '<p style="margin: 4px 0;"><strong>Stripe Transaction ID:</strong> <code style="font-size: 11px; background: #f1f5f9; padding: 2px 6px; border-radius: 4px;">' . esc_html( $intent_id ) . '</code></p>'
                
                // 💡 AJOUTER CETTE LIGNE POUR INCLURE TOUS LES DÉTAILS
                . '<div style="margin-top: 24px; border-top: 1px dashed #cbd5e1; padding-top: 24px;">' . $paid_items_html . '</div>'
                
                . ( ! empty( $stripe_url ) ? '<p style="margin: 12px 0;"><a href="' . esc_url( $stripe_url ) . '" target="_blank" style="background: #635bff; color: #ffffff; padding: 8px 16px; text-decoration: none; border-radius: 5px; font-weight: bold; font-size: 12px; display: inline-block;">🔗 View Transaction on Stripe Dashboard</a></p>' : '' )
                . '<hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 20px 0;">'
                . '<div style="text-align: center;">'
                . '<a href="' . esc_url( $admin_edit_url ) . '" style="color: #64748b; font-size: 12px; text-decoration: underline;">View Reservation #' . $booking_id . ' in WordPress</a>'
                . '</div>'
                . '</div>'
                . '</div>'
                . '</div>';

            wp_mail( $admin_email, $subject_admin, $message_admin, $headers_admin );
        }

        wp_send_json_success( array(
            'booking_id'  => $booking_id,
            'limo_synced' => $limo_synced,
            'message'     => 'Payment successfully recorded.',
        ) );
    }

    /**
     * Tâche automatique : vérifie si le paiement a été abandonné et relance le client (+1h)
     *
     * @param int $booking_id
     */
    public function handle_abandoned_payment_reminder( $booking_id ) {
        $booking_id = absint( $booking_id );
        if ( ! $booking_id || 'tour_booking' !== get_post_type( $booking_id ) ) {
            return;
        }

        // 1. Vérifications : est-ce déjà payé, confirmé ou déjà relancé ?
        $status       = get_post_meta( $booking_id, '_etb_status', true );
        $intent_id    = get_post_meta( $booking_id, '_etb_stripe_payment_intent_id', true );
        $already_sent = get_post_meta( $booking_id, '_etb_abandoned_reminder_sent', true );

        if ( 'confirmed' === $status || ! empty( $intent_id ) || '1' === $already_sent ) {
            return; // Le paiement a été fait ! Fin silencieuse, aucun e-mail envoyé.
        }

        // 2. Vérification LimoExpress (au cas où le client a payé hors ligne)
        // (uniquement si LimoExpress est le dispatcher actif)
        $reminder_settings = get_option( 'etb_general_settings', array() );
        if ( 'limoexpress' === ( $reminder_settings['active_dispatcher'] ?? 'none' ) && class_exists( 'ETB_LimoExpress' ) ) {
            $limo_id   = get_post_meta( $booking_id, '_etb_limo_booking_id', true );
            $limo_uuid = get_post_meta( $booking_id, '_etb_limo_uuid', true );
            $search_id = ! empty( $limo_uuid ) ? $limo_uuid : $limo_id;
            if ( $search_id ) {
                $limo_check = ETB_LimoExpress::get_booking_details( $search_id, $booking_id );
                if ( ! empty( $limo_check['paid'] ) ) {
                    update_post_meta( $booking_id, '_etb_status', 'confirmed' );
                    return; // Déjà payé dans LimoExpress ! Fin silencieuse.
                }
            }
        }

        // 3. Préparation de l'e-mail de relance avec le lien de paiement
        $contacts       = self::get_booking_contacts( $booking_id );
        $customer_email = $contacts['primary_email'];
        $customer_name  = $contacts['primary_name'] ?: 'Client';
        $pay_token      = get_post_meta( $booking_id, '_etb_pay_token', true );

        if ( empty( $customer_email ) || ! is_email( $customer_email ) || empty( $pay_token ) ) {
            return;
        }

        $gen_settings     = get_option( 'etb_general_settings', array() );
        $payment_base_url = ! empty( $gen_settings['payment_page_url'] ) ? esc_url_raw( $gen_settings['payment_page_url'] ) : home_url( '/payment/' );
        $payment_link_url = add_query_arg( 'ref', $pay_token, $payment_base_url );

        $company_name    = ! empty( $gen_settings['company_subtitle'] ) ? sanitize_text_field( $gen_settings['company_subtitle'] ) : get_bloginfo( 'name' );
        $currency_symbol = ! empty( $gen_settings['currency'] ) ? sanitize_text_field( $gen_settings['currency'] ) : '€';
        $total_price     = floatval( get_post_meta( $booking_id, '_etb_total_price', true ) );
        $cust_phone         = get_post_meta( $booking_id, '_etb_customer_phone', true ) ?: '';
        $admin_whatsapp_btn = self::build_whatsapp_button_html( $gen_settings['company_whatsapp'] ?? '' );
        $pickup          = get_post_meta( $booking_id, '_etb_pickup_address', true ) ?: '—';
        $dropoff         = get_post_meta( $booking_id, '_etb_dropoff_info', true ) ?: '—';
        $date            = get_post_meta( $booking_id, '_etb_booking_date', true );
        $time            = get_post_meta( $booking_id, '_etb_booking_time', true );

        $date_ts         = strtotime( $date );
            $formatted_dt    = $date_ts ? date( 'D, d M Y', $date_ts ) : $date;

            $rem_base_price = floatval( get_post_meta( $booking_id, '_etb_base_price', true ) );
            $rem_tip_amount = floatval( get_post_meta( $booking_id, '_etb_tip_amount', true ) );
            $rem_tip_pct    = absint( get_post_meta( $booking_id, '_etb_tip_percentage', true ) );

            $limo_ref    = get_post_meta( $booking_id, '_etb_limo_booking_id', true );
            $kymark_rem_ref = ( class_exists( 'ETB_Kymark' ) ) ? ETB_Kymark::get_display_ref( $booking_id ) : '';
            $clean_ref   = ! empty( $kymark_rem_ref ) ? $kymark_rem_ref
                         : ( ( ! empty( $limo_ref ) && 'OK' !== $limo_ref ) ? ltrim( $limo_ref, '#' ) : (string) $booking_id );
            $booking_ref = '#' . $clean_ref;

            $admin_email = ! empty( $gen_settings['admin_email'] ) && is_email( $gen_settings['admin_email'] )
                ? sanitize_email( $gen_settings['admin_email'] )
                : get_option( 'admin_email' );

            $is_multi_order = ( '1' === (string) get_post_meta( $booking_id, '_etb_is_multi_trip', true ) );
            $pending_trips  = get_post_meta( $booking_id, '_etb_order_trips', true );

            // Construction du tableau d'itinéraire relance (Multi-trajets exhaustif ou Mono-trajet)
                        // Récupération des infos pour le rappel
            $rem_pax     = get_post_meta( $booking_id, '_etb_adults', true ) ?: 1;
            $rem_checked = get_post_meta( $booking_id, '_etb_checked_luggage', true ) ?: 0;
            $rem_medium  = get_post_meta( $booking_id, '_etb_medium_luggage', true ) ?: 0;
            $rem_cabin   = get_post_meta( $booking_id, '_etb_cabin_bags', true ) ?: 0;
            $rem_baby    = get_post_meta( $booking_id, '_etb_baby_seat_count', true ) ?: 0;
            $rem_booster = get_post_meta( $booking_id, '_etb_booster_seat_count', true ) ?: 0;

            // Récapitulatif bagages (Small / Medium / Large) pour la relance
            $rem_bag_parts = array();
            if ( $rem_cabin > 0 )   $rem_bag_parts[] = sprintf( '%d Small', $rem_cabin );
            if ( $rem_medium > 0 )  $rem_bag_parts[] = sprintf( '%d Medium', $rem_medium );
            if ( $rem_checked > 0 ) $rem_bag_parts[] = sprintf( '%d Large', $rem_checked );
            $rem_luggage_summary = ! empty( $rem_bag_parts ) ? implode( ', ', $rem_bag_parts ) : '0';
            
            $reminder_table_html = '';

            if ( $is_multi_order && ! empty( $pending_trips ) && is_array( $pending_trips ) && count( $pending_trips ) > 1 ) {
                $reminder_table_html .= '<div style="margin-bottom: 22px;">';
                $child_ids = get_post_meta( $booking_id, '_etb_child_booking_ids', true );

                foreach ( $pending_trips as $l_idx => $leg ) {
                    $leg_num = $l_idx + 1;
                    $leg_ts  = strtotime( $leg['date'] );
                    $leg_dt  = ( $leg_ts ? date( 'D, d M Y', $leg_ts ) : $leg['date'] ) . ( ! empty( $leg['time'] ) ? ' • ' . $leg['time'] : '' );
                    $leg_price_formatted = number_format_i18n( floatval( $leg['price'] ), 2 ) . ' ' . $currency_symbol;

                    $reminder_table_html .= '<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 14px; margin-bottom: 10px;">'
                        . '<table style="width: 100%; border-collapse: collapse; font-size: 13px;">'
                        . '<tr><td style="padding: 2px 0;"><strong style="color: #0f172a;">Transfer #' . $leg_num . ' - ' . esc_html( $leg['vehicle_name'] ) . '</strong></td><td style="padding: 2px 0; text-align: right; font-weight: 800; color: #0f172a;">' . $leg_price_formatted . '</td></tr>'
                        . '<tr><td colspan="2" style="padding: 4px 0 2px 0; color: #64748b; font-size: 11.5px;">📅 ' . esc_html( $leg_dt ) . '</td></tr>'
                        . '<tr><td colspan="2" style="padding: 2px 0; color: #334155; font-size: 12px;">📍 ' . esc_html( $leg['pickup'] ) . '</td></tr>'
                        . '<tr><td colspan="2" style="padding: 2px 0; color: #334155; font-size: 12px;">🏁 ' . esc_html( ( 'hourly' === $leg['mode'] ) ? sprintf( 'By the hour (%sh)', $leg['duration'] ) : $leg['dropoff'] ) . '</td></tr>'
                        . '</table></div>';
                }

                $reminder_table_html .= '<table style="width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 13.5px;">'
                    . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Passengers:</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $rem_pax ) . ' Pax</td></tr>'
                    . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Luggage:</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $rem_luggage_summary ) . '</td></tr>';
                
                // Détails Sièges
                if ($rem_base_price > 0) $reminder_table_html .= '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Base Fare:</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . number_format_i18n( $rem_base_price, 2 ) . ' ' . $currency_symbol . '</td></tr>';
                if ($rem_baby > 0) $reminder_table_html .= '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Baby Seat (x'.$rem_baby.'):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . (max(0, $rem_baby-1) > 0 ? '+' . number_format_i18n(max(0, $rem_baby-1)*50, 2) . ' ' . $currency_symbol : 'Free') . '</td></tr>';
                if ($rem_booster > 0) $reminder_table_html .= '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Booster Seat (x'.$rem_booster.'):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . (max(0, $rem_booster-2) > 0 ? '+' . number_format_i18n(max(0, $rem_booster-2)*50, 2) . ' ' . $currency_symbol : 'Free') . '</td></tr>';
                if ($rem_tip_amount > 0) $reminder_table_html .= '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Driver Tip ('.$rem_tip_pct.'%):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #16a34a;">+' . number_format_i18n( $rem_tip_amount, 2 ) . ' ' . $currency_symbol . '</td></tr>';
                
                $reminder_table_html .= '<tr style="border-top: 2px solid #0f172a;"><td style="padding: 12px 0; font-size: 14px; font-weight: 800; color: #0f172a;">Total to Pay:</td><td style="padding: 12px 0; text-align: right; font-size: 18px; font-weight: 900; color: #e65a15;">' . number_format_i18n( $total_price, 2 ) . ' ' . $currency_symbol . '</td></tr>'
                    . '</table></div>';
            } else {
                // Mono-trajet
                $single_vehs    = get_post_meta( $booking_id, '_etb_vehicles', true ) ?: array();
                $single_v_title = 'Chauffeured Vehicle';
                if ( ! empty( $single_vehs ) && is_array( $single_vehs ) ) {
                    foreach ( $single_vehs as $v_id => $q ) { if ( $q > 0 ) { $single_v_title = get_the_title( $v_id ); break; } }
                }
                
                $reminder_table_html = '<table style="width: 100%; border-collapse: collapse; margin-bottom: 22px; font-size: 13.5px;">'
                    . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Vehicle:</td><td style="padding: 10px 0; text-align: right; font-weight: 700; color: #0f172a;">' . esc_html( $single_v_title ) . '</td></tr>'
                    . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Pickup:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $pickup ) . '</td></tr>'
                    . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Drop-off:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $dropoff ) . '</td></tr>'
                    . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Date & Time:</td><td style="padding: 10px 0; text-align: right; font-weight: 700; color: #0f172a;">' . esc_html( $formatted_dt ) . ' at ' . esc_html( $time ) . '</td></tr>'
                    . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Passengers:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $rem_pax ) . ' Pax</td></tr>'
                    . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Luggage:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $rem_luggage_summary ) . '</td></tr>';
                
                if ($rem_base_price > 0) $reminder_table_html .= '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Base Fare:</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . number_format_i18n( $rem_base_price, 2 ) . ' ' . $currency_symbol . '</td></tr>';
                if ($rem_baby > 0) $reminder_table_html .= '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Baby Seat (x'.$rem_baby.'):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . (max(0, $rem_baby-1) > 0 ? '+' . number_format_i18n(max(0, $rem_baby-1)*50, 2) . ' ' . $currency_symbol : 'Free') . '</td></tr>';
                if ($rem_booster > 0) $reminder_table_html .= '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Booster Seat (x'.$rem_booster.'):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">' . (max(0, $rem_booster-2) > 0 ? '+' . number_format_i18n(max(0, $rem_booster-2)*50, 2) . ' ' . $currency_symbol : 'Free') . '</td></tr>';
                if ($rem_tip_amount > 0) $reminder_table_html .= '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Driver Tip ('.$rem_tip_pct.'%):</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #16a34a;">+' . number_format_i18n( $rem_tip_amount, 2 ) . ' ' . $currency_symbol . '</td></tr>';
                
                $reminder_table_html .= '<tr style="border-bottom: 2px solid #0f172a;"><td style="padding: 12px 0; font-size: 14px; font-weight: 700; color: #0f172a;">Total to Pay:</td><td style="padding: 12px 0; text-align: right; font-size: 18px; font-weight: 800; color: #e65a15;">' . number_format_i18n( $total_price, 2 ) . ' ' . esc_html( $currency_symbol ) . '</td></tr>'
                    . '</table>';
            }

            $headers_client = ETB_Settings::get_mail_headers( $admin_email, $company_name );
            $subject_client = 'Complete Your Reservation ' . $booking_ref . ' — ' . $company_name;
            $reminder_parties_html = self::build_parties_html( $contacts, false );

            $build_reminder_msg = function( $recipient_name ) use ( $company_name, $booking_ref, $reminder_table_html, $reminder_parties_html, $admin_whatsapp_btn, $payment_link_url ) {
                return '<div style="background-color: #f1f5f9; padding: 30px 15px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Arial, sans-serif; line-height: 1.6; color: #1e293b;">'
                    . '<div style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.06);">'
                    . '<div style="background: #0f172a; padding: 25px 30px;">'
                    . '<h1 style="margin: 0; color: #fbac18; font-size: 20px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em;">' . esc_html( $company_name ) . '</h1>'
                    . '<p style="margin: 4px 0 0 0; font-size: 12px; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.08em;">Pending Reservation ' . $booking_ref . '</p>'
                    . '</div>'
                    . '<div style="padding: 30px;">'
                    . '<p style="font-size: 15px; margin-top: 0; margin-bottom: 16px;">Dear <strong>' . esc_html( $recipient_name ) . '</strong>,</p>'
                    . '<p style="font-size: 14px; margin-bottom: 20px;">We noticed you started reserving your transfers but didn\'t finish the payment step. We have kept your vehicles reserved for you.</p>'
                    . $reminder_table_html
                    . $reminder_parties_html
                    . $admin_whatsapp_btn
                . '<div style="text-align: center; margin: 26px 0 16px 0;">'
                . '<a href="' . esc_url( $payment_link_url ) . '" style="background: #fbac18; color: #0f172a; padding: 14px 32px; text-decoration: none; border-radius: 50px; font-weight: 800; font-size: 14px; display: inline-block;">Complete Your Reservation Now ➔</a>'
                . '</div>'
                . '<p style="font-size: 12px; color: #64748b; text-align: center; margin-bottom: 0;">You can complete your payment online anytime prior to pickup.</p>'
                . '</div>'
                . '<div style="background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 16px 30px; text-align: center; font-size: 11.5px; color: #64748b;">'
                . '<p style="margin: 0;">' . esc_html( $company_name ) . ' — Cannes, Côte d\'Azur, France</p>'
                . '</div>'
                . '</div>'
                . '</div>';
            };

        self::send_client_emails_for_booking( $contacts, $subject_client, $build_reminder_msg, $headers_client, false );

        // Marqueur anti-doublon (pour ne jamais relancer deux fois)
        update_post_meta( $booking_id, '_etb_abandoned_reminder_sent', '1' );
    }

    /**
     * Résout les coordonnées du payeur/réservant (booker) et du passager réel
     * pour une réservation donnée. Quand aucun booker n'existe, le passager
     * reste le contact principal (comportement inchangé).
     *
     * @param int $booking_id ID de la réservation WordPress
     * @return array
     */
    public static function get_booking_contacts( $booking_id ) {
        $booking_id = absint( $booking_id );

        $passenger_name  = trim( (string) get_post_meta( $booking_id, '_etb_customer_name', true ) ) ?: 'Client';
        $passenger_email = trim( (string) get_post_meta( $booking_id, '_etb_customer_email', true ) );
        $passenger_phone = trim( (string) get_post_meta( $booking_id, '_etb_customer_phone', true ) );

        $booker_type       = trim( (string) get_post_meta( $booking_id, '_etb_booker_type', true ) );
        $booker_first_name = trim( (string) get_post_meta( $booking_id, '_etb_booker_first_name', true ) );
        $booker_last_name  = trim( (string) get_post_meta( $booking_id, '_etb_booker_last_name', true ) );
        $booker_name       = trim( (string) get_post_meta( $booking_id, '_etb_booker_name', true ) );
        if ( '' === $booker_name ) {
            $booker_name = trim( $booker_first_name . ' ' . $booker_last_name );
        }
        $booker_email    = trim( (string) get_post_meta( $booking_id, '_etb_booker_email', true ) );
        $booker_phone    = trim( (string) get_post_meta( $booking_id, '_etb_booker_phone', true ) );
        $billing_company = trim( (string) get_post_meta( $booking_id, '_etb_billing_company', true ) );
        $billing_address = trim( (string) get_post_meta( $booking_id, '_etb_billing_address', true ) );

        $has_booker = ( 'guest' === $booker_type && ( '' !== $booker_email || '' !== $booker_name ) );

        $primary_name  = ( $has_booker && '' !== $booker_name ) ? $booker_name : $passenger_name;
        $primary_email = ( $has_booker && is_email( $booker_email ) ) ? $booker_email : $passenger_email;
        $primary_phone = ( $has_booker && '' !== $booker_phone ) ? $booker_phone : $passenger_phone;

        return array(
            'has_booker'      => $has_booker,
            'primary_name'    => $primary_name,
            'primary_email'   => $primary_email,
            'primary_phone'   => $primary_phone,
            'booker_name'     => $booker_name,
            'booker_email'    => $booker_email,
            'booker_phone'    => $booker_phone,
            'passenger_name'  => $passenger_name,
            'passenger_email' => $passenger_email,
            'passenger_phone' => $passenger_phone,
            'billing_company' => $billing_company,
            'billing_address' => $billing_address,
        );
    }

    /**
     * Génère le bloc HTML affichant le payeur/réservant (Booker) puis le passager
     * pour les e-mails client et administrateur.
     *
     * @param array $contacts         Tableau retourné par get_booking_contacts()
     * @param bool  $include_whatsapp Inclure les boutons WhatsApp (e-mails admin)
     * @return string
     */
    public static function build_parties_html( array $contacts, $include_whatsapp = false ) {
        $html = '';

        if ( ! empty( $contacts['has_booker'] ) ) {
            $booker_details = array();
            if ( ! empty( $contacts['booker_phone'] ) ) {
                $booker_details[] = '<a href="tel:' . esc_attr( $contacts['booker_phone'] ) . '">' . esc_html( $contacts['booker_phone'] ) . '</a>';
            }
            if ( ! empty( $contacts['booker_email'] ) ) {
                $booker_details[] = '<a href="mailto:' . esc_attr( $contacts['booker_email'] ) . '">' . esc_html( $contacts['booker_email'] ) . '</a>';
            }
            $booker_suffix = ! empty( $booker_details ) ? ' (' . implode( ' | ', $booker_details ) . ')' : '';
            $html .= '<p style="margin: 4px 0;"><strong>Booker / Payer:</strong> ' . esc_html( $contacts['booker_name'] ?: $contacts['primary_name'] ) . $booker_suffix . '</p>';

            if ( $include_whatsapp && ! empty( $contacts['booker_phone'] ) ) {
                $html .= self::build_whatsapp_button_html( $contacts['booker_phone'], 'WhatsApp Booker', '4px 0 10px 0', false );
            }
        }

        $billing_parts = array();
        if ( ! empty( $contacts['billing_company'] ) ) {
            $billing_parts[] = $contacts['billing_company'];
        }
        if ( ! empty( $contacts['billing_address'] ) ) {
            $billing_parts[] = $contacts['billing_address'];
        }
        if ( ! empty( $billing_parts ) ) {
            $html .= '<p style="margin: 4px 0;"><strong>Billing:</strong> ' . esc_html( implode( ' — ', $billing_parts ) ) . '</p>';
        }

        $pax_details = array();
        if ( ! empty( $contacts['passenger_phone'] ) ) {
            $pax_details[] = '<a href="tel:' . esc_attr( $contacts['passenger_phone'] ) . '">' . esc_html( $contacts['passenger_phone'] ) . '</a>';
        }
        if ( ! empty( $contacts['passenger_email'] ) ) {
            $pax_details[] = '<a href="mailto:' . esc_attr( $contacts['passenger_email'] ) . '">' . esc_html( $contacts['passenger_email'] ) . '</a>';
        }
        $pax_suffix = ! empty( $pax_details ) ? ' (' . implode( ' | ', $pax_details ) . ')' : '';
        $html .= '<p style="margin: 4px 0;"><strong>Passenger:</strong> ' . esc_html( $contacts['passenger_name'] ) . $pax_suffix . '</p>';

        if ( $include_whatsapp && ! empty( $contacts['passenger_phone'] ) ) {
            $html .= self::build_whatsapp_button_html( $contacts['passenger_phone'], 'WhatsApp Passenger', '4px 0 10px 0', false );
        }

        return $html;
    }

    /**
     * Indique si le destinataire courant est le passager réel d'une réservation
     * effectuée par un tiers (« Book for someone else »).
     *
     * @param string $role     Rôle transmis par send_client_emails_for_booking().
     * @param array  $contacts Tableau retourné par get_booking_contacts().
     * @return bool
     */
    public static function is_passenger_for_other( $role, array $contacts ) {
        return ( 'passenger' === $role && ! empty( $contacts['has_booker'] ) );
    }

    /**
     * Retourne le nom affichable du booker / payeur avec repli sur son e-mail.
     *
     * @param array $contacts Tableau retourné par get_booking_contacts().
     * @return string
     */
    public static function get_booker_display_name( array $contacts ) {
        $booker_display_name = trim( (string) ( $contacts['booker_name'] ?? '' ) );
        if ( '' !== $booker_display_name ) {
            return $booker_display_name;
        }
        return trim( (string) ( $contacts['booker_email'] ?? '' ) ) ?: 'Someone';
    }

    /**
     * Construit l'en-tête de salutations, le paragraphe d'introduction, le bloc des parties
     * et l'avertissement éventuel lorsque le destinataire est le passager d'une réservation
     * effectuée par un tiers (« Book for someone else »).
     *
     * @param string $recipient_name  Nom affiché du destinataire.
     * @param string $role            Rôle transmis par send_client_emails_for_booking() ('booker' ou 'passenger').
     * @param array  $contacts        Tableau retourné par get_booking_contacts().
     * @param string $default_intro   Texte d'introduction pour le booker ou un passager qui réserve pour lui-même.
     * @param string $passenger_intro Texte d'introduction pour le passager d'un booker (contient {booker}).
     * @param string $parties_html    Bloc HTML des parties (Booker / Billing / Passenger).
     * @return string
     */
    public static function build_client_email_opening_html( $recipient_name, $role, array $contacts, $default_intro, $passenger_intro, $parties_html = '' ) {
        $is_passenger_for_other = self::is_passenger_for_other( $role, $contacts );
        $booker_display_name    = self::get_booker_display_name( $contacts );

        $intro_html = $is_passenger_for_other
            ? str_replace( '{booker}', '<strong>' . esc_html( $booker_display_name ) . '</strong>', $passenger_intro )
            : $default_intro;

        $notice_html = $is_passenger_for_other
            ? '<p style="font-size: 14px; margin: 16px 0 20px 0;">If you were not expecting this booking, please reply to this email.</p>'
            : '';

        return '<p style="font-size: 15px; margin-top: 0; margin-bottom: 16px;">Dear <strong>' . esc_html( $recipient_name ) . '</strong>,</p>'
            . '<p style="font-size: 14px; margin-bottom: 20px;">' . $intro_html . '</p>'
            . $parties_html
            . $notice_html;
    }

    /**
     * Envoie l'e-mail client d'abord au payeur/réservant (booker), puis au
     * passager réel s'il a une adresse e-mail distincte (sauf si $include_passenger = false).
     *
     * @param array    $contacts          Tableau retourné par get_booking_contacts()
     * @param string   $subject           Objet du message
     * @param callable $build_message_fn  fn( string $recipient_name, string $role ): string
     * @param array    $headers           En-têtes wp_mail()
     * @param bool     $include_passenger Envoyer aussi au passager distinct (défaut : true)
     */
    public static function send_client_emails_for_booking( array $contacts, $subject, $build_message_fn, $headers, $include_passenger = true ) {
        $primary_email = $contacts['primary_email'] ?? '';
        if ( is_email( $primary_email ) ) {
            $body = call_user_func( $build_message_fn, $contacts['primary_name'] ?? 'Client', ! empty( $contacts['has_booker'] ) ? 'booker' : 'passenger' );
            wp_mail( $primary_email, $subject, $body, $headers );
        }

        if ( $include_passenger && ! empty( $contacts['has_booker'] ) ) {
            $passenger_email = $contacts['passenger_email'] ?? '';
            if ( is_email( $passenger_email ) && 0 !== strcasecmp( $passenger_email, $primary_email ) ) {
                $body = call_user_func( $build_message_fn, $contacts['passenger_name'] ?? 'Client', 'passenger' );
                wp_mail( $passenger_email, $subject, $body, $headers );
            }
        }
    }

    /**
     * Construit le bouton HTML WhatsApp pour un numéro donné (vide si absent).
     *
     * @param string $raw_phone  Numéro brut (client, admin ou booker)
     * @param string $label      Libellé du bouton (défaut : 'Whatsapp Us')
     * @param string $margin     Marge CSS du paragraphe conteneur
     * @param bool   $show_phone Afficher la ligne "Phone: ..." au-dessus du bouton
     * @return string
     */
    private static function build_whatsapp_button_html( $raw_phone, $label = 'Whatsapp Us', $margin = '2px 0', $show_phone = true ) {
        $raw_phone = trim( (string) $raw_phone );
        $digits    = preg_replace( '/[^0-9+]/', '', $raw_phone );
        if ( empty( $digits ) ) {
            return '';
        }
        $link       = 'https://wa.me/' . ltrim( $digits, '+' );
        $phone_html = $show_phone
            ? '<span style="display:block; margin-bottom:6px; font-size:13px; color:#334155;">Phone: ' . esc_html( $raw_phone ) . '</span>'
            : '';

        return '<p style="margin: ' . esc_attr( $margin ) . ';">' . $phone_html . '<a href="' . esc_url( $link ) . '" style="background: #25d366; color: #ffffff; padding: 8px 16px; border-radius: 50px; text-decoration: none; font-weight: 800; font-size: 13px; display: inline-block;">' . esc_html( $label ) . '</a></p>';
    }

    /**
     * Checker de vol OAG via AJAX (appelé depuis le checkout).
     * Appelle l'API OAG Flight Info v2 côté serveur (clé secrète jamais exposée au front).
     *
     * POST body : flight_number (ex: AF7306), flight_date (YYYY-MM-DD, optionnel),
     *             flight_direction ('arrival'|'departure', optionnel)
     *
     * Spec API (flight-info-v2.json) : https://api.oag.com/flight-instances?version=v2 (GET /)
     *   - version : v2 (requis par la passerelle OAG)
     *   - FlightNumber : partie numérique uniquement (entier 1..9999)
     *   - CarrierCode : code IATA (2 caractères) ou ICAO (3 lettres)
     *   - DepartureDateTime / ArrivalDateTime : date locale ISO 8601 (YYYY-MM-DD)
     *   - Header : Subscription-Key
     */
    public function handle_check_flight() {
        check_ajax_referer( 'etb_booking_nonce', 'nonce' );

        // Rate limiting : max 20 checks / 10 min par IP
        if ( ! ETB_Security::check_rate_limit( 'check_flight', 20, 600 ) ) {
            wp_send_json_error( array( 'message' => 'Too many flight checks. Please wait.' ) );
        }

        $flight_input     = trim( wp_unslash( $_POST['flight_number'] ?? '' ) );
        $flight_date      = trim( wp_unslash( $_POST['flight_date'] ?? '' ) );
        $flight_direction = sanitize_key( wp_unslash( $_POST['flight_direction'] ?? '' ) );

        if ( empty( $flight_input ) ) {
            wp_send_json_error( array( 'message' => 'Flight number required.' ) );
        }

        // Normaliser : supprimer espaces/tirets, majuscules
        $flight_input = preg_replace( '/[\s\-]+/', '', strtoupper( $flight_input ) );

        // Découper code compagnie (IATA 2 car. alphanum. avec lettre ex: AF, U2, 6E ou ICAO 3 lettres ex: AFR)
        // et numéro (1 à 4 chiffres)
        if ( ! preg_match( '/^([A-Z]{3}|(?=[A-Z0-9]*[A-Z])[A-Z0-9]{2})([0-9]{1,4})$/', $flight_input, $matches ) ) {
            wp_send_json_error( array( 'message' => 'Invalid flight number (e.g. AF7306).' ) );
        }

        $carrier_code = $matches[1];
        $flight_num   = (int) $matches[2];
        if ( $flight_num < 1 ) {
            wp_send_json_error( array( 'message' => 'Invalid flight number (e.g. AF7306).' ) );
        }

        // Récupération de la clé API OAG (côté serveur uniquement)
        $gen_settings = get_option( 'etb_general_settings', array() );
        $api_key      = ! empty( $gen_settings['oag_api_key'] ) ? $gen_settings['oag_api_key'] : '';

        if ( empty( $api_key ) ) {
            wp_send_json_error( array( 'message' => 'OAG API key not configured in ETB settings.' ) );
        }

        // Date : aujourd'hui si absente ou invalide (format YYYY-MM-DD)
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $flight_date ) ) {
            $flight_date = current_time( 'Y-m-d' );
        }

        // Paramètre de date prioritaire selon le sens du transfert (arrivée = ArrivalDateTime, départ = DepartureDateTime)
        $primary_date_param  = ( 'arrival' === $flight_direction ) ? 'ArrivalDateTime' : 'DepartureDateTime';
        $fallback_date_param = ( 'arrival' === $flight_direction ) ? 'DepartureDateTime' : 'ArrivalDateTime';

        $query_oag = function ( $date_param ) use ( $flight_num, $carrier_code, $flight_date, $api_key ) {
            $oag_url = add_query_arg( array(
                'version'      => 'v2',
                'FlightNumber' => $flight_num,
                'CarrierCode'  => $carrier_code,
                $date_param    => $flight_date,
                'CodeType'     => 'IATA,ICAO,FAA',
                'Content'      => 'Status',
                'Limit'        => 1,
            ), 'https://api.oag.com/flight-instances' );

            return wp_remote_get( $oag_url, array(
                'headers' => array(
                    'Accept'           => 'application/json',
                    'Subscription-Key' => $api_key,
                ),
                'timeout' => 15,
            ) );
        };

        $response = $query_oag( $primary_date_param );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => 'Connection error to OAG API: ' . $response->get_error_message() ) );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        // Repli sur l'autre filtre de date si aucun vol trouvé (ex: vol de nuit ou horaire local)
        if ( ( ( $code >= 200 && $code < 300 && empty( $data['data'] ) ) || 404 === (int) $code ) ) {
            $fallback_response = $query_oag( $fallback_date_param );
            if ( ! is_wp_error( $fallback_response ) ) {
                $fb_code = wp_remote_retrieve_response_code( $fallback_response );
                $fb_body = wp_remote_retrieve_body( $fallback_response );
                $fb_data = json_decode( $fb_body, true );
                if ( $fb_code >= 200 && $fb_code < 300 && ! empty( $fb_data['data'] ) ) {
                    $code = $fb_code;
                    $body = $fb_body;
                    $data = $fb_data;
                }
            }
        }

        if ( 404 === (int) $code ) {
            wp_send_json_error( array(
                'message' => "We couldn't find this flight on this date.",
                'subtitle' => 'The same flight can have different codes (for example, EasyJet uses EZS, EJU or U2). Try another code, or continue: we\'ll still check your arrival with the airline.',
                'debug'   => substr( wp_strip_all_tags( $body ), 0, 300 ),
            ) );
        }

        if ( $code < 200 || $code >= 300 ) {
            $api_msg = is_array( $data ) && ! empty( $data['message'] ) ? ' ' . sanitize_text_field( $data['message'] ) : '';
            wp_send_json_error( array(
                'message' => 'OAG API error (HTTP ' . $code . ').' . $api_msg,
                'debug'   => substr( wp_strip_all_tags( $body ), 0, 300 ),
            ) );
        }

        if ( ! is_array( $data ) || empty( $data['data'] ) || ! is_array( $data['data'] ) ) {
            wp_send_json_error( array(
                'message' => "We couldn't find this flight on this date.",
                'subtitle' => 'The same flight can have different codes (for example, EasyJet uses EZS, EJU or U2). Try another code, or continue: we\'ll still check your arrival with the airline.',
            ) );
        }

        // OAG retourne { data: [...] }. On prend le premier vol.
        $flight = $data['data'][0] ?? null;
        if ( empty( $flight ) ) {
            wp_send_json_error( array(
                'message' => "We couldn't find this flight on this date.",
                'subtitle' => 'The same flight can have different codes (for example, EasyJet uses EZS, EJU or U2). Try another code, or continue: we\'ll still check your arrival with the airline.',
            ) );
        }

        // Normalisation des champs selon le schéma OAG Flight Info v2 (flight-info-v2.json)
        $dep     = ! empty( $flight['departure'] ) && is_array( $flight['departure'] ) ? $flight['departure'] : array();
        $arr     = ! empty( $flight['arrival'] ) && is_array( $flight['arrival'] ) ? $flight['arrival'] : array();
        $carrier = ! empty( $flight['carrier'] ) && is_array( $flight['carrier'] ) ? $flight['carrier'] : array();
        $acType  = ! empty( $flight['aircraftType'] ) && is_array( $flight['aircraftType'] ) ? $flight['aircraftType'] : array();
        $status  = ! empty( $flight['statusDetails'] ) && is_array( $flight['statusDetails'] )
            ? $flight['statusDetails'][0] : array();

        $carrier_display = ! empty( $carrier['iata'] ) ? $carrier['iata'] : ( ! empty( $carrier['icao'] ) ? $carrier['icao'] : $carrier_code );
        $dep_airport     = ! empty( $dep['airport'] ) && is_array( $dep['airport'] ) ? $dep['airport'] : array();
        $arr_airport     = ! empty( $arr['airport'] ) && is_array( $arr['airport'] ) ? $arr['airport'] : array();
        $st_dep          = ! empty( $status['departure'] ) && is_array( $status['departure'] ) ? $status['departure'] : array();
        $st_arr          = ! empty( $status['arrival'] ) && is_array( $status['arrival'] ) ? $status['arrival'] : array();

        $actual_dep_local = '';
        if ( ! empty( $st_dep['actualTime']['outGate']['local'] ) ) {
            $actual_dep_local = $st_dep['actualTime']['outGate']['local'];
        } elseif ( ! empty( $st_dep['actualTime']['offGround']['local'] ) ) {
            $actual_dep_local = $st_dep['actualTime']['offGround']['local'];
        } elseif ( ! empty( $st_dep['estimatedTime']['outGate']['local'] ) ) {
            $actual_dep_local = $st_dep['estimatedTime']['outGate']['local'];
        } elseif ( ! empty( $st_dep['estimatedTime']['offGround']['local'] ) ) {
            $actual_dep_local = $st_dep['estimatedTime']['offGround']['local'];
        }

        $actual_arr_local = '';
        if ( ! empty( $st_arr['actualTime']['inGate']['local'] ) ) {
            $actual_arr_local = $st_arr['actualTime']['inGate']['local'];
        } elseif ( ! empty( $st_arr['actualTime']['onGround']['local'] ) ) {
            $actual_arr_local = $st_arr['actualTime']['onGround']['local'];
        } elseif ( ! empty( $st_arr['estimatedTime']['inGate']['local'] ) ) {
            $actual_arr_local = $st_arr['estimatedTime']['inGate']['local'];
        } elseif ( ! empty( $st_arr['estimatedTime']['onGround']['local'] ) ) {
            $actual_arr_local = $st_arr['estimatedTime']['onGround']['local'];
        }

        $actual_ac_iata = ! empty( $status['equipment']['actualAircraftType']['iata'] ) ? $status['equipment']['actualAircraftType']['iata'] : '';

        $dep_timeliness = ! empty( $st_dep['actualTime']['outGateTimeliness'] )
            ? $st_dep['actualTime']['outGateTimeliness']
            : ( $st_dep['estimatedTime']['outGateTimeliness'] ?? '' );
        $dep_variation  = ! empty( $st_dep['actualTime']['outGateVariation'] )
            ? $st_dep['actualTime']['outGateVariation']
            : ( $st_dep['estimatedTime']['outGateVariation'] ?? '' );

        $arr_timeliness = ! empty( $st_arr['actualTime']['inGateTimeliness'] )
            ? $st_arr['actualTime']['inGateTimeliness']
            : ( $st_arr['estimatedTime']['inGateTimeliness'] ?? '' );
        $arr_variation  = ! empty( $st_arr['actualTime']['inGateVariation'] )
            ? $st_arr['actualTime']['inGateVariation']
            : ( $st_arr['estimatedTime']['inGateVariation'] ?? '' );

        $diversion_airport = $status['diversionAirport']['iata']
            ?? $status['diversionAirport']['icao']
            ?? $status['diversionAirport']['faa']
            ?? '';

        $result = array(
            'flight_number'   => ! empty( $flight['flightNumber'] ) ? $carrier_display . $flight['flightNumber'] : $flight_input,
            'airline_iata'    => $carrier_display,
            'airline_name'    => '',
            'origin_iata'     => $dep_airport['iata'] ?? $dep_airport['icao'] ?? $dep_airport['faa'] ?? '',
            'origin_name'     => '',
            'origin_terminal' => ! empty( $st_dep['actualTerminal'] ) ? $st_dep['actualTerminal'] : ( $dep['terminal'] ?? '' ),
            'dest_iata'       => $arr_airport['iata'] ?? $arr_airport['icao'] ?? $arr_airport['faa'] ?? '',
            'dest_name'       => '',
            'dest_terminal'   => ! empty( $st_arr['actualTerminal'] ) ? $st_arr['actualTerminal'] : ( $arr['terminal'] ?? '' ),
            'scheduled_departure' => ! empty( $dep['date']['local'] ) && ! empty( $dep['time']['local'] )
                ? $dep['date']['local'] . ' ' . $dep['time']['local']
                : '',
            'scheduled_arrival'   => ! empty( $arr['date']['local'] ) && ! empty( $arr['time']['local'] )
                ? $arr['date']['local'] . ' ' . $arr['time']['local']
                : '',
            'actual_departure'    => $actual_dep_local,
            'actual_arrival'      => $actual_arr_local,
            'timeliness_departure'=> $dep_timeliness,
            'variation_departure' => $dep_variation,
            'timeliness_arrival'  => $arr_timeliness,
            'variation_arrival'   => $arr_variation,
            'irregular_operation' => $status['irregularOperationType'] ?? '',
            'diversion_type'      => $status['diversionType'] ?? '',
            'diversion_airport'   => $diversion_airport,
            'baggage'             => $st_arr['baggage'] ?? '',
            'status'              => ! empty( $status['state'] ) ? $status['state'] : '',
            'status_description'  => ! empty( $status['state'] ) ? $status['state'] : '',
            'aircraft_type'       => $actual_ac_iata ? $actual_ac_iata : ( $acType['iata'] ?? $acType['icao'] ?? '' ),
            'gate_departure'      => ! empty( $st_dep['gate'] ) ? $st_dep['gate'] : '',
            'gate_arrival'        => ! empty( $st_arr['gate'] ) ? $st_arr['gate'] : '',
            'schedule_instance_key' => ! empty( $flight['scheduleInstanceKey'] ) ? $flight['scheduleInstanceKey'] : '',
        );

        wp_send_json_success( array(
            'flight' => $result,
            'raw'    => $data,
        ) );
    }

}