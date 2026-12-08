<?php
if ( ! defined( 'ABSPATH' ) ) exit;

$gen_settings = get_option( 'etb_general_settings', array() );
$currency     = ! empty( $gen_settings['currency'] ) ? sanitize_text_field( $gen_settings['currency'] ) : '€';

$vehicles = get_posts( array(
    'post_type'   => 'tour_vehicle',
    'post_status' => 'publish',
    'numberposts' => -1,
    'orderby'     => 'menu_order',
    'order'       => 'ASC',
) );

$today_str   = current_time( 'Y-m-d' );
$tomorrow_ts = strtotime( '+1 day', current_time( 'timestamp' ) );
$tomorrow_str= date( 'Y-m-d', $tomorrow_ts );

// Date de demain localisée selon la langue du site (mois FR ou EN automatiquement)
$tomorrow_display = class_exists( 'ETB_I18n' ) ? ETB_I18n::date( 'd M Y', $tomorrow_ts ) : date( 'd M Y', $tomorrow_ts );

// L'heure n'est PAS pré-remplie par défaut (doit être choisie par le client)
$now_time = '';

// Price Checker : pas de pré-remplissage depuis un devis (le retour checkout -> édition se fait sur la page [etb_transfer]).
$etb_tf_ref = $etb_tf_pickup = $etb_tf_dropoff = $etb_tf_date = $etb_tf_time = '';
$etb_tf_pickup_lat = $etb_tf_pickup_lng = $etb_tf_dropoff_lat = $etb_tf_dropoff_lng = '';
$etb_tf_duration = 4;
?>

<div class="etb-quick-widget etb-price-checker" id="etb-quick-widget-app" data-etb-variant="price-checker">
    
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


    <!-- TITRE ANIMÉ STYLE AI STUDIO (THINKING SHIMMER) -->
    <div class="etb-quick-title-wrapper">
        
        <h2 class="etb-quick-title-thinking"><?php echo esc_html( ETB_I18n::t( 'Price Checker' ) ); ?></h2>
    </div>

    <!-- 1. CONTRÔLES SUPÉRIEURS (Bascule Multi-Trajets & Mode de Réservation) -->
    <div class="etb-quick-top-controls">
        
        <!-- Espace vide à gauche (pas de Multi-Trips dans le Price Checker) : garde la capsule parfaitement centrée -->
        <div class="etb-quick-top-spacer"></div>

        <!-- Capsule Noire (One way / By the hour) au CENTRE -->
        <div class="etb-quick-mode-capsule">
            <button type="button" class="etb-quick-mode-btn active" data-mode="transfer">
                <span><?php echo esc_html( ETB_I18n::t( 'One way' ) ); ?></span>
            </button>
            <button type="button" class="etb-quick-mode-btn" data-mode="hourly">
                <span><?php echo esc_html( ETB_I18n::t( 'Hourly' ) ); ?></span>
            </button>
        </div>

        <!-- Espace vide à droite pour un centrage absolu parfait -->
        <div class="etb-quick-top-spacer"></div>
    </div>

    <!-- 2. BARRE HORIZONTALE FLOTTANTE (GLASSMORPHISM BLACKLANE) -->
    <div class="etb-quick-glass-bar etb-initial-border">

        <!-- Mobile : dès que les véhicules s'affichent, la barre se réduit à cette seule ligne.
             Un tap déplie tous les champs pour les modifier, un second les replie. -->
        <button type="button" class="etb-pc-details-toggle" aria-expanded="false" aria-controls="etb-pc-details">
            <span class="etb-pc-acc-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h4L20 8a2.83 2.83 0 0 0-4-4L4 16z"></path><path d="M13.5 6.5l4 4"></path></svg>
            </span>
            <span class="etb-pc-details-title"><?php echo esc_html( ETB_I18n::t( 'Edit trip details' ) ); ?></span>
            <span class="etb-pc-acc-chevron" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </span>
        </button>

        <div class="etb-pc-details" id="etb-pc-details">
        <div class="etb-pc-details-inner">
        
        <!-- Colonne 1 : Lieu de départ -->
        <div class="etb-quick-col" id="etb-quick-pickup-col">
            <div class="etb-pc-acc-head">
                <span class="etb-pc-acc-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                </span>
                <span class="etb-pc-acc-label"><?php echo esc_html( ETB_I18n::t( 'Pickup location' ) ); ?></span>
            </div>
            <span class="etb-quick-label"><?php echo esc_html( ETB_I18n::t( 'Pickup location' ) ); ?></span>
            <div class="etb-pc-acc-body">
                <div class="etb-pc-acc-body-inner">
            <div class="etb-quick-input-wrap">
                <input type="text" name="etb_quick_pickup" id="etb-quick-pickup" value="<?php echo esc_attr( $etb_tf_pickup ); ?>" placeholder="<?php echo esc_attr( ETB_I18n::t( 'Address, airport, hotel...' ) ); ?>" autocomplete="off" class="etb-quick-input">
                <span class="etb-quick-input-loader" style="display: none;"></span>
                <button type="button" class="etb-quick-clear-btn" id="etb-quick-clear-pickup" aria-label="<?php echo esc_attr( ETB_I18n::t( 'Clear' ) ); ?>" style="display: none;">
                    <svg viewBox="0 0 24 24" width="11" height="11" stroke="currentColor" stroke-width="2.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>
                </div>
            </div>
            <input type="hidden" name="etb_quick_pickup_lat" id="etb-quick-pickup-lat" value="<?php echo esc_attr( $etb_tf_pickup_lat ); ?>">
            <input type="hidden" name="etb_quick_pickup_lng" id="etb-quick-pickup-lng" value="<?php echo esc_attr( $etb_tf_pickup_lng ); ?>">
            <?php if ( ! empty( $etb_tf_ref ) ) : ?>
            <input type="hidden" name="etb_quick_ref" id="etb-quick-ref" value="<?php echo esc_attr( $etb_tf_ref ); ?>">
            <?php endif; ?>
            <div class="etb-quick-suggestions-box" id="etb-quick-pickup-suggestions" style="display: none;"></div>
        </div>

        <!-- Colonne 2 : Lieu de dépose (Mode Trajet simple) -->
        <div class="etb-quick-col" id="etb-quick-dropoff-col">
            <div class="etb-pc-acc-head">
                <span class="etb-pc-acc-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"></path><line x1="4" y1="22" x2="4" y2="15"></line></svg>
                </span>
                <span class="etb-pc-acc-label"><?php echo esc_html( ETB_I18n::t( 'Drop-off location' ) ); ?></span>
            </div>
            <span class="etb-quick-label"><?php echo esc_html( ETB_I18n::t( 'Drop-off location' ) ); ?></span>
            <div class="etb-pc-acc-body">
                <div class="etb-pc-acc-body-inner">
            <div class="etb-quick-input-wrap">
                <input type="text" name="etb_quick_dropoff" id="etb-quick-dropoff" value="<?php echo esc_attr( $etb_tf_dropoff ); ?>" placeholder="<?php echo esc_attr( ETB_I18n::t( 'Address, airport, hotel...' ) ); ?>" autocomplete="off" class="etb-quick-input">
                <span class="etb-quick-input-loader" style="display: none;"></span>
                <button type="button" class="etb-quick-clear-btn" id="etb-quick-clear-dropoff" aria-label="<?php echo esc_attr( ETB_I18n::t( 'Clear' ) ); ?>" style="display: none;">
                    <svg viewBox="0 0 24 24" width="11" height="11" stroke="currentColor" stroke-width="2.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>
                </div>
            </div>
            <input type="hidden" name="etb_quick_dropoff_lat" id="etb-quick-dropoff-lat" value="<?php echo esc_attr( $etb_tf_dropoff_lat ); ?>">
            <input type="hidden" name="etb_quick_dropoff_lng" id="etb-quick-dropoff-lng" value="<?php echo esc_attr( $etb_tf_dropoff_lng ); ?>">
            <div class="etb-quick-suggestions-box" id="etb-quick-dropoff-suggestions" style="display: none;"></div>
        </div>



        <div class="etb-quick-divider"></div>

        <!-- Colonne 3 : Date par défaut sur DEMAIN -->
        <div class="etb-quick-col etb-col-date" id="etb-quick-date-col" style="cursor: pointer;">
            <div class="etb-pc-acc-head">
                <span class="etb-pc-acc-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                </span>
                <span class="etb-pc-acc-label"><?php echo esc_html( ETB_I18n::t( 'Date' ) ); ?></span>
            </div>
            <span class="etb-quick-label"><?php echo esc_html( ETB_I18n::t( 'Date' ) ); ?></span>
            <div class="etb-pc-acc-body">
                <div class="etb-pc-acc-body-inner">
            <div class="etb-quick-date-wrapper">
                <span class="etb-quick-date-display" id="etb-quick-date-text"><?php echo esc_html( ETB_I18n::t( 'Select a date' ) ); ?></span>
                <input type="text" name="etb_quick_date" id="etb-quick-date" value="<?php echo esc_attr( $etb_tf_date ); ?>" min="<?php echo esc_attr( $today_str ); ?>" autocomplete="off">
            </div>
                </div>
            </div>
        </div>

        <!-- Colonne 4 : Heure format 12h (AM / PM) avec crans de 5 min -->
        <div class="etb-quick-col etb-col-time" id="etb-quick-time-col" style="cursor: pointer; position: relative;">
            <div class="etb-pc-acc-head">
                <span class="etb-pc-acc-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"></circle><polyline points="12 7 12 12 15 14"></polyline></svg>
                </span>
                <span class="etb-pc-acc-label"><?php echo esc_html( ETB_I18n::t( 'Start Time *' ) ); ?></span>
            </div>
            <span class="etb-quick-label"><?php echo esc_html( ETB_I18n::t( 'Start Time *' ) ); ?></span>
            <div class="etb-pc-acc-body">
                <div class="etb-pc-acc-body-inner">
            <input type="text" name="etb_quick_time" id="etb-quick-time" value="<?php echo esc_attr( $etb_tf_time ); ?>" placeholder="<?php echo esc_attr( ETB_I18n::t( 'Select time' ) ); ?>" readonly style="cursor: pointer; border: none; outline: none; background: transparent; font-size: 16px; font-weight: 600; color: var(--etb-text-primary, #0d0d0d); text-align: center; width: 100%; padding: 4px 0;">
                </div>
            </div>
            
            <!-- Menu déroulant 12h complet : AM/PM en haut, puis HOUR et MINUTE -->
            <div class="etb-quick-time-picker-popup" id="etb-quick-time-popup" style="display: none;">
                <div class="etb-quick-ampm-capsule">
                    <button type="button" class="etb-ampm-btn" data-val="AM">
                        <svg class="etb-ampm-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                            <path d="M18 12C18 15.3137 15.3137 18 12 18C8.68629 18 6 15.3137 6 12C6 8.68629 8.68629 6 12 6C15.3137 6 18 8.68629 18 12Z" fill="currentColor"/>
                            <path fill-rule="evenodd" clip-rule="evenodd" d="M12 1.25C12.4142 1.25 12.75 1.58579 12.75 2V3C12.75 3.41421 12.4142 3.75 12 3.75C11.5858 3.75 11.25 3.41421 11.25 3V2C11.25 1.58579 11.5858 1.25 12 1.25ZM1.25 12C1.25 11.5858 1.58579 11.25 2 11.25H3C3.41421 11.25 3.75 11.5858 3.75 12C3.75 12.4142 3.41421 12.75 3 12.75H2C1.58579 12.75 1.25 12.4142 1.25 12ZM20.25 12C20.25 11.5858 20.5858 11.25 21 11.25H22C22.4142 11.25 22.75 11.5858 22.75 12C22.75 12.4142 22.4142 12.75 22 12.75H21C20.5858 12.75 20.25 12.4142 20.25 12ZM12 20.25C12.4142 20.25 12.75 20.5858 12.75 21V22C12.75 22.4142 12.4142 22.75 12 22.75C11.5858 22.75 11.25 22.4142 11.25 22V21C11.25 20.5858 11.5858 20.25 12 20.25Z" fill="currentColor"/>
                            <g opacity="0.5">
                                <path d="M4.39838 4.39838C4.69127 4.10549 5.16615 4.10549 5.45904 4.39838L5.85188 4.79122C6.14477 5.08411 6.14477 5.55898 5.85188 5.85188C5.55898 6.14477 5.08411 6.14477 4.79122 5.85188L4.39838 5.45904C4.10549 5.16615 4.10549 4.69127 4.39838 4.39838Z" fill="currentColor"/>
                                <path d="M19.6009 4.39864C19.8938 4.69153 19.8938 5.16641 19.6009 5.4593L19.2081 5.85214C18.9152 6.14503 18.4403 6.14503 18.1474 5.85214C17.8545 5.55924 17.8545 5.08437 18.1474 4.79148L18.5402 4.39864C18.8331 4.10575 19.308 4.10575 19.6009 4.39864Z" fill="currentColor"/>
                                <path d="M18.1474 18.1474C18.4403 17.8545 18.9152 17.8545 19.2081 18.1474L19.6009 18.5402C19.8938 18.8331 19.8938 19.308 19.6009 19.6009C19.308 19.8938 18.8331 19.8938 18.5402 19.6009L18.1474 19.2081C17.8545 18.9152 17.8545 18.4403 18.1474 18.1474Z" fill="currentColor"/>
                                <path d="M5.85188 18.1477C6.14477 18.4406 6.14477 18.9154 5.85188 19.2083L5.45904 19.6012C5.16615 19.8941 4.69127 19.8941 4.39838 19.6012C4.10549 19.3083 4.10549 18.8334 4.39838 18.5405L4.79122 18.1477C5.08411 17.8548 5.55898 17.8548 5.85188 18.1477Z" fill="currentColor"/>
                            </g>
                        </svg>
                        <span>AM</span>
                    </button>
                    <button type="button" class="etb-ampm-btn" data-val="PM">
                        <svg class="etb-ampm-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                            <path d="M12 22C17.5228 22 22 17.5228 22 12C22 11.5373 21.3065 11.4608 21.0672 11.8568C19.9289 13.7406 17.8615 15 15.5 15C11.9101 15 9 12.0899 9 8.5C9 6.13845 10.2594 4.07105 12.1432 2.93276C12.5392 2.69347 12.4627 2 12 2C6.47715 2 2 6.47715 2 12C2 17.5228 6.47715 22 12 22Z" fill="currentColor"/>
                        </svg>
                        <span>PM</span>
                    </button>
                </div>
                <div class="etb-time-alert">Choose AM or PM </div>
                <div class="etb-time-col etb-time-hours">
                    <span class="etb-time-head"><?php echo esc_html( ETB_I18n::t( 'Hour' ) ); ?></span>
                    <div class="etb-time-scroll">
                        <?php for ( $h = 1; $h <= 12; $h++ ) : $h_str = sprintf( '%02d', $h ); ?>
                            <div class="etb-time-opt etb-hour-opt" data-val="<?php echo esc_attr( $h_str ); ?>" tabindex="0" role="option"><?php echo esc_html( $h_str ); ?></div>
                        <?php endfor; ?>
                    </div>
                </div>
                <div class="etb-time-col etb-time-minutes">
                    <span class="etb-time-head"><?php echo esc_html( ETB_I18n::t( 'Minute' ) ); ?></span>
                    <div class="etb-time-scroll">
                        <?php for ( $m = 0; $m < 60; $m += 5 ) : $m_str = sprintf( '%02d', $m ); ?>
                            <div class="etb-time-opt etb-minute-opt" data-val="<?php echo esc_attr( $m_str ); ?>" tabindex="0" role="option"><?php echo esc_html( $m_str ); ?></div>
                        <?php endfor; ?>
                    </div>
                </div>
            </div>
        </div>


        <!-- Colonne 2bis : Durée (Choix dynamique de 3h à 24h) -->
        <div class="etb-quick-col" id="etb-quick-duration-col" style="display: none; position: relative;">
            <div class="etb-pc-acc-head">
                <span class="etb-pc-acc-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 3h10"></path><path d="M7 21h10"></path><path d="M8 3v3.5L12 11l4-4.5V3"></path><path d="M8 21v-3.5L12 13l4 4.5V21"></path></svg>
                </span>
                <span class="etb-pc-acc-label"><?php echo esc_html( ETB_I18n::t( 'Duration' ) ); ?></span>
            </div>
            <span class="etb-quick-label"><?php echo esc_html( ETB_I18n::t( 'Duration' ) ); ?></span>
            <input type="hidden" name="etb_quick_duration" id="etb-quick-duration" value="<?php echo esc_attr( $etb_tf_duration ); ?>">
            
            <div class="etb-pc-acc-body">
                <div class="etb-pc-acc-body-inner">
            <div class="etb-custom-select" id="etb-duration-custom-select">
                <div class="etb-custom-select-trigger">
                    <span>4 <?php echo esc_html( ETB_I18n::t( 'Hours' ) ); ?></span>
                    <i class="dashicons dashicons-arrow-down-alt2"></i>
                </div>
                <div class="etb-custom-select-options">
                    <?php for ( $dur = 3; $dur <= 24; $dur++ ) : ?>
                        <div class="etb-custom-option <?php echo ( 4 === $dur ) ? 'selected' : ''; ?>" data-val="<?php echo esc_attr( $dur ); ?>" tabindex="0" role="option">
                            <?php echo esc_html( $dur ); ?> <?php echo esc_html( ETB_I18n::t( 'Hours' ) ); ?>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>
                </div>
            </div>
        </div>
        <!-- ⬆️ FIN DU BLOC DURÉE ⬆️ -->


        <!-- Colonne 5 : Bouton Voir les options -->
        <div class="etb-quick-btn-col">
            <button type="button" class="etb-quick-submit-btn" id="etb-quick-get-price-btn">
                <span><?php echo esc_html( ETB_I18n::t( 'Show Prices' ) ); ?></span>
            </button>
        </div>

        </div>
        </div>

    </div>

    <!-- PANNEAU D'AIDE CONTEXTUELLE : le widget s'étend vers le bas quand un champ est actif -->
    <div class="etb-pc-hint" id="etb-pc-hint" data-active="pickup" role="status" aria-live="polite">
        <div class="etb-pc-hint-inner">

            <div class="etb-pc-hint-item" data-hint="pickup">
                <span class="etb-pc-hint-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                </span>
                <div class="etb-pc-hint-copy">
                    <strong><?php echo esc_html( ETB_I18n::t( 'Choose your pickup address' ) ); ?></strong>
                    <p><?php echo esc_html( ETB_I18n::t( 'Pick one from the suggestions list.' ) ); ?></p>
                </div>
            </div>

            <div class="etb-pc-hint-item" data-hint="dropoff">
                <span class="etb-pc-hint-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"></path><line x1="4" y1="22" x2="4" y2="15"></line></svg>
                </span>
                <div class="etb-pc-hint-copy">
                    <strong><?php echo esc_html( ETB_I18n::t( 'Choose your drop-off address' ) ); ?></strong>
                    <p><?php echo esc_html( ETB_I18n::t( 'Pick one from the suggestions list.' ) ); ?></p>
                </div>
            </div>

            <div class="etb-pc-hint-item" data-hint="date">
                <span class="etb-pc-hint-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                </span>
                <div class="etb-pc-hint-copy">
                    <strong><?php echo esc_html( ETB_I18n::t( 'Choose your date' ) ); ?></strong>
                    <p><?php echo esc_html( ETB_I18n::t( 'Pick the day of your ride.' ) ); ?></p>
                </div>
            </div>

            <div class="etb-pc-hint-item" data-hint="time">
                <span class="etb-pc-hint-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"></circle><polyline points="12 7 12 12 15 14"></polyline></svg>
                </span>
                <div class="etb-pc-hint-copy">
                    <strong><?php echo esc_html( ETB_I18n::t( 'Choose your pickup time' ) ); ?></strong>
                    <p><?php echo esc_html( ETB_I18n::t( 'Pick AM or PM, then hour and minute.' ) ); ?></p>
                </div>
            </div>

            <div class="etb-pc-hint-item" data-hint="duration">
                <span class="etb-pc-hint-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 3h10"></path><path d="M7 21h10"></path><path d="M8 3v3.5L12 11l4-4.5V3"></path><path d="M8 21v-3.5L12 13l4 4.5V21"></path></svg>
                </span>
                <div class="etb-pc-hint-copy">
                    <strong><?php echo esc_html( ETB_I18n::t( 'Choose your duration' ) ); ?></strong>
                    <p><?php echo esc_html( ETB_I18n::t( 'Choose how long the car stays with you.' ) ); ?></p>
                </div>
            </div>

        </div>
    </div>

    <!-- Message de feedback / erreur si champs vides -->
    <div class="etb-quick-error-notice" id="etb-quick-error" style="display: none;"></div>

<!-- 3. SECTION FLOTTE DE VÉHICULES (English UI & Custom Quote Ready) -->
    <div class="etb-quick-fleet-wrapper" id="etb-quick-fleet-section" style="display: none;">
        
        <h3 class="etb-quick-fleet-heading" id="etb-quick-fleet-heading"
            data-title-choose="<?php echo esc_attr( ETB_I18n::t( 'Please choose your vehicle' ) ); ?>"
            data-title-info="<?php echo esc_attr( ETB_I18n::t( 'Please provide information for the above fields to see vehicle prices' ) ); ?>">
            <?php echo esc_html( ETB_I18n::t( 'Please choose your vehicle' ) ); ?>
        </h3>
        
        <!-- Bandeau d'information pour trajet longue distance / sur mesure -->
        <div class="etb-quick-info-notice" id="etb-quick-quote-notice" style="display: none;"></div>

        <div class="etb-quick-cars-grid" id="etb-quick-vehicles-grid">
            <?php if ( ! empty( $vehicles ) ) : foreach ( $vehicles as $v ) :
                $base_price = get_post_meta( $v->ID, '_etb_base_price', true );
                $hourly_cfg = class_exists( 'ETB_Pricing_Engine' )
                    ? ETB_Pricing_Engine::resolve_vehicle_hourly_pricing( $v->ID )
                    : null;

                if ( is_array( $hourly_cfg ) ) {
                    $pricing_source  = $hourly_cfg['source'];
                    $hourly_rate     = $hourly_cfg['hourly_rate'];
                    $hour_increment  = $hourly_cfg['hour_increment'];
                    $hourly_packages = $hourly_cfg['packages'];
                    $min_hours       = ( 'kymark' === $pricing_source )
                        ? $hourly_cfg['minimum_hours']
                        : ( $hourly_cfg['minimum_hours'] > 0 ? $hourly_cfg['minimum_hours'] : 4 );

                    // Rétrocompatibilité des attributs historiques data-pack-10h / data-sup-hour-rate
                    $pack_10h      = '';
                    $sup_hour_rate = '';
                    foreach ( $hourly_packages as $pkg ) {
                        if ( abs( floatval( $pkg['package_hours'] ) - 10.0 ) < 1e-9 ) {
                            $pack_10h      = $pkg['rate_value'];
                            $sup_hour_rate = $pkg['additional_hour_rate'];
                            break;
                        }
                    }
                    if ( 'wordpress' === $pricing_source && '' === $pack_10h ) {
                        $pack_10h      = get_post_meta( $v->ID, '_etb_pack_10h', true );
                        $sup_hour_rate = get_post_meta( $v->ID, '_etb_sup_hour_rate', true );
                    }
                } else {
                    $pricing_source  = 'wordpress';
                    $min_hours       = get_post_meta( $v->ID, '_etb_min_hours', true ) ?: 4;
                    $hourly_rate     = get_post_meta( $v->ID, '_etb_hourly_rate', true );
                    $pack_10h        = get_post_meta( $v->ID, '_etb_pack_10h', true );
                    $sup_hour_rate   = get_post_meta( $v->ID, '_etb_sup_hour_rate', true );
                    $hour_increment  = 0;
                    $hourly_packages = array();
                    if ( floatval( $pack_10h ) > 0 ) {
                        $hourly_packages[] = array(
                            'id'                   => 'wp_pack_10h',
                            'package_name'         => '10h Package',
                            'package_hours'        => 10.0,
                            'rate_value'           => floatval( $pack_10h ),
                            'additional_hour_rate' => floatval( $sup_hour_rate ),
                        );
                    }
                }

                $km_included   = get_post_meta( $v->ID, '_etb_km_included_ph', true ) ?: 35;
                $km_sup_rate   = get_post_meta( $v->ID, '_etb_km_sup_rate', true );
                $hourly_quote_only = get_post_meta( $v->ID, '_etb_hourly_quote_only', true );
                
                $max_pax       = get_post_meta( $v->ID, '_etb_max_pax', true ) ?: 1;
                $max_bag       = get_post_meta( $v->ID, '_etb_max_baggage', true ) ?: 0;
                // 💡 NOUVEAU : On force en minuscule pour matcher avec l'API LimoExpress
                $limo_class_id = strtolower( trim( get_post_meta( $v->ID, '_etb_limo_class_id', true ) ) );
                $kymark_vehicle_id = trim( get_post_meta( $v->ID, '_etb_kymark_vehicle_id', true ) );
                $img_url       = get_the_post_thumbnail_url( $v->ID, 'full' ) ?: ( defined('ETB_URL') ? ETB_URL . 'public/images/default-car.png' : '' );
                $hover_img     = get_post_meta( $v->ID, '_etb_hover_image', true );
                $transfer_quote_only = get_post_meta( $v->ID, '_etb_transfer_quote_only', true );
                $upon_request        = get_post_meta( $v->ID, '_etb_upon_request', true );
                $vehicle_label       = class_exists( 'ETB_Vehicle_Labels' )
                    ? ETB_Vehicle_Labels::get_by_id( $v->ID )
                    : array( 'name' => $v->post_title, 'type' => '' );
            ?>
                <div class="etb-quick-car-item" 
                     id="limo-car-<?php echo esc_attr( $limo_class_id ); ?>" 
                      data-limo-class-id="<?php echo esc_attr( $limo_class_id ); ?>"
                      data-kymark-vehicle-id="<?php echo esc_attr( $kymark_vehicle_id ); ?>"
                      data-id="<?php echo esc_attr( $v->ID ); ?>" 
                     data-pricing-source="<?php echo esc_attr( $pricing_source ); ?>"
                     data-min-hours="<?php echo esc_attr( $min_hours ); ?>"
                     data-hour-increment="<?php echo esc_attr( $hour_increment ); ?>"
                     data-hourly-rate="<?php echo esc_attr( $hourly_rate ); ?>" 
                     data-hourly-packages="<?php echo esc_attr( wp_json_encode( $hourly_packages ) ); ?>"
                     data-pack-10h="<?php echo esc_attr( $pack_10h ); ?>"
                     data-sup-hour-rate="<?php echo esc_attr( $sup_hour_rate ); ?>"
                     data-km-ph="<?php echo esc_attr( $km_included ); ?>"
                     data-km-sup-rate="<?php echo esc_attr( $km_sup_rate ); ?>"
                     data-base-price="<?php echo esc_attr( $base_price ); ?>"
                     data-max-pax="<?php echo esc_attr( $max_pax ); ?>" 
                     data-max-bag="<?php echo esc_attr( $max_bag ); ?>"
                     data-hourly-quote-only="<?php echo esc_attr( $hourly_quote_only ? '1' : '0' ); ?>"
                     data-transfer-quote-only="<?php echo esc_attr( $transfer_quote_only ? '1' : '0' ); ?>"
                     data-upon-request="<?php echo esc_attr( $upon_request ? '1' : '0' ); ?>">

                    
                    <!-- 1. ZONE EN-TÊTE : Photo & GIF bord-à-bord + Badges flottants 👑 -->
                    <div class="etb-quick-card-hero">
                        <!-- Coche de sélection flottante avec SVG natif -->
                        <span class="etb-quick-card-check">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12"></polyline>
                            </svg>
                        </span>

                        <?php if ( ! empty( $vehicle_label['type'] ) ) : ?>
                            <span class="etb-quick-car-type"><?php echo esc_html( $vehicle_label['type'] ); ?></span>
                        <?php endif; ?>

                        <?php if ( $img_url ) : ?>
                            <div class="etb-quick-img-box">
                                <img src="<?php echo esc_url( $img_url ); ?>" class="etb-img-static" alt="<?php echo esc_attr( $v->post_title ); ?>">
                                <?php if ( ! empty( $hover_img ) ) : ?>
                                    <img src="<?php echo esc_url( $hover_img ); ?>" class="etb-img-hover" alt="<?php echo esc_attr( $v->post_title ); ?> (animated)">
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>

    
                    <!-- 2. CORPS DE LA CARTE -->
                    <div class="etb-quick-card-body">
                        <h4 class="etb-quick-car-title"><?php echo esc_html( $vehicle_label['name'] ); ?></h4>
                        
                        <!-- Ligne Capacités avec nouveaux SVGs dorés et majuscules -->
                        <div class="etb-quick-specs">
                            <span class="etb-spec-item">
                                <svg viewBox="0 0 100 95" width="20" height="20" fill="currentColor" style="flex-shrink: 0;">
                                    <path d="m88.484 31.117c0 8.0312-6.5117 14.539-14.539 14.539-8.0312 0-14.543-6.5078-14.543-14.539s6.5117-14.539 14.543-14.543c8.0273 0 14.539 6.5117 14.539 14.543z"/>
                                    <path d="m0.90234 73.273c-3.0547 6.2812 2.0391 15.633 9.6914 17.562 16.133 3.6016 32.57 3.6016 48.703 0 7.6562-1.9336 12.75-11.281 9.6914-17.562-5.7109-11.867-18.844-22.293-34.047-22.391-15.203 0.10156-28.336 10.523-34.047 22.391z"/>
                                    <path d="m54.445 25.965c0 10.77-8.7305 19.504-19.5 19.504-10.77 0-19.504-8.7344-19.504-19.504 0-10.77 8.7344-19.5 19.504-19.5 10.77-0.003906 19.5 8.7305 19.5 19.5z"/>
                                    <path d="m99.328 66.391c-4.2578-8.8516-14.051-16.625-25.383-16.695-5.1719 0.03125-10.023 1.6719-14.176 4.2812 6.0273 4.4648 11.02 10.426 14.141 16.91 1.5391 3.1641 1.8438 6.8906 0.93359 10.605 5.7734-0.0625 11.539-0.73047 17.258-2.0078 5.707-1.4414 9.5078-8.4141 7.2266-13.094z"/>
                                </svg>
                                <?php echo esc_html( $max_pax ); ?> 
                                 <span class="etb-lbl-desktop"><?php echo esc_html( ETB_I18n::t( 'Passengers' ) ); ?></span><span class="etb-lbl-mobile"><?php echo esc_html( ETB_I18n::t( 'Pax' ) ); ?></span>
                            </span>
                            <span class="etb-spec-divider">|</span>
                            <span class="etb-spec-item">
                                <svg viewBox="20 15 60 88" width="23" height="23" fill="currentColor" style="flex-shrink: 0;">
                                    <path d="M70.75,26.75H60.028l1.056,5.476c2.108-0.315,4.109,1.073,4.517,3.185l0.868,4.5c0.418,2.169-1.001,4.267-3.171,4.685 l-1.227,0.237c-2.169,0.418-4.268-1.001-4.686-3.17l-0.867-4.5c-0.408-2.113,0.936-4.146,3.01-4.637l-1.113-5.775H54.75v-14 c0-0.019-0.01-0.034-0.011-0.052c0.002-0.032,0.01-0.062,0.01-0.095c0-0.773-0.626-1.397-1.397-1.397h-6.705 c-0.771,0-1.397,0.624-1.397,1.397c0,0.034,0.008,0.065,0.01,0.098c0,0.017-0.01,0.031-0.01,0.049v14h-16c-2.209,0-4,1.791-4,4v59 c0,2.209,1.791,4,4,4h6V94c0,0.69,0.559,1.25,1.25,1.25c0.689,0,1.25-0.56,1.25-1.25v-0.25h24.5V94c0,0.69,0.559,1.25,1.25,1.25 c0.689,0,1.25-0.56,1.25-1.25v-0.25h6c2.209,0,4-1.791,4-4v-59C74.75,28.541,72.959,26.75,70.75,26.75z M47.75,14h4.5v12.75h-4.5V14 z M63.39,84.078h-26.78c-1.027,0-1.86-0.834-1.86-1.859c0-1.028,0.833-1.859,1.86-1.859h26.78c1.026,0,1.859,0.831,1.859,1.859 C65.249,83.244,64.416,84.078,63.39,84.078z"/>
                                </svg>
                                <span><?php echo esc_html( $max_bag ); ?> <span class="etb-lbl-desktop"><?php echo esc_html( ETB_I18n::t( 'Luggage' ) ); ?></span><span class="etb-lbl-mobile"><?php echo esc_html( ETB_I18n::t( 'Luggage' ) ); ?></span></span>
                            </span>
                        </div>

                        <!-- Capsule kilométrique (Mode À l'heure) -->
                        <div class="etb-quick-km-info etb-quick-km-pill" style="display: none;"></div>


                        <!-- 3. PIED DE CARTE (Prix & All inclusive à droite du montant, Bouton Select à droite) -->
                        <div class="etb-quick-card-footer">
                            <div class="etb-quick-price-box">
                                <div class="etb-quick-price-display">
                                    <span class="etb-quick-price-value">
                                        <span class="etb-quick-amount">0</span>
                                        <span class="etb-quick-currency"><?php echo esc_html( $currency ); ?></span>
                                    </span>
                                    <span class="etb-quick-all-inclusive"><?php echo esc_html( ETB_I18n::t( 'All inclusive' ) ); ?></span>
                                </div>
                            </div>

                            <!-- Message personnalisé (Upon Request / Custom Quote) affiché au-dessus du bouton -->
                            <div class="etb-quick-price-detail" style="display: none;"></div>

                            <button type="button" class="etb-quick-select-btn">
                                <span class="etb-btn-text"><?php echo esc_html( ETB_I18n::t( 'Select' ) ); ?></span>
                            </button>
                        </div>
                    </div>

                </div>
            <?php endforeach; endif; ?>
        </div>
        <div class='etb-notice-wrapper'>
            <!-- Bandeau de réservation urgente (< min_delay) identique au Checkout -->
             <div id="etb-quick-urgent-notice" class="etb-notice-urgent" style="display: none;">
                <strong><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg><?php echo esc_html( function_exists( 'etb_get_urgent_pickup_heading' ) ? etb_get_urgent_pickup_heading() : ETB_I18n::t( 'Pickup in less than 24h?' ) ); ?></strong>
                <?php echo esc_html( ETB_I18n::t( 'We confirm availability first and reply within 1h (8 AM – 9 PM). Pay only once confirmed.' ) ); ?>
            </div>
                    <!-- Bandeau Upon Request (Premium) -->
            <div id="etb-quick-upon-request-notice" class="etb-notice-request" style="display: none;">
                <strong>
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                    <?php echo esc_html( ETB_I18n::t( 'Limited Availability' ) ); ?>
                </strong>
                <?php echo esc_html( ETB_I18n::t( 'Rare vehicle, confirmed manually. Reply within 1h (8 AM – 9 PM)' ) ); ?>
            </div>
        </div>


        <!-- 4. BARRE DE CONFIRMATION / RÉSERVATION (ÉPURÉE SANS SURCHARGE) -->
        <div class="etb-quick-confirm-bar" id="etb-quick-booking-bar" style="display: none;">
            
            <!-- Injection JS dynamique des Colonnes 1 (Véhicule) et 2 (Prix) -->
            <div id="etb-quick-dynamic-bar-content" class="etb-bar-dynamic-wrapper"></div>
            
            <!-- Colonne 3 : Boutons d'action (Duo Contacts + Bouton Commande Principal) -->
            <div class="etb-quick-actions-row">

                <!-- DUO CONTACT VIP -->
                <div class="etb-quick-contact-duo">
                    <a href="#" class="etb-quick-email-btn" id="etb-quick-email-btn">
                        <span class="dashicons dashicons-email-alt"></span>
                        <span><?php echo esc_html( ETB_I18n::t( 'Email' ) ); ?></span>
                    </a>

                    <a href="#" target="_blank" class="etb-quick-whatsapp-btn" id="etb-quick-whatsapp-btn">
                        <span class="dashicons dashicons-whatsapp"></span>
                        <span><?php echo esc_html( ETB_I18n::t( 'WhatsApp' ) ); ?></span>
                    </a>
                </div>

                <!-- Bouton principal : Réservation / Demande LimoExpress -->
                <button type="button" class="etb-quick-book-trip-btn" id="etb-quick-book-now-btn">
                    <span id="etb-quick-book-btn-label"><?php echo esc_html( ETB_I18n::t( 'Book this Trip' ) ); ?></span>
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                </button>
            </div>
        </div>

    </div>
   
   

</div>
