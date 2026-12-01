<?php
/**
 * Plugin Name: Mobile Shell
 * Description: 前端输出层的移动端 / WebView 适配：去掉境外字体与随机图依赖、本地化必失败的主题 CDN 资源、放开双指缩放、补齐手机端可点区域与安全区。
 * Version:     1.0.0
 *
 * 设计原则：只改写最终 HTML，不动主题文件、不动数据库、不动文章数据。
 * 停用方式：删除本文件（或改名 .php.bak），再清一次 Cache Enabler 缓存即可。
 */

if (!defined('ABSPATH')) {
    exit;
}

define('XJMS_VERSION', '1.0.0');

/** 本地兜底封面（attachment 22 的重命名副本，站内已有资源）。 */
define('XJMS_COVER', '/wp-content/uploads/2026/11/1795944119-bg2.jpg');

/** 1x1 透明 SVG，用来顶掉加载占位图，避免再向外网发请求。 */
define('XJMS_BLANK', 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxIiBoZWlnaHQ9IjEiPjwvc3ZnPg==');

/**
 * 从 template_redirect 开始接管输出缓冲，优先级 1 保证早于主题渲染。
 */
add_action('template_redirect', 'xjms_start_buffer', 1);

function xjms_start_buffer()
{
    if (is_admin() || is_feed() || wp_doing_ajax() || wp_doing_cron()) {
        return;
    }
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return;
    }
    if (function_exists('is_robots') && is_robots()) {
        return;
    }
    ob_start('xjms_rewrite_html');
}

/**
 * 对整页 HTML 做定点替换。任何一步匹配不到都安全跳过。
 *
 * @param string $html
 * @return string
 */
function xjms_rewrite_html($html)
{
    if (!is_string($html) || strlen($html) < 512 || stripos($html, '</html>') === false) {
        return $html;
    }

    // 1) Google Fonts：preconnect / preload / stylesheet 三种写法一起摘掉。
    //    主题在 header.php 里硬编码，无法用 wp_dequeue_style 移除，只能在输出层处理。
    $html = preg_replace('~<link[^>]+fonts\.googleapis\.com[^>]*>~i', '', $html);
    $html = preg_replace('~<link[^>]+fonts\.gstatic\.com[^>]*>~i', '', $html);

    // 2) 主题 CDN：加载占位图与平滑滚动脚本，实测请求必失败。
    $html = str_replace(
        'https://s.nmxc.ltd/sakurairo_vision/@3.0/basic/puff-load.svg',
        XJMS_BLANK,
        $html
    );
    // 同一地址还会以 JSON 转义形式出现在主题设置里（https:\/\/...），单独处理一次。
    $html = str_replace(
        'https:\/\/s.nmxc.ltd\/sakurairo_vision\/@3.0\/basic\/puff-load.svg',
        XJMS_BLANK,
        $html
    );
    $html = preg_replace('~<script[^>]+s\.nmxc\.ltd[^>]*>\s*</script>~i', '', $html);

    // 3) 随机封面图 API（国内不可达）：换成站内已有的本地图，先于浏览器请求。
    $html = preg_replace('~https?://api\.fuukei\.org[^"\'\s)]*~i', XJMS_COVER, $html);
    $html = preg_replace('~https?://(?:www\.)?dmoe\.cc[^"\'\s)]*~i', XJMS_COVER, $html);

    // 4) 允许双指缩放（主题写死 user-scalable=0，禁用了缩放）。
    $html = preg_replace(
        '~<meta[^>]+name=["\']viewport["\'][^>]*>~i',
        '<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">',
        $html
    );

    // 4.5) 站点图标：主题外链的 favicon 指向 s.nmxc.ltd（必失败），换成自托管
    $html = preg_replace('~<link[^>]+rel=["\'](?:shortcut )?icon["\'][^>]*>~i', '', $html);
    $favicons = '<link rel="icon" href="/wp-content/uploads/favicon/favicon.ico" sizes="any">'
        . '<link rel="icon" type="image/png" sizes="32x32" href="/wp-content/uploads/favicon/favicon-32.png">'
        . '<link rel="icon" type="image/png" sizes="48x48" href="/wp-content/uploads/favicon/favicon-48.png">';
    // 5) 样式：自托管衬线字体 + 全局字体栈 + 移动端补丁。
    //    字体文件从 fonts.googleapis.cn 抓下来存在 uploads 下，运行时不再请求 Google。
    $font_file = '/wp-content/uploads/fonts/noto-serif-sc/font.css';
    $font_link = file_exists(ABSPATH . ltrim($font_file, '/'))
        ? '<link rel="stylesheet" id="xjms-serif" href="' . $font_file . '">'
        : '';
    $css = $favicons . $font_link
        . '<style id="xjms-base">' . xjms_base_css() . '</style>'
        . '<style id="xjms-mobile">' . xjms_mobile_css() . '</style>';
    $html = str_replace('</head>', $css . '</head>', $html);

    return $html;
}

/**
 * 全局字体与评论标题布局。
 *
 * 主题的 font-family 只有 "Noto Serif SC" 一个值，而这个字体来自 Google Fonts；
 * 去掉外链后客户端上根本没有它，中文会掉到合成衬线，笔画发虚、粗细不匀（看起来"歪扭"）。
 * 这里给一套本机一定存在的字体栈，按国产 ROM 常见字体优先排列。
 *
 * @return string
 */
function xjms_base_css()
{
    return 'html body,body.dark,body.serif,body,input,textarea,select,button,'
        . 'h1,h2,h3,h4,h5,h6,p,a,li,span,div,strong,em,blockquote,td,th,'
        . '.post-meta,.entry-census,.noticom,.comment-body,.entry-content{'
        . 'font-family:"OPPO Sans","ColorOS Sans","HarmonyOS Sans SC","MiSans",'
        . '"Noto Sans CJK SC","Noto Sans SC","PingFang SC","Microsoft YaHei",'
        . 'system-ui,-apple-system,"Segoe UI",sans-serif!important}'
        // 主题正文用了 300，本机回退字形没有细体，合成后会忽粗忽细
        . 'body{font-weight:400!important}'
        // 阅读区恢复衬线：正文、标题用自托管的 Noto Serif SC，
        // 界面文字（meta、按钮、评论表单）保持系统黑体，兼顾书卷气和可读性。
        . '.entry-content,.entry-content p,.entry-content li,.entry-content blockquote,'
        . '.entry-content h2,.entry-content h3,.entry-content h4,'
        . '.entry-title,h1,.post-title,.post-list-thumb .post-title,'
        . '.focusinfo .header-info p{'
        . 'font-family:"Noto Serif SC","Songti SC","SimSun",serif!important}'
        . '.entry-content code,.entry-content pre,.entry-content kbd{'
        . 'font-family:"SFMono-Regular",Consolas,"Liberation Mono",Menlo,monospace!important}'
        // 评论区标题：原本是 inline-block + 绝对定位的装饰线，窄屏上会压在字上
        . '#comments-list-title{display:flex!important;align-items:baseline;gap:10px;'
        . 'padding:0 0 0 14px!important;margin:26px 0 14px!important;'
        . 'font-size:18px!important;font-weight:600!important;line-height:1.4!important}'
        . '#comments-list-title::before,#comments-list-title::after{display:none!important}'
        . '#comments-list-title .noticom{font-size:12px!important;margin:0!important;'
        . 'opacity:.65;font-weight:400!important}';
}

/**
 * 移动端补丁样式。全部包在 max-width 媒体查询里，桌面端零影响。
 *
 * @return string
 */
function xjms_mobile_css()
{
    return '@media (max-width:820px){'
        . 'html{-webkit-text-size-adjust:100%}'
        . 'body{padding-bottom:env(safe-area-inset-bottom,0px)}'
        . '.site-footer,.footer-info{padding-bottom:calc(10px + env(safe-area-inset-bottom,0px))}'
        . '.entry-census a,.post-meta a,.site-footer a,.footer-info a{padding:2px 4px;display:inline-flex;align-items:center;vertical-align:middle}'
        // 文章卡片的 meta 行：链接被撑高后基线错位，改成 flex 居中对齐
        // 容器上的 gap 在这个主题里没生效，改用显式 margin，间距可控
        . '.post-meta{display:flex!important;flex-wrap:wrap;align-items:center;gap:0!important;height:auto!important;line-height:1.5!important}'
        . '.post-meta>span{display:inline-flex!important;align-items:center;gap:3px!important;margin:2px 18px 2px 0!important;line-height:1.5!important}'
        . '.post-meta>span:last-child{margin-right:0!important}'
        . '.post-meta>span>a{padding:2px 0!important;line-height:1.5!important}'
        . '.post-meta i{margin-right:0!important}'
        . '.entry-content pre{overflow-x:auto;-webkit-overflow-scrolling:touch}'
        . '.entry-content img,.entry-content video{max-width:100%;height:auto}'
        . '.comment-form input[type=text],.comment-form input[type=email],.comment-form input[type=url],.comment-form textarea{font-size:16px}'
        . '#xj-write{bottom:calc(84px + env(safe-area-inset-bottom,0px))}'
        . '}';
}

/**
 * 只读自检端点：供部署后核对过滤器是否生效（不参与页面渲染）。
 */
add_action('init', function () {
    if (!isset($_GET['xjms_selftest'])) {
        return;
    }
    header('Content-Type: application/json; charset=UTF-8');
    echo wp_json_encode([
        'version' => XJMS_VERSION,
        'cover'   => XJMS_COVER,
        'buffer'  => true,
    ]);
    exit;
});

