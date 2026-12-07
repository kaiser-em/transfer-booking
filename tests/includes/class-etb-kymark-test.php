<?php
/**
 * Tests for ETB_Kymark (booker vs passenger roles) and ETB_Ajax contact routing.
 */
class ETB_Kymark_Test extends WP_UnitTestCase {

	private $booking_id;
	private $vehicle_id;
	private $original_settings = null;

	public function set_up(): void {
		parent::set_up();

		$this->original_settings = get_option( 'etb_general_settings', null );
		update_option( 'etb_general_settings', array(
			'active_dispatcher' => 'kymark',
			'kymark_api_token'  => 'test-api-key',
			'kymark_simulate'   => '0',
			'currency'          => '€',
			'timezone'          => 'Europe/Paris',
		) );

		$this->vehicle_id = $this->factory->post->create( array(
			'post_type'  => 'tour_vehicle',
			'post_title' => 'Mercedes E-Class',
		) );
		update_post_meta( $this->vehicle_id, '_etb_kymark_vehicle_id', 'veh-uuid-1' );
		set_transient( ETB_Kymark::CACHE_VEHICLES, array(
			array(
				'id'   => 'veh-uuid-1',
				'name' => 'Mercedes E-Class',
				'type' => 'sedan',
			),
		), HOUR_IN_SECONDS );

		$this->booking_id = $this->factory->post->create( array(
			'post_type'  => 'tour_booking',
			'post_title' => 'Booking Kymark Test',
		) );
	}

	public function tear_down(): void {
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'pre_wp_mail' );
		delete_transient( ETB_Kymark::CACHE_VEHICLES );

		if ( null === $this->original_settings ) {
			delete_option( 'etb_general_settings' );
		} else {
			update_option( 'etb_general_settings', $this->original_settings );
		}

		wp_delete_post( $this->booking_id, true );
		wp_delete_post( $this->vehicle_id, true );

		parent::tear_down();
	}

	private function base_booking_data( array $overrides = array() ): array {
		return array_merge( array(
			'name'               => 'Jane Doe',
			'first_name'         => 'Jane',
			'last_name'          => 'Doe',
			'email'              => 'jane.passenger@example.com',
			'phone'              => '+33611223344',
			'date'               => '2026-12-20',
			'time'               => '14:30',
			'pickup_address'     => 'Nice Airport Terminal 1',
			'dropoff_info'       => 'Hotel Martinez, Cannes',
			'trip_mode'          => 'transfer',
			'vehicles'           => array( $this->vehicle_id => 1 ),
			'adults'             => 2,
			'children'           => 0,
			'billing_company'    => 'Acme Corp',
			'billing_address'    => '10 Rue de la Paix, Paris',
			'client_note'        => 'Please wait at Gate A',
			'pricing'            => array(
				'base_fare'   => 180.0,
				'grand_total' => 180.0,
			),
		), $overrides );
	}

	public function test_send_booking_with_booker_assigns_booker_as_customer_and_passenger_as_passenger() {
		$requests = array();

		add_filter( 'pre_http_request', function ( $preempt, $args, $url ) use ( &$requests ) {
			$body = isset( $args['body'] ) ? json_decode( $args['body'], true ) : null;
			$requests[] = array(
				'method' => $args['method'],
				'url'    => $url,
				'body'   => $body,
			);

			if ( false !== strpos( $url, '/customers?search=' ) ) {
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode( array( 'data' => array() ) ),
				);
			}
			if ( preg_match( '#/customers$#', $url ) ) {
				return array(
					'response' => array( 'code' => 201 ),
					'body'     => wp_json_encode( array( 'data' => array( 'id' => 'cust-booker-uuid' ) ) ),
				);
			}
			if ( preg_match( '#/trips$#', $url ) ) {
				return array(
					'response' => array( 'code' => 201 ),
					'body'     => wp_json_encode( array( 'data' => array( 'id' => 'trip-uuid-1', 'trip_number' => '1099' ) ) ),
				);
			}
			if ( false !== strpos( $url, '/customer_passengers?search=' ) ) {
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode( array( 'data' => array() ) ),
				);
			}
			if ( preg_match( '#/customer_passengers$#', $url ) ) {
				return array(
					'response' => array( 'code' => 201 ),
					'body'     => wp_json_encode( array( 'data' => array( 'id' => 'cust-pax-uuid-1' ) ) ),
				);
			}
			if ( preg_match( '#/trip_passengers$#', $url ) ) {
				return array(
					'response' => array( 'code' => 201 ),
					'body'     => wp_json_encode( array( 'data' => array( 'id' => 'trip-pax-uuid-1' ) ) ),
				);
			}
			if ( preg_match( '#/trip_segments$#', $url ) ) {
				return array(
					'response' => array( 'code' => 201 ),
					'body'     => wp_json_encode( array( 'data' => array( 'id' => 'seg-uuid-1' ) ) ),
				);
			}
			if ( preg_match( '#/shuttle_bookings$#', $url ) ) {
				return array(
					'response' => array( 'code' => 201 ),
					'body'     => wp_json_encode( array( 'data' => array( 'id' => 'shuttle-uuid-1' ) ) ),
				);
			}

			return array(
				'response' => array( 'code' => 201 ),
				'body'     => wp_json_encode( array( 'data' => array( 'id' => 'generic-uuid' ) ) ),
			);
		}, 10, 3 );

		$data = $this->base_booking_data( array(
			'booker_type'       => 'guest',
			'booker_first_name' => 'John',
			'booker_last_name'  => 'Booker',
			'booker_name'       => 'John Booker',
			'booker_email'      => 'john.booker@example.com',
			'booker_phone'      => '+33699887766',
		) );

		$ok = ETB_Kymark::send_booking( $this->booking_id, $data );
		$this->assertTrue( $ok );

		$customer_get  = null;
		$customer_post = null;
		$trip_post     = null;
		$cp_post       = null;
		$tp_post       = null;
		$comment_posts = array();

		foreach ( $requests as $req ) {
			if ( false !== strpos( $req['url'], '/customers?search=' ) ) {
				$customer_get = $req;
			} elseif ( preg_match( '#/customers$#', $req['url'] ) ) {
				$customer_post = $req;
			} elseif ( preg_match( '#/trips$#', $req['url'] ) ) {
				$trip_post = $req;
			} elseif ( preg_match( '#/customer_passengers$#', $req['url'] ) ) {
				$cp_post = $req;
			} elseif ( preg_match( '#/trip_passengers$#', $req['url'] ) ) {
				$tp_post = $req;
			} elseif ( preg_match( '#/trip_comments$#', $req['url'] ) ) {
				$comment_posts[] = $req;
			}
		}

		$this->assertNotNull( $customer_get );
		$this->assertSame( 'GET', $customer_get['method'] );
		$this->assertStringContainsString( rawurlencode( 'john.booker@example.com' ), $customer_get['url'] );

		$this->assertNotNull( $customer_post );
		$this->assertSame( 'POST', $customer_post['method'] );
		$this->assertSame( 'John', $customer_post['body']['first_name'] );
		$this->assertSame( 'Booker', $customer_post['body']['last_name'] );
		$this->assertSame( 'john.booker@example.com', $customer_post['body']['email'] );
		$this->assertSame( 'Acme Corp', $customer_post['body']['company'] );
		$this->assertSame( '10 Rue de la Paix, Paris', $customer_post['body']['company_address'] );

		$this->assertNotNull( $trip_post );
		$this->assertSame( 'cust-booker-uuid', $trip_post['body']['customer_record_id'] );
		$this->assertSame( 'customer', $trip_post['body']['communication_contact'] );

		$this->assertNotNull( $cp_post );
		$this->assertSame( 'cust-booker-uuid', $cp_post['body']['customer_id'] );
		$this->assertSame( 'Jane Doe', $cp_post['body']['full_name'] );
		$this->assertSame( 'Jane', $cp_post['body']['first_name'] );
		$this->assertSame( 'Doe', $cp_post['body']['last_name'] );
		$this->assertSame( 'jane.passenger@example.com', $cp_post['body']['email'] );

		$this->assertNotNull( $tp_post );
		$this->assertSame( 'trip-uuid-1', $tp_post['body']['trip_id'] );
		$this->assertSame( 'cust-pax-uuid-1', $tp_post['body']['customer_passenger_id'] );
		$this->assertSame( 'Jane', $tp_post['body']['first_name'] );
		$this->assertSame( 'Doe', $tp_post['body']['last_name'] );
		$this->assertSame( 'jane.passenger@example.com', $tp_post['body']['email'] );

		foreach ( $comment_posts as $comment ) {
			if ( 'booking_form' === ( $comment['body']['kind'] ?? '' ) ) {
				$this->assertStringNotContainsString( 'BOOKER :', $comment['body']['body'] );
				$this->assertSame( 'Please wait at Gate A', $comment['body']['body'] );
			}
		}

		$this->assertSame( 'booker', get_post_meta( $this->booking_id, '_etb_kymark_customer_role', true ) );
		$this->assertSame( 'cust-booker-uuid', get_post_meta( $this->booking_id, '_etb_kymark_customer_id', true ) );
		$this->assertSame( 'cust-pax-uuid-1', get_post_meta( $this->booking_id, '_etb_kymark_customer_passenger_id', true ) );
		$this->assertSame( 'trip-pax-uuid-1', get_post_meta( $this->booking_id, '_etb_kymark_passenger_id', true ) );
	}

	public function test_send_booking_without_booker_keeps_passenger_as_customer() {
		$requests = array();

		add_filter( 'pre_http_request', function ( $preempt, $args, $url ) use ( &$requests ) {
			$body = isset( $args['body'] ) ? json_decode( $args['body'], true ) : null;
			$requests[] = array(
				'method' => $args['method'],
				'url'    => $url,
				'body'   => $body,
			);

			if ( false !== strpos( $url, '/customers?search=' ) ) {
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode( array(
						'data' => array(
							array( 'id' => 'cust-pax-existing', 'email' => 'jane.passenger@example.com' ),
						),
					) ),
				);
			}
			if ( preg_match( '#/trips$#', $url ) ) {
				return array(
					'response' => array( 'code' => 201 ),
					'body'     => wp_json_encode( array( 'data' => array( 'id' => 'trip-uuid-2' ) ) ),
				);
			}

			return array(
				'response' => array( 'code' => 201 ),
				'body'     => wp_json_encode( array( 'data' => array( 'id' => 'generic-uuid' ) ) ),
			);
		}, 10, 3 );

		$data = $this->base_booking_data( array(
			'booker_type'  => 'myself',
			'booker_email' => 'stale.booker@example.com',
			'booker_name'  => 'Stale Booker',
		) );

		$ok = ETB_Kymark::send_booking( $this->booking_id, $data );
		$this->assertTrue( $ok );

		$urls = wp_list_pluck( $requests, 'url' );
		foreach ( $urls as $u ) {
			$this->assertStringNotContainsString( '/customer_passengers', $u );
			$this->assertStringNotContainsString( '/trip_passengers', $u );
		}

		$trip_post = null;
		foreach ( $requests as $req ) {
			if ( preg_match( '#/trips$#', $req['url'] ) ) {
				$trip_post = $req;
			}
		}
		$this->assertNotNull( $trip_post );
		$this->assertSame( 'cust-pax-existing', $trip_post['body']['customer_record_id'] );
		$this->assertArrayNotHasKey( 'communication_contact', $trip_post['body'] );
		$this->assertSame( 'passenger', get_post_meta( $this->booking_id, '_etb_kymark_customer_role', true ) );
	}

	public function test_get_booking_contacts_and_send_client_emails_prioritizes_booker() {
		update_post_meta( $this->booking_id, '_etb_customer_name', 'Jane Doe' );
		update_post_meta( $this->booking_id, '_etb_customer_email', 'jane@example.com' );
		update_post_meta( $this->booking_id, '_etb_customer_phone', '+33611111111' );
		update_post_meta( $this->booking_id, '_etb_booker_type', 'guest' );
		update_post_meta( $this->booking_id, '_etb_booker_name', 'John Booker' );
		update_post_meta( $this->booking_id, '_etb_booker_email', 'john@example.com' );
		update_post_meta( $this->booking_id, '_etb_booker_phone', '+33622222222' );
		update_post_meta( $this->booking_id, '_etb_billing_company', 'Acme Corp' );

		$contacts = ETB_Ajax::get_booking_contacts( $this->booking_id );
		$this->assertTrue( $contacts['has_booker'] );
		$this->assertSame( 'John Booker', $contacts['primary_name'] );
		$this->assertSame( 'john@example.com', $contacts['primary_email'] );

		$parties_html = ETB_Ajax::build_parties_html( $contacts, false );
		$this->assertLessThan( strpos( $parties_html, 'Passenger:' ), strpos( $parties_html, 'Booker / Payer:' ) );
		$this->assertStringContainsString( 'Acme Corp', $parties_html );

		$admin_parties_html = ETB_Ajax::build_parties_html( $contacts, true );
		$this->assertStringContainsString( '>WhatsApp Booker</a>', $admin_parties_html );
		$this->assertStringContainsString( '>WhatsApp Passenger</a>', $admin_parties_html );
		$this->assertStringNotContainsString( 'Whatsapp Us', $admin_parties_html );
		$this->assertStringNotContainsString( 'Phone:', $admin_parties_html );

		$contacts_no_booker  = array_merge( $contacts, array( 'has_booker' => false ) );
		$admin_pax_only_html = ETB_Ajax::build_parties_html( $contacts_no_booker, true );
		$this->assertStringContainsString( '>WhatsApp Passenger</a>', $admin_pax_only_html );
		$this->assertStringNotContainsString( 'WhatsApp Booker', $admin_pax_only_html );
		$this->assertStringNotContainsString( 'Phone:', $admin_pax_only_html );

		$sent = array();
		add_filter( 'pre_wp_mail', function ( $null, $atts ) use ( &$sent ) {
			$sent[] = $atts;
			return true;
		}, 10, 2 );

		ETB_Ajax::send_client_emails_for_booking(
			$contacts,
			'Subject Test',
			function ( $recipient_name, $role ) use ( $contacts ) {
				return ETB_Ajax::build_client_email_opening_html(
					$recipient_name,
					$role,
					$contacts,
					'Thank you for your booking request. We have received your transfer details and the total amount below.',
					'{booker} has requested a transfer booking in your name with EDEN CAB. We have received the transfer details and the total amount below.',
					ETB_Ajax::build_parties_html( $contacts, false )
				);
			},
			array( 'Content-Type: text/html; charset=UTF-8' )
		);

		$this->assertCount( 2, $sent );
		$this->assertSame( 'john@example.com', $sent[0]['to'] );
		$this->assertStringContainsString( 'Dear <strong>John Booker</strong>,', $sent[0]['message'] );
		$this->assertStringContainsString( 'Thank you for your booking request.', $sent[0]['message'] );
		$this->assertStringNotContainsString( 'If you were not expecting this booking', $sent[0]['message'] );

		$this->assertSame( 'jane@example.com', $sent[1]['to'] );
		$this->assertStringContainsString( 'Dear <strong>Jane Doe</strong>,', $sent[1]['message'] );
		$this->assertStringContainsString( '<strong>John Booker</strong> has requested a transfer booking in your name with EDEN CAB.', $sent[1]['message'] );
		$this->assertStringContainsString( 'If you were not expecting this booking, please reply to this email.', $sent[1]['message'] );
		$this->assertLessThan( strpos( $sent[1]['message'], 'If you were not expecting this booking' ), strpos( $sent[1]['message'], 'Passenger:' ) );

		$sent = array();
		ETB_Ajax::send_client_emails_for_booking(
			$contacts,
			'Reminder Test',
			function ( $recipient_name ) {
				return 'Reminder for ' . $recipient_name;
			},
			array( 'Content-Type: text/html; charset=UTF-8' ),
			false
		);
		$this->assertCount( 1, $sent );
		$this->assertSame( 'john@example.com', $sent[0]['to'] );
	}

	public function test_send_booking_sends_distinct_labels_for_free_and_paid_child_seats() {
		$fee_posts = array();

		add_filter( 'pre_http_request', function ( $preempt, $args, $url ) use ( &$fee_posts ) {
			$body = isset( $args['body'] ) ? json_decode( $args['body'], true ) : null;

			if ( false !== strpos( $url, '/customers?search=' ) ) {
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode( array( 'data' => array( array( 'id' => 'cust-uuid-1', 'email' => 'jane.passenger@example.com' ) ) ) ),
				);
			}
			if ( preg_match( '#/trips$#', $url ) ) {
				return array(
					'response' => array( 'code' => 201 ),
					'body'     => wp_json_encode( array( 'data' => array( 'id' => 'trip-uuid-seats' ) ) ),
				);
			}
			if ( preg_match( '#/shuttle_bookings$#', $url ) ) {
				return array(
					'response' => array( 'code' => 201 ),
					'body'     => wp_json_encode( array( 'data' => array( 'id' => 'shuttle-uuid-seats' ) ) ),
				);
			}
			if ( preg_match( '#/trip_fees_discounts$#', $url ) ) {
				$fee_posts[] = $body;
				return array(
					'response' => array( 'code' => 201 ),
					'body'     => wp_json_encode( array( 'data' => array( 'id' => 'fee-uuid-' . count( $fee_posts ) ) ) ),
				);
			}

			return array(
				'response' => array( 'code' => 201 ),
				'body'     => wp_json_encode( array( 'data' => array( 'id' => 'generic-uuid' ) ) ),
			);
		}, 10, 3 );

		$data = $this->base_booking_data( array(
			'baby_seat_count'    => 2, // 1 free + 1 paid
			'booster_seat_count' => 3, // 2 free + 1 paid
		) );

		$ok = ETB_Kymark::send_booking( $this->booking_id, $data );
		$this->assertTrue( $ok );

		$this->assertCount( 4, $fee_posts );

		$this->assertSame( 'Baby Seat (extra)', $fee_posts[0]['label'] );
		$this->assertEquals( 50.0, $fee_posts[0]['value'] );
		$this->assertEquals( 50.0, $fee_posts[0]['applied_value'] );
		$this->assertSame( 1, $fee_posts[0]['quantity'] );

		$this->assertSame( 'Baby Seat', $fee_posts[1]['label'] );
		$this->assertEquals( 0.0, $fee_posts[1]['value'] );
		$this->assertEquals( 0.0, $fee_posts[1]['applied_value'] );
		$this->assertSame( 1, $fee_posts[1]['quantity'] );

		$this->assertSame( 'Booster (extra)', $fee_posts[2]['label'] );
		$this->assertEquals( 50.0, $fee_posts[2]['value'] );
		$this->assertEquals( 50.0, $fee_posts[2]['applied_value'] );
		$this->assertSame( 1, $fee_posts[2]['quantity'] );

		$this->assertSame( 'Booster', $fee_posts[3]['label'] );
		$this->assertEquals( 0.0, $fee_posts[3]['value'] );
		$this->assertEquals( 0.0, $fee_posts[3]['applied_value'] );
		$this->assertSame( 2, $fee_posts[3]['quantity'] );
	}
}
