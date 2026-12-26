<?php
/**
 * Multisite M1 Network Admin workbench & provenance UI helpers for WPSSS (MULTISITE-STD-2026-20).
 *
 * @package WPSSS
 */

if (!defined('ABSPATH') && !defined('WENPAI_CORE_UNIT_TEST')) {
    exit;
}

if (!class_exists('Wpsss_Multisite_UI', false)) {

    final class Wpsss_Multisite_UI
    {
        public const NETWORK_SLUG = 'wpsss-network';
        public const SAVE_ACTION = 'wpsss_save_network';

        /** @var Wpsss_Plugin|null */
        private $plugin;

        public function __construct(?Wpsss_Plugin $plugin = null)
        {
            $this->plugin = $plugin;
        }

        public function register(): void
        {
            if (!function_exists('add_action')) {
                return;
            }
            add_action('network_admin_menu', [$this, 'register_network_menu']);
            add_action('network_admin_edit_' . self::SAVE_ACTION, [$this, 'handle_network_save']);
            add_action('admin_enqueue_scripts', [$this, 'enqueue_network_assets']);
        }

        public function register_network_menu(): void
        {
            $display = Wpsss_Ecosystem::display();
            if (class_exists('Wenpai_Admin_Menu', false)) {
                Wenpai_Admin_Menu::register([
                    'network' => true,
                    'slug' => self::NETWORK_SLUG,
                    'label' => $display['menu_label'],
                    'title' => $display['brand'],
                    'capability' => 'manage_network_options',
                    'render' => [$this, 'render_network_page'],
                ]);
                return;
            }
            if (function_exists('add_submenu_page')) {
                add_submenu_page(
                    'settings.php',
                    $display['brand'],
                    $display['menu_label'],
                    'manage_network_options',
                    self::NETWORK_SLUG,
                    [$this, 'render_network_page']
                );
            }
        }

        public function enqueue_network_assets(): void
        {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check.
            $page = isset($_GET['page']) ? sanitize_key((string) wp_unslash($_GET['page'])) : '';
            if ($page !== self::NETWORK_SLUG) {
                return;
            }
            if (function_exists('wenpai_admin_ui_boot')) {
                wenpai_admin_ui_boot();
            }
            if (class_exists('Wenpai_Admin_Loader', false)) {
                Wenpai_Admin_Loader::enqueue([
                    'full' => true,
                    'body' => 'wpsss-admin',
                ]);
            }
            if (defined('WPSSS_FILE') && defined('WPSSS_DIR') && function_exists('wp_enqueue_style')) {
                $base = plugin_dir_url(WPSSS_FILE);
                wp_enqueue_style('wpsss-admin', $base . 'assets/css/admin.css', ['wenpai-admin-ui'], (string) filemtime(WPSSS_DIR . 'assets/css/admin.css'));
                if (function_exists('wp_enqueue_script')) {
                    wp_enqueue_script('wpsss-admin-dom', $base . 'assets/js/admin-parts/01-dom-and-draft.js', [], (string) filemtime(WPSSS_DIR . 'assets/js/admin-parts/01-dom-and-draft.js'), true);
                    wp_enqueue_script('wpsss-admin', $base . 'assets/js/admin.js', ['wenpai-admin-ui', 'wpsss-admin-dom'], (string) filemtime(WPSSS_DIR . 'assets/js/admin.js'), true);
                }
            }
        }

        public static function network_settings_url(array $args = []): string
        {
            $query = array_merge(['page' => self::NETWORK_SLUG], $args);
            if (function_exists('network_admin_url') && function_exists('add_query_arg')) {
                return (string) add_query_arg($query, network_admin_url('settings.php'));
            }
            return 'settings.php?' . http_build_query($query);
        }

        /**
         * @return array<string, array{label: string, meta: string}>
         */
        public static function lock_catalog(): array
        {
            return [
                'driver' => ['label' => __('存储驱动', 'wpsss'), 'meta' => __('存储连接', 'wpsss')],
                'bucket' => ['label' => __('存储桶名', 'wpsss'), 'meta' => __('存储连接', 'wpsss')],
                'region' => ['label' => __('所在区域', 'wpsss'), 'meta' => __('存储连接', 'wpsss')],
                'endpoint' => ['label' => __('自定义接入端点', 'wpsss'), 'meta' => __('存储连接', 'wpsss')],
                'custom_domain' => ['label' => __('自定义加速域名', 'wpsss'), 'meta' => __('访问与前缀', 'wpsss')],
                'url_access' => ['label' => __('对象访问模式', 'wpsss'), 'meta' => __('访问与前缀', 'wpsss')],
                'object_prefix' => ['label' => __('对象路径前缀', 'wpsss'), 'meta' => __('访问与前缀', 'wpsss')],
                'force_multisite_prefix' => ['label' => __('强制多站点路径隔离', 'wpsss'), 'meta' => __('访问与前缀', 'wpsss')],
                'keep_local' => ['label' => __('本地备份保留', 'wpsss'), 'meta' => __('上传策略', 'wpsss')],
                'upload_thumbs' => ['label' => __('同时上传缩略图', 'wpsss'), 'meta' => __('上传策略', 'wpsss')],
                'origin_protect' => ['label' => __('原图样式保护', 'wpsss'), 'meta' => __('上传策略', 'wpsss')],
                'woo_policy' => ['label' => __('付费下载附件保护', 'wpsss'), 'meta' => __('上传策略', 'wpsss')],
            ];
        }

        public static function field_provenance(string $key): string
        {
            $consts = Wpsss_Multisite_Store::constant_map();
            if (isset($consts[$key]) && defined($consts[$key])) {
                return 'constant';
            }
            if (Wpsss_Multisite_Store::is_key_locked($key)) {
                return 'network_locked';
            }
            $local = function_exists('get_option') ? get_option(Wpsss_Options::OPTION_KEY, []) : [];
            if (is_array($local) && array_key_exists($key, $local) && (string) $local[$key] !== '') {
                $net = Wpsss_Options::get_network_options(false);
                if (!isset($net[$key]) || (string) $local[$key] !== (string) $net[$key]) {
                    return 'site_override';
                }
            }
            return 'network_default';
        }

        /**
         * @param string[] $keys
         * @return array{locked: int, inherited: int, overridden: int}
         */
        public static function provenance_summary(array $keys = []): array
        {
            $target = $keys !== [] ? $keys : array_keys(self::lock_catalog());
            $counts = ['locked' => 0, 'inherited' => 0, 'overridden' => 0];
            foreach ($target as $k) {
                $src = self::field_provenance((string) $k);
                if ($src === 'constant' || $src === 'network_locked') {
                    ++$counts['locked'];
                } elseif ($src === 'site_override') {
                    ++$counts['overridden'];
                } else {
                    ++$counts['inherited'];
                }
            }
            return $counts;
        }

        /**
         * @param string[] $keys
         */
        public static function render_scope_banner(bool $is_network, array $keys = []): void
        {
            if (!(function_exists('is_multisite') && is_multisite())) {
                return;
            }
            if (!class_exists('Wenpai_Admin_UI', false) || !method_exists('Wenpai_Admin_UI', 'multisite_scope_banner')) {
                return;
            }
            if ($is_network) {
                Wenpai_Admin_UI::multisite_scope_banner(['scope' => 'network']);
                return;
            }
            $summary = self::provenance_summary($keys);
            Wenpai_Admin_UI::multisite_scope_banner([
                'scope' => 'site',
                'locked_count' => $summary['locked'],
                'inherited_count' => $summary['inherited'],
                'network_url' => self::network_settings_url(),
            ]);
        }

        public static function provenance_badge_html(string $key): string
        {
            if ($key === '' || !(function_exists('is_multisite') && is_multisite())) {
                return '';
            }
            if (function_exists('is_network_admin') && is_network_admin()) {
                return '';
            }
            if (!class_exists('Wenpai_Admin_UI', false) || !method_exists('Wenpai_Admin_UI', 'field_provenance_badge_html')) {
                return '';
            }
            $source = self::field_provenance($key);
            $labels = [
                'constant' => __('由 wp-config.php 锁定', 'wpsss'),
                'network_locked' => __('全网锁定', 'wpsss'),
                'network_default' => __('继承全网', 'wpsss'),
                'site_override' => __('子站自定义', 'wpsss'),
            ];
            return Wenpai_Admin_UI::field_provenance_badge_html($source, [
                'label' => $labels[$source] ?? '',
                'field_key' => $key,
            ]);
        }

        public static function network_lock_toggle_html(string $key, bool $disabled = false): string
        {
            if ($key === '' || !class_exists('Wenpai_Admin_UI', false) || !method_exists('Wenpai_Admin_UI', 'network_lock_toggle_html')) {
                return '';
            }
            $locked = in_array($key, Wpsss_Multisite_Store::get_locked_keys(), true);
            return Wenpai_Admin_UI::network_lock_toggle_html(
                $key,
                $locked,
                '_wenpai_locked_keys[]',
                ['disabled' => $disabled]
            );
        }

        public function render_network_page(): void
        {
            if (!function_exists('current_user_can') || !current_user_can('manage_network_options')) {
                return;
            }
            $display = Wpsss_Ecosystem::display();
            $net = Wpsss_Options::get_network_options(false);
            $drivers = Wpsss_Options::driver_ids();
            $action_url = function_exists('network_admin_url')
                ? network_admin_url('edit.php?action=' . self::SAVE_ACTION)
                : 'edit.php?action=' . self::SAVE_ACTION;

            $help_url = !empty($display['help_url'])
                ? (string) $display['help_url']
                : (function_exists('admin_url') ? admin_url('options-general.php?page=wpsss&tab=help') : '');
            $shell = [
                'slug' => 'wpsss',
                'name' => $display['brand'],
                'mark_html' => Wpsss_Ecosystem::mark_html($display),
                'row_icon_style' => 'bare',
                'current' => 'network',
                'version' => Wpsss_Ecosystem::footer_plugin_name($display) . ' ' . (defined('WPSSS_VERSION') ? WPSSS_VERSION : ''),
                'whitelabel' => $display['whitelabel'],
                'doc_url' => $display['docs_url'],
                'doc_label' => __('使用文档', 'wpsss'),
                'help_url' => $help_url,
                'help_label' => __('帮助', 'wpsss'),
                'help_icon_html' => class_exists('Wpsss_Icons', false) ? Wpsss_Icons::svg('help') : '',
                'feedback_url' => $display['feedback_url'],
                'feedback_label' => __('反馈', 'wpsss'),
                'feedback_icon_html' => class_exists('Wpsss_Icons', false) ? Wpsss_Icons::svg('feedback') : '',
                'tabs' => [
                    ['id' => 'network', 'label' => __('网络', 'wpsss'), 'url' => self::network_settings_url()],
                ],
            ];

            Wenpai_Admin_Shell::open($shell);
            Wenpai_Admin_Shell::page_head(
                __('网络', 'wpsss'),
                __('统一管理共享存储桶、子站隔离与字段锁定。', 'wpsss'),
                Wenpai_Admin_UI::button_html([
                    'label' => __('保存设置', 'wpsss'),
                    'variant' => 'primary',
                    'type' => 'submit',
                    'form' => 'wpsss-network-form',
                ])
            );

            $wl = !empty($display['whitelabel']);
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status query flag.
            if (!empty($_GET['updated'])) {
                Wenpai_Admin_UI::notice(['level' => 'ok', 'text' => $wl ? __('多站点网络设置已保存。', 'wpsss') : __('文派多站点网络设置已保存。', 'wpsss')]);
            }

            echo '<div class="wenpai-stack">';
            self::render_scope_banner(true);

            echo '<form method="post" action="' . esc_url($action_url) . '" id="wpsss-network-form" class="wenpai-stack" data-wenpai-dirty-guard="1">';
            if (function_exists('wp_nonce_field')) {
                wp_nonce_field(self::SAVE_ACTION);
            }

            Wenpai_Admin_UI::card_open([
                'title' => $wl ? __('多站点策略与菜单可见性', 'wpsss') : __('文派多站点策略与菜单可见性', 'wpsss'),
                'icon' => 'layout',
            ]);

            echo Wenpai_Admin_UI::field_row_html([
                'id' => 'wpsss_net_enabled',
                'label' => __('启用全网默认配置', 'wpsss'),
                'tip' => __('开启后，各子站默认继承网络存储桶与区域设置。', 'wpsss'),
                'control_html' => Wenpai_Admin_Settings::switch_html([
                    'id' => 'wpsss_net_enabled',
                    'name' => 'wpsss_net[enabled]',
                    'checked' => $net['enabled'] === '1',
                    'value' => '1',
                    'off_value' => '0',
                ]),
            ]);
            echo Wenpai_Admin_UI::field_row_html([
                'id' => 'wpsss_net_allow_override',
                'label' => __('允许子站覆盖未锁定项', 'wpsss'),
                'tip' => __('开启后，子站管理员可独立修改未锁定配置；更换存储桶时须填写子站密钥。', 'wpsss'),
                'control_html' => Wenpai_Admin_Settings::switch_html([
                    'id' => 'wpsss_net_allow_override',
                    'name' => 'wpsss_net[allow_subsite_override]',
                    'checked' => $net['allow_subsite_override'] === '1',
                    'value' => '1',
                    'off_value' => '0',
                ]),
            ]);
            echo Wenpai_Admin_UI::field_row_html([
                'id' => 'wpsss_net_force_prefix',
                'label' => __('主站也启用独立路径隔离', 'wpsss'),
                'tip' => __('子站默认自动按站点编号隔离路径；开启此项后主站同样使用独立前缀。', 'wpsss'),
                'control_html' => Wenpai_Admin_Settings::switch_html([
                    'id' => 'wpsss_net_force_prefix',
                    'name' => 'wpsss_net[force_multisite_prefix]',
                    'checked' => $net['force_multisite_prefix'] === '1',
                    'value' => '1',
                    'off_value' => '0',
                ]) . ' ' . self::network_lock_toggle_html('force_multisite_prefix'),
            ]);

            if (method_exists('Wenpai_Admin_UI', 'network_hide_subsite_menu_row')) {
                Wenpai_Admin_UI::network_hide_subsite_menu_row([
                    'checked' => Wpsss_Multisite_Store::is_subsite_menu_hidden(),
                ]);
            }
            Wenpai_Admin_UI::card_close();

            Wenpai_Admin_UI::card_open([
                'title' => __('共享存储桶与字段锁定', 'wpsss'),
                'icon' => 'server',
            ]);

            $driver_opts = '';
            foreach ($drivers as $did => $dlabel) {
                $driver_opts .= '<option value="' . esc_attr($did) . '"' . selected($net['driver'], $did, false) . '>' . esc_html($dlabel) . '</option>';
            }
            echo Wenpai_Admin_UI::field_row_html([
                'id' => 'wpsss_net_driver',
                'label' => __('存储驱动', 'wpsss'),
                'control_html' => '<select name="wpsss_net[driver]" id="wpsss_net_driver">' . $driver_opts . '</select> ' . self::network_lock_toggle_html('driver'),
            ]);

            $text_rows = [
                'bucket' => [__('存储桶名', 'wpsss'), $net['bucket'], 'text', ''],
                'region' => [__('所在区域', 'wpsss'), $net['region'], 'text', 'oss-cn-hangzhou'],
                'custom_domain' => [__('自定义加速域名', 'wpsss'), $net['custom_domain'], 'url', ''],
                'object_prefix' => [__('对象路径前缀', 'wpsss'), $net['object_prefix'], 'text', 'wp-content/uploads'],
            ];
            foreach ($text_rows as $fk => $spec) {
                echo Wenpai_Admin_UI::field_row_html([
                    'id' => 'wpsss_net_' . $fk,
                    'label' => $spec[0],
                    'control_html' => '<input type="' . esc_attr($spec[2]) . '" name="wpsss_net[' . esc_attr($fk) . ']" id="wpsss_net_' . esc_attr($fk) . '" value="' . esc_attr((string) $spec[1]) . '" placeholder="' . esc_attr($spec[3]) . '" /> '
                        . self::network_lock_toggle_html($fk),
                ]);
            }

            echo Wenpai_Admin_UI::field_row_html([
                'id' => 'wpsss_net_access_key_id',
                'label' => __('访问密钥 ID', 'wpsss'),
                'desc' => __('留空保存时保持不变。', 'wpsss'),
                'control_html' => Wenpai_Admin_UI::secret_input_html([
                    'id' => 'wpsss_net_access_key_id',
                    'name' => 'wpsss_net[access_key_id]',
                    'saved' => $net['access_key_id'] !== '',
                    'placeholder' => $net['access_key_id'] !== '' ? __('已加密保存', 'wpsss') : '',
                ]),
            ]);
            echo Wenpai_Admin_UI::field_row_html([
                'id' => 'wpsss_net_access_key_secret',
                'label' => __('访问密钥 Secret', 'wpsss'),
                'desc' => __('留空保存时保持不变。', 'wpsss'),
                'control_html' => Wenpai_Admin_UI::secret_input_html([
                    'id' => 'wpsss_net_access_key_secret',
                    'name' => 'wpsss_net[access_key_secret]',
                    'saved' => $net['access_key_secret'] !== '',
                    'placeholder' => $net['access_key_secret'] !== '' ? __('已加密保存', 'wpsss') : '',
                ]),
            ]);

            Wenpai_Admin_UI::card_close();

            Wenpai_Admin_UI::savebar([
                'message' => __('有未保存的多站点策略更改', 'wpsss'),
                'submit_label' => __('保存设置', 'wpsss'),
            ]);

            echo '</form></div>';
            Wenpai_Admin_Shell::close($shell);
        }

        public function handle_network_save(): void
        {
            if (!function_exists('current_user_can') || !current_user_can('manage_network_options')) {
                if (function_exists('wp_die')) {
                    wp_die(esc_html__('权限不足。', 'wpsss'));
                }
                return;
            }
            if (function_exists('check_admin_referer')) {
                check_admin_referer(self::SAVE_ACTION);
            }

            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized inside Wpsss_Options::sanitize_network_options.
            $raw = isset($_POST['wpsss_net']) && is_array($_POST['wpsss_net']) ? wp_unslash($_POST['wpsss_net']) : [];
            Wpsss_Multisite_Store::save_network_values($raw);

            $locked = isset($_POST['_wenpai_locked_keys']) && is_array($_POST['_wenpai_locked_keys'])
                ? array_map('sanitize_key', wp_unslash($_POST['_wenpai_locked_keys']))
                : [];
            Wpsss_Multisite_Store::set_locked_keys($locked);

            $hide_menu = isset($_POST['_wenpai_hide_subsite_menu']) && (string) wp_unslash($_POST['_wenpai_hide_subsite_menu']) === '1';
            Wpsss_Multisite_Store::set_subsite_menu_hidden($hide_menu);

            $target = self::network_settings_url(['updated' => 'true']);
            if (function_exists('wp_safe_redirect')) {
                wp_safe_redirect($target);
            }
            if (!defined('WENPAI_CORE_UNIT_TEST')) {
                exit;
            }
        }
    }
}
