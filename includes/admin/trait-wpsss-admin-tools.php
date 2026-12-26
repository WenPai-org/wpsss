<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_Admin_Tools
{
    public function handle_scan(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'wpsss'));
        }
        check_admin_referer('wpsss_scan');
        $this->store_ops(['scan' => (new Wpsss_Ops($this->plugin))->scan(40)]);
        $this->redirect_tools('ok', '已扫描最近一批附件。', 'check');
    }

    public function handle_diagnose(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'wpsss'));
        }
        check_admin_referer('wpsss_diagnose');
        $input = isset($_POST['wpsss_diagnose']) ? sanitize_text_field(wp_unslash((string) $_POST['wpsss_diagnose'])) : '';
        $this->store_ops(['diagnose' => (new Wpsss_Ops($this->plugin))->diagnose($input)]);
        $this->redirect_tools('ok', '已诊断该地址。', 'check');
    }

    public function handle_headcheck(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'wpsss'));
        }
        check_admin_referer('wpsss_headcheck');
        if (!$this->plugin->active_driver()->is_configured(Wpsss_Options::get())) {
            $this->redirect_tools('empty', '先保存桶名和密钥再抽检。', 'check');
        }
        $this->store_ops(['head' => (new Wpsss_Ops($this->plugin))->head_check(10)]);
        $this->redirect_tools('ok', '已抽检远端对象。', 'check');
    }

    public function handle_clear_errors(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'wpsss'));
        }
        check_admin_referer('wpsss_clear_errors');
        if (empty($_POST['wpsss_clear_confirm'])) {
            $this->redirect_tools('error', '清除失败标记前请先勾选确认项。', 'check');
        }
        $result = (new Wpsss_Ops($this->plugin))->clear_errors(50);
        delete_transient('wpsss_stalled_notice');
        delete_transient('wpsss_stats_snapshot');
        $this->redirect_tools('ok', sprintf('已清除 %d 条失败标记。', $result['ok']), 'check');
    }

    public function handle_release(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'wpsss'));
        }
        check_admin_referer('wpsss_release');
        if (empty($_POST['wpsss_release_confirm'])) {
            $this->redirect_tools('error', '解除标记前请先勾选确认项。', 'move');
        }
        $result = (new Wpsss_Ops($this->plugin))->release_flags(20, true);
        delete_transient('wpsss_stats_snapshot');
        if ($result['errors'] !== []) {
            $this->redirect_tools('error', $result['errors'][0], 'move');
        }
        $this->redirect_tools('ok', sprintf('已解除 %d 个进桶标记，桶内对象未删除。前台可能改回本地，请清页面缓存。', $result['ok']), 'move');
    }

    public function handle_export(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'wpsss'));
        }
        check_admin_referer('wpsss_export');
        $payload = wp_json_encode(Wpsss_Options::export_public(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (!is_string($payload) || $payload === '') {
            $this->redirect_tools('error', '导出失败：无法生成设置文件，请重试；若持续失败，请查看站点日志。', 'move');
        }
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="wpsss-settings.json"');
        echo $payload;
        exit;
    }

    public function handle_quick(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'wpsss'));
        }
        check_admin_referer('wpsss_quick');

        $opts = Wpsss_Options::get();
        if (isset($_POST['keep_local']) && (string) wp_unslash($_POST['keep_local']) !== '1') {
            wp_safe_redirect($this->url('settings', [
                'mode' => 'simple',
                'wpsss_level' => 'error',
                'wpsss_notice' => '本地备份关闭后，服务器不再保留媒体副本，故障时无法从本地恢复。如确认关闭，请在高级设置中操作。',
            ]));
            exit;
        }
        if (
            isset($_POST['origin_protect'])
            && (string) wp_unslash($_POST['origin_protect']) === '1'
            && trim((string) ($opts['image_style'] ?? '')) === ''
        ) {
            wp_safe_redirect($this->url('settings', [
                'mode' => 'simple',
                'wpsss_level' => 'error',
                'wpsss_notice' => '须先在高级设置填写图片样式。',
            ]));
            exit;
        }
        foreach (['keep_local', 'upload_thumbs', 'origin_protect'] as $key) {
            if (!isset($_POST[$key])) {
                continue;
            }
            $opts[$key] = (string) wp_unslash($_POST[$key]) === '1' ? '1' : '0';
        }
        if (isset($_POST['site_mode'])) {
            $opts['site_mode'] = Wpsss_Options::sanitize_site_mode(wp_unslash($_POST['site_mode']));
        }
        if (isset($_POST['url_access'])) {
            $opts['url_access'] = Wpsss_Options::sanitize_url_access(wp_unslash($_POST['url_access']), $opts['driver'] ?? '');
        }
        update_option(Wpsss_Options::OPTION_KEY, $opts);
        wp_safe_redirect($this->url('settings', ['mode' => 'simple', 'saved' => '1']));
        exit;
    }

    public function handle_setup(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'wpsss'));
        }
        check_admin_referer('wpsss_setup');

        $action = isset($_POST['wpsss_setup_action']) ? sanitize_key((string) wp_unslash($_POST['wpsss_setup_action'])) : '';
        $opts = Wpsss_Options::get();

        if ($action === 'step1') {
            $opts['site_mode'] = Wpsss_Options::sanitize_site_mode($_POST['site_mode'] ?? '');
            update_option(Wpsss_Options::OPTION_KEY, Wpsss_Options::sanitize($opts));
            $this->redirect('setup', 'ok', '', ['step' => '2']);
        }

        if ($action === 'step2') {
            $incoming = [
                'driver' => isset($_POST['driver']) ? wp_unslash($_POST['driver']) : $opts['driver'],
                'bucket' => isset($_POST['bucket']) ? wp_unslash($_POST['bucket']) : '',
                'region' => isset($_POST['region']) ? wp_unslash($_POST['region']) : '',
                'access_key_id' => isset($_POST['access_key_id']) ? wp_unslash($_POST['access_key_id']) : '',
                'access_key_secret' => isset($_POST['access_key_secret']) ? wp_unslash($_POST['access_key_secret']) : '',
                'app_id' => isset($_POST['app_id']) ? wp_unslash($_POST['app_id']) : '',
                'url_access' => isset($_POST['url_access']) ? wp_unslash($_POST['url_access']) : ($opts['url_access'] ?? 'public'),
                'site_mode' => $opts['site_mode'],
            ];
            if (isset($_POST['s3_preset'])) {
                $incoming['s3_preset'] = wp_unslash($_POST['s3_preset']);
            }
            $saved = Wpsss_Options::sanitize(array_merge($opts, $incoming));
            if ($saved['bucket'] === '' || $saved['access_key_id'] === '' || $saved['access_key_secret'] === '') {
                $this->redirect('setup', 'error', __('请填写桶名与访问密钥。', 'wpsss'), ['step' => '2']);
            }
            update_option(Wpsss_Options::OPTION_KEY, $saved);
            $this->redirect('setup', 'ok', __('已保存桶与密钥。', 'wpsss'), ['step' => '3']);
        }

        if ($action === 'finish') {
            $opts['setup_completed_at'] = gmdate('c');
            update_option(Wpsss_Options::OPTION_KEY, Wpsss_Options::sanitize($opts));
            $this->redirect('overview', 'ok', __('设置向导已完成。', 'wpsss'));
        }

        wp_safe_redirect($this->url('setup'));
        exit;
    }

    /**
     * 只拦 IP 字面量的私网/回环/链路本地段；域名解析后的私网目标不在这一层管。
     */
    private static function points_at_private_host(string $url): bool
    {
        $host = (string) wp_parse_url($url, PHP_URL_HOST);
        if ($host === '' || !filter_var($host, FILTER_VALIDATE_IP)) {
            return false;
        }
        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /**
     * @param array<string, string> $extra
     */
    public function url(string $tab, array $extra = []): string
    {
        $args = array_merge(['tab' => $tab], $extra);
        if (class_exists('Wenpai_Admin_Menu')) {
            return Wenpai_Admin_Menu::url('wpsss', $args);
        }
        return add_query_arg(array_merge(['page' => 'wpsss'], $args), admin_url('options-general.php'));
    }

    /**
     * @param array<string, mixed> $view
     */
    private function include_template(string $name, array $view): void
    {
        $path = WPSSS_DIR . 'templates/admin/' . $name . '.php';
        if (!is_readable($path)) {
            return;
        }
        include $path;
    }

    private function is_screen(): bool
    {
        return isset($_GET['page']) && sanitize_key((string) $_GET['page']) === 'wpsss';
    }

    private function tab(): string
    {
        $tab = isset($_GET['tab']) ? sanitize_key((string) $_GET['tab']) : 'overview';
        return in_array($tab, ['overview', 'settings', 'tools', 'help', 'setup'], true) ? $tab : 'overview';
    }

    private function setup_step(): int
    {
        $step = isset($_GET['step']) ? (int) $_GET['step'] : 1;
        if ($step < 1 || $step > 4) {
            return 1;
        }
        return $step;
    }

    private function mode(): string
    {
        // Kit 0.9 view contract: ?mode= simple|advanced, anything else = simple.
        return class_exists('Wenpai_Admin_UI') ? Wenpai_Admin_UI::mode() : 'simple';
    }

    private function sanitize_tools_panel(string $panel): string
    {
        return in_array($panel, ['daily', 'check', 'move'], true) ? $panel : 'daily';
    }

    private function tools_panel(): string
    {
        $panel = isset($_GET['panel']) ? sanitize_key((string) $_GET['panel']) : 'daily';
        return $this->sanitize_tools_panel($panel);
    }

    private function tools_panel_from_request(string $fallback): string
    {
        if (isset($_POST['wpsss_tools_panel'])) {
            return $this->sanitize_tools_panel(sanitize_key((string) wp_unslash($_POST['wpsss_tools_panel'])));
        }
        return $this->sanitize_tools_panel($fallback);
    }

    private function redirect_tools(string $level, string $notice, string $fallback = 'daily'): void
    {
        $this->redirect('tools', $level, $notice, ['panel' => $this->tools_panel_from_request($fallback)]);
    }

    private function rewrite_transient_key(): string
    {
        return 'wpsss_rewrite_' . get_current_user_id();
    }

    private function pull_transient_key(): string
    {
        return 'wpsss_pull_' . get_current_user_id();
    }

    private function pull_cursor_key(): string
    {
        return 'wpsss_pull_cursor_' . get_current_user_id();
    }

    /**
     * @return array{ok: int, fail: int, skip: int, cursor: int, errors: string[], stopped: bool}
     */
    private function run_offload_slice(string $source, int $limit): array
    {
        $before = $source === 'failed' ? 0 : (int) get_transient(Wpsss_Library::CURSOR_KEY);
        $result = $this->plugin->library()->offload_batch($limit, false, 0, $source, $before, 12.0);
        if ($source !== 'failed') {
            $cursor = (int) ($result['cursor'] ?? 0);
            if ($cursor > 0) {
                set_transient(Wpsss_Library::CURSOR_KEY, $cursor, DAY_IN_SECONDS);
            } else {
                delete_transient(Wpsss_Library::CURSOR_KEY);
            }
            Wpsss_Library::arm_offload_cron();
        }
        return $result;
    }

    private function offload_cursor_key(): string
    {
        return Wpsss_Library::CURSOR_KEY;
    }

    /**
     * 概览页的计数 30 秒一刷：补传进行中数字本就有延迟，没必要每次渲染四连查。
     * 队列 tick 走 stats() 原方法，不受此缓存影响。
     *
     * @return array<string, int>
     */
    private function stats_cached(): array
    {
        if (class_exists('Wpsss_Demo_Fixtures', false) && ($demo_stats = Wpsss_Demo_Fixtures::overlay_stats()) !== null) {
            return $demo_stats;
        }
        $hit = get_transient('wpsss_stats_snapshot');
        if (is_array($hit)) {
            return $hit;
        }
        $stats = $this->plugin->library()->stats();
        set_transient('wpsss_stats_snapshot', $stats, 30);
        return $stats;
    }

    /**
     * @param array<string, mixed> $opts
     */
    private static function doctor_cache_key(array $opts): string
    {
        return 'wpsss_doctor_' . md5((string) wp_json_encode([
            'driver' => (string) ($opts['driver'] ?? ''),
            'bucket' => (string) ($opts['bucket'] ?? ''),
            'region' => (string) ($opts['region'] ?? ''),
            'endpoint' => (string) ($opts['endpoint'] ?? ''),
            'prefix' => (string) ($opts['object_prefix'] ?? ''),
            'custom_domain' => (string) ($opts['custom_domain'] ?? ''),
            'url_access' => (string) ($opts['url_access'] ?? ''),
            'keep_local' => (string) ($opts['keep_local'] ?? ''),
            'app_id' => (string) ($opts['app_id'] ?? ''),
            'oss_auth' => (string) ($opts['oss_auth'] ?? ''),
            'oss_ram_role' => (string) ($opts['oss_ram_role'] ?? ''),
            'site_mode' => (string) ($opts['site_mode'] ?? ''),
            'force_multisite_prefix' => (string) ($opts['force_multisite_prefix'] ?? ''),
            'upload_url_path' => (string) get_option('upload_url_path', ''),
            'ak_hash' => md5((string) ($opts['access_key_id'] ?? '')),
            'sk_hash' => md5((string) ($opts['access_key_secret'] ?? '')),
        ]));
    }

    /**
     * 设置变更后清理概览体检与统计快照缓存。
     *
     * @param mixed $old_value
     * @param mixed $new_value
     */
    public function flush_admin_caches($old_value = null, $new_value = null): void
    {
        delete_transient('wpsss_stats_snapshot');
        foreach ([$old_value, $new_value] as $opts) {
            if (is_array($opts)) {
                delete_transient(self::doctor_cache_key($opts));
            }
        }
        $last_key = (string) get_transient('wpsss_doctor_last_key');
        if ($last_key !== '') {
            delete_transient($last_key);
            delete_transient('wpsss_doctor_last_key');
        }
    }

    /**
     * 体检要对样本对象发匿名 HEAD，桶端慢时同步跑会把概览页拖住十几秒；
     * 按当前桶身份缓存一分钟，改设置自动换键。
     *
     * @param array<string, string> $opts
     * @return array<string, mixed>
     */
    private function doctor_cached(array $opts): array
    {
        if (class_exists('Wpsss_Demo_Fixtures', false) && ($demo_doc = Wpsss_Demo_Fixtures::overlay_doctor()) !== null) {
            return $demo_doc;
        }
        $key = self::doctor_cache_key($opts);
        $hit = get_transient($key);
        if (is_array($hit)) {
            return $hit;
        }
        $report = Wpsss_CLI::doctor_report($opts, false);
        set_transient($key, $report, MINUTE_IN_SECONDS);
        set_transient('wpsss_doctor_last_key', $key, MINUTE_IN_SECONDS);
        return $report;
    }

    private function ops_transient_key(): string
    {
        return 'wpsss_ops_' . get_current_user_id();
    }

    /**
     * @param array<string, mixed> $chunk
     */
    private function store_ops(array $chunk): void
    {
        $cur = get_transient($this->ops_transient_key());
        $cur = is_array($cur) ? $cur : [];
        set_transient($this->ops_transient_key(), array_merge($cur, $chunk), 10 * MINUTE_IN_SECONDS);
    }

    /**
     * @param array<string, string> $extra
     */
    private function redirect(string $tab, string $level, string $notice, array $extra = []): void
    {
        wp_safe_redirect($this->url($tab, array_merge([
            'wpsss_level' => $level,
            'wpsss_notice' => $notice,
        ], $extra)));
        exit;
    }

    private function redirect_media(int $id, string $flag, bool $ok): void
    {
        $target = admin_url('upload.php');
        $ref = wp_get_referer();
        if ($id > 0 && is_string($ref) && $ref !== '') {
            $path = (string) wp_parse_url($ref, PHP_URL_PATH);
            $query = wp_parse_url($ref, PHP_URL_QUERY);
            $args = [];
            if (is_string($query) && $query !== '') {
                parse_str($query, $args);
            }
            if (str_ends_with($path, 'post.php') && isset($args['post']) && (int) $args['post'] === $id) {
                $target = admin_url('post.php?post=' . $id . '&action=edit');
            }
        }
        wp_safe_redirect(add_query_arg($flag, $ok ? 'ok' : 'fail', $target));
        exit;
    }
}
