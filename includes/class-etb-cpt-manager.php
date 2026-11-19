<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ETB_CPT_Manager {

    public function __construct() {
        add_filter( 'manage_tour_booking_posts_columns', array( $this, 'set_booking_columns' ) );
        add_action( 'manage_tour_booking_posts_custom_column', array( $this, 'render_booking_columns' ), 10, 2 );
        add_action( 'admin_menu', array( $this, 'cleanup_admin_submenus' ), 999 );
        add_action( 'admin_init', array( $this, 'ensure_booking_capabilities' ) );

        // Meta boxes pour le CPT tour_vehicle (noms/étiquettes admin)
        add_action( 'add_meta_boxes_tour_vehicle', array( $this, 'add_vehicle_meta_boxes' ) );
        add_action( 'save_post_tour_vehicle', array( $this, 'save_vehicle_meta' ), 10, 2 );
    }

    /**
     * Attribue les capacités de gestion des réservations aux administrateurs.
     * Idempotent : ne fait rien si les capacités existent déjà.
     */
    public function ensure_booking_capabilities() {
        $admin = get_role( 'administrator' );
        if ( ! $admin || $admin->has_cap( 'edit_tour_booking' ) ) {
            return;
        }

        $caps = array(
            'edit_tour_booking', 'read_tour_booking', 'delete_tour_booking',
            'edit_tour_bookings', 'edit_others_tour_bookings', 'publish_tour_bookings',
            'read_private_tour_bookings', 'delete_tour_bookings', 'delete_others_tour_bookings',
            'delete_private_tour_bookings', 'delete_published_tour_bookings',
            'edit_private_tour_bookings', 'edit_published_tour_bookings',
        );
        foreach ( $caps as $cap ) {
            $admin->add_cap( $cap );
        }
    }

    public function register_all_cpts() {
        $this->register_vehicle_cpt();
        $this->register_extra_cpt();
        $this->register_pickup_cpt();
        $this->register_booking_cpt();
        $this->register_promo_cpt();
    }

   
    private function register_vehicle_cpt() {
        register_post_type( 'tour_vehicle', array(
            'labels'       => array( 'name' => 'Véhicules', 'singular_name' => 'Véhicule' ),
            'public'       => true,
            'menu_icon'    => 'dashicons-car',
            // L'ajout de 'page-attributes' active la case "Ordre" dans l'éditeur WP
            'supports'     => array( 'title', 'thumbnail', 'page-attributes' ),
            'has_archive'  => false,
            'show_in_menu' => 'edit.php?post_type=tour_booking',
        ));
    }

    private function register_extra_cpt() {
        register_post_type( 'tour_extra', array(
            'labels'       => array( 'name' => 'Options', 'singular_name' => 'Option' ),
            'public'       => false,
            'show_ui'      => true,
            'menu_icon'    => 'dashicons-plus-alt',
            'supports'     => array( 'title' ),
            'show_in_menu' => 'edit.php?post_type=tour_booking',
        ));
    }

    private function register_pickup_cpt() {
        register_post_type( 'tour_pickup', array(
            'labels'       => array( 'name' => 'Points de départ', 'singular_name' => 'Point de départ' ),
            'public'       => false,
            'show_ui'      => true,
            'menu_icon'    => 'dashicons-location',
            'supports'     => array( 'title' ),
            'show_in_menu' => false, // Masqué
        ));
    }

    private function register_booking_cpt() {
        register_post_type( 'tour_booking', array(
            'labels'    => array( 
                'name'          => 'Réservations', 
                'singular_name' => 'Réservation',
                'menu_name'     => 'Tour Booking',
                'all_items'     => 'Toutes les Réservations',
            ),
            'public'          => false,
            'show_ui'         => true,
            'menu_icon'       => 'dashicons-car',
            'supports'        => array( 'title' ),
            'capability_type' => 'tour_booking',
            'map_meta_cap'    => true,
            'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
        ));
    }

    private function register_promo_cpt() {
        register_post_type( 'tour_promo', array(
            'labels'       => array( 'name' => 'Codes Promo', 'singular_name' => 'Code Promo' ),
            'public'       => false,
            'show_ui'      => true,
            'menu_icon'    => 'dashicons-tag',
            'supports'     => array( 'title' ),
            'show_in_menu' => 'edit.php?post_type=tour_booking',
        ));
    }

    public function set_booking_columns( $columns ) {
        return array(
            'cb'       => $columns['cb'],
            'title'    => 'Référence',
            'customer' => 'Client',
            'trip'     => 'Trajet & Date',
            'total'    => 'Montant Total',
            'status'   => 'Statut',
            'date'     => 'Reçue le',
        );
    }

    public function render_booking_columns( $column, $post_id ) {
        switch ( $column ) {
            case 'customer':
                $name  = get_post_meta( $post_id, '_etb_customer_name', true );
                $phone = get_post_meta( $post_id, '_etb_customer_phone', true );
                echo '<strong>' . esc_html( $name ?: 'Non renseigné' ) . '</strong>';
                if ( $phone ) {
                    echo '<br><small>📞 ' . esc_html( $phone ) . '</small>';
                }
                break;

            case 'trip':
                $date           = get_post_meta( $post_id, '_etb_booking_date', true );
                $time           = get_post_meta( $post_id, '_etb_booking_time', true );
                $pickup_address = get_post_meta( $post_id, '_etb_pickup_address', true );
                $pickup_id      = get_post_meta( $post_id, '_etb_pickup_id', true );
                $pickup         = $pickup_address ?: ( $pickup_id ? get_the_title( $pickup_id ) : '' );
                
                if ( $date ) {
                    echo '📅 <strong>' . esc_html( $date ) . ( $time ? ' à ' . esc_html( $time ) : '' ) . '</strong><br>';
                }
                if ( $pickup ) {
                    echo '<small>📍 ' . esc_html( $pickup ) . '</small>';
                }
                break;

            case 'total':
                $price    = get_post_meta( $post_id, '_etb_total_price', true );
                $settings = get_option( 'etb_general_settings', array() );
                $currency = ! empty( $settings['currency'] ) ? sanitize_text_field( $settings['currency'] ) : '€';
                echo '<strong>' . number_format_i18n( (float) $price, 2 ) . ' ' . esc_html( $currency ) . '</strong>';
                break;
                
            case 'status':
                $status = get_post_meta( $post_id, '_etb_status', true ) ?: 'pending';
                $badges = array(
                    'pending'   => array( 'label' => 'En attente', 'bg' => '#e67e22' ),
                    'confirmed' => array( 'label' => 'Confirmée',  'bg' => '#27ae60' ),
                    'completed' => array( 'label' => 'Terminée',   'bg' => '#2980b9' ),
                    'cancelled' => array( 'label' => 'Annulée',    'bg' => '#c0392b' ),
                );
                $badge = isset( $badges[ $status ] ) ? $badges[ $status ] : $badges['pending'];
                echo '<span style="background:' . $badge['bg'] . '; color:#fff; padding:4px 8px; border-radius:3px; font-weight:600; font-size:11px;">' . esc_html( $badge['label'] ) . '</span>';
                break;
        }
    }

    public function cleanup_admin_submenus() {
        remove_submenu_page( 'edit.php?post_type=tour_booking', 'post-new.php?post_type=tour_booking' );
    }

    /**
     * Ajoute la méta box « Libellés d'affichage » sur l'écran d'édition du véhicule.
     */
    public function add_vehicle_meta_boxes() {
        add_meta_box(
            'etb_vehicle_labels',
            'Libellés d\'affichage (Front)',
            array( $this, 'render_vehicle_meta_box' ),
            'tour_vehicle',
            'normal',
            'default'
        );
    }

    /**
     * Affiche les champs de la méta box véhicule.
     */
    public function render_vehicle_meta_box( $post ) {
        wp_nonce_field( 'etb_vehicle_labels_save', 'etb_vehicle_labels_nonce' );

        $display_name = get_post_meta( $post->ID, '_etb_vehicle_display_name', true );
        $vehicle_type = get_post_meta( $post->ID, '_etb_vehicle_type', true );

        // Valeurs par défaut suggérées basées sur le mapping hardcodé
        $default_labels = class_exists( 'ETB_Vehicle_Labels' )
            ? ETB_Vehicle_Labels::get( $post->post_title )
            : array( 'name' => '', 'type' => '' );
        ?>
        <table class="form-table" style="width: 100%;">
            <tr>
                <th scope="row" style="width: 200px;">
                    <label for="etb_vehicle_display_name">Nom commercial affiché</label>
                </th>
                <td>
                    <input type="text" id="etb_vehicle_display_name" name="etb_vehicle_display_name"
                           value="<?php echo esc_attr( $display_name ); ?>"
                           class="regular-text"
                           placeholder="<?php echo esc_attr( $default_labels['name'] ); ?>">
                    <p class="description">
                        Nom affiché côté client (ex: <em>Mercedes V-Class</em>).
                        Laissé vide = calculé automatiquement depuis le titre.
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="etb_vehicle_type">Type de véhicule</label>
                </th>
                <td>
                    <input type="text" id="etb_vehicle_type" name="etb_vehicle_type"
                           value="<?php echo esc_attr( $vehicle_type ); ?>"
                           class="regular-text"
                           placeholder="<?php echo esc_attr( $default_labels['type'] ); ?>">
                    <p class="description">
                        Type affiché sous le nom (ex: <em>Luxury Van</em>).
                        Laissé vide = calculé automatiquement depuis le titre.
                    </p>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * Sauvegarde les méta du véhicule.
     */
    public function save_vehicle_meta( $post_id, $post ) {
        // Vérification nonce
        if ( ! isset( $_POST['etb_vehicle_labels_nonce'] )
             || ! wp_verify_nonce( $_POST['etb_vehicle_labels_nonce'], 'etb_vehicle_labels_save' ) ) {
            return;
        }

        // Vérification autosave
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        // Vérification permissions
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        // Sauvegarde des champs
        if ( isset( $_POST['etb_vehicle_display_name'] ) ) {
            $val = sanitize_text_field( wp_unslash( $_POST['etb_vehicle_display_name'] ) );
            update_post_meta( $post_id, '_etb_vehicle_display_name', $val );
        }
        if ( isset( $_POST['etb_vehicle_type'] ) ) {
            $val = sanitize_text_field( wp_unslash( $_POST['etb_vehicle_type'] ) );
            update_post_meta( $post_id, '_etb_vehicle_type', $val );
        }
    }

}