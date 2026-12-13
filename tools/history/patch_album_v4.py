import io

P = r'D:\博客搭建\site\xj-album.php'
s = io.open(P, encoding='utf-8').read()

# ---- 1) 上传：label + hidden input → button + 隐藏 input + JS 触发 ----
old_btn = """        . ($can_edit ? '<label class="xj-chip xj-album-up">上传照片<input type="file" accept="image/*" multiple hidden></label>' : '')"""
new_btn = """        . ($can_edit ? '<button type="button" class="xj-chip xj-album-up">上传照片</button>'
            . '<input type="file" class="xj-album-file" accept="image/*" multiple style="display:none">' : '')"""
if old_btn in s:
    s = s.replace(old_btn, new_btn, 1)
    print('upload markup: OK')
else:
    print('upload markup: MISS')

old_js = """        . 'var up=root.querySelector(".xj-album-up input");'
        . 'if(up){up.addEventListener("change",function(e){var fs=[].slice.call(e.target.files||[]);if(!fs.length)return;'"""
new_js = """        . 'var upBtn=root.querySelector(".xj-album-up"),upFile=root.querySelector(".xj-album-file");'
        . 'if(upBtn&&upFile){upBtn.addEventListener("click",function(){upFile.click()})}'
        . 'if(upFile){upFile.addEventListener("change",function(e){var fs=[].slice.call(e.target.files||[]);if(!fs.length)return;'"""
if old_js in s:
    s = s.replace(old_js, new_js, 1)
    print('upload js: OK')
else:
    print('upload js: MISS')

# ---- 2) 评论删除：改成服务端直接输出在评论正文里 ----
old_block_start = s.find("/* ---------- 评论区：删除按钮挪进评论框内部 ---------- */")
if old_block_start > 0:
    new_block = """/* ---------- 评论区：删除按钮直接输出在评论正文里 ---------- */
add_filter('comment_text', function ($text, $comment) {
    if (!is_user_logged_in() || !current_user_can('moderate_comments')) {
        return $text;
    }
    $id = isset($comment->comment_ID) ? (int) $comment->comment_ID : 0;
    if (!$id) {
        return $text;
    }
    return $text . '<span class="xj-del-wrap"><a class="xj-del-comment" data-id="' . $id
        . '" href="javascript:void(0)">删除</a></span>';
}, 10, 2);

add_action('wp_head', function () {
    echo '<style id="xj-del-style">'
        . '.xj-del-wrap{display:block;text-align:right;margin-top:6px}'
        . '.xj-del-comment{color:#e57373;font-size:12px;text-decoration:none;opacity:.85}'
        . '</style>';
}, 8);

add_action('wp_footer', function () {
    if (!is_singular() || !current_user_can('moderate_comments')) {
        return;
    }
    echo '<script>(function(){'
        . 'function nonce(){return fetch("/wp-admin/admin-ajax.php?action=rest-nonce",{credentials:"same-origin"})'
        . '.then(function(r){return r.text()}).then(function(t){return t.trim()})}'
        . 'document.addEventListener("click",function(e){'
        . 'var a=e.target.closest&&e.target.closest(".xj-del-comment");if(!a)return;e.preventDefault();'
        . 'var id=a.getAttribute("data-id");if(!id)return;'
        . 'if(!confirm("删除这条评论？"))return;'
        . 'nonce().then(function(n){return fetch("/wp-json/wp/v2/comments/"+id+"?force=true",'
        . '{method:"DELETE",credentials:"same-origin",headers:{"X-WP-Nonce":n}})}).then(function(r){'
        . 'if(r.ok){var li=a.closest("li.comment")||a.closest(".comment");if(li)li.remove();'
        . 'else{a.parentNode.remove()}}else{r.text().then(function(t){alert("删除失败："+t.slice(0,120))})}'
        . '}).catch(function(err){alert("删除失败："+err)});'
        . '});})();</script>';
}, 99);
"""
    s = s[:old_block_start] + new_block
    print('comment block: replaced')
else:
    print('comment block: MISS')

io.open(P, 'w', encoding='utf-8', newline='\n').write(s)
print('size:', len(s.encode('utf-8')))
