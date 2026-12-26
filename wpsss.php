<?php
/**
 * Plugin Name: 文派智储
 * Plugin URI: https://wpcy.com/wpsss
 * Description: 文派智储（WPSSS）：将媒体库附件自动同步至阿里云、腾讯云、S3 等对象存储与自定义加速域名，支持本地备份与原图保护。
 * Version: 0.9.3
 * Requires at least: 6.2
 * Tested up to: 7.2
 * Requires PHP: 7.4
 * Author: 文派开源
 * Author URI: https://wpcy.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wpsss
 * Domain Path: /languages
 * Update URI: https://updates.wenpai.net
 */

if (!defined('ABSPATH')) {
    exit;
}

// 声明支持 PHP 7.4，str_* 三兄弟是 PHP 8 才有的；缺了它们媒体库行操作在 7.4 上致命。
if (PHP_VERSION_ID < 80000) {
    if (!function_exists('str_starts_with')) {
        function str_starts_with(string $haystack, string $needle): bool
        {
            return $needle === '' || strpos($haystack, $needle) === 0;
        }
    }
    if (!function_exists('str_ends_with')) {
        function str_ends_with(string $haystack, string $needle): bool
        {
            return $needle === '' || substr($haystack, -strlen($needle)) === $needle;
        }
    }
    if (!function_exists('str_contains')) {
        function str_contains(string $haystack, string $needle): bool
        {
            return $needle === '' || strpos($haystack, $needle) !== false;
        }
    }
}

define('WPSSS_VERSION', '0.9.3');
define('WPSSS_FILE', __FILE__);
define('WPSSS_DIR', plugin_dir_path(__FILE__));
/* Plugin URI 占位 /object-storage；页脚「文档」走 DOCS，产品官网暂回主站（占位页未上） */
define('WPSSS_PRODUCT_URL', 'https://wpcy.com/wpsss');
define('WPSSS_DOCS_URL', 'https://wpcy.com/document');
define('WPSSS_SUPPORT_URL', 'https://meta.cyberforums.com/c/wenpai-org/2');

require_once WPSSS_DIR . 'lib/wenpai-admin-ui/php/load.php';
require_once WPSSS_DIR . 'includes/class-wpsss-oss-signer.php';
require_once WPSSS_DIR . 'includes/class-wpsss-oss-ram.php';
require_once WPSSS_DIR . 'includes/class-wpsss-cos-signer.php';
require_once WPSSS_DIR . 'includes/class-wpsss-kodo-signer.php';
require_once WPSSS_DIR . 'includes/class-wpsss-obs-signer.php';
require_once WPSSS_DIR . 'includes/class-wpsss-s3-signer.php';
require_once WPSSS_DIR . 'includes/class-wpsss-url.php';
require_once WPSSS_DIR . 'includes/class-wpsss-stream.php';
require_once WPSSS_DIR . 'includes/class-wpsss-copy.php';
require_once WPSSS_DIR . 'includes/class-wpsss-history.php';
require_once WPSSS_DIR . 'includes/class-wpsss-options.php';
require_once WPSSS_DIR . 'includes/class-wpsss-site.php';
require_once WPSSS_DIR . 'includes/class-wpsss-ci.php';
require_once WPSSS_DIR . 'includes/class-wpsss-wpmind.php';
require_once WPSSS_DIR . 'includes/class-wpsss-multisite-store.php';
require_once WPSSS_DIR . 'includes/admin/class-wpsss-multisite-ui.php';
require_once WPSSS_DIR . 'includes/class-wpsss-telemetry.php';
require_once WPSSS_DIR . 'includes/demo/class-wpsss-demo-catalog.php';
require_once WPSSS_DIR . 'includes/demo/class-wpsss-demo-fixtures.php';
require_once WPSSS_DIR . 'includes/demo/class-wpsss-demo-cli.php';
require_once WPSSS_DIR . 'includes/class-wpsss-ecosystem.php';
require_once WPSSS_DIR . 'includes/class-wpsss-bucket-info.php';
require_once WPSSS_DIR . 'includes/class-wpsss-driver.php';
require_once WPSSS_DIR . 'includes/drivers/class-wpsss-driver-aliyun-oss.php';
require_once WPSSS_DIR . 'includes/drivers/class-wpsss-driver-qcloud-cos.php';
require_once WPSSS_DIR . 'includes/drivers/class-wpsss-driver-qiniu-kodo.php';
require_once WPSSS_DIR . 'includes/drivers/class-wpsss-driver-huawei-obs.php';
require_once WPSSS_DIR . 'includes/drivers/class-wpsss-driver-s3-compat.php';
require_once WPSSS_DIR . 'includes/class-wpsss-offload.php';
require_once WPSSS_DIR . 'includes/class-wpsss-woo.php';
require_once WPSSS_DIR . 'includes/class-wpsss-library.php';
require_once WPSSS_DIR . 'includes/class-wpsss-ops.php';
require_once WPSSS_DIR . 'includes/class-wpsss-media.php';
require_once WPSSS_DIR . 'includes/class-wpsss-icons.php';
require_once WPSSS_DIR . 'includes/class-wpsss-admin.php';
require_once WPSSS_DIR . 'includes/class-wpsss-plugin.php';
require_once WPSSS_DIR . 'includes/class-wpsss-mime.php';
require_once WPSSS_DIR . 'includes/class-wpsss-wpfonts.php';
require_once WPSSS_DIR . 'includes/class-wpsss-abilities.php';
require_once WPSSS_DIR . 'includes/class-wpsss-cli.php';
require_once WPSSS_DIR . 'includes/class-wpsss-updater.php';

function wpsss(): Wpsss_Plugin
{
    return Wpsss_Plugin::instance();
}

if (!function_exists('wpsss_is_available')) {
    /**
     * 公共只读互操作探针：判断文派智储（WPSSS）是否已加载且完成对象存储基础配置。
     */
    function wpsss_is_available(): bool
    {
        if (!defined('WPSSS_VERSION') || !class_exists('Wpsss_Plugin') || !class_exists('Wpsss_Options')) {
            return false;
        }
        $opts = Wpsss_Options::get();
        if (trim((string) ($opts['bucket'] ?? '')) === '') {
            return false;
        }
        if (($opts['driver'] ?? '') === Wpsss_Options::DRIVER_ALIYUN && ($opts['oss_auth'] ?? 'ak') === 'ram') {
            return trim((string) ($opts['oss_ram_role'] ?? '')) !== '';
        }
        return trim((string) ($opts['access_key_id'] ?? '')) !== ''
            && trim((string) ($opts['access_key_secret'] ?? '')) !== '';
    }
}

/**
 * 第三方把文件放进 uploads 后，可调此函数进桶。
 *
 * @return true|WP_Error
 */
function wpsss_file_upload(string $absolute_path, string $mime = '')
{
    return wpsss()->offload()->put_local_file($absolute_path, $mime);
}

add_action('plugins_loaded', static function () {
    Wpsss_Multisite_Store::init();
    Wpsss_Telemetry::init();
    wpsss()->boot();
    if (function_exists('plugin_basename')) {
        new WPSSS_Updater(plugin_basename(WPSSS_FILE), WPSSS_VERSION);
    }
});

register_deactivation_hook(__FILE__, static function () {
    if (function_exists('wp_clear_scheduled_hook')) {
        wp_clear_scheduled_hook('wpsss_offload_cron_event');
        wp_clear_scheduled_hook('wenpai_core_usage_beacon_wpsss');
    }
    if (function_exists('delete_transient')) {
        delete_transient('wpsss_offload_runlock');
        delete_transient('wpsss_offload_cursor');
    }
});

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('sss', 'Wpsss_CLI');
    WP_CLI::add_command('wpsss demo', 'Wpsss_Demo_CLI_Command');
    WP_CLI::add_command('sss demo', 'Wpsss_Demo_CLI_Command');
}
