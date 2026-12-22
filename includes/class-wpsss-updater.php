<?php
/**
 * 文派智储（WPSSS）云桥插件更新器。
 *
 * 委托至 `\WenPai\PluginCore\Updater\UpdaterClient` 统一处理 Update URI 更新检查、
 * 插件详情弹窗、SHA-256 / Ed25519 完整性校验、负缓存与白标品牌覆盖，并保持
 * `WPSSS_Updater` 构造签名与 `wpsss_updater_override` / `wenpai_updater_override` 兼容。
 *
 * @package WPSSS
 * @requires WordPress 6.0+
 * @requires PHP 7.4+
 */

if (!defined('ABSPATH')) {
    exit;
}

if (class_exists('WPSSS_Updater')) {
    return;
}

final class WPSSS_Updater
{
    public const VERSION = '2.0.0';
    public const API_URL = 'https://updates.wenpai.net/api/v1';
    public const PLUGIN_HOME_URL = 'https://wpcy.com/object-storage';

    /** @var string */
    private $plugin_file;

    /** @var string */
    private $slug;

    /** @var string */
    private $version;

    /** @var \WenPai\PluginCore\Updater\UpdaterClient|null */
    private $client = null;

    /** @var bool */
    private $registered = false;

    /**
     * @param string        $plugin_file    插件主文件 basename（如 wpsss/wpsss.php）。
     * @param string        $version        当前插件版本号。
     * @param callable|null $http_transport 可选离线测试 HTTP 传输桩：fn(string $url, array $args, bool $is_post) => array|WP_Error。
     */
    public function __construct(string $plugin_file, string $version, ?callable $http_transport = null)
    {
        $this->plugin_file = $plugin_file;
        $dir = dirname($plugin_file);
        $this->slug = ($dir !== '' && $dir !== '.') ? $dir : 'wpsss';
        $this->version = $version;

        self::ensure_core_loaded();

        if (class_exists('\WenPai\PluginCore\Updater\UpdaterClient')) {
            $options = [
                'slug' => $this->slug,
                'home_url' => self::PLUGIN_HOME_URL,
                'api_url' => self::API_URL,
                'override_filter' => 'wpsss_updater_override',
                'brand_callback' => [__CLASS__, 'resolve_whitelabel_brand'],
            ];

            if ($http_transport !== null) {
                $options['transport'] = static function (string $url, array $args) use ($http_transport) {
                    $is_post = strtoupper((string) ($args['method'] ?? 'GET')) === 'POST';
                    $resp = $http_transport($url, $args, $is_post);
                    if (is_object($resp) && !method_exists($resp, 'get_error_code')) {
                        return ['response' => ['code' => 0], 'body' => ''];
                    }
                    return $resp;
                };
            }

            $this->client = new \WenPai\PluginCore\Updater\UpdaterClient(
                $this->plugin_file,
                $this->version,
                $options
            );
            $this->registered = $this->client->register();
        }
    }

    /**
     * 防御性加载随包内置的 WenPai Plugin Core。
     */
    public static function ensure_core_loaded(): void
    {
        if (class_exists('\WenPai\PluginCore\Updater\UpdaterClient')) {
            return;
        }
        $core_loader = dirname(__DIR__) . '/lib/wenpai-admin-ui/core/load.php';
        if (is_readable($core_loader)) {
            require_once $core_loader;
        }
        if (!class_exists('\WenPai\PluginCore\Updater\UpdaterClient') && function_exists('wenpai_plugin_core_boot')) {
            wenpai_plugin_core_boot();
        }
    }

    /**
     * 通过 Wpsss_Ecosystem::display() 解析白标品牌名称。
     */
    public static function resolve_whitelabel_brand(): string
    {
        if (!class_exists('Wpsss_Ecosystem', false)) {
            return '';
        }
        $display = Wpsss_Ecosystem::display();
        return isset($display['brand']) && is_string($display['brand']) ? trim($display['brand']) : '';
    }

    public function client(): ?\WenPai\PluginCore\Updater\UpdaterClient
    {
        return $this->client;
    }

    public function is_registered(): bool
    {
        return $this->registered;
    }

    /**
     * 响应 WordPress Update URI 更新检查。
     *
     * @param array<string, mixed>|false|object $update
     * @param array<string, mixed>              $plugin_data
     * @param string                            $plugin_file
     * @param string[]                          $locales
     * @return array<string, mixed>|false|object
     */
    public function check_update($update, array $plugin_data, string $plugin_file, array $locales)
    {
        if (!($this->client instanceof \WenPai\PluginCore\Updater\UpdaterClient)) {
            return $update;
        }
        if (!isset($plugin_data['Version'])) {
            $plugin_data['Version'] = $this->version;
        }
        $result = $this->client->check_update($update, $plugin_data, $plugin_file, $locales);
        if (is_object($result)) {
            $media = self::normalize_update_assets(
                isset($result->icons) && is_array($result->icons) ? $result->icons : [],
                isset($result->url) ? (string) $result->url : ''
            );
            $result->icons = $media['icons'];
            $result->url = $media['url'];
        }
        return $result;
    }

    /**
     * 规范更新器图标与产品主页链接，避免损坏的远端 SVG 图标破坏后台更新表格。
     *
     * @param array<string, string> $icons
     * @return array{icons: array<string, string>, url: string}
     */
    public static function normalize_update_assets(array $icons, string $url = ''): array
    {
        unset($icons['svg']);

        if ($url === '' || strpos($url, 'wpcy.com/') === false) {
            $url = self::PLUGIN_HOME_URL;
        }

        return [
            'icons' => $icons,
            'url' => $url,
        ];
    }

    /**
     * 插件详情弹窗数据（plugins_api）。
     *
     * @param false|object|array<string, mixed> $result
     * @param string                            $action
     * @param object                            $args
     * @return false|object|array<string, mixed>
     */
    public function plugin_info($result, string $action, object $args)
    {
        if (!($this->client instanceof \WenPai\PluginCore\Updater\UpdaterClient)) {
            return $result;
        }
        return $this->client->plugin_info($result, $action, $args);
    }
}
