<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_Options_Regions
{
    /**
     * @return array<string, string>
     */
    public static function regions(?string $driver = null): array
    {
        $driver = $driver ?? self::get()['driver'];
        return self::regions_for($driver);
    }

    /**
     * @return array<string, string>
     */
    public static function regions_for(string $driver): array
    {
        switch ($driver) {
            case self::DRIVER_COS:
                return [
                    'ap-beijing' => '北京',
                    'ap-nanjing' => '南京',
                    'ap-shanghai' => '上海',
                    'ap-guangzhou' => '广州',
                    'ap-chengdu' => '成都',
                    'ap-chongqing' => '重庆',
                    'ap-hongkong' => '中国香港',
                    'ap-singapore' => '新加坡',
                    'ap-tokyo' => '东京',
                    'na-siliconvalley' => '硅谷',
                    'eu-frankfurt' => '法兰克福',
                ];
            case self::DRIVER_KODO:
                return [
                    'z0' => '华东',
                    'z1' => '华北',
                    'z2' => '华南',
                    'na0' => '北美',
                    'as0' => '东南亚',
                ];
            case self::DRIVER_OBS:
                return [
                    'cn-north-1' => '华北-北京一',
                    'cn-north-4' => '华北-北京四',
                    'cn-east-2' => '华东-上海二',
                    'cn-east-3' => '华东-上海一',
                    'cn-south-1' => '华南-广州',
                    'cn-southwest-2' => '西南-贵阳一',
                    'ap-southeast-1' => '中国-香港',
                ];
            case self::DRIVER_TOS:
                return [
                    'cn-beijing' => '华北2 北京',
                    'cn-shanghai' => '华东2 上海',
                    'cn-guangzhou' => '华南1 广州',
                    'cn-hongkong' => '中国香港',
                    'ap-southeast-1' => '亚太东南 柔佛',
                    'ap-southeast-3' => '亚太东南 雅加达',
                ];
            case self::DRIVER_GCS:
                return [
                    'auto' => '自动（HMAC）',
                    'us-central1' => '美中',
                    'europe-west1' => '欧洲西部',
                    'asia-east1' => '亚太 台湾',
                    'asia-northeast1' => '亚太 东京',
                ];
            case self::DRIVER_S3:
                return [
                    'us-east-1' => '美东 弗吉尼亚',
                    'us-west-2' => '美西 俄勒冈',
                    'eu-west-1' => '欧洲 爱尔兰',
                    'ap-southeast-1' => '亚太 新加坡',
                    'ap-northeast-1' => '亚太 东京',
                    'auto' => 'R2 auto',
                    'nyc3' => 'Spaces nyc3',
                    'cn-beijing' => 'TOS 北京',
                ];
            default:
                return [
                    'oss-cn-hangzhou' => '华东1 杭州',
                    'oss-cn-shanghai' => '华东2 上海',
                    'oss-cn-qingdao' => '华北1 青岛',
                    'oss-cn-beijing' => '华北2 北京',
                    'oss-cn-zhangjiakou' => '华北3 张家口',
                    'oss-cn-huhehaote' => '华北5 呼和浩特',
                    'oss-cn-wulanchabu' => '华北6 乌兰察布',
                    'oss-cn-shenzhen' => '华南1 深圳',
                    'oss-cn-heyuan' => '华南2 河源',
                    'oss-cn-guangzhou' => '华南3 广州',
                    'oss-cn-chengdu' => '西南1 成都',
                    'oss-cn-hongkong' => '中国香港',
                    'oss-us-west-1' => '美国西部1 硅谷',
                    'oss-us-east-1' => '美国东部1 弗吉尼亚',
                    'oss-ap-southeast-1' => '新加坡',
                    'oss-ap-northeast-1' => '日本 东京',
                    'oss-eu-central-1' => '德国 法兰克福',
                    'oss-accelerate' => '全球加速',
                    'oss-accelerate-overseas' => '海外加速',
                ];
        }
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function all_regions(): array
    {
        $out = [];
        foreach (array_keys(self::driver_ids()) as $id) {
            $out[$id] = self::regions_for($id);
        }
        return $out;
    }

    /**
     * @param array<string, string> $opts
     */
    public static function apply_object_prefix(string $key, array $opts = []): string
    {
        $opts = $opts !== [] ? $opts : self::get();
        $key = ltrim(str_replace('\\', '/', $key), '/');
        if ($key === '') {
            return '';
        }
        $blog_id = self::current_blog_id();
        if (self::is_multisite_active() && self::requires_multisite_prefix($opts, $blog_id)) {
            $key = self::collapse_duplicate_site_segments($key, $blog_id);
        }
        $prefix = self::effective_object_prefix($opts, $blog_id);
        if ($prefix === '') {
            return $key;
        }
        if ($key === $prefix || strpos($key, $prefix . '/') === 0) {
            return $key;
        }
        if (self::is_multisite_active() && self::requires_multisite_prefix($opts, $blog_id)) {
            $raw_prefix = trim(str_replace('\\', '/', (string) ($opts['object_prefix'] ?? '')), '/');
            $seg = 'sites/' . $blog_id;
            if ($raw_prefix !== '' && !self::has_site_segment($raw_prefix, $blog_id) && ($key === $seg || strpos($key, $seg . '/') === 0)) {
                return $raw_prefix . '/' . $key;
            }
            if ($raw_prefix === '' && self::has_site_segment($key, $blog_id)) {
                return $key;
            }
        }
        return $prefix . '/' . $key;
    }

    public static function is_s3_family(string $driver): bool
    {
        return $driver === self::DRIVER_S3 || $driver === self::DRIVER_TOS || $driver === self::DRIVER_GCS;
    }

    /**
     * @return array<string, array{label: string, help: string}>
     */
    public static function site_modes(): array
    {
        return [
            'domestic' => [
                'label' => '国内站',
                'help' => '站点与访客主要位于中国大陆',
            ],
            'crossborder' => [
                'label' => '跨境 · 外贸站',
                'help' => '站点在海外，管理方在国内',
            ],
            'mixed' => [
                'label' => '混合站',
                'help' => '访客来源包含境内外',
            ],
        ];
    }

    public static function sanitize_site_mode($value): string
    {
        $mode = sanitize_key((string) $value);
        return isset(self::site_modes()[$mode]) ? $mode : 'domestic';
    }

    public static function sanitize_url_access($value, ?string $driver = null): string
    {
        if ((string) $value !== 'signed') {
            return 'public';
        }
        if ($driver !== null && !self::supports_signed_get($driver)) {
            return 'public';
        }
        return 'signed';
    }

    public static function sanitize_signed_ttl($value): string
    {
        $ttl = (int) $value;
        if ($ttl < 60) {
            $ttl = 3600;
        }
        if ($ttl > 604800) {
            $ttl = 604800;
        }
        return (string) $ttl;
    }

    public static function sanitize_exclude_ext($value): string
    {
        $parts = preg_split('/[\s,;]+/', strtolower((string) $value)) ?: [];
        $out = [];
        foreach ($parts as $ext) {
            $ext = ltrim(trim($ext), '.');
            if ($ext !== '' && preg_match('/^[a-z0-9]{1,10}$/', $ext)) {
                $out[] = $ext;
            }
        }
        return implode(',', array_values(array_unique($out)));
    }

    public static function sanitize_cache_control($value): string
    {
        $value = trim((string) $value);
        if ($value === '' || !preg_match('/^[A-Za-z0-9,=\s\-]+$/', $value)) {
            return '';
        }
        return substr($value, 0, 120);
    }

    /**
     * @param array<string, string> $opts
     */
    public static function object_cache_control(array $opts): string
    {
        $raw = trim((string) ($opts['cache_control'] ?? ''));
        if ($raw !== '') {
            return $raw;
        }
        return (($opts['url_access'] ?? 'public') === 'signed')
            ? 'private, max-age=3600'
            : 'public, max-age=2592000';
    }

    /**
     * @param array<string, string> $opts
     * @return array<string, mixed>
     */
    public static function export_public(array $opts = []): array
    {
        $opts = $opts === [] ? self::get() : array_merge(self::defaults(), $opts);
        unset($opts['access_key_id'], $opts['access_key_secret'], $opts['oss_ram_role']);
        return [
            'plugin' => 'wpsss',
            'version' => defined('WPSSS_VERSION') ? WPSSS_VERSION : '',
            'exported_at' => gmdate('c'),
            'options' => $opts,
        ];
    }

    public static function supports_signed_get(string $driver): bool
    {
        return $driver === self::DRIVER_ALIYUN || self::is_s3_family($driver);
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function driver_groups_for_mode(string $mode, string $current = ''): array
    {
        $all = self::driver_groups();
        if ($mode === 'domestic') {
            $groups = ['cn' => $all['cn']];
        } elseif ($mode === 'crossborder') {
            $groups = [
                'intl' => $all['intl'],
                'cn' => $all['cn'],
            ];
        } else {
            $groups = $all;
        }
        if (self::is_s3_family($current) && $current !== self::DRIVER_TOS && !isset($groups['intl'])) {
            $groups['intl'] = $all['intl'];
        }
        return $groups;
    }

    public static function region_is_overseas(string $driver, string $region): bool
    {
        $r = strtolower($region);
        switch ($driver) {
            case self::DRIVER_ALIYUN:
                return (bool) preg_match('/^oss-(us|ap|eu|me)-|^oss-accelerate-overseas$|^oss-cn-hongkong$/', $r);
            case self::DRIVER_COS:
                return (bool) preg_match('/^(ap-hongkong|ap-singapore|ap-tokyo|na-|eu-)/', $r);
            case self::DRIVER_KODO:
                return in_array($r, ['na0', 'as0'], true);
            case self::DRIVER_OBS:
                return strpos($r, 'ap-') === 0;
            case self::DRIVER_TOS:
                return in_array($r, ['cn-hongkong', 'ap-southeast-1', 'ap-southeast-3'], true);
            case self::DRIVER_GCS:
                return true;
            case self::DRIVER_S3:
                return !in_array($r, ['cn-beijing'], true);
            default:
                return false;
        }
    }

    /**
     * @return array{cn: array<string, string>, overseas: array<string, string>}
     */
    public static function grouped_regions(string $driver): array
    {
        $cn = [];
        $overseas = [];
        foreach (self::regions_for($driver) as $id => $label) {
            if (self::region_is_overseas($driver, $id)) {
                $overseas[$id] = $label;
            } else {
                $cn[$id] = $label;
            }
        }
        return ['cn' => $cn, 'overseas' => $overseas];
    }

    /**
     * @return array<string, string>
     */
    public static function driver_help(): array
    {
        return [
            self::DRIVER_ALIYUN => '国内站点常用',
            self::DRIVER_COS => '适合已有腾讯云 COS 桶',
            self::DRIVER_KODO => '对外访问须配置自定义域名',
            self::DRIVER_OBS => '适合已有华为云 OBS 桶',
            self::DRIVER_TOS => '适合已有火山引擎 TOS 桶',
            self::DRIVER_S3 => '兼容 AWS、Cloudflare R2、MinIO',
            self::DRIVER_GCS => '适合 Google Cloud 存储桶',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function bucket_help(): array
    {
        return [
            self::DRIVER_ALIYUN => '仅填写桶名，不含域名后缀',
            self::DRIVER_COS => '格式 name-APPID',
            self::DRIVER_KODO => '仅填写空间名称',
            self::DRIVER_OBS => '仅填写桶名',
            self::DRIVER_TOS => '仅填写桶名',
            self::DRIVER_S3 => '仅填写桶名，Endpoint 另填',
            self::DRIVER_GCS => '仅填写桶名，Endpoint 另填',
        ];
    }

    /**
     * 设置页点选后的就地披露，不整页重载。
     *
     * @param array<string, string> $opts
     * @return array<string, mixed>
     */
    public static function admin_ui(array $opts): array
    {
        $regions = [];
        $defaults = [];
        foreach (array_keys(self::driver_ids()) as $id) {
            $regions[$id] = self::grouped_regions($id);
            $defaults[$id] = self::default_region($id);
        }
        $s3_family = [];
        $signed_drivers = [];
        foreach (array_keys(self::driver_ids()) as $id) {
            if (self::is_s3_family($id)) {
                $s3_family[] = $id;
            }
            if (self::supports_signed_get($id)) {
                $signed_drivers[] = $id;
            }
        }

        return [
            'savedDriver' => (string) ($opts['driver'] ?? self::DRIVER_ALIYUN),
            'savedSiteMode' => self::sanitize_site_mode($opts['site_mode'] ?? 'domestic'),
            'savedRegion' => (string) ($opts['region'] ?? ''),
            'savedKeepLocal' => (string) ($opts['keep_local'] ?? '1'),
            'configured' => ($opts['bucket'] ?? '') !== '',
            'drivers' => self::driver_ids(),
            'driverHelp' => self::driver_help(),
            'bucketHelp' => self::bucket_help(),
            'siteModes' => self::site_modes(),
            'regions' => $regions,
            'defaults' => $defaults,
            's3Family' => $s3_family,
            'signedDrivers' => $signed_drivers,
            's3Presets' => self::s3_presets(),
            'lockedPreset' => [
                self::DRIVER_TOS => 'tos',
                self::DRIVER_GCS => 'gcs',
            ],
            'groupOrder' => [
                'domestic' => ['cn'],
                'crossborder' => ['intl', 'cn'],
                'mixed' => ['cn', 'intl'],
            ],
            'copy' => [
                'preview' => '正在预览，尚未保存。',
                'savePreview' => '预览中的更改需保存后才会生效。',
                'saveDefault' => '密钥留空保存时将保留已保存的值。',
                'appIdCos' => 'APPID（COS）',
                'appIdCosHelp' => '创建桶的主账号 APPID。子账户的 APPID 无效。桶名已含 APPID 可留空。',
                'appIdR2' => 'R2 Account ID',
                'appIdR2Help' => '用于拼接服务 Endpoint。',
                's3Help' => '将自动填入默认 Endpoint。',
                'tosHelp' => '火山引擎固定为此预设。',
                'gcsHelp' => 'Google 云固定为此预设。',
                'bucketFallback' => '仅填写桶名',
                'confirmPull' => '只补 uploads 里缺失的文件。已有的本地文件不会改。继续？',
                'confirmPullDelete' => '桶里没有回收站。请确认本地已经打开核对过。删除后文章中的桶地址将无法访问，控制台通常也无法恢复。仍要删除吗？',
                'confirmRewrite' => '会写入数据库，插件不能撤销。确认已经预览，并且有数据库备份？',
                'confirmRelease' => '确认解除进桶标记？不删桶。若本地没有文件，前台图片可能无法显示。',
                'confirmClearErrors' => '确认清除失败标记？不会重新上传，只去掉错误提示。',
                'confirmMediaPull' => '确认把此附件拉回本地？本地已有同名文件时，会先把旧文件改名为「原名-local-时间戳」保留，再写入桶里的那份。',
                'confirmMediaDelete' => '此附件已进桶。永久删除会同时删掉桶内对象，没有回收站。先确认本地还有副本。仍要删除吗？',
                'confirmBulkPull' => '确认批量拉回所选附件？本地已有同名文件时，会先把旧文件改名为「原名-local-时间戳」保留，再写入桶里的那份。',
                'confirmBulkDelete' => '所选附件若已进桶，永久删除会同时删掉桶内对象，没有回收站。先确认本地还有副本。仍要删除吗？',
            ],
        ];
    }
}
