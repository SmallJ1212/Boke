import io, re

P = r'D:\博客搭建\site\mobile-shell.php'
s = io.open(P, encoding='utf-8').read()

# ---------- 1) 骨架屏：去掉无限动画，避免图片"一直跳" ----------
old_skel_start = s.find("        . '.lazyload{background:linear-gradient")
old_skel_end = s.find("        . '.xj-album-grid{")
if old_skel_start > 0 and old_skel_end > old_skel_start:
    new_skel = """        . '.lazyload{background-color:#181b20;border-radius:8px}'
        . '.lazyloaded{background-color:transparent!important}'
        . '.entry-content .lazyload{min-height:160px}'
"""
    s = s[:old_skel_start] + new_skel + s[old_skel_end:]
    print('skeleton: replaced')
else:
    print('skeleton: MISS', old_skel_start, old_skel_end)

# ---------- 2) 新建相册：用内联输入框替代 prompt ----------
old_btn = """        $out .= '<button type="button" class="xj-chip xj-album-new">＋ 新建相册</button>';"""
new_btn = """        $out .= '<button type="button" class="xj-chip xj-album-new">＋ 新建相册</button>';
        $out .= '<span class="xj-album-form" hidden>'
            . '<input type="text" class="xj-album-name" placeholder="相册名称" />'
            . '<button type="button" class="xj-chip xj-album-ok">确定</button>'
            . '<button type="button" class="xj-chip xj-album-cancel">取消</button>'
            . '</span>';"""
if old_btn in s:
    s = s.replace(old_btn, new_btn, 1)
    print('inline form: OK')
else:
    print('inline form: MISS')

old_js = """            . 'if(e.target.closest(".xj-album-new")){'
            . 'var name=prompt("新相册名称");if(!name)return;'
            . 'api("POST","/wp-json/wp/v2/xj_album",{name:name}).then(function(r){'
            . 'if(r.ok){location.reload()}else{r.text().then(function(t){alert("创建失败："+t.slice(0,100))})}})}'"""
new_js = """            . 'if(e.target.closest(".xj-album-new")){'
            . 'var f=root.querySelector(".xj-album-form");if(f){f.hidden=false;f.querySelector("input").focus()}return}'
            . 'if(e.target.closest(".xj-album-cancel")){'
            . 'var f2=root.querySelector(".xj-album-form");if(f2)f2.hidden=true;return}'
            . 'if(e.target.closest(".xj-album-ok")){'
            . 'var inp=root.querySelector(".xj-album-name");var name=inp?inp.value.trim():"";'
            . 'if(!name){alert("先填个名字");return}'
            . 'api("POST","/wp-json/wp/v2/xj_album",{name:name}).then(function(r){'
            . 'if(r.ok){location.reload()}else{r.text().then(function(t){alert("创建失败："+t.slice(0,100))})}})}'"""
if old_js in s:
    s = s.replace(old_js, new_js, 1)
    print('inline js: OK')
else:
    print('inline js: MISS')

# 表单样式
anchor = "        . '.xj-album-empty{opacity:.6;font-size:14px;margin:20px 0}'"
css = """        . '.xj-album-form{display:inline-flex;align-items:center;gap:6px}'
        . '.xj-album-form input{width:110px;height:30px;border-radius:15px;border:1px solid rgba(255,255,255,.12);'
        . 'background:#12151a;color:#e6e9ee;padding:0 10px;font-size:13px;outline:none}'
        . '.xj-album-empty{opacity:.6;font-size:14px;margin:20px 0}'"""
if anchor in s:
    s = s.replace(anchor, css, 1)
    print('form css: OK')
else:
    print('form css: MISS')

io.open(P, 'w', encoding='utf-8', newline='\n').write(s)

depth = 0
for line in s.split('\n'):
    t = re.sub(r"'(?:[^'\\]|\\.)*'", "''", line)
    t = re.sub(r'"(?:[^"\\]|\\.)*"', '""', t)
    depth += t.count('{') - t.count('}')
print('braces:', depth)
