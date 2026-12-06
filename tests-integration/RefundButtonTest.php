<?php
/**
 * When the "Refund via XPay" button is offered.
 *
 * A fully refunded order still showed it. That is core's rule, not a bug in
 * it: core keeps the generic Refund button while EITHER money OR unrefunded
 * items remain (html-order-items.php:22), because a zero-value refund is how
 * a merchant records returned goods and restocks. Order 92 on the dev store
 * was refunded twice by AMOUNT, so its money was gone while its two items
 * were still unmarked, and the `or` kept the button.
 *
 * What the gateway controls is the primary button inside the panel — the one
 * that moves money at XPay — through can_refund_order(). These pin the
 * cases where offering it can only produce an error, and that an order's
 * currency is not one of them.
 *
 * @package XPayEG_For_WooCommerce
 */

class RefundButtonTest extends XPayEG_Integration_Test_Case {

	public function set_up(): void {
		parent::set_up();
		// Refunds go through the API client, which refuses to build
		// without a key.
		$this->configure_gateway(
			array(
				'mode'                 => 'test',
				'test_api_key'         => 'rk_test_integration',
				'test_publishable_key' => 'pk_test_integration',
			)
		);
	}

	/**
	 * A paid XPay order with a recorded payment intent.
	 *
	 * @param string $total    Order total.
	 * @param string $currency Order currency.
	 */
	private function paid_order( string $total = '100.00', string $currency = 'EGP' ): WC_Order {
		$order = new WC_Order();
		$order->set_payment_method( 'xpayeg' );
		$order->set_currency( $currency );
		$order->set_total( $total );
		$order->update_meta_data( XPayEG_Constants::META_PAYMENT_INTENT, 'pi_test' );
		$order->set_status( 'processing' );
		$order->save();
		return $order;
	}

	/**
	 * Refund by AMOUNT only, which is what a merchant does when they type a
	 * figure into the refund box without touching line quantities. It is
	 * also what leaves core's item counter untouched.
	 *
	 * @param WC_Order $order  Order to refund.
	 * @param string   $amount Amount to refund.
	 */
	private function refund_amount( WC_Order $order, string $amount ): void {
		wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount'   => $amount,
			)
		);
	}

	/* ── The case that started this ──────────────────────────────────── */

	public function test_a_fully_refunded_order_is_not_offered_to_xpayeg_again(): void {
		$order = $this->paid_order( '100.00' );
		$this->refund_amount( $order, '40.00' );
		$this->refund_amount( $order, '60.00' );

		$this->assertFalse(
			$this->gateway()->can_refund_order( wc_get_order( $order->get_id() ) ),
			'The order screen offered to refund money that is already fully refunded.'
		);
	}

	/**
	 * And core's own condition still keeps the generic Refund button, which
	 * is what a merchant needs to record the returned items and restock.
	 * Pinned so that narrowing the gateway button is never mistaken for
	 * hiding the refund UI.
	 */
	public function test_core_still_offers_the_refund_panel_for_recording_returned_items(): void {
		$order = $this->paid_order( '100.00' );
		// The whole point of the case is the second half of core's `or`, and
		// that half reads item counts. An order with no lines counts zero
		// against zero, so it reaches the same conclusion having exercised
		// nothing.
		$order->add_product( $this->make_product( '100' ), 1 );
		$order->set_total( '100.00' );
		$order->save();
		$this->refund_amount( $order, '100.00' );

		$fresh           = wc_get_order( $order->get_id() );
		$money_left      = 0 < $fresh->get_total() - $fresh->get_total_refunded();
		$items_left      = 0 < absint( $fresh->get_item_count() - $fresh->get_item_count_refunded() );
		$core_would_show = $money_left || $items_left;

		$this->assertSame( 1, $fresh->get_item_count(), 'Without a line to count, the assertion below pins nothing.' );
		$this->assertFalse( $money_left );
		$this->assertTrue(
			$core_would_show,
			'Core\'s own refund panel must stay reachable for a zero-value, restock-only refund.'
		);
	}

	public function test_a_partly_refunded_order_can_still_be_refunded(): void {
		$order = $this->paid_order( '100.00' );
		$this->refund_amount( $order, '30.00' );

		$this->assertTrue( $this->gateway()->can_refund_order( wc_get_order( $order->get_id() ) ) );
	}

	public function test_an_untouched_paid_order_can_be_refunded(): void {
		$this->assertTrue( $this->gateway()->can_refund_order( $this->paid_order() ) );
	}

	/* ── Nothing to refund against ───────────────────────────────────── */

	/**
	 * An order nobody ever paid.
	 *
	 * The whole refund gate rests on one invariant: `_xpayeg_payment_intent_id`
	 * is written in exactly two places (class-xpayeg-order-sync.php:134 and
	 * :599), both inside the handling of a session the platform has already
	 * reported PAID. So the meta being present means money moved, and its
	 * absence means none did. This pins the consequence.
	 *
	 * (WooCommerce's own "Refund manually" still works here and records a
	 * local figure without calling anyone. That is core's behaviour and is
	 * how an unpaid order can end up showing a refund with no XPay refund
	 * id against it.)
	 */
	public function test_an_unpaid_order_is_never_offered_to_xpay(): void {
		$order = new WC_Order();
		$order->set_payment_method( 'xpayeg' );
		$order->set_currency( 'EGP' );
		$order->set_total( '100.00' );
		$order->set_status( 'pending' );
		$order->save();

		$this->assertFalse( $order->is_paid() );
		$this->assertFalse(
			$this->gateway()->can_refund_order( $order ),
			'An order no money was ever taken for was offered a refund at XPay.'
		);
	}

	public function test_refunding_an_unpaid_order_through_xpayeg_is_refused(): void {
		$order = new WC_Order();
		$order->set_payment_method( 'xpayeg' );
		$order->set_currency( 'EGP' );
		$order->set_total( '100.00' );
		$order->set_status( 'pending' );
		$order->save();

		$result = $this->gateway()->process_refund( $order->get_id(), 50.0, '' );

		$this->assertInstanceOf( 'WP_Error', $result, 'There is no payment behind this order to refund.' );
	}

	public function test_an_order_with_no_payment_intent_is_not_offered(): void {
		$order = $this->paid_order();
		$order->delete_meta_data( XPayEG_Constants::META_PAYMENT_INTENT );
		$order->save();

		$this->assertFalse(
			$this->gateway()->can_refund_order( wc_get_order( $order->get_id() ) ),
			'XPayEG_Refund_Service throws not_configured on this order, so the button can only error.'
		);
	}

	/* ── A store priced in another currency ──────────────────────────── */

	/**
	 * Full and part refunds work in any currency: the amount is stated in
	 * the order's currency and XPay converts what goes back to the card.
	 */
	public function test_a_non_egp_order_still_gets_the_button(): void {
		$this->assertTrue( $this->gateway()->can_refund_order( $this->paid_order( '100.00', 'USD' ) ) );
	}

	/**
	 * A part refund of an order priced in USD goes to XPay as the USD
	 * figure the merchant typed. XPay reads it in the payment's price
	 * currency and converts what goes back to the card itself.
	 */
	public function test_a_part_refund_of_a_non_egp_order_is_sent_in_the_order_currency(): void {
		$order = $this->paid_order( '100.00', 'USD' );
		$sent  = array();
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( &$sent ) {
				if ( false === strpos( (string) $url, '/refunds' ) ) {
					return $preempt;
				}
				$sent[] = json_decode( (string) $args['body'], true );
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode(
						array(
							'id'                 => 're_test_usd',
							'status'             => XPayEG_Refund_Status::SUCCEEDED,
							'amount'             => 2500,
							'currency'           => 'USD',
							'presentmentDetails' => array(
								'presentmentAmount'   => 125000,
								'presentmentCurrency' => 'EGP',
								'exchangeRate'        => 50,
							),
						)
					),
					'headers'  => array(),
				);
			},
			2,
			3
		);

		$result = $this->gateway()->process_refund( $order->get_id(), 25.0, '' );

		$this->assertTrue( $result );
		$this->assertCount( 1, $sent );
		$this->assertSame( 2500, $sent[0]['amount'], 'The refund amount is the order currency figure, never converted to EGP.' );
	}

	/* ── Not an order at all ─────────────────────────────────────────── */

	public function test_a_missing_order_is_refused_rather_than_fataling(): void {
		$this->assertFalse( $this->gateway()->can_refund_order( false ) );
	}
}
