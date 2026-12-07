<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ETB_Pricing_Engine {

    public function __construct() {}

    /**
     * Recherche native et autonome des données de l'option de circuit
     * OPTIMISÉ: caching transient + pré-filtre LIKE pour éviter un scan complet
     */
    public static function find_circuit_option_data( $option_id, $circuit_id = 0 ) {
        if ( empty( $option_id ) ) {
            return null;
        }

        // 1. Tentative locale si circuit_id fourni (le plus rapide)
        if ( ! empty( $circuit_id ) ) {
            $options = get_post_meta( $circuit_id, '_circuit_options_data', true );
            if ( is_array( $options ) && isset( $options[ $option_id ] ) ) {
                $data = $options[ $option_id ];
                $data['circuit_id']    = $circuit_id;
                $data['circuit_title'] = get_the_title( $circuit_id );
                return $data;
            }
        }

        // 2. Vérifier le cache transient avant requête SQL (expire 1 heure)
        $cache_key = 'etb_circuit_option_' . md5( $option_id );
        $cached = get_transient( $cache_key );
        if ( false !== $cached ) {
            return $cached;
        }

        // 3. Requête SQL ciblée : pré-filtre LIKE sur la clé sérialisée exacte.
        // Format sérialisé PHP : s:length:"key"; — on cherche "s:*:option_id"; pour éviter
        // les faux positifs (ex: option_id="1" qui match "10", "11"...).
        global $wpdb;
        $like = '%s:%' . $wpdb->esc_like( '"' . $option_id . '"' ) . ';%';
        $meta_rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s",
            '_circuit_options_data',
            $like
        ) );

        if ( ! empty( $meta_rows ) ) {
            foreach ( $meta_rows as $row ) {
                $options = maybe_unserialize( $row->meta_value );
                if ( is_array( $options ) && isset( $options[ $option_id ] ) ) {
                    $data = $options[ $option_id ];
                    $data['circuit_id']    = $row->post_id;
                    $data['circuit_title'] = get_the_title( $row->post_id );

                    // Mettre en cache pour 1 heure
                    set_transient( $cache_key, $data, HOUR_IN_SECONDS );
                    return $data;
                }
            }
        }

        return null;
    }

    /**
     * Formate le libellé clair de la prestation
     */
    public static function get_circuit_option_label( $option_id, $circuit_id = 0, $default_fallback = '' ) {
        $option = self::find_circuit_option_data( $option_id, $circuit_id );
        if ( $option ) {
            $circuit_name = ! empty( $option['circuit_title'] ) ? $option['circuit_title'] : 'Circuit';
            $city_name    = ! empty( $option['city_name'] ) ? $option['city_name'] : 'Départ';
            $duration     = ! empty( $option['duration_hours'] ) ? $option['duration_hours'] : 1;

            $label = sprintf( '%s — Départ : %s (%sh)', $circuit_name, $city_name, $duration );
            return apply_filters( 'etb_circuit_option_label', $label, $option_id, $circuit_id );
        }

        return $default_fallback ?: apply_filters( 'etb_circuit_option_label', 'Transfert standard', $option_id, $circuit_id );
    }

    /**
     * Calcule le tarif total à partir des données validées du formulaire.
     */
    public function calculate_total( array $data ) {
        $vehicles_total   = 0;
        $pickup_surcharge = 0;
        $extras_total     = 0;

        $option_id  = ! empty( $data['option_id'] ) ? sanitize_text_field( $data['option_id'] ) : '';
        $circuit_id = ! empty( $data['circuit_id'] ) ? absint( $data['circuit_id'] ) : 0;

        $circuit_data      = self::find_circuit_option_data( $option_id, $circuit_id );
        $default_duration  = ( $circuit_data && isset( $circuit_data['duration_hours'] ) ) ? floatval( $circuit_data['duration_hours'] ) : 1.0;
        $default_add_price = ( $circuit_data && isset( $circuit_data['additional_price'] ) ) ? floatval( $circuit_data['additional_price'] ) : 0.0;

        $duration_hours           = apply_filters( 'etb_circuit_duration_hours', $default_duration, $option_id, $circuit_id );
        $circuit_additional_price = apply_filters( 'etb_circuit_additional_price', $default_add_price, $option_id, $circuit_id );

        // 1. Calcul des véhicules avec support des paliers (Forfait 10h & heures sup.)
        if ( ! empty( $data['vehicles'] ) && is_array( $data['vehicles'] ) ) {
            foreach ( $data['vehicles'] as $vehicle_id => $qty ) {
                $qty = min( 50, max( 0, (int) $qty ) );
                if ( $qty > 0 ) {
                    $vehicle_unit_price = self::calculate_vehicle_price( $vehicle_id, $duration_hours );
                    $vehicles_total    += ( $vehicle_unit_price * $qty );
                }
            }
        }

        // 2. Supplément pickup
        if ( ! empty( $data['pickup_id'] ) ) {
            $pickup_surcharge = (float) get_post_meta( $data['pickup_id'], '_etb_surcharge', true );
        }

        // 3. Calcul des extras (plafonné à 20)
        if ( ! empty( $data['extras'] ) && is_array( $data['extras'] ) ) {
            foreach ( $data['extras'] as $extra_id => $qty ) {
                $qty = min( 20, max( 0, (int) $qty ) );
                if ( $qty > 0 ) {
                    $extra_price = (float) get_post_meta( $extra_id, '_etb_price', true );
                    $price_type  = get_post_meta( $extra_id, '_etb_price_type', true );

                    if ( 'fixed' === $price_type ) {
                        $extras_total += $extra_price;
                    } else {
                        $extras_total += ( $extra_price * $qty );
                    }
                }
            }
        }

        $subtotal = $vehicles_total + $pickup_surcharge + $extras_total + $circuit_additional_price;
        $discount_amount = 0;
        $promo_code = ! empty( $data['promo'] ) ? strtoupper( trim( sanitize_text_field( $data['promo'] ) ) ) : '';

        // 4. Application du code promo avec contrôle d'activation
        if ( ! empty( $promo_code ) ) {
            $promo_query = new WP_Query( array(
                'post_type'      => 'tour_promo',
                'post_status'    => 'publish',
                'title'          => $promo_code,
                'posts_per_page' => 1,
            ) );

            if ( ! $promo_query->have_posts() ) {
                $promo_query = new WP_Query( array(
                    'post_type'      => 'tour_promo',
                    'post_status'    => 'publish',
                    'posts_per_page' => 1,
                    'meta_query'     => array(
                        array( 'key' => '_etb_promo_code', 'value' => $promo_code, 'compare' => '=' ),
                    ),
                ) );
            }

            if ( $promo_query->have_posts() ) {
                $promo_query->the_post();
                $promo_id = get_the_ID();

                // 1. Contrôle du statut actif
                $is_active = get_post_meta( $promo_id, '_etb_promo_active', true );

                // 2. Contrôle strict des dates de validité
                $today      = current_time( 'Y-m-d' );
                $valid_from = get_post_meta( $promo_id, '_etb_promo_valid_from', true );
                $valid_to   = get_post_meta( $promo_id, '_etb_promo_valid_to', true );
                $is_date_ok = ( empty( $valid_from ) || $today >= $valid_from ) && ( empty( $valid_to ) || $today <= $valid_to );

                // 3. Contrôle strict du quota d'utilisations
                $usage_limit = get_post_meta( $promo_id, '_etb_promo_usage_limit', true );
                $remaining   = get_post_meta( $promo_id, '_etb_promo_remaining', true );
                $is_quota_ok = true;

                if ( '' !== $usage_limit && (int) $usage_limit === 0 ) {
                    $is_quota_ok = false; // Désactivé si quota total = 0
                } elseif ( '' !== $remaining && is_numeric( $remaining ) && (int) $remaining <= 0 ) {
                    $is_quota_ok = false; // Épuisé si restant <= 0
                }

                // Application de la réduction UNIQUEMENT si toutes les conditions sont réunies
                if ( '0' !== $is_active && $is_date_ok && $is_quota_ok ) {
                    $discount_type = get_post_meta( $promo_id, '_etb_discount_type', true );
                    if ( empty( $discount_type ) ) {
                        $discount_type = get_post_meta( $promo_id, '_etb_promo_type', true ) ?: 'fixed';
                    }

                    $raw_value = get_post_meta( $promo_id, '_etb_discount_value', true );
                    if ( '' === $raw_value || false === $raw_value ) {
                        $raw_value = get_post_meta( $promo_id, '_etb_promo_value', true );
                    }
                    if ( '' === $raw_value || false === $raw_value ) {
                        $raw_value = get_post_meta( $promo_id, '_etb_value', true );
                    }
                    $discount_val = floatval( $raw_value );

                    if ( in_array( strtolower( $discount_type ), array( 'percentage', 'percent', 'pourcentage', '%' ), true ) ) {
                        $discount_amount = $subtotal * ( $discount_val / 100 );
                    } else {
                        $discount_amount = $discount_val;
                    }
                } else {
                    // Si le code est expiré ou épuisé : annulation complète de la remise et du code
                    $promo_code      = '';
                    $discount_amount = 0;
                }
                wp_reset_postdata();
            }
        }

        $grand_total = max( 0, $subtotal - $discount_amount );

        return array(
            'vehicles_total'           => $vehicles_total,
            'pickup_surcharge'         => $pickup_surcharge,
            'extras_total'             => $extras_total,
            'circuit_additional_price' => $circuit_additional_price,
            'duration_hours'           => $duration_hours,
            'discount_amount'          => $discount_amount,
            'promo_code'               => $promo_code,
            'grand_total'              => $grand_total,
        );
    }

    /**
     * Résout la configuration tarifaire horaire/forfaits normalisée d'un véhicule.
     *
     * Priorité : Kymark (exclusif dès qu'au moins un rate hourly/package existe)
     * sinon repli complet sur les champs WordPress du véhicule.
     *
     * @param int $vehicle_id ID du post tour_vehicle
     * @return array{
     *     source: string,
     *     fallback_reason: string,
     *     kymark_vehicle_id: string,
     *     pricing_group_id: string,
     *     hourly_rate: float,
     *     minimum_hours: float,
     *     hour_increment: float,
     *     packages: array
     * }
     */
    public static function resolve_vehicle_hourly_pricing( $vehicle_id ) {
        $vehicle_id        = absint( $vehicle_id );
        $kymark_vehicle_id = $vehicle_id ? trim( (string) get_post_meta( $vehicle_id, '_etb_kymark_vehicle_id', true ) ) : '';

        $fallback_reason = 'disabled';

        if ( class_exists( 'ETB_Kymark' ) && ETB_Kymark::is_hourly_pricing_enabled() ) {
            if ( '' === $kymark_vehicle_id ) {
                $fallback_reason = 'unlinked';
            } else {
                $group_id = ETB_Kymark::get_vehicle_pricing_group_id( $kymark_vehicle_id );
                if ( is_wp_error( $group_id ) ) {
                    $fallback_reason = 'api_error';
                } elseif ( '' === $group_id ) {
                    $fallback_reason = 'group_not_found';
                } else {
                    $rates_by_group = ETB_Kymark::get_rates_by_group();
                    if ( is_wp_error( $rates_by_group ) ) {
                        $fallback_reason = 'api_error';
                    } else {
                        $group_key   = strtolower( $group_id );
                        $group_rates = $rates_by_group[ $group_key ] ?? array();
                        $kymark_cfg  = self::build_kymark_hourly_config( $group_rates, $kymark_vehicle_id, $group_id );

                        if ( null !== $kymark_cfg ) {
                            return $kymark_cfg;
                        }
                        $fallback_reason = 'no_rates';
                    }
                }
            }
        }

        return self::build_wordpress_hourly_config( $vehicle_id, $kymark_vehicle_id, $fallback_reason );
    }

    /**
     * Construit une structure normalisée depuis les rates Kymark d'un pricing group.
     * Retourne null si aucun rate exploitable (hourly ou package) n'est présent.
     *
     * @param array  $group_rates
     * @param string $kymark_vehicle_id
     * @param string $pricing_group_id
     * @return array|null
     */
    public static function build_kymark_hourly_config( array $group_rates, $kymark_vehicle_id = '', $pricing_group_id = '' ) {
        $hourly_candidates = array();
        $packages          = array();

        foreach ( $group_rates as $rate ) {
            if ( ! is_array( $rate ) ) {
                continue;
            }
            if ( ( isset( $rate['enabled'] ) && ! $rate['enabled'] ) || ( isset( $rate['is_active'] ) && ! $rate['is_active'] ) ) {
                continue;
            }

            $rate_type = strtolower( trim( (string) ( $rate['rate_type'] ?? '' ) ) );

            if ( 'hourly' === $rate_type ) {
                $hourly_candidates[] = $rate;
            } elseif ( 'package' === $rate_type ) {
                $pkg_hours = floatval( $rate['package_hours'] ?? 0 );
                $pkg_value = floatval( $rate['rate_value'] ?? 0 );
                if ( $pkg_hours > 0 && $pkg_value > 0 ) {
                    $packages[] = array(
                        'id'                   => (string) ( $rate['id'] ?? '' ),
                        'package_name'         => (string) ( $rate['package_name'] ?? '' ),
                        'package_hours'        => $pkg_hours,
                        'rate_value'           => $pkg_value,
                        'additional_hour_rate' => max( 0.0, floatval( $rate['additional_hour_rate'] ?? 0 ) ),
                        'minimum_hours'        => max( 0.0, floatval( $rate['minimum_hours'] ?? 0 ) ),
                        'hour_increment'       => max( 0.0, floatval( $rate['hour_increment'] ?? 0 ) ),
                        'stack_order'          => intval( $rate['stack_order'] ?? 0 ),
                    );
                }
            }
        }

        // Tri des candidats horaires par stack_order croissant
        usort( $hourly_candidates, function ( $a, $b ) {
            return intval( $a['stack_order'] ?? 0 ) <=> intval( $b['stack_order'] ?? 0 );
        } );

        $hourly_rate    = 0.0;
        $minimum_hours  = 0.0;
        $hour_increment = 0.0;
        $has_hourly     = false;

        foreach ( $hourly_candidates as $hc ) {
            $val = max( 0.0, floatval( $hc['rate_value'] ?? 0 ) );
            if ( $val > 0 ) {
                $hourly_rate    = $val;
                $minimum_hours  = max( 0.0, floatval( $hc['minimum_hours'] ?? 0 ) );
                $hour_increment = max( 0.0, floatval( $hc['hour_increment'] ?? 0 ) );
                $has_hourly     = true;
                break;
            }
        }

        // Tri des forfaits par durée croissante (puis stack_order, puis montant)
        usort( $packages, function ( $a, $b ) {
            if ( abs( $a['package_hours'] - $b['package_hours'] ) > 1e-9 ) {
                return ( $a['package_hours'] < $b['package_hours'] ) ? -1 : 1;
            }
            if ( $a['stack_order'] !== $b['stack_order'] ) {
                return $a['stack_order'] <=> $b['stack_order'];
            }
            return $a['rate_value'] <=> $b['rate_value'];
        } );

        // Si aucun rate horaire valide mais des forfaits existent, récupérer
        // d'éventuels minimum_hours / hour_increment définis sur le premier forfait.
        if ( ! $has_hourly && ! empty( $packages ) ) {
            $minimum_hours  = $packages[0]['minimum_hours'];
            $hour_increment = $packages[0]['hour_increment'];
        }

        if ( $hourly_rate <= 0 && empty( $packages ) ) {
            return null;
        }

        $clean_packages = array();
        foreach ( $packages as $pkg ) {
            $clean_packages[] = array(
                'id'                   => $pkg['id'],
                'package_name'         => $pkg['package_name'],
                'package_hours'        => $pkg['package_hours'],
                'rate_value'           => $pkg['rate_value'],
                'additional_hour_rate' => $pkg['additional_hour_rate'],
            );
        }

        return array(
            'source'            => 'kymark',
            'fallback_reason'   => '',
            'kymark_vehicle_id' => (string) $kymark_vehicle_id,
            'pricing_group_id'  => (string) $pricing_group_id,
            'hourly_rate'       => $hourly_rate,
            'minimum_hours'     => $minimum_hours,
            'hour_increment'    => $hour_increment,
            'packages'          => $clean_packages,
        );
    }

    /**
     * Construit une structure normalisée depuis les meta WordPress (secours / rollback).
     */
    private static function build_wordpress_hourly_config( $vehicle_id, $kymark_vehicle_id = '', $fallback_reason = 'disabled' ) {
        $hourly_rate   = $vehicle_id ? max( 0.0, floatval( get_post_meta( $vehicle_id, '_etb_hourly_rate', true ) ) ) : 0.0;
        $base_price    = $vehicle_id ? max( 0.0, floatval( get_post_meta( $vehicle_id, '_etb_base_price', true ) ) ) : 0.0;
        $pack_10h      = $vehicle_id ? max( 0.0, floatval( get_post_meta( $vehicle_id, '_etb_pack_10h', true ) ) ) : 0.0;
        $sup_hour_rate = $vehicle_id ? max( 0.0, floatval( get_post_meta( $vehicle_id, '_etb_sup_hour_rate', true ) ) ) : 0.0;
        $min_hours     = $vehicle_id ? max( 0.0, floatval( get_post_meta( $vehicle_id, '_etb_min_hours', true ) ) ) : 0.0;

        $standard_hourly = $hourly_rate > 0 ? $hourly_rate : $base_price;
        $packages        = array();

        if ( $pack_10h > 0 ) {
            $packages[] = array(
                'id'                   => 'wp_pack_10h',
                'package_name'         => '10h Package',
                'package_hours'        => 10.0,
                'rate_value'           => $pack_10h,
                'additional_hour_rate' => $sup_hour_rate,
            );
        }

        return array(
            'source'            => 'wordpress',
            'fallback_reason'   => (string) $fallback_reason,
            'kymark_vehicle_id' => (string) $kymark_vehicle_id,
            'pricing_group_id'  => '',
            'hourly_rate'       => $standard_hourly,
            'minimum_hours'     => $min_hours,
            'hour_increment'    => 0.0,
            'packages'          => $packages,
        );
    }

    /**
     * Calcul pur (sans accès base ni API) du tarif horaire et de son détail
     * à partir d'une configuration normalisée.
     *
     * @param array $config         Configuration produite par le résolveur
     * @param float $duration_hours Durée demandée (en heures)
     * @return array{
     *     price: float,
     *     requested_duration: float,
     *     effective_duration: float,
     *     source: string,
     *     pricing_group_id: string,
     *     hourly_rate: float,
     *     minimum_hours: float,
     *     hour_increment: float,
     *     matched_package: array|null,
     *     extra_hours: float,
     *     extra_rate: float
     * }
     */
    public static function calculate_hourly_price_details_from_config( array $config, $duration_hours ) {
        $requested_duration = floatval( $duration_hours );
        if ( is_nan( $requested_duration ) ) {
            $requested_duration = 0.25;
        }
        // Plafond de sécurité (1e999 donnait un prix INF) ; ajustable via filtre
        $max_duration       = (float) apply_filters( 'etb_max_hourly_duration', 240.0 );
        $requested_duration = min( $requested_duration, $max_duration );
        $effective_duration = max( 0.25, $requested_duration );

        $min_hours = max( 0.0, floatval( $config['minimum_hours'] ?? 0 ) );
        if ( $min_hours > 0 && $effective_duration < $min_hours ) {
            $effective_duration = $min_hours;
        }

        $hour_increment = max( 0.0, floatval( $config['hour_increment'] ?? 0 ) );
        if ( $hour_increment > 0 ) {
            $steps              = ceil( ( $effective_duration / $hour_increment ) - 1e-9 );
            $effective_duration = round( $steps * $hour_increment, 4 );
        }

        $hourly_rate  = max( 0.0, floatval( $config['hourly_rate'] ?? 0 ) );
        $raw_packages = is_array( $config['packages'] ?? null ) ? $config['packages'] : array();

        $packages = array();
        foreach ( $raw_packages as $pkg ) {
            if ( ! is_array( $pkg ) ) {
                continue;
            }
            $pkg_hours = floatval( $pkg['package_hours'] ?? 0 );
            $pkg_value = floatval( $pkg['rate_value'] ?? 0 );
            if ( $pkg_hours > 0 && $pkg_value > 0 ) {
                $packages[] = array(
                    'id'                   => (string) ( $pkg['id'] ?? '' ),
                    'package_name'         => (string) ( $pkg['package_name'] ?? '' ),
                    'package_hours'        => $pkg_hours,
                    'rate_value'           => $pkg_value,
                    'additional_hour_rate' => max( 0.0, floatval( $pkg['additional_hour_rate'] ?? 0 ) ),
                );
            }
        }

        usort( $packages, function ( $a, $b ) {
            if ( abs( $a['package_hours'] - $b['package_hours'] ) > 1e-9 ) {
                return ( $a['package_hours'] < $b['package_hours'] ) ? -1 : 1;
            }
            return $a['rate_value'] <=> $b['rate_value'];
        } );

        $matched_package = null;
        $extra_hours     = 0.0;
        $extra_rate      = 0.0;
        $price           = 0.0;

        if ( ! empty( $packages ) ) {
            foreach ( $packages as $pkg ) {
                if ( $pkg['package_hours'] <= ( $effective_duration + 1e-9 ) ) {
                    $matched_package = $pkg;
                } else {
                    break;
                }
            }

            if ( null !== $matched_package ) {
                $extra_hours = max( 0.0, round( $effective_duration - $matched_package['package_hours'], 4 ) );
                $extra_rate  = $matched_package['additional_hour_rate'] > 0
                    ? $matched_package['additional_hour_rate']
                    : $hourly_rate;
                $price = round( $matched_package['rate_value'] + ( $extra_hours * $extra_rate ), 2 );
            } elseif ( $hourly_rate > 0 ) {
                $price = round( $effective_duration * $hourly_rate, 2 );
            } else {
                // Aucun tarif horaire : on facture le plus petit forfait
                $matched_package = $packages[0];
                $price           = round( $packages[0]['rate_value'], 2 );
            }
        } else {
            $price = round( $effective_duration * $hourly_rate, 2 );
        }

        return array(
            'price'              => (float) $price,
            'requested_duration' => $requested_duration,
            'effective_duration' => (float) $effective_duration,
            'source'             => (string) ( $config['source'] ?? 'wordpress' ),
            'pricing_group_id'   => (string) ( $config['pricing_group_id'] ?? '' ),
            'hourly_rate'        => $hourly_rate,
            'minimum_hours'      => $min_hours,
            'hour_increment'     => $hour_increment,
            'matched_package'    => $matched_package,
            'extra_hours'        => (float) $extra_hours,
            'extra_rate'         => (float) $extra_rate,
        );
    }

    /**
     * Calcul pur (sans accès base ni API) du montant horaire depuis une configuration normalisée.
     *
     * @param array $config
     * @param float $duration_hours
     * @return float
     */
    public static function calculate_hourly_price_from_config( array $config, $duration_hours ) {
        $details = self::calculate_hourly_price_details_from_config( $config, $duration_hours );
        return (float) $details['price'];
    }

    /**
     * Calcule le prix unitaire d'un véhicule et retourne le détail complet (durée facturée, source, forfait…).
     *
     * @param int   $vehicle_id
     * @param float $duration_hours
     * @return array
     */
    public static function calculate_vehicle_price_details( $vehicle_id, $duration_hours ) {
        $config = self::resolve_vehicle_hourly_pricing( $vehicle_id );
        return self::calculate_hourly_price_details_from_config( $config, $duration_hours );
    }

    /**
     * Calcule le prix unitaire d'un véhicule selon la durée et les paliers tarifaires.
     * Conserve la signature historique utilisée par checkout, devis et facture.
     */
    public static function calculate_vehicle_price( $vehicle_id, $duration_hours ) {
        $details = self::calculate_vehicle_price_details( $vehicle_id, $duration_hours );
        return (float) $details['price'];
    }
}