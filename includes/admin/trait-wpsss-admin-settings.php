<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_Admin_Settings
{
    // ------------------------------------------------------------------
    // Kit settings framework (Wenpai_Admin_Settings) for the advanced form.
    // ------------------------------------------------------------------

    /** @return Wenpai_Admin_Settings|null */
    public function getFramework()
    {
        if (!class_exists('Wenpai_Admin_Settings')) {
            return null;
        }
        if (class_exists('Wpsss_Wpmind')) {
            Wpsss_Wpmind::ensure_gate_filter();
        }
        $fw = Wenpai_Admin_Settings::get_instance(Wpsss_Options::OPTION_KEY);
        if (null === $fw) {
            $locked_keys = [];
            $provenance = [];
            if (function_exists('is_multisite') && is_multisite() && !(function_exists('is_network_admin') && is_network_admin()) && class_exists('Wpsss_Multisite_Store', false)) {
                $locked_keys = Wpsss_Multisite_Store::get_locked_keys();
                if (class_exists('Wpsss_Multisite_UI', false)) {
                    foreach (array_keys(Wpsss_Multisite_UI::lock_catalog()) as $lk) {
                        $src = Wpsss_Multisite_UI::field_provenance($lk);
                        if ($src !== '') {
                            $provenance[$lk] = $src;
                        }
                    }
                }
            }
            $display = class_exists('Wpsss_Ecosystem', false) ? Wpsss_Ecosystem::display() : [];
            $fw = Wenpai_Admin_Settings::register(
                Wpsss_Options::OPTION_KEY,
                $this->settingsSchema(),
                [
                    'group' => 'wpsss',
                    'layout' => 'row',
                    'plugin_slug' => 'wpsss',
                    'whitelabel' => !empty($display['whitelabel']),
                    'locked_keys' => $locked_keys,
                    'provenance' => $provenance,
                ]
            );
            if (function_exists('remove_action')) {
                remove_action('admin_init', [$fw, 'register_setting']);
            }
            $fw->ajax_action('wpsss_inspect_bucket', [$this, 'inspectAction'], ['capability' => 'manage_options']);
        }
        return $fw;
    }

    /** Boot settings schema on wpsss screens / wpsss_inspect_bucket AJAX. */
    public function register_settings_framework(): void
    {
        if (function_exists('wp_doing_ajax') && wp_doing_ajax()) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Action routing check before booting schema.
            $act = isset($_REQUEST['action']) ? sanitize_key((string) wp_unslash($_REQUEST['action'])) : '';
            if ($act !== 'wpsss_inspect_bucket') {
                return;
            }
            $this->getFramework();
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Screen/form routing check before booting schema.
        $page = isset($_GET['page']) ? sanitize_key((string) wp_unslash($_GET['page'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Option page routing check.
        $opt_page = isset($_POST['option_page']) ? sanitize_key((string) wp_unslash($_POST['option_page'])) : '';
        if ($page === 'wpsss' || $opt_page === 'wpsss') {
            $this->getFramework();
        }
    }

    /** depends_on 'hide' tree helpers. */
    private static function depRule(string $field, $value): array { return ['field' => $field, 'value' => $value]; }
    private static function depAnd(array $rules): array { return ['mode' => 'hide', 'relation' => 'AND', 'rules' => $rules]; }
    private static function depOr(array $rules): array { return ['mode' => 'hide', 'relation' => 'OR', 'rules' => $rules]; }

    /**
     * Schema for every key of wpsss_options that the advanced form edits.
     * site_mode / driver are registered for depends_on triggers and kit flatten.
     *
     * @return array<string, array<string, mixed>>
     */
    private function settingsSchema(): array
    {
        $s3 = [Wpsss_Options::DRIVER_S3, Wpsss_Options::DRIVER_TOS, Wpsss_Options::DRIVER_GCS];
        $aliyun = Wpsss_Options::DRIVER_ALIYUN;
        $cos = Wpsss_Options::DRIVER_COS;
        $signed_drivers = array_merge([$aliyun], $s3);

        $region_choices = static function () {
            $opts = Wpsss_Options::get();
            $driver = (string) ($opts['driver'] ?? Wpsss_Options::DRIVER_ALIYUN);
            $current = (string) ($opts['region'] ?? '');
            $known = Wpsss_Options::regions_for($driver);
            $choices = [];
            if ($current !== '' && !isset($known[$current])) {
                $choices[$current] = ['label' => $current . '（' . __('当前保存', 'wpsss') . '）'];
            }
            foreach (Wpsss_Options::grouped_regions($driver) as $gid => $map) {
                foreach ($map as $id => $label) {
                    $choices[$id] = ['label' => $label, 'group' => $gid];
                }
            }
            return $choices;
        };

        return [
            'site_mode' => [
                'type' => 'choice',
                'default' => 'domestic',
                'label' => __('站点场景', 'wpsss'),
                'choices' => static function () {
                    $out = [];
                    foreach (Wpsss_Options::site_modes() as $id => $row) {
                        $out[$id] = ['label' => $row['label'], 'desc' => $row['help']];
                    }
                    return $out;
                },
            ],
            'driver' => [
                'type' => 'choice',
                'default' => Wpsss_Options::DRIVER_ALIYUN,
                'label' => __('云厂商', 'wpsss'),
                'choices' => static function () {
                    $out = [];
                    foreach (Wpsss_Options::driver_ids() as $id => $label) {
                        $out[$id] = ['label' => $label, 'desc' => Wpsss_Options::driver_help()[$id] ?? ''];
                    }
                    return $out;
                },
            ],
            'bucket' => [
                'type' => 'text',
                'default' => '',
                'label' => __('桶名', 'wpsss'),
                'desc' => __('仅填写桶名', 'wpsss'),
                'actions' => [[
                    'id' => 'inspect',
                    'label' => __('读取桶信息', 'wpsss'),
                    'ajax' => 'wpsss_inspect_bucket',
                    'busy' => __('正在读取', 'wpsss'),
                    'include' => ['bucket', 'region', 'access_key_id', 'access_key_secret', 'app_id', 'endpoint', 's3_preset', 'force_path_style', 'use_internal', 'custom_domain', 'driver'],
                ]],
            ],
            'region' => [
                'type' => 'select',
                'default' => 'oss-cn-hangzhou',
                'label' => __('区域', 'wpsss'),
                'tip' => __('填写桶名与密钥后，可点击「读取桶信息」自动回填。', 'wpsss'),
                'groups' => ['cn' => __('国内', 'wpsss'), 'overseas' => __('海外', 'wpsss')],
                'choices' => $region_choices,
            ],
            'origin_region' => [
                'type' => 'text',
                'default' => '',
                'label' => __('源区域', 'wpsss'),
                'tip' => __('使用传输加速时，仍按这个区域连接阿里云。可留空，默认杭州。', 'wpsss'),
                'depends_on' => self::depAnd([
                    self::depRule('driver', $aliyun),
                    self::depRule('region', ['oss-accelerate', 'oss-accelerate-overseas']),
                ]),
            ],
            'url_access' => [
                'type' => 'select',
                'default' => 'public',
                'label' => __('对象访问', 'wpsss'),
                'desc' => __('公开读须存储桶允许匿名访问。', 'wpsss'),
                'tip' => __('签名访问支持阿里云 OSS 与 S3 / TOS / GCS，其余厂商请使用公开读。', 'wpsss'),
                'choices' => ['public' => __('公开读', 'wpsss'), 'signed' => __('签名访问', 'wpsss')],
                'depends_on' => [
                    'mode' => 'disable',
                    'field' => 'driver',
                    'value' => $signed_drivers,
                    'reason' => __('当前云厂商仅支持公开读。', 'wpsss'),
                ],
            ],
            'signed_ttl' => [
                'type' => 'number',
                'default' => '3600',
                'min' => 60,
                'max' => 604800,
                'label' => __('签名有效期（秒）', 'wpsss'),
                'tip' => __('默认 3600 秒，最长 7 天。', 'wpsss'),
                'depends_on' => self::depAnd([self::depRule('url_access', 'signed')]),
            ],
            's3_preset' => [
                'type' => 'select',
                'default' => 'aws',
                'label' => __('S3 预设', 'wpsss'),
                'desc' => __('将自动填入默认 Endpoint。', 'wpsss'),
                'depends_on' => self::depAnd([self::depRule('driver', $s3)]),
                'choices' => static function () {
                    return Wpsss_Options::s3_presets();
                },
            ],
            'endpoint' => [
                'type' => 'url',
                'default' => '',
                'label' => __('Endpoint', 'wpsss'),
                'desc' => __('留空则按上方预设生成。', 'wpsss'),
                'depends_on' => self::depAnd([self::depRule('driver', $s3)]),
            ],
            'force_path_style' => [
                'type' => 'toggle',
                'default' => false,
                'label' => __('路径风格访问', 'wpsss'),
                'tip' => __('R2、MinIO 等平台通常需要启用。', 'wpsss'),
                'depends_on' => self::depAnd([self::depRule('driver', $s3)]),
            ],
            'app_id' => [
                'type' => 'text',
                'default' => '',
                'label' => __('APPID（COS）', 'wpsss'),
                'desc' => __('创建桶的主账号 APPID。子账户的 APPID 无效。桶名已含 APPID 可留空。', 'wpsss'),
                'depends_on' => self::depOr([
                    self::depRule('driver', $cos),
                    ['relation' => 'AND', 'rules' => [
                        self::depRule('driver', Wpsss_Options::DRIVER_S3),
                        self::depRule('s3_preset', 'r2'),
                    ]],
                ]),
            ],
            'access_key_id' => [
                'type' => 'secret',
                'default' => '',
                'label' => __('访问密钥 ID', 'wpsss'),
                'desc' => __('不会在页面中显示；留空保存时保持不变。', 'wpsss'),
                'tip' => __('建议使用仅授予单桶权限的 RAM 子用户 AccessKey ID。', 'wpsss'),
            ],
            'access_key_secret' => [
                'type' => 'secret',
                'default' => '',
                'label' => __('访问密钥 Secret', 'wpsss'),
                'desc' => __('不会在页面中显示；留空保存时保持不变。', 'wpsss'),
            ],
            'use_internal' => [
                'type' => 'toggle',
                'default' => false,
                'label' => __('走内网', 'wpsss'),
                'tip' => __('网站服务器与存储桶在同一区域时可启用，减少公网流量消耗。', 'wpsss'),
            ],
            'oss_signature' => [
                'type' => 'select',
                'default' => 'v4',
                'label' => __('签名版本', 'wpsss'),
                'tip' => __('默认 V4。部分新区域只认 V4；旧对接可改回 V1。', 'wpsss'),
                'depends_on' => self::depAnd([self::depRule('driver', $aliyun)]),
                'choices' => ['v4' => 'V4', 'v1' => 'V1'],
            ],
            'oss_auth' => [
                'type' => 'select',
                'default' => 'ak',
                'label' => __('凭证', 'wpsss'),
                'tip' => __('一般用 RAM 子用户密钥。网站服务器是阿里云 ECS 且绑了角色时，可选实例角色，不必再填密钥。', 'wpsss'),
                'depends_on' => self::depAnd([self::depRule('driver', $aliyun)]),
                'choices' => ['ak' => 'AccessKey', 'ram' => 'ECS 实例 RAM 角色'],
            ],
            'oss_ram_role' => [
                'type' => 'text',
                'default' => '',
                'label' => __('RAM 角色名', 'wpsss'),
                'desc' => __('留空由实例元数据自动返回。', 'wpsss'),
                'tip' => __('仅阿里云 ECS 绑定实例角色时生效，临时密钥不会写入设置。', 'wpsss'),
                'depends_on' => self::depAnd([
                    self::depRule('driver', $aliyun),
                    self::depRule('oss_auth', 'ram'),
                ]),
            ],
            'keep_local' => [
                'type' => 'toggle',
                'default' => '1',
                'values' => ['1', '0'],
                'label' => __('本地备份', 'wpsss'),
                'desc' => __('文件进桶后仍在 uploads 保留副本；关闭须先勾选风险确认。', 'wpsss'),
                'tip' => __('默认开启以保障故障可恢复；关闭后新上传媒体同步进桶将删除服务器本地副本。', 'wpsss'),
            ],
            'upload_thumbs' => [
                'type' => 'toggle',
                'default' => '1',
                'values' => ['1', '0'],
                'label' => __('同时上传缩略图', 'wpsss'),
                'tip' => __('开启后，附件生成的各尺寸缩略图也会一并上传至存储桶。', 'wpsss'),
            ],
            'custom_domain' => [
                'type' => 'url',
                'default' => '',
                'label' => __('自定义域名', 'wpsss'),
                'desc' => __('七牛云必须填写 HTTPS 自定义域名。', 'wpsss'),
                'tip' => __('访客看到的媒体地址。只要 CDN 已经指向存储桶，填它的 HTTPS 地址即可，不限定厂商。', 'wpsss'),
            ],
            'object_prefix' => [
                'type' => 'text',
                'default' => '',
                'label' => __('对象前缀 / 子目录', 'wpsss'),
                'tip' => __('相当于对象路径前缀，如 media。', 'wpsss'),
            ],
            'auto_rename' => [
                'type' => 'select',
                'default' => 'off',
                'label' => __('自动重命名', 'wpsss'),
                'tip' => __('上传时自动重命名，降低直链被猜测的风险。', 'wpsss'),
                'choices' => [
                    'off' => __('不改文件名', 'wpsss'),
                    'md5' => 'MD5',
                    'time' => __('时间戳+随机', 'wpsss'),
                ],
            ],
            'image_style' => [
                'type' => 'text',
                'default' => '',
                'label' => __('图片样式', 'wpsss'),
                'tip' => __('填写后接到每张图片地址后面，由存储桶做缩放或质量处理。以 ? 开头视为查询参数，例如 ?x-oss-process=image/quality,q_80。GIF 与 SVG 不会追加。', 'wpsss'),
            ],
            'origin_protect' => [
                'type' => 'toggle',
                'default' => false,
                'label' => __('原图保护', 'wpsss'),
                'desc' => __('未填写图片样式时不生效。', 'wpsss'),
                'tip' => __('打开后，媒体库和文章里的原图也会带上上面的样式，避免访客直接打开未处理的原图。', 'wpsss'),
            ],
            'exclude_ext' => [
                'type' => 'text',
                'default' => '',
                'label' => __('不进桶的扩展名', 'wpsss'),
                'tip' => __('逗号分隔。php、htaccess 等可执行文件始终拒绝。', 'wpsss'),
            ],
            'woo_policy' => [
                'type' => 'select',
                'default' => 'exclude',
                'label' => __('付费下载目录', 'wpsss'),
                'tip' => __('作用于 uploads/woocommerce_uploads 商品文件。不进桶=留在服务器，靠本地权限拦截；私有进桶=对象不公开，下载地址带签名；照常=跟随全站设置。', 'wpsss'),
                'choices' => [
                    'exclude' => __('不进桶', 'wpsss'),
                    'private' => __('私有进桶，下载走签名', 'wpsss'),
                    'off' => __('照常进桶', 'wpsss'),
                ],
            ],
            'skip_exist' => [
                'type' => 'toggle',
                'default' => false,
                'label' => __('远端已有则跳过', 'wpsss'),
                'tip' => __('补传前先检查桶里是否已有同名对象；已有则跳过，不覆盖。', 'wpsss'),
            ],
            'cache_control' => [
                'type' => 'text',
                'default' => '',
                'label' => 'Cache-Control',
                'tip' => __('写入对象响应头。留空则公开读 30 天、签名访问 1 小时。', 'wpsss'),
            ],
            'rewrite_from' => [
                'type' => 'url',
                'default' => '',
                'label' => __('额外改写来源', 'wpsss'),
                'tip' => __('迁移域名时，在此填写原 CDN 地址。', 'wpsss'),
            ],
            'ci_group' => [
                'type' => 'group',
                'label' => __('COS 数据万象', 'wpsss'),
                'tip' => __('压缩与文档预览追加到 URL。内容审核会检查新评论。', 'wpsss'),
                'depends_on' => self::depAnd([self::depRule('driver', $cos)]),
                'fields' => ['ci_slim', 'ci_preview', 'ci_audit'],
            ],
            'ci_slim' => [
                'type' => 'toggle',
                'default' => false,
                'label' => __('图片极智压缩 / webp', 'wpsss'),
            ],
            'ci_preview' => [
                'type' => 'toggle',
                'default' => false,
                'label' => __('文档预览参数', 'wpsss'),
            ],
            'ci_audit' => [
                'type' => 'toggle',
                'default' => false,
                'label' => __('内容审核', 'wpsss'),
            ],
            'wpmind_moderation_enabled' => [
                'type' => 'toggle',
                'default' => false,
                'label' => __('评论文本 AI 内容安全审核', 'wpsss'),
                'tip' => (class_exists('Wpsss_Wpmind') && Wpsss_Wpmind::is_plugin_active() && !Wpsss_Wpmind::is_available())
                    ? __('已启用文派心思，请先在文派心思中配置至少一个 AI 服务商后再开启。', 'wpsss')
                    : __('复用文派心思审核通道对新评论文本进行安全复核，未启用时自动回退原有审核链路。', 'wpsss'),
                'requires_plugin' => 'wpmind',
                'requires_plugin_args' => (class_exists('Wpsss_Wpmind') && Wpsss_Wpmind::is_plugin_active() && !Wpsss_Wpmind::is_available())
                    ? ['wpsss_require_provider' => true, 'feature_desc' => __('文派心思尚未配置服务商，配置后解锁。', 'wpsss'), 'active_desc' => __('已联动文派心思统一审核通道。', 'wpsss'), 'cta_label' => __('配置服务商', 'wpsss'), 'cta_url' => Wpsss_Wpmind::wpmind_settings_url(), 'manage_label' => __('打开设置', 'wpsss')]
                    : ['wpsss_require_provider' => true, 'feature_desc' => __('启用文派心思后解锁评论文本 AI 内容安全审核。', 'wpsss'), 'active_desc' => __('已联动文派心思统一审核通道。', 'wpsss'), 'cta_label' => __('了解文派心思', 'wpsss'), 'manage_label' => __('打开设置', 'wpsss')],
            ],
        ];
    }

    /**
     * Kit field action: 读取桶信息. posted_values() hands over sanitized
     * field values keyed by field id; fill logic lives in admin.js listening
     * for the `wenpai:action` event.
     *
     * @param array<string, mixed> $values
     * @return array{ok: bool, message: string, data?: array<string, mixed>}
     */
    public function inspectAction(array $values): array
    {
        $result = $this->inspect_core($values);
        if (is_wp_error($result)) {
            return ['ok' => false, 'message' => $this->friendly_error_message($result)];
        }
        $notes = array_values(array_filter((array) ($result['notes'] ?? [])));
        $message = $notes !== [] ? implode(' ', array_map('strval', $notes)) : __('已填入建议值，请点「保存设置」。', 'wpsss');
        return ['ok' => true, 'message' => $message, 'data' => $result];
    }

    /** @param array<string, mixed> $in @return array<string, mixed>|WP_Error */
    private function inspect_core(array $in)
    {
        $saved = Wpsss_Options::get();
        $driver_id = isset($in['driver']) ? sanitize_key((string) $in['driver']) : (string) $saved['driver'];
        $driver = $this->plugin->driver($driver_id);
        if ($driver === null) {
            return new WP_Error('wpsss_driver', __('未知厂商。', 'wpsss'));
        }

        $settings = $saved;
        $settings['driver'] = $driver_id;
        $text_keys = ['bucket', 'region', 'access_key_id', 'access_key_secret', 'app_id', 'endpoint', 's3_preset', 'force_path_style', 'use_internal', 'custom_domain'];
        foreach ($text_keys as $key) {
            if (!isset($in[$key])) {
                continue;
            }
            $value = sanitize_text_field((string) wp_unslash((string) $in[$key]));
            if (in_array($key, ['endpoint', 'custom_domain'], true) && $value !== '' && self::points_at_private_host($value)) {
                return new WP_Error('wpsss_private_host', __('探测地址不能指向内网、回环或链路本地地址。', 'wpsss'));
            }
            if ($value !== '') {
                $settings[$key] = $value;
            }
        }
        if (($settings['access_key_id'] ?? '') === '') {
            $settings['access_key_id'] = $saved['access_key_id'];
        }
        if (($settings['access_key_secret'] ?? '') === '') {
            $settings['access_key_secret'] = $saved['access_key_secret'];
        }
        if (($settings['bucket'] ?? '') === '' || ($settings['access_key_id'] ?? '') === '' || ($settings['access_key_secret'] ?? '') === '') {
            return new WP_Error('wpsss_incomplete', __('请先填写桶名与密钥；已保存的密钥可留空。', 'wpsss'));
        }

        return $driver->inspect_bucket($settings);
    }

    protected function friendly_error_message(WP_Error $error): string
    {
        return Wpsss_Options::sanitize_error_message($error);
    }
}
