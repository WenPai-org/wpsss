<?php

if (!defined('ABSPATH') && !defined('WPSSS_TEST')) {
    exit;
}

require_once __DIR__ . '/admin/trait-wpsss-ecosystem-display.php';

/**
 * 文派生态标准数据总线联动（白标显示、D-54 统一诊断与 WPCY 服务页实时状态）。
 *
 * 仅上报版本、驱动类型与连接状态摘要，绝不暴露 AccessKey、Secret 或真实桶名。
 */
final class Wpsss_Ecosystem
{
    use Wpsss_Ecosystem_Display;

    /** @var Wpsss_Plugin|null */
    private $plugin;

    public function __construct(?Wpsss_Plugin $plugin = null)
    {
        $this->plugin = $plugin;
    }

    public function register(): void
    {
        if (!function_exists('add_filter')) {
            return;
        }
        add_filter('wenpai_site_diagnostics', [$this, 'filter_site_diagnostics']);
        add_filter('wenpai_admin_ui_site_diagnostics', [$this, 'filter_site_diagnostics']);
        add_filter('wpcy_service_status', [$this, 'filter_service_status'], 10, 2);
    }

    /**
     * Filter `wenpai_site_diagnostics` / `wenpai_admin_ui_site_diagnostics`：向文派叶子帮助页统一诊断汇总上报 WPSSS 状态（D-54）。
     *
     * @param mixed $entries
     * @return array<int|string, mixed>
     */
    public function filter_site_diagnostics($entries): array
    {
        $list = is_array($entries) ? $entries : [];
        $snap = $this->status_snapshot();
        $display = self::display();
        $list['wpsss'] = [
            'slug' => 'wpsss',
            'label' => $display['brand'],
            'plugin_name' => self::footer_plugin_name($display),
            'version' => defined('WPSSS_VERSION') ? (string) constant('WPSSS_VERSION') : '',
            'summary' => $snap['diag_summary'],
        ];
        return $list;
    }

    /**
     * Filter `wpcy_service_status`：向文派叶子服务页回报键名 `storage` 的实时状态。
     *
     * @param mixed $reports
     * @param mixed $settings
     * @return array<string, mixed>
     */
    public function filter_service_status($reports, $settings = []): array
    {
        unset($settings);
        $list = is_array($reports) ? $reports : [];
        $snap = $this->status_snapshot();
        $list['storage'] = [
            'summary' => $snap['service_summary'],
            'pill' => $snap['configured'] ? __('已连接', 'wpsss') : __('待配置', 'wpsss'),
            'state' => $snap['configured'] ? 'ok' : 'warn',
            'action_label' => $snap['configured'] ? __('打开设置', 'wpsss') : __('配置存储桶', 'wpsss'),
            'action_url' => self::settings_url(),
        ];
        return $list;
    }

    /**
     * 生成帮助页 `Wenpai_Admin_UI::help_page()` 使用的环境与支持信息摘要（不含密钥与真桶名）。
     *
     * @return array<string, mixed>
     */
    public function diagnostics_card(): array
    {
        $snap = $this->status_snapshot();
        $display = self::display();
        $diag_name = self::footer_plugin_name($display);
        $version = defined('WPSSS_VERSION') ? (string) constant('WPSSS_VERSION') : '';
        $wp_ver = self::wp_version();
        $runtime = sprintf('WP %s / PHP %s', $wp_ver, PHP_VERSION);

        $items = [
            [
                'label' => __('当前版本', 'wpsss'),
                'value' => $version,
            ],
            [
                'label' => 'WordPress / PHP',
                'value' => $runtime,
            ],
            [
                'label' => __('存储驱动', 'wpsss'),
                'value' => $snap['driver_label'],
            ],
            [
                'label' => __('连接状态', 'wpsss'),
                'value' => $snap['configured'] ? $snap['access_label'] : __('待配置', 'wpsss'),
                'tone' => $snap['configured'] ? 'ok' : 'warn',
            ],
            [
                'label' => __('本地备份', 'wpsss'),
                'value' => $snap['keep_local'] ? __('已开启', 'wpsss') : __('未开启', 'wpsss'),
            ],
        ];

        $copy_lines = [
            'Plugin: ' . $diag_name . ' ' . $version,
            'Runtime: ' . $runtime,
            'Driver: ' . $snap['driver_label'],
            'Status: ' . $snap['diag_summary'],
            'Keep Local: ' . ($snap['keep_local'] ? 'on' : 'off'),
        ];

        return [
            'title' => __('环境与支持信息', 'wpsss'),
            'desc' => __('提交排查时可一键复制以下摘要', 'wpsss'),
            'meta' => sprintf('%1$s %2$s · PHP %3$s', $diag_name, $version, PHP_VERSION),
            'icon' => 'info',
            'items' => $items,
            'copy_text' => implode("\n", $copy_lines),
            'note' => __('仅包含版本号、存储驱动与连接摘要，不含访问密钥或桶名。', 'wpsss'),
        ];
    }

    /**
     * 获取直达 WPSSS 设置页的后台 URL。
     */
    public static function settings_url(): string
    {
        if (class_exists('Wenpai_Admin_Menu', false) && method_exists('Wenpai_Admin_Menu', 'url')) {
            return (string) Wenpai_Admin_Menu::url('wpsss', ['tab' => 'settings']);
        }
        if (function_exists('admin_url')) {
            if (function_exists('add_query_arg')) {
                return (string) add_query_arg(
                    ['page' => 'wpsss', 'tab' => 'settings'],
                    admin_url('options-general.php')
                );
            }
            return (string) admin_url('options-general.php?page=wpsss&tab=settings');
        }
        return '';
    }

    /**
     * @return array{
     *     configured: bool,
     *     driver_id: string,
     *     driver_label: string,
     *     access_label: string,
     *     keep_local: bool,
     *     diag_summary: string,
     *     service_summary: string
     * }
     */
    private function status_snapshot(): array
    {
        $opts = class_exists('Wpsss_Options') ? Wpsss_Options::get() : [];
        $driver_id = (string) ($opts['driver'] ?? 'aliyun-oss');
        $drivers = class_exists('Wpsss_Options') ? Wpsss_Options::driver_ids() : [];
        $driver_label = (string) ($drivers[$driver_id] ?? $driver_id);

        $configured = false;
        if ($this->plugin !== null) {
            $active = $this->plugin->active_driver();
            $driver_label = $active->label();
            $configured = $active->is_configured($opts);
        } elseif (function_exists('wpsss_is_available')) {
            $configured = wpsss_is_available();
        }

        $url_access = (($opts['url_access'] ?? 'public') === 'signed') ? 'signed' : 'public';
        $has_custom_domain = trim((string) ($opts['custom_domain'] ?? '')) !== '';
        if ($url_access === 'signed') {
            $access_label = __('签名访问', 'wpsss');
        } elseif ($has_custom_domain) {
            $access_label = __('自定义域名', 'wpsss');
        } else {
            $access_label = __('默认域名', 'wpsss');
        }

        $keep_local = (($opts['keep_local'] ?? '1') === '1');
        $diag_summary = $configured
            ? sprintf(__('%1$s · 已连接（%2$s）', 'wpsss'), $driver_label, $access_label)
            : sprintf(__('%s · 待配置', 'wpsss'), $driver_label);

        $service_summary = $configured
            ? sprintf(
                __('%1$s · %2$s · 本地备份%3$s', 'wpsss'),
                $driver_label,
                $access_label,
                $keep_local ? __('已开启', 'wpsss') : __('未开启', 'wpsss')
            )
            : sprintf(__('当前驱动 %s，尚未完成存储桶与密钥配置', 'wpsss'), $driver_label);

        return [
            'configured' => $configured,
            'driver_id' => $driver_id,
            'driver_label' => $driver_label,
            'access_label' => $access_label,
            'keep_local' => $keep_local,
            'diag_summary' => $diag_summary,
            'service_summary' => $service_summary,
        ];
    }

    private static function wp_version(): string
    {
        if (isset($GLOBALS['wp_version']) && is_string($GLOBALS['wp_version']) && $GLOBALS['wp_version'] !== '') {
            return $GLOBALS['wp_version'];
        }
        if (function_exists('get_bloginfo')) {
            $ver = (string) get_bloginfo('version');
            if ($ver !== '' && strpos($ver, 'http') !== 0) {
                return $ver;
            }
        }
        return __('未知', 'wpsss');
    }
}
