<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_CLI_Commands
{
    /**
     * 看接通状态。不打印 Secret。
     *
     * ## EXAMPLES
     *
     *     wp sss status
     *
     * @when after_wp_load
     */
    public function status(array $args, array $assoc_args): void
    {
        unset($args, $assoc_args);
        $opts = Wpsss_Options::get();
        $driver = wpsss()->active_driver();
        $configured = $driver->is_configured($opts);
        WP_CLI::log('driver=' . $driver->id());
        WP_CLI::log('configured=' . ($configured ? 'yes' : 'no'));
        WP_CLI::log('bucket=' . $opts['bucket']);
        WP_CLI::log('region=' . $opts['region']);
        WP_CLI::log('access_key_id=' . $this->mask($opts['access_key_id']));
        WP_CLI::log('access_key_secret=' . ($opts['access_key_secret'] !== '' ? 'set' : 'empty'));
        WP_CLI::log('custom_domain=' . $opts['custom_domain']);
        WP_CLI::log('public_base=' . Wpsss_Options::public_base());
        WP_CLI::log('keep_local=' . $opts['keep_local']);
        WP_CLI::log('upload_thumbs=' . $opts['upload_thumbs']);
        WP_CLI::log('use_internal=' . $opts['use_internal']);
        WP_CLI::log('object_prefix=' . $opts['object_prefix']);
        WP_CLI::log('auto_rename=' . $opts['auto_rename']);
        WP_CLI::log('image_style=' . $opts['image_style']);
        WP_CLI::log('origin_protect=' . $opts['origin_protect']);
        WP_CLI::log('owns_upload_url_path=' . (string) get_option(Wpsss_Options::OWN_URL_FLAG, ''));
        if ($configured) {
            WP_CLI::success('已配置。');
        } else {
            WP_CLI::warning('未配置。wp sss set --from-env');
        }
    }

    /**
     * 写探测对象再立刻删。
     *
     * ## EXAMPLES
     *
     *     wp sss probe
     *
     * @when after_wp_load
     */
    public function probe(array $args, array $assoc_args): void
    {
        unset($args, $assoc_args);
        $opts = Wpsss_Options::get();
        $driver = wpsss()->active_driver();
        if (!$driver->is_configured($opts)) {
            WP_CLI::error('先保存桶和密钥。');
        }
        $result = $driver->probe($opts);
        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
        }
        WP_CLI::success('已写入并删除探测对象。');
    }

    /**
     * 写入设置。默认不回显密钥。
     *
     * ## OPTIONS
     *
     * [--from-env]
     * : 从 env 文件读取桶与密钥（WPSSS_OSS_BUCKET / WPSSS_OSS_REGION / WPSSS_OSS_ACCESS_KEY_ID / WPSSS_OSS_ACCESS_KEY_SECRET）。
     *
     * [--env-file=<path>]
     * : env 路径。
     *
     * [--bucket=<name>]
     * : 桶名。
     * [--region=<id>]
     * : 区域，如 oss-cn-hangzhou。
     * [--access-key-id=<id>]
     * : RAM AccessKey ID。
     * [--access-key-secret=<secret>]
     * : RAM Secret。不回显。
     * [--custom-domain=<url>]
     * : 自定义域名（HTTPS）。请确认 CDN 已指向存储桶再填，填错会导致前台图片无法访问。
     * [--keep-local=<value>]
     * : 1 留本地。0 须同时加 --allow-no-local。
     * [--upload-thumbs=<value>]
     * : 1 上传缩略图。
     * [--use-internal=<value>]
     * : 1 走内网。
     * [--driver=<id>]
     * : aliyun-oss / qcloud-cos / qiniu-kodo / huawei-obs / volc-tos / s3-compat / gcs。
     * [--app-id=<id>]
     * : COS APPID，可选。
     * [--object-prefix=<path>]
     * : 对象前缀 / 子目录。
     * [--auto-rename=<mode>]
     * : off / md5 / time。
     * [--image-style=<suffix>]
     * : 接到 URL 后的图片样式。
     * [--origin-protect=<value>]
     * : 1 原图保护。
     * [--rewrite-from=<url>]
     * : 额外改写来源。
     * [--endpoint=<url>]
     * : S3 兼容 endpoint。空着按预设拼。
     * [--s3-preset=<id>]
     * : aws / do / r2 / minio / wasabi / tos / custom。暂不支持百度 BOS。
     * [--force-path-style=<value>]
     * : 1 走 path-style。R2 / MinIO 默认 1。
     * [--site-mode=<mode>]
     * : 站点场景：domestic（国内）/ crossborder（跨境）/ mixed（混合），影响后台推荐厂商排序。
     * [--url-access=<mode>]
     * : public / signed。
     * [--signed-ttl=<seconds>]
     * : 签名有效期，默认 3600。
     * [--allow-no-local]
     * : 确认关闭本地备份（服务器不再保留副本）后再使用。
     *
     * ## EXAMPLES
     *
     *     wp sss set --from-env
     *
     * @when after_wp_load
     */
    public function set(array $args, array $assoc_args): void
    {
        unset($args);
        $current = Wpsss_Options::get();
        $incoming = [];

        if (!empty($assoc_args['from-env'])) {
            $path = isset($assoc_args['env-file'])
                ? (string) $assoc_args['env-file']
                : (string) getenv('HOME') . '/.config/linuxjoy/wpsss-test.env';
            $incoming = array_merge($incoming, $this->read_env_file($path));
        }

        $map = [
            'bucket' => 'bucket',
            'region' => 'region',
            'access-key-id' => 'access_key_id',
            'access-key-secret' => 'access_key_secret',
            'custom-domain' => 'custom_domain',
            'keep-local' => 'keep_local',
            'upload-thumbs' => 'upload_thumbs',
            'use-internal' => 'use_internal',
            'driver' => 'driver',
            'app-id' => 'app_id',
            'object-prefix' => 'object_prefix',
            'auto-rename' => 'auto_rename',
            'image-style' => 'image_style',
            'origin-protect' => 'origin_protect',
            'rewrite-from' => 'rewrite_from',
            'endpoint' => 'endpoint',
            's3-preset' => 's3_preset',
            'force-path-style' => 'force_path_style',
            'site-mode' => 'site_mode',
            'url-access' => 'url_access',
            'signed-ttl' => 'signed_ttl',
        ];
        foreach ($map as $flag => $key) {
            if (array_key_exists($flag, $assoc_args)) {
                $incoming[$key] = (string) $assoc_args[$flag];
            }
        }

        if (isset($incoming['keep_local']) && (string) $incoming['keep_local'] === '0'
            && !self::can_turn_off_keep_local($assoc_args)
        ) {
            WP_CLI::error('关闭本地备份须管理员批准。确认后加 --allow-no-local。');
        }
        if (self::can_turn_off_keep_local($assoc_args)) {
            $incoming['_allow_no_local'] = '1';
        }

        $saved = Wpsss_Options::sanitize(array_merge($current, $incoming));
        update_option(Wpsss_Options::OPTION_KEY, $saved);
        WP_CLI::success('已保存。密钥不回显。再跑 wp sss status / probe。');
    }

    /**
     * 把本地文件直接传到当前 driver。
     *
     * ## OPTIONS
     *
     * <file>
     * : 本地路径。
     *
     * [--key=<object>]
     * : 对象键。默认用文件名。
     *
     * ## EXAMPLES
     *
     *     wp sss upload ./a.png --key=manual/a.png
     *
     * @when after_wp_load
     */
    public function upload(array $args, array $assoc_args): void
    {
        $file = isset($args[0]) ? (string) $args[0] : '';
        if ($file === '' || !is_readable($file)) {
            WP_CLI::error('读不到文件。');
        }
        $key = isset($assoc_args['key']) ? ltrim((string) $assoc_args['key'], '/') : basename($file);
        $key = Wpsss_Options::apply_object_prefix($key);
        // 扩展名优先：mime_content_type() 常把 .css 标成 text/plain。
        $mime = class_exists('Wpsss_Mime', false)
            ? Wpsss_Mime::for_file($file, $key)
            : (string) (function_exists('mime_content_type') ? (mime_content_type($file) ?: '') : '');
        $result = wpsss()->active_driver()->put_object(Wpsss_Options::get(), $key, $file, $mime);
        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
        }
        Wpsss_History::add_object('upload', $key);
        WP_CLI::success('已上传 ' . $key);
    }

    /**
     * 只读扫描最近一批附件。
     *
     * ## OPTIONS
     *
     * [--limit=<n>]
     * : 默认 40。
     *
     * @when after_wp_load
     */
    public function scan(array $args, array $assoc_args): void
    {
        unset($args);
        $limit = isset($assoc_args['limit']) ? (int) $assoc_args['limit'] : 40;
        $report = (new Wpsss_Ops(wpsss()))->scan($limit);
        WP_CLI::log('checked=' . $report['checked'] . ' host=' . $report['expected_host']);
        WP_CLI::log('local_missing=' . count($report['local_missing']));
        WP_CLI::log('host_mismatch=' . count($report['host_mismatch']));
        WP_CLI::log('http=' . count($report['http']));
        WP_CLI::log('failed=' . count($report['failed']));
        WP_CLI::success('扫描结束。');
    }

    /**
     * 诊断一条附件 ID 或 URL。
     *
     * ## OPTIONS
     *
     * <input>
     * : 附件 ID 或完整 URL。
     *
     * @when after_wp_load
     */
    public function diagnose(array $args, array $assoc_args): void
    {
        unset($assoc_args);
        $input = isset($args[0]) ? (string) $args[0] : '';
        $row = (new Wpsss_Ops(wpsss()))->diagnose($input);
        WP_CLI::log(wp_json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        WP_CLI::success($row['found'] ? '已定位附件。' : '没有对应附件。');
    }

    /**
     * 按对象键删除。
     *
     * ## OPTIONS
     *
     * <key>
     * : 对象键。
     *
     * [--yes]
     * : 确认删除。
     *
     * ## EXAMPLES
     *
     *     wp sss delete manual/a.png --yes
     *
     * @when after_wp_load
     */
    public function delete(array $args, array $assoc_args): void
    {
        $key = isset($args[0]) ? ltrim((string) $args[0], '/') : '';
        if ($key === '') {
            WP_CLI::error('请提供对象键。');
        }
        if (empty($assoc_args['yes'])) {
            WP_CLI::error('删除对象须加 --yes。');
        }
        $result = wpsss()->active_driver()->delete_objects(Wpsss_Options::get(), [$key]);
        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
        }
        Wpsss_History::add_object('delete', $key);
        WP_CLI::success('已删除 ' . $key);
    }

    public static function can_turn_off_keep_local(array $assoc_args): bool
    {
        return !empty($assoc_args['allow-no-local']);
    }

    public static function mask_key(string $value): string
    {
        if ($value === '') {
            return 'empty';
        }
        $len = strlen($value);
        if ($len <= 6) {
            return 'set';
        }
        return substr($value, 0, 4) . '…' . substr($value, -2);
    }

    private function mask(string $value): string
    {
        return self::mask_key($value);
    }
}
