<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/cli/trait-wpsss-cli-commands.php';
require_once __DIR__ . '/cli/trait-wpsss-cli-transfer.php';
require_once __DIR__ . '/cli/trait-wpsss-cli-doctor.php';

/**
 * WP-CLI：wp sss …
 *
 * 密钥建议用 --from-env 从环境文件读入，避免留在命令历史里。
 */
final class Wpsss_CLI
{
    use Wpsss_CLI_Commands;
    use Wpsss_CLI_Transfer;
    use Wpsss_CLI_Doctor;
}
