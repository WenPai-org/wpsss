<?php
/**
 * Execution callbacks for `wpsss/*` Abilities and WPBee external tools.
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_Abilities_Executors
{
    /**
     * @param mixed $input
     * @return array<string, mixed>|WP_Error
     */
    public static function execute_status($input = [])
    {
        if (!self::permission_manage_options($input)) {
            return new WP_Error('wpsss_forbidden', __('权限不足，需要 manage_options 权限。', 'wpsss'), ['status' => 403]);
        }

        $opts = Wpsss_Options::get();
        $plugin = function_exists('wpsss') ? wpsss() : null;
        $driver_id = (string) ($opts['driver'] ?? Wpsss_Options::DRIVER_ALIYUN);
        $configured = self::are_options_configured($opts, $plugin);
        $net = Wpsss_Options::network_status($opts);
        $effective_prefix = Wpsss_Options::effective_object_prefix($opts);

        $stats = ($plugin !== null) ? $plugin->library()->stats() : [
            'total' => 0,
            'offloaded' => 0,
            'pending' => 0,
            'failed' => 0,
            'local_only' => 0,
            'thumbs_pending' => 0,
            'offloaded_bytes' => 0,
        ];
        $queue = ($plugin !== null) ? $plugin->library()->queue_snapshot() : [
            'pending' => 0,
            'failed' => 0,
            'cron' => '未排期',
            'lock' => '空闲',
        ];

        $total = (int) ($stats['total'] ?? 0);
        $offloaded = (int) ($stats['offloaded'] ?? 0);
        $offload_rate = $total > 0 ? round(($offloaded / $total) * 100, 2) : 0.0;
        $is_ram = ($driver_id === Wpsss_Options::DRIVER_ALIYUN && (($opts['oss_auth'] ?? 'ak') === 'ram'));

        return [
            'plugin_version' => defined('WPSSS_VERSION') ? WPSSS_VERSION : '',
            'configured' => $configured,
            'driver' => $driver_id,
            'driver_label' => Wpsss_Options::driver_ids()[$driver_id] ?? $driver_id,
            'bucket' => (string) ($opts['bucket'] ?? ''),
            'region' => (string) ($opts['region'] ?? ''),
            'endpoint' => (string) ($opts['endpoint'] ?? ''),
            'cdn_domain' => (string) ($opts['custom_domain'] ?? ''),
            'public_base' => Wpsss_Options::public_base($opts),
            'url_access' => (string) ($opts['url_access'] ?? 'public'),
            'keep_local' => ((string) ($opts['keep_local'] ?? '1') === '1'),
            'auto_offload' => ((string) ($opts['auto_offload'] ?? '1') !== '0'),
            'woo_policy' => (string) ($opts['woo_policy'] ?? 'exclude'),
            'object_prefix' => (string) ($opts['object_prefix'] ?? ''),
            'effective_prefix' => $effective_prefix,
            'is_multisite' => $net['is_multisite'],
            'blog_id' => $net['blog_id'],
            'config_source' => $net['source'],
            'multisite_isolated' => $net['multisite_isolated'],
            'auth_mode' => $is_ram ? 'ram' : 'ak',
            'credentials_configured' => self::has_valid_credentials($opts),
            'media' => [
                'total' => $total,
                'offloaded' => $offloaded,
                'pending' => (int) ($stats['pending'] ?? 0),
                'failed' => (int) ($stats['failed'] ?? 0),
                'local_only' => (int) ($stats['local_only'] ?? 0),
                'thumbs_pending' => (int) ($stats['thumbs_pending'] ?? 0),
                'offloaded_bytes' => (int) ($stats['offloaded_bytes'] ?? 0),
                'offload_rate' => $offload_rate,
            ],
            'queue' => $queue,
        ];
    }

    /**
     * @param mixed $input
     * @return array<string, mixed>|WP_Error
     */
    public static function execute_doctor($input = [])
    {
        if (!self::permission_manage_options($input)) {
            return new WP_Error('wpsss_forbidden', __('权限不足，需要 manage_options 权限。', 'wpsss'), ['status' => 403]);
        }

        $args = is_array($input) ? $input : [];
        $scan_limit = isset($args['scan_limit']) ? max(1, min(80, (int) $args['scan_limit'])) : 40;

        $opts = Wpsss_Options::get();
        $plugin = function_exists('wpsss') ? wpsss() : null;
        $configured = self::are_options_configured($opts, $plugin);
        $credentials_set = self::has_valid_credentials($opts);

        $findings = class_exists('Wpsss_CLI')
            ? Wpsss_CLI::doctor_findings(
                $opts,
                (string) get_option('upload_url_path', ''),
                (string) get_option(Wpsss_Options::OWN_URL_FLAG, '')
            )
            : ['blockers' => [], 'warnings' => [], 'oks' => [], 'multisite_prefix_collision_risk' => false];

        $blockers = array_values($findings['blockers'] ?? []);
        $warnings = array_values($findings['warnings'] ?? []);
        $oks = array_values($findings['oks'] ?? []);

        $scan = [
            'checked' => 0,
            'expected_host' => class_exists('Wpsss_Ops') ? Wpsss_Ops::expected_host($opts) : '',
            'local_missing' => [],
            'host_mismatch' => [],
            'http' => [],
            'failed' => [],
            'prefix_mismatch' => [],
        ];
        if ($plugin !== null && class_exists('Wpsss_Ops') && function_exists('get_posts')) {
            $scan = (new Wpsss_Ops($plugin))->scan($scan_limit);
        }

        $mismatch_items = is_array($scan['prefix_mismatch'] ?? null) ? $scan['prefix_mismatch'] : [];
        $mismatch_count = count($mismatch_items);
        if ($mismatch_count > 0) {
            $warnings[] = sprintf('发现 %d 个已卸载附件存在 prefix_mismatch（对象键与当前生效前缀不一致）。', $mismatch_count);
        }

        $collision = Wpsss_Options::check_multisite_prefix_collision($opts);
        if ($collision['is_multisite'] && $mismatch_count > 0 && !$collision['risk']) {
            $collision['risk'] = true;
            $collision['code'] = 'attachment_prefix_mismatch';
            $collision['reason'] = sprintf('多站点站点 (blog_id=%d) 检测到 %d 个历史附件缺少当前防撞前缀 (%s)。', $collision['blog_id'], $mismatch_count, $collision['effective_prefix']);
            $warnings[] = 'multisite_prefix_collision_risk: ' . $collision['reason'];
        }

        $woo_policy = (string) ($opts['woo_policy'] ?? 'exclude');
        $woo_active = class_exists('Wpsss_Woo') && Wpsss_Woo::is_active();
        $private_signing_ready = ($woo_policy === 'private') && $configured && $credentials_set;
        $woo_status = 'ok';
        $woo_note = '付费下载目录默认保留在本地，不进公共存储桶。';
        if ($woo_policy === 'private') {
            if ($private_signing_ready) {
                $woo_note = '付费下载目录采用 private ACL 进桶，并通过强制签名 URL 分发。';
                $oks[] = 'woo_policy=private（私有签名就绪）';
            } else {
                $woo_status = 'warning';
                $woo_note = 'woo_policy 已设为 private，但存储桶或签名凭据尚未就绪。';
                $warnings[] = $woo_note;
            }
        } elseif ($woo_policy === 'off') {
            $signed_global = ((string) ($opts['url_access'] ?? 'public') === 'signed');
            if (!$signed_global) {
                $woo_status = 'warning';
                $woo_note = 'woo_policy=off 且当前为公开读模式，付费下载文件进桶后存在未签名直链风险。';
                $warnings[] = $woo_note;
            } else {
                $woo_note = 'woo_policy=off，依赖全站签名访问保护下载链接。';
            }
        } else {
            $oks[] = 'woo_policy=exclude（本地隔离）';
        }

        return [
            'healthy' => ($blockers === []),
            'status' => $blockers !== [] ? 'blocked' : ($warnings !== [] ? 'warning' : 'healthy'),
            'blockers' => array_values(array_unique($blockers)),
            'warnings' => array_values(array_unique($warnings)),
            'oks' => array_values(array_unique($oks)),
            'multisite_prefix_collision_risk' => (bool) $collision['risk'],
            'checks' => [
                'config_integrity' => [
                    'configured' => $configured,
                    'bucket_set' => trim((string) ($opts['bucket'] ?? '')) !== '',
                    'credentials_set' => $credentials_set,
                    'keep_local' => ((string) ($opts['keep_local'] ?? '1') === '1'),
                    'public_base' => Wpsss_Options::public_base($opts),
                ],
                'multisite_prefix' => $collision,
                'prefix_mismatch' => [
                    'checked' => (int) ($scan['checked'] ?? 0),
                    'mismatch_count' => $mismatch_count,
                    'mismatch_items' => $mismatch_items,
                ],
                'woo_policy' => [
                    'policy' => $woo_policy,
                    'woocommerce_active' => $woo_active,
                    'private_signing_enabled' => ($woo_policy === 'private' || ((string) ($opts['url_access'] ?? 'public') === 'signed')),
                    'private_signing_ready' => $private_signing_ready,
                    'status' => $woo_status,
                    'note' => $woo_note,
                ],
            ],
        ];
    }

    /**
     * @param mixed $input
     * @return array<string, mixed>|WP_Error
     */
    public static function execute_offload_queue($input = [])
    {
        if (!self::permission_manage_options($input)) {
            return new WP_Error('wpsss_forbidden', __('权限不足，需要 manage_options 权限。', 'wpsss'), ['status' => 403]);
        }

        $args = is_array($input) ? $input : [];
        $dry_run = self::parse_dry_run($args);

        $limit = self::DEFAULT_QUEUE_LIMIT;
        if (array_key_exists('limit', $args)) {
            if (!is_numeric($args['limit']) || (int) $args['limit'] < 1) {
                return new WP_Error('wpsss_invalid_limit', __('limit 必须是不小于 1 的正整数。', 'wpsss'), ['status' => 400]);
            }
            $limit = min(self::MAX_QUEUE_LIMIT, (int) $args['limit']);
        }

        $opts = Wpsss_Options::get();
        $plugin = function_exists('wpsss') ? wpsss() : null;
        $configured = self::are_options_configured($opts, $plugin);
        if (!$dry_run && !$configured) {
            return new WP_Error('wpsss_not_configured', __('对象存储尚未配置完成，无法挂载异步补传队列。', 'wpsss'), ['status' => 400]);
        }

        $candidate_ids = ($plugin !== null && function_exists('get_posts'))
            ? $plugin->library()->pending_ids($limit)
            : [];
        $stats = ($plugin !== null) ? $plugin->library()->stats() : ['pending' => count($candidate_ids)];
        $effective_prefix = Wpsss_Options::effective_object_prefix($opts);

        if ($dry_run) {
            return [
                'dry_run' => true,
                'queued' => false,
                'configured' => $configured,
                'limit' => $limit,
                'candidate_count' => count($candidate_ids),
                'candidate_ids' => $candidate_ids,
                'total_pending' => max(count($candidate_ids), (int) ($stats['pending'] ?? 0)),
                'effective_prefix' => $effective_prefix,
                'queue' => ($plugin !== null) ? $plugin->library()->queue_snapshot() : ['pending' => count($candidate_ids), 'failed' => 0, 'cron' => '未排期', 'lock' => '空闲'],
            ];
        }

        $queued = false;
        if ($candidate_ids !== []) {
            if (function_exists('set_transient')) {
                $ttl = defined('DAY_IN_SECONDS') ? DAY_IN_SECONDS : 86400;
                set_transient('wpsss_ability_queue_batch', [
                    'ids' => $candidate_ids,
                    'limit' => $limit,
                    'blog_id' => Wpsss_Options::current_blog_id(),
                    'queued_at' => time(),
                ], $ttl);
            }
            if (class_exists('Wpsss_Library')) {
                Wpsss_Library::arm_offload_cron();
            }
            $queued = true;
        }

        return [
            'dry_run' => false,
            'queued' => $queued,
            'configured' => $configured,
            'limit' => $limit,
            'queued_count' => count($candidate_ids),
            'queued_ids' => $candidate_ids,
            'effective_prefix' => $effective_prefix,
            'cron_hook' => class_exists('Wpsss_Library') ? Wpsss_Library::CRON_HOOK : 'wpsss_offload_cron_event',
            'queue' => ($plugin !== null) ? $plugin->library()->queue_snapshot() : ['pending' => count($candidate_ids), 'failed' => 0, 'cron' => '已排期', 'lock' => '空闲'],
        ];
    }

    /**
     * @param mixed $input
     * @return array<string, mixed>|WP_Error
     */
    public static function execute_policy_update($input = [])
    {
        if (!self::permission_manage_options($input)) {
            return new WP_Error('wpsss_forbidden', __('权限不足，需要 manage_options 权限。', 'wpsss'), ['status' => 403]);
        }

        if (!is_array($input)) {
            return new WP_Error('wpsss_invalid_input', __('策略更新参数必须是对象。', 'wpsss'), ['status' => 400]);
        }

        // Hard redline: explicitly forbid touching keep_local or credential fields.
        if (array_key_exists('keep_local', $input) || array_key_exists('_allow_no_local', $input)) {
            return new WP_Error(
                'wpsss_keep_local_protected',
                __('禁止通过 AI 工具修改或关闭 keep_local（防止远端未核验前误删本地原图，须由管理员在后台人工确认）。', 'wpsss'),
                ['status' => 403]
            );
        }

        $allowed_keys = array_merge(self::POLICY_WHITELIST, ['dry_run']);
        foreach (array_keys($input) as $key) {
            if (!in_array((string) $key, $allowed_keys, true)) {
                return new WP_Error(
                    'wpsss_policy_field_forbidden',
                    sprintf(__('不允许通过此工具读取或修改字段：%s。仅支持 object_prefix、cdn_domain、woo_policy、auto_offload。', 'wpsss'), sanitize_key((string) $key)),
                    ['status' => 400]
                );
            }
        }

        $provided_policy_keys = array_values(array_intersect(self::POLICY_WHITELIST, array_keys($input)));
        if ($provided_policy_keys === []) {
            return new WP_Error(
                'wpsss_no_policy_fields',
                __('请至少提供一个允许修改的白名单策略项（object_prefix、cdn_domain、woo_policy、auto_offload）。', 'wpsss'),
                ['status' => 400]
            );
        }

        $dry_run = self::parse_dry_run($input);

        // Enforce network locks when multisite network config forbids subsite override.
        if (Wpsss_Options::is_multisite_active()) {
            $raw_net = Wpsss_Options::get_network_raw();
            if (Wpsss_Options::is_network_config_enabled($raw_net)) {
                $net = Wpsss_Options::get_network_options(false);
                if (($net['allow_subsite_override'] ?? '0') !== '1') {
                    if (in_array('cdn_domain', $provided_policy_keys, true) && trim((string) ($net['custom_domain'] ?? '')) !== '') {
                        return new WP_Error('wpsss_network_locked', __('当前多站点网络已锁定共享 CDN 自定义域，子站不可覆写。', 'wpsss'), ['status' => 403]);
                    }
                    if (in_array('object_prefix', $provided_policy_keys, true) && trim((string) ($net['object_prefix'] ?? '')) !== '') {
                        return new WP_Error('wpsss_network_locked', __('当前多站点网络已锁定统一对象前缀，子站不可覆写。', 'wpsss'), ['status' => 403]);
                    }
                }
            }
        }

        $effective_before = Wpsss_Options::get();
        $local_before = Wpsss_Options::get_local();
        $candidate_local = $local_before;

        if (array_key_exists('object_prefix', $input)) {
            if (!is_string($input['object_prefix']) && !is_numeric($input['object_prefix'])) {
                return new WP_Error('wpsss_invalid_prefix', __('object_prefix 必须是字符串。', 'wpsss'), ['status' => 400]);
            }
            $candidate_local['object_prefix'] = sanitize_text_field(trim((string) $input['object_prefix'], " \t/"));
        }

        if (array_key_exists('cdn_domain', $input)) {
            if (!is_string($input['cdn_domain'])) {
                return new WP_Error('wpsss_invalid_cdn_domain', __('cdn_domain 必须是字符串。', 'wpsss'), ['status' => 400]);
            }
            $cdn = trim($input['cdn_domain']);
            if ($cdn !== '') {
                if (preg_match('#^https?://#i', $cdn) !== 1 || !is_string(wp_parse_url($cdn, PHP_URL_HOST))) {
                    return new WP_Error('wpsss_invalid_cdn_domain', __('cdn_domain 必须是包含 http(s):// 的有效域名地址，或留空清除。', 'wpsss'), ['status' => 400]);
                }
                $cdn = untrailingslashit(esc_url_raw($cdn));
            }
            $candidate_local['custom_domain'] = $cdn;
        }

        if (array_key_exists('woo_policy', $input)) {
            $woo = is_string($input['woo_policy']) ? $input['woo_policy'] : '';
            if (!in_array($woo, ['exclude', 'private', 'off'], true)) {
                return new WP_Error('wpsss_invalid_woo_policy', __('woo_policy 仅允许 exclude、private 或 off。', 'wpsss'), ['status' => 400]);
            }
            $candidate_local['woo_policy'] = $woo;
        }

        if (array_key_exists('auto_offload', $input)) {
            if (!is_bool($input['auto_offload']) && !in_array($input['auto_offload'], [0, 1, '0', '1'], true)) {
                return new WP_Error('wpsss_invalid_auto_offload', __('auto_offload 必须是布尔值。', 'wpsss'), ['status' => 400]);
            }
            $candidate_local['auto_offload'] = ($input['auto_offload'] === true || $input['auto_offload'] === 1 || $input['auto_offload'] === '1') ? '1' : '0';
        }

        // Preserve keep_local strictly untouched.
        $candidate_local['keep_local'] = (string) ($local_before['keep_local'] ?? '1');
        unset($candidate_local['_allow_no_local']);

        $effective_candidate = $effective_before;
        foreach (['object_prefix', 'custom_domain', 'woo_policy', 'auto_offload'] as $fk) {
            if (array_key_exists($fk, $candidate_local)) {
                $effective_candidate[$fk] = (string) $candidate_local[$fk];
            }
        }

        $before_view = self::policy_snapshot($effective_before);
        $after_view = self::policy_snapshot($effective_candidate);
        $diff = [];
        foreach ($before_view as $field => $old_val) {
            if ($after_view[$field] !== $old_val) {
                $diff[$field] = [
                    'from' => $old_val,
                    'to' => $after_view[$field],
                ];
            }
        }

        if ($dry_run) {
            return [
                'dry_run' => true,
                'applied' => false,
                'changed_count' => count($diff),
                'before' => $before_view,
                'after' => $after_view,
                'diff' => $diff,
                'keep_local' => ((string) ($effective_before['keep_local'] ?? '1') === '1'),
            ];
        }

        $sanitized = Wpsss_Options::sanitize($candidate_local);
        $sanitized['keep_local'] = (string) ($local_before['keep_local'] ?? '1');
        update_option(Wpsss_Options::OPTION_KEY, $sanitized);

        $saved_effective = Wpsss_Options::get();
        $saved_view = self::policy_snapshot($saved_effective);

        return [
            'dry_run' => false,
            'applied' => true,
            'changed_count' => count($diff),
            'before' => $before_view,
            'after' => $saved_view,
            'diff' => $diff,
            'keep_local' => ((string) ($saved_effective['keep_local'] ?? '1') === '1'),
        ];
    }

    /**
     * @param array<string, mixed> $args
     */
    private static function parse_dry_run(array $args): bool
    {
        if (!array_key_exists('dry_run', $args)) {
            return true;
        }
        return !($args['dry_run'] === false || $args['dry_run'] === 'false' || $args['dry_run'] === 0 || $args['dry_run'] === '0');
    }

    /**
     * @param array<string, string> $opts
     * @return array<string, mixed>
     */
    private static function policy_snapshot(array $opts): array
    {
        return [
            'object_prefix' => (string) ($opts['object_prefix'] ?? ''),
            'effective_prefix' => Wpsss_Options::effective_object_prefix($opts),
            'cdn_domain' => (string) ($opts['custom_domain'] ?? ''),
            'woo_policy' => (string) ($opts['woo_policy'] ?? 'exclude'),
            'auto_offload' => ((string) ($opts['auto_offload'] ?? '1') !== '0'),
        ];
    }

    /**
     * @param array<string, string> $opts
     */
    private static function has_valid_credentials(array $opts): bool
    {
        $driver = (string) ($opts['driver'] ?? Wpsss_Options::DRIVER_ALIYUN);
        if ($driver === Wpsss_Options::DRIVER_ALIYUN && (($opts['oss_auth'] ?? 'ak') === 'ram')) {
            return trim((string) ($opts['oss_ram_role'] ?? '')) !== '';
        }
        return trim((string) ($opts['access_key_id'] ?? '')) !== ''
            && trim((string) ($opts['access_key_secret'] ?? '')) !== '';
    }

    /**
     * @param array<string, string> $opts
     * @param Wpsss_Plugin|null $plugin
     */
    private static function are_options_configured(array $opts, $plugin): bool
    {
        if ($plugin !== null && method_exists($plugin, 'active_driver')) {
            return $plugin->active_driver()->is_configured($opts);
        }
        return trim((string) ($opts['bucket'] ?? '')) !== '' && self::has_valid_credentials($opts);
    }
}
