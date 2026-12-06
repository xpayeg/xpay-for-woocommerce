<?php
/**
 * Pins XPayEG_Order_Sync's transition table. These rules are the plugin's
 * money truth: loosening any of them silently is how an order gets
 * marked paid twice, for the wrong amount, or cancelled over real money.
 *
 * @package XPayEG_For_WooCommerce
 */

class OrderSyncContractTest extends ContractTestCase {

	public function test_mark_paid_completes_payment_with_intent_id() {
		$order = $this->makeOrder( 14, array( 'total' => '290.00' ) );

		XPayEG_Order_Sync::mark_paid( $order, $this->paidSession(), 'webhook' );

		$this->assertTrue( $order->paid );
		$this->assertSame( 'processing', $order->status );
		$this->assertSame( 'pi_contract_1', $order->transaction_id );
		$this->assertSame( 'pi_contract_1', $order->get_meta( XPayEG_Constants::META_PAYMENT_INTENT ) );
		$this->assertCount( 1, $order->notes );
		$this->assertStringContainsString( 'webhook', $order->notes[0] );
		$this->assertStageFired( 'order.paid' );
	}

	public function test_mark_paid_is_idempotent() {
		$order = $this->makeOrder( 14, array( 'total' => '290.00' ) );

		XPayEG_Order_Sync::mark_paid( $order, $this->paidSession(), 'webhook' );
		XPayEG_Order_Sync::mark_paid( $order, $this->paidSession(), 'thankyou' );

		$this->assertCount( 1, $order->notes, 'A duplicate delivery must not add a second confirmation note.' );
		$this->assertCount( 1, array_filter( $this->firedStages(), static function ( $s ) {
			return 'order.paid' === $s;
		} ) );
	}

	public function test_amount_mismatch_parks_on_hold_instead_of_completing() {
		$order = $this->makeOrder( 14, array( 'total' => '290.00' ) );

		XPayEG_Order_Sync::mark_paid( $order, $this->paidSession( array( 'amountSubtotal' => 12345 ) ), 'webhook' );

		$this->assertFalse( $order->paid, 'A drifted amount must never complete the order.' );
		$this->assertSame( 'on-hold', $order->status );
		$this->assertStageFired( 'order.amount_mismatch' );
		$this->assertStageNotFired( 'order.paid' );
		$this->assertSame( 'pi_contract_1', $order->get_meta( XPayEG_Constants::META_PAYMENT_INTENT ), 'Identifiers are kept even when parked.' );
		$this->assertSame(
			'pi_contract_1',
			$order->get_transaction_id(),
			'A held order is the one a merchant opens, so the payment must be linkable from it.'
		);
	}

	public function test_currency_mismatch_parks_on_hold() {
		$order = $this->makeOrder( 14, array( 'total' => '290.00' ) );

		XPayEG_Order_Sync::mark_paid( $order, $this->paidSession( array( 'currency' => 'USD' ) ), 'webhook' );

		$this->assertFalse( $order->paid );
		$this->assertSame( 'on-hold', $order->status );
	}

	public function test_missing_amount_fields_fail_open() {
		$order   = $this->makeOrder( 14, array( 'total' => '290.00' ) );
		$session = $this->paidSession();
		unset( $session['amountSubtotal'], $session['amountTotal'], $session['currency'] );

		XPayEG_Order_Sync::mark_paid( $order, $session, 'webhook' );

		$this->assertTrue( $order->paid, 'Shape gaps fail open; only present-but-different values may block.' );
	}

	/**
	 * Priced in USD, charged in EGP: the session's own figures are the
	 * order's price and the payment completes the order.
	 */
	public function test_a_converted_payment_is_checked_in_the_order_currency() {
		$order   = $this->makeOrder(
			14,
			array(
				'total'    => '12.00',
				'currency' => 'USD',
			)
		);
		$session = $this->paidSession(
			array(
				'amountSubtotal'     => 1200,
				'currency'           => 'USD',
				'presentmentDetails' => array(
					'presentmentAmount'   => 60000,
					'presentmentCurrency' => 'EGP',
					'exchangeRate'        => 50,
				),
			)
		);

		XPayEG_Order_Sync::mark_paid( $order, $session, 'webhook' );

		$this->assertTrue( $order->paid, 'The session is priced in the order currency; the EGP charge is not the order figure.' );
	}

	/**
	 * The charged amount is never read as the order's: a session whose own
	 * price disagrees with the order is held, whatever the card was charged.
	 */
	public function test_the_charged_amount_cannot_stand_in_for_the_price() {
		$order   = $this->makeOrder(
			14,
			array(
				'total'    => '12.00',
				'currency' => 'USD',
			)
		);
		$session = $this->paidSession(
			array(
				'amountSubtotal'     => 999,
				'currency'           => 'USD',
				'presentmentDetails' => array(
					'presentmentAmount'   => 1200,
					'presentmentCurrency' => 'USD',
					'exchangeRate'        => 1,
				),
			)
		);

		XPayEG_Order_Sync::mark_paid( $order, $session, 'webhook' );

		$this->assertFalse( $order->paid, 'A price that disagrees with the order must hold it.' );
	}

	/**
	 * Nothing inside presentmentDetails is ever read as the order's figure,
	 * whatever it is keyed as. A session priced in EGP does not pay a USD
	 * order because a nested block happens to say USD.
	 */
	public function test_a_nested_figure_never_stands_in_for_the_sessions_own_price() {
		$order   = $this->makeOrder(
			14,
			array(
				'total'    => '12.00',
				'currency' => 'USD',
			)
		);
		$session = $this->paidSession(
			array(
				'amountSubtotal'     => 60000,
				'currency'           => 'EGP',
				'presentmentDetails' => array(
					'amountSubtotal' => 1200,
					'currency'       => 'USD',
				),
			)
		);

		XPayEG_Order_Sync::mark_paid( $order, $session, 'webhook' );

		$this->assertFalse( $order->paid, 'A session priced in EGP must hold a USD order.' );
	}

	/**
	 * The bug this field choice exists for.
	 *
	 * On an account with VAT collection or pass-through fees enabled, the
	 * platform's amountTotal is subtotal − discount + platformFee +
	 * collectedVat, so it is LARGER than the
	 * single line item the plugin sent. Comparing against it reported a
	 * mismatch on every successful payment and parked every paid order
	 * on-hold for a human to sort out.
	 */
	public function test_a_vat_inflated_total_does_not_look_like_a_mismatch() {
		$order = $this->makeOrder( 14, array( 'total' => '290.00' ) );

		XPayEG_Order_Sync::mark_paid(
			$order,
			$this->paidSession(
				array(
					'amountSubtotal' => 29000,
					// 29000 + 14% collected VAT.
					'amountTotal'    => 33060,
					'totalDetails'   => array( 'amountCollectedVat' => 4060 ),
				)
			),
			'webhook'
		);

		$this->assertTrue( $order->paid, 'A VAT-collecting account had its paid order parked on-hold.' );
		$this->assertStageNotFired( 'order.amount_mismatch' );
	}

	public function test_already_held_mismatch_saves_without_second_note() {
		$order         = $this->makeOrder( 14, array( 'total' => '290.00' ) );
		$order->status = 'on-hold';

		XPayEG_Order_Sync::mark_paid( $order, $this->paidSession( array( 'amountSubtotal' => 12345 ) ), 'webhook' );

		$this->assertCount( 0, $order->notes );
		$this->assertGreaterThan( 0, $order->saves, 'Identifiers written above must still be persisted.' );
	}

	public function test_mark_expired_fails_only_unpaid_pending_orders() {
		$order = $this->makeOrder( 14 );

		XPayEG_Order_Sync::mark_expired( $order );

		$this->assertSame( 'failed', $order->status, 'FAILED keeps the pay link alive; CANCELLED broke the "pay when you are ready" promise.' );
		$this->assertStageFired( 'order.session_expired' );
	}

	public function test_mark_expired_refuses_paid_and_terminal_orders() {
		$paid       = $this->makeOrder( 1, array( 'paid' => true, 'status' => 'processing' ) );
		$processing = $this->makeOrder( 2, array( 'status' => 'processing' ) );

		XPayEG_Order_Sync::mark_expired( $paid );
		XPayEG_Order_Sync::mark_expired( $processing );

		$this->assertSame( 'processing', $paid->status );
		$this->assertSame( 'processing', $processing->status );
	}

	public function test_mark_expired_refuses_orders_with_recorded_payment_intent() {
		$order = $this->makeOrder( 14, array( 'status' => 'on-hold' ) );
		$order->update_meta_data( XPayEG_Constants::META_PAYMENT_INTENT, 'pi_real_money' );

		XPayEG_Order_Sync::mark_expired( $order );

		$this->assertSame( 'on-hold', $order->status, 'Money moved for this order; only a human may resolve it.' );
	}

	public function test_customer_id_remembered_per_livemode_plane() {
		$order = $this->makeOrder( 14, array( 'total' => '290.00', 'user_id' => 7 ) );

		XPayEG_Order_Sync::mark_paid( $order, $this->paidSession( array( 'customer' => 'cus_ABC', 'livemode' => true ) ), 'webhook' );

		$this->assertSame( 'cus_ABC', $order->get_meta( XPayEG_Constants::META_CUSTOMER_ID ) );
		$this->assertSame( 'cus_ABC', get_user_meta( 7, XPayEG_Constants::customer_user_meta_key( true ), true ) );
		$this->assertSame( '', get_user_meta( 7, XPayEG_Constants::customer_user_meta_key( false ), true ), 'Test and live planes never share a key.' );
	}

	public function test_non_customer_ids_and_guests_write_no_user_meta() {
		$guest = $this->makeOrder( 14, array( 'total' => '290.00' ) );

		XPayEG_Order_Sync::mark_paid( $guest, $this->paidSession( array( 'customer' => 'cus_GUEST' ) ), 'webhook' );

		$this->assertSame( 'cus_GUEST', $guest->get_meta( XPayEG_Constants::META_CUSTOMER_ID ) );
		$this->assertSame( array(), $GLOBALS['xpayeg_test_user_meta'] );

		$bogus = $this->makeOrder( 15, array( 'total' => '290.00', 'user_id' => 7 ) );
		XPayEG_Order_Sync::mark_paid( $bogus, $this->paidSession( array( 'customer' => 'not_a_customer_id' ) ), 'webhook' );
		$this->assertSame( '', $bogus->get_meta( XPayEG_Constants::META_CUSTOMER_ID ) );
	}

	/* ── Deferred payments: the transition table's new rows ──────────── */

	public function test_mark_paid_refuses_a_present_but_unpaid_status() {
		$order = $this->makeOrder( 14, array( 'total' => '290.00' ) );

		XPayEG_Order_Sync::mark_paid( $order, $this->paidSession( array( 'paymentStatus' => XPayEG_Payment_Status::UNPAID ) ), 'webhook' );

		$this->assertFalse( $order->paid, 'The paymentStatus gate must hold at mark_paid itself, whatever the caller did.' );
		$this->assertStageFired( 'order.unpaid_session_refused' );
		$this->assertStageNotFired( 'order.paid' );
	}

	public function test_mark_paid_accepts_no_payment_required() {
		$order = $this->makeOrder( 14, array( 'total' => '290.00' ) );

		XPayEG_Order_Sync::mark_paid( $order, $this->paidSession( array( 'paymentStatus' => XPayEG_Payment_Status::NO_PAYMENT_REQUIRED ) ), 'webhook' );

		$this->assertTrue( $order->paid, 'A session that owes nothing is complete when it completes.' );
	}

	public function test_apply_completed_routes_by_payment_status() {
		$unpaid = $this->makeOrder( 14, array( 'total' => '290.00' ) );
		XPayEG_Order_Sync::apply_completed( $unpaid, $this->paidSession( array( 'paymentStatus' => XPayEG_Payment_Status::UNPAID ) ), 'webhook' );
		$this->assertFalse( $unpaid->paid );
		$this->assertSame( 'on-hold', $unpaid->status );

		$paid = $this->makeOrder( 15, array( 'total' => '290.00' ) );
		XPayEG_Order_Sync::apply_completed( $paid, $this->paidSession( array( 'metadata' => array( 'wc_order_id' => '15' ) ) ), 'webhook' );
		$this->assertTrue( $paid->paid );

		// Absent field: fail open on shape, closed on value.
		$absent  = $this->makeOrder( 16, array( 'total' => '290.00' ) );
		$session = $this->paidSession( array( 'metadata' => array( 'wc_order_id' => '16' ) ) );
		unset( $session['paymentStatus'] );
		XPayEG_Order_Sync::apply_completed( $absent, $session, 'webhook' );
		$this->assertTrue( $absent->paid );
	}

	public function test_mark_async_failed_skips_paid_and_terminal_orders() {
		$paid       = $this->makeOrder( 14, array( 'total' => '290.00' ) );
		$paid->paid = true;
		XPayEG_Order_Sync::mark_async_failed( $paid, $this->paidSession() );
		$this->assertNotSame( 'failed', $paid->status, 'A straggler failure after success is noise.' );

		$cancelled         = $this->makeOrder( 15, array( 'total' => '290.00' ) );
		$cancelled->status = 'cancelled';
		XPayEG_Order_Sync::mark_async_failed( $cancelled, $this->paidSession() );
		$this->assertSame( 'cancelled', $cancelled->status );
	}
}
