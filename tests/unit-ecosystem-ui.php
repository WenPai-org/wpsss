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
if (!defined('WPSSS_PRODUCT_URL')) {
    define('WPSSS_PRODUCT_URL', 'https://wpcy.com/');
}
if (!defined('WPSSS_DOCS_URL')) {
    define('WPSSS_DOCS_URL', 'https://wpcy.com/document');
}
if (!defined('WPSSS_SUPPORT_URL')) {
    define('WPSSS_SUPPORT_URL', 'https://wpcy.com/support/');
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

if (!function_exists('add_action')) {
    function add_action($hook, $callback, $priority = 10, $accepted_args = 1)
    {
        return add_filter($hook, $callback, $priority, $accepted_args);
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

if (!function_exists('esc_html')) {
    function esc_html($text)
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('esc_attr')) {
    function esc_attr($text)
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('esc_url')) {
    function esc_url($url)
    {
        return htmlspecialchars(trim((string) $url), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('sanitize_html_class')) {
    function sanitize_html_class($class, $fallback = '')
    {
        $sanitized = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $class);
        return $sanitized !== '' ? $sanitized : (string) $fallback;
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

require_once dirname(__DIR__) . '/lib/wenpai-admin-ui/php/class-wenpai-admin-icons.php';
require_once dirname(__DIR__) . '/lib/wenpai-admin-ui/php/class-wenpai-admin-shell.php';
require_once dirname(__DIR__) . '/lib/wenpai-admin-ui/php/class-wenpai-admin-ui.php';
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
wpsss_assert(isset($GLOBALS['wpsss_test_filters']['wenpai_admin_ui_site_diagnostics']), 'hooks wenpai_admin_ui_site_diagnostics alias');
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
wpsss_assert(version_compare(trim((string) file_get_contents($root . '/lib/wenpai-admin-ui/VERSION')), '0.16.0', '>='), 'vendored wenpai-admin-ui is >= 0.16.0');

$admin_php = (string) file_get_contents($root . '/includes/class-wpsss-admin.php');
wpsss_assert(strpos($admin_php, "'row_icon_style' => 'bare'") !== false, 'Shell enables row_icon_style => bare');

$help_php = (string) file_get_contents($root . '/templates/admin/tab-help.php');
wpsss_assert(strpos($help_php, 'Wenpai_Admin_UI::help_page(') !== false, 'tab-help uses Wenpai_Admin_UI::help_page()');
wpsss_assert(strpos($help_php, "'numbered' => true") === false, 'tab-help omits legacy numbered circles');

$settings_tpl = (string) file_get_contents($root . '/templates/admin/tab-settings.php');
wpsss_assert(strpos($settings_tpl, '<noscript>') === false, 'tab-settings omits noscript inside control_html (prevents wp_kses truncation)');
wpsss_assert(strpos($settings_tpl, 'wpsss-setup-hint__link') !== false, 'tab-settings styles wizard link with kit ghost button class');

$settings_trait = (string) file_get_contents($root . '/includes/admin/trait-wpsss-admin-settings.php');
wpsss_assert(strpos($settings_trait, "'tip' =>") !== false, 'settings schema uses tip popovers');
wpsss_assert(strpos($settings_trait, '留空保存时保持不变') !== false, 'settings keeps secret leave-blank note');

$admin_css = (string) file_get_contents($root . '/assets/css/admin.css');
wpsss_assert(strpos($admin_css, '.wpsss-pill::before') === false, 'admin.css removes status dots on .wpsss-pill');

$defaults = Wpsss_Options::defaults();
wpsss_assert(($defaults['keep_local'] ?? '') === '1', 'keep_local default stays 1');

$plugin_php = (string) file_get_contents($root . '/includes/class-wpsss-plugin.php');
wpsss_assert(strpos($plugin_php, 'Wpsss_Ecosystem') !== false, 'Wpsss_Plugin::boot wires Wpsss_Ecosystem');

// 5. wenpai_admin_ui_site_diagnostics alias parity
$diag_alias = apply_filters('wenpai_admin_ui_site_diagnostics', []);
wpsss_assert(($diag_alias['wpsss']['slug'] ?? '') === 'wpsss', 'alias diagnostics registers wpsss entry');
wpsss_assert(($diag_alias['wpsss']['label'] ?? '') === '文派智储', 'alias diagnostics default label is 文派智储');

// 6. L0 wenpai_plugin_display default + white-label hiding + custom link override
$default_display = Wpsss_Ecosystem::display();
wpsss_assert($default_display['brand'] === '文派智储', 'default display brand is 文派智储');
wpsss_assert($default_display['plugin_name'] === 'WPSSS', 'default display plugin_name is WPSSS');
wpsss_assert($default_display['menu_label'] === '智储', 'default display menu_label is 智储');
wpsss_assert($default_display['whitelabel'] === false, 'default display whitelabel is false');
wpsss_assert($default_display['hide_links'] === false, 'default display hide_links is false');
wpsss_assert($default_display['docs_url'] === WPSSS_DOCS_URL, 'default display preserves docs_url');
wpsss_assert($default_display['feedback_url'] === WPSSS_SUPPORT_URL, 'default display preserves feedback_url');
wpsss_assert($default_display['homepage_url'] === WPSSS_PRODUCT_URL, 'default display preserves homepage_url');
wpsss_assert(Wpsss_Ecosystem::footer_plugin_name($default_display) === 'WPSSS', 'default footer_plugin_name is WPSSS');

// Normal help page rendering (canonical L1 affiliated_plugins + official links)
$help_url_fn = static function (string $tab, array $extra = []): string {
    return add_query_arg(array_merge(['page' => 'wpsss', 'tab' => $tab], $extra), admin_url('options-general.php'));
};
$view = [
    'url' => $help_url_fn,
    'configured' => true,
    'display' => $default_display,
    'diagnostics' => $eco->diagnostics_card(),
];
ob_start();
include $root . '/templates/admin/tab-help.php';
$help_normal_html = (string) ob_get_clean();
wpsss_assert(strpos($help_normal_html, 'wenpai-help-page') !== false, 'normal help page renders wenpai-help-page');
wpsss_assert(strpos($help_normal_html, 'wenpai-quick-bar') !== false, 'normal help page renders quick_bar strip');
wpsss_assert(strpos($help_normal_html, 'is-numbered') === false, 'normal help page renders zero numbered blue circles');
wpsss_assert(strpos($help_normal_html, '文派联属插件') !== false, 'normal help page renders affiliated_plugins card');
wpsss_assert(strpos($help_normal_html, '文派叶子') !== false, 'normal affiliated list includes wp-china-yes');
wpsss_assert(strpos($help_normal_html, '文派心思') !== false, 'normal affiliated list includes wpmind');
wpsss_assert(strpos($help_normal_html, '文派小蜜蜂') !== false, 'normal affiliated list includes wpbee');
wpsss_assert(strpos($help_normal_html, '文派字库') !== false, 'normal affiliated list includes wpfonts');
wpsss_assert(strpos($help_normal_html, '笔笙编辑器') === false, 'normal affiliated list omits phantom bisheng');
wpsss_assert(strpos($help_normal_html, '浏览更多文派联属插件') === false, 'affiliated_plugins keeps show_all_drawer => false');
wpsss_assert(strpos($help_normal_html, '生态伙伴插件') === false, 'affiliated_plugins keeps show_partners => false');
wpsss_assert(strpos($help_normal_html, 'wpcy.com') !== false, 'normal help page includes official wpcy.com docs links');

// White-label filter override
$GLOBALS['wpsss_test_filters']['wenpai_plugin_display'] = [
    [
        'callback' => static function ($display, $slug) {
            if ($slug !== 'wpsss') {
                return $display;
            }
            $display['brand'] = '云端媒体存储';
            $display['whitelabel'] = true;
            return $display;
        },
        'priority' => 10,
        'args' => 2,
    ],
];
$wl_display = Wpsss_Ecosystem::display();
wpsss_assert($wl_display['brand'] === '云端媒体存储', 'whitelabel display overrides brand');
wpsss_assert($wl_display['menu_label'] === '存储', 'whitelabel menu_label defaults to functional 存储 instead of duplicating brand');
wpsss_assert($wl_display['whitelabel'] === true, 'whitelabel flag is true');
wpsss_assert($wl_display['hide_links'] === true, 'whitelabel sets hide_links to true');
wpsss_assert($wl_display['homepage_url'] === '', 'whitelabel clears default homepage_url');
wpsss_assert($wl_display['docs_url'] === '', 'whitelabel clears default docs_url');
wpsss_assert($wl_display['feedback_url'] === '', 'whitelabel clears default feedback_url');
wpsss_assert(Wpsss_Ecosystem::footer_plugin_name($wl_display) === '云端媒体存储', 'whitelabel footer_plugin_name avoids leaking WPSSS');

$diag_wl = apply_filters('wenpai_site_diagnostics', []);
wpsss_assert(($diag_wl['wpsss']['label'] ?? '') === '云端媒体存储', 'whitelabel diagnostics uses custom brand');
wpsss_assert(($diag_wl['wpsss']['plugin_name'] ?? '') === '云端媒体存储', 'whitelabel diagnostics plugin_name avoids leaking WPSSS');

$card_wl = $eco->diagnostics_card();
wpsss_assert(strpos((string) ($card_wl['meta'] ?? ''), '云端媒体存储') !== false, 'whitelabel diagnostics_card meta uses custom brand');
wpsss_assert(strpos((string) ($card_wl['meta'] ?? ''), 'WPSSS') === false, 'whitelabel diagnostics_card meta omits WPSSS');
wpsss_assert(strpos((string) ($card_wl['copy_text'] ?? ''), 'WPSSS') === false, 'whitelabel diagnostics_card copy_text omits WPSSS');

// Shell + Help page under white-label mode
$shell_wl = [
    'slug' => 'wpsss',
    'name' => $wl_display['brand'],
    'mark_html' => '<svg></svg>',
    'row_icon_style' => 'bare',
    'current' => 'help',
    'version' => Wpsss_Ecosystem::footer_plugin_name($wl_display) . ' ' . WPSSS_VERSION,
    'whitelabel' => $wl_display['whitelabel'],
    'doc_url' => $wl_display['docs_url'],
    'doc_label' => '使用文档',
    'help_url' => $help_url_fn('help'),
    'help_label' => '帮助',
    'feedback_url' => $wl_display['feedback_url'],
    'feedback_label' => '反馈',
];
ob_start();
Wenpai_Admin_Shell::open($shell_wl);
$view = [
    'url' => $help_url_fn,
    'configured' => true,
    'display' => $wl_display,
    'diagnostics' => $card_wl,
];
include $root . '/templates/admin/tab-help.php';
Wenpai_Admin_Shell::close($shell_wl);
$wl_page_html = (string) ob_get_clean();

wpsss_assert(strpos($wl_page_html, '云端媒体存储') !== false, 'whitelabel shell renders custom brand');
wpsss_assert(strpos($wl_page_html, '云端媒体存储 ' . WPSSS_VERSION) !== false, 'whitelabel footer renders custom name + version');
wpsss_assert(strpos($wl_page_html, '使用文档') === false, 'whitelabel shell and help hide default docs links');
wpsss_assert(strpos($wl_page_html, '反馈') === false, 'whitelabel shell and help hide default feedback links');
wpsss_assert(strpos($wl_page_html, 'wpcy.com') === false, 'whitelabel page leaks zero wpcy.com URLs or mentions');
wpsss_assert(strpos($wl_page_html, '文派联属插件') === false, 'whitelabel help hides uninstalled affiliated plugins card');

// White-label custom docs_url + custom plugin_name override
$GLOBALS['wpsss_test_filters']['wenpai_plugin_display'] = [
    [
        'callback' => static function ($display, $slug) {
            if ($slug !== 'wpsss') {
                return $display;
            }
            $display['brand'] = '企业对象存储';
            $display['plugin_name'] = 'EnterpriseOSS';
            $display['menu_label'] = '对象存储';
            $display['docs_url'] = 'https://docs.client.example/storage';
            $display['hide_links'] = true;
            return $display;
        },
        'priority' => 10,
        'args' => 2,
    ],
];
$custom_wl = Wpsss_Ecosystem::display();
wpsss_assert($custom_wl['menu_label'] === '对象存储', 'custom menu_label override is respected');
wpsss_assert($custom_wl['docs_url'] === 'https://docs.client.example/storage', 'custom docs_url survives hide_links');
wpsss_assert($custom_wl['feedback_url'] === '', 'unmodified feedback_url is still cleared under hide_links');
wpsss_assert(Wpsss_Ecosystem::footer_plugin_name($custom_wl) === 'EnterpriseOSS', 'custom plugin_name is used in footer');

// DB White-Label brand-only override (without explicit whitelabel/menu_label flags)
$GLOBALS['wpsss_test_filters']['wenpai_plugin_display'] = [
    [
        'callback' => static function ($display, $slug) {
            if ($slug !== 'wpsss') {
                return $display;
            }
            $display['brand'] = '测试数字工坊';
            return $display;
        },
        'priority' => 10,
        'args' => 2,
    ],
];
$db_brand_only = Wpsss_Ecosystem::display();
wpsss_assert($db_brand_only['whitelabel'] === true, 'DB brand override alone enables whitelabel');
wpsss_assert($db_brand_only['hide_links'] === true, 'DB brand override without explicit hide_links defaults hide_links to true');
wpsss_assert($db_brand_only['menu_label'] === '存储', 'DB brand override defaults menu_label to 存储 to prevent duplicate sidebar menus');
wpsss_assert(Wpsss_Ecosystem::footer_plugin_name($db_brand_only) === '测试数字工坊', 'DB brand override footer uses custom brand instead of WPSSS');
wpsss_assert($db_brand_only['homepage_url'] === '' && $db_brand_only['docs_url'] === '' && $db_brand_only['feedback_url'] === '', 'DB brand override suppresses default wpcy.com links');

// DB White-Label full metadata propagation (help_url, icon_style, logo_url, hide_logo, explicit hide_links=false)
$GLOBALS['wpsss_test_filters']['wenpai_plugin_display'] = [
    [
        'callback' => static function ($display, $slug) {
            if ($slug !== 'wpsss') {
                return $display;
            }
            $display['brand'] = '测试数字工坊 · 存储';
            $display['whitelabel'] = true;
            $display['hide_links'] = false;
            $display['help_url'] = 'https://agency.example.com/help';
            $display['docs_url'] = 'https://agency.example.com/docs';
            $display['feedback_url'] = 'https://agency.example.com/feedback';
            $display['icon_style'] = 'font';
            $display['logo_url'] = 'https://agency.example.com/logo.svg';
            $display['hide_logo'] = false;
            return $display;
        },
        'priority' => 10,
        'args' => 2,
    ],
];
$full_wl = Wpsss_Ecosystem::display();
wpsss_assert($full_wl['whitelabel'] === true && $full_wl['hide_links'] === false, 'explicit hide_links=false is honored under DB white-label');
wpsss_assert($full_wl['help_url'] === 'https://agency.example.com/help', 'custom help_url is propagated');
wpsss_assert($full_wl['icon_style'] === 'font' && $full_wl['logo_url'] === 'https://agency.example.com/logo.svg' && $full_wl['hide_logo'] === false, 'icon_style, logo_url, hide_logo are propagated');
wpsss_assert(strpos(Wpsss_Ecosystem::mark_html($full_wl), 'https://agency.example.com/logo.svg') !== false, 'mark_html renders custom logo_url');
$full_wl_hide = $full_wl;
$full_wl_hide['hide_logo'] = true;
wpsss_assert(Wpsss_Ecosystem::mark_html($full_wl_hide) === '', 'mark_html returns empty string when hide_logo=true');
$full_wl_font = $full_wl;
$full_wl_font['logo_url'] = '';
wpsss_assert(strpos(Wpsss_Ecosystem::mark_html($full_wl_font), '<svg') !== false, 'mark_html renders monochrome SVG under icon_style=font');

// plugins.php row meta stripping under DB white-label hide_links=true (even with empty brand)
$stripped_meta = Wpsss_Ecosystem::strip_official_row_meta([
    '<a href="https://wpcy.com/wpsss">插件主页</a>',
    '<a href="https://wpcy.com/document">文档</a>',
    '<a href="https://docs.agency.example/storage">企业文档</a>',
]);
wpsss_assert(count($stripped_meta) === 1 && strpos($stripped_meta[0], 'docs.agency.example') !== false, 'strip_official_row_meta removes wpcy.com links while preserving custom agency docs');

// Empty brand with hide_links=true avoids WPSSS leak in footer and strips official links
$GLOBALS['wpsss_test_filters']['wenpai_plugin_display'] = [
    [
        'callback' => static function ($display, $slug) {
            if ($slug !== 'wpsss') {
                return $display;
            }
            $display['whitelabel'] = true;
            $display['hide_links'] = true;
            return $display;
        },
        'priority' => 10,
        'args' => 2,
    ],
];
$eb_wl = Wpsss_Ecosystem::display();
wpsss_assert($eb_wl['menu_label'] === '存储', 'empty-brand white-label menu_label uses functional 存储');
wpsss_assert(Wpsss_Ecosystem::footer_plugin_name($eb_wl) === '对象存储', 'empty-brand white-label footer falls back to neutral 对象存储');
wpsss_assert($eb_wl['homepage_url'] === '' && $eb_wl['docs_url'] === '' && $eb_wl['feedback_url'] === '', 'empty-brand hide_links=true strips all default wpcy.com links');

// WPCY_WHITELABEL_HIDE_LINKS constant support (without filter)
$GLOBALS['wpsss_test_filters']['wenpai_plugin_display'] = [];
if (!defined('WPCY_WHITELABEL_HIDE_LINKS')) {
    define('WPCY_WHITELABEL_HIDE_LINKS', true);
}
$const_wl = Wpsss_Ecosystem::display();
wpsss_assert($const_wl['whitelabel'] === true, 'WPCY_WHITELABEL_HIDE_LINKS enables whitelabel');
wpsss_assert($const_wl['hide_links'] === true, 'WPCY_WHITELABEL_HIDE_LINKS enables hide_links');
wpsss_assert($const_wl['docs_url'] === '', 'WPCY_WHITELABEL_HIDE_LINKS clears default docs_url');
wpsss_assert($const_wl['feedback_url'] === '', 'WPCY_WHITELABEL_HIDE_LINKS clears default feedback_url');
wpsss_assert($const_wl['homepage_url'] === '', 'WPCY_WHITELABEL_HIDE_LINKS clears default homepage_url');

if ($failed > 0) {
    fwrite(STDERR, $failed . " failed\n");
    exit(1);
}
echo "all passed\n";
