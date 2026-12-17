<?php
/**
 * Plugin Name: Elman Store Setup
 * Description: ساخت فروشگاه نمونه ائلمان برای WooCommerce و Flatsome؛ ایجاد دسته‌ها، محصولات نمونه، صفحات، تصاویر و صفحه اصلی قابل ویرایش با UX Builder.
 * Version: 1.3.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: Elman Store
 * Text Domain: elman-store-setup
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Elman_Store_Setup {
    const VERSION = '1.3.0';
    private static $instance;
    private $attachments = array();

    public static function instance() {
        if ( ! self::$instance ) { self::$instance = new self(); }
        return self::$instance;
    }

    private function __construct() {
        register_activation_hook( __FILE__, array( $this, 'activate' ) );
        add_action( 'admin_init', array( $this, 'maybe_auto_setup' ), 20 );
        add_action( 'admin_menu', array( $this, 'admin_menu' ), 80 );
        add_action( 'admin_post_elman_store_setup', array( $this, 'handle_setup' ) );
        add_shortcode( 'elman_contact_form', array( $this, 'render_contact_form' ) );
        add_action( 'admin_post_elman_contact_submit', array( $this, 'handle_contact_submit' ) );
        add_action( 'admin_post_nopriv_elman_contact_submit', array( $this, 'handle_contact_submit' ) );
    }

    public function activate() {
        // Run automatically once, after WooCommerce and the active Flatsome theme are loaded.
        if ( ! get_option( 'elman_store_setup_complete' ) ) {
            update_option( 'elman_store_setup_pending', 1, false );
        }
    }

    public function maybe_auto_setup() {
        if ( ! get_option( 'elman_store_setup_pending' ) || ! class_exists( 'WooCommerce' ) || ! post_type_exists( 'blocks' ) || ! current_user_can( 'manage_options' ) ) { return; }
        $this->run_setup();
        update_option( 'elman_store_setup_complete', current_time( 'mysql' ), false );
        delete_option( 'elman_store_setup_pending' );
        set_transient( 'elman_store_setup_auto_notice', 1, 60 );
    }

    public function render_contact_form() {
        $status = isset( $_GET['elman_contact'] ) ? sanitize_key( wp_unslash( $_GET['elman_contact'] ) ) : '';
        $notice = '';
        if ( 'sent' === $status ) { $notice = '<div class="elman-contact-notice is-success" role="status">پیام شما ثبت شد. در صورت فعال‌بودن ارسال ایمیل سایت، پاسخ به نشانی واردشده فرستاده می‌شود.</div>'; }
        elseif ( 'error' === $status ) { $notice = '<div class="elman-contact-notice is-error" role="alert">ارسال پیام انجام نشد. لطفاً اطلاعات را بررسی کنید و دوباره تلاش کنید.</div>'; }
        ob_start();
        echo $notice; // Escaped fixed strings above.
        ?>
        <form class="elman-contact-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="elman_contact_submit">
            <?php wp_nonce_field( 'elman_contact_form', '_wpnonce', true, true ); ?>
            <p class="elman-contact-trap" aria-hidden="true"><label>وب‌سایت<input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
            <div class="elman-contact-fields">
                <p><label for="elman-contact-name">نام شما <span aria-hidden="true">*</span></label><input id="elman-contact-name" name="name" type="text" autocomplete="name" maxlength="120" required></p>
                <p><label for="elman-contact-email">ایمیل برای پاسخ <span aria-hidden="true">*</span></label><input id="elman-contact-email" name="email" type="email" autocomplete="email" maxlength="190" required></p>
                <p><label for="elman-contact-order">شماره سفارش (اختیاری)</label><input id="elman-contact-order" name="order_ref" type="text" maxlength="60"></p>
                <p><label for="elman-contact-subject">موضوع <span aria-hidden="true">*</span></label><input id="elman-contact-subject" name="subject" type="text" maxlength="160" required></p>
                <p class="elman-contact-message"><label for="elman-contact-message">پیام شما <span aria-hidden="true">*</span></label><textarea id="elman-contact-message" name="message" rows="6" maxlength="5000" required></textarea></p>
            </div>
            <button class="button primary" type="submit">ارسال پیام</button>
            <p class="elman-contact-privacy">اطلاعات این فرم فقط برای پاسخ‌گویی به درخواست شما به نشانی ایمیل مدیر سایت ارسال می‌شود. اطلاعات بانکی یا رمز عبور را در پیام ننویسید.</p>
        </form>
        <?php
        return ob_get_clean();
    }

    public function handle_contact_submit() {
        $referer = wp_get_referer();
        $return_url = $referer ? $referer : home_url( '/contact/' );
        $nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'elman_contact_form' ) ) {
            wp_safe_redirect( add_query_arg( 'elman_contact', 'error', $return_url ) );
            exit;
        }
        // A honeypot catches simple automated spam without exposing customer data to a third party.
        if ( ! empty( $_POST['website'] ) ) {
            wp_safe_redirect( add_query_arg( 'elman_contact', 'sent', $return_url ) );
            exit;
        }
        $name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
        $email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
        $subject = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
        $order_ref = isset( $_POST['order_ref'] ) ? sanitize_text_field( wp_unslash( $_POST['order_ref'] ) ) : '';
        $message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
        if ( '' === $name || ! is_email( $email ) || '' === $subject || '' === $message ) {
            wp_safe_redirect( add_query_arg( 'elman_contact', 'error', $return_url ) );
            exit;
        }
        $body = "نام: {$name}\nایمیل پاسخ: {$email}\nشماره سفارش: {$order_ref}\n\nپیام:\n{$message}";
        $sent = wp_mail( get_option( 'admin_email' ), 'پیام تازه از فروشگاه ائلمان: ' . $subject, $body, array( 'Content-Type: text/plain; charset=UTF-8', 'Reply-To: ' . $email ) );
        wp_safe_redirect( add_query_arg( 'elman_contact', $sent ? 'sent' : 'error', $return_url ) );
        exit;
    }

    public function admin_menu() {
        add_submenu_page( 'woocommerce', 'راه‌اندازی ائلمان استور', 'راه‌اندازی ائلمان', 'manage_woocommerce', 'elman-store-setup', array( $this, 'render_admin_page' ) );
    }

    public function render_admin_page() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) { return; }
        $ready = class_exists( 'WooCommerce' );
        $flatsome_ready = post_type_exists( 'blocks' );
        ?>
        <div class="wrap" dir="rtl" style="max-width:900px">
            <h1>راه‌اندازی فروشگاه ائلمان استور</h1>
            <p>این ابزار ۸ دسته و ۸ محصول نمونه با تصویر، صفحات فروشگاه، درباره‌ما و تماسِ کامل، منوی چندسطحی برای همه‌ی صفحات، فرم تماس ایمیلی، تنظیم هدر و فوتر Flatsome و سکشن‌های قابل‌ویرایش UX Builder را می‌سازد. اجرای دوباره، محتوای seed همین بسته را به‌روزرسانی می‌کند.</p>
            <?php if ( isset( $_GET['elman_setup'] ) && 'done' === sanitize_key( $_GET['elman_setup'] ) ) : ?>
                <div class="notice notice-success is-dismissible"><p>فروشگاه ائلمان با موفقیت آماده شد. پیش از فروش واقعی، نشانی و اطلاعات تماس، درگاه پرداخت، روش‌های ارسال، مالیات و سیاست‌های فروشگاه را بررسی کنید.</p></div>
            <?php elseif ( get_transient( 'elman_store_setup_auto_notice' ) ) : delete_transient( 'elman_store_setup_auto_notice' ); ?>
                <div class="notice notice-success is-dismissible"><p>راه‌اندازی اولیه‌ی فروشگاه ائلمان پس از فعال‌سازی افزونه انجام شد. اطلاعات کسب‌وکار، درگاه و تنظیمات ارسال را بررسی کنید.</p></div>
            <?php elseif ( ! $ready ) : ?>
                <div class="notice notice-error"><p>ابتدا افزونه WooCommerce را نصب و فعال کنید؛ سپس این صفحه را دوباره باز کنید.</p></div>
            <?php elseif ( ! $flatsome_ready ) : ?>
                <div class="notice notice-error"><p>پوسته‌ی والد Flatsome فارسی را نصب و فعال کنید تا UX Builder، بلوک‌های فوتر و چیدمان صفحه اصلی آماده شوند.</p></div>
            <?php endif; ?>
            <div style="background:#fff;border:1px solid #dcdcde;padding:24px;margin-top:20px;border-radius:8px">
                <h2 style="margin-top:0">محتوای آماده‌ی ورود</h2>
                <ul style="list-style:disc;padding-right:22px;line-height:2">
                    <li>۸ دسته‌بندی و ۸ محصول نمونه با قیمت به تومان و شرح فارسی</li>
                    <li>صفحه اصلی با اسلایدر سه‌تایی، دسته‌بندی، محصولات، مزایا، نظر مشتری و بنر</li>
                    <li>صفحه فروشگاه، سبد خرید، تسویه‌حساب، حساب کاربری، درباره ما، تماس، قوانین، حریم خصوصی، ارسال/مرجوعی و سوالات متداول</li>
                    <li>لوگوهای افقی/سفید، فاوآیکون، بنرها و تصاویر محصول در کتابخانه رسانه وردپرس</li>
                    <li>منوی ناوبری، UX Block فوتر و تنظیم صفحه اصلی به‌عنوان صفحه نخست</li>
                </ul>
                <?php if ( $ready && $flatsome_ready ) : ?>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <input type="hidden" name="action" value="elman_store_setup">
                        <?php wp_nonce_field( 'elman_store_setup' ); ?>
                        <?php submit_button( 'ساخت / به‌روزرسانی فروشگاه نمونه', 'primary large', 'submit', false ); ?>
                    </form>
                <?php endif; ?>
            </div>
            <p style="color:#646970;margin-top:16px">این ابزار هیچ درگاه بانکی یا کلید پرداختی را فعال نمی‌کند. اتصال درگاه و اطلاعات کسب‌وکار باید توسط مدیر سایت تنظیم شود.</p>
        </div>
        <?php
    }

    public function handle_setup() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'دسترسی کافی ندارید.' ); }
        check_admin_referer( 'elman_store_setup' );
        if ( ! class_exists( 'WooCommerce' ) || ! post_type_exists( 'blocks' ) ) { wp_safe_redirect( admin_url( 'admin.php?page=elman-store-setup' ) ); exit; }
        $this->run_setup();
        update_option( 'elman_store_setup_complete', current_time( 'mysql' ), false );
        delete_option( 'elman_store_setup_pending' );
        wp_safe_redirect( admin_url( 'admin.php?page=elman-store-setup&elman_setup=done' ) );
        exit;
    }

    private function run_setup() {
        update_option( 'blogname', 'ائلمان استور | Elman Store' );
        update_option( 'blogdescription', 'لوازم جانبی موبایل با کیفیت، اصیل و به‌روز' );
        update_option( 'WPLANG', 'fa_IR' );
        update_option( 'woocommerce_currency', 'IRR' );
        update_option( 'woocommerce_price_num_decimals', 0 );
        update_option( 'woocommerce_currency_pos', 'right_space' );
        update_option( 'woocommerce_weight_unit', 'kg' );
        update_option( 'woocommerce_dimension_unit', 'cm' );
        update_option( 'woocommerce_enable_reviews', 'yes' );
        update_option( 'woocommerce_enable_coupons', 'yes' );
        update_option( 'woocommerce_manage_stock', 'no' );
        update_option( 'woocommerce_default_country', 'IR' );
        update_option( 'woocommerce_allowed_countries', 'specific' );
        update_option( 'woocommerce_specific_allowed_countries', array( 'IR' ) );
        update_option( 'woocommerce_ship_to_countries', 'specific' );
        update_option( 'woocommerce_specific_ship_to_countries', array( 'IR' ) );
        update_option( 'woocommerce_enable_guest_checkout', 'yes' );
        update_option( 'woocommerce_shipping_cost_requires_address', 'yes' );

        $category_data = $this->categories();
        $category_ids = array();
        foreach ( $category_data as $category ) {
            $term = term_exists( $category['slug'], 'product_cat' );
            if ( ! $term ) { $term = wp_insert_term( $category['name'], 'product_cat', array( 'slug' => $category['slug'] ) ); }
            if ( is_wp_error( $term ) ) { continue; }
            $term_id = is_array( $term ) ? (int) $term['term_id'] : (int) $term;
            $category_ids[ $category['slug'] ] = $term_id;
            $image_id = $this->media( $category['image'] );
            if ( ! $image_id ) { $image_id = $this->media( 'product-case.jpg' ); }
            if ( $image_id ) { update_term_meta( $term_id, 'thumbnail_id', $image_id ); }
            wp_update_term( $term_id, 'product_cat', array( 'name' => $category['name'], 'slug' => $category['slug'], 'description' => $category['description'] ) );
        }
        // Set a real, imaged category as WooCommerce's default and remove legacy Uncategorized.
        if ( ! empty( $category_ids['accessories'] ) ) { $this->normalize_default_category( $category_ids['accessories'] ); }

        foreach ( $this->products() as $item ) {
            $product_id = wc_get_product_id_by_sku( $item['sku'] );
            $product = $product_id ? wc_get_product( $product_id ) : new WC_Product_Simple();
            if ( ! $product ) { $product = new WC_Product_Simple(); }
            $product->set_name( $item['name'] );
            $product->set_slug( $item['slug'] );
            $product->set_sku( $item['sku'] );
            $product->set_status( 'publish' );
            $product->set_catalog_visibility( 'visible' );
            $product->set_description( $item['description'] );
            $product->set_short_description( $item['short'] );
            $product->set_regular_price( (string) $item['price'] );
            if ( ! empty( $item['sale'] ) ) { $product->set_sale_price( (string) $item['sale'] ); }
            else { $product->set_sale_price( '' ); }
            $product->set_virtual( false );
            $product->set_reviews_allowed( true );
            if ( isset( $category_ids[ $item['category'] ] ) ) { $product->set_category_ids( array( $category_ids[ $item['category'] ] ) ); }
            $product_id = $product->save();
            $image_id = $this->media( $item['image'] );
            if ( $image_id ) { set_post_thumbnail( $product_id, $image_id ); }
        }

        $page_ids = array();
        $page_ids['shop'] = wc_get_page_id( 'shop' );
        if ( $page_ids['shop'] < 1 ) { $page_ids['shop'] = $this->page( 'فروشگاه', 'shop', '[products limit="12" columns="4" paginate="true"]' ); }
        $page_ids['cart'] = $this->woo_page( 'سبد خرید', 'cart', '[woocommerce_cart]' );
        $page_ids['checkout'] = $this->woo_page( 'تسویه حساب', 'checkout', '[woocommerce_checkout]' );
        $page_ids['myaccount'] = $this->woo_page( 'حساب کاربری', 'my-account', '[woocommerce_my_account]' );
        $page_ids['about'] = $this->page( 'درباره ما', 'about-elman', $this->about_content( $page_ids ) );
        $page_ids['contact'] = $this->page( 'تماس با ما', 'contact', $this->contact_content() );
        $page_ids['terms'] = $this->page( 'قوانین و مقررات', 'terms', '<h2>قوانین و مقررات فروشگاه</h2><p>این صفحه متن نمونه است و پیش از انتشار باید با شرایط واقعی فروش، پرداخت، ارسال، مرجوعی و الزامات قانونی کسب‌وکار تکمیل و بازبینی شود.</p><h3>ثبت سفارش و پرداخت</h3><p>جزئیات نهایی پس از انتخاب درگاه پرداخت و روش‌های ارسال در این بخش درج شود.</p><h3>بازگشت کالا</h3><p>شرایط، مهلت و استثناهای مرجوعی را مطابق مقررات جاری و رویه‌ی فروشگاه اضافه کنید.</p>' );
        $page_ids['privacy'] = $this->page( 'حریم خصوصی', 'privacy-policy', '<h2>حریم خصوصی</h2><p>این متن نمونه است. پیش از فعال‌سازی فروش واقعی، انواع داده‌های جمع‌آوری‌شده، کوکی‌ها، ابزارهای پرداخت/ارسال، مبنای پردازش، مدت نگهداری و راه تماس مسئول حریم خصوصی را مطابق رویه‌ی واقعی فروشگاه تکمیل کنید.</p>' );
        $page_ids['returns'] = $this->page( 'راهنمای ارسال و مرجوعی', 'shipping-returns', '<h2>ارسال و مرجوعی</h2><p>هزینه و زمان ارسال در صفحه‌ی تسویه‌حساب محاسبه می‌شود. اطلاعات مناطق تحت پوشش، زمان‌های تحویل، شرایط بررسی کالا و روند بازگشت وجه باید پیش از انتشار با رویه‌ی واقعی فروشگاه جایگزین شود.</p>' );
        $page_ids['faq'] = $this->page( 'سوالات متداول', 'faq', '<h2>پاسخ به پرسش‌های شما</h2><h3>چطور از سازگاری محصول با دستگاه مطمئن شوم؟</h3><p>مدل دقیق دستگاه را با مشخصات محصول تطبیق دهید یا پیش از سفارش با پشتیبانی فروشگاه هماهنگ کنید.</p><h3>سفارش چه زمانی ارسال می‌شود؟</h3><p>زمان‌بندی و روش تحویل باید مطابق رویه‌ی واقعی فروشگاه تکمیل شود.</p><h3>شرایط بازگشت کالا چیست؟</h3><p>جزئیات شرایط مرجوعی نمونه است و باید با سیاست فروشگاه و مقررات جاری جایگزین شود.</p>' );
        $page_ids['home'] = $this->page( 'خانه', 'home', $this->homepage_content( $page_ids ) );
        update_option( 'show_on_front', 'page' );
        update_option( 'page_on_front', $page_ids['home'] );
        update_option( 'woocommerce_shop_page_id', $page_ids['shop'] );
        update_option( 'woocommerce_cart_page_id', $page_ids['cart'] );
        update_option( 'woocommerce_checkout_page_id', $page_ids['checkout'] );
        update_option( 'woocommerce_myaccount_page_id', $page_ids['myaccount'] );
        update_option( 'woocommerce_terms_page_id', $page_ids['terms'] );
        update_option( 'wp_page_for_privacy_policy', $page_ids['privacy'] );

        $logo_id = $this->media( 'logo-horizontal.png' );
        $white_logo_id = $this->media( 'logo-horizontal-white.png' );
        $square_logo_id = $this->media( 'logo-square.png' );
        if ( $logo_id ) { set_theme_mod( 'custom_logo', $logo_id ); set_theme_mod( 'header_logo', $logo_id ); }
        if ( $square_logo_id ) { update_option( 'site_icon', $square_logo_id ); }
        // Seed Flatsome Header Builder slots: desktop navigation/search/account/cart and compact mobile controls.
        set_theme_mod( 'logo_position', 'left' );
        set_theme_mod( 'header_elements_left', array( 'nav' ) );
        set_theme_mod( 'header_elements_right', array( 'search-form', 'account', 'cart' ) );
        set_theme_mod( 'header_mobile_elements_left', array( 'menu-icon' ) );
        set_theme_mod( 'header_mobile_elements_right', array( 'search', 'account', 'cart' ) );
        // Use Flatsome's native full-width catalog layout: never render the empty Shop Sidebar.
        set_theme_mod( 'category_sidebar', 'none' );
        set_theme_mod( 'category_grid_style', 'grid' );
        set_theme_mod( 'category_row_count', 4 );
        set_theme_mod( 'category_row_count_mobile', 2 );
        set_theme_mod( 'products_pr_page', 12 );
        set_theme_mod( 'category_show_count', 0 );
        set_theme_mod( 'color_primary', '#1B4332' );
        set_theme_mod( 'color_secondary', '#40916C' );
        set_theme_mod( 'color_links', '#40916C' );
        $this->setup_menus( $page_ids );
        $this->setup_footer_block( $page_ids, $white_logo_id ? $white_logo_id : $logo_id );
        $this->setup_shipping();
        flush_rewrite_rules();
    }

    private function about_content( $pages ) {
        return '<section class="elman-editorial"><p class="lead">ائلمان استور برای یک انتخاب ساده‌تر شکل گرفته است: پیدا کردن لوازم جانبی مناسب، با توضیح روشن و تجربه‌ی خریدی که از ابتدا تا دریافت سفارش قابل‌پیگیری باشد.</p>
        <h2>فروشگاهی برای نیازهای روزمره‌ی موبایل</h2>
        <p>گوشی و ابزارهای دیجیتال هر روز همراه ما هستند؛ از مسیر رفت‌وآمد و کار تا ثبت لحظه‌های شخصی. قاب، محافظ صفحه، شارژر، کابل، هندزفری و لوازم همراه، جزئیات کوچکی‌اند که می‌توانند استفاده‌ی روزانه را امن‌تر و راحت‌تر کنند. ائلمان استور این دسته‌ها را در یک فروشگاه منظم کنار هم می‌آورد تا به‌جای جست‌وجوی پراکنده، بتوانید نیازتان را پیدا کنید و گزینه‌ها را با حوصله بررسی کنید.</p>
        <h2>انتخاب آگاهانه، نه خرید عجولانه</h2>
        <p>هر دستگاه و هر شیوه‌ی استفاده با دیگری فرق دارد. به همین دلیل، صفحه‌ی هر محصول باید تا جای ممکن مشخصات، سازگاری، کاربرد و نکته‌های مهم پیش از خرید را روشن کند. پیشنهاد می‌کنیم پیش از ثبت سفارش، مدل دقیق گوشی یا وسیله‌ی خود را با عنوان و توضیحات محصول تطبیق دهید. اگر درباره‌ی سازگاری، نوع درگاه، اندازه یا کاربرد محصول پرسشی دارید، از فرم تماس همین سایت استفاده کنید و مدل دستگاه را در پیام بنویسید.</p>
        <h2>چه چیزهایی برای ما اهمیت دارد؟</h2>
        <ul><li><strong>شفافیت:</strong> قیمت، مشخصات و شرایط سفارش باید پیش از پرداخت قابل‌مشاهده باشد.</li><li><strong>کاربردپذیری:</strong> محصول باید برای نیاز واقعی مشتری انتخاب شود، نه فقط ظاهر یا تبلیغ.</li><li><strong>پاسخ‌گویی:</strong> پرسش درباره‌ی انتخاب محصول یا پیگیری سفارش باید مسیر مشخصی برای رسیدگی داشته باشد.</li><li><strong>بهبود پیوسته:</strong> توضیحات و فرایندهای فروشگاه با بازخورد مشتریان و تغییر نیازها به‌روز می‌شوند.</li></ul>
        <h2>از مرور محصولات تا پیگیری سفارش</h2>
        <p>در فروشگاه می‌توانید دسته‌بندی‌ها را مرور کنید، محصولات را مقایسه کنید و کالای انتخابی را به سبد خرید بیفزایید. شرایط پرداخت، هزینه‌ی ارسال و اطلاعات تحویل باید پیش از نهایی‌کردن خرید در صفحه‌ی تسویه‌حساب نمایش داده شود. پس از ثبت سفارش، شماره‌ی سفارش را نگه دارید تا در صورت نیاز، پیگیری دقیق‌تری انجام شود. راهنمای ارسال و مرجوعی و قوانین فروشگاه نیز از فوتر در دسترس است.</p>
        <h2>ائلمان در مسیر اعتماد</h2>
        <p>اعتماد با یک ادعا ساخته نمی‌شود؛ با اطلاعات روشن، تجربه‌ی منصفانه و پیگیری مسئولانه شکل می‌گیرد. به همین خاطر، جزئیات مربوط به اصالت کالا، گارانتی، روش‌های ارسال و مهلت بازگشت باید برای هر محصول و هر سفارش دقیق و مطابق واقعیت درج شود. ما از شما دعوت می‌کنیم پیش از خرید این اطلاعات را بخوانید و اگر نکته‌ای مبهم بود، از راه تماس با ما بپرسید.</p>
        <p>برای دیدن محصولات، به <a href="' . esc_url( ! empty( $pages['shop'] ) ? get_permalink( $pages['shop'] ) : home_url( '/shop/' ) ) . '">فروشگاه ائلمان</a> بروید؛ برای پرسش یا پیگیری سفارش نیز <a href="' . esc_url( home_url( '/contact/' ) ) . '">با ما تماس بگیرید</a>.</p></section>';
    }

    private function contact_content() {
        return '<section class="elman-contact-page"><p class="lead">برای انتخاب محصول، بررسی سازگاری با دستگاه، پرسش درباره‌ی سفارش یا اعلام بازخورد، از فرم زیر برای ارتباط با ائلمان استور استفاده کنید.</p>
        <h2>چطور سریع‌تر راهنمایی بگیریم؟</h2>
        <p>برای پرسش درباره‌ی محصول، نام کالا و مدل دقیق گوشی یا دستگاه خود را بنویسید. برای پیگیری سفارش، شماره‌ی سفارش را در کادر مربوط وارد کنید و موضوع را کوتاه و روشن توضیح دهید. این اطلاعات کمک می‌کند درخواست شما به‌درستی بررسی شود. لطفاً شماره‌ی کامل کارت بانکی، رمز پویا، رمز حساب کاربری یا اطلاعات محرمانه را در پیام ارسال نکنید.</p>
        <h2>چه درخواست‌هایی را می‌توانید بفرستید؟</h2>
        <ul><li>پرسش درباره‌ی مدل، اندازه یا سازگاری محصول</li><li>راهنمایی پیش از خرید یا مقایسه‌ی دو محصول</li><li>پیگیری وضعیت سفارش، ارسال یا دریافت کالا</li><li>گزارش مشکل پس از دریافت سفارش یا درخواست راهنمایی درباره‌ی مرجوعی</li><li>پیشنهاد برای بهترشدن محصولات و تجربه‌ی فروشگاه</li></ul>
        <h2>فرم ارتباط با پشتیبانی</h2>
        <p>پیام شما به نشانی ایمیل مدیر سایت ارسال می‌شود. تحویل ایمیل به تنظیمات ارسال ایمیل هاست وابسته است؛ اگر پاسخ دریافت نکردید، مدیر فروشگاه باید تنظیمات ایمیل یا راه ارتباطی مستقیم را در همین صفحه تکمیل کند.</p>
        [elman_contact_form]
        <h2>پیش از ارسال پیام</h2>
        <p>راهنمای <a href="' . esc_url( home_url( '/faq/' ) ) . '">سوالات متداول</a> و صفحه‌ی <a href="' . esc_url( home_url( '/shipping-returns/' ) ) . '">ارسال و مرجوعی</a> را هم ببینید؛ شاید پاسخ پرسش شما همان‌جا باشد. برای پیگیری، ایمیلی را وارد کنید که به آن دسترسی دارید و پس از ارسال موفق فرم، صندوق ورودی و پوشه‌ی هرزنامه را بررسی کنید.</p></section>';
    }

    private function page( $title, $slug, $content ) {
        $existing = get_page_by_path( $slug, OBJECT, 'page' );
        $post = array( 'post_title' => $title, 'post_name' => $slug, 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => $content );
        if ( $existing ) { $post['ID'] = $existing->ID; return (int) wp_update_post( $post ); }
        return (int) wp_insert_post( $post );
    }

    private function woo_page( $title, $slug, $content ) {
        $id = $this->page( $title, $slug, $content );
        if ( $id ) { update_post_meta( $id, '_wp_page_template', 'default' ); }
        return $id;
    }

    private function media( $filename ) {
        if ( isset( $this->attachments[ $filename ] ) ) { return $this->attachments[ $filename ]; }
        $option_key = 'elman_media_' . md5( $filename );
        $known_id = (int) get_option( $option_key );
        if ( $known_id && get_post( $known_id ) ) { $this->attachments[ $filename ] = $known_id; return $known_id; }
        $path = plugin_dir_path( __FILE__ ) . 'assets/images/' . basename( $filename );
        if ( ! file_exists( $path ) ) { return 0; }
        $upload = wp_upload_bits( basename( $filename ), null, file_get_contents( $path ) );
        if ( ! empty( $upload['error'] ) ) { return 0; }
        $filetype = wp_check_filetype( $upload['file'], null );
        $attachment = array(
            'post_mime_type' => $filetype['type'],
            'post_title' => sanitize_text_field( preg_replace( '/\.[^.]+$/', '', basename( $filename ) ) ),
            'post_content' => '',
            'post_status' => 'inherit',
        );
        $attachment_id = wp_insert_attachment( $attachment, $upload['file'] );
        if ( is_wp_error( $attachment_id ) ) { return 0; }
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $metadata = wp_generate_attachment_metadata( $attachment_id, $upload['file'] );
        if ( $metadata ) { wp_update_attachment_metadata( $attachment_id, $metadata ); }
        update_option( $option_key, (int) $attachment_id );
        $this->attachments[ $filename ] = (int) $attachment_id;
        return (int) $attachment_id;
    }

    private function setup_menus( $pages ) {
        $menu_name = 'منوی اصلی ائلمان';
        $menu = wp_get_nav_menu_object( $menu_name );
        if ( $menu ) { $menu_id = (int) $menu->term_id; }
        else {
            $created = wp_create_nav_menu( $menu_name );
            if ( is_wp_error( $created ) ) { return; }
            $menu_id = (int) $created;
        }
        if ( ! $menu_id ) { return; }

        // Rebuild only this package-owned menu so every generated page has a direct menu destination.
        $old_items = wp_get_nav_menu_items( $menu_id );
        if ( $old_items ) { foreach ( $old_items as $old_item ) { wp_delete_post( $old_item->ID, true ); } }
        $ids = array();
        $add_page = function ( $key, $title, $parent_key = '' ) use ( $menu_id, $pages, &$ids ) {
            if ( empty( $pages[ $key ] ) ) { return 0; }
            $parent_id = $parent_key && ! empty( $ids[ $parent_key ] ) ? $ids[ $parent_key ] : 0;
            $item_id = wp_update_nav_menu_item( $menu_id, 0, array(
                'menu-item-title' => $title,
                'menu-item-object' => 'page',
                'menu-item-object-id' => (int) $pages[ $key ],
                'menu-item-type' => 'post_type',
                'menu-item-status' => 'publish',
                'menu-item-parent-id' => $parent_id,
            ) );
            if ( ! is_wp_error( $item_id ) ) { $ids[ $key ] = (int) $item_id; return (int) $item_id; }
            return 0;
        };
        $add_page( 'home', 'خانه' );
        $shop_item = $add_page( 'shop', 'فروشگاه' );
        foreach ( $this->categories() as $category ) {
            $term = get_term_by( 'slug', $category['slug'], 'product_cat' );
            if ( ! $term || ! $shop_item ) { continue; }
            wp_update_nav_menu_item( $menu_id, 0, array(
                'menu-item-title' => $category['name'],
                'menu-item-object' => 'product_cat',
                'menu-item-object-id' => (int) $term->term_id,
                'menu-item-type' => 'taxonomy',
                'menu-item-status' => 'publish',
                'menu-item-parent-id' => $shop_item,
            ) );
        }
        $add_page( 'about', 'درباره ما' );
        $add_page( 'contact', 'تماس با ما' );
        $faq_item = $add_page( 'faq', 'سوالات متداول' );
        $add_page( 'terms', 'قوانین و مقررات', 'faq' );
        $add_page( 'privacy', 'حریم خصوصی', 'faq' );
        $add_page( 'returns', 'ارسال و مرجوعی', 'faq' );
        $account_item = $add_page( 'myaccount', 'حساب کاربری' );
        $add_page( 'cart', 'سبد خرید', 'myaccount' );
        $add_page( 'checkout', 'تسویه‌حساب', 'myaccount' );

        $locations = get_theme_mod( 'nav_menu_locations', array() );
        $locations['primary'] = $menu_id;
        $locations['elman_footer'] = $menu_id;
        set_theme_mod( 'nav_menu_locations', $locations );
    }

    private function save_ux_block( $slug, $title, $content ) {
        if ( ! post_type_exists( 'blocks' ) ) { return false; }
        $existing = get_page_by_path( $slug, OBJECT, 'blocks' );
        $post = array( 'post_title' => $title, 'post_name' => $slug, 'post_type' => 'blocks', 'post_status' => 'publish', 'post_content' => $content );
        if ( $existing ) { $post['ID'] = $existing->ID; $block_id = wp_update_post( $post, true ); }
        else { $block_id = wp_insert_post( $post, true ); }
        return is_wp_error( $block_id ) ? false : (int) $block_id;
    }

    private function setup_footer_block( $pages, $logo_id ) {
        if ( ! post_type_exists( 'blocks' ) ) { return; }
        $logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'full' ) : '';
        $home_url = home_url( '/' );
        $shop_url = ! empty( $pages['shop'] ) ? get_permalink( $pages['shop'] ) : home_url( '/shop/' );
        $about_url = ! empty( $pages['about'] ) ? get_permalink( $pages['about'] ) : home_url( '/about-elman/' );
        $contact_url = ! empty( $pages['contact'] ) ? get_permalink( $pages['contact'] ) : home_url( '/contact/' );
        $terms_url = ! empty( $pages['terms'] ) ? get_permalink( $pages['terms'] ) : home_url( '/terms/' );
        $returns_url = ! empty( $pages['returns'] ) ? get_permalink( $pages['returns'] ) : home_url( '/shipping-returns/' );
        $privacy_url = ! empty( $pages['privacy'] ) ? get_permalink( $pages['privacy'] ) : home_url( '/privacy-policy/' );
        $faq_url = ! empty( $pages['faq'] ) ? get_permalink( $pages['faq'] ) : home_url( '/faq/' );
        $cart_url = ! empty( $pages['cart'] ) ? get_permalink( $pages['cart'] ) : home_url( '/cart/' );
        $checkout_url = ! empty( $pages['checkout'] ) ? get_permalink( $pages['checkout'] ) : home_url( '/checkout/' );
        $account_url = ! empty( $pages['myaccount'] ) ? get_permalink( $pages['myaccount'] ) : home_url( '/my-account/' );
        $logo_html = $logo_url ? '<p><a href="' . esc_url( $home_url ) . '"><img src="' . esc_url( $logo_url ) . '" alt="ائلمان استور" width="190" height="40"></a></p>' : '<h3>ائلمان استور</h3>';
        $content  = '[section label="پابرگ ائلمان استور" bg_color="#173A2C" padding="42px 0px 24px"][row columns="4"]';
        $content .= '[col span="3"][ux_text text_color="light"]' . $logo_html . '<p>لوازم جانبی موبایل باکیفیت، اصیل و به‌روز؛ انتخابی مطمئن برای هر روز.</p>[/ux_text][/col]';
        $content .= '[col span="3"][ux_text text_color="light"]<h3>دسترسی سریع</h3><p><a href="' . esc_url( $home_url ) . '">خانه</a></p><p><a href="' . esc_url( $shop_url ) . '">فروشگاه</a></p><p><a href="' . esc_url( $about_url ) . '">درباره ائلمان</a></p><p><a href="' . esc_url( $contact_url ) . '">تماس با ما</a></p><p><a href="' . esc_url( $account_url ) . '">حساب کاربری</a></p><p><a href="' . esc_url( $cart_url ) . '">سبد خرید</a></p><p><a href="' . esc_url( $checkout_url ) . '">تسویه‌حساب</a></p><p><a href="' . esc_url( $terms_url ) . '">قوانین و مقررات</a></p><p><a href="' . esc_url( $returns_url ) . '">ارسال و مرجوعی</a></p><p><a href="' . esc_url( $privacy_url ) . '">حریم خصوصی</a></p><p><a href="' . esc_url( $faq_url ) . '">سوالات متداول</a></p>[/ux_text][/col]';
        $content .= '[col span="3"][ux_text text_color="light"]<h3>دسته‌بندی‌ها</h3><p><a href="' . esc_url( home_url( '/product-category/phone-cases/' ) ) . '">قاب و گارد موبایل</a></p><p><a href="' . esc_url( home_url( '/product-category/screen-protectors/' ) ) . '">گلس و محافظ صفحه</a></p><p><a href="' . esc_url( home_url( '/product-category/chargers/' ) ) . '">شارژر و کابل</a></p><p><a href="' . esc_url( home_url( '/product-category/earphones/' ) ) . '">هندزفری و ایرپاد</a></p><p><a href="' . esc_url( home_url( '/product-category/power-bank/' ) ) . '">پاوربانک</a></p><p><a href="' . esc_url( home_url( '/product-category/holders-stands/' ) ) . '">هولدر و پایه</a></p><p><a href="' . esc_url( home_url( '/product-category/cables-adapters/' ) ) . '">کابل و مبدل</a></p><p><a href="' . esc_url( home_url( '/product-category/accessories/' ) ) . '">لوازم جانبی متفرقه</a></p>[/ux_text][/col]';
        $content .= '[col span="3"][ux_text text_color="light"]<h3>پشتیبانی</h3><p>راه‌های تماس و شبکه‌های اجتماعی پس از درج اطلاعات مالک در این بخش نمایش داده می‌شوند.</p><p>ساعات پاسخ‌گویی پیشنهادی: هر روز، ۹ تا ۲۱</p>[/ux_text][/col]';
        $content .= '[/row][/section]';
        if ( $this->save_ux_block( 'elman-footer', 'پابرگ ائلمان استور', $content ) ) {
            // Flatsome outputs this UX Block through its Footer Builder block slot; edit it later with UX Builder.
            set_theme_mod( 'footer_block', 'elman-footer' );
        }
    }

    private function setup_shipping() {
        if ( ! class_exists( 'WC_Shipping_Zone' ) ) { return; }
        $zone = null;
        foreach ( WC_Shipping_Zones::get_zones() as $saved_zone ) {
            if ( isset( $saved_zone['zone_name'] ) && 'ارسال در ایران' === $saved_zone['zone_name'] ) {
                $zone = new WC_Shipping_Zone( (int) $saved_zone['id'] );
                break;
            }
        }
        if ( ! $zone ) {
            $zone = new WC_Shipping_Zone();
            $zone->set_zone_name( 'ارسال در ایران' );
            $zone->set_zone_order( 1 );
            $zone->save();
        }
        $has_iran = false;
        foreach ( $zone->get_zone_locations() as $location ) {
            if ( 'country' === $location->type && 'IR' === $location->code ) { $has_iran = true; break; }
        }
        if ( ! $has_iran ) { $zone->add_location( 'IR', 'country' ); }
        $methods = $zone->get_shipping_methods( false );
        $has_free = false;
        $has_flat = false;
        foreach ( $methods as $method ) {
            if ( 'free_shipping' === $method->id ) { $has_free = true; }
            if ( 'flat_rate' === $method->id ) { $has_flat = true; }
        }
        if ( ! $has_free ) {
            $method_id = $zone->add_shipping_method( 'free_shipping' );
            if ( $method_id ) {
                update_option( 'woocommerce_free_shipping_' . $method_id . '_settings', array( 'enabled' => 'yes', 'title' => 'ارسال رایگان سفارش‌های بالای ۲ میلیون تومان', 'requires' => 'min_amount', 'min_amount' => '2000000' ) );
            }
        }
        if ( ! $has_flat ) {
            $method_id = $zone->add_shipping_method( 'flat_rate' );
            if ( $method_id ) {
                update_option( 'woocommerce_flat_rate_' . $method_id . '_settings', array( 'enabled' => 'yes', 'title' => 'ارسال به سراسر ایران', 'tax_status' => 'none', 'cost' => '120000' ) );
            }
        }
    }

    private function homepage_content( $pages ) {
        $case = $this->media( 'hero-case.jpg' );
        $audio = $this->media( 'hero-audio.jpg' );
        $power = $this->media( 'hero-power.jpg' );
        $shop_url = ! empty( $pages['shop'] ) ? get_permalink( $pages['shop'] ) : home_url( '/shop/' );
        $banner_case = $this->media( 'product-case.jpg' );
        $banner_power = $this->media( 'product-powerbank.jpg' );
        $slides = '[ux_slider timer="6000" arrows="true" bullets="true"]';
        $slide_data = array(
            array( $case, 'محافظی به زیبایی گوشی‌ات', 'زیبایی گوشی‌ات را ماندگار کن.', 'قاب‌های خوش‌ساخت و مقاوم برای محافظتی که از چشم نمی‌افتد.', 'دیدن قاب‌های جدید' ),
            array( $audio, 'دنیای خودت، با صدایی شفاف‌تر', 'لحظه‌ها را با کیفیت بشنو.', 'هندزفری‌های خوش‌صدا برای موسیقی، مکالمه و هر لحظه‌ی تو.', 'کشف دنیای صدا' ),
            array( $power, 'همراهت در تمام مسیر', 'یک روز کامل، بدون نگرانی.', 'شارژ سریع و مطمئن؛ انرژی بیشتر برای کارهایی که دوست داری.', 'دیدن محصولات' ),
        );
        foreach ( $slide_data as $slide ) {
            $slides .= '[ux_banner height="440px" bg="' . absint( $slide[0] ) . '" bg_size="cover" bg_pos="center" text_pos="center"]';
            $slides .= '[text_box width="42" position_x="78" position_y="50" text_align="right" bg="rgba(253,251,247,0.82)" bg_radius="4"]';
            $slides .= '[ux_text]<p style="color:#40916C">' . esc_html( $slide[1] ) . '</p><h1 style="color:#1B4332">' . esc_html( $slide[2] ) . '</h1><p>' . esc_html( $slide[3] ) . '</p>[/ux_text]';
            $slides .= '[button text="' . esc_attr( $slide[4] ) . '" link="#elman-products" color="primary"]';
            $slides .= '[/text_box][/ux_banner]';
        }
        $slides .= '[/ux_slider]';
        $hero_section = '[section label="اسلایدر اصلی" class="elman-home-hero" padding="0px"]' . $slides . '[/section]';
        $hero_block = $this->save_ux_block( 'elman-home-hero', 'اسلایدر اصلی ائلمان', $hero_section );
        $content = $hero_block ? '[block id="elman-home-hero"]' : $hero_section;
        $benefits_section = '[section label="راهنمای خرید" class="elman-home-guidance" padding="24px 0px 12px"][row columns="4"]';
        $benefits_section .= '[col span="3"][ux_text]<h3>سازگاری در اولویت</h3><p>پیش از خرید، مدل دقیق دستگاهت را بررسی کن.</p>[/ux_text][/col][col span="3"][ux_text]<h3>مشخصات روشن</h3><p>جزئیات هر کالا را پیش از انتخاب بخوان.</p>[/ux_text][/col]';
        $benefits_section .= '[col span="3"][ux_text]<h3>ارسال شفاف</h3><p>روش و هزینه‌ی ارسال در تسویه‌حساب نمایش داده می‌شود.</p>[/ux_text][/col][col span="3"][ux_text]<h3>پاسخ‌گویی</h3><p>برای راهنمایی، از فرم تماس فروشگاه پیام بفرست.</p>[/ux_text][/col][/row][/section]';
        $benefits_block = $this->save_ux_block( 'elman-home-benefits', 'مزایای خرید ائلمان', $benefits_section );
        $content .= $benefits_block ? '[block id="elman-home-benefits"]' : $benefits_section;
        $content .= '[section label="دسته‌بندی‌ها" padding="56px 0px 24px"][row][col span="12"][title text="انتخاب آسان، زندگی راحت‌تر" tag_name="h2"][/col][/row][product_categories number="8" columns="4" hide_empty="0" orderby="menu_order"][/section]';
        $content .= '[section label="محصولات منتخب" id="elman-products" bg_color="#F6F2EA" padding="56px 0px"][row][col span="12"][title text="محبوب‌های این روزها" tag_name="h2"][/col][/row][products limit="8" columns="4" orderby="popularity" order="DESC"][/section]';
        $promotions = '[section label="پیشنهادهای میانی" padding="40px 0px"][row]';
        $promotions .= '[col span="6"][ux_banner height="300px" bg="' . absint( $banner_power ) . '" bg_size="cover" bg_pos="center"] [text_box width="55" position_x="80" position_y="50" text_align="right" bg="rgba(253,251,247,0.86)"][ux_text]<h2>انرژی همراهت بماند.</h2><p>پاوربانک‌های قدرتمند برای روزهای پرمشغله.</p>[/ux_text][button text="کشف پاوربانک‌ها" link="/product-category/power-bank/" color="primary"][/text_box][/ux_banner][/col]';
        $promotions .= '[col span="6"][ux_banner height="300px" bg="' . absint( $banner_case ) . '" bg_size="cover" bg_pos="center"] [text_box width="55" position_x="80" position_y="50" text_align="right" bg="rgba(253,251,247,0.86)"][ux_text]<h2>محافظت، با حس خوب.</h2><p>قاب‌هایی باکیفیت که زیبایی گوشی‌ات را حفظ می‌کنند.</p>[/ux_text][button text="انتخاب قاب" link="/product-category/phone-cases/" color="primary"][/text_box][/ux_banner][/col][/row][/section]';
        $promotion_block = $this->save_ux_block( 'elman-home-promotions', 'بنرهای پیشنهادی صفحه اصلی', $promotions );
        $content .= $promotion_block ? '[block id="elman-home-promotions"]' : $promotions;
        $content .= '[section label="انتخاب آگاهانه" class="elman-home-guidance" bg_color="#FDFBF7" padding="48px 0px"][row][col span="12"][title text="انتخابی که با دستگاهت سازگار باشد" tag_name="h2"][/col][/row][row columns="3"]';
        $content .= '[col span="4"][ux_text]<h3>۱. مدل دستگاهت را پیدا کن</h3><p>نام و مدل کامل گوشی یا وسیله را از تنظیمات دستگاه بررسی کن؛ شباهت نام مدل‌ها همیشه به معنی سازگاری نیست.</p>[/ux_text][/col]';
        $content .= '[col span="4"][ux_text]<h3>۲. مشخصات کالا را بخوان</h3><p>نوع درگاه، ابعاد، سازگاری و اقلام همراه را در توضیحات محصول تطبیق بده؛ اگر ابهامی بود از فرم تماس بپرس.</p>[/ux_text][/col]';
        $content .= '[col span="4"][ux_text]<h3>۳. شرایط سفارش را ببین</h3><p>هزینه و روش ارسال در مرحله‌ی تسویه‌حساب نمایش داده می‌شود. شرایط بازگشت کالا را پیش از خرید در صفحه‌ی راهنما مطالعه کن.</p>[/ux_text][/col][/row][/section]';
        $content .= '[section label="بنر پایانی" padding="40px 0px"][ux_banner height="330px" bg="' . absint( $power ) . '" bg_size="cover" bg_pos="center"] [text_box width="45" position_x="80" position_y="50" text_align="right" bg="rgba(27,67,50,0.87)" text_color="light"][ux_text]<h2>همراه خوبت را از ائلمان پیدا کن.</h2><p>کیفیت، زیبایی و آرامش خاطر؛ همه در یک انتخاب.</p>[/ux_text][button text="شروع خرید" link="' . esc_url( $shop_url ) . '" color="white"][/text_box][/ux_banner][/section]';
        return $content;
    }

    private function normalize_default_category( $target_id ) {
        $target_id = absint( $target_id );
        if ( ! $target_id ) { return; }
        $legacy_ids = array();
        $default_id = absint( get_option( 'default_product_cat', 0 ) );
        if ( $default_id && $default_id !== $target_id ) {
            $default_term = get_term( $default_id, 'product_cat' );
            if ( $default_term && ! is_wp_error( $default_term ) ) {
                $identity = strtolower( $default_term->slug . ' ' . $default_term->name );
                if ( 0 === (int) $default_term->count && ( false !== strpos( $identity, 'uncategor' ) || false !== strpos( $identity, 'بدون دسته' ) || false !== strpos( $identity, 'دسته بندی نشده' ) ) ) {
                    $legacy_ids[] = $default_id;
                }
            }
        }
        foreach ( array( 'uncategorized', 'uncategorised' ) as $slug ) {
            $legacy = get_term_by( 'slug', $slug, 'product_cat' );
            if ( $legacy && ! is_wp_error( $legacy ) && (int) $legacy->term_id !== $target_id && 0 === (int) $legacy->count ) { $legacy_ids[] = (int) $legacy->term_id; }
        }
        $legacy_ids = array_unique( array_filter( array_map( 'absint', $legacy_ids ) ) );
        update_option( 'default_product_cat', $target_id );
        // Remove only empty legacy defaults; never reclassify or delete customer catalog items.
        foreach ( $legacy_ids as $legacy_id ) { wp_delete_term( $legacy_id, 'product_cat' ); }
    }

    private function categories() {
        return array(
            array( 'name' => 'قاب و گارد موبایل', 'slug' => 'phone-cases', 'image' => 'product-case.jpg', 'description' => 'قاب‌های محافظ و خوش‌ساخت برای مدل‌های محبوب گوشی.' ),
            array( 'name' => 'گلس و محافظ صفحه', 'slug' => 'screen-protectors', 'image' => 'product-glass.jpg', 'description' => 'محافظ صفحه با شفافیت بالا و مقاومت مطمئن.' ),
            array( 'name' => 'شارژر و کابل', 'slug' => 'chargers', 'image' => 'product-charger.jpg', 'description' => 'شارژرهای سریع و لوازم شارژ روزمره.' ),
            array( 'name' => 'هندزفری و ایرپاد', 'slug' => 'earphones', 'image' => 'product-earbuds.jpg', 'description' => 'هندزفری و هدفون برای موسیقی و مکالمه.' ),
            array( 'name' => 'پاوربانک', 'slug' => 'power-bank', 'image' => 'product-powerbank.jpg', 'description' => 'انرژی همراه برای سفر و روزهای پرمشغله.' ),
            array( 'name' => 'هولدر و پایه', 'slug' => 'holders-stands', 'image' => 'product-holder.jpg', 'description' => 'هولدرهای کاربردی برای خانه و خودرو.' ),
            array( 'name' => 'کابل و مبدل', 'slug' => 'cables-adapters', 'image' => 'product-cable.jpg', 'description' => 'کابل‌ها و مبدل‌های چندمنظوره و بادوام.' ),
            array( 'name' => 'لوازم جانبی متفرقه', 'slug' => 'accessories', 'image' => 'product-watchband.png', 'description' => 'لوازم جانبی کاربردی برای موبایل و ساعت هوشمند.' ),
        );
    }

    private function products() {
        return array(
            array( 'sku'=>'ELM-CASE-15', 'slug'=>'clear-shockproof-case-iphone-15', 'name'=>'قاب شفاف ضدضربه آیفون ۱۵', 'category'=>'phone-cases', 'image'=>'product-case.jpg', 'price'=>560000, 'sale'=>489000, 'short'=>'قاب شفاف ضدضربه با لبه‌های تقویت‌شده؛ محافظی سبک برای زیبایی همیشگی گوشی.', 'description'=>'<p>قاب شفاف ضدضربه آیفون ۱۵ با طراحی دقیق، دسترسی آسان به درگاه‌ها و دکمه‌ها را فراهم می‌کند.</p><ul><li>لبه‌های تقویت‌شده برای محافظت بهتر</li><li>شفافیت بالا با طراحی سبک</li><li>برش دقیق متناسب با آیفون ۱۵</li></ul><p>این قاب برای استفاده‌ی روزمره طراحی شده و ظاهر اصلی گوشی را حفظ می‌کند.</p>' ),
            array( 'sku'=>'ELM-GLASS-S24', 'slug'=>'ceramic-glass-samsung-s24', 'name'=>'گلس سرامیکی ۹H سامسونگ S24', 'category'=>'screen-protectors', 'image'=>'product-glass.jpg', 'price'=>329000, 'short'=>'محافظ صفحه با پوشش مقاوم ۹H، شفافیت بالا و نصب آسان.', 'description'=>'<p>گلس سرامیکی ۹H سامسونگ S24 محافظتی مطمئن در برابر خط‌وخش روزمره ایجاد می‌کند و شفافیت تصویر را حفظ می‌کند.</p><ul><li>مقاومت سطحی ۹H</li><li>لبه‌های دقیق و سازگار با صفحه</li><li>شفافیت بالا و لمس روان</li></ul>' ),
            array( 'sku'=>'ELM-CHARGE-20', 'slug'=>'20w-fast-charger-type-c', 'name'=>'شارژر ۲۰ وات فست شارژ + کابل Type-C', 'category'=>'chargers', 'image'=>'product-charger.jpg', 'price'=>1390000, 'sale'=>1190000, 'short'=>'شارژر سریع و ایمن ۲۰ وات به‌همراه کابل بادوام Type-C.', 'description'=>'<p>یک مجموعه‌ی کاربردی شارژ سریع برای خانه و سفر؛ طراحی جمع‌وجور و کابل مناسب استفاده‌ی روزانه.</p><ul><li>توان خروجی تا ۲۰ وات</li><li>درگاه USB-C و کابل Type-C همراه</li><li>محافظت در برابر نوسان و افزایش دما</li></ul><p>پیش از خرید، سازگاری درگاه دستگاه خود را بررسی کنید.</p>' ),
            array( 'sku'=>'ELM-EARBUDS-NC', 'slug'=>'wireless-earbuds-noise-cancelling', 'name'=>'هندزفری بلوتوثی با نویزکنسلینگ', 'category'=>'earphones', 'image'=>'product-earbuds.jpg', 'price'=>2890000, 'short'=>'صدای شفاف، حذف نویز و کیس شارژ همراه برای تمام روز.', 'description'=>'<p>هندزفری بی‌سیم با حذف نویز برای مکالمه‌ی روشن‌تر و شنیدن موسیقی با تمرکز بیشتر.</p><ul><li>اتصال بی‌سیم پایدار</li><li>کیس شارژ همراه و طراحی سبک</li><li>مناسب مکالمه، موسیقی و پادکست</li></ul>' ),
            array( 'sku'=>'ELM-PB-20K', 'slug'=>'20000mah-pd-power-bank', 'name'=>'پاوربانک ۲۰۰۰۰ میلی‌آمپر PD', 'category'=>'power-bank', 'image'=>'product-powerbank.jpg', 'price'=>2790000, 'sale'=>2490000, 'short'=>'ظرفیت بالا با فناوری شارژ سریع PD و طراحی خوش‌دست.', 'description'=>'<p>پاوربانک ۲۰۰۰۰ میلی‌آمپر با خروجی PD، انرژی قابل‌اعتماد را در سفر و روزهای شلوغ همراه شما نگه می‌دارد.</p><ul><li>ظرفیت اسمی ۲۰۰۰۰ میلی‌آمپر ساعت</li><li>پشتیبانی از شارژ سریع PD</li><li>طراحی مقاوم و قابل‌حمل</li></ul>' ),
            array( 'sku'=>'ELM-HOLDER-MAG', 'slug'=>'magnetic-car-phone-holder', 'name'=>'هولدر مغناطیسی ماشین', 'category'=>'holders-stands', 'image'=>'product-holder.jpg', 'price'=>749000, 'short'=>'نگهدارنده‌ی مغناطیسی مستحکم با نصب سریع برای خودرو.', 'description'=>'<p>هولدر مغناطیسی خودرو برای دسترسی راحت و ایمن‌تر به گوشی هنگام توقف یا مسیریابی طراحی شده است.</p><ul><li>اتصال مغناطیسی مستحکم</li><li>نصب آسان روی دریچه‌ی خودرو</li><li>طراحی جمع‌وجور و مینیمال</li></ul>' ),
            array( 'sku'=>'ELM-CABLE-3IN1', 'slug'=>'fast-charge-3-in-1-cable', 'name'=>'کابل ۳در۱ فست شارژ', 'category'=>'cables-adapters', 'image'=>'product-cable.jpg', 'price'=>389000, 'short'=>'کابل چندمنظوره با روکش بافته‌شده‌ی بادوام و پشتیبانی از شارژ سریع.', 'description'=>'<p>یک کابل کاربردی برای چند دستگاه؛ روکش بافته‌شده دوام مناسبی برای استفاده‌ی روزمره فراهم می‌کند.</p><ul><li>سه سری متداول در یک کابل</li><li>روکش بافته‌شده و مقاوم</li><li>مناسب میز کار و سفر</li></ul><p>سرعت شارژ با آداپتور و دستگاه شما هماهنگ است.</p>' ),
            array( 'sku'=>'ELM-WATCH-BAND', 'slug'=>'silicone-smartwatch-band', 'name'=>'بند سیلیکونی اپل واچ', 'category'=>'accessories', 'image'=>'product-watchband.png', 'price'=>569000, 'short'=>'بند سیلیکونی نرم و سبک با قفل مطمئن، مناسب استفاده‌ی روزمره.', 'description'=>'<p>بند سیلیکونی خوش‌دست و سبک برای استفاده‌ی روزمره؛ طراحی انعطاف‌پذیر با قفل مطمئن.</p><ul><li>جنس سیلیکونی نرم</li><li>رنگ سبز ملایم و طراحی مینیمال</li><li>اندازه‌ی قابل تنظیم</li></ul><p>سازگاری اندازه‌ی قاب ساعت را پیش از سفارش بررسی کنید.</p>' ),
        );
    }
}
Elman_Store_Setup::instance();
