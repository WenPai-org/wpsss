<?php
/**
 * Wave-7 S2 unlock gate unit tests for WPSSS (wp-china-yes + wpmind).
 */

declare(strict_types=1);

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

$GLOBALS['wpsss_s2_filters'] = [];
if (!function_exists('add_filter')) {
    function add_filter(string $tag, callable $callback, int $priority = 10, int $accepted_args = 1): bool
    {
        $GLOBALS['wpsss_s2_filters'][$tag][$priority][] = [$callback, $accepted_args];
        return true;
    }
}
if (!function_exists('apply_filters')) {
    function apply_filters(string $tag, $value, ...$args)
    {
        if (empty($GLOBALS['wpsss_s2_filters'][$tag])) {
            return $value;
        }
        ksort($GLOBALS['wpsss_s2_filters'][$tag]);
        foreach ($GLOBALS['wpsss_s2_filters'][$tag] as $callbacks) {
            foreach ($callbacks as $entry) {
                [$cb, $accepted] = $entry;
                $params = array_merge([$value], $args);
                $value = $cb(...array_slice($params, 0, max(1, (int) $accepted)));
            }
        }
        return $value;
    }
}

if (!function_exists('wp_parse_args')) {
    function wp_parse_args($args, $defaults = []): array
    {
        if (is_object($args)) {
            $parsed = get_object_vars($args);
        } elseif (is_array($args)) {
            $parsed = $args;
        } else {
            parse_str((string) $args, $parsed);
        }
        return is_array($defaults) ? array_merge($defaults, $parsed) : $parsed;
    }
}
if (!function_exists('add_action')) {
    function add_action(string $tag, callable $callback, int $priority = 10, int $accepted_args = 1): bool
    {
        return add_filter($tag, $callback, $priority, $accepted_args);
    }
}
if (!function_exists('remove_action')) {
    function remove_action(string $tag, $callback, int $priority = 10): bool
    {
        unset($tag, $callback, $priority);
        return true;
    }
}
if (!function_exists('wp_json_encode')) {
    function wp_json_encode($data, int $flags = 0, int $depth = 512)
    {
        return json_encode($data, $flags, $depth);
    }
}
if (!function_exists('add_query_arg')) {
    function add_query_arg($args, $url = ''): string
    {
        if (!is_array($args)) {
            return (string) $url;
        }
        $sep = strpos((string) $url, '?') === false ? '?' : '&';
        return (string) $url . $sep . http_build_query($args);
    }
}
if (!function_exists('wp_parse_url')) {
    function wp_parse_url(string $url, int $component = -1)
    {
        return parse_url($url, $component);
    }
}
if (!function_exists('is_multisite')) {
    function is_multisite(): bool
    {
        return false;
    }
}

if (!function_exists('admin_url')) {
    function admin_url($path = ''): string
    {
        return 'https://example.test/wp-admin/' . ltrim((string) $path, '/');
    }
}
if (!function_exists('wp_create_nonce')) {
    function wp_create_nonce($action = -1): string
    {
        return 'nonce-' . (string) $action;
    }
}
if (!function_exists('wp_strip_all_tags')) {
    function wp_strip_all_tags($text, $remove_breaks = false): string
    {
        $text = preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text);
        $text = strip_tags((string) $text);
        return $remove_breaks ? trim((string) preg_replace('/[\r\n\t ]+/', ' ', $text)) : trim($text);
    }
}
if (!function_exists('esc_attr')) {
    function esc_attr($text): string { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('esc_html')) {
    function esc_html($text): string { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('esc_url')) {
    function esc_url($url): string { return htmlspecialchars((string) $url, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('esc_html__')) {
    function esc_html__($text, $domain = 'default'): string { unset($domain); return esc_html($text); }
}

if (!function_exists('esc_textarea')) {
    function esc_textarea($text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('disabled')) {
    function disabled($disabled, $current = true, $display = true): string
    {
        $res = ((string) $disabled === (string) $current) ? " disabled='disabled'" : '';
        if ($display) {
            echo $res;
        }
        return $res;
    }
}
if (!function_exists('esc_attr__')) {
    function esc_attr__($text, $domain = 'default'): string { unset($domain); return esc_attr($text); }
}
if (!function_exists('sanitize_html_class')) {
    function sanitize_html_class($class, $fallback = ''): string {
        $san = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $class);
        return $san !== '' ? $san : (string) $fallback;
    }
}

if (!function_exists('checked')) {
    function checked($checked, $current = true, $display = true): string
    {
        $res = ((string) $checked === (string) $current) ? " checked='checked'" : '';
        if ($display) {
            echo $res;
        }
        return $res;
    }
}
if (!function_exists('selected')) {
    function selected($selected, $current = true, $display = true): string
    {
        $res = ((string) $selected === (string) $current) ? " selected='selected'" : '';
        if ($display) {
            echo $res;
        }
        return $res;
    }
}
if (!function_exists('is_wp_error')) {
    function is_wp_error($thing): bool
    {
        return $thing instanceof WP_Error;
    }
}
if (!function_exists('is_admin')) {
    function is_admin(): bool
    {
        return true;
    }
}
if (!function_exists('get_home_url')) {
    function get_home_url(): string
    {
        return 'https://example.test';
    }
}
if (!function_exists('get_bloginfo')) {
    function get_bloginfo($show = ''): string
    {
        return $show === 'version' ? '6.7' : 'Test Site';
    }
}

require_once dirname(__DIR__) . '/lib/wenpai-admin-ui/php/class-wenpai-admin-ui.php';
require_once dirname(__DIR__) . '/lib/wenpai-admin-ui/php/class-wenpai-admin-settings.php';
require_once dirname(__DIR__) . '/includes/class-wpsss-copy.php';
require_once dirname(__DIR__) . '/includes/class-wpsss-options.php';
require_once dirname(__DIR__) . '/includes/class-wpsss-driver.php';
require_once dirname(__DIR__) . '/includes/drivers/class-wpsss-driver-aliyun-oss.php';
require_once dirname(__DIR__) . '/includes/class-wpsss-wpmind.php';
require_once dirname(__DIR__) . '/includes/class-wpsss-plugin.php';
require_once dirname(__DIR__) . '/includes/class-wpsss-admin.php';

$failed = 0;
$assert = static function (bool $cond, string $label) use (&$failed): void {
    if ($cond) {
        echo "ok  {$label}\n";
        return;
    }
    $failed++;
    fwrite(STDERR, "FAIL  {$label}\n");
};

$wpcy_active = false;
$wpmind_active = false;
add_filter('wenpai_is_wp_china_yes_active', static function () use (&$wpcy_active) {
    return $wpcy_active;
});
$wpmind_available = false;
add_filter('wenpai_is_wpmind_active', static function () use (&$wpmind_active) {
    return $wpmind_active;
});
add_filter('wpmind_is_available', static function () use (&$wpmind_available) {
    return $wpmind_available;
});

$plugin = new Wpsss_Plugin();
$plugin->register_driver(new Wpsss_Driver_Aliyun_Oss());
$admin = new Wpsss_Admin($plugin);
$fw = $admin->getFramework();
$assert($fw instanceof Wenpai_Admin_Settings, 'getFramework returns Wenpai_Admin_Settings');

// 1. Locked state: inactive wp-china-yes & wpmind -> locked gate + disabled inputs
$wpcy_active = false;
$wpmind_active = false;
$wpcy_html = $fw->field_html('wpcy_suite_acceleration');
$wpmind_html = $fw->field_html('wpmind_moderation_enabled');

$assert(
    strpos($wpcy_html, 'data-wenpai-unlock-state="locked"') !== false
        && strpos($wpcy_html, 'data-wenpai-plugin-locked="1"') !== false
        && strpos($wpcy_html, ' disabled') !== false,
    'wpcy_suite_acceleration renders locked gate and disabled control when wp-china-yes inactive'
);
$assert(
    strpos($wpmind_html, 'data-wenpai-unlock-state="locked"') !== false
        && strpos($wpmind_html, 'data-wenpai-plugin-locked="1"') !== false
        && strpos($wpmind_html, ' disabled') !== false,
    'wpmind_moderation_enabled renders locked gate and disabled control when wpmind inactive'
);

// 2. Server-side sanitize rejects forged POST mutations while inactive
update_option(Wpsss_Options::OPTION_KEY, Wpsss_Options::defaults());
$san_locked = Wpsss_Options::sanitize([
    'bucket' => 'free-bucket',
    'wpcy_suite_acceleration' => '1',
    'wpmind_moderation_enabled' => '1',
]);
$assert(
    $san_locked['bucket'] === 'free-bucket'
        && $san_locked['wpcy_suite_acceleration'] === '0'
        && $san_locked['wpmind_moderation_enabled'] === '0',
    'Wpsss_Options::sanitize preserves free bucket and rejects locked S2 fields when hubs inactive'
);
$fw_san_locked = $fw->sanitize([
    'wpcy_suite_acceleration' => '1',
    'wpmind_moderation_enabled' => '1',
]);
$assert(
    empty($fw_san_locked['wpcy_suite_acceleration']) && empty($fw_san_locked['wpmind_moderation_enabled']),
    'Wenpai_Admin_Settings::sanitize also rejects locked S2 fields when hubs inactive'
);

// 2b. Q4: WPMind plugin active BUT 0 AI providers configured -> toggle stays natively disabled & cannot toggle ON
$wpcy_active = true;
$wpmind_active = true;
$wpmind_available = false;
$wpmind_no_provider_html = $fw->field_html('wpmind_moderation_enabled');
$assert(
    strpos($wpmind_no_provider_html, 'data-wenpai-plugin-locked="1"') !== false
        && strpos($wpmind_no_provider_html, ' disabled') !== false,
    'Q4: wpmind_moderation_enabled renders disabled when wpmind active with 0 AI providers configured'
);
$san_no_provider = Wpsss_Options::sanitize(['wpmind_moderation_enabled' => '1']);
$fw_san_no_provider = $fw->sanitize(['wpmind_moderation_enabled' => '1']);
$assert(
    $san_no_provider['wpmind_moderation_enabled'] === '0' && empty($fw_san_no_provider['wpmind_moderation_enabled']),
    'Q4: sanitize blocks toggling wpmind_moderation_enabled ON when wpmind has 0 AI providers'
);

// 3. Unlocked state: active hubs (+ WPMind provider configured) -> enabled controls, unlocked gate pill, sanitize accepts mutation
$wpcy_active = true;
$wpmind_active = true;
$wpmind_available = true;
$wpcy_unlocked_html = $fw->field_html('wpcy_suite_acceleration');
$wpmind_unlocked_html = $fw->field_html('wpmind_moderation_enabled');
$assert(
    strpos($wpcy_unlocked_html, 'data-wenpai-plugin-locked="1"') === false
        && strpos($wpcy_unlocked_html, ' disabled') === false,
    'wpcy_suite_acceleration unlocks control when wp-china-yes active'
);
$assert(
    strpos($wpmind_unlocked_html, 'data-wenpai-plugin-locked="1"') === false
        && strpos($wpmind_unlocked_html, ' disabled') === false,
    'wpmind_moderation_enabled unlocks control when wpmind active'
);

$gate_wpcy_on = Wenpai_Admin_UI::unlock_gate_html(['requires_plugin' => 'wp-china-yes']);
$gate_wpmind_on = Wenpai_Admin_UI::unlock_gate_html(['requires_plugin' => 'wpmind']);
$assert(
    strpos($gate_wpcy_on, 'data-wenpai-unlock-state="unlocked"') !== false
        && strpos($gate_wpcy_on, '已联动') !== false,
    'native unlock_gate switches to unlocked + 已联动 when wp-china-yes active'
);
$assert(
    strpos($gate_wpmind_on, 'data-wenpai-unlock-state="unlocked"') !== false
        && strpos($gate_wpmind_on, '已联动') !== false,
    'native unlock_gate switches to unlocked + 已联动 when wpmind active'
);

$san_unlocked = Wpsss_Options::sanitize([
    'wpcy_suite_acceleration' => '1',
    'wpmind_moderation_enabled' => '1',
]);
$assert(
    $san_unlocked['wpcy_suite_acceleration'] === '1' && $san_unlocked['wpmind_moderation_enabled'] === '1',
    'Wpsss_Options::sanitize persists S2 toggles when hubs active'
);

// 4. White-label suppresses official external links
$wpcy_active = false;
$wpmind_active = false;
$wl_wpcy = Wenpai_Admin_UI::unlock_gate_html(['requires_plugin' => 'wp-china-yes', 'whitelabel' => true]);
$wl_wpmind = Wenpai_Admin_UI::unlock_gate_html(['requires_plugin' => 'wpmind', 'whitelabel' => true]);
$assert(
    strpos($wl_wpcy, 'wpcy.com') === false && strpos($wl_wpcy, 'wenpai.org') === false
        && strpos($wl_wpmind, 'wpcy.com') === false && strpos($wl_wpmind, 'wenpai.org') === false,
    'whitelabel suppresses wpcy.com and wenpai.org links in unlock_gate'
);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
