<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_Options_Network
{
    public static function is_multisite_active(): bool
    {
        return function_exists('is_multisite') && is_multisite();
    }

    /**
     * @return array<string, string>
     */
    public static function network_defaults(): array
    {
        return [
            'enabled' => '0',
            'allow_subsite_override' => '0',
            'force_multisite_prefix' => '0',
            'driver' => self::DRIVER_ALIYUN,
            'bucket' => '',
            'region' => 'oss-cn-hangzhou',
            'origin_region' => '',
            'endpoint' => '',
            's3_preset' => 'aws',
            'force_path_style' => '0',
            'app_id' => '',
            'custom_domain' => '',
            'access_key_id' => '',
            'access_key_secret' => '',
            'oss_auth' => 'ak',
            'oss_ram_role' => '',
            'oss_signature' => 'v4',
            'url_access' => 'public',
            'signed_ttl' => '3600',
            'use_internal' => '0',
            'object_prefix' => '',
            'keep_local' => '1',
            'upload_thumbs' => '1',
            'woo_policy' => 'exclude',
            'auto_offload' => '1',
        ];
    }

    public static function is_encrypted_secret(string $value): bool
    {
        return strpos($value, 'enc:v1:') === 0 || strpos($value, 'enc:v1h:') === 0;
    }

    private static function secret_key_material(): string
    {
        if (defined('WPSSS_SECRET_KEY') && is_string(WPSSS_SECRET_KEY) && WPSSS_SECRET_KEY !== '') {
            return WPSSS_SECRET_KEY;
        }
        $parts = [];
        if (defined('AUTH_KEY') && is_string(AUTH_KEY) && AUTH_KEY !== '') {
            $parts[] = AUTH_KEY;
        }
        if (defined('SECURE_AUTH_KEY') && is_string(SECURE_AUTH_KEY) && SECURE_AUTH_KEY !== '') {
            $parts[] = SECURE_AUTH_KEY;
        }
        if ($parts !== []) {
            return implode('|', $parts);
        }
        if (function_exists('wp_salt')) {
            $salt = (string) wp_salt('auth');
            if ($salt !== '') {
                return $salt;
            }
        }
        return 'wpsss-local-key:' . ABSPATH;
    }

    public static function encrypt_secret(string $plain): string
    {
        if ($plain === '' || self::is_encrypted_secret($plain)) {
            return $plain;
        }
        $key = hash('sha256', self::secret_key_material(), true);
        if (function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
            $iv = random_bytes(12);
            $tag = '';
            $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
            if ($cipher !== false && strlen($tag) === 16) {
                return 'enc:v1:' . bin2hex($iv . $tag . $cipher);
            }
        }
        if (function_exists('openssl_encrypt')) {
            $iv = random_bytes(16);
            $cipher = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
            if ($cipher !== false) {
                $mac = hash_hmac('sha256', $iv . $cipher, $key, true);
                return 'enc:v1h:' . bin2hex($iv . $mac . $cipher);
            }
        }
        return $plain;
    }

    public static function decrypt_secret(string $stored): string
    {
        if ($stored === '') {
            return '';
        }
        if (!self::is_encrypted_secret($stored)) {
            return $stored;
        }
        $key = hash('sha256', self::secret_key_material(), true);
        if (strpos($stored, 'enc:v1:') === 0) {
            $hex = substr($stored, 7);
            if ($hex === '' || strlen($hex) % 2 !== 0 || !ctype_xdigit($hex)) {
                return '';
            }
            $raw = hex2bin($hex);
            if ($raw === false || strlen($raw) < 28 || !function_exists('openssl_decrypt')) {
                return '';
            }
            $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
            return is_string($plain) ? $plain : '';
        }
        $hex = substr($stored, 8);
        if ($hex === '' || strlen($hex) % 2 !== 0 || !ctype_xdigit($hex)) {
            return '';
        }
        $raw = hex2bin($hex);
        if ($raw === false || strlen($raw) < 48 || !function_exists('openssl_decrypt')) {
            return '';
        }
        $iv = substr($raw, 0, 16);
        $mac = substr($raw, 16, 32);
        $cipher = substr($raw, 48);
        if (!hash_equals(hash_hmac('sha256', $iv . $cipher, $key, true), $mac)) {
            return '';
        }
        $plain = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        return is_string($plain) ? $plain : '';
    }

    /**
     * @return array<string, mixed>
     */
    public static function get_network_raw(): array
    {
        if (!self::is_multisite_active() || !function_exists('get_site_option')) {
            return [];
        }
        $raw = get_site_option(self::NETWORK_OPTION_KEY, []);
        if (!is_array($raw)) {
            return [];
        }
        if ((!isset($raw['custom_domain']) || $raw['custom_domain'] === '') && !empty($raw['cdn_domain'])) {
            $raw['custom_domain'] = (string) $raw['cdn_domain'];
        }
        if ((!isset($raw['access_key_secret']) || $raw['access_key_secret'] === '') && !empty($raw['encrypted_access_key_secret'])) {
            $raw['access_key_secret'] = (string) $raw['encrypted_access_key_secret'];
        }
        if ((!isset($raw['access_key_secret']) || $raw['access_key_secret'] === '') && !empty($raw['access_key_secret_encrypted'])) {
            $raw['access_key_secret'] = (string) $raw['access_key_secret_encrypted'];
        }
        if ((!isset($raw['access_key_id']) || $raw['access_key_id'] === '') && !empty($raw['encrypted_access_key_id'])) {
            $raw['access_key_id'] = (string) $raw['encrypted_access_key_id'];
        }
        return $raw;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function is_network_config_enabled(array $raw): bool
    {
        if ($raw === []) {
            return false;
        }
        if (array_key_exists('enabled', $raw)) {
            return (string) $raw['enabled'] === '1' || $raw['enabled'] === true;
        }
        return trim((string) ($raw['bucket'] ?? '')) !== '';
    }

    /**
     * @return array<string, string>
     */
    public static function get_network_options(bool $decrypt = true): array
    {
        $raw = self::get_network_raw();
        $enabled = self::is_network_config_enabled($raw);
        $out = self::network_defaults();
        foreach ($out as $k => $default) {
            unset($default);
            if (array_key_exists($k, $raw) && !is_array($raw[$k]) && !is_object($raw[$k])) {
                $out[$k] = is_bool($raw[$k]) ? ($raw[$k] ? '1' : '0') : (string) $raw[$k];
            }
        }
        $out['enabled'] = $enabled ? '1' : '0';
        $out['allow_subsite_override'] = (!empty($raw['allow_subsite_override']) && (string) $raw['allow_subsite_override'] !== '0') ? '1' : '0';
        $out['force_multisite_prefix'] = (!empty($raw['force_multisite_prefix']) && (string) $raw['force_multisite_prefix'] !== '0') ? '1' : '0';
        if ($decrypt) {
            $out['access_key_id'] = self::decrypt_secret($out['access_key_id']);
            $out['access_key_secret'] = self::decrypt_secret($out['access_key_secret']);
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function sanitize_network_options($input): array
    {
        $input = is_array($input) ? $input : [];
        $current_raw = self::get_network_raw();
        $current = array_merge(self::network_defaults(), array_filter($current_raw, 'is_scalar'));

        if ((!isset($input['custom_domain']) || $input['custom_domain'] === '') && isset($input['cdn_domain'])) {
            $input['custom_domain'] = $input['cdn_domain'];
        }

        $drivers = array_keys(self::driver_ids());
        $driver = isset($input['driver']) ? sanitize_key((string) $input['driver']) : (string) $current['driver'];
        if (!in_array($driver, $drivers, true)) {
            $driver = self::DRIVER_ALIYUN;
        }

        $presets = array_keys(self::s3_presets());
        $preset = isset($input['s3_preset']) ? sanitize_key((string) $input['s3_preset']) : (string) $current['s3_preset'];
        if (!in_array($preset, $presets, true)) {
            $preset = 'aws';
        }
        if ($driver === self::DRIVER_TOS) {
            $preset = 'tos';
        } elseif ($driver === self::DRIVER_GCS) {
            $preset = 'gcs';
        }

        $custom = isset($input['custom_domain']) ? trim((string) $input['custom_domain']) : (string) $current['custom_domain'];
        $custom = $custom !== '' ? untrailingslashit(esc_url_raw($custom)) : '';

        $endpoint = isset($input['endpoint']) ? trim((string) $input['endpoint']) : (string) $current['endpoint'];
        $endpoint = $endpoint !== '' ? untrailingslashit(esc_url_raw($endpoint)) : '';
        if ($endpoint !== '' && stripos($endpoint, 'http://') === 0) {
            $endpoint = 'https://' . substr($endpoint, 7);
        }

        $clear = isset($input['__wenpai_clear']) ? (array) $input['__wenpai_clear'] : [];
        $secret_in = isset($input['access_key_secret']) ? (string) $input['access_key_secret'] : '';
        if (in_array('access_key_secret', $clear, true)) {
            $secret = '';
        } elseif ($secret_in === '') {
            $secret = (string) ($current['access_key_secret'] ?? '');
        } else {
            $secret = self::encrypt_secret($secret_in);
        }
        if ($secret !== '' && !self::is_encrypted_secret($secret)) {
            $secret = self::encrypt_secret($secret);
        }

        $ak_in = isset($input['access_key_id']) ? sanitize_text_field((string) $input['access_key_id']) : '';
        if (in_array('access_key_id', $clear, true)) {
            $ak = '';
        } elseif ($ak_in === '') {
            $ak = (string) ($current['access_key_id'] ?? '');
        } else {
            $ak = self::encrypt_secret($ak_in);
        }

        $prefix = array_key_exists('object_prefix', $input)
            ? sanitize_text_field(trim((string) $input['object_prefix'], " \t/"))
            : (string) ($current['object_prefix'] ?? '');

        $woo = isset($input['woo_policy']) ? (string) $input['woo_policy'] : (string) ($current['woo_policy'] ?? 'exclude');
        if (!in_array($woo, ['exclude', 'private', 'off'], true)) {
            $woo = 'exclude';
        }

        $enabled = array_key_exists('enabled', $input)
            ? (((string) $input['enabled'] === '1' || $input['enabled'] === true) ? '1' : '0')
            : (self::is_network_config_enabled($current_raw) ? '1' : '0');

        return [
            'enabled' => $enabled,
            'allow_subsite_override' => (!empty($input['allow_subsite_override']) && (string) $input['allow_subsite_override'] !== '0') ? '1' : '0',
            'force_multisite_prefix' => (!empty($input['force_multisite_prefix']) && (string) $input['force_multisite_prefix'] !== '0') ? '1' : '0',
            'driver' => $driver,
            'bucket' => sanitize_text_field((string) ($input['bucket'] ?? $current['bucket'] ?? '')),
            'region' => sanitize_text_field((string) ($input['region'] ?? $current['region'] ?? self::default_region($driver))),
            'origin_region' => sanitize_text_field((string) ($input['origin_region'] ?? $current['origin_region'] ?? '')),
            'endpoint' => $endpoint,
            's3_preset' => $preset,
            'force_path_style' => array_key_exists('force_path_style', $input)
                ? (((string) $input['force_path_style'] === '1' || $input['force_path_style'] === true) ? '1' : '0')
                : (string) ($current['force_path_style'] ?? self::default_path_style($preset)),
            'app_id' => sanitize_text_field((string) ($input['app_id'] ?? $current['app_id'] ?? '')),
            'custom_domain' => $custom,
            'access_key_id' => $ak,
            'access_key_secret' => $secret,
            'oss_auth' => self::sanitize_oss_auth($input['oss_auth'] ?? $current['oss_auth'] ?? 'ak'),
            'oss_ram_role' => sanitize_text_field((string) ($input['oss_ram_role'] ?? $current['oss_ram_role'] ?? '')),
            'oss_signature' => self::sanitize_oss_signature($input['oss_signature'] ?? $current['oss_signature'] ?? 'v4'),
            'url_access' => self::sanitize_url_access($input['url_access'] ?? $current['url_access'] ?? 'public', $driver),
            'signed_ttl' => self::sanitize_signed_ttl($input['signed_ttl'] ?? $current['signed_ttl'] ?? '3600'),
            'use_internal' => (!empty($input['use_internal']) && (string) $input['use_internal'] !== '0') ? '1' : '0',
            'object_prefix' => $prefix,
            'keep_local' => '1',
            'upload_thumbs' => array_key_exists('upload_thumbs', $input)
                ? (((string) $input['upload_thumbs'] === '0' || $input['upload_thumbs'] === false) ? '0' : '1')
                : (string) ($current['upload_thumbs'] ?? '1'),
            'woo_policy' => $woo,
            'auto_offload' => array_key_exists('auto_offload', $input)
                ? (((string) $input['auto_offload'] === '0' || $input['auto_offload'] === false) ? '0' : '1')
                : (string) ($current['auto_offload'] ?? '1'),
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function save_network_options(array $input): bool
    {
        if (!function_exists('update_site_option')) {
            return false;
        }
        return (bool) update_site_option(self::NETWORK_OPTION_KEY, self::sanitize_network_options($input));
    }

    /**
     * @param array<string, mixed> $local_stored
     * @return array<string, string>
     */
    protected static function resolve_multisite_options(array $local_stored): array
    {
        $defaults = self::defaults();
        $raw_net = self::get_network_raw();
        $ms_store = class_exists('Wpsss_Multisite_Store', false) ? Wpsss_Multisite_Store::store() : null;
        $ms_net = $ms_store !== null ? $ms_store->read_raw(true) : [];
        if (!self::is_network_config_enabled($raw_net) && empty($ms_net['enabled'])) {
            return array_merge($defaults, $local_stored);
        }

        $net = self::get_network_options(true);
        $net_base = $defaults;
        foreach ($defaults as $k => $v) {
            unset($v);
            if (array_key_exists($k, $ms_net) && !is_array($ms_net[$k]) && !in_array($k, ['access_key_id', 'access_key_secret'], true)) {
                $net_base[$k] = is_bool($ms_net[$k]) ? ($ms_net[$k] ? '1' : '0') : (string) $ms_net[$k];
            }
            if (array_key_exists($k, $raw_net) && isset($net[$k])) {
                $net_base[$k] = $net[$k];
            }
        }
        if ($net['allow_subsite_override'] !== '1') {
            $merged = array_merge($net_base, $local_stored);
            foreach ([
                'driver', 'bucket', 'region', 'origin_region', 'endpoint',
                's3_preset', 'force_path_style', 'app_id', 'access_key_id',
                'access_key_secret', 'oss_auth', 'oss_ram_role', 'oss_signature',
                'url_access', 'signed_ttl', 'use_internal',
            ] as $lk) {
                $merged[$lk] = $net_base[$lk];
            }
            if ($net_base['custom_domain'] !== '') {
                $merged['custom_domain'] = $net_base['custom_domain'];
            }
            if ($net_base['object_prefix'] !== '') {
                $merged['object_prefix'] = $net_base['object_prefix'];
            }
            if ($net['force_multisite_prefix'] === '1') {
                $merged['force_multisite_prefix'] = '1';
            }
            return $merged;
        }

        $explicit_locks = class_exists('Wpsss_Multisite_Store', false) ? Wpsss_Multisite_Store::get_locked_keys() : [];
        $merged = $net_base;
        foreach ($local_stored as $k => $val) {
            if (!array_key_exists($k, $defaults) || is_array($val) || is_object($val) || in_array((string) $k, $explicit_locks, true)) {
                continue;
            }
            $str = (string) $val;
            if ($str !== '') {
                $merged[$k] = $str;
            }
        }
        if ($net['force_multisite_prefix'] === '1') {
            $merged['force_multisite_prefix'] = '1';
        }

        $changed_bucket = isset($local_stored['bucket']) && trim((string) $local_stored['bucket']) !== '' && (string) $local_stored['bucket'] !== $net_base['bucket'];
        $changed_driver = isset($local_stored['driver']) && trim((string) $local_stored['driver']) !== '' && (string) $local_stored['driver'] !== $net_base['driver'];
        $changed_endpoint = isset($local_stored['endpoint']) && trim((string) $local_stored['endpoint']) !== '' && (string) $local_stored['endpoint'] !== $net_base['endpoint'];
        if ($changed_bucket || $changed_driver || $changed_endpoint) {
            $merged['access_key_id'] = isset($local_stored['access_key_id']) ? (string) $local_stored['access_key_id'] : '';
            $merged['access_key_secret'] = isset($local_stored['access_key_secret']) ? (string) $local_stored['access_key_secret'] : '';
            $merged['oss_ram_role'] = isset($local_stored['oss_ram_role']) ? (string) $local_stored['oss_ram_role'] : '';
        }

        return $merged;
    }
}
