<?php

if (!defined('ABSPATH') && !defined('WPSSS_TEST')) {
    exit;
}

/**
 * 白标品牌解析、插件列表外链过滤与顶栏/页脚渲染助手。
 */
trait Wpsss_Ecosystem_Display
{
    /**
     * 官方域名清单（开启隐藏官方链接时自动剥离）。
     *
     * @return string[]
     */
    private static function official_hosts(): array
    {
        return [
            'wpcy.com',
            'meta.cyberforums.com',
        ];
    }

    /**
     * 解析白标品牌与链接显示信息（遵循 `wenpai_plugin_display` 契约）。
     *
     * @return array{
     *     brand: string,
     *     plugin_name: string,
     *     menu_label: string,
     *     homepage_url: string,
     *     docs_url: string,
     *     feedback_url: string,
     *     help_url: string,
     *     icon_style: string,
     *     logo_url: string,
     *     hide_logo: bool,
     *     whitelabel: bool,
     *     hide_links: bool
     * }
     */
    public static function display(): array
    {
        $default_brand = __('文派智储', 'wpsss');
        $defaults = [
            'brand' => $default_brand,
            'plugin_name' => 'WPSSS',
            'menu_label' => __('智储', 'wpsss'),
            'homepage_url' => defined('WPSSS_PRODUCT_URL') ? (string) constant('WPSSS_PRODUCT_URL') : 'https://wpcy.com/wpsss',
            'docs_url' => defined('WPSSS_DOCS_URL') ? (string) constant('WPSSS_DOCS_URL') : 'https://wpcy.com/document',
            'feedback_url' => defined('WPSSS_SUPPORT_URL') ? (string) constant('WPSSS_SUPPORT_URL') : 'https://meta.cyberforums.com/c/wenpai-org/2',
            'help_url' => '',
            'icon_style' => 'brand',
            'logo_url' => '',
            'hide_logo' => false,
            'whitelabel' => false,
            'hide_links' => false,
        ];

        $filter_input = $defaults;
        $filter_input['hide_links'] = null;

        $filtered = function_exists('apply_filters')
            ? apply_filters('wenpai_plugin_display', $filter_input, 'wpsss')
            : $filter_input;

        if (!is_array($filtered)) {
            $filtered = $filter_input;
        }

        $merged = array_merge($defaults, $filtered);

        $brand = isset($merged['brand']) && is_scalar($merged['brand']) && trim((string) $merged['brand']) !== ''
            ? trim((string) $merged['brand'])
            : $default_brand;
        $plugin_name = isset($merged['plugin_name']) && is_scalar($merged['plugin_name']) && trim((string) $merged['plugin_name']) !== ''
            ? trim((string) $merged['plugin_name'])
            : $defaults['plugin_name'];

        $const_wl = defined('WPCY_WHITELABEL') && (bool) constant('WPCY_WHITELABEL');
        $const_hide_links = defined('WPCY_WHITELABEL_HIDE_LINKS') && (bool) constant('WPCY_WHITELABEL_HIDE_LINKS');
        $raw_hide_links = array_key_exists('hide_links', $filtered) ? $filtered['hide_links'] : null;

        $whitelabel = !empty($filtered['whitelabel'])
            || ($raw_hide_links !== null && (bool) $raw_hide_links)
            || $const_wl
            || $const_hide_links
            || $brand !== $default_brand;

        if ($raw_hide_links !== null) {
            $hide_links = (bool) $raw_hide_links || $const_hide_links;
        } else {
            $hide_links = $whitelabel || $const_hide_links;
        }

        $default_menu = $defaults['menu_label'];
        $raw_menu = isset($filtered['menu_label']) && is_scalar($filtered['menu_label'])
            ? trim((string) $filtered['menu_label'])
            : '';
        if ($whitelabel) {
            $menu_label = ($raw_menu !== '' && $raw_menu !== $default_brand && $raw_menu !== $default_menu)
                ? $raw_menu
                : __('存储', 'wpsss');
        } else {
            $menu_label = $raw_menu !== '' ? $raw_menu : $default_menu;
        }

        $raw_icon_style = isset($merged['icon_style']) && is_scalar($merged['icon_style'])
            ? strtolower(trim((string) $merged['icon_style']))
            : 'brand';
        $icon_style = $raw_icon_style === 'font' ? 'font' : 'brand';

        $logo_url = isset($merged['logo_url']) && is_scalar($merged['logo_url'])
            ? trim((string) $merged['logo_url'])
            : '';
        if ($logo_url !== '' && !preg_match('#^https?://#i', $logo_url)) {
            $logo_url = '';
        }
        $hide_logo = !empty($merged['hide_logo']);

        $homepage_url = isset($merged['homepage_url']) && is_scalar($merged['homepage_url'])
            ? trim((string) $merged['homepage_url'])
            : '';
        $docs_url = isset($merged['docs_url']) && is_scalar($merged['docs_url'])
            ? trim((string) $merged['docs_url'])
            : '';
        $feedback_url = isset($merged['feedback_url']) && is_scalar($merged['feedback_url'])
            ? trim((string) $merged['feedback_url'])
            : '';
        $help_url = isset($merged['help_url']) && is_scalar($merged['help_url'])
            ? trim((string) $merged['help_url'])
            : '';

        if ($hide_links) {
            if ($homepage_url === $defaults['homepage_url'] || self::is_official_url($homepage_url)) {
                $homepage_url = '';
            }
            if ($docs_url === $defaults['docs_url'] || self::is_official_url($docs_url)) {
                $docs_url = '';
            }
            if ($feedback_url === $defaults['feedback_url'] || self::is_official_url($feedback_url)) {
                $feedback_url = '';
            }
            if (self::is_official_url($help_url)) {
                $help_url = '';
            }
        }

        return [
            'brand' => $brand,
            'plugin_name' => $plugin_name,
            'menu_label' => $menu_label,
            'homepage_url' => $homepage_url,
            'docs_url' => $docs_url,
            'feedback_url' => $feedback_url,
            'help_url' => $help_url,
            'icon_style' => $icon_style,
            'logo_url' => $logo_url,
            'hide_logo' => $hide_logo,
            'whitelabel' => $whitelabel,
            'hide_links' => $hide_links,
        ];
    }

    /**
     * 判断 URL 是否指向文派官方域名。
     */
    public static function is_official_url(string $url): bool
    {
        if ($url === '') {
            return false;
        }
        $parts = function_exists('wp_parse_url') ? wp_parse_url($url) : parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return false;
        }
        $host = strtolower(rtrim((string) $parts['host'], '.'));
        foreach (self::official_hosts() as $official) {
            if ($host === $official || substr($host, -strlen('.' . $official)) === '.' . $official) {
                return true;
            }
        }
        return false;
    }

    /**
     * 注册插件列表页操作与元数据链接，并在白标隐藏链接模式下过滤官方外链。
     */
    public static function register_plugin_links(string $plugin_file): void
    {
        if (!class_exists('Wenpai_Admin_Shell', false)) {
            return;
        }
        $display = self::display();
        $suppress = !empty($display['whitelabel']) && !empty($display['hide_links']);
        $homepage_url = $suppress
            ? $display['homepage_url']
            : ($display['homepage_url'] !== '' ? $display['homepage_url'] : 'https://wpcy.com/wpsss');
        $docs_url = $suppress
            ? $display['docs_url']
            : ($display['docs_url'] !== '' ? $display['docs_url'] : 'https://wpcy.com/document');

        $network_settings_url = class_exists('Wpsss_Multisite_UI', false)
            ? Wpsss_Multisite_UI::network_settings_url()
            : (function_exists('network_admin_url') ? network_admin_url('settings.php?page=wpsss-network') : '');

        Wenpai_Admin_Shell::register_plugin_links(
            $plugin_file,
            [
                'slug' => 'wpsss',
                'menu_slug' => 'wpsss',
                'network_settings_url' => $network_settings_url,
                'homepage_url' => $homepage_url,
                'docs_url' => $docs_url,
                'support_url' => $display['feedback_url'],
            ]
        );

        if (function_exists('add_filter') && function_exists('plugin_basename')) {
            $basename = plugin_basename($plugin_file);
            add_filter(
                'plugin_row_meta',
                static function ($links, $file) use ($basename) {
                    if (!is_array($links) || $file !== $basename) {
                        return $links;
                    }
                    $live = self::display();
                    if (empty($live['whitelabel']) || empty($live['hide_links'])) {
                        return $links;
                    }
                    return self::strip_official_row_meta($links);
                },
                20,
                2
            );
        }
    }

    /**
     * 过滤 plugins.php 元数据中的官方外链，保留白标自定义文档链接。
     *
     * @param array<int|string, mixed> $links
     * @return array<int, mixed>
     */
    public static function strip_official_row_meta(array $links): array
    {
        $kept = [];
        foreach ($links as $link_html) {
            if (is_string($link_html) && preg_match('/href=[\'"]([^\'"]+)[\'"]/i', $link_html, $m)) {
                $href = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
                if (self::is_official_url($href)) {
                    continue;
                }
            }
            $kept[] = $link_html;
        }
        return $kept;
    }

    /**
     * 生成顶栏品牌图标 HTML（遵循 hide_logo、logo_url 与 icon_style 白标配置）。
     *
     * @param array<string, mixed>|null $display
     */
    public static function mark_html(?array $display = null): string
    {
        $meta = $display ?? self::display();
        if (!empty($meta['hide_logo'])) {
            return '';
        }
        $logo_url = isset($meta['logo_url']) && is_scalar($meta['logo_url'])
            ? trim((string) $meta['logo_url'])
            : '';
        if ($logo_url !== '' && preg_match('#^https?://#i', $logo_url)) {
            $alt = isset($meta['brand']) && is_scalar($meta['brand']) ? (string) $meta['brand'] : '';
            return '<img class="wpsss-mark-img" src="' . esc_url($logo_url) . '" alt="' . esc_attr($alt) . '" width="18" height="18">';
        }
        if (isset($meta['icon_style']) && $meta['icon_style'] === 'font') {
            if (class_exists('Wenpai_Admin_Icons', false)) {
                return Wenpai_Admin_Icons::svg('server');
            }
            return class_exists('Wpsss_Icons', false) ? Wpsss_Icons::svg('server') : '';
        }
        return class_exists('Wpsss_Icons', false) ? Wpsss_Icons::svg('cloud') : '';
    }

    /**
     * 返回页脚与诊断摘要使用的插件名（符合 D-53 与白标防泄露规则）。
     *
     * @param array<string, mixed>|null $display
     */
    public static function footer_plugin_name(?array $display = null): string
    {
        $meta = $display ?? self::display();
        $default_brand = __('文派智储', 'wpsss');
        $plugin_name = isset($meta['plugin_name']) && is_scalar($meta['plugin_name']) && trim((string) $meta['plugin_name']) !== ''
            ? trim((string) $meta['plugin_name'])
            : 'WPSSS';
        $brand = isset($meta['brand']) && is_scalar($meta['brand']) && trim((string) $meta['brand']) !== ''
            ? trim((string) $meta['brand'])
            : $default_brand;

        if (!empty($meta['whitelabel']) && $plugin_name === 'WPSSS') {
            return $brand !== $default_brand ? $brand : __('对象存储', 'wpsss');
        }
        return $plugin_name;
    }

}
