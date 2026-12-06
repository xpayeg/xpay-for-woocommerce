<?php
/**
 * XPayEG_Order_Panel
 *
 * The XPay meta box on the order edit screen: this order's XPay
 * identifiers (verbatim, copyable, support traceability). Registered for
 * both the HPOS orders screen and the legacy post-based screen. The payment's
 * story lives in the order notes; the diagnostic log lives in
 * WooCommerce → Status → Logs (source "xpayeg").
 *
 * Everything here is server-rendered from stored order meta. WooCommerce's
 * refunded/remaining ledger and XPay's refund response are authoritative.
 *
 * Read-only surface behind manage_woocommerce; everything shown was
 * redacted at write time.
 *
 * @package XPayEG_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class XPayEG_Order_Panel {

	/**
	 * The order edit screen's id under whichever order storage is active.
	 */
	private static function screen_id(): string {
		return class_exists( \Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class )
			&& wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled()
				? wc_get_page_screen_id( 'shop-order' )
				: 'shop_order';
	}

	public static function register(): void {
		// The box exposes payment identifiers — manage_woocommerce only,
		// enforced at registration so the box never appears for lesser
		// roles with order-screen access.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		add_meta_box(
			'xpayeg-order-panel',
			__( 'XPay', 'xpay-for-woocommerce' ),
			array( __CLASS__, 'render' ),
			self::screen_id(),
			'side',
			'default'
		);
	}

	/**
	 * @param WP_Post|WC_Order $post_or_order Screen object (HPOS passes the order).
	 */
	public static function render( $post_or_order ): void {
		// Belt and braces: register() already gates on this, but a meta box
		// callback must never rely on registration-time state alone.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order instanceof WC_Order || ! XPayEG_Constants::is_xpayeg_gateway( (string) $order->get_payment_method() ) ) {
			echo '<p>' . esc_html__( 'This order was not paid with XPay.', 'xpay-for-woocommerce' ) . '</p>';
			return;
		}

		$session_id = (string) $order->get_meta( XPayEG_Constants::META_SESSION_ID );
		$intent_id  = (string) $order->get_meta( XPayEG_Constants::META_PAYMENT_INTENT );
		$attempt    = (int) $order->get_meta( XPayEG_Constants::META_ATTEMPT );

		$customer_id = (string) $order->get_meta( XPayEG_Constants::META_CUSTOMER_ID );

		echo '<p style="word-break:break-all">';
		echo esc_html__( 'Session:', 'xpay-for-woocommerce' ) . ' <code>' . esc_html( '' !== $session_id ? $session_id : '—' ) . '</code><br />';
		echo esc_html__( 'Payment intent:', 'xpay-for-woocommerce' ) . ' <code>' . esc_html( '' !== $intent_id ? $intent_id : '—' ) . '</code><br />';
		echo esc_html__( 'Customer:', 'xpay-for-woocommerce' ) . ' <code>' . esc_html( '' !== $customer_id ? $customer_id : '—' ) . '</code><br />';
		/* translators: %d is how many payment attempts were made for this order. */
		echo esc_html( sprintf( __( 'Attempts: %d', 'xpay-for-woocommerce' ), max( $attempt, 0 ) ) );
		echo '</p>';
	}
}
