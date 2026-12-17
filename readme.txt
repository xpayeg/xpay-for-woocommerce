=== XPay for WooCommerce ===
Contributors: xpayeg
Tags: woocommerce, payments, payment gateway, egypt, valu
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept card, Apple Pay, ValU, Fawry, and other XPay-supported payments directly on your WooCommerce checkout.

== Description ==

XPay for WooCommerce adds secure XPay payment methods to your store. Customers pay without leaving your checkout, while card details go directly to XPay and never pass through your WordPress server.

The plugin supports classic checkout, Cart and Checkout Blocks, HPOS, Arabic, test and live modes, and WooCommerce refunds.

= Features =

* Card, Apple Pay, ValU, Fawry, and other methods enabled for your XPay account.
* Apple Pay with a guided setup: the plugin serves Apple's domain verification file for you and shows when setup is complete.
* One-click connection through XPay. No API key is pasted or shown.
* Automatic, signed webhook setup for reliable order updates.
* Secure payment fields on the WooCommerce checkout and order-pay pages.
* Separate test and live connections.
* Full and partial refunds where the payment method supports them.
* Arabic and English support.
* Redacted diagnostic logs in WooCommerce.

== Installation ==

1. In WordPress, go to Plugins → Add New and search for "XPay for WooCommerce".
2. Click Install Now, then Activate.
3. Go to WooCommerce → Settings → Payments → XPay.
4. Click Connect with XPay.
5. Sign in to XPay, choose your business, and approve the connection.
6. Return to WooCommerce and choose which payment methods to show.

The first connection uses test mode. Place a test order before accepting real payments.

= Going live =

1. Open the XPay connection dialog.
2. Select Live and click Connect live account.
3. Approve the connection on XPay.
4. Turn off Test mode and save.
5. Place a small real order and confirm that its WooCommerce status updates.

Test and live connections use separate keys and webhooks.

== External services ==

This plugin connects to XPay's services and cannot process payments without them.

* **api.xpay.app**: the store creates payment sessions and refunds here. It sends the order amount, currency, order number, and the customer's name, email, and phone number. The connection flow also sends the store name, URL, and icon so the merchant can identify the store before approving access.
* **checkout.xpay.app**: XPay's secure payment fields and script load from here in the customer's browser. The customer enters payment details directly into these fields. The customer's name, email, phone number, and payment information are sent to XPay to process the payment.

XPay's [Terms of Service](https://xpay.app/legal-terms) and [Privacy Policy](https://xpay.app/legal-privacy) apply.

== Frequently Asked Questions ==

= Do I need HTTPS? =

Yes. The connection, payment fields, and webhooks require HTTPS.

= Where do I enter API keys? =

Nowhere. Click Connect with XPay and approve access on XPay. The plugin saves the required credentials without displaying them.

= How do I choose payment methods? =

Enable them for the merchant account in XPay, then use the Payment Methods tab in the plugin to choose which available methods this store shows and their order.

= How do I set up Apple Pay? =

Apple Pay must be available on your XPay account. Add your Apple Merchant ID and certificates in your XPay dashboard, then upload Apple's domain verification file in the Apple Pay row of the plugin's Payment Methods tab. You can turn Apple Pay on once both steps show as done. Availability also depends on the shopper's device and browser. Full guide: https://docs.xpay.app/en/plugins/woocommerce#apple-pay

= How do I test payments? =

Keep Test mode enabled and use the test payment details provided in your XPay dashboard. Test mode does not move real money.

= How do I configure webhooks? =

The plugin configures them automatically when you connect. If the webhook status becomes unhealthy, open the connection dialog and click Reconfigure webhook.

= How do I troubleshoot a payment? =

Turn on Diagnostic logging in the XPay settings, reproduce the issue, then open WooCommerce → Status → Logs and select the latest `xpayeg` log. Secrets and personal data are redacted before the log is written.

= Can I issue refunds from WooCommerce? =

Yes, when the payment method supports refunds. ValU refunds are not currently supported by XPay.

= Does XPay work with WPFunnels? =

Yes. If customers return to the cart after paying and you do not use a working WPFunnels Pro upsell step, turn on WPFunnels compatibility in the XPay settings.

== Screenshots ==

1. XPay's secure card fields on the WooCommerce checkout. The shopper never leaves your store.
2. A Fawry reference number the shopper can pay at any Fawry outlet or in the Fawry app.
3. The XPay settings: account connected, payments enabled and webhook configured.
4. The Payment Methods tab, where you choose which methods appear at checkout.
5. XPay's approval screen states exactly what the store may and may not do.
6. The XPay panel on a WooCommerce order, for support and reconciliation.

== Changelog ==

= 1.2.2 =

* Tested with WooCommerce 11.4 and PHP 8.6.

= 1.2.1 =

* The plugin keeps working when you upgrade your XPay account's API version.
* Tested with WordPress 7.2.

= 1.2.0 =

* Orders priced in a currency other than EGP can be refunded in full or in part from WooCommerce, in the order's own currency, and XPay returns the matching amount to the card at the rate the customer paid.
* Prices in currencies that don't use two decimal places are now sent to XPay with the correct number of decimal places.

= 1.1.1 =

* The block-based checkout now shows payment methods for the correct order total when your store's number of decimals is set to something other than 2. Before, a store set to 0 decimals saw payment methods as available only above a minimum the order already met.

= 1.1.0 =

* Accept Apple Pay at checkout when it is enabled on your XPay account. Apple Pay stays off until its setup is complete: add your certificates in your XPay dashboard, then upload Apple's domain verification file in the plugin's Payment Methods tab, where the setup status is shown. Checkout now stops safely when a payment cannot be prepared, so customers can retry without being charged.

= 1.0.4 =

* The installation steps on the plugin page now describe installing XPay from the WordPress plugin directory.
* The webhook health indicator no longer reports a failure when two payment updates for the same order arrive at the same moment. XPay retries the second update and the order is unaffected.

= 1.0.3 =

* XPay no longer clashes with other plugins on your site that use similar names. If you installed an earlier version from GitHub, open WooCommerce > Settings > Payments > XPay and connect again after updating.

= 1.0.2 =

* Corrected the Terms of Service and Privacy Policy links shown on the plugin page. Arabic now arrives as a WordPress language pack instead of being bundled, so translations can update without a plugin update.

= 1.0.1 =

* Corrected a link in the plugin header.

= 1.0.0 =

* First release. Accept card, ValU and Fawry payments on your WooCommerce checkout. Connect your XPay account in one click with no API keys to copy, with webhooks set up for you, refunds from WooCommerce, test and live modes, payment method controls, HPOS support and Arabic.

