import io

P = r'D:\博客搭建\site\xj-album.php'
s = io.open(P, encoding='utf-8').read()

# 1) 加一个专用于文件上传的请求函数（不设置 Content-Type，交给浏览器生成 boundary）
old_helper = """        . 'function xjaForm(action,data,cb){var b=new URLSearchParams();'
        . 'Object.keys(data).forEach(function(k){b.append(k,data[k])});'
        . 'fetch("/wp-admin/admin-ajax.php?action="+action,{method:"POST",credentials:"same-origin",body:b})'
        . '.then(function(r){return r.json()}).then(cb)}';"""
new_helper = """        . 'function xjaForm(action,data,cb){var b=new URLSearchParams();'
        . 'Object.keys(data).forEach(function(k){b.append(k,data[k])});'
        . 'fetch("/wp-admin/admin-ajax.php?action="+action,{method:"POST",credentials:"same-origin",body:b})'
        . '.then(function(r){return r.json()}).then(cb)}'
        . 'function xjaUpload(url,fd,nonce,cb){'
        . 'fetch(url,{method:"POST",credentials:"same-origin",headers:{"X-WP-Nonce":nonce},body:fd})'
        . '.then(function(r){return r.text().then(function(t){cb(r.ok,t)})})'
        . '.catch(function(e){cb(false,String(e))})}';"""
if old_helper in s:
    s = s.replace(old_helper, new_helper, 1)
    print('helper: OK')
else:
    print('helper: MISS')

# 2) 上传循环改用 xjaUpload，并在失败时提示
old_up = """        . 'var fd=new FormData();fd.append("file",fs[i++]);'
        . 'xjaApi("POST","/wp-json/wp/v2/media",fd,nonce).then(function(r){return r.json()}).then(function(m){'
        . 'if(m&&m.id){return xjaApi("POST","/wp-json/wp/v2/media/"+m.id,{xj_album:[parseInt(term,10)]},nonce)}'
        . '}).then(next).catch(next)})();})}'"""
new_up = """        . 'var fd=new FormData();fd.append("file",fs[i++]);'
        . 'xjaUpload("/wp-json/wp/v2/media",fd,nonce,function(ok,txt){'
        . 'if(!ok){alert("上传失败："+String(txt).slice(0,140));return}'
        . 'var m={};try{m=JSON.parse(txt)}catch(e){}'
        . 'if(!m.id){alert("上传失败：返回异常");return}'
        . 'xjaApi("POST","/wp-json/wp/v2/media/"+m.id,{xj_album:[parseInt(term,10)]},nonce).then(next).catch(next)'
        . '});})();})}'"""
if old_up in s:
    s = s.replace(old_up, new_up, 1)
    print('upload loop: OK')
else:
    print('upload loop: MISS')

io.open(P, 'w', encoding='utf-8', newline='\n').write(s)
print('size:', len(s.encode('utf-8')))
