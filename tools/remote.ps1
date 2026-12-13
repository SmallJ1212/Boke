# Run shell commands on the Aliyun lightweight server via the web console,
# then read stdout from the exported JSON (the in-page output panel is a Monaco
# editor that does not lay out under automation).
# Requires $env:BLOG_TOOLS. File is UTF-8 with BOM because it contains Chinese UI literals.
function Invoke-AliyunCommand {
    param(
        [Parameter(Mandatory)][string]$Name,
        [Parameter(Mandatory)][string]$Script,
        [int]$WaitSec = 12
    )
    Invoke-Expression (Get-Content (Join-Path $env:BLOG_TOOLS 'cdp.ps1') -Raw)
    $t = Get-CdpPageTarget | Where-Object { $_.url -like '*swasnext.console.aliyun.com*' } | Select-Object -First 1
    if (-not $t) { throw 'console tab not found' }
    $ws = $t.webSocketDebuggerUrl
    if ($t.url -notlike '*/command/cn-shanghai/private*') {
        Invoke-Cdp -WsUrl $ws -Method 'Page.navigate' -Params @{ url = 'https://swasnext.console.aliyun.com/command/cn-shanghai/private' } | Out-Null
        Start-Sleep -Seconds 6
    }

    function Click-Text([string]$pattern) {
        $js = @"
(() => {
  const nodes = [...document.querySelectorAll('button,a,span,div')]
    .filter(e => e.children.length === 0 && e.offsetParent !== null && e.textContent.trim() === '$pattern');
  if (!nodes.length) return 'miss';
  nodes[0].click();
  return 'ok';
})()
"@
        return Invoke-CdpEval -WsUrl $ws -Expression $js
    }

    # A hidden tab throttles CSS transitions, leaving drawers off-canvas.
    $vis = ''
    for ($i = 0; $i -lt 4; $i++) {
        Invoke-Cdp -WsUrl $ws -Method 'Page.bringToFront' -Params @{} | Out-Null
        Start-Sleep -Milliseconds 800
        $vis = (Invoke-Cdp -WsUrl $ws -Method 'Runtime.evaluate' -Params @{ expression = 'document.visibilityState'; returnByValue = $true }).result.result.value
        if ($vis -eq 'visible') { break }
        # Windows blocks background processes from raising windows; AppActivate still works.
        try {
            $sh = New-Object -ComObject WScript.Shell
            foreach ($proc in (Get-Process msedge -ErrorAction SilentlyContinue | Where-Object { $_.MainWindowHandle -ne 0 })) {
                [void]$sh.AppActivate($proc.Id)
                Start-Sleep -Milliseconds 300
            }
        } catch {}
    }
    if ($vis -ne 'visible') { throw "console tab stayed hidden ($vis)" }

    Click-Text '关闭' | Out-Null
    Start-Sleep -Seconds 1

    $r = Click-Text '新建命令'
    if ($r -ne 'ok') { throw "no new-command button ($r)" }
    Start-Sleep -Seconds 3

    $js = @"
(() => {
  const inp = [...document.querySelectorAll('input')].find(i => i.placeholder && i.placeholder.includes('命令名称'));
  if (!inp) return 'no-name';
  const s = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value').set;
  s.call(inp, '$Name');
  inp.dispatchEvent(new Event('input', {bubbles: true}));
  inp.dispatchEvent(new Event('change', {bubbles: true}));
  return 'ok';
})()
"@
    Invoke-CdpEval -WsUrl $ws -Expression $js | Out-Null

    # Click the Monaco editor for real, then replace its content.
    $js = @'
(() => {
  const ed = document.querySelector('.monaco-editor');
  if (!ed) return null;
  const r = ed.getBoundingClientRect();
  return { x: Math.round(r.left + 220), y: Math.round(r.top + 60) };
})()
'@
    # The drawer animates in; wait until the editor has real layout before clicking it.
    $box = $null
    for ($i = 0; $i -lt 30; $i++) {
        $pollJs = '(() => { const eds = [...document.querySelectorAll(".monaco-editor")]; for (const ed of eds) { const r = ed.getBoundingClientRect(); if (r.width >= 150 && r.left >= 0 && r.left < window.innerWidth - 60 && r.top >= 0 && r.height >= 80) { return { x: Math.round(r.left + Math.min(220, r.width - 60)), y: Math.round(r.top + 60) }; } } return null; })()'
        $box = Invoke-CdpEval -WsUrl $ws -Expression $pollJs
        if ($box) { break }
        Start-Sleep -Milliseconds 500
    }
    if (-not $box) { throw 'monaco editor never laid out' }
    $js = '0'
    Invoke-Cdp -WsUrl $ws -Method 'Input.dispatchMouseEvent' -Params @{ type = 'mousePressed'; x = $box.x; y = $box.y; button = 'left'; clickCount = 1 } | Out-Null
    Invoke-Cdp -WsUrl $ws -Method 'Input.dispatchMouseEvent' -Params @{ type = 'mouseReleased'; x = $box.x; y = $box.y; button = 'left'; clickCount = 1 } | Out-Null
    Start-Sleep -Milliseconds 700
    Invoke-Cdp -WsUrl $ws -Method 'Input.dispatchKeyEvent' -Params @{ type = 'keyDown'; modifiers = 2; windowsVirtualKeyCode = 65; key = 'a'; code = 'KeyA' } | Out-Null
    Invoke-Cdp -WsUrl $ws -Method 'Input.dispatchKeyEvent' -Params @{ type = 'keyUp'; modifiers = 2; windowsVirtualKeyCode = 65; key = 'a'; code = 'KeyA' } | Out-Null
    Start-Sleep -Milliseconds 400
    Invoke-Cdp -WsUrl $ws -Method 'Input.insertText' -Params @{ text = $Script } | Out-Null
    Start-Sleep -Seconds 1

    $js = @'
(() => {
  const b = [...document.querySelectorAll('button')].find(x => x.textContent.trim() === '新建命令' && !x.disabled && x.offsetParent !== null);
  if (!b) return 'no-save';
  b.click();
  return 'ok';
})()
'@
    $r = 'no-save'
    for ($i = 0; $i -lt 12; $i++) {
        $r = Invoke-CdpEval -WsUrl $ws -Expression $js
        if ($r -eq 'ok') { break }
        Start-Sleep -Milliseconds 500
    }
    if ($r -ne 'ok') { throw "cannot save ($r)" }
    Start-Sleep -Seconds 4

    Click-Text '我的命令' | Out-Null
    Start-Sleep -Seconds 3

    # 只点「名称等于本次命令名」那一行的执行，避免误跑列表里更早的命令
    $js = @"
(() => {
  const rows = [...document.querySelectorAll('tr')];
  const row = rows.find(r => r.innerText.indexOf('$Name') >= 0 && r.innerText.indexOf('执行成功') < 0 || r.innerText.indexOf('$Name') >= 0);
  if (!row) return 'no-row';
  const btn = [...row.querySelectorAll('button,a,span')].find(e => e.textContent.trim() === '执行');
  if (!btn) return 'no-btn';
  btn.click();
  return 'ok';
})()
"@
    $r = 'no-row'
    for ($i = 0; $i -lt 10; $i++) {
        $r = Invoke-CdpEval -WsUrl $ws -Expression $js
        if ($r -eq 'ok') { break }
        Start-Sleep -Milliseconds 600
    }
    if ($r -ne 'ok') { throw "cannot click exec ($r)" }
    Start-Sleep -Seconds 4

    $js = @'
(() => {
  const boxes = [...document.querySelectorAll('input[type=checkbox]')].filter(c => c.offsetParent !== null);
  if (boxes.length) boxes[boxes.length - 1].click();
  return 'boxes=' + boxes.length;
})()
'@
    Invoke-CdpEval -WsUrl $ws -Expression $js | Out-Null
    Start-Sleep -Seconds 2
    $js = @'
(() => {
  const b = [...document.querySelectorAll('button')].find(x => x.textContent.trim() === '执行' && !x.disabled && x.offsetParent !== null);
  if (!b) return 'no-run';
  b.click();
  return 'ok';
})()
'@
    $r = Invoke-CdpEval -WsUrl $ws -Expression $js
    if ($r -ne 'ok') { throw "cannot run ($r)" }
    Start-Sleep -Seconds $WaitSec

    # Export the invocation result and read stdout from the downloaded JSON.
    $dl = Join-Path $env:USERPROFILE 'Downloads'
    $before = @(Get-ChildItem $dl -Filter '*.json' -File -ErrorAction SilentlyContinue | Select-Object -ExpandProperty FullName)

    $r = Click-Text '导出'
    if ($r -ne 'ok') { throw "no export link ($r)" }
    Start-Sleep -Seconds 5

    $after = Get-ChildItem $dl -Filter '*.json' -File -ErrorAction SilentlyContinue | Sort-Object LastWriteTime -Descending
    $newFile = $after | Where-Object { $before -notcontains $_.FullName } | Select-Object -First 1
    if (-not $newFile) { throw 'no exported json found' }

    $json = Get-Content $newFile.FullName -Raw -Encoding UTF8 | ConvertFrom-Json
    $inst = $json.InvokeInstances | Select-Object -First 1
    $result = [ordered]@{
        status   = $json.InvocationStatus
        exitCode = $inst.ExitCode
        output   = $inst.Output
        invokeId = $json.InvokeId
        exported = $newFile.FullName
    }
    # The export lands in Downloads; delete it once parsed so nothing accumulates.
    try { Remove-Item $newFile.FullName -Force -ErrorAction SilentlyContinue } catch {}
    $outFile = Join-Path (Split-Path $env:BLOG_TOOLS -Parent) ('shots\cmd-' + $Name + '.txt')
    [IO.File]::WriteAllText($outFile, [string]$inst.Output, [Text.UTF8Encoding]::new($false))
    return [pscustomobject]$result
}
