<?php
/**
 * Synthetic zero-PII, zero-credential fixture catalog for WPSSS (DEMO-STD-2026-21).
 *
 * @package WPSSS
 */

if (!defined('ABSPATH') && !defined('WENPAI_CORE_UNIT_TEST')) {
    exit;
}

if (!class_exists('Wpsss_Demo_Catalog', false)) {

    final class Wpsss_Demo_Catalog
    {
        /**
         * @return string[]
         */
        public static function tracked_site_options(): array
        {
            return [
                Wpsss_Options::OPTION_KEY,
                Wpsss_Options::OWN_URL_FLAG,
                'upload_url_path',
                Wpsss_Multisite_Store::STORE_OPTION,
                Wpsss_Telemetry::OPT_IN_OPTION,
                'wenpai_eco_services_wpsss',
            ];
        }

        /**
         * @return string[]
         */
        public static function tracked_network_options(): array
        {
            return [
                Wpsss_Options::NETWORK_OPTION_KEY,
                Wpsss_Multisite_Store::STORE_OPTION,
                'wenpai_core_hide_subsite_menu_wpsss',
            ];
        }

        /**
         * Return deterministic fixture payload for empty|demo|error|multisite.
         * Never embeds real AccessKey / SecretKey material.
         *
         * @return array<string, mixed>
         */
        public static function fixture_for_state(string $state): array
        {
            $base = Wpsss_Options::defaults();

            if ($state === 'empty') {
                return [
                    'site_options' => $base,
                    'stats' => [
                        'total' => 0,
                        'offloaded' => 0,
                        'pending' => 0,
                        'failed' => 0,
                        'offloaded_bytes' => 0,
                        'notice_level' => '',
                        'notice_text' => '',
                        'doctor' => [],
                    ],
                ];
            }

            $demo_opts = array_merge($base, [
                'site_mode' => 'domestic',
                'driver' => Wpsss_Options::DRIVER_ALIYUN,
                'bucket' => 'wenpai-media-hz-demo',
                'region' => 'oss-cn-hangzhou',
                'access_key_id' => 'wpsss-demo-ak-placeholder',
                'access_key_secret' => 'wpsss-demo-sk-placeholder',
                'custom_domain' => '',
                'object_prefix' => 'wp-content/uploads',
                'keep_local' => '1',
                'upload_thumbs' => '1',
                'url_access' => 'signed',
                'image_style' => '?x-oss-process=style/webp',
                'origin_protect' => '1',
                'woo_policy' => 'exclude',
                'setup_completed_at' => '2026-12-22T08:00:00Z',
            ]);

            if ($state === 'error') {
                return [
                    'site_options' => array_merge($demo_opts, [
                        'url_access' => 'public',
                    ]),
                    'stats' => [
                        'total' => 420,
                        'offloaded' => 412,
                        'pending' => 5,
                        'failed' => 3,
                        'offloaded_bytes' => 193986560,
                        'notice_level' => 'error',
                        'notice_text' => __('演示排障态：3 个附件因对象存储桶策略未放行写入而暂缓进桶，本地备份完好，可在工具页重跑补传。', 'wpsss'),
                        'doctor' => [
                            'healthy' => false,
                            'tone' => 'warn',
                            'label' => __('有警告', 'wpsss'),
                            'blockers' => [],
                            'warnings' => [
                                __('阿里默认域名常强制下载，请配自定义域或改签名访问', 'wpsss'),
                                __('队列中有 3 个失败附件等待重试，本地备份已保留', 'wpsss'),
                            ],
                            'oks' => [
                                __('存储桶已配置', 'wpsss'),
                                __('本地备份已开启', 'wpsss'),
                            ],
                        ],
                    ],
                ];
            }

            if ($state === 'multisite') {
                $net_opts = [
                    'enabled' => '1',
                    'allow_subsite_override' => '1',
                    'force_multisite_prefix' => '1',
                    'driver' => Wpsss_Options::DRIVER_ALIYUN,
                    'bucket' => 'wenpai-network-shared-demo',
                    'region' => 'oss-cn-hangzhou',
                    'custom_domain' => '',
                    'access_key_id' => Wpsss_Options::encrypt_secret('wpsss-demo-net-ak-placeholder'),
                    'access_key_secret' => Wpsss_Options::encrypt_secret('wpsss-demo-net-sk-placeholder'),
                    'object_prefix' => 'network-media',
                    'keep_local' => '1',
                    'upload_thumbs' => '1',
                    'url_access' => 'signed',
                    'woo_policy' => 'exclude',
                ];
                return [
                    'site_options' => array_merge($demo_opts, [
                        'bucket' => '',
                        'access_key_id' => '',
                        'access_key_secret' => '',
                        'object_prefix' => 'network-media',
                    ]),
                    'network' => $net_opts,
                    'locked' => ['driver', 'bucket', 'region', 'force_multisite_prefix'],
                    'blog_2_override' => [
                        'upload_thumbs' => '0',
                        'image_style' => '?x-oss-process=style/thumb',
                    ],
                    'stats' => [
                        'total' => 640,
                        'offloaded' => 640,
                        'pending' => 0,
                        'failed' => 0,
                        'offloaded_bytes' => 335544320,
                        'notice_level' => '',
                        'notice_text' => '',
                        'doctor' => [
                            'healthy' => true,
                            'tone' => 'ok',
                            'label' => __('运行正常', 'wpsss'),
                            'blockers' => [],
                            'warnings' => [],
                            'oks' => [
                                __('文派多站点共享存储桶已连接', 'wpsss'),
                                __('子站路径前缀 sites/{blog_id}/ 防撞隔离已启用', 'wpsss'),
                                __('本地备份已开启', 'wpsss'),
                            ],
                        ],
                    ],
                ];
            }

            return [
                'site_options' => $demo_opts,
                'stats' => [
                    'total' => 1280,
                    'offloaded' => 1276,
                    'pending' => 4,
                    'failed' => 0,
                    'offloaded_bytes' => 587202560,
                    'notice_level' => '',
                    'notice_text' => '',
                    'doctor' => [
                        'healthy' => true,
                        'tone' => 'ok',
                        'label' => __('运行正常', 'wpsss'),
                        'blockers' => [],
                        'warnings' => [],
                        'oks' => [
                            __('存储桶已配置', 'wpsss'),
                            __('签名访问模式已生效', 'wpsss'),
                            __('本地备份已开启', 'wpsss'),
                        ],
                    ],
                ],
            ];
        }
    }
}
