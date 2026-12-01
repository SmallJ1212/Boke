# Batch mobile/desktop audit of the existing blog. Read-only page loads.
# Writes JSON metrics + PNG screenshots under <workspace>\analysis\render\.
# ASCII-only on purpose: Windows PowerShell 5.1 reads .ps1 as ANSI unless BOM.
$ErrorActionPreference = 'Stop'
$workspace = Split-Path $env:BLOG_TOOLS -Parent
Invoke-Expression (Get-Content (Join-Path $env:BLOG_TOOLS 'audit-page.ps1') -Raw)

$root = 'http://106.14.84.210'
$outDir = Join-Path $workspace 'analysis\render'
New-Item -ItemType Directory -Force -Path $outDir | Out-Null

$cases = @(
    @{ id = 'home-mobile';    url = "$root/";             w = 390;  h = 844; mobile = 'yes' },
    @{ id = 'home-narrow';    url = "$root/";             w = 360;  h = 800; mobile = 'yes' },
    @{ id = 'home-desktop';   url = "$root/";             w = 1440; h = 900; mobile = 'no'  },
    @{ id = 'post-mobile';    url = "$root/day-1/";       w = 390;  h = 844; mobile = 'yes' },
    @{ id = 'archive-mobile'; url = "$root/archive/";     w = 390;  h = 844; mobile = 'yes' },
    @{ id = 'login-mobile';   url = "$root/wp-login.php"; w = 390;  h = 844; mobile = 'yes' },
    @{ id = 'search-mobile';  url = "$root/?s=day";       w = 390;  h = 844; mobile = 'yes' }
)

$results = @()
foreach ($c in $cases) {
    $png = Join-Path $outDir ($c.id + '.png')
    try {
        $m = Invoke-PageAudit -Url $c.url -Width $c.w -Height $c.h -OutPng $png -Mobile $c.mobile -WaitMs 5000
        $m | Add-Member -NotePropertyName case -NotePropertyValue $c.id -Force
        $results += $m
        "[{0}] ok overflow={1} ({2}) smallTap={3} imgs={4}/{5} css={6} js={7} {8}KB load={9}ms" -f `
            $c.id, $m.horizontalOverflow, $m.overflowCount, $m.smallTapCount,
            $m.images.total, $m.images.broken, $m.resources.css, $m.resources.js, $m.resources.bytes, $m.timing.load
    } catch {
        "[{0}] FAILED: {1}" -f $c.id, $_.Exception.Message
        $results += [pscustomobject]@{ case = $c.id; error = $_.Exception.Message }
    }
}

[IO.File]::WriteAllText((Join-Path $outDir 'audit.json'), ($results | ConvertTo-Json -Depth 8), [Text.UTF8Encoding]::new($false))
'--- written: ' + (Join-Path $outDir 'audit.json')
