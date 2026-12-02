<?php

declare(strict_types=1);

require __DIR__ . '/wp-stubs.php';

$failed = 0;
function wpsss_assert(bool $cond, string $label): void
{
    global $failed;
    if ($cond) {
        echo "ok  {$label}\n";
    } else {
        echo "FAIL  {$label}\n";
        $failed++;
    }
}

$root = dirname(__DIR__);

$main_files = [
    'includes/class-wpsss-admin.php',
    'includes/class-wpsss-offload.php',
];

$trait_files = [
    'includes/admin/trait-wpsss-admin-transfer.php',
    'includes/admin/trait-wpsss-admin-tools.php',
    'includes/admin/trait-wpsss-admin-settings.php',
    'includes/offload/trait-wpsss-offload-upload.php',
    'includes/offload/trait-wpsss-offload-rewrite.php',
    'includes/offload/trait-wpsss-offload-pull.php',
];

// 1. Line-count budgets, ABSPATH guard, zero eval(, and php -l syntax check
foreach ($main_files as $rel) {
    $path = $root . '/' . $rel;
    wpsss_assert(is_file($path), $rel . ' exists');
    $src = (string) file_get_contents($path);
    $lines = count(file($path));
    wpsss_assert($lines <= 300, $rel . ' <= 300L (actual: ' . $lines . 'L)');
    wpsss_assert(strpos($src, "defined('ABSPATH')") !== false, $rel . ' keeps ABSPATH guard');
    wpsss_assert(preg_match('/\beval\s*\(/', $src) === 0, $rel . ' has no eval()');

    $out = [];
    $rc = 0;
    exec('php -l ' . escapeshellarg($path) . ' 2>&1', $out, $rc);
    wpsss_assert($rc === 0, $rel . ' passes php -l');
}

foreach ($trait_files as $rel) {
    $path = $root . '/' . $rel;
    wpsss_assert(is_file($path), $rel . ' exists');
    $src = (string) file_get_contents($path);
    $lines = count(file($path));
    wpsss_assert($lines <= 480, $rel . ' <= 480L (actual: ' . $lines . 'L)');
    wpsss_assert(strpos($src, "defined('ABSPATH')") !== false, $rel . ' keeps ABSPATH guard');
    wpsss_assert(preg_match('/\beval\s*\(/', $src) === 0, $rel . ' has no eval()');

    $out = [];
    $rc = 0;
    exec('php -l ' . escapeshellarg($path) . ' 2>&1', $out, $rc);
    wpsss_assert($rc === 0, $rel . ' passes php -l');
}

// 2. Class loading & Reflection checks
require_once $root . '/includes/class-wpsss-admin.php';
require_once $root . '/includes/class-wpsss-offload.php';

wpsss_assert(class_exists('Wpsss_Admin'), 'Wpsss_Admin loaded');
wpsss_assert(class_exists('Wpsss_Offload'), 'Wpsss_Offload loaded');

$admin_rc = new ReflectionClass('Wpsss_Admin');
wpsss_assert($admin_rc->isFinal(), 'Wpsss_Admin remains final');
$admin_traits = $admin_rc->getTraitNames();
foreach (['Wpsss_Admin_Transfer', 'Wpsss_Admin_Tools', 'Wpsss_Admin_Settings'] as $t) {
    wpsss_assert(in_array($t, $admin_traits, true), 'Wpsss_Admin uses ' . $t);
}
foreach ([
    'register', 'enqueue', 'render', 'after_options_redirect',
    'handle_probe', 'handle_offload', 'handle_offload_tick', 'handle_pull_tick', 'handle_pull', 'handle_rewrite',
    'handle_scan', 'handle_diagnose', 'handle_export', 'handle_setup', 'redirect_tools', 'run_offload_slice',
    'getFramework', 'register_settings_framework', 'settingsSchema', 'inspectAction', 'inspect_core',
] as $m) {
    wpsss_assert($admin_rc->hasMethod($m), 'Wpsss_Admin::' . $m . ' exists');
}

$offload_rc = new ReflectionClass('Wpsss_Offload');
$offload_traits = $offload_rc->getTraitNames();
foreach (['Wpsss_Offload_Upload', 'Wpsss_Offload_Rewrite', 'Wpsss_Offload_Pull'] as $t) {
    wpsss_assert(in_array($t, $offload_traits, true), 'Wpsss_Offload uses ' . $t);
}
wpsss_assert($offload_rc->hasConstant('PRIVATE_DIRS'), 'Wpsss_Offload::PRIVATE_DIRS exists');
wpsss_assert(Wpsss_Offload::PRIVATE_DIRS === ['woocommerce_uploads'], 'Wpsss_Offload::PRIVATE_DIRS value preserved');
foreach ([
    'register', 'should_put_path', 'is_denied_path', 'rename_file',
    'on_handle_upload', 'on_generate_metadata', 'offload_attachment', 'on_delete_attachment',
    'rewrite_intermediate', 'rewrite_image_downsize', 'rewrite_url', 'rewrite_srcset', 'unique_filename_in_bucket',
    'filter_attached_file', 'rewrite_content', 'rewrite_rest_attachment', 'strip_media_cache_buster',
    'put_local_file', 'sanitize_on_exist', 'key_is_excluded_dir', 'sidecar_path', 'plan_pull', 'pull_attachment',
    'attachment_object_keys', 'attachment_primary_key',
] as $m) {
    wpsss_assert($offload_rc->hasMethod($m), 'Wpsss_Offload::' . $m . ' exists');
}

if ($failed > 0) {
    fwrite(STDERR, $failed . " failed\n");
    exit(1);
}
echo "all passed\n";
