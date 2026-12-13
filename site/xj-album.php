<?php
/**
 * Plugin Name: XJ 相册
 * Description: 相册索引（封面卡片）+ 相册详情 + 上传/移出/设封面/删除相册。
 * Version: 3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ---------- 登录用户不吃页面缓存 ---------- */
add_action('init', function () {
    if (is_user_logged_in()) {
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        if (!defined('DONOTCACHEOBJECT')) {
            define('DONOTCACHEOBJECT', true);
        }
    }
}, 1);

add_action('template_redirect', function () {
    if (is_user_logged_in()) {
        nocache_headers();
    }
}, 0);

/* ---------- 分类法 ---------- */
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

/* ---------- 工具 ---------- */
function xja_cover_url($term, $size = 'medium') {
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

function xja_ph() {
    return 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxIiBoZWlnaHQ9IjEiPjwvc3ZnPg==';
}

/* ---------- 样式 ---------- */
add_action('wp_head', function () {
    echo '<style id="xj-album-v3">'
        . '.xj-album-cards{display:grid;grid-template-columns:repeat(2,1fr);gap:12px;margin:14px 0}'
        . '.xj-album-card{display:block;text-decoration:none;border-radius:14px;overflow:hidden;background:#14171c}'
        . '.xj-album-card .cover{aspect-ratio:1/1;background:#181b20;display:flex;align-items:center;justify-content:center;overflow:hidden}'
        . '.xj-album-card .cover img{width:100%!important;height:100%!important;min-height:0!important;object-fit:cover;animation:none!important;border-radius:0!important}'
        . '.xj-album-card .ph{color:#4a5058;font-size:13px}'
        . '.xj-album-card .meta{display:flex;align-items:center;justify-content:space-between;padding:8px 10px;color:#c7ccd3;font-size:13px}'
        . '.xj-album-card .nm{font-weight:500;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}'
        . '.xj-album-card .n{opacity:.55;font-size:12px}'
        . '.xj-album-head{display:flex;align-items:center;gap:10px;margin:6px 0 4px;flex-wrap:wrap}'
        . '.xj-back{color:#3b82f6;text-decoration:none;font-size:14px}'
        . '.xj-album-title{font-size:18px;font-weight:600}'
        . '.xj-album-count{opacity:.55;font-size:12px}'
        . '.xj-album-delalbum{margin-left:auto;color:#ff8a80;background:transparent;border:1px solid rgba(255,138,128,.35)}'
        . '.xj-album-confirm{background:#1a1113;border:1px solid rgba(255,138,128,.28);border-radius:12px;padding:12px 14px;margin:10px 0}'
        . '.xj-album-confirm p{margin:0 0 10px;font-size:14px;color:#f0d4d4}'
        . '.xj-album-confirm .row{display:flex;gap:8px;flex-wrap:wrap}'
        . '.xj-chip.danger{color:#ff8a80;background:#241416}'
        . '.xj-album-setcover{position:absolute;left:4px;bottom:4px;font-size:11px;padding:2px 7px;border-radius:8px;'
        . 'border:0;background:rgba(0,0,0,.6);color:#fff;cursor:pointer}'
        . '.xj-album-item.is-cover{outline:2px solid #3b82f6;outline-offset:1px}'
        . '.xj-album-item{position:relative}'
        . '</style>';
}, 7);

/* ---------- 短代码 ---------- */
add_shortcode('xj_album', function () {
    $terms = get_terms(['taxonomy' => 'xj_album', 'hide_empty' => false]);
    if (is_wp_error($terms)) {
        $terms = [];
    }
    $current = isset($_GET['album']) ? sanitize_title(wp_unslash($_GET['album'])) : '';
    $can_edit = current_user_can('upload_files');
    $nonce = wp_create_nonce('xj_album');
    $cur = $current ? get_term_by('slug', $current, 'xj_album') : null;

    /* ---- 索引 ---- */
    if (!$cur) {
        $out = '<div class="xj-album"><div class="xj-album-tools">';
        if ($can_edit) {
            $out .= '<button type="button" class="xj-chip xj-album-new">＋ 新建相册</button>'
                . '<span class="xj-album-form" hidden>'
                . '<input type="text" class="xj-album-name" placeholder="相册名称" />'
                . '<button type="button" class="xj-chip xj-album-ok">确定</button>'
                . '<button type="button" class="xj-chip xj-album-cancel">取消</button></span>';
        }
        $out .= '</div>';
        if (!$terms) {
            $out .= '<p class="xj-album-empty">还没有相册' . ($can_edit ? '，点「新建相册」开始。' : '。') . '</p>';
        } else {
            $out .= '<div class="xj-album-cards">';
            foreach ($terms as $t) {
                $cover = xja_cover_url($t, 'medium');
                $out .= '<a class="xj-album-card" href="' . esc_url(add_query_arg('album', $t->slug)) . '">'
                    . '<div class="cover">'
                    . ($cover
                        ? '<img class="lazyload" src="' . xja_ph() . '" data-src="' . esc_url($cover) . '" alt="" />'
                        : '<span class="ph">空</span>')
                    . '</div><div class="meta"><span class="nm">' . esc_html($t->name) . '</span>'
                    . '<span class="n">' . (int) $t->count . '</span></div></a>';
            }
            $out .= '</div>';
        }
        if ($can_edit) {
            $out .= '<script>' . xja_js_index() . '</script>';
        }
        return $out . '</div>';
    }

    /* ---- 详情 ---- */
    $term_id = (int) $cur->term_id;
    $atts = get_posts([
        'post_type'      => 'attachment',
        'post_mime_type' => 'image',
        'post_status'    => 'inherit',
        'posts_per_page' => 200,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'tax_query'      => [['taxonomy' => 'xj_album', 'field' => 'term_id', 'terms' => $term_id]],
    ]);
    $cover_id = (int) get_term_meta($term_id, 'xj_cover', true);

    $out = '<div class="xj-album" data-term="' . $term_id . '" data-nonce="' . esc_attr($nonce)
        . '" data-rest="' . esc_attr(wp_create_nonce('wp_rest')) . '">'
        . '<div class="xj-album-head">'
        . '<a class="xj-back" href="' . esc_url(remove_query_arg('album')) . '">← 相册</a>'
        . '<span class="xj-album-title">' . esc_html($cur->name) . '</span>'
        . '<span class="xj-album-count">' . (int) $cur->count . ' 张</span>'
        . ($can_edit ? '<button type="button" class="xj-chip xj-album-delalbum">删除相册</button>' : '')
        . '</div><div class="xj-album-tools">'
        . ($can_edit ? '<button type="button" class="xj-chip xj-album-up">上传照片</button>'
            . '<input type="file" class="xj-album-file" accept="image/*" multiple style="display:none">' : '')
        . '</div>';

    if ($can_edit) {
        $out .= '<div class="xj-album-confirm" hidden><p>删除相册「' . esc_html($cur->name) . '」？</p><div class="row">'
            . '<button type="button" class="xj-chip danger xj-del-only">只删相册（照片保留）</button>'
            . '<button type="button" class="xj-chip danger xj-del-photos">连照片一起删</button>'
            . '<button type="button" class="xj-chip xj-del-cancel">取消</button></div></div>';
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
            $is_cover = ($cover_id === (int) $a->ID);
            $out .= '<figure class="xj-album-item' . ($is_cover ? ' is-cover' : '') . '" data-id="' . $a->ID . '">'
                . '<img class="lazyload" src="' . xja_ph() . '" data-src="' . esc_url($src[0]) . '" '
                . 'data-full="' . esc_url($full ? $full[0] : $src[0]) . '" alt="" />'
                . ($can_edit ? '<button type="button" class="xj-album-del">×</button>'
                    . '<button type="button" class="xj-album-setcover">封面</button>' : '')
                . '</figure>';
        }
        $out .= '</div>';
    }
    if ($can_edit) {
        $out .= '<script>' . xja_js_detail() . '</script>';
    }
    return $out . '</div>';
});

/* ---------- 页面内 JS ---------- */
function xja_js_common() {
    return 'function xjaNonce(cb){fetch("/wp-admin/admin-ajax.php?action=rest-nonce",{credentials:"same-origin"})'
        . '.then(function(r){return r.text()}).then(function(t){cb(t.trim())})}'
        . 'function xjaApi(method,url,body,nonce){var o={method:method,credentials:"same-origin",headers:{"X-WP-Nonce":nonce}};'
        . 'if(body){o.headers["Content-Type"]="application/json";o.body=JSON.stringify(body)}return fetch(url,o)}'
        . 'function xjaForm(action,data,cb){var b=new URLSearchParams();'
        . 'Object.keys(data).forEach(function(k){b.append(k,data[k])});'
        . 'fetch("/wp-admin/admin-ajax.php?action="+action,{method:"POST",credentials:"same-origin",body:b})'
        . '.then(function(r){return r.json()}).then(cb)}'
        . 'function xjaUpload(url,fd,nonce,cb){'
        . 'fetch(url,{method:"POST",credentials:"same-origin",headers:{"X-WP-Nonce":nonce},body:fd})'
        . '.then(function(r){return r.text().then(function(t){cb(r.ok,t)})})'
        . '.catch(function(e){cb(false,String(e))})}';
}

function xja_js_index() {
    return '(function(){var root=document.querySelector(".xj-album");if(!root)return;' . xja_js_common()
        . 'root.addEventListener("click",function(e){'
        . 'if(e.target.closest(".xj-album-new")){var f=root.querySelector(".xj-album-form");'
        . 'if(f){f.hidden=false;f.querySelector("input").focus()}return}'
        . 'if(e.target.closest(".xj-album-cancel")){var f2=root.querySelector(".xj-album-form");if(f2)f2.hidden=true;return}'
        . 'if(e.target.closest(".xj-album-ok")){var inp=root.querySelector(".xj-album-name");'
        . 'var nm=inp?inp.value.trim():"";if(!nm){alert("先填个名字");return}'
        . 'xjaNonce(function(n){xjaApi("POST","/wp-json/wp/v2/xj_album",{name:nm},n).then(function(r){'
        . 'if(r.ok){location.reload()}else{r.json().then(function(j){alert("创建失败："+(j.message||r.status))})}})})}'
        . '})})();';
}

function xja_js_detail() {
    return '(function(){var root=document.querySelector(".xj-album");if(!root)return;'
        . 'var term=root.getAttribute("data-term"),nonce=root.getAttribute("data-nonce"),'
        . 'rnonce=root.getAttribute("data-rest");' . xja_js_common()
        . 'var upBtn=root.querySelector(".xj-album-up"),upFile=root.querySelector(".xj-album-file");'
        . 'if(upBtn&&upFile){upBtn.addEventListener("click",function(){upFile.click()})}'
        . 'if(upFile){upFile.addEventListener("change",function(e){var fs=[].slice.call(e.target.files||[]);if(!fs.length)return;'
        . 'var i=0;(function next(){if(i>=fs.length){location.reload();return}'
        . 'var fd=new FormData();fd.append("file",fs[i++]);'
        . 'xjaUpload("/wp-json/wp/v2/media",fd,rnonce,function(ok,txt){'
        . 'if(!ok){alert("上传失败："+String(txt).slice(0,140));return}'
        . 'var m={};try{m=JSON.parse(txt)}catch(e){}'
        . 'if(!m.id){alert("上传失败：返回异常");return}'
        . 'xjaApi("POST","/wp-json/wp/v2/media/"+m.id,{xj_album:[parseInt(term,10)]},rnonce).then(next).catch(next)'
        . '});})();})}'
        . 'root.addEventListener("click",function(e){var b;'
        . 'if(b=e.target.closest(".xj-album-del")){e.preventDefault();var fig=b.closest(".xj-album-item");'
        . 'var id=fig.getAttribute("data-id");'
        . 'xjaApi("POST","/wp-json/wp/v2/media/"+id,{xj_album:[]},rnonce).then(function(r){if(r.ok)fig.remove()});return}'
        . 'if(b=e.target.closest(".xj-album-setcover")){e.preventDefault();var f2=b.closest(".xj-album-item");'
        . 'var id2=f2.getAttribute("data-id");'
        . 'xjaForm("xj_album_cover",{nonce:nonce,term:term,att:id2},function(){'
        . 'root.querySelectorAll(".xj-album-item").forEach(function(x){x.classList.remove("is-cover")});'
        . 'f2.classList.add("is-cover")});return}'
        . 'if(b=e.target.closest(".xj-album-delalbum")){e.preventDefault();'
        . 'var c=root.querySelector(".xj-album-confirm");if(c)c.hidden=false;return}'
        . 'if(b=e.target.closest(".xj-del-cancel")){e.preventDefault();'
        . 'var c2=root.querySelector(".xj-album-confirm");if(c2)c2.hidden=true;return}'
        . 'if((b=e.target.closest(".xj-del-only"))||(b=e.target.closest(".xj-del-photos"))){e.preventDefault();'
        . 'var wp2=b.classList.contains("xj-del-photos")?"1":"0";'
        . 'xjaForm("xj_album_delete",{nonce:nonce,term:term,with_photos:wp2},function(j){'
        . 'if(j&&j.success){location.href="/xj-album/"}else{alert("删除失败："+((j&&j.data)||"未知"))}});return}'
        . '})})();';
}

/* ---------- AJAX ---------- */
add_action('wp_ajax_xj_comment_delete', function () {
    check_ajax_referer('xj_album', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error('未登录', 401);
    }
    $id = (int) ($_POST['id'] ?? 0);
    $comment = get_comment($id);
    if (!$comment) {
        wp_send_json_error('评论不存在', 404);
    }
    $mine = $comment->user_id && (int) $comment->user_id === get_current_user_id();
    if (!current_user_can('moderate_comments') && !$mine) {
        wp_send_json_error('只能删除自己的评论', 403);
    }
    if (!wp_delete_comment($id, true)) {
        wp_send_json_error('删除失败', 500);
    }
    wp_send_json_success(['deleted' => $id]);
});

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

add_action('wp_ajax_xj_album_delete', function () {
    check_ajax_referer('xj_album', 'nonce');
    if (!current_user_can('upload_files')) {
        wp_send_json_error('权限不足', 403);
    }
    $term = (int) ($_POST['term'] ?? 0);
    $with = isset($_POST['with_photos']) && $_POST['with_photos'] !== '0';
    if (!$term) {
        wp_send_json_error('参数错误', 400);
    }
    if ($with) {
        foreach ((array) get_objects_in_term($term, 'xj_album') as $id) {
            wp_delete_attachment((int) $id, true);
        }
    }
    $ok = wp_delete_term($term, 'xj_album');
    if (is_wp_error($ok) || !$ok) {
        wp_send_json_error('删除失败', 500);
    }
    wp_send_json_success(['deleted' => $term]);
});

/* ---------- 评论区：删除按钮直接输出在评论正文里 ---------- */
add_filter('comment_text', function ($text, $comment) {
    if (!is_user_logged_in()) {
        return $text;
    }
    $id = isset($comment->comment_ID) ? (int) $comment->comment_ID : 0;
    if (!$id) {
        return $text;
    }
    $mine = isset($comment->user_id) && (int) $comment->user_id === get_current_user_id() && $comment->user_id;
    if (!current_user_can('moderate_comments') && !$mine) {
        return $text;
    }
    return $text . '<span class="xj-del-wrap"><a class="xj-del-comment" data-id="' . $id
        . '" data-nonce="' . esc_attr(wp_create_nonce('xj_album')) . '"'
        . ' href="javascript:void(0)">删除</a></span>';
}, 10, 2);

add_action('wp_head', function () {
    echo '<style id="xj-del-style">'
        . '.xj-del-wrap{display:block;text-align:right;margin-top:6px}'
        . '.xj-del-comment{color:#e57373;font-size:12px;text-decoration:none;opacity:.85}'
        . '</style>';
}, 8);

add_action('wp_footer', function () {
    if (!is_singular() || !is_user_logged_in()) {
        return;
    }
    echo '<script>(function(){'
        . 'document.addEventListener("click",function(e){'
        . 'var a=e.target.closest&&e.target.closest(".xj-del-comment");if(!a)return;e.preventDefault();'
        . 'var id=a.getAttribute("data-id");if(!id)return;'
        . 'if(!confirm("删除这条评论？"))return;'
        . 'var cn=a.getAttribute("data-nonce")||"";'
        . 'var b=new URLSearchParams();b.append("action","xj_comment_delete");'
        . 'b.append("nonce",cn);b.append("id",id);'
        . 'fetch("/wp-admin/admin-ajax.php",{method:"POST",credentials:"same-origin",body:b})'
        . '.then(function(r){return r.json()}).then(function(j){'
        . 'if(j&&j.success){var li=a.closest("li.comment")||a.closest(".comment");'
        . 'if(li)li.remove();else a.parentNode.remove()}'
        . 'else{alert("删除失败："+((j&&j.data)||"无权限或已删除"))}'
        . '}).catch(function(err){alert("删除失败："+err)});'
        . '});})();</script>';
}, 99);
