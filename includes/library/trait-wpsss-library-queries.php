<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_Library_Queries
{
    /**
     * 媒体库画像。一次 SQL 往返拿四个计数：补传 tick 每秒可能问多次，
     * 原先的四条 found_rows 查询在大库上是主要开销。
     *
     * @return array{total: int, offloaded: int, pending: int, failed: int, local_only: int}
     */
    public function stats(): array
    {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'get_row')) {
            return ['total' => 0, 'offloaded' => 0, 'pending' => 0, 'failed' => 0, 'local_only' => 0];
        }
        $posts = isset($wpdb->posts) ? (string) $wpdb->posts : 'wp_posts';
        $postmeta = isset($wpdb->postmeta) ? (string) $wpdb->postmeta : 'wp_postmeta';
        $sql = "SELECT
            (SELECT COUNT(*) FROM {$posts} WHERE post_type = 'attachment' AND post_status = 'inherit') AS total,
            (SELECT COUNT(*) FROM {$posts} p JOIN {$postmeta} m ON m.post_id = p.ID
                AND m.meta_key = %s AND m.meta_value = '1'
                WHERE p.post_type = 'attachment' AND p.post_status = 'inherit') AS offloaded,
            (SELECT COUNT(*) FROM {$posts} p JOIN {$postmeta} m ON m.post_id = p.ID
                AND m.meta_key = %s
                WHERE p.post_type = 'attachment' AND p.post_status = 'inherit') AS failed,
            (SELECT COUNT(*) FROM {$posts} p JOIN {$postmeta} m ON m.post_id = p.ID
                AND m.meta_key = %s
                WHERE p.post_type = 'attachment' AND p.post_status = 'inherit') AS local_only,
            (SELECT COALESCE(SUM(CAST(fs.meta_value AS UNSIGNED)), 0) FROM {$postmeta} fs
                JOIN {$postmeta} od ON od.post_id = fs.post_id
                    AND od.meta_key = %s AND od.meta_value = '1'
                WHERE fs.meta_key = '_wpsss_filesize') AS offloaded_bytes";
        $row = $wpdb->get_row($wpdb->prepare($sql, self::META_OFFLOADED, self::META_ERROR, self::META_LOCAL_ONLY, self::META_OFFLOADED), 'ARRAY_A');
        $row = is_array($row) ? $row : [];
        $thumbs_pending = 0;
        if (isset($wpdb) && is_object($wpdb) && method_exists($wpdb, 'get_var')) {
            $thumbs_pending = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$posts} p JOIN {$postmeta} m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value = '1'
                    WHERE p.post_type = 'attachment' AND p.post_status = 'inherit'",
                self::META_THUMBS_PENDING
            ));
        }
        $total = (int) ($row['total'] ?? 0);
        $offloaded = (int) ($row['offloaded'] ?? 0);
        $local_only = (int) ($row['local_only'] ?? 0);
        return [
            'total' => $total,
            'offloaded' => $offloaded,
            'pending' => max(0, $total - $offloaded - $local_only),
            'failed' => (int) ($row['failed'] ?? 0),
            'local_only' => $local_only,
            'thumbs_pending' => $thumbs_pending,
            'offloaded_bytes' => (int) ($row['offloaded_bytes'] ?? 0),
        ];
    }

    /**
     * @return int[]
     */
    public function offloaded_ids(int $limit = 20, int $before_id = 0): array
    {
        return $this->query_ids([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'posts_per_page' => $limit > 0 ? $limit : 20,
            'fields' => 'ids',
            'meta_key' => self::META_OFFLOADED,
            'meta_value' => '1',
        ], $before_id);
    }

    /**
     * @return int[]
     */
    public function failed_ids(int $limit = 20, int $before_id = 0): array
    {
        return $this->query_ids([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'posts_per_page' => $limit > 0 ? $limit : 20,
            'fields' => 'ids',
            'meta_key' => self::META_ERROR,
            'meta_compare' => 'EXISTS',
        ], $before_id);
    }

    public function pending_ids(int $limit = 20, int $before_id = 0): array
    {
        return $this->query_ids([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'posts_per_page' => $limit > 0 ? $limit : 20,
            'fields' => 'ids',
            'meta_query' => [
                'relation' => 'AND',
                [
                    'key' => self::META_LOCAL_ONLY,
                    'compare' => 'NOT EXISTS',
                ],
                // 值比较是 INNER JOIN：没有失败计数的附件（绝大多数）必须用
                // NOT EXISTS 显式放行，否则待传队列整体为空（2026-09-21 生产事故）。
                [
                    'relation' => 'OR',
                    [
                        'key' => self::META_FAIL_COUNT,
                        'compare' => 'NOT EXISTS',
                    ],
                    [
                        'key' => self::META_FAIL_COUNT,
                        'value' => self::FAIL_BACKOFF_THRESHOLD,
                        'compare' => '<',
                        'type' => 'NUMERIC',
                    ],
                ],
                [
                    'relation' => 'OR',
                    [
                        'key' => self::META_OFFLOADED,
                        'compare' => 'NOT EXISTS',
                    ],
                    [
                        'key' => self::META_OFFLOADED,
                        'value' => '1',
                        'compare' => '!=',
                    ],
                    [
                        'key' => self::META_THUMBS_PENDING,
                        'value' => '1',
                    ],
                ],
            ],
        ], $before_id);
    }

    /**
     * @param array<string, mixed> $args
     * @return int[]
     */
    private function query_ids(array $args, int $before_id = 0): array
    {
        $args['orderby'] = 'ID';
        $args['order'] = 'DESC';
        // get_posts() 默认 suppress_filters=true，posts_where 根本不会跑，
        // 游标（ID < before）就静默失效。这里必须显式关掉，否则两个队列都会原地打转。
        $args['suppress_filters'] = false;
        $where = null;
        if ($before_id > 0 && function_exists('add_filter')) {
            $where = static function (string $sql) use ($before_id): string {
                global $wpdb;
                if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'prepare')) {
                    return $sql;
                }
                $posts = isset($wpdb->posts) ? (string) $wpdb->posts : 'posts';
                return $sql . $wpdb->prepare(' AND ' . $posts . '.ID < %d', $before_id);
            };
            add_filter('posts_where', $where);
        }
        $ids = get_posts($args);
        if ($where !== null && function_exists('remove_filter')) {
            remove_filter('posts_where', $where);
        }
        return array_map('intval', is_array($ids) ? $ids : []);
    }
}
