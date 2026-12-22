<?php
/**
 * 离线单元测试：验证 WPSSS_Updater 委托至 WenPai\PluginCore\Updater\UpdaterClient，
 * 以及 EcoServiceGuard 与 AgentControlState 就绪状态。
 */

declare(strict_types=1);

define('ABSPATH', dirname(__DIR__) . '/');
define('WENPAI_CORE_UNIT_TEST', true);
define('WP_PLUGIN_DIR', sys_get_temp_dir() . '/wpsss-plugincore-nonexistent');

$GLOBALS['wpsss_pc_filters'] = [];
$GLOBALS['wpsss_pc_actions'] = [];
$GLOBALS['wpsss_pc_overrides'] = [];
$GLOBALS['wpsss_pc_site_transients'] = [];
$GLOBALS['wpsss_pc_options'] = [];
$GLOBALS['wpsss_pc_brand'] = '';
$GLOBALS['wpsss_pc_agent_mode'] = 'hybrid';

if (!class_exists('WP_Error')) {
    class WP_Error
    {
        public $code;
        public $message;
        public $data;
        public function __construct($code = '', $message = '', $data = '')
        {
            $this->code = (string) $code;
            $this->message = (string) $message;
            $this->data = $data;
        }
        public function get_error_code() { return $this->code; }
        public function get_error_message() { return $this->message; }
        public function get_error_data() { return $this->data; }
    }
}
function is_wp_error($thing): bool { return $thing instanceof WP_Error; }
function __(string $t, string $d = 'default'): string { unset($d); return $t; }
function esc_html(string $t): string { return htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); }
function wp_json_encode($d) { return json_encode($d); }
function add_filter(string $tag, $cb, int $prio = 10, int $args = 1): bool
{
    $GLOBALS['wpsss_pc_filters'][$tag][] = ['cb' => $cb, 'prio' => $prio, 'args' => $args];
    return true;
}
function add_action(string $tag, $cb, int $prio = 10, int $args = 1): bool
{
    $GLOBALS['wpsss_pc_actions'][$tag][] = ['cb' => $cb, 'prio' => $prio, 'args' => $args];
    return true;
}
function apply_filters(string $tag, $val, ...$extra)
{
    unset($extra);
    if ($tag === 'wenpai_core_pre_resolve_host') {
        return ['93.184.216.34'];
    }
    if ($tag === 'wenpai_plugin_display' && $GLOBALS['wpsss_pc_brand'] !== '' && is_array($val)) {
        $val['brand'] = $GLOBALS['wpsss_pc_brand'];
        $val['whitelabel'] = true;
        return $val;
    }
    if ($tag === 'wenpai_agent_control_state') {
        return [
            'active' => $GLOBALS['wpsss_pc_agent_mode'] !== 'hybrid',
            'mode' => $GLOBALS['wpsss_pc_agent_mode'],
        ];
    }
    if (array_key_exists($tag, $GLOBALS['wpsss_pc_overrides'])) {
        return $GLOBALS['wpsss_pc_overrides'][$tag];
    }
    return $val;
}
function get_site_transient(string $k)
{
    return array_key_exists($k, $GLOBALS['wpsss_pc_site_transients']) ? $GLOBALS['wpsss_pc_site_transients'][$k] : false;
}
function set_site_transient(string $k, $v, int $ttl = 0): bool
{
    unset($ttl);
    $GLOBALS['wpsss_pc_site_transients'][$k] = $v;
    return true;
}
function delete_site_transient(string $k): bool
{
    unset($GLOBALS['wpsss_pc_site_transients'][$k]);
    return true;
}
function get_option(string $k, $default = false)
{
    return array_key_exists($k, $GLOBALS['wpsss_pc_options']) ? $GLOBALS['wpsss_pc_options'][$k] : $default;
}
function update_option(string $k, $v): bool
{
    $GLOBALS['wpsss_pc_options'][$k] = $v;
    return true;
}
function current_user_can(string $cap): bool { return $cap === 'manage_options'; }

require_once dirname(__DIR__) . '/lib/wenpai-admin-ui/core/load.php';
wenpai_plugin_core_boot();
require_once dirname(__DIR__) . '/includes/class-wpsss-ecosystem.php';
require_once dirname(__DIR__) . '/includes/class-wpsss-updater.php';

$pass = 0;
$fail = 0;
$assert = static function (bool $cond, string $label) use (&$pass, &$fail): void {
    if ($cond) {
        ++$pass;
    } else {
        ++$fail;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
};

$assert(class_exists('\WenPai\PluginCore\Updater\UpdaterClient'), 'core/load.php boots UpdaterClient');
$assert(class_exists('\WenPai\PluginCore\Ecosystem\EcoServiceGuard'), 'core/load.php boots EcoServiceGuard');
$assert(class_exists('\WenPai\PluginCore\ControlPlane\AgentControlState'), 'core/load.php boots AgentControlState');

// 1. Hook registration via UpdaterClient.
$GLOBALS['wpsss_pc_filters'] = [];
$GLOBALS['wpsss_pc_actions'] = [];
$captured_url = '';
$updater = new WPSSS_Updater('wpsss/wpsss.php', '0.9.3', static function (string $url, array $args, bool $is_post) use (&$captured_url): array {
    unset($args, $is_post);
    $captured_url = $url;
    if (strpos($url, '/update-check') !== false) {
        return [
            'response' => ['code' => 200],
            'body' => json_encode([
                'plugins' => [
                    'wpsss/wpsss.php' => [
                        'slug' => 'wpsss',
                        'version' => '0.9.4',
                        'url' => 'https://wpcy.com/object-storage',
                        'package' => 'https://updates.wenpai.net/releases/wpsss-0.9.4.zip',
                        'icons' => ['svg' => 'https://updates.wenpai.net/bad.svg', '2x' => 'https://updates.wenpai.net/ok.png'],
                    ],
                ],
            ]),
        ];
    }
    return [
        'response' => ['code' => 200],
        'body' => json_encode(['name' => '文派智储', 'slug' => 'wpsss', 'version' => '0.9.4']),
    ];
});

$assert($updater->client() instanceof \WenPai\PluginCore\Updater\UpdaterClient, 'WPSSS_Updater delegates to UpdaterClient');
$assert($updater->is_registered(), 'WPSSS_Updater registers hooks when not overridden');
$assert(!empty($GLOBALS['wpsss_pc_filters']['update_plugins_updates.wenpai.net']), 'registers update_plugins_updates.wenpai.net');
$assert(!empty($GLOBALS['wpsss_pc_filters']['plugins_api']), 'registers plugins_api');
$assert(!empty($GLOBALS['wpsss_pc_filters']['upgrader_pre_download']), 'registers upgrader_pre_download integrity guard');
$assert(!empty($GLOBALS['wpsss_pc_actions']['upgrader_process_complete']), 'registers upgrader_process_complete cache flush');

$upd = $updater->check_update(false, ['Version' => '0.9.3'], 'wpsss/wpsss.php', []);
$assert($captured_url === 'https://updates.wenpai.net/api/v1/update-check', 'requests updates.wenpai.net/api/v1/update-check');
$assert(is_object($upd) && ($upd->new_version ?? '') === '0.9.4', 'returns newer version payload');
$assert(is_object($upd) && !isset($upd->icons['svg']) && isset($upd->icons['2x']), 'strips svg icon');

// 2. Whitelabel brand_callback.
$GLOBALS['wpsss_pc_brand'] = '私有云智储';
$info = $updater->plugin_info(false, 'plugin_information', (object) ['slug' => 'wpsss']);
$assert(is_object($info) && ($info->name ?? '') === '私有云智储', 'plugin_info applies whitelabel brand_callback');
$GLOBALS['wpsss_pc_brand'] = '';

// 3. Cooperative override filters.
$GLOBALS['wpsss_pc_filters'] = [];
$GLOBALS['wpsss_pc_overrides'] = ['wpsss_updater_override' => true];
$y1 = new WPSSS_Updater('wpsss/wpsss.php', '0.9.3');
$assert(!$y1->is_registered() && empty($GLOBALS['wpsss_pc_filters']['update_plugins_updates.wenpai.net']), 'yields on wpsss_updater_override');

$GLOBALS['wpsss_pc_filters'] = [];
$GLOBALS['wpsss_pc_overrides'] = ['wenpai_updater_override' => true];
$y2 = new WPSSS_Updater('wpsss/wpsss.php', '0.9.3');
$assert(!$y2->is_registered() && empty($GLOBALS['wpsss_pc_filters']['update_plugins_updates.wenpai.net']), 'yields on wenpai_updater_override');
$GLOBALS['wpsss_pc_overrides'] = [];

// 4. EcoServiceGuard & AgentControlState readiness.
$eco = new \WenPai\PluginCore\Ecosystem\EcoServiceGuard('wpsss', ['wpbridge_updates', 'wpsss_storage', 'wpmind_ai_gateway']);
$eco->apply_preset(\WenPai\PluginCore\Ecosystem\EcoServiceGuard::PRESET_OFFLINE);
$assert($eco->is_service_enabled('wpbridge_updates'), 'EcoServiceGuard keeps Tier-0 wpbridge_updates enabled in offline preset');
$assert(!$eco->is_service_enabled('wpmind_ai_gateway'), 'EcoServiceGuard disables Tier-2 wpmind_ai_gateway in offline preset');

$GLOBALS['wpsss_pc_agent_mode'] = 'freeze';
$frozen = \WenPai\PluginCore\ControlPlane\AgentControlState::assert_human_write_allowed('wpsss');
$assert(is_wp_error($frozen) && $frozen->get_error_code() === 'SYSTEM_FROZEN_READONLY', 'AgentControlState blocks writes in freeze mode');

if ($fail > 0) {
    fwrite(STDERR, "FAILED: {$fail} failed ({$pass} passed)\n");
    exit(1);
}
echo "PASS unit-plugincore-updater ({$pass}/{$pass})\n";
