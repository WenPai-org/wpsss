<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_Admin_Transfer
{
    public function handle_probe(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'wpsss'));
        }
        check_admin_referer('wpsss_probe');

        $settings = Wpsss_Options::get();
        $driver = $this->plugin->active_driver();
        if (!$driver->is_configured($settings)) {
            $this->redirect_tools('empty', '先保存桶名和密钥再测。', 'daily');
        }

        $result = $driver->probe($settings);
        $return_tab = isset($_POST['wpsss_return_tab']) ? sanitize_key((string) wp_unslash($_POST['wpsss_return_tab'])) : 'tools';
        if (!in_array($return_tab, ['tools', 'setup'], true)) {
            $return_tab = 'tools';
        }
        $extra = $return_tab === 'setup' ? ['step' => '4'] : ['panel' => $this->tools_panel_from_request('daily')];
        if (is_wp_error($result)) {
            $this->redirect($return_tab, 'error', $this->friendly_error_message($result), $extra);
        }
        $this->redirect($return_tab, 'ok', __('已写入并删除探测对象。', 'wpsss'), $extra);
    }

    public function handle_offload(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'wpsss'));
        }
        check_admin_referer('wpsss_offload');
        if (!$this->plugin->active_driver()->is_configured(Wpsss_Options::get())) {
            $this->redirect_tools('empty', '先保存桶名和密钥再补传。', 'daily');
        }
        if (!empty($_POST['wpsss_offload_reset'])) {
            delete_transient($this->offload_cursor_key());
            $this->redirect_tools('ok', '已清掉续传位置，下一轮从最新的附件重新扫起（已进桶的自动跳过）。', 'daily');
        }
        $source = !empty($_POST['wpsss_retry']) ? 'failed' : 'pending';
        $result = $this->run_offload_slice($source, 20);
        delete_transient('wpsss_stats_snapshot');
        if ($source === 'failed' || (int) ($this->plugin->library()->stats()['failed'] ?? 0) === 0) {
            delete_transient('wpsss_stalled_notice');
        }
        $verb = $source === 'failed' ? '重试' : '补传';
        $msg = sprintf('%s完成：成功 %d，失败 %d，跳过 %d。', $verb, $result['ok'], $result['fail'], $result['skip']);
        if (!empty($result['stopped'])) {
            $msg .= ' 为避免请求超时，本批提前结束；剩余附件下次继续。';
        }
        if ($source !== 'failed' && (int) ($result['cursor'] ?? 0) > 0) {
            $msg .= sprintf(' 已处理到编号 %d，下一批从编号更小的附件继续。', (int) $result['cursor']);
        }
        if ($result['errors'] !== []) {
            $msg .= ' ' . Wpsss_Options::sanitize_error_message((string) $result['errors'][0]);
        }
        $this->redirect_tools($result['fail'] > 0 ? 'error' : 'ok', $msg, 'daily');
    }

    public function handle_offload_tick(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('没有权限。', 'wpsss')], 403);
        }
        check_ajax_referer('wpsss_offload_tick', 'nonce');
        if (!$this->plugin->active_driver()->is_configured(Wpsss_Options::get())) {
            wp_send_json_error(['message' => '先保存桶名和密钥再补传。']);
        }
        $token = 'user:' . get_current_user_id();
        if (!empty($_POST['stop'])) {
            Wpsss_Library::disarm_offload_cron();
            Wpsss_Library::run_lock_release($token);
            wp_send_json_success(['done' => true]);
        }
        $source = (isset($_POST['source']) && (string) wp_unslash($_POST['source']) === 'failed') ? 'failed' : 'pending';
        if (!Wpsss_Library::run_lock_acquire($token)) {
            $stats = $this->plugin->library()->stats();
            wp_send_json_success($this->offload_tick_payload(0, 0, 0, 0, false, $stats, false, ''));
        }
        $result = $this->run_offload_slice($source, 1);
        Wpsss_Library::run_lock_release($token);
        delete_transient('wpsss_stats_snapshot');
        $stats = $this->plugin->library()->stats();
        $processed = (int) $result['ok'] + (int) $result['fail'] + (int) $result['skip'];
        $remaining = $source === 'failed' ? (int) $stats['failed'] : (int) $stats['pending'];
        $done = $remaining === 0 || $processed === 0;
        if ($done) {
            Wpsss_Library::disarm_offload_cron();
        }
        if ($source === 'failed' || $done || (int) $stats['failed'] === 0) {
            delete_transient('wpsss_stalled_notice');
        }
        wp_send_json_success($this->offload_tick_payload(
            (int) $result['ok'],
            (int) $result['fail'],
            (int) $result['skip'],
            (int) ($result['cursor'] ?? 0),
            !empty($result['stopped']),
            $stats,
            $done,
            !empty($result['errors'][0]) ? Wpsss_Options::sanitize_error_message((string) $result['errors'][0]) : ''
        ));
    }

    /**
     * @param array{total: int, offloaded: int, pending: int, failed: int} $stats
     * @return array<string, int|bool|string>
     */
    private function offload_tick_payload(int $ok, int $fail, int $skip, int $cursor, bool $stopped, array $stats, bool $done, string $error): array
    {
        return [
            'ok' => $ok,
            'fail' => $fail,
            'skip' => $skip,
            'cursor' => $cursor,
            'stopped' => $stopped,
            'busy' => $ok === 0 && $fail === 0 && $skip === 0 && $cursor === 0 && !$done,
            'pending' => (int) $stats['pending'],
            'failed' => (int) $stats['failed'],
            'offloaded' => (int) $stats['offloaded'],
            'done' => $done,
            'error' => $error,
        ];
    }

    /**
     * 拉回队列的浏览器 tick：一次只拉一个附件，参数沿用表单里的选择。
     * 预览与「单个附件」仍走同步 POST，这里只接管批量拉回。
     */
    public function handle_pull_tick(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('没有权限。', 'wpsss')], 403);
        }
        check_ajax_referer('wpsss_pull_tick', 'nonce');
        if (!$this->plugin->active_driver()->is_configured(Wpsss_Options::get())) {
            wp_send_json_error(['message' => '先保存桶名和密钥再拉回。']);
        }
        if (isset($_POST['wpsss_pull_scope']) && trim((string) wp_unslash($_POST['wpsss_pull_scope'])) === 'one') {
            wp_send_json_error(['message' => __('单个附件拉回不走批量队列，请重新提交表单。', 'wpsss')]);
        }
        $on_exist = Wpsss_Offload::sanitize_on_exist(isset($_POST['wpsss_pull_exist']) ? (string) wp_unslash($_POST['wpsss_pull_exist']) : 'skip');
        $delete = !empty($_POST['wpsss_pull_delete']);
        if ($delete && $on_exist === 'skip') {
            wp_send_json_error(['message' => '删除桶内对象时不能选「只补缺失」，请改用「覆盖」或「旧文件改名保留」。']);
        }
        if ($on_exist !== 'skip' && empty($_POST['wpsss_pull_confirm'])) {
            wp_send_json_error(['message' => '请先勾选确认项。']);
        }
        if ($delete && empty($_POST['wpsss_pull_delete_confirm'])) {
            wp_send_json_error(['message' => '删除远端须再确认。']);
        }
        $before = (int) get_transient($this->pull_cursor_key());
        $result = $this->plugin->library()->pull_batch(1, false, 0, $delete, $on_exist, $before, 12.0);
        delete_transient('wpsss_stats_snapshot');
        $cursor = (int) ($result['cursor'] ?? 0);
        $more = $cursor > 0 && $this->plugin->library()->offloaded_ids(1, $cursor) !== [];
        if ($more) {
            set_transient($this->pull_cursor_key(), $cursor, DAY_IN_SECONDS);
        } else {
            delete_transient($this->pull_cursor_key());
        }
        $processed = (int) $result['ok'] + (int) $result['fail'] + (int) $result['skip'];
        wp_send_json_success([
            'ok' => (int) $result['ok'],
            'fail' => (int) $result['fail'],
            'skip' => (int) $result['skip'],
            'renamed' => (int) $result['renamed'],
            'blocked' => (int) $result['blocked'],
            'cursor' => $cursor,
            'stopped' => !empty($result['stopped']),
            'done' => !$more || $processed === 0,
            'error' => !empty($result['errors'][0]) ? Wpsss_Options::sanitize_error_message((string) $result['errors'][0]) : '',
        ]);
    }

    public function handle_offload_one(): void
    {
        if (!current_user_can('upload_files')) {
            wp_die(esc_html__('权限不足。', 'wpsss'));
        }
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        check_admin_referer('wpsss_offload_one_' . $id);
        if ($id <= 0) {
            wp_safe_redirect(admin_url('upload.php'));
            exit;
        }
        $result = $this->plugin->library()->offload_batch(1, false, $id);
        delete_transient('wpsss_stats_snapshot');
        $ok = $result['fail'] === 0 && $result['ok'] > 0;
        $this->redirect_media($id, 'wpsss_offload', $ok);
    }

    public function handle_pull(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'wpsss'));
        }
        check_admin_referer('wpsss_pull');
        if (!$this->plugin->active_driver()->is_configured(Wpsss_Options::get())) {
            $this->redirect_tools('empty', '先保存桶名和密钥再拉回。', 'move');
        }
        if (!empty($_POST['wpsss_pull_reset'])) {
            delete_transient($this->pull_cursor_key());
            $this->redirect_tools('ok', '已清掉续传位置，下一轮从最新的附件重新扫起。', 'move');
        }
        $apply = !empty($_POST['wpsss_pull_apply']);
        $on_exist = Wpsss_Offload::sanitize_on_exist(isset($_POST['wpsss_pull_exist']) ? (string) wp_unslash($_POST['wpsss_pull_exist']) : 'skip');
        $delete = !empty($_POST['wpsss_pull_delete']);
        $scope = (isset($_POST['wpsss_pull_scope']) && (string) wp_unslash($_POST['wpsss_pull_scope']) === 'one') ? 'one' : 'batch';
        $only_id = ($scope === 'one' && isset($_POST['wpsss_pull_id'])) ? (int) $_POST['wpsss_pull_id'] : 0;
        if ($scope === 'one' && $only_id <= 0) {
            $this->redirect_tools('error', '选择「单个附件」时请填写媒体库编号。', 'move');
        }
        if ($apply && $on_exist !== 'skip' && empty($_POST['wpsss_pull_confirm'])) {
            $this->redirect_tools('error', '请先勾选确认项。', 'move');
        }
        if ($apply && $delete && empty($_POST['wpsss_pull_delete_confirm'])) {
            $this->redirect_tools('error', '删除远端须再确认。', 'move');
        }
        if ($delete && $on_exist === 'skip') {
            $this->redirect_tools('error', '删除桶内对象时不能选「只补缺失」，请改用「覆盖」或「旧文件改名保留」。', 'move');
        }
        $before = $only_id > 0 ? 0 : (int) get_transient($this->pull_cursor_key());
        $budget = ($apply && $only_id === 0) ? 12.0 : 0.0;
        $result = $this->plugin->library()->pull_batch(20, !$apply, $only_id, $apply && $delete, $on_exist, $before, $budget);
        if ($apply) {
            delete_transient('wpsss_stats_snapshot');
        }
        if ($apply && $only_id === 0) {
            $cursor = (int) ($result['cursor'] ?? 0);
            if ($cursor > 0) {
                set_transient($this->pull_cursor_key(), $cursor, DAY_IN_SECONDS);
            } else {
                delete_transient($this->pull_cursor_key());
            }
        }
        set_transient($this->pull_transient_key(), [
            'apply' => $apply,
            'on_exist' => $on_exist,
            'only_id' => $only_id,
            'delete' => $apply && $delete,
            'result' => $result,
        ], 10 * MINUTE_IN_SECONDS);
        $msg = $apply
            ? sprintf(
                '拉回完成：写入 %d，失败 %d，跳过 %d，改名保留 %d；本地已有 %d，缺失 %d。',
                $result['ok'],
                $result['fail'],
                $result['skip'],
                $result['renamed'],
                $result['exists'],
                $result['missing']
            )
            : sprintf(
                '预览：将写入 %d 个文件，跳过 %d，改名保留 %d；本地已有 %d，缺失 %d。',
                $result['ok'],
                $result['skip'],
                $result['renamed'],
                $result['exists'],
                $result['missing']
            );
        if ((int) ($result['blocked'] ?? 0) > 0) {
            $msg .= sprintf(' 前缀不符 %d。', (int) $result['blocked']);
        }
        if ($apply && !$delete) {
            $msg .= ' 文件已写回本地，前台地址仍指向存储桶。要改回本地地址，请解除进桶标记，或拉回并删除桶内对象。';
        }
        if (!empty($result['stopped'])) {
            $msg .= ' 为避免请求超时，本批提前结束；剩余附件下次继续。';
        }
        if ($apply && $only_id === 0 && (int) ($result['cursor'] ?? 0) > 0) {
            $msg .= sprintf(' 已处理到编号 %d，下一批从编号更小的附件继续。', (int) $result['cursor']);
        }
        if ($result['errors'] !== []) {
            $msg .= ' ' . Wpsss_Options::sanitize_error_message((string) $result['errors'][0]);
        }
        $this->redirect_tools($result['fail'] > 0 ? 'error' : 'ok', $msg, 'move');
    }

    public function handle_pull_one(): void
    {
        if (!current_user_can('upload_files')) {
            wp_die(esc_html__('权限不足。', 'wpsss'));
        }
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        check_admin_referer('wpsss_pull_one_' . $id);
        if ($id <= 0) {
            wp_safe_redirect(admin_url('upload.php'));
            exit;
        }
        $result = $this->plugin->library()->pull_batch(1, false, $id, false, 'rename');
        delete_transient('wpsss_stats_snapshot');
        $ok = $result['fail'] === 0 && $result['ok'] > 0;
        $this->redirect_media($id, 'wpsss_pull', $ok);
    }

    public function handle_rewrite(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'wpsss'));
        }
        check_admin_referer('wpsss_rewrite');
        $apply = !empty($_POST['wpsss_rewrite_apply']);
        if ($apply && empty($_POST['wpsss_rewrite_confirm'])) {
            $this->redirect_tools('error', '写入数据库前请先勾选确认项。', 'move');
        }
        $from = isset($_POST['wpsss_rewrite_from']) ? esc_url_raw(wp_unslash((string) $_POST['wpsss_rewrite_from'])) : '';
        $to = isset($_POST['wpsss_rewrite_to']) ? esc_url_raw(wp_unslash((string) $_POST['wpsss_rewrite_to'])) : '';
        if ($from === '') {
            $this->redirect_tools('error', '请填写要替换的来源地址。', 'move');
        }
        $result = $this->plugin->library()->rewrite_posts($apply, $from, $to);
        set_transient($this->rewrite_transient_key(), [
            'from' => $from,
            'to' => $to,
            'apply' => $apply,
            'result' => $result,
        ], 10 * MINUTE_IN_SECONDS);
        $verb = $apply ? '已改写' : '预览';
        $this->redirect_tools(
            'ok',
            sprintf(
                '%s：扫描 %d 篇文章，命中 %d 篇；扫描 %d 个字段，命中 %d 个。%s',
                $verb,
                $result['scanned'],
                $result['changed'],
                $result['meta_scanned'],
                $result['meta_changed'],
                $apply ? ' 会改正文、摘要和自定义字段（含序列化），不改站点与主题配置及磁盘样式文件。请清页面缓存和 CDN。' : ''
            ),
            'move'
        );
    }
}
