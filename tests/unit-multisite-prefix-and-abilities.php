<?php
/**
 * G-WPMU-02 offline unit test suite:
 * - Multisite network shared bucket (`wpsss_network_options`), encrypted credentials & `allow_subsite_override`
 * - Automatic `sites/{blog_id}/` collision-prevention prefix, idempotency & Doctor `multisite_prefix_collision_risk`
 * - 4 dual-channel `wpsss/*` tools (WP 6.9+ Core Abilities API + `wpbee_connect_external_tools`)
 * - Fail-closed permissions (`manage_options`), `policy-update` `keep_local` redline & zero plaintext secret leakage
 */

declare(strict_types=1);

require __DIR__ . '/helpers/multisite-abilities-stubs.php';

$root = dirname(__DIR__);
$mock_driver = new Wpsss_Mock_Driver();
wpsss()->register_driver($mock_driver);

$failed = 0;
function wpsss_assert(bool $ok, string $label): void
{
    global $failed;
    if ($ok) {
        echo "ok  {$label}\n";
        return;
    }
    $failed++;
    fwrite(STDERR, "FAIL  {$label}\n");
}

// 1. Modularity <= 500L & No `Requires Plugins: mcp-adapter` Gate
$checked_files = [
    'wpsss.php',
    'includes/class-wpsss-plugin.php',
    'includes/class-wpsss-options.php',
    'includes/class-wpsss-library.php',
    'includes/options/trait-wpsss-options-core.php',
    'includes/options/trait-wpsss-options-regions.php',
    'includes/options/trait-wpsss-options-network.php',
    'includes/options/trait-wpsss-options-multisite.php',
    'includes/offload/trait-wpsss-offload-pull.php',
    'includes/offload/trait-wpsss-offload-rewrite.php',
    'includes/offload/trait-wpsss-offload-upload.php',
    'includes/cli/trait-wpsss-cli-doctor.php',
    'includes/class-wpsss-abilities.php',
    'includes/abilities/trait-wpsss-abilities-definitions.php',
    'includes/abilities/trait-wpsss-abilities-executors.php',
    'tests/helpers/multisite-abilities-stubs.php',
    'tests/unit-multisite-prefix-and-abilities.php',
];
foreach ($checked_files as $rel) {
    $full = $root . '/' . $rel;
    $lines = count(file($full) ?: []);
    wpsss_assert($lines <= 500, "{$rel} <= 500 lines ({$lines}L)");
}
$plugin_header = (string) file_get_contents($root . '/wpsss.php');
wpsss_assert(stripos($plugin_header, 'mcp-adapter') === false, 'wpsss.php never declares Requires Plugins: mcp-adapter');

// 2. Single-Site Zero Regression
$GLOBALS['wpsss_ms'] = false;
$GLOBALS['wpsss_blog_id'] = 1;
$GLOBALS['wpsss_site_options_store'][Wpsss_Options::NETWORK_OPTION_KEY] = [
    'enabled' => '1',
    'bucket' => 'network-ignored-in-single',
];
$GLOBALS['wpsss_options_store'][Wpsss_Options::OPTION_KEY] = [
    'driver' => 'aliyun-oss',
    'bucket' => 'wenpai-wpsss-test',
    'region' => 'oss-cn-hangzhou',
    'access_key_id' => 'SINGLE_AK_ID_999',
    'access_key_secret' => 'SINGLE_SK_SECRET_999',
    'keep_local' => '1',
    'object_prefix' => '',
];
$single_opts = Wpsss_Options::get();
wpsss_assert($single_opts['bucket'] === 'wenpai-wpsss-test', 'single-site ignores network_options');
wpsss_assert(Wpsss_Options::effective_object_prefix($single_opts) === '', 'single-site empty prefix unchanged');
wpsss_assert(Wpsss_Options::apply_object_prefix('2026/12/hero.jpg', $single_opts) === '2026/12/hero.jpg', 'single-site object key has no sites/1/');

// 3. Multisite Network Shared Bucket, Encrypted Credentials & Subsite Override
$raw_secret = 'UltraSecretKey#2026_DoNotLeak!';
$raw_ak = 'LTAI5tMultisiteKey8888';
$cipher = Wpsss_Options::encrypt_secret($raw_secret);
wpsss_assert(Wpsss_Options::is_encrypted_secret($cipher), 'encrypt_secret produces enc:v1: ciphertext');
wpsss_assert(strpos($cipher, $raw_secret) === false, 'ciphertext never contains plaintext secret');
wpsss_assert(Wpsss_Options::encrypt_secret($cipher) === $cipher, 'encrypt_secret is idempotent');
wpsss_assert(Wpsss_Options::decrypt_secret($cipher) === $raw_secret, 'decrypt_secret restores exact secret');
wpsss_assert(Wpsss_Options::decrypt_secret($cipher . 'ff') === '', 'decrypt_secret fails closed on tampered payload');

$GLOBALS['wpsss_ms'] = true;
$GLOBALS['wpsss_blog_id'] = 2;
$GLOBALS['wpsss_options_store'] = [];
$GLOBALS['wpsss_site_options_store'] = [];

Wpsss_Options::save_network_options([
    'enabled' => '1',
    'allow_subsite_override' => '0',
    'driver' => 'aliyun-oss',
    'bucket' => 'wenpai-wpsss-test',
    'region' => 'oss-cn-shanghai',
    'cdn_domain' => 'https://cdn-net.wenpai.test/',
    'access_key_id' => $raw_ak,
    'access_key_secret' => $raw_secret,
]);

$stored_net_raw = get_site_option(Wpsss_Options::NETWORK_OPTION_KEY, []);
wpsss_assert(strpos((string) json_encode($stored_net_raw), $raw_secret) === false, 'stored wpsss_network_options has zero plaintext secret');
wpsss_assert(Wpsss_Options::is_encrypted_secret((string) ($stored_net_raw['access_key_secret'] ?? '')), 'network secret persisted encrypted');

$GLOBALS['wpsss_options_store'][Wpsss_Options::OPTION_KEY] = [
    'bucket' => 'rogue-subsite-bucket',
    'custom_domain' => 'https://rogue.example.test',
];
$resolved_locked = Wpsss_Options::get();
wpsss_assert($resolved_locked['bucket'] === 'wenpai-wpsss-test', 'locked network bucket enforced over subsite');
wpsss_assert($resolved_locked['custom_domain'] === 'https://cdn-net.wenpai.test', 'locked network CDN domain enforced');
wpsss_assert($resolved_locked['access_key_secret'] === $raw_secret, 'runtime decrypts network secret for driver');

$subsite_sanitized = Wpsss_Options::sanitize(['woo_policy' => 'private', 'keep_local' => '1']);
wpsss_assert($subsite_sanitized['access_key_secret'] === '', 'subsite sanitize never copies network secret to subsite option');

Wpsss_Options::save_network_options([
    'enabled' => '1',
    'allow_subsite_override' => '1',
    'driver' => 'aliyun-oss',
    'bucket' => 'wenpai-wpsss-test',
    'region' => 'oss-cn-shanghai',
    'cdn_domain' => 'https://cdn-net.wenpai.test',
]);
$GLOBALS['wpsss_options_store'][Wpsss_Options::OPTION_KEY] = [
    'custom_domain' => 'https://sub2-cdn.wenpai.test',
];
$inherited_override = Wpsss_Options::get();
wpsss_assert($inherited_override['bucket'] === 'wenpai-wpsss-test', 'allow_subsite_override=1 inherits network bucket when unset');
wpsss_assert($inherited_override['custom_domain'] === 'https://sub2-cdn.wenpai.test', 'allow_subsite_override=1 allows subsite custom_domain');
wpsss_assert($inherited_override['access_key_secret'] === $raw_secret, 'same-bucket subsite keeps network credentials');

$GLOBALS['wpsss_options_store'][Wpsss_Options::OPTION_KEY] = [
    'bucket' => 'foreign-untrusted-bucket',
];
$hijack_attempt = Wpsss_Options::get();
wpsss_assert($hijack_attempt['access_key_secret'] === '' && $hijack_attempt['access_key_id'] === '', 'changing bucket strips network credentials to prevent exfiltration');

// 4. Hard `sites/{blog_id}/` Collision-Prevention & Idempotency
$GLOBALS['wpsss_options_store'] = [];
$GLOBALS['wpsss_blog_id'] = 2;
$ms_opts = Wpsss_Options::get();

wpsss_assert(Wpsss_Options::effective_object_prefix($ms_opts) === 'sites/2', 'blog_id=2 auto-injects sites/2 effective prefix');
wpsss_assert(Wpsss_Options::apply_object_prefix('2026/12/banner.jpg', $ms_opts) === 'sites/2/2026/12/banner.jpg', 'blog_id=2 injects sites/2/ into object key');
wpsss_assert(Wpsss_Options::apply_object_prefix('sites/2/2026/12/banner.jpg', $ms_opts) === 'sites/2/2026/12/banner.jpg', 'apply_object_prefix is idempotent on sites/2/');
wpsss_assert(Wpsss_Options::apply_object_prefix('sites/2/sites/2/2026/12/banner.jpg', $ms_opts) === 'sites/2/2026/12/banner.jpg', 'collapses duplicate sites/2/sites/2/');
wpsss_assert(Wpsss_Options::apply_object_prefix('2026/12/banner.jpg', array_merge($ms_opts, ['object_prefix' => 'sites/2'])) === 'sites/2/2026/12/banner.jpg', 'configured object_prefix=sites/2 does not double');
wpsss_assert(Wpsss_Options::apply_object_prefix('2026/12/banner.jpg', array_merge($ms_opts, ['object_prefix' => 'corp'])) === 'corp/sites/2/2026/12/banner.jpg', 'custom prefix composes corp/sites/2/');
wpsss_assert(Wpsss_Options::apply_object_prefix('sites/2/2026/12/banner.jpg', array_merge($ms_opts, ['object_prefix' => 'corp'])) === 'corp/sites/2/2026/12/banner.jpg', 'custom prefix + pre-prefixed key does not double sites/2/');
wpsss_assert(Wpsss_Options::apply_object_prefix('2026/12/banner.jpg', array_merge($ms_opts, ['object_prefix' => 'sites/20'])) === 'sites/20/sites/2/2026/12/banner.jpg', 'sites/20 boundary does not false-match blog_id=2');
wpsss_assert(Wpsss_Offload::local_rel_from_object_key('sites/2/2026/12/banner.jpg', $ms_opts) === '2026/12/banner.jpg', 'local_rel_from_object_key strips sites/2/');
wpsss_assert(Wpsss_Offload::key_fits_current_prefix('sites/2/2026/12/banner.jpg', $ms_opts) === true, 'key_fits_current_prefix accepts sites/2/ key');
wpsss_assert(Wpsss_Offload::key_fits_current_prefix('2026/12/banner.jpg', $ms_opts) === false, 'key_fits_current_prefix flags unprefixed key on blog_id=2');

$tmp_base = sys_get_temp_dir() . '/wpsss-ms-test-' . getmypid();
@mkdir($tmp_base . '/sites/2/2026/12', 0777, true);
@mkdir($tmp_base . '/sites/3/2026/12', 0777, true);
$f2 = $tmp_base . '/sites/2/2026/12/same.jpg';
$f3 = $tmp_base . '/sites/3/2026/12/same.jpg';
file_put_contents($f2, 'blog2');
file_put_contents($f3, 'blog3');

$mock_driver->puts = [];
$GLOBALS['wpsss_blog_id'] = 2;
$GLOBALS['wpsss_upload_dir'] = ['basedir' => $tmp_base . '/sites/2', 'baseurl' => 'https://example.test/wp-content/uploads/sites/2'];
wpsss()->offload()->put_local_file($f2, 'image/jpeg');

$GLOBALS['wpsss_blog_id'] = 3;
$GLOBALS['wpsss_upload_dir'] = ['basedir' => $tmp_base . '/sites/3', 'baseurl' => 'https://example.test/wp-content/uploads/sites/3'];
wpsss()->offload()->put_local_file($f3, 'image/jpeg');

wpsss_assert(count($mock_driver->puts) === 2, 'both subsite uploads reached shared bucket');
wpsss_assert(($mock_driver->puts[0]['key'] ?? '') === 'sites/2/2026/12/same.jpg', 'blog 2 stored under sites/2/2026/12/same.jpg');
wpsss_assert(($mock_driver->puts[1]['key'] ?? '') === 'sites/3/2026/12/same.jpg', 'blog 3 stored under sites/3/2026/12/same.jpg');
@unlink($f2);
@unlink($f3);

$GLOBALS['wpsss_blog_id'] = 1;
wpsss_assert(Wpsss_Options::apply_object_prefix('2026/12/root.jpg', Wpsss_Options::get()) === '2026/12/root.jpg', 'blog_id=1 keeps root when force_multisite_prefix=0');
wpsss_assert(Wpsss_Options::apply_object_prefix('2026/12/root.jpg', array_merge(Wpsss_Options::get(), ['force_multisite_prefix' => '1'])) === 'sites/1/2026/12/root.jpg', 'blog_id=1 injects sites/1/ when force_multisite_prefix=1');

// 5. Dual-Channel Registration & Schema Validation of 4 `wpsss/*` Tools
$GLOBALS['wpsss_blog_id'] = 2;
Wpsss_Abilities::init();
Wpsss_Abilities::register_category();
Wpsss_Abilities::register_abilities();

wpsss_assert(wp_has_ability_category('wpsss'), 'WP Core ability category "wpsss" registered');
$expected_tools = [
    'wpsss/status' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
    'wpsss/doctor' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
    'wpsss/offload-queue' => ['readonly' => false, 'destructive' => false, 'idempotent' => false],
    'wpsss/policy-update' => ['readonly' => false, 'destructive' => true, 'idempotent' => false],
];

$wpbee_tools = apply_filters('wpbee_connect_external_tools', [
    'other/keep' => ['name' => 'other/keep', 'label' => 'Sibling'],
]);
wpsss_assert(isset($wpbee_tools['other/keep']), 'wpbee_connect_external_tools preserves sibling tools');

foreach ($expected_tools as $name => $ann) {
    wpsss_assert(wp_has_ability($name), "Core ability registered: {$name}");
    $core_ab = $GLOBALS['wpsss_registered_abilities'][$name];
    wpsss_assert(($core_ab['category'] ?? '') === 'wpsss' && !empty($core_ab['meta']['show_in_rest']), "Core ability meta valid: {$name}");
    wpsss_assert(($core_ab['meta']['annotations'] ?? []) === $ann, "Core ability annotations match: {$name}");

    wpsss_assert(isset($wpbee_tools[$name]), "WPBee external tool exposed & keyed by name: {$name}");
    $ext = $wpbee_tools[$name];
    wpsss_assert(
        ($ext['category'] ?? '') === 'wpsss'
        && is_string($ext['label'] ?? null) && $ext['label'] !== ''
        && is_string($ext['description'] ?? null) && $ext['description'] !== ''
        && ($ext['input_schema']['type'] ?? '') === 'object'
        && ($ext['input_schema']['additionalProperties'] ?? null) === false
        && ($ext['annotations'] ?? []) === $ann
        && is_callable($ext['permission_callback'] ?? null)
        && is_callable($ext['execute_callback'] ?? null),
        "WPBee external tool contract valid: {$name}"
    );
}
$policy_props = array_keys($wpbee_tools['wpsss/policy-update']['input_schema']['properties'] ?? []);
wpsss_assert(!in_array('keep_local', $policy_props, true) && !in_array('access_key_secret', $policy_props, true), 'policy-update schema excludes keep_local and secrets');

// 6. Unauthorized User Rejection (`manage_options` Fail-Closed)
$GLOBALS['wpsss_can_manage_options'] = false;
foreach (array_keys($expected_tools) as $name) {
    $tool = $wpbee_tools[$name];
    wpsss_assert(call_user_func($tool['permission_callback'], []) === false, "unauthorized permission_callback rejected: {$name}");
    $exec_res = call_user_func($tool['execute_callback'], []);
    wpsss_assert(is_wp_error($exec_res) && $exec_res->get_error_code() === 'wpsss_forbidden', "unauthorized execute_callback fail-closed: {$name}");
}

// 7. Authorized Execution, Doctor Collision Detection, Queue & Policy Redlines
$GLOBALS['wpsss_can_manage_options'] = true;
$GLOBALS['wpsss_posts_mock'] = [201, 202, 203];
$GLOBALS['wpsss_post_meta_mock'] = [
    201 => ['_wpsss_offloaded' => '1', '_wpsss_key' => 'sites/2/2026/12/ok.jpg', '_url' => 'https://cdn-net.wenpai.test/sites/2/2026/12/ok.jpg', '_attached_file' => $f2],
    202 => ['_wpsss_offloaded' => '', '_url' => 'https://example.test/wp-content/uploads/sites/2/2026/12/p1.jpg'],
    203 => ['_wpsss_offloaded' => '', '_url' => 'https://example.test/wp-content/uploads/sites/2/2026/12/p2.jpg'],
];

$status = Wpsss_Abilities::execute_status([]);
$status_json = (string) json_encode($status);
wpsss_assert(is_array($status) && $status['driver'] === 'aliyun-oss' && $status['bucket'] === 'wenpai-wpsss-test', 'status returns driver and bucket');
wpsss_assert($status['effective_prefix'] === 'sites/2' && $status['multisite_isolated'] === true, 'status reports multisite sites/2 isolation');
wpsss_assert(strpos($status_json, $raw_secret) === false && strpos($status_json, $cipher) === false && strpos($status_json, $raw_ak) === false, 'status leaks zero plaintext/encrypted secrets or AK');

$doc_ok = Wpsss_Abilities::execute_doctor(['scan_limit' => 20]);
wpsss_assert($doc_ok['healthy'] === true && $doc_ok['multisite_prefix_collision_risk'] === false, 'doctor healthy on properly isolated blog_id=2');
wpsss_assert(strpos((string) json_encode($doc_ok), $raw_secret) === false, 'doctor leaks zero secrets');

$GLOBALS['wpsss_post_meta_mock'][201]['_wpsss_key'] = '2026/12/legacy-unprefixed.jpg';
$doc_mismatch = Wpsss_Abilities::execute_doctor(['scan_limit' => 20]);
wpsss_assert($doc_mismatch['multisite_prefix_collision_risk'] === true && ($doc_mismatch['checks']['prefix_mismatch']['mismatch_count'] ?? 0) === 1, 'doctor flags multisite_prefix_collision_risk on unprefixed attachment');
$GLOBALS['wpsss_post_meta_mock'][201]['_wpsss_key'] = 'sites/2/2026/12/ok.jpg';

$cross_blog_check = Wpsss_Options::check_multisite_prefix_collision(array_merge(Wpsss_Options::get(), ['object_prefix' => 'sites/3']), 2);
wpsss_assert($cross_blog_check['risk'] === true && $cross_blog_check['code'] === 'cross_blog_prefix', 'doctor detects cross_blog_prefix sites/3 on blog_id=2');

$GLOBALS['wpsss_scheduled'] = [];
$q_dry = Wpsss_Abilities::execute_offload_queue(['limit' => 500]);
wpsss_assert($q_dry['dry_run'] === true && $q_dry['queued'] === false && $q_dry['limit'] === 200, 'offload-queue defaults dry_run=true and caps limit at 200');
wpsss_assert($q_dry['candidate_ids'] === [202, 203] && $GLOBALS['wpsss_scheduled'] === [], 'offload-queue dry_run does not arm cron');

$q_run = Wpsss_Abilities::execute_offload_queue(['limit' => 1, 'dry_run' => false]);
wpsss_assert($q_run['dry_run'] === false && $q_run['queued'] === true && $q_run['queued_ids'] === [202], 'offload-queue dry_run=false enqueues bounded batch');
wpsss_assert(isset($GLOBALS['wpsss_scheduled'][Wpsss_Library::CRON_HOOK]), 'offload-queue dry_run=false arms async offload cron');

$forbid_keep_false = Wpsss_Abilities::execute_policy_update(['keep_local' => false, 'dry_run' => false]);
wpsss_assert(is_wp_error($forbid_keep_false) && $forbid_keep_false->get_error_code() === 'wpsss_keep_local_protected', 'policy-update blocks keep_local=false');
$forbid_keep_zero = Wpsss_Abilities::execute_policy_update(['keep_local' => '0', '_allow_no_local' => '1', 'dry_run' => false]);
wpsss_assert(is_wp_error($forbid_keep_zero) && $forbid_keep_zero->get_error_code() === 'wpsss_keep_local_protected', 'policy-update blocks keep_local=0 even with _allow_no_local');
$forbid_secret = Wpsss_Abilities::execute_policy_update(['access_key_secret' => 'hack', 'dry_run' => false]);
wpsss_assert(is_wp_error($forbid_secret) && $forbid_secret->get_error_code() === 'wpsss_policy_field_forbidden', 'policy-update blocks access_key_secret modification');
wpsss_assert(Wpsss_Options::get()['keep_local'] === '1', 'keep_local remains 1 after blocked attempts');

$pol_preview = Wpsss_Abilities::execute_policy_update([
    'object_prefix' => 'shop-assets/',
    'cdn_domain' => 'https://shop2-cdn.wenpai.test/',
    'woo_policy' => 'private',
    'auto_offload' => false,
]);
wpsss_assert($pol_preview['dry_run'] === true && $pol_preview['applied'] === false, 'policy-update defaults to dry_run=true');
wpsss_assert(($pol_preview['after']['effective_prefix'] ?? '') === 'shop-assets/sites/2', 'policy-update preview preserves sites/2 in effective_prefix');
wpsss_assert(isset($pol_preview['diff']['woo_policy']) && isset($pol_preview['diff']['auto_offload']), 'policy-update preview computes diff');
wpsss_assert(Wpsss_Options::get()['woo_policy'] === 'exclude', 'policy-update dry_run does not mutate saved options');

$pol_apply = Wpsss_Abilities::execute_policy_update([
    'object_prefix' => 'shop-assets/',
    'cdn_domain' => 'https://shop2-cdn.wenpai.test/',
    'woo_policy' => 'private',
    'auto_offload' => false,
    'dry_run' => false,
]);
$pol_json = (string) json_encode($pol_apply);
wpsss_assert($pol_apply['dry_run'] === false && $pol_apply['applied'] === true, 'policy-update applies when dry_run=false');
$after_opts = Wpsss_Options::get();
wpsss_assert(
    $after_opts['object_prefix'] === 'shop-assets'
    && $after_opts['custom_domain'] === 'https://shop2-cdn.wenpai.test'
    && $after_opts['woo_policy'] === 'private'
    && $after_opts['auto_offload'] === '0'
    && $after_opts['keep_local'] === '1',
    'policy-update saves whitelisted fields while preserving keep_local=1'
);
$saved_subsite_raw = get_option(Wpsss_Options::OPTION_KEY, []);
wpsss_assert(($saved_subsite_raw['access_key_secret'] ?? '') === '', 'policy-update never copies network secret to subsite option table');
wpsss_assert(strpos($pol_json, $raw_secret) === false && strpos($pol_json, $cipher) === false, 'policy-update output contains zero secrets');

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
