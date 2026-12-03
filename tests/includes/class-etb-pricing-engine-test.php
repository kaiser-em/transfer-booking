<?php
/**
 * Tests for ETB_Pricing_Engine
 */
class ETB_Pricing_Engine_Test extends WP_UnitTestCase {

	private $circuit_id;
	private $option_id = 'option_123';

	private $created_vehicle_ids = array();
	private $original_general_settings = null;

	public function set_up(): void {
		parent::set_up();

		$this->original_general_settings = get_option( 'etb_general_settings', null );
		$this->created_vehicle_ids       = array();

		$this->circuit_id = $this->factory->post->create( array( 'post_type' => 'tour_circuit' ) );

		update_post_meta( $this->circuit_id, '_circuit_options_data', array(
			$this->option_id => array(
				'duration_hours'   => 2.5,
				'additional_price' => 50.0,
				'city_name'        => 'Nice',
			),
		) );

		delete_transient( 'etb_circuit_option_' . md5( $this->option_id ) );
		if ( class_exists( 'ETB_Kymark' ) ) {
			ETB_Kymark::refresh_pricing_cache();
		}
	}

	public function tear_down(): void {
		delete_transient( 'etb_circuit_option_' . md5( $this->option_id ) );
		if ( class_exists( 'ETB_Kymark' ) ) {
			ETB_Kymark::refresh_pricing_cache();
		}
		if ( null === $this->original_general_settings ) {
			delete_option( 'etb_general_settings' );
		} else {
			update_option( 'etb_general_settings', $this->original_general_settings );
		}
		foreach ( $this->created_vehicle_ids as $vid ) {
			wp_delete_post( $vid, true );
		}
		wp_delete_post( $this->circuit_id, true );

		parent::tear_down();
	}

	public function test_find_circuit_option_data_with_circuit_id() {
		$result = ETB_Pricing_Engine::find_circuit_option_data( $this->option_id, $this->circuit_id );

		$this->assertIsArray( $result );
		$this->assertSame( $this->circuit_id, $result['circuit_id'] );
		$this->assertSame( 'Nice', $result['city_name'] );
	}

	public function test_find_circuit_option_data_without_circuit_id_uses_sql_and_cache() {
		$result = ETB_Pricing_Engine::find_circuit_option_data( $this->option_id );

		$this->assertIsArray( $result );
		$this->assertSame( $this->circuit_id, $result['circuit_id'] );
		$this->assertSame( 'Nice', $result['city_name'] );

		// The result must now be cached in a transient.
		$this->assertNotFalse( get_transient( 'etb_circuit_option_' . md5( $this->option_id ) ) );
	}

	public function test_find_circuit_option_data_returns_null_for_unknown_option() {
		$this->assertNull( ETB_Pricing_Engine::find_circuit_option_data( 'unknown_option' ) );
	}

	public function test_find_circuit_option_data_returns_null_for_empty_option() {
		$this->assertNull( ETB_Pricing_Engine::find_circuit_option_data( '' ) );
	}

	public function test_calculate_vehicle_price() {
		$vehicle_id = $this->factory->post->create( array( 'post_type' => 'tour_vehicle' ) );
		update_post_meta( $vehicle_id, '_etb_hourly_rate', 50.0 );
		update_post_meta( $vehicle_id, '_etb_base_price', 100.0 );
		update_post_meta( $vehicle_id, '_etb_pack_10h', 400.0 );
		update_post_meta( $vehicle_id, '_etb_sup_hour_rate', 30.0 );

		$this->assertEquals( 75.0, ETB_Pricing_Engine::calculate_vehicle_price( $vehicle_id, 1.5 ) );
		$this->assertEquals( 400.0, ETB_Pricing_Engine::calculate_vehicle_price( $vehicle_id, 10 ) );
		$this->assertEquals( 430.0, ETB_Pricing_Engine::calculate_vehicle_price( $vehicle_id, 11 ) );
	}

	public function test_calculate_vehicle_price_falls_back_to_base_price() {
		$vehicle_id = $this->factory->post->create( array( 'post_type' => 'tour_vehicle' ) );
		update_post_meta( $vehicle_id, '_etb_base_price', 40.0 );

		$this->assertEquals( 80.0, ETB_Pricing_Engine::calculate_vehicle_price( $vehicle_id, 2 ) );
	}

	public function test_calculate_total_includes_vehicle_and_circuit_price() {
		$vehicle_id = $this->factory->post->create( array( 'post_type' => 'tour_vehicle' ) );
		update_post_meta( $vehicle_id, '_etb_hourly_rate', 50.0 );

		$engine = new ETB_Pricing_Engine();
		$result = $engine->calculate_total( array(
			'option_id'  => $this->option_id,
			'circuit_id' => $this->circuit_id,
			'vehicles'   => array( $vehicle_id => 1 ),
			'pickup_id'  => 0,
			'extras'     => array(),
			'promo'      => '',
		) );

		// 50 / hour * 2.5 hours = 125, plus 50 circuit supplement.
		$this->assertEquals( 125.0, $result['vehicles_total'] );
		$this->assertEquals( 50.0, $result['circuit_additional_price'] );
		$this->assertEquals( 175.0, $result['grand_total'] );
	}

	public function test_calculate_total_applies_fixed_promo_discount() {
		$vehicle_id = $this->factory->post->create( array( 'post_type' => 'tour_vehicle' ) );
		update_post_meta( $vehicle_id, '_etb_hourly_rate', 50.0 );

		$promo_id = $this->factory->post->create( array(
			'post_type'   => 'tour_promo',
			'post_title'  => 'SUMMER20',
			'post_status' => 'publish',
		) );
		update_post_meta( $promo_id, '_etb_promo_active', '1' );
		update_post_meta( $promo_id, '_etb_discount_type', 'fixed' );
		update_post_meta( $promo_id, '_etb_discount_value', 20 );

		$engine = new ETB_Pricing_Engine();
		$result = $engine->calculate_total( array(
			'option_id'  => $this->option_id,
			'circuit_id' => $this->circuit_id,
			'vehicles'   => array( $vehicle_id => 1 ),
			'pickup_id'  => 0,
			'extras'     => array(),
			'promo'      => 'SUMMER20',
		) );

		$this->assertEquals( 20.0, $result['discount_amount'] );
		$this->assertEquals( 'SUMMER20', $result['promo_code'] );
		$this->assertEquals( 155.0, $result['grand_total'] );
	}

	private function create_test_vehicle( array $meta = array() ): int {
		$vid = $this->factory->post->create( array( 'post_type' => 'tour_vehicle', 'post_status' => 'publish' ) );
		$this->created_vehicle_ids[] = $vid;
		foreach ( $meta as $key => $val ) {
			update_post_meta( $vid, $key, $val );
		}
		return $vid;
	}

	private function seed_kymark_production_cache(): void {
		update_option( 'etb_general_settings', array(
			'active_dispatcher'             => 'kymark',
			'kymark_api_token'              => 'test_token',
			'kymark_hourly_pricing_enabled' => '1',
		) );

		$vehicles = array(
			array(
				'id'               => '3b8f5a1f-503c-459a-9b74-bbd0dbba4efa',
				'name'             => 'Mercedes Vito',
				'pricing_group_id' => '724c6f57-eca7-4ba6-9a94-61c81b38cbaf',
				'status'           => 'available',
			),
			array(
				'id'               => '04288fa9-057b-4fe6-bd07-12e6eaaf5540',
				'name'             => 'Mercedes E Class',
				'pricing_group_id' => 'baf2d238-5903-4770-88dd-20780a537f33',
				'status'           => 'available',
			),
			array(
				'id'               => '04c4153e-d5f9-4583-8fb6-4edf5742a101',
				'name'             => 'Mercedes SPRINTER VIP',
				'pricing_group_id' => 'ec815c24-a0c3-406c-9b9c-dc782aec660b',
				'status'           => 'available',
			),
			array(
				'id'               => 'vehicle-no-rates',
				'name'             => 'Vehicle No Hourly Rates',
				'pricing_group_id' => 'group-distance-only',
				'status'           => 'available',
			),
			array(
				'id'               => 'vehicle-pkg-only',
				'name'             => 'Vehicle Package Only',
				'pricing_group_id' => 'group-pkg-only',
				'status'           => 'available',
			),
		);

		$rates = array(
			// Vito
			array(
				'id'               => 'rate-vito-h',
				'pricing_group_id' => '724c6f57-eca7-4ba6-9a94-61c81b38cbaf',
				'rate_type'        => 'hourly',
				'rate_value'       => 97,
				'minimum_hours'    => 3,
				'hour_increment'   => 0.25,
				'stack_order'      => 1,
			),
			array(
				'id'                   => 'rate-vito-p10',
				'pricing_group_id'     => '724c6f57-eca7-4ba6-9a94-61c81b38cbaf',
				'rate_type'            => 'package',
				'rate_value'           => 900,
				'package_hours'        => 10,
				'package_name'         => '10h Package',
				'additional_hour_rate' => 90,
				'stack_order'          => 2,
			),
			// VIP Sprinter
			array(
				'id'               => 'rate-vipspr-h',
				'pricing_group_id' => 'ec815c24-a0c3-406c-9b9c-dc782aec660b',
				'rate_type'        => 'hourly',
				'rate_value'       => 197,
				'minimum_hours'    => 6,
				'hour_increment'   => 0.25,
				'stack_order'      => 1,
			),
			array(
				'id'                   => 'rate-vipspr-p10',
				'pricing_group_id'     => 'ec815c24-a0c3-406c-9b9c-dc782aec660b',
				'rate_type'            => 'package',
				'rate_value'           => 1700,
				'package_hours'        => 10,
				'package_name'         => '10h Package',
				'additional_hour_rate' => 170,
				'stack_order'          => 2,
			),
			// E-Class (inclut 8h + 10h + distance à ignorer)
			array(
				'id'               => 'rate-e-h',
				'pricing_group_id' => 'baf2d238-5903-4770-88dd-20780a537f33',
				'rate_type'        => 'hourly',
				'rate_value'       => 87,
				'minimum_hours'    => 3,
				'hour_increment'   => 0.25,
				'stack_order'      => 1,
			),
			array(
				'id'                   => 'rate-e-p10',
				'pricing_group_id'     => 'baf2d238-5903-4770-88dd-20780a537f33',
				'rate_type'            => 'package',
				'rate_value'           => 800,
				'package_hours'        => 10,
				'package_name'         => '10h Package',
				'additional_hour_rate' => 80,
				'stack_order'          => 3,
			),
			array(
				'id'                   => 'rate-e-p8',
				'pricing_group_id'     => 'baf2d238-5903-4770-88dd-20780a537f33',
				'rate_type'            => 'package',
				'rate_value'           => 850,
				'package_hours'        => 8,
				'package_name'         => '8h Package',
				'additional_hour_rate' => 85,
				'stack_order'          => 2,
			),
			array(
				'id'               => 'rate-e-dist',
				'pricing_group_id' => 'baf2d238-5903-4770-88dd-20780a537f33',
				'rate_type'        => 'distance',
				'rate_value'       => 300,
				'base_price'       => 300,
			),
			array(
				'id'               => 'rate-e-min',
				'pricing_group_id' => 'baf2d238-5903-4770-88dd-20780a537f33',
				'rate_type'        => 'per_minute',
				'rate_value'       => 5,
			),
			// Distance only
			array(
				'id'               => 'rate-dist-only',
				'pricing_group_id' => 'group-distance-only',
				'rate_type'        => 'distance',
				'rate_value'       => 120,
			),
			// Package only (sans hourly)
			array(
				'id'                   => 'rate-pkg-only',
				'pricing_group_id'     => 'group-pkg-only',
				'rate_type'            => 'package',
				'rate_value'           => 900,
				'package_hours'        => 10,
				'package_name'         => 'Forfait 10h',
				'additional_hour_rate' => 0,
			),
		);

		set_transient( ETB_Kymark::CACHE_VEHICLES, $vehicles, ETB_Kymark::CACHE_TTL );
		set_transient( ETB_Kymark::CACHE_RATES, $rates, ETB_Kymark::CACHE_TTL );
	}

	public function test_pure_hourly_calculation_validation_matrix() {
		$vito = array(
			'source'         => 'kymark',
			'hourly_rate'    => 97.0,
			'minimum_hours'  => 3.0,
			'hour_increment' => 0.25,
			'packages'       => array(
				array(
					'package_hours'        => 10.0,
					'rate_value'           => 900.0,
					'additional_hour_rate' => 90.0,
				),
			),
		);

		$vip_sprinter = array(
			'source'         => 'kymark',
			'hourly_rate'    => 197.0,
			'minimum_hours'  => 6.0,
			'hour_increment' => 0.25,
			'packages'       => array(
				array(
					'package_hours'        => 10.0,
					'rate_value'           => 1700.0,
					'additional_hour_rate' => 170.0,
				),
			),
		);

		$e_class = array(
			'source'         => 'kymark',
			'hourly_rate'    => 87.0,
			'minimum_hours'  => 3.0,
			'hour_increment' => 0.25,
			'packages'       => array(
				array(
					'package_hours'        => 8.0,
					'rate_value'           => 850.0,
					'additional_hour_rate' => 85.0,
				),
				array(
					'package_hours'        => 10.0,
					'rate_value'           => 800.0,
					'additional_hour_rate' => 80.0,
				),
			),
		);

		$cases = array(
			array( $vito, 1.0, 291.00, 'Vito 1h' ),
			array( $vito, 3.0, 291.00, 'Vito 3h' ),
			array( $vito, 3.25, 315.25, 'Vito 3.25h' ),
			array( $vito, 5.0, 485.00, 'Vito 5h' ),
			array( $vito, 9.75, 945.75, 'Vito 9.75h' ),
			array( $vito, 10.0, 900.00, 'Vito 10h' ),
			array( $vito, 10.5, 945.00, 'Vito 10.5h' ),
			array( $vito, 12.0, 1080.00, 'Vito 12h' ),
			array( $vip_sprinter, 4.0, 1182.00, 'VIP Sprinter 4h' ),
			array( $vip_sprinter, 10.0, 1700.00, 'VIP Sprinter 10h' ),
			array( $e_class, 7.0, 609.00, 'E-Class 7h' ),
			array( $e_class, 8.0, 850.00, 'E-Class 8h' ),
			array( $e_class, 9.0, 935.00, 'E-Class 9h' ),
			array( $e_class, 10.0, 800.00, 'E-Class 10h' ),
			array( $e_class, 11.0, 880.00, 'E-Class 11h' ),
		);

		foreach ( $cases as $case ) {
			list( $cfg, $duration, $expected, $label ) = $case;
			$this->assertSame(
				$expected,
				ETB_Pricing_Engine::calculate_hourly_price_from_config( $cfg, $duration ),
				$label
			);
		}
	}

	public function test_pure_hourly_calculation_edge_cases() {
		// Minimum technique 0.25h
		$cfg_no_min = array(
			'hourly_rate'    => 100.0,
			'minimum_hours'  => 0.0,
			'hour_increment' => 0.25,
			'packages'       => array(),
		);
		$this->assertSame( 25.00, ETB_Pricing_Engine::calculate_hourly_price_from_config( $cfg_no_min, 0.1 ) );

		// Arrondi au pas supérieur : 3.10h -> 3.25h * 97 = 315.25
		$cfg_step = array(
			'hourly_rate'    => 97.0,
			'minimum_hours'  => 3.0,
			'hour_increment' => 0.25,
			'packages'       => array(),
		);
		$details = ETB_Pricing_Engine::calculate_hourly_price_details_from_config( $cfg_step, 3.10 );
		$this->assertSame( 3.25, $details['effective_duration'] );
		$this->assertSame( 315.25, $details['price'] );

		// Forfait sans additional_hour_rate -> utilise hourly_rate (800 + 1 * 90 = 890)
		$cfg_no_sup = array(
			'hourly_rate'    => 90.0,
			'minimum_hours'  => 3.0,
			'hour_increment' => 0.25,
			'packages'       => array(
				array(
					'package_hours'        => 10.0,
					'rate_value'           => 800.0,
					'additional_hour_rate' => 0.0,
				),
			),
		);
		$this->assertSame( 890.00, ETB_Pricing_Engine::calculate_hourly_price_from_config( $cfg_no_sup, 11.0 ) );

		// Forfait uniquement sans hourly_rate -> facture le plus petit forfait
		$cfg_pkg_only = array(
			'hourly_rate'    => 0.0,
			'minimum_hours'  => 0.0,
			'hour_increment' => 0.25,
			'packages'       => array(
				array(
					'package_hours'        => 10.0,
					'rate_value'           => 900.0,
					'additional_hour_rate' => 90.0,
				),
			),
		);
		$this->assertSame( 900.00, ETB_Pricing_Engine::calculate_hourly_price_from_config( $cfg_pkg_only, 4.0 ) );
		$this->assertSame( 990.00, ETB_Pricing_Engine::calculate_hourly_price_from_config( $cfg_pkg_only, 11.0 ) );

		// Arrondi à 2 décimales
		$cfg_dec = array(
			'hourly_rate'    => 97.33,
			'minimum_hours'  => 0.0,
			'hour_increment' => 0.25,
			'packages'       => array(),
		);
		$this->assertSame( 121.66, ETB_Pricing_Engine::calculate_hourly_price_from_config( $cfg_dec, 1.25 ) );
	}

	public function test_kymark_is_exclusive_and_triggers_zero_http_when_cached() {
		$this->seed_kymark_production_cache();

		$http_calls = 0;
		$http_guard = function () use ( &$http_calls ) {
			$http_calls++;
			return new WP_Error( 'unexpected_http', 'Should not call remote API when cache is warm' );
		};
		add_filter( 'pre_http_request', $http_guard );

		try {
			$e_class_id = $this->create_test_vehicle( array(
				'_etb_kymark_vehicle_id' => '04288fa9-057b-4fe6-bd07-12e6eaaf5540',
				'_etb_base_price'        => 999.0,
				'_etb_hourly_rate'       => 10.0,
				'_etb_pack_10h'          => 50.0,
				'_etb_sup_hour_rate'     => 5.0,
				'_etb_min_hours'         => 1,
			) );

			$resolved = ETB_Pricing_Engine::resolve_vehicle_hourly_pricing( $e_class_id );
			$this->assertSame( 'kymark', $resolved['source'] );
			$this->assertSame( 87.0, $resolved['hourly_rate'] );
			$this->assertSame( 3.0, $resolved['minimum_hours'] );
			$this->assertSame( 0.25, $resolved['hour_increment'] );
			$this->assertCount( 2, $resolved['packages'] );

			$this->assertSame( 261.00, ETB_Pricing_Engine::calculate_vehicle_price( $e_class_id, 1.0 ) );
			$this->assertSame( 609.00, ETB_Pricing_Engine::calculate_vehicle_price( $e_class_id, 7.0 ) );
			$this->assertSame( 850.00, ETB_Pricing_Engine::calculate_vehicle_price( $e_class_id, 8.0 ) );
			$this->assertSame( 935.00, ETB_Pricing_Engine::calculate_vehicle_price( $e_class_id, 9.0 ) );
			$this->assertSame( 800.00, ETB_Pricing_Engine::calculate_vehicle_price( $e_class_id, 10.0 ) );
			$this->assertSame( 880.00, ETB_Pricing_Engine::calculate_vehicle_price( $e_class_id, 11.0 ) );

			$this->assertSame( 0, $http_calls );
		} finally {
			remove_filter( 'pre_http_request', $http_guard );
		}
	}

	public function test_kymark_package_only_never_uses_wp_base_price_as_hourly_rate() {
		$this->seed_kymark_production_cache();

		$vid = $this->create_test_vehicle( array(
			'_etb_kymark_vehicle_id' => 'vehicle-pkg-only',
			'_etb_base_price'        => 555.0,
			'_etb_hourly_rate'       => 444.0,
			'_etb_sup_hour_rate'     => 333.0,
		) );

		$resolved = ETB_Pricing_Engine::resolve_vehicle_hourly_pricing( $vid );
		$this->assertSame( 'kymark', $resolved['source'] );
		$this->assertSame( 0.0, $resolved['hourly_rate'] );
		$this->assertSame( 900.00, ETB_Pricing_Engine::calculate_vehicle_price( $vid, 4.0 ) );
		$this->assertSame( 900.00, ETB_Pricing_Engine::calculate_vehicle_price( $vid, 11.0 ) );
	}

	public function test_hourly_fallback_to_wordpress_when_unlinked_no_rates_or_toggled_off() {
		$this->seed_kymark_production_cache();

		// 1. Véhicule non lié
		$unlinked_id = $this->create_test_vehicle( array(
			'_etb_hourly_rate'   => 60.0,
			'_etb_pack_10h'      => 500.0,
			'_etb_sup_hour_rate' => 45.0,
		) );
		$res_unlinked = ETB_Pricing_Engine::resolve_vehicle_hourly_pricing( $unlinked_id );
		$this->assertSame( 'wordpress', $res_unlinked['source'] );
		$this->assertSame( 'unlinked', $res_unlinked['fallback_reason'] );
		$this->assertSame( 180.00, ETB_Pricing_Engine::calculate_vehicle_price( $unlinked_id, 3.0 ) );
		$this->assertSame( 545.00, ETB_Pricing_Engine::calculate_vehicle_price( $unlinked_id, 11.0 ) );

		// 2. Groupe inconnu
		$unknown_group_id = $this->create_test_vehicle( array(
			'_etb_kymark_vehicle_id' => 'non-existent-kymark-id',
			'_etb_hourly_rate'       => 70.0,
		) );
		$res_unknown = ETB_Pricing_Engine::resolve_vehicle_hourly_pricing( $unknown_group_id );
		$this->assertSame( 'wordpress', $res_unknown['source'] );
		$this->assertSame( 'group_not_found', $res_unknown['fallback_reason'] );
		$this->assertSame( 140.00, ETB_Pricing_Engine::calculate_vehicle_price( $unknown_group_id, 2.0 ) );

		// 3. Groupe sans rate hourly/package (distance uniquement)
		$no_rates_id = $this->create_test_vehicle( array(
			'_etb_kymark_vehicle_id' => 'vehicle-no-rates',
			'_etb_hourly_rate'       => 65.0,
		) );
		$res_no_rates = ETB_Pricing_Engine::resolve_vehicle_hourly_pricing( $no_rates_id );
		$this->assertSame( 'wordpress', $res_no_rates['source'] );
		$this->assertSame( 'no_rates', $res_no_rates['fallback_reason'] );
		$this->assertSame( 130.00, ETB_Pricing_Engine::calculate_vehicle_price( $no_rates_id, 2.0 ) );

		// 4. Interrupteur désactivé -> retour exact aux tarifs WordPress, 0 appel HTTP
		ETB_Kymark::refresh_pricing_cache();
		update_option( 'etb_general_settings', array(
			'active_dispatcher'             => 'kymark',
			'kymark_api_token'              => 'test_token',
			'kymark_hourly_pricing_enabled' => '0',
		) );
		$vito_wp_id = $this->create_test_vehicle( array(
			'_etb_kymark_vehicle_id' => '3b8f5a1f-503c-459a-9b74-bbd0dbba4efa',
			'_etb_hourly_rate'       => 55.0,
			'_etb_pack_10h'          => 450.0,
			'_etb_sup_hour_rate'     => 40.0,
		) );
		$res_disabled = ETB_Pricing_Engine::resolve_vehicle_hourly_pricing( $vito_wp_id );
		$this->assertSame( 'wordpress', $res_disabled['source'] );
		$this->assertSame( 'disabled', $res_disabled['fallback_reason'] );
		$this->assertSame( 55.00, ETB_Pricing_Engine::calculate_vehicle_price( $vito_wp_id, 1.0 ) );
		$this->assertSame( 490.00, ETB_Pricing_Engine::calculate_vehicle_price( $vito_wp_id, 11.0 ) );
	}

	public function test_hourly_fallback_to_wordpress_on_kymark_api_error() {
		ETB_Kymark::refresh_pricing_cache();
		update_option( 'etb_general_settings', array(
			'active_dispatcher'             => 'kymark',
			'kymark_api_token'              => 'test_token',
			'kymark_hourly_pricing_enabled' => '1',
		) );

		$vid = $this->create_test_vehicle( array(
			'_etb_kymark_vehicle_id' => '3b8f5a1f-503c-459a-9b74-bbd0dbba4efa',
			'_etb_hourly_rate'       => 80.0,
		) );

		$fail_http = function () {
			return new WP_Error( 'http_request_failed', 'Connection timed out' );
		};
		add_filter( 'pre_http_request', $fail_http );

		try {
			$resolved = ETB_Pricing_Engine::resolve_vehicle_hourly_pricing( $vid );
			$this->assertSame( 'wordpress', $resolved['source'] );
			$this->assertSame( 'api_error', $resolved['fallback_reason'] );
			$this->assertSame( 240.00, ETB_Pricing_Engine::calculate_vehicle_price( $vid, 3.0 ) );
		} finally {
			remove_filter( 'pre_http_request', $fail_http );
		}
	}
}
