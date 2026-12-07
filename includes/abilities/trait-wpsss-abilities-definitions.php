<?php
/**
 * Normalized schema & metadata definitions for `wpsss/*` Abilities and WPBee tools.
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_Abilities_Definitions
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function get_tool_definitions(): array
    {
        $readonly = [
            'readonly' => true,
            'destructive' => false,
            'idempotent' => true,
        ];
        $queue_write = [
            'readonly' => false,
            'destructive' => false,
            'idempotent' => false,
        ];
        $policy_write = [
            'readonly' => false,
            'destructive' => true,
            'idempotent' => false,
        ];
        $output_schema = [
            'type' => 'object',
            'additionalProperties' => true,
        ];

        return [
            'wpsss/status' => [
                'name' => 'wpsss/status',
                'label' => __('查看文派智储对象存储状态', 'wpsss'),
                'title' => __('查看文派智储对象存储状态', 'wpsss'),
                'description' => __('只读返回当前存储驱动、存储桶名称与区域（完全脱敏不含任何密钥）、CDN 域名、对象前缀、多站点隔离状态、媒体卸载率及异步队列统计。', 'wpsss'),
                'category' => self::CATEGORY_SLUG,
                'annotations' => $readonly,
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [],
                    'default' => [],
                    'additionalProperties' => false,
                ],
                'output_schema' => $output_schema,
                'permission_callback' => [self::class, 'permission_manage_options'],
                'execute_callback' => [self::class, 'execute_status'],
                'clear_cache' => false,
            ],
            'wpsss/doctor' => [
                'name' => 'wpsss/doctor',
                'label' => __('运行文派智储只读健康体检', 'wpsss'),
                'title' => __('运行文派智储只读健康体检', 'wpsss'),
                'description' => __('运行只读健康体检，检查存储配置完整性、已卸载附件 prefix_mismatch、多站点 sites/{blog_id}/ 防撞键隔离校验及 woo_policy 私有签名保护状态。', 'wpsss'),
                'category' => self::CATEGORY_SLUG,
                'annotations' => $readonly,
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'scan_limit' => [
                            'type' => 'integer',
                            'minimum' => 1,
                            'maximum' => 80,
                            'default' => 40,
                            'description' => __('抽检最近附件数量上限（1-80，默认 40）。', 'wpsss'),
                        ],
                    ],
                    'default' => [],
                    'additionalProperties' => false,
                ],
                'output_schema' => $output_schema,
                'permission_callback' => [self::class, 'permission_manage_options'],
                'execute_callback' => [self::class, 'execute_doctor'],
                'clear_cache' => false,
            ],
            'wpsss/offload-queue' => [
                'name' => 'wpsss/offload-queue',
                'label' => __('触发未卸载附件异步补传队列', 'wpsss'),
                'title' => __('触发未卸载附件异步补传队列', 'wpsss'),
                'description' => __('受控触发未卸载附件进入异步后台补传队列。支持 limit 数量上限（1-200），默认 dry_run 为 true 仅返回候选附件预演，显式传 dry_run 为 false 才正式挂载后台补传任务。', 'wpsss'),
                'category' => self::CATEGORY_SLUG,
                'annotations' => $queue_write,
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'limit' => [
                            'type' => 'integer',
                            'minimum' => 1,
                            'maximum' => self::MAX_QUEUE_LIMIT,
                            'default' => self::DEFAULT_QUEUE_LIMIT,
                            'description' => __('单次检索与入队的未卸载附件上限（1-200，默认 20）。', 'wpsss'),
                        ],
                        'dry_run' => [
                            'type' => 'boolean',
                            'default' => true,
                            'description' => __('默认 true 仅预演不实际入队；传 false 才正式挂载异步队列。', 'wpsss'),
                        ],
                    ],
                    'default' => [],
                    'additionalProperties' => false,
                ],
                'output_schema' => $output_schema,
                'permission_callback' => [self::class, 'permission_manage_options'],
                'execute_callback' => [self::class, 'execute_offload_queue'],
                'clear_cache' => false,
            ],
            'wpsss/policy-update' => [
                'name' => 'wpsss/policy-update',
                'label' => __('更新文派智储白名单策略', 'wpsss'),
                'title' => __('更新文派智储白名单策略', 'wpsss'),
                'description' => __('受控修改允许的白名单策略项（object_prefix、cdn_domain、woo_policy、auto_offload）。强制默认 dry_run 为 true 先预览变更前后 diff；严禁修改或关闭 keep_local，严禁读写任何密钥凭据。', 'wpsss'),
                'category' => self::CATEGORY_SLUG,
                'annotations' => $policy_write,
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'object_prefix' => [
                            'type' => 'string',
                            'description' => __('对象路径前缀（首尾斜杠会自动清理；多站点子站仍会自动保留 sites/{blog_id}/ 防撞段）。', 'wpsss'),
                        ],
                        'cdn_domain' => [
                            'type' => 'string',
                            'description' => __('自定义 CDN 域名（需包含 https:// 或留空清除）。', 'wpsss'),
                        ],
                        'woo_policy' => [
                            'type' => 'string',
                            'enum' => ['exclude', 'private', 'off'],
                            'description' => __('WooCommerce 付费下载目录策略：exclude（不进桶）、private（私有进桶签名下载）或 off（普通公开）。', 'wpsss'),
                        ],
                        'auto_offload' => [
                            'type' => 'boolean',
                            'description' => __('是否开启新上传附件自动卸载进桶。', 'wpsss'),
                        ],
                        'dry_run' => [
                            'type' => 'boolean',
                            'default' => true,
                            'description' => __('默认 true 先预览变更前后 diff；确认无误后显式传 false 才写入配置。', 'wpsss'),
                        ],
                    ],
                    'default' => [],
                    'additionalProperties' => false,
                ],
                'output_schema' => $output_schema,
                'permission_callback' => [self::class, 'permission_manage_options'],
                'execute_callback' => [self::class, 'execute_policy_update'],
                'clear_cache' => true,
            ],
        ];
    }
}
