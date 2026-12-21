<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_Offload_Pull
{
    /**
     * @return true|WP_Error
     */
    public function put_local_file(string $absolute_path, string $mime)
    {
        $key = $this->object_key($absolute_path);
        if ($key === '') {
            return new WP_Error('wpsss_bad_key', '文件不在 uploads 目录内，已跳过；请检查附件是否完整。');
        }
        $opts = Wpsss_Options::get();
        if (self::key_is_excluded_dir(Wpsss_Offload::local_rel_from_object_key($key, $opts), $opts)) {
            return new WP_Error('wpsss_woo_exclude', '付费下载目录按设置不进桶。');
        }
        if (!self::should_put_path($absolute_path, $opts)) {
            $code = self::is_denied_path($absolute_path) ? 'wpsss_denied' : 'wpsss_skip_type';
            return new WP_Error($code, '此类文件不进桶。');
        }
        if (($opts['skip_exist'] ?? '0') === '1') {
            $head = $this->plugin->active_driver()->head_object($opts, $key);
            if (!is_wp_error($head)) {
                return true;
            }
        }
        if ($mime === '') {
            $mime = (string) (wp_check_filetype($absolute_path)['type'] ?? 'application/octet-stream');
        }

        $acl = self::key_is_private_dir(Wpsss_Offload::local_rel_from_object_key($key, $opts), $opts) ? 'private' : 'public-read';
        $result = $this->plugin->active_driver()->put_object(
            $opts,
            $key,
            $absolute_path,
            $mime,
            $acl
        );
        if (is_wp_error($result)) {
            error_log('WPSSS put failed: ' . $result->get_error_message());
            return $result;
        }

        if (Wpsss_Options::get()['keep_local'] !== '1' && file_exists($absolute_path)) {
            @unlink($absolute_path);
        }
        return true;
    }

    /**
     * @param array<string, string> $opts
     */
    public static function local_rel_from_object_key(string $key, array $opts = []): string
    {
        $key = ltrim(str_replace('\\', '/', $key), '/');
        $prefix = class_exists('Wpsss_Options') && method_exists('Wpsss_Options', 'effective_object_prefix')
            ? Wpsss_Options::effective_object_prefix($opts)
            : trim((string) ($opts['object_prefix'] ?? ''), '/');
        if ($prefix !== '' && strpos($key, $prefix . '/') === 0) {
            return substr($key, strlen($prefix) + 1);
        }
        return $key;
    }

    public static function sanitize_on_exist(string $mode): string
    {
        return in_array($mode, ['skip', 'rename', 'overwrite'], true) ? $mode : 'skip';
    }

    /**
     * 付费下载目录策略：exclude=不进桶（默认）；private=私有进桶、下载走签名；off=照常。
     */
    public static function key_is_excluded_dir(string $rel, array $opts = []): bool
    {
        if ((string) ($opts['woo_policy'] ?? 'exclude') !== 'exclude') {
            return false;
        }
        return self::rel_in_private_dirs($rel);
    }

    public static function key_is_private_dir(string $rel, array $opts = []): bool
    {
        if ((string) ($opts['woo_policy'] ?? 'exclude') !== 'private') {
            return false;
        }
        return self::rel_in_private_dirs($rel);
    }

    private static function rel_in_private_dirs(string $rel): bool
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');
        foreach (self::PRIVATE_DIRS as $dir) {
            if ($rel === $dir || strpos($rel, $dir . '/') === 0) {
                return true;
            }
        }
        return false;
    }

    public static function key_fits_current_prefix(string $key, array $opts = []): bool
    {
        $prefix = class_exists('Wpsss_Options') && method_exists('Wpsss_Options', 'effective_object_prefix')
            ? Wpsss_Options::effective_object_prefix($opts)
            : trim((string) ($opts['object_prefix'] ?? ''), '/');
        $key = ltrim(str_replace('\\', '/', $key), '/');
        if ($key === '' || $prefix === '') {
            return true;
        }
        return $key === $prefix || strpos($key, $prefix . '/') === 0;
    }

    /**
     * @param array<int, array{0: string, 1: string}> $moved sidecar => dest
     */
    public static function restore_sidecars(array $moved): void
    {
        foreach (array_reverse($moved) as $pair) {
            $side = (string) ($pair[0] ?? '');
            $dest = (string) ($pair[1] ?? '');
            if ($side === '' || $dest === '' || !is_file($side) || is_file($dest)) {
                continue;
            }
            @rename($side, $dest);
        }
    }

    public static function sidecar_path(string $dest, string $stamp = ''): string
    {
        $info = pathinfo($dest);
        $dir = (string) ($info['dirname'] ?? '.');
        $name = (string) ($info['filename'] ?? 'file');
        $ext = isset($info['extension']) && $info['extension'] !== '' ? '.' . $info['extension'] : '';
        $stamp = $stamp !== '' ? $stamp : gmdate('Ymd-His');
        $base = $dir . '/' . $name . '-local-' . $stamp . $ext;
        $n = 2;
        while (file_exists($base)) {
            $base = $dir . '/' . $name . '-local-' . $stamp . '-' . $n . $ext;
            $n++;
        }
        return $base;
    }

    public static function same_bytes(string $dest, string $body): bool
    {
        if (!is_file($dest)) {
            return false;
        }
        $size = filesize($dest);
        if ($size === false || $size !== strlen($body)) {
            return false;
        }
        return hash_file('sha256', $dest) === hash('sha256', $body);
    }

    private static function same_file_hash(string $a, string $b): bool
    {
        if (!is_file($a) || !is_file($b)) {
            return false;
        }
        $size_a = filesize($a);
        $size_b = filesize($b);
        if ($size_a === false || $size_b === false || $size_a !== $size_b) {
            return false;
        }
        return hash_file('sha256', $a) === hash_file('sha256', $b);
    }

    /**
     * @return array{keys: int, missing: int, exists: int, would_write: int, would_skip: int, would_rename: int, would_block: int}
     */
    public function plan_pull(int $post_id, string $on_exist = 'skip'): array
    {
        $on_exist = self::sanitize_on_exist($on_exist);
        $opts = Wpsss_Options::get();
        $keys = $this->attachment_keys($post_id);
        $basedir = (string) $this->uploads()['basedir'];
        $missing = 0;
        $exists = 0;
        $write = 0;
        $skip = 0;
        $rename = 0;
        $block = 0;
        foreach ($keys as $key) {
            if (!self::key_fits_current_prefix((string) $key, $opts)) {
                $block++;
                continue;
            }
            $rel = self::local_rel_from_object_key((string) $key, $opts);
            if ($rel === '' || strpos($rel, '..') !== false) {
                // 和执行路径对齐：坏键计入「前缀不符」类拦截，预览不再少报。
                $block++;
                continue;
            }
            $dest = $basedir . '/' . $rel;
            if (!is_file($dest)) {
                $missing++;
                $write++;
                continue;
            }
            $exists++;
            if ($on_exist === 'skip') {
                $skip++;
                continue;
            }
            $write++;
            if ($on_exist === 'rename') {
                $rename++;
            }
        }
        return [
            'keys' => count($keys),
            'missing' => $missing,
            'exists' => $exists,
            'would_write' => $write,
            'would_skip' => $skip,
            'would_rename' => $rename,
            'would_block' => $block,
        ];
    }

    /**
     * @return true|WP_Error
     */
    public function pull_attachment(int $post_id, bool $delete_remote = false, string $on_exist = 'skip')
    {
        $on_exist = self::sanitize_on_exist($on_exist);
        if ($delete_remote && $on_exist === 'skip') {
            return new WP_Error('wpsss_pull_delete_mode', '删除桶内对象时不能选「只补缺失」，请改用「覆盖」或「旧文件改名保留」，并先核对本地。');
        }
        $opts = Wpsss_Options::get();
        $driver = $this->plugin->active_driver();
        if (!$driver->is_configured($opts)) {
            return new WP_Error('wpsss_not_configured', '先保存桶和密钥。');
        }
        $keys = $this->attachment_keys($post_id);
        if ($keys === []) {
            return new WP_Error('wpsss_no_key', '没有对象键，无法拉回。');
        }
        $uploads = $this->uploads();
        $basedir = (string) $uploads['basedir'];
        $moved = [];
        foreach ($keys as $key) {
            if (!self::key_fits_current_prefix((string) $key, $opts)) {
                self::restore_sidecars($moved);
                return new WP_Error('wpsss_prefix', '对象键对不上当前前缀，已停止，避免写到错误目录。');
            }
            $rel = self::local_rel_from_object_key((string) $key, $opts);
            if ($rel === '' || strpos($rel, '..') !== false) {
                self::restore_sidecars($moved);
                return new WP_Error('wpsss_bad_key', '对象键不安全。');
            }
            $dest = $basedir . '/' . $rel;
            if (!wp_mkdir_p(dirname($dest))) {
                self::restore_sidecars($moved);
                return new WP_Error('wpsss_mkdir', '无法创建本地目录，请检查磁盘权限。');
            }
            $exists = is_file($dest);
            if ($exists && $on_exist === 'skip') {
                continue;
            }
            if (method_exists($driver, 'get_object_range')) {
                // 大文件路径：分段下载到临时文件，比对后再落到最终位置。
                $tmp = $dest . '.wpsss-pulling';
                $download = Wpsss_Stream::download(static function (int $start, int $end) use ($driver, $opts, $key) {
                    return $driver->get_object_range($opts, (string) $key, $start, $end);
                }, $tmp);
                if (is_wp_error($download)) {
                    @unlink($tmp);
                    self::restore_sidecars($moved);
                    return $download;
                }
                if ($exists && self::same_file_hash($dest, $tmp)) {
                    @unlink($tmp);
                    continue;
                }
                if ($exists && $on_exist === 'rename') {
                    $side = self::sidecar_path($dest);
                    if (!@rename($dest, $side)) {
                        @unlink($tmp);
                        self::restore_sidecars($moved);
                        return new WP_Error('wpsss_rename', '无法挪开本地文件：' . basename($dest));
                    }
                    $moved[] = [$side, $dest];
                }
                if (!@rename($tmp, $dest)) {
                    @unlink($tmp);
                    self::restore_sidecars($moved);
                    return new WP_Error('wpsss_write', '写本地失败：' . $rel);
                }
                continue;
            }
            $body = $driver->get_object($opts, (string) $key);
            if (is_wp_error($body)) {
                self::restore_sidecars($moved);
                return $body;
            }
            if (!is_string($body)) {
                self::restore_sidecars($moved);
                return new WP_Error('wpsss_get', '读远端失败：' . $rel);
            }
            if ($exists && self::same_bytes($dest, $body)) {
                continue;
            }
            if ($exists && $on_exist === 'rename') {
                $side = self::sidecar_path($dest);
                if (!@rename($dest, $side)) {
                    self::restore_sidecars($moved);
                    return new WP_Error('wpsss_rename', '挪不开本地文件：' . basename($dest));
                }
                $moved[] = [$side, $dest];
            }
            if (file_put_contents($dest, $body) === false) {
                self::restore_sidecars($moved);
                return new WP_Error('wpsss_write', '写本地失败：' . $rel);
            }
        }
        if ($delete_remote) {
            $del = $driver->delete_objects($opts, $keys);
            if (is_wp_error($del)) {
                return $del;
            }
            delete_post_meta($post_id, Wpsss_Library::META_OFFLOADED);
            delete_post_meta($post_id, Wpsss_Library::META_KEY);
        }
        delete_post_meta($post_id, Wpsss_Library::META_ERROR);
        Wpsss_History::add_pull($post_id, $delete_remote);
        return true;
    }

    public static function key_from_uploads(string $absolute_path, string $basedir): string
    {
        $basedir = str_replace('\\', '/', $basedir);
        $basedir = rtrim($basedir, '/') . '/';
        $path = str_replace('\\', '/', $absolute_path);
        if ($basedir === '/' || strpos($path, $basedir) !== 0) {
            return '';
        }
        return ltrim(substr($path, strlen($basedir)), '/');
    }

    /**
     * @param array<string, mixed> $meta
     * @return string[]
     */
    public static function keys_from_metadata(array $meta): array
    {
        if (empty($meta['file'])) {
            return [];
        }

        $dir = dirname((string) $meta['file']);
        $prefix = $dir === '.' ? '' : $dir . '/';
        $keys = [(string) $meta['file']];
        if (!empty($meta['original_image'])) {
            $keys[] = $prefix . $meta['original_image'];
        }
        if (!empty($meta['sizes']) && is_array($meta['sizes'])) {
            foreach ($meta['sizes'] as $size) {
                if (!empty($size['file'])) {
                    $keys[] = $prefix . $size['file'];
                }
            }
        }
        if (!empty($meta['backup_sizes']) && is_array($meta['backup_sizes'])) {
            foreach ($meta['backup_sizes'] as $size) {
                if (!empty($size['file'])) {
                    $keys[] = $prefix . $size['file'];
                }
            }
        }
        return array_values(array_unique($keys));
    }

    private function object_key(string $absolute_path): string
    {
        $uploads = $this->uploads();
        $key = self::key_from_uploads($absolute_path, (string) $uploads['basedir']);
        if ($key === '') {
            return '';
        }
        return Wpsss_Options::apply_object_prefix($key);
    }

    /**
     * @return string[]
     */
    /**
     * CLI 与搬运工具用：一个附件名下的全部对象键（主文件 + 原图 + 各尺寸 + 备份）。
     *
     * @return string[]
     */
    public function attachment_object_keys(int $post_id): array
    {
        return $this->attachment_keys($post_id);
    }

    private function attachment_keys(int $post_id): array
    {
        $meta = wp_get_attachment_metadata($post_id);
        if (!is_array($meta) || empty($meta['file'])) {
            $file = get_attached_file($post_id);
            $key = $file ? $this->object_key($file) : '';
            return $key !== '' ? [$key] : [];
        }

        $keys = self::keys_from_metadata($meta);
        $dir = dirname((string) $meta['file']);
        $prefix = $dir === '.' ? '' : $dir . '/';
        $backups = get_post_meta($post_id, '_wp_attachment_backup_sizes', true);
        if (is_array($backups)) {
            foreach ($backups as $size) {
                if (!empty($size['file'])) {
                    $keys[] = $prefix . $size['file'];
                }
            }
        }
        $stored = (string) get_post_meta($post_id, Wpsss_Library::META_KEY, true);
        if ($stored !== '') {
            $keys[] = $stored;
        }
        $opts = Wpsss_Options::get();
        $keys = array_map(static function ($key) use ($opts) {
            return Wpsss_Options::apply_object_prefix((string) $key, $opts);
        }, $keys);
        return array_values(array_unique($keys));
    }

    /** @return array<string, mixed> */
    private function uploads(): array
    {
        if (class_exists('Wpsss_Site') && method_exists('Wpsss_Site', 'uploads')) {
            return Wpsss_Site::uploads();
        }
        return function_exists('wp_upload_dir') ? wp_upload_dir() : ['basedir' => '', 'baseurl' => ''];
    }

    private function attachment_primary_key(int $post_id): string
    {
        $stored = (string) get_post_meta($post_id, Wpsss_Library::META_KEY, true);
        if ($stored !== '') {
            return $stored;
        }
        $meta = wp_get_attachment_metadata($post_id);
        if (is_array($meta) && !empty($meta['file'])) {
            return Wpsss_Options::apply_object_prefix((string) $meta['file']);
        }
        $file = get_attached_file($post_id);
        return $file ? $this->object_key($file) : '';
    }
}
