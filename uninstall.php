<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require_once __DIR__ . '/includes/class-wpsss-site.php';
require_once __DIR__ . '/includes/class-wpsss-options.php';

$wpsss_clear_blog_runtime = static function (): void {
    if (function_exists('wp_clear_scheduled_hook')) {
        wp_clear_scheduled_hook('wpsss_offload_cron_event');
        wp_clear_scheduled_hook('wenpai_core_usage_beacon_wpsss');
    }
    if (function_exists('delete_transient')) {
        delete_transient('wpsss_offload_runlock');
        delete_transient('wpsss_offload_cursor');
        // 带用户 ID 的 wpsss_pull_* / wpsss_rewrite_* / wpsss_ops_* transient 无法按前缀枚举，
        // 有意留给过期兜底（最长 1 天）；不为此全表扫 _transient_ 行。
    }
};

$wpsss_clear_blog_runtime();

if (function_exists('is_multisite') && is_multisite()) {
    if (function_exists('delete_site_option')) {
        delete_site_option(Wpsss_Options::NETWORK_OPTION_KEY);
        delete_site_option('wenpai_multisite_wpsss_network');
        delete_site_option('wenpai_multisite_wpsss_locked');
        delete_site_option('wenpai_multisite_wpsss_hide_subsite_menu');
        delete_site_option('wpsss_ms_store');
        delete_site_option('wenpai_core_hide_subsite_menu_wpsss');
    }
    if (function_exists('delete_site_transient')) {
        delete_site_transient('wpsss_update_meta');
    }
    if (function_exists('get_sites') && function_exists('switch_to_blog') && function_exists('restore_current_blog')) {
        $wpsss_batch      = 50;
        $wpsss_offset     = 0;
        $wpsss_seen_blogs = [];
        do {
            $wpsss_sites = get_sites([
                'fields' => 'ids',
                'number' => $wpsss_batch,
                'offset' => $wpsss_offset,
            ]);
            if (!is_array($wpsss_sites) || $wpsss_sites === []) {
                break;
            }
            $wpsss_new_in_batch = 0;
            foreach ($wpsss_sites as $wpsss_site_entry) {
                $wpsss_blog_id = (int) (is_object($wpsss_site_entry) ? ($wpsss_site_entry->blog_id ?? 0) : $wpsss_site_entry);
                if ($wpsss_blog_id <= 0 || isset($wpsss_seen_blogs[$wpsss_blog_id])) {
                    continue;
                }
                $wpsss_seen_blogs[$wpsss_blog_id] = true;
                ++$wpsss_new_in_batch;
                switch_to_blog($wpsss_blog_id);
                try {
                    $wpsss_clear_blog_runtime();
                } finally {
                    restore_current_blog();
                }
            }
            if ($wpsss_new_in_batch === 0) {
                break;
            }
            $wpsss_count   = count($wpsss_sites);
            $wpsss_offset += $wpsss_batch;
        } while ($wpsss_count === $wpsss_batch);
    }
}

Wpsss_Options::uninstall_cleanup();
