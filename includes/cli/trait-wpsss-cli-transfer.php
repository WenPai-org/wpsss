<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_CLI_Transfer
{
    /**
     * 把已有附件补传到桶。默认只处理未进桶的。
     *
     * ## OPTIONS
     *
     * [--id=<id>]
     * : 只处理这一个附件。
     *
     * [--limit=<n>]
     * : 一批最多几个。默认 20。
     *
     * [--source=<which>]
     * : pending（默认）取待补传；failed 只重试带失败标记的附件。
     *
     * [--dry-run]
     * : 只数不传。
     *
     * [--before=<id>]
     * : 只处理 ID 小于该值的附件，用于接着上一批。
     *
     * ## EXAMPLES
     *
     *     wp sss offload --dry-run
     *     wp sss offload --limit=20
     *     wp sss offload --before=100
     *
     * @when after_wp_load
     */
    public function offload(array $args, array $assoc_args): void
    {
        unset($args);
        $id = isset($assoc_args['id']) ? (int) $assoc_args['id'] : 0;
        $limit = isset($assoc_args['limit']) ? (int) $assoc_args['limit'] : 20;
        $dry = !empty($assoc_args['dry-run']);
        $before = isset($assoc_args['before']) ? (int) $assoc_args['before'] : 0;
        $source = (isset($assoc_args['source']) && (string) $assoc_args['source'] === 'failed') ? 'failed' : 'pending';
        $result = wpsss()->library()->offload_batch($limit, $dry, $id, $source, $before);
        WP_CLI::log('ok=' . $result['ok'] . ' fail=' . $result['fail'] . ' skip=' . $result['skip'] . ' cursor=' . (int) ($result['cursor'] ?? 0));
        foreach ($result['errors'] as $line) {
            WP_CLI::warning($line);
        }
        if ($result['fail'] > 0) {
            WP_CLI::error('仍有附件未上传成功。可用 wp sss offload --source=failed 重试，或到后台「工具 → 排障」查看原因。');
        }
        WP_CLI::success($dry ? '试运行结束，未做任何更改。' : '补传结束。');
    }

    /**
     * 把已进桶的附件拉回 uploads。默认不删远端。
     *
     * ## OPTIONS
     *
     * [--id=<id>]
     * : 只拉这一个附件。
     *
     * [--limit=<n>]
     * : 一批最多几个。默认 20。
     *
     * [--dry-run]
     * : 只数不写。
     *
     * [--on-exist=<mode>]
     * : 本地已有时：skip（默认，只补缺失）、rename（旧文件改名保留）、overwrite（覆盖）。
     *
     * [--delete-remote]
     * : 拉回后删桶里的副本，并清掉 offloaded 标记。须同时加 --yes，且不能与 skip 同用。
     *
     * [--before=<id>]
     * : 只处理 ID 小于该值的已进桶附件，用于接着上一批。
     *
     * ## EXAMPLES
     *
     *     wp sss pull --dry-run
     *     wp sss pull --id=12 --on-exist=rename
     *     wp sss pull --before=100
     *
     * @when after_wp_load
     */
    public function pull(array $args, array $assoc_args): void
    {
        unset($args);
        $id = isset($assoc_args['id']) ? (int) $assoc_args['id'] : 0;
        $limit = isset($assoc_args['limit']) ? (int) $assoc_args['limit'] : 20;
        $dry = !empty($assoc_args['dry-run']);
        $delete = !empty($assoc_args['delete-remote']);
        $on_exist = Wpsss_Offload::sanitize_on_exist(isset($assoc_args['on-exist']) ? (string) $assoc_args['on-exist'] : 'skip');
        $before = isset($assoc_args['before']) ? (int) $assoc_args['before'] : 0;
        if ($delete && empty($assoc_args['yes']) && empty($assoc_args['dry-run'])) {
            WP_CLI::error('删除远端须加 --yes。');
        }
        if ($delete && $on_exist === 'skip') {
            WP_CLI::error('--delete-remote 不能搭配 --on-exist=skip，请用 rename 或 overwrite，并加 --yes。');
        }
        $result = wpsss()->library()->pull_batch($limit, $dry, $id, $delete, $on_exist, $before);
        WP_CLI::log(
            'ok=' . $result['ok']
            . ' fail=' . $result['fail']
            . ' skip=' . $result['skip']
            . ' renamed=' . $result['renamed']
            . ' missing=' . $result['missing']
            . ' exists=' . $result['exists']
            . ' blocked=' . (int) ($result['blocked'] ?? 0)
            . ' cursor=' . (int) ($result['cursor'] ?? 0)
            . ' on-exist=' . $on_exist
        );
        if (!$delete && !$dry) {
            WP_CLI::log('文件已写回本地，前台地址仍指向存储桶。要改回本地地址，请解除标记或使用 --delete-remote。');
        }
        foreach ($result['errors'] as $line) {
            WP_CLI::warning($line);
        }
        if ($result['fail'] > 0) {
            WP_CLI::error('仍有附件未拉回成功。');
        }
        WP_CLI::success($dry ? '试运行结束，未做任何更改。' : '拉回结束。');
    }

    /**
     * 看改写后的附件 URL。
     *
     * ## OPTIONS
     *
     * <id>
     * : 附件 ID。
     *
     * ## EXAMPLES
     *
     *     wp sss url 12
     *
     * @when after_wp_load
     */
    public function url(array $args, array $assoc_args): void
    {
        unset($assoc_args);
        $id = isset($args[0]) ? (int) $args[0] : 0;
        if ($id <= 0) {
            WP_CLI::error('请提供附件 ID。');
        }
        $url = wp_get_attachment_url($id);
        WP_CLI::log('url=' . (is_string($url) ? $url : ''));
        WP_CLI::log('offloaded=' . (Wpsss_Library::is_offloaded($id) ? '1' : '0'));
        $key = (string) get_post_meta($id, Wpsss_Library::META_KEY, true);
        if ($key !== '') {
            WP_CLI::log('key=' . $key);
            $head = wpsss()->active_driver()->head_object(Wpsss_Options::get(), $key);
            if (is_wp_error($head)) {
                WP_CLI::log('head=' . $head->get_error_message());
            } else {
                WP_CLI::log('head=200');
            }
        }
    }

    /**
     * 把已进桶的对象搬到另一只桶或厂商。只搬对象，不改插件配置。
     *
     * 同厂商走服务端复制；跨厂商分段下载到临时文件再上传。搬完要切换，
     * 把插件设置改到新桶后，用 --update-keys 重写附件对象键。
     *
     * ## OPTIONS
     *
     * --to-bucket=<bucket>
     * : 目标桶（必填）。
     * [--to-driver=<id>]
     * : 目标厂商，默认与当前相同。
     * [--to-region=<region>]
     * : 目标区域。
     * [--to-endpoint=<url>]
     * : S3 兼容目标 endpoint。
     * [--to-prefix=<prefix>]
     * : 目标对象前缀，默认不加。
     * [--to-ak=<key>] [--to-sk=<secret>]
     * : 目标密钥，默认沿用当前。
     * [--limit=<n>]
     * : 一次搬多少个附件，默认 50。从新到旧。
     * [--before=<id>]
     * : 只搬编号小于它的附件（接续上一批）。
     * [--dry-run]
     * : 只列计划，不搬。
     * [--update-keys] [--yes]
     * : 搬完后把附件对象键改成目标前缀形态（需要 --yes）。
     *
     * ## EXAMPLES
     *
     *     wp sss copy --to-bucket=bucket-new --dry-run
     *     wp sss copy --to-bucket=bucket-new --limit=200 --before=12300
     *
     * @when after_wp_load
     */
    public function copy(array $args, array $assoc_args): void
    {
        unset($args);
        $to_bucket = (string) ($assoc_args['to-bucket'] ?? '');
        if ($to_bucket === '') {
            WP_CLI::error('请提供 --to-bucket。');
        }
        $opts = Wpsss_Options::get();
        $to = $opts;
        $to['bucket'] = $to_bucket;
        $to['driver'] = (string) ($assoc_args['to-driver'] ?? $opts['driver']);
        foreach (['to-region' => 'region', 'to-endpoint' => 'endpoint', 'to-ak' => 'access_key_id', 'to-sk' => 'access_key_secret', 'to-prefix' => 'object_prefix'] as $arg => $key) {
            if (isset($assoc_args[$arg]) && (string) $assoc_args[$arg] !== '') {
                $to[$key] = (string) $assoc_args[$arg];
            }
        }
        $from_driver = wpsss()->active_driver();
        if (!$from_driver->is_configured($opts)) {
            WP_CLI::error('当前插件尚未配置完成，先 wp sss set。');
        }
        $to_driver = wpsss()->driver($to['driver']);
        if ($to_driver === null) {
            WP_CLI::error('未知目标厂商：' . $to['driver']);
        }
        if (!$to_driver->is_configured($to)) {
            WP_CLI::error('目标桶信息不完整（区域 / 密钥），请补 --to-region / --to-ak / --to-sk。');
        }
        $limit = max(1, (int) ($assoc_args['limit'] ?? 50));
        $before = (int) ($assoc_args['before'] ?? 0);
        $dry = !empty($assoc_args['dry-run']);
        $update_keys = !empty($assoc_args['update-keys']);
        if ($update_keys && empty($assoc_args['yes'])) {
            WP_CLI::error('改写附件对象键前请核对已搬运成功，并加 --yes。');
        }

        $ids = wpsss()->library()->offloaded_ids($limit, $before);
        if ($ids === []) {
            WP_CLI::success('没有可搬的附件。');
            return;
        }
        $offload = wpsss()->offload();
        $ok = 0;
        $fail = 0;
        $errors = [];
        $last_id = 0;
        foreach ($ids as $id) {
            $last_id = (int) $id;
            $keys = $offload->attachment_object_keys((int) $id);
            if ($keys === []) {
                WP_CLI::log(sprintf('#%d 没有对象键，跳过。', (int) $id));
                continue;
            }
            $done = true;
            foreach ($keys as $key) {
                $rel = Wpsss_Offload::local_rel_from_object_key((string) $key, $opts);
                if ($rel === '') {
                    continue;
                }
                $to_key = Wpsss_Options::apply_object_prefix($rel, $to);
                if ($dry) {
                    WP_CLI::log(sprintf('#%d %s -> %s', (int) $id, $key, $to_key));
                    continue;
                }
                $result = Wpsss_Copy::copy_key($from_driver, $opts, (string) $key, $to_driver, $to, $to_key);
                if (is_wp_error($result)) {
                    $done = false;
                    $fail++;
                    $err_msg = Wpsss_Options::sanitize_error_message($result);
                    $errors[] = sprintf('#%d %s: %s', (int) $id, $key, $err_msg);
                    continue 2;
                }
            }
            if ($dry) {
                continue;
            }
            if ($done) {
                $ok++;
                if ($update_keys) {
                    $primary = (string) get_post_meta((int) $id, Wpsss_Library::META_KEY, true);
                    $rel = Wpsss_Offload::local_rel_from_object_key($primary, $opts);
                    if ($rel !== '') {
                        update_post_meta((int) $id, Wpsss_Library::META_KEY, Wpsss_Options::apply_object_prefix($rel, $to));
                    }
                }
            }
        }
        if ($dry) {
            WP_CLI::success('试运行结束，未做任何更改。');
            return;
        }
        foreach (array_slice($errors, 0, 5) as $err) {
            WP_CLI::warning($err);
        }
        WP_CLI::success(sprintf('搬运完成：成功 %d 个附件，失败 %d 个对象。下一批从 --before=%d 继续', $ok, $fail, $last_id));
    }

    /**
     * 把文章里的本地 uploads URL 换成桶域。默认 dry-run。
     *
     * ## OPTIONS
     *
     * [--apply]
     * : 真写库。不加就只预览。
     * [--from=<url>]
     * : 被替换的前缀。默认本站 uploads。
     * [--to=<url>]
     * : 换成这个。默认当前对外地址。
     *
     * ## EXAMPLES
     *
     *     wp sss rewrite
     *     wp sss rewrite --apply
     *
     * @when after_wp_load
     */
    public function rewrite(array $args, array $assoc_args): void
    {
        unset($args);
        $apply = !empty($assoc_args['apply']);
        $from = isset($assoc_args['from']) ? (string) $assoc_args['from'] : '';
        $to = isset($assoc_args['to']) ? (string) $assoc_args['to'] : '';
        $result = wpsss()->library()->rewrite_posts($apply, $from, $to);
        WP_CLI::log('scanned=' . $result['scanned'] . ' changed=' . $result['changed']);
        WP_CLI::log('meta_scanned=' . $result['meta_scanned'] . ' meta_changed=' . $result['meta_changed']);
        if ($result['samples'] !== []) {
            WP_CLI::log('ids=' . implode(',', $result['samples']));
        }
        WP_CLI::success($apply ? '已改写。' : '预览结束。要写库加 --apply。');
    }
}
