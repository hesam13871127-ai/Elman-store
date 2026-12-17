=== Elman Store Setup ===
Contributors: elmanstore
Requires at least: 6.5
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.7.0

WooCommerce store setup for the Elman Store Flatsome child theme. Requires WooCommerce and the active Persian Flatsome parent theme (UX Blocks post type). Existing installs receive one-time migrations for the catalog filter widgets, visible shop sidebar, native Flatsome footer block and full-width page layout.

== Installation ==
1. Back up the site.
2. Install and activate WooCommerce and Persian Flatsome.
3. Install and activate this ZIP. The first admin request seeds the store automatically. If a dependency was missing, activate it and visit the setup page under WooCommerce.
4. The full-width page template keeps Flatsome's header and footer on every page. Edit pages and the Elman footer UX Block with UX Builder; the footer block is selected in Flatsome > Theme Options > Footer. Edit the header with Header Builder. Shop archives use Flatsome's catalog sidebar with WooCommerce product-search, price-filter and category widgets (including the mobile filter drawer); product detail pages remain no-sidebar. Manage these widgets under Appearance > Widgets > Shop Sidebar.

== Includes ==
Creates 8 WooCommerce categories with images and 8 sample products; installs shop/cart/checkout/account and Persian information pages; assigns the home page, primary menu and editable Flatsome header/footer; imports bundled images; creates editable UX Blocks for the home hero, guidance and promotions; and provides a nonce-protected contact form that emails the WordPress admin address. Existing pages, UX Blocks, menus and products are preserved by default when setup is run again.

Sample prices, shipping amounts and legal page copy require owner review before launch. There are no fabricated customer testimonials. Hero and promotion text/buttons are seeded without a background card and remain editable in UX Builder. On an existing site, check the explicit reset-content option once to refresh old UX Blocks and page copy (it overwrites those edited contents); leave it unchecked to preserve edits. The contact form sends with wp_mail() to the WordPress admin email, so configure outgoing mail/SMTP and verify delivery. Payment gateways and business phone/address/social details are not provisioned.
