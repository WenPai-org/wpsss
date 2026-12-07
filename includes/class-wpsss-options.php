<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/options/trait-wpsss-options-core.php';
require_once __DIR__ . '/options/trait-wpsss-options-endpoints.php';
require_once __DIR__ . '/options/trait-wpsss-options-regions.php';
require_once __DIR__ . '/options/trait-wpsss-options-network.php';
require_once __DIR__ . '/options/trait-wpsss-options-multisite.php';

class Wpsss_Options
{
    use Wpsss_Options_Core;
    use Wpsss_Options_Endpoints;
    use Wpsss_Options_Regions;
    use Wpsss_Options_Network;
    use Wpsss_Options_Multisite;

    public const OPTION_KEY = 'wpsss_options';
    public const NETWORK_OPTION_KEY = 'wpsss_network_options';
    public const OWN_URL_FLAG = 'wpsss_owns_upload_url_path';

    public const DRIVER_ALIYUN = 'aliyun-oss';
    public const DRIVER_COS = 'qcloud-cos';
    public const DRIVER_KODO = 'qiniu-kodo';
    public const DRIVER_OBS = 'huawei-obs';
    public const DRIVER_TOS = 'volc-tos';
    public const DRIVER_S3 = 's3-compat';
    public const DRIVER_GCS = 'gcs';
}
