import io

P = r'D:\博客搭建\site\xj-album.php'
s = io.open(P, encoding='utf-8').read()

# ---------- 1) 详情页：额外输出一个 REST nonce ----------
old = """    $out = '<div class="xj-album" data-term="' . $term_id . '" data-nonce="' . esc_attr($nonce) . '">'"""
new = """    $out = '<div class="xj-album" data-term="' . $term_id . '" data-nonce="' . esc_attr($nonce)
        . '" data-rest="' . esc_attr(wp_create_nonce('wp_rest')) . '">'"""
if old in s:
    s = s.replace(old, new, 1)
    print('rest nonce attr: OK')
else:
    print('rest nonce attr: MISS')

# ---------- 2) 详情页 JS：REST 调用用 data-rest ----------
old_js = """        . 'var term=root.getAttribute("data-term"),nonce=root.getAttribute("data-nonce");' . xja_js_common()"""
new_js = """        . 'var term=root.getAttribute("data-term"),nonce=root.getAttribute("data-nonce"),'
        . 'rnonce=root.getAttribute("data-rest");' . xja_js_common()"""
if old_js in s:
    s = s.replace(old_js, new_js, 1)
    print('js vars: OK')
else:
    print('js vars: MISS')

# 上传与媒体更新走 rest nonce
s = s.replace('xjaUpload("/wp-json/wp/v2/media",fd,nonce,function(ok,txt){',
              'xjaUpload("/wp-json/wp/v2/media",fd,rnonce,function(ok,txt){')
s = s.replace('xjaApi("POST","/wp-json/wp/v2/media/"+m.id,{xj_album:[parseInt(term,10)]},nonce)',
              'xjaApi("POST","/wp-json/wp/v2/media/"+m.id,{xj_album:[parseInt(term,10)]},rnonce)')
s = s.replace('xjaApi("POST","/wp-json/wp/v2/media/"+id,{xj_album:[]},nonce)',
              'xjaApi("POST","/wp-json/wp/v2/media/"+id,{xj_album:[]},rnonce)')

# 索引页新建相册也用 rest nonce
s = s.replace('xjaApi("POST","/wp-json/wp/v2/xj_album",{name:nm},n)',
              'xjaApi("POST","/wp-json/wp/v2/xj_album",{name:nm},n)')

# ---------- 3) 评论：作者能删自己的评论 ----------
old_cap = """    if (!is_user_logged_in() || !current_user_can('moderate_comments')) {
        return $text;
    }
    $id = isset($comment->comment_ID) ? (int) $comment->comment_ID : 0;
    if (!$id) {
        return $text;
    }"""
new_cap = """    if (!is_user_logged_in()) {
        return $text;
    }
    $id = isset($comment->comment_ID) ? (int) $comment->comment_ID : 0;
    if (!$id) {
        return $text;
    }
    $mine = isset($comment->user_id) && (int) $comment->user_id === get_current_user_id() && $comment->user_id;
    if (!current_user_can('moderate_comments') && !$mine) {
        return $text;
    }"""
if old_cap in s:
    s = s.replace(old_cap, new_cap, 1)
    print('comment cap: OK')
else:
    print('comment cap: MISS')

# ---------- 4) 评论删除改走自己的 AJAX（作者也能删自己的） ----------
old_js_block_start = s.find("add_action('wp_footer', function () {\n    if (!is_singular() || !current_user_can('moderate_comments')) {")
if old_js_block_start > 0:
    end_marker = "}, 99);"
    block_end = s.find(end_marker, old_js_block_start)
    new_js_block = """add_action('wp_footer', function () {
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
}, 99);"""
    s = s[:old_js_block_start] + new_js_block + s[block_end + len(end_marker):]
    print('comment js: OK')
else:
    print('comment js: MISS')

# 评论链接带上 nonce
s = s.replace(
    """    return $text . '<span class="xj-del-wrap"><a class="xj-del-comment" data-id="' . $id
        . '" href="javascript:void(0)">删除</a></span>';""",
    """    return $text . '<span class="xj-del-wrap"><a class="xj-del-comment" data-id="' . $id
        . '" data-nonce="' . esc_attr(wp_create_nonce('xj_album')) . '"'
        . ' href="javascript:void(0)">删除</a></span>';""")

# ---------- 5) 新增删评论 AJAX ----------
if 'xj_comment_delete' not in s.split("/* ---------- AJAX ---------- */")[1][:400]:
    anchor = "add_action('wp_ajax_xj_album_cover', function () {"
    add = """add_action('wp_ajax_xj_comment_delete', function () {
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

"""
    if anchor in s:
        s = s.replace(anchor, add + anchor, 1)
        print('ajax: OK')
    else:
        print('ajax: MISS')
else:
    print('ajax: exists')

io.open(P, 'w', encoding='utf-8', newline='\n').write(s)
print('size:', len(s.encode('utf-8')))
