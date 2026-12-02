<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_Library_Rewrite
{
    /**
     * @return array{scanned: int, changed: int, samples: string[], meta_scanned: int, meta_changed: int}
     */
    public function rewrite_posts(bool $apply, string $from = '', string $to = ''): array
    {
        $from = $from !== '' ? untrailingslashit($from) : '';
        $extra = (string) Wpsss_Options::get()['rewrite_from'];
        $to = $to !== '' ? untrailingslashit($to) : untrailingslashit(Wpsss_Options::public_base());
        $scanned = 0;
        $changed = 0;
        $samples = [];
        $meta_scanned = 0;
        $meta_changed = 0;
        if ($from === '' || $to === '' || $from === $to) {
            return compact('scanned', 'changed', 'samples', 'meta_scanned', 'meta_changed');
        }

        $pairs = [[$from, $to]];
        if ($extra !== '' && untrailingslashit($extra) !== $to && untrailingslashit($extra) !== $from) {
            $pairs[] = [untrailingslashit($extra), $to];
        }

        global $wpdb;
        $like = '%' . $wpdb->esc_like($from) . '%';
        $post_batch = 200;
        // 键集分页：apply 会把命中行改写成不再命中 LIKE，OFFSET 翻页会整批跳过；
        // 修订等后台类型不参与改写，避免计数虚高。
        $last_post_id = 0;
        do {
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_status != %s AND post_type NOT IN (%s, %s, %s) AND ID > %d AND (post_content LIKE %s OR post_excerpt LIKE %s) ORDER BY ID ASC LIMIT %d",
                'trash',
                'revision',
                'customize_changeset',
                'oembed_cache',
                $last_post_id,
                $like,
                $like,
                $post_batch
            ));
            foreach ($ids as $post_id) {
                $post = get_post((int) $post_id);
                if (!$post instanceof WP_Post) {
                    continue;
                }
                $scanned++;
                $content = (string) $post->post_content;
                $excerpt = (string) $post->post_excerpt;
                foreach ($pairs as [$src, $dst]) {
                    $content = Wpsss_Offload::rewrite_urls_in_text($content, $src, $dst);
                    $excerpt = Wpsss_Offload::rewrite_urls_in_text($excerpt, $src, $dst);
                }
                if ($content === $post->post_content && $excerpt === $post->post_excerpt) {
                    continue;
                }
                $changed++;
                if (count($samples) < 5) {
                    $samples[] = (string) $post->ID;
                }
                if ($apply) {
                    wp_update_post([
                        'ID' => $post->ID,
                        'post_content' => $content,
                        'post_excerpt' => $excerpt,
                    ]);
                }
            }
            foreach ($ids as $post_id) {
                $last_post_id = max($last_post_id, (int) $post_id);
            }
            $got_posts = count($ids);
        } while ($got_posts === $post_batch);

        $meta_batch = 500;
        $last_meta_id = 0;
        do {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_value LIKE %s AND meta_id > %d ORDER BY meta_id ASC LIMIT %d",
                $like,
                $last_meta_id,
                $meta_batch
            ));
            foreach ($rows as $row) {
                $value = (string) $row->meta_value;
                if ($value === '') {
                    continue;
                }
                $next = $this->rewrite_value($value, $pairs);
                if ($next === null) {
                    continue;
                }
                $meta_scanned++;
                if ($next === $value) {
                    continue;
                }
                $meta_changed++;
                if ($apply) {
                    $wpdb->update(
                        $wpdb->postmeta,
                        ['meta_value' => $next],
                        ['meta_id' => (int) $row->meta_id],
                        ['%s'],
                        ['%d']
                    );
                }
                $last_meta_id = max($last_meta_id, (int) $row->meta_id);
            }
            $got_meta = count($rows);
        } while ($got_meta === $meta_batch);

        return compact('scanned', 'changed', 'samples', 'meta_scanned', 'meta_changed');
    }

    /**
     * @param array<int, array{0: string, 1: string}> $pairs
     */
    private function rewrite_value(string $value, array $pairs): ?string
    {
        if (method_exists('Wpsss_Url', 'rewrite_maybe_serialized')) {
            return Wpsss_Url::rewrite_maybe_serialized($value, function ($text) use ($pairs) {
                foreach ($pairs as [$src, $dst]) {
                    $text = Wpsss_Offload::rewrite_urls_in_text($text, $src, $dst);
                }
                return $text;
            });
        }
        if (is_serialized($value)) {
            return null;
        }
        foreach ($pairs as [$src, $dst]) {
            $value = Wpsss_Offload::rewrite_urls_in_text($value, $src, $dst);
        }
        return $value;
    }
}
