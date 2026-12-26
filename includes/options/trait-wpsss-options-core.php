<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_Options_Core
{
    /**
     * @return array<string, string>
     */
    public static function driver_ids(): array
    {
        return [
            self::DRIVER_ALIYUN => '阿里云 OSS',
            self::DRIVER_COS => '腾讯云 COS',
            self::DRIVER_KODO => '七牛云 KODO',
            self::DRIVER_OBS => '华为云 OBS',
            self::DRIVER_TOS => '火山 TOS',
            self::DRIVER_S3 => 'Amazon S3 / 兼容',
            self::DRIVER_GCS => 'Google Cloud Storage',
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function driver_groups(): array
    {
        $ids = self::driver_ids();
        return [
            'cn' => [
                self::DRIVER_ALIYUN => $ids[self::DRIVER_ALIYUN],
                self::DRIVER_COS => $ids[self::DRIVER_COS],
                self::DRIVER_KODO => $ids[self::DRIVER_KODO],
                self::DRIVER_OBS => $ids[self::DRIVER_OBS],
                self::DRIVER_TOS => $ids[self::DRIVER_TOS],
            ],
            'intl' => [
                self::DRIVER_S3 => $ids[self::DRIVER_S3],
                self::DRIVER_GCS => $ids[self::DRIVER_GCS],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function s3_presets(): array
    {
        return [
            'aws' => 'Amazon S3',
            'do' => 'DigitalOcean Spaces',
            'r2' => 'Cloudflare R2',
            'minio' => 'MinIO',
            'wasabi' => 'Wasabi',
            'tos' => '火山 TOS',
            'gcs' => 'Google Cloud Storage',
            'custom' => '自定义 endpoint',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function defaults(): array
    {
        return [
            'driver' => self::DRIVER_ALIYUN,
            'bucket' => '',
            'region' => 'oss-cn-hangzhou',
            'origin_region' => '',
            'access_key_id' => '',
            'access_key_secret' => '',
            'app_id' => '',
            'custom_domain' => '',
            'keep_local' => '1',
            'upload_thumbs' => '1',
            'woo_policy' => 'exclude',
            'use_internal' => '0',
            'object_prefix' => '',
            'auto_rename' => 'off',
            'image_style' => '',
            'origin_protect' => '0',
            'rewrite_from' => '',
            'ci_slim' => '0',
            'ci_preview' => '0',
            'ci_audit' => '0',
            'endpoint' => '',
            's3_preset' => 'aws',
            'force_path_style' => '0',
            'site_mode' => 'domestic',
            'url_access' => 'public',
            'signed_ttl' => '3600',
            'oss_signature' => 'v4',
            'oss_auth' => 'ak',
            'oss_ram_role' => '',
            'setup_completed_at' => '',
            'exclude_ext' => '',
            'skip_exist' => '0',
            'cache_control' => '',
            'auto_offload' => '1',
            'force_multisite_prefix' => '0',
            'wpmind_moderation_enabled' => '0',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function get_local(): array
    {
        $stored = get_option(self::OPTION_KEY, []);
        if (!is_array($stored)) {
            $stored = [];
        }
        return array_merge(self::defaults(), $stored);
    }

    /**
     * @return array<string, string>
     */
    public static function get(): array
    {
        $stored = get_option(self::OPTION_KEY, []);
        if (!is_array($stored)) {
            $stored = [];
        }
        $resolved = self::is_multisite_active()
            ? self::resolve_multisite_options($stored)
            : array_merge(self::defaults(), $stored);
        if (class_exists('Wpsss_Multisite_Store', false)) {
            foreach (Wpsss_Multisite_Store::constant_map() as $opt_k => $const_name) {
                if (defined($const_name)) {
                    $val = constant($const_name);
                    $resolved[$opt_k] = is_bool($val) ? ($val ? '1' : '0') : (string) $val;
                }
            }
        }
        return $resolved;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function sanitize($input): array
    {
        $current = self::get_local();
        $input = is_array($input) ? $input : [];

        $secret = isset($input['access_key_secret']) ? (string) $input['access_key_secret'] : '';
        // Kit secret fields submit {option}[__wenpai_clear][] with the field
        // id to wipe; an empty secret otherwise means "keep the saved value".
        $clear = isset($input['__wenpai_clear']) ? (array) $input['__wenpai_clear'] : [];
        if (in_array('access_key_secret', $clear, true)) {
            $secret = '';
        } elseif ($secret === '') {
            $secret = $current['access_key_secret'];
        }

        $access_key_id = isset($input['access_key_id']) ? sanitize_text_field((string) $input['access_key_id']) : '';
        if ($access_key_id === '') {
            $access_key_id = (string) $current['access_key_id'];
        }

        $custom = isset($input['custom_domain']) ? trim((string) $input['custom_domain']) : '';
        $custom = $custom !== '' ? untrailingslashit(esc_url_raw($custom)) : '';

        $rewrite_from = isset($input['rewrite_from']) ? trim((string) $input['rewrite_from']) : '';
        $rewrite_from = $rewrite_from !== '' ? untrailingslashit(esc_url_raw($rewrite_from)) : '';

        $endpoint = isset($input['endpoint']) ? trim((string) $input['endpoint']) : '';
        $endpoint = $endpoint !== '' ? untrailingslashit(esc_url_raw($endpoint)) : '';
        if ($endpoint !== '' && stripos($endpoint, 'http://') === 0) {
            $endpoint = 'https://' . substr($endpoint, 7);
        }

        $keep = array_key_exists('keep_local', $input)
            ? (((string) $input['keep_local'] === '1') ? '1' : '0')
            : (((string) ($current['keep_local'] ?? '1') === '1') ? '1' : '0');
        $allow_off = isset($input['_allow_no_local']) && (string) $input['_allow_no_local'] === '1';
        if ($keep === '0' && $current['keep_local'] === '1' && !$allow_off) {
            $keep = '1';
        }

        $drivers = array_keys(self::driver_ids());
        $driver = isset($input['driver']) ? sanitize_key((string) $input['driver']) : $current['driver'];
        if (!in_array($driver, $drivers, true)) {
            $driver = self::DRIVER_ALIYUN;
        }

        $presets = array_keys(self::s3_presets());
        $preset = isset($input['s3_preset']) ? sanitize_key((string) $input['s3_preset']) : ($current['s3_preset'] ?? 'aws');
        if (!in_array($preset, $presets, true)) {
            $preset = 'aws';
        }
        if ($driver === self::DRIVER_TOS) {
            $preset = 'tos';
        }
        if ($driver === self::DRIVER_GCS) {
            $preset = 'gcs';
        }

        $path_style = self::default_path_style($preset);
        if (array_key_exists('force_path_style', $input)) {
            $path_style = ((string) $input['force_path_style'] === '1') ? '1' : '0';
        } elseif (self::is_s3_family($driver)) {
            $path_style = self::default_path_style($preset);
        } else {
            $path_style = (string) ($current['force_path_style'] ?? $path_style);
        }

        $rename = isset($input['auto_rename']) ? sanitize_key((string) $input['auto_rename']) : 'off';
        if (!in_array($rename, ['off', 'md5', 'time'], true)) {
            $rename = 'off';
        }

        $style = isset($input['image_style']) ? trim((string) $input['image_style']) : '';
        $style = preg_replace('/[\r\n]/', '', $style) ?? '';

        $prefix = isset($input['object_prefix']) ? trim((string) $input['object_prefix'], " \t/") : '';
        $prefix = sanitize_text_field($prefix);

        $region = sanitize_text_field($input['region'] ?? self::default_region($driver));
        $origin_region = sanitize_text_field($input['origin_region'] ?? $current['origin_region'] ?? '');
        if (in_array($region, ['oss-accelerate', 'oss-accelerate-overseas'], true) && $origin_region === '') {
            $origin_region = 'oss-cn-hangzhou';
        }

        $out = [
            'driver' => $driver,
            'bucket' => sanitize_text_field($input['bucket'] ?? ''),
            'region' => $region,
            'origin_region' => $origin_region,
            'access_key_id' => $access_key_id,
            'access_key_secret' => $secret,
            'app_id' => sanitize_text_field($input['app_id'] ?? ''),
            'custom_domain' => $custom,
            'keep_local' => $keep,
            'upload_thumbs' => array_key_exists('upload_thumbs', $input)
                ? (((string) $input['upload_thumbs'] === '1') ? '1' : '0')
                : (((string) ($current['upload_thumbs'] ?? '1') === '1') ? '1' : '0'),
            'woo_policy' => in_array((string) ($input['woo_policy'] ?? ''), ['exclude', 'private', 'off'], true) ? (string) $input['woo_policy'] : 'exclude',
            'use_internal' => (isset($input['use_internal']) && (string) $input['use_internal'] === '1') ? '1' : '0',
            'object_prefix' => $prefix,
            'auto_rename' => $rename,
            'image_style' => $style,
            'origin_protect' => ($style !== '' && isset($input['origin_protect']) && (string) $input['origin_protect'] === '1') ? '1' : '0',
            'rewrite_from' => $rewrite_from,
            'ci_slim' => (isset($input['ci_slim']) && (string) $input['ci_slim'] === '1') ? '1' : '0',
            'ci_preview' => (isset($input['ci_preview']) && (string) $input['ci_preview'] === '1') ? '1' : '0',
            'ci_audit' => (isset($input['ci_audit']) && (string) $input['ci_audit'] === '1') ? '1' : '0',
            'endpoint' => $endpoint,
            's3_preset' => $preset,
            'force_path_style' => $path_style,
            'site_mode' => self::sanitize_site_mode($input['site_mode'] ?? $current['site_mode'] ?? 'domestic'),
            'url_access' => self::sanitize_url_access($input['url_access'] ?? $current['url_access'] ?? 'public', $input['driver'] ?? $current['driver'] ?? ''),
            'signed_ttl' => self::sanitize_signed_ttl($input['signed_ttl'] ?? $current['signed_ttl'] ?? '3600'),
            'oss_signature' => self::sanitize_oss_signature($input['oss_signature'] ?? $current['oss_signature'] ?? 'v4'),
            'oss_auth' => self::sanitize_oss_auth($input['oss_auth'] ?? $current['oss_auth'] ?? 'ak'),
            'oss_ram_role' => sanitize_text_field($input['oss_ram_role'] ?? $current['oss_ram_role'] ?? ''),
            'setup_completed_at' => sanitize_text_field($input['setup_completed_at'] ?? $current['setup_completed_at'] ?? ''),
            'exclude_ext' => self::sanitize_exclude_ext($input['exclude_ext'] ?? $current['exclude_ext'] ?? ''),
            'skip_exist' => array_key_exists('skip_exist', $input)
                ? (((string) $input['skip_exist'] === '1') ? '1' : '0')
                : (((string) ($current['skip_exist'] ?? '0') === '1') ? '1' : '0'),
            'cache_control' => self::sanitize_cache_control($input['cache_control'] ?? $current['cache_control'] ?? ''),
            'auto_offload' => array_key_exists('auto_offload', $input)
                ? (((string) $input['auto_offload'] === '0' || $input['auto_offload'] === false) ? '0' : '1')
                : (((string) ($current['auto_offload'] ?? '1') === '0') ? '0' : '1'),
            'force_multisite_prefix' => array_key_exists('force_multisite_prefix', $input)
                ? (((string) $input['force_multisite_prefix'] === '1' || $input['force_multisite_prefix'] === true) ? '1' : '0')
                : (((string) ($current['force_multisite_prefix'] ?? '0') === '1') ? '1' : '0'),
            'wpmind_moderation_enabled' => self::sanitize_gated_toggle(
                $input,
                $current,
                'wpmind_moderation_enabled',
                'wpmind',
                true
            ),
        ];

        self::sync_upload_url_path($out['custom_domain']);
        return $out;
    }

    /**
     * @return array<int, array{t: string, d: string}>
     */
    public static function setup_done_rows(string $site_mode, array $opts): array
    {
        $rows = [
            [
                't' => '本地备份',
                'd' => '上传后在服务器保留副本，便于回滚与拉回',
            ],
            [
                't' => '缩略图同步',
                'd' => '各尺寸附件一并上传至存储桶',
            ],
        ];

        if ($site_mode === 'domestic') {
            $rows[] = [
                't' => '推荐国内云厂商',
                'd' => '向导中优先展示 OSS、COS、KODO、OBS、TOS',
            ];
        } elseif ($site_mode === 'crossborder') {
            $rows[] = [
                't' => '推荐国际与兼容云',
                'd' => 'S3 兼容与 GCS 排在前列，国内云仍可选',
            ];
        } else {
            $rows[] = [
                't' => '国内外厂商均可选',
                'd' => '按存储桶实际所在区域选择',
            ];
        }

        $access = ($opts['url_access'] ?? 'public') === 'signed' ? 'signed' : 'public';
        if ($access === 'signed') {
            $rows[] = [
                't' => '签名访问',
                'd' => '私有桶通过带有效期的 URL 对外提供媒体',
            ];
        } else {
            $rows[] = [
                't' => '公开读',
                'd' => '附件 URL 可直接访问，须桶策略允许匿名读取',
            ];
        }

        return $rows;
    }

    public static function default_path_style(string $preset): string
    {
        return in_array($preset, ['r2', 'minio', 'gcs'], true) ? '1' : '0';
    }

    public static function default_region(string $driver): string
    {
        $map = [
            self::DRIVER_ALIYUN => 'oss-cn-hangzhou',
            self::DRIVER_COS => 'ap-guangzhou',
            self::DRIVER_KODO => 'z0',
            self::DRIVER_OBS => 'cn-north-4',
            self::DRIVER_TOS => 'cn-beijing',
            self::DRIVER_GCS => 'auto',
            self::DRIVER_S3 => 'us-east-1',
        ];
        return $map[$driver] ?? 'oss-cn-hangzhou';
    }

    public static function uninstall_cleanup(): void
    {
        $clean = static function (): void {
            if ((string) get_option(self::OWN_URL_FLAG, '') === '1') {
                delete_option('upload_url_path');
                delete_option(self::OWN_URL_FLAG);
            }
            delete_option(self::OPTION_KEY);
            delete_option('wpsss_history');
            delete_option('wpsss_ms_store');
            delete_option('wpsss_telemetry_opt_in');
            delete_option('wenpai_eco_services_wpsss');
            delete_option('_wpsss_demo_backup');
            delete_option('_wpsss_demo_state');
            delete_option('_wpsss_demo_stats');
            if (function_exists('delete_metadata')) {
                delete_metadata('post', 0, '_wpsss_offloaded', '', true);
                delete_metadata('post', 0, '_wpsss_key', '', true);
                delete_metadata('post', 0, '_wpsss_error', '', true);
                delete_metadata('post', 0, '_wpsss_filesize', '', true);
                delete_metadata('post', 0, '_wpsss_main_only', '', true);
                delete_metadata('post', 0, '_wpsss_fail_count', '', true);
                delete_metadata('post', 0, '_wpsss_thumbs_pending', '', true);
            }
        };
        if (function_exists('is_multisite') && is_multisite() && function_exists('get_sites')) {
            foreach (get_sites(['number' => 0]) as $site) {
                $id = (int) (is_object($site) ? ($site->blog_id ?? 0) : 0);
                if ($id <= 0) {
                    continue;
                }
                Wpsss_Site::with_blog($id, $clean);
            }
            if (function_exists('delete_site_option')) {
                delete_site_option(self::NETWORK_OPTION_KEY);
                delete_site_option('wpsss_ms_store');
                delete_site_option('wenpai_core_hide_subsite_menu_wpsss');
            }
            return;
        }
        $clean();
    }

    /**
     * Server-side S2 unlock gate guard: preserve stored value when hub plugin is inactive.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $current
     */
    private static function sanitize_gated_toggle(
        array $input,
        array $current,
        string $key,
        string $required_plugin,
        bool $require_wpmind_provider = false
    ): string {
        $prev = ((string) ($current[$key] ?? '0') === '1') ? '1' : '0';
        $active = class_exists('Wenpai_Admin_UI', false) && method_exists('Wenpai_Admin_UI', 'is_required_plugin_active')
            ? (bool) Wenpai_Admin_UI::is_required_plugin_active(
                $required_plugin,
                $require_wpmind_provider ? ['wpsss_require_provider' => true] : []
            )
            : false;
        if ($active && $require_wpmind_provider && class_exists('Wpsss_Wpmind', false)) {
            $active = Wpsss_Wpmind::is_available();
        }
        if (!$active) {
            return $require_wpmind_provider ? '0' : $prev;
        }
        if (!array_key_exists($key, $input)) {
            return $prev;
        }
        $val = $input[$key];
        return ($val === true || $val === 1 || (string) $val === '1' || (string) $val === 'yes' || (string) $val === 'on') ? '1' : '0';
    }

    /**
     * Sanitize any WP_Error or raw exception/cURL string into safe user-facing Chinese UI copy.
     *
     * @param WP_Error|string $error Raw error object or message.
     */
    public static function sanitize_error_message($error, string $fallback = ''): string
    {
        if ($fallback === '') {
            $fallback = __('暂时无法连接对象存储服务，请检查网络、地域与密钥配置后重试。', 'wpsss');
        }
        $code = '';
        if ($error instanceof WP_Error) {
            $code = (string) $error->get_error_code();
            $msg = trim((string) $error->get_error_message());
        } else {
            $msg = trim((string) $error);
        }
        if (
            $code === 'http_request_failed'
            || $msg === ''
            || preg_match('/(cURL error|SSL|timed out|Could not resolve|Connection refused|Failed to connect|AccessDenied|SignatureDoesNotMatch|InvalidAccessKeyId|NoSuchBucket|NoSuchKey|HTTP\s+[45]\d\d)/i', $msg) === 1
            || preg_match('/\p{Han}/u', $msg) !== 1
        ) {
            return $fallback;
        }
        return sanitize_text_field($msg);
    }
}
