<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Helpers partagés pour les gabarits (templates).
 * Évite la duplication de logique de récupération des infos entreprise.
 */

if ( ! function_exists( 'etb_get_company_info' ) ) {
	/**
	 * Retourne un tableau associatif avec les informations d'entreprise formatées.
	 *
	 * @return array{
	 *     legal_name: string,
	 *     subtitle: string,
	 *     address_line1: string,
	 *     address_line2: string,
	 *     logo_url: string,
	 *     terms_url: string,
	 *     currency_symbol: string,
	 *     site_name: string
	 * }
	 */
	function etb_get_company_info() {
		$gen_settings = get_option( 'etb_general_settings', array() );

		return array(
			'legal_name'     => ! empty( $gen_settings['company_legal_name'] ) ? sanitize_text_field( $gen_settings['company_legal_name'] ) : get_bloginfo( 'name' ),
			'subtitle'       => ! empty( $gen_settings['company_subtitle'] ) ? sanitize_text_field( $gen_settings['company_subtitle'] ) : '',
			'address_line1'  => ! empty( $gen_settings['company_address_line1'] ) ? sanitize_text_field( $gen_settings['company_address_line1'] ) : '',
			'address_line2'  => ! empty( $gen_settings['company_address_line2'] ) ? sanitize_text_field( $gen_settings['company_address_line2'] ) : '',
			'logo_url'       => ! empty( $gen_settings['company_logo_url'] ) ? esc_url( $gen_settings['company_logo_url'] ) : '',
			'terms_url'      => ! empty( $gen_settings['terms_url'] ) ? esc_url( $gen_settings['terms_url'] ) : '',
			'currency_symbol'=> ! empty( $gen_settings['currency'] ) ? sanitize_text_field( $gen_settings['currency'] ) : '€',
			'site_name'      => get_bloginfo( 'name' ),
		);
	}
}

if ( ! function_exists( 'etb_get_currency_symbol' ) ) {
	/**
	 * Raccourci pour récupérer uniquement le symbole de devise.
	 */
	function etb_get_currency_symbol() {
		$gen_settings = get_option( 'etb_general_settings', array() );
		return ! empty( $gen_settings['currency'] ) ? sanitize_text_field( $gen_settings['currency'] ) : '€';
	}
}

if ( ! function_exists( 'etb_get_plugin_timezone' ) ) {
	/**
	 * Retourne le fuseau horaire configuré pour le plugin (ou celui de WordPress).
	 *
	 * @return DateTimeZone
	 */
	function etb_get_plugin_timezone() {
		$gen_settings = get_option( 'etb_general_settings', array() );
		$tz_name      = $gen_settings['timezone'] ?? '';
		if ( ! empty( $tz_name ) && in_array( $tz_name, timezone_identifiers_list(), true ) ) {
			return new DateTimeZone( $tz_name );
		}
		return wp_timezone();
	}
}

if ( ! function_exists( 'etb_get_min_delay_hours' ) ) {
	/**
	 * Retourne le seuil d'urgence configuré (min_delay en heures, défaut 24h).
	 *
	 * @return int
	 */
	function etb_get_min_delay_hours() {
		$gen_settings = get_option( 'etb_general_settings', array() );
		if ( isset( $gen_settings['min_delay'] ) && '' !== (string) $gen_settings['min_delay'] ) {
			return absint( $gen_settings['min_delay'] );
		}
		return 24;
	}
}

if ( ! function_exists( 'etb_parse_pickup_timestamp' ) ) {
	/**
	 * Convertit une date et une heure de prise en charge dans le fuseau du plugin
	 * en timestamp Unix (UTC). Gère les formats "21:00" et "09:00 PM".
	 *
	 * @param string $date Date au format Y-m-d (ou compatible DateTime).
	 * @param string $time Heure (défaut '09:00').
	 * @return int|false
	 */
	function etb_parse_pickup_timestamp( $date, $time = '09:00' ) {
		$date = trim( (string) $date );
		$time = trim( (string) $time );

		if ( '' === $date ) {
			return false;
		}
		if ( '' === $time || '-- : --' === $time ) {
			$time = '09:00';
		}

		$tz = etb_get_plugin_timezone();
		try {
			$dt = new DateTimeImmutable( $date . ' ' . $time, $tz );
			return $dt->getTimestamp();
		} catch ( Exception $e ) {
			$short_time = substr( $time, 0, 5 ) . ':00';
			try {
				$dt = new DateTimeImmutable( $date . ' ' . $short_time, $tz );
				return $dt->getTimestamp();
			} catch ( Exception $e2 ) {
				return false;
			}
		}
	}
}

if ( ! function_exists( 'etb_is_pickup_urgent' ) ) {
	/**
	 * Vérifie si une prise en charge est urgente (dans moins de min_delay heures).
	 * Inclut une marge de 3 minutes dans le passé pour rester cohérent avec
	 * la tolérance de soumission serveur.
	 *
	 * @param string   $date            Date de pickup.
	 * @param string   $time            Heure de pickup.
	 * @param int|null $min_delay_hours Seuil en heures (optionnel).
	 * @param int|null $now_timestamp   Horodatage courant UTC (optionnel).
	 * @return bool
	 */
	function etb_is_pickup_urgent( $date, $time = '09:00', $min_delay_hours = null, $now_timestamp = null ) {
		$min_delay = ( null === $min_delay_hours ) ? etb_get_min_delay_hours() : absint( $min_delay_hours );
		if ( $min_delay <= 0 ) {
			return false;
		}

		$pickup_ts = etb_parse_pickup_timestamp( $date, $time );
		if ( ! $pickup_ts ) {
			return false;
		}

		$now  = ( null === $now_timestamp ) ? time() : (int) $now_timestamp;
		$diff = $pickup_ts - $now;

		return ( $diff >= -180 && $diff < ( $min_delay * HOUR_IN_SECONDS ) );
	}
}

if ( ! function_exists( 'etb_is_vehicle_upon_request' ) ) {
	/**
	 * Vérifie côté serveur si un véhicule impose une validation manuelle (Upon Request).
	 *
	 * @param int    $vehicle_id ID du véhicule.
	 * @param string $mode       Mode ('transfer' ou 'hourly').
	 * @return bool
	 */
	function etb_is_vehicle_upon_request( $vehicle_id, $mode = 'transfer' ) {
		$vehicle_id = absint( $vehicle_id );
		if ( ! $vehicle_id ) {
			return false;
		}
		if ( '1' === (string) get_post_meta( $vehicle_id, '_etb_upon_request', true ) ) {
			return true;
		}
		if ( 'hourly' === $mode && '1' === (string) get_post_meta( $vehicle_id, '_etb_hourly_quote_only', true ) ) {
			return true;
		}
		if ( 'transfer' === $mode && '1' === (string) get_post_meta( $vehicle_id, '_etb_transfer_quote_only', true ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'etb_get_urgent_pickup_heading' ) ) {
	/**
	 * Retourne le titre traduit du bandeau d'urgence adapté au seuil configuré.
	 *
	 * @param int|null $min_delay_hours Seuil en heures (optionnel).
	 * @return string
	 */
	function etb_get_urgent_pickup_heading( $min_delay_hours = null ) {
		$hours = ( null === $min_delay_hours ) ? etb_get_min_delay_hours() : absint( $min_delay_hours );
		if ( 24 === $hours ) {
			return ETB_I18n::t( 'Pickup in less than 24h?' );
		}
		return sprintf( ETB_I18n::t( 'Pickup in less than %dh?' ), $hours );
	}
}