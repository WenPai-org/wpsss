<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_Library_Batch
{
    /**
     * @return array{ok: int, fail: int, skip: int, renamed: int, missing: int, exists: int, blocked: int, cursor: int, errors: string[], on_exist: string, dry_run: bool, stopped: bool}
     */
    public function pull_batch(int $limit = 20, bool $dry_run = false, int $only_id = 0, bool $delete_remote = false, string $on_exist = 'skip', int $before_id = 0, float $budget_seconds = 0): array
    {
        $on_exist = Wpsss_Offload::sanitize_on_exist($on_exist);
        $ids = $only_id > 0 ? [$only_id] : $this->offloaded_ids($limit, $before_id);
        $ok = 0;
        $fail = 0;
        $skip = 0;
        $renamed = 0;
        $missing = 0;
        $exists = 0;
        $blocked = 0;
        $errors = [];
        $started = microtime(true);
        $stopped = false;
        $last = 0;
        foreach ($ids as $id) {
            if (self::budget_hit($started, $budget_seconds) && ($ok + $fail + $skip) > 0) {
                $stopped = true;
                break;
            }
            $last = $id;
            if (!self::is_offloaded($id) && $only_id === 0) {
                $skip++;
                continue;
            }
            $plan = method_exists($this->offload, 'plan_pull')
                ? $this->offload->plan_pull($id, $on_exist)
                : ['would_write' => 1, 'would_skip' => 0, 'would_rename' => 0, 'would_block' => 0, 'missing' => 0, 'exists' => 0];
            $renamed += (int) ($plan['would_rename'] ?? 0);
            $missing += (int) ($plan['missing'] ?? 0);
            $exists += (int) ($plan['exists'] ?? 0);
            $blocked += (int) ($plan['would_block'] ?? 0);
            if ($dry_run) {
                $ok += (int) ($plan['would_write'] ?? 0);
                $skip += (int) ($plan['would_skip'] ?? 0);
                continue;
            }
            $result = $this->offload->pull_attachment($id, $delete_remote, $on_exist);
            if (is_wp_error($result)) {
                $fail++;
                $errors[] = $id . ': ' . $result->get_error_message();
                continue;
            }
            $ok++;
        }
        $cursor = $last;
        return compact('ok', 'fail', 'skip', 'renamed', 'missing', 'exists', 'blocked', 'cursor', 'errors', 'on_exist', 'dry_run', 'stopped');
    }

    /**
     * @return array{ok: int, fail: int, skip: int, cursor: int, errors: string[], stopped: bool}
     */
    public function offload_batch(int $limit = 20, bool $dry_run = false, int $only_id = 0, string $source = 'pending', int $before_id = 0, float $budget_seconds = 0): array
    {
        if ($only_id > 0) {
            $ids = [$only_id];
        } elseif ($source === 'failed') {
            $ids = $this->failed_ids($limit);
        } else {
            $ids = $this->pending_ids($limit, $before_id);
        }
        $ok = 0;
        $fail = 0;
        $skip = 0;
        $errors = [];
        $started = microtime(true);
        $stopped = false;
        $last = 0;
        foreach ($ids as $id) {
            if (self::budget_hit($started, $budget_seconds) && ($ok + $fail + $skip) > 0) {
                $stopped = true;
                break;
            }
            $last = $id;
            // 已进桶但尺寸待补的附件也要过：补完摘标记，不能在这里跳过。
            if (self::is_offloaded($id) && get_post_meta($id, self::META_THUMBS_PENDING, true) !== '1' && $only_id === 0) {
                $skip++;
                continue;
            }
            if ($dry_run) {
                $ok++;
                continue;
            }
            $result = $this->offload->offload_attachment($id);
            if (is_wp_error($result)) {
                $fail++;
                $errors[] = $id . ': ' . $result->get_error_message();
                continue;
            }
            $ok++;
        }
        $cursor = $last;
        return compact('ok', 'fail', 'skip', 'cursor', 'errors', 'stopped');
    }

    /**
     * 队列观测一行话：待传/失败、后台任务下次触发、运行锁占用。
     *
     * @return array{pending: int, failed: int, cron: string, lock: string}
     */
    public function queue_snapshot(): array
    {
        $stats = $this->stats();
        $cron = '未排期';
        if (function_exists('wp_next_scheduled')) {
            $next = wp_next_scheduled(self::CRON_HOOK);
            if (is_int($next) && $next > 0) {
                $cron = human_time_diff(time(), $next) . '后';
            }
        }
        $lock = '空闲';
        $holder = (string) get_transient(self::RUN_LOCK_KEY);
        if ($holder !== '') {
            $lock = $holder === 'cron' ? '后台任务占用中' : '浏览器占用中';
        }
        return [
            'pending' => (int) $stats['pending'],
            'failed' => (int) $stats['failed'],
            'cron' => $cron,
            'lock' => $lock,
        ];
    }

    private static function budget_hit(float $started, float $budget_seconds): bool
    {
        return $budget_seconds > 0 && (microtime(true) - $started) >= $budget_seconds;
    }

    /**
     * 浏览器补传与 cron 托底共用的运行锁：同刻只允许一条队列在跑。
     * 锁值是持有者令牌（浏览器按用户、cron 用 'cron'），释放只放自己的；
     * TTL 覆盖单附件最坏临界区（主文件 + 多尺寸逐个 PUT），进程死掉也会自己过期。
     */
    public static function run_lock_acquire(string $token): bool
    {
        if (get_transient(self::RUN_LOCK_KEY) !== false) {
            return false;
        }
        set_transient(self::RUN_LOCK_KEY, $token, 10 * MINUTE_IN_SECONDS);
        return true;
    }

    public static function run_lock_release(string $token): void
    {
        if ((string) get_transient(self::RUN_LOCK_KEY) === $token) {
            delete_transient(self::RUN_LOCK_KEY);
        }
    }

    public static function arm_offload_cron(): void
    {
        if (!function_exists('wp_schedule_event')) {
            return;
        }
        // 每个 tick 都 clear+schedule 会双写 autoload 的 cron option；已有近期事件就不再动。
        $next = function_exists('wp_next_scheduled') ? wp_next_scheduled(self::CRON_HOOK) : false;
        if (is_int($next) && $next > time() && $next - time() <= 110) {
            return;
        }
        wp_clear_scheduled_hook(self::CRON_HOOK);
        wp_schedule_event(time() + 60, self::CRON_SLUG, self::CRON_HOOK);
    }

    public static function disarm_offload_cron(): void
    {
        if (function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook(self::CRON_HOOK);
        }
    }

    /**
     * cron 托底：管理员关掉页面后，每分钟最多补 2 个，慢慢清完待传队列。
     * 队列清空、密钥失效或卡住时自动卸下自己；和浏览器 tick 抢同一把运行锁。
     */
    public function cron_offload_tick(): void
    {
        if (!$this->plugin->active_driver()->is_configured(Wpsss_Options::get())) {
            self::disarm_offload_cron();
            return;
        }
        $stats = $this->stats();
        if ((int) $stats['pending'] <= 0 && (int) ($stats['thumbs_pending'] ?? 0) <= 0) {
            self::disarm_offload_cron();
            return;
        }
        if (!self::run_lock_acquire('cron')) {
            return;
        }
        $before = (int) get_transient(self::CURSOR_KEY);
        $result = $this->offload_batch(2, false, 0, 'pending', $before, 20.0);
        $cursor = (int) ($result['cursor'] ?? 0);
        if ($cursor > 0) {
            set_transient(self::CURSOR_KEY, $cursor, DAY_IN_SECONDS);
        } else {
            delete_transient(self::CURSOR_KEY);
        }
        self::run_lock_release('cron');
        delete_transient('wpsss_stats_snapshot');
        $after_stats = $this->stats();
        $worked = ((int) $result['ok'] + (int) $result['fail'] + (int) $result['skip']) > 0;
        $more = $this->pending_ids(1, $cursor) !== [] || (int) ($after_stats['thumbs_pending'] ?? 0) > 0;
        if (!$worked || !$more) {
            self::disarm_offload_cron();
            // 队列排干但统计上还有待传/失败：余下全是连续失败退避项，别静默停车。
            $stalled_cnt = (int) ($after_stats['failed'] ?? 0);
            if ($stalled_cnt === 0) {
                delete_transient('wpsss_stalled_notice');
            } elseif ($worked && (int) $stats['pending'] > 0) {
                set_transient('wpsss_stalled_notice', $stalled_cnt, DAY_IN_SECONDS);
            }
        }
    }
}
