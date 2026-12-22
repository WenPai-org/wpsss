<?php
/**
 * 离线单元测试：WPSSS_Updater（云桥更新器）与 wpsss_is_available() 互操作探针。
 */

declare(strict_types=1);

require __DIR__ . '/wp-stubs.php';

$GLOBALS['wpsss_test_filters'] = [];
$GLOBALS['wpsss_test_override'] = [];

if (!class_exists('WP_Error')) {
    class WP_Error
    {
        /** @var string */
        public $code;
        /** @var string */
        public $message;

        public function __construct(string $code = '', string $message = '')
        {
            $this->code = $code;
            $this->message = $message;
        }
    }
}

if (!function_exists('is_wp_error')) {
    function is_wp_error($thing): bool
    {
        return $thing instanceof WP_Error;
    }
}

if (!function_exists('add_filter')) {
    function add_filter(string $hook, $callback, int $priority = 10, int $accepted_args = 1): bool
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
    function apply_filters(string $hook, $value, ...$args)
    {
        unset($args);
        if ($hook === 'wenpai_core_pre_resolve_host') {
            return ['93.184.216.34'];
        }
        if (array_key_exists($hook, $GLOBALS['wpsss_test_override'])) {
            return $GLOBALS['wpsss_test_override'][$hook];
        }
        return $value;
    }
}

if (!function_exists('add_action')) {
    function add_action(string $hook, $callback, int $priority = 10, int $accepted_args = 1): bool
    {
        return add_filter($hook, $callback, $priority, $accepted_args);
    }
}

if (!function_exists('plugin_dir_path')) {
    function plugin_dir_path(string $file): string
    {
        return rtrim(dirname($file), '/') . '/';
    }
}

if (!function_exists('plugin_basename')) {
    function plugin_basename(string $file): string
    {
        return basename(dirname($file)) . '/' . basename($file);
    }
}

if (!function_exists('register_deactivation_hook')) {
    function register_deactivation_hook(string $file, $callback): void
    {
        unset($file, $callback);
    }
}

require_once dirname(__DIR__) . '/includes/class-wpsss-options.php';
require_once dirname(__DIR__) . '/includes/class-wpsss-updater.php';

$failed = 0;
$assert = static function (bool $cond, string $label) use (&$failed): void {
    if ($cond) {
        echo "ok  {$label}\n";
    } else {
        $failed++;
        fwrite(STDERR, "FAIL {$label}\n");
    }
};

// 1. 钩子注册与集中更新让位
$GLOBALS['wpsss_test_filters'] = [];
$GLOBALS['wpsss_test_override'] = [];
$updater = new WPSSS_Updater('wpsss/wpsss.php', '0.9.3', static function (): array {
    return ['response' => ['code' => 200], 'body' => '{}'];
});
$assert(
    isset($GLOBALS['wpsss_test_filters']['update_plugins_updates.wenpai.net']),
    'registers update_plugins_updates.wenpai.net filter'
);
$assert(
    isset($GLOBALS['wpsss_test_filters']['plugins_api']),
    'registers plugins_api filter'
);

$GLOBALS['wpsss_test_filters'] = [];
$GLOBALS['wpsss_test_override'] = ['wenpai_updater_override' => true];
new WPSSS_Updater('wpsss/wpsss.php', '0.9.3');
$assert(
    !isset($GLOBALS['wpsss_test_filters']['update_plugins_updates.wenpai.net']),
    'yields hook registration when wenpai_updater_override is true'
);
$GLOBALS['wpsss_test_override'] = [];

// 2. 新版本返回完整更新对象，并剥离损坏的 svg 图标
$captured_url = '';
$updater_new = new WPSSS_Updater(
    'wpsss/wpsss.php',
    '0.9.3',
    static function (string $url, array $args, bool $is_post) use (&$captured_url): array {
        unset($args);
        $captured_url = ($is_post ? 'POST ' : 'GET ') . $url;
        return [
            'response' => ['code' => 200],
            'body' => json_encode([
                'plugins' => [
                    'wpsss/wpsss.php' => [
                        'id' => 'updates.wenpai.net/wpsss',
                        'slug' => 'wpsss',
                        'version' => '0.9.4',
                        'url' => 'https://wpcy.com/wpsss',
                        'package' => 'https://updates.wenpai.net/download/wpsss-0.9.4.zip',
                        'icons' => [
                            'svg' => 'https://updates.wenpai.net/assets/icon.svg',
                            '2x' => 'https://updates.wenpai.net/assets/icon-256x256.png',
                        ],
                        'tested' => '7.2',
                        'requires_php' => '7.4',
                    ],
                ],
            ]),
        ];
    }
);
$res = $updater_new->check_update(false, [], 'wpsss/wpsss.php', ['zh_CN']);
$assert($captured_url === 'POST https://updates.wenpai.net/api/v1/update-check', 'requests updates.wenpai.net update-check');
$assert(is_object($res) && $res->new_version === '0.9.4', 'newer version returns update object');
$assert(is_object($res) && $res->package === 'https://updates.wenpai.net/download/wpsss-0.9.4.zip', 'update object carries package url');
$assert(is_object($res) && !isset($res->icons['svg']) && isset($res->icons['2x']), 'strips broken svg icon while preserving png');

// 3. 同版本与低版本均透传原值
$updater_same = new WPSSS_Updater('wpsss/wpsss.php', '0.9.3', static function (): array {
    return [
        'response' => ['code' => 200],
        'body' => json_encode(['plugins' => ['wpsss/wpsss.php' => ['version' => '0.9.3']]]),
    ];
});
$assert($updater_same->check_update(false, [], 'wpsss/wpsss.php', []) === false, 'same version returns original $update');

$updater_older = new WPSSS_Updater('wpsss/wpsss.php', '0.9.3', static function (): array {
    return [
        'response' => ['code' => 200],
        'body' => json_encode(['plugins' => ['wpsss/wpsss.php' => ['version' => '0.9.2']]]),
    ];
});
$assert($updater_older->check_update(false, [], 'wpsss/wpsss.php', []) === false, 'lower version returns original $update');

// 4. 非本插件 basename 直接透传且不发起请求
$remote_called = false;
$updater_other = new WPSSS_Updater('wpsss/wpsss.php', '0.9.3', static function () use (&$remote_called): array {
    $remote_called = true;
    return ['response' => ['code' => 200], 'body' => '{}'];
});
$sentinel = ['untouched' => true];
$assert(
    $updater_other->check_update($sentinel, [], 'other-plugin/other-plugin.php', []) === $sentinel,
    'unrelated plugin basename passes through unchanged'
);
$assert($remote_called === false, 'unrelated plugin basename skips remote HTTP');

// 5. 远端 HTTP 错误 / 500 / 坏 JSON 静默降级不抛异常
$updater_wperr = new WPSSS_Updater('wpsss/wpsss.php', '0.9.3', static function (): WP_Error {
    return new WP_Error('http_request_failed', 'timeout');
});
$assert($updater_wperr->check_update(false, [], 'wpsss/wpsss.php', []) === false, 'WP_Error degrades silently');

$updater_500 = new WPSSS_Updater('wpsss/wpsss.php', '0.9.3', static function (): array {
    return ['response' => ['code' => 500], 'body' => 'server error'];
});
$assert($updater_500->check_update(false, [], 'wpsss/wpsss.php', []) === false, 'HTTP 500 degrades silently');

$updater_bad_json = new WPSSS_Updater('wpsss/wpsss.php', '0.9.3', static function (): array {
    return ['response' => ['code' => 200], 'body' => '{not-valid-json'];
});
$assert($updater_bad_json->check_update(false, [], 'wpsss/wpsss.php', []) === false, 'malformed JSON degrades silently');

// 6. plugins_api 仅响应 wpsss slug，其他 slug 与 action 透传
$updater_info = new WPSSS_Updater('wpsss/wpsss.php', '0.9.3', static function (): array {
    return [
        'response' => ['code' => 200],
        'body' => json_encode([
            'name' => 'WPSSS',
            'slug' => 'wpsss',
            'version' => '0.9.4',
            'homepage' => 'https://wpcy.com/wpsss',
            'tested' => '7.2',
        ]),
    ];
});
$info = $updater_info->plugin_info(false, 'plugin_information', (object) ['slug' => 'wpsss']);
$assert(is_object($info) && $info->slug === 'wpsss' && $info->version === '0.9.4', 'plugins_api returns info for wpsss');
$assert($updater_info->plugin_info(false, 'plugin_information', (object) ['slug' => 'other']) === false, 'plugins_api passes through other slug');
$assert($updater_info->plugin_info(false, 'query_plugins', (object) ['slug' => 'wpsss']) === false, 'plugins_api passes through other action');

// 7. wpsss.php 插件头与 wpsss_is_available() 探针校验
$main_src = (string) file_get_contents(dirname(__DIR__) . '/wpsss.php');
$assert(strpos($main_src, 'Tested up to: 7.2') !== false, 'wpsss.php declares Tested up to: 7.2');
$assert(strpos($main_src, 'Update URI: https://updates.wenpai.net') !== false, 'wpsss.php keeps Update URI');
$assert(strpos($main_src, 'Plugin Name: 文派智储') !== false, 'wpsss.php keeps Plugin Name');
$assert(strpos($main_src, 'Text Domain: wpsss') !== false, 'wpsss.php keeps Text Domain: wpsss');
$assert(strpos($main_src, 'Domain Path: /languages') !== false, 'wpsss.php declares Domain Path: /languages');
$assert(!file_exists(dirname(__DIR__) . '/part-tools-check.php'), 'redundant root part-tools-check.php removed');

// 加载主文件验证 wpsss_is_available() 行为（未配置 -> false，AK 配置 -> true，RAM 配置 -> true）
if (!function_exists('add_filter')) {
    exit(1);
}
if (!defined('WPSSS_VERSION')) {
    define('WPSSS_VERSION', '0.9.3');
}
require_once dirname(__DIR__) . '/includes/class-wpsss-plugin.php';
if (!function_exists('wpsss_is_available')) {
    // 直接从 wpsss.php 提取并验证真实定义逻辑：通过加载 wpsss.php 独立子进程更完整，此处也直接测试
    $GLOBALS['wpsss_options_store'] = [];
}

// 用独立子进程测试加载 wpsss.php 后的 wpsss_is_available()（避免与上面桩冲突）
$probe_cmd = 'php -r ' . escapeshellarg(
    'define("ABSPATH", "' . dirname(__DIR__) . '/");'
    . 'require "' . __DIR__ . '/wp-stubs.php";'
    . 'function add_action($h,$c,$p=10,$a=1){} function add_filter($h,$c,$p=10,$a=1){} '
    . 'function plugin_dir_path($f){return dirname($f)."/";} function plugin_basename($f){return "wpsss/wpsss.php";} '
    . 'function register_deactivation_hook($f,$c){} '
    . 'require "' . dirname(__DIR__) . '/wpsss.php";'
    . '$r1 = wpsss_is_available();'
    . 'update_option(Wpsss_Options::OPTION_KEY, ["driver" => "aliyun-oss", "bucket" => "my-bucket", "access_key_id" => "ak", "access_key_secret" => "sk"]);'
    . '$r2 = wpsss_is_available();'
    . 'update_option(Wpsss_Options::OPTION_KEY, ["driver" => "aliyun-oss", "bucket" => "my-bucket", "oss_auth" => "ram", "oss_ram_role" => "ecs-role"]);'
    . '$r3 = wpsss_is_available();'
    . 'echo json_encode([$r1, $r2, $r3]);'
);
$probe_out = trim((string) shell_exec($probe_cmd));
$probe_vals = json_decode($probe_out, true);
$assert(
    is_array($probe_vals) && $probe_vals === [false, true, true],
    'wpsss_is_available() returns false unconfigured and true for AK / RAM configured'
);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
