<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_CLI_Doctor
{
    /**
     * 体检：桶、本地备份、密钥、upload_url_path、匿名可读。
     *
     * BLOCK 才失败。WARN 不阻断（例如匿名 403）。
     *
     * @when after_wp_load
     */
    public function doctor(array $args, array $assoc_args): void
    {
        unset($args, $assoc_args);
        $opts = Wpsss_Options::get();
        $report = self::doctor_findings(
            $opts,
            (string) get_option('upload_url_path', ''),
            (string) get_option(Wpsss_Options::OWN_URL_FLAG, '')
        );
        $sample = $this->doctor_sample_public_url();
        if ($sample !== '') {
            $code = self::anonymous_http_status($sample);
            $access = (string) ($opts['url_access'] ?? 'public');
            if (self::classify_anonymous_http($code, $access) === 'ok') {
                if ($access === 'signed' && ($code === 403 || $code === 401)) {
                    $report['oks'][] = '匿名 ' . $code . ' 属预期（签名访问）';
                } else {
                    $report['oks'][] = '匿名可读 HTTP ' . $code;
                }
            } else {
                $report['warnings'][] = self::anonymous_read_message($code);
            }
        }
        foreach ($report['oks'] as $line) {
            WP_CLI::log('OK    ' . $line);
        }
        foreach ($report['warnings'] as $line) {
            WP_CLI::warning('WARN  ' . $line);
        }
        foreach ($report['blockers'] as $line) {
            WP_CLI::log('BLOCK ' . $line);
        }
        WP_CLI::log('upload_url_path=' . $report['upload_url_path']);
        WP_CLI::log('owns=' . $report['owns']);
        $stats = wpsss()->library()->stats();
        WP_CLI::log('attachments=' . $stats['total'] . ' offloaded=' . $stats['offloaded'] . ' pending=' . $stats['pending']);
        if (!empty($stats['offloaded_bytes'])) {
            WP_CLI::log('offloaded_bytes=' . size_format((int) $stats['offloaded_bytes']));
        }
        $queue = wpsss()->library()->queue_snapshot();
        WP_CLI::log(sprintf('队列：待补传 %d，失败 %d，后台任务 %s，运行锁 %s。', $queue['pending'], $queue['failed'], $queue['cron'], $queue['lock']));
        if ($report['blockers'] === []) {
            WP_CLI::success('体检完成：无阻断项。');
            return;
        }
        WP_CLI::error('doctor 有阻断：' . implode(' / ', $report['blockers']));
    }

    /**
     * @return array<string, string>
     */
    private function read_env_file(string $path): array
    {
        if (!is_readable($path)) {
            WP_CLI::error('读不到 env：' . $path);
        }
        $out = self::parse_env_text((string) file_get_contents($path));
        if ($out === []) {
            WP_CLI::error('env 里没有 WPSSS_OSS_*。');
        }
        return $out;
    }

    /**
     * @return array<string, string>
     */
    public static function parse_env_text(string $text): array
    {
        $out = [];
        $map = [
            'WPSSS_OSS_BUCKET' => 'bucket',
            'WPSSS_OSS_REGION' => 'region',
            'WPSSS_OSS_ACCESS_KEY_ID' => 'access_key_id',
            'WPSSS_OSS_ACCESS_KEY_SECRET' => 'access_key_secret',
        ];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim((string) $line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v, " \t\"'");
            if (isset($map[$k])) {
                $out[$map[$k]] = $v;
            }
        }
        return $out;
    }

    /**
     * @param array<string, string> $opts
     * @return array{blockers: string[], warnings: string[], oks: string[], upload_url_path: string, owns: string}
     */
    public static function doctor_findings(array $opts, string $upload_url_path, string $owns): array
    {
        $blockers = [];
        $warnings = [];
        $oks = [];
        $bucket = (string) ($opts['bucket'] ?? '');
        if ($bucket === '') {
            $blockers[] = 'bucket 空。先 wp sss set --from-env';
        } else {
            $oks[] = 'bucket 已配置';
        }
        if (($opts['keep_local'] ?? '') !== '1') {
            $blockers[] = 'keep_local=0。关闭须管理员批准。';
        } else {
            $oks[] = 'keep_local=1';
        }
        $ram = (($opts['driver'] ?? '') === 'aliyun-oss' || ($opts['driver'] ?? '') === '')
            && (($opts['oss_auth'] ?? 'ak') === 'ram');
        if ($ram) {
            $oks[] = 'oss_auth=ram';
        } elseif (($opts['access_key_id'] ?? '') === '' || ($opts['access_key_secret'] ?? '') === '') {
            $blockers[] = '密钥未齐。wp sss set --from-env';
        } else {
            $oks[] = '密钥已配置（不回显）';
        }
        $mode = (string) ($opts['site_mode'] ?? 'domestic');
        if (!in_array($mode, ['domestic', 'crossborder', 'mixed'], true)) {
            $mode = 'domestic';
        }
        $oks[] = 'site_mode=' . $mode;
        if (($opts['url_access'] ?? 'public') === 'signed') {
            $oks[] = 'url_access=signed';
        }
        if (method_exists('Wpsss_Options', 'runtime_warnings')) {
            foreach (Wpsss_Options::runtime_warnings($opts) as $line) {
                if ($line !== '' && !in_array($line, $warnings, true) && !in_array($line, $blockers, true)) {
                    $warnings[] = $line;
                }
            }
        }
        $ms_collision_risk = false;
        if (method_exists('Wpsss_Options', 'check_multisite_prefix_collision')) {
            $ms = Wpsss_Options::check_multisite_prefix_collision($opts);
            $ms_collision_risk = !empty($ms['risk']);
            if (!empty($ms['is_multisite'])) {
                if ($ms_collision_risk) {
                    $msg = 'multisite_prefix_collision_risk: ' . (string) ($ms['reason'] ?? '');
                    if (($ms['code'] ?? '') === 'cross_blog_prefix' || ($ms['code'] ?? '') === 'missing_subsite_segment') {
                        $blockers[] = $msg;
                    } else {
                        $warnings[] = $msg;
                    }
                } elseif (!empty($ms['effective_prefix'])) {
                    $oks[] = 'multisite_prefix=' . (string) $ms['effective_prefix'];
                }
            }
        }
        return [
            'blockers' => $blockers,
            'warnings' => $warnings,
            'oks' => $oks,
            'upload_url_path' => $upload_url_path,
            'owns' => $owns,
            'multisite_prefix_collision_risk' => $ms_collision_risk,
        ];
    }

    /**
     * 200 才算访客能读。403 是 WARN，不阻断。
     */
    public static function classify_anonymous_http(int $code, string $url_access = 'public'): string
    {
        if ($url_access === 'signed') {
            return $code === 200 || $code === 403 || $code === 401 ? 'ok' : 'warn';
        }
        return $code === 200 ? 'ok' : 'warn';
    }

    public static function anonymous_read_message(int $code): string
    {
        if ($code === 403 || $code === 401) {
            return '匿名无法读取对象（HTTP ' . $code . '）。公开读模式下前台图片可能无法显示。可改用「签名访问」，或开启桶公共读 / 配置自定义域名。';
        }
        if ($code === 0) {
            return '匿名探测没返回状态。不能当可读。';
        }
        return '匿名读对象 HTTP ' . $code . '。200 才是访客能看。';
    }

    /**
     * 后台概览用的体检摘要（不回显密钥）。
     *
     * @param array<string, string> $opts
     * @return array{
     *   healthy: bool,
     *   tone: string,
     *   label: string,
     *   blockers: string[],
     *   warnings: string[],
     *   oks: string[]
     * }
     */
    public static function doctor_report(array $opts, bool $probe_http = true): array
    {
        $raw = self::doctor_findings(
            $opts,
            (string) get_option('upload_url_path', ''),
            (string) get_option(Wpsss_Options::OWN_URL_FLAG, '')
        );
        $blockers = array_map([self::class, 'doctor_line_for_admin'], $raw['blockers']);
        $warnings = array_map([self::class, 'doctor_line_for_admin'], $raw['warnings']);
        $oks = array_map([self::class, 'doctor_line_for_admin'], $raw['oks']);

        $sample = $probe_http ? self::sample_offloaded_attachment_url() : '';
        if ($sample !== '') {
            $code = self::anonymous_http_status($sample);
            $access = (string) ($opts['url_access'] ?? 'public');
            if (self::classify_anonymous_http($code, $access) === 'ok') {
                if ($access === 'signed' && ($code === 403 || $code === 401)) {
                    $oks[] = '匿名访问受限，符合签名访问设置';
                } else {
                    $oks[] = '样本对象可匿名访问（HTTP ' . $code . '）';
                }
            } else {
                $warnings[] = self::anonymous_read_message_for_admin($code, $access);
            }
        }

        $healthy = $blockers === [];
        $tone = $healthy ? ($warnings === [] ? 'ok' : 'warn') : 'block';
        if (!$healthy) {
            $label = __('存在阻断项', 'wpsss');
        } elseif ($warnings !== []) {
            $label = __('有警告', 'wpsss');
        } else {
            $label = __('运行正常', 'wpsss');
        }

        return [
            'healthy' => $healthy,
            'tone' => $tone,
            'label' => $label,
            'blockers' => $blockers,
            'warnings' => $warnings,
            'oks' => $oks,
        ];
    }

    public static function sample_offloaded_attachment_url(): string
    {
        $ids = get_posts([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'meta_key' => Wpsss_Library::META_OFFLOADED,
            'meta_value' => '1',
        ]);
        if ($ids === []) {
            return '';
        }
        $url = wp_get_attachment_url((int) $ids[0]);
        return is_string($url) ? $url : '';
    }

    private static function doctor_line_for_admin(string $line): string
    {
        $map = [
            'bucket 空。先 wp sss set --from-env' => '尚未填写存储桶名称',
            'bucket 已配置' => '存储桶已配置',
            'keep_local=0。关闭须管理员批准。' => '本地备份已关闭，须管理员批准',
            'keep_local=1' => '本地备份已开启',
            'oss_auth=ram' => '凭证方式：ECS 实例 RAM 角色',
            '密钥未齐。wp sss set --from-env' => '访问密钥尚未配置完整',
            '密钥已配置（不回显）' => '访问密钥已保存',
            'site_mode=domestic' => '站点场景：国内站',
            'site_mode=crossborder' => '站点场景：跨境 · 外贸站',
            'site_mode=mixed' => '站点场景：混合站',
            'url_access=signed' => '对象访问：签名 URL',
            '七牛必须填写 HTTPS 自定义域名，默认域不能给访客用。' => '七牛须填写 HTTPS 自定义域名，否则前台没有对外地址',
            '阿里默认域名 2019 年后常强制下载不预览。请配自定义域或改签名访问。' => '阿里默认域名常强制下载，请配自定义域或改签名访问',
            'COS 的 APPID 是桶创建者的，不是子账户的。' => 'COS 的 APPID 须填桶主账号，不是子账户',
            'upload_url_path 不能是「.」，删除远端会失败。' => '媒体地址前缀不能是「.」，否则删除远端会失败',
            '实例 RAM 角色名为空时，会向 ECS 元数据询问；失败则无法进桶。' => 'RAM 角色未填写，插件会向服务器元数据接口取临时密钥；取不到就无法进桶',
        ];
        if (isset($map[$line])) {
            return $map[$line];
        }
        if (strpos($line, 'multisite_prefix=') === 0) {
            return '多站点路径隔离前缀：' . substr($line, strlen('multisite_prefix='));
        }
        if (strpos($line, 'multisite_prefix_collision_risk:') === 0) {
            $detail = trim(substr($line, strlen('multisite_prefix_collision_risk:')));
            if (preg_match('/blog_id=(\d+).*object_prefix\s*\(([^)]+)\)/u', $detail, $m) === 1) {
                return sprintf('当前子站（站点 #%d）配置的对象路径前缀（%s）指向其他子站目录，存在覆盖风险', (int) $m[1], $m[2]);
            }
            if (preg_match('/blog_id=(\d+).*生效前缀\s*\(([^)]*)\).*sites\/(\d+)/u', $detail, $m) === 1) {
                return sprintf('当前子站（站点 #%d）生效的对象路径前缀（%s）缺少 sites/%d/ 隔离段，存在撞键风险', (int) $m[1], $m[2], (int) $m[3]);
            }
            if (strpos($detail, 'force_multisite_prefix') !== false) {
                return '多站点主站处于共享存储桶模式，尚未设置对象路径前缀或开启主站独立路径隔离，根路径存在重名覆盖风险';
            }
            $plain = str_replace(
                ['blog_id=', 'object_prefix', 'force_multisite_prefix'],
                ['站点编号 ', '对象路径前缀', '主站独立路径隔离'],
                $detail
            );
            return $plain !== '' ? $plain : '多站点路径前缀存在撞键风险，请检查对象路径前缀设置';
        }
        if (strpos($line, 'site_mode=') === 0) {
            return '站点场景：' . substr($line, strlen('site_mode='));
        }
        return $line;
    }

    private static function anonymous_read_message_for_admin(int $code, string $url_access): string
    {
        if ($url_access === 'signed') {
            if ($code === 0) {
                return '未能探测样本对象，请稍后在工具页测试连通';
            }
            return '样本对象匿名访问 HTTP ' . $code . '，请检查签名设置';
        }
        if ($code === 403 || $code === 401) {
            return '样本对象禁止匿名访问（HTTP ' . $code . '）；公开读模式下前台图片可能无法显示';
        }
        if ($code === 0) {
            return '未能探测样本对象，请稍后在工具页测试连通';
        }
        return '样本对象匿名访问 HTTP ' . $code . '，公开读通常应为 200';
    }

    public static function anonymous_http_status(string $url): int
    {
        if ($url === '' || !function_exists('wp_remote_head')) {
            return 0;
        }
        $response = wp_remote_head(
            $url,
            [
                'timeout' => 15,
                'redirection' => 0,
            ]
        );
        if (is_wp_error($response)) {
            return 0;
        }
        return (int) wp_remote_retrieve_response_code($response);
    }

    private function doctor_sample_public_url(): string
    {
        return self::sample_offloaded_attachment_url();
    }

    /**
     * @param array<string, mixed> $assoc_args
     */
}
