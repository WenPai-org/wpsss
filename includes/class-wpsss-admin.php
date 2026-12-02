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
        add_filter('plugin_action_links_' . plugin_basename(WPSSS_FILE), [$this, 'action_links']);
    }

    /**
     * @param string[] $links
     * @return string[]
     */
    public function action_links(array $links): array
    {
        $url = $this->url('settings');
        array_unshift($links, '<a href="' . esc_url($url) . '">' . esc_html__('设置', 'wpsss') . '</a>');
        return $links;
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
        $media = in_array($hook, ['upload.php', 'post.php', 'media-new.php'], true);
        if (!$this->is_screen() && !$media) {
            return;
        }
        $base = plugin_dir_url(WPSSS_FILE);
        if (function_exists('wenpai_admin_ui_boot')) {
            wenpai_admin_ui_boot();
        }
        if (class_exists('Wenpai_Admin_Loader', false)) {
            Wenpai_Admin_Loader::enqueue(array('full' => $this->is_screen()));
        }
        wp_enqueue_style('wpsss-admin', $base . 'assets/css/admin.css', array('wenpai-admin-ui'), (string) filemtime(WPSSS_DIR . 'assets/css/admin.css'));
        $admin_parts = [
            'wpsss-admin-dom' => 'assets/js/admin-parts/01-dom-and-draft.js',
            'wpsss-admin-vendor' => 'assets/js/admin-parts/02-vendor-settings.js',
            'wpsss-admin-pull' => 'assets/js/admin-parts/03-pull-controls.js',
            'wpsss-admin-queues' => 'assets/js/admin-parts/04-transfer-queues.js',
        ];
        $admin_deps = array('wenpai-admin-ui');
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
        if ($this->is_screen()) {
            $ui = array_merge($ui, Wpsss_Options::admin_ui(Wpsss_Options::get()));
        } else {
            $ui['copy'] = Wpsss_Options::admin_ui(Wpsss_Options::get())['copy'] ?? [];
        }
        wp_localize_script('wpsss-admin', 'wpsssAdmin', $ui);
    }

    public function register_menu(): void
    {
        if (class_exists('Wenpai_Admin_Menu')) {
            Wenpai_Admin_Menu::register([
                'slug' => 'wpsss',
                'label' => '文派智储',
                'title' => '文派智储',
                'capability' => 'manage_options',
                'render' => [$this, 'render'],
            ]);
            return;
        }
        add_options_page('文派智储', '文派智储', 'manage_options', 'wpsss', [$this, 'render']);
    }

    /**
     * 0.9 之前的文档和书签把插件页挂在 admin 根下。菜单移到「设置」后
     * 这个入口不再注册，转到新地址，避免旧链接 403。
     */
    public function redirect_legacy_admin_url(): void
    {
        if (!isset($_GET['page']) || sanitize_key((string) $_GET['page']) !== 'wpsss') {
            return;
        }
        $script = isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '';
        if (substr($script, -9) !== 'admin.php') {
            return;
        }
        $tab = $this->tab();
        $extra = [];
        foreach (['mode', 'panel', 'step', 'wpsss_notice', 'wpsss_level'] as $key) {
            if (isset($_GET[$key])) {
                $extra[$key] = sanitize_text_field(wp_unslash((string) $_GET[$key]));
            }
        }
        wp_safe_redirect($this->url($tab, $extra));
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
        ];

        $shell = [
            'slug' => 'wpsss',
            'name' => '文派智储',
            'mark_html' => Wpsss_Icons::svg('cloud'),
            'current' => $tab,
            'version' => '文派智储 ' . WPSSS_VERSION,
            'doc_url' => WPSSS_DOCS_URL,
            'doc_label' => __('文档', 'wpsss'),
            'links' => [
                ['url' => WPSSS_SUPPORT_URL, 'label' => __('支持', 'wpsss')],
            ],
            'help_url' => $this->url('help'),
            'help_label' => __('帮助', 'wpsss'),
            'help_icon_html' => Wpsss_Icons::svg('help'),
            'feedback_url' => WPSSS_SUPPORT_URL,
            'feedback_label' => __('反馈', 'wpsss'),
            'feedback_icon_html' => Wpsss_Icons::svg('feedback'),
            'feedback' => [
                'category_id' => 2,
                'tags' => ['wpsss', 'bug'],
                'plugin_slug' => 'wpsss',
                'plugin_version' => WPSSS_VERSION,
                'label' => __('问题反馈', 'wpsss'),
            ],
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
            echo '<div class="wpsss-notice-wrap"><div class="notice ' . esc_attr($cls) . '">';
            echo Wpsss_Icons::svg('info');
            echo '<span>' . esc_html($notice) . '</span>';
            echo '</div></div>';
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
