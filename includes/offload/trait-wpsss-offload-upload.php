<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_Offload_Upload
{
    /** @var bool */
    private $manual_offload_active = false;

    private static function is_auto_offload_enabled(): bool
    {
        $opts = Wpsss_Options::get();
        return !isset($opts['auto_offload']) || (string) $opts['auto_offload'] !== '0';
    }

    /**
     * @param array<string, string> $upload
     * @return array<string, string>
     */
    public function on_handle_upload(array $upload): array
    {
        if (!self::is_auto_offload_enabled() || !$this->should_offload() || empty($upload['file'])) {
            return $upload;
        }
        if (!$this->is_under_uploads((string) $upload['file'])) {
            return $upload;
        }

        $mime = isset($upload['type']) ? (string) $upload['type'] : '';
        if ($this->is_image_mime($mime)) {
            return $upload;
        }

        $path = wp_normalize_path((string) $upload['file']);
        $put = $this->put_local_file($path, $mime);
        if (!is_wp_error($put)) {
            self::$just_put[$path] = $this->object_key($path);
        }
        return $upload;
    }

    /**
     * @param array<string, mixed>|mixed $metadata
     * @return array<string, mixed>|mixed
     */
    public function on_generate_metadata($metadata, $attachment_id = 0)
    {
        if (!is_array($metadata) || empty($metadata['file']) || !$this->should_offload()) {
            return $metadata;
        }
        if (!$this->manual_offload_active && !self::is_auto_offload_enabled()) {
            return $metadata;
        }

        $uploads = $this->uploads();
        $basedir = (string) $uploads['basedir'];
        $primary = $basedir . '/' . ltrim((string) $metadata['file'], '/');
        // 主文件可能已被 wp_handle_upload 传过（非图片先于附件创建进桶），不重复 PUT。
        $primary_done = isset(self::$just_put[wp_normalize_path($primary)]);
        $filesize = file_exists($primary) ? (string) filesize($primary) : '';
        $ok = $primary_done ? true : $this->put_local_file($primary, (string) (wp_check_filetype($primary)['type'] ?? ''));

        $dir = dirname((string) $metadata['file']);
        $dir_abs = $dir !== '.' ? $basedir . '/' . $dir . '/' : $basedir . '/';

        $opts = Wpsss_Options::get();
        $aid = (int) $attachment_id;
        $sizes = ($opts['upload_thumbs'] === '1' && !empty($metadata['sizes']) && is_array($metadata['sizes']))
            ? $metadata['sizes']
            : [];
        // 尺寸文件已在补传队列里 → 本次是队列来补传，同步传完并摘标记。
        $thumbs_pending = $aid > 0 && get_post_meta($aid, Wpsss_Library::META_THUMBS_PENDING, true) === '1';
        // 上传请求里只同步传主文件（地址改写依赖它）；原图和尺寸交给后台队列，
        // 否则 N 个尺寸 = N 次串行 OSS PUT（每次 ~300ms 握手）全堵在上传请求里。
        // 仅 keep_local=1 可延后：尺寸留在本地，主文件标记期间尺寸地址不改写，前台不 404。
        $defer_sizes = !$thumbs_pending
            && $sizes !== []
            && ($opts['keep_local'] ?? '1') === '1'
            && $aid > 0
            && !is_wp_error($ok);

        $sizes_failed = false;
        if (!$defer_sizes) {
            if (!empty($metadata['original_image'])) {
                $r = $this->put_local_file($dir_abs . $metadata['original_image'], '');
                if (is_wp_error($r)) {
                    $sizes_failed = true;
                }
            }
            foreach ($sizes as $size) {
                if (empty($size['file'])) {
                    continue;
                }
                $r = $this->put_local_file($dir_abs . $size['file'], (string) ($size['mime-type'] ?? ''));
                if (is_wp_error($r)) {
                    $sizes_failed = true;
                }
            }
        }

        if ($aid > 0) {
            if (!is_wp_error($ok)) {
                if ($filesize !== '') {
                    update_post_meta($aid, '_wpsss_filesize', $filesize);
                }
                $this->mark_offloaded($aid, $this->object_key($primary));
                if ($defer_sizes) {
                    update_post_meta($aid, Wpsss_Library::META_THUMBS_PENDING, '1');
                    Wpsss_Library::set_main_only($aid, true);
                    Wpsss_Library::arm_offload_cron();
                } elseif ($thumbs_pending) {
                    if ($sizes_failed) {
                        // 有尺寸没进桶：标记留着，尺寸地址保持本地，下轮队列重试。
                        Wpsss_Library::set_main_only($aid, true);
                    } else {
                        // 队列补传完成：摘掉两个标记，尺寸地址随下次渲染改写到桶域。
                        delete_post_meta($aid, Wpsss_Library::META_THUMBS_PENDING);
                        Wpsss_Library::set_main_only($aid, $sizes === []);
                    }
                } else {
                    // 尺寸文件没进桶（thumbs 关闭或本来就没有）就打主文件标记，尺寸 URL 不改写。
                    Wpsss_Library::set_main_only($aid, $sizes === []);
                }
            } elseif ($ok->get_error_code() !== 'wpsss_skip_type' && $ok->get_error_code() !== 'wpsss_woo_exclude') {
                $this->mark_failed($aid, Wpsss_Options::sanitize_error_message($ok, __('上传至存储桶失败，请检查权限与网络后重试。', 'wpsss')));
            }
        }

        return $metadata;
    }

    /**
     * @return true|WP_Error
     */
    public function offload_attachment(int $post_id)
    {
        if (!$this->should_offload()) {
            return new WP_Error('wpsss_not_ready', '先保存桶和密钥。');
        }
        $file = get_attached_file($post_id);
        if (!$file || !file_exists($file)) {
            // 本地已不在：可能是 wp_handle_upload 传完即删（keep_local=0），或进程死在半路。
            // 先问一次桶，桶里有就补上标记；两边都没有才记失败，不再无声卡在待传里。
            if ($file) {
                $key = $this->object_key($file);
                $head = $this->plugin->active_driver()->head_object(Wpsss_Options::get(), $key);
                if (!is_wp_error($head)) {
                    $this->mark_offloaded($post_id, $key);
                    Wpsss_Library::set_main_only($post_id, true);
                    return true;
                }
            }
            $this->mark_failed($post_id, '本地文件不在，桶里也没有，无法进桶。');
            return new WP_Error('wpsss_missing_local', '本地文件不在，无法进桶。');
        }
        $meta = wp_get_attachment_metadata($post_id);
        if (is_array($meta) && !empty($meta['file'])) {
            // 队列重试轮才把「pending 仍在」当失败记退避；全新上传 defer 设标记是正常路径。
            $was_pending = get_post_meta($post_id, Wpsss_Library::META_THUMBS_PENDING, true) === '1';
            $this->manual_offload_active = true;
            try {
                $this->on_generate_metadata($meta, $post_id);
            } finally {
                $this->manual_offload_active = false;
            }
            if ($was_pending && get_post_meta($post_id, Wpsss_Library::META_THUMBS_PENDING, true) === '1') {
                return new WP_Error('wpsss_thumbs_failed', '尺寸文件进桶失败，稍后自动重试。');
            }
            if (!Wpsss_Library::is_offloaded($post_id)) {
                $this->mark_offloaded($post_id, $this->object_key($file));
            }
            return true;
        }
        // wp_handle_upload 已经传过同一个文件（含第三方直传），不再重复 PUT。
        $normalized = wp_normalize_path($file);
        if (!isset(self::$just_put[$normalized])) {
            $put = $this->put_local_file($file, (string) (get_post_mime_type($post_id) ?: ''));
            if (is_wp_error($put)) {
                if ($put->get_error_code() === 'wpsss_skip_type') {
                    return true;
                }
                if ($put->get_error_code() === 'wpsss_woo_exclude') {
                    update_post_meta($post_id, Wpsss_Library::META_LOCAL_ONLY, '1');
                    return true;
                }
                $this->mark_failed($post_id, Wpsss_Options::sanitize_error_message($put, __('上传至存储桶失败，请检查权限与网络后重试。', 'wpsss')));
                return $put;
            }
        }
        $this->mark_offloaded($post_id, $this->object_key($file));
        Wpsss_Library::set_main_only($post_id, true);
        return true;
    }

    public function mark_offloaded(int $post_id, string $key = ''): void
    {
        update_post_meta($post_id, Wpsss_Library::META_OFFLOADED, '1');
        delete_post_meta($post_id, Wpsss_Library::META_ERROR);
        delete_post_meta($post_id, Wpsss_Library::META_FAIL_COUNT);
        if ($key !== '') {
            update_post_meta($post_id, Wpsss_Library::META_KEY, $key);
        }
        $file = get_attached_file($post_id);
        if ($file && file_exists($file)) {
            update_post_meta($post_id, '_wpsss_filesize', (string) filesize($file));
        }
        Wpsss_History::add_offload($post_id, $key);
    }

    public function mark_failed(int $post_id, string $message): void
    {
        update_post_meta($post_id, Wpsss_Library::META_ERROR, $message);
        update_post_meta($post_id, Wpsss_Library::META_FAIL_COUNT, (string) (Wpsss_Library::fail_count($post_id) + 1));
        Wpsss_History::add_fail($post_id, $message);
    }

    public static function rewrite_urls_in_text(string $text, string $from_base, string $to_base): string
    {
        return Wpsss_Url::rewrite_text($text, $from_base, $to_base, '');
    }

    /**
     * @param mixed $override
     * @return mixed
     */
    public function on_save_image_editor($override)
    {
        // boot() 已用优先级 100 挂了 wp_update_attachment_metadata；
        // 这里再挂一条（默认优先级 10）会导致图像编辑保存时整套尺寸双倍上传。
        return $override;
    }

    public function on_delete_attachment(int $post_id): void
    {
        $delete = function () use ($post_id): void {
            if (!$this->should_offload()) {
                return;
            }

            $keys = $this->attachment_keys($post_id);
            if ($keys === []) {
                return;
            }

            $this->plugin->active_driver()->delete_objects(Wpsss_Options::get(), $keys);
            Wpsss_History::add_delete_attachment($post_id, count($keys));
        };

        if (class_exists('Wpsss_Site') && method_exists('Wpsss_Site', 'with_attachment_blog')) {
            Wpsss_Site::with_attachment_blog($post_id, $delete);
            return;
        }

        $delete();
    }
}
