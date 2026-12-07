<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/library/trait-wpsss-library-queries.php';
require_once __DIR__ . '/library/trait-wpsss-library-batch.php';
require_once __DIR__ . '/library/trait-wpsss-library-rewrite.php';

/**
 * 已有附件补传、统计、文章和字段里的本地上传 URL。
 */
final class Wpsss_Library
{
    use Wpsss_Library_Queries;
    use Wpsss_Library_Batch;
    use Wpsss_Library_Rewrite;

    public const META_OFFLOADED = '_wpsss_offloaded';
    public const META_KEY = '_wpsss_key';
    public const META_ERROR = '_wpsss_error';
    public const META_LOCAL_ONLY = '_wpsss_local_only';
    public const META_MAIN_ONLY = '_wpsss_main_only';
    public const META_THUMBS_PENDING = '_wpsss_thumbs_pending';
    public const META_FAIL_COUNT = '_wpsss_fail_count';
    public const FAIL_BACKOFF_THRESHOLD = 3;
    public const CRON_HOOK = 'wpsss_offload_cron_event';
    public const CRON_SLUG = 'wpsss_minute';
    public const CURSOR_KEY = 'wpsss_offload_cursor';
    public const RUN_LOCK_KEY = 'wpsss_offload_runlock';

    /** @var Wpsss_Plugin */
    private $plugin;

    /** @var Wpsss_Offload */
    private $offload;

    public function __construct(Wpsss_Plugin $plugin, Wpsss_Offload $offload)
    {
        $this->plugin = $plugin;
        $this->offload = $offload;
    }

    public function register(): void
    {
        add_action('add_attachment', [$this, 'on_add_attachment']);
        (new Wpsss_Media($this->plugin, $this->offload))->register();
    }

    public function on_add_attachment(int $post_id): void
    {
        $opts = Wpsss_Options::get();
        if (isset($opts['auto_offload']) && (string) $opts['auto_offload'] === '0') {
            return;
        }
        if (self::is_offloaded($post_id)) {
            return;
        }
        $mime = (string) get_post_mime_type($post_id);
        if (strpos($mime, 'image/') === 0) {
            return;
        }
        $this->offload->offload_attachment($post_id);
    }

    public static function is_offloaded(int $post_id): bool
    {
        return get_post_meta($post_id, self::META_OFFLOADED, true) === '1';
    }

    /**
     * 主文件标记：只有主文件（含原图）在桶，尺寸文件没传（thumbs 关闭 / PDF 预览）。
     * 此时尺寸 URL 保持本地，只有主文件地址改写，避免前台尺寸 404。
     */
    public static function is_main_only(int $post_id): bool
    {
        return get_post_meta($post_id, self::META_MAIN_ONLY, true) === '1';
    }

    public static function set_main_only(int $post_id, bool $on): void
    {
        if ($on) {
            update_post_meta($post_id, self::META_MAIN_ONLY, '1');
        } else {
            delete_post_meta($post_id, self::META_MAIN_ONLY);
        }
    }

    public static function fail_count(int $post_id): int
    {
        return (int) get_post_meta($post_id, self::META_FAIL_COUNT, true);
    }

    public static function last_error(int $post_id): string
    {
        return (string) get_post_meta($post_id, self::META_ERROR, true);
    }
}
