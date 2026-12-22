<?php
/**
 * Multisite M1 store bridge for WPSSS (MULTISITE-STD-2026-20).
 *
 * Bridges WenPai\PluginCore\Storage\MultisiteOptionStore (MODE_NETWORK_DEFAULT_SITE_OVERRIDE)
 * with Wpsss_Options (wpsss_options / wpsss_network_options) while keeping 100% single-site
 * and encrypted-credential backward compatibility.
 *
 * @package WPSSS
 */

if (!defined('ABSPATH') && !defined('WENPAI_CORE_UNIT_TEST')) {
    exit;
}

if (!class_exists('Wpsss_Multisite_Store', false)) {

    final class Wpsss_Multisite_Store
    {
        public const STORE_OPTION = 'wpsss_ms_store';

        /** @var \WenPai\PluginCore\Storage\MultisiteOptionStore|null */
        private static $store = null;

        /** @var bool */
        private static $hooks_registered = false;

        /** @var bool */
        private static $cleanup_registered = false;

        public static function init(): void
        {
            if (!self::$hooks_registered && function_exists('add_filter')) {
                add_filter('pre_update_option_' . Wpsss_Options::OPTION_KEY, [__CLASS__, 'enforce_subsite_save'], 10, 2);
                self::$hooks_registered = true;
            }
            if (function_exists('is_multisite') && is_multisite()) {
                self::register_cleanup_hook();
            }
        }

        /**
         * @return string[]
         */
        public static function secret_keys(): array
        {
            return ['access_key_id', 'access_key_secret'];
        }

        /**
         * @return array<string, string>
         */
        public static function constant_map(): array
        {
            return [
                'driver' => 'WPSSS_DRIVER',
                'bucket' => 'WPSSS_BUCKET',
                'region' => 'WPSSS_REGION',
                'endpoint' => 'WPSSS_ENDPOINT',
                'custom_domain' => 'WPSSS_CUSTOM_DOMAIN',
                'force_multisite_prefix' => 'WPSSS_FORCE_MULTISITE_PREFIX',
            ];
        }

        /**
         * @return string[]
         */
        public static function connection_lock_keys(): array
        {
            return [
                'driver', 'bucket', 'region', 'origin_region', 'endpoint',
                's3_preset', 'force_path_style', 'app_id', 'access_key_id',
                'access_key_secret', 'oss_auth', 'oss_ram_role', 'oss_signature',
                'url_access', 'signed_ttl', 'use_internal',
            ];
        }

        public static function store(bool $fresh = false): ?\WenPai\PluginCore\Storage\MultisiteOptionStore
        {
            if (!class_exists('\WenPai\PluginCore\Storage\MultisiteOptionStore')) {
                $loader = dirname(__DIR__) . '/lib/wenpai-admin-ui/core/load.php';
                if (is_readable($loader)) {
                    require_once $loader;
                }
                if (!class_exists('\WenPai\PluginCore\Storage\MultisiteOptionStore') && function_exists('wenpai_plugin_core_boot')) {
                    wenpai_plugin_core_boot();
                }
            }
            if (!class_exists('\WenPai\PluginCore\Storage\MultisiteOptionStore')) {
                return null;
            }
            if ($fresh || self::$store === null) {
                self::$store = new \WenPai\PluginCore\Storage\MultisiteOptionStore(
                    'wpsss',
                    self::STORE_OPTION,
                    \WenPai\PluginCore\Storage\MultisiteOptionStore::MODE_NETWORK_DEFAULT_SITE_OVERRIDE,
                    [
                        'defaults' => Wpsss_Options::defaults(),
                        'constant_map' => self::constant_map(),
                        'autoload' => false,
                        'lock_meta_key' => '_network_locked',
                    ]
                );
            }
            return self::$store;
        }

        public static function reset_for_tests(): void
        {
            self::$store = null;
            self::$hooks_registered = false;
            self::$cleanup_registered = false;
        }

        public static function register_cleanup_hook(): void
        {
            if (self::$cleanup_registered) {
                return;
            }
            $store = self::store();
            if ($store !== null) {
                $store->register_site_delete_cleanup([__CLASS__, 'cleanup_deleted_site_extras']);
                self::$cleanup_registered = true;
            }
        }

        public static function cleanup_deleted_site_extras(int $blog_id): void
        {
            if ($blog_id <= 0) {
                return;
            }
            $keys = [
                Wpsss_Options::OPTION_KEY,
                Wpsss_Options::OWN_URL_FLAG,
                'wpsss_history',
                self::STORE_OPTION,
                'wpsss_telemetry_opt_in',
                '_wpsss_demo_backup',
                '_wpsss_demo_state',
                '_wpsss_demo_stats',
            ];
            if (class_exists('\WenPai\PluginCore\Storage\OptionMergeHelper')) {
                \WenPai\PluginCore\Storage\OptionMergeHelper::delete_site_options_for_blog($blog_id, $keys);
            } elseif (function_exists('delete_blog_option')) {
                foreach ($keys as $k) {
                    delete_blog_option($blog_id, $k);
                }
            }
        }

        public static function is_subsite_menu_hidden(): bool
        {
            $store = self::store();
            if ($store !== null) {
                return $store->is_subsite_menu_hidden();
            }
            if (!(function_exists('is_multisite') && is_multisite()) || !function_exists('get_site_option')) {
                return false;
            }
            return (bool) get_site_option('wenpai_core_hide_subsite_menu_wpsss', false);
        }

        public static function should_hide_subsite_menu(): bool
        {
            if (!(function_exists('is_multisite') && is_multisite())) {
                return false;
            }
            $store = self::store();
            return $store !== null && $store->should_hide_subsite_menu();
        }

        /**
         * @return bool|\WP_Error
         */
        public static function set_subsite_menu_hidden(bool $hidden)
        {
            $store = self::store();
            if ($store !== null) {
                return $store->set_subsite_menu_hidden($hidden);
            }
            if (!function_exists('current_user_can') || !current_user_can('manage_network_options')) {
                return false;
            }
            return function_exists('update_site_option') && (bool) update_site_option('wenpai_core_hide_subsite_menu_wpsss', $hidden);
        }

        /**
         * @return string[]
         */
        public static function get_locked_keys(): array
        {
            if (!(function_exists('is_multisite') && is_multisite())) {
                return [];
            }
            $raw_net = Wpsss_Options::get_network_raw();
            $store = self::store();
            $ms_raw = $store !== null ? $store->read_raw(true) : [];

            $net_enabled = Wpsss_Options::is_network_config_enabled($raw_net)
                || (!empty($ms_raw['enabled']) && (string) $ms_raw['enabled'] === '1');
            if (!$net_enabled) {
                return [];
            }

            $all_keys = array_keys(Wpsss_Options::defaults());
            $explicit = [];
            if (isset($ms_raw['_network_locked']) && is_array($ms_raw['_network_locked'])) {
                if (in_array('*', $ms_raw['_network_locked'], true)) {
                    return $all_keys;
                }
                $explicit = array_values(array_intersect($all_keys, array_map('strval', $ms_raw['_network_locked'])));
            }

            $allow_override = !empty($raw_net['allow_subsite_override']) && (string) $raw_net['allow_subsite_override'] !== '0';
            $locked = $explicit;
            if (!$allow_override && $raw_net !== []) {
                $locked = array_merge($locked, self::connection_lock_keys());
            }
            if (!empty($raw_net['force_multisite_prefix']) && (string) $raw_net['force_multisite_prefix'] !== '0') {
                $locked[] = 'force_multisite_prefix';
            }

            return array_values(array_unique(array_intersect($all_keys, $locked)));
        }

        /**
         * @param array<int, string> $keys
         * @return bool|\WP_Error
         */
        public static function set_locked_keys(array $keys)
        {
            $all_keys = array_keys(Wpsss_Options::defaults());
            $clean = array_values(array_unique(array_intersect($all_keys, array_map('strval', $keys))));
            $store = self::store();
            if ($store !== null) {
                return $store->set_network_locked_keys($clean);
            }
            return false;
        }

        public static function is_key_locked(string $key): bool
        {
            $consts = self::constant_map();
            if (isset($consts[$key]) && defined($consts[$key])) {
                return true;
            }
            return in_array($key, self::get_locked_keys(), true);
        }

        /**
         * @param array<string, mixed> $values
         * @return bool|\WP_Error
         */
        public static function save_network_values(array $values)
        {
            Wpsss_Options::save_network_options($values);

            $non_secret = array_diff_key(
                array_intersect_key($values, Wpsss_Options::defaults()),
                array_flip(self::secret_keys())
            );
            $non_secret['enabled'] = (!empty($values['enabled']) && (string) $values['enabled'] !== '0') ? '1' : '0';

            $store = self::store();
            if ($store !== null) {
                return $store->save($non_secret, true);
            }
            return true;
        }

        /**
         * @param mixed $new_value
         * @param mixed $old_value
         * @return mixed
         */
        public static function enforce_subsite_save($new_value, $old_value)
        {
            if (class_exists('Wpsss_Demo_Fixtures', false) && Wpsss_Demo_Fixtures::is_restoring()) {
                return $new_value;
            }
            if (!(function_exists('is_multisite') && is_multisite())) {
                return $new_value;
            }
            if (function_exists('is_network_admin') && is_network_admin()) {
                return $new_value;
            }
            if (!is_array($new_value)) {
                return $new_value;
            }
            $old_arr = is_array($old_value) ? $old_value : [];
            foreach (array_keys($new_value) as $k) {
                $k_str = (string) $k;
                if (self::is_key_locked($k_str)) {
                    if (array_key_exists($k_str, $old_arr)) {
                        $new_value[$k_str] = $old_arr[$k_str];
                    } else {
                        unset($new_value[$k_str]);
                    }
                }
            }
            $store = self::store();
            if ($store !== null) {
                $mirror = array_diff_key($new_value, array_flip(self::secret_keys()));
                $store->save($mirror, false);
            }
            return $new_value;
        }
    }
}
