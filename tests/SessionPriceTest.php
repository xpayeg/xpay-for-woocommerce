<?php
/**
 * Which number a session says it is priced at.
 *
 * The figure every order check compares with the WooCommerce total:
 * `amountSubtotal` in the session's own currency, which mirrors the single
 * line item this plugin sends. Never `amountTotal`, which the platform
 * inflates with fees and collected VAT, and never `presentmentDetails`,
 * which is what the card is charged in another currency.
 *
 * @package XPayEG_For_WooCommerce
 */

use PHPUnit\Framework\TestCase;

class SessionPriceTest extends TestCase {

	public function test_a_plain_session_reports_its_subtotal(): void {
		$this->assertSame(
			array(
				'amount'   => 29000,
				'currency' => 'EGP',
			),
			XPayEG_Money::session_price(
				array(
					'amountSubtotal' => 29000,
					'amountTotal'    => 29000,
					'currency'       => 'EGP',
				)
			)
		);
	}

	/**
	 * amountTotal = subtotal − discount + platformFee + collectedVat. On a
	 * VAT-collecting account it is always bigger than what we sent, and
	 * reading it marked every good payment as a mismatch.
	 */
	public function test_collected_vat_does_not_change_the_answer(): void {
		$price = XPayEG_Money::session_price(
			array(
				'amountSubtotal' => 29000,
				'amountTotal'    => 33060,
				'currency'       => 'EGP',
			)
		);

		$this->assertSame( 29000, $price['amount'] );
	}

	public function test_a_pass_through_platform_fee_does_not_change_the_answer(): void {
		$price = XPayEG_Money::session_price(
			array(
				'amountSubtotal' => 29000,
				'amountTotal'    => 29725,
				'currency'       => 'EGP',
			)
		);

		$this->assertSame( 29000, $price['amount'] );
	}

	/**
	 * Priced in USD, charged in EGP: the session's own figures are the USD
	 * price the order was placed at. The EGP charge must never be read as
	 * the order's amount.
	 */
	public function test_a_converted_session_reports_its_price_not_the_charge(): void {
		$this->assertSame(
			array(
				'amount'   => 1200,
				'currency' => 'USD',
			),
			XPayEG_Money::session_price(
				array(
					'amountSubtotal'     => 1200,
					'amountTotal'        => 1200,
					'currency'           => 'USD',
					'presentmentDetails' => array(
						'presentmentAmount'   => 60000,
						'presentmentCurrency' => 'EGP',
						'exchangeRate'        => 50,
					),
				)
			)
		);
	}

	/**
	 * A shape gap must never block a payment — only a present-and-different
	 * value may do that.
	 */
	public function test_a_session_that_states_no_subtotal_answers_null(): void {
		$this->assertNull( XPayEG_Money::session_price( array() ) );
		$this->assertNull( XPayEG_Money::session_price( array( 'currency' => 'EGP' ) ) );
		$this->assertNull( XPayEG_Money::session_price( array( 'amountSubtotal' => 29000 ) ) );
		$this->assertNull(
			XPayEG_Money::session_price(
				array(
					'amountTotal' => 29000,
					'currency'    => 'EGP',
				)
			),
			'amountTotal alone must not be read as the price.'
		);
		$this->assertNull(
			XPayEG_Money::session_price(
				array(
					'presentmentDetails' => array(
						'presentmentAmount'   => 60000,
						'presentmentCurrency' => 'EGP',
					),
				)
			),
			'The charged amount alone must not be read as the price.'
		);
	}

	public function test_a_malformed_amount_answers_null(): void {
		$this->assertNull(
			XPayEG_Money::session_price(
				array(
					'amountSubtotal' => 'not a number',
					'currency'       => 'EGP',
				)
			)
		);
		$this->assertNull(
			XPayEG_Money::session_price(
				array(
					'amountSubtotal' => 29000,
					'currency'       => '',
				)
			)
		);
	}

	public function test_the_currency_is_normalised(): void {
		$price = XPayEG_Money::session_price(
			array(
				'amountSubtotal' => 100,
				'currency'       => 'egp',
			)
		);

		$this->assertSame( 'EGP', $price['currency'] );
	}
}
