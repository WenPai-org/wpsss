<?php
/**
 * Minimal WordPress Multisite & Core Abilities stubs for G-WPMU-02 offline tests.
 */

declare(strict_types=1);

define('WPSSS_TEST', true);
define('WPSSS_VERSION', '0.9.3');
define('DAY_IN_SECONDS', 86400);
define('MINUTE_IN_SECONDS', 60);

require dirname(__DIR__) . '/wp-stubs.php';

$GLOBALS['wpsss_ms'] = false;
$GLOBALS['wpsss_blog_id'] = 1;
$GLOBALS['wpsss_site_options_store'] = [];
$GLOBALS['wpsss_can_manage_options'] = false;
$GLOBALS['wpsss_hooks_actions'] = [];
$GLOBALS['wpsss_hooks_filters'] = [];
$GLOBALS['wpsss_registered_categories'] = [];
$GLOBALS['wpsss_registered_abilities'] = [];
$GLOBALS['wpsss_transients'] = [];
$GLOBALS['wpsss_scheduled'] = [];
$GLOBALS['wpsss_posts_mock'] = [];
$GLOBALS['wpsss_post_meta_mock'] = [];
$GLOBALS['wpsss_upload_dir'] = [
    'basedir' => '/tmp/wpsss-g-wpmu-02/uploads',
    'baseurl' => 'https://example.test/wp-content/uploads',
];

function is_multisite(): bool
{
    return !empty($GLOBALS['wpsss_ms']);
}

function get_current_blog_id(): int
{
    return (int) $GLOBALS['wpsss_blog_id'];
}

function get_site_option(string $key, $default = false)
{
    return array_key_exists($key, $GLOBALS['wpsss_site_options_store'])
        ? $GLOBALS['wpsss_site_options_store'][$key]
        : $default;
}

function update_site_option(string $key, $value): bool
{
    $GLOBALS['wpsss_site_options_store'][$key] = $value;
    return true;
}

function delete_site_option(string $key): bool
{
    unset($GLOBALS['wpsss_site_options_store'][$key]);
    return true;
}

function current_user_can(string $cap): bool
{
    return $cap === 'manage_options' && !empty($GLOBALS['wpsss_can_manage_options']);
}

function add_action(string $hook, $cb, int $priority = 10, int $accepted_args = 1): bool
{
    unset($priority, $accepted_args);
    $GLOBALS['wpsss_hooks_actions'][$hook][] = $cb;
    return true;
}

function add_filter(string $hook, $cb, int $priority = 10, int $accepted_args = 1): bool
{
    unset($priority, $accepted_args);
    $GLOBALS['wpsss_hooks_filters'][$hook][] = $cb;
    return true;
}

function apply_filters(string $hook, $value)
{
    foreach ($GLOBALS['wpsss_hooks_filters'][$hook] ?? [] as $cb) {
        $value = call_user_func($cb, $value);
    }
    return $value;
}

function wp_register_ability_category(string $slug, array $args): bool
{
    $GLOBALS['wpsss_registered_categories'][$slug] = $args;
    return true;
}

function wp_has_ability_category(string $slug): bool
{
    return isset($GLOBALS['wpsss_registered_categories'][$slug]);
}

function wp_register_ability(string $name, array $args): bool
{
    $GLOBALS['wpsss_registered_abilities'][$name] = $args;
    return true;
}

function wp_has_ability(string $name): bool
{
    return isset($GLOBALS['wpsss_registered_abilities'][$name]);
}

function wp_upload_dir(): array
{
    return $GLOBALS['wpsss_upload_dir'];
}

function wp_normalize_path(string $path): string
{
    return str_replace('\\', '/', $path);
}

function wp_check_filetype(string $file): array
{
    $ext = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));
    return ['ext' => $ext, 'type' => $ext === 'jpg' ? 'image/jpeg' : 'application/octet-stream'];
}

function get_transient(string $key)
{
    return array_key_exists($key, $GLOBALS['wpsss_transients']) ? $GLOBALS['wpsss_transients'][$key] : false;
}

function set_transient(string $key, $value, int $expiration = 0): bool
{
    unset($expiration);
    $GLOBALS['wpsss_transients'][$key] = $value;
    return true;
}

function delete_transient(string $key): bool
{
    unset($GLOBALS['wpsss_transients'][$key]);
    return true;
}

function wp_next_scheduled(string $hook)
{
    return $GLOBALS['wpsss_scheduled'][$hook] ?? false;
}

function wp_schedule_event(int $timestamp, string $recurrence, string $hook): bool
{
    unset($recurrence);
    $GLOBALS['wpsss_scheduled'][$hook] = $timestamp;
    return true;
}

function wp_clear_scheduled_hook(string $hook): int
{
    unset($GLOBALS['wpsss_scheduled'][$hook]);
    return 1;
}

function human_time_diff(int $from, int $to): string
{
    return max(1, (int) round(abs($to - $from) / 60)) . ' 分钟';
}

function get_posts(array $args = []): array
{
    $limit = isset($args['posts_per_page']) ? (int) $args['posts_per_page'] : 20;
    $all = $GLOBALS['wpsss_posts_mock'] ?? [];
    if (!empty($args['meta_query'])) {
        $pending = [];
        foreach ($all as $id) {
            $off = ($GLOBALS['wpsss_post_meta_mock'][$id]['_wpsss_offloaded'] ?? '') === '1';
            $local_only = ($GLOBALS['wpsss_post_meta_mock'][$id]['_wpsss_local_only'] ?? '') === '1';
            if (!$off && !$local_only) {
                $pending[] = $id;
            }
        }
        return array_slice($pending, 0, $limit);
    }
    return array_slice($all, 0, $limit);
}

function get_post_meta(int $post_id, string $key = '', bool $single = false)
{
    $val = $GLOBALS['wpsss_post_meta_mock'][$post_id][$key] ?? '';
    return $single ? $val : [$val];
}

function update_post_meta(int $post_id, string $key, $value): bool
{
    $GLOBALS['wpsss_post_meta_mock'][$post_id][$key] = (string) $value;
    return true;
}

function delete_post_meta(int $post_id, string $key): bool
{
    unset($GLOBALS['wpsss_post_meta_mock'][$post_id][$key]);
    return true;
}

function get_attached_file(int $post_id): string
{
    return (string) ($GLOBALS['wpsss_post_meta_mock'][$post_id]['_attached_file'] ?? '');
}

function wp_get_attachment_url(int $post_id): string
{
    return (string) ($GLOBALS['wpsss_post_meta_mock'][$post_id]['_url'] ?? '');
}

function wp_get_attachment_metadata(int $post_id)
{
    return $GLOBALS['wpsss_post_meta_mock'][$post_id]['_meta'] ?? [];
}

function get_post_mime_type(int $post_id): string
{
    return (string) ($GLOBALS['wpsss_post_meta_mock'][$post_id]['_mime'] ?? 'image/jpeg');
}

class WP_Error
{
    /** @var string */
    private $code;
    /** @var string */
    private $message;
    /** @var mixed */
    private $data;

    public function __construct(string $code = '', string $message = '', $data = '')
    {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
    }

    public function get_error_code(): string
    {
        return $this->code;
    }

    public function get_error_message(): string
    {
        return $this->message;
    }

    public function get_error_data()
    {
        return $this->data;
    }
}

function is_wp_error($thing): bool
{
    return $thing instanceof WP_Error;
}

$root = dirname(__DIR__, 2);
require_once $root . '/includes/class-wpsss-oss-signer.php';
require_once $root . '/includes/class-wpsss-history.php';
require_once $root . '/includes/class-wpsss-site.php';
require_once $root . '/includes/class-wpsss-options.php';
require_once $root . '/includes/class-wpsss-url.php';
require_once $root . '/includes/class-wpsss-driver.php';
require_once $root . '/includes/drivers/class-wpsss-driver-aliyun-oss.php';
require_once $root . '/includes/class-wpsss-offload.php';
require_once $root . '/includes/class-wpsss-woo.php';
require_once $root . '/includes/class-wpsss-media.php';
require_once $root . '/includes/class-wpsss-library.php';
require_once $root . '/includes/class-wpsss-ops.php';
require_once $root . '/includes/class-wpsss-cli.php';
require_once $root . '/includes/class-wpsss-abilities.php';
require_once $root . '/includes/class-wpsss-plugin.php';

final class Wpsss_Mock_Driver extends Wpsss_Driver_Aliyun_Oss
{
    /** @var array<int, array{bucket: string, key: string, acl: string}> */
    public $puts = [];

    public function put_object(array $opts, string $key, string $local_path, string $mime, string $acl = 'public-read')
    {
        unset($local_path, $mime);
        $this->puts[] = [
            'bucket' => (string) ($opts['bucket'] ?? ''),
            'key' => $key,
            'acl' => $acl,
        ];
        return true;
    }

    public function head_object(array $opts, string $key)
    {
        unset($opts, $key);
        return true;
    }
}

function wpsss(): Wpsss_Plugin
{
    return Wpsss_Plugin::instance();
}
