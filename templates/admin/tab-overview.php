<?php
defined('ABSPATH') || exit;
/** @var array<string, mixed> $view */
$url = $view['url'];
$on = (bool) $view['configured'];
$opts = $view['opts'];
$regions = Wpsss_Options::regions_for($opts['driver']);
$region_label = $regions[$opts['region']] ?? $opts['region'];
$keep = $opts['keep_local'] === '1';
$custom = $opts['custom_domain'] !== '';
$url_access = ($opts['url_access'] ?? 'public') === 'signed' ? 'signed' : 'public';
$doctor = isset($view['doctor']) && is_array($view['doctor']) ? $view['doctor'] : [];
$stats = isset($view['stats']) && is_array($view['stats']) ? $view['stats'] : [];
$public_base = (string) ($view['public_base'] ?? '');
$pending = (int) ($stats['pending'] ?? 0);
$failed = (int) ($stats['failed'] ?? 0);
Wenpai_Admin_Shell::page_head(
    __('概览', 'wpsss'),
    __('媒体进桶，网页仍从自己的服务器打开。', 'wpsss')
);
?>

<div class="wenpai-stack">
<?php if (class_exists('Wpsss_Multisite_UI', false)) { Wpsss_Multisite_UI::render_scope_banner(false); } ?>
<?php if (!$on) : ?>
<?php
Wenpai_Admin_UI::next( array( 'icon_html' => Wpsss_Icons::svg('cloud'), 'title' => __( '尚未连接存储桶', 'wpsss' ), 'desc' => __( '跟随 4 步设置向导填写桶与密钥，或在高级设置中手动配置。', 'wpsss' ), 'actions' => array( array( 'label' => __( '开始设置向导', 'wpsss' ), 'variant' => 'primary', 'href' => $url('setup') ), array( 'label' => __( '高级设置', 'wpsss' ), 'variant' => 'ghost', 'href' => $url('settings', ['mode' => 'advanced']) ) ) ) );
?>
<?php else : ?>
<?php
Wenpai_Admin_UI::card_open([
    'attrs' => ['id' => 'wpsss-overview-status'],
    'title' => __('运行状态', 'wpsss'),
    'tile' => false,
]);
?>
  <?php
ob_start();
?><?php echo Wenpai_Admin_UI::pill_html(array('state' => 'ok', 'text' => __('已连接', 'wpsss'))); ?><?php
echo Wenpai_Admin_UI::row_html( array( 'attrs' => array('id' => 'wpsss-overview-bucket'), 'icon_html' => Wpsss_Icons::vendor($opts['driver'], 'wenpai-ico'), 'state' => 'ok', 'title' => __( '存储桶', 'wpsss' ), 'desc' => sprintf('%s · %s · %s', $view['driver']->label(), $region_label, $opts['bucket']), 'control_html' => (string) ob_get_clean() ) );
?>
  <?php
  ob_start();
  ?>
  <?php echo Wenpai_Admin_UI::pill_html(array('state' => $public_base !== '' ? 'ok' : 'warn', 'text' => $url_access === 'signed' ? __('签名访问', 'wpsss') : ($custom ? __('自定义域名', 'wpsss') : __('默认域名', 'wpsss')))); ?>
  <?php if (!$custom) : ?>
    <a class="btn btn-ghost" href="<?php echo esc_url($url('settings', ['mode' => 'advanced'])); ?>#wpsss-access"><?php echo esc_html__('填写自定义域名', 'wpsss'); ?></a>
  <?php endif;
  $wpsss_right = (string) ob_get_clean();
  echo Wenpai_Admin_UI::row_html(array(
    'attrs' => array('id' => 'wpsss-overview-domain'),
    'icon_html' => Wpsss_Icons::svg('external'),
    'state' => $public_base !== '' ? 'ok' : 'warn',
    'title' => __('对外地址', 'wpsss'),
    'desc' => $public_base !== '' ? $public_base : __('未设置自定义域名时，前台将使用存储桶默认域名。', 'wpsss'),
    'right_html' => $wpsss_right,
  ));
  ?>
  <?php
  echo Wenpai_Admin_UI::row_html(array(
    'attrs' => array('id' => 'wpsss-overview-keep-local'),
    'icon_html' => Wpsss_Icons::svg('plug'),
    'state' => $keep ? 'ok' : 'warn',
    'title' => __('本地备份', 'wpsss'),
    'desc' => $keep ? __('文件进桶后仍留在 uploads', 'wpsss') : __('仅对象存储中保留文件', 'wpsss'),
    'pill' => array('text' => $keep ? __('已开启', 'wpsss') : __('未开启', 'wpsss'), 'state' => $keep ? 'ok' : 'warn'),
  ));
  ?>
  <?php if ($stats !== []) : ?>
  <?php
  ob_start();
  if ($failed > 0) : ?>
    <a class="btn btn-ghost" href="<?php echo esc_url($url('tools', ['panel' => 'daily'])); ?>"><?php echo esc_html__('查看失败项', 'wpsss'); ?></a>
  <?php elseif ($pending > 0) : ?>
    <a class="btn btn-ghost" href="<?php echo esc_url($url('tools', ['panel' => 'daily'])); ?>"><?php echo esc_html__('补传附件', 'wpsss'); ?></a>
  <?php endif;
  $wpsss_stats_right = (string) ob_get_clean();
  $wpsss_stats_desc = sprintf(__('已进桶 %1$d / 共 %2$d', 'wpsss'), (int) ($stats['offloaded'] ?? 0), (int) ($stats['total'] ?? 0));
  if ($pending > 0) {
      $wpsss_stats_desc .= sprintf(__(' · 待上传 %d', 'wpsss'), $pending);
  }
  if ($failed > 0) {
      $wpsss_stats_desc .= sprintf(__(' · 失败 %d', 'wpsss'), $failed);
  }
  echo Wenpai_Admin_UI::row_html(array(
    'icon_html' => Wpsss_Icons::svg('server'),
    'state' => $pending === 0 && $failed === 0 ? 'ok' : ($failed > 0 ? 'warn' : ''),
    'title' => __('媒体库附件', 'wpsss'),
    'desc' => $wpsss_stats_desc,
    'right_html' => $wpsss_stats_right,
  ));
  ?>
  <?php endif; ?>
  <?php
  Wenpai_Admin_UI::card_foot([
      'start' => true,
      'meta' => __('开关与密钥在设置页。', 'wpsss'),
      'actions' => [
          ['label' => __('打开设置', 'wpsss'), 'href' => $url('settings'), 'variant' => 'secondary'],
          ['label' => __('测试连通', 'wpsss'), 'href' => $url('tools', ['panel' => 'daily']), 'variant' => 'ghost'],
      ],
  ]);
  Wenpai_Admin_UI::card_close();
  ?>
<?php endif; ?>

<?php if ($on && $doctor !== []) : ?>
  <?php
    $doctor_context = 'overview';
    include WPSSS_DIR . 'templates/admin/part-doctor-card.php';
    ?>
<?php endif; ?>

<?php
$wpsss_display = isset($view['display']) && is_array($view['display']) ? $view['display'] : (class_exists('Wpsss_Ecosystem', false) ? Wpsss_Ecosystem::display() : []);
$wpsss_wl = !empty($wpsss_display['whitelabel']);
if (class_exists('Wenpai_Admin_UI', false) && method_exists('Wenpai_Admin_UI', 'ecosystem_card')) {
    Wenpai_Admin_UI::ecosystem_card(
        [
            [
                'requires_plugin' => 'wp-china-yes',
                'whitelabel' => $wpsss_wl,
                'caller_slug' => 'wpsss',
                'feature_title' => __('文派叶子', 'wpsss'),
                'feature_desc' => __('启用文派叶子，自动收纳菜单与汇总诊断。', 'wpsss'),
                'active_desc' => __('已自动接管菜单收纳、白标与状态诊断。', 'wpsss'),
                'active_status_label' => __('已联动', 'wpsss'),
                'manage_label' => __('打开设置', 'wpsss'),
            ],
        ],
        [
            'title' => __('生态联动', 'wpsss'),
            'whitelabel' => $wpsss_wl,
            'caller_slug' => 'wpsss',
        ]
    );
}
?>
</div>
