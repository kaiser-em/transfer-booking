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