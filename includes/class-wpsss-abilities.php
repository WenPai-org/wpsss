<?php
/**
 * WordPress 6.9+ Core Abilities API registration & WPBee external-tools bridge.
 *
 * Exposes 4 standard `wpsss/*` abilities directly to `wp_register_ability()`
 * and mirrors the exact normalized definitions onto `wpbee_connect_external_tools`
 * without requiring `mcp-adapter`.
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/abilities/trait-wpsss-abilities-definitions.php';
require_once __DIR__ . '/abilities/trait-wpsss-abilities-executors.php';

final class Wpsss_Abilities
{
    use Wpsss_Abilities_Definitions;
    use Wpsss_Abilities_Executors;

    public const CATEGORY_SLUG = 'wpsss';
    public const FILTER_WPBEE = 'wpbee_connect_external_tools';
    public const MAX_QUEUE_LIMIT = 200;
    public const DEFAULT_QUEUE_LIMIT = 20;
    public const POLICY_WHITELIST = ['object_prefix', 'cdn_domain', 'woo_policy', 'auto_offload'];

    public static function init(): void
    {
        if (function_exists('add_action')) {
            add_action('wp_abilities_api_categories_init', [self::class, 'register_category']);
            add_action('wp_abilities_api_init', [self::class, 'register_abilities']);
        }
        if (function_exists('add_filter')) {
            add_filter(self::FILTER_WPBEE, [self::class, 'filter_wpbee_external_tools']);
        }
    }

    public static function register(): void
    {
        self::init();
    }

    public static function register_category(): void
    {
        if (!function_exists('wp_register_ability_category')) {
            return;
        }
        if (function_exists('wp_has_ability_category') && wp_has_ability_category(self::CATEGORY_SLUG)) {
            return;
        }

        wp_register_ability_category(
            self::CATEGORY_SLUG,
            [
                'label' => __('文派智储', 'wpsss'),
                'description' => __('文派智储（WPSSS）对象存储状态读取、只读健康体检、异步补传队列与安全策略治理能力。', 'wpsss'),
            ]
        );
    }

    public static function register_abilities(): void
    {
        if (!function_exists('wp_register_ability')) {
            return;
        }

        foreach (self::get_tool_definitions() as $name => $tool) {
            if (function_exists('wp_has_ability') && wp_has_ability($name)) {
                continue;
            }
            wp_register_ability(
                $name,
                [
                    'label' => $tool['label'],
                    'description' => $tool['description'],
                    'category' => self::CATEGORY_SLUG,
                    'input_schema' => $tool['input_schema'],
                    'output_schema' => $tool['output_schema'],
                    'permission_callback' => $tool['permission_callback'],
                    'execute_callback' => $tool['execute_callback'],
                    'meta' => [
                        'annotations' => $tool['annotations'],
                        'public' => true,
                        'show_in_rest' => true,
                    ],
                ]
            );
        }
    }

    /**
     * @param mixed $tools
     * @return array<string, array<string, mixed>>
     */
    public static function filter_wpbee_external_tools($tools): array
    {
        if (!is_array($tools)) {
            $tools = [];
        }

        $existing = [];
        foreach ($tools as $key => $entry) {
            if (is_string($key) && $key !== '') {
                $existing[$key] = true;
            }
            if (is_array($entry) && !empty($entry['name'])) {
                $existing[(string) $entry['name']] = true;
            }
        }

        foreach (self::get_tool_definitions() as $name => $tool) {
            if (isset($existing[$name])) {
                continue;
            }
            $tools[$name] = $tool;
        }

        return $tools;
    }

    /**
     * @param mixed $input
     */
    public static function permission_manage_options($input = []): bool
    {
        unset($input);
        return function_exists('current_user_can') && current_user_can('manage_options') === true;
    }
}
