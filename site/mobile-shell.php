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

    // 4.4) 图标字体：主题从 s4.zstatic.net 外链加载，网络不通时图标整片消失
    //      （她手机上「三条杠」看不见就是这个原因）。改成站内自托管。
    $html = preg_replace('~<link[^>]+s4\.zstatic\.net[^>]*>~i', '', $html);
    $fa_css = '/wp-content/uploads/fonts/fontawesome/css/all.min.css';
    $fa_link = file_exists(ABSPATH . ltrim($fa_css, '/'))
        ? '<link rel="stylesheet" id="xjms-fa" href="' . $fa_css . '" media="all">'
        : '';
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
    $css = $favicons . $fa_link . $font_link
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
        // 跨页面过渡：WebView 126+ 支持，导航时淡入淡出，不再"啪"地白屏
        . '@view-transition{navigation:auto}'
        . '::view-transition-old(root){animation:xj-vt-out .16s ease both}'
        . '::view-transition-new(root){animation:xj-vt-in .22s ease both}'
        . '@keyframes xj-vt-out{from{opacity:1}to{opacity:.65}}'
        . '@keyframes xj-vt-in{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}'

        // 图片灯箱
        . '.xj-lightbox{position:fixed;inset:0;z-index:100000;background:rgba(0,0,0,.94);'
        . 'display:flex;align-items:center;justify-content:center;opacity:0;'
        . 'transition:opacity .18s ease;touch-action:pinch-zoom}'
        . '.xj-lightbox.on{opacity:1}'
        . '.xj-lightbox img{max-width:96vw;max-height:92vh;object-fit:contain;'
        . 'border-radius:6px;box-shadow:0 10px 40px rgba(0,0,0,.6)}'
        . '.entry-content img{cursor:zoom-in}'
        // 卡片封面：正文里没有图时，主题会退回同一张底图，所有卡片长得一样。
        // 这里只把那张图藏掉、换成深色底，卡片结构不动（文字仍然叠在上面），
        // 有真实封面的卡片完全不受影响。
        . 'article.post-list-thumb:has(.post-thumb img[data-src*="1795944119-bg2.jpg"]) .post-thumb img'
        . '{display:none!important}'
        . 'article.post-list-thumb:has(.post-thumb img[data-src*="1795944119-bg2.jpg"]) .post-thumb'
        . '{background:linear-gradient(135deg,#1b2028,#0e1116)!important;height:170px!important;min-height:170px!important}'
        // 文字封面：标题放大一点、块内加一道很淡的高光，读起来像"封面"而不是空白
        . 'article.post-list-thumb:has(.post-thumb img[data-src*="1795944119-bg2.jpg"]) .post-title'
        . '{font-size:20px!important;line-height:1.35!important;margin:8px 0 6px!important}'
        . 'article.post-list-thumb:has(.post-thumb img[data-src*="1795944119-bg2.jpg"]) .post-thumb'
        . '{background:radial-gradient(120% 120% at 20% 0%,#20262f 0%,#12161b 55%,#0c0f13 100%)!important;'
        . 'height:170px!important;min-height:170px!important;border-radius:14px!important}'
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
        // 移动端菜单：主题用 max-height:100vh 展开，vh 异常的设备上会一直保持 0 高，
        // 表现就是「点三条杠没反应」。这里改成 display 切换 + 固定定位，不依赖 vh。
        . 'html body .mobile-nav{display:none!important;background:#12151a!important}'
        . 'html body .mobile-nav.open{display:flex!important;'
        . 'bottom:auto!important;height:auto!important;max-height:none!important;'
        . 'overflow:visible!important;background:#12151a!important;z-index:9999!important;'
        . 'box-shadow:0 12px 30px rgba(0,0,0,.45)}'
        . '.comment-form input[type=text],.comment-form input[type=email],.comment-form input[type=url],.comment-form textarea{font-size:16px}'
        . '#xj-write{bottom:calc(84px + env(safe-area-inset-bottom,0px))}'
        . '}';
}

/**
 * 封面：没有特色图时，自动用正文里的第一张图。
 * 主题的 get_post_cover_html() 依赖 has_post_thumbnail()，
 * 而它最终走 post_thumbnail_id 过滤器，在这里补一个 ID 就够了，不改文章数据。
 */
add_filter('post_thumbnail_id', function ($thumbnail_id, $post) {
    static $cache = [];
    if ($thumbnail_id || !($post instanceof WP_Post)) {
        return $thumbnail_id;
    }
    $key = $post->ID;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $id = 0;
    if (strpos($post->post_content, '<img') !== false
        && preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $post->post_content, $m)) {
        $url = html_entity_decode($m[1]);
        // 去掉 -600x400 这类尺寸后缀再查一次
        $candidates = [$url];
        $guess = preg_replace('/-\d+x\d+(?=\.(?:jpe?g|png|webp|gif))/i', '', $url);
        if ($guess && $guess !== $url) {
            $candidates[] = $guess;
        }
        foreach ($candidates as $candidate) {
            $found = attachment_url_to_postid($candidate);
            if ($found) {
                $id = $found;
                break;
            }
        }
    }
    $cache[$key] = $id;
    return $id;
}, 10, 2);

/**
 * 移动端菜单的兜底脚本。
 *
 * 主题的 nav.js 在老 WebView 上可能有语法不支持，导致「点三条杠完全没反应」。
 * 这里用 ES5 再绑一次：直接设定开关状态（不是 toggle），并在 80ms 后重申一次，
 * 即使主题脚本也跟着翻转，最终状态也是对的。
 */
add_action('wp_footer', function () {
    echo '<script>(function(){'
        // 预取：手指按下就把目标页拉回来，抬手时基本已经加载完了
        . 'var done={};'
        . 'function prefetch(u){if(!u||done[u])return;done[u]=1;'
        . 'var l=document.createElement("link");l.rel="prefetch";l.as="document";l.href=u;'
        . 'document.head.appendChild(l);}'
        . 'document.addEventListener("touchstart",function(e){'
        . 'var t=e.target;while(t&&t!==document){'
        . 'if(t.tagName==="A"&&t.href){'
        . 'var u=t.getAttribute("href");'
        . 'if(u&&u.indexOf("http")===0&&u.indexOf(location.origin)===0&&!/\.(jpg|jpeg|png|gif|zip|mp4)$/i.test(u)){prefetch(u);}'
        . 'break;}t=t.parentNode;}'
        . '},{passive:true,capture:true});'
        // 灯箱：点正文里的图放大，再点任意处关闭
        . 'document.addEventListener("click",function(e){'
        . 'var t=e.target;'
        . 'if(!t||t.tagName!=="IMG")return;'
        . 'var inBody=t.closest&&(t.closest(".entry-content")||t.closest(".post-content"));'
        . 'if(!inBody)return;'
        . 'if(t.closest("a"))return;'
        . 'var src=t.getAttribute("data-full")||t.getAttribute("data-src")||t.src;if(!src)return;'
        . 'e.preventDefault();'
        . 'var ov=document.createElement("div");ov.className="xj-lightbox";'
        . 'var big=document.createElement("img");big.src=src;ov.appendChild(big);'
        . 'document.body.appendChild(ov);'
        . 'requestAnimationFrame(function(){ov.className="xj-lightbox on";});'
        . 'ov.addEventListener("click",function(){ov.className="xj-lightbox";'
        . 'setTimeout(function(){ov.remove();},200);});'
        . '});'
        . '})();</script>';
}, 99);

add_action('wp_footer', function () {
    echo '<script>(function(){'
        . 'function q(s){return document.querySelector(s)}'
        . 'function setOpen(open){'
        . 'var n=q(".mobile-nav");if(!n)return;var s=n.style;'
        . 'var cls=n.className.replace(/\\s*open/g,"");'
        . 'if(open){n.className=cls+" open";'
        . 's.setProperty("display","flex","important");'
        . 's.setProperty("position","fixed","important");'
        . 's.setProperty("top","50px","important");'
        . 's.setProperty("left","0","important");'
        . 's.setProperty("right","0","important");'
        . 's.setProperty("bottom","auto","important");'
        . 's.setProperty("height","auto","important");'
        . 's.setProperty("max-height","none","important");'
        . 's.setProperty("background","#12151a","important");'
        . 's.setProperty("z-index","9999","important");'
        . 's.setProperty("overflow-y","auto","important");'
        . '}else{n.className=cls;'
        . '["display","position","top","left","right","bottom","height","max-height","background","z-index","overflow-y"]'
        . '.forEach(function(k){s.removeProperty(k)});'
        . '}'
        . '}'
        . 'document.addEventListener("click",function(e){'
        . 'var t=e.target;'
        // 点菜单里的链接 → 立刻收起菜单（站点是 pjax，不会整页刷新）
        . 'if(t&&t.closest){'
        . 'var a=t.closest("a");'
        . 'if(a&&a.closest(".mobile-nav")){setOpen(false);return;}'
        . '}'
        . 'while(t&&t!==document){'
        . 'if(typeof t.className==="string"&&t.className.indexOf("mo-nav-button")>-1){'
        . 'var n=q(".mobile-nav");if(!n)return;'
        . 'var want=n.className.indexOf("open")===-1;'
        . 'setOpen(want);setTimeout(function(){setOpen(want)},80);return;'
        . '}t=t.parentNode;}'
        . '},true);'
        . '})();</script>';
}, 99);

/**
 * ---------- 图片占位 + 骨架 ----------
 * 懒加载图在下载前是 1x1 占位，容器会塌陷，图一到就把下面的内容顶开。
 * 给一个最小高度和灰底动画，视觉上就是"骨架屏"。
 */
add_action('wp_head', function () {
    echo '<style id="xj-skeleton">'
        . '.lazyload{background-color:#181b20;border-radius:8px}'
        . '.lazyloaded{background-color:transparent!important}'
        . '.entry-content .lazyload{min-height:160px}'
        . '.xj-album-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;margin:6px 0 24px}'
        . '.xj-album-item{margin:0;aspect-ratio:1;overflow:hidden;border-radius:8px;background:#181b20}'
        . '.xj-album-item img{width:100%!important;height:100%!important;min-height:0!important;'
        . 'object-fit:cover;display:block;border-radius:8px;animation:none!important}'
        . '.xj-album-month{font-size:15px;margin:22px 0 8px;opacity:.75;font-weight:500}'
        . '.xj-toc{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08);'
        . 'border-radius:12px;padding:12px 16px;margin:18px 0 24px;font-size:14px;line-height:1.9}'
        . '.xj-toc-h{font-weight:600;margin-bottom:4px;opacity:.85}'
        . '.xj-toc ol{margin:0;padding-left:18px}'
        . '.xj-toc li{margin:2px 0}'
        . '.xj-toc .xj-toc-l2{margin-left:14px;opacity:.75}'
        . '.xj-toc a{text-decoration:none}'
        . '.xj-album-tools{display:flex;flex-wrap:wrap;gap:8px;margin:14px 0 6px}'
        . '.xj-chip{display:inline-flex;align-items:center;gap:4px;padding:6px 12px;border-radius:14px;'
        . 'background:#16191e;color:#c7ccd3;font-size:13px;text-decoration:none;border:1px solid rgba(255,255,255,.06)}'
        . '.xj-chip.on{background:#3b82f6;color:#fff;border-color:transparent}'
        . '.xj-chip .n{opacity:.7;font-size:11px}'
        . '.xj-album-new,.xj-album-up{border:0;cursor:pointer;color:#3b82f6;background:#131820}'
        . '.xj-album-item{position:relative}'
        . '.xj-album-del{position:absolute;top:4px;right:4px;width:22px;height:22px;border-radius:11px;'
        . 'border:0;background:rgba(0,0,0,.62);color:#fff;font-size:14px;line-height:22px;padding:0;cursor:pointer}'
        . '.xj-album-form{display:inline-flex;align-items:center;gap:6px}'
        . '.xj-album-form input{width:110px;height:30px;border-radius:15px;border:1px solid rgba(255,255,255,.12);'
        . 'background:#12151a;color:#e6e9ee;padding:0 10px;font-size:13px;outline:none}'
        . '.xj-album-cards{display:grid;grid-template-columns:repeat(2,1fr);gap:12px;margin:14px 0}'
        . '.xj-album-card{display:block;text-decoration:none;border-radius:14px;overflow:hidden;background:#14171c}'
        . '.xj-album-card .cover{aspect-ratio:1/1;background:#181b20;display:flex;align-items:center;'
        . 'justify-content:center;overflow:hidden}'
        . '.xj-album-card .cover img{width:100%!important;height:100%!important;min-height:0!important;'
        . 'object-fit:cover;animation:none!important;border-radius:0!important}'
        . '.xj-album-card .ph{color:#4a5058;font-size:13px}'
        . '.xj-album-card .meta{display:flex;align-items:center;justify-content:space-between;'
        . 'padding:8px 10px;color:#c7ccd3;font-size:13px}'
        . '.xj-album-card .nm{font-weight:500;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}'
        . '.xj-album-card .n{opacity:.55;font-size:12px}'
        . '.xj-album-head{display:flex;align-items:center;gap:10px;margin:6px 0 4px;flex-wrap:wrap}'
        . '.xj-back{color:#3b82f6;text-decoration:none;font-size:14px}'
        . '.xj-album-title{font-size:18px;font-weight:600}'
        . '.xj-album-count{opacity:.55;font-size:12px}'
        . '.xj-album-delalbum{margin-left:auto;color:#ff8a80;background:transparent;'
        . 'border:1px solid rgba(255,138,128,.35)}'
        . '.xj-album-confirm{background:#1a1113;border:1px solid rgba(255,138,128,.28);'
        . 'border-radius:12px;padding:12px 14px;margin:10px 0}'
        . '.xj-album-confirm p{margin:0 0 10px;font-size:14px;color:#f0d4d4}'
        . '.xj-album-confirm .row{display:flex;gap:8px;flex-wrap:wrap}'
        . '.xj-chip.danger{color:#ff8a80;background:#241416}'
        . '.xj-album-setcover{position:absolute;left:4px;bottom:4px;font-size:11px;padding:2px 7px;'
        . 'border-radius:8px;border:0;background:rgba(0,0,0,.6);color:#fff;cursor:pointer}'
        . '.xj-album-item.is-cover{outline:2px solid #3b82f6;outline-offset:1px}'
        . '.xj-album-empty{opacity:.6;font-size:14px;margin:20px 0}'
        . '</style>';
}, 5);

/**
 * 相册：附件分类法，只有明确加入相册的照片才会出现。
 */
add_action('init', function () {
    register_taxonomy('xj_album', ['attachment'], [
        'label'        => '相册',
        'public'       => false,
        'show_ui'      => true,
        'show_in_rest' => true,
        'hierarchical' => false,
        'rewrite'      => false,
        'rest_base'    => 'xj_album',
    ]);
}, 5);

/**
 * 相册：附件分类法 xj_album。只有明确加入相册的照片才会出现。
 * ?album=slug 进入某个相册，否则显示相册索引（封面小格子）。
 */

/** 相册封面：term meta 指定的图，否则取相册里最早的一张。 */
function xj_album_cover_url($term, $size = 'medium') {
    $cover = (int) get_term_meta($term->term_id, 'xj_cover', true);
    if ($cover) {
        $src = wp_get_attachment_image_src($cover, $size);
        if ($src) {
            return $src[0];
        }
    }
    $ids = get_objects_in_term($term->term_id, 'xj_album');
    if (!$ids || is_wp_error($ids)) {
        return '';
    }
    $atts = get_posts([
        'post_type'      => 'attachment',
        'post_status'    => 'inherit',
        'post__in'       => $ids,
        'posts_per_page' => 1,
        'orderby'        => 'date',
        'order'          => 'ASC',
    ]);
    if (!$atts) {
        return '';
    }
    $src = wp_get_attachment_image_src($atts[0]->ID, $size);
    return $src ? $src[0] : '';
}

add_shortcode('xj_album', function () {
    $terms = get_terms(['taxonomy' => 'xj_album', 'hide_empty' => false]);
    if (is_wp_error($terms)) {
        $terms = [];
    }
    $current = isset($_GET['album']) ? sanitize_title(wp_unslash($_GET['album'])) : '';
    $can_edit = current_user_can('upload_files');
    $album_nonce = wp_create_nonce('xj_album');

    $cur_term = $current ? get_term_by('slug', $current, 'xj_album') : null;
    $cur_id = $cur_term ? (int) $cur_term->term_id : 0;

    // ---------------- 索引视图：一张张带封面的小格子 ----------------
    if (!$cur_term) {
        $out = '<div class="xj-album"><div class="xj-album-tools">';
        if ($can_edit) {
            $out .= '<button type="button" class="xj-chip xj-album-new">＋ 新建相册</button>';
            $out .= '<span class="xj-album-form" hidden>'
                . '<input type="text" class="xj-album-name" placeholder="相册名称" />'
                . '<button type="button" class="xj-chip xj-album-ok">确定</button>'
                . '<button type="button" class="xj-chip xj-album-cancel">取消</button>'
                . '</span>';
        }
        $out .= '</div>';

        if (!$terms) {
            $out .= '<p class="xj-album-empty">还没有相册' . ($can_edit ? '，点上面的「新建相册」开始。' : '。') . '</p>';
        } else {
            $out .= '<div class="xj-album-cards">';
            foreach ($terms as $t) {
                $cover = xj_album_cover_url($t, 'medium');
                $out .= '<a class="xj-album-card" href="' . esc_url(add_query_arg('album', $t->slug)) . '">'
                    . '<div class="cover">'
                    . ($cover
                        ? '<img class="lazyload" src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxIiBoZWlnaHQ9IjEiPjwvc3ZnPg==" data-src="' . esc_url($cover) . '" alt="" />'
                        : '<span class="ph">空</span>')
                    . '</div>'
                    . '<div class="meta"><span class="nm">' . esc_html($t->name) . '</span>'
                    . '<span class="n">' . (int) $t->count . '</span></div>'
                    . '</a>';
            }
            $out .= '</div>';
        }

        if ($can_edit) {
            $out .= '<script>(function(){'
                . 'var root=document.querySelector(".xj-album");if(!root)return;'
                . 'function nonce(){return fetch("/wp-admin/admin-ajax.php?action=rest-nonce",{credentials:"same-origin"})'
                . '.then(function(r){return r.text()}).then(function(t){return t.trim()})}'
                . 'function api(method,url,body){return nonce().then(function(n){'
                . 'var o={method:method,credentials:"same-origin",headers:{"X-WP-Nonce":n}};'
                . 'if(body){o.headers["Content-Type"]="application/json";o.body=JSON.stringify(body)}'
                . 'return fetch(url,o)})}'
                . 'root.addEventListener("click",function(e){'
                . 'if(e.target.closest(".xj-album-new")){'
                . 'var f=root.querySelector(".xj-album-form");if(f){f.hidden=false;f.querySelector("input").focus()}return}'
                . 'if(e.target.closest(".xj-album-cancel")){'
                . 'var f2=root.querySelector(".xj-album-form");if(f2)f2.hidden=true;return}'
                . 'if(e.target.closest(".xj-album-ok")){'
                . 'var inp=root.querySelector(".xj-album-name");var name=inp?inp.value.trim():"";'
                . 'if(!name){alert("先填个名字");return}'
                . 'api("POST","/wp-json/wp/v2/xj_album",{name:name}).then(function(r){'
                . 'if(r.ok){location.reload()}else{r.text().then(function(t){alert("创建失败："+t.slice(0,100))})}})}'
                . '});'
                . '})();</script>';
        }
        $out .= '</div>';
        return $out;
    }

    // ---------------- 详情视图：某个相册里的照片 ----------------
    $atts = get_posts([
        'post_type'      => 'attachment',
        'post_mime_type' => 'image',
        'post_status'    => 'inherit',
        'posts_per_page' => 200,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'tax_query'      => [['taxonomy' => 'xj_album', 'field' => 'term_id', 'terms' => $cur_id]],
    ]);

    $out = '<div class="xj-album" data-term="' . $cur_id . '" data-nonce="' . esc_attr($album_nonce) . '">';
    $out .= '<div class="xj-album-head">'
        . '<a class="xj-back" href="' . esc_url(remove_query_arg('album')) . '">← 相册</a>'
        . '<span class="xj-album-title">' . esc_html($cur_term->name) . '</span>'
        . '<span class="xj-album-count">' . (int) $cur_term->count . ' 张</span>'
        . ($can_edit ? '<button type="button" class="xj-chip xj-album-delalbum">删除相册</button>' : '')
        . '</div>';

    $out .= '<div class="xj-album-tools">';
    if ($can_edit) {
        $out .= '<label class="xj-chip xj-album-up">上传照片<input type="file" accept="image/*" multiple hidden></label>';
    }
    $out .= '</div>';

    if ($can_edit) {
        $out .= '<div class="xj-album-confirm" hidden>'
            . '<p>删除相册「' . esc_html($cur_term->name) . '」？</p>'
            . '<div class="row">'
            . '<button type="button" class="xj-chip danger xj-del-only">只删相册（照片保留在媒体库）</button>'
            . '<button type="button" class="xj-chip danger xj-del-photos">连照片一起删除</button>'
            . '<button type="button" class="xj-chip xj-del-cancel">取消</button>'
            . '</div></div>';
    }

    if (!$atts) {
        $out .= '<p class="xj-album-empty">这个相册还是空的' . ($can_edit ? '，点「上传照片」添加。' : '。') . '</p>';
    } else {
        $out .= '<div class="xj-album-grid">';
        foreach ($atts as $a) {
            $src = wp_get_attachment_image_src($a->ID, 'medium');
            $full = wp_get_attachment_image_src($a->ID, 'large');
            if (!$src) {
                continue;
            }
            $is_cover = ((int) get_term_meta($cur_id, 'xj_cover', true) === (int) $a->ID);
            $out .= '<figure class="xj-album-item' . ($is_cover ? ' is-cover' : '') . '" data-id="' . $a->ID . '">'
                . '<img class="lazyload" src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxIiBoZWlnaHQ9IjEiPjwvc3ZnPg==" '
                . 'data-src="' . esc_url($src[0]) . '" data-full="' . esc_url($full ? $full[0] : $src[0]) . '" alt="" />'
                . ($can_edit
                    ? '<button type="button" class="xj-album-del" title="移出相册">×</button>'
                      . '<button type="button" class="xj-album-setcover" title="设为相册封面">封面</button>'
                    : '')
                . '</figure>';
        }
        $out .= '</div>';
    }
    $out .= '</div>';

    if ($can_edit) {
        $out .= '<script>(function(){'
            . 'var root=document.querySelector(".xj-album");if(!root)return;'
            . 'var term=root.getAttribute("data-term");var nonce=root.getAttribute("data-nonce");'
            . 'function rn(){return fetch("/wp-admin/admin-ajax.php?action=rest-nonce",{credentials:"same-origin"})'
            . '.then(function(r){return r.text()}).then(function(t){return t.trim()})}'
            . 'function api(method,url,body){return rn().then(function(n){'
            . 'var o={method:method,credentials:"same-origin",headers:{"X-WP-Nonce":n}};'
            . 'if(body){o.headers["Content-Type"]="application/json";o.body=JSON.stringify(body)}'
            . 'return fetch(url,o)})}'
            . 'function form(url,data){'
            . 'var b=new URLSearchParams();b.append("nonce",nonce);'
            . 'Object.keys(data).forEach(function(k){b.append(k,data[k])});'
            . 'return fetch(url,{method:"POST",credentials:"same-origin",body:b})'
            . '}'
            . 'var up=root.querySelector(".xj-album-up input");'
            . 'if(up){up.addEventListener("change",function(e){'
            . 'var files=[].slice.call(e.target.files||[]);if(!files.length)return;var i=0;'
            . '(function next(){if(i>=files.length){location.reload();return}'
            . 'var fd=new FormData();fd.append("file",files[i++]);'
            . 'api("POST","/wp-json/wp/v2/media",fd).then(function(r){return r.json()}).then(function(m){'
            . 'if(m&&m.id){return api("POST","/wp-json/wp/v2/media/"+m.id,{xj_album:[parseInt(term,10)]})}'
            . '}).then(next).catch(next)})();'
            . '})}'
            . 'root.addEventListener("click",function(e){'
            . 'var b;'
            . 'if(b=e.target.closest(".xj-album-del")){e.preventDefault();'
            . 'var fig=b.closest(".xj-album-item");var id=fig.getAttribute("data-id");'
            . 'api("POST","/wp-json/wp/v2/media/"+id,{xj_album:[]}).then(function(r){if(r.ok){fig.remove()}});return}'
            . 'if(b=e.target.closest(".xj-album-setcover")){e.preventDefault();'
            . 'var fig2=b.closest(".xj-album-item");var id2=fig2.getAttribute("data-id");'
            . 'form("/wp-admin/admin-ajax.php?action=xj_album_cover",{term:term,att:id2}).then(function(r){'
            . 'if(r.ok){root.querySelectorAll(".xj-album-item").forEach(function(f){f.classList.remove("is-cover")});'
            . 'fig2.classList.add("is-cover")}});return}'
            . 'if(b=e.target.closest(".xj-album-delalbum")){e.preventDefault();'
            . 'var c=root.querySelector(".xj-album-confirm");if(c)c.hidden=false;return}'
            . 'if(b=e.target.closest(".xj-del-cancel")){e.preventDefault();'
            . 'var c2=root.querySelector(".xj-album-confirm");if(c2)c2.hidden=true;return}'
            . 'if((b=e.target.closest(".xj-del-only"))||(b=e.target.closest(".xj-del-photos"))){e.preventDefault();'
            . 'var withPhotos=b.classList.contains("xj-del-photos")?"1":"0";'
            . 'form("/wp-admin/admin-ajax.php?action=xj_album_delete",{term:term,with_photos:withPhotos})'
            . '.then(function(r){return r.json()}).then(function(j){'
            . 'if(j&&j.success){location.href="/xj-album/"}else{alert("删除失败："+((j&&j.data)||"未知错误"))}});return}'
            . '});'
            . '})();</script>';
    }

    return $out;
});

/** 设为相册封面 */
add_action('wp_ajax_xj_album_cover', function () {
    check_ajax_referer('xj_album', 'nonce');
    if (!current_user_can('upload_files')) {
        wp_send_json_error('权限不足', 403);
    }
    $term = (int) ($_POST['term'] ?? 0);
    $att = (int) ($_POST['att'] ?? 0);
    if (!$term || !$att) {
        wp_send_json_error('参数错误', 400);
    }
    update_term_meta($term, 'xj_cover', $att);
    wp_send_json_success(['cover' => $att]);
});

/** 删除相册；with_photos=1 时连相册里的照片一起删除 */
add_action('wp_ajax_xj_album_delete', function () {
    check_ajax_referer('xj_album', 'nonce');
    if (!current_user_can('upload_files')) {
        wp_send_json_error('权限不足', 403);
    }
    $term = (int) ($_POST['term'] ?? 0);
    $with_photos = !empty($_POST['with_photos']) && $_POST['with_photos'] !== '0';
    if (!$term) {
        wp_send_json_error('参数错误', 400);
    }
    $t = get_term($term, 'xj_album');
    if (!$t || is_wp_error($t)) {
        wp_send_json_error('相册不存在', 404);
    }
    if ($with_photos) {
        $ids = get_objects_in_term($term, 'xj_album');
        foreach ((array) $ids as $id) {
            wp_delete_attachment((int) $id, true);
        }
    }
    $done = wp_delete_term($term, 'xj_album');
    if (is_wp_error($done) || !$done) {
        wp_send_json_error('删除失败', 500);
    }
    wp_send_json_success(['deleted' => $term, 'with_photos' => $with_photos]);
});

/**
 * ---------- 一键建页：相册 / 友链 / 百宝箱 / 留言板 ----------
 */
add_action('init', function () {
    if (get_option('xj_pages_v1')) {
        return;
    }
    $defs = [
        'xj-album' => ['相册', '[xj_album]', true],
        'xj-links' => ['友链', '<p>这里放朋友的博客和常逛的站点。</p><ul><li><a href="https://poetize.cn" target="_blank" rel="nofollow">POETIZE</a> · 简洁的个人博客</li></ul><p>想加友链的话，直接在后台编辑本页即可。</p>', false],
        'xj-tools' => ['百宝箱', '<p>常用工具集合，后台可直接编辑这个页面。</p><ul><li><a href="https://www.remove.bg" target="_blank" rel="nofollow">remove.bg</a> · 在线抠图</li><li><a href="https://tinypng.com" target="_blank" rel="nofollow">TinyPNG</a> · 图片压缩</li></ul>', false],
        'xj-board' => ['留言板', '<p>想说的话都可以写在这里。</p>', true],
    ];
    $ids = [];
    foreach ($defs as $slug => $d) {
        $existing = get_page_by_path($slug);
        if ($existing) {
            $ids[$slug] = $existing->ID;
            continue;
        }
        $id = wp_insert_post([
            'post_name'      => $slug,
            'post_title'     => $d[0],
            'post_content'   => $d[1],
            'post_status'    => 'publish',
            'post_type'      => 'page',
            'comment_status' => $d[2] ? 'open' : 'closed',
        ]);
        if ($id && !is_wp_error($id)) {
            $ids[$slug] = $id;
        }
    }
    update_option('xj_pages_v1', $ids ?: 1);
});

/**
 * ---------- 菜单里挂上这几页 ----------
 */
add_filter('wp_nav_menu_items', function ($items, $args) {
    $ids = get_option('xj_pages_v1');
    if (!is_array($ids) || empty($ids)) {
        return $items;
    }
    $add = '';
    foreach (['xj-album' => '相册', 'xj-links' => '友链', 'xj-tools' => '百宝箱', 'xj-board' => '留言板'] as $slug => $label) {
        if (empty($ids[$slug])) {
            continue;
        }
        $add .= '<li class="menu-item"><a href="' . esc_url(get_permalink($ids[$slug])) . '">' . $label . '</a></li>';
    }
    return $items . $add;
}, 10, 2);

/**
 * ---------- 文章目录 ----------
 */
add_filter('the_content', function ($content) {
    if (!is_singular('post') || is_admin() || strpos($content, '<h2') === false) {
        return $content;
    }
    preg_match_all('~<h([23])([^>]*)>(.*?)</h\1>~is', $content, $m, PREG_SET_ORDER);
    if (count($m) < 3) {
        return $content;
    }
    $items = [];
    foreach ($m as $i => $h) {
        $text = trim(wp_strip_all_tags($h[3]));
        if ($text === '') {
            continue;
        }
        $id = 'xj-h-' . ($i + 1);
        $items[] = [$h[1], $text, $id];
        $content = str_replace($h[0], '<h' . $h[1] . ' id="' . $id . '"' . $h[2] . '>' . $h[3] . '</h' . $h[1] . '>', $content);
    }
    if (count($items) < 3) {
        return $content;
    }
    $toc = '<nav class="xj-toc"><div class="xj-toc-h">目录</div><ol>';
    foreach ($items as $it) {
        $toc .= '<li class="xj-toc-l' . ($it[0] === '3' ? '2' : '1') . '"><a href="#' . $it[2] . '">' . esc_html($it[1]) . '</a></li>';
    }
    $toc .= '</ol></nav>';
    return $toc . $content;
}, 20);
/**
 * ---------- 修一轮：页脚、归档日历、评论删除、封面稳定 ----------
 */
add_action('wp_head', function () {
    echo '<style id="xj-fixes">'
        // ④ 页脚那张"弹窗"卡片：直接不要
        . '#colophon,.site-footer{display:none!important}'
        // ⑥ 归档页 12 个月份圆点溢出卡片：改成 6 列自适应，圆点按容器缩放
        . '.timeline-year-calendar{grid-template-columns:repeat(6,1fr)!important;'
        . 'grid-template-rows:auto!important;gap:8px!important;width:100%!important;'
        . 'box-sizing:border-box!important}'
        . '.timeline-year-calendar-month{width:100%!important;height:auto!important;'
        . 'aspect-ratio:1/1;max-width:34px;max-height:34px;margin:0 auto!important;'
        . 'font-size:13px!important;line-height:1!important}'
        // ① 文章封面：预留几何 + 不要淡入位移，避免打开文章时跳一下
        . '.pattern-center{background:#101318!important}'
        . '.pattern-attachment.bg{transition:none!important;animation:none!important}'
        . '.pattern-attachment{background-color:#14171c!important;background-size:cover!important}'
        . '</style>';
}, 6);

/**
 * ⑤ 评论删除：给有审核权限的人在每条评论右侧加一个删除按钮
 */
add_action('wp_footer', function () {
    if (!is_singular()) {
        return;
    }
    $can = current_user_can('moderate_comments');
    echo '<script>(function(){'
        . 'var CAN=' . ($can ? 'true' : 'false') . ';'
        . 'if(!CAN)return;'
        . 'function nonce(){return fetch("/wp-admin/admin-ajax.php?action=rest-nonce",{credentials:"same-origin"})'
        . '.then(function(r){return r.text()}).then(function(t){return t.trim()})}'
        . 'function del(id,el){'
        . 'if(!confirm("删除这条评论？"))return;'
        . 'nonce().then(function(n){return fetch("/wp-json/wp/v2/comments/"+id+"?force=true",'
        . '{method:"DELETE",credentials:"same-origin",headers:{"X-WP-Nonce":n}})}).then(function(r){'
        . 'if(r.ok){el.closest(".comment")?.remove()}else{r.text().then(function(t){alert("删除失败："+t.slice(0,120))})}'
        . '}).catch(function(e){alert("删除失败："+e)})'
        . '}'
        . 'document.addEventListener("click",function(e){'
        . 'var b=e.target.closest&&e.target.closest(".xj-del-comment");'
        . 'if(!b)return;e.preventDefault();del(b.getAttribute("data-id"),b);'
        . '});'
        . 'function paint(){'
        . 'document.querySelectorAll(".comment").forEach(function(c){'
        . 'if(c.querySelector(".xj-del-comment"))return;'
        . 'var id=c.getAttribute("id");if(!id)return;'
        . 'var n=id.replace(/[^0-9]/g,"");if(!n)return;'
        . 'var a=document.createElement("a");a.className="xj-del-comment";'
        . 'a.setAttribute("data-id",n);a.textContent="删除";a.href="javascript:void(0)";'
        . 'var host=c.querySelector(".comment-content")||c.querySelector(".comment-meta")||c;'
        . 'a.style.cssText="display:block;text-align:right;margin-top:6px;color:#e57373;font-size:12px;text-decoration:none";'
        . 'host.appendChild(a);});'
        . '}'
        . 'paint();document.addEventListener("pjax:complete",paint);'
        . 'setTimeout(paint,1200);'
        . '})();</script>';
}, 98);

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

