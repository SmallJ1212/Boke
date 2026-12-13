import io, re

P = r'D:\博客搭建\site\mobile-shell.php'
s = io.open(P, encoding='utf-8').read()

NEW = r'''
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

'''

start = s.find("add_shortcode('xj_album'")
marker = s.find("一键建页")
end = s.rfind("/**", 0, marker) if marker > 0 else -1
if start < 0 or end < start:
    print('BOUNDARY MISS', start, end)
    raise SystemExit(1)

s = s[:start] + NEW.lstrip('\n') + s[end:]
io.open(P, 'w', encoding='utf-8', newline='\n').write(s)

depth = 0
for line in s.split('\n'):
    t = re.sub(r"'(?:[^'\\]|\\.)*'", "''", line)
    t = re.sub(r'"(?:[^"\\]|\\.)*"', '""', t)
    depth += t.count('{') - t.count('}')
print('braces:', depth)
print('size:', len(s.encode('utf-8')))
