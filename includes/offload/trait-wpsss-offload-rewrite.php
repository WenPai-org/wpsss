<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_Offload_Rewrite
{
    /**
     * @param mixed $data
     * @param mixed $post_id
     * @param mixed $size
     * @return mixed
     */
    public function rewrite_intermediate($data, $post_id, $size)
    {
        unset($size);
        if (!is_array($data)) {
            return $data;
        }
        if (!Wpsss_Library::is_offloaded((int) $post_id) || Wpsss_Options::public_base() === '') {
            return $data;
        }
        // 中间尺寸必是尺寸文件：主文件标记下不改写，交给本地。
        if (Wpsss_Library::is_main_only((int) $post_id)) {
            return $data;
        }
        if (isset($data['url'])) {
            $data['url'] = $this->rewrite_url((string) $data['url'], (int) $post_id);
        }
        return $data;
    }

    /**
     * WP image_downsize 用 wp_basename(全图 URL) 换尺寸文件名。
     * 签名读的 query 会进 basename，整段被换成 150x150 后签名丢失，私有桶 403。
     *
     * @param mixed $out
     * @param mixed $id
     * @param mixed $size
     * @return mixed
     */
    public function rewrite_image_downsize($out, $id, $size)
    {
        if ($out !== false) {
            return $out;
        }
        if (!Wpsss_Library::is_offloaded((int) $id) || Wpsss_Options::public_base() === '') {
            return false;
        }
        if (Wpsss_Library::is_main_only((int) $id) && $size !== 'full') {
            return false;
        }
        if (!function_exists('image_get_intermediate_size')) {
            return false;
        }
        $intermediate = image_get_intermediate_size((int) $id, $size);
        if (!is_array($intermediate) || empty($intermediate['url'])) {
            return false;
        }
        return [
            (string) $intermediate['url'],
            isset($intermediate['width']) ? (int) $intermediate['width'] : 0,
            isset($intermediate['height']) ? (int) $intermediate['height'] : 0,
            true,
        ];
    }

    /**
     * 媒体库列表 / wp_get_attachment_image 走这里。核心 mime 图标不改写。
     *
     * @param mixed $image
     * @param mixed $attachment_id
     * @param mixed $size
     * @param mixed $icon
     * @return mixed
     */
    public function rewrite_image_src($image, $attachment_id, $size, $icon)
    {
        unset($size, $icon);
        if (!is_array($image) || empty($image[0]) || !is_string($image[0])) {
            return $image;
        }
        if (!self::url_is_ours($image[0])) {
            return $image;
        }
        $image[0] = $this->rewrite_url($image[0], (int) $attachment_id);
        return $image;
    }

    public static function url_is_ours(string $url): bool
    {
        if ($url === '' || strpos($url, '/wp-includes/images/media/') !== false) {
            return false;
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        if ($host === '' || !class_exists('Wpsss_Options')) {
            return false;
        }
        $base_host = (string) parse_url(Wpsss_Options::public_base(), PHP_URL_HOST);
        if ($base_host !== '' && strcasecmp($host, $base_host) === 0) {
            return true;
        }
        if (!function_exists('wp_upload_dir')) {
            return false;
        }
        $uploads = wp_upload_dir();
        $upload_base = rtrim((string) ($uploads['baseurl'] ?? ''), '/');
        return $upload_base !== '' && strpos($url, $upload_base) === 0;
    }

    public static function safe_upload_url_path(string $value): string
    {
        $value = trim($value);
        if ($value === '.' || $value === '') {
            return '';
        }
        return untrailingslashit($value);
    }

    public function allow_media_host($hosts)
    {
        $base = Wpsss_Options::public_base();
        $host = $base !== '' ? (string) wp_parse_url($base, PHP_URL_HOST) : '';
        if ($host !== '' && is_array($hosts) && !in_array($host, $hosts, true)) {
            $hosts[] = $host;
        }
        return $hosts;
    }

    public function rewrite_url(string $url, int $post_id): string
    {
        $base = Wpsss_Options::public_base();
        $opts = Wpsss_Options::get();
        if ($base === '' || !$this->plugin->active_driver()->is_configured($opts)) {
            return $url;
        }
        if (!Wpsss_Library::is_offloaded($post_id)) {
            return $url;
        }

        $primary = $this->attachment_primary_key($post_id);
        // 主文件标记下，尺寸文件不在桶里，保持本地地址。
        if (Wpsss_Library::is_main_only($post_id) && $primary !== '') {
            $url_file = basename((string) parse_url($url, PHP_URL_PATH));
            if ($url_file !== '' && $url_file !== basename($primary)) {
                return $url;
            }
        }
        $style = method_exists('Wpsss_Url', 'style_suffix') ? Wpsss_Url::style_suffix($opts) : '';
        $key = self::object_key_for_url($url, $primary, $style);
        if ($key === '') {
            return $url;
        }
        $mime = function_exists('get_post_mime_type') ? (string) get_post_mime_type($post_id) : '';
        $next = method_exists('Wpsss_Url', 'serve_object_url')
            ? Wpsss_Url::serve_object_url($base, $key, $opts, $mime)
            : Wpsss_Url::sign_object_url($base, $key, $opts);
        if (!method_exists('Wpsss_Url', 'serve_object_url')) {
            $next = Wpsss_Url::apply_style($next, $opts, $mime);
        }
        return Wpsss_Url::apply_preview($next, $mime, $opts);
    }

    /**
     * 缩略图 / 原图 / 中间尺寸跟主文件同目录。空 URL 退回主对象键。
     */
    public static function object_key_for_url(string $url, string $primary_key, string $style = ''): string
    {
        if ($primary_key === '') {
            return '';
        }
        $path = (string) (parse_url($url, PHP_URL_PATH) ?: '');
        if ($path === '') {
            return $primary_key;
        }
        $file = basename($path);
        if ($file === '' || $file === '.' || $file === '/') {
            return $primary_key;
        }
        if ($style !== '' && $style[0] !== '?' && $style[0] !== '&' && substr($file, -strlen($style)) === $style) {
            $file = substr($file, 0, -strlen($style));
        }
        $dir = dirname(str_replace('\\', '/', $primary_key));
        $prefix = ($dir === '.' || $dir === '') ? '' : $dir . '/';
        return $prefix . $file;
    }

    /**
     * @param array<int|string, array<string, mixed>> $sources
     * @param array<int, int> $size_array
     * @param array<string, mixed> $image_meta
     * @return array<int|string, array<string, mixed>>
     */
    public function rewrite_srcset($sources, $size_array, $image_src, $image_meta, $attachment_id)
    {
        $opts = Wpsss_Options::get();
        $base = Wpsss_Options::public_base();
        if ($base === '' || !is_array($sources) || !$this->plugin->active_driver()->is_configured($opts)) {
            return $sources;
        }
        if (!Wpsss_Library::is_offloaded((int) $attachment_id)) {
            return $sources;
        }
        $main_only = Wpsss_Library::is_main_only((int) $attachment_id);

        $primary = $this->attachment_primary_key((int) $attachment_id);
        if ($primary === '') {
            return $sources;
        }
        $primary_file = basename($primary);
        $dir = dirname($primary);
        $dir = $dir === '.' ? '' : $dir . '/';

        foreach ($sources as $width => $source) {
            if (empty($source['url'])) {
                continue;
            }
            if ($main_only && basename((string) parse_url((string) $source['url'], PHP_URL_PATH)) !== $primary_file) {
                continue;
            }
            $key = self::object_key_for_url((string) $source['url'], $primary, Wpsss_Url::style_suffix($opts));
            $sources[$width]['url'] = method_exists('Wpsss_Url', 'serve_object_url')
                ? Wpsss_Url::serve_object_url($base, $key, $opts)
                : Wpsss_Url::sign_object_url($base, $key !== '' ? $key : $dir . basename((string) parse_url((string) $source['url'], PHP_URL_PATH)), $opts);
        }
        if (method_exists('Wpsss_Url', 'serve_object_url')) {
            return $sources;
        }
        $style = Wpsss_Url::should_protect_origin($opts) || Wpsss_Url::style_suffix($opts) !== ''
            ? Wpsss_Url::style_suffix($opts)
            : '';
        return Wpsss_Url::style_srcset($sources, $style);
    }

    /**
     * wp_unique_filename 过滤器：本地没有但桶里已有同名对象时加 -N 后缀。
     * 只在关本地备份（本地查重必然失效）且驱动已配置时才问桶，平时零开销。
     */
    public function unique_filename_in_bucket(string $filename, string $dir)
    {
        if ($filename === '' || $dir === '') {
            return $filename;
        }
        $opts = Wpsss_Options::get();
        if (($opts['keep_local'] ?? '1') === '1' || !$this->plugin->active_driver()->is_configured($opts)) {
            return $filename;
        }
        if (file_exists(rtrim($dir, '/') . '/' . $filename)) {
            return $filename;
        }
        $basedir = self::uploads()['basedir'] ?? '';
        $rel = ($basedir !== '') ? Wpsss_Offload::key_from_uploads(rtrim($dir, '/') . '/' . $filename, $basedir) : '';
        if ($rel === '') {
            return $filename;
        }
        $ext = (string) pathinfo($filename, PATHINFO_EXTENSION);
        $stem = pathinfo($filename, PATHINFO_FILENAME);
        $driver = $this->plugin->active_driver();
        // 候选序列与 WordPress 本地查重一致：原名、原名-1、原名-2……
        $folder = preg_replace('#/[^/]*$#', '', $rel);
        for ($i = 0; $i <= 20; $i++) {
            $name = ($i === 0) ? $filename : $stem . '-' . $i . ($ext !== '' ? '.' . $ext : '');
            $key = Wpsss_Options::apply_object_prefix($folder . '/' . $name, $opts);
            if (is_wp_error($driver->head_object($opts, $key))) {
                return $name;
            }
        }
        return $filename . '-duplicate';
    }

    /**
     * 本地文件已删（keep_local=0）且附件已进桶时，get_attached_file 退回桶地址。
     * 本地仍在则原样返回；未进桶也原样返回（调用方自行处理缺文件）。
     *
     * @param string|mixed $file
     * @param int|mixed $attachment_id
     * @return string|mixed
     */
    public function filter_attached_file($file, $attachment_id = 0)
    {
        if (!is_string($file) || $file === '' || (int) $attachment_id <= 0) {
            return $file;
        }
        if (file_exists($file) || !Wpsss_Library::is_offloaded((int) $attachment_id)) {
            return $file;
        }
        $opts = Wpsss_Options::get();
        if (!$this->plugin->active_driver()->is_configured($opts)) {
            return $file;
        }
        $base = Wpsss_Options::public_base();
        if ($base === '') {
            return $file;
        }
        $key = (string) get_post_meta((int) $attachment_id, Wpsss_Library::META_KEY, true);
        if ($key === '') {
            $key = $this->object_key($file);
        }
        if ($key === '') {
            return $file;
        }
        return Wpsss_Url::sign_object_url($base, $key, $opts);
    }

    public function rewrite_content(string $content): string
    {
        $opts = Wpsss_Options::get();
        $to = Wpsss_Options::public_base();
        if ($to === '' || !$this->plugin->active_driver()->is_configured($opts)) {
            return $content;
        }
        // 先按附件改写：正文/区块里写死的本站 uploads 地址，只有对应附件确实
        // 进桶才换成桶地址；未进桶的旧图保持本地，不做整站换主机。
        $content = $this->rewrite_local_attachment_urls($content, $opts, $to);
        // 再做前缀级替换（迁移旧 CDN 域名时填写 rewrite_from）。
        $extra = (string) ($opts['rewrite_from'] ?? '');
        if ($extra !== '') {
            $style = Wpsss_Url::style_suffix($opts);
            $content = Wpsss_Url::rewrite_text($content, $extra, $to, $style);
        }
        return Wpsss_Url::sign_rewritten_text($content, $to, $opts);
    }

    private function rewrite_local_attachment_urls(string $content, array $opts, string $to): string
    {
        $uploads = function_exists('wp_upload_dir') ? wp_upload_dir() : [];
        $baseurl = isset($uploads['baseurl']) ? untrailingslashit((string) $uploads['baseurl']) : '';
        if ($baseurl === '') {
            return $content;
        }
        $bases = [$baseurl];
        $extra = isset($opts['rewrite_from']) ? untrailingslashit((string) $opts['rewrite_from']) : '';
        if ($extra !== '' && $extra !== $baseurl) {
            $bases[] = $extra;
        }
        $pattern = '~(' . implode('|', array_map(static function ($b) {
            return preg_quote((string) $b, '~');
        }, $bases)) . ')/([^\s"\'<>)]+)~';
        $that = $this;
        return (string) preg_replace_callback($pattern, static function (array $m) use ($that, $to, $opts) {
            $rel = (string) $m[2];
            $path = (string) preg_replace('/[?#].*$/', '', $rel);
            if ($path === '' || !$that->rel_is_offloaded($path)) {
                return $m[0];
            }
            $suffix = substr($rel, strlen($path));
            $key = Wpsss_Options::apply_object_prefix($path, $opts);
            return $to . '/' . $key . $suffix;
        }, $content);
    }

    /**
     * 相对 uploads 的文件路径是否属于一个已进桶的附件。
     * 尺寸文件（name-300x200.jpg）查不到 meta 时回落到原图再查一次。
     */
    private function rel_is_offloaded(string $path): bool
    {
        if (isset($this->offloaded_rel_cache[$path])) {
            return $this->offloaded_rel_cache[$path];
        }
        $candidates = [$path];
        if (preg_match('/(-\d+x\d+)(\.[a-z0-9]{2,6})$/i', $path, $m)) {
            $candidates[] = substr($path, -(strlen($m[1]) + strlen($m[2]))) === '' ? '' : substr($path, 0, strlen($path) - strlen($m[1]) - strlen($m[2])) . $m[2];
        }
        $ok = false;
        foreach ($candidates as $rel) {
            $ids = get_posts([
                'post_type' => 'attachment',
                'post_status' => 'inherit',
                'posts_per_page' => 1,
                'fields' => 'ids',
                'meta_key' => '_wp_attached_file',
                'meta_value' => $rel,
                'suppress_filters' => true,
            ]);
            foreach ($ids as $id) {
                if ((int) $id > 0 && Wpsss_Library::is_offloaded((int) $id)) {
                    // 尺寸文件靠父附件回落命中时，父若是主文件标记则该尺寸不在桶，不改写。
                    if ($rel !== $path && Wpsss_Library::is_main_only((int) $id)) {
                        continue;
                    }
                    $ok = true;
                    break 2;
                }
            }
        }
        $this->offloaded_rel_cache[$path] = $ok;
        return $ok;
    }

    /**
     * @param mixed $response
     * @param mixed $post
     * @param mixed $request
     * @return mixed
     */
    public function rewrite_rest_attachment($response, $post, $request)
    {
        unset($request);
        if (!is_object($response) || !method_exists($response, 'get_data') || !method_exists($response, 'set_data')) {
            return $response;
        }
        $data = $response->get_data();
        if (!is_array($data)) {
            return $response;
        }
        $id = is_object($post) && isset($post->ID) ? (int) $post->ID : (int) ($data['id'] ?? 0);
        if ($id <= 0 || !Wpsss_Library::is_offloaded($id)) {
            return $response;
        }
        if (!empty($data['source_url'])) {
            $data['source_url'] = $this->rewrite_url((string) $data['source_url'], $id);
        }
        if (isset($data['guid']) && is_array($data['guid']) && !empty($data['guid']['rendered'])) {
            $data['guid']['rendered'] = $this->rewrite_url((string) $data['guid']['rendered'], $id);
        }
        $response->set_data($data);
        return $response;
    }

    private function should_offload(): bool
    {
        if (!empty($_SERVER['REQUEST_URI']) && substr_count((string) $_SERVER['REQUEST_URI'], '/update.php') > 0) {
            return false;
        }
        $settings = Wpsss_Options::get();
        return $this->plugin->active_driver()->is_configured($settings);
    }

    private function is_under_uploads(string $path): bool
    {
        $uploads = $this->uploads();
        $basedir = wp_normalize_path((string) $uploads['basedir']);
        return strpos(wp_normalize_path($path), $basedir) === 0;
    }

    private function is_image_mime(string $mime): bool
    {
        return strpos($mime, 'image/') === 0;
    }

    /**
     * @param string|mixed $html
     * @return string|mixed
     */
    public function strip_media_cache_buster($html)
    {
        if (!is_string($html)) {
            return $html;
        }
        return preg_replace('/(&#038;|&)_=[0-9]+/', '', $html);
    }
}
