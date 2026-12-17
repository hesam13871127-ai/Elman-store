=== Elman Store Setup ===
Contributors: elmanstore
Requires at least: 6.5
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.2.0

One-time WooCommerce store seed for the Elman Store Flatsome child theme. The plugin requires WooCommerce and the active Persian Flatsome parent theme (UX Blocks post type).

== Installation ==
1. Back up the site.
2. Install and activate WooCommerce and Persian Flatsome.
3. Install and activate this ZIP. The first admin request seeds the store automatically. If a dependency was missing, activate it and visit the setup page under WooCommerce.
4. Edit Home in UX Builder and the generated UX Blocks under UX Blocks; the Footer Builder uses the generated Elman footer block.

== Includes ==
Creates 8 WooCommerce product categories and 8 published simple products with images, SKU, short/long Persian copy and Toman-denominated sample prices; installs shop/cart/checkout/account, home, long-form about/contact, terms, privacy, FAQ, and shipping/returns pages; assigns the home page, multilevel menu, site logo, site icon, Header Builder elements and editable Footer Builder UX Block; imports bundled images; adds reusable UX Blocks for the home hero/benefits/promotions; and provides a nonce-protected contact form that emails the WordPress admin address.

Sample prices, review text, shipping amounts, and legal page copy require owner review before launch. The contact form sends with wp_mail() to the WordPress admin email, so configure outgoing mail/SMTP and verify delivery. Payment gateways and business phone/address/social details are not provisioned.
