<?php
declare(strict_types=1);

/**
 * 离线单元测试：验证 uninstall.php 在单站点与多站点分页（>50 子站）下的清理行为。
 */

$uninstall_file = dirname(__DIR__) . '/uninstall.php';

$run_harness = static function (bool $multisite, int $site_count) use ($uninstall_file): array {
    $runner = <<<'PHP'
define('WP_UNINSTALL_PLUGIN', 'wpsss/wpsss.php');
define('ABSPATH', dirname($argv[1]) . '/');

$ms = $argv[2] === '1';
$total_sites = (int) $argv[3];

$GLOBALS['wpsss_test_state'] = [
    'ms' => $ms,
    'blog_id' => 1,
    'blog_stack' => [],
    'options' => [],
    'site_options' => [
        'wpsss_network_options' => ['bucket' => 'net'],
        'wenpai_multisite_wpsss_network' => ['bucket' => 'net2'],
        'unrelated_network_key' => 'keep',
    ],
    'cleared_crons' => [],
    'deleted_transients' => [],
    'deleted_site_transients' => [],
    'get_sites_batches' => [],
];

for ($b = 1; $b <= max(1, $total_sites); $b++) {
    $GLOBALS['wpsss_test_state']['options'][$b] = [
        'wpsss_options' => ['bucket' => 'b' . $b],
        'wpsss_history' => ['ok'],
        'wpsss_owns_upload_url_path' => '1',
        'upload_url_path' => 'https://cdn.example.com/b' . $b,
        'foreign_option' => 'keep',
    ];
}

function is_multisite(): bool { return $GLOBALS['wpsss_test_state']['ms']; }
function get_current_blog_id(): int { return $GLOBALS['wpsss_test_state']['blog_id']; }
function switch_to_blog(int $id): bool {
    $GLOBALS['wpsss_test_state']['blog_stack'][] = $GLOBALS['wpsss_test_state']['blog_id'];
    $GLOBALS['wpsss_test_state']['blog_id'] = $id;
    return true;
}
function restore_current_blog(): bool {
    $prev = array_pop($GLOBALS['wpsss_test_state']['blog_stack']);
    if ($prev !== null) {
        $GLOBALS['wpsss_test_state']['blog_id'] = $prev;
    }
    return true;
}
function get_sites(array $args = []): array {
    global $total_sites;
    $num = (int) ($args['number'] ?? 100);
    $off = (int) ($args['offset'] ?? 0);
    $fields = (string) ($args['fields'] ?? '');
    $GLOBALS['wpsss_test_state']['get_sites_batches'][] = ['number' => $num, 'offset' => $off, 'fields' => $fields];
    $all = range(1, $total_sites);
    $slice = $num === 0 ? $all : array_slice($all, $off, $num);
    if ($fields === 'ids') {
        return $slice;
    }
    return array_map(static fn (int $id) => (object) ['blog_id' => $id], $slice);
}
function get_option(string $k, $default = false) {
    $b = $GLOBALS['wpsss_test_state']['blog_id'];
    return $GLOBALS['wpsss_test_state']['options'][$b][$k] ?? $default;
}
function delete_option(string $k): bool {
    $b = $GLOBALS['wpsss_test_state']['blog_id'];
    unset($GLOBALS['wpsss_test_state']['options'][$b][$k]);
    return true;
}
function delete_site_option(string $k): bool {
    unset($GLOBALS['wpsss_test_state']['site_options'][$k]);
    return true;
}
function wp_clear_scheduled_hook(string $hook): int {
    $b = $GLOBALS['wpsss_test_state']['blog_id'];
    $GLOBALS['wpsss_test_state']['cleared_crons'][$b][] = $hook;
    return 1;
}
function delete_transient(string $k): bool {
    $b = $GLOBALS['wpsss_test_state']['blog_id'];
    $GLOBALS['wpsss_test_state']['deleted_transients'][$b][] = $k;
    return true;
}
function delete_site_transient(string $k): bool {
    $GLOBALS['wpsss_test_state']['deleted_site_transients'][] = $k;
    return true;
}
function delete_metadata(string $type, int $id, string $key, $val = '', bool $all = false): bool {
    return true;
}
function sanitize_text_field($v): string { return trim((string) $v); }
function esc_url_raw($v): string { return trim((string) $v); }
function untrailingslashit($v): string { return rtrim((string) $v, '/'); }
function sanitize_key($v): string { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $v)) ?: ''; }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }

require $argv[1];
echo json_encode($GLOBALS['wpsss_test_state']);
PHP;

    $tmp = tempnam(sys_get_temp_dir(), 'wpsss_uninst_');
    file_put_contents($tmp, "<?php
" . $runner);
    $cmd = sprintf(
        '%s %s %s %s %d',
        escapeshellarg(PHP_BINARY),
        escapeshellarg($tmp),
        escapeshellarg($uninstall_file),
        $multisite ? '1' : '0',
        $site_count
    );
    $out = (string) shell_exec($cmd);
    @unlink($tmp);
    $decoded = json_decode($out, true);
    if (!is_array($decoded)) {
        fwrite(STDERR, "Harness failed: {$out}
");
        exit(1);
    }
    return $decoded;
};

$failed = 0;
$assert = static function (bool $cond, string $msg) use (&$failed): void {
    if ($cond) {
        echo "ok  {$msg}
";
        return;
    }
    $failed++;
    fwrite(STDERR, "FAIL  {$msg}
");
};

$single = $run_harness(false, 1);
$assert(!isset($single['options'][1]['wpsss_options']), 'single-site deletes wpsss_options');
$assert(($single['options'][1]['foreign_option'] ?? '') === 'keep', 'single-site preserves foreign options');
$assert(in_array('wpsss_offload_cron_event', $single['cleared_crons'][1] ?? [], true), 'single-site clears cron');

$multi = $run_harness(true, 65);
$assert(!isset($multi['site_options']['wpsss_network_options']), 'multisite deletes wpsss_network_options');
$assert(!isset($multi['site_options']['wenpai_multisite_wpsss_network']), 'multisite deletes wenpai_multisite_wpsss_network');
$assert(($multi['site_options']['unrelated_network_key'] ?? '') === 'keep', 'multisite preserves unrelated site_option');
$assert(in_array('wpsss_update_meta', $multi['deleted_site_transients'], true), 'multisite deletes site transient');
$assert(!isset($multi['options'][1]['wpsss_options']) && !isset($multi['options'][65]['wpsss_options']), 'multisite cleans all 65 blogs across paginated batches');
$assert(in_array('wpsss_offload_cron_event', $multi['cleared_crons'][65] ?? [], true), 'multisite clears cron on blog #65');
$assert(in_array('wpsss_offload_runlock', $multi['deleted_transients'][65] ?? [], true), 'multisite clears transients on blog #65');
$assert(($multi['get_sites_batches'][0]['number'] ?? 0) === 50 && ($multi['get_sites_batches'][1]['offset'] ?? 0) === 50, 'uninstall.php paginates get_sites in batches of 50');

if ($failed > 0) {
    exit(1);
}
echo "all passed
";
