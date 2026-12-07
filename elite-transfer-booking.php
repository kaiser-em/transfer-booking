<?php
/**
 * Plugin Name: Elite Transfer Booking
 * Plugin URI: 
 * Description: Transferts privés : widget de réservation, checkout et paiement (Stripe / dispatch).
 * Version:     1.4.5
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author:      Reich C
 * License:     GPL-2.0-or-later
 * Text Domain: elite-transfer-booking
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// Garde anti-collision : les deux plugins Elite (Circuit / Transfer) partagent le même moteur
// (mêmes classes ETB_*). Un seul des deux peut être actif sur un même site.
if ( defined( 'ETB_VERSION' ) ) {
    add_action( 'admin_notices', function () {
        echo '<div class="notice notice-error"><p><strong>Elite Booking :</strong> un autre plugin Elite (Circuit ou Transfer) utilisant le même moteur est déjà actif. Désactivez-en un des deux.</p></div>';
    } );
} else {

define( 'ETB_VERSION', '1.4.5' );
define( 'ETB_PATH', plugin_dir_path( __FILE__ ) );
define( 'ETB_URL', plugin_dir_url( __FILE__ ) );
define( 'ETB_TRANSIENT_PREFIX', 'etb_v1_' );

class Elite_Transfer_Booking {

    private static $instance = null;

    /**
     * Retourne l'URL de la page contenant le shortcode [etb_transfer].
     * Priorité : réglage explicite > détection automatique (cache 1h) > accueil.
     */
    public static function get_transfer_page_url() {
        $settings = get_option( 'etb_general_settings', array() );

        if ( ! empty( $settings['transfer_page_url'] ) ) {
            return $settings['transfer_page_url'];
        }

        $cached = get_transient( 'etb_transfer_page_url' );
        if ( ! empty( $cached ) ) {
            return $cached;
        }
        if ( 'none' === get_transient( 'etb_transfer_page_url_miss' ) ) {
            return home_url( '/' ); // cache négatif (15 min) : évite le scan de 100 pages à chaque requête
        }

        $candidates = get_posts( array(
            'post_type'      => 'page',
            'post_status'    => 'publish',
            'posts_per_page' => 100,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ) );

        foreach ( $candidates as $page_id ) {
            $content = (string) get_post_field( 'post_content', $page_id );

            // Shortcode classique / Gutenberg
            if ( false !== strpos( $content, 'etb_transfer' ) ) {
                $url = get_permalink( $page_id );
                set_transient( 'etb_transfer_page_url', $url, HOUR_IN_SECONDS );
                return $url;
            }

            // Elementor stocke le contenu dans une métadonnée
            $elementor = get_post_meta( $page_id, '_elementor_data', true );
            if ( ! empty( $elementor ) && false !== strpos( (string) $elementor, 'etb_transfer' ) ) {
                $url = get_permalink( $page_id );
                set_transient( 'etb_transfer_page_url', $url, HOUR_IN_SECONDS );
                return $url;
            }
        }

        set_transient( 'etb_transfer_page_url_miss', 'none', 15 * MINUTE_IN_SECONDS );
        return home_url( '/' );
    }

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    

        public function enqueue_public_assets() {
        // 1. Vérifier qu'on est sur une page (et non une archive ou une 404)
        if ( ! is_singular() ) {
            return;
        }

        global $post;
        $has_shortcode = false;

        if ( is_a( $post, 'WP_Post' ) ) {
            // A. Détection classique dans le contenu (Gutenberg / Classic Editor)
            $shortcodes = array( 'etb_transfer', 'etb_price_checker', 'etb_checkout', 'etb_payment' );
            foreach ( $shortcodes as $sc ) {
                if ( has_shortcode( $post->post_content, $sc ) ) {
                    $has_shortcode = true;
                    break;
                }
            }

            // B. Détection dans les blocs Gutenberg (si présents)
            if ( ! $has_shortcode && function_exists( 'has_block' ) ) {
                foreach ( $shortcodes as $sc ) {
                    if ( has_block( 'core/shortcode', $post->post_content ) && strpos( $post->post_content, '[' . $sc ) !== false ) {
                        $has_shortcode = true;
                        break;
                    }
                }
            }

            // C. Détection spécifique pour Elementor (car le contenu est dans une meta donnée)
            if ( ! $has_shortcode && did_action( 'elementor/loaded' ) ) {
                $elementor_data = get_post_meta( $post->ID, '_elementor_data', true );
                if ( $elementor_data && (
                    strpos( $elementor_data, 'etb_transfer' ) !== false || 
                    strpos( $elementor_data, 'etb_price_checker' ) !== false || 
                    strpos( $elementor_data, 'etb_checkout' ) !== false || 
                    strpos( $elementor_data, 'etb_payment' ) !== false 
                ) ) {
                    $has_shortcode = true;
                }
            }
        }

        // 2. Si aucun de nos shortcodes n'est présent, on s'arrête ici (Zéro impact sur le reste du site)
        if ( ! $has_shortcode ) {
            return;
        }

        // 3. À partir d'ici, c'est VOTRE CODE ACTUEL (qui ne s'exécutera que sur les bonnes pages)
        
        // Ré-enregistrement sécurisé de dashicons si le thème l'a déchargé
        if ( ! wp_style_is( 'dashicons', 'registered' ) ) {
            wp_register_style( 'dashicons', includes_url( 'css/dashicons.min.css' ), array(), false, 'all' );
        }
        wp_enqueue_style( 'dashicons' );

        // 2. Module socle : Tokens globaux (ZÉRO dépendance bloquante)
        wp_enqueue_style( 'etb-tokens', ETB_URL . 'public/css/modules/etb-tokens.css', array(), ETB_VERSION );

        // 3. Modules thématiques (liés uniquement aux tokens internes, jamais aux scripts du thème)
        wp_enqueue_style( 'intl-tel-input-style', ETB_URL . 'public/css/intlTelInput.min.css', array(), '18.2.1' );
        wp_enqueue_style( 'etb-transfer-widget', ETB_URL . 'public/css/modules/etb-transfer-widget.css', array( 'etb-tokens' ), ETB_VERSION );
        // Flatpickr — calendrier de date pour le champ #etb-quick-date (widget rapide), apparence par defaut
        wp_enqueue_style( 'etb-flatpickr', ETB_URL . 'public/css/flatpickr.min.css', array(), ETB_VERSION );
       
        wp_enqueue_style( 'etb-checkout', ETB_URL . 'public/css/modules/etb-checkout.css', array( 'etb-tokens', 'intl-tel-input-style' ), ETB_VERSION );
        wp_enqueue_style( 'etb-payment', ETB_URL . 'public/css/modules/etb-payment.css', array( 'etb-tokens' ), ETB_VERSION );

        // Couche de thème unifiée (fond glass auto-portant, notices, scrollbars) — chargée en DERNIER
        wp_enqueue_style( 'etb-theme', ETB_URL . 'public/css/modules/etb-theme.css', array( 'etb-tokens', 'etb-transfer-widget', 'etb-checkout', 'etb-payment' ), ETB_VERSION );
        // Price Checker [etb_price_checker] — surcharges propres à la variante (chargé après le thème)
        wp_enqueue_style( 'etb-price-checker', ETB_URL . 'public/css/modules/etb-price-checker.css', array( 'etb-theme' ), ETB_VERSION );
        
        $gen_settings    = get_option( 'etb_general_settings', array() );
        $currency_symbol = ! empty( $gen_settings['currency'] ) ? sanitize_text_field( $gen_settings['currency'] ) : '€';
        $provider        = ! empty( $gen_settings['address_provider'] ) ? sanitize_text_field( $gen_settings['address_provider'] ) : 'google';
        $google_key      = ! empty( $gen_settings['google_maps_api_key'] ) ? sanitize_text_field( trim( $gen_settings['google_maps_api_key'] ) ) : '';
        $mapbox_token    = ! empty( $gen_settings['mapbox_token'] ) ? sanitize_text_field( trim( $gen_settings['mapbox_token'] ) ) : '';

        // Chargement du script officiel Google Maps Places uniquement si Google est sélectionné (Langue : Anglais)
        if ( 'google' === $provider && ! empty( $google_key ) ) {
            wp_enqueue_script( 'google-maps-places', 'https://maps.googleapis.com/maps/api/js?key=' . rawurlencode( $google_key ) . '&libraries=places&language=en', array(), null, true );
        }

        $script_deps = array( 'intl-tel-input-script' );

        // Chargement de la librairie officielle Stripe.js si activée
        $stripe_enabled = ! empty( $gen_settings['stripe_enabled'] ) && '1' === $gen_settings['stripe_enabled'];
        $stripe_pk      = ! empty( $gen_settings['stripe_publishable_key'] ) ? trim( $gen_settings['stripe_publishable_key'] ) : '';

        if ( $stripe_enabled && ! empty( $stripe_pk ) ) {
            // Stripe.js — version non épinglée pour éviter les blocages 403 sur certaines versions datées
            wp_enqueue_script( 'stripe-js', 'https://js.stripe.com/v3/', array(), null, true );
            $script_deps[] = 'stripe-js';
        }

        // Librairie internationale de téléphone (245 pays)
        wp_enqueue_script( 'intl-tel-input-script', ETB_URL . 'public/js/intlTelInputWithUtils.min.js', array(), '18.2.1', true );

        // Flatpickr — calendrier de date pour le champ #etb-quick-date (widget rapide), apparence par defaut
        wp_enqueue_script( 'etb-flatpickr', ETB_URL . 'public/js/flatpickr.min.js', array(), ETB_VERSION, true );

        // Front-end JS découpé par fonction (voir public/js/README.md).
        // L'ORDRE de cette liste est important : chaque fichier dépend du précédent (chaîne de
        // dépendances WordPress). Le premier garde le handle historique « etb-booking-script »,
        // qui porte les variables etbAjax / etbI18n (wp_localize_script plus bas).
        $js_modules = array(
            'core/namespace',
            'core/error-shield',
            'core/utils',
            'core/kymark-price',
            'core/theme-detector',
            'quick/01-dom',
            'quick/02-auto-price',
            'quick/03-fleet-dom',
            'quick/04-multi-trip-toggle',
            'quick/05-state-urgency',
            'quick/06-form-inputs',
            'quick/07-time-picker',
            'quick/08-address-autocomplete',
            'quick/09-mode-switch',
            'quick/10-fleet-pricing',
            'quick/11-show-prices',
            'quick/12-car-selection',
            'quick/13-trips-cart',
            'quick/14-book-now',
            'quick/15-session-restore',
            'quick/16-price-checker',
            'quick/init',
            'checkout/01-dom',
            'checkout/02-phone-intl',
            'checkout/03-dom-summary',
            'checkout/04-pricing',
            'checkout/05-handoff',
            'checkout/06-tip-ui',
            'checkout/07-passenger-booker',
            'checkout/08-legs',
            'checkout/09-counters',
            'checkout/10-card-country',
            'checkout/11-order-dispatch',
            'checkout/12-submit',
            'checkout/13-bags-modal',
            'checkout/16-occasion-select',
            'checkout/17-sticky-summary',
            'checkout/init',
            'payment/01-dom',
            'payment/02-country-select',
            'payment/03-tabs',
            'payment/04-tip',
            'payment/05-stripe-elements',
            'payment/06-wallet',
            'payment/07-card-payment',
            'payment/init',
            'bootstrap/start',
            'bootstrap/return-to-booking',
            'bootstrap/checkout-persist',
            'checkout/14-flight-checker',
        );
        $prev_handle = '';
        foreach ( $js_modules as $index => $module ) {
            $handle      = ( 0 === $index ) ? 'etb-booking-script' : 'etb-js-' . str_replace( '/', '-', $module );
            $handle_deps = ( 0 === $index ) ? $script_deps : array( $prev_handle );
            wp_enqueue_script( $handle, ETB_URL . 'public/js/' . $module . '.js', $handle_deps, ETB_VERSION, true );
            $prev_handle = $handle;
        }

       

        // Transmission des variables sécurisées à JavaScript
        wp_localize_script( 'etb-booking-script', 'etbAjax', array(
            'ajax_url'          => admin_url( 'admin-ajax.php' ),
            'nonce'             => wp_create_nonce( 'etb_booking_nonce' ),
            'currency'          => $currency_symbol,
            'address_provider'  => $provider,
            'google_key'        => $google_key,
            'mapbox_token'      => $mapbox_token,
            'checkout_url'      => ! empty( $gen_settings['checkout_page_url'] ) ? esc_url( $gen_settings['checkout_page_url'] ) : '',
            'transfer_url'      => ! empty( $gen_settings['transfer_page_url'] ) ? esc_url( $gen_settings['transfer_page_url'] ) : Elite_Transfer_Booking::get_transfer_page_url(),
            // Contexte d'édition transmis de page en page (paiement → checkout → transfert)
            // afin de mettre à jour la réservation existante au lieu d'en créer une nouvelle.
            'edit_ref'          => ! empty( $_GET['edit_ref'] ) ? sanitize_key( wp_unslash( $_GET['edit_ref'] ) ) : '',
            'edit_nonce'        => ! empty( $_GET['edit_nonce'] ) ? sanitize_key( wp_unslash( $_GET['edit_nonce'] ) ) : '',
            'home_url'          => esc_url( home_url( '/' ) ),
            'company_whatsapp'  => ! empty( $gen_settings['company_whatsapp'] ) ? preg_replace( '/[^0-9]/', '', $gen_settings['company_whatsapp'] ) : '',
            'admin_email'       => ! empty( $gen_settings['admin_email'] ) && is_email( $gen_settings['admin_email'] ) ? sanitize_email( $gen_settings['admin_email'] ) : get_option( 'admin_email' ),
            'stripe_enabled'    => $stripe_enabled ? '1' : '0',
            'stripe_pk'         => $stripe_pk,
            'enable_multibooking' => ! empty( $gen_settings['enable_multibooking'] ) && '1' === $gen_settings['enable_multibooking'] ? '1' : '0',
            'min_delay_hours'   => function_exists( 'etb_get_min_delay_hours' ) ? etb_get_min_delay_hours() : ( ! empty( $gen_settings['min_delay'] ) ? absint( $gen_settings['min_delay'] ) : 24 ),
        ) );

        // Dictionnaire de traduction frontend (FR si la langue du site est FR, sinon EN)
        wp_localize_script( 'etb-booking-script', 'etbI18n', ETB_I18n::js_payload() );
    }
    
    private function __construct() {
        $this->load_dependencies();
        $this->instantiate_modules();
        $this->init_hooks();
    }

    private function load_dependencies() {
         require_once ETB_PATH . 'includes/class-etb-limoexpress.php'; // <-- AJOUT DE CETTE LIGNE
         require_once ETB_PATH . 'includes/class-etb-stripe.php'; // <-- Connecteur Stripe autonome
         require_once ETB_PATH . 'includes/class-etb-dispatcher-manager.php'; // <-- AJOUT DE CETTE LIGNE
         require_once ETB_PATH . 'includes/class-etb-kymark.php'; // <-- Intégration Kymark (squelette)
        require_once ETB_PATH . 'includes/class-etb-security.php';
        require_once ETB_PATH . 'includes/class-etb-cpt-manager.php';
        require_once ETB_PATH . 'includes/class-etb-settings.php';
        
        require_once ETB_PATH . 'includes/class-etb-pricing-engine.php';
        require_once ETB_PATH . 'includes/class-etb-meta-manager.php';
        require_once ETB_PATH . 'includes/class-etb-vehicle-labels.php';
        require_once ETB_PATH . 'includes/class-etb-ajax.php';
        require_once ETB_PATH . 'includes/class-etb-logger.php';
        require_once ETB_PATH . 'includes/class-etb-shortcode.php';
        require_once ETB_PATH . 'includes/class-etb-i18n.php';
        require_once ETB_PATH . 'includes/class-etb-import-export.php';
        require_once ETB_PATH . 'includes/class-etb-template-helpers.php';
    }

    private function init_hooks() {
    add_action( 'init', array( $this, 'register_cpts' ), 0 );
    add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_public_assets' ), 99 );
    add_action( 'template_redirect', array( $this, 'maybe_disable_page_cache' ), 1 );
}

    /**
     * Les pages checkout/paiement affichent des données personnelles et des jetons en URL :
     * on empêche leur mise en cache (navigateur, CDN, plugins de cache de page).
     */
    public function maybe_disable_page_cache() {
        if ( ! is_singular() ) {
            return;
        }
        $post = get_queried_object();
        if ( ! $post || empty( $post->post_content ) ) {
            return;
        }
        $content = (string) $post->post_content;
        if ( false === strpos( $content, 'etb_checkout' ) && false === strpos( $content, 'etb_payment' ) ) {
            $elementor = (string) get_post_meta( $post->ID, '_elementor_data', true );
            if ( false === strpos( $elementor, 'etb_checkout' ) && false === strpos( $elementor, 'etb_payment' ) ) {
                return;
            }
        }
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }
        nocache_headers();
    }

    public function register_cpts() {
        $cpt_manager = new ETB_CPT_Manager();
        $cpt_manager->register_all_cpts();
    }

    public function instantiate_modules() {
        new ETB_Settings();
        new ETB_Meta_Manager();
        new ETB_Pricing_Engine();
        new ETB_Ajax();
        new ETB_Shortcode();
        new ETB_Import_Export();
        
        // Branchement du module LimoExpress sur la Prise Universelle ETB
        if ( class_exists( 'ETB_LimoExpress' ) ) {
            ETB_LimoExpress::init_hooks();
        }

        // Branchement du module Kymark sur la Prise Universelle ETB
        if ( class_exists( 'ETB_Kymark' ) ) {
            ETB_Kymark::init_hooks();
        }
    }

}


// Activation / Désactivation avec flush des permaliens
function etb_activate_plugin() {
    $cpt_manager = new ETB_CPT_Manager();
    $cpt_manager->register_all_cpts();
    flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'etb_activate_plugin' );

function etb_deactivate_plugin() {
    // wp_clear_scheduled_hook() sans arguments ne retire pas les événements planifiés avec un booking_id en argument
    if ( function_exists( 'wp_unschedule_hook' ) ) {
        wp_unschedule_hook( 'etb_check_abandoned_payment' );
    }
    flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'etb_deactivate_plugin' );

// Lancement
function etb_init_app() {
    return Elite_Transfer_Booking::get_instance();
}
etb_init_app();

}
