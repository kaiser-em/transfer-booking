<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ETB_Meta_Manager {

    public function __construct() {
        add_action( 'add_meta_boxes', array( $this, 'add_etb_meta_boxes' ) );
        add_action( 'save_post', array( $this, 'save_etb_meta_data' ) );
        add_filter( 'wp_insert_post_data', array( $this, 'normalize_promo_code_title' ), 10, 2 );
        add_action( 'admin_post_etb_print_invoice', array( $this, 'handle_print_invoice' ) ); // <-- AJOUT DE CETTE LIGNE
    }

    public function add_etb_meta_boxes() {
        
        // Metaboxes ETB
        add_meta_box( 'etb_vehicle_details', 'Détails du Véhicule', array( $this, 'render_vehicle_box' ), 'tour_vehicle', 'normal', 'high' );
        add_meta_box( 'etb_extra_details', 'Configuration de l\'option', array( $this, 'render_extra_box' ), 'tour_extra', 'normal', 'high' );
        add_meta_box( 'etb_pickup_details', 'Configuration du point de départ', array( $this, 'render_pickup_box' ), 'tour_pickup', 'normal', 'high' );
        add_meta_box( 'etb_promo_details', 'Configuration du Code Promo', array( $this, 'render_promo_box' ), 'tour_promo', 'normal', 'high' );
        add_meta_box( 'etb_booking_details', 'Détails de la Réservation & Statut', array( $this, 'render_booking_box' ), 'tour_booking', 'normal', 'high' );
    }

    /* ------------------------------------------------------------------------
       METABOXES VÉHICULES, EXTRAS, PROMO & RÉSERVATIONS
    ------------------------------------------------------------------------ */
    public function render_vehicle_box( $post ) {
        wp_nonce_field( 'etb_save_meta', 'etb_nonce' );
        $base_price    = get_post_meta( $post->ID, '_etb_base_price', true );
        $max_pax       = get_post_meta( $post->ID, '_etb_max_pax', true );
        $max_bag       = get_post_meta( $post->ID, '_etb_max_baggage', true );
        $selected_extras = get_post_meta( $post->ID, '_etb_allowed_extras', true ) ?: array();

        // Nouveaux champs pour la grille tarifaire avancée (Mise à disposition)
        $min_hours     = get_post_meta( $post->ID, '_etb_min_hours', true ) ?: '4';
        $hourly_rate   = get_post_meta( $post->ID, '_etb_hourly_rate', true );
        $pack_10h      = get_post_meta( $post->ID, '_etb_pack_10h', true );
        $sup_hour_rate = get_post_meta( $post->ID, '_etb_sup_hour_rate', true );
        $km_included   = get_post_meta( $post->ID, '_etb_km_included_ph', true ) ?: '35';
        $km_sup_rate   = get_post_meta( $post->ID, '_etb_km_sup_rate', true );

        $free_cancel_hours_transfer = get_post_meta( $post->ID, '_etb_free_cancel_hours_transfer', true );
        if ( '' === $free_cancel_hours_transfer ) { $free_cancel_hours_transfer = 2; }
        $free_cancel_hours_hourly = get_post_meta( $post->ID, '_etb_free_cancel_hours_hourly', true );
        if ( '' === $free_cancel_hours_hourly ) { $free_cancel_hours_hourly = 2; }

        $limo_class_id = get_post_meta( $post->ID, '_etb_limo_class_id', true );
        $extras = get_posts( array( 'post_type' => 'tour_extra', 'numberposts' => -1, 'post_status' => 'publish' ) );

        $gen_settings      = get_option( 'etb_general_settings', array() );
        $active_dispatcher = $gen_settings['active_dispatcher'] ?? 'none';

        $kymark_force_refresh = false;
        if ( 'kymark' === $active_dispatcher && ! empty( $_GET['refresh_kymark'] ) ) {
            $kymark_refresh_nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
            $kymark_force_refresh = (bool) wp_verify_nonce( $kymark_refresh_nonce, 'etb_refresh_kymark' );
            if ( $kymark_force_refresh && class_exists( 'ETB_Kymark' ) ) {
                ETB_Kymark::refresh_pricing_cache();
            }
        }

        $resolved_hourly = class_exists( 'ETB_Pricing_Engine' )
            ? ETB_Pricing_Engine::resolve_vehicle_hourly_pricing( $post->ID )
            : null;
        $is_kymark_authoritative = ( is_array( $resolved_hourly ) && 'kymark' === ( $resolved_hourly['source'] ?? '' ) );
        ?>
        <p>
            <label><strong>Tarif forfaitaire de base (€) (Transfert simple / Secours WordPress uniquement) :</strong></label><br>
            <input type="number" step="0.01" min="0" name="etb_base_price" value="<?php echo esc_attr( $base_price ); ?>" class="widefat">
            <span class="description">Ne sert jamais de tarif horaire lorsque les tarifs Kymark font foi.</span>
        </p>

        <?php if ( 'kymark' === $active_dispatcher && is_array( $resolved_hourly ) ) : ?>
            <?php if ( $is_kymark_authoritative ) : ?>
                <div style="background: #f0fdf4; border: 1.5px solid #86efac; border-radius: 8px; padding: 14px; margin: 15px 0;">
                    <h4 style="margin: 0 0 8px 0; color: #166534; font-size: 13px; text-transform: uppercase;">
                        🟢 Tarifs horaires Kymark actifs (lecture seule — source de vérité)
                    </h4>
                    <p style="margin: 0 0 10px 0; font-size: 12px; color: #14532d;">
                        Pricing group Kymark : <code><?php echo esc_html( $resolved_hourly['pricing_group_id'] ); ?></code>.
                        Ces tarifs priment exclusivement sur les champs de secours WordPress ci-dessous (aucune écriture vers Kymark).
                    </p>
                    <table class="widefat striped" style="background: #fff;">
                        <tbody>
                            <tr>
                                <th style="width: 220px;">Tarif horaire</th>
                                <td>
                                    <?php if ( $resolved_hourly['hourly_rate'] > 0 ) : ?>
                                        <strong><?php echo esc_html( number_format( (float) $resolved_hourly['hourly_rate'], 2, ',', ' ' ) ); ?> €/h</strong>
                                    <?php else : ?>
                                        <em>Aucun tarif horaire (forfaits uniquement)</em>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr>
                                <th>Durée minimale</th>
                                <td><strong><?php echo esc_html( rtrim( rtrim( number_format( (float) ( $resolved_hourly['minimum_hours'] > 0 ? $resolved_hourly['minimum_hours'] : 0.25 ), 2, ',', '' ), '0' ), ',' ) ); ?> h</strong></td>
                            </tr>
                            <tr>
                                <th>Pas d'incrément horaire</th>
                                <td><strong><?php echo esc_html( $resolved_hourly['hour_increment'] > 0 ? rtrim( rtrim( number_format( (float) $resolved_hourly['hour_increment'], 2, ',', '' ), '0' ), ',' ) . ' h' : 'Libre (0,25 h min.)' ); ?></strong></td>
                            </tr>
                            <tr>
                                <th>Forfaits configurés</th>
                                <td>
                                    <?php if ( ! empty( $resolved_hourly['packages'] ) ) : ?>
                                        <ul style="margin: 0; padding-left: 18px;">
                                            <?php foreach ( $resolved_hourly['packages'] as $pkg ) : ?>
                                                <li>
                                                    <strong><?php echo esc_html( rtrim( rtrim( number_format( (float) $pkg['package_hours'], 2, ',', '' ), '0' ), ',' ) ); ?> h</strong>
                                                    <?php if ( ! empty( $pkg['package_name'] ) ) : ?>
                                                        (<?php echo esc_html( $pkg['package_name'] ); ?>)
                                                    <?php endif; ?>
                                                    : <strong><?php echo esc_html( number_format( (float) $pkg['rate_value'], 2, ',', ' ' ) ); ?> €</strong>
                                                    — heure sup. :
                                                    <?php if ( $pkg['additional_hour_rate'] > 0 ) : ?>
                                                        <?php echo esc_html( number_format( (float) $pkg['additional_hour_rate'], 2, ',', ' ' ) ); ?> €/h
                                                    <?php else : ?>
                                                        <em>tarif horaire (<?php echo esc_html( number_format( (float) $resolved_hourly['hourly_rate'], 2, ',', ' ' ) ); ?> €/h)</em>
                                                    <?php endif; ?>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php else : ?>
                                        <em>Aucun forfait</em>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            <?php else : ?>
                <?php
                $reason_labels = array(
                    'disabled'        => 'Les tarifs horaires Kymark sont désactivés dans les réglages — les champs de secours WordPress ci-dessous sont utilisés.',
                    'unlinked'        => 'Aucun véhicule Kymark lié — les champs de secours WordPress ci-dessous sont utilisés.',
                    'group_not_found' => 'Groupe de tarification Kymark introuvable pour ce véhicule — secours WordPress actif.',
                    'api_error'       => 'API Kymark indisponible — secours WordPress actif.',
                    'no_rates'        => 'Aucun tarif horaire ou forfait exploitable dans Kymark pour ce groupe — secours WordPress actif.',
                );
                $reason_text = $reason_labels[ $resolved_hourly['fallback_reason'] ?? '' ] ?? 'Secours WordPress actif.';
                ?>
                <div style="background: #fffbeb; border: 1.5px solid #fcd34d; border-radius: 8px; padding: 12px 14px; margin: 15px 0; color: #92400e; font-size: 12.5px;">
                    <strong>⚠️ Secours WordPress actif :</strong> <?php echo esc_html( $reason_text ); ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- GRILLE DE TARIFICATION PAR PALIERS (MISE À DISPOSITION / À L'HEURE — SECOURS WORDPRESS) -->
        <div style="background: #f8fafc; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 14px; margin: 15px 0;">
            <h4 style="margin: 0 0 6px 0; color: #0f172a; font-size: 13px; text-transform: uppercase;">
                ⏱️ Tarification Mise à disposition (À l'heure — Secours WordPress)
            </h4>
            <p class="description" style="margin: 0 0 10px 0; font-size: 11.5px;">
                Champs de secours utilisés uniquement si Kymark est désactivé, indisponible, non lié ou sans tarif horaire/forfait.
            </p>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                <div>
                    <label>Durée minimale requise (h) :</label><br>
                    <input type="number" min="1" name="etb_min_hours" value="<?php echo esc_attr( $min_hours ); ?>" class="widefat" placeholder="Ex: 4 pour berlines, 10 pour Sprinter">
                </div>
                <div>
                    <label>Tarif horaire 1h (€/h) :</label><br>
                    <input type="number" step="0.01" min="0" name="etb_hourly_rate" value="<?php echo esc_attr( $hourly_rate ); ?>" class="widefat" placeholder="Ex: 127 (Laisser vide si pas de tarif court)">
                </div>
                <div>
                    <label>Forfait 10 Heures (€) :</label><br>
                    <input type="number" step="0.01" min="0" name="etb_pack_10h" value="<?php echo esc_attr( $pack_10h ); ?>" class="widefat" placeholder="Ex: 1250">
                </div>
                <div>
                    <!-- Option : Forcer le devis en mode À l'heure -->
                    <p style="background: #fff8ec; border-left: 3px solid #eab308; padding: 10px 12px; border-radius: 4px; margin-top: 15px;">
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; margin: 0;">
                            <input type="checkbox" name="etb_hourly_quote_only" value="1" <?php checked( get_post_meta( $post->ID, '_etb_hourly_quote_only', true ), '1' ); ?>>
                            <strong>Forcer "Upon Request" (Devis) pour ce véhicule en mode À l'heure</strong>
                        </label>
                        <span class="description" style="display: block; margin-top: 4px; font-size: 11px; margin-left: 24px;">Masque les prix calculés et demande un devis manuel, quelle que soit la durée sélectionnée.</span>
                    </p>

                    <!-- Option : Forcer le devis en mode Transfert Simple -->
                <p style="background: #fef2f2; border-left: 3px solid #dc2626; padding: 10px 12px; border-radius: 4px; margin-top: 10px;">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; margin: 0;">
                        <input type="checkbox" name="etb_transfer_quote_only" value="1" <?php checked( get_post_meta( $post->ID, '_etb_transfer_quote_only', true ), '1' ); ?>>
                        <strong>Forcer "Upon Request" (Devis) pour ce véhicule en mode Transfert Simple</strong>
                    </label>
                    <span class="description" style="display: block; margin-top: 4px; font-size: 11px; margin-left: 24px;">Masque les prix calculés Point A ➔ Point B et demande un devis manuel.</span>
                </p>
                <!-- ⭐ Forçage "Upon Request" indépendant du prix -->
                <p style="background: #fff8ec; border-left: 3px solid #ba6827; padding: 10px 12px; border-radius: 4px; margin-top: 10px;">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; margin: 0;">
                        <input type="checkbox" name="etb_upon_request" value="1" <?php checked( get_post_meta( $post->ID, '_etb_upon_request', true ), '1' ); ?>>
                        <strong>Forcer « Upon Request » sur ce véhicule (peu importe le prix)</strong>
                    </label>
                    <span class="description" style="display: block; margin-top: 4px; font-size: 11px; margin-left: 24px;">Le véhicule reste affichable avec son tarif, mais est marqué comme nécessitant une confirmation manuelle. La notice « Premium Vehicle Request » s'affichera à la sélection.</span>
                </p>
                 </div>
                <div>
                    <label>Heure sup. au-delà de 10h (€/h) :</label><br>
                    <input type="number" step="0.01" min="0" name="etb_sup_hour_rate" value="<?php echo esc_attr( $sup_hour_rate ); ?>" class="widefat" placeholder="Ex: 125">
                </div>
                <div>
                    <label>Km inclus par heure :</label><br>
                    <input type="number" min="0" name="etb_km_included_ph" value="<?php echo esc_attr( $km_included ); ?>" class="widefat" placeholder="Ex: 35 ou 30">
                </div>
                <div>
                    <label>Tarif du Km supplémentaire (€/km) :</label><br>
                    <input type="number" step="0.01" min="0" name="etb_km_sup_rate" value="<?php echo esc_attr( $km_sup_rate ); ?>" class="widefat" placeholder="Ex: 3.50">
                </div>
            </div>
        </div>
        <p>
            <label>Nombre max passagers :</label><br>
            <input type="number" min="1" name="etb_max_pax" value="<?php echo esc_attr( $max_pax ); ?>" class="widefat">
        </p>
        
        <p>
                <label>Nombre max bagages :</label><br>
                <input type="number" min="0" name="etb_max_bag" value="<?php echo esc_attr( $max_bag ); ?>" class="widefat">
            </p>
        <p style="background: #f0fdf4; border-left: 3px solid #16a34a; padding: 10px 12px; border-radius: 4px;">
            <label><strong>Délai annulation gratuite — Transfert (heures avant le départ) :</strong></label><br>
            <input type="number" min="0" name="etb_free_cancel_hours_transfer" value="<?php echo esc_attr( $free_cancel_hours_transfer ); ?>" class="widefat" placeholder="Ex: 2">
            <span class="description">Délai d'annulation gratuite pour ce véhicule en mode Transfert (point A → B). Mettre 0 pour masquer cette garantie.</span>
        </p>
        <p style="background: #f0fdf4; border-left: 3px solid #16a34a; padding: 10px 12px; border-radius: 4px; margin-top: 10px;">
            <label><strong>Délai annulation gratuite — À l'heure (heures avant le départ) :</strong></label><br>
            <input type="number" min="0" name="etb_free_cancel_hours_hourly" value="<?php echo esc_attr( $free_cancel_hours_hourly ); ?>" class="widefat" placeholder="Ex: 24">
            <span class="description">Délai d'annulation gratuite pour ce véhicule en mode À l'heure (mise à disposition). Mettre 0 pour masquer cette garantie.</span>
        </p>
            <p>
            <label><strong>🎬 GIF / Image animée au survol (Optionnel) :</strong></label><br>
            <input type="url" name="etb_hover_image" value="<?php echo esc_url( get_post_meta( $post->ID, '_etb_hover_image', true ) ); ?>" class="widefat" placeholder="https://.../mon-vehicule-anime.gif">
            <span class="description">Collez l'URL de votre fichier GIF animé (téléversé dans Médias WP).</span>
        </p>

                </p>

        <!-- ⭐ Mise en avant du véhicule (badge Signature) -->
        <p style="background: #fff8ec; border-left: 3px solid #ba6827; padding: 10px 12px; border-radius: 4px;">
            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; margin: 0;">
                <input type="checkbox" name="etb_vehicle_featured" value="1" <?php checked( get_post_meta( $post->ID, '_etb_vehicle_featured', true ), '1' ); ?>>
                <strong><span class="dashicons dashicons-star-filled" style="color: #ba6827; font-size: 16px; width: 16px; height: 16px; vertical-align: middle;"></span> Mettre ce véhicule en avant (badge « Signature »)</strong>
            </label>
            <span class="description" style="display: block; margin-top: 4px; font-size: 11px;">Le véhicule apparaîtra avec un badge distinctif dans la grille.</span>
        </p>


        
            <?php
            // Vérification de l'application de dispatch active
            // Affichage UNIQUEMENT si LimoExpress est sélectionné dans les Réglages
            if ( 'limoexpress' === $active_dispatcher ) :
                $force_refresh = false;
                if ( ! empty( $_GET['refresh_limo'] ) ) {
                    $refresh_nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
                    $force_refresh = (bool) wp_verify_nonce( $refresh_nonce, 'etb_refresh_limo' );
                }
                $limo_classes  = class_exists( 'ETB_LimoExpress' ) ? ETB_LimoExpress::get_vehicle_classes( $force_refresh ) : array();
                $refresh_url   = wp_nonce_url( add_query_arg( 'refresh_limo', '1' ), 'etb_refresh_limo' );
            ?>
                <hr style="margin: 15px 0;">
                <p>
                    <label><strong>🚙 Classe de Véhicule LimoExpress :</strong></label><br>
                    <?php if ( ! empty( $limo_classes ) ) : ?>
                        <select name="etb_limo_class_id" class="widefat" style="margin-top: 5px;">
                            <option value="">-- Aucune liaison LimoExpress --</option>
                            <?php foreach ( $limo_classes as $cls ) : ?>
                                <option value="<?php echo esc_attr( $cls['id'] ); ?>" <?php selected( $limo_class_id, $cls['id'] ); ?>>
                                    🚙 <?php echo esc_html( $cls['name'] ); ?> (<?php echo esc_html( substr( $cls['id'], 0, 8 ) ); ?>...)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <span style="display: block; margin-top: 6px;">
                            <a href="<?php echo esc_url( $refresh_url ); ?>" class="button button-small" style="vertical-align: middle;">
                                🔄 Rafraîchir la liste LimoExpress
                            </a>
                            <span class="description" style="color: #166534; margin-left: 6px;">Classes synchronisées en temps réel.</span>
                        </span>
                    <?php else : ?>
                        <input type="text" name="etb_limo_class_id" value="<?php echo esc_attr( $limo_class_id ); ?>" class="widefat" placeholder="Ex: 9c50c90c-ffaf-4523-b573-0177fea64541">
                        <span class="description">Saisissez le jeton API dans les Réglages pour charger automatiquement vos classes de véhicules.</span>
                    <?php endif; ?>
                </p>
                <hr style="margin: 15px 0;">
            <?php elseif ( 'kymark' === $active_dispatcher ) :
                // Affichage UNIQUEMENT si Kymark est sélectionné dans les Réglages
                $kymark_vehicle_id_meta = get_post_meta( $post->ID, '_etb_kymark_vehicle_id', true );
                $kymark_vehicles = class_exists( 'ETB_Kymark' ) ? ETB_Kymark::get_vehicles( $kymark_force_refresh ) : array();
                $kymark_refresh_url = wp_nonce_url( add_query_arg( 'refresh_kymark', '1' ), 'etb_refresh_kymark' );
            ?>
                <hr style="margin: 15px 0;">
                <p>
                    <label><strong>🚙 Véhicule Kymark :</strong></label><br>
                    <?php if ( is_wp_error( $kymark_vehicles ) || empty( $kymark_vehicles ) ) : ?>
                        <input type="text" name="etb_kymark_vehicle_id" value="<?php echo esc_attr( $kymark_vehicle_id_meta ); ?>" class="widefat" placeholder="Ex: 04288fa9-057b-4fe6-bd07-12e6eaaf5540">
                        <span class="description">
                            <?php echo is_wp_error( $kymark_vehicles ) ? esc_html( 'Erreur Kymark : ' . $kymark_vehicles->get_error_message() ) : 'Saisissez la clé API Kymark dans les Réglages pour charger automatiquement vos véhicules.'; ?>
                        </span>
                    <?php else : ?>
                        <select name="etb_kymark_vehicle_id" class="widefat" style="margin-top: 5px;">
                            <option value="">-- Aucune liaison Kymark --</option>
                            <?php foreach ( $kymark_vehicles as $km_v ) : ?>
                                <option value="<?php echo esc_attr( $km_v['id'] ?? '' ); ?>" <?php selected( $kymark_vehicle_id_meta, $km_v['id'] ?? '' ); ?>>
                                    🚙 <?php echo esc_html( $km_v['name'] ?? '(sans nom)' ); ?> — <?php echo esc_html( $km_v['capacity'] ?? '?' ); ?> pax
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <span style="display: block; margin-top: 6px;">
                            <a href="<?php echo esc_url( $kymark_refresh_url ); ?>" class="button button-small" style="vertical-align: middle;">
                                🔄 Rafraîchir la liste Kymark
                            </a>
                            <span class="description" style="color: #166534; margin-left: 6px;">Liste en cache (6 h). Le prix du trajet vient du véhicule Kymark lié.</span>
                        </span>
                    <?php endif; ?>
                </p>
                <hr style="margin: 15px 0;">
            <?php endif; ?>
            
            <p>
                <label>Options autorisées pour ce véhicule :</label><br>
            <div style="max-height: 150px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; background: #fff;">
                <?php if ( $extras ) : foreach ( $extras as $extra ) : ?>
                    <label style="display: block; margin-bottom: 5px;">
                        <input type="checkbox" name="etb_allowed_extras[]" value="<?php echo $extra->ID; ?>" <?php checked( in_array( $extra->ID, $selected_extras ) ); ?>>
                        <?php echo esc_html( $extra->post_title ); ?>
                    </label>
                <?php endforeach; else : ?>
                    <span class="description">Aucune option créée.</span>
                <?php endif; ?>
            </div>
        </p>
        <?php
    }

    public function render_extra_box( $post ) {
        wp_nonce_field( 'etb_save_meta', 'etb_nonce' );
        $price   = get_post_meta( $post->ID, '_etb_price', true );
        $type    = get_post_meta( $post->ID, '_etb_price_type', true );
        $max_qty = get_post_meta( $post->ID, '_etb_max_qty', true );
        $icon    = get_post_meta( $post->ID, '_etb_icon', true );
        ?>
        <p>
            <label>Prix (€) :</label><br>
            <input type="number" step="0.01" min="0" name="etb_price" value="<?php echo esc_attr( $price ); ?>" class="widefat">
        </p>
        <p>
            <label>Type de tarification :</label><br>
            <select name="etb_price_type" class="widefat">
                <option value="fixed" <?php selected( $type, 'fixed' ); ?>>Prix fixe (par réservation)</option>
                <option value="per_day" <?php selected( $type, 'per_day' ); ?>>Par jour</option>
                <option value="per_quantity" <?php selected( $type, 'per_quantity' ); ?>>Par quantité</option>
            </select>
        </p>
        <p>
            <label>Quantité max par réservation :</label><br>
            <input type="number" min="1" name="etb_max_qty" value="<?php echo esc_attr( $max_qty ); ?>" class="widefat">
        </p>
        <p>
            <label>Icône Dashicons (ex: dashicons-admin-generic) :</label><br>
            <input type="text" name="etb_icon" value="<?php echo esc_attr( $icon ); ?>" class="widefat" placeholder="dashicons-...">
        </p>
        
        <?php
    }

    public function render_pickup_box( $post ) {
        wp_nonce_field( 'etb_save_meta', 'etb_nonce' );
        $surcharge = get_post_meta( $post->ID, '_etb_surcharge', true );
        $address   = get_post_meta( $post->ID, '_etb_address', true );
        $active    = get_post_meta( $post->ID, '_etb_active', true );
        if ( $active === '' ) $active = '1';
        ?>
        <p>
            <label>Supplément de prix (€) :</label><br>
            <input type="number" step="0.01" min="0" name="etb_surcharge" value="<?php echo esc_attr( $surcharge ); ?>" class="widefat">
        </p>
        <p>
            <label>Adresse / Infos complémentaires :</label><br>
            <textarea name="etb_address" class="widefat" rows="3"><?php echo esc_textarea( $address ); ?></textarea>
        </p>
        <p>
            <label>Statut :</label><br>
            <select name="etb_active" class="widefat">
                <option value="1" <?php selected( $active, '1' ); ?>>Actif</option>
                <option value="0" <?php selected( $active, '0' ); ?>>Inactif</option>
            </select>
        </p>
        <?php
    }

    public function render_promo_box( $post ) {
        wp_nonce_field( 'etb_save_meta', 'etb_nonce' );
        $type        = get_post_meta( $post->ID, '_etb_promo_type', true ) ?: 'percentage';
        $value       = get_post_meta( $post->ID, '_etb_promo_value', true );
        $active      = get_post_meta( $post->ID, '_etb_promo_active', true );
        if ( $active === '' ) $active = '1';

        // Nouveautés : Dates et Quotas
        $valid_from  = get_post_meta( $post->ID, '_etb_promo_valid_from', true );
        $valid_to    = get_post_meta( $post->ID, '_etb_promo_valid_to', true );
        $usage_limit = get_post_meta( $post->ID, '_etb_promo_usage_limit', true );
        $remaining   = get_post_meta( $post->ID, '_etb_promo_remaining', true );
        ?>
        <p>
            <label>Type de réduction :</label><br>
            <select name="etb_promo_type" class="widefat">
                <option value="percentage" <?php selected( $type, 'percentage' ); ?>>Pourcentage (%)</option>
                <option value="fixed" <?php selected( $type, 'fixed' ); ?>>Montant fixe (€)</option>
            </select>
        </p>
        <p>
            <label>Valeur de la réduction :</label><br>
            <input type="number" step="0.01" min="0" name="etb_promo_value" value="<?php echo esc_attr( $value ); ?>" class="widefat">
        </p>
        <p>
            <label>Statut :</label><br>
            <select name="etb_promo_active" class="widefat">
                <option value="1" <?php selected( $active, '1' ); ?>>Actif</option>
                <option value="0" <?php selected( $active, '0' ); ?>>Inactif</option>
            </select>
        </p>
        <hr style="margin: 15px 0;">
        
        <!-- Dates de validité -->
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 12px;">
            <div>
                <label><strong>📅 Valide à partir du :</strong></label><br>
                <input type="date" name="etb_promo_valid_from" value="<?php echo esc_attr( $valid_from ); ?>" class="widefat">
                <span class="description" style="font-size: 11px;">Laisser vide si actif immédiatement.</span>
            </div>
            <div>
                <label><strong>📅 Expire le (inclus) :</strong></label><br>
                <input type="date" name="etb_promo_valid_to" value="<?php echo esc_attr( $valid_to ); ?>" class="widefat">
                <span class="description" style="font-size: 11px;">Laisser vide pour aucune date de fin.</span>
            </div>
        </div>

        <!-- Quotas d'utilisations -->
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 12px;">
            <div>
                <label><strong>🔢 Nombre total d'utilisations :</strong></label><br>
                <input type="number" min="0" name="etb_promo_usage_limit" value="<?php echo esc_attr( $usage_limit ); ?>" class="widefat" placeholder="Illimité si vide">
                <span class="description" style="font-size: 11px;">Nombre total autorisé (ex: 30).</span>
            </div>
            <div>
                <label><strong>⏳ Utilisations restantes :</strong></label><br>
                <input type="number" min="0" name="etb_promo_remaining" value="<?php echo esc_attr( $remaining ); ?>" class="widefat" placeholder="Calculé auto">
                <span class="description" style="font-size: 11px;">Se décrémente à chaque commande.</span>
            </div>
        </div>

    
        
        <?php
    }


    public function render_booking_box( $post ) {
        wp_nonce_field( 'etb_save_meta', 'etb_nonce' );

        $name           = get_post_meta( $post->ID, '_etb_customer_name', true );
        $email          = get_post_meta( $post->ID, '_etb_customer_email', true );
        $date           = get_post_meta( $post->ID, '_etb_booking_date', true );
        $time           = get_post_meta( $post->ID, '_etb_booking_time', true );
        $pickup_address = get_post_meta( $post->ID, '_etb_pickup_address', true );
        $pickup_id      = get_post_meta( $post->ID, '_etb_pickup_id', true );
        $pickup         = $pickup_address ?: ( $pickup_id ? get_the_title( $pickup_id ) : 'Non spécifié' );
        $dropoff_info   = get_post_meta( $post->ID, '_etb_dropoff_info', true );
        $adults         = get_post_meta( $post->ID, '_etb_adults', true ) ?: 0;
        $children       = get_post_meta( $post->ID, '_etb_children', true ) ?: 0;
        $luggage        = get_post_meta( $post->ID, '_etb_luggage', true ) ?: 0;

        $circuit_id        = get_post_meta( $post->ID, '_etb_circuit_id', true );
        $circuit_option_id = get_post_meta( $post->ID, '_etb_circuit_option_id', true );
        $duration_hours    = get_post_meta( $post->ID, '_etb_duration_hours', true ) ?: 1;

       // Récupération de l'état LimoExpress
        $limo_status = get_post_meta( $post->ID, '_etb_limo_status', true );
        $limo_id     = get_post_meta( $post->ID, '_etb_limo_booking_id', true );
        $limo_error  = get_post_meta( $post->ID, '_etb_limo_error', true );

        $option_label = 'Transfert standard (1.0h)';
        if ( ! empty( $circuit_option_id ) ) {
            $fallback_label = sprintf( 'Option : %s (%sh)', $circuit_option_id, $duration_hours );
            $option_label   = ETB_Pricing_Engine::get_circuit_option_label( $circuit_option_id, $circuit_id, $fallback_label );
        }

        
        $vehicles  = get_post_meta( $post->ID, '_etb_vehicles', true ) ?: array();
        $extras    = get_post_meta( $post->ID, '_etb_extras', true ) ?: array();
        $note      = get_post_meta( $post->ID, '_etb_note', true );
        $total     = get_post_meta( $post->ID, '_etb_total_price', true ) ?: 0;
        $promo     = get_post_meta( $post->ID, '_etb_promo_code', true );
        $discount  = get_post_meta( $post->ID, '_etb_discount_amount', true );
        $status    = get_post_meta( $post->ID, '_etb_status', true ) ?: 'pending';
        ?>
        <style>
            .etb-admin-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 15px; }
            .etb-admin-card { background: #f8f9fa; border: 1px solid #c3c4c7; padding: 12px 15px; border-radius: 4px; }
            .etb-admin-card h4 { margin: 0 0 10px 0; border-bottom: 1px solid #dcdcde; padding-bottom: 5px; font-size: 14px; }
            .etb-status-box { background: #e7f5ff; border: 1px solid #74c0fc; padding: 12px; border-radius: 4px; margin-bottom: 15px; }
        </style>

        <?php 
        $invoice_url = wp_nonce_url( 
            admin_url( 'admin-post.php?action=etb_print_invoice&booking_id=' . $post->ID ), 
            'etb_print_invoice_' . $post->ID 
        );
        ?>
        <div class="etb-status-box" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div>
                <label for="etb_status"><strong>Statut de la réservation :</strong></label>
                <select name="etb_status" id="etb_status" style="margin-left: 10px; font-weight: bold;">
                    <option value="pending" <?php selected( $status, 'pending' ); ?>>⏳ En attente</option>
                    <option value="confirmed" <?php selected( $status, 'confirmed' ); ?>>✅ Confirmée</option>
                    <option value="completed" <?php selected( $status, 'completed' ); ?>>🏁 Terminée</option>
                    <option value="cancelled" <?php selected( $status, 'cancelled' ); ?>>❌ Annulée</option>
                </select>
            </div>
            <div>
                <a href="<?php echo esc_url( $invoice_url ); ?>" target="_blank" class="button button-primary" style="background: #0f172a; border-color: #0f172a; font-weight: 600;">
                    📄 Voir / Imprimer la Facture
                </a>
            </div>
        </div>

        <div class="etb-admin-grid">
            <div class="etb-admin-card">
                <?php
                $contacts = class_exists( 'ETB_Ajax' ) ? ETB_Ajax::get_booking_contacts( $post->ID ) : array( 'has_booker' => false );
                ?>
                <h4><?php echo ! empty( $contacts['has_booker'] ) ? '👤 Passager & Booker' : '👤 Client'; ?></h4>
                <?php if ( ! empty( $contacts['has_booker'] ) ) : ?>
                    <p><strong>Booker / Payeur :</strong> <?php echo esc_html( $contacts['booker_name'] ?: 'Non renseigné' ); ?></p>
                    <?php if ( ! empty( $contacts['booker_email'] ) ) : ?>
                        <p><strong>E-mail Booker :</strong> <?php echo esc_html( $contacts['booker_email'] ); ?></p>
                    <?php endif; ?>
                    <?php if ( ! empty( $contacts['booker_phone'] ) ) : ?>
                        <p><strong>Tél. Booker :</strong> <?php echo esc_html( $contacts['booker_phone'] ); ?></p>
                    <?php endif; ?>
                    <hr style="border: 0; border-top: 1px dashed #cbd5e1; margin: 8px 0;">
                <?php endif; ?>
                <p><strong><?php echo ! empty( $contacts['has_booker'] ) ? 'Passager' : 'Nom'; ?> :</strong> <?php echo esc_html( $name ?: 'Non renseigné' ); ?></p>
                <p><strong>E-mail :</strong> <?php echo esc_html( $email ?: 'Non renseigné' ); ?></p>
                <p><strong>Téléphone :</strong> <?php echo esc_html( get_post_meta( $post->ID, '_etb_customer_phone', true ) ?: 'Non renseigné' ); ?></p>
                <?php if ( ! empty( $contacts['billing_company'] ) || ! empty( $contacts['billing_address'] ) ) : ?>
                    <p><strong>Facturation :</strong> <?php echo esc_html( implode( ' — ', array_filter( array( $contacts['billing_company'], $contacts['billing_address'] ) ) ) ); ?></p>
                <?php endif; ?>
            </div>

            <div class="etb-admin-card">
                <h4>📍 Trajet & Passagers</h4>
                <p><strong>Prestation :</strong> <?php echo $circuit_option_id ? '<span style="background: #e0f2fe; color: #0369a1; padding: 3px 8px; border-radius: 4px; font-weight: bold; font-size: 12px;">' . esc_html( $option_label ) . '</span>' : '<span style="color: #64748b;"><em>Transfert standard (1.0h)</em></span>'; ?></p>


                <div style="margin-bottom: 12px; padding: 8px; background: #fff; border: 1px solid #e2e8f0; border-radius: 4px;">
                    <p style="margin: 0 0 8px 0;"><strong>LimoExpress :</strong> 
                        <span id="etb-limo-status-badge">
                            <?php if ( $limo_status === 'synced' && ! empty( $limo_id ) ) : ?>
                                <span style="background: #dcfce7; color: #15803d; padding: 3px 8px; border-radius: 4px; font-weight: bold; font-size: 12px;">✅ Synchronisé (Course #<?php echo esc_html( $limo_id ); ?>)</span>
                            <?php elseif ( $limo_status === 'autonomous' ) : ?>
                                <span style="background: #e0f2fe; color: #075985; padding: 3px 8px; border-radius: 4px; font-weight: bold; font-size: 12px;">🔵 Mode autonome (aucun dispatch externe)</span>
                            <?php elseif ( $limo_status === 'failed' ) : ?>
                                <span style="background: #fee2e2; color: #991b1b; padding: 3px 8px; border-radius: 4px; font-weight: bold; font-size: 12px;">❌ Échec : <?php echo esc_html( $limo_error ?: 'Erreur de connexion' ); ?></span>
                            <?php else : ?>
                                <span style="color: #94a3b8;"><em>Non synchronisé / En attente</em></span>
                            <?php endif; ?>
                        </span>
                    </p>

                    <?php 
                    // Affichage du paiement Stripe sécurisé si existant
                    $stripe_pi = get_post_meta( $post->ID, '_etb_stripe_payment_intent_id', true );
                    if ( ! empty( $stripe_pi ) ) :
                        $gen_settings = get_option( 'etb_general_settings', array() );
                        $stripe_mode  = ( ! empty( $gen_settings['stripe_mode'] ) && 'live' === $gen_settings['stripe_mode'] ) ? 'live' : 'test';
                        $stripe_url   = ( 'live' === $stripe_mode ) 
                            ? 'https://dashboard.stripe.com/payments/' . esc_attr( $stripe_pi )
                            : 'https://dashboard.stripe.com/test/payments/' . esc_attr( $stripe_pi );
                    ?>
                        <p style="margin: 8px 0 8px 0; padding: 8px; background: #f8fafc; border-left: 3px solid #635bff; border-radius: 3px;">
                            <strong>💳 Transaction Stripe :</strong> <code style="font-size: 11px;"><?php echo esc_html( $stripe_pi ); ?></code><br>
                            <a href="<?php echo esc_url( $stripe_url ); ?>" target="_blank" class="button button-small" style="margin-top: 5px; background: #635bff; color: #fff; border-color: #635bff; font-weight: 600;">
                                🔗 Ouvrir dans le Dashboard Stripe
                            </a>
                        </p>
                    <?php endif; ?>

                    <!-- Bouton de transfert manuel avec bouclier anti-doublon -->
                    <div>
                        <?php 
                        $is_already_synced = ( 'synced' === $limo_status && ! empty( $limo_id ) );
                        $btn_label         = $is_already_synced ? '⚠️ Forcer un re-transfert LimoExpress' : '🔄 Transférer vers LimoExpress';
                        ?>
                        <button type="button" 
                                class="button button-secondary" 
                                id="etb-btn-resync-limo" 
                                data-post-id="<?php echo esc_attr( $post->ID ); ?>" 
                                data-nonce="<?php echo esc_attr( wp_create_nonce( 'etb_resync_nonce_' . $post->ID ) ); ?>"
                                data-is-synced="<?php echo $is_already_synced ? '1' : '0'; ?>"
                                data-limo-id="<?php echo esc_attr( $limo_id ); ?>">
                            <?php echo esc_html( $btn_label ); ?>
                        </button>
                        <span id="etb-resync-spinner" class="spinner" style="float: none; margin: 0 5px; vertical-align: middle;"></span>
                        <span id="etb-resync-feedback" style="font-weight: 600; font-size: 12px;"></span>
                    </div>
                </div>

                <script>
                jQuery(document).ready(function($) {
                    $('#etb-btn-resync-limo').on('click', function(e) {
                        e.preventDefault();
                        var $btn = $(this);
                        var isSynced = $btn.data('is-synced');
                        var limoId = $btn.data('limo-id');

                        // Bouclier Anti-Doublon : confirmation obligatoire si déjà synchronisé
                        if (isSynced == '1' || isSynced === 1) {
                            var confirmMsg = "⚠️ ATTENTION ANTI-DOUBLON :\n\nCette commande est DÉJÀ synchronisée dans LimoExpress (Course #" + limoId + ").\n\nVoulez-vous vraiment générer une DEUXIÈME course en doublon ?";
                            if (!confirm(confirmMsg)) {
                                return; // Annule immédiatement sans envoyer de requête
                            }
                        }

                        var postId = $btn.data('post-id');
                        var nonce = $btn.data('nonce');
                        var $spinner = $('#etb-resync-spinner');
                        var $feedback = $('#etb-resync-feedback');

                        $btn.prop('disabled', true);
                        $spinner.addClass('is-active');
                        $feedback.text('').css('color', '');

                        $.post(ajaxurl, {
                            action: 'etb_resync_booking',
                            booking_id: postId,
                            nonce: nonce
                        }, function(res) {
                            $btn.prop('disabled', false);
                            $spinner.removeClass('is-active');
                            if (res.success) {
                                $feedback.text('✓ Synchronisé avec succès (Course #' + res.data.limo_id + ')').css('color', '#15803d');
                                $('#etb-limo-status-badge').html('<span style="background: #dcfce7; color: #15803d; padding: 3px 8px; border-radius: 4px; font-weight: bold; font-size: 12px;">✅ Synchronisé (Course #' + res.data.limo_id + ')</span>');
                                
                                // Mise à jour de l'état du bouton pour protéger les clics suivants
                                $btn.text('⚠️ Forcer un re-transfert LimoExpress').data('is-synced', '1').data('limo-id', res.data.limo_id);
                            } else {
                                $feedback.text('⚠ ' + (res.data.message || 'Erreur')).css('color', '#dc2626');
                                $('#etb-limo-status-badge').html('<span style="background: #fee2e2; color: #991b1b; padding: 3px 8px; border-radius: 4px; font-weight: bold; font-size: 12px;">❌ Échec : ' + (res.data.message || 'Erreur') + '</span>');
                            }
                        }).fail(function() {
                            $btn.prop('disabled', false);
                            $spinner.removeClass('is-active');
                            $feedback.text('⚠ Erreur réseau.').css('color', '#dc2626');
                        });
                    });
                });
                </script>
                <p><strong>Lieu de départ :</strong> <?php echo esc_html( $pickup ); ?></p>
                <p><strong>Lieu de dépose :</strong> <?php echo $dropoff_info ? nl2br( esc_html( $dropoff_info ) ) : '<em>Identique au lieu de départ</em>'; ?></p>
                <p><strong>Date & Heure :</strong> <?php echo esc_html( $date ); ?> à <?php echo esc_html( $time ); ?></p>
                <p><strong>Passagers :</strong> <?php echo esc_html( $adults ); ?> adulte(s), <?php echo esc_html( $children ); ?> enfant(s)</p>
                <p><strong>Bagages :</strong> <?php echo esc_html( $luggage ); ?></p>
            </div>
        </div>

        <div class="etb-admin-grid">
            <div class="etb-admin-card">
                <h4>🚘 Véhicules & Options</h4>
                <p><strong>Véhicule(s) :</strong></p>
                <ul>
                    <?php
                    $has_vehicles = false;
                    foreach ( $vehicles as $v_id => $qty ) {
                        if ( $qty > 0 ) {
                            $has_vehicles = true;
                            echo '<li>• ' . esc_html( get_the_title( $v_id ) ) . ' &times; ' . absint( $qty ) . '</li>';
                        }
                    }
                    if ( ! $has_vehicles ) echo '<li><em>Aucun véhicule sélectionné</em></li>';
                    ?>
                </ul>

                <p><strong>Option(s) :</strong></p>
                <ul>
                    <?php
                    $has_extras = false;
                    foreach ( $extras as $e_id => $qty ) {
                        if ( $qty > 0 ) {
                            $has_extras = true;
                            echo '<li>• ' . esc_html( get_the_title( $e_id ) ) . ' &times; ' . absint( $qty ) . '</li>';
                        }
                    }
                    if ( ! $has_extras ) echo '<li><em>Aucune option sélectionnée</em></li>';
                    ?>
                </ul>
            </div>

            <div class="etb-admin-card">
                <h4>💳 Tarification & Note</h4>
                <?php 
                $gen_settings = get_option( 'etb_general_settings', array() );
                $currency     = ! empty( $gen_settings['currency'] ) ? sanitize_text_field( $gen_settings['currency'] ) : '€';
                ?>
                <?php if ( $promo ) : ?>
                    <p><strong>Code Promo :</strong> <?php echo esc_html( $promo ); ?> (-<?php echo number_format_i18n( (float) $discount, 2 ); ?> <?php echo esc_html( $currency ); ?>)</p>
                <?php endif; ?>
                <p style="font-size: 16px; color: #1d2327;"><strong>Montant Total :</strong> <span style="color: #22c55e; font-weight: bold;"><?php echo number_format_i18n( (float) $total, 2 ); ?> <?php echo esc_html( $currency ); ?></span></p>
                
                <?php if ( $note ) : ?>
                    <hr>
                    <p><strong>Demande spéciale :</strong></p>
                    <p style="font-style: italic; background: #fff; padding: 8px; border: 1px solid #e2e8f0; border-radius: 3px;"><?php echo nl2br( esc_html( $note ) ); ?></p>
                <?php endif; ?>
            </div>
        </div>


         <?php 
        // ==========================================================================
        // NOUVEAUTÉ : AFFICHAGE DU DÉTAIL DU CIRCUIT (TIMELINE & INCLUSIONS)
        // ==========================================================================
        if ( ! empty( $circuit_option_id ) ) {
            $circuit_data = ETB_Pricing_Engine::find_circuit_option_data( $circuit_option_id, $circuit_id );
            
            if ( $circuit_data ) {
                $timeline   = $circuit_data['timeline'] ?? array();
                $inclusions = ! empty( $circuit_data['inclusions'] ) ? explode( "\n", trim( $circuit_data['inclusions'] ) ) : array();
                $exclusions = ! empty( $circuit_data['exclusions'] ) ? explode( "\n", trim( $circuit_data['exclusions'] ) ) : array();
                $badges     = array_filter( array( $circuit_data['badge_1'] ?? '', $circuit_data['badge_2'] ?? '', $circuit_data['badge_3'] ?? '', $circuit_data['badge_4'] ?? '' ) );

                // Calcul du décalage horaire pour la timeline
                $base_time   = $circuit_data['departure_time'] ?? '09:00';
                $booked_time = $time ?: $base_time;
                $delta_sec   = strtotime( $booked_time ) - strtotime( $base_time );
                ?>
                
                <div class="etb-admin-card" style="margin-top: 20px; border-top: 3px solid #0284c7;">
                    <h4 style="color: #0284c7; font-size: 16px;">🗺️ Programme & Détails du Circuit : <?php echo esc_html( $circuit_data['city_name'] ?? '' ); ?></h4>
                    
                    <!-- Badges -->
                    <?php if ( ! empty( $badges ) ) : ?>
                        <div style="margin-bottom: 20px; display: flex; gap: 10px; flex-wrap: wrap;">
                            <?php foreach ( $badges as $badge ) : ?>
                                <span style="background: #f1f5f9; border: 1px solid #cbd5e1; padding: 4px 10px; border-radius: 50px; font-size: 12px; color: #334155;">
                                    <?php echo esc_html( $badge ); ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div style="display: grid; grid-template-columns: 1.5fr 1fr; gap: 30px;">
                        <!-- Timeline -->
                        <div>
                            <h5 style="margin: 0 0 15px 0; font-size: 14px; text-transform: uppercase; color: #475569;">📍 Itinéraire (Heures adaptées)</h5>
                            <?php if ( ! empty( $timeline ) ) : ?>
                                <ul style="margin: 0; padding: 0; list-style: none; border-left: 2px dashed #cbd5e1; padding-left: 15px;">
                                    <?php foreach ( $timeline as $step ) : 
                                        $step_base_ts  = strtotime( $step['time'] ?? '09:00' );
                                        $adjusted_time = date( 'H:i', $step_base_ts + $delta_sec );
                                    ?>
                                        <li style="margin-bottom: 15px; position: relative;">
                                            <span style="position: absolute; left: -22px; top: 2px; width: 10px; height: 10px; background: #e65a15; border-radius: 50%; border: 2px solid #fff;"></span>
                                            <strong style="color: #e65a15; font-size: 13px;"><?php echo esc_html( $adjusted_time ); ?></strong> - 
                                            <strong style="color: #0f172a; font-size: 14px;"><?php echo esc_html( $step['title'] ?? '' ); ?></strong>
                                            <?php if ( ! empty( $step['desc'] ) ) : ?>
                                                <p style="margin: 4px 0 0 0; font-size: 13px; color: #64748b;"><?php echo nl2br( esc_html( $step['desc'] ) ); ?></p>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else : ?>
                                <p style="color: #64748b; font-style: italic;">Aucune étape définie.</p>
                            <?php endif; ?>
                        </div>

                        <!-- Inclus / Non Inclus -->
                        <div>
                            <div style="margin-bottom: 20px;">
                                <h5 style="margin: 0 0 10px 0; font-size: 14px; text-transform: uppercase; color: #16a34a;">✅ Inclus</h5>
                                <?php if ( ! empty( $inclusions ) ) : ?>
                                    <ul style="margin: 0; padding: 0; list-style: none; font-size: 13px; color: #334155;">
                                        <?php foreach ( $inclusions as $item ) : if ( trim( $item ) ) : ?>
                                            <li style="margin-bottom: 5px;">✓ <?php echo esc_html( trim( $item ) ); ?></li>
                                        <?php endif; endforeach; ?>
                                    </ul>
                                <?php else : ?>
                                    <span style="color: #94a3b8; font-style: italic;">Non spécifié</span>
                                <?php endif; ?>
                            </div>

                            <div>
                                <h5 style="margin: 0 0 10px 0; font-size: 14px; text-transform: uppercase; color: #dc2626;">❌ Non inclus</h5>
                                <?php if ( ! empty( $exclusions ) ) : ?>
                                    <ul style="margin: 0; padding: 0; list-style: none; font-size: 13px; color: #334155;">
                                        <?php foreach ( $exclusions as $item ) : if ( trim( $item ) ) : ?>
                                            <li style="margin-bottom: 5px;">✕ <?php echo esc_html( trim( $item ) ); ?></li>
                                        <?php endif; endforeach; ?>
                                    </ul>
                                <?php else : ?>
                                    <span style="color: #94a3b8; font-style: italic;">Non spécifié</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php
            }
        }
        ?>


        <?php
    }

    public function save_etb_meta_data( $post_id ) {
        if ( ! isset( $_POST['etb_nonce'] ) || ! wp_verify_nonce( $_POST['etb_nonce'], 'etb_save_meta' ) ) return;
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
        if ( ! current_user_can( 'edit_post', $post_id ) ) return;

        $post_type = get_post_type( $post_id );

        switch ( $post_type ) {
            case 'tour_vehicle':
                $base_price    = isset( $_POST['etb_base_price'] ) ? max( 0, floatval( $_POST['etb_base_price'] ) ) : 0;
                $min_hours     = isset( $_POST['etb_min_hours'] ) ? max( 1, absint( $_POST['etb_min_hours'] ) ) : 4;
                $hourly_rate   = ( isset( $_POST['etb_hourly_rate'] ) && '' !== trim( $_POST['etb_hourly_rate'] ) ) ? max( 0, floatval( $_POST['etb_hourly_rate'] ) ) : '';
                $pack_10h      = ( isset( $_POST['etb_pack_10h'] ) && '' !== trim( $_POST['etb_pack_10h'] ) ) ? max( 0, floatval( $_POST['etb_pack_10h'] ) ) : '';
                $sup_hour_rate = ( isset( $_POST['etb_sup_hour_rate'] ) && '' !== trim( $_POST['etb_sup_hour_rate'] ) ) ? max( 0, floatval( $_POST['etb_sup_hour_rate'] ) ) : '';
                $km_included   = isset( $_POST['etb_km_included_ph'] ) ? max( 0, absint( $_POST['etb_km_included_ph'] ) ) : 35;
                $km_sup_rate   = ( isset( $_POST['etb_km_sup_rate'] ) && '' !== trim( $_POST['etb_km_sup_rate'] ) ) ? max( 0, floatval( $_POST['etb_km_sup_rate'] ) ) : '';

                update_post_meta( $post_id, '_etb_base_price', $base_price );
                update_post_meta( $post_id, '_etb_min_hours', $min_hours );
                update_post_meta( $post_id, '_etb_hourly_rate', $hourly_rate );
                update_post_meta( $post_id, '_etb_pack_10h', $pack_10h );
                update_post_meta( $post_id, '_etb_sup_hour_rate', $sup_hour_rate );
                update_post_meta( $post_id, '_etb_km_included_ph', $km_included );
                update_post_meta( $post_id, '_etb_km_sup_rate', $km_sup_rate );
                update_post_meta( $post_id, '_etb_hourly_quote_only', isset( $_POST['etb_hourly_quote_only'] ) ? '1' : '0' );
                update_post_meta( $post_id, '_etb_transfer_quote_only', isset( $_POST['etb_transfer_quote_only'] ) ? '1' : '0' );
                update_post_meta( $post_id, '_etb_upon_request', isset( $_POST['etb_upon_request'] ) ? '1' : '0' );

                update_post_meta( $post_id, '_etb_max_pax', absint( $_POST['etb_max_pax'] ?? 0 ) );
                update_post_meta( $post_id, '_etb_max_baggage', absint( $_POST['etb_max_bag'] ?? 0 ) );
                update_post_meta( $post_id, '_etb_free_cancel_hours_transfer', isset( $_POST['etb_free_cancel_hours_transfer'] ) ? max( 0, absint( $_POST['etb_free_cancel_hours_transfer'] ) ) : 2 );
                update_post_meta( $post_id, '_etb_free_cancel_hours_hourly', isset( $_POST['etb_free_cancel_hours_hourly'] ) ? max( 0, absint( $_POST['etb_free_cancel_hours_hourly'] ) ) : 2 );
                update_post_meta( $post_id, '_etb_hover_image', esc_url_raw( $_POST['etb_hover_image'] ?? '' ) );
                update_post_meta( $post_id, '_etb_vehicle_featured', isset( $_POST['etb_vehicle_featured'] ) ? '1' : '0' );

                // Sauvegarde de l'ID LimoExpress
                $limo_class_id = isset( $_POST['etb_limo_class_id'] ) ? sanitize_text_field( trim( $_POST['etb_limo_class_id'] ) ) : '';
                update_post_meta( $post_id, '_etb_limo_class_id', $limo_class_id );

                // Sauvegarde de l'ID Kymark
                $kymark_vehicle_id = isset( $_POST['etb_kymark_vehicle_id'] ) ? sanitize_text_field( trim( $_POST['etb_kymark_vehicle_id'] ) ) : '';
                update_post_meta( $post_id, '_etb_kymark_vehicle_id', $kymark_vehicle_id );
                
                $allowed_extras = array();
                if ( isset( $_POST['etb_allowed_extras'] ) && is_array( $_POST['etb_allowed_extras'] ) ) {
                    foreach ( $_POST['etb_allowed_extras'] as $extra_id ) {
                        $id = absint( $extra_id );
                        if ( $id > 0 && get_post_type( $id ) === 'tour_extra' ) {
                            $allowed_extras[] = $id;
                        }
                    }
                }
                update_post_meta( $post_id, '_etb_allowed_extras', $allowed_extras );
                break;

            case 'tour_extra':
                $extra_price = isset( $_POST['etb_price'] ) ? max( 0, floatval( $_POST['etb_price'] ) ) : 0;
                update_post_meta( $post_id, '_etb_price', $extra_price );

                $valid_types = array( 'fixed', 'per_day', 'per_quantity' );
                $type = ( isset( $_POST['etb_price_type'] ) && in_array( $_POST['etb_price_type'], $valid_types ) ) ? $_POST['etb_price_type'] : 'fixed';
                update_post_meta( $post_id, '_etb_price_type', $type );
                update_post_meta( $post_id, '_etb_max_qty', max( 1, absint( $_POST['etb_max_qty'] ) ) );
                update_post_meta( $post_id, '_etb_icon', sanitize_text_field( $_POST['etb_icon'] ) );
                

                break;

            case 'tour_pickup':
                $surcharge = isset( $_POST['etb_surcharge'] ) ? max( 0, floatval( $_POST['etb_surcharge'] ) ) : 0;
                update_post_meta( $post_id, '_etb_surcharge', $surcharge );
                update_post_meta( $post_id, '_etb_address', sanitize_textarea_field( $_POST['etb_address'] ) );
                $status = ( isset( $_POST['etb_active'] ) && $_POST['etb_active'] === '0' ) ? '0' : '1';
                update_post_meta( $post_id, '_etb_active', $status );
                break;

            case 'tour_promo':
                $valid_promo_types = array( 'fixed', 'percentage' );
                $p_type = ( isset( $_POST['etb_promo_type'] ) && in_array( $_POST['etb_promo_type'], $valid_promo_types ) ) ? $_POST['etb_promo_type'] : 'percentage';
                $p_value = floatval( $_POST['etb_promo_value'] ?? 0 );
                if ( $p_type === 'percentage' ) {
                    $p_value = max( 0, min( 100, $p_value ) );
                } else {
                    $p_value = max( 0, $p_value );
                }
                update_post_meta( $post_id, '_etb_promo_type', $p_type );
                update_post_meta( $post_id, '_etb_promo_value', $p_value );
                update_post_meta( $post_id, '_etb_promo_active', ( isset( $_POST['etb_promo_active'] ) && $_POST['etb_promo_active'] === '0' ) ? '0' : '1' );
               

                // Sauvegarde des dates de validité
                $valid_from = ! empty( $_POST['etb_promo_valid_from'] ) ? sanitize_text_field( $_POST['etb_promo_valid_from'] ) : '';
                $valid_to   = ! empty( $_POST['etb_promo_valid_to'] ) ? sanitize_text_field( $_POST['etb_promo_valid_to'] ) : '';
                update_post_meta( $post_id, '_etb_promo_valid_from', $valid_from );
                update_post_meta( $post_id, '_etb_promo_valid_to', $valid_to );

                // Sauvegarde et contrôle strict de cohérence des quotas
                $usage_limit = isset( $_POST['etb_promo_usage_limit'] ) && '' !== trim( $_POST['etb_promo_usage_limit'] ) ? absint( $_POST['etb_promo_usage_limit'] ) : '';
                $remaining   = isset( $_POST['etb_promo_remaining'] ) && '' !== trim( $_POST['etb_promo_remaining'] ) ? absint( $_POST['etb_promo_remaining'] ) : '';

                // Règle 1 : Si le total est 0, le restant est obligatoirement 0
                if ( 0 === $usage_limit ) {
                    $remaining = 0;
                }
                // Règle 2 : Si un total est défini (ex: 10) et que le restant est vide, initialisation au total
                elseif ( '' !== $usage_limit && '' === $remaining ) {
                    $remaining = $usage_limit;
                }
                // Règle 3 : Le restant ne peut JAMAIS être supérieur au total autorisé
                elseif ( '' !== $usage_limit && '' !== $remaining && $remaining > $usage_limit ) {
                    $remaining = $usage_limit;
                }

                update_post_meta( $post_id, '_etb_promo_usage_limit', $usage_limit );
                update_post_meta( $post_id, '_etb_promo_remaining', $remaining );
                 break;

            case 'tour_booking':
                if ( isset( $_POST['etb_status'] ) ) {
                    $old_status = get_post_meta( $post_id, '_etb_status', true ) ?: 'pending';
                    $valid_statuses = array( 'pending', 'confirmed', 'completed', 'cancelled' );
                    $new_status = in_array( $_POST['etb_status'], $valid_statuses, true ) ? $_POST['etb_status'] : 'pending';

                    if ( $old_status !== $new_status ) {
                        update_post_meta( $post_id, '_etb_status', $new_status );
                        $this->send_status_change_email( $post_id, $new_status );
                    }
                }
                break;
        }
    }

    public function normalize_promo_code_title( $data, $postarr ) {
        if ( $data['post_type'] === 'tour_promo' && ! empty( $data['post_title'] ) ) {
            $data['post_title'] = strtoupper( sanitize_text_field( $data['post_title'] ) );
        }
        return $data;
    }

    private function send_status_change_email( $booking_id, $new_status ) {
        $contacts = class_exists( 'ETB_Ajax' ) ? ETB_Ajax::get_booking_contacts( $booking_id ) : array(
            'has_booker'      => false,
            'primary_email'   => get_post_meta( $booking_id, '_etb_customer_email', true ),
            'primary_name'    => get_post_meta( $booking_id, '_etb_customer_name', true ) ?: 'Client',
            'passenger_email' => get_post_meta( $booking_id, '_etb_customer_email', true ),
            'passenger_name'  => get_post_meta( $booking_id, '_etb_customer_name', true ) ?: 'Client',
        );
        $email = $contacts['primary_email'];
        $name  = $contacts['primary_name'] ?: 'Client';
        $date  = get_post_meta( $booking_id, '_etb_booking_date', true );
        $time  = get_post_meta( $booking_id, '_etb_booking_time', true );

        if ( empty( $email ) || ! is_email( $email ) ) return;

        $general_settings = get_option( 'etb_general_settings', array() );
        $currency_symbol  = ! empty( $general_settings['currency'] ) ? sanitize_text_field( $general_settings['currency'] ) : '€';
        $company_name     = ! empty( $general_settings['company_subtitle'] ) ? sanitize_text_field( $general_settings['company_subtitle'] ) : get_bloginfo( 'name' );
        $admin_email      = ! empty( $general_settings['admin_email'] ) && is_email( $general_settings['admin_email'] ) ? sanitize_email( $general_settings['admin_email'] ) : get_option( 'admin_email' );

        $total            = get_post_meta( $booking_id, '_etb_total_price', true );
        $formatted_total  = number_format_i18n( (float) $total, 2 ) . ' ' . $currency_symbol;

        // Détails de la mission (si disponibles)
        $status_pickup   = get_post_meta( $booking_id, '_etb_pickup_address', true ) ?: '—';
        $status_dropoff  = get_post_meta( $booking_id, '_etb_dropoff_info', true ) ?: '—';
        $status_adults   = absint( get_post_meta( $booking_id, '_etb_adults', true ) );
        $status_children = absint( get_post_meta( $booking_id, '_etb_children', true ) );
        $status_pax      = ( $status_adults > 0 ? $status_adults : 1 ) + $status_children;
        $status_checked  = absint( get_post_meta( $booking_id, '_etb_checked_luggage', true ) );
        $status_medium   = absint( get_post_meta( $booking_id, '_etb_medium_luggage', true ) );
        $status_cabin    = absint( get_post_meta( $booking_id, '_etb_cabin_bags', true ) );

        // Récapitulatif bagages (Small / Medium / Large)
        $status_bag_parts = array();
        if ( $status_cabin > 0 )    $status_bag_parts[] = sprintf( '%d Small', $status_cabin );
        if ( $status_medium > 0 )   $status_bag_parts[] = sprintf( '%d Medium', $status_medium );
        if ( $status_checked > 0 )  $status_bag_parts[] = sprintf( '%d Large', $status_checked );
        $status_luggage_summary = ! empty( $status_bag_parts ) ? implode( ', ', $status_bag_parts ) : '0';
        $status_baby     = absint( get_post_meta( $booking_id, '_etb_baby_seat_count', true ) );
        $status_booster  = absint( get_post_meta( $booking_id, '_etb_booster_seat_count', true ) );
        $status_tip      = floatval( get_post_meta( $booking_id, '_etb_tip_amount', true ) );
        $status_flight   = get_post_meta( $booking_id, '_etb_flight_number', true );
        $status_sign     = get_post_meta( $booking_id, '_etb_pickup_sign', true );
        $status_notes    = get_post_meta( $booking_id, '_etb_notes', true );
        $status_phone    = get_post_meta( $booking_id, '_etb_customer_phone', true );

        // Titre véhicule
        $status_v_title = 'Chauffeured Vehicle';
        $status_vehs    = get_post_meta( $booking_id, '_etb_vehicles', true ) ?: array();
        if ( ! empty( $status_vehs ) && is_array( $status_vehs ) ) {
            foreach ( $status_vehs as $v_id => $q ) { if ( $q > 0 ) { $status_v_title = get_the_title( $v_id ); break; } }
        }

        // Formatage de la date en "03 Oct 2026"
        $date_ts          = strtotime( $date );
        $formatted_dt     = $date_ts ? date( 'd M Y', $date_ts ) : $date;
        $datetime_display = $formatted_dt . ( $time ? ' at ' . $time : '' );

        $subject = ''; 
        $status_title = ''; 
        $status_message = '';
        $badge_color = '#15803d';

        // Référence client : numéro de trip Kymark si dispo, sinon ID WP.
        $client_ref = ( class_exists( 'ETB_Kymark' ) && ETB_Kymark::get_display_ref( $booking_id ) )
            ? ETB_Kymark::get_display_ref( $booking_id )
            : $booking_id;

        switch ( $new_status ) {
            case 'confirmed':
                $subject        = sprintf( '✅ Your Booking #%s is Confirmed — %s', $client_ref, $company_name );
                $status_title   = 'Reservation Confirmed';
                $status_message = 'Your booking has been approved and locked in dispatch. Your chauffeur is allocated for your mission.';
                $badge_color    = '#15803d';
                break;
            case 'cancelled':
                $subject        = sprintf( '❌ Your Booking #%s has been Cancelled — %s', $client_ref, $company_name );
                $status_title   = 'Reservation Cancelled';
                $status_message = 'Your booking request has been cancelled. If you believe this is an error, please contact our dispatch team.';
                $badge_color    = '#dc2626';
                break;
            case 'completed':
                $subject        = sprintf( '🏁 Your Ride #%s is Completed — %s', $client_ref, $company_name );
                $status_title   = 'Service Completed';
                $status_message = 'Your chauffeur mission is now complete. Thank you for choosing us for your private transportation.';
                $badge_color    = '#0284c7';
                break;
            default:
                return;
        }

        $headers = class_exists( 'ETB_Settings' ) 
            ? ETB_Settings::get_mail_headers( $admin_email, $company_name )
            : array( 'Content-Type: text/html; charset=UTF-8' );

        $status_parties_html = ( ! empty( $contacts['has_booker'] ) && class_exists( 'ETB_Ajax' ) )
            ? '<div style="margin-bottom: 16px;">' . ETB_Ajax::build_parties_html( $contacts, false ) . '</div>'
            : '';

        $build_status_msg = function( $recipient_name ) use ( $company_name, $client_ref, $badge_color, $status_title, $status_message, $status_parties_html, $datetime_display, $formatted_total, $status_v_title, $status_pickup, $status_dropoff, $formatted_dt, $status_pax, $status_luggage_summary, $status_baby, $status_booster, $status_tip, $currency_symbol, $status_flight, $status_sign, $status_notes, $status_phone ) {
            return '<div style="background-color: #f1f5f9; padding: 30px 15px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Arial, sans-serif; line-height: 1.6; color: #1e293b;">'
                . '<div style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.06);">'
                . '<div style="background: #0f172a; padding: 25px 30px;">'
                . '<h1 style="margin: 0; color: #fbac18; font-size: 20px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em;">' . esc_html( $company_name ) . '</h1>'
                . '<p style="margin: 4px 0 0 0; font-size: 12px; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.08em;">Status Update — Dossier #' . esc_html( $client_ref ) . '</p>'
                . '</div>'
                . '<div style="padding: 30px;">'
                . '<p style="font-size: 15px; margin-top: 0; margin-bottom: 16px;">Dear <strong>' . esc_html( $recipient_name ) . '</strong>,</p>'
                . '<div style="background: #f8fafc; border-left: 4px solid ' . $badge_color . '; padding: 14px 18px; border-radius: 6px; margin-bottom: 24px;">'
                . '<strong style="color: ' . $badge_color . '; font-size: 14px; display: block; margin-bottom: 4px;">' . esc_html( $status_title ) . '</strong>'
                . '<p style="margin: 0; font-size: 13.5px; color: #334155;">' . esc_html( $status_message ) . '</p>'
                . '</div>'
                . $status_parties_html
                . '<table style="width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 13.5px;">'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Booking Reference:</td><td style="padding: 10px 0; text-align: right; font-weight: 700; color: #0f172a;">#' . esc_html( $client_ref ) . '</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Date & Time:</td><td style="padding: 10px 0; text-align: right; font-weight: 700; color: #0f172a;">' . esc_html( $datetime_display ) . '</td></tr>'
                . '<tr style="border-bottom: 2px solid #0f172a;"><td style="padding: 12px 0; font-size: 14px; font-weight: 700; color: #0f172a;">Total Fare:</td><td style="padding: 12px 0; text-align: right; font-size: 18px; font-weight: 800; color: #e65a15;">' . $formatted_total . '</td></tr>'
                . '</table>'
                // Détails mission (vehicle, route, passagers, bagages, sièges, tip, préférences, contact)
                . '<table style="width: 100%; border-collapse: collapse; margin-top: 18px; font-size: 13.5px;">'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Vehicle:</td><td style="padding: 10px 0; text-align: right; font-weight: 700; color: #0f172a;">' . esc_html( $status_v_title ) . '</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Pickup:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $status_pickup ) . '</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Drop-off:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $status_dropoff ) . '</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Date & Time:</td><td style="padding: 10px 0; text-align: right; font-weight: 700; color: #0f172a;">' . esc_html( $formatted_dt ) . '</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Passengers:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $status_pax ) . ' Pax</td></tr>'
                . '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Luggage:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $status_luggage_summary ) . '</td></tr>'
                . ( $status_baby > 0 ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Baby Seat:</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">x' . esc_html( $status_baby ) . '</td></tr>' : '' )
                . ( $status_booster > 0 ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Booster Seat:</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #0f172a;">x' . esc_html( $status_booster ) . '</td></tr>' : '' )
                . ( $status_tip > 0 ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 8px 0; color: #64748b;">Driver Tip:</td><td style="padding: 8px 0; text-align: right; font-weight: 600; color: #16a34a;">+' . number_format_i18n( $status_tip, 2 ) . ' ' . $currency_symbol . '</td></tr>' : '' )
                . ( $status_flight ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Flight:</td><td style="padding: 10px 0; text-align: right; font-weight: 700; color: #0284c7;">' . esc_html( $status_flight ) . '</td></tr>' : '' )
                . ( $status_sign ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Greeting Sign:</td><td style="padding: 10px 0; text-align: right; font-weight: 700; color: #0f172a;">' . esc_html( $status_sign ) . '</td></tr>' : '' )
                . ( ! empty( $status_notes ) ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Requests:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #e65a15; font-style: italic;">' . esc_html( $status_notes ) . '</td></tr>' : '' )
                . ( $status_phone ? '<tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 10px 0; color: #64748b;">Phone:</td><td style="padding: 10px 0; text-align: right; font-weight: 600; color: #0f172a;">' . esc_html( $status_phone ) . '</td></tr>' : '' )
                . '</table>'
                . '<div style="margin-top: 25px; padding: 14px 16px; background: #f8fafc; border-radius: 6px; font-size: 12.5px; color: #64748b; text-align: center;">'
                . 'If you have any questions, feel free to reply directly to this email.'
                . '</div>'
                . '</div>'
                . '<div style="background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 16px 30px; text-align: center; font-size: 11.5px; color: #64748b;">'
                . '<p style="margin: 0;">' . esc_html( $company_name ) . '</p>'
                . '</div>'
                . '</div>'
                . '</div>';
        };

        if ( class_exists( 'ETB_Ajax' ) ) {
            ETB_Ajax::send_client_emails_for_booking( $contacts, $subject, $build_status_msg, $headers );
        } else {
            wp_mail( $email, $subject, $build_status_msg( $name ), $headers );
        }
    }

    /**
     * Affiche la vue imprimable de la facture
     */
    public function handle_print_invoice() {
        $booking_id = absint( $_GET['booking_id'] ?? 0 );

        // Vérification que la réservation existe et est du bon type
        if ( ! $booking_id || 'tour_booking' !== get_post_type( $booking_id ) ) {
            wp_die( 'Réservation introuvable.' );
        }

        // Vérification nonce (spécifique à cette réservation)
        check_admin_referer( 'etb_print_invoice_' . $booking_id );

        // Capability check précis : lecture de cette réservation privée
        if ( ! current_user_can( 'read_tour_booking', $booking_id ) ) {
            wp_die( 'Accès refusé.' );
        }

        $invoice_file = ETB_PATH . 'templates/invoice-print.php';
        if ( file_exists( $invoice_file ) ) {
            include $invoice_file;
            exit;
        } else {
            wp_die( 'Fichier de facture introuvable.' );
        }
    }
}