<?php
/**
 * Regression test for WP 6.7+ `_load_textdomain_just_in_time` notice guard.
 *
 * Ensures loading `wpsss.php` and running `plugins_loaded` before `init` never
 * invokes `__()` / `esc_html__()` / `esc_attr__()` for the `wpsss` textdomain,
 * while still registering `SuiteRegistrar` identically on `init`.
 */

declare(strict_types=1);

$php_issues = [];
set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline) use (&$php_issues): bool {
    $php_issues[] = sprintf("[%d] %s (%s:%d)", $errno, $errstr, basename($errfile), $errline);
    return true;
});

$root = dirname(__DIR__);
define("ABSPATH", $root . "/");
define("WPINC", "wp-includes");
define("WENPAI_CORE_UNIT_TEST", true);

$GLOBALS["wpsss_et_state"] = [
    "actions" => [],
    "filters" => [],
    "did_action" => [],
    "early_i18n" => [],
    "post_init_i18n" => [],
    "options" => [],
    "crons" => [],
];

function did_action($hook): int {
    return (int) ($GLOBALS["wpsss_et_state"]["did_action"][(string) $hook] ?? 0);
}
function add_action($hook, $cb, $priority = 10, $accepted_args = 1): bool {
    $GLOBALS["wpsss_et_state"]["actions"][(string) $hook][(int) $priority][] = [$cb, (int) $accepted_args];
    return true;
}
function add_filter($hook, $cb, $priority = 10, $accepted_args = 1): bool {
    $GLOBALS["wpsss_et_state"]["filters"][(string) $hook][(int) $priority][] = [$cb, (int) $accepted_args];
    return true;
}
function do_action($hook, ...$args): void {
    $hook = (string) $hook;
    $GLOBALS["wpsss_et_state"]["did_action"][$hook] = ($GLOBALS["wpsss_et_state"]["did_action"][$hook] ?? 0) + 1;
    $bucket = $GLOBALS["wpsss_et_state"]["actions"][$hook] ?? [];
    ksort($bucket);
    foreach ($bucket as $items) {
        foreach ($items as $item) {
            call_user_func_array($item[0], array_slice($args, 0, max(0, (int) $item[1])));
        }
    }
}
function apply_filters($hook, $value, ...$args) {
    $bucket = $GLOBALS["wpsss_et_state"]["filters"][(string) $hook] ?? [];
    ksort($bucket);
    foreach ($bucket as $items) {
        foreach ($items as $item) {
            $value = call_user_func_array($item[0], array_slice(array_merge([$value], $args), 0, max(0, (int) $item[1])));
        }
    }
    return $value;
}
function wpsss_et_record_i18n(string $text, ?string $domain): string {
    if ($domain === "wpsss") {
        if (did_action("init") < 1) {
            $GLOBALS["wpsss_et_state"]["early_i18n"][] = $text;
        } else {
            $GLOBALS["wpsss_et_state"]["post_init_i18n"][] = $text;
        }
    }
    return $text;
}
function __($text, $domain = "default"): string { return wpsss_et_record_i18n((string) $text, is_string($domain) ? $domain : null); }
function esc_html__($text, $domain = "default"): string { return htmlspecialchars(wpsss_et_record_i18n((string) $text, is_string($domain) ? $domain : null), ENT_QUOTES, "UTF-8"); }
function esc_attr__($text, $domain = "default"): string { return htmlspecialchars(wpsss_et_record_i18n((string) $text, is_string($domain) ? $domain : null), ENT_QUOTES, "UTF-8"); }
function plugin_dir_path($file): string { return rtrim(dirname((string) $file), "/\\") . "/"; }
function plugin_basename($file): string { unset($file); return "wpsss/wpsss.php"; }
function load_plugin_textdomain(string $domain, $deprecated = false, $rel_path = false): bool {
    $GLOBALS["wpsss_et_state"]["textdomains"][] = ["domain" => $domain, "rel_path" => $rel_path, "init_count" => did_action("init")];
    return true;
}
function register_deactivation_hook($file, $cb): void { unset($file, $cb); }
function is_multisite(): bool { return false; }
function get_option($name, $default = false) { return $GLOBALS["wpsss_et_state"]["options"][(string) $name] ?? $default; }
function update_option($name, $value, $autoload = null): bool { unset($autoload); $GLOBALS["wpsss_et_state"]["options"][(string) $name] = $value; return true; }
function wp_next_scheduled($hook) { return $GLOBALS["wpsss_et_state"]["crons"][(string) $hook] ?? false; }
function wp_schedule_event($ts, $recurrence, $hook): bool { $GLOBALS["wpsss_et_state"]["crons"][(string) $hook] = [$ts, $recurrence]; return true; }
function wp_clear_scheduled_hook($hook): int { unset($GLOBALS["wpsss_et_state"]["crons"][(string) $hook]); return 1; }
function home_url($path = ""): string { return "http://example.invalid/" . ltrim((string) $path, "/"); }
function admin_url($path = ""): string { return "http://example.invalid/wp-admin/" . ltrim((string) $path, "/"); }
function sanitize_key($v): string { return (string) preg_replace("/[^a-z0-9_\\-]/", "", strtolower((string) $v)); }
function wp_parse_url($url, $component = -1) { return parse_url((string) $url, $component); }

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

require_once $root . "/wpsss.php";
$assert($GLOBALS["wpsss_et_state"]["early_i18n"] === [], "Loading wpsss.php does not call wpsss textdomain before init");

do_action("plugins_loaded");
$assert($GLOBALS["wpsss_et_state"]["early_i18n"] === [], "plugins_loaded boot triggers zero early wpsss textdomain calls");
$assert(
    !class_exists("\\WenPai\\PluginCore\\Ecosystem\\SuiteRegistrar", false)
        || \WenPai\PluginCore\Ecosystem\SuiteRegistrar::beacon("wpsss") === null,
    "SuiteRegistrar registration is deferred until init when WPINC is defined"
);

// Direct pre-init call safety guard.
$assert(Wpsss_Telemetry::register_suite() === true, "Direct pre-init register_suite() still succeeds");
$assert($GLOBALS["wpsss_et_state"]["early_i18n"] === [], "Direct pre-init register_suite() triggers zero early wpsss textdomain calls");
$pre_meta = \WenPai\PluginCore\Ecosystem\SuiteRegistrar::display_meta("wpsss");
$assert(($pre_meta["name"] ?? "") === "文派智储", "Pre-init fallback name stays 文派智储");

// Reset and simulate normal WordPress `init` hook execution.
\WenPai\PluginCore\Ecosystem\SuiteRegistrar::reset_for_tests();
do_action("init");
$assert(\WenPai\PluginCore\Ecosystem\SuiteRegistrar::beacon("wpsss") !== null, "init hook registers SuiteRegistrar & UsageBeacon cleanly");
$post_meta = \WenPai\PluginCore\Ecosystem\SuiteRegistrar::display_meta("wpsss");
$assert(($post_meta["name"] ?? "") === "文派智储", "Post-init SuiteRegistrar display_meta resolves 文派智储");
$assert(in_array("文派智储", $GLOBALS["wpsss_et_state"]["post_init_i18n"], true), "Post-init SuiteRegistrar resolves name via __() once init has fired");
$td_calls = $GLOBALS["wpsss_et_state"]["textdomains"] ?? [];
$assert(count($td_calls) === 1 && ($td_calls[0]["domain"] ?? "") === "wpsss" && ($td_calls[0]["rel_path"] ?? "") === "wpsss/languages" && ($td_calls[0]["init_count"] ?? 0) >= 1, "load_plugin_textdomain(wpsss) fires strictly on init@1, never plugins_loaded");
$assert($GLOBALS["wpsss_et_state"]["early_i18n"] === [], "Zero early wpsss textdomain calls across full plugins_loaded -> init lifecycle");
$assert($php_issues === [], "Zero PHP notices/warnings during plugins_loaded -> init boot" . ($php_issues ? ": " . implode("; ", $php_issues) : ""));

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed, {$passed} passed\n");
    exit(1);
}
echo "{$passed} passed\n";
