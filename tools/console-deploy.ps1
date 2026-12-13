# 通过阿里云轻量控制台「命令助手」部署文件。
# 单条命令内容有长度上限（CmdContentExceedLimit），所以负载按块发送：echo 追加 → 最后组装。
# 结果读回：命令把结果写到站点根目录 deploy.log，再用 HTTP 取。

# 依赖的 CDP 辅助函数必须在脚本作用域加载，函数内部定义不会全局可见
Invoke-Expression (Get-Content (Join-Path $env:BLOG_TOOLS 'cdp.ps1') -Raw)
Invoke-Expression (Get-Content (Join-Path $env:BLOG_TOOLS 'audit-cdp.ps1') -Raw)

function Get-ConsoleSession {
    $t = (Invoke-RestMethod 'http://127.0.0.1:9222/json/list' -TimeoutSec 5) |
        Where-Object { $_.type -eq 'page' -and $_.url -like '*swasnext*' } | Select-Object -First 1
    if (-not $t) { throw 'console tab not found' }
    $s = New-CdpSession -WsUrl $t.webSocketDebuggerUrl
    Invoke-CdpSession $s 'Page.bringToFront' @{} | Out-Null
    return $s
}

function Eval-Js($session, [string]$js) {
    return (Invoke-CdpSession $session 'Runtime.evaluate' @{ expression = $js; returnByValue = $true }).result.result.value
}

function Ensure-CommandPage($session) {
    $href = Eval-Js $session 'location.href'
    if ($href -notlike '*command/cn-shanghai/private*') {
        Invoke-CdpSession $session 'Page.navigate' @{ url = 'https://swasnext.console.aliyun.com/command/cn-shanghai/private' } | Out-Null
        Start-Sleep -Seconds 10
    }
}

function Click-TextNode($session, [string]$text) {
    $js = '(()=>{const w=document.createTreeWalker(document.body,NodeFilter.SHOW_TEXT);let n;' +
          'while(n=w.nextNode()){if(n.textContent.trim()===''' + $text + '''){let e=n.parentElement;' +
          'for(let i=0;i<4&&e;i++){const cs=getComputedStyle(e);' +
          'if(cs.cursor===''pointer''||e.tagName===''BUTTON''||e.getAttribute(''role'')===''button''){e.click();return ''ok'';}e=e.parentElement;}' +
          'n.parentElement.click();return ''ok-parent'';}}return ''miss'';})()'
    return Eval-Js $session $js
}

function New-ConsoleCommand($session, [string]$name, [string]$body) {
    Ensure-CommandPage $session
    $r = Click-TextNode $session '新建命令'
    if ($r -notlike 'ok*') { throw "open drawer failed: $r" }
    Start-Sleep -Seconds 3

    $js = '(()=>{const i=[...document.querySelectorAll(''input'')].find(x=>x.name===''Name'');if(!i)return ''no-name'';' +
          'const set=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,''value'').set;' +
          'set.call(i,''' + $name + ''');i.dispatchEvent(new Event(''input'',{bubbles:true}));return ''ok'';})()'
    if ((Eval-Js $session $js) -ne 'ok') { throw 'name field missing' }

    $box = Eval-Js $session '(()=>{const e=document.querySelector(".monaco-editor");if(!e)return null;const r=e.getBoundingClientRect();return JSON.stringify({x:Math.round(r.left+200),y:Math.round(r.top+70)})})()'
    if (-not $box) { throw 'monaco missing' }
    $b = $box | ConvertFrom-Json
    Invoke-CdpSession $session 'Input.dispatchMouseEvent' @{ type = 'mousePressed'; x = $b.x; y = $b.y; button = 'left'; clickCount = 1 } | Out-Null
    Invoke-CdpSession $session 'Input.dispatchMouseEvent' @{ type = 'mouseReleased'; x = $b.x; y = $b.y; button = 'left'; clickCount = 1 } | Out-Null
    Start-Sleep -Milliseconds 500
    Invoke-CdpSession $session 'Input.dispatchKeyEvent' @{ type = 'keyDown'; modifiers = 2; windowsVirtualKeyCode = 65; key = 'a'; code = 'KeyA' } | Out-Null
    Invoke-CdpSession $session 'Input.dispatchKeyEvent' @{ type = 'keyUp'; modifiers = 2; windowsVirtualKeyCode = 65; key = 'a'; code = 'KeyA' } | Out-Null
    Start-Sleep -Milliseconds 300
    Invoke-CdpSession $session 'Input.insertText' @{ text = $body } | Out-Null
    Start-Sleep -Seconds 1

    $js = '(()=>{const bs=[...document.querySelectorAll(''button'')].filter(b=>b.offsetParent!==null&&b.textContent.trim()===''新建命令'');' +
          'if(!bs.length)return ''none'';bs.sort((a,b)=>b.getBoundingClientRect().top-a.getBoundingClientRect().top);bs[0].click();return ''ok'';})()'
    $r2 = Eval-Js $session $js
    if ($r2 -ne 'ok') { throw "save click failed: $r2" }
    Start-Sleep -Seconds 5

    $err = Eval-Js $session '(()=>{const t=document.body.innerText;const m=t.match(/错误提示[\s\S]{0,120}/);return m?m[0].replace(/\s+/g," "):""})()'
    if ($err) { return @{ ok = $false; error = $err } }
    return @{ ok = $true; error = '' }
}

function Invoke-ConsoleCommand($session, [string]$name) {
    Ensure-CommandPage $session
    Start-Sleep -Seconds 2
    $js = '(()=>{const rows=[...document.querySelectorAll(''tr'')].filter(r=>r.innerText.indexOf(''' + $name + ''')>=0);' +
          'if(!rows.length)return ''no-row'';const btn=[...rows[0].querySelectorAll(''button,a,span'')].find(e=>e.textContent.trim()===''执行'');' +
          'if(!btn)return ''no-btn'';btn.click();return ''ok'';})()'
    $r = Eval-Js $session $js
    if ($r -ne 'ok') { throw "exec click failed: $r" }
    Start-Sleep -Seconds 4
    Eval-Js $session '(()=>{const b=[...document.querySelectorAll("input[type=checkbox]")].filter(c=>c.offsetParent!==null);if(b.length)b[b.length-1].click();return "ok"})()' | Out-Null
    Start-Sleep -Seconds 2
    $js = '(()=>{const b=[...document.querySelectorAll(''button'')].filter(x=>x.textContent.trim()===''执行''&&!x.disabled&&x.offsetParent!==null);' +
          'if(!b.length)return ''no-run'';b[b.length-1].click();return ''ok'';})()'
    $r = Eval-Js $session $js
    if ($r -ne 'ok') { throw "run confirm failed: $r" }
    return $true
}

function Send-PluginFile {
    param(
        [Parameter(Mandatory)][string]$LocalFile,
        [Parameter(Mandatory)][string]$RemotePath,
        [int]$Chunk = 6000
    )
    $s = Get-ConsoleSession
    try {
        $py = 'C:\Users\Small J\.dsh\dsh-runtimes\dsh-primary-runtime\dependencies\python\python.exe'
        $b64 = & $py -c "import gzip,base64,sys; d=open(r'$LocalFile','rb').read(); sys.stdout.write(base64.b64encode(gzip.compress(d,9)).decode())"
        $tmp = '/tmp/xj-payload.b64'
        $stamp = (Get-Date -Format 'HHmmss')
        $parts = [math]::Ceiling($b64.Length / $Chunk)
        "payload $($b64.Length) chars, $parts chunks"
        for ($i = 0; $i -lt $parts; $i++) {
            $slice = $b64.Substring($i * $Chunk, [math]::Min($Chunk, $b64.Length - $i * $Chunk))
            $op = if ($i -eq 0) { '>' } else { '>>' }
            $script = "echo '$slice' $op $tmp"
            if ($i -eq $parts - 1) {
                $script = $script +
                    "`nbase64 -d $tmp | gunzip > $RemotePath.new" +
                    "`nphp -l $RemotePath.new || { echo LINT_FAIL > /www/wwwroot/wordpress/deploy.log; exit 1; }" +
                    "`nmv $RemotePath.new $RemotePath" +
                    "`nchown www:www $RemotePath && chmod 644 $RemotePath" +
                    "`nrm -rf /www/wwwroot/wordpress/wp-content/cache/cache-enabler/*" +
                    "`necho DEPLOY_OK > /www/wwwroot/wordpress/deploy.log"
            }
            $nm = "xj$stamp-$i"
            $r = New-ConsoleCommand $s $nm $script
            if (-not $r.ok) { throw "chunk $i rejected: $($r.error)" }
            Invoke-ConsoleCommand $s $nm
            Start-Sleep -Seconds ([math]::Max(4, [math]::Ceiling($slice.Length / 2500)))
            Write-Host "chunk $($i + 1)/$parts sent"
        }
        Start-Sleep -Seconds 3
        try {
            (Invoke-WebRequest "http://106.14.84.210/deploy.log" -UseBasicParsing -TimeoutSec 15).Content.Trim()
        } catch { 'no-log' }
    } finally {
        Close-CdpSession $s
    }
}
