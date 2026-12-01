# Audit pages through the already-running Edge (CDP on 127.0.0.1:9222).
# One persistent CDP session per case: Emulation overrides are session-scoped,
# so the naive one-connection-per-command helper silently loses device metrics.
# Opens its own tab, measures, screenshots, closes the tab.
# ASCII-only: Windows PowerShell 5.1 reads .ps1 as ANSI unless it has a BOM.

function New-CdpSession {
    param([Parameter(Mandatory)][string]$WsUrl)
    $ws = [System.Net.WebSockets.ClientWebSocket]::new()
    $ws.Options.KeepAliveInterval = [TimeSpan]::FromSeconds(15)
    # VoidTaskResult is emitted to the pipeline here; swallow it or the function returns an array.
    $ws.ConnectAsync([Uri]$WsUrl, [System.Threading.CancellationToken]::None).GetAwaiter().GetResult() | Out-Null
    return @{ ws = $ws; id = 0; buf = (New-Object byte[] 4MB) }
}

function Invoke-CdpSession {
    param(
        [Parameter(Mandatory)]$Session,
        [Parameter(Mandatory)][string]$Method,
        [hashtable]$Params = @{}
    )
    $Session.id++
    $id = $Session.id
    $payload = @{ id = $id; method = $Method; params = $Params } | ConvertTo-Json -Depth 30 -Compress
    $bytes = [Text.Encoding]::UTF8.GetBytes($payload)
    $Session.ws.SendAsync([ArraySegment[byte]]::new($bytes),
        [System.Net.WebSockets.WebSocketMessageType]::Text, $true, [System.Threading.CancellationToken]::None).GetAwaiter().GetResult() | Out-Null
    while ($true) {
        $sb = [Text.StringBuilder]::new()
        do {
            $r = $Session.ws.ReceiveAsync([ArraySegment[byte]]::new($Session.buf), [System.Threading.CancellationToken]::None).GetAwaiter().GetResult()
            if ($r.MessageType -eq [System.Net.WebSockets.WebSocketMessageType]::Close) { throw 'CDP socket closed' }
            [void]$sb.Append([Text.Encoding]::UTF8.GetString($Session.buf, 0, $r.Count))
        } while (-not $r.EndOfMessage)
        $obj = $sb.ToString() | ConvertFrom-Json
        if ($obj.id -eq $id) { return $obj }
        # 其它消息是事件（console / log / 异常），留下来给排障用
        if ($obj.method) { $Session.events += $obj }
    }
}

function Close-CdpSession {
    param($Session)
    try { $Session.ws.Dispose() } catch {}
}

function Invoke-CdpAudit {
    param(
        [Parameter(Mandatory)][string]$Url,
        [int]$Width = 390,
        [int]$Height = 844,
        [double]$Dpr = 3,
        [string]$Mobile = 'yes',
        [string]$OutPng,
        [int]$WaitMs = 5000,
        [int]$Port = 9222
    )
    $ErrorActionPreference = 'Stop'
    $target = Invoke-RestMethod -Uri "http://127.0.0.1:$Port/json/new?about:blank" -Method Put -TimeoutSec 10
    $s = New-CdpSession -WsUrl $target.webSocketDebuggerUrl
    try {
        $ua = 'Mozilla/5.0 (Linux; Android 13; PEQM00) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Mobile Safari/537.36'
        if ($Mobile -ne 'yes') { $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36 Edg/158.0.0.0' }
        Invoke-CdpSession $s 'Emulation.setDeviceMetricsOverride' @{
            width = $Width; height = $Height; deviceScaleFactor = $Dpr; mobile = ($Mobile -eq 'yes')
            screenWidth = $Width; screenHeight = $Height
        } | Out-Null
        Invoke-CdpSession $s 'Emulation.setUserAgentOverride' @{ userAgent = $ua } | Out-Null
        Invoke-CdpSession $s 'Emulation.setTouchEmulationEnabled' @{ enabled = ($Mobile -eq 'yes'); maxTouchPoints = 5 } | Out-Null
        Invoke-CdpSession $s 'Page.enable' @{} | Out-Null
        Invoke-CdpSession $s 'Page.navigate' @{ url = $Url } | Out-Null
        Start-Sleep -Milliseconds $WaitMs

        $js = @'
(() => {
  const de = document.documentElement, vw = de.clientWidth;
  const over = [];
  document.querySelectorAll('body *').forEach(el => {
    const r = el.getBoundingClientRect();
    if (r.width > vw + 2 && r.height > 0) {
      const cs = getComputedStyle(el);
      if (cs.overflowX === 'auto' || cs.overflowX === 'scroll') return;
      over.push({ tag: el.tagName.toLowerCase(), cls: (el.className||'').toString().slice(0,50), w: Math.round(r.width) });
    }
  });
  const small = [];
  document.querySelectorAll('a,button,input[type=submit],[role=button]').forEach(el => {
    const r = el.getBoundingClientRect();
    if (!r.width || !r.height) return;
    if (r.width < 40 || r.height < 40) small.push({ tag: el.tagName.toLowerCase(), cls: (el.className||'').toString().slice(0,36), w: Math.round(r.width), h: Math.round(r.height) });
  });
  const imgs = [...document.images];
  const res = performance.getEntriesByType('resource');
  return {
    url: location.href, title: document.title, viewport: vw, dpr: devicePixelRatio,
    bodyClass: document.body.className.trim(),
    scrollWidth: de.scrollWidth, horizontalOverflow: de.scrollWidth > vw + 1,
    overflowElements: over.slice(0, 6), overflowCount: over.length,
    bodyFontSize: getComputedStyle(document.body).fontSize,
    smallTapCount: small.length, smallTapTargets: small.slice(0, 10),
    images: { total: imgs.length, broken: imgs.filter(i => !i.complete || i.naturalWidth === 0).length,
              wider: imgs.filter(i => i.getBoundingClientRect().width > vw + 1).length },
    resources: { count: res.length, kb: Math.round(res.reduce((a, r) => a + (r.transferSize||0), 0)/1024),
                 css: res.filter(r => /\.css/.test(r.name)).length, js: res.filter(r => /\.js/.test(r.name)).length },
    nodes: document.querySelectorAll('*').length,
    timing: { dcl: Math.round(performance.timing.domContentLoadedEventEnd - performance.timing.navigationStart),
              load: Math.round(performance.timing.loadEventEnd - performance.timing.navigationStart) },
    inputs: [...document.querySelectorAll('input,textarea')].filter(i => i.offsetParent !== null)
      .map(i => ({ type: i.type, fs: getComputedStyle(i).fontSize, h: Math.round(i.getBoundingClientRect().height) })),
    headings: [...document.querySelectorAll('h1,h2')].slice(0,4).map(h => ({ t: h.tagName, fs: getComputedStyle(h).fontSize }))
  };
})()
'@
        $res = Invoke-CdpSession $s 'Runtime.evaluate' @{ expression = $js; returnByValue = $true }
        $m = $res.result.result.value
        if ($OutPng) {
            New-Item -ItemType Directory -Force -Path (Split-Path $OutPng) | Out-Null
            $shot = Invoke-CdpSession $s 'Page.captureScreenshot' @{ format = 'png' }
            [IO.File]::WriteAllBytes($OutPng, [Convert]::FromBase64String($shot.result.data))
        }
        return $m
    } finally {
        Close-CdpSession $s
        try { Invoke-RestMethod -Uri "http://127.0.0.1:$Port/json/close/$($target.id)" -TimeoutSec 5 | Out-Null } catch {}
    }
}
