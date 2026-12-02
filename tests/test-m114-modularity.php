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
$budgets = [
    'includes/class-wpsss-options.php' => 250,
    'includes/class-wpsss-cli.php' => 250,
    'includes/options/trait-wpsss-options-core.php' => 500,
    'includes/options/trait-wpsss-options-endpoints.php' => 500,
    'includes/options/trait-wpsss-options-regions.php' => 500,
    'includes/cli/trait-wpsss-cli-commands.php' => 500,
    'includes/cli/trait-wpsss-cli-transfer.php' => 500,
    'includes/cli/trait-wpsss-cli-doctor.php' => 500,
];

foreach ($budgets as $rel => $max_lines) {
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

// Ensure no non-vendor PHP file in includes/ exceeds 750 lines.
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/includes'));
$oversized = [];
foreach ($it as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $n = count(file($file->getPathname()) ?: []);
        if ($n > 750) {
            $oversized[] = str_replace($root . '/', '', $file->getPathname()) . " ({$n}L)";
        }
    }
}
wpsss_assert($oversized === [], 'no PHP file in includes/ exceeds 750L' . ($oversized ? ': ' . implode(', ', $oversized) : ''));

require_once $root . '/includes/class-wpsss-options.php';
require_once $root . '/includes/class-wpsss-cli.php';

wpsss_assert(class_exists('Wpsss_Options'), 'Wpsss_Options loaded');
wpsss_assert(class_exists('Wpsss_CLI'), 'Wpsss_CLI loaded');

$opt_ref = new ReflectionClass('Wpsss_Options');
$cli_ref = new ReflectionClass('Wpsss_CLI');

wpsss_assert($cli_ref->isFinal(), 'Wpsss_CLI remains final');

$opt_traits = $opt_ref->getTraitNames();
foreach (['Wpsss_Options_Core', 'Wpsss_Options_Endpoints', 'Wpsss_Options_Regions'] as $trait) {
    wpsss_assert(in_array($trait, $opt_traits, true), "Wpsss_Options uses $trait");
}

$expected_opt_consts = [
    'OPTION_KEY' => 'wpsss_options',
    'OWN_URL_FLAG' => 'wpsss_owns_upload_url_path',
    'DRIVER_ALIYUN' => 'aliyun-oss',
    'DRIVER_COS' => 'qcloud-cos',
    'DRIVER_KODO' => 'qiniu-kodo',
    'DRIVER_OBS' => 'huawei-obs',
    'DRIVER_TOS' => 'volc-tos',
    'DRIVER_S3' => 's3-compat',
    'DRIVER_GCS' => 'gcs',
];
foreach ($expected_opt_consts as $name => $val) {
    wpsss_assert($opt_ref->hasConstant($name), "Wpsss_Options::$name exists");
    wpsss_assert($opt_ref->getConstant($name) === $val, "Wpsss_Options::$name value preserved");
}

$expected_opt_methods = [
    'driver_ids', 'driver_groups', 's3_presets', 'defaults', 'get', 'sanitize',
    'setup_done_rows', 'default_path_style', 'default_region', 'uninstall_cleanup',
    'sync_upload_url_path', 'public_base', 'default_public_host', 'api_host',
    'runtime_warnings', 'sanitize_oss_signature', 'sanitize_oss_auth',
    'oss_sign_version', 'oss_sign_region', 'effective_s3_preset', 's3_endpoint',
    's3_force_path_style', 's3_signing_region', 's3_request_host', 's3_object_request',
    's3_build_request', 'kodo_upload_host', 'kodo_rs_host', 'regions', 'regions_for',
    'all_regions', 'apply_object_prefix', 'is_s3_family', 'site_modes',
    'sanitize_site_mode', 'sanitize_url_access', 'sanitize_signed_ttl',
    'sanitize_exclude_ext', 'sanitize_cache_control', 'object_cache_control',
    'export_public', 'supports_signed_get', 'driver_groups_for_mode',
    'region_is_overseas', 'grouped_regions', 'driver_help', 'bucket_help', 'admin_ui',
];
foreach ($expected_opt_methods as $method) {
    wpsss_assert($opt_ref->hasMethod($method), "Wpsss_Options::$method exists");
}

$cli_traits = $cli_ref->getTraitNames();
foreach (['Wpsss_CLI_Commands', 'Wpsss_CLI_Transfer', 'Wpsss_CLI_Doctor'] as $trait) {
    wpsss_assert(in_array($trait, $cli_traits, true), "Wpsss_CLI uses $trait");
}

$expected_cli_methods = [
    'status', 'probe', 'set', 'offload', 'pull', 'url', 'copy', 'rewrite',
    'doctor', 'read_env_file', 'parse_env_text', 'doctor_findings',
    'classify_anonymous_http', 'anonymous_read_message', 'doctor_report',
    'sample_offloaded_attachment_url', 'doctor_line_for_admin',
    'anonymous_read_message_for_admin', 'anonymous_http_status',
    'doctor_sample_public_url', 'upload', 'scan', 'diagnose', 'delete',
    'can_turn_off_keep_local', 'mask_key', 'mask',
];
foreach ($expected_cli_methods as $method) {
    wpsss_assert($cli_ref->hasMethod($method), "Wpsss_CLI::$method exists");
}

if ($failed > 0) {
    fwrite(STDERR, $failed . " failed\n");
    exit(1);
}
echo "all passed\n";
