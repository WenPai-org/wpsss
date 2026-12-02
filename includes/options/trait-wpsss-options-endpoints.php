<?php

if (!defined('ABSPATH')) {
    exit;
}

trait Wpsss_Options_Endpoints
{
    public static function sync_upload_url_path(string $custom_domain): void
    {
        $owns = (string) get_option(self::OWN_URL_FLAG, '');
        $current_url = (string) get_option('upload_url_path', '');
        if ($current_url === '.' && $owns === '1') {
            $current_url = '';
        }

        if ($custom_domain !== '') {
            if ($current_url === '' || $owns === '1' || $current_url === $custom_domain) {
                update_option('upload_url_path', $custom_domain);
                update_option(self::OWN_URL_FLAG, '1');
            }
            return;
        }

        if ($owns === '1') {
            delete_option('upload_url_path');
            delete_option(self::OWN_URL_FLAG);
        }
    }

    /**
     * @param array<string, string> $opts
     */
    public static function public_base(array $opts = []): string
    {
        $opts = $opts !== [] ? array_merge(self::defaults(), $opts) : self::get();
        if ($opts['custom_domain'] !== '') {
            return rtrim($opts['custom_domain'], '/');
        }
        $preset = self::effective_s3_preset($opts);
        if ($opts['bucket'] === '' || ($opts['region'] === '' && !in_array($preset, ['r2', 'gcs'], true))) {
            return '';
        }
        return self::default_public_host($opts);
    }

    /**
     * @param array<string, string> $opts
     */
    public static function default_public_host(array $opts): string
    {
        $bucket = $opts['bucket'];
        $region = $opts['region'];
        switch ($opts['driver'] ?? self::DRIVER_ALIYUN) {
            case self::DRIVER_COS:
                return 'https://' . $bucket . '.cos.' . $region . '.myqcloud.com';
            case self::DRIVER_OBS:
                return 'https://' . $bucket . '.obs.' . $region . '.myhuaweicloud.com';
            case self::DRIVER_KODO:
                return '';
            case self::DRIVER_TOS:
            case self::DRIVER_S3:
            case self::DRIVER_GCS:
                $req = self::s3_object_request($opts, '');
                return $req['public_base'];
            default:
                return 'https://' . $bucket . '.' . $region . '.aliyuncs.com';
        }
    }

    /**
     * @param array<string, string> $opts
     */
    public static function api_host(array $opts = []): string
    {
        $opts = $opts !== [] ? $opts : self::get();
        $bucket = $opts['bucket'];
        $region = $opts['region'];
        $internal = ($opts['use_internal'] ?? '0') === '1';
        switch ($opts['driver'] ?? self::DRIVER_ALIYUN) {
            case self::DRIVER_COS:
                $host = $internal ? 'cos-internal.' : 'cos.';
                return 'https://' . $bucket . '.' . $host . $region . '.myqcloud.com';
            case self::DRIVER_OBS:
                $suffix = $internal ? '.internal' : '';
                return 'https://' . $bucket . '.obs.' . $region . $suffix . '.myhuaweicloud.com';
            case self::DRIVER_KODO:
                return self::kodo_upload_host($region);
            case self::DRIVER_TOS:
            case self::DRIVER_S3:
            case self::DRIVER_GCS:
                return self::s3_object_request($opts, '')['public_base'];
            default:
                $api_region = (string) $region;
                if (strpos($api_region, 'oss-accelerate') === 0) {
                    $api_region = (string) ($opts['origin_region'] ?? '');
                    if ($api_region === '') {
                        $api_region = 'oss-cn-hangzhou';
                    }
                }
                $suffix = $internal ? '-internal.aliyuncs.com' : '.aliyuncs.com';
                return 'https://' . $bucket . '.' . $api_region . $suffix;
        }
    }

    /**
     * @param array<string, mixed> $opts
     * @return string[]
     */
    public static function runtime_warnings(array $opts): array
    {
        $warnings = [];
        $driver = (string) ($opts['driver'] ?? '');
        $custom = (string) ($opts['custom_domain'] ?? '');
        $url_access = (string) ($opts['url_access'] ?? 'public');
        $bucket = (string) ($opts['bucket'] ?? '');
        $app_id = (string) ($opts['app_id'] ?? '');

        if ($driver === self::DRIVER_KODO && $custom === '') {
            $warnings[] = '七牛必须填写 HTTPS 自定义域名，默认域不能给访客用。';
        }
        if ($driver === self::DRIVER_ALIYUN && $custom === '' && $url_access !== 'signed') {
            $warnings[] = '阿里默认域名 2019 年后常强制下载不预览。请配自定义域或改签名访问。';
        }
        if ($driver === self::DRIVER_COS && $app_id === '' && !preg_match('/-\d+/', $bucket)) {
            $warnings[] = 'COS 的 APPID 是桶创建者的，不是子账户的。';
        }
        if ((string) get_option('upload_url_path') === '.') {
            $warnings[] = 'upload_url_path 不能是「.」，删除远端会失败。';
        }
        if ($driver === self::DRIVER_ALIYUN && ($opts['oss_auth'] ?? 'ak') === 'ram' && (string) ($opts['oss_ram_role'] ?? '') === '') {
            $warnings[] = '实例 RAM 角色名为空时，会向 ECS 元数据询问；失败则无法进桶。';
        }

        return $warnings;
    }

    public static function sanitize_oss_signature($value): string
    {
        $value = sanitize_key((string) $value);
        return $value === 'v1' ? 'v1' : 'v4';
    }

    public static function sanitize_oss_auth($value): string
    {
        $value = sanitize_key((string) $value);
        return $value === 'ram' ? 'ram' : 'ak';
    }

    public static function oss_sign_version(array $opts = []): string
    {
        $opts = $opts !== [] ? $opts : self::get();
        return self::sanitize_oss_signature($opts['oss_signature'] ?? 'v4');
    }

    public static function oss_sign_region(array $opts = []): string
    {
        $opts = $opts !== [] ? $opts : self::get();
        $region = (string) ($opts['region'] ?? '');
        if (strpos($region, 'oss-accelerate') === 0) {
            $region = (string) ($opts['origin_region'] ?? 'oss-cn-hangzhou');
        }
        return Wpsss_Oss_Signer::sign_region($region);
    }

    /**
     * @param array<string, string> $opts
     */
    public static function effective_s3_preset(array $opts): string
    {
        if (($opts['driver'] ?? '') === self::DRIVER_TOS) {
            return 'tos';
        }
        if (($opts['driver'] ?? '') === self::DRIVER_GCS) {
            return 'gcs';
        }
        $preset = sanitize_key((string) ($opts['s3_preset'] ?? 'aws'));
        return $preset !== '' ? $preset : 'aws';
    }

    /**
     * @param array<string, string> $opts
     */
    public static function s3_endpoint(array $opts, bool $public = false): string
    {
        $endpoint = trim((string) ($opts['endpoint'] ?? ''));
        if ($endpoint !== '') {
            return untrailingslashit($endpoint);
        }
        $preset = self::effective_s3_preset($opts);
        $region = trim((string) ($opts['region'] ?? ''));
        switch ($preset) {
            case 'do':
                return $region !== '' ? 'https://' . $region . '.digitaloceanspaces.com' : '';
            case 'r2':
                $account = trim((string) ($opts['app_id'] ?? ''));
                return $account !== '' ? 'https://' . $account . '.r2.cloudflarestorage.com' : '';
            case 'gcs':
                return 'https://storage.googleapis.com';
            case 'tos':
                if ($region === '') {
                    return '';
                }
                $internal = !$public && (($opts['use_internal'] ?? '0') === '1');
                $suffix = $internal ? '.ivolces.com' : '.volces.com';
                return 'https://tos-s3-' . $region . $suffix;
            default:
                return '';
        }
    }

    /**
     * @param array<string, string> $opts
     */
    public static function s3_force_path_style(array $opts): bool
    {
        return ((string) ($opts['force_path_style'] ?? self::default_path_style(self::effective_s3_preset($opts)))) === '1';
    }

    /**
     * @param array<string, string> $opts
     */
    public static function s3_signing_region(array $opts): string
    {
        $preset = self::effective_s3_preset($opts);
        $region = trim((string) ($opts['region'] ?? ''));
        if ($preset === 'r2' || $preset === 'gcs') {
            return $region !== '' ? $region : 'auto';
        }
        return $region !== '' ? $region : 'us-east-1';
    }

    /**
     * @param array<string, string> $opts
     */
    public static function s3_request_host(array $opts): string
    {
        return self::s3_object_request($opts, '')['host'];
    }

    /**
     * @param array<string, string> $opts
     * @return array{url: string, host: string, canonical_uri: string, public_base: string, public_url: string, public_host: string}
     */
    public static function s3_object_request(array $opts, string $object): array
    {
        $api = self::s3_build_request($opts, $object, false);
        $pub = self::s3_build_request($opts, $object, true);
        $api['public_base'] = $pub['public_base'];
        $api['public_url'] = $pub['url'];
        $api['public_host'] = $pub['host'];
        return $api;
    }

    /**
     * @param array<string, string> $opts
     * @return array{url: string, host: string, canonical_uri: string, public_base: string}
     */
    private static function s3_build_request(array $opts, string $object, bool $public): array
    {
        $bucket = trim((string) ($opts['bucket'] ?? ''));
        $object = ltrim($object, '/');
        $encoded = $object !== '' ? Wpsss_S3_Signer::encode_key($object) : '';
        $preset = self::effective_s3_preset($opts);
        $path_style = self::s3_force_path_style($opts);
        $endpoint = self::s3_endpoint($opts, $public);
        $region = self::s3_signing_region($opts);

        $base_host = '';
        if ($endpoint !== '') {
            $base_host = (string) (wp_parse_url($endpoint, PHP_URL_HOST) ?: '');
        } elseif ($preset === 'aws' && $region !== '') {
            $base_host = 's3.' . $region . '.amazonaws.com';
        }

        if ($base_host === '' || $bucket === '') {
            return [
                'url' => '',
                'host' => '',
                'canonical_uri' => $object !== '' ? '/' . $encoded : '/',
                'public_base' => '',
            ];
        }

        if ($path_style) {
            $host = $base_host;
            $path = '/' . rawurlencode($bucket);
            if ($encoded !== '') {
                $path .= '/' . $encoded;
            }
            $canonical = '/' . $bucket;
            if ($object !== '') {
                $canonical .= '/' . $encoded;
            }
            return [
                'url' => 'https://' . $host . $path,
                'host' => $host,
                'canonical_uri' => $canonical,
                'public_base' => 'https://' . $host . '/' . $bucket,
            ];
        }

        $host = $bucket . '.' . $base_host;
        $path = $encoded !== '' ? '/' . $encoded : '';
        return [
            'url' => 'https://' . $host . $path,
            'host' => $host,
            'canonical_uri' => $encoded !== '' ? '/' . $encoded : '/',
            'public_base' => 'https://' . $host,
        ];
    }

    public static function kodo_upload_host(string $region): string
    {
        $map = [
            'z0' => 'https://up.qiniup.com',
            'z1' => 'https://up-z1.qiniup.com',
            'z2' => 'https://up-z2.qiniup.com',
            'na0' => 'https://up-na0.qiniup.com',
            'as0' => 'https://up-as0.qiniup.com',
        ];
        return $map[$region] ?? 'https://up.qiniup.com';
    }

    public static function kodo_rs_host(string $region): string
    {
        $map = [
            'z0' => 'https://rs.qiniu.com',
            'z1' => 'https://rs-z1.qiniu.com',
            'z2' => 'https://rs-z2.qiniu.com',
            'na0' => 'https://rs-na0.qiniu.com',
            'as0' => 'https://rs-as0.qiniu.com',
        ];
        return $map[$region] ?? 'https://rs.qiniu.com';
    }
}
