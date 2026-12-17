# Changelog

## 1.2.2

### Patch Changes

- Tested with WooCommerce 11.4 and PHP 8.6.

## 1.2.1

### Patch Changes

- The plugin keeps working when you upgrade your XPay account's API version.
- Tested with WordPress 7.2.

## 1.2.0

### Minor Changes

- Orders priced in a currency other than EGP can be refunded in full or in part from WooCommerce, in the order's own currency, and XPay returns the matching amount to the card at the rate the customer paid.

### Patch Changes

- Prices in currencies that don't use two decimal places are now sent to XPay with the correct number of decimal places.

## 1.1.1

### Patch Changes

- The block-based checkout now shows payment methods for the correct order total when your store's number of decimals is set to something other than 2. Before, a store set to 0 decimals saw payment methods as available only above a minimum the order already met.

## 1.1.0

### Minor Changes

- Accept Apple Pay at checkout when it is enabled on your XPay account. Apple Pay stays off until its setup is complete: add your certificates in your XPay dashboard, then upload Apple's domain verification file in the plugin's Payment Methods tab, where the setup status is shown. Checkout now stops safely when a payment cannot be prepared, so customers can retry without being charged.

## 1.0.4

### Patch Changes

- The installation steps on the plugin page now describe installing XPay from the WordPress plugin directory.
- The webhook health indicator no longer reports a failure when two payment updates for the same order arrive at the same moment. XPay retries the second update and the order is unaffected.

## 1.0.3

### Patch Changes

- XPay no longer clashes with other plugins on your site that use similar names. If you installed an earlier version from GitHub, open WooCommerce > Settings > Payments > XPay and connect again after updating.

## 1.0.2

### Patch Changes

- Corrected the Terms of Service and Privacy Policy links shown on the plugin page. Arabic now arrives as a WordPress language pack instead of being bundled, so translations can update without a plugin update.

## 1.0.1

### Patch Changes

- Corrected a link in the plugin header.

## 1.0.0

### Major Changes

- First release. Accept card, ValU and Fawry payments on your WooCommerce checkout. Connect your XPay account in one click with no API keys to copy, with webhooks set up for you, refunds from WooCommerce, test and live modes, payment method controls, HPOS support and Arabic.
