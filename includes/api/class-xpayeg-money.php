<?php
/**
 * XPayEG_Money
 *
 * The only place amounts are converted between WooCommerce's decimal
 * strings and XPay's integer minor units. All arithmetic is string-based —
 * a float can silently corrupt piasters (0.1 + 0.2 problems), and hardcoded
 * 2-decimal assumptions are unsafe for the same reason:
 * KWD/JOD/OMR/BHD/LYD are 3-decimal currencies.
 *
 * Pure class: no WordPress dependencies, covered by tests/MoneyTest.php.
 *
 * @package XPayEG_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class XPayEG_Money {

	/**
	 * Minor-unit exponents for the ISO 4217 currencies that are not
	 * 2 decimals. Everything else defaults to 2.
	 */
	const DECIMALS = array(
		// 0-decimal ISO 4217 currencies.
		'BIF' => 0,
		'CLP' => 0,
		'DJF' => 0,
		'GNF' => 0,
		'ISK' => 0,
		'JPY' => 0,
		'KMF' => 0,
		'KRW' => 0,
		'MGA' => 0,
		'PYG' => 0,
		'RWF' => 0,
		'UGX' => 0,
		'UYI' => 0,
		'VND' => 0,
		'VUV' => 0,
		'XAF' => 0,
		'XOF' => 0,
		'XPF' => 0,
		// 3-decimal ISO 4217 currencies.
		'BHD' => 3,
		'IQD' => 3,
		'JOD' => 3,
		'KWD' => 3,
		'LYD' => 3,
		'OMR' => 3,
		'TND' => 3,
		// 4-decimal ISO 4217 currencies.
		'CLF' => 4,
		'UYW' => 4,
	);

	public static function decimals( string $currency ): int {
		$currency = strtoupper( $currency );
		return isset( self::DECIMALS[ $currency ] ) ? self::DECIMALS[ $currency ] : 2;
	}

	/**
	 * Decimal amount (string or numeric, as WooCommerce order totals arrive)
	 * to integer minor units. Half-up rounding on any digits beyond the
	 * currency's exponent, matching wc_format_decimal behavior.
	 *
	 * @param string|int|float $amount   e.g. "149.50".
	 * @param string           $currency ISO code, e.g. "EGP".
	 *
	 * @throws InvalidArgumentException On a non-numeric amount.
	 */
	public static function to_minor( $amount, string $currency ): int {
		$str = trim( (string) $amount );
		if ( '' === $str || 1 !== preg_match( '/^-?\d*(\.\d+)?$/', $str ) || '-' === $str ) {
			throw new InvalidArgumentException( 'Amount is not a plain decimal number' );
		}

		$negative = 0 === strpos( $str, '-' );
		if ( $negative ) {
			$str = substr( $str, 1 );
		}

		$decimals = self::decimals( $currency );
		$parts    = explode( '.', $str, 2 );
		$whole    = '' === $parts[0] ? '0' : $parts[0];
		$fraction = isset( $parts[1] ) ? $parts[1] : '';

		// Pad the fraction to exponent+1 digits, then round half-up on the extra digit.
		$fraction = str_pad( substr( $fraction, 0, $decimals + 1 ), $decimals + 1, '0' );
		$rounder  = (int) $fraction[ $decimals ];
		$minor    = (int) ( $whole . substr( $fraction, 0, $decimals ) );
		if ( $rounder >= 5 ) {
			++$minor;
		}

		return $negative ? -$minor : $minor;
	}

	/**
	 * What a checkout session is priced at: amount and currency, or null
	 * when it does not say.
	 *
	 * Every amount on a session is in its price currency, the currency the
	 * order was placed in. When the card is charged in another currency,
	 * `presentmentDetails` says what it is charged; that figure is never
	 * the order's, so it is not read here.
	 *
	 * **`amountSubtotal`, never `amountTotal`.** The platform computes
	 * `amountTotal = subtotal − discount + platformFee + collectedVat`.
	 * The plugin sends one line item carrying the order total and nothing
	 * else, so the figure that comes back matching what was sent is the
	 * subtotal. On any account with VAT collection or pass-through fees
	 * enabled, `amountTotal` is not the amount of the plugin's line item.
	 *
	 * Returns null rather than guessing: a missing field must never be able
	 * to block a payment, only a present-and-different one.
	 *
	 * @param array $session Session payload (webhook data.object or API fetch).
	 * @return array{amount:int,currency:string}|null
	 * @see https://docs.xpay.app/en/api-reference/objects/checkout-session
	 */
	public static function session_price( array $session ): ?array {
		if ( isset( $session['amountSubtotal'], $session['currency'] )
			&& is_numeric( $session['amountSubtotal'] )
			&& is_string( $session['currency'] )
			&& '' !== $session['currency']
		) {
			return array(
				'amount'   => (int) $session['amountSubtotal'],
				'currency' => strtoupper( $session['currency'] ),
			);
		}

		return null;
	}

	/**
	 * Integer minor units back to a decimal string for display/refund calls.
	 */
	public static function from_minor( int $minor, string $currency ): string {
		$decimals = self::decimals( $currency );
		$negative = $minor < 0;
		$digits   = str_pad( (string) abs( $minor ), $decimals + 1, '0', STR_PAD_LEFT );
		$whole    = substr( $digits, 0, strlen( $digits ) - $decimals );
		$fraction = $decimals > 0 ? '.' . substr( $digits, -1 * $decimals ) : '';
		return ( $negative ? '-' : '' ) . $whole . $fraction;
	}
}
