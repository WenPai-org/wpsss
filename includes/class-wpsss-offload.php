<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/offload/trait-wpsss-offload-upload.php';
require_once __DIR__ . '/offload/trait-wpsss-offload-rewrite.php';
require_once __DIR__ . '/offload/trait-wpsss-offload-pull.php';

class Wpsss_Offload
{
    use Wpsss_Offload_Upload;
    use Wpsss_Offload_Rewrite;
    use Wpsss_Offload_Pull;

    /** @var string[] 付费下载等只应留在服务器或私有的目录（相对 uploads） */
    public const PRIVATE_DIRS = ['woocommerce_uploads'];

    /** @var Wpsss_Plugin */
    private $plugin;

    /**
     * 本请求内已经进过桶的文件（wp_handle_upload 先于附件创建）。
     * 后续 add_attachment / metadata 钩子据此跳过重复 PUT，keep_local=0 删了本地也能靠它认账。
     *
     * @var array<string, string>
     */
    private static $just_put = [];

    /** @var array<string, bool> 相对路径 => 是否进桶（每请求缓存，避免重复查库） */
    private $offloaded_rel_cache = [];

    public function __construct(Wpsss_Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    public function register(): void
    {
        add_filter('sanitize_file_name', [$this, 'rename_file'], 10, 1);
        add_filter('wp_handle_upload', [$this, 'on_handle_upload'], 50);
        add_filter('wp_generate_attachment_metadata', [$this, 'on_generate_metadata'], 100, 2);
        add_filter('wp_update_attachment_metadata', [$this, 'on_generate_metadata'], 100, 2);
        add_filter('wp_save_image_editor_file', [$this, 'on_save_image_editor'], 101);
        add_action('delete_attachment', [$this, 'on_delete_attachment']);
        // 媒体域不在 WP 重定向主机白名单时，wp_safe_redirect 会回退到 /wp-admin/
        // （SEO 插件的附件页 301→文件直链因此被弹进后台）。媒体域必须放行。
        add_filter('allowed_redirect_hosts', [$this, 'allow_media_host']);
        add_filter('wp_get_attachment_url', [$this, 'rewrite_url'], 30, 2);
        add_filter('wp_get_attachment_thumb_url', [$this, 'rewrite_url'], 30, 2);
        add_filter('wp_get_original_image_url', [$this, 'rewrite_url'], 30, 2);
        add_filter('image_get_intermediate_size', [$this, 'rewrite_intermediate'], 10, 3);
        add_filter('image_downsize', [$this, 'rewrite_image_downsize'], 10, 3);
        add_filter('wp_get_attachment_image_src', [$this, 'rewrite_image_src'], 30, 4);
        add_filter('wp_calculate_image_srcset', [$this, 'rewrite_srcset'], 10, 5);
        add_filter('the_content', [$this, 'rewrite_content'], 100);
        add_filter('the_excerpt', [$this, 'rewrite_content'], 100);
        add_filter('post_thumbnail_html', [$this, 'rewrite_content'], 100);
        add_filter('widget_text', [$this, 'rewrite_content'], 100);
        add_filter('widget_block_content', [$this, 'rewrite_content'], 100);
        add_filter('term_description', [$this, 'rewrite_content'], 100);
        add_filter('the_content_feed', [$this, 'rewrite_content'], 100);
        add_filter('the_excerpt_rss', [$this, 'rewrite_content'], 100);
        // WP 给音视频短网址追加 ?_=时间戳 缓存戳；签名 URL 的 query 一变就 403，这里剥掉。
        add_filter('wp_audio_shortcode', [$this, 'strip_media_cache_buster'], 100);
        add_filter('wp_video_shortcode', [$this, 'strip_media_cache_buster'], 100);
        // keep_local=0 时本地文件不在：编辑/再生成等场景退回桶地址（AS3CF 同款语义）。
        add_filter('get_attached_file', [$this, 'filter_attached_file'], 10, 2);
        add_filter('wp_get_original_image_path', [$this, 'filter_attached_file'], 10, 2);
        // 本地删净后核心按目录查重失效：同名新文件问一次桶，避免静默覆盖桶内对象。
        add_filter('wp_unique_filename', [$this, 'unique_filename_in_bucket'], 20, 2);
        // FSE 区块模板与 Customizer 背景/头图里的硬编码地址，也走按附件改写。
        add_filter('render_block', [$this, 'rewrite_content'], 100);
        add_filter('theme_mod_background_image', [$this, 'rewrite_content'], 100);
        add_filter('theme_mod_header_image', [$this, 'rewrite_content'], 100);
        add_filter('comment_text', [$this, 'rewrite_content'], 100);
        add_filter('rest_prepare_attachment', [$this, 'rewrite_rest_attachment'], 20, 3);
    }

    /**
     * @return string[]
     */
    public static function denied_extensions(): array
    {
        return ['php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'phps', 'htaccess', 'asp', 'aspx', 'jsp', 'cgi'];
    }

    /**
     * @param array<string, string> $opts
     */
    public static function should_put_path(string $path, array $opts = []): bool
    {
        $base = strtolower(basename($path));
        if ($base === '.htaccess' || $base === 'htaccess') {
            return false;
        }
        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === '') {
            return true;
        }
        if (in_array($ext, self::denied_extensions(), true)) {
            return false;
        }
        $skip = [];
        if (class_exists('Wpsss_Options') && method_exists('Wpsss_Options', 'sanitize_exclude_ext')) {
            $skip = explode(',', Wpsss_Options::sanitize_exclude_ext((string) ($opts['exclude_ext'] ?? '')));
            $skip = array_values(array_filter($skip, static function ($item) {
                return $item !== '';
            }));
        }
        return !in_array($ext, $skip, true);
    }

    /**
     * @param array<string, string> $opts
     */
    public static function is_denied_path(string $path): bool
    {
        $base = strtolower(basename($path));
        if ($base === '.htaccess' || $base === 'htaccess') {
            return true;
        }
        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        return $ext !== '' && in_array($ext, self::denied_extensions(), true);
    }

    public function rename_file(string $filename): string
    {
        $opts = Wpsss_Options::get();
        $mode = $opts['auto_rename'] ?? 'off';
        if ($mode === 'off' || $filename === '') {
            return $filename;
        }
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        $suffix = $ext !== '' ? '.' . $ext : '';
        if ($mode === 'md5') {
            return md5($filename . microtime(true)) . $suffix;
        }
        return gmdate('YmdHis', time()) . wp_rand(100, 999) . $suffix;
    }
}
