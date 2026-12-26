<?php
defined('ABSPATH') || exit;
/** @var string $panel */
/** @var string $rewrite_from */
/** @var string $rewrite_to */
/** @var array<string, mixed> $rewrite */
/** @var array<string, mixed> $pull */
/** @var array<string, mixed> $opts */
$keep_on = (($opts['keep_local'] ?? '1') === '1');
$pull_exist = Wpsss_Offload::sanitize_on_exist((string) ($pull['on_exist'] ?? 'skip'));
$pull_id = (int) ($pull['only_id'] ?? 0);
$pull_scope = $pull_id > 0 ? 'one' : 'batch';
$exist_modes = [
    'skip' => [
        'label' => __('只补缺失', 'wpsss'),
        'help' => __('仅当 uploads 目录缺少对应文件时从存储桶下载；已有文件保持不变，不修改对外 URL。', 'wpsss'),
        'confirm' => '',
    ],
    'rename' => [
        'label' => __('旧文件改名保留', 'wpsss'),
        'help' => __('先把现有本地文件改名为「原名-local-时间戳」保留，再写入桶里的文件；媒体库条目与存储路径不变。', 'wpsss'),
        'confirm' => __('我确认先把已有本地文件改名保留，再写入桶里的文件', 'wpsss'),
    ],
    'overwrite' => [
        'label' => __('覆盖', 'wpsss'),
        'help' => __('用存储桶中的文件直接替换 uploads 中的同名文件；替换后无法从回收站恢复。', 'wpsss'),
        'confirm' => __('我确认覆盖 uploads 中的同名文件', 'wpsss'),
    ],
];
?>
  <?php
Wenpai_Admin_UI::card_open([
    'icon_html' => Wpsss_Icons::svg('download'),
    'state' => 'warn',
    'title' => __('拉回本地', 'wpsss'),
    'sub' => __('把桶里的文件下载回服务器的 uploads 目录。请先选择范围，再选择本地已有同名文件时的处理方式。默认只写磁盘，对外地址仍指向存储桶。', 'wpsss'),
]);
?>
    <form class="js-wpsss-pull-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-mode="<?php echo esc_attr($pull_exist); ?>" data-scope="<?php echo esc_attr($pull_scope); ?>">
      <input type="hidden" name="action" value="wpsss_pull" />
      <input type="hidden" name="wpsss_tools_panel" value="<?php echo esc_attr($panel); ?>" />
      <?php wp_nonce_field('wpsss_pull'); ?>
      <p class="wpsss-pull-kicker"><?php echo esc_html__('选择范围', 'wpsss'); ?></p>
      <?php
      echo Wenpai_Admin_UI::seg_radio_html([
          'name' => 'wpsss_pull_scope',
          'value' => $pull_scope,
          'label' => __('选择范围', 'wpsss'),
          'class' => 'wpsss-pull-seg',
          'items' => [
              'batch' => __('批量拉回', 'wpsss'),
              'one' => __('单个附件', 'wpsss'),
          ],
      ]);
      ?>
      <p class="wpsss-pull-hint js-wpsss-pull-scope-hint"><?php echo $pull_scope === 'one'
          ? esc_html__('仅处理指定的一个附件。编号可在「媒体 → 媒体库」中打开文件后查看（例如 128）。', 'wpsss')
          : esc_html__('对已进桶的附件按媒体库编号从新到旧拉回，一次拉一个；关掉页面即停，再点「拉回」可继续。', 'wpsss'); ?></p>
      <div class="field js-wpsss-pull-one"<?php echo $pull_scope === 'one' ? '' : ' hidden'; ?>>
        <div>
          <label class="field-label" for="wpsss-pull-id"><?php echo esc_html__('媒体库编号', 'wpsss'); ?></label>
          <div class="field-help"><?php echo esc_html__('附件编号，可在媒体库打开文件后，从地址栏或右侧详情中查看。', 'wpsss'); ?></div>
        </div>
        <div class="field-ctl"><input id="wpsss-pull-id" type="number" name="wpsss_pull_id" class="js-wpsss-pull-id" value="<?php echo $pull_id > 0 ? (int) $pull_id : ''; ?>" min="1" step="1" placeholder="128" <?php echo $pull_scope === 'one' ? '' : 'disabled'; ?> /></div>
      </div>
      <p class="wpsss-pull-kicker"><?php echo esc_html__('本地已有文件时', 'wpsss'); ?></p>
      <?php
      $exist_items = [];
      foreach ($exist_modes as $id => $row) {
          $exist_items[$id] = $row['label'];
      }
      echo Wenpai_Admin_UI::seg_radio_html([
          'name' => 'wpsss_pull_exist',
          'value' => $pull_exist,
          'label' => __('本地已有文件时', 'wpsss'),
          'class' => 'wpsss-pull-seg',
          'items' => $exist_items,
      ]);
      ?>
      <p class="wpsss-pull-hint js-wpsss-pull-hint<?php echo $pull_exist === 'overwrite' ? ' is-warn' : ''; ?>"><?php echo esc_html($exist_modes[$pull_exist]['help']); ?></p>
      <?php if ($pull !== []) : ?>
        <?php
          $result = isset($pull['result']) && is_array($pull['result']) ? $pull['result'] : [];
          $applied = !empty($pull['apply']);
          $bits = [];
          if ($applied) {
              $bits[] = sprintf(__('已拉回 %d', 'wpsss'), (int) ($result['ok'] ?? 0));
              if ((int) ($result['fail'] ?? 0) > 0) {
                  $bits[] = sprintf(__('失败 %d', 'wpsss'), (int) $result['fail']);
              }
              if (empty($pull['delete'])) {
                  $bits[] = __('对外地址仍指向存储桶', 'wpsss');
              }
          } else {
              $bits[] = sprintf(__('将写入 %d', 'wpsss'), (int) ($result['ok'] ?? 0));
              $bits[] = sprintf(__('跳过 %d', 'wpsss'), (int) ($result['skip'] ?? 0));
              if ((int) ($result['renamed'] ?? 0) > 0) {
                  $bits[] = sprintf(__('改名保留 %d', 'wpsss'), (int) $result['renamed']);
              }
          }
          if ((int) ($result['blocked'] ?? 0) > 0) {
              $bits[] = sprintf(__('前缀不符 %d', 'wpsss'), (int) $result['blocked']);
          }
          ?>
        <p class="wpsss-pull-result"><?php echo esc_html(implode(' · ', $bits)); ?></p>
      <?php endif; ?>
      <div class="wpsss-pull-gate-wrap js-wpsss-pull-gate"<?php echo $pull_exist === 'skip' ? ' hidden' : ''; ?>>
        <?php
        Wenpai_Admin_UI::gate([
            'name' => 'wpsss_pull_confirm',
            'label' => $exist_modes[$pull_exist]['confirm'] !== '' ? $exist_modes[$pull_exist]['confirm'] : __('我已确认继续拉回操作', 'wpsss'),
            'text_id' => 'wpsss-pull-confirm-text',
            'class' => 'wpsss-gate',
        ]);
        ?>
        <label class="js-wpsss-pull-delete-wrap wpsss-pull-delete-opt"><input type="checkbox" name="wpsss_pull_delete" value="1" class="js-wpsss-pull-delete" /> <?php echo esc_html__('还要永久删除桶内对象', 'wpsss'); ?></label>
      </div>
      <div class="wpsss-caution js-wpsss-pull-delete-confirm wpsss-gate-extra" hidden>
        <?php
        $del_warn = __('桶里没有回收站。对象存储控制台通常也无法恢复。文章、缩略图、付费下载若仍指向桶地址，删除后前台图片将无法显示。', 'wpsss');
        if (class_exists('WooCommerce', false)) {
            $del_warn .= ' ' . __('WooCommerce 付费下载若仍指向桶地址，删除对象将影响订单交付。', 'wpsss');
        }
        Wenpai_Admin_UI::notice(['level' => 'bad', 'text' => $del_warn]);
        ?>
        <p class="wpsss-backup-note"><?php echo esc_html__('先做完这三步，再勾下面：', 'wpsss'); ?></p>
        <ol class="wpsss-backup-steps">
          <li><?php echo esc_html__('先不要勾删除，只拉回本地。', 'wpsss'); ?></li>
          <li><?php echo esc_html__('到媒体库打开文件，确认能看、体积正常。', 'wpsss'); ?></li>
          <li><?php echo $keep_on
              ? esc_html__('确认本地备份仍开着，或你已经另存了一份。', 'wpsss')
              : esc_html__('本地备份已关。请另存一份能打开的文件，再删桶。', 'wpsss'); ?></li>
        </ol>
        <?php
        Wenpai_Admin_UI::gate([
            'name' => 'wpsss_pull_delete_confirm',
            'label' => __('本地已经打开核对过，可以丢掉桶里那份', 'wpsss'),
        ]);
        ?>
      </div>
      <div class="wpsss-progress is-indeterminate js-wpsss-pull-bar" hidden aria-hidden="true"><span></span></div>
      <p class="meta js-wpsss-pull-progress" aria-live="polite"></p>
      <?php
      $pull_meta = ((int) ($pull_cursor ?? 0) > 0 && $pull_id <= 0)
          ? sprintf(__('已处理到编号 %d，下一批从编号更小的附件继续。', 'wpsss'), (int) $pull_cursor)
          : __('建议先预览再执行。仅写入磁盘，对外 URL 默认仍指向存储桶。', 'wpsss');
      $pull_actions = [];
      if ((int) ($pull_cursor ?? 0) > 0 && $pull_id <= 0) {
          $pull_actions[] = [
              'label' => __('从最新开始', 'wpsss'),
              'variant' => 'ghost',
              'type' => 'submit',
              'attrs' => [
                  'name' => 'wpsss_pull_reset',
                  'value' => '1',
                  'title' => __('清掉续传位置，下一轮从最新的附件重新扫起；本地已有的会按上面的规则处理。', 'wpsss'),
              ],
          ];
      }
      $pull_actions[] = [
          'label' => __('预览', 'wpsss'),
          'variant' => 'ghost',
          'type' => 'submit',
          'class' => 'js-wpsss-pull-go',
          'attrs' => ['name' => 'wpsss_pull_apply', 'value' => ''],
      ];
      $pull_actions[] = [
          'label' => __('暂停', 'wpsss'),
          'variant' => 'ghost',
          'type' => 'button',
          'class' => 'js-wpsss-pull-stop',
          'attrs' => ['hidden' => true],
      ];
      $pull_actions[] = [
          'label' => __('拉回', 'wpsss'),
          'variant' => 'secondary',
          'type' => 'submit',
          'disabled' => $pull_exist !== 'skip',
          'class' => 'js-wpsss-pull-go js-wpsss-pull-run',
          'attrs' => [
              'name' => 'wpsss_pull_apply',
              'value' => '1',
              'data-wpsss-need-apply' => '1',
              'data-wpsss-label' => __('拉回', 'wpsss'),
              'data-wpsss-label-delete' => __('拉回并删除', 'wpsss'),
          ],
      ];
      Wenpai_Admin_UI::card_foot([
          'start' => true,
          'meta' => $pull_meta,
          'actions' => $pull_actions,
      ]);
      ?>
    </form>
  <?php Wenpai_Admin_UI::card_close(); ?>

  <?php
Wenpai_Admin_UI::card_open([
    'icon_html' => Wpsss_Icons::svg('server'),
    'title' => __('改写文章中的媒体地址', 'wpsss'),
    'sub' => __('仅替换你填写的来源地址，同步更新文章正文、摘要与自定义字段，不会改动站点与主题配置及磁盘样式文件。', 'wpsss'),
]);
?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-wpsss-need="wpsss_rewrite_confirm">
      <input type="hidden" name="action" value="wpsss_rewrite" />
      <input type="hidden" name="wpsss_tools_panel" value="<?php echo esc_attr($panel); ?>" />
      <?php wp_nonce_field('wpsss_rewrite'); ?>
      <div class="field">
        <div>
          <label class="field-label" for="wpsss-rewrite-from"><?php echo esc_html__('来源地址', 'wpsss'); ?></label>
          <div class="field-help"><?php echo esc_html__('填写需要替换的旧媒体域名或目录前缀。', 'wpsss'); ?></div>
        </div>
        <div class="field-ctl"><input id="wpsss-rewrite-from" type="text" name="wpsss_rewrite_from" value="<?php echo esc_attr($rewrite_from); ?>" placeholder="<?php echo esc_attr(function_exists('home_url') ? home_url('/wp-content/uploads') : ''); ?>" required /></div>
      </div>
      <div class="field">
        <div>
          <label class="field-label" for="wpsss-rewrite-to"><?php echo esc_html__('目标地址', 'wpsss'); ?></label>
          <div class="field-help"><?php echo esc_html__('留空则使用当前对外地址', 'wpsss'); ?></div>
        </div>
        <div class="field-ctl"><input id="wpsss-rewrite-to" type="text" name="wpsss_rewrite_to" value="<?php echo esc_attr($rewrite_to); ?>" /></div>
      </div>
      <?php
      Wenpai_Admin_UI::notice([
          'level' => 'warn',
          'text' => __('会更新文章正文、摘要与自定义字段，操作不可自动撤销；不影响站点与主题配置及磁盘样式文件。写完请清理页面缓存与 CDN。', 'wpsss'),
      ]);
      ?>
      <p class="wpsss-backup-note"><?php echo esc_html__('备份：先点预览看命中篇数。写入前用主机面板、备份插件或 wp db export 留一份数据库。', 'wpsss'); ?></p>
      <?php if ($rewrite !== []) : ?>
        <?php
          $result = isset($rewrite['result']) && is_array($rewrite['result']) ? $rewrite['result'] : [];
          $samples = isset($result['samples']) && is_array($result['samples']) ? $result['samples'] : [];
          $applied = !empty($rewrite['apply']);
          $rw_text = sprintf(
              __('%1$s：扫描 %2$d 篇文章，命中 %3$d 篇；扫描 %4$d 个字段，命中 %5$d 个。', 'wpsss'),
              $applied ? __('已改写', 'wpsss') : __('预览结果', 'wpsss'),
              (int) ($result['scanned'] ?? 0),
              (int) ($result['changed'] ?? 0),
              (int) ($result['meta_scanned'] ?? 0),
              (int) ($result['meta_changed'] ?? 0)
          );
          if ($samples !== []) {
              $rw_text .= ' ' . sprintf(__('示例附件 #%s', 'wpsss'), implode('、#', $samples));
          }
          Wenpai_Admin_UI::notice(['level' => $applied ? 'ok' : 'info', 'text' => $rw_text]);
          ?>
      <?php endif; ?>
      <?php
      Wenpai_Admin_UI::gate([
          'name' => 'wpsss_rewrite_confirm',
          'label' => __('我已预览并做好数据库备份', 'wpsss'),
          'class' => 'wpsss-gate',
      ]);
      Wenpai_Admin_UI::card_foot([
          'start' => true,
          'meta' => __('没有预览结果时，不要写入。', 'wpsss'),
          'actions' => [
              ['label' => __('预览', 'wpsss'), 'variant' => 'ghost', 'type' => 'submit', 'attrs' => ['name' => 'wpsss_rewrite_apply', 'value' => '']],
              ['label' => __('写入数据', 'wpsss'), 'variant' => 'secondary', 'type' => 'submit', 'disabled' => true, 'attrs' => ['name' => 'wpsss_rewrite_apply', 'value' => '1', 'data-wpsss-need-apply' => '1']],
          ],
      ]);
      ?>
    </form>
  <?php Wenpai_Admin_UI::card_close(); ?>

  <?php
Wenpai_Admin_UI::card_open([
    'icon_html' => Wpsss_Icons::svg('cloud'),
    'state' => 'warn',
    'title' => __('解除进桶标记', 'wpsss'),
    'sub' => __('插件不再改写这些附件。桶内对象保留。用于迁走插件或换对接方式。', 'wpsss'),
]);
?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-wpsss-need="wpsss_release_confirm">
      <input type="hidden" name="action" value="wpsss_release" />
      <input type="hidden" name="wpsss_tools_panel" value="<?php echo esc_attr($panel); ?>" />
      <?php wp_nonce_field('wpsss_release'); ?>
      <?php
      Wenpai_Admin_UI::notice([
          'level' => 'warn',
          'text' => __('只去掉插件的进桶标记，不删除桶内对象。前台可能改回本地 uploads 地址。改完请清页面缓存。', 'wpsss'),
      ]);
      ?>
      <p class="wpsss-backup-note"><?php echo $keep_on
          ? esc_html__('备份：本地备份已开启，前台通常会改回 uploads 地址。请先确认本地文件仍在。', 'wpsss')
          : esc_html__('备份：本地备份已关闭。解除后若本地无文件，前台图片可能无法显示。请先拉回，或确认本地仍有副本。', 'wpsss'); ?></p>
      <?php
      Wenpai_Admin_UI::gate([
          'name' => 'wpsss_release_confirm',
          'label' => $keep_on
              ? __('我已确认前台会改回本地地址', 'wpsss')
              : __('我已确认本地仍有文件，或接受前台图片可能无法显示', 'wpsss'),
          'class' => 'wpsss-gate',
      ]);
      Wenpai_Admin_UI::card_foot([
          'start' => true,
          'meta' => __('每批最多 20 个，不会删除桶内对象。', 'wpsss'),
          'actions' => [
              ['label' => __('解除标记', 'wpsss'), 'variant' => 'secondary', 'type' => 'submit', 'disabled' => true, 'attrs' => ['data-wpsss-need-apply' => '1']],
          ],
      ]);
      ?>
    </form>
  <?php Wenpai_Admin_UI::card_close(); ?>

  <?php
Wenpai_Admin_UI::card_open([
    'icon_html' => Wpsss_Icons::svg('server'),
    'title' => __('导出设置', 'wpsss'),
    'sub' => __('下载不含密钥的 JSON，便于备份或在另一站点对照。密钥不会写入文件。', 'wpsss'),
]);
?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <input type="hidden" name="action" value="wpsss_export" />
      <input type="hidden" name="wpsss_tools_panel" value="<?php echo esc_attr($panel); ?>" />
      <?php wp_nonce_field('wpsss_export'); ?>
      <?php
      Wenpai_Admin_UI::card_foot([
          'start' => true,
          'meta' => __('AccessKey 与 Secret 不会出现在导出文件中。', 'wpsss'),
          'actions' => [
              ['label' => __('导出配置', 'wpsss'), 'variant' => 'secondary', 'type' => 'submit'],
          ],
      ]);
      ?>
    </form>
  <?php Wenpai_Admin_UI::card_close(); ?>
