<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/admin/trait-wpsss-admin-transfer.php';
require_once __DIR__ . '/admin/trait-wpsss-admin-tools.php';
require_once __DIR__ . '/admin/trait-wpsss-admin-settings.php';

final class Wpsss_Admin
{
    use Wpsss_Admin_Transfer;
    use Wpsss_Admin_Tools;
    use Wpsss_Admin_Settings;

    /** @var Wpsss_Plugin */
    private $plugin;

    public function __construct(Wpsss_Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_init', [$this, 'redirect_legacy_admin_url']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
        add_filter('admin_body_class', [$this, 'body_class']);
        add_action('admin_post_wpsss_probe', [$this, 'handle_probe']);
        add_action('admin_post_wpsss_offload', [$this, 'handle_offload']);
        add_action('wp_ajax_wpsss_offload_tick', [$this, 'handle_offload_tick']);
        add_action('admin_post_wpsss_offload_one', [$this, 'handle_offload_one']);
        add_action('admin_post_wpsss_export', [$this, 'handle_export']);
        add_action('admin_post_wpsss_scan', [$this, 'handle_scan']);
        add_action('admin_post_wpsss_diagnose', [$this, 'handle_diagnose']);
        add_action('admin_post_wpsss_headcheck', [$this, 'handle_headcheck']);
        add_action('admin_post_wpsss_clear_errors', [$this, 'handle_clear_errors']);
        add_action('admin_post_wpsss_release', [$this, 'handle_release']);
        add_action('admin_post_wpsss_rewrite', [$this, 'handle_rewrite']);
        add_action('admin_post_wpsss_pull', [$this, 'handle_pull']);
        add_action('wp_ajax_wpsss_pull_tick', [$this, 'handle_pull_tick']);
        add_action('admin_post_wpsss_pull_one', [$this, 'handle_pull_one']);
        add_action('admin_post_wpsss_quick', [$this, 'handle_quick']);
        add_action('admin_post_wpsss_setup', [$this, 'handle_setup']);
        add_action('wp_ajax_wpsss_inspect', [$this, 'handle_inspect']);
        add_action('admin_init', [$this, 'register_settings_framework']);
        add_filter('wp_redirect', [$this, 'after_options_redirect']);
        add_action('admin_init', [$this, 'register_plugin_links'], 5);
    }

    public function register_plugin_links(): void
    {
        if (!defined('WPSSS_FILE') || !class_exists('Wenpai_Admin_Shell', false)) {
            return;
        }
        Wenpai_Admin_Shell::register_plugin_links(
            WPSSS_FILE,
            [
                'slug' => 'wpsss',
                'menu_slug' => 'wpsss',
                'homepage_url' => 'https://wpcy.com/wpsss',
                'docs_url' => 'https://wpcy.com/document',
            ]
        );
    }

    public function body_class(string $classes): string
    {
        if ($this->is_screen()) {
            $classes .= ' wpsss-admin';
            if ($this->tab() === 'setup') {
                $classes .= ' wpsss-setup-wizard';
            }
        }
        return $classes;
    }

    public function enqueue(string $hook): void
    {
        $media = in_array($hook, ['upload.php', 'media-new.php'], true);
        if ($hook === 'post.php') {
            $screen = function_exists('get_current_screen') ? get_current_screen() : null;
            $media = (bool) ($screen && isset($screen->post_type) && 'attachment' === $screen->post_type);
        }
        $is_screen = $this->is_screen();
        if (!$is_screen && !$media) {
            return;
        }
        $base = plugin_dir_url(WPSSS_FILE);
        if (function_exists('wenpai_admin_ui_boot')) {
            wenpai_admin_ui_boot();
        }
        if (class_exists('Wenpai_Admin_Loader', false)) {
            Wenpai_Admin_Loader::enqueue(array('full' => $is_screen));
        }
        $embed_handle = class_exists('Wenpai_Admin_Loader', false) ? Wenpai_Admin_Loader::EMBED_HANDLE : 'wenpai-admin-ui-embed';
        $style_deps = $is_screen ? array('wenpai-admin-ui') : array($embed_handle);
        wp_enqueue_style('wpsss-admin', $base . 'assets/css/admin.css', $style_deps, (string) filemtime(WPSSS_DIR . 'assets/css/admin.css'));
        $admin_parts = $is_screen ? [
            'wpsss-admin-dom' => 'assets/js/admin-parts/01-dom-and-draft.js',
            'wpsss-admin-vendor' => 'assets/js/admin-parts/02-vendor-settings.js',
            'wpsss-admin-pull' => 'assets/js/admin-parts/03-pull-controls.js',
            'wpsss-admin-queues' => 'assets/js/admin-parts/04-transfer-queues.js',
        ] : ['wpsss-admin-dom' => 'assets/js/admin-parts/01-dom-and-draft.js'];
        $admin_deps = $is_screen ? array('wenpai-admin-ui') : array();
        foreach ($admin_parts as $part_handle => $part_rel) {
            wp_register_script($part_handle, $base . $part_rel, $admin_deps, (string) filemtime(WPSSS_DIR . $part_rel), true);
            $admin_deps[] = $part_handle;
        }
        wp_enqueue_script('wpsss-admin', $base . 'assets/js/admin.js', $admin_deps, (string) filemtime(WPSSS_DIR . 'assets/js/admin.js'), true);
        $ui = [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'inspectNonce' => wp_create_nonce('wpsss_inspect'),
            'offloadNonce' => wp_create_nonce('wpsss_offload_tick'),
            'pullNonce' => wp_create_nonce('wpsss_pull_tick'),
        ];
        if ($is_screen) {
            $ui = array_merge($ui, Wpsss_Options::admin_ui(Wpsss_Options::get()));
        } else {
            $ui['copy'] = Wpsss_Options::admin_ui(Wpsss_Options::get())['copy'] ?? [];
        }
        wp_localize_script('wpsss-admin', 'wpsssAdmin', $ui);
    }

    public function register_menu(): void
    {
        if (class_exists('Wpsss_Multisite_Store', false) && Wpsss_Multisite_Store::should_hide_subsite_menu()) {
            return;
        }
        $display = Wpsss_Ecosystem::display();
        if (class_exists('Wenpai_Admin_Menu')) {
            Wenpai_Admin_Menu::register([
                'slug' => 'wpsss',
                'label' => $display['menu_label'],
                'title' => $display['brand'],
                'capability' => 'manage_options',
                'render' => [$this, 'render'],
            ]);
            return;
        }
        add_options_page($display['brand'], $display['menu_label'], 'manage_options', 'wpsss', [$this, 'render']);
    }

    /**
     * 兼容独立模式（options-general.php）与文派叶子归组模式（admin.php），
     * 仅在当前脚本与目标规范入口不一致时跳转，避免 403 或自跳转循环。
     */
    public function redirect_legacy_admin_url(): void
    {
        if (!isset($_GET['page']) || sanitize_key((string) $_GET['page']) !== 'wpsss') {
            return;
        }
        $script = isset($_SERVER['SCRIPT_NAME']) ? basename((string) $_SERVER['SCRIPT_NAME']) : '';
        if ($script !== 'admin.php' && $script !== 'options-general.php') {
            return;
        }
        $tab = $this->tab();
        $extra = [];
        foreach (['mode', 'panel', 'step', 'wpsss_notice', 'wpsss_level'] as $key) {
            if (isset($_GET[$key])) {
                $extra[$key] = sanitize_text_field(wp_unslash((string) $_GET[$key]));
            }
        }
        $target = $this->url($tab, $extra);
        $target_script = basename((string) wp_parse_url($target, PHP_URL_PATH));
        if ($target_script === '' || $target_script === $script) {
            return;
        }
        wp_safe_redirect($target);
        exit;
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $tab = $this->tab();
        $mode = $this->mode();
        $opts = Wpsss_Options::get();
        $driver = $this->plugin->active_driver();
        $configured = $driver->is_configured($opts);
        $notice = isset($_GET['wpsss_notice']) ? sanitize_text_field(wp_unslash((string) $_GET['wpsss_notice'])) : '';
        $level = isset($_GET['wpsss_level']) ? sanitize_key((string) $_GET['wpsss_level']) : '';
        if (isset($_GET['settings-updated']) || isset($_GET['saved'])) {
            $notice = $notice !== '' ? $notice : __('已保存。', 'wpsss');
            $level = $level !== '' ? $level : 'ok';
        } elseif ($notice === '' && class_exists('Wpsss_Demo_Fixtures', false) && ($dn = Wpsss_Demo_Fixtures::active_notice()) !== null) {
            $notice = $dn['text'];
            $level = $dn['level'];
        }

        if ($tab === 'setup') {
            $step = $this->setup_step();
            if ($step > 2 && !$configured) {
                wp_safe_redirect($this->url('setup', [
                    'step' => '2',
                    'wpsss_level' => 'error',
                    'wpsss_notice' => __('请先完成桶与密钥。', 'wpsss'),
                ]));
                exit;
            }
        }

        $display = Wpsss_Ecosystem::display();
        $view = [
            'tab' => $tab,
            'mode' => $mode,
            'panel' => $this->tools_panel(),
            'opts' => $opts,
            'driver' => $driver,
            'configured' => $configured,
            'notice' => $notice,
            'level' => $level,
            'secret_set' => $opts['access_key_secret'] !== '',
            'public_base' => Wpsss_Options::public_base(),
            'stats' => $this->stats_cached(),
            'history' => Wpsss_History::all(),
            'rewrite' => get_transient($this->rewrite_transient_key()) ?: [],
            'pull' => get_transient($this->pull_transient_key()) ?: [],
            'pull_cursor' => (int) get_transient($this->pull_cursor_key()),
            'offload_cursor' => (int) get_transient($this->offload_cursor_key()),
            'ops' => get_transient($this->ops_transient_key()) ?: [],
            'doctor' => ($configured && in_array($tab, ['overview', 'setup'], true)) ? $this->doctor_cached($opts) : [],
            'stalled' => (int) get_transient('wpsss_stalled_notice'),
            'url' => [$this, 'url'],
            'setup_step' => $tab === 'setup' ? $this->setup_step() : 0,
            'setup_done_rows' => Wpsss_Options::setup_done_rows(
                Wpsss_Options::sanitize_site_mode($opts['site_mode'] ?? 'domestic'),
                $opts
            ),
            'fw' => $tab === 'settings' ? $this->getFramework() : null,
            'display' => $display,
            'diagnostics' => ($tab === 'help' && class_exists('Wpsss_Ecosystem'))
                ? (new Wpsss_Ecosystem($this->plugin))->diagnostics_card()
                : [],
        ];

        $shell = [
            'slug' => 'wpsss',
            'name' => $display['brand'],
            'mark_html' => Wpsss_Icons::svg('cloud'),
            'row_icon_style' => 'bare',
            'current' => $tab,
            'version' => Wpsss_Ecosystem::footer_plugin_name($display) . ' ' . WPSSS_VERSION,
            'whitelabel' => $display['whitelabel'],
            'doc_url' => $display['docs_url'],
            'doc_label' => __('使用文档', 'wpsss'),
            'help_url' => $this->url('help'),
            'help_label' => __('帮助', 'wpsss'),
            'help_icon_html' => Wpsss_Icons::svg('help'),
            'feedback_url' => $display['feedback_url'],
            'feedback_label' => __('反馈', 'wpsss'),
            'feedback_icon_html' => Wpsss_Icons::svg('feedback'),
        ];
        if ($tab === 'setup') {
            $shell['head_extra'] = '<div class="wpsss-setup-exit-wrap"><a class="btn btn-ghost wpsss-setup-exit" href="'
                . esc_url($this->url('overview')) . '">' . Wpsss_Icons::svg('home')
                . esc_html__('退出向导', 'wpsss') . '</a></div>';
        } else {
            $shell['tabs'] = [
                ['id' => 'overview', 'label' => __('概览', 'wpsss'), 'url' => $this->url('overview'), 'icon_html' => Wpsss_Icons::svg('home')],
                ['id' => 'settings', 'label' => __('设置', 'wpsss'), 'url' => $this->url('settings'), 'icon_html' => Wpsss_Icons::svg('equalizer')],
                ['id' => 'tools', 'label' => __('工具', 'wpsss'), 'url' => $this->url('tools'), 'icon_html' => Wpsss_Icons::svg('server')],
            ];
        }

        Wenpai_Admin_Shell::open($shell);
        if ($notice !== '') {
            $cls = 'info';
            if ($level === 'ok') {
                $cls = 'ok';
            } elseif ($level === 'error') {
                $cls = 'warn';
            }
            echo '<div class="wpsss-notice-wrap">';
            Wenpai_Admin_UI::notice(['level' => $cls, 'text' => $notice]);
            echo '</div>';
        }
        $this->include_template('tab-' . $tab, $view);
        Wenpai_Admin_Shell::close($shell);
    }

    /**
     * @param string $location
     */
    public function after_options_redirect($location)
    {
        if (isset($_POST['option_page']) && $_POST['option_page'] === 'wpsss') {
            return $this->url('settings', ['mode' => 'advanced', 'settings-updated' => 'true']);
        }
        return $location;
    }
}
