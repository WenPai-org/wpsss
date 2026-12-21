<?php
defined('ABSPATH') || exit;
/** @var array<string, mixed> $view */
$url = $view['url'];
$on = (bool) $view['configured'];
$diagnostics = isset($view['diagnostics']) && is_array($view['diagnostics']) ? $view['diagnostics'] : [];
$display = isset($view['display']) && is_array($view['display'])
    ? $view['display']
    : (class_exists('Wpsss_Ecosystem') ? Wpsss_Ecosystem::display() : [
        'brand' => __('文派智储', 'wpsss'),
        'plugin_name' => 'WPSSS',
        'homepage_url' => WPSSS_PRODUCT_URL,
        'docs_url' => WPSSS_DOCS_URL,
        'feedback_url' => WPSSS_SUPPORT_URL,
        'whitelabel' => false,
        'hide_links' => false,
    ]);
$whitelabel = !empty($display['whitelabel']) || !empty($display['hide_links']);
$docs_base = isset($display['docs_url']) ? rtrim((string) $display['docs_url'], '/') : '';
$homepage_url = isset($display['homepage_url']) ? trim((string) $display['homepage_url']) : '';
$feedback_url = isset($display['feedback_url']) ? trim((string) $display['feedback_url']) : '';
$default_docs = rtrim((string) WPSSS_DOCS_URL, '/');
$default_home = trim((string) WPSSS_PRODUCT_URL);
$default_support = trim((string) WPSSS_SUPPORT_URL);

$docs = static function (string $slug) use ($docs_base, $default_docs): string {
    if ($docs_base === $default_docs) {
        return WPSSS_DOCS_URL . '/' . $slug;
    }
    return $docs_base . '/' . $slug;
};
$doc_link = static function (string $slug, string $label) use ($docs, $docs_base, $whitelabel): string {
    if ($whitelabel || $docs_base === '') {
        return '';
    }
    return '<a href="' . esc_url($docs($slug)) . '" target="_blank" rel="noopener noreferrer">' . esc_html($label) . '</a>';
};

Wenpai_Admin_Shell::page_head(
    __('帮助', 'wpsss'),
    __('媒体进桶，网页仍从自己的服务器打开。', 'wpsss'),
    $on
        ? Wenpai_Admin_UI::button_html([
            'label' => __('查看概览', 'wpsss'),
            'href' => $url('overview'),
            'variant' => 'secondary',
        ])
        : Wenpai_Admin_UI::button_html([
            'label' => __('开始设置向导', 'wpsss'),
            'href' => $url('setup'),
            'variant' => 'primary',
        ])
);

$cli_code = implode("\n", [
    'wp sss status',
    'wp sss doctor',
    'wp sss probe',
    'wp sss set --from-env',
    'wp sss offload --dry-run',
    'wp sss pull --dry-run --on-exist=skip',
    'wp sss copy --to-bucket=新桶 --dry-run',
]);

$quick_links = [
    [
        'icon' => $on ? 'settings' : 'cloud',
        'title' => $on ? __('存储设置', 'wpsss') : __('设置向导', 'wpsss'),
        'desc' => $on
            ? __('调整开关、自定义域名与存储桶参数', 'wpsss')
            : __('按 4 步向导完成云厂商与密钥配置', 'wpsss'),
        'href' => $on ? $url('settings') : $url('setup'),
    ],
    [
        'icon' => 'tools',
        'title' => __('连通测试与工具', 'wpsss'),
        'desc' => __('运行探测、批量补传、排障与迁移工具', 'wpsss'),
        'href' => $url('tools', ['panel' => 'daily']),
    ],
];
if ($docs_base !== '') {
    $quick_links[] = [
        'icon' => 'external',
        'title' => __('使用文档', 'wpsss'),
        'desc' => __('查阅完整配置教程与排障手册', 'wpsss'),
        'href' => $docs_base,
        'target' => '_blank',
        'official' => $docs_base === $default_docs,
    ];
}

$start_guide_link = $doc_link('start-guide', __('图文教程', 'wpsss'));
$offload_doc_link = $doc_link('upload-offload', __('补传说明', 'wpsss'));
$trouble_doc_link = $doc_link('troubleshooting', __('更多问题看排障文档', 'wpsss'));
$cli_doc_link = $doc_link('wp-cli', __('完整命令手册', 'wpsss'));

$groups = [
    [
        'title' => __('快速开始', 'wpsss'),
        'desc' => __('首次配置按以下顺序完成。', 'wpsss'),
        'icon' => 'flash',
        'numbered' => true,
        'open' => true,
        'steps' => [
            [
                'title' => __('填写桶与密钥', 'wpsss'),
                'body_html' => '<p>' . esc_html__('跟随设置向导选择云厂商并保存桶名、区域与访问密钥；也可在高级设置中手动填写。', 'wpsss') . ' '
                    . '<a href="' . esc_url($url('setup')) . '">' . esc_html__('开始向导', 'wpsss') . '</a>'
                    . ($start_guide_link !== '' ? ' · ' . $start_guide_link : '') . '</p>',
            ],
            [
                'title' => __('测试连通', 'wpsss'),
                'body_html' => '<p>' . esc_html__('在工具页写入并删除探测对象，确认密钥与权限正确。', 'wpsss') . ' '
                    . '<a href="' . esc_url($url('tools', ['panel' => 'daily'])) . '">' . esc_html__('前往工具', 'wpsss') . '</a></p>',
            ],
            [
                'title' => __('上传媒体', 'wpsss'),
                'body_html' => '<p>' . esc_html__('新上传的附件会自动进桶；已有附件在工具页点「开始补传」，关掉页面后台也会继续。', 'wpsss')
                    . ($offload_doc_link !== '' ? ' ' . $offload_doc_link : '') . '</p>',
            ],
        ],
    ],
];

if (!$whitelabel && $docs_base !== '') {
    $groups[] = [
        'title' => __('完整文档', 'wpsss'),
        'desc' => __('每篇教程都在 wpcy.com 文档站，持续更新。', 'wpsss'),
        'icon' => 'help',
        'steps' => [
            [
                'title' => __('入门与配置', 'wpsss'),
                'body_html' => '<p>' . implode(' · ', [
                    $doc_link('start-guide', __('五分钟上手', 'wpsss')),
                    $doc_link('choose-vendor', __('选择云厂商与站点场景', 'wpsss')),
                    $doc_link('access-keys', __('密钥安全与最小权限', 'wpsss')),
                    $doc_link('object-access', __('公开读与签名 URL', 'wpsss')),
                    $doc_link('custom-domain', __('自定义域名与 CDN', 'wpsss')),
                ]) . '</p>',
            ],
            [
                'title' => __('日常使用', 'wpsss'),
                'body_html' => '<p>' . implode(' · ', [
                    $doc_link('upload-offload', __('上传与补传', 'wpsss')),
                    $doc_link('large-files', __('大文件分片', 'wpsss')),
                    $doc_link('woocommerce', __('WooCommerce 付费下载', 'wpsss')),
                    $doc_link('pull-local', __('拉回本地与卸载', 'wpsss')),
                ]) . '</p>',
            ],
            [
                'title' => __('进阶与排障', 'wpsss'),
                'body_html' => '<p>' . implode(' · ', [
                    $doc_link('rewrite-urls', __('迁移与地址改写', 'wpsss')),
                    $doc_link('wp-cli', __('WP-CLI 手册', 'wpsss')),
                    $doc_link('troubleshooting', __('体检与排障', 'wpsss')),
                    $doc_link('faq', __('常见问题速答', 'wpsss')),
                ]) . '</p>',
            ],
        ],
    ];
}

$groups[] = [
    'title' => __('后台页面', 'wpsss'),
    'desc' => __('概览、设置、工具各负责什么。', 'wpsss'),
    'icon' => 'home',
    'steps' => [
        [
            'title' => __('概览', 'wpsss'),
            'body' => __('当前连接状态、对外地址、本地备份与运行体检摘要。', 'wpsss'),
        ],
        [
            'title' => __('设置 · 简单', 'wpsss'),
            'body' => __('当前组合与日常开关；保存后即时生效。', 'wpsss'),
        ],
        [
            'title' => __('设置 · 高级', 'wpsss'),
            'body' => __('云厂商、桶名、区域、密钥、对象前缀、图片样式等完整选项。', 'wpsss'),
        ],
        [
            'title' => __('工具', 'wpsss'),
            'body' => __('分日常、排障、迁移三组。高危操作须勾选并弹窗确认。', 'wpsss'),
        ],
    ],
];

$groups[] = [
    'title' => __('常见问题速答', 'wpsss'),
    'desc' => $whitelabel
        ? __('最常见的六个使用与排障问题。', 'wpsss')
        : __('最常见的六个问题；完整排障见文档。', 'wpsss'),
    'icon' => 'info',
    'steps' => [
        [
            'title' => __('上传后前台图片无法显示', 'wpsss'),
            'body' => __('公开读模式下确认桶允许匿名访问或已配 HTTPS 自定义域名；签名模式由插件生成签名 URL。匿名 403 属预期。', 'wpsss'),
        ],
        [
            'title' => __('已有附件如何进桶', 'wpsss'),
            'body' => __('工具 → 日常 → 开始补传。一次传一个，可暂停，关页后台继续。', 'wpsss'),
        ],
        [
            'title' => __('为什么点图片变成下载', 'wpsss'),
            'body' => __('阿里云 2019 年后默认域名常强制下载。绑定 HTTPS 自定义域名或改签名访问。', 'wpsss'),
        ],
        [
            'title' => __('文章里仍是旧的 uploads 地址', 'wpsss'),
            'body' => __('插件渲染期会自动改写已进桶附件的地址；要把地址写进数据库，用迁移页的改写工具，先预览再写入。', 'wpsss'),
        ],
        [
            'title' => __('拉回会不会删掉桶里的文件', 'wpsss'),
            'body' => __('默认不会。勾选删除会出现红色警示与三步核对，桶里没有回收站，确认后再操作。', 'wpsss'),
        ],
        [
            'title' => __('想停用插件但先不删桶', 'wpsss'),
            'body_html' => '<p>' . esc_html__('用「解除进桶标记」。插件不再改写这些附件，对象留在桶里。', 'wpsss')
                . ($trouble_doc_link !== '' ? ' ' . $trouble_doc_link : '') . '</p>',
        ],
    ],
];

$groups[] = [
    'title' => 'WP-CLI',
    'desc' => __('在已激活插件的站点上可用。', 'wpsss'),
    'icon' => 'server',
    'steps' => [
        [
            'title' => __('常用命令', 'wpsss'),
            'body_html' => Wenpai_Admin_UI::code_block_html([
                'code' => $cli_code,
                'copy' => true,
                'copy_label' => __('复制命令', 'wpsss'),
            ]) . '<p>' . ($cli_doc_link !== '' ? $cli_doc_link . ' · ' : '')
                . esc_html__('密钥请通过环境文件配置，不要在命令行明文传递。', 'wpsss') . '</p>',
        ],
    ],
];

$groups[] = [
    'title' => __('支持范围说明', 'wpsss'),
    'desc' => __('使用前可先了解以下运行条件与大文件边界。', 'wpsss'),
    'icon' => 'shield-check',
    'steps' => [
        [
            'title' => __('单站点运行', 'wpsss'),
            'body' => __('当前面向单站点 WordPress 环境，请在具体站点后台启用，避免在多站点网络层启用。', 'wpsss'),
        ],
        [
            'title' => __('大文件分片上传', 'wpsss'),
            'body' => __('阿里云 OSS 与 S3 兼容厂商支持 32MB 以上分片上传；COS / OBS / 七牛云采用单请求上传（超时按体积放大），百兆以上文件建议选用 OSS 或 S3 兼容存储。', 'wpsss'),
        ],
    ],
];

$help_links = [];
if ($homepage_url !== '') {
    $help_links[] = [
        'label' => __('产品主页', 'wpsss'),
        'href' => $homepage_url,
        'new_tab' => true,
        'official' => $homepage_url === $default_home,
    ];
}
if ($feedback_url !== '') {
    $help_links[] = [
        'label' => __('提交反馈', 'wpsss'),
        'href' => $feedback_url,
        'new_tab' => true,
        'official' => $feedback_url === $default_support,
    ];
}
?>
<div class="wenpai-stack">
<?php
Wenpai_Admin_UI::help_page([
    'slug' => 'wpsss',
    'whitelabel' => $whitelabel,
    'quick_links' => $quick_links,
    'groups' => $groups,
    'links' => $help_links,
    'diagnostics' => $diagnostics,
]);

if (method_exists('Wenpai_Admin_UI', 'affiliated_plugins')) {
    Wenpai_Admin_UI::affiliated_plugins([
        'current_slug' => 'wpsss',
        'only' => ['wp-china-yes', 'wpmind', 'wpbee', 'wpfonts', 'bisheng'],
        'synergies' => [
            'wp-china-yes' => __('提供菜单收纳与品牌白标继承，并在服务页与诊断页汇总对象存储状态。', 'wpsss'),
            'wpmind' => __('承接文本与媒体内容安全审核，审核请求与用量在文派心思统一统计。', 'wpsss'),
            'wpbee' => __('接入对象存储状态查询、只读体检与异步补传等远程运维工具。', 'wpsss'),
            'wpfonts' => __('本地字体切片包变动时自动上传或清理至对象存储与加速域。', 'wpsss'),
            'bisheng' => __('导入模板图片进入媒体库时自动同步至对象存储并输出加速地址。', 'wpsss'),
        ],
        'show_all_drawer' => false,
        'show_partners' => false,
        'whitelabel' => $whitelabel,
    ]);
}
?>
</div>
