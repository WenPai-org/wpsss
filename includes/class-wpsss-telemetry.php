<?php
/**
 * D-54 Help Page opt-in zero-PII UsageBeacon & SuiteRegistrar controller for WPSSS.
 *
 * @package WPSSS
 */

if (!defined('ABSPATH') && !defined('WENPAI_CORE_UNIT_TEST')) {
    exit;
}

if (!class_exists('Wpsss_Telemetry', false)) {

    final class Wpsss_Telemetry
    {
        public const OPT_IN_OPTION = 'wpsss_telemetry_opt_in';
        public const POST_ACTION = 'wpsss_save_telemetry';
        public const NONCE_ACTION = 'wpsss_telemetry_opt_in';
        public const ENDPOINT_URL = 'https://updates.wenpai.net/api/v1/telemetry';
        public const CRON_HOOK = 'wenpai_core_usage_beacon_wpsss';

        /** @var bool */
        private static $initialized = false;

        public static function init(): void
        {
            if (self::$initialized || !function_exists('add_action')) {
                return;
            }
            add_action('admin_post_' . self::POST_ACTION, [__CLASS__, 'handle_post_save']);
            self::$initialized = true;
        }

        public static function reset_for_tests(): void
        {
            self::$initialized = false;
        }

        public static function is_opted_in(): bool
        {
            $val = function_exists('get_option') ? get_option(self::OPT_IN_OPTION, false) : false;
            if (is_bool($val)) {
                return $val;
            }
            if (is_int($val)) {
                return $val === 1;
            }
            if (is_string($val)) {
                return in_array(strtolower(trim($val)), ['1', 'true', 'yes', 'on'], true);
            }
            return false;
        }

        public static function set_opt_in(bool $enabled): bool
        {
            if (function_exists('update_option')) {
                update_option(self::OPT_IN_OPTION, $enabled ? 1 : 0, false);
            }
            if (class_exists('\WenPai\PluginCore\Ecosystem\EcoServiceGuard') && class_exists('\WenPai\PluginCore\Telemetry\UsageBeacon')) {
                (new \WenPai\PluginCore\Ecosystem\EcoServiceGuard('wpsss', [\WenPai\PluginCore\Telemetry\UsageBeacon::SERVICE_ID]))
                    ->set_service_enabled(\WenPai\PluginCore\Telemetry\UsageBeacon::SERVICE_ID, $enabled);
            }
            if (class_exists('\WenPai\PluginCore\Ecosystem\SuiteRegistrar')) {
                $beacon = \WenPai\PluginCore\Ecosystem\SuiteRegistrar::beacon('wpsss');
                if ($beacon !== null) {
                    $beacon->register_cron();
                }
            }
            return true;
        }

        public static function register_suite(): bool
        {
            if (!class_exists('\WenPai\PluginCore\Ecosystem\SuiteRegistrar')) {
                $loader = dirname(__DIR__) . '/lib/wenpai-admin-ui/core/load.php';
                if (is_readable($loader)) {
                    require_once $loader;
                }
            }
            if (!class_exists('\WenPai\PluginCore\Ecosystem\SuiteRegistrar')) {
                return false;
            }
            \WenPai\PluginCore\Ecosystem\SuiteRegistrar::register([
                'slug' => 'wpsss',
                'name' => (function_exists('did_action') && did_action('init')) ? __('文派智储', 'wpsss') : '文派智储',
                'plugin_name' => 'WPSSS',
                'version' => defined('WPSSS_VERSION') ? (string) WPSSS_VERSION : '',
                'homepage_url' => 'https://wpcy.com/wpsss',
                'docs_url' => defined('WPSSS_DOCS_URL') ? (string) WPSSS_DOCS_URL : 'https://wpcy.com/document',
                'support_url' => defined('WPSSS_SUPPORT_URL') ? (string) WPSSS_SUPPORT_URL : 'https://meta.cyberforums.com/c/wenpai-org/2',
                'multisite_profile' => 'M1',
                'store' => class_exists('Wpsss_Multisite_Store', false) ? Wpsss_Multisite_Store::store() : null,
                'diagnostics' => [__CLASS__, 'diagnostics_payload'],
                'status' => [__CLASS__, 'suite_status_payload'],
                'telemetry' => self::beacon_spec(),
            ]);
            return true;
        }

        /**
         * @return array<string, mixed>
         */
        public static function beacon_spec(): array
        {
            return [
                'endpoint' => self::ENDPOINT_URL,
                'opt_in_option' => self::OPT_IN_OPTION,
                'features_callback' => [__CLASS__, 'enabled_features'],
            ];
        }

        /**
         * @return string[]
         */
        public static function enabled_features(): array
        {
            $opts = class_exists('Wpsss_Options', false) ? Wpsss_Options::get() : [];
            $driver = sanitize_key((string) ($opts['driver'] ?? 'aliyun-oss'));
            $features = [];
            if ($driver !== '') {
                $features[] = 'driver_' . str_replace('-', '_', $driver);
            }
            if (($opts['keep_local'] ?? '1') === '1') {
                $features[] = 'keep_local';
            }
            if (trim((string) ($opts['custom_domain'] ?? '')) !== '') {
                $features[] = 'custom_domain';
            }
            if (($opts['url_access'] ?? 'public') === 'signed') {
                $features[] = 'signed_access';
            }
            if (($opts['origin_protect'] ?? '0') === '1') {
                $features[] = 'origin_protect';
            }
            if (function_exists('is_multisite') && is_multisite()) {
                $features[] = 'multisite_m1';
            }
            return $features;
        }

        /**
         * @return array<string, mixed>
         */
        public static function diagnostics_payload(): array
        {
            $opts = class_exists('Wpsss_Options', false) ? Wpsss_Options::get() : [];
            $driver = (string) ($opts['driver'] ?? 'aliyun-oss');
            $drivers = class_exists('Wpsss_Options', false) ? Wpsss_Options::driver_ids() : [];
            $label = (string) ($drivers[$driver] ?? $driver);
            $configured = function_exists('wpsss_is_available') && wpsss_is_available();
            return [
                'version' => defined('WPSSS_VERSION') ? (string) WPSSS_VERSION : '',
                'health' => $configured ? 'ok' : 'warn',
                'summary' => $configured
                    ? sprintf(__('%s · 已连接', 'wpsss'), $label)
                    : sprintf(__('%s · 待配置', 'wpsss'), $label),
                'details' => [
                    'driver' => $driver,
                    'configured' => $configured,
                    'keep_local' => (($opts['keep_local'] ?? '1') === '1'),
                ],
            ];
        }

        /**
         * @return array<string, string>
         */
        public static function suite_status_payload(): array
        {
            $diag = self::diagnostics_payload();
            $ok = ($diag['health'] ?? 'warn') === 'ok';
            return [
                'status' => $ok ? 'ok' : 'warn',
                'summary' => (string) ($diag['summary'] ?? ''),
                'action_label' => $ok ? __('打开设置', 'wpsss') : __('配置存储桶', 'wpsss'),
                'action_url' => class_exists('Wpsss_Ecosystem', false) ? Wpsss_Ecosystem::settings_url() : '',
            ];
        }

        /**
         * @param array<string, mixed> $display
         * @return array<string, mixed>
         */
        public static function help_page_config(array $display, bool $is_network = false): array
        {
            unset($is_network);
            $action_url = function_exists('admin_url') ? admin_url('admin-post.php') : 'admin-post.php';
            $nonce = function_exists('wp_create_nonce') ? wp_create_nonce(self::NONCE_ACTION) : '';
            return [
                'enabled' => self::is_opted_in(),
                'option_name' => self::OPT_IN_OPTION,
                'action_url' => $action_url,
                'ajax_action' => self::POST_ACTION,
                'nonce' => $nonce,
                'nonce_name' => '_wpnonce',
                'endpoint_label' => 'updates.wenpai.net',
                'whitelabel' => !empty($display['whitelabel']),
                'hide_links' => !empty($display['hide_links']),
            ];
        }

        public static function handle_post_save(): void
        {
            if (!function_exists('current_user_can') || !current_user_can('manage_options')) {
                if (function_exists('wp_die')) {
                    wp_die(esc_html__('权限不足。', 'wpsss'));
                }
                return;
            }
            if (function_exists('check_admin_referer')) {
                check_admin_referer(self::NONCE_ACTION);
            }
            $raw = isset($_POST[self::OPT_IN_OPTION])
                ? sanitize_text_field(wp_unslash((string) $_POST[self::OPT_IN_OPTION]))
                : '0';
            $enabled = in_array(strtolower(trim($raw)), ['1', 'true', 'yes', 'on'], true);
            self::set_opt_in($enabled);

            $target = class_exists('Wenpai_Admin_Menu', false) && method_exists('Wenpai_Admin_Menu', 'url')
                ? (string) Wenpai_Admin_Menu::url('wpsss', ['tab' => 'help', 'settings-updated' => 'true'])
                : (function_exists('admin_url') ? admin_url('options-general.php?page=wpsss&tab=help&settings-updated=true') : 'options-general.php?page=wpsss&tab=help');

            if (function_exists('wp_safe_redirect')) {
                wp_safe_redirect($target);
            }
            if (!defined('WENPAI_CORE_UNIT_TEST')) {
                exit;
            }
        }
    }
}
