import io, re

P = r'D:\博客搭建\site\mobile-shell.php'
s = io.open(P, encoding='utf-8').read()

# ---------- 1) 相册卡片 / 头部 / 删除确认 样式 ----------
anchor = "        . '.xj-album-empty{opacity:.6;font-size:14px;margin:20px 0}'"
css = """        . '.xj-album-cards{display:grid;grid-template-columns:repeat(2,1fr);gap:12px;margin:14px 0}'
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
        . '.xj-album-empty{opacity:.6;font-size:14px;margin:20px 0}'"""
if anchor in s:
    s = s.replace(anchor, css, 1)
    print('album css: OK')
else:
    print('album css: MISS')

# ---------- 2) 评论删除按钮放进评论框内部 ----------
old_host = """var host=c.querySelector(".comment-meta")||c.querySelector(".comment-content")||c;"""
new_host = """var host=c.querySelector(".comment-content")||c.querySelector(".comment-meta")||c;"""
if old_host in s:
    s = s.replace(old_host, new_host, 1)
    print('comment host: OK')
else:
    print('comment host: MISS')

old_style = """a.style.cssText="margin-left:10px;color:#e57373;font-size:12px;text-decoration:none";"""
new_style = """a.style.cssText="display:block;text-align:right;margin-top:6px;color:#e57373;font-size:12px;text-decoration:none";"""
if old_style in s:
    s = s.replace(old_style, new_style, 1)
    print('comment style: OK')
else:
    print('comment style: MISS')

io.open(P, 'w', encoding='utf-8', newline='\n').write(s)
depth = 0
for line in s.split('\n'):
    t = re.sub(r"'(?:[^'\\]|\\.)*'", "''", line)
    t = re.sub(r'"(?:[^"\\]|\\.)*"', '""', t)
    depth += t.count('{') - t.count('}')
print('braces:', depth, 'size:', len(s.encode('utf-8')))
