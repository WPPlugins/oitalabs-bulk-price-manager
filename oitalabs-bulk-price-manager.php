<?php
/**
 * Plugin Name:       oitalabs Bulk Price Manager for WooCommerce
 * Description:       WooCommerce basit ürün ve varyasyon fiyatlarını tek ekrandan düzenleyin, toplu fiyat işlemlerini güvenli gruplarla uygulayın.
 * Version:           1.2.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * Author:            oitalabs
 * Author URI:        https://oitalabs.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       oitalabs-bulk-price-manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/includes/class-olbpm-ui.php';

final class OitaLabs_Bulk_Price_Manager {
    const VERSION = '1.2.1';
    const SLUG = 'oitalabs-bulk-price-manager';
    const OPTION_SETTINGS = 'olbpm_settings';
    const OPTION_JOB_PREFIX = 'olbpm_job_';
    const NONCE_ACTION = 'olbpm_admin_action';
    const PAGE_SIZE = 100;

    /** @var OitaLabs_Bulk_Price_Manager|null */
    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array( $this, 'register_menu' ), 11 );
        add_action( 'admin_init', array( $this, 'redirect_legacy_page_url' ) );
        OLBPM_UI::init(
            array(
                'name'      => 'Toplu Fiyat Yönetimi',
                'version'   => self::VERSION,
                'file'      => __FILE__,
                'handle'    => 'olbpm',
                'is_screen' => array( $this, 'is_plugin_screen' ),
                'js_icons'  => array( 'search', 'play', 'refresh-cw' ),
            )
        );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'admin_post_olbpm_save_settings', array( $this, 'save_settings' ) );

        $ajax_actions = array(
            'get_products',
            'save_rows',
            'preview_bulk',
            'start_bulk',
            'bulk_step',
            'get_job',
            'retry_failed',
        );
        foreach ( $ajax_actions as $ajax_action ) {
            add_action( 'wp_ajax_olbpm_' . $ajax_action, array( $this, 'ajax_' . $ajax_action ) );
        }

        add_action( 'before_woocommerce_init', array( $this, 'declare_compatibility' ) );
    }


    public function declare_compatibility() {
        // This plugin does not read or write order storage, but declare HPOS compatibility explicitly.
        if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
        }
    }

    public static function activate() {
        if ( ! get_option( self::OPTION_SETTINGS ) ) {
            add_option(
                self::OPTION_SETTINGS,
                array(
                    'rounding'     => 'store',
                    'discount_base'=> 'regular',
                    'batch_size'   => 25,
                ),
                '',
                false
            );
        }
    }

    private function defaults() {
        return array(
            'rounding'      => 'store',
            'discount_base' => 'regular',
            'batch_size'    => 25,
        );
    }

    private function settings() {
        $stored = get_option( self::OPTION_SETTINGS, array() );
        if ( ! is_array( $stored ) ) {
            $stored = array();
        }
        return wp_parse_args( $stored, $this->defaults() );
    }

    private function is_woocommerce_active() {
        return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_products' ) && function_exists( 'wc_get_product' );
    }

    /** Build this plugin's admin URL under Products, keeping all internal links consistent. */
    private function page_url( $args = array() ) {
        $query = array_merge(
            array(
                'post_type' => 'product',
                'page'      => self::SLUG,
            ),
            is_array( $args ) ? $args : array()
        );
        return add_query_arg( $query, admin_url( 'edit.php' ) );
    }

    /** Detect only this plugin's admin page (including legacy admin.php bookmarks). */
    public function is_plugin_screen() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing check; no state is changed.
        if ( isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) && self::SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
            return true;
        }
        if ( function_exists( 'get_current_screen' ) ) {
            $screen = get_current_screen();
            return $screen && false !== strpos( (string) $screen->id, self::SLUG );
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        return false;
    }

    /** Redirect old admin.php bookmarks to the page's new Products submenu URL. */
    public function redirect_legacy_page_url() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only redirects legacy read-only URLs; no mutation occurs.
        if ( ! isset( $_GET['page'], $_SERVER['PHP_SELF'] ) || ! is_scalar( $_GET['page'] ) || 'admin.php' !== basename( sanitize_text_field( wp_unslash( $_SERVER['PHP_SELF'] ) ) ) ) {
            return;
        }
        if ( self::SLUG !== sanitize_key( wp_unslash( $_GET['page'] ) ) || ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }
        $args = array();
        if ( isset( $_GET['tab'] ) && is_scalar( $_GET['tab'] ) ) {
            $tab = sanitize_key( wp_unslash( $_GET['tab'] ) );
            if ( in_array( $tab, array( 'prices', 'settings' ), true ) ) {
                $args['tab'] = $tab;
            }
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This query flag only displays a success notice after a nonce-protected POST redirect.
        if ( isset( $_GET['settings-saved'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['settings-saved'] ) ) ) {
            $args['settings-saved'] = '1';
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        wp_safe_redirect( $this->page_url( $args ) );
        exit;
    }

    public function register_menu() {
        add_submenu_page(
            'edit.php?post_type=product',
            __( 'Toplu Fiyat Yönetimi', 'oitalabs-bulk-price-manager' ),
            __( 'Toplu Fiyat Yönetimi', 'oitalabs-bulk-price-manager' ),
            'manage_woocommerce',
            self::SLUG,
            array( $this, 'render_page' ),
            0
        );
    }

    public function enqueue_assets( $hook ) {
        if ( false === strpos( (string) $hook, self::SLUG ) ) {
            return;
        }

        // oitalabs arayüz kiti: fontlar eklentinin içinde, dış istek yok.
        $ui = OLBPM_UI::enqueue();
        if ( ! $this->is_woocommerce_active() ) {
            return;
        }

        wp_enqueue_style(
            'olbpm-admin',
            plugins_url( 'assets/admin.css', __FILE__ ),
            array( $ui ),
            self::VERSION
        );
        wp_enqueue_script(
            'olbpm-admin',
            plugins_url( 'assets/admin.js', __FILE__ ),
            array( $ui ),
            self::VERSION,
            true
        );

        $settings = $this->settings();
        wp_localize_script(
            'olbpm-admin',
            'OLBPM',
            array(
                'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
                'nonce'          => wp_create_nonce( self::NONCE_ACTION ),
                'pageSize'       => self::PAGE_SIZE,
                'maxSelectedTargets' => self::PAGE_SIZE * 10,
                'batchSize'      => (int) $settings['batch_size'],
                'currencySymbol' => get_woocommerce_currency_symbol(),
                'priceDecimals'  => function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2,
                'decimalSep'     => wc_get_price_decimal_separator(),
                'thousandSep'    => wc_get_price_thousand_separator(),
                'strings'        => array(
                    'saving'       => __( 'Kaydediliyor…', 'oitalabs-bulk-price-manager' ),
                    'saved'        => __( 'Kaydedildi', 'oitalabs-bulk-price-manager' ),
                    'pending'      => __( 'Kaydedilmemiş değişiklik', 'oitalabs-bulk-price-manager' ),
                    'saveFailed'   => __( 'Kaydedilemedi', 'oitalabs-bulk-price-manager' ),
                    'loading'      => __( 'Ürünler yükleniyor…', 'oitalabs-bulk-price-manager' ),
                    'noProducts'   => __( 'Bu filtreyle eşleşen ürün veya varyasyon bulunamadı.', 'oitalabs-bulk-price-manager' ),
                    'startConfirm' => __( 'Toplu fiyat işlemini başlatmak istediğinizden emin misiniz? İşlem seçilen kapsamdaki ürün fiyatlarını doğrudan değiştirecek.', 'oitalabs-bulk-price-manager' ),
                    'jobDone'      => __( 'Toplu işlem tamamlandı.', 'oitalabs-bulk-price-manager' ),
                    'jobPaused'    => __( 'İşlem durdu. Devam etmek için “Devam et” düğmesini kullanabilirsiniz.', 'oitalabs-bulk-price-manager' ),
                ),
            )
        );
    }

    /** Lucide ikonu (oitalabs arayüz kiti). */
    private function icon( $name, $size = 16 ) {
        return OLBPM_UI::icon( $name, $size );
    }

    private function e_icon( $name, $size = 16 ) {
        OLBPM_UI::e_icon( $name, $size );
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'Bu sayfayı görüntüleme yetkiniz yok.', 'oitalabs-bulk-price-manager' ) );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This only selects a read-only admin tab; no state is changed.
        $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'prices';
        if ( ! in_array( $tab, array( 'prices', 'settings' ), true ) ) {
            $tab = 'prices';
        }

        echo '<div class="wrap oui olbpm-wrap">';

        if ( ! $this->is_woocommerce_active() ) {
            OLBPM_UI::header();
            echo '<div class="oui-callout oui-callout--err">';
            $this->e_icon( 'triangle-alert', 18 );
            echo '<div><strong>' . esc_html__( 'WooCommerce gerekli', 'oitalabs-bulk-price-manager' ) . '</strong><p>' . esc_html__( 'Bu eklentiyi kullanmak için WooCommerce etkin olmalıdır.', 'oitalabs-bulk-price-manager' ) . '</p></div></div>';
            echo '</div>';
            return;
        }

        OLBPM_UI::header(
            array(
                'prices'   => array(
                    'label' => __( 'Fiyat Yönetimi', 'oitalabs-bulk-price-manager' ),
                    'url'   => $this->page_url( array( 'tab' => 'prices' ) ),
                    'icon'  => 'tags',
                ),
                'settings' => array(
                    'label' => __( 'Genel Ayarlar', 'oitalabs-bulk-price-manager' ),
                    'url'   => $this->page_url( array( 'tab' => 'settings' ) ),
                    'icon'  => 'settings',
                ),
            ),
            $tab
        );

        if ( 'settings' === $tab ) {
            $this->render_settings_tab();
        } else {
            $this->render_prices_tab();
        }
        echo '</div>';
    }

    private function get_categories() {
        $terms = get_terms(
            array(
                'taxonomy'   => 'product_cat',
                'hide_empty' => false,
                'orderby'    => 'name',
                'order'      => 'ASC',
            )
        );
        return is_wp_error( $terms ) ? array() : $terms;
    }

    private function render_category_options( $include_all = true ) {
        if ( $include_all ) {
            echo '<option value="all">' . esc_html__( 'Tüm kategoriler', 'oitalabs-bulk-price-manager' ) . '</option>';
        }
        foreach ( $this->get_categories() as $term ) {
            echo '<option value="' . esc_attr( $term->slug ) . '">' . esc_html( $term->name ) . '</option>';
        }
    }

    private function render_prices_tab() {
        $is_configured = (bool) get_option( 'olbpm_settings_configured', false );
        ?>
        <div class="oui-page-head">
            <div>
                <h1><?php esc_html_e( 'Fiyat Yönetimi', 'oitalabs-bulk-price-manager' ); ?></h1>
                <p><?php esc_html_e( 'Ürün fiyatlarını düzenleyin veya kategori ve katalog genelinde güvenli toplu işlemler uygulayın.', 'oitalabs-bulk-price-manager' ); ?></p>
            </div>
            <div class="oui-actions">
                <button type="button" class="oui-btn oui-btn--primary olbpm-save-all"><?php $this->e_icon( 'save' ); esc_html_e( 'Değişiklikleri kaydet', 'oitalabs-bulk-price-manager' ); ?></button>
            </div>
        </div>

        <?php if ( ! $is_configured ) : ?>
            <div class="oui-callout">
                <?php $this->e_icon( 'info', 18 ); ?>
                <div><strong><?php esc_html_e( 'İlk kullanım', 'oitalabs-bulk-price-manager' ); ?></strong><p><?php esc_html_e( 'Genel Ayarlar sekmesinden fiyat yuvarlama yöntemini, indirim hesaplama tabanını ve işlem grubu boyutunu belirleyebilirsiniz. İndirim oranı varsayılan olarak doldurulmaz.', 'oitalabs-bulk-price-manager' ); ?></p></div>
                <a href="<?php echo esc_url( $this->page_url( array( 'tab' => 'settings' ) ) ); ?>" class="oui-btn oui-btn--sm"><?php esc_html_e( 'Ayarları düzenle', 'oitalabs-bulk-price-manager' ); ?></a>
            </div>
        <?php endif; ?>

        <section class="oui-card olbpm-bulk-panel" aria-labelledby="olbpm-bulk-heading">
            <div class="oui-card__head">
                <div><h2 id="olbpm-bulk-heading"><?php esc_html_e( 'Toplu işlem', 'oitalabs-bulk-price-manager' ); ?></h2><p><?php esc_html_e( 'İşlemin kapsamını ve kuralını seçin, ardından ön izleme alın.', 'oitalabs-bulk-price-manager' ); ?></p></div>
                <span class="oui-card__icon"><?php $this->e_icon( 'sliders-horizontal', 18 ); ?></span>
            </div>
            <div class="olbpm-bulk-grid">
                <label class="oui-field"><span class="oui-label"><?php esc_html_e( 'İşlem kapsamı', 'oitalabs-bulk-price-manager' ); ?> <?php $this->help_icon( __( 'Toplu işlemler yayınlanmış basit ürünlere ve değişken ürünlerin yayınlanmış varyasyonlarına uygulanır. Kategori filtresi ana ürünün kategorisini kullanır. Seçili satırlar mevcut tabloda işaretlediğiniz fiyat satırlarıdır.', 'oitalabs-bulk-price-manager' ) ); ?></span>
                    <select id="olbpm-scope"><option value="all"><?php esc_html_e( 'Tüm yayınlanmış ürün ve varyasyonlar', 'oitalabs-bulk-price-manager' ); ?></option><option value="category"><?php esc_html_e( 'Bir kategorideki tüm ürünler', 'oitalabs-bulk-price-manager' ); ?></option><option value="selected"><?php esc_html_e( 'Seçili fiyat satırları (bu sayfada)', 'oitalabs-bulk-price-manager' ); ?></option></select>
                </label>
                <label class="oui-field olbpm-category-scope" hidden><span class="oui-label"><?php esc_html_e( 'Kategori', 'oitalabs-bulk-price-manager' ); ?></span><select id="olbpm-bulk-category"><option value=""><?php esc_html_e( 'Önce kategori seçin', 'oitalabs-bulk-price-manager' ); ?></option><?php $this->render_category_options( false ); ?></select></label>
                <label class="oui-field"><span class="oui-label"><?php esc_html_e( 'Fiyat işlemi', 'oitalabs-bulk-price-manager' ); ?> <?php $this->help_icon( __( 'İndirimli fiyatı yeniden hesapla seçeneği, Genel Ayarlar bölümündeki hesaplama tabanını kullanır. Ek indirim seçeneği mevcut indirimli fiyatı baz alır; indirimli fiyat yoksa normal fiyatı kullanır. Normal fiyatı artırma/azaltma işleminde indirimli fiyat da aynı oranda güncellenir.', 'oitalabs-bulk-price-manager' ) ); ?></span>
                    <select id="olbpm-operation"><option value="discount"><?php esc_html_e( 'İndirimli fiyatı yüzdeye göre yeniden hesapla', 'oitalabs-bulk-price-manager' ); ?></option><option value="additional_discount"><?php esc_html_e( 'Mevcut indirimli fiyata ek indirim uygula', 'oitalabs-bulk-price-manager' ); ?></option><option value="increase_regular"><?php esc_html_e( 'Normal fiyatı yüzde artır', 'oitalabs-bulk-price-manager' ); ?></option><option value="decrease_regular"><?php esc_html_e( 'Normal fiyatı yüzde düşür', 'oitalabs-bulk-price-manager' ); ?></option><option value="clear_sale"><?php esc_html_e( 'İndirimli fiyatları temizle', 'oitalabs-bulk-price-manager' ); ?></option></select>
                </label>
                <label class="oui-field olbpm-rate-wrap"><span class="oui-label"><?php esc_html_e( 'Oran (%)', 'oitalabs-bulk-price-manager' ); ?> <?php $this->help_icon( __( 'Oran varsayılan olarak boş bırakılır. İndirim için 0 ile 100 arasında, normal fiyat değişikliklerinde 0’dan büyük bir oran girin.', 'oitalabs-bulk-price-manager' ) ); ?></span><input id="olbpm-rate" type="number" min="0.01" max="1000" step="0.01" placeholder="<?php esc_attr_e( 'Oranı kendiniz girin', 'oitalabs-bulk-price-manager' ); ?>" inputmode="decimal"></label>
            </div>
            <div class="olbpm-bulk-actions"><button type="button" class="oui-btn oui-btn--primary" id="olbpm-preview-bulk"><?php $this->e_icon( 'search' ); esc_html_e( 'İşlemi ön izle', 'oitalabs-bulk-price-manager' ); ?></button><span class="oui-hint"><?php $this->e_icon( 'info', 14 ); esc_html_e( 'Fiyatlar ön izleme onayından sonra değiştirilir.', 'oitalabs-bulk-price-manager' ); ?></span></div>
            <div id="olbpm-preview-panel" class="oui-sub olbpm-preview-panel" hidden></div>
            <div id="olbpm-job-panel" class="oui-sub olbpm-job-panel" hidden aria-live="polite"></div>
        </section>

        <section class="oui-card olbpm-products-panel" aria-labelledby="olbpm-products-heading">
            <div class="oui-card__head olbpm-products-heading">
                <div><h2 id="olbpm-products-heading"><?php esc_html_e( 'Ürünler', 'oitalabs-bulk-price-manager' ); ?></h2><p><?php esc_html_e( 'Fiyat alanını değiştirdiğinizde kısa bir beklemenin ardından otomatik kaydedilir. İsterseniz kaydet düğmesini de kullanabilirsiniz.', 'oitalabs-bulk-price-manager' ); ?></p></div>
                <div class="oui-actions"><span id="olbpm-save-status" class="oui-status" aria-live="polite"></span><button type="button" class="oui-btn oui-btn--primary olbpm-save-all"><?php $this->e_icon( 'save' ); esc_html_e( 'Değişiklikleri kaydet', 'oitalabs-bulk-price-manager' ); ?></button></div>
            </div>
            <div class="olbpm-table-filters">
                <label class="oui-search"><span class="screen-reader-text"><?php esc_html_e( 'Ürün ara', 'oitalabs-bulk-price-manager' ); ?></span><?php $this->e_icon( 'search' ); ?><input type="search" id="olbpm-search" placeholder="<?php esc_attr_e( 'Ürün adı veya ID ile ara…', 'oitalabs-bulk-price-manager' ); ?>"></label>
                <label class="olbpm-filter-category"><span><?php esc_html_e( 'Kategori', 'oitalabs-bulk-price-manager' ); ?></span><select id="olbpm-list-category"><?php $this->render_category_options(); ?></select></label>
                <button type="button" id="olbpm-select-page" class="oui-btn"><?php $this->e_icon( 'square-check-big' ); esc_html_e( 'Sayfadaki satırları seç', 'oitalabs-bulk-price-manager' ); ?></button>
                <span id="olbpm-product-count" class="oui-badge"><?php esc_html_e( 'Ürünler yükleniyor…', 'oitalabs-bulk-price-manager' ); ?></span>
            </div>
            <div class="oui-table-wrap">
                <table class="oui-table olbpm-table">
                    <thead><tr><th class="oui-col-check olbpm-check-column"><input type="checkbox" id="olbpm-select-all" aria-label="<?php esc_attr_e( 'Sayfadaki tüm fiyat satırlarını seç', 'oitalabs-bulk-price-manager' ); ?>"></th><th><?php esc_html_e( 'Ürün / varyasyon', 'oitalabs-bulk-price-manager' ); ?></th><th class="olbpm-price-column"><?php esc_html_e( 'Normal fiyat', 'oitalabs-bulk-price-manager' ); ?></th><th class="olbpm-price-column"><span class="olbpm-th-help"><?php esc_html_e( 'İndirimli fiyat', 'oitalabs-bulk-price-manager' ); ?> <?php $this->help_icon( __( 'İndirim kaldırılacaksa bu alanı boşaltıp bekleyin veya Kaydet düğmesini kullanın.', 'oitalabs-bulk-price-manager' ) ); ?></span></th><th class="olbpm-row-status-column"><?php esc_html_e( 'Durum', 'oitalabs-bulk-price-manager' ); ?></th></tr></thead>
                    <tbody id="olbpm-product-rows"><tr><td colspan="5" class="oui-table-msg olbpm-table-message"><?php esc_html_e( 'Ürünler yükleniyor…', 'oitalabs-bulk-price-manager' ); ?></td></tr></tbody>
                </table>
            </div>
            <div class="olbpm-table-footer"><div id="olbpm-page-summary" class="oui-muted"></div><div class="oui-pager"><button type="button" class="oui-btn oui-btn--sm" id="olbpm-prev-page" disabled><?php $this->e_icon( 'chevron-left', 15 ); esc_html_e( 'Önceki', 'oitalabs-bulk-price-manager' ); ?></button><span id="olbpm-page-number">1 / 1</span><button type="button" class="oui-btn oui-btn--sm" id="olbpm-next-page" disabled><?php esc_html_e( 'Sonraki', 'oitalabs-bulk-price-manager' ); $this->e_icon( 'chevron-right', 15 ); ?></button></div></div>
            <div class="oui-card__foot"><span class="oui-muted"><?php esc_html_e( 'Değişiklikler otomatik kaydedilir; bu düğme bekleyen tüm değişiklikleri hemen kaydeder.', 'oitalabs-bulk-price-manager' ); ?></span><button type="button" class="oui-btn oui-btn--primary olbpm-save-all"><?php $this->e_icon( 'save' ); esc_html_e( 'Değişiklikleri kaydet', 'oitalabs-bulk-price-manager' ); ?></button></div>
        </section>
        <?php
    }

    private function help_icon( $text ) {
        OLBPM_UI::e_help( $text );
    }

    private function render_settings_tab() {
        $settings = $this->settings();
        ?>
        <div class="oui-page-head"><div><h1><?php esc_html_e( 'Genel Ayarlar', 'oitalabs-bulk-price-manager' ); ?></h1><p><?php esc_html_e( 'Fiyat hesaplamalarının ve toplu işlemlerin varsayılan davranışını belirleyin.', 'oitalabs-bulk-price-manager' ); ?></p></div></div>
        <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This query flag only displays a success notice after a nonce-protected POST redirect.
        if ( isset( $_GET['settings-saved'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['settings-saved'] ) ) ) : ?><div class="oui-callout oui-callout--ok olbpm-settings-form"><?php $this->e_icon( 'circle-check', 18 ); ?><div><strong><?php esc_html_e( 'Ayarlar kaydedildi.', 'oitalabs-bulk-price-manager' ); ?></strong></div></div><?php endif; ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="olbpm-settings-form">
            <input type="hidden" name="action" value="olbpm_save_settings">
            <?php wp_nonce_field( 'olbpm_save_settings', 'olbpm_settings_nonce' ); ?>
            <section class="oui-card"><div class="oui-card__head"><div><h2><?php esc_html_e( 'Fiyat hesaplama', 'oitalabs-bulk-price-manager' ); ?></h2><p><?php esc_html_e( 'Aşağıdaki tercihler toplu fiyat işlemlerinde kullanılır. Oran hiçbir zaman otomatik doldurulmaz.', 'oitalabs-bulk-price-manager' ); ?></p></div><span class="oui-card__icon"><?php $this->e_icon( 'percent', 18 ); ?></span></div>
                <div class="oui-row"><div><label for="olbpm-setting-discount-base"><?php esc_html_e( 'İndirim hesaplama tabanı', 'oitalabs-bulk-price-manager' ); ?> <?php $this->help_icon( __( 'Bu seçim, “İndirimli fiyatı yüzdeye göre yeniden hesapla” işleminin hangi fiyat üzerinden hesaplanacağını belirler. Mevcut indirimli fiyat seçilirse indirimli fiyatı olmayan üründe normal fiyat kullanılır.', 'oitalabs-bulk-price-manager' ) ); ?></label><p><?php esc_html_e( 'İndirimli fiyat toplu işleminde hangi fiyat baz alınsın?', 'oitalabs-bulk-price-manager' ); ?></p></div><select id="olbpm-setting-discount-base" name="discount_base"><option value="regular" <?php selected( $settings['discount_base'], 'regular' ); ?>><?php esc_html_e( 'Normal fiyat', 'oitalabs-bulk-price-manager' ); ?></option><option value="sale" <?php selected( $settings['discount_base'], 'sale' ); ?>><?php esc_html_e( 'Mevcut indirimli fiyat (yoksa normal fiyat)', 'oitalabs-bulk-price-manager' ); ?></option></select></div>
                <div class="oui-row"><div><label for="olbpm-setting-rounding"><?php esc_html_e( 'Fiyat yuvarlama', 'oitalabs-bulk-price-manager' ); ?> <?php $this->help_icon( __( 'WooCommerce mağaza fiyat ayarındaki ondalık basamaklar kullanılır veya sonuç tam para birimi birimine yuvarlanır. Yuvarlama yalnızca hesaplanan toplu fiyat işlemlerine uygulanır.', 'oitalabs-bulk-price-manager' ) ); ?></label><p><?php esc_html_e( 'Hesaplanan fiyatların küsuratları nasıl işlensin?', 'oitalabs-bulk-price-manager' ); ?></p></div><select id="olbpm-setting-rounding" name="rounding"><option value="store" <?php selected( $settings['rounding'], 'store' ); ?>><?php esc_html_e( 'WooCommerce fiyat ayarını kullan', 'oitalabs-bulk-price-manager' ); ?></option><option value="whole" <?php selected( $settings['rounding'], 'whole' ); ?>><?php esc_html_e( 'Tam birime yuvarla', 'oitalabs-bulk-price-manager' ); ?></option></select></div>
                <div class="oui-row"><div><label for="olbpm-setting-batch-size"><?php esc_html_e( 'İşlem grubu boyutu', 'oitalabs-bulk-price-manager' ); ?> <?php $this->help_icon( __( 'Fiyat satırları küçük gruplar halinde kaydedilir. Daha küçük gruplar, düşük PHP işlem süresi sınırlarında kesinti riskini azaltır; daha büyük gruplar daha az istek gerektirir.', 'oitalabs-bulk-price-manager' ) ); ?></label><p><?php esc_html_e( 'Her istekte kaç fiyat satırı işlensin?', 'oitalabs-bulk-price-manager' ); ?></p></div><select id="olbpm-setting-batch-size" name="batch_size"><option value="25" <?php selected( (int) $settings['batch_size'], 25 ); ?>>25 <?php esc_html_e( 'fiyat satırı', 'oitalabs-bulk-price-manager' ); ?></option><option value="50" <?php selected( (int) $settings['batch_size'], 50 ); ?>>50 <?php esc_html_e( 'fiyat satırı', 'oitalabs-bulk-price-manager' ); ?></option><option value="100" <?php selected( (int) $settings['batch_size'], 100 ); ?>>100 <?php esc_html_e( 'fiyat satırı', 'oitalabs-bulk-price-manager' ); ?></option></select></div>
            </section>
            <section class="oui-card olbpm-settings-guide"><div class="oui-card__head"><div><h2><?php esc_html_e( 'Kullanım notları', 'oitalabs-bulk-price-manager' ); ?></h2></div><span class="oui-card__icon"><?php $this->e_icon( 'book-open', 18 ); ?></span></div><ul><li><?php esc_html_e( 'Ürün tablosunda fiyat alanları kısa bir beklemenin ardından otomatik kaydedilir. “Değişiklikleri kaydet” düğmesi bekleyen değişiklikleri hemen gönderir.', 'oitalabs-bulk-price-manager' ); ?></li><li><?php esc_html_e( 'Toplu işlemler önce ön izleme gösterir. Büyük katalog işlemleri gruplar halinde ilerler ve işlem durursa devam ettirilebilir.', 'oitalabs-bulk-price-manager' ); ?></li><li><?php esc_html_e( 'Yayınlanmış basit ürünlerin yanı sıra değişken ürünlerin varyasyonları da ayrı fiyat satırları olarak düzenlenebilir. Toplu işlemde değişken bir ürün seçildiğinde yayınlanmış varyasyonlarının her biri işlenir.', 'oitalabs-bulk-price-manager' ); ?></li></ul></section>
            <div class="oui-actions olbpm-settings-footer"><a class="oui-btn" href="<?php echo esc_url( $this->page_url( array( 'tab' => 'prices' ) ) ); ?>"><?php $this->e_icon( 'chevron-left', 15 ); esc_html_e( 'Fiyat yönetimine dön', 'oitalabs-bulk-price-manager' ); ?></a><button type="submit" class="oui-btn oui-btn--primary"><?php $this->e_icon( 'save' ); esc_html_e( 'Ayarları kaydet', 'oitalabs-bulk-price-manager' ); ?></button></div>
        </form>
        <?php
    }

    public function save_settings() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'Bu işlemi yapma yetkiniz yok.', 'oitalabs-bulk-price-manager' ) );
        }
        check_admin_referer( 'olbpm_save_settings', 'olbpm_settings_nonce' );
        $rounding = isset( $_POST['rounding'] ) ? sanitize_key( wp_unslash( $_POST['rounding'] ) ) : 'store';
        $base     = isset( $_POST['discount_base'] ) ? sanitize_key( wp_unslash( $_POST['discount_base'] ) ) : 'regular';
        $batch    = isset( $_POST['batch_size'] ) ? absint( $_POST['batch_size'] ) : 25;
        $settings = array(
            'rounding'      => in_array( $rounding, array( 'store', 'whole' ), true ) ? $rounding : 'store',
            'discount_base' => in_array( $base, array( 'regular', 'sale' ), true ) ? $base : 'regular',
            'batch_size'    => in_array( $batch, array( 25, 50, 100 ), true ) ? $batch : 25,
        );
        update_option( self::OPTION_SETTINGS, $settings, false );
        update_option( 'olbpm_settings_configured', 1, false );
        wp_safe_redirect( $this->page_url( array( 'tab' => 'settings', 'settings-saved' => '1' ) ) );
        exit;
    }

    private function ajax_guard() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => __( 'Bu işlem için yetkiniz yok.', 'oitalabs-bulk-price-manager' ) ), 403 );
        }
        if ( ! $this->is_woocommerce_active() ) {
            wp_send_json_error( array( 'message' => __( 'WooCommerce etkin değil.', 'oitalabs-bulk-price-manager' ) ), 400 );
        }
    }

    /**
     * Whether a published simple product or a published variation of a published variable product
     * is safe to expose as an independently editable price row.
     */
    private function is_editable_price_product( $product ) {
        if ( ! $product instanceof WC_Product ) {
            return false;
        }
        $product_id = (int) $product->get_id();
        if ( 'publish' !== get_post_status( $product_id ) ) {
            return false;
        }
        if ( $product->is_type( 'simple' ) ) {
            return true;
        }
        if ( ! $product->is_type( 'variation' ) ) {
            return false;
        }
        $parent_id = (int) $product->get_parent_id();
        $parent    = $parent_id ? wc_get_product( $parent_id ) : false;
        return $parent instanceof WC_Product && $parent->is_type( 'variable' ) && 'publish' === get_post_status( $parent_id );
    }

    /** Return only IDs for a variable product's published variations (useful for counts and queues). */
    private function get_published_variation_ids( $parent_id ) {
        $parent_id = absint( $parent_id );
        $parent    = $parent_id ? wc_get_product( $parent_id ) : false;
        if ( ! $parent instanceof WC_Product || ! $parent->is_type( 'variable' ) || 'publish' !== get_post_status( $parent_id ) ) {
            return array();
        }
        $ids = wc_get_products(
            array(
                'parent'  => $parent_id,
                'type'    => 'variation',
                'status'  => array( 'publish' ),
                'limit'   => -1,
                'orderby' => 'ID',
                'order'   => 'ASC',
                'return'  => 'ids',
            )
        );
        if ( ! is_array( $ids ) ) {
            return array();
        }
        $valid_ids = array();
        foreach ( $ids as $variation_id ) {
            $variation_id = absint( $variation_id );
            if ( $variation_id && 'publish' === get_post_status( $variation_id ) ) {
                $valid_ids[] = $variation_id;
            }
        }
        return $valid_ids;
    }

    /** Return published variation objects for a published variable product. */
    private function get_published_variations( $parent_id ) {
        $parent_id = absint( $parent_id );
        $parent    = $parent_id ? wc_get_product( $parent_id ) : false;
        if ( ! $parent instanceof WC_Product || ! $parent->is_type( 'variable' ) || 'publish' !== get_post_status( $parent_id ) ) {
            return array();
        }
        $variations = wc_get_products(
            array(
                'parent'  => $parent_id,
                'type'    => 'variation',
                'limit'   => -1,
                'orderby' => 'ID',
                'order'   => 'ASC',
                'return'  => 'objects',
            )
        );
        if ( ! is_array( $variations ) ) {
            return array();
        }
        $valid = array();
        foreach ( $variations as $variation ) {
            if ( $variation instanceof WC_Product && $variation->is_type( 'variation' ) && (int) $variation->get_parent_id() === $parent_id && 'publish' === get_post_status( $variation->get_id() ) ) {
                $valid[] = $variation;
            }
        }
        return $valid;
    }

    /** Clear caches for the edited target and, for variations, their variable parent. */
    private function clear_price_target_transients( $product ) {
        if ( ! $product instanceof WC_Product ) {
            return;
        }
        $product_id = (int) $product->get_id();
        wc_delete_product_transients( $product_id );
        if ( $product->is_type( 'variation' ) ) {
            $parent_id = (int) $product->get_parent_id();
            if ( $parent_id ) {
                wc_delete_product_transients( $parent_id );
            }
        }
    }

    /** A readable name for a price target, including its variation attributes. */
    private function get_price_target_name( $product ) {
        if ( $product instanceof WC_Product && $product->is_type( 'variation' ) ) {
            $parent = wc_get_product( $product->get_parent_id() );
            $parent_name = $parent instanceof WC_Product ? $parent->get_name() : __( 'Değişken ürün', 'oitalabs-bulk-price-manager' );
            $attributes = wc_get_formatted_variation( $product, true, false );
            // translators: %d is the WooCommerce variation ID.
            return $parent_name . ( $attributes ? ' — ' . wp_strip_all_tags( $attributes ) : ' — ' . sprintf( __( 'Varyasyon #%d', 'oitalabs-bulk-price-manager' ), $product->get_id() ) );
        }
        return $product instanceof WC_Product ? $product->get_name() : '';
    }

    /** Shape a product/variation for the price table. */
    private function product_row_data( $product ) {
        $is_variation = $product->is_type( 'variation' );
        $parent_id    = $is_variation ? (int) $product->get_parent_id() : 0;
        $parent       = $is_variation ? wc_get_product( $parent_id ) : false;
        $attributes   = $is_variation ? wc_get_formatted_variation( $product, true, false ) : '';
        return array(
            'id'            => (int) $product->get_id(),
            'name'          => $is_variation && $parent instanceof WC_Product ? $parent->get_name() : $product->get_name(),
            // translators: %d is the WooCommerce variation ID.
            'variation'     => $is_variation ? ( $attributes ? wp_strip_all_tags( $attributes ) : sprintf( __( 'Varyasyon #%d', 'oitalabs-bulk-price-manager' ), $product->get_id() ) ) : '',
            'parent_id'     => $parent_id,
            'sku'           => $product->get_sku(),
            'regular_price' => (string) $product->get_regular_price(),
            'sale_price'    => (string) $product->get_sale_price(),
            'edit_url'      => get_edit_post_link( $is_variation && $parent_id ? $parent_id : $product->get_id(), 'raw' ),
            'kind'          => $is_variation ? 'variation' : 'simple',
        );
    }

    /** Expand a parent query result into independently price-editable targets. */
    private function expand_to_price_targets( $product ) {
        if ( ! $product instanceof WC_Product ) {
            return array();
        }
        if ( $this->is_editable_price_product( $product ) ) {
            return array( $product );
        }
        if ( $product->is_type( 'variable' ) && 'publish' === get_post_status( $product->get_id() ) ) {
            return $this->get_published_variations( $product->get_id() );
        }
        return array();
    }

    private function query_args( $category = 'all', $search = '' ) {
        $args = array(
            'status'  => array( 'publish' ),
            'type'    => array( 'simple', 'variable' ),
            'limit'   => self::PAGE_SIZE,
            'page'    => 1,
            'orderby' => 'ID',
            'order'   => 'ASC',
            'return'  => 'objects',
        );
        if ( 'all' !== $category && '' !== $category ) {
            $args['category'] = array( sanitize_title( $category ) );
        }
        if ( '' !== $search ) {
            $args['s'] = $search;
        }
        return $args;
    }

    public function ajax_get_products() {
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );
        $this->ajax_guard();
        if ( ( isset( $_POST['page'] ) && ! is_scalar( $_POST['page'] ) ) || ( isset( $_POST['category'] ) && ! is_scalar( $_POST['category'] ) ) || ( isset( $_POST['search'] ) && ! is_scalar( $_POST['search'] ) ) ) {
            wp_send_json_error( array( 'message' => __( 'Ürün arama isteği geçersiz.', 'oitalabs-bulk-price-manager' ) ), 400 );
        }
        $page     = isset( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;
        $category = isset( $_POST['category'] ) ? sanitize_title( wp_unslash( $_POST['category'] ) ) : 'all';
        $search   = isset( $_POST['search'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['search'] ) ) ) : '';

        // A numeric search is an exact product/variation ID lookup.
        $result = false;
        if ( '' !== $search && 1 === preg_match( '/^\d+$/', $search ) ) {
            $exact_product  = wc_get_product( absint( $search ) );
            $category_id    = $exact_product && $exact_product->is_type( 'variation' ) ? (int) $exact_product->get_parent_id() : ( $exact_product ? (int) $exact_product->get_id() : 0 );
            $category_match = 'all' === $category || ( $category_id && has_term( $category, 'product_cat', $category_id ) );
            $valid_exact    = $exact_product && $category_match && ( $this->is_editable_price_product( $exact_product ) || ( $exact_product->is_type( 'variable' ) && 'publish' === get_post_status( $exact_product->get_id() ) ) );
            if ( $valid_exact ) {
                $result = (object) array(
                    'products'      => array( $exact_product ),
                    'total'         => 1,
                    'max_num_pages' => 1,
                );
                $page = 1;
            }
        }

        if ( false === $result && '' !== $search ) {
            $query_args = array(
                'post_type'           => 'product',
                'post_status'         => 'publish',
                's'                   => $search,
                'posts_per_page'      => self::PAGE_SIZE,
                'paged'               => $page,
                'orderby'             => 'ID',
                'order'               => 'ASC',
                'fields'              => 'ids',
                'ignore_sticky_posts' => true,
                'olbpm_title_only'    => true,
            );

            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Required to limit the admin-only, paginated search to simple and variable products.
            $query_args['tax_query'] = array(
                'relation' => 'AND',
                array(
                    'taxonomy' => 'product_type',
                    'field'    => 'slug',
                    'terms'    => array( 'simple', 'variable' ),
                ),
            );
            if ( 'all' !== $category && '' !== $category ) {
                $query_args['tax_query'][] = array(
                    'taxonomy' => 'product_cat',
                    'field'    => 'slug',
                    'terms'    => sanitize_title( $category ),
                );
            }

            // WP_Query's default search includes descriptions and excerpts. For this
            // admin field the contract is product-name search, so constrain SQL to post_title.
            global $wpdb;
            $title_search_filter = function ( $search_sql, $wp_query ) use ( $search, $wpdb ) {
                if ( ! ( $wp_query instanceof WP_Query ) || true !== $wp_query->get( 'olbpm_title_only' ) ) {
                    return $search_sql;
                }
                if ( '' === $search ) {
                    return '';
                }
                $like = '%' . $wpdb->esc_like( $search ) . '%';
                return $wpdb->prepare( " AND {$wpdb->posts}.post_title LIKE %s ", $like );
            };
            add_filter( 'posts_search', $title_search_filter, 10, 2 );
            try {
                $search_query = new WP_Query( $query_args );
            } finally {
                remove_filter( 'posts_search', $title_search_filter, 10 );
            }

            $matched_products = array();
            foreach ( $search_query->posts as $matched_id ) {
                $matched_product = wc_get_product( $matched_id );
                if ( $matched_product && in_array( $matched_product->get_type(), array( 'simple', 'variable' ), true ) ) {
                    $matched_products[] = $matched_product;
                }
            }
            $result = (object) array(
                'products'      => $matched_products,
                'total'         => (int) $search_query->found_posts,
                'max_num_pages' => max( 1, (int) $search_query->max_num_pages ),
            );
        }

        if ( false === $result ) {
            // Keep the unfiltered catalogue listing on WooCommerce's product query API.
            $args              = $this->query_args( $category, '' );
            $args['page']      = $page;
            $args['paginate']  = true;
            $result            = wc_get_products( $args );
        }

        if ( ! is_object( $result ) || ! isset( $result->products ) ) {
            wp_send_json_error( array( 'message' => __( 'Ürün listesi alınamadı.', 'oitalabs-bulk-price-manager' ) ), 500 );
        }
        $queried_products = isset( $result->products ) ? $result->products : array();
        $products = array();
        foreach ( $queried_products as $product ) {
            foreach ( $this->expand_to_price_targets( $product ) as $target_product ) {
                $products[] = $this->product_row_data( $target_product );
            }
        }
        wp_send_json_success(
            array(
                'products'     => $products,
                'total'        => (int) $result->total,
                'rowCount'     => count( $products ),
                'maxPages'     => max( 1, (int) $result->max_num_pages ),
                'page'         => $page,
                'pageSize'     => self::PAGE_SIZE,
            )
        );
    }

    private function normalize_price( $value ) {
        if ( null === $value || ! is_scalar( $value ) ) {
            return new WP_Error( 'olbpm_price_missing', __( 'Fiyat alanı eksik veya geçersiz.', 'oitalabs-bulk-price-manager' ) );
        }
        $value = trim( (string) wp_unslash( $value ) );
        if ( '' === $value ) {
            return '';
        }

        // Permit common currency symbols and whitespace, but reject letters and other
        // unexpected characters instead of silently converting e.g. "100abc" to 100.
        $value = preg_replace( '/[\s\x{00A0}₺€£¥$]/u', '', $value );
        if ( ! is_string( $value ) || '' === $value || ! preg_match( '/^[0-9.,]+$/', $value ) ) {
            return new WP_Error( 'olbpm_invalid_price', __( 'Fiyat yalnızca rakam ve geçerli ondalık/binlik ayraçları içermelidir.', 'oitalabs-bulk-price-manager' ) );
        }

        $has_comma = false !== strpos( $value, ',' );
        $has_dot   = false !== strpos( $value, '.' );
        if ( $has_comma && $has_dot ) {
            // The last separator is decimal; the other separator may group thousands.
            $last_comma = strrpos( $value, ',' );
            $last_dot   = strrpos( $value, '.' );
            if ( $last_comma > $last_dot ) {
                $integer_part = substr( $value, 0, $last_comma );
                $fraction_part = substr( $value, $last_comma + 1 );
                if ( ! preg_match( '/^\d+(?:\.\d{3})*$/', $integer_part ) || ! preg_match( '/^\d+$/', $fraction_part ) ) {
                    return new WP_Error( 'olbpm_invalid_price', __( 'Fiyatın binlik veya ondalık ayraçları geçerli değil.', 'oitalabs-bulk-price-manager' ) );
                }
                $value = str_replace( '.', '', $integer_part ) . '.' . $fraction_part;
            } else {
                $integer_part = substr( $value, 0, $last_dot );
                $fraction_part = substr( $value, $last_dot + 1 );
                if ( ! preg_match( '/^\d+(?:,\d{3})*$/', $integer_part ) || ! preg_match( '/^\d+$/', $fraction_part ) ) {
                    return new WP_Error( 'olbpm_invalid_price', __( 'Fiyatın binlik veya ondalık ayraçları geçerli değil.', 'oitalabs-bulk-price-manager' ) );
                }
                $value = str_replace( ',', '', $integer_part ) . '.' . $fraction_part;
            }
        } else {
            $separator = $has_comma ? ',' : ( $has_dot ? '.' : '' );
            if ( '' !== $separator ) {
                $parts = explode( $separator, $value );
                if ( count( $parts ) > 2 ) {
                    // Repeated same separators are accepted only as properly grouped thousands.
                    if ( ! preg_match( '/^\d{1,3}(?:' . preg_quote( $separator, '/' ) . '\d{3})+$/', $value ) ) {
                        return new WP_Error( 'olbpm_invalid_price', __( 'Fiyatın binlik veya ondalık ayraçları geçerli değil.', 'oitalabs-bulk-price-manager' ) );
                    }
                    $value = str_replace( $separator, '', $value );
                } else {
                    // A single separator is treated as the decimal separator for Turkish-friendly input,
                    // but incomplete values such as "100," are rejected instead of saved as 100.
                    if ( ! preg_match( '/^(?:\d+[.,]\d+|[.,]\d+)$/', $value ) ) {
                        return new WP_Error( 'olbpm_invalid_price', __( 'Ondalık ayraçtan sonra rakam girin.', 'oitalabs-bulk-price-manager' ) );
                    }
                    $value = str_replace( $separator, '.', $value );
                }
            }
        }

        if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) || (float) $value < 0 ) {
            return new WP_Error( 'olbpm_invalid_price', __( 'Fiyat sıfır veya daha büyük sayısal bir değer olmalıdır.', 'oitalabs-bulk-price-manager' ) );
        }
        return wc_format_decimal( $value, wc_get_price_decimals() );
    }

    private function validate_price_pair( $regular, $sale ) {
        $regular_normalized = $this->normalize_price( $regular );
        if ( is_wp_error( $regular_normalized ) ) {
            return $regular_normalized;
        }
        $sale_normalized = $this->normalize_price( $sale );
        if ( is_wp_error( $sale_normalized ) ) {
            return $sale_normalized;
        }
        if ( '' !== $sale_normalized ) {
            if ( '' === $regular_normalized ) {
                return new WP_Error( 'olbpm_sale_needs_regular', __( 'İndirimli fiyat belirlemek için normal fiyat da girilmelidir.', 'oitalabs-bulk-price-manager' ) );
            }
            if ( (float) $sale_normalized >= (float) $regular_normalized ) {
                return new WP_Error( 'olbpm_sale_not_lower', __( 'İndirimli fiyat, normal fiyattan düşük olmalıdır.', 'oitalabs-bulk-price-manager' ) );
            }
        }
        return array( 'regular_price' => $regular_normalized, 'sale_price' => $sale_normalized );
    }

    public function ajax_save_rows() {
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );
        $this->ajax_guard();
        $raw = isset( $_POST['changes'] ) && is_string( $_POST['changes'] ) ? sanitize_text_field( wp_unslash( $_POST['changes'] ) ) : '';
        if ( ! is_string( $raw ) ) {
            wp_send_json_error( array( 'message' => __( 'Gönderilen fiyat değişiklikleri geçersiz biçimde.', 'oitalabs-bulk-price-manager' ) ), 400 );
        }
        $changes = json_decode( $raw, true );
        if ( ! is_array( $changes ) || empty( $changes ) ) {
            wp_send_json_error( array( 'message' => __( 'Kaydedilecek değişiklik bulunamadı.', 'oitalabs-bulk-price-manager' ) ), 400 );
        }
        if ( count( $changes ) > self::PAGE_SIZE ) {
            wp_send_json_error( array( 'message' => __( 'Bir istekte en fazla 100 fiyat satırı kaydedilebilir.', 'oitalabs-bulk-price-manager' ) ), 400 );
        }
        $results = array();
        foreach ( $changes as $change ) {
            if ( ! is_array( $change ) ) {
                $results[] = array( 'id' => 0, 'success' => false, 'message' => __( 'Ürün değişikliği biçimi geçersiz.', 'oitalabs-bulk-price-manager' ) );
                continue;
            }
            $id = isset( $change['id'] ) ? absint( $change['id'] ) : 0;
            if ( ! $id ) {
                continue;
            }
            $product = wc_get_product( $id );
            if ( ! $this->is_editable_price_product( $product ) ) {
                $results[] = array( 'id' => $id, 'success' => false, 'message' => __( 'Ürün veya varyasyon bulunamadı, yayınlanmıyor ya da düzenlenebilir bir fiyat hedefi değil.', 'oitalabs-bulk-price-manager' ) );
                continue;
            }
            if ( ! array_key_exists( 'regular_price', $change ) || ! array_key_exists( 'sale_price', $change ) ) {
                $results[] = array( 'id' => $id, 'success' => false, 'message' => __( 'Normal ve indirimli fiyat alanları birlikte gönderilmelidir.', 'oitalabs-bulk-price-manager' ) );
                continue;
            }
            $pair = $this->validate_price_pair( $change['regular_price'], $change['sale_price'] );
            if ( is_wp_error( $pair ) ) {
                $results[] = array( 'id' => $id, 'success' => false, 'message' => $pair->get_error_message() );
                continue;
            }
            try {
                $product->set_regular_price( $pair['regular_price'] );
                $product->set_sale_price( $pair['sale_price'] );
                $product->save();
                $this->clear_price_target_transients( $product );
                $results[] = array( 'id' => $id, 'success' => true, 'regular_price' => (string) $product->get_regular_price(), 'sale_price' => (string) $product->get_sale_price() );
            } catch ( Throwable $e ) {
                $results[] = array( 'id' => $id, 'success' => false, 'message' => __( 'WooCommerce ürünü kaydedemedi. Tekrar deneyin.', 'oitalabs-bulk-price-manager' ) );
            }
        }
        wp_send_json_success( array( 'results' => $results ) );
    }

    private function validate_operation( $operation, $rate ) {
        $allowed = array( 'discount', 'additional_discount', 'increase_regular', 'decrease_regular', 'clear_sale' );
        if ( ! in_array( $operation, $allowed, true ) ) {
            return new WP_Error( 'olbpm_invalid_operation', __( 'Geçersiz fiyat işlemi.', 'oitalabs-bulk-price-manager' ) );
        }
        if ( 'clear_sale' === $operation ) {
            return array( 'operation' => $operation, 'rate' => 0.0 );
        }
        if ( ! is_numeric( $rate ) ) {
            return new WP_Error( 'olbpm_rate_required', __( 'Lütfen geçerli bir oran girin. Oran varsayılan olarak boş bırakılır.', 'oitalabs-bulk-price-manager' ) );
        }
        $rate = (float) $rate;
        if ( $rate <= 0 ) {
            return new WP_Error( 'olbpm_rate_positive', __( 'Oran sıfırdan büyük olmalıdır.', 'oitalabs-bulk-price-manager' ) );
        }
        if ( in_array( $operation, array( 'discount', 'additional_discount' ), true ) && $rate >= 100 ) {
            return new WP_Error( 'olbpm_discount_limit', __( 'İndirim oranı 100’den küçük olmalıdır.', 'oitalabs-bulk-price-manager' ) );
        }
        if ( 'decrease_regular' === $operation && $rate >= 100 ) {
            return new WP_Error( 'olbpm_decrease_limit', __( 'Normal fiyatı düşürme oranı 100’den küçük olmalıdır.', 'oitalabs-bulk-price-manager' ) );
        }
        if ( $rate > 1000 ) {
            return new WP_Error( 'olbpm_rate_limit', __( 'Oran en fazla 1000 olabilir.', 'oitalabs-bulk-price-manager' ) );
        }
        return array( 'operation' => $operation, 'rate' => $rate );
    }

    private function rounding_decimals( $settings ) {
        return 'whole' === $settings['rounding'] ? 0 : (int) wc_get_price_decimals();
    }

    private function round_price( $price, $settings ) {
        $decimals = $this->rounding_decimals( $settings );
        $rounded  = round( (float) $price, $decimals );
        return wc_format_decimal( $rounded, $decimals );
    }

    private function calculate_target_prices( $product, $operation, $rate, $settings ) {
        $regular_raw = (string) $product->get_regular_price();
        $sale_raw    = (string) $product->get_sale_price();
        $regular     = '' === $regular_raw ? null : (float) $regular_raw;
        $sale        = '' === $sale_raw ? null : (float) $sale_raw;
        $target_regular = $regular_raw;
        $target_sale    = $sale_raw;

        if ( 'clear_sale' === $operation ) {
            $target_sale = '';
        } elseif ( 'discount' === $operation ) {
            if ( null === $regular || $regular <= 0 ) {
                return new WP_Error( 'olbpm_missing_regular', __( 'Normal fiyatı boş veya sıfır olduğu için indirim hesaplanamadı.', 'oitalabs-bulk-price-manager' ) );
            }
            $base = ( 'sale' === $settings['discount_base'] && null !== $sale ) ? $sale : $regular;
            $target_sale = $this->round_price( $base * ( 1 - ( $rate / 100 ) ), $settings );
            if ( (float) $target_sale >= $regular ) {
                return new WP_Error( 'olbpm_rounded_sale_not_lower', __( 'Yuvarlama sonrasında indirimli fiyat normal fiyattan düşük kalmıyor. Yuvarlama ayarını veya oranı değiştirin.', 'oitalabs-bulk-price-manager' ) );
            }
        } elseif ( 'additional_discount' === $operation ) {
            if ( null === $regular || $regular <= 0 ) {
                return new WP_Error( 'olbpm_missing_regular', __( 'Normal fiyatı boş veya sıfır olduğu için ek indirim hesaplanamadı.', 'oitalabs-bulk-price-manager' ) );
            }
            // For this operation only, always use the current sale price when it exists;
            // otherwise create a sale price from regular price. Do not change regular price.
            $base = null !== $sale ? $sale : $regular;
            $target_sale = $this->round_price( $base * ( 1 - ( $rate / 100 ) ), $settings );
            if ( (float) $target_sale >= $regular ) {
                return new WP_Error( 'olbpm_additional_sale_not_lower', __( 'Ek indirim sonrasında indirimli fiyat normal fiyattan düşük kalmıyor. Fiyatı veya indirim oranını kontrol edin.', 'oitalabs-bulk-price-manager' ) );
            }
        } elseif ( 'increase_regular' === $operation || 'decrease_regular' === $operation ) {
            if ( null === $regular ) {
                return new WP_Error( 'olbpm_missing_regular', __( 'Normal fiyat boş olduğu için bu işlem uygulanamadı.', 'oitalabs-bulk-price-manager' ) );
            }
            $factor = 'increase_regular' === $operation ? ( 1 + ( $rate / 100 ) ) : ( 1 - ( $rate / 100 ) );
            $target_regular = $this->round_price( $regular * $factor, $settings );
            if ( null !== $sale ) {
                $target_sale = $this->round_price( $sale * $factor, $settings );
                if ( (float) $target_sale >= (float) $target_regular ) {
                    return new WP_Error( 'olbpm_sale_relationship', __( 'Yuvarlama nedeniyle indirimli fiyat normal fiyata eşit veya daha yüksek oluyor. Bu ürün atlandı.', 'oitalabs-bulk-price-manager' ) );
                }
            }
        }

        if ( '' !== $target_sale && ( '' === $target_regular || (float) $target_sale >= (float) $target_regular ) ) {
            return new WP_Error( 'olbpm_invalid_target', __( 'Hesaplanan indirimli fiyat normal fiyattan düşük olmalıdır.', 'oitalabs-bulk-price-manager' ) );
        }
        return array(
            'regular_price' => (string) $target_regular,
            'sale_price'    => (string) $target_sale,
        );
    }

    private function parse_bulk_request() {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Called only by AJAX handlers after check_ajax_referer() and capability checks.
        foreach ( array( 'scope', 'category', 'operation', 'rate', 'selected_ids' ) as $field ) {
            if ( isset( $_POST[ $field ] ) && ! is_scalar( $_POST[ $field ] ) ) {
                return new WP_Error( 'olbpm_invalid_request', __( 'Toplu işlem isteğinde geçersiz alan bulundu.', 'oitalabs-bulk-price-manager' ) );
            }
        }
        $scope     = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : 'all';
        $category  = isset( $_POST['category'] ) ? sanitize_title( wp_unslash( $_POST['category'] ) ) : '';
        $operation = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : 'discount';
        $raw_rate  = isset( $_POST['rate'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['rate'] ) ) ) : '';
        $rate      = ( '' === $raw_rate ) ? null : $raw_rate;
        if ( ! in_array( $scope, array( 'all', 'category', 'selected' ), true ) ) {
            return new WP_Error( 'olbpm_invalid_scope', __( 'Geçersiz işlem kapsamı.', 'oitalabs-bulk-price-manager' ) );
        }
        if ( 'category' === $scope ) {
            $term = get_term_by( 'slug', $category, 'product_cat' );
            if ( ! $term || is_wp_error( $term ) ) {
                return new WP_Error( 'olbpm_category_required', __( 'Lütfen geçerli bir ürün kategorisi seçin.', 'oitalabs-bulk-price-manager' ) );
            }
        }
        $operation_data = $this->validate_operation( $operation, $rate );
        if ( is_wp_error( $operation_data ) ) {
            return $operation_data;
        }
        $selected_ids = array();
        if ( 'selected' === $scope ) {
            $raw_ids = isset( $_POST['selected_ids'] ) && is_string( $_POST['selected_ids'] ) ? sanitize_text_field( wp_unslash( $_POST['selected_ids'] ) ) : '[]';
            $parsed_ids = json_decode( $raw_ids, true );
            if ( ! is_array( $parsed_ids ) ) {
                return new WP_Error( 'olbpm_selected_required', __( 'Seçili ürünler okunamadı.', 'oitalabs-bulk-price-manager' ) );
            }
            $submitted_ids = array_values( array_unique( array_filter( array_map( 'absint', $parsed_ids ) ) ) );
            if ( empty( $submitted_ids ) ) {
                return new WP_Error( 'olbpm_nothing_selected', __( 'Toplu işlem için önce ürün listesinden fiyat satırı seçin.', 'oitalabs-bulk-price-manager' ) );
            }
            if ( count( $submitted_ids ) > ( self::PAGE_SIZE * 10 ) ) {
                return new WP_Error( 'olbpm_too_many_selected', __( 'Seçili işlem en fazla 1000 fiyat satırını kapsayabilir. Daha büyük işlemleri kategori veya tüm katalog kapsamıyla uygulayın.', 'oitalabs-bulk-price-manager' ) );
            }
            // Never place non-editable IDs in a selected job. This keeps its total and progress
            // aligned with the individual published price rows that can actually be processed.
            foreach ( $submitted_ids as $submitted_id ) {
                if ( $this->is_editable_price_product( wc_get_product( $submitted_id ) ) ) {
                    $selected_ids[] = $submitted_id;
                }
            }
            if ( empty( $selected_ids ) ) {
                return new WP_Error( 'olbpm_nothing_selected', __( 'Seçilen fiyat satırları artık düzenlenebilir değil. Listeyi yenileyip yeniden seçin.', 'oitalabs-bulk-price-manager' ) );
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        return array(
            'scope'        => $scope,
            'category'     => $category,
            'operation'    => $operation_data['operation'],
            'rate'         => $operation_data['rate'],
            'selected_ids' => $selected_ids,
        );
    }

    private function bulk_query_args( $category = '' ) {
        $settings = $this->settings();
        $args = array(
            'status'  => array( 'publish' ),
            'type'    => array( 'simple', 'variable' ),
            'limit'   => (int) $settings['batch_size'],
            'page'    => 1,
            'orderby' => 'ID',
            'order'   => 'ASC',
            'return'  => 'objects',
        );
        if ( '' !== $category ) {
            $args['category'] = array( sanitize_title( $category ) );
        }
        return $args;
    }

    private function count_for_scope( $scope, $category = '', $selected_ids = array() ) {
        if ( 'selected' === $scope ) {
            $valid_ids = array();
            foreach ( $selected_ids as $id ) {
                $product = wc_get_product( $id );
                if ( $this->is_editable_price_product( $product ) ) {
                    $valid_ids[] = (int) $id;
                }
            }
            return count( array_unique( $valid_ids ) );
        }

        // Count editable price rows (simple products plus each published variation), not just parent products.
        $args              = $this->bulk_query_args( 'category' === $scope ? $category : '' );
        $args['limit']     = 100;
        $args['page']      = 1;
        $args['paginate']  = true;
        $args['return']    = 'objects';
        $first_page        = wc_get_products( $args );
        if ( ! is_object( $first_page ) || empty( $first_page->products ) ) {
            return 0;
        }

        $total = 0;
        $pages = max( 1, (int) $first_page->max_num_pages );
        for ( $page = 1; $page <= $pages; $page++ ) {
            $page_result = $page === 1 ? $first_page : wc_get_products( array_merge( $args, array( 'page' => $page ) ) );
            if ( ! is_object( $page_result ) || empty( $page_result->products ) ) {
                continue;
            }
            foreach ( $page_result->products as $parent_product ) {
                if ( ! $parent_product instanceof WC_Product || 'publish' !== get_post_status( $parent_product->get_id() ) ) {
                    continue;
                }
                if ( $parent_product->is_type( 'simple' ) ) {
                    $total++;
                } elseif ( $parent_product->is_type( 'variable' ) ) {
                    $total += count( $this->get_published_variation_ids( $parent_product->get_id() ) );
                }
            }
        }
        return $total;
    }

    private function preview_samples( $scope, $category, $selected_ids ) {
        $targets = array();
        if ( 'selected' === $scope ) {
            foreach ( array_slice( $selected_ids, 0, 6 ) as $id ) {
                $product = wc_get_product( $id );
                if ( $this->is_editable_price_product( $product ) ) {
                    $targets[] = $product;
                }
                if ( count( $targets ) >= 3 ) {
                    break;
                }
            }
            return $targets;
        }

        $args           = $this->bulk_query_args( 'category' === $scope ? $category : '' );
        $args['limit']  = 10;
        $args['page']   = 1;
        $args['return'] = 'objects';
        foreach ( wc_get_products( $args ) as $parent_product ) {
            if ( $parent_product instanceof WC_Product && $parent_product->is_type( 'variable' ) ) {
                $candidate_ids = $this->get_published_variation_ids( $parent_product->get_id() );
                foreach ( array_slice( $candidate_ids, 0, 3 - count( $targets ) ) as $candidate_id ) {
                    $candidate = wc_get_product( $candidate_id );
                    if ( $this->is_editable_price_product( $candidate ) ) {
                        $targets[] = $candidate;
                    }
                }
            } else {
                foreach ( $this->expand_to_price_targets( $parent_product ) as $target_product ) {
                    $targets[] = $target_product;
                }
            }
            if ( count( $targets ) >= 3 ) {
                break;
            }
        }
        return $targets;
    }

    public function ajax_preview_bulk() {
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );
        $this->ajax_guard();
        $request = $this->parse_bulk_request();
        if ( is_wp_error( $request ) ) {
            wp_send_json_error( array( 'message' => $request->get_error_message() ), 400 );
        }
        $total = $this->count_for_scope( $request['scope'], $request['category'], $request['selected_ids'] );
        if ( $total < 1 ) {
            wp_send_json_error( array( 'message' => __( 'Bu kapsamda işlenecek yayınlanmış ürün veya varyasyon bulunamadı.', 'oitalabs-bulk-price-manager' ) ), 400 );
        }
        $settings = $this->settings();
        $samples  = array();
        foreach ( $this->preview_samples( $request['scope'], $request['category'], $request['selected_ids'] ) as $product ) {
            $target = $this->calculate_target_prices( $product, $request['operation'], $request['rate'], $settings );
            $samples[] = array(
                'id'             => $product->get_id(),
                'name'           => $this->get_price_target_name( $product ),
                'old_regular'    => (string) $product->get_regular_price(),
                'old_sale'       => (string) $product->get_sale_price(),
                'new_regular'    => is_wp_error( $target ) ? '' : $target['regular_price'],
                'new_sale'       => is_wp_error( $target ) ? '' : $target['sale_price'],
                'error'          => is_wp_error( $target ) ? $target->get_error_message() : '',
            );
        }
        wp_send_json_success(
            array(
                'total'     => $total,
                'samples'   => $samples,
                'batchSize' => (int) $settings['batch_size'],
                'scope'     => $request['scope'],
                'category'  => $request['category'],
                'operation' => $request['operation'],
                'rate'      => $request['rate'],
            )
        );
    }

    private function current_user_job_key() {
        return self::OPTION_JOB_PREFIX . get_current_user_id();
    }

    /**
     * Acquire an atomic per-user lock for bulk-job state mutations.
     * The shutdown callback releases it for normal responses, errors, or PHP fatals.
     */
    private function acquire_job_lock() {
        $key = 'olbpm_job_lock_' . get_current_user_id();
        $token = wp_generate_uuid4();
        $lock = array( 'token' => $token, 'created_at' => time() );

        if ( ! add_option( $key, $lock, '', false ) ) {
            $existing = get_option( $key, array() );
            if ( ! is_array( $existing ) || empty( $existing['created_at'] ) || ( time() - (int) $existing['created_at'] ) <= 300 ) {
                return false;
            }
            delete_option( $key );
            if ( ! add_option( $key, $lock, '', false ) ) {
                return false;
            }
        }

        register_shutdown_function(
            function () use ( $key, $token ) {
                $stored = get_option( $key, array() );
                if ( is_array( $stored ) && isset( $stored['token'] ) && hash_equals( (string) $token, (string) $stored['token'] ) ) {
                    delete_option( $key );
                }
            }
        );
        return true;
    }

    private function get_user_job() {
        $job = get_option( $this->current_user_job_key(), array() );
        return is_array( $job ) ? $job : array();
    }

    private function save_user_job( $job ) {
        $job['updated_at'] = time();
        update_option( $this->current_user_job_key(), $job, false );
    }

    private function public_job_state( $job ) {
        if ( empty( $job ) ) {
            return array( 'exists' => false );
        }
        return array(
            'exists'      => true,
            'id'          => isset( $job['id'] ) ? $job['id'] : '',
            'status'      => isset( $job['status'] ) ? $job['status'] : 'paused',
            'total'       => isset( $job['total'] ) ? (int) $job['total'] : 0,
            'processed'   => isset( $job['processed'] ) ? (int) $job['processed'] : 0,
            'succeeded'   => isset( $job['succeeded'] ) ? (int) $job['succeeded'] : 0,
            'errorsCount' => isset( $job['errors'] ) && is_array( $job['errors'] ) ? count( $job['errors'] ) : 0,
            'errors'      => isset( $job['errors'] ) && is_array( $job['errors'] ) ? array_slice( $job['errors'], -30 ) : array(),
            'operation'   => isset( $job['operation'] ) ? $job['operation'] : '',
            'scope'       => isset( $job['scope'] ) ? $job['scope'] : '',
            'rate'        => isset( $job['rate'] ) ? $job['rate'] : null,
            'batchSize'   => isset( $job['batch_size'] ) ? (int) $job['batch_size'] : 25,
        );
    }

    public function ajax_get_job() {
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );
        $this->ajax_guard();
        $job = $this->get_user_job();
        // A successful completed job is only a transient progress display. Clear it
        // when the page is reopened; keep completed jobs with errors available for retry.
        if ( ! empty( $job ) && isset( $job['status'] ) && 'complete' === $job['status'] && empty( $job['errors'] ) ) {
            delete_option( $this->current_user_job_key() );
            $job = array();
        } elseif ( ! empty( $job ) && isset( $job['updated_at'] ) && ( time() - (int) $job['updated_at'] ) > DAY_IN_SECONDS ) {
            delete_option( $this->current_user_job_key() );
            $job = array();
        }
        wp_send_json_success( array( 'job' => $this->public_job_state( $job ) ) );
    }

    public function ajax_start_bulk() {
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );
        $this->ajax_guard();
        $current_job = $this->get_user_job();
        if ( ! empty( $current_job ) && isset( $current_job['status'] ) && 'running' === $current_job['status'] ) {
            wp_send_json_error( array( 'message' => __( 'Bu kullanıcı için bir toplu işlem zaten devam ediyor. Önce onu devam ettirin veya tamamlayın.', 'oitalabs-bulk-price-manager' ) ), 409 );
        }
        $request = $this->parse_bulk_request();
        if ( is_wp_error( $request ) ) {
            wp_send_json_error( array( 'message' => $request->get_error_message() ), 400 );
        }
        $total = $this->count_for_scope( $request['scope'], $request['category'], $request['selected_ids'] );
        if ( $total < 1 ) {
            wp_send_json_error( array( 'message' => __( 'Bu kapsamda işlenecek ürün veya varyasyon bulunamadı.', 'oitalabs-bulk-price-manager' ) ), 400 );
        }
        if ( ! $this->acquire_job_lock() ) {
            wp_send_json_error( array( 'message' => __( 'Başka bir toplu işlem isteği çalışıyor. Birkaç saniye sonra tekrar deneyin.', 'oitalabs-bulk-price-manager' ) ), 409 );
        }
        $current_job = $this->get_user_job();
        if ( ! empty( $current_job ) && isset( $current_job['status'] ) && 'running' === $current_job['status'] ) {
            wp_send_json_error( array( 'message' => __( 'Bu kullanıcı için bir toplu işlem zaten devam ediyor. Önce onu devam ettirin veya tamamlayın.', 'oitalabs-bulk-price-manager' ) ), 409 );
        }
        $settings = $this->settings();
        $parent_pages = 1;
        if ( 'selected' !== $request['scope'] ) {
            $parent_args               = $this->bulk_query_args( 'category' === $request['scope'] ? $request['category'] : '' );
            $parent_args['paginate']   = true;
            $parent_args['limit']      = (int) $settings['batch_size'];
            $parent_result             = wc_get_products( $parent_args );
            if ( is_object( $parent_result ) && isset( $parent_result->max_num_pages ) ) {
                $parent_pages = max( 1, (int) $parent_result->max_num_pages );
            }
        }
        $job = array(
            'id'            => wp_generate_uuid4(),
            'user_id'       => get_current_user_id(),
            'status'        => 'running',
            'scope'         => $request['scope'],
            'category'      => $request['category'],
            'selected_ids'  => $request['selected_ids'],
            'retry_targets' => array(),
            'selected_pos'  => 0,
            'page'          => 1,
            'parent_pages'  => $parent_pages,
            'operation'     => $request['operation'],
            'rate'          => $request['rate'],
            'batch_size'    => (int) $settings['batch_size'],
            'total'         => $total,
            'processed'     => 0,
            'succeeded'     => 0,
            'errors'        => array(),
            'current_batch' => array(),
            'parent_page_target_ids' => array(),
            'batch_index'   => 0,
            'created_at'    => time(),
            'updated_at'    => time(),
        );
        $this->save_user_job( $job );
        wp_send_json_success( array( 'job' => $this->public_job_state( $job ) ) );
    }

    private function build_current_batch( &$job ) {
        $batch_size = max( 1, (int) $job['batch_size'] );

        if ( 'selected' === $job['scope'] ) {
            $ids = array_slice( $job['selected_ids'], (int) $job['selected_pos'], $batch_size );
        } else {
            // Cache only IDs for the current parent-product page. Each request calculates and
            // saves at most batch_size individual price rows, even for large variation families.
            if ( empty( $job['parent_page_target_ids'] ) ) {
                $args          = $this->bulk_query_args( 'category' === $job['scope'] ? $job['category'] : '' );
                $args['limit'] = $batch_size;
                $args['page']  = (int) $job['page'];
                $args['return'] = 'objects';
                $parents       = wc_get_products( $args );
                $target_ids    = array();
                foreach ( $parents as $parent_product ) {
                    if ( ! $parent_product instanceof WC_Product || 'publish' !== get_post_status( $parent_product->get_id() ) ) {
                        continue;
                    }
                    if ( $parent_product->is_type( 'simple' ) ) {
                        $target_ids[] = (int) $parent_product->get_id();
                    } elseif ( $parent_product->is_type( 'variable' ) ) {
                        $target_ids = array_merge( $target_ids, $this->get_published_variation_ids( $parent_product->get_id() ) );
                    }
                }
                $job['parent_page_target_ids'] = array_values( array_unique( $target_ids ) );
            }

            $ids = array_splice( $job['parent_page_target_ids'], 0, $batch_size );
        }

        $settings = $this->settings();
        $batch    = array();
        foreach ( $ids as $id ) {
            $id      = absint( $id );
            $product = $id ? wc_get_product( $id ) : false;
            if ( ! $this->is_editable_price_product( $product ) ) {
                $batch[] = array(
                    'id'            => $id,
                    // translators: %d is the product or variation ID of a price row.
                    'name'          => sprintf( __( 'Fiyat satırı #%d', 'oitalabs-bulk-price-manager' ), $id ),
                    'regular_price' => '',
                    'sale_price'    => '',
                    'error'         => __( 'Ürün veya varyasyon işlem sırasında silinmiş, yayından kaldırılmış ya da düzenlenebilir olmaktan çıkmış.', 'oitalabs-bulk-price-manager' ),
                );
                continue;
            }

            $target = $this->calculate_target_prices( $product, $job['operation'], $job['rate'], $settings );
            if ( isset( $job['retry_targets'][ $id ] ) && is_array( $job['retry_targets'][ $id ] ) ) {
                $saved_target = $job['retry_targets'][ $id ];
                if ( array_key_exists( 'regular_price', $saved_target ) && array_key_exists( 'sale_price', $saved_target ) ) {
                    $target = array(
                        'regular_price' => (string) $saved_target['regular_price'],
                        'sale_price'    => (string) $saved_target['sale_price'],
                    );
                }
            }
            $batch[] = array(
                'id'            => $id,
                'name'          => $this->get_price_target_name( $product ),
                'regular_price' => is_wp_error( $target ) ? '' : $target['regular_price'],
                'sale_price'    => is_wp_error( $target ) ? '' : $target['sale_price'],
                'error'         => is_wp_error( $target ) ? $target->get_error_message() : '',
            );
        }
        return $batch;
    }

    public function ajax_bulk_step() {
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );
        $this->ajax_guard();
        $job = $this->get_user_job();
        $job_id = isset( $_POST['job_id'] ) && is_scalar( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
        if ( empty( $job ) || empty( $job['id'] ) || ! hash_equals( (string) $job['id'], (string) $job_id ) || (int) $job['user_id'] !== get_current_user_id() ) {
            wp_send_json_error( array( 'message' => __( 'Devam ettirilecek işlem bulunamadı veya işlem kimliği geçersiz.', 'oitalabs-bulk-price-manager' ) ), 404 );
        }
        if ( 'complete' === $job['status'] ) {
            wp_send_json_success( array( 'job' => $this->public_job_state( $job ), 'finished' => true ) );
        }
        if ( ! $this->acquire_job_lock() ) {
            wp_send_json_error( array( 'message' => __( 'Bu toplu işlem için başka bir istek hâlen çalışıyor. Birkaç saniye sonra tekrar deneyin.', 'oitalabs-bulk-price-manager' ) ), 409 );
        }
        $job = $this->get_user_job();
        $job_id = isset( $_POST['job_id'] ) && is_scalar( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
        if ( empty( $job ) || empty( $job['id'] ) || ! hash_equals( (string) $job['id'], (string) $job_id ) || (int) $job['user_id'] !== get_current_user_id() ) {
            wp_send_json_error( array( 'message' => __( 'Devam ettirilecek işlem bulunamadı veya işlem kimliği geçersiz.', 'oitalabs-bulk-price-manager' ) ), 404 );
        }
        if ( 'complete' === $job['status'] ) {
            wp_send_json_success( array( 'job' => $this->public_job_state( $job ), 'finished' => true ) );
        }
        $job['status'] = 'running';
        if ( empty( $job['current_batch'] ) ) {
            $job['current_batch'] = $this->build_current_batch( $job );
            $job['batch_index'] = 0;
            if ( empty( $job['current_batch'] ) ) {
                if ( 'selected' !== $job['scope'] && ! empty( $job['parent_page_target_ids'] ) ) {
                    $job['status'] = 'running';
                    $this->save_user_job( $job );
                    wp_send_json_success( array( 'job' => $this->public_job_state( $job ), 'finished' => false ) );
                }
                if ( 'selected' !== $job['scope'] && (int) $job['page'] < (int) ( isset( $job['parent_pages'] ) ? $job['parent_pages'] : 1 ) ) {
                    $job['page']++;
                    $job['status'] = 'running';
                    $this->save_user_job( $job );
                    wp_send_json_success( array( 'job' => $this->public_job_state( $job ), 'finished' => false ) );
                }
                $job['status'] = 'complete';
                $this->save_user_job( $job );
                wp_send_json_success( array( 'job' => $this->public_job_state( $job ), 'finished' => true ) );
            }
            // Persist calculated targets before saving products. If a request times out mid-batch,
            // repeating an item writes the same target values rather than applying a discount twice.
            $this->save_user_job( $job );
        }

        $start_index = (int) $job['batch_index'];
        $batch_count = count( $job['current_batch'] );
        $end_index = min( $batch_count, $start_index + max( 1, (int) $job['batch_size'] ) );
        for ( $i = $start_index; $i < $end_index; $i++ ) {
            $item = $job['current_batch'][ $i ];
            $id = (int) $item['id'];
            $product = wc_get_product( $id );
            $error_message = '';

            if ( ! empty( $item['error'] ) ) {
                $error_message = (string) $item['error'];
            } elseif ( ! $this->is_editable_price_product( $product ) ) {
                $error_message = __( 'Ürün veya varyasyon işlem sırasında silinmiş, yayından kaldırılmış ya da düzenlenebilir olmaktan çıkmış.', 'oitalabs-bulk-price-manager' );
            } else {
                try {
                    $product->set_regular_price( $item['regular_price'] );
                    $product->set_sale_price( $item['sale_price'] );
                    $product->save();
                    $this->clear_price_target_transients( $product );
                } catch ( Throwable $e ) {
                    $error_message = __( 'WooCommerce bu fiyat satırını kaydedemedi. Başarısız satırlar listesinden yeniden deneyebilirsiniz.', 'oitalabs-bulk-price-manager' );
                }
            }

            $job['processed']++;
            if ( '' === $error_message ) {
                $job['succeeded']++;
            } else {
                $error_item = array( 'id' => $id, 'name' => (string) $item['name'], 'message' => $error_message );
                if ( empty( $item['error'] ) && array_key_exists( 'regular_price', $item ) && array_key_exists( 'sale_price', $item ) ) {
                    // Keep the exact target to make retries idempotent if a save partly succeeded before throwing.
                    $error_item['retry_target'] = array(
                        'regular_price' => (string) $item['regular_price'],
                        'sale_price'    => (string) $item['sale_price'],
                    );
                }
                $job['errors'][] = $error_item;
            }
            // Checkpoint after each product so a long-running batch can be resumed safely.
            $job['batch_index'] = $i + 1;
            $this->save_user_job( $job );
        }

        if ( (int) $job['batch_index'] < $batch_count ) {
            $job['status'] = 'running';
            $this->save_user_job( $job );
            wp_send_json_success( array( 'job' => $this->public_job_state( $job ), 'finished' => false ) );
        }

        if ( 'selected' === $job['scope'] ) {
            $job['selected_pos'] += count( array_slice( $job['selected_ids'], (int) $job['selected_pos'], (int) $job['batch_size'] ) );
        } elseif ( ! empty( $job['parent_page_target_ids'] ) ) {
            $job['current_batch'] = array();
            $job['batch_index']   = 0;
            $job['status']        = 'running';
            $this->save_user_job( $job );
            wp_send_json_success( array( 'job' => $this->public_job_state( $job ), 'finished' => false ) );
        } else {
            $job['page']++;
        }
        $job['current_batch'] = array();
        $job['batch_index'] = 0;
        if ( (int) $job['processed'] >= (int) $job['total'] || ( 'selected' === $job['scope'] && (int) $job['selected_pos'] >= count( $job['selected_ids'] ) ) ) {
            $job['status'] = 'complete';
        } else {
            $job['status'] = 'running';
        }
        $this->save_user_job( $job );
        wp_send_json_success( array( 'job' => $this->public_job_state( $job ), 'finished' => ( 'complete' === $job['status'] ) ) );
    }

    public function ajax_retry_failed() {
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );
        $this->ajax_guard();
        if ( ! $this->acquire_job_lock() ) {
            wp_send_json_error( array( 'message' => __( 'Başka bir toplu işlem isteği çalışıyor. Birkaç saniye sonra tekrar deneyin.', 'oitalabs-bulk-price-manager' ) ), 409 );
        }
        $old_job = $this->get_user_job();
        $job_id = isset( $_POST['job_id'] ) && is_scalar( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
        if ( empty( $old_job ) || empty( $old_job['id'] ) || ! hash_equals( (string) $old_job['id'], (string) $job_id ) || empty( $old_job['errors'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Yeniden denenecek başarısız fiyat satırı bulunamadı.', 'oitalabs-bulk-price-manager' ) ), 400 );
        }
        if ( ! isset( $old_job['status'] ) || 'complete' !== $old_job['status'] ) {
            wp_send_json_error( array( 'message' => __( 'Başarısız fiyat satırları yalnızca toplu işlem tamamlandıktan sonra yeniden denenebilir.', 'oitalabs-bulk-price-manager' ) ), 409 );
        }
        $failed_ids = array_values( array_unique( array_filter( array_map( 'absint', wp_list_pluck( $old_job['errors'], 'id' ) ) ) ) );
        if ( empty( $failed_ids ) ) {
            wp_send_json_error( array( 'message' => __( 'Geçerli başarısız ürün kimliği bulunamadı.', 'oitalabs-bulk-price-manager' ) ), 400 );
        }
        $retry_targets = array();
        foreach ( $old_job['errors'] as $error ) {
            if ( isset( $error['id'], $error['retry_target'] ) && is_array( $error['retry_target'] ) ) {
                $retry_targets[ absint( $error['id'] ) ] = $error['retry_target'];
            }
        }
        $job = array(
            'id'            => wp_generate_uuid4(),
            'user_id'       => get_current_user_id(),
            'status'        => 'running',
            'scope'         => 'selected',
            'category'      => '',
            'selected_ids'  => $failed_ids,
            'selected_pos'  => 0,
            'page'          => 1,
            'operation'     => isset( $old_job['operation'] ) ? $old_job['operation'] : 'clear_sale',
            'rate'          => isset( $old_job['rate'] ) ? $old_job['rate'] : 0,
            'retry_targets' => $retry_targets,
            'batch_size'    => in_array( isset( $old_job['batch_size'] ) ? (int) $old_job['batch_size'] : 25, array( 25, 50, 100 ), true ) ? (int) $old_job['batch_size'] : 25,
            'total'         => count( $failed_ids ),
            'processed'     => 0,
            'succeeded'     => 0,
            'errors'        => array(),
            'current_batch' => array(),
            'parent_page_target_ids' => array(),
            'batch_index'   => 0,
            'created_at'    => time(),
            'updated_at'    => time(),
        );
        $this->save_user_job( $job );
        wp_send_json_success( array( 'job' => $this->public_job_state( $job ) ) );
    }
}

register_activation_hook( __FILE__, array( 'OitaLabs_Bulk_Price_Manager', 'activate' ) );
OitaLabs_Bulk_Price_Manager::instance();
