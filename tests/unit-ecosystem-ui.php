<?php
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

$GLOBALS['wpsss_test_filters'] = [];

if (!function_exists('add_filter')) {
    function add_filter($hook, $callback, $priority = 10, $accepted_args = 1)
    {
        $GLOBALS['wpsss_test_filters'][$hook][] = [
            'callback' => $callback,
            'priority' => $priority,
            'args' => $accepted_args,
        ];
        return true;
    }
}

if (!function_exists('apply_filters')) {
    function apply_filters($hook, $value, ...$args)
    {
        if (empty($GLOBALS['wpsss_test_filters'][$hook])) {
            return $value;
        }
        foreach ($GLOBALS['wpsss_test_filters'][$hook] as $entry) {
            $value = call_user_func_array($entry['callback'], array_merge([$value], $args));
        }
        return $value;
    }
}

if (!function_exists('admin_url')) {
    function admin_url($path = '')
    {
        return 'https://site.local/wp-admin/' . ltrim((string) $path, '/');
    }
}

if (!function_exists('add_query_arg')) {
    function add_query_arg($args, $url = '')
    {
        if (is_array($args)) {
            $sep = strpos((string) $url, '?') === false ? '?' : '&';
            return $url . $sep . http_build_query($args);
        }
        return (string) $url;
    }
}

require_once dirname(__DIR__) . '/includes/class-wpsss-options.php';
require_once dirname(__DIR__) . '/includes/class-wpsss-driver.php';
require_once dirname(__DIR__) . '/includes/drivers/class-wpsss-driver-aliyun-oss.php';
require_once dirname(__DIR__) . '/includes/class-wpsss-ecosystem.php';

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

// 1. Register hooks
$eco = new Wpsss_Ecosystem();
$eco->register();

wpsss_assert(isset($GLOBALS['wpsss_test_filters']['wenpai_site_diagnostics']), 'hooks wenpai_site_diagnostics');
wpsss_assert(isset($GLOBALS['wpsss_test_filters']['wpcy_service_status']), 'hooks wpcy_service_status');

// 2. Unconfigured state
update_option(Wpsss_Options::OPTION_KEY, [
    'driver' => Wpsss_Options::DRIVER_ALIYUN,
    'bucket' => '',
    'access_key_id' => '',
    'access_key_secret' => '',
    'keep_local' => '1',
]);

$diag_unconf = apply_filters('wenpai_site_diagnostics', [
    'wpmind' => ['slug' => 'wpmind', 'label' => '文派心思', 'version' => '1.0.0', 'summary' => 'ok'],
]);
wpsss_assert(isset($diag_unconf['wpmind']), 'diagnostics preserves sibling plugins');
wpsss_assert(isset($diag_unconf['wpsss']), 'diagnostics registers wpsss entry');
wpsss_assert(($diag_unconf['wpsss']['slug'] ?? '') === 'wpsss', 'diagnostics slug is wpsss');
wpsss_assert(($diag_unconf['wpsss']['plugin_name'] ?? '') === 'WPSSS', 'diagnostics plugin_name is WPSSS');
wpsss_assert(($diag_unconf['wpsss']['version'] ?? '') === WPSSS_VERSION, 'diagnostics version matches WPSSS_VERSION');
wpsss_assert(strpos((string) ($diag_unconf['wpsss']['summary'] ?? ''), '待配置') !== false, 'diagnostics summary reports 待配置 when unconfigured');

$svc_unconf = apply_filters('wpcy_service_status', [
    'ai' => ['state' => 'ok', 'summary' => 'online'],
], []);
wpsss_assert(isset($svc_unconf['ai']), 'service status preserves sibling keys');
wpsss_assert(isset($svc_unconf['storage']), 'service status registers storage key');
wpsss_assert(($svc_unconf['storage']['state'] ?? '') === 'warn', 'unconfigured storage state is warn');
wpsss_assert(($svc_unconf['storage']['pill'] ?? '') === '待配置', 'unconfigured storage pill is 待配置');
wpsss_assert(strpos((string) ($svc_unconf['storage']['action_url'] ?? ''), 'page=wpsss') !== false, 'storage action_url targets wpsss');
wpsss_assert(strpos((string) ($svc_unconf['storage']['action_url'] ?? ''), 'tab=settings') !== false, 'storage action_url targets settings tab');

// 3. Configured state + secret & bucket redaction check
$secret_ak = 'LTAI5tSecretKeyId9999';
$secret_sk = 'TopSecretValueDoNotLeak8888';
$secret_bucket = 'my-private-prod-bucket-42';

if (!function_exists('wpsss_is_available')) {
    function wpsss_is_available(): bool
    {
        $opts = Wpsss_Options::get();
        return trim((string) ($opts['bucket'] ?? '')) !== ''
            && trim((string) ($opts['access_key_id'] ?? '')) !== ''
            && trim((string) ($opts['access_key_secret'] ?? '')) !== '';
    }
}

update_option(Wpsss_Options::OPTION_KEY, [
    'driver' => Wpsss_Options::DRIVER_ALIYUN,
    'bucket' => $secret_bucket,
    'region' => 'oss-cn-hangzhou',
    'access_key_id' => $secret_ak,
    'access_key_secret' => $secret_sk,
    'custom_domain' => 'https://cdn.yoursite.cn',
    'url_access' => 'public',
    'keep_local' => '1',
]);

$diag_conf = apply_filters('wenpai_site_diagnostics', []);
$diag_summary = (string) ($diag_conf['wpsss']['summary'] ?? '');
wpsss_assert(strpos($diag_summary, '已连接') !== false, 'configured diagnostics summary reports 已连接');
wpsss_assert(strpos($diag_summary, '自定义域名') !== false, 'configured diagnostics summary includes access mode');
wpsss_assert(strpos($diag_summary, $secret_ak) === false, 'diagnostics summary omits access_key_id');
wpsss_assert(strpos($diag_summary, $secret_sk) === false, 'diagnostics summary omits access_key_secret');
wpsss_assert(strpos($diag_summary, $secret_bucket) === false, 'diagnostics summary omits real bucket name');

$svc_conf = apply_filters('wpcy_service_status', [], []);
$svc_summary = (string) ($svc_conf['storage']['summary'] ?? '');
wpsss_assert(($svc_conf['storage']['state'] ?? '') === 'ok', 'configured storage state is ok');
wpsss_assert(($svc_conf['storage']['pill'] ?? '') === '已连接', 'configured storage pill is 已连接');
wpsss_assert(strpos($svc_summary, $secret_ak) === false, 'service status omits access_key_id');
wpsss_assert(strpos($svc_summary, $secret_sk) === false, 'service status omits access_key_secret');
wpsss_assert(strpos($svc_summary, $secret_bucket) === false, 'service status omits real bucket name');

$card = $eco->diagnostics_card();
$card_blob = json_encode($card, JSON_UNESCAPED_UNICODE) ?: '';
wpsss_assert(!empty($card['items']) && is_array($card['items']), 'diagnostics_card includes items');
wpsss_assert(!empty($card['copy_text']), 'diagnostics_card includes copy_text');
wpsss_assert(strpos($card_blob, $secret_ak) === false, 'diagnostics_card omits access_key_id');
wpsss_assert(strpos($card_blob, $secret_sk) === false, 'diagnostics_card omits access_key_secret');
wpsss_assert(strpos($card_blob, $secret_bucket) === false, 'diagnostics_card omits real bucket name');

// 4. v0.15.0 UI upgrade invariants
$root = dirname(__DIR__);
wpsss_assert(trim((string) file_get_contents($root . '/lib/wenpai-admin-ui/VERSION')) === '0.15.0', 'vendored wenpai-admin-ui is 0.15.0');

$admin_php = (string) file_get_contents($root . '/includes/class-wpsss-admin.php');
wpsss_assert(strpos($admin_php, "'row_icon_style' => 'bare'") !== false, 'Shell enables row_icon_style => bare');

$help_php = (string) file_get_contents($root . '/templates/admin/tab-help.php');
wpsss_assert(strpos($help_php, 'Wenpai_Admin_UI::help_page(') !== false, 'tab-help uses Wenpai_Admin_UI::help_page()');

$settings_trait = (string) file_get_contents($root . '/includes/admin/trait-wpsss-admin-settings.php');
wpsss_assert(strpos($settings_trait, "'tip' =>") !== false, 'settings schema uses tip popovers');
wpsss_assert(strpos($settings_trait, '留空保存时保持不变') !== false, 'settings keeps secret leave-blank note');

$admin_css = (string) file_get_contents($root . '/assets/css/admin.css');
wpsss_assert(strpos($admin_css, '.wpsss-pill::before') === false, 'admin.css removes status dots on .wpsss-pill');

$defaults = Wpsss_Options::defaults();
wpsss_assert(($defaults['keep_local'] ?? '') === '1', 'keep_local default stays 1');

$plugin_php = (string) file_get_contents($root . '/includes/class-wpsss-plugin.php');
wpsss_assert(strpos($plugin_php, 'Wpsss_Ecosystem') !== false, 'Wpsss_Plugin::boot wires Wpsss_Ecosystem');

if ($failed > 0) {
    fwrite(STDERR, $failed . " failed\n");
    exit(1);
}
echo "all passed\n";
