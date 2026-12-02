<?php

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}
require __DIR__ . '/wp-stubs.php';

$failed = 0;
function wpsss_assert(bool $ok, string $label): void
{
    global $failed;
    if ($ok) {
        echo "ok  $label\n";
        return;
    }
    $failed++;
    echo "FAIL  $label\n";
}

$root = dirname(__DIR__);

// 1. Line budgets, ABSPATH guard, zero eval(, and php -l for refactored PHP files
$php_budgets = [
    'includes/class-wpsss-library.php' => 250,
    'includes/library/trait-wpsss-library-queries.php' => 500,
    'includes/library/trait-wpsss-library-batch.php' => 500,
    'includes/library/trait-wpsss-library-rewrite.php' => 500,
    'includes/class-wpsss-admin.php' => 300,
];

foreach ($php_budgets as $rel => $max_lines) {
    $path = $root . '/' . $rel;
    wpsss_assert(is_file($path), "$rel exists");
    $lines = count(file($path) ?: []);
    wpsss_assert($lines <= $max_lines, "$rel <= {$max_lines}L (actual: {$lines}L)");

    $src = (string) file_get_contents($path);
    wpsss_assert(strpos($src, "defined('ABSPATH')") !== false, "$rel keeps ABSPATH guard");
    wpsss_assert(preg_match('/\beval\s*\(/', $src) === 0, "$rel has no eval()");

    $out = [];
    $code = 0;
    exec('php -l ' . escapeshellarg($path) . ' 2>&1', $out, $code);
    wpsss_assert($code === 0, "$rel passes php -l");
}

// 2. Line budgets and node --check for admin.js + ordered admin-parts/*.js
$js_parts = [
    'assets/js/admin-parts/01-dom-and-draft.js',
    'assets/js/admin-parts/02-vendor-settings.js',
    'assets/js/admin-parts/03-pull-controls.js',
    'assets/js/admin-parts/04-transfer-queues.js',
];
$js_targets = array_merge($js_parts, ['assets/js/admin.js']);

foreach ($js_targets as $rel) {
    $path = $root . '/' . $rel;
    wpsss_assert(is_file($path), "$rel exists");
    $lines = count(file($path) ?: []);
    wpsss_assert($lines <= 500, "$rel <= 500L (actual: {$lines}L)");

    $out = [];
    $code = 0;
    exec('node --check ' . escapeshellarg($path) . ' 2>&1', $out, $code);
    wpsss_assert($code === 0, "$rel passes node --check");
}

// 3. Ensure zero non-vendor >550L JS/PHP files remain anywhere in includes/ or assets/js/
$oversized = [];
foreach (['includes', 'assets/js'] as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $dir));
    foreach ($it as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $ext = $file->getExtension();
        if ($ext !== 'php' && $ext !== 'js') {
            continue;
        }
        $n = count(file($file->getPathname()) ?: []);
        if ($n > 550) {
            $oversized[] = str_replace($root . '/', '', $file->getPathname()) . " ({$n}L)";
        }
    }
}
wpsss_assert($oversized === [], 'zero non-vendor >550L JS/PHP files remain' . ($oversized ? ': ' . implode(', ', $oversized) : ''));

// 4. ReflectionClass verification on Wpsss_Library
require_once $root . '/includes/class-wpsss-library.php';
wpsss_assert(class_exists('Wpsss_Library'), 'Wpsss_Library loaded');

$lib_ref = new ReflectionClass('Wpsss_Library');
wpsss_assert($lib_ref->isFinal(), 'Wpsss_Library remains final');

$lib_traits = $lib_ref->getTraitNames();
foreach (['Wpsss_Library_Queries', 'Wpsss_Library_Batch', 'Wpsss_Library_Rewrite'] as $trait) {
    wpsss_assert(in_array($trait, $lib_traits, true), "Wpsss_Library uses $trait");
}

$expected_consts = [
    'META_OFFLOADED' => '_wpsss_offloaded',
    'META_KEY' => '_wpsss_key',
    'META_ERROR' => '_wpsss_error',
    'META_LOCAL_ONLY' => '_wpsss_local_only',
    'META_MAIN_ONLY' => '_wpsss_main_only',
    'META_THUMBS_PENDING' => '_wpsss_thumbs_pending',
    'META_FAIL_COUNT' => '_wpsss_fail_count',
    'FAIL_BACKOFF_THRESHOLD' => 3,
    'CRON_HOOK' => 'wpsss_offload_cron_event',
    'CRON_SLUG' => 'wpsss_minute',
    'CURSOR_KEY' => 'wpsss_offload_cursor',
    'RUN_LOCK_KEY' => 'wpsss_offload_runlock',
];
foreach ($expected_consts as $name => $val) {
    wpsss_assert($lib_ref->hasConstant($name), "Wpsss_Library::$name exists");
    wpsss_assert($lib_ref->getConstant($name) === $val, "Wpsss_Library::$name value preserved");
}

$expected_methods = [
    '__construct' => 'public',
    'register' => 'public',
    'on_add_attachment' => 'public',
    'is_offloaded' => 'public',
    'is_main_only' => 'public',
    'set_main_only' => 'public',
    'fail_count' => 'public',
    'last_error' => 'public',
    'stats' => 'public',
    'offloaded_ids' => 'public',
    'pull_batch' => 'public',
    'failed_ids' => 'public',
    'pending_ids' => 'public',
    'offload_batch' => 'public',
    'queue_snapshot' => 'public',
    'budget_hit' => 'private',
    'run_lock_acquire' => 'public',
    'run_lock_release' => 'public',
    'arm_offload_cron' => 'public',
    'disarm_offload_cron' => 'public',
    'cron_offload_tick' => 'public',
    'query_ids' => 'private',
    'rewrite_posts' => 'public',
    'rewrite_value' => 'private',
];
foreach ($expected_methods as $method => $vis) {
    wpsss_assert($lib_ref->hasMethod($method), "Wpsss_Library::$method exists");
    if ($lib_ref->hasMethod($method)) {
        $m = $lib_ref->getMethod($method);
        $ok_vis = $vis === 'public' ? $m->isPublic() : $m->isPrivate();
        wpsss_assert($ok_vis, "Wpsss_Library::$method visibility is $vis");
    }
}

// 5. Verify wp_register_script / wp_enqueue_script dependency chain in class-wpsss-admin.php
$admin_src = (string) file_get_contents($root . '/includes/class-wpsss-admin.php');
wpsss_assert(strpos($admin_src, "'wenpai-admin-ui'") !== false, 'admin enqueue preserves wenpai-admin-ui dep');
wpsss_assert(strpos($admin_src, 'wp_register_script(') !== false, 'admin enqueue registers admin-parts scripts');
wpsss_assert(strpos($admin_src, "wp_enqueue_script('wpsss-admin'") !== false, 'admin enqueue enqueues wpsss-admin');
wpsss_assert(strpos($admin_src, "wp_localize_script('wpsss-admin', 'wpsssAdmin'") !== false, 'admin enqueue preserves wp_localize_script');
foreach ($js_parts as $rel) {
    wpsss_assert(strpos($admin_src, $rel) !== false, "admin enqueue references $rel");
}

if ($failed > 0) {
    fwrite(STDERR, $failed . " failed\n");
    exit(1);
}
echo "all passed\n";
