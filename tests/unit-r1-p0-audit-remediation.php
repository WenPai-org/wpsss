<?php
/**
 * Regression unit tests for R1 P0/P1 audit remediation (WPSSS-P0-1..4 & WPSSS-P1-1..8).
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
if (!defined('MINUTE_IN_SECONDS')) {
    define('MINUTE_IN_SECONDS', 60);
}
if (!defined('DAY_IN_SECONDS')) {
    define('DAY_IN_SECONDS', 86400);
}

$GLOBALS['wpsss_r1_multisite'] = false;
$GLOBALS['wpsss_r1_blog_id'] = 1;
$GLOBALS['wpsss_r1_site_options'] = [];

if (!function_exists('is_multisite')) {
    function is_multisite(): bool
    {
        return (bool) $GLOBALS['wpsss_r1_multisite'];
    }
}
if (!function_exists('get_current_blog_id')) {
    function get_current_blog_id(): int
    {
        return (int) $GLOBALS['wpsss_r1_blog_id'];
    }
}
if (!function_exists('get_site_option')) {
    function get_site_option($key, $default = false)
    {
        return array_key_exists($key, $GLOBALS['wpsss_r1_site_options'])
            ? $GLOBALS['wpsss_r1_site_options'][$key]
            : $default;
    }
}

require_once dirname(__DIR__) . '/includes/class-wpsss-site.php';
require_once dirname(__DIR__) . '/includes/class-wpsss-options.php';
require_once dirname(__DIR__) . '/includes/class-wpsss-cli.php';

$root = dirname(__DIR__);
$failed = 0;
$assert = static function (bool $ok, string $label) use (&$failed): void {
    if ($ok) {
        echo "ok  {$label}\n";
        return;
    }
    $failed++;
    fwrite(STDERR, "FAIL  {$label}\n");
};

// P0-1: JS pull scope selector uses input[name="wpsss_pull_scope"]:checked and never .js-wpsss-pull-scope
$qjs = (string) file_get_contents($root . '/assets/js/admin-parts/04-transfer-queues.js');
$assert(strpos($qjs, 'input[name="wpsss_pull_scope"]:checked') !== false, 'P0-1: 04-transfer-queues.js queries input[name="wpsss_pull_scope"]:checked');
$assert(strpos($qjs, '.js-wpsss-pull-scope') === false, 'P0-1: 04-transfer-queues.js removes stale .js-wpsss-pull-scope');

// P0-2: offload task wrapper unhidden & meta element present in DOM
$daily = (string) file_get_contents($root . '/templates/admin/part-tools-daily.php');
$assert(strpos($daily, 'js-wpsss-offload-progress') !== false && strpos($daily, "'meta' => ''") === false, 'P0-2: part-tools-daily.php renders live progress meta inside task_html');
$assert(strpos($qjs, 'js-wpsss-offload-task') !== false && strpos($qjs, 'taskWrap.hidden = false') !== false, 'P0-2: 04-transfer-queues.js unhides taskWrap when running');

// P0-3: truthful copy across all 4 UI files (zero unimplemented media moderation claims)
foreach ([
    'includes/admin/trait-wpsss-admin-settings.php',
    'templates/admin/tab-settings.php',
    'templates/admin/tab-help.php',
    'includes/class-wpsss-wpmind.php',
] as $rel) {
    $src = (string) file_get_contents($root . '/' . $rel);
    $assert(strpos($src, '评论文本 AI 内容安全审核') !== false, "P0-3: {$rel} uses truthful 评论文本 AI 内容安全审核 copy");
    $assert(strpos($src, '文本与媒体') === false && strpos($src, '云端媒体与内容安全审核') === false, "P0-3: {$rel} omits unimplemented media moderation claim");
}

// P0-4: keep_local & upload_thumbs exposed in advanced settings with _allow_no_local gate
$settings_tpl = (string) file_get_contents($root . '/templates/admin/tab-settings.php');
$assert(strpos($settings_tpl, "field_html('keep_local')") !== false, 'P0-4: advanced settings renders real keep_local control');
$assert(strpos($settings_tpl, "'upload_thumbs'") !== false, 'P0-4: advanced settings renders real upload_thumbs control');
$assert(strpos($settings_tpl, '[_allow_no_local]') !== false, 'P0-4: advanced settings renders _allow_no_local confirmation gate');
$assert(strpos($settings_tpl, '[keep_local]" value=') === false, 'P0-4: hidden-only keep_local stub removed');

// P1-1: unified offload form for retry failed items
$assert(strpos($daily, 'wpsss-retry-failed-form') === false, 'P1-1: split empty retry form removed');
$assert(strpos($daily, "'data-source' => 'failed'") !== false, 'P1-1: retry button carries data-source=failed inside main offload form');
$assert(strpos($qjs, 'data-source') !== false, 'P1-1: 04-transfer-queues.js reads data-source from submitter');

// P1-2: stalled notice guarded by $failed > 0; doctor cache key & flush hook present
$assert(strpos($daily, '$failed > 0 && (int) ($stalled ?? 0) > 0') !== false, 'P1-2: stalled notice guarded by $failed > 0');
$admin_src = (string) file_get_contents($root . '/includes/class-wpsss-admin.php');
$tools_src = (string) file_get_contents($root . '/includes/admin/trait-wpsss-admin-tools.php');
$assert(strpos($admin_src, "update_option_' . Wpsss_Options::OPTION_KEY") !== false, 'P1-2: admin hooks update_option_wpsss_options cache flush');
foreach (['custom_domain', 'url_access', 'keep_local', 'app_id', 'oss_auth', 'oss_ram_role', 'ak_hash', 'sk_hash'] as $ckey) {
    $assert(strpos($tools_src, "'{$ckey}'") !== false, "P1-2: doctor_cache_key covers {$ckey}");
}

// P1-3: overview vendor icon + failed count & button
$overview = (string) file_get_contents($root . '/templates/admin/tab-overview.php');
$assert(strpos($overview, "Wpsss_Icons::vendor(\$opts['driver'], 'wenpai-ico')") !== false, 'P1-3: overview bucket row uses Wpsss_Icons::vendor');
$assert(strpos($overview, '查看失败项') !== false && strpos($overview, '失败 %d') !== false, 'P1-3: overview shows failure count and 查看失败项 button');

// P1-4: vendor badge selectors updated
$dom_js = (string) file_get_contents($root . '/assets/js/admin-parts/01-dom-and-draft.js');
$vendor_js = (string) file_get_contents($root . '/assets/js/admin-parts/02-vendor-settings.js');
$assert(strpos($dom_js, '.wpsss-vendor-badge') !== false, 'P1-4: 01-dom-and-draft.js queries .wpsss-vendor-badge');
$assert(strpos($vendor_js, '.wpsss-vendor-badge') !== false, 'P1-4: 02-vendor-settings.js queries .wpsss-vendor-badge');

// P1-5: network_settings_url + simple locked switch + white-label multisite copy
$eco_disp = (string) file_get_contents($root . '/includes/admin/trait-wpsss-ecosystem-display.php');
$ms_ui = (string) file_get_contents($root . '/includes/admin/class-wpsss-multisite-ui.php');
$help_tpl = (string) file_get_contents($root . '/templates/admin/tab-help.php');
$assert(strpos($eco_disp, "'network_settings_url'") !== false, 'P1-5: register_plugin_links passes network_settings_url');
$assert(strpos($settings_tpl, 'is_key_locked($field)') !== false && strpos($settings_tpl, "is_key_locked('url_access')") !== false, 'P1-5: simple settings disables locked switches');
$assert(strpos($ms_ui, '多站点策略与菜单可见性') !== false && strpos($help_tpl, '多站点支持') !== false, 'P1-5: white-label neutralizes 文派多站点');

// P1-6: signed URL access disabled for unsupported drivers in simple & advanced modes
$settings_trait = (string) file_get_contents($root . '/includes/admin/trait-wpsss-admin-settings.php');
$assert(strpos($settings_tpl, 'supports_signed_get($driver)') !== false, 'P1-6: simple mode checks supports_signed_get');
$assert(strpos($settings_trait, "'mode' => 'disable'") !== false && strpos($settings_trait, '当前云厂商仅支持公开读') !== false, 'P1-6: advanced mode disables url_access for unsupported drivers');

// P1-7: 0-sample headcheck info notice + localized multisite doctor lines
$check_tpl = (string) file_get_contents($root . '/templates/admin/part-tools-check.php');
$assert(strpos($check_tpl, '$checked_cnt === 0') !== false && strpos($check_tpl, "'info'") !== false, 'P1-7: 0-sample remote check uses info notice');

$GLOBALS['wpsss_r1_multisite'] = true;
$GLOBALS['wpsss_r1_blog_id'] = 2;
$GLOBALS['wpsss_r1_site_options'][Wpsss_Options::NETWORK_OPTION_KEY] = ['enabled' => '1', 'bucket' => 'shared-bucket'];
$doc_collision = Wpsss_CLI::doctor_report([
    'driver' => 'aliyun-oss',
    'bucket' => 'shared-bucket',
    'region' => 'oss-cn-hangzhou',
    'access_key_id' => 'AK',
    'access_key_secret' => 'SK',
    'keep_local' => '1',
    'object_prefix' => 'sites/3',
], false);
$doc_blob = implode("\n", array_merge($doc_collision['blockers'], $doc_collision['warnings'], $doc_collision['oks']));
$assert(strpos($doc_blob, 'multisite_prefix') === false && strpos($doc_blob, 'blog_id=') === false && strpos($doc_blob, 'object_prefix') === false, 'P1-7: admin doctor report leaks zero raw multisite_prefix/blog_id/object_prefix identifiers');

$doc_ok_ms = Wpsss_CLI::doctor_report([
    'driver' => 'aliyun-oss',
    'bucket' => 'shared-bucket',
    'region' => 'oss-cn-hangzhou',
    'access_key_id' => 'AK',
    'access_key_secret' => 'SK',
    'keep_local' => '1',
    'object_prefix' => '',
], false);
$doc_ok_blob = implode("\n", $doc_ok_ms['oks']);
$assert(strpos($doc_ok_blob, '多站点路径隔离前缀：sites/2') !== false && strpos($doc_ok_blob, 'multisite_prefix=') === false, 'P1-7: admin doctor localizes multisite_prefix ok line');

// P1-8: upload.php bulk delete checks checked rows and anchors to .tablenav
$main_js = (string) file_get_contents($root . '/assets/js/admin.js');
$assert(strpos($main_js, 'media[]') !== false && strpos($main_js, '.tablenav') !== false, 'P1-8: upload.php bulk delete checks checked media[] rows and anchors confirm to .tablenav');

// Clean copy & docs hygiene
$readme_md = (string) file_get_contents($root . '/README.md');
$readme_txt = (string) file_get_contents($root . '/readme.txt');
$assert(strpos($readme_md, 'c/wenpai-org/2') !== false && strpos($readme_md, 'c/wenpai/2') === false, 'Hygiene: README.md uses c/wenpai-org/2');
$assert(strpos($readme_txt, 'wenpai-admin-ui v0.19.2') !== false, 'Hygiene: readme.txt references wenpai-admin-ui v0.19.2');
$assert(strpos($help_tpl, 'wp wpsss demo status') === false, 'Hygiene: tab-help.php omits internal wp wpsss demo status');
$assert(strpos($help_tpl, "'bisheng'") !== false, 'Hygiene: tab-help.php includes bisheng in affiliated_plugins');

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
