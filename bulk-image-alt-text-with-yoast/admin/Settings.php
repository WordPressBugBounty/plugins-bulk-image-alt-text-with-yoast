<?php
namespace Pagup\Bialty;
use \Pagup\Bialty\Core\Asset;
use \Pagup\Bialty\Controllers\DomController;
use \Pagup\Bialty\Controllers\NoticeController;
use \Pagup\Bialty\Controllers\MetaboxController;
use \Pagup\Bialty\Controllers\OptionsController;
use \Pagup\Bialty\Controllers\SettingsController;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/AgentControl.php';

//require \Pagup\Bialty\Core\Plugin::path('vendor/persist-admin-notices-dismissal/persist-admin-notices-dismissal.php');

class Settings {

    public function __construct()
    {
        $settings = new SettingsController;
        $metabox = new MetaboxController;

        // Add settings page
        add_action( 'admin_menu', array( &$settings, 'add_settings' ) );

        add_action( 'wp_ajax_bialty_options', array( &$settings, 'save_options' ) );
        add_action( 'wp_ajax_bialty_onboarding', array( &$settings, 'onboarding' ) );

        add_action('wp_ajax_bialty_search_posts', array( &$settings, 'search_posts_callback' ) );

        // Add metabox to post-types
        add_action( 'add_meta_boxes', array(&$metabox, 'add_metabox') );

        // Save meta data
        add_action( 'save_post', array(&$metabox, 'metadata'));

        // Add setting link to plugin page
        $plugin_base = BIALTY_PLUGIN_BASE;
        add_filter( "plugin_action_links_{$plugin_base}", array( &$this, 'setting_link' ) );
        add_filter( 'plugin_row_meta', array( &$this, 'plugin_row_meta' ), 10, 2 );

        // Add styles and scripts
        add_action( 'admin_enqueue_scripts', array( &$this, 'assets') );

        // Add type module to app script
        add_filter( 'script_loader_tag', array( &$this, 'add_module_to_script' ), 10, 3 );

        add_action('admin_head', array( &$this, 'hide_wp_notifications_on_bialty_page' ));

    }

    public function setting_link( $links ) {

        array_unshift( $links, '<a href="admin.php?page=bialty">Settings</a>' );
        return $links;
    }

    /**
     * Add a discreet Pagup ecosystem link to this plugin's row.
     */
    public function plugin_row_meta( $links, $file ) {
        if ( $file !== BIALTY_PLUGIN_BASE ) {
            return $links;
        }

        $attributes = AgentControl::is_active()
            ? ''
            : ' target="_blank" rel="noopener noreferrer"';
        list( $ecosystem_label, $agent_control_label ) = AgentControl::row_meta_labels();

        $links[] = sprintf(
            '<span>%1$s · <a href="%2$s"%3$s>%4$s</a></span>',
            esc_html( $ecosystem_label ),
            esc_url( AgentControl::url() ),
            $attributes,
            esc_html( $agent_control_label )
        );

        return $links;
    }

    /**
     * Admin styles and scripts. The settings app loads only on its own screen,
     * identified by the hook suffix WordPress gives its menu page.
     *
     * @param string $hook_suffix Hook suffix of the current admin screen.
     */
    public function assets( $hook_suffix = '' ) {

        Asset::style('bialty_metabox', 'admin/assets/metabox.css');

        if ( 'toplevel_page_bialty' === $hook_suffix ) {
            // Freemius renders onboarding without the settings app or its localized data.
            if ( bialty_fs()->is_activation_mode() ) {
                return;
            }

            if (BIALTY_PLUGIN_MODE === "production") {
            
                Asset::style('bialty__styles', 'admin/ui/app.css');
                Asset::script('bialty__main', 'admin/ui/app.js', array(), true);
            
            } else {
            
                Asset::script_remote('bialty__client', 'http://localhost:8888/@vite/client', array(), true, true);
                Asset::script_remote('bialty__main', 'http://localhost:8888/src/main.js', array(), true, true);
            }

        }

        // if ( isset($_GET['page']) && !empty($_GET['page']) && ( $_GET['page'] === "bialty" ) ) {

        //     Asset::style_remote('afkw__font', 'https://fonts.googleapis.com/css2?family=Poppins:wght@400;700&display=swap');
        //     Asset::style('bialty_element', 'vendor/css/element-plus.css');
        //     Asset::style('bialty_element_dark', 'vendor/css/element-plus-dark.css');
        //     Asset::style('bialty_introjs', 'vendor/css/introjs.min.css');
        //     Asset::style('bialty_style', 'admin/assets/style.css');

        //     Asset::script('bialty_qs', 'vendor/js/qs.js', array(), true);
        //     Asset::script('bialty_axios', 'vendor/js/axios.min.js', array(), true);
        //     Asset::script('bialty_vuejs', 'vendor/js/vue3.4.3.min.js', array(), true);
        //     Asset::script('bialty_router', 'vendor/js/vue-router4.2.5.min.js', array(), true);
        //     Asset::script('bialty_i18n', 'vendor/js/vue-i18n9.9.0.min.js', array(), true);
        //     Asset::script('bialty_element_plus', 'vendor/js/element-plus2.4.4.min.js', array(), true);
        //     Asset::script('bialty_intro', 'vendor/js/intro.min.js', array(), true);
        //     Asset::script('bialty_app', 'admin/views/App.js', array(), true);
        // }
    
    }

    /**
     * Loads the settings app bundle as a JavaScript module.
     *
     * The bundle is registered and enqueued by Asset::script(); only the type of the tag that
     * WordPress printed for it changes. Its other attributes and any inline script are kept.
     *
     * @param string $tag    Script markup printed by WordPress.
     * @param string $handle Script handle.
     * @param string $src    Script URL.
     * @return string
     */
    function add_module_to_script( $tag, $handle, $src ) {

        $modules = ( BIALTY_PLUGIN_MODE === "production" ) ? array( 'bialty__main' ) : array( 'bialty__client', 'bialty__main' );

        if ( ! is_string( $tag ) || ! in_array( $handle, $modules, true ) ) {
            return $tag;
        }

        // The external script is the one with a src attribute; inline scripts are left as they are.
        if ( class_exists( 'WP_HTML_Tag_Processor' ) ) {
            $processor = new \WP_HTML_Tag_Processor( $tag );
            while ( $processor->next_tag( 'SCRIPT' ) ) {
                if ( null !== $processor->get_attribute( 'src' ) ) {
                    $processor->set_attribute( 'type', 'module' );
                    return $processor->get_updated_html();
                }
            }
            return $tag;
        }

        // WordPress before 6.2 has no HTML API. The plugin attaches no inline script to this handle, so
        // WordPress prints a single script element; its type becomes "module" (before 5.3 WordPress wrote
        // type='text/javascript'). Markup with more than one script element is not edited as text.
        if ( 1 !== substr_count( strtolower( $tag ), '<script' ) ) {
            return $tag;
        }

        $replaced = 0;
        $tag = preg_replace( '/(<script\b[^>]*?\stype=)([\'"])text\/javascript\2/i', '$1$2module$2', $tag, 1, $replaced );
        if ( 0 === $replaced ) {
            $tag = preg_replace( '/<script\b/i', '<script type="module"', $tag, 1 );
        }

        return $tag;
    }

    // public function add_module_to_script( $tag, $handle ) {
    //     if ('bialty_app' === $handle) {

    //         $tag = str_replace('type="text/javascript"', "", $tag);
    //         $tag = str_replace("type='text/javascript'", "", $tag);
    //         $tag = str_replace(' src', ' type="module" src', $tag);
    //         return $tag;
            
    //      }
    
    //     return $tag;
    // }

    public function hide_wp_notifications_on_bialty_page() {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( $screen && 'toplevel_page_bialty' === $screen->id ) {
            echo '<style>
                #message, .update-nag, .notice, .notice-success, .notice-error, .notice-warning, .notice-info {
                    display: none !important;
                }
                /* The full product name must remain readable on narrow screens. */
                #fs_connect .fs-permissions nobr {
                    white-space: normal;
                }
            </style>';
        }
    }
}

// A plugin-prefixed global: this file is included at global scope on admin requests.
$bialty_settings = new Settings();
