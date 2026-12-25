<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Wpsss_Plugin
{
    /** @var self|null */
    private static $instance = null;

    /** @var array<string, Wpsss_Driver> */
    private $drivers = [];

    /** @var Wpsss_Offload|null */
    private $offload = null;

    /** @var Wpsss_Library|null */
    private $library = null;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function boot(): void
    {
        if (function_exists('add_action')) {
            add_action('init', [$this, 'load_textdomain'], 1);
        }
        $this->register_driver(new Wpsss_Driver_Aliyun_Oss());
        $this->register_driver(new Wpsss_Driver_Qcloud_Cos());
        $this->register_driver(new Wpsss_Driver_Qiniu_Kodo());
        $this->register_driver(new Wpsss_Driver_Huawei_Obs());
        $this->register_driver(new Wpsss_Driver_S3_Compat('volc-tos', '火山 TOS'));
        $this->register_driver(new Wpsss_Driver_S3_Compat('gcs', 'Google Cloud Storage'));
        $this->register_driver(new Wpsss_Driver_S3_Compat());
        add_action('admin_init', [$this, 'register_settings']);
        add_filter('cron_schedules', static function (array $schedules): array {
            if (!isset($schedules[Wpsss_Library::CRON_SLUG])) {
                $schedules[Wpsss_Library::CRON_SLUG] = ['interval' => 60, 'display' => 'WPSSS 每分钟'];
            }
            return $schedules;
        });
        $this->offload = new Wpsss_Offload($this);
        $this->library = new Wpsss_Library($this, $this->offload);
        add_action(Wpsss_Library::CRON_HOOK, [$this->library, 'cron_offload_tick']);
        (new Wpsss_Admin($this))->register();
        $this->offload->register();
        $this->library->register();
        (new Wpsss_Woo())->register();
        (new Wpsss_Ci())->register();
        if (class_exists('Wpsss_Wpmind')) {
            (new Wpsss_Wpmind())->register();
        }
        if (class_exists('Wpsss_Telemetry')) {
            if (defined('WPINC') && function_exists('add_action') && function_exists('did_action') && !did_action('init')) {
                add_action('init', ['Wpsss_Telemetry', 'register_suite'], 5);
            } else {
                Wpsss_Telemetry::register_suite();
            }
        }
        if (class_exists('Wpsss_Ecosystem')) {
            (new Wpsss_Ecosystem($this))->register();
        }
        if (function_exists('is_multisite') && is_multisite() && class_exists('Wpsss_Multisite_UI')) {
            (new Wpsss_Multisite_UI($this))->register();
        }
        if (class_exists('Wpsss_Abilities')) {
            Wpsss_Abilities::init();
        }
        (new Wpsss_Wpfonts($this))->register();
    }

    public function offload(): Wpsss_Offload
    {
        if ($this->offload === null) {
            $this->offload = new Wpsss_Offload($this);
        }
        return $this->offload;
    }

    public function library(): Wpsss_Library
    {
        if ($this->library === null) {
            $this->library = new Wpsss_Library($this, $this->offload());
        }
        return $this->library;
    }

    public function register_driver(Wpsss_Driver $driver): void
    {
        $this->drivers[$driver->id()] = $driver;
    }

    public function active_driver(): Wpsss_Driver
    {
        $id = Wpsss_Options::get()['driver'];
        return $this->drivers[$id] ?? $this->drivers[Wpsss_Options::DRIVER_ALIYUN];
    }

    public function driver(string $id): ?Wpsss_Driver
    {
        return $this->drivers[$id] ?? null;
    }

    /**
     * @return array<string, Wpsss_Driver>
     */
    public function drivers(): array
    {
        return $this->drivers;
    }

    public function load_textdomain(): void
    {
        if (!function_exists('load_plugin_textdomain') || !function_exists('plugin_basename')) {
            return;
        }
        $plugin_file = defined('WPSSS_PLUGIN_FILE')
            ? (string) constant('WPSSS_PLUGIN_FILE')
            : (defined('WPSSS_FILE') ? (string) constant('WPSSS_FILE') : dirname(__DIR__) . '/wpsss.php');
        load_plugin_textdomain('wpsss', false, dirname(plugin_basename($plugin_file)) . '/languages');
    }

    public function register_settings(): void
    {
        register_setting(
            'wpsss',
            Wpsss_Options::OPTION_KEY,
            [
                'type' => 'array',
                'sanitize_callback' => [Wpsss_Options::class, 'sanitize'],
                'default' => Wpsss_Options::defaults(),
            ]
        );
    }
}
