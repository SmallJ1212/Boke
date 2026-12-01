# Headless-Edge page audit: load one URL at a given viewport, dump layout metrics
# and a screenshot. Read-only: renders the public site, writes only local files.
# Dot-source with Invoke-Expression (execution policy blocks .ps1 invocation),
# then call Invoke-PageAudit. Uses a throwaway user-data-dir so the user's own
# browser profile is never touched.
function Invoke-PageAudit {
    param(
        [Parameter(Mandatory)][string]$Url,
        [int]$Width = 390,
        [int]$Height = 844,
        [double]$Dpr = 3,
        [string]$OutPng,
        [string]$Mobile = 'yes',
        [int]$WaitMs = 4500,
        [string]$ScrollTo = ''
    )

    $ErrorActionPreference = 'Stop'
    # Execution policy forbids dot-sourcing .ps1 files, so parse the helper inline.
    Invoke-Expression (Get-Content (Join-Path (Split-Path $env:BLOG_TOOLS -Parent) 'tools\cdp.ps1') -Raw)

    $edge = 'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe'
    $profile = Join-Path $env:TEMP ('dsh-edge-audit-' + [guid]::NewGuid().ToString('N').Substring(0, 8))
    $port = 9400 + (Get-Random -Maximum 200)

    $edgeArgs = @(
        '--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
        '--disable-extensions', '--hide-scrollbars', '--mute-audio',
        "--remote-debugging-port=$port", "--user-data-dir=$profile",
        '--window-size=' + $Width + ',' + $Height, 'about:blank'
    )
    $proc = Start-Process -FilePath $edge -ArgumentList $edgeArgs -PassThru

    try {
        $target = $null
        for ($i = 0; $i -lt 40; $i++) {
            Start-Sleep -Milliseconds 400
            try {
                $list = Invoke-RestMethod -Uri "http://127.0.0.1:$port/json/list" -TimeoutSec 3
                $target = $list | Where-Object { $_.type -eq 'page' } | Select-Object -First 1
                if ($target) { break }
            } catch {}
        }
        if (-not $target) { throw 'headless edge never exposed a page target' }
        $ws = $target.webSocketDebuggerUrl

        $ua = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36'
        if ($Mobile -ne 'yes') { $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36' }
        Invoke-Cdp -WsUrl $ws -Method 'Emulation.setDeviceMetricsOverride' -Params @{
            width = $Width; height = $Height; deviceScaleFactor = $Dpr; mobile = ($Mobile -eq 'yes')
            screenWidth = $Width; screenHeight = $Height
        } | Out-Null
        Invoke-Cdp -WsUrl $ws -Method 'Emulation.setUserAgentOverride' -Params @{ userAgent = $ua } | Out-Null
        Invoke-Cdp -WsUrl $ws -Method 'Emulation.setTouchEmulationEnabled' -Params @{ enabled = ($Mobile -eq 'yes'); maxTouchPoints = 5 } | Out-Null
        Invoke-Cdp -WsUrl $ws -Method 'Page.enable' -Params @{} | Out-Null
        Invoke-Cdp -WsUrl $ws -Method 'Page.navigate' -Params @{ url = $Url } | Out-Null
        Start-Sleep -Milliseconds $WaitMs

        if ($ScrollTo) {
            Invoke-CdpEval -WsUrl $ws -Expression "(()=>{const el=document.querySelector('$ScrollTo');if(el)el.scrollIntoView();return 1})()" | Out-Null
            Start-Sleep -Milliseconds 1500
        }

        $metricsJs = @'
(() => {
  const de = document.documentElement, vw = de.clientWidth;
  const over = [];
  document.querySelectorAll('body *').forEach(el => {
    const r = el.getBoundingClientRect();
    if (r.width > vw + 2 && r.height > 0) {
      const cs = getComputedStyle(el);
      if (cs.overflowX === 'auto' || cs.overflowX === 'scroll') return;
      over.push({ tag: el.tagName.toLowerCase(), cls: (el.className || '').toString().slice(0, 60),
                  w: Math.round(r.width), left: Math.round(r.left) });
    }
  });
  const small = [];
  document.querySelectorAll('a,button,input[type=submit],[role=button]').forEach(el => {
    const r = el.getBoundingClientRect();
    if (r.width === 0 || r.height === 0) return;
    if (r.width < 40 || r.height < 40) small.push({ tag: el.tagName.toLowerCase(),
      cls: (el.className||'').toString().slice(0,40), w: Math.round(r.width), h: Math.round(r.height) });
  });
  const imgs = [...document.images].map(i => ({ w: Math.round(i.getBoundingClientRect().width),
    nw: i.naturalWidth, ok: i.complete && i.naturalWidth > 0 }));
  const res = performance.getEntriesByType('resource');
  return {
    url: location.href, title: document.title, viewport: vw, dpr: devicePixelRatio,
    bodyClass: document.body.className,
    timing: { dcl: Math.round(performance.timing.domContentLoadedEventEnd - performance.timing.navigationStart),
              load: Math.round(performance.timing.loadEventEnd - performance.timing.navigationStart) },
    inputs: [...document.querySelectorAll('input,textarea')].filter(i => i.offsetParent !== null)
      .map(i => ({ type: i.type, fs: getComputedStyle(i).fontSize, h: Math.round(i.getBoundingClientRect().height) })),
    scrollWidth: de.scrollWidth, bodyScrollWidth: document.body.scrollWidth,
    horizontalOverflow: de.scrollWidth > vw + 1,
    overflowElements: over.slice(0, 8), overflowCount: over.length,
    bodyFontSize: getComputedStyle(document.body).fontSize,
    smallTapTargets: small.slice(0, 12), smallTapCount: small.length,
    images: { total: imgs.length, broken: imgs.filter(i => !i.ok).length,
              widerThanViewport: imgs.filter(i => i.w > vw + 1).length },
    resources: { count: res.length, bytes: Math.round(res.reduce((a, r) => a + (r.transferSize || 0), 0) / 1024),
                 css: res.filter(r => r.initiatorType === 'css' || /\.css/.test(r.name)).length,
                 js: res.filter(r => /\.js/.test(r.name)).length },
    domNodes: document.querySelectorAll('*').length
  };
})()
'@
        $m = Invoke-CdpEval -WsUrl $ws -Expression $metricsJs
        if ($OutPng) {
            New-Item -ItemType Directory -Force -Path (Split-Path $OutPng) | Out-Null
            Save-CdpScreenshot -WsUrl $ws -Path $OutPng | Out-Null
        }
        return $m
    } finally {
        try { Stop-Process -Id $proc.Id -Force -ErrorAction SilentlyContinue } catch {}
        Start-Sleep -Milliseconds 300
        try { Remove-Item $profile -Recurse -Force -ErrorAction SilentlyContinue } catch {}
    }
}
