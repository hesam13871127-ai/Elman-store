<?php
/**
 * Plugin Name: Elman Store Setup
 * Description: ساخت فروشگاه نمونه ائلمان برای WooCommerce و Flatsome؛ ایجاد دسته‌ها، محصولات نمونه، صفحات، تصاویر و صفحه اصلی قابل ویرایش با UX Builder.
 * Version: 1.8.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: Elman Store
 * Text Domain: elman-store-setup
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Elman_Store_Setup {
    const VERSION = '1.8.0';
    private static $instance;
    private $attachments = array();
    private $reset_seed_content = false;

    public static function instance() {
        if ( ! self::$instance ) { self::$instance = new self(); }
        return self::$instance;
    }

    private function __construct() {
        register_activation_hook( __FILE__, array( $this, 'activate' ) );
        add_action( 'after_setup_theme', array( $this, 'maybe_apply_layout_upgrade' ), 30 );
        add_action( 'admin_init', array( $this, 'maybe_apply_layout_upgrade' ), 5 );
        add_action( 'admin_init', array( $this, 'maybe_seed_shop_filters' ), 10 );
        add_action( 'admin_init', array( $this, 'maybe_auto_setup' ), 20 );
        add_action( 'admin_init', array( $this, 'maybe_assign_native_footer_block' ), 30 );
        add_action( 'admin_init', array( $this, 'maybe_migrate_home_banners' ), 40 );
        add_action( 'admin_bar_menu', array( $this, 'add_editor_shortcuts' ), 100 );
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

    public function maybe_apply_layout_upgrade() {
        if ( ! current_user_can( 'manage_options' ) || 'flatsome' !== get_template() || '2' === get_option( 'elman_store_layout_version' ) ) { return; }
        $this->apply_full_width_layout();
        $this->set_seed_pages_full_width();
        update_option( 'elman_store_layout_version', '2', false );
    }

    public function maybe_seed_shop_filters() {
        if ( ! current_user_can( 'manage_options' ) || 'flatsome' !== get_template() || '3' === get_option( 'elman_shop_filter_widgets_version' ) ) { return; }
        if ( ! class_exists( 'WC_Widget_Product_Search' ) || ! class_exists( 'WC_Widget_Price_Filter' ) || ! class_exists( 'WC_Widget_Product_Categories' ) ) { return; }

        $sidebars = get_option( 'sidebars_widgets', array() );
        if ( ! is_array( $sidebars ) ) { $sidebars = array(); }
        $shop_widgets = isset( $sidebars['shop-sidebar'] ) && is_array( $sidebars['shop-sidebar'] ) ? $sidebars['shop-sidebar'] : array();
        $seed = array(
            'woocommerce_product_search' => array( 'title' => 'جستجو در فروشگاه' ),
            'woocommerce_price_filter' => array( 'title' => 'فیلتر قیمت' ),
            'woocommerce_product_categories' => array(
                'title' => 'دسته‌بندی کالاها', 'orderby' => 'name', 'dropdown' => 0, 'count' => 0,
                'hierarchical' => 1, 'show_children_only' => 0, 'hide_empty' => 0, 'max_depth' => '',
            ),
        );

        foreach ( $seed as $base_id => $settings ) {
            $already_in_shop = false;
            $option_name = 'widget_' . $base_id;
            $instances = get_option( $option_name, array() );
            if ( ! is_array( $instances ) ) { $instances = array(); }
            foreach ( $shop_widgets as $widget_index => $widget_id ) {
                $prefix = $base_id . '-';
                if ( 0 !== strpos( (string) $widget_id, $prefix ) ) { continue; }
                $saved_id = substr( (string) $widget_id, strlen( $prefix ) );
                if ( ctype_digit( $saved_id ) && isset( $instances[ (int) $saved_id ] ) && is_array( $instances[ (int) $saved_id ] ) ) {
                    $already_in_shop = true;
                    break;
                }
                unset( $shop_widgets[ $widget_index ] );
            }
            if ( $already_in_shop ) { continue; }

            $numeric_ids = array_filter( array_map( 'intval', array_keys( $instances ) ) );
            $instance_id = $numeric_ids ? max( $numeric_ids ) + 1 : 1;
            $instances[ $instance_id ] = $settings;
            $instances['_multiwidget'] = 1;
            update_option( $option_name, $instances );
            $shop_widgets[] = $base_id . '-' . $instance_id;
        }

        $sidebars['shop-sidebar'] = array_values( $shop_widgets );
        if ( ! isset( $sidebars['array_version'] ) ) { $sidebars['array_version'] = 3; }
        update_option( 'sidebars_widgets', $sidebars );
        if ( ! in_array( get_theme_mod( 'category_sidebar', 'none' ), array( 'left-sidebar', 'right-sidebar' ), true ) ) {
            set_theme_mod( 'category_sidebar', 'left-sidebar' );
        }
        if ( ! get_theme_mod( 'category_filter_text' ) ) { set_theme_mod( 'category_filter_text', 'فیلتر محصولات' ); }
        update_option( 'elman_shop_filter_widgets_version', '3', false );
    }

    public function maybe_assign_native_footer_block() {
        if ( ! current_user_can( 'manage_options' ) || 'flatsome' !== get_template() || '2' === get_option( 'elman_footer_block_migration_version' ) ) { return; }
        if ( ! post_type_exists( 'blocks' ) ) { return; }
        $footer = get_page_by_path( 'elman-footer', OBJECT, 'blocks' );
        if ( ! $footer ) {
            // Create only when missing; setup_footer_block preserves the content of any existing edited block.
            $this->setup_footer_block( array(), absint( get_theme_mod( 'custom_logo' ) ) );
            $footer = get_page_by_path( 'elman-footer', OBJECT, 'blocks' );
        }
        if ( ! $footer ) { return; }

        // Restore the requested green Elman footer in Flatsome's native selector without rewriting its UX Block content.
        set_theme_mod( 'footer_block', 'elman-footer' );
        update_option( 'elman_footer_block_migration_version', '2', false );
    }

    public function maybe_migrate_home_banners() {
        if ( ! current_user_can( 'manage_options' ) || 'flatsome' !== get_template() || '1' === get_option( 'elman_home_banner_layout_version' ) || ! post_type_exists( 'blocks' ) ) { return; }

        $home_id = absint( get_option( 'page_on_front' ) );
        $home = $home_id ? get_post( $home_id ) : get_page_by_path( 'home', OBJECT, 'page' );
        if ( ! $home || false === strpos( (string) $home->post_content, 'elman-home-hero' ) ) { return; }

        $content = (string) $home->post_content;
        $updated = preg_replace( '~\\[block\\s+id="elman-home-promotions"\\s*\\]~u', '', $content );
        $updated = preg_replace( '~\\[section\\b(?=[^\\]]*label="پیشنهادهای میانی")[^\\]]*\\].*?\\[/section\\]~us', '', $updated );

        if ( ! preg_match( '~\\[block\\s+id="elman-home-fourth-banner"\\s*\\]~u', $updated ) ) {
            $bottom_pattern = '~\\[section\\b(?=[^\\]]*label="بنر پایانی")[^\\]]*\\].*?\\[/section\\]~us';
            if ( preg_match( $bottom_pattern, $updated, $matches ) ) {
                $slug = 'elman-home-fourth-banner';
                $existing = get_page_by_path( $slug, OBJECT, 'blocks' );
                if ( $existing && trim( (string) $existing->post_content ) !== trim( $matches[0] ) ) { $slug = 'elman-home-fourth-banner-migrated'; }
                $block = get_page_by_path( $slug, OBJECT, 'blocks' );
                if ( ! $block ) {
                    $block_id = wp_insert_post( array(
                        'post_title' => 'بنر چهارم صفحه اصلی', 'post_name' => $slug, 'post_type' => 'blocks',
                        'post_status' => 'publish', 'post_content' => $matches[0],
                    ), true );
                    if ( is_wp_error( $block_id ) ) { return; }
                }
                $updated = preg_replace( $bottom_pattern, '[block id="' . $slug . '"]', $updated, 1 );
            } else {
                $slug = 'elman-home-fourth-banner';
                if ( ! get_page_by_path( $slug, OBJECT, 'blocks' ) ) {
                    $block_id = wp_insert_post( array(
                        'post_title' => 'بنر چهارم صفحه اصلی', 'post_name' => $slug, 'post_type' => 'blocks',
                        'post_status' => 'publish', 'post_content' => $this->home_bottom_banner_section( home_url( '/shop/' ), $this->media( 'hero-power.jpg' ) ),
                    ), true );
                    if ( is_wp_error( $block_id ) ) { return; }
                }
                $updated = rtrim( $updated ) . "\n[block id=\"" . $slug . "\"]";
            }
        }

        if ( $updated !== $content ) {
            wp_update_post( array( 'ID' => $home->ID, 'post_content' => $updated ) );
        }
        update_option( 'elman_home_banner_layout_version', '1', false );
    }

    public function add_editor_shortcuts( $admin_bar ) {
        if ( ! is_admin_bar_showing() || ! current_user_can( 'edit_pages' ) || ! post_type_exists( 'blocks' ) ) { return; }
        $shortcuts = array(
            array( 'elman-home-hero', 'ویرایش سه بنر اصلی با UX Builder' ),
            array( 'elman-home-fourth-banner', 'ویرایش بنر چهارم با UX Builder' ),
            array( 'elman-footer', 'ویرایش فوتر سبز با UX Builder' ),
        );
        foreach ( $shortcuts as $shortcut ) {
            $block = get_page_by_path( $shortcut[0], OBJECT, 'blocks' );
            if ( ! $block && 'elman-home-fourth-banner' === $shortcut[0] ) { $block = get_page_by_path( 'elman-home-fourth-banner-migrated', OBJECT, 'blocks' ); }
            if ( ! $block || ! current_user_can( 'edit_post', $block->ID ) ) { continue; }
            $url = get_edit_post_link( $block->ID, 'raw' );
            if ( ! $url ) { continue; }
            $admin_bar->add_node( array(
                'id' => 'elman-edit-' . sanitize_html_class( $shortcut[0] ),
                'parent' => 'site-name', 'title' => esc_html( $shortcut[1] ), 'href' => esc_url( $url ),
            ) );
        }
    }

    private function home_bottom_banner_section( $shop_url, $power_id ) {
        return '[section label="بنر چهارم" class="elman-home-bottom" padding="40px 0px"][ux_banner height="330px" bg="' . absint( $power_id ) . '" bg_size="cover" bg_pos="center"] [text_box width="45" position_x="80" position_y="50" text_align="right" text_color="dark"][ux_text]<h2>همراه خوبت را از ائلمان پیدا کن.</h2><p>لوازم موردنیازت را از فروشگاه ببین.</p>[/ux_text][button text="رفتن به فروشگاه" link="' . esc_url( $shop_url ) . '" color="primary"][/text_box][/ux_banner][/section]';
    }

    private function apply_full_width_layout() {
        // Native Flatsome settings: full-width pages, a populated RTL right-hand shop filter column, and no product sidebar.
        set_theme_mod( 'pages_template', 'blank' );
        set_theme_mod( 'category_sidebar', 'left-sidebar' );
        set_theme_mod( 'category_filter_text', 'فیلتر محصولات' );
        set_theme_mod( 'product_layout', 'no-sidebar' );
        set_theme_mod( 'blog_layout', 'no-sidebar' );
        set_theme_mod( 'blog_post_layout', 'no-sidebar' );
        set_theme_mod( 'category_grid_style', 'grid' );
        set_theme_mod( 'category_row_count', 4 );
        set_theme_mod( 'category_row_count_tablet', 3 );
        set_theme_mod( 'category_row_count_mobile', 2 );
        set_theme_mod( 'products_pr_page', 12 );
        set_theme_mod( 'category_show_count', 0 );
        set_theme_mod( 'default_title', 0 );
    }

    private function set_seed_pages_full_width() {
        foreach ( array( 'home', 'shop', 'cart', 'checkout', 'my-account', 'about-elman', 'contact', 'terms', 'privacy-policy', 'shipping-returns', 'faq' ) as $slug ) {
            $page = get_page_by_path( $slug, OBJECT, 'page' );
            if ( $page ) {
                update_post_meta( $page->ID, '_wp_page_template', 'default' );
                update_post_meta( $page->ID, '_footer', 'normal' );
            }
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
            <p>این ابزار صفحه‌ها و محصولات اولیه را می‌سازد و چیدمان تمام‌عرض صفحه‌ها را فعال می‌کند. متن و دکمه‌ی بنرها بدون کارت پس‌زمینه است. صفحه‌ها و بخش‌های خانه را با UX Builder، سربرگ را با Header Builder، پاورقی را از UX Blocks و تنظیم Footer در Flatsome، فیلترهای فروشگاه را در Shop Sidebar و محصول‌ها را از ووکامرس ویرایش کنید. اجرای دوباره، محتوای ویرایش‌شده را بازنویسی نمی‌کند؛ برای جایگزینی متن‌های قدیمی، گزینه‌ی بازنشانی را آگاهانه انتخاب کنید.</p>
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
                    <li>صفحه اصلی با اسلایدر، دسته‌بندی، محصولات، راهنمای انتخاب و بنر؛ بدون نظر مشتری ساختگی</li>
                    <li>صفحه فروشگاه، سبد خرید، تسویه‌حساب، حساب کاربری، درباره ما، تماس، قوانین، حریم خصوصی، ارسال/مرجوعی و سوالات متداول</li>
                    <li>لوگوهای افقی/سفید، فاوآیکون، بنرها و تصاویر محصول در کتابخانه رسانه وردپرس</li>
                    <li>منوی ناوبری، UX Block فوتر و تنظیم صفحه اصلی به‌عنوان صفحه نخست</li>
                </ul>
                <?php if ( $ready && $flatsome_ready ) : ?>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <input type="hidden" name="action" value="elman_store_setup">
                        <?php wp_nonce_field( 'elman_store_setup' ); ?>
                        <p><label><input type="checkbox" name="elman_reset_seed_content" value="1"> متن اولیه‌ی صفحه‌ها و UX Blockها را جایگزین کن</label></p>
                        <p class="description">این گزینه متن و بلوک‌های اولیه را دوباره می‌سازد و نوشته‌های ویرایش‌شده‌ی آن‌ها را جایگزین می‌کند. بدون انتخاب آن، محتوای فعلی حفظ می‌شود.</p>
                        <?php submit_button( 'ساخت / تکمیل فروشگاه', 'primary large', 'submit', false ); ?>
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
        $this->reset_seed_content = isset( $_POST['elman_reset_seed_content'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['elman_reset_seed_content'] ) );
        $this->run_setup();
        update_option( 'elman_store_setup_complete', current_time( 'mysql' ), false );
        delete_option( 'elman_store_setup_pending' );
        wp_safe_redirect( admin_url( 'admin.php?page=elman-store-setup&elman_setup=done' ) );
        exit;
    }

    private function run_setup() {
        $first_setup = ! get_option( 'elman_store_setup_complete' );
        if ( $first_setup ) {
            $this->apply_full_width_layout();
            $this->set_seed_pages_full_width();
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
        }

        $category_data = $this->categories();
        $category_ids = array();
        foreach ( $category_data as $category ) {
            $term = term_exists( $category['slug'], 'product_cat' );
            $is_new_category = ! $term;
            if ( $is_new_category ) { $term = wp_insert_term( $category['name'], 'product_cat', array( 'slug' => $category['slug'], 'description' => $category['description'] ) ); }
            if ( is_wp_error( $term ) ) { continue; }
            $term_id = is_array( $term ) ? (int) $term['term_id'] : (int) $term;
            $category_ids[ $category['slug'] ] = $term_id;
            // Never replace a merchant-picked category image; fill only a missing thumbnail.
            if ( ! get_term_meta( $term_id, 'thumbnail_id', true ) ) {
                $image_id = $this->media( $category['image'] );
                if ( ! $image_id ) { $image_id = $this->media( 'product-case.jpg' ); }
                if ( $image_id ) { update_term_meta( $term_id, 'thumbnail_id', $image_id ); }
            }
        }
        // Set a real, imaged category as WooCommerce's default and remove legacy Uncategorized.
        if ( ! empty( $category_ids['accessories'] ) ) { $this->normalize_default_category( $category_ids['accessories'] ); }

        foreach ( $this->products() as $item ) {
            $product_id = wc_get_product_id_by_sku( $item['sku'] );
            // Keep merchant edits to an existing product; the seed only creates missing sample products.
            if ( $product_id ) { continue; }
            $product = new WC_Product_Simple();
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
        $page_ids['cart'] = wc_get_page_id( 'cart' );
        if ( $page_ids['cart'] < 1 ) { $page_ids['cart'] = $this->woo_page( 'سبد خرید', 'cart', '[woocommerce_cart]' ); }
        $page_ids['checkout'] = wc_get_page_id( 'checkout' );
        if ( $page_ids['checkout'] < 1 ) { $page_ids['checkout'] = $this->woo_page( 'تسویه حساب', 'checkout', '[woocommerce_checkout]' ); }
        $page_ids['myaccount'] = wc_get_page_id( 'myaccount' );
        if ( $page_ids['myaccount'] < 1 ) { $page_ids['myaccount'] = $this->woo_page( 'حساب کاربری', 'my-account', '[woocommerce_my_account]' ); }
        $page_ids['about'] = $this->page( 'درباره ما', 'about-elman', $this->about_content( $page_ids ) );
        $page_ids['contact'] = $this->page( 'تماس با ما', 'contact', $this->contact_content() );
        $page_ids['terms'] = $this->page( 'قوانین و مقررات', 'terms', '<section class="elman-editorial"><h2>قوانین خرید</h2><p>پیش از پرداخت، نام کالا، مدل سازگار، قیمت و هزینه‌ی ارسال را بررسی کنید. سفارش پس از تأیید پرداخت ثبت می‌شود.</p><p>متن نهایی درباره‌ی پرداخت، ارسال، لغو و بازگشت کالا باید توسط مدیر فروشگاه و مطابق روش واقعی کار تکمیل شود.</p></section>' );
        $page_ids['privacy'] = $this->page( 'حریم خصوصی', 'privacy-policy', '<section class="elman-editorial"><h2>حریم خصوصی</h2><p>اطلاعاتی که هنگام ثبت سفارش یا ارسال پیام وارد می‌کنید، برای پیگیری همان درخواست استفاده می‌شود.</p><p>مدیر سایت باید پیش از فروش، روش نگهداری و حذف اطلاعات، کوکی‌ها و سرویس‌های پرداخت و ارسال را در این صفحه دقیق معرفی کند.</p></section>' );
        $page_ids['returns'] = $this->page( 'راهنمای ارسال و مرجوعی', 'shipping-returns', '<section class="elman-editorial"><h2>ارسال و بازگشت کالا</h2><p>روش و هزینه‌ی ارسال هنگام تسویه‌حساب نمایش داده می‌شود.</p><p>مهلت، شرایط و هزینه‌ی بازگشت کالا باید پیش از فروش با رویه‌ی واقعی فروشگاه در این صفحه تکمیل شود.</p></section>' );
        $page_ids['faq'] = $this->page( 'سوالات متداول', 'faq', '<section class="elman-editorial"><h2>سوالات رایج</h2><h3>چطور سازگاری محصول را بررسی کنم؟</h3><p>مدل کامل دستگاه را با مشخصات محصول مقایسه کنید. اگر مطمئن نیستید، از فرم تماس بپرسید.</p><h3>هزینه‌ی ارسال کجا مشخص می‌شود؟</h3><p>هزینه‌ی قابل پرداخت در مرحله‌ی تسویه‌حساب نمایش داده می‌شود.</p><h3>چطور سفارش را پیگیری کنم؟</h3><p>شماره سفارش را نگه دارید و از صفحه‌ی تماس برای پیگیری پیام بفرستید.</p></section>' );
        $page_ids['home'] = $this->page( 'خانه', 'home', $this->homepage_content( $page_ids ) );
        if ( $first_setup || ! absint( get_option( 'page_on_front' ) ) ) {
            update_option( 'show_on_front', 'page' );
            update_option( 'page_on_front', $page_ids['home'] );
        }
        foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $woo_page_key ) {
            $option_key = 'woocommerce_' . ( 'myaccount' === $woo_page_key ? 'myaccount' : $woo_page_key ) . '_page_id';
            if ( ! absint( get_option( $option_key ) ) && ! empty( $page_ids[ $woo_page_key ] ) ) { update_option( $option_key, $page_ids[ $woo_page_key ] ); }
        }
        if ( ! absint( get_option( 'woocommerce_terms_page_id' ) ) ) { update_option( 'woocommerce_terms_page_id', $page_ids['terms'] ); }
        if ( ! absint( get_option( 'wp_page_for_privacy_policy' ) ) ) { update_option( 'wp_page_for_privacy_policy', $page_ids['privacy'] ); }

        $logo_id = $this->media( 'logo-horizontal.png' );
        $white_logo_id = $this->media( 'logo-horizontal-white.png' );
        $square_logo_id = $this->media( 'logo-square.png' );
        if ( $logo_id && ! get_theme_mod( 'custom_logo' ) ) { set_theme_mod( 'custom_logo', $logo_id ); set_theme_mod( 'header_logo', $logo_id ); }
        if ( $square_logo_id && ! get_option( 'site_icon' ) ) { update_option( 'site_icon', $square_logo_id ); }
        // Initial brand defaults only. Header Builder changes made later are left untouched.
        if ( $first_setup ) {
            set_theme_mod( 'logo_position', 'left' );
            set_theme_mod( 'header_elements_left', array( 'nav' ) );
            set_theme_mod( 'header_elements_right', array( 'search-form', 'account', 'cart' ) );
            set_theme_mod( 'header_mobile_elements_left', array( 'menu-icon' ) );
            set_theme_mod( 'header_mobile_elements_right', array( 'search', 'account', 'cart' ) );
            set_theme_mod( 'color_primary', '#1B4332' );
            set_theme_mod( 'color_secondary', '#40916C' );
            set_theme_mod( 'color_links', '#40916C' );
        }
        $this->setup_menus( $page_ids );
        $this->setup_footer_block( $page_ids, $white_logo_id ? $white_logo_id : $logo_id );
        $this->setup_shipping();
        flush_rewrite_rules();
    }

    private function about_content( $pages ) {
        $shop_url = ! empty( $pages['shop'] ) ? get_permalink( $pages['shop'] ) : home_url( '/shop/' );
        $contact_url = ! empty( $pages['contact'] ) ? get_permalink( $pages['contact'] ) : home_url( '/contact/' );
        return '<section class="elman-editorial"><p class="lead">ائلمان استور جایی برای پیدا کردن لوازم جانبی موبایل است؛ ساده، روشن و بی‌دردسر.</p>
        <h2>چه چیزهایی پیدا می‌کنید؟</h2><p>قاب، محافظ صفحه، شارژر، کابل، هندزفری و لوازم کاربردی دیگر. مشخصات هر کالا را بخوانید و مدل دستگاه‌تان را با آن تطبیق دهید.</p>
        <h2>پیش از خرید</h2><p>اگر درباره‌ی سازگاری یا انتخاب محصول پرسشی دارید، مدل دستگاه و نام کالا را در <a href="' . esc_url( $contact_url ) . '">فرم تماس</a> بنویسید. هزینه و روش ارسال را هم پیش از نهایی‌کردن سفارش در صفحه‌ی تسویه‌حساب ببینید.</p>
        <p>برای دیدن کالاها به <a href="' . esc_url( $shop_url ) . '">فروشگاه</a> بروید. اطلاعاتی مثل نشانی، تلفن، گارانتی و شرایط بازگشت باید پیش از فروش توسط مدیریت فروشگاه تکمیل شود.</p></section>';
    }

    private function contact_content() {
        return '<section class="elman-contact-page"><p class="lead">برای پرسش درباره‌ی کالا یا پیگیری سفارش، پیام بفرستید.</p>
        <p>برای راهنمایی بهتر، نام محصول و مدل دقیق دستگاه‌تان را بنویسید. برای پیگیری سفارش، شماره سفارش را هم اضافه کنید. اطلاعات بانکی یا رمز عبور را ارسال نکنید.</p>
        <h2>فرم تماس</h2><p>پیام از طریق ایمیل مدیر سایت ارسال می‌شود؛ کارکرد آن به تنظیم ایمیل هاست بستگی دارد.</p>
        [elman_contact_form]
        <p>پاسخ پرسش‌های رایج را در <a href="' . esc_url( home_url( '/faq/' ) ) . '">سوالات متداول</a> و <a href="' . esc_url( home_url( '/shipping-returns/' ) ) . '">راهنمای ارسال و بازگشت</a> ببینید.</p></section>';
    }

    private function page( $title, $slug, $content ) {
        $existing = get_page_by_path( $slug, OBJECT, 'page' );
        // Preserve UX Builder work by default; replacement is available only as an explicit admin action.
        if ( $existing && ! $this->reset_seed_content ) { return (int) $existing->ID; }
        $post = array( 'post_title' => $title, 'post_name' => $slug, 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => $content );
        if ( $existing ) { $post['ID'] = $existing->ID; return (int) wp_update_post( $post ); }
        return (int) wp_insert_post( $post );
    }

    private function woo_page( $title, $slug, $content ) {
        $id = $this->page( $title, $slug, $content );
        if ( $id && ! get_post_meta( $id, '_wp_page_template', true ) ) { update_post_meta( $id, '_wp_page_template', 'default' ); }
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
        $is_new_menu = ! $menu;
        if ( $menu ) { $menu_id = (int) $menu->term_id; }
        else {
            $created = wp_create_nav_menu( $menu_name );
            if ( is_wp_error( $created ) ) { return; }
            $menu_id = (int) $created;
        }
        if ( ! $menu_id ) { return; }
        $locations = get_theme_mod( 'nav_menu_locations', array() );
        if ( ! $is_new_menu ) {
            if ( empty( $locations['primary'] ) ) { $locations['primary'] = $menu_id; set_theme_mod( 'nav_menu_locations', $locations ); }
            return; // Keep the merchant's edited or reordered menu intact.
        }

        // Populate the new package menu once; subsequent setup runs never rebuild it.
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
        if ( empty( $locations['primary'] ) ) { $locations['primary'] = $menu_id; }
        if ( empty( $locations['elman_footer'] ) ) { $locations['elman_footer'] = $menu_id; }
        set_theme_mod( 'nav_menu_locations', $locations );
    }

    private function save_ux_block( $slug, $title, $content ) {
        if ( ! post_type_exists( 'blocks' ) ) { return false; }
        $existing = get_page_by_path( $slug, OBJECT, 'blocks' );
        // UX Blocks are merchant-editable; replace them only after an explicit admin opt-in.
        if ( $existing && ! $this->reset_seed_content ) { return (int) $existing->ID; }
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
        $content .= '[col span="3"][ux_text text_color="light"]<h3>پشتیبانی</h3><p>شماره تماس و ساعت پاسخ‌گویی را در این بخش وارد کنید.</p><p>برای پرسش، از صفحه تماس با ما استفاده کنید.</p>[/ux_text][/col]';
        $content .= '[/row][/section]';
        if ( $this->save_ux_block( 'elman-footer', 'پابرگ ائلمان استور', $content ) && ! get_theme_mod( 'footer_block' ) ) {
            // Flatsome outputs this editable UX Block through the global Footer Builder block slot.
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
        // Use the wide hero artwork with clear copy space so these banners need no boxed text panel.
        $slides = '[ux_slider timer="6000" arrows="true" bullets="true"]';
        $slide_data = array(
            array( $case, 'محافظی به زیبایی گوشی‌ات', 'زیبایی گوشی‌ات را ماندگار کن.', 'قاب‌های خوش‌ساخت و مقاوم برای محافظتی که از چشم نمی‌افتد.', 'دیدن قاب‌های جدید' ),
            array( $audio, 'دنیای خودت، با صدایی شفاف‌تر', 'لحظه‌ها را با کیفیت بشنو.', 'هندزفری‌های خوش‌صدا برای موسیقی، مکالمه و هر لحظه‌ی تو.', 'کشف دنیای صدا' ),
            array( $power, 'همراهت در تمام مسیر', 'یک روز کامل، بدون نگرانی.', 'شارژ سریع و مطمئن؛ انرژی بیشتر برای کارهایی که دوست داری.', 'دیدن محصولات' ),
        );
        foreach ( $slide_data as $slide ) {
            $slides .= '[ux_banner height="440px" bg="' . absint( $slide[0] ) . '" bg_size="cover" bg_pos="center" text_pos="center"]';
            $slides .= '[text_box width="42" position_x="78" position_y="50" text_align="right" text_color="dark"]';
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
        $content .= '[section label="انتخاب آگاهانه" class="elman-home-guidance" bg_color="#FDFBF7" padding="48px 0px"][row][col span="12"][title text="انتخابی که با دستگاهت سازگار باشد" tag_name="h2"][/col][/row][row columns="3"]';
        $content .= '[col span="4"][ux_text]<h3>۱. مدل دستگاهت را پیدا کن</h3><p>نام و مدل کامل گوشی یا وسیله را از تنظیمات دستگاه بررسی کن؛ شباهت نام مدل‌ها همیشه به معنی سازگاری نیست.</p>[/ux_text][/col]';
        $content .= '[col span="4"][ux_text]<h3>۲. مشخصات کالا را بخوان</h3><p>نوع درگاه، ابعاد، سازگاری و اقلام همراه را در توضیحات محصول تطبیق بده؛ اگر ابهامی بود از فرم تماس بپرس.</p>[/ux_text][/col]';
        $content .= '[col span="4"][ux_text]<h3>۳. شرایط سفارش را ببین</h3><p>هزینه و روش ارسال در مرحله‌ی تسویه‌حساب نمایش داده می‌شود. شرایط بازگشت کالا را پیش از خرید در صفحه‌ی راهنما مطالعه کن.</p>[/ux_text][/col][/row][/section]';
        $fourth_banner = $this->home_bottom_banner_section( $shop_url, $power );
        $fourth_block = $this->save_ux_block( 'elman-home-fourth-banner', 'بنر چهارم صفحه اصلی', $fourth_banner );
        $content .= $fourth_block ? '[block id="elman-home-fourth-banner"]' : $fourth_banner;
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
                $is_uncategorized = false !== strpos( $identity, 'uncategor' ) || false !== strpos( $identity, 'بدون دسته' ) || false !== strpos( $identity, 'دسته بندی نشده' );
                if ( ! $is_uncategorized ) { return; } // Respect a merchant-selected default category.
                if ( 0 === (int) $default_term->count ) { $legacy_ids[] = $default_id; }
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
