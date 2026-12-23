<?php
/**
 * 离线单元测试：验证 Wpsss_Admin::enqueue() 在 post.php 仅对 attachment 附件编辑页加载资源，
 * 普通文章/页面（post / page）编辑页保持 0 字节加载。
 */

declare(strict_types=1);

define('WPSSS_TEST', true);
require __DIR__ . '/wp-stubs.php';

if (!defined('WPSSS_VERSION')) {
    define('WPSSS_VERSION', '0.9.3');
}
if (!defined('WPSSS_FILE')) {
    define('WPSSS_FILE', dirname(__DIR__) . '/wpsss.php');
}
if (!defined('WPSSS_DIR')) {
    define('WPSSS_DIR', dirname(__DIR__) . '/');
}

$GLOBALS['wpsss_test_screen'] = null;
$GLOBALS['wpsss_enqueued_styles'] = [];
$GLOBALS['wpsss_enqueued_scripts'] = [];
$GLOBALS['wpsss_registered_scripts'] = [];
$GLOBALS['wpsss_localized_scripts'] = [];

function get_current_screen()
{
    return $GLOBALS['wpsss_test_screen'];
}

function plugin_dir_url($file): string
{
    unset($file);
    return 'https://example.test/wp-content/plugins/wpsss/';
}

function admin_url($path = ''): string
{
    return 'https://example.test/wp-admin/' . ltrim((string) $path, '/');
}

function wp_create_nonce($action = -1): string
{
    return 'nonce-' . (string) $action;
}

function wp_enqueue_style($handle, $src = '', $deps = [], $ver = false): void
{
    $GLOBALS['wpsss_enqueued_styles'][$handle] = compact('src', 'deps', 'ver');
}

function wp_register_script($handle, $src, $deps = [], $ver = false, $in_footer = false): bool
{
    $GLOBALS['wpsss_registered_scripts'][$handle] = compact('src', 'deps', 'ver', 'in_footer');
    return true;
}

function wp_enqueue_script($handle, $src = '', $deps = [], $ver = false, $in_footer = false): void
{
    $GLOBALS['wpsss_enqueued_scripts'][$handle] = compact('src', 'deps', 'ver', 'in_footer');
}

function wp_localize_script($handle, $object_name, $l10n): bool
{
    $GLOBALS['wpsss_localized_scripts'][$handle] = [$object_name => $l10n];
    return true;
}

require_once dirname(__DIR__) . '/includes/class-wpsss-copy.php';
require_once dirname(__DIR__) . '/includes/class-wpsss-options.php';
require_once dirname(__DIR__) . '/includes/class-wpsss-driver.php';
require_once dirname(__DIR__) . '/includes/drivers/class-wpsss-driver-aliyun-oss.php';
require_once dirname(__DIR__) . '/includes/class-wpsss-plugin.php';
require_once dirname(__DIR__) . '/includes/class-wpsss-admin.php';

$plugin = new Wpsss_Plugin();
$plugin->register_driver(new Wpsss_Driver_Aliyun_Oss());
$admin = new Wpsss_Admin($plugin);

$reset_queues = static function (): void {
    $GLOBALS['wpsss_enqueued_styles'] = [];
    $GLOBALS['wpsss_enqueued_scripts'] = [];
    $GLOBALS['wpsss_registered_scripts'] = [];
    $GLOBALS['wpsss_localized_scripts'] = [];
};

$failed = 0;
$assert = static function (bool $cond, string $label) use (&$failed): void {
    if ($cond) {
        echo "ok  {$label}\n";
        return;
    }
    $failed++;
    fwrite(STDERR, "FAIL  {$label}\n");
};

$_GET = [];

// 1. 普通文章编辑页 post.php (post_type = post) -> 0 资源入队
$reset_queues();
$GLOBALS['wpsss_test_screen'] = (object) ['id' => 'post', 'base' => 'post', 'post_type' => 'post'];
$admin->enqueue('post.php');
$assert(
    $GLOBALS['wpsss_enqueued_styles'] === [] && $GLOBALS['wpsss_enqueued_scripts'] === [],
    'post.php with post_type=post enqueues zero styles and zero scripts'
);

// 2. 页面编辑页 post.php (post_type = page) -> 0 资源入队
$reset_queues();
$GLOBALS['wpsss_test_screen'] = (object) ['id' => 'page', 'base' => 'post', 'post_type' => 'page'];
$admin->enqueue('post.php');
$assert(
    $GLOBALS['wpsss_enqueued_styles'] === [] && $GLOBALS['wpsss_enqueued_scripts'] === [],
    'post.php with post_type=page enqueues zero styles and zero scripts'
);

// 3. get_current_screen() 为 null 的 post.php -> 0 资源入队
$reset_queues();
$GLOBALS['wpsss_test_screen'] = null;
$admin->enqueue('post.php');
$assert(
    $GLOBALS['wpsss_enqueued_styles'] === [] && $GLOBALS['wpsss_enqueued_scripts'] === [],
    'post.php with null current screen enqueues zero styles and zero scripts'
);

// 4. 媒体附件编辑页 post.php (post_type = attachment, full => false) -> 样式严格依赖 wenpai-admin-ui-embed，绝不依赖 wenpai-admin-ui
$reset_queues();
$GLOBALS['wpsss_test_screen'] = (object) ['id' => 'attachment', 'base' => 'post', 'post_type' => 'attachment'];
$admin->enqueue('post.php');
$att_style_deps = $GLOBALS['wpsss_enqueued_styles']['wpsss-admin']['deps'] ?? [];
$att_script_deps = $GLOBALS['wpsss_enqueued_scripts']['wpsss-admin']['deps'] ?? [];
$att_dom_deps = $GLOBALS['wpsss_registered_scripts']['wpsss-admin-dom']['deps'] ?? [];
$assert(
    isset($GLOBALS['wpsss_enqueued_styles']['wpsss-admin']) && isset($GLOBALS['wpsss_enqueued_scripts']['wpsss-admin']),
    'post.php with post_type=attachment enqueues wpsss-admin assets'
);
$assert(
    $att_style_deps === ['wenpai-admin-ui-embed'] && !in_array('wenpai-admin-ui', $att_style_deps, true),
    'post.php attachment (full=false) style depends on wenpai-admin-ui-embed, not wenpai-admin-ui'
);
$assert(
    !in_array('wenpai-admin-ui', $att_script_deps, true)
        && !in_array('wenpai-admin-ui', $att_dom_deps, true)
        && !isset($GLOBALS['wpsss_registered_scripts']['wpsss-admin-vendor']),
    'post.php attachment (full=false) scripts do not depend on wenpai-admin-ui or load settings-only parts'
);

// 5. upload.php 媒体库列表页 (full => false) -> 样式严格依赖 wenpai-admin-ui-embed，绝不依赖 wenpai-admin-ui
$reset_queues();
$GLOBALS['wpsss_test_screen'] = (object) ['id' => 'upload', 'base' => 'upload', 'post_type' => 'attachment'];
$admin->enqueue('upload.php');
$up_style_deps = $GLOBALS['wpsss_enqueued_styles']['wpsss-admin']['deps'] ?? [];
$up_script_deps = $GLOBALS['wpsss_enqueued_scripts']['wpsss-admin']['deps'] ?? [];
$assert(
    isset($GLOBALS['wpsss_enqueued_styles']['wpsss-admin']) && isset($GLOBALS['wpsss_enqueued_scripts']['wpsss-admin']),
    'upload.php continues to enqueue wpsss-admin assets'
);
$assert(
    $up_style_deps === ['wenpai-admin-ui-embed'] && !in_array('wenpai-admin-ui', $up_style_deps, true),
    'upload.php (full=false) style depends on wenpai-admin-ui-embed, not wenpai-admin-ui'
);
$assert(
    !in_array('wenpai-admin-ui', $up_script_deps, true)
        && !isset($GLOBALS['wpsss_registered_scripts']['wpsss-admin-queues']),
    'upload.php (full=false) scripts do not depend on wenpai-admin-ui or register settings-only parts'
);

// 6. 插件壳内设置页 (full => true) -> 依赖 wenpai-admin-ui 全量句柄与全部 4 个脚本分片
$reset_queues();
$_GET = ['page' => 'wpsss'];
$GLOBALS['wpsss_test_screen'] = (object) ['id' => 'settings_page_wpsss', 'base' => 'settings_page_wpsss', 'post_type' => ''];
$admin->enqueue('settings_page_wpsss');
$in_style_deps = $GLOBALS['wpsss_enqueued_styles']['wpsss-admin']['deps'] ?? [];
$in_script_deps = $GLOBALS['wpsss_enqueued_scripts']['wpsss-admin']['deps'] ?? [];
$assert(
    $in_style_deps === ['wenpai-admin-ui'] && in_array('wenpai-admin-ui', $in_script_deps, true),
    'in-shell wpsss screen (full=true) depends on wenpai-admin-ui full handles'
);
$assert(
    isset($GLOBALS['wpsss_registered_scripts']['wpsss-admin-vendor'])
        && isset($GLOBALS['wpsss_registered_scripts']['wpsss-admin-queues']),
    'in-shell wpsss screen registers all settings admin-parts'
);
$_GET = [];

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
