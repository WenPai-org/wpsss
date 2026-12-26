<?php
defined('ABSPATH') || exit;
/** @var string $panel */
/** @var int $pending */
/** @var int $failed */
/** @var array<string, mixed> $stats */
/** @var array<int, array<string, mixed>> $history */
?>
  <?php
Wenpai_Admin_UI::card_open([
    'icon_html' => Wpsss_Icons::svg('plug'),
    'state' => 'accent',
    'title' => __('测试连通', 'wpsss'),
    'sub' => __('向存储桶写入探测对象后自动删除，用于验证密钥与权限。', 'wpsss'),
]);
?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <input type="hidden" name="action" value="wpsss_probe" />
      <input type="hidden" name="wpsss_tools_panel" value="<?php echo esc_attr($panel); ?>" />
      <?php wp_nonce_field('wpsss_probe'); ?>
      <?php
      Wenpai_Admin_UI::card_foot([
          'start' => true,
          'meta' => __('测试不产生费用，也不会留下文件。', 'wpsss'),
          'actions' => [
              ['label' => __('测试连通', 'wpsss'), 'variant' => 'secondary', 'type' => 'submit'],
          ],
      ]);
      ?>
    </form>
  <?php Wenpai_Admin_UI::card_close(); ?>

  <?php
  Wenpai_Admin_UI::card_open([
      'icon_html' => Wpsss_Icons::svg('image'),
      'state' => $failed > 0 ? 'warn' : ($pending > 0 ? '' : 'ok'),
      'title' => __('补传已有附件', 'wpsss'),
      'sub' => sprintf(
          __('已进桶 %1$d / 共 %2$d 个附件，待补传 %3$d，失败 %4$d。', 'wpsss'),
          (int) $stats['offloaded'],
          (int) $stats['total'],
          (int) $stats['pending'],
          (int) ($stats['failed'] ?? 0)
      ),
  ]);
  ?>
    <?php if ((int) ($stalled ?? 0) > 0) : ?>
      <?php
      Wenpai_Admin_UI::notice([
          'level' => 'warn',
          'text' => sprintf(__('后台自动补传已停：剩 %d 个附件连续失败 3 次以上。请到「工具 → 排障」查明原因，再用下方按钮重试。', 'wpsss'), (int) $stalled),
      ]);
      ?>
    <?php endif; ?>
    <?php if ($failed > 0) : ?>
    <form id="wpsss-retry-failed-form" class="js-wpsss-offload-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <input type="hidden" name="action" value="wpsss_offload" />
      <input type="hidden" name="wpsss_retry" value="1" />
      <input type="hidden" name="source" value="failed" />
      <input type="hidden" name="wpsss_tools_panel" value="<?php echo esc_attr($panel); ?>" />
      <?php wp_nonce_field('wpsss_offload'); ?>
    </form>
    <?php endif; ?>
    <form class="js-wpsss-offload-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <input type="hidden" name="action" value="wpsss_offload" />
      <input type="hidden" name="wpsss_tools_panel" value="<?php echo esc_attr($panel); ?>" />
      <?php wp_nonce_field('wpsss_offload'); ?>
      <?php
      echo Wenpai_Admin_UI::task_html([
          'now' => 0,
          'total' => 0,
          'meta' => '',
          'class' => 'js-wpsss-offload-task',
          'attrs' => ['hidden' => true],
      ]);
      if ($pending > 0 && (int) ($failed ?? 0) > 0) {
          $offload_hint = sprintf(__('待补传 %d 个，其中 %d 个上次失败。失败项会自动退出队列，点「重试失败项」单独处理。', 'wpsss'), (int) $pending, (int) $failed);
      } elseif ($pending > 0 && (int) ($offload_cursor ?? 0) > 0) {
          $offload_hint = sprintf(__('接着上次的位置（编号 %d）继续，从新到旧。关掉页面，后台每分钟最多补 2 个。', 'wpsss'), (int) $offload_cursor);
      } elseif ($pending > 0) {
          $offload_hint = __('开始后一次传一个。关掉页面，后台每分钟最多补 2 个，补完自动停；点「暂停」可随时停止。', 'wpsss');
      } elseif ((int) ($failed ?? 0) > 0) {
          $offload_hint = sprintf(__('待补传已清完，剩 %d 个失败项。到「工具 → 排障」查明原因，再点「重试失败项」。', 'wpsss'), (int) $failed);
      } else {
          $offload_hint = __('全部附件已进桶，新上传会自动进桶。', 'wpsss');
      }
      $offload_actions = [];
      if ($failed > 0) {
          $offload_actions[] = [
              'label' => __('重试失败项', 'wpsss'),
              'variant' => 'ghost',
              'type' => 'submit',
              'form' => 'wpsss-retry-failed-form',
              'class' => 'js-wpsss-offload-run',
          ];
      }
      if ($pending > 0 && (int) ($offload_cursor ?? 0) > 0) {
          $offload_actions[] = [
              'label' => __('从最新开始', 'wpsss'),
              'variant' => 'ghost',
              'type' => 'submit',
              'attrs' => [
                  'name' => 'wpsss_offload_reset',
                  'value' => '1',
                  'title' => __('清掉续传位置，下一轮从最新的附件重新扫起；已进桶的会自动跳过。', 'wpsss'),
              ],
          ];
      }
      $offload_actions[] = [
          'label' => __('暂停', 'wpsss'),
          'variant' => 'ghost',
          'type' => 'button',
          'class' => 'js-wpsss-offload-stop',
          'attrs' => ['hidden' => true],
      ];
      $offload_actions[] = [
          'label' => __('开始补传', 'wpsss'),
          'variant' => 'secondary',
          'type' => 'submit',
          'disabled' => $pending <= 0,
          'class' => 'js-wpsss-offload-run',
          'attrs' => ['name' => 'wpsss_offload', 'value' => '1'],
      ];
      Wenpai_Admin_UI::card_foot([
          'start' => true,
          'meta_html' => '<span class="meta js-wpsss-offload-hint">' . esc_html($offload_hint) . '</span>',
          'actions' => $offload_actions,
      ]);
      ?>
    </form>
  <?php Wenpai_Admin_UI::card_close(); ?>

  <?php
Wenpai_Admin_UI::card_open([
    'icon_html' => Wpsss_Icons::svg('cloud'),
    'title' => __('操作记录', 'wpsss'),
    'sub' => __('最近 50 条上传、失败、删除与拉回的操作记录。', 'wpsss'),
]);
?>
    <?php if ($history === []) : ?>
      <?php
      echo Wenpai_Admin_UI::empty_state_html([
          'icon_html' => Wpsss_Icons::svg('cloud'),
          'text' => __('还没有操作记录', 'wpsss'),
          'meta' => __('补传、拉回或删除附件后将显示在此。', 'wpsss'),
      ]);
      ?>
    <?php else : ?>
      <?php
      $wpsss_log_items = [];
      foreach ($history as $row) {
          $event = (string) ($row['event'] ?? '');
          $detail = Wpsss_History::format_detail($event, (string) ($row['detail'] ?? ''));
          $time = Wpsss_History::format_time((string) ($row['t'] ?? ''));
          $wpsss_log_items[] = [
              'tone' => Wpsss_History::event_tone($event),
              'label' => Wpsss_History::event_label($event),
              'count' => (int) ($row['count'] ?? 1),
              'when' => $time,
              'detail' => $detail,
          ];
      }
      echo Wenpai_Admin_UI::log_list_html(['items' => $wpsss_log_items]);
      ?>
    <?php endif; ?>
  <?php Wenpai_Admin_UI::card_close(); ?>
