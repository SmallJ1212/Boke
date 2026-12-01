# Batch CDP audit through the running Edge. ASCII-only.
$ErrorActionPreference = 'Stop'
$workspace = Split-Path $env:BLOG_TOOLS -Parent
Invoke-Expression (Get-Content (Join-Path $env:BLOG_TOOLS 'audit-cdp.ps1') -Raw)

$root = 'http://106.14.84.210'
$outDir = Join-Path $workspace 'analysis\render'
New-Item -ItemType Directory -Force -Path $outDir | Out-Null

$cases = @(
    @{ id = 'home-390';      url = "$root/";             w = 390;  h = 844; mobile = 'yes' },
    @{ id = 'home-360';      url = "$root/";             w = 360;  h = 800; mobile = 'yes' },
    @{ id = 'home-1440';     url = "$root/";             w = 1440; h = 900; mobile = 'no'  },
    @{ id = 'post-390';      url = "$root/day-1/";       w = 390;  h = 844; mobile = 'yes' },
    @{ id = 'archive-390';   url = "$root/archive/";     w = 390;  h = 844; mobile = 'yes' },
    @{ id = 'login-390';     url = "$root/wp-login.php"; w = 390;  h = 844; mobile = 'yes' },
    @{ id = 'search-390';    url = "$root/?s=day";       w = 390;  h = 844; mobile = 'yes' },
    @{ id = 'category-390';  url = "$root/?cat=3";       w = 390;  h = 844; mobile = 'yes' }
)

$results = @()
foreach ($c in $cases) {
    $png = Join-Path $outDir ($c.id + '.png')
    try {
        $m = Invoke-CdpAudit -Url $c.url -Width $c.w -Height $c.h -OutPng $png -Mobile $c.mobile -WaitMs 5500
        $m | Add-Member -NotePropertyName case -NotePropertyValue $c.id -Force
        $results += $m
        "[{0}] vw={1} overflow={2}({3}) smallTap={4} imgs={5}w/{6}b nodes={7} load={8}ms title={9}" -f `
            $c.id, $m.viewport, $m.horizontalOverflow, $m.overflowCount, $m.smallTapCount,
            $m.images.wider, $m.images.broken, $m.nodes, $m.timing.load, $m.title
    } catch {
        "[{0}] FAILED: {1}" -f $c.id, $_.Exception.Message
        $results += [pscustomobject]@{ case = $c.id; error = $_.Exception.Message }
    }
}
[IO.File]::WriteAllText((Join-Path $outDir 'audit.json'), ($results | ConvertTo-Json -Depth 8), [Text.UTF8Encoding]::new($false))
'--- written'
