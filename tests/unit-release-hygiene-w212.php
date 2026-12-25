<?php
/**
 * 离线单元测试：Wave 2 W2-12 发行元数据、Domain Path、languages/wpsss.pot 与 Cron/卸载静态契约。
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$failed = 0;

$assert = static function (bool $cond, string $label) use (&$failed): void {
    if ($cond) {
        echo "ok  {$label}\n";
        return;
    }
    $failed++;
    fwrite(STDERR, "FAIL  {$label}\n");
};

$main_path = $root . '/wpsss.php';
$readme_path = $root . '/readme.txt';
$uninstall_path = $root . '/uninstall.php';
$pot_path = $root . '/languages/wpsss.pot';
$build_script_path = $root . '/scripts/build-candidate.py';
$release_wf_path = $root . '/.forgejo/workflows/feicode-factory-release.yml';

$main_src = (string) file_get_contents($main_path);
$readme_src = (string) file_get_contents($readme_path);
$uninstall_src = (string) file_get_contents($uninstall_path);

// 1. 主文件头与版本号 0.9.3（高于线上 0.9.2）及 readme.txt 一致性
$expected_headers = [
    'Plugin Name' => '文派智储',
    'Plugin URI' => 'https://wpcy.com/wpsss',
    'Version' => '0.9.3',
    'Requires at least' => '6.2',
    'Tested up to' => '7.2',
    'Requires PHP' => '7.4',
    'Text Domain' => 'wpsss',
    'Domain Path' => '/languages',
    'Update URI' => 'https://updates.wenpai.net',
];

foreach ($expected_headers as $field => $expected) {
    $pattern = '/^\s*\*\s*' . preg_quote($field, '/') . ':\s*(.+)$/m';
    $matched = preg_match($pattern, $main_src, $m) === 1 ? trim($m[1]) : '';
    $assert($matched === $expected, "wpsss.php header {$field} === {$expected}");
}

$assert(
    preg_match("/define\(\s*'WPSSS_VERSION'\s*,\s*'0\.9\.3'\s*\)/", $main_src) === 1,
    'WPSSS_VERSION constant === 0.9.3'
);
$assert(
    version_compare('0.9.3', '0.9.2', '>'),
    'version 0.9.3 strictly exceeds online 0.9.2'
);

$expected_readme = [
    'Requires at least' => '6.2',
    'Tested up to' => '7.2',
    'Requires PHP' => '7.4',
    'Stable tag' => '0.9.3',
];
foreach ($expected_readme as $field => $expected) {
    $pattern = '/^' . preg_quote($field, '/') . ':\s*(.+)$/m';
    $matched = preg_match($pattern, $readme_src, $m) === 1 ? trim($m[1]) : '';
    $assert($matched === $expected, "readme.txt {$field} === {$expected}");
}

$legacy_name = '文派' . '对象' . '存储';
$assert(strpos($main_src, $legacy_name) === false, 'wpsss.php contains zero legacy plugin name');
$assert(strpos($readme_src, $legacy_name) === false, 'readme.txt contains zero legacy plugin name');

// 2. languages/wpsss.pot 完整性与无内部路径泄露断言
$assert(is_file($pot_path), 'languages/wpsss.pot exists');
$pot_size = is_file($pot_path) ? (int) filesize($pot_path) : 0;
$assert($pot_size > 10000, 'languages/wpsss.pot is non-empty (> 10 KB)');

$pot_src = is_file($pot_path) ? (string) file_get_contents($pot_path) : '';
$assert(
    strpos($pot_src, '"Project-Id-Version: 文派智储 0.9.3\n"') !== false,
    'wpsss.pot declares Project-Id-Version: 文派智储 0.9.3'
);
$assert(
    strpos($pot_src, '"Report-Msgid-Bugs-To: https://meta.cyberforums.com/c/wenpai/2\n"') !== false
        && strpos($pot_src, 'wordpress.org') === false,
    'wpsss.pot declares CyberForums Report-Msgid-Bugs-To and zero wordpress.org leaks'
);
$assert(
    strpos($pot_src, '"X-Domain: wpsss\n"') !== false,
    'wpsss.pot declares X-Domain: wpsss'
);
$assert(
    strpos($pot_src, 'gapp-') === false && strpos($pot_src, $legacy_name) === false,
    'wpsss.pot contains zero worktree slug leak or legacy plugin name'
);

$msgid_count = preg_match_all('/^msgid\s+"([^"\n]+)"/m', $pot_src, $msgid_matches);
$unique_msgids = is_array($msgid_matches[1] ?? null) ? count(array_unique($msgid_matches[1])) : 0;
$assert(
    is_int($msgid_count) && $unique_msgids >= 450,
    "wpsss.pot contains >= 450 unique non-empty msgid entries (actual: {$unique_msgids})"
);

foreach ([
    'msgid "文派智储"',
    'msgid "查看文派智储对象存储状态"',
    'msgid "运行文派智储只读健康体检"',
] as $needle) {
    $assert(strpos($pot_src, $needle) !== false, "wpsss.pot includes {$needle}");
}

// 3. Cron 停用/卸载与 uninstall.php 静态契约
$assert(
    strpos($main_src, 'register_deactivation_hook(') !== false
    && strpos($main_src, "wp_clear_scheduled_hook('wpsss_offload_cron_event')") !== false
    && strpos($main_src, "delete_transient('wpsss_offload_runlock')") !== false
    && strpos($main_src, "delete_transient('wpsss_offload_cursor')") !== false,
    'deactivation hook clears wpsss_offload_cron_event and offload transients'
);
$assert(
    strpos($uninstall_src, "defined('WP_UNINSTALL_PLUGIN')") !== false
    && strpos($uninstall_src, "wp_clear_scheduled_hook('wpsss_offload_cron_event')") !== false
    && strpos($uninstall_src, "delete_transient('wpsss_offload_runlock')") !== false
    && strpos($uninstall_src, "delete_transient('wpsss_offload_cursor')") !== false
    && strpos($uninstall_src, 'Wpsss_Options::uninstall_cleanup()') !== false,
    'uninstall.php guards WP_UNINSTALL_PLUGIN and clears cron, transients, and options'
);

// 4. 打包脚本与发版工作流同步包含 languages/ 与 uninstall.php
$build_src = (string) file_get_contents($build_script_path);
$release_wf_src = (string) file_get_contents($release_wf_path);
$assert(
    strpos($build_src, "'languages/'") !== false
    && strpos($build_src, 'languages/wpsss.pot') !== false
    && strpos($build_src, "'uninstall.php'") !== false,
    'scripts/build-candidate.py bundles and validates languages/wpsss.pot and uninstall.php'
);
$assert(
    preg_match('/include_paths:.*\blanguages\b.*\buninstall\.php\b/', $release_wf_src) === 1,
    'feicode-factory-release.yml include_paths bundles languages and uninstall.php'
);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
