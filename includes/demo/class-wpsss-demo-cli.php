<?php
/**
 * WP-CLI command entrypoint for WPSSS Demo-Data Fixture Pack (DEMO-STD-2026-21).
 *
 * @package WPSSS
 */

if (!defined('ABSPATH') && !defined('WENPAI_CORE_UNIT_TEST')) {
    exit;
}

if (!class_exists('Wpsss_Demo_CLI_Command', false)) {

    final class Wpsss_Demo_CLI_Command
    {
        /**
         * Seed a deterministic WPSSS demo fixture state.
         *
         * @param array<int, string>   $args
         * @param array<string, mixed> $assoc_args
         */
        public function seed(array $args, array $assoc_args): void
        {
            unset($args);
            $state = isset($assoc_args['state']) ? (string) $assoc_args['state'] : 'demo';
            $allow_prod = !empty($assoc_args['allow-prod']);
            $result = Wpsss_Demo_Fixtures::seed($state, $allow_prod);

            if (function_exists('is_wp_error') && is_wp_error($result)) {
                \WP_CLI::error($result->get_error_message());
                return;
            }

            \WP_CLI::success(sprintf(
                'WPSSS demo fixture seeded (state=%s, backup=%s).',
                (string) $result['state'],
                !empty($result['has_backup']) ? 'saved' : 'none'
            ));
        }

        /**
         * Restore exact pre-demo options and remove all _wpsss_demo_* keys.
         *
         * @param array<int, string>   $args
         * @param array<string, mixed> $assoc_args
         */
        public function reset(array $args, array $assoc_args): void
        {
            unset($args);
            $allow_prod = !empty($assoc_args['allow-prod']);
            $result = Wpsss_Demo_Fixtures::reset($allow_prod);

            if (function_exists('is_wp_error') && is_wp_error($result)) {
                \WP_CLI::error($result->get_error_message());
                return;
            }

            \WP_CLI::success('WPSSS demo fixtures reset and original options restored.');
        }

        /**
         * Display current WPSSS demo fixture status.
         *
         * @param array<int, string>   $args
         * @param array<string, mixed> $assoc_args
         */
        public function status(array $args, array $assoc_args): void
        {
            unset($args);
            $status = Wpsss_Demo_Fixtures::status();
            $format = isset($assoc_args['format']) ? (string) $assoc_args['format'] : 'table';

            if ($format === 'json') {
                \WP_CLI::line((string) wp_json_encode($status));
                return;
            }

            if (class_exists('\WP_CLI\Utils') || function_exists('\WP_CLI\Utils\format_items')) {
                $rows = [[
                    'active' => $status['active'] ? 'yes' : 'no',
                    'state' => $status['state'],
                    'has_backup' => $status['has_backup'] ? 'yes' : 'no',
                    'environment' => $status['environment'],
                    'is_multisite' => $status['is_multisite'] ? 'yes' : 'no',
                    'seeded_at' => $status['seeded_at'],
                ]];
                \WP_CLI\Utils\format_items($format, $rows, ['active', 'state', 'has_backup', 'environment', 'is_multisite', 'seeded_at']);
                return;
            }

            \WP_CLI::line((string) wp_json_encode($status));
        }
    }
}
