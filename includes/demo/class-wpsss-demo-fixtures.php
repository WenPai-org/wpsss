<?php
/**
 * Standard Demo-Data Fixture Pack for WPSSS (DEMO-STD-2026-21).
 *
 * @package WPSSS
 */

if (!defined('ABSPATH') && !defined('WENPAI_CORE_UNIT_TEST')) {
    exit;
}

if (!class_exists('Wpsss_Demo_Fixtures', false)) {

    final class Wpsss_Demo_Fixtures
    {
        public const BACKUP_OPTION = '_wpsss_demo_backup';
        public const STATE_OPTION = '_wpsss_demo_state';
        public const STATS_OPTION = '_wpsss_demo_stats';
        public const ALLOWED_STATES = ['empty', 'demo', 'error', 'multisite'];
        public const MISSING_MARKER = '__wpsss_demo_missing__';

        /** @var bool */
        private static $restoring = false;

        public static function is_restoring(): bool
        {
            return self::$restoring;
        }

        /**
         * @return true|\WP_Error
         */
        public static function check_environment_guard(bool $allow_prod = false)
        {
            $env = function_exists('wp_get_environment_type') ? (string) wp_get_environment_type() : 'local';
            if ($env === 'production' && !$allow_prod) {
                return new \WP_Error(
                    'wpsss_demo_prod_blocked',
                    __('当前站点环境为 production，禁止直接写入演示数据；如确需执行，请显式传入 --allow-prod。', 'wpsss')
                );
            }
            return true;
        }

        /**
         * @return array<string, mixed>|\WP_Error
         */
        public static function seed(string $state = 'demo', bool $allow_prod = false)
        {
            $guard = self::check_environment_guard($allow_prod);
            if (function_exists('is_wp_error') && is_wp_error($guard)) {
                return $guard;
            }

            $clean_state = strtolower(trim($state));
            if (!in_array($clean_state, self::ALLOWED_STATES, true)) {
                return new \WP_Error(
                    'wpsss_demo_invalid_state',
                    sprintf(__('无效的演示状态，支持：%s', 'wpsss'), implode(', ', self::ALLOWED_STATES))
                );
            }

            self::ensure_backup_snapshot($clean_state === 'multisite');

            $fixture = Wpsss_Demo_Catalog::fixture_for_state($clean_state);
            update_option(Wpsss_Options::OPTION_KEY, $fixture['site_options']);
            update_option(Wpsss_Telemetry::OPT_IN_OPTION, 0, false);

            if ($clean_state === 'multisite') {
                self::apply_multisite_fixture($fixture);
            }

            update_option(self::STATE_OPTION, ['state' => $clean_state, 'seeded_at' => gmdate('c')], false);
            update_option(self::STATS_OPTION, $fixture['stats'], false);

            return self::status();
        }

        /**
         * @return array<string, mixed>|\WP_Error
         */
        public static function reset(bool $allow_prod = false)
        {
            $guard = self::check_environment_guard($allow_prod);
            if (function_exists('is_wp_error') && is_wp_error($guard)) {
                return $guard;
            }

            $backup = get_option(self::BACKUP_OPTION, self::MISSING_MARKER);
            self::$restoring = true;
            try {
                if (is_array($backup)) {
                    if (isset($backup['network']) && is_array($backup['network']) && function_exists('update_site_option')) {
                        self::restore_option_map($backup['network'], true);
                    }
                    if (isset($backup['site']) && is_array($backup['site'])) {
                        self::restore_option_map($backup['site'], false);
                    }
                    if (isset($backup['blog_2']) && is_array($backup['blog_2']) && self::has_blog(2)) {
                        switch_to_blog(2);
                        try {
                            self::restore_option_map($backup['blog_2'], false);
                        } finally {
                            restore_current_blog();
                        }
                    }
                }
            } finally {
                self::$restoring = false;
            }

            $demo_keys = [self::BACKUP_OPTION, self::STATE_OPTION, self::STATS_OPTION];
            foreach ($demo_keys as $dk) {
                delete_option($dk);
            }
            if (self::has_blog(2)) {
                switch_to_blog(2);
                try {
                    foreach ($demo_keys as $dk) {
                        delete_option($dk);
                    }
                } finally {
                    restore_current_blog();
                }
            }

            Wpsss_Multisite_Store::reset_for_tests();
            return self::status();
        }

        /**
         * @return array{active: bool, state: string, has_backup: bool, environment: string, is_multisite: bool, seeded_at: string}
         */
        public static function status(): array
        {
            $meta = get_option(self::STATE_OPTION, self::MISSING_MARKER);
            $backup = get_option(self::BACKUP_OPTION, self::MISSING_MARKER);
            $has_meta = is_array($meta) && !empty($meta['state']);
            $env = function_exists('wp_get_environment_type') ? (string) wp_get_environment_type() : 'local';

            return [
                'active' => $has_meta,
                'state' => $has_meta ? (string) $meta['state'] : 'none',
                'has_backup' => is_array($backup),
                'environment' => $env,
                'is_multisite' => function_exists('is_multisite') && is_multisite(),
                'seeded_at' => ($has_meta && isset($meta['seeded_at'])) ? (string) $meta['seeded_at'] : '',
            ];
        }

        /**
         * @param array<string, mixed>|null $real_stats
         * @return array<string, mixed>|null
         */
        public static function overlay_stats(?array $real_stats = null): ?array
        {
            $demo = function_exists('get_option') ? get_option(self::STATS_OPTION, false) : false;
            if (!is_array($demo) || !isset($demo['total'])) {
                return $real_stats;
            }
            return [
                'total' => (int) ($demo['total'] ?? 0),
                'offloaded' => (int) ($demo['offloaded'] ?? 0),
                'pending' => (int) ($demo['pending'] ?? 0),
                'failed' => (int) ($demo['failed'] ?? 0),
                'offloaded_bytes' => (int) ($demo['offloaded_bytes'] ?? 0),
            ];
        }

        /**
         * @return array<string, mixed>|null
         */
        public static function overlay_doctor(): ?array
        {
            $demo = function_exists('get_option') ? get_option(self::STATS_OPTION, false) : false;
            if (!is_array($demo) || !isset($demo['doctor']) || !is_array($demo['doctor'])) {
                return null;
            }
            return $demo['doctor'];
        }

        /**
         * @return array{level: string, text: string}|null
         */
        public static function active_notice(): ?array
        {
            $demo = function_exists('get_option') ? get_option(self::STATS_OPTION, false) : false;
            if (!is_array($demo) || empty($demo['notice_text'])) {
                return null;
            }
            return [
                'level' => !empty($demo['notice_level']) ? (string) $demo['notice_level'] : 'error',
                'text' => (string) $demo['notice_text'],
            ];
        }

        private static function ensure_backup_snapshot(bool $include_network): void
        {
            if (is_array(get_option(self::BACKUP_OPTION, self::MISSING_MARKER))) {
                return;
            }
            $snapshot = [
                'captured_at' => gmdate('c'),
                'site' => self::capture_option_map(Wpsss_Demo_Catalog::tracked_site_options(), false),
            ];
            $is_ms = function_exists('is_multisite') && is_multisite();
            if (($is_ms || $include_network) && function_exists('get_site_option')) {
                $snapshot['network'] = self::capture_option_map(Wpsss_Demo_Catalog::tracked_network_options(), true);
            }
            if (self::has_blog(2)) {
                switch_to_blog(2);
                try {
                    $snapshot['blog_2'] = self::capture_option_map(Wpsss_Demo_Catalog::tracked_site_options(), false);
                } finally {
                    restore_current_blog();
                }
            }
            update_option(self::BACKUP_OPTION, $snapshot, false);
        }

        /**
         * @param string[] $keys
         * @return array<string, array{exists: bool, value: mixed}>
         */
        private static function capture_option_map(array $keys, bool $is_network): array
        {
            $map = [];
            foreach ($keys as $key) {
                $val = $is_network ? get_site_option($key, self::MISSING_MARKER) : get_option($key, self::MISSING_MARKER);
                $map[$key] = [
                    'exists' => $val !== self::MISSING_MARKER,
                    'value' => $val !== self::MISSING_MARKER ? $val : null,
                ];
            }
            return $map;
        }

        /**
         * @param array<string, array{exists: bool, value: mixed}> $map
         */
        private static function restore_option_map(array $map, bool $is_network): void
        {
            foreach ($map as $key => $entry) {
                if (!empty($entry['exists'])) {
                    $is_network ? update_site_option($key, $entry['value']) : update_option($key, $entry['value']);
                } elseif ($is_network && function_exists('delete_site_option')) {
                    delete_site_option($key);
                } else {
                    delete_option($key);
                }
            }
        }

        /**
         * @param array<string, mixed> $fixture
         */
        private static function apply_multisite_fixture(array $fixture): void
        {
            $net = isset($fixture['network']) && is_array($fixture['network']) ? $fixture['network'] : [];
            $locked = isset($fixture['locked']) && is_array($fixture['locked']) ? $fixture['locked'] : [];
            if (function_exists('update_site_option')) {
                update_site_option(Wpsss_Options::NETWORK_OPTION_KEY, $net);
                update_site_option('wenpai_core_hide_subsite_menu_wpsss', false);
                $ms_net = array_diff_key($net, array_flip(Wpsss_Multisite_Store::secret_keys()));
                $ms_net['_network_locked'] = $locked;
                update_site_option(Wpsss_Multisite_Store::STORE_OPTION, $ms_net);
            }
            $override = isset($fixture['blog_2_override']) && is_array($fixture['blog_2_override']) ? $fixture['blog_2_override'] : [];
            if (self::has_blog(2)) {
                switch_to_blog(2);
                try {
                    update_option(Wpsss_Options::OPTION_KEY, $override);
                    update_option(Wpsss_Multisite_Store::STORE_OPTION, $override, false);
                } finally {
                    restore_current_blog();
                }
            }
        }

        private static function has_blog(int $blog_id): bool
        {
            return function_exists('is_multisite') && is_multisite() && function_exists('get_site')
                && function_exists('switch_to_blog') && function_exists('restore_current_blog') && (bool) get_site($blog_id);
        }
    }
}
