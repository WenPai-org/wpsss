<?php
/**
 * Offline unit tests for WPSSS Golden Template rollout (Wave S3-B Lane 2):
 * - Multisite M1 (MultisiteOptionStore, lock tamper guard, hide-subsite-menu, wp_delete_site cleanup)
 * - SuiteRegistrar + D-54 Opt-In Telemetry (UsageBeacon default OFF, zero secrets/PII, white-label suppression)
 * - Standard Demo-Data Fixture Pack (DEMO-STD-2026-21: empty/demo/error/multisite, prod guard, idempotent backup, zero-residue reset)
 * - Declarative .tushuo/wpsss.json (real DOM selectors + credential masks) & <=500L/320L modularity budgets.
 */

declare(strict_types=1);

$php_issues = [];
set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline) use (&$php_issues): bool {
    $php_issues[] = sprintf('[%d] %s (%s:%d)', $errno, $errstr, basename($errfile), $errline);
    return true;
});

$root = dirname(__DIR__);
$tmp_base = sys_get_temp_dir() . '/wpsss-golden-tests-' . getmypid();
$content = $tmp_base . '/wp-content';
if (!is_dir($content)) {
    mkdir($content, 0777, true);
}

define('ABSPATH', $tmp_base . '/');
define('WP_CONTENT_DIR', $content);
define('WP_PLUGIN_DIR', dirname($root));
define('WPSSS_VERSION', '0.9.3');
define('WPSSS_FILE', $root . '/wpsss.php');
define('WPSSS_DIR', $root . '/');
define('MINUTE_IN_SECONDS', 60);
define('DAY_IN_SECONDS', 86400);
define('WENPAI_CORE_UNIT_TEST', true);

$manifest = json_decode((string) file_get_contents($root . '/wenpai-plugin.json'), true);
define('WPSSS_PRODUCT_URL', (string) ($manifest['urls']['home'] ?? ''));
define('WPSSS_DOCS_URL', (string) ($manifest['urls']['docs'] ?? ''));
define('WPSSS_SUPPORT_URL', (string) ($manifest['urls']['support'] ?? ''));

$wp_version = '6.8';

if (!class_exists('WP_Error', false)) {
    class WP_Error
    {
        private string $code;
        private string $message;
        private $data;
        public function __construct($code = '', $message = '', $data = '')
        {
            $this->code = (string) $code;
            $this->message = (string) $message;
            $this->data = $data;
        }
        public function get_error_code(): string { return $this->code; }
        public function get_error_message(): string { return $this->message; }
        public function get_error_data() { return $this->data; }
    }
}

$GLOBALS['wpsss_gt'] = [
    'blog_options' => [1 => [], 2 => []],
    'site_options' => [],
    'transients' => [],
    'filters' => [],
    'actions' => [],
    'crons' => [],
    'options_pages' => [],
    'submenus' => [],
    'is_multisite' => false,
    'is_network' => false,
    'current_blog' => 1,
    'blog_stack' => [],
    'env_type' => 'local',
    'caps' => [
        'manage_options' => true,
        'manage_network_options' => true,
    ],
    'sites' => [
        1 => (object) ['blog_id' => 1, 'domain' => 'main.invalid', 'path' => '/'],
        2 => (object) ['blog_id' => 2, 'domain' => 'sub.invalid', 'path' => '/'],
    ],
];

function is_wp_error($thing): bool { return $thing instanceof WP_Error; }
function wp_get_environment_type(): string { return (string) $GLOBALS['wpsss_gt']['env_type']; }
function is_multisite(): bool { return (bool) $GLOBALS['wpsss_gt']['is_multisite']; }
function is_network_admin(): bool { return (bool) $GLOBALS['wpsss_gt']['is_network']; }
function get_current_blog_id(): int { return (int) $GLOBALS['wpsss_gt']['current_blog']; }
function get_current_user_id(): int { return 1; }
function get_site($blog_id) { return $GLOBALS['wpsss_gt']['sites'][(int) $blog_id] ?? null; }
function get_sites($args = []): array { unset($args); return array_values($GLOBALS['wpsss_gt']['sites']); }
function switch_to_blog($blog_id): bool {
    $GLOBALS['wpsss_gt']['blog_stack'][] = $GLOBALS['wpsss_gt']['current_blog'];
    $GLOBALS['wpsss_gt']['current_blog'] = (int) $blog_id;
    if (!isset($GLOBALS['wpsss_gt']['blog_options'][(int) $blog_id])) {
        $GLOBALS['wpsss_gt']['blog_options'][(int) $blog_id] = [];
    }
    return true;
}
function restore_current_blog(): bool {
    $prev = array_pop($GLOBALS['wpsss_gt']['blog_stack']);
    if ($prev !== null) {
        $GLOBALS['wpsss_gt']['current_blog'] = (int) $prev;
    }
    return true;
}
function get_option($name, $default = false) {
    $bid = get_current_blog_id();
    return array_key_exists($name, $GLOBALS['wpsss_gt']['blog_options'][$bid])
        ? $GLOBALS['wpsss_gt']['blog_options'][$bid][$name]
        : $default;
}
function update_option($name, $value, $autoload = null): bool {
    unset($autoload);
    $bid = get_current_blog_id();
    $old = $GLOBALS['wpsss_gt']['blog_options'][$bid][$name] ?? false;
    $value = apply_filters('pre_update_option_' . $name, $value, $old, $name);
    $GLOBALS['wpsss_gt']['blog_options'][$bid][$name] = $value;
    return true;
}
function delete_option($name): bool {
    $bid = get_current_blog_id();
    unset($GLOBALS['wpsss_gt']['blog_options'][$bid][$name]);
    return true;
}
function delete_blog_option($blog_id, $name): bool {
    unset($GLOBALS['wpsss_gt']['blog_options'][(int) $blog_id][$name]);
    return true;
}
function get_site_option($name, $default = false) {
    return array_key_exists($name, $GLOBALS['wpsss_gt']['site_options'])
        ? $GLOBALS['wpsss_gt']['site_options'][$name]
        : $default;
}
function update_site_option($name, $value): bool {
    $GLOBALS['wpsss_gt']['site_options'][$name] = $value;
    return true;
}
function delete_site_option($name): bool {
    unset($GLOBALS['wpsss_gt']['site_options'][$name]);
    return true;
}
function get_transient($k) { return $GLOBALS['wpsss_gt']['transients'][$k] ?? false; }
function set_transient($k, $v, $ttl = 0): bool { unset($ttl); $GLOBALS['wpsss_gt']['transients'][$k] = $v; return true; }
function delete_transient($k): bool { unset($GLOBALS['wpsss_gt']['transients'][$k]); return true; }
function current_user_can($cap): bool { return !empty($GLOBALS['wpsss_gt']['caps'][$cap]); }
function is_super_admin(): bool { return !empty($GLOBALS['wpsss_gt']['caps']['manage_network_options']); }
function add_filter($tag, $cb, $priority = 10, $accepted_args = 1): bool {
    $GLOBALS['wpsss_gt']['filters'][$tag][$priority][] = [$cb, $accepted_args];
    return true;
}
function remove_filter($tag, $cb, $priority = 10): bool {
    if (empty($GLOBALS['wpsss_gt']['filters'][$tag][$priority])) {
        return false;
    }
    foreach ($GLOBALS['wpsss_gt']['filters'][$tag][$priority] as $i => $item) {
        if ($item[0] === $cb) {
            unset($GLOBALS['wpsss_gt']['filters'][$tag][$priority][$i]);
        }
    }
    return true;
}
function remove_action($tag, $cb, $priority = 10): bool { return remove_filter($tag, $cb, $priority); }
function apply_filters($tag, $value, ...$args) {
    if (empty($GLOBALS['wpsss_gt']['filters'][$tag])) {
        return $value;
    }
    $buckets = $GLOBALS['wpsss_gt']['filters'][$tag];
    ksort($buckets);
    foreach ($buckets as $callbacks) {
        foreach ($callbacks as $item) {
            $call_args = array_merge([$value], $args);
            $value = call_user_func_array($item[0], array_slice($call_args, 0, max(1, (int) $item[1])));
        }
    }
    return $value;
}
function add_action($tag, $cb, $priority = 10, $accepted_args = 1): bool {
    $GLOBALS['wpsss_gt']['actions'][$tag][$priority][] = [$cb, $accepted_args];
    return add_filter($tag, $cb, $priority, $accepted_args);
}
function do_action($tag, ...$args): void {
    if (empty($GLOBALS['wpsss_gt']['actions'][$tag])) {
        return;
    }
    $buckets = $GLOBALS['wpsss_gt']['actions'][$tag];
    ksort($buckets);
    foreach ($buckets as $callbacks) {
        foreach ($callbacks as $item) {
            call_user_func_array($item[0], array_slice($args, 0, max(0, (int) $item[1])));
        }
    }
}
function wp_next_scheduled($hook) { return $GLOBALS['wpsss_gt']['crons'][$hook] ?? false; }
function wp_schedule_event($ts, $recurrence, $hook): bool { $GLOBALS['wpsss_gt']['crons'][$hook] = compact('ts', 'recurrence'); return true; }
function wp_clear_scheduled_hook($hook): int { unset($GLOBALS['wpsss_gt']['crons'][$hook]); return 1; }
function home_url($path = ''): string { return 'http://cn-demo.invalid/' . ltrim((string) $path, '/'); }
function admin_url($p = ''): string { return 'http://cn-demo.invalid/wp-admin/' . ltrim((string) $p, '/'); }
function network_admin_url($p = ''): string { return 'http://cn-demo.invalid/wp-admin/network/' . ltrim((string) $p, '/'); }
function plugins_url($p = '', $plugin = ''): string { unset($plugin); return 'http://cn-demo.invalid/wp-content/plugins/wpsss/' . ltrim((string) $p, '/'); }
function plugin_dir_url($f): string { unset($f); return 'http://cn-demo.invalid/wp-content/plugins/wpsss/'; }
function plugin_basename($f): string { unset($f); return 'wpsss/wpsss.php'; }
function wp_upload_dir(): array { return ['basedir' => $GLOBALS['content'] . '/uploads', 'baseurl' => 'http://cn-demo.invalid/wp-content/uploads']; }
function wp_salt($scheme = 'auth'): string { return 'wpsss-unit-salt-' . $scheme; }
function get_locale(): string { return 'zh_CN'; }
function get_bloginfo($show = ''): string { return $show === 'version' ? '6.8' : '示例站点'; }
function __($text, $domain = null): string { unset($domain); return (string) $text; }
function esc_html__($text, $domain = null): string { unset($domain); return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_attr__($text, $domain = null): string { unset($domain); return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_html($text): string { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_attr($text): string { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_url($url): string { return (string) $url; }
function esc_url_raw($url): string { return (string) $url; }
function sanitize_key($v): string { return (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $v)); }
function sanitize_text_field($v): string { return trim(strip_tags((string) $v)); }
function sanitize_html_class($v): string { return (string) preg_replace('/[^A-Za-z0-9_-]/', '', (string) $v); }
function absint($v): int { return abs((int) $v); }
function wp_parse_url($url, $component = -1) { return parse_url((string) $url, $component); }
function wp_normalize_path($p): string { return str_replace('\\', '/', (string) $p); }
function trailingslashit($p): string { return rtrim((string) $p, '/\\') . '/'; }
function untrailingslashit($p): string { return rtrim((string) $p, '/\\'); }
function wp_unslash($v) { return $v; }
function checked($c, $cur = true, $echo = true): string { $r = (string) $c === (string) $cur ? ' checked="checked"' : ''; if ($echo) { echo $r; } return $r; }
function selected($s, $cur = true, $echo = true): string { $r = (string) $s === (string) $cur ? ' selected="selected"' : ''; if ($echo) { echo $r; } return $r; }
function disabled($d, $cur = true, $echo = true): string { $r = (string) $d === (string) $cur ? ' disabled="disabled"' : ''; if ($echo) { echo $r; } return $r; }
function add_query_arg($args, $url = ''): string { if (is_string($args)) { return (string) $url; } $sep = strpos((string) $url, '?') === false ? '?' : '&'; return $url . $sep . http_build_query($args); }
function remove_query_arg($keys, $url = ''): string { unset($keys); return (string) $url; }
function add_options_page($t, $l, $c, $s, $cb): string { unset($cb); $GLOBALS['wpsss_gt']['options_pages'][$s] = compact('t', 'l', 'c', 's'); return 'settings_page_' . $s; }
function add_submenu_page($p, $t, $l, $c, $s, $cb): string { unset($cb); $GLOBALS['wpsss_gt']['submenus'][$s] = compact('p', 't', 'l', 'c', 's'); return $p . '_page_' . $s; }
function wp_create_nonce($action = -1): string { return 'nonce-' . sanitize_key((string) $action); }
function wp_nonce_field($action = -1, $name = '_wpnonce', $referer = true, $display = true): string {
    unset($referer);
    $o = '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr(wp_create_nonce($action)) . '">';
    if ($display) { echo $o; }
    return $o;
}
function check_admin_referer($action = -1): bool { unset($action); return true; }
function wp_safe_redirect($url): bool { $GLOBALS['wpsss_gt']['last_redirect'] = $url; return true; }
function settings_fields($group): void { echo '<input type="hidden" name="option_page" value="' . esc_attr($group) . '">'; wp_nonce_field($group . '-options'); }
function get_settings_errors($s = ''): array { unset($s); return []; }
function add_settings_error($s, $c, $m, $t = 'error'): void { unset($s, $c, $m, $t); }
function wp_parse_args($a, $d = []): array { return is_array($a) ? array_merge($d, $a) : $d; }
function rest_sanitize_boolean($v): bool { return filter_var($v, FILTER_VALIDATE_BOOLEAN); }
function wp_json_encode($data) { return json_encode($data); }
function wp_kses($s, $a = []): string { unset($a); return (string) $s; }
function wp_kses_post($d): string { return (string) $d; }
function wp_kses_allowed_html($c = ''): array { unset($c); return []; }
function get_posts($args = []): array { unset($args); return []; }

require_once $root . '/lib/wenpai-admin-ui/php/load.php';
do_action('plugins_loaded');

require_once $root . '/includes/class-wpsss-oss-signer.php';
require_once $root . '/includes/class-wpsss-oss-ram.php';
require_once $root . '/includes/class-wpsss-cos-signer.php';
require_once $root . '/includes/class-wpsss-kodo-signer.php';
require_once $root . '/includes/class-wpsss-obs-signer.php';
require_once $root . '/includes/class-wpsss-s3-signer.php';
require_once $root . '/includes/class-wpsss-url.php';
require_once $root . '/includes/class-wpsss-stream.php';
require_once $root . '/includes/class-wpsss-copy.php';
require_once $root . '/includes/class-wpsss-history.php';
require_once $root . '/includes/class-wpsss-options.php';
require_once $root . '/includes/class-wpsss-site.php';
require_once $root . '/includes/class-wpsss-multisite-store.php';
require_once $root . '/includes/admin/class-wpsss-multisite-ui.php';
require_once $root . '/includes/class-wpsss-telemetry.php';
require_once $root . '/includes/demo/class-wpsss-demo-catalog.php';
require_once $root . '/includes/demo/class-wpsss-demo-fixtures.php';
require_once $root . '/includes/demo/class-wpsss-demo-cli.php';
require_once $root . '/includes/class-wpsss-ecosystem.php';
require_once $root . '/includes/class-wpsss-driver.php';
require_once $root . '/includes/drivers/class-wpsss-driver-aliyun-oss.php';
require_once $root . '/includes/drivers/class-wpsss-driver-qcloud-cos.php';
require_once $root . '/includes/drivers/class-wpsss-driver-qiniu-kodo.php';
require_once $root . '/includes/drivers/class-wpsss-driver-huawei-obs.php';
require_once $root . '/includes/drivers/class-wpsss-driver-s3-compat.php';
require_once $root . '/includes/class-wpsss-offload.php';
require_once $root . '/includes/class-wpsss-library.php';
require_once $root . '/includes/class-wpsss-icons.php';
require_once $root . '/includes/class-wpsss-admin.php';
require_once $root . '/includes/class-wpsss-plugin.php';
require_once $root . '/includes/class-wpsss-cli.php';

function wpsss_is_available(): bool
{
    $opts = Wpsss_Options::get();
    return trim((string) ($opts['bucket'] ?? '')) !== ''
        && trim((string) ($opts['access_key_id'] ?? '')) !== ''
        && trim((string) ($opts['access_key_secret'] ?? '')) !== '';
}

$passed = 0;
$failed = 0;
$assert = static function (bool $cond, string $label) use (&$passed, &$failed): void {
    if ($cond) {
        ++$passed;
        echo "ok  {$label}\n";
        return;
    }
    ++$failed;
    fwrite(STDERR, "FAIL  {$label}\n");
};

// === 1. SuiteRegistrar + D-54 Telemetry (UsageBeacon) ===
Wpsss_Multisite_Store::init();
Wpsss_Telemetry::init();
$assert(Wpsss_Telemetry::register_suite() === true, 'SuiteRegistrar registers wpsss cleanly');
$beacon = \WenPai\PluginCore\Ecosystem\SuiteRegistrar::beacon('wpsss');
$assert($beacon !== null, 'SuiteRegistrar exposes UsageBeacon for wpsss');
$assert(Wpsss_Telemetry::is_opted_in() === false, 'telemetry_opt_in defaults strictly to false');
$assert($beacon->can_send() === false, 'UsageBeacon::can_send() is false while opt-in is off');
$assert(wp_next_scheduled('wenpai_core_usage_beacon_wpsss') === false, 'Weekly telemetry cron not scheduled when opted out');

Wpsss_Telemetry::set_opt_in(true);
$assert(Wpsss_Telemetry::is_opted_in() === true, 'set_opt_in(true) enables opt-in');
$assert(wp_next_scheduled('wenpai_core_usage_beacon_wpsss') !== false, 'Weekly telemetry cron scheduled after opt-in');
$payload = $beacon->build_payload();
$payload_json = (string) json_encode($payload);
$assert(strpos($payload_json, 'access_key') === false && strpos($payload_json, 'cn-demo.invalid') === false, 'UsageBeacon payload leaks zero domain or credential keys');

Wpsss_Telemetry::set_opt_in(false);
$assert(wp_next_scheduled('wenpai_core_usage_beacon_wpsss') === false, 'Opting out clears weekly telemetry cron immediately');

// === 2. Multisite M1 Governance, Lock Tamper Guard, Menu Hide & Cleanup ===
$GLOBALS['wpsss_gt']['is_multisite'] = true;
$GLOBALS['wpsss_gt']['is_network'] = true;
Wpsss_Multisite_Store::save_network_values([
    'enabled' => '1',
    'allow_subsite_override' => '1',
    'force_multisite_prefix' => '1',
    'driver' => 'aliyun-oss',
    'bucket' => 'net-bucket-demo',
    'region' => 'oss-cn-hangzhou',
    'access_key_id' => 'net-ak-placeholder',
    'access_key_secret' => 'net-sk-placeholder',
    'upload_thumbs' => '1',
]);
Wpsss_Multisite_Store::set_locked_keys(['driver', 'bucket', 'region']);

$GLOBALS['wpsss_gt']['is_network'] = false;
$GLOBALS['wpsss_gt']['current_blog'] = 2;
update_option(Wpsss_Options::OPTION_KEY, [
    'bucket' => 'tampered-subsite-bucket',
    'upload_thumbs' => '0',
]);
$saved_sub = get_option(Wpsss_Options::OPTION_KEY, []);
$assert(!isset($saved_sub['bucket']), 'Server-side lock tamper protection blocks subsite overwrite of locked bucket');
$assert(($saved_sub['upload_thumbs'] ?? '') === '0', 'Unlocked upload_thumbs permits subsite override');

$effective_sub = Wpsss_Options::get();
$assert($effective_sub['bucket'] === 'net-bucket-demo', 'Subsite effective bucket inherits locked network bucket');
$assert($effective_sub['upload_thumbs'] === '0', 'Subsite effective upload_thumbs reflects unlocked override');
$assert(Wpsss_Multisite_UI::field_provenance('bucket') === 'network_locked', 'Locked field provenance is network_locked');
$assert(Wpsss_Multisite_UI::field_provenance('upload_thumbs') === 'site_override', 'Overridden field provenance is site_override');
$assert(Wpsss_Multisite_UI::field_provenance('origin_protect') === 'network_default', 'Inherited field provenance is network_default');

// Network Admin workbench render check
$GLOBALS['wpsss_gt']['is_network'] = true;
$ms_ui = new Wpsss_Multisite_UI();
ob_start();
$ms_ui->render_network_page();
$net_html = (string) ob_get_clean();
$assert(strpos($net_html, 'data-wenpai-ms-scope="network"') !== false, 'Network page renders multisite_scope_banner (network)');
$assert(strpos($net_html, 'data-wenpai-ms-hide-menu="1"') !== false, 'Network page renders network_hide_subsite_menu_row');
$assert(strpos($net_html, 'data-wenpai-ms-lock-key="bucket"') !== false, 'Network page renders inline network_lock_toggle for bucket');
$assert(strpos($net_html, '文派多站点') !== false && strpos($net_html, '文派' . '站群') === false, 'Network page uses 文派多站点 and zero forbidden station-group label');

// Subsite menu hide policy
Wpsss_Multisite_Store::set_subsite_menu_hidden(true);
$GLOBALS['wpsss_gt']['is_network'] = false;
$GLOBALS['wpsss_gt']['caps']['manage_network_options'] = false;
$assert(Wpsss_Multisite_Store::should_hide_subsite_menu() === true, 'should_hide_subsite_menu() is true for subsite admin');
$plugin = new Wpsss_Plugin();
$plugin->register_driver(new Wpsss_Driver_Aliyun_Oss());
$admin = new Wpsss_Admin($plugin);
$GLOBALS['wpsss_gt']['options_pages'] = [];
Wenpai_Admin_Menu::reset_for_tests();
$admin->register_menu();
$assert($GLOBALS['wpsss_gt']['options_pages'] === [], 'Subsite menu skipped when hide-subsite-menu policy is enabled');
$GLOBALS['wpsss_gt']['caps']['manage_network_options'] = true;
$assert(Wpsss_Multisite_Store::should_hide_subsite_menu() === false, 'Super Admin retains menu visibility on subsites');
Wpsss_Multisite_Store::set_subsite_menu_hidden(false);

// wp_delete_site cleanup
Wpsss_Multisite_Store::register_cleanup_hook();
do_action('wp_delete_site', (object) ['blog_id' => 2]);
$assert(!isset($GLOBALS['wpsss_gt']['blog_options'][2][Wpsss_Options::OPTION_KEY]), 'wp_delete_site cleans deleted subsite options');

// === 3. DemoFixtures (DEMO-STD-2026-21) ===
$GLOBALS['wpsss_gt']['is_multisite'] = false;
$GLOBALS['wpsss_gt']['current_blog'] = 1;
$GLOBALS['wpsss_gt']['blog_options'] = [
    1 => [
        Wpsss_Options::OPTION_KEY => array_merge(Wpsss_Options::defaults(), [
            'driver' => 'qcloud-cos',
            'bucket' => 'orig-cos-bucket-1250000000',
            'region' => 'ap-shanghai',
        ]),
    ],
    2 => [],
];
$GLOBALS['wpsss_gt']['site_options'] = [];

$GLOBALS['wpsss_gt']['env_type'] = 'production';
$prod_err = Wpsss_Demo_Fixtures::seed('demo', false);
$assert(is_wp_error($prod_err) && $prod_err->get_error_code() === 'wpsss_demo_prod_blocked', 'DemoFixtures::seed refuses production without --allow-prod');
$prod_ok = Wpsss_Demo_Fixtures::seed('demo', true);
$assert(!is_wp_error($prod_ok) && $prod_ok['active'] === true && $prod_ok['state'] === 'demo', 'DemoFixtures::seed allows production when --allow-prod is true');
$GLOBALS['wpsss_gt']['env_type'] = 'local';

$err_res = Wpsss_Demo_Fixtures::seed('error');
$assert(!is_wp_error($err_res) && $err_res['state'] === 'error', 'DemoFixtures::seed(error) enters error state');
$assert(Wpsss_Demo_Fixtures::active_notice() !== null, 'Error state exposes controlled diagnostic notice');
$bkp = get_option(Wpsss_Demo_Fixtures::BACKUP_OPTION);
$assert(($bkp['site'][Wpsss_Options::OPTION_KEY]['value']['bucket'] ?? '') === 'orig-cos-bucket-1250000000', 'Second seed preserves original pre-demo backup idempotently');

$GLOBALS['wpsss_gt']['is_multisite'] = true;
$ms_res = Wpsss_Demo_Fixtures::seed('multisite');
$assert(!is_wp_error($ms_res) && $ms_res['state'] === 'multisite', 'DemoFixtures::seed(multisite) seeds network & blog 2');
$assert(in_array('bucket', Wpsss_Multisite_Store::get_locked_keys(), true), 'Multisite fixture locks bucket');

$rst = Wpsss_Demo_Fixtures::reset();
$assert(!is_wp_error($rst) && $rst['active'] === false && $rst['has_backup'] === false, 'DemoFixtures::reset clears active flag and backup');
$restored = get_option(Wpsss_Options::OPTION_KEY);
$assert(($restored['bucket'] ?? '') === 'orig-cos-bucket-1250000000' && ($restored['driver'] ?? '') === 'qcloud-cos', 'DemoFixtures::reset restores exact pre-demo options');
$leftovers = array_filter(array_keys($GLOBALS['wpsss_gt']['blog_options'][1]), static fn($k) => strpos((string) $k, '_wpsss_demo_') === 0);
$assert($leftovers === [], 'Zero _wpsss_demo_* keys remain after reset');

// === 4. Declarative .tushuo/wpsss.json, Selector Parity & Line Budgets ===
$recipe_file = $root . '/.tushuo/wpsss.json';
$assert(is_file($recipe_file), '.tushuo/wpsss.json exists');
$recipe = json_decode((string) file_get_contents($recipe_file), true);
$assert(is_array($recipe) && ($recipe['preset'] ?? '') === 'tutorial' && count($recipe['shots'] ?? []) === 4, '.tushuo/wpsss.json defines 4 tutorial shots');

$GLOBALS['wpsss_gt']['is_multisite'] = false;
Wpsss_Demo_Fixtures::seed('demo');

$_GET = ['page' => 'wpsss', 'tab' => 'overview'];
ob_start();
$admin->render();
$ov_html = (string) ob_get_clean();

$_GET = ['page' => 'wpsss', 'tab' => 'settings', 'mode' => 'simple'];
ob_start();
$admin->render();
$simple_html = (string) ob_get_clean();

$_GET = ['page' => 'wpsss', 'tab' => 'settings', 'mode' => 'advanced'];
ob_start();
$admin->render();
$adv_html = (string) ob_get_clean();

$_GET = ['page' => 'wpsss', 'tab' => 'help'];
ob_start();
$admin->render();
$help_html = (string) ob_get_clean();

Wpsss_Demo_Fixtures::reset();

$assert(strpos($ov_html, 'id="wpsss-overview-status"') !== false && strpos($ov_html, 'id="wpsss-overview-bucket"') !== false && strpos($ov_html, 'id="wpsss-overview-keep-local"') !== false, 'Overview view matches tushuo selectors');
$assert(strpos($simple_html, 'id="wpsss-simple-combo"') !== false && strpos($simple_html, 'id="wpsss-row-upload_thumbs"') !== false && strpos($simple_html, 'id="wpsss-row-url_access"') !== false, 'Settings simple view matches tushuo selectors');
$assert(strpos($adv_html, 'id="wpsss-vendor"') !== false && strpos($adv_html, 'id="wpsss-fields"') !== false && strpos($adv_html, 'name="wpsss_options[access_key_secret]"') !== false, 'Settings advanced view matches tushuo selectors & masked inputs');
$assert(strpos($help_html, 'data-wenpai-telemetry-card="1"') !== false && strpos($help_html, 'id="wpsss-affiliated-synergy"') !== false, 'Help view renders D-54 telemetry card and synergy selector');

$adv_masks = array_column($recipe['shots'][2]['masks'] ?? [], 'sel');
$assert(in_array('input[name="wpsss_options[access_key_id]"]', $adv_masks, true) && in_array('input[name="wpsss_options[access_key_secret]"]', $adv_masks, true) && in_array('input[name="wpsss_options[endpoint]"]', $adv_masks, true), '.tushuo/wpsss.json masks credentials and endpoint inputs');
$assert(strpos((string) file_get_contents($root . '/.distignore'), '.tushuo') !== false, '.distignore excludes .tushuo');

// Line budget checks
$over = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/includes'));
foreach ($it as $f) {
    if ($f->isFile() && $f->getExtension() === 'php') {
        $n = count(file($f->getPathname()) ?: []);
        if ($n > 500) {
            $over[] = $f->getFilename() . ':' . $n;
        }
    }
}
$assert($over === [], 'All includes/*.php files are <= 500 lines (' . implode(', ', $over) . ')');
foreach (['class-wpsss-demo-catalog.php', 'class-wpsss-demo-fixtures.php', 'class-wpsss-demo-cli.php'] as $df) {
    $assert(count(file($root . '/includes/demo/' . $df) ?: []) <= 320, "includes/demo/{$df} <= 320 lines");
}
$assert($php_issues === [], 'Zero PHP warnings/notices: ' . implode('; ', $php_issues));

@rmdir($content);
@rmdir($tmp_base);

echo "WPSSS Golden Template v0.16.2 unit tests: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
