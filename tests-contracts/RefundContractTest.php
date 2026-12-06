<?php
/**
 * Pins XPayEG_Refund_Service's money contracts:
 *
 *   1. Every refund states its amount in the order's own currency, the
 *      payment's price currency, whatever the card was charged in; XPay
 *      converts what goes back to the card.
 *   2. The Idempotency-Key is deterministic per logical refund: a retry
 *      after a lost response replays the original refund instead of
 *      paying out twice, while a refund following a recorded success
 *      advances the sequence and gets its own key.
 *   3. SUCCEEDED alone is not trusted: a returned amount or currency
 *      that differs from the request fails closed (absent fields pass —
 *      fail open on shape, closed on value).
 *
 * @package XPayEG_For_WooCommerce
 */

class RefundContractTest extends ContractTestCase {

	/** @var XPayEG_Capture_Client */
	private $client;

	/** @var XPayEG_Refund_Service */
	private $service;

	protected function setUp(): void {
		parent::setUp();
		$this->client  = new XPayEG_Capture_Client();
		$this->service = new XPayEG_Refund_Service( $this->client );
	}

	/**
	 * Refund the way WooCommerce does it, ledger included.
	 *
	 * wc_create_refund() SAVES the refund record (wc-order-functions.php:667)
	 * and only then calls the gateway (:669), so by the time the service
	 * runs, get_total_refunded() already counts the refund in flight. Tests
	 * that called the service directly left the ledger at zero, which made
	 * the whole-order branch answer on a number no real store would present
	 * and hid a refund of exactly half being sent as a bare request.
	 *
	 * @param WC_Order $order  Order being refunded.
	 * @param float    $amount Amount in the order's currency.
	 * @param string   $reason Refund reason.
	 */
	private function refund( WC_Order $order, float $amount, string $reason = '' ) {
		$order->total_refunded = (string) ( (float) $order->get_total_refunded() + $amount );
		return $this->service->refund_order( $order, $amount, $reason );
	}

	private function paidOrder( array $props = array() ): WC_Order {
		return $this->makeOrder(
			14,
			array_merge(
				array(
					'total' => '290.00',
					'paid'  => true,
					'meta'  => array( XPayEG_Constants::META_PAYMENT_INTENT => 'pi_test_contract' ),
				),
				$props
			)
		);
	}

	/* ── A store priced in something other than the card's currency ── */

	/**
	 * Script the refund the platform answers for an order priced in USD
	 * whose card was charged in EGP: the refund is stated in the price
	 * currency, and `presentmentDetails` says what goes back to the card.
	 *
	 * @param int $amount  Refund amount in USD minor units.
	 * @param int $to_card What goes back to the card, in EGP minor units.
	 */
	private function usd_refund_answer( int $amount, int $to_card ): array {
		return array(
			'amount'             => $amount,
			'currency'           => 'USD',
			'presentmentDetails' => array(
				'presentmentAmount'   => $to_card,
				'presentmentCurrency' => 'EGP',
				'exchangeRate'        => 50,
			),
		);
	}

	/**
	 * A PART refund of an order priced in another currency than the card
	 * was charged in states the merchant's own figure. XPay reads a refund
	 * amount in the payment's price currency and converts what goes back
	 * to the card itself, so $100.00 goes on the wire as 10000, unchanged.
	 */
	public function test_a_part_refund_of_a_converted_order_states_the_order_currency_amount() {
		$order                = $this->paidOrder(
			array(
				'currency' => 'USD',
				'total'    => '300.00',
			)
		);
		$this->client->refund = $this->usd_refund_answer( 10000, 500000 );

		$refund = $this->refund( $order, 100.0, 'damaged' );

		$this->assertCount( 1, $this->client->refunds );
		$this->assertSame( 10000, $this->client->refunds[0]['amount'], 'The amount is the order currency figure, never converted here.' );
		$this->assertSame( XPayEG_Refund_Status::SUCCEEDED, $refund['status'] );
		$this->assertCount( 1, $order->get_meta( XPayEG_Constants::META_REFUND_IDS ) );
		$this->assertStageFired( 'refund.submitted' );
	}

	/**
	 * Half is a part refund however the ledger lines up, and the whole is
	 * stated too: every refund names its amount, so nothing hands the
	 * platform an open "refund everything left".
	 */
	public function test_every_refund_of_a_converted_order_states_its_amount() {
		$order                = $this->paidOrder( array( 'currency' => 'USD' ) );
		$this->client->refund = $this->usd_refund_answer( 14500, 725000 );
		$this->refund( $order, 145.0, 'half' );

		$this->client->refund = $this->usd_refund_answer( 14500, 725000 );
		$this->refund( $order, 145.0, 'the rest' );

		$this->assertSame( 14500, $this->client->refunds[0]['amount'] );
		$this->assertSame( 14500, $this->client->refunds[1]['amount'] );
	}

	/**
	 * The answer is held to exactly what was asked, in the order's own
	 * currency. There is no rounding to allow for any more: the platform
	 * converts the card side, and the price side is the merchant's figure.
	 */
	public function test_a_converted_refund_answered_one_unit_short_fails_closed() {
		$order                = $this->paidOrder( array( 'currency' => 'USD' ) );
		$this->client->refund = $this->usd_refund_answer( 9999, 499950 );

		try {
			$this->refund( $order, 100.0, 'damaged' );
			$this->fail( 'A refund answered with a different amount was recorded anyway.' );
		} catch ( XPayEG_Api_Exception $e ) {
			$this->assertSame( XPayEG_Error_Codes::REFUND_RESULT_MISMATCH, $e->get_error_code() );
		}
	}

	/**
	 * An answer in the card's currency is not this order's figure. EGP
	 * 5,000.00 is what went back to the card for a $100.00 refund, and
	 * reading it as the refund amount would record the wrong money.
	 */
	public function test_a_refund_answered_in_the_card_currency_fails_closed() {
		$order                = $this->paidOrder( array( 'currency' => 'USD' ) );
		$this->client->refund = array(
			'amount'   => 500000,
			'currency' => 'EGP',
		);

		try {
			$this->refund( $order, 100.0, 'damaged' );
			$this->fail( 'A refund answered in EGP was recorded on a USD order.' );
		} catch ( XPayEG_Api_Exception $e ) {
			$this->assertSame( XPayEG_Error_Codes::REFUND_RESULT_MISMATCH, $e->get_error_code() );
		}
		$this->assertStageFired( 'refund.result_mismatch' );
	}

	/** An EGP order states its amount the same way. */
	public function test_an_egp_order_states_its_amount() {
		$this->refund( $this->paidOrder(), 100.0, '' );

		$this->assertSame( 10000, $this->client->refunds[0]['amount'] );
	}

	public function test_retry_after_lost_response_replays_the_same_key() {
		$order = $this->paidOrder();

		$this->client->refund_failure = XPayEG_Api_Exception::transport( 'response lost' );
		try {
			$this->refund( $order, 100.0, '' );
			$this->fail( 'Transport failure must surface to the admin.' );
		} catch ( XPayEG_Api_Exception $e ) {
			$this->assertSame( XPayEG_Error_Codes::TRANSPORT_ERROR, $e->get_error_code() );
		}

		$this->refund( $order, 100.0, '' );

		$this->assertCount( 2, $this->client->refund_keys );
		$this->assertSame( $this->client->refund_keys[0], $this->client->refund_keys[1], 'The retry must replay the original key, or a refund that committed server-side pays out twice.' );
	}

	public function test_second_deliberate_refund_advances_the_key() {
		$order = $this->paidOrder();

		$this->refund( $order, 100.0, '' );
		$this->refund( $order, 100.0, '' );

		$this->assertSame( 'wcref_14_n0_10000', $this->client->refund_keys[0] );
		$this->assertSame( 'wcref_14_n1_10000', $this->client->refund_keys[1], 'A refund after a recorded success is a NEW refund and needs a fresh key.' );
		$this->assertCount( 2, $order->get_meta( XPayEG_Constants::META_REFUND_IDS ) );
	}

	public function test_succeeded_with_mismatched_amount_fails_closed() {
		$order                = $this->paidOrder();
		$this->client->refund = array( 'amount' => 99999 );

		try {
			$this->refund( $order, 100.0, '' );
			$this->fail( 'SUCCEEDED with a different amount must not be recorded as the requested refund.' );
		} catch ( XPayEG_Api_Exception $e ) {
			$this->assertSame( XPayEG_Error_Codes::REFUND_RESULT_MISMATCH, $e->get_error_code() );
		}

		$this->assertSame( '', $order->get_meta( XPayEG_Constants::META_REFUND_IDS ), 'A mismatched refund must not advance the idempotency ledger.' );
		$this->assertStageFired( 'refund.result_mismatch' );
		$this->assertNotEmpty( $order->notes, 'Money moved: the trail must live on the order, not only in the log.' );
	}

	public function test_succeeded_with_mismatched_currency_fails_closed() {
		$order                = $this->paidOrder();
		$this->client->refund = array( 'currency' => 'USD' );

		try {
			$this->refund( $order, 100.0, '' );
			$this->fail( 'SUCCEEDED in a different currency must not be recorded as the requested refund.' );
		} catch ( XPayEG_Api_Exception $e ) {
			$this->assertSame( XPayEG_Error_Codes::REFUND_RESULT_MISMATCH, $e->get_error_code() );
		}
	}

	public function test_absent_result_fields_pass_shape_open() {
		$order                = $this->paidOrder();
		$this->client->refund = array(
			'amount'   => null,
			'currency' => null,
		);

		$refund = $this->refund( $order, 100.0, 'ok' );

		$this->assertSame( XPayEG_Refund_Status::SUCCEEDED, $refund['status'] );
		$this->assertCount( 1, $order->get_meta( XPayEG_Constants::META_REFUND_IDS ), 'Fail open on shape: only a present-but-different value blocks.' );
		$this->assertStageFired( 'refund.submitted' );
	}
}
