<?php
defined('ABSPATH') || exit;
/** @var array<string, mixed> $view */
$url = $view['url'];
$opts = $view['opts'];
$mode = (string) $view['mode'];
$key = Wpsss_Options::OPTION_KEY;
$saved_driver = (string) $opts['driver'];
$saved_site_mode = Wpsss_Options::sanitize_site_mode($opts['site_mode'] ?? 'domestic');
$driver = $saved_driver;
$site_mode = $saved_site_mode;
$site_modes = Wpsss_Options::site_modes();
$regions = Wpsss_Options::regions_for($driver);
$region_label = $regions[$opts['region']] ?? $opts['region'];
$adv = $mode === 'advanced';
$drivers = Wpsss_Options::driver_ids();
$public_base = (string) ($view['public_base'] ?? '');
$has_style = trim((string) ($opts['image_style'] ?? '')) !== '';
$groups = Wpsss_Options::driver_groups();
$group_label = [
    'cn' => '国内云',
    'intl' => '国际与兼容云',
];
$driver_help = Wpsss_Options::driver_help();
$url_access = ($opts['url_access'] ?? 'public') === 'signed' ? 'signed' : 'public';
?>
<?php $setup_done = ($opts['setup_completed_at'] ?? '') !== ''; ?>
<div class="wenpai-page-head">
  <div>
    <h1 class="wenpai-h1"><?php echo esc_html__('设置', 'wpsss'); ?></h1>
    <p class="wenpai-lede"><?php echo $adv ? esc_html__('桶与密钥保存后生效；开关仍即时生效。', 'wpsss') : esc_html__('开关即时生效。', 'wpsss'); ?></p>
    <?php if (!$setup_done && !$view['configured']) : ?>
      <div class="wpsss-setup-hint">
        <span><?php echo esc_html__('首次配置？', 'wpsss'); ?></span>
        <?php
        echo Wenpai_Admin_UI::button_html([
            'label' => __('走 4 步设置向导', 'wpsss'),
            'href' => $url('setup'),
            'variant' => 'ghost',
            'size' => 'sm',
            'class' => 'wpsss-setup-hint__link',
        ]);
        ?>
      </div>
    <?php endif; ?>
  </div>
  <div class="mode">
    <?php
    echo Wenpai_Admin_UI::mode_switch_html(array(
      'icon' => 'eye',
      'label' => __('显示', 'wpsss'),
      'wrap' => false,
      'items' => array(
        array('label' => __('简单', 'wpsss'), 'href' => $url('settings', ['mode' => 'simple']), 'current' => !$adv),
        array('label' => __('高级', 'wpsss'), 'href' => $url('settings', ['mode' => 'advanced']), 'current' => $adv),
      ),
    ));
    ?>
    <?php if ($adv) : ?>
      <button class="btn btn-primary" type="submit" form="wpsss-settings-form"><?php echo esc_html__('保存设置', 'wpsss'); ?></button>
    <?php endif; ?>
  </div>
</div>

<?php if ($adv) : ?>
  <div class="notice info wpsss-preview-banner" hidden>
    <?php echo Wpsss_Icons::svg('info'); ?>
    <span class="js-wpsss-preview-text"></span>
    <button type="button" class="btn btn-ghost js-wpsss-revert"><?php echo esc_html__('恢复已保存值', 'wpsss'); ?></button>
  </div>
<?php endif; ?>

<?php if (class_exists('Wpsss_Multisite_UI', false)) { Wpsss_Multisite_UI::render_scope_banner(false); } ?>
<?php if ($adv) : ?>
<form method="post" action="<?php echo esc_url(admin_url('options.php')); ?>" id="wpsss-settings-form" class="wenpai-stack">
  <?php settings_fields('wpsss'); ?>
<?php else : ?>
<div class="wenpai-stack">
<?php endif; ?>
  <?php if ($adv || !$view['configured']) : ?>
  <section class="card" id="wpsss-scene">
    <h2 class="section-title"><?php echo Wpsss_Icons::svg('map'); ?> <?php echo esc_html__('站点场景', 'wpsss'); ?></h2>
    <?php if ($adv) : ?><p class="section-desc"><?php echo esc_html__('仅调整推荐厂商列表，不会更改已保存的存储桶。', 'wpsss'); ?></p><?php endif; ?>
    <?php if (!$adv) : ?>
    <form class="wpsss-toggle-form js-wpsss-instant" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <input type="hidden" name="action" value="wpsss_quick" />
      <?php wp_nonce_field('wpsss_quick'); ?>
    <?php endif; ?>
    <div class="choice-cards<?php echo $adv ? ' is-compact' : ''; ?>">
      <?php foreach ($site_modes as $id => $row) : ?>
        <?php $on = $site_mode === $id; ?>
        <label class="choice<?php echo $on ? ' is-on' : ''; ?>">
          <?php if ($adv) : ?>
            <input type="radio" name="<?php echo esc_attr($key); ?>[site_mode]" value="<?php echo esc_attr($id); ?>" data-wpsss-disclose="site_mode" <?php checked($on); ?> />
          <?php else : ?>
            <input type="radio" name="site_mode" value="<?php echo esc_attr($id); ?>" <?php checked($on); ?> />
          <?php endif; ?>
          <span>
            <div class="t"><?php echo esc_html($row['label']); ?></div>
            <div class="d"><?php echo esc_html($row['help']); ?></div>
          </span>
        </label>
      <?php endforeach; ?>
    </div>
    <?php if (!$adv) : ?>
      <div class="card-foot wpsss-scene-foot">
        <button class="btn btn-secondary" type="submit"><?php echo esc_html__('应用所选场景', 'wpsss'); ?></button>
      </div>
    </form>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($adv) : ?>
  <section class="card" id="wpsss-vendor">
    <h2 class="section-title"><?php echo Wpsss_Icons::svg('cloud'); ?> <?php echo esc_html__('云厂商', 'wpsss'); ?></h2>
    <p class="section-desc"><?php echo esc_html__('请选择与存储桶对应的厂商。', 'wpsss'); ?></p>
    <details class="wpsss-vendor-more"<?php echo $view['configured'] ? '' : ' open'; ?>>
      <summary class="wpsss-row">
        <div class="wpsss-tile js-wpsss-vendor-tile<?php echo $view['configured'] ? ' ok' : ''; ?>"><?php echo Wpsss_Icons::vendor($driver); ?></div>
        <div>
          <div class="t js-wpsss-vendor-title"><?php echo esc_html($drivers[$driver] ?? $driver); ?></div>
          <div class="d js-wpsss-vendor-help"><?php echo esc_html($driver_help[$driver] ?? __('点击更换厂商', 'wpsss')); ?></div>
        </div>
        <div class="r"><span class="btn btn-ghost"><span class="when-closed"><?php echo esc_html__('更换', 'wpsss'); ?></span><span class="when-open"><?php echo esc_html__('收起', 'wpsss'); ?></span></span></div>
      </summary>
      <div class="wpsss-vendor-grid">
        <?php foreach ($groups as $gid => $items) : ?>
          <div class="js-wpsss-vendor-group" data-wpsss-group="<?php echo esc_attr($gid); ?>">
            <p class="choice-group"><?php echo esc_html($group_label[$gid] ?? $gid); ?></p>
            <div class="choice-cards is-vendors is-compact">
              <?php foreach ($items as $id => $label) : ?>
                <?php $on = $driver === $id; ?>
                <label class="choice<?php echo $on ? ' is-on' : ''; ?>">
                  <input type="radio" name="<?php echo esc_attr($key); ?>[driver]" value="<?php echo esc_attr($id); ?>" data-wpsss-disclose="driver" <?php checked($on); ?> />
                  <span class="wpsss-tile vendor-tile<?php echo $on ? ' accent' : ''; ?>"><?php echo Wpsss_Icons::vendor($id); ?></span>
                  <span>
                    <div class="t"><?php echo esc_html($label); ?></div>
                    <div class="d"><?php echo esc_html($driver_help[$id] ?? ''); ?></div>
                  </span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </details>
  </section>
  <?php endif; ?>

  <?php if (!$adv) : ?>
  <section class="card" id="wpsss-simple-combo">
    <h2 class="section-title"><?php echo esc_html__('当前组合', 'wpsss'); ?></h2>
    <p class="section-desc"><?php echo esc_html__('更换云厂商或密钥，请切换到高级模式。', 'wpsss'); ?></p>
    <?php
    $bucket_prov = class_exists('Wpsss_Multisite_UI', false) ? Wpsss_Multisite_UI::provenance_badge_html('bucket') : '';
    $bucket_pill = Wenpai_Admin_UI::pill_html([
        'state' => $view['configured'] ? 'ok' : '',
        'text' => $opts['bucket'] !== '' ? $opts['bucket'] : __('未设置', 'wpsss'),
    ]);
    echo Wenpai_Admin_UI::row_html([
        'class' => 'is-static',
        'attrs' => ['id' => 'wpsss-row-bucket'],
        'icon_html' => Wpsss_Icons::vendor($driver, 'wenpai-ico'),
        'state' => $view['configured'] ? 'ok' : '',
        'title' => __('存储桶', 'wpsss'),
        'desc' => ($drivers[$driver] ?? $driver) . ' · ' . $region_label,
        'right_html' => trim($bucket_prov . ' ' . $bucket_pill),
    ]);

    $domain_desc = $opts['custom_domain'] !== ''
        ? $opts['custom_domain']
        : ($public_base !== '' ? $public_base : __('未设置自定义域名时，前台将使用存储桶默认域名。', 'wpsss'));
    $domain_right = $opts['custom_domain'] !== ''
        ? Wenpai_Admin_UI::pill_html(['state' => 'ok', 'text' => __('自定义域名', 'wpsss')])
        : '<a class="btn btn-ghost" href="' . esc_url($url('settings', ['mode' => 'advanced'])) . '#wpsss-access">' . esc_html__('填写自定义域名', 'wpsss') . '</a>';
    echo Wenpai_Admin_UI::row_html([
        'class' => 'is-static',
        'icon_html' => Wpsss_Icons::svg('external'),
        'state' => $opts['custom_domain'] !== '' ? 'ok' : 'warn',
        'title' => __('对外地址', 'wpsss'),
        'desc' => $domain_desc,
        'right_html' => $domain_right,
    ]);

    foreach ([
        'keep_local' => [
            'title' => __('本地备份', 'wpsss'),
            'desc' => __('文件进桶后仍留在 uploads', 'wpsss'),
            'tip' => __('默认开启以保障故障可恢复；如需关闭请前往高级模式操作。', 'wpsss'),
            'icon' => 'plug',
        ],
        'upload_thumbs' => [
            'title' => __('同时上传缩略图', 'wpsss'),
            'desc' => '',
            'tip' => __('开启后，附件生成的各尺寸缩略图也会一并上传至存储桶。', 'wpsss'),
            'icon' => 'image',
        ],
        'origin_protect' => [
            'title' => __('原图保护', 'wpsss'),
            'desc' => $has_style ? '' : __('须先在高级设置填写图片样式，否则不生效。', 'wpsss'),
            'tip' => __('开启后，媒体库与文章中的原图也会追加图片样式，避免直接打开未处理原图。', 'wpsss'),
            'icon' => 'sparkle',
        ],
    ] as $field => $copy) {
        $on = $opts[$field] === '1';
        ob_start();
        if ($field === 'keep_local' && $on) : ?>
          <button type="button" class="toggle on is-locked" disabled title="<?php echo esc_attr__('关闭本地备份须到「设置 → 高级」操作；关闭后服务器不再保留副本，故障时无法从本地恢复', 'wpsss'); ?>" data-on="<?php echo esc_attr__('已开启', 'wpsss'); ?>" data-off="<?php echo esc_attr__('未开启', 'wpsss'); ?>"><i></i><?php echo esc_html__('已开启', 'wpsss'); ?></button>
        <?php elseif ($field === 'origin_protect' && !$has_style && !$on) : ?>
          <button type="button" class="toggle is-locked" disabled title="<?php echo esc_attr__('须先在高级设置填写图片样式', 'wpsss'); ?>" data-on="<?php echo esc_attr__('已开启', 'wpsss'); ?>" data-off="<?php echo esc_attr__('未开启', 'wpsss'); ?>"><i></i><?php echo esc_html__('未开启', 'wpsss'); ?></button>
        <?php else : ?>
          <form class="wpsss-toggle-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="wpsss_quick" />
            <?php wp_nonce_field('wpsss_quick'); ?>
            <input type="hidden" name="<?php echo esc_attr($field); ?>" value="<?php echo $on ? '0' : '1'; ?>" />
            <button type="submit" class="toggle<?php echo $on ? ' on' : ''; ?> js-wpsss-toggle" title="<?php echo esc_attr($copy['tip']); ?>" data-on="<?php echo esc_attr__('已开启', 'wpsss'); ?>" data-off="<?php echo esc_attr__('未开启', 'wpsss'); ?>"><i></i><?php echo $on ? esc_html__('已开启', 'wpsss') : esc_html__('未开启', 'wpsss'); ?></button>
          </form>
        <?php endif;
        $toggle_ctl = (string) ob_get_clean();
        $field_prov = class_exists('Wpsss_Multisite_UI', false) ? Wpsss_Multisite_UI::provenance_badge_html($field) : '';
        echo Wenpai_Admin_UI::row_html([
            'class' => 'is-action',
            'attrs' => ['id' => 'wpsss-row-' . $field],
            'icon_html' => Wpsss_Icons::svg($copy['icon']),
            'state' => $on ? 'ok' : ($field === 'keep_local' ? 'warn' : ''),
            'title' => $copy['title'],
            'desc' => $copy['desc'],
            'tip' => $copy['tip'],
            'control_html' => trim($field_prov . ' ' . $toggle_ctl),
        ]);
    }

    ob_start();
    ?>
      <form class="wpsss-toggle-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="wpsss_quick" />
        <?php wp_nonce_field('wpsss_quick'); ?>
        <input type="hidden" name="url_access" value="<?php echo $url_access === 'signed' ? 'public' : 'signed'; ?>" />
        <button type="submit" class="toggle<?php echo $url_access === 'signed' ? ' on' : ''; ?> js-wpsss-toggle" title="<?php echo esc_attr($url_access === 'signed' ? __('使用签名 URL，私有桶也可正常访问', 'wpsss') : __('公开读；若桶禁止匿名访问，前台图片可能无法显示', 'wpsss')); ?>" data-on="<?php echo esc_attr__('签名访问', 'wpsss'); ?>" data-off="<?php echo esc_attr__('公开读', 'wpsss'); ?>"><i></i><?php echo $url_access === 'signed' ? esc_html__('签名访问', 'wpsss') : esc_html__('公开读', 'wpsss'); ?></button>
      </form>
    <?php
    $access_ctl = (string) ob_get_clean();
    $url_prov = class_exists('Wpsss_Multisite_UI', false) ? Wpsss_Multisite_UI::provenance_badge_html('url_access') : '';
    $access_ctl = trim($url_prov . ' ' . $access_ctl);
    echo Wenpai_Admin_UI::row_html([
        'class' => 'is-action',
        'attrs' => ['id' => 'wpsss-row-url_access'],
        'icon_html' => Wpsss_Icons::svg('eye'),
        'state' => $url_access === 'signed' ? 'ok' : '',
        'title' => __('对象访问', 'wpsss'),
        'desc' => $url_access === 'signed'
            ? __('前台使用带时效的签名地址，适合私有桶。', 'wpsss')
            : __('公开读要求存储桶允许匿名访问。', 'wpsss'),
        'tip' => __('签名访问支持阿里云 OSS 与 S3 / TOS / GCS，其余厂商请使用公开读。', 'wpsss'),
        'control_html' => $access_ctl,
    ]);
    ?>
  </section>
  <section class="card" id="wpsss-ecosystem-gates">
    <h2 class="section-title"><?php echo esc_html__('生态协同与 AI 审核', 'wpsss'); ?></h2>
    <p class="section-desc"><?php echo esc_html__('云商连接、自动同步与回源改写保持免费独立可用；安装生态中枢后可按需解锁以下协同能力。', 'wpsss'); ?></p>
    <?php
    $wpsss_display = class_exists('Wpsss_Ecosystem', false) ? Wpsss_Ecosystem::display() : [];
    $wpsss_wl = !empty($wpsss_display['whitelabel']);
    if (class_exists('Wenpai_Admin_UI', false) && method_exists('Wenpai_Admin_UI', 'unlock_gate')) {
        Wenpai_Admin_UI::unlock_gate([
            'requires_plugin' => 'wp-china-yes',
            'feature_title' => __('套件国内加速策略与全套白标协同', 'wpsss'),
            'feature_desc' => __('启用文派叶子后自动匹配国内优选加速策略并继承全套白标交付配置。', 'wpsss'),
            'whitelabel' => $wpsss_wl,
        ]);
        $wpsss_wpmind_plugin_active = class_exists('Wpsss_Wpmind', false) && Wpsss_Wpmind::is_plugin_active();
        $wpsss_wpmind_ready = class_exists('Wpsss_Wpmind', false) && Wpsss_Wpmind::is_moderation_ready();
        $wpsss_wpmind_gate = [
            'requires_plugin' => 'wpmind',
            'wpsss_require_provider' => true,
            'active' => $wpsss_wpmind_ready,
            'feature_title' => __('上传文本与媒体 AI 内容安全审核', 'wpsss'),
            'feature_desc' => $wpsss_wpmind_plugin_active && !$wpsss_wpmind_ready
                ? __('已启用文派心思（WPMind），但尚未配置可用的 AI 服务商；请先配置至少一个服务商后解锁。', 'wpsss')
                : __('启用文派心思（WPMind）后复用统一审核通道对文本与媒体执行安全复核。', 'wpsss'),
            'whitelabel' => $wpsss_wl,
        ];
        if ($wpsss_wpmind_plugin_active && !$wpsss_wpmind_ready) {
            $wpsss_wpmind_gate['cta_label'] = __('前往配置 AI 服务商', 'wpsss');
            $wpsss_wpmind_gate['cta_url'] = Wpsss_Wpmind::wpmind_settings_url();
        }
        Wenpai_Admin_UI::unlock_gate($wpsss_wpmind_gate);
    }
    ?>
  </section>
  <?php else : ?>
  <section class="card" id="wpsss-fields">
    <h2 class="section-title"><?php echo esc_html__('桶与密钥', 'wpsss'); ?></h2>
    <p class="section-desc"><?php echo esc_html__('建议使用子用户密钥，并仅授予当前存储桶权限。', 'wpsss'); ?></p>
    <?php
    $fw = $view['fw'] ?? null;
    if ($fw) {
        foreach (['bucket', 'region', 'origin_region', 'url_access', 'signed_ttl', 's3_preset', 'endpoint', 'force_path_style', 'app_id', 'access_key_id', 'access_key_secret', 'use_internal', 'oss_signature', 'oss_auth', 'oss_ram_role'] as $fid) {
            echo $fw->field_html($fid);
        }
    }
    ?>
  </section>
  <section class="card" id="wpsss-access">
    <h2 class="section-title"><?php echo esc_html__('访问与处理', 'wpsss'); ?></h2>
    <p class="section-desc"><?php echo esc_html__('访客看到的地址，以及上传后的命名与图片处理。', 'wpsss'); ?></p>
    <?php
    if ($fw) {
        foreach (['custom_domain', 'object_prefix', 'auto_rename', 'image_style', 'origin_protect', 'exclude_ext', 'woo_policy', 'skip_exist', 'cache_control', 'rewrite_from', 'ci_group'] as $fid) {
            echo $fw->field_html($fid);
        }
    }
    ?>
      <input type="hidden" name="<?php echo esc_attr($key); ?>[keep_local]" value="<?php echo esc_attr($opts['keep_local']); ?>" />
      <input type="hidden" name="<?php echo esc_attr($key); ?>[upload_thumbs]" value="<?php echo esc_attr($opts['upload_thumbs']); ?>" />
  </section>
  <section class="card" id="wpsss-ecosystem-gates">
    <h2 class="section-title"><?php echo esc_html__('生态协同与 AI 审核', 'wpsss'); ?></h2>
    <p class="section-desc"><?php echo esc_html__('各云商存储桶连接、自动同步与回源改写保持免费独立可用；安装对应生态中枢后解锁下列跨套件开关。', 'wpsss'); ?></p>
    <?php
    if ($fw) {
        foreach (['wpcy_suite_acceleration', 'wpmind_moderation_enabled'] as $fid) {
            $field_html = $fw->field_html($fid);
            if ($fid === 'wpmind_moderation_enabled' && (!class_exists('Wpsss_Wpmind', false) || !Wpsss_Wpmind::is_moderation_ready())) {
                $field_html = (string) preg_replace(
                    '/<input\b([^>]*?)\sdisabled(?!=)([^>]*?)>/',
                    '<input$1 disabled="disabled"$2>',
                    $field_html
                );
                if (strpos($field_html, 'disabled="disabled"') === false) {
                    $field_html = (string) preg_replace(
                        '/<input\b(?![^>]*\sdisabled(?=[\s>=\/]))/',
                        '<input disabled="disabled"',
                        $field_html
                    );
                }
            }
            echo $field_html;
        }
    }
    ?>
  </section>
  <div class="wpsss-savebar">
    <span class="meta js-wpsss-save-meta"><?php echo esc_html__('密钥留空保存时保持不变。', 'wpsss'); ?></span>
    <button class="btn btn-primary" type="submit"><?php echo esc_html__('保存设置', 'wpsss'); ?></button>
  </div>
  <?php endif; ?>
<?php if ($adv) : ?>
</form>
<?php else : ?>
</div>
<?php endif; ?>
