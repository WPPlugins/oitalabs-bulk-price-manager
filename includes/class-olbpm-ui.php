<?php
/**
 * oitalabs arayüz kiti (oui) — PHP yardımcısı · kit 1.0.0
 *
 * Bu dosya her eklentiye kopyalanır ve sınıf adı eklenti önekiyle değiştirilir
 * (OLBPM_UI → ör. OLBPM_UI), böylece iki oitalabs eklentisi birlikte çalışırken çakışmaz.
 * Üst şerit, sekmeler, ikonlar, yardım ipucu, tema ve alt bilgi buradan gelir.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class OLBPM_UI {
    const KIT = '1.0.0';

    /** @var array */
    private static $args = array();

    /**
     * @param array $args {
     *   name: string        Eklentinin görünen adı.
     *   version: string     Eklenti sürümü (alt bilgide gösterilir).
     *   file: string        Ana eklenti dosyası (__FILE__).
     *   handle: string      Varlık öneki (ör. 'olbpm').
     *   is_screen: callable Eklentinin kendi ekranı mı? (bool döner)
     *   tag: string         İsteğe bağlı rozet ('pro' gibi).
     *   docs_url: string    İsteğe bağlı belgeler bağlantısı.
     *   js_icons: string[]  JS'in kullanacağı ikon adları.
     * }
     */
    public static function init( array $args ) {
        self::$args = wp_parse_args(
            $args,
            array(
                'name'      => '',
                'version'   => '',
                'file'      => '',
                'handle'    => 'olbpm',
                'is_screen' => '__return_false',
                'tag'       => '',
                'docs_url'  => '',
                'js_icons'  => array(),
            )
        );
        add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
        add_action( 'in_admin_header', array( __CLASS__, 'theme_bootstrap' ), 0 );
        add_filter( 'admin_footer_text', array( __CLASS__, 'footer_left' ), 20 );
        add_filter( 'update_footer', array( __CLASS__, 'footer_right' ), 20 );
    }

    public static function is_screen() {
        return (bool) call_user_func( self::$args['is_screen'] );
    }

    /** Kit CSS ve JS'ini yükler; eklentinin kendi admin.css/admin.js dosyaları buna bağımlı olur. */
    public static function enqueue() {
        $h    = self::$args['handle'];
        $base = plugins_url( 'assets/oui/', self::$args['file'] );
        wp_enqueue_style( $h . '-oui', $base . 'oui-admin.css', array(), self::KIT );
        wp_enqueue_script( $h . '-oui', $base . 'oui-admin.js', array(), self::KIT, true );
        $icons = array();
        foreach ( (array) self::$args['js_icons'] as $name ) {
            if ( isset( self::icons()[ $name ] ) ) {
                $icons[ $name ] = self::icons()[ $name ];
            }
        }
        wp_localize_script(
            $h . '-oui',
            'OUI_CONFIG',
            array(
                'icons'   => $icons,
                'strings' => array(
                    'confirmTitle' => __( 'Emin misiniz?', 'oitalabs-bulk-price-manager' ),
                    'confirm'      => __( 'Onayla', 'oitalabs-bulk-price-manager' ),
                    'cancel'       => __( 'Vazgeç', 'oitalabs-bulk-price-manager' ),
                ),
            )
        );
        return $h . '-oui';
    }

    public static function body_class( $classes ) {
        return self::is_screen() ? $classes . ' oui-screen' : $classes;
    }

    /** Tema, sayfa çizilmeden seçilir (titreşim olmaz). Varsayılan açık tema. */
    public static function theme_bootstrap() {
        if ( ! self::is_screen() ) {
            return;
        }
        wp_print_inline_script_tag( "(function(){var t='light';try{t=localStorage.getItem('oui-theme')||'light';}catch(e){}document.body.setAttribute('data-oui-theme',t==='dark'?'dark':'light');})();" );
    }

    public static function footer_left( $text ) {
        if ( ! self::is_screen() ) {
            return $text;
        }
        /* translators: %s: oitalabs link */
        return sprintf( esc_html__( '%s tarafından geliştirildi.', 'oitalabs-bulk-price-manager' ), '<a href="' . esc_url( 'https://oitalabs.com/' ) . '" target="_blank" rel="noopener noreferrer">oitalabs</a>' );
    }

    public static function footer_right( $text ) {
        if ( ! self::is_screen() ) {
            return $text;
        }
        return esc_html( self::$args['name'] ) . ' · ' . esc_html__( 'sürüm', 'oitalabs-bulk-price-manager' ) . ' ' . esc_html( self::$args['version'] );
    }

    /** wp_kses için izin verilen SVG ve kit etiketleri. */
    public static function allowed_html() {
        $svg = array(
            'svg'    => array( 'class' => true, 'width' => true, 'height' => true, 'viewbox' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'aria-hidden' => true, 'aria-label' => true, 'role' => true, 'focusable' => true ),
            'path'   => array( 'd' => true, 'fill' => true, 'fill-rule' => true ),
            'circle' => array( 'cx' => true, 'cy' => true, 'r' => true, 'fill' => true ),
            'rect'   => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ),
            'line'   => array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ),
            'polyline' => array( 'points' => true ),
            'polygon'  => array( 'points' => true ),
            'ellipse'  => array( 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true ),
        );
        return array_merge(
            wp_kses_allowed_html( 'post' ),
            $svg,
            array(
                'button' => array( 'type' => true, 'class' => true, 'id' => true, 'aria-label' => true, 'aria-pressed' => true, 'data-tip' => true, 'title' => true, 'disabled' => true ),
                'span'   => array( 'class' => true, 'id' => true, 'aria-hidden' => true, 'aria-live' => true ),
            )
        );
    }

    /** Lucide ikonu (SVG metni). */
    public static function icon( $name, $size = 16, $class = '' ) {
        $icons = self::icons();
        if ( ! isset( $icons[ $name ] ) ) {
            return '';
        }
        $size = (int) $size;
        return '<svg class="' . esc_attr( trim( 'oui-i ' . $class ) ) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $icons[ $name ] . '</svg>';
    }

    public static function e_icon( $name, $size = 16, $class = '' ) {
        echo wp_kses( self::icon( $name, $size, $class ), self::allowed_html() );
    }

    /** Yardım ipucu (soru işareti). */
    public static function help( $text ) {
        return '<button type="button" class="oui-help" aria-label="' . esc_attr( $text ) . '" data-tip="' . esc_attr( $text ) . '">' . self::icon( 'circle-help', 15 ) . '</button>';
    }

    public static function e_help( $text ) {
        echo wp_kses( self::help( $text ), self::allowed_html() );
    }

    /** oitalabs logosu; renk currentColor olduğu için açık/koyu temaya kendiliğinden uyar. */
    public static function logo() {
        return '<svg viewBox="0 0 1280 310" fill="currentColor" role="img" aria-label="oitalabs" focusable="false"><path fill-rule="evenodd" d="M210 204l-6 6 0 2 56 55 1 0 5-6 0-2-55-55zM217 195l-4 6 1 2 30 21 33 23 2-1 4-5-1-3-32-22-31-22zM223 184l-3 4 0 3 22 10 2 1 36 17 2 1 8 4 2 0 2-2 0-1 2-3 0-2-2-2-11-4-3-2-12-6-2 0-36-18-2 0-2-2-2 0zM227 171l-1 6 0 2 18 5 4 1 6 1 8 3 6 1 10 3 4 1 3 1 4 1 3 1 4 1 4 1 2 0 1-1 1-8-2 0-7-2-3-2-4 0-41-12-4 0-11-4-4 0zM982 178l-2 0-16 0 0 22-2 10-2 6-4 8-9 8-5 4-10 4-18 0-9-2-8-4-7-8-2-4-2-6 0-10 2-7 2-4 6-6 10-5 12-4 18-3 27 0 1-13-2-2-22 0-21 2-21 4-8 4-8 5-6 5-4 5-4 8-2 12 0 5 2 10 2 6 6 10 8 8 7 4 11 4 8 1 16 0 11-2 9-3 8-6 8-10 2 1 0 16 17 0 1-1zM795 178l-3-2-24 0-1-1 0-13-33 0-14 2-14 4-8 4-8 5-6 7-4 5-2 5-2 8 0 15 2 9 4 9 8 9 8 5 12 5 8 1 14 0 10-2 5-1 11-6 5-6 3-4 2 1 0 14 26 0 2-72zM768 184l0 14-2 10-2 4-4 6-6 6-6 4-6 2-6 1-10 0-6-1-5-2-3-2-6-7-2-7 0-6 2-5 6-7 6-4 6-2 8-2 12-2 22 0zM228 164l1 2 21 2 15 2 7 0 16 2 7 0 12 1 1-3 0-6-4-1-17-1-15-2-8 0-16-2-6 0-10-2-3 1zM308 139l-1-3-11 2-14 0-10 2-6 0-16 2-21 2-1 1 1 7 3 1 10-1 13-1 9-1 8 0 15-2 17-2 4-1zM303 112l-1-2-2 0-4 2-4 0-3 2-4 0-3 2-4 0-10 4-13 2-3 2-2 0-6 2-18 4 0 3 1 5 1 2 4-1 11-3 3 0 20-6 4-1 3-1 4-1 3-1 22-6 2-1zM528 106l0 1 0 142 0 2 26 0 1-1 0-143-1-1zM1199 104l-9 4-11 6-5 4-6 9-4 8 0 6 0 11 2 10 4 6 6 6 5 3 9 4 15 4 29 5 6 2 2 0 10 4 6 5 4 7 0 8-2 6-4 6-7 6-9 4-14 2-11 0-8-2-13-6-5-4-5-6-4-10-2-6-15 0-1 0 0 6 2 10 6 10 9 9 8 5 11 6 16 3 16 0 14-2 1-1 5-1 9-4 7-5 5-5 5-7 2-5 0-3 2-2 0-18-2-1-2-7-3-4-9-8-14-6-14-2-2-2-7 0-21-4-14-4-4-4-4-4-2-4-1-5 1-7 4-9 6-7 10-4 9-2 17 0 8 2 8 4 6 3 4 5 4 5 2 5 2 9 15-1 0-4-3-11-2-7-5-6-11-10-10-6-8-2-11-2-14 0zM864 153l0 6 20 0 2-13 2-5 4-7 5-6 5-4 10-4 7-1 11 0 12 3 7 4 5 5 6 10 2 6 2 15 18 0-1-11-4-15-1-2 0-2-3-5-6-9-5-4-8-6-10-4-12-2-14 0-12 2-10 4-10 6-8 8-6 7-4 8zM672 158l2 2 26-1 2-3 0-5 2-7 4-6 4-4 6-4 7-2 15-1 6 1 8 4 6 6 4 5 0 1 2 4 2 12 26 0 1-1-2-13-3-11-4-8-6-7-6-6-8-6-10-4-14-2-14 0-12 2-12 4-11 8-9 8-6 9-4 11zM421 102l-16 4-11 6-10 6-6 7-8 10-6 13-4 14 0 22 0 7 2 8 0 3 4 12 8 14 8 9 12 9 14 6 17 3 17 0 12-2 10-3 14-8 12-12 7-10 6-13 3-17 1-19-2-13-5-16-7-12-11-11-9-7-11-6-16-4zM422 128l22 0 7 2 7 4 8 6 6 8 4 9 2 7 1 10-1 14-2 12-2 6-6 8-8 8-6 4-12 4-18 0-8-2-8-4-7-6-7-10-4-10-2-8 0-22 2-8 4-11 6-8 4-5 7-4zM294 87l-2-1-2 0-8 4-2 0-2 2-58 26 0 2 3 6 1 1 2 0 32-15 2-1 5-3 3-1 15-7 11-5 2-1 0-2-2-4zM598 70l0 35-1 1-20 0-1 1 0 21 1 2 20 0 1 0 0 120 60 1 0-1 1-20-1-2-32 0-1-2 0-95 1-1 28-1 0-22-1-1-27 0-1-2 1-33-2-1zM279 63l-2-1-33 24-30 20-1 2 4 6 2 2 31-22 32-23 1-3zM528 58l-1 27 1 1 27 0 1-28-2 0zM1009 57l0 193 17 1 1-1 0-24 1 0 2 1 0 2 4 6 10 9 6 4 11 5 11 2 14 0 10-2 14-5 8-6 12-12 7-14 5-13 0-3 1-4 1-12 0-19-2-11-6-16-4-8-6-8-12-10-10-6-6-2-12-2-18 0-8 2-10 4-8 6-6 6-4 6-2 4-2 2-1-1 0-73-1-2zM1066 120l22 0 6 2 10 4 8 8 6 10 4 8 2 10 1 9-1 21-2 12-4 10-6 8-10 10-8 4-10 2-14 0-9-2-4-2-1 0-9-6-8-8-5-8-4-11-2-9 0-26 2-10 4-12 6-8 7-8 4-2 8-4zM822 56l0 2 0 192 0 1 17 0 1-193-2-2zM38 54l-10 11-10 16-6 13-6 16-4 17 0 11-2 2 0 30 2 2 0 10 4 18 8 20 6 12 8 12 14 18 18 15 12 9 9 5 12 6 17 6 16 4 10 1 2 2 32 0 3-2 17-2 14-4 9-4 1 0 14-7 13-8 15-11-1-2-55-55-2 0-7 5-13 6-8 2-10 2-11 0-13-2-14-6-10-6-14-13-6-8-6-11-4-12-2-10 0-14 4-17 4-9 4-8 2-3 0-1-54-56zM261 42l-1 0-56 56 0 1 6 6 1 0 55-56zM48 42l-6 6 0 2 56 55 1 0 6-7-55-56zM240 26l-2 0-44 64 0 2 6 4 1 0 5-6 40-57 0-3zM68 26l-6 4 1 2 41 60 4 4 2 0 6-5-1-1-19-28-25-36zM216 13l-2 1-2 5 0 1-2 4-2 5-6 11 0 2-20 42 0 1 1 1 5 2 3 0 3-6 2-4 0-1 2-3 2-6 5-10 1-2 9-20 1-2 6-12 0-1 2-3-1-2zM92 13l-6 3 0 4 6 11 0 1 6 12 4 10 4 7 0 1 6 12 6 14 2 1 6-3 1-2-11-24 0-1-4-7-6-14-4-8 0-1-2-3-5-11-1-2zM192 4l-2 0-2 4 0 4-2 4 0 4-2 3-10 41-2 6 0 2-2 3 0 6 6 3 2 0 1-2 5-19 1-3 1-4 1-4 1-6 4-10 0-3 1-3 1-4 1-4 1-6 2-7 0-3zM116 4l-1 2-4 0-1 2 2 5 0 4 2 3 0 4 2 4 0 4 2 4 0 4 2 3 10 41 3 0 6-2 1-2-4-12-3-13-1-3-1-4-1-4 0-2-4-11-1-6-1-3 0-2-2-6 0-2-2-7zM171 0l-7 0-1 1-1 17-2 16 0 7-2 15 0 8-2 14 1 2 7 1 2-1 2-25 2-15 0-8 1-10 1-12 0-8zM138 0l-2 2 0 5 2 9 0 8 4 38 1 17 2 2 7-1-1-22-1-10-1-14-1-9-1-13-1-12z"/></svg>';
    }

    /**
     * Üst şerit + sekmeler. Her eklenti sayfası <div class="wrap oui"> içinde bununla başlar.
     *
     * @param array  $tabs    [ 'slug' => [ 'label' => '', 'url' => '', 'icon' => '' ] ]
     * @param string $current Etkin sekme.
     * @param string $actions Sağ üstte gösterilecek ek HTML (isteğe bağlı).
     */
    public static function header( $tabs = array(), $current = '', $actions = '' ) {
        $a = self::$args;
        echo '<header class="oui-head">';
        echo '<a class="oui-head__brand" href="' . esc_url( 'https://oitalabs.com/' ) . '" target="_blank" rel="noopener noreferrer" aria-label="oitalabs">' . wp_kses( self::logo(), self::allowed_html() ) . '</a>';
        echo '<span class="oui-head__sep" aria-hidden="true"></span>';
        echo '<span class="oui-head__name">' . esc_html( $a['name'] ) . '</span>';
        if ( $a['tag'] ) {
            echo '<span class="oui-head__tag' . ( 'pro' === strtolower( $a['tag'] ) ? ' oui-head__tag--pro' : '' ) . '">' . esc_html( $a['tag'] ) . '</span>';
        }
        echo '<div class="oui-head__actions">';
        if ( $actions ) {
            echo wp_kses( $actions, self::allowed_html() );
        }
        if ( $a['docs_url'] ) {
            echo '<a class="oui-btn oui-btn--ghost oui-btn--sm" href="' . esc_url( $a['docs_url'] ) . '" target="_blank" rel="noopener noreferrer">' . wp_kses( self::icon( 'book-open', 15 ), self::allowed_html() ) . esc_html__( 'Belgeler', 'oitalabs-bulk-price-manager' ) . '</a>';
        }
        echo '<button type="button" class="oui-btn oui-btn--icon oui-btn--sm oui-theme" aria-pressed="false" aria-label="' . esc_attr__( 'Açık / koyu tema', 'oitalabs-bulk-price-manager' ) . '" title="' . esc_attr__( 'Açık / koyu tema', 'oitalabs-bulk-price-manager' ) . '">' . wp_kses( self::icon( 'moon', 16, 'oui-theme__moon' ) . self::icon( 'sun', 16, 'oui-theme__sun' ), self::allowed_html() ) . '</button>';
        echo '</div></header>';

        if ( $tabs ) {
            echo '<nav class="oui-tabs" aria-label="' . esc_attr( $a['name'] ) . '">';
            foreach ( $tabs as $slug => $tab ) {
                $is = ( $slug === $current );
                echo '<a href="' . esc_url( $tab['url'] ) . '"' . ( $is ? ' aria-current="page"' : '' ) . '>';
                if ( ! empty( $tab['icon'] ) ) {
                    echo wp_kses( self::icon( $tab['icon'], 16 ), self::allowed_html() );
                }
                echo esc_html( $tab['label'] ) . '</a>';
            }
            echo '</nav>';
        }
        // WordPress diğer eklentilerin bildirimlerini buranın altına taşır.
        echo '<hr class="wp-header-end">';
    }

    /** Pro kurulu mu? Pro eklentisi add_filter( '<handle>_has_pro', '__return_true' ) ile bildirir. */
    public static function has_pro() {
        return (bool) apply_filters( 'olbpm_has_pro', false );
    }

    /**
     * Ücretsiz eklentide "Pro'ya geç" kartı. Pro kuruluysa hiçbir şey çizmez.
     *
     * @param array $a { title, text, items: string[], url: ürün sayfası, button }
     */
    public static function upsell( array $a ) {
        if ( self::has_pro() ) {
            return;
        }
        $a = wp_parse_args( $a, array( 'title' => __( 'Pro ile daha fazlası', 'oitalabs-bulk-price-manager' ), 'text' => '', 'items' => array(), 'url' => 'https://oitalabs.com/', 'button' => __( "Pro'yu incele", 'oitalabs-bulk-price-manager' ) ) );
        echo '<section class="oui-card oui-upsell"><div class="oui-card__head"><div><span class="oui-badge oui-badge--neon">pro</span><h2 style="margin-top:10px">' . esc_html( $a['title'] ) . '</h2>';
        if ( $a['text'] ) {
            echo '<p>' . esc_html( $a['text'] ) . '</p>';
        }
        echo '</div></div>';
        if ( $a['items'] ) {
            echo '<ul class="oui-upsell__list">';
            foreach ( $a['items'] as $item ) {
                echo '<li>' . wp_kses( self::icon( 'check', 15 ), self::allowed_html() ) . esc_html( $item ) . '</li>';
            }
            echo '</ul>';
        }
        echo '<div class="oui-actions"><a class="oui-btn oui-btn--primary" href="' . esc_url( $a['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $a['button'] ) . wp_kses( self::icon( 'arrow-right' ), self::allowed_html() ) . '</a></div></section>';
    }

    private static function icons() {
        static $icons = null;
        if ( null === $icons ) {
            $icons = array(
        'tags' => '<path d="M13.172 2a2 2 0 0 1 1.414.586l6.71 6.71a2.4 2.4 0 0 1 0 3.408l-4.592 4.592a2.4 2.4 0 0 1-3.408 0l-6.71-6.71A2 2 0 0 1 6 9.172V3a1 1 0 0 1 1-1z"/><path d="M2 7v6.172a2 2 0 0 0 .586 1.414l6.71 6.71a2.4 2.4 0 0 0 3.191.193"/><circle cx="10.5" cy="6.5" r=".5" fill="currentColor"/>',
        'settings' => '<path d="M9.671 4.136a2.34 2.34 0 0 1 4.659 0 2.34 2.34 0 0 0 3.319 1.915 2.34 2.34 0 0 1 2.33 4.033 2.34 2.34 0 0 0 0 3.831 2.34 2.34 0 0 1-2.33 4.033 2.34 2.34 0 0 0-3.319 1.915 2.34 2.34 0 0 1-4.659 0 2.34 2.34 0 0 0-3.32-1.915 2.34 2.34 0 0 1-2.33-4.033 2.34 2.34 0 0 0 0-3.831A2.34 2.34 0 0 1 6.35 6.051a2.34 2.34 0 0 0 3.319-1.915"/><circle cx="12" cy="12" r="3"/>',
        'search' => '<path d="m21 21-4.34-4.34"/><circle cx="11" cy="11" r="8"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'circle-help' => '<circle cx="12" cy="12" r="10"/><path d="M9 9.5a3 2.5 0 0 1 6 0c0 2-2 2-3 3.5"/><path d="M12 17h.01"/>',
        'save' => '<path d="M15.2 3a2 2 0 0 1 1.4.6l3.8 3.8a2 2 0 0 1 .6 1.4V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><path d="M17 21v-7a1 1 0 0 0-1-1H8a1 1 0 0 0-1 1v7"/><path d="M7 3v4a1 1 0 0 0 1 1h7"/>',
        'refresh-cw' => '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
        'triangle-alert' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        'info' => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
        'play' => '<path d="M5 5a2 2 0 0 1 3.008-1.728l11.997 6.998a2 2 0 0 1 .003 3.458l-12 7A2 2 0 0 1 5 19z"/>',
        'chevron-left' => '<path d="m15 18-6-6 6-6"/>',
        'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
        'moon' => '<path d="M20.985 12.486a9 9 0 1 1-9.473-9.472c.405-.022.617.46.402.803a6 6 0 0 0 8.268 8.268c.344-.215.825-.004.803.401"/>',
        'x' => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'circle-check' => '<circle cx="12" cy="12" r="10"/><path d="m16 9-5.5 5.5L8 12"/>',
        'circle-x' => '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/>',
        'external-link' => '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        'book-open' => '<path d="M12 5v16"/><path d="M20.001 19A2 2 0 0 0 22 17V5a2 2 0 0 0-1.999-2L16 3.002A5 5 0 0 0 12 5a5 5 0 0 0-4-2H4a2 2 0 0 0-2 2v12a2 2 0 0 0 1.999 2H8a5 5 0 0 1 4 2 5 5 0 0 1 4-2z"/>',
        'list-checks' => '<path d="M13 5h8"/><path d="M13 12h8"/><path d="M13 19h8"/><path d="m3 17 2 2 4-4"/><path d="m3 7 2 2 4-4"/>',
        'loader-circle' => '<path d="M21 12a9 9 0 1 1-6.219-8.56"/>',
        'inbox' => '<polyline points="22 12 16 12 14 15 10 15 8 12 2 12"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11"/>',
        'sliders-horizontal' => '<path d="M10 5H3"/><path d="M12 19H3"/><path d="M14 3v4"/><path d="M16 17v4"/><path d="M21 12h-9"/><path d="M21 19h-5"/><path d="M21 5h-7"/><path d="M8 10v4"/><path d="M8 12H3"/>',
        'arrow-right' => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'download' => '<path d="M12 15V3"/><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/>',
        'plus' => '<path d="M5 12h14"/><path d="M12 5v14"/>',
        'trash-2' => '<path d="M10 11v6"/><path d="M14 11v6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
        'pencil' => '<path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"/><path d="m15 5 4 4"/>',
        'copy' => '<rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>',
        'eye' => '<path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/>',
        'lock' => '<rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'key-round' => '<path d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z"/><circle cx="16.5" cy="7.5" r=".5" fill="currentColor"/>',
        'sparkles' => '<path d="M11.017 2.814a1 1 0 0 1 1.966 0l1.051 5.558a2 2 0 0 0 1.594 1.594l5.558 1.051a1 1 0 0 1 0 1.966l-5.558 1.051a2 2 0 0 0-1.594 1.594l-1.051 5.558a1 1 0 0 1-1.966 0l-1.051-5.558a2 2 0 0 0-1.594-1.594l-5.558-1.051a1 1 0 0 1 0-1.966l5.558-1.051a2 2 0 0 0 1.594-1.594z"/><path d="M20 2v4"/><path d="M22 4h-4"/><circle cx="4" cy="20" r="2"/>',
        'filter' => '<path d="M10 20a1 1 0 0 0 .553.895l2 1A1 1 0 0 0 14 21v-7a2 2 0 0 1 .517-1.341L21.74 4.67A1 1 0 0 0 21 3H3a1 1 0 0 0-.742 1.67l7.225 7.989A2 2 0 0 1 10 14z"/>',
        'chart-column' => '<path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><path d="M16 3.128a4 4 0 0 1 0 7.744"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><circle cx="9" cy="7" r="4"/>',
        'link' => '<path d="m11 6 1.5-1.5a5 5 0 0 1 8.415 3.51A5 5 0 0 1 19.5 11.5L18 13"/><path d="m13 18-1.5 1.5a5 5 0 0 1-8.415-3.51A5 5 0 0 1 4.5 12.5L6 11"/><path d="m9 15 6-6"/>',
        'shopping-cart' => '<path d="m2.05 2.05 1.099-.028a1 1 0 0 1 1.008.815l2.69 14.347A1 1 0 0 0 7.83 18H18"/><path d="M4.563 5h16.435a1 1 0 0 1 .981 1.204l-1.026 6.226A2 2 0 0 1 18.962 14H6.25"/><circle cx="18" cy="20" r="2"/><circle cx="8" cy="20" r="2"/>',
        'percent' => '<line x1="19" x2="5" y1="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
        'calendar' => '<path d="M8 2v3"/><path d="M16 2v3"/><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/>',
        'mail' => '<path d="m22 7-8.991 5.727a2 2 0 0 1-2.009 0L2 7"/><rect x="2" y="4" width="20" height="16" rx="2"/>',
        'bell' => '<path d="M10.268 21a2 2 0 0 0 3.464 0"/><path d="M3.262 15.326A1 1 0 0 0 4 17h16a1 1 0 0 0 .74-1.673C19.41 13.956 18 12.499 18 8A6 6 0 0 0 6 8c0 4.499-1.411 5.956-2.738 7.326"/>',
        'upload' => '<path d="M12 3v12"/><path d="m17 8-5-5-5 5"/><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>',
        'rotate-ccw' => '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/>',
        'file-text' => '<path d="M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2.4 2.4 0 0 1 1.704.706l3.588 3.588A2.4 2.4 0 0 1 20 8v12a2 2 0 0 1-2 2z"/><path d="M14 2v5a1 1 0 0 0 1 1h5"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/>',
        'package' => '<path d="M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73z"/><path d="M12 22V12"/><polyline points="3.29 7 12 12 20.71 7"/><path d="m7.5 4.27 9 5.15"/>',
        'wallet' => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
        'life-buoy' => '<circle cx="12" cy="12" r="10"/><path d="m4.93 4.93 4.24 4.24"/><path d="m14.83 9.17 4.24-4.24"/><path d="m14.83 14.83 4.24 4.24"/><path d="m9.17 14.83-4.24 4.24"/><circle cx="12" cy="12" r="4"/>',
        'ellipsis' => '<circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/>',
        'square-check-big' => '<path d="M21 10.656V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h12.344"/><path d="m9 11 3 3L22 4"/>'
            );
        }
        return $icons;
    }
}
