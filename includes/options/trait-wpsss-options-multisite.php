<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_Options_Multisite
{
    public static function current_blog_id(): int
    {
        if (class_exists('Wpsss_Site') && method_exists('Wpsss_Site', 'blog_id')) {
            return max(1, Wpsss_Site::blog_id());
        }
        return function_exists('get_current_blog_id') ? max(1, (int) get_current_blog_id()) : 1;
    }

    public static function has_site_segment(string $path, int $blog_id): bool
    {
        $norm = trim(str_replace('\\', '/', $path), '/');
        if ($norm === '' || $blog_id < 1) {
            return false;
        }
        return preg_match('#(?:^|/)sites/' . $blog_id . '(?:/|$)#', $norm) === 1;
    }

    public static function collapse_duplicate_site_segments(string $path, int $blog_id): string
    {
        $norm = str_replace('\\', '/', $path);
        if ($norm === '' || $blog_id < 1) {
            return $norm;
        }
        $pattern = '#(^|/)(?:sites/' . $blog_id . '/)+sites/' . $blog_id . '(?=/|$)#';
        return (string) preg_replace($pattern, '$1sites/' . $blog_id, $norm);
    }

    /**
     * @param array<string, mixed> $opts
     */
    public static function requires_multisite_prefix(array $opts = [], ?int $blog_id = null): bool
    {
        if (!self::is_multisite_active()) {
            return false;
        }
        if (!empty($opts['skip_multisite_prefix']) && (string) $opts['skip_multisite_prefix'] === '1') {
            return false;
        }
        $blog_id = $blog_id ?? self::current_blog_id();
        if ($blog_id > 1) {
            return true;
        }
        $force = (!empty($opts['force_multisite_prefix']) && (string) $opts['force_multisite_prefix'] !== '0')
            || (defined('WPSSS_FORCE_MULTISITE_PREFIX') && WPSSS_FORCE_MULTISITE_PREFIX);
        if (!$force) {
            $raw_net = self::get_network_raw();
            $force = !empty($raw_net['force_multisite_prefix']) && (string) $raw_net['force_multisite_prefix'] !== '0';
        }
        return $blog_id >= 1 && $force;
    }

    /**
     * @param array<string, mixed> $opts
     */
    public static function effective_object_prefix(array $opts = [], ?int $blog_id = null): string
    {
        $raw = trim(str_replace('\\', '/', (string) ($opts['object_prefix'] ?? '')), '/');
        if (!self::is_multisite_active()) {
            return $raw;
        }
        $blog_id = $blog_id ?? self::current_blog_id();
        $raw = trim(self::collapse_duplicate_site_segments($raw, $blog_id), '/');
        if (!self::requires_multisite_prefix($opts, $blog_id)) {
            return $raw;
        }
        if (self::has_site_segment($raw, $blog_id)) {
            return $raw;
        }
        $seg = 'sites/' . $blog_id;
        return $raw === '' ? $seg : ($raw . '/' . $seg);
    }

    /**
     * @param array<string, mixed>|null $opts
     * @return array{
     *   is_multisite: bool,
     *   blog_id: int,
     *   network_enabled: bool,
     *   allow_subsite_override: bool,
     *   source: string,
     *   effective_prefix: string,
     *   multisite_isolated: bool
     * }
     */
    public static function network_status(?array $opts = null): array
    {
        $is_ms = self::is_multisite_active();
        $blog_id = $is_ms ? self::current_blog_id() : 1;
        $opts = $opts ?? self::get();
        $effective = self::effective_object_prefix($opts, $blog_id);

        if (!$is_ms) {
            return [
                'is_multisite' => false,
                'blog_id' => 1,
                'network_enabled' => false,
                'allow_subsite_override' => false,
                'source' => 'single',
                'effective_prefix' => $effective,
                'multisite_isolated' => false,
            ];
        }

        $raw_net = self::get_network_raw();
        $net_enabled = self::is_network_config_enabled($raw_net);
        $allow_override = $net_enabled && !empty($raw_net['allow_subsite_override']) && (string) $raw_net['allow_subsite_override'] !== '0';
        $local = get_option(self::OPTION_KEY, []);
        $has_local_bucket = is_array($local) && trim((string) ($local['bucket'] ?? '')) !== '';

        if (!$net_enabled) {
            $source = 'subsite';
        } elseif (!$allow_override) {
            $source = 'network_enforced';
        } elseif ($has_local_bucket) {
            $source = 'subsite_override';
        } else {
            $source = 'network_inherited';
        }

        $collision = self::check_multisite_prefix_collision($opts, $blog_id);
        return [
            'is_multisite' => true,
            'blog_id' => $blog_id,
            'network_enabled' => $net_enabled,
            'allow_subsite_override' => $allow_override,
            'source' => $source,
            'effective_prefix' => $effective,
            'multisite_isolated' => !$collision['risk'] && ($blog_id > 1 ? self::has_site_segment($effective, $blog_id) : ($effective !== '' || !$net_enabled)),
        ];
    }

    /**
     * @param array<string, mixed>|null $opts
     * @return array{
     *   is_multisite: bool,
     *   blog_id: int,
     *   risk: bool,
     *   code: string,
     *   reason: string,
     *   configured_prefix: string,
     *   effective_prefix: string,
     *   expected_segment: string
     * }
     */
    public static function check_multisite_prefix_collision(?array $opts = null, ?int $blog_id = null): array
    {
        $opts = $opts ?? self::get();
        $raw_prefix = trim(str_replace('\\', '/', (string) ($opts['object_prefix'] ?? '')), '/');
        if (!self::is_multisite_active()) {
            return [
                'is_multisite' => false,
                'blog_id' => 1,
                'risk' => false,
                'code' => 'single_site',
                'reason' => '',
                'configured_prefix' => $raw_prefix,
                'effective_prefix' => $raw_prefix,
                'expected_segment' => '',
            ];
        }

        $blog_id = $blog_id ?? self::current_blog_id();
        $effective = self::effective_object_prefix($opts, $blog_id);
        $expected = self::requires_multisite_prefix($opts, $blog_id) ? ('sites/' . $blog_id) : '';

        if ($raw_prefix !== '' && preg_match('#(?:^|/)sites/(\d+)(?:/|$)#', $raw_prefix, $m) === 1 && (int) $m[1] !== $blog_id) {
            return [
                'is_multisite' => true,
                'blog_id' => $blog_id,
                'risk' => true,
                'code' => 'cross_blog_prefix',
                'reason' => sprintf('当前站点 (blog_id=%d) 配置的 object_prefix (%s) 指向其他子站前缀，存在覆盖风险。', $blog_id, $raw_prefix),
                'configured_prefix' => $raw_prefix,
                'effective_prefix' => $effective,
                'expected_segment' => $expected,
            ];
        }

        if ($blog_id > 1 && !self::has_site_segment($effective, $blog_id)) {
            return [
                'is_multisite' => true,
                'blog_id' => $blog_id,
                'risk' => true,
                'code' => 'missing_subsite_segment',
                'reason' => sprintf('多站点子站 (blog_id=%d) 生效前缀 (%s) 缺少 sites/%d/ 防撞隔离段。', $blog_id, $effective, $blog_id),
                'configured_prefix' => $raw_prefix,
                'effective_prefix' => $effective,
                'expected_segment' => 'sites/' . $blog_id,
            ];
        }

        $net_enabled = self::is_network_config_enabled(self::get_network_raw());
        if ($blog_id === 1 && $effective === '' && ($net_enabled || !empty($opts['shared_bucket']))) {
            return [
                'is_multisite' => true,
                'blog_id' => 1,
                'risk' => true,
                'code' => 'main_site_shared_root',
                'reason' => '多站点主站 (blog_id=1) 处于共享存储桶模式且未设置 object_prefix 或开启 force_multisite_prefix，根路径存在与旧未隔离对象撞键风险。',
                'configured_prefix' => $raw_prefix,
                'effective_prefix' => $effective,
                'expected_segment' => 'sites/1',
            ];
        }

        return [
            'is_multisite' => true,
            'blog_id' => $blog_id,
            'risk' => false,
            'code' => 'ok',
            'reason' => '',
            'configured_prefix' => $raw_prefix,
            'effective_prefix' => $effective,
            'expected_segment' => $expected,
        ];
    }
}
