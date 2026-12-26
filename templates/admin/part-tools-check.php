<?php
defined('ABSPATH') || exit;
/** @var string $panel */
/** @var callable $url */
/** @var array<string, mixed> $scan */
/** @var array<string, mixed> $diagnose */
/** @var array<string, mixed> $head */
?>
  <?php
Wenpai_Admin_UI::card_open([
    'icon_html' => Wpsss_Icons::svg('equalizer'),
    'title' => __('媒体体检', 'wpsss'),
    'sub' => __('只读扫描最近一批附件：本地文件缺失、访问域名不一致、仍是 http 明文、带失败标记、存储路径前缀不符。', 'wpsss'),
]);
?>
    <?php if ($scan !== []) : ?>
      <?php
      Wenpai_Admin_UI::notice([
          'level' => 'info',
          'text' => sprintf(
              __('已检查 %1$d 个：本地文件缺失 %2$d，访问域名不一致 %3$d，http 明文 %4$d，失败 %5$d，前缀不符 %6$d。未发现问题就是这里全部为 0。', 'wpsss'),
              (int) ($scan['checked'] ?? 0),
              count($scan['local_missing'] ?? []),
              count($scan['host_mismatch'] ?? []),
              count($scan['http'] ?? []),
              count($scan['failed'] ?? []),
              count($scan['prefix_mismatch'] ?? [])
          ),
      ]);
      ?>
      <?php if (!empty($scan['expected_host'])) : ?>
        <p class="meta"><?php echo esc_html(sprintf(__('当前访问域名：%s', 'wpsss'), (string) $scan['expected_host'])); ?></p>
      <?php endif; ?>
      <?php
      $scan_items = [];
      foreach ([
          'local_missing' => __('本地文件缺失', 'wpsss'),
          'host_mismatch' => __('访问域名不一致', 'wpsss'),
          'http' => __('仍是 http', 'wpsss'),
          'failed' => __('带失败标记', 'wpsss'),
          'prefix_mismatch' => __('存储路径前缀不符', 'wpsss'),
      ] as $flag => $label) {
          $rows = isset($scan[$flag]) && is_array($scan[$flag]) ? $scan[$flag] : [];
          foreach ($rows as $row) {
              $scan_items[] = [
                  'tone' => 'warn',
                  'label' => $label,
                  'when' => '#' . (int) ($row['id'] ?? 0),
                  'detail' => (string) ($row['host'] ?? $row['key'] ?? ''),
              ];
          }
      }
      if ($scan_items !== []) {
          echo Wenpai_Admin_UI::log_list_html(['items' => $scan_items]);
      }
      ?>
      <?php if (!empty($scan['local_missing'])) : ?>
        <p class="meta"><a href="<?php echo esc_url($url('tools', ['panel' => 'move'])); ?>"><?php echo esc_html__('到「工具 → 迁移」，选「只补缺失」拉回', 'wpsss'); ?></a></p>
      <?php endif; ?>
      <?php if (!empty($scan['prefix_mismatch'])) : ?>
        <p class="meta"><?php echo esc_html__('前缀不符的附件先不要拉回：到云厂商控制台核对存储路径，或把插件里的前缀改回原值。', 'wpsss'); ?></p>
      <?php endif; ?>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <input type="hidden" name="action" value="wpsss_scan" />
      <input type="hidden" name="wpsss_tools_panel" value="<?php echo esc_attr($panel); ?>" />
      <?php wp_nonce_field('wpsss_scan'); ?>
      <?php
      Wenpai_Admin_UI::card_foot([
          'start' => true,
          'meta' => __('只读检查，不改数据库、不动桶内文件。每次最多检查最近 40 个。', 'wpsss'),
          'actions' => [
              ['label' => __('扫描附件', 'wpsss'), 'variant' => 'secondary', 'type' => 'submit'],
          ],
      ]);
      ?>
    </form>
  <?php Wenpai_Admin_UI::card_close(); ?>

  <?php
Wenpai_Admin_UI::card_open([
    'icon_html' => Wpsss_Icons::svg('eye'),
    'title' => __('诊断一条地址', 'wpsss'),
    'sub' => __('粘贴附件 ID 或完整 URL，看它是不是媒体库里的、主机对不对、本地还在不在。', 'wpsss'),
]);
?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <input type="hidden" name="action" value="wpsss_diagnose" />
      <input type="hidden" name="wpsss_tools_panel" value="<?php echo esc_attr($panel); ?>" />
      <?php wp_nonce_field('wpsss_diagnose'); ?>
      <div class="field">
        <div>
          <label class="field-label" for="wpsss-diagnose-input"><?php echo esc_html__('附件 ID 或 URL', 'wpsss'); ?></label>
          <div class="field-help"><?php echo esc_html__('输入附件编号或完整媒体图片地址，例如 128。', 'wpsss'); ?></div>
        </div>
        <div class="field-ctl"><input id="wpsss-diagnose-input" type="text" name="wpsss_diagnose" value="<?php echo esc_attr((string) ($diagnose['input'] ?? '')); ?>" placeholder="128" /></div>
      </div>
      <?php if ($diagnose !== []) : ?>
        <?php
        $diag_level = (!empty($diagnose['found']) && isset($diagnose['host_ok']) && !$diagnose['host_ok'])
            ? 'warn'
            : (!empty($diagnose['found']) ? 'ok' : 'info');
        $diag_text = !empty($diagnose['found'])
            ? sprintf(
                __('附件 #%1$d · %2$s · 主机 %3$s%4$s', 'wpsss'),
                (int) $diagnose['id'],
                !empty($diagnose['offloaded']) ? __('已进桶', 'wpsss') : __('未进桶', 'wpsss'),
                (string) ($diagnose['host'] ?: __('无', 'wpsss')),
                !empty($diagnose['host_ok']) ? '' : ' · ' . __('与当前设置不一致', 'wpsss')
            )
            : implode(' ', $diagnose['notes'] ?? [__('没有对应附件', 'wpsss')]);
        Wenpai_Admin_UI::notice(['level' => $diag_level, 'text' => $diag_text]);
        ?>
        <?php if (!empty($diagnose['found'])) : ?>
          <p class="meta"><?php echo esc_html(sprintf(
              __('本地%1$s · 对象键 %2$s%3$s', 'wpsss'),
              !empty($diagnose['local_exists']) ? __('还在', 'wpsss') : __('缺失', 'wpsss'),
              (string) ($diagnose['key'] !== '' ? $diagnose['key'] : __('无', 'wpsss')),
              !empty($diagnose['http']) ? ' · http' : ''
          )); ?></p>
          <?php if (!empty($diagnose['notes'])) : ?>
            <p class="meta"><?php echo esc_html(implode(' ', $diagnose['notes'])); ?></p>
          <?php endif; ?>
          <?php if (!empty($diagnose['offloaded']) && empty($diagnose['local_exists'])) : ?>
            <p class="meta"><a href="<?php echo esc_url($url('tools', ['panel' => 'move'])); ?>"><?php echo esc_html__('到「工具 → 迁移」，选「只补缺失」拉回', 'wpsss'); ?></a></p>
          <?php endif; ?>
        <?php endif; ?>
      <?php endif; ?>
      <?php
      Wenpai_Admin_UI::card_foot([
          'start' => true,
          'meta' => __('只读。主题直传或不在媒体库的文件会提示找不到。', 'wpsss'),
          'actions' => [
              ['label' => __('开始诊断', 'wpsss'), 'variant' => 'secondary', 'type' => 'submit'],
          ],
      ]);
      ?>
    </form>
  <?php Wenpai_Admin_UI::card_close(); ?>

  <?php
Wenpai_Admin_UI::card_open([
    'icon_html' => Wpsss_Icons::svg('cloud'),
    'title' => __('抽检远端对象', 'wpsss'),
    'sub' => __('对已进桶的附件执行 HEAD 请求。媒体库显示已进桶、但桶里查不到该对象，通常是对象被手动删除，或换过存储桶。', 'wpsss'),
]);
?>
    <?php if ($head !== []) : ?>
      <?php
      $checked_cnt = (int) ($head['checked'] ?? 0);
      $missing_cnt = count($head['missing'] ?? []);
      if ($checked_cnt === 0) {
          $head_level = 'info';
          $head_msg = __('当前没有已进桶的附件可供抽检。', 'wpsss');
      } elseif ($missing_cnt === 0) {
          $head_level = 'ok';
          $head_msg = sprintf(
              __('抽检 %1$d 个，远端还在 %2$d，异常 0。所抽检的对象都在桶里。', 'wpsss'),
              $checked_cnt,
              (int) ($head['ok'] ?? 0)
          );
      } else {
          $head_level = 'warn';
          $head_msg = sprintf(
              __('抽检 %1$d 个，远端还在 %2$d，异常 %3$d。请核对下方异常附件。', 'wpsss'),
              $checked_cnt,
              (int) ($head['ok'] ?? 0),
              $missing_cnt
          );
      }
      Wenpai_Admin_UI::notice([
          'level' => $head_level,
          'text' => $head_msg,
      ]);
      ?>
      <?php foreach ($head['missing'] ?? [] as $row) : ?>
        <p class="meta">#<?php echo (int) ($row['id'] ?? 0); ?> · <?php echo esc_html((string) ($row['message'] ?? '')); ?></p>
      <?php endforeach; ?>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <input type="hidden" name="action" value="wpsss_headcheck" />
      <input type="hidden" name="wpsss_tools_panel" value="<?php echo esc_attr($panel); ?>" />
      <?php wp_nonce_field('wpsss_headcheck'); ?>
      <?php
      Wenpai_Admin_UI::card_foot([
          'start' => true,
          'meta' => __('每批最多 10 个，不删除任何对象。', 'wpsss'),
          'actions' => [
              ['label' => __('抽检远端', 'wpsss'), 'variant' => 'secondary', 'type' => 'submit'],
          ],
      ]);
      ?>
    </form>
  <?php Wenpai_Admin_UI::card_close(); ?>

  <?php
Wenpai_Admin_UI::card_open([
    'icon_html' => Wpsss_Icons::svg('sparkle'),
    'state' => 'warn',
    'title' => __('清除失败标记', 'wpsss'),
    'sub' => __('只去掉错误提示，不会重新上传。之后可在日常里重试失败项。', 'wpsss'),
]);
?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-wpsss-need="wpsss_clear_confirm">
      <input type="hidden" name="action" value="wpsss_clear_errors" />
      <input type="hidden" name="wpsss_tools_panel" value="<?php echo esc_attr($panel); ?>" />
      <?php wp_nonce_field('wpsss_clear_errors'); ?>
      <?php
      Wenpai_Admin_UI::gate([
          'name' => 'wpsss_clear_confirm',
          'label' => __('我已确认清除失败标记', 'wpsss'),
          'class' => 'wpsss-gate',
      ]);
      Wenpai_Admin_UI::card_foot([
          'start' => true,
          'meta' => __('每批最多 50 条。', 'wpsss'),
          'actions' => [
              ['label' => __('去日常重试', 'wpsss'), 'href' => $url('tools', ['panel' => 'daily']), 'variant' => 'ghost'],
              [
                  'label' => __('清除失败标记', 'wpsss'),
                  'variant' => 'ghost',
                  'type' => 'submit',
                  'disabled' => true,
                  'attrs' => ['data-wpsss-need-apply' => '1'],
              ],
          ],
      ]);
      ?>
    </form>
  <?php Wenpai_Admin_UI::card_close(); ?>
