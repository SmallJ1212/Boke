# Deploy site mu-plugins over SSH.
# Usage: ./tools/deploy-site.ps1 [-Files mobile-shell.php,xj-album.php]
# Steps: scp to /tmp -> php -l -> move into place -> purge page cache.
param(
    [string[]]$Files = @('mobile-shell.php', 'xj-album.php')
)

$ErrorActionPreference = 'Stop'
$key = Join-Path $env:USERPROFILE '.ssh\id_ed25519'
$srv = 'root@106.14.84.210'
$remoteDir = '/www/wwwroot/wordpress/wp-content/mu-plugins'
$localDir = Join-Path (Split-Path $PSScriptRoot -Parent) 'site'
$sshOpts = @('-i', $key, '-o', 'BatchMode=yes', '-o', 'ConnectTimeout=20')

foreach ($f in $Files) {
    $local = Join-Path $localDir $f
    if (-not (Test-Path $local)) { throw "missing local file: $local" }
    $tmp = "/tmp/deploy-$f"
    Write-Host "-> upload $f"
    scp @sshOpts $local "${srv}:$tmp"
    $check = ssh @sshOpts $srv "php -l $tmp"
    if ($LASTEXITCODE -ne 0 -or $check -notmatch 'No syntax errors') {
        ssh @sshOpts $srv "rm -f $tmp"
        throw "syntax check failed, deploy aborted: $check"
    }
    ssh @sshOpts $srv "mv $tmp $remoteDir/$f && chown www:www $remoteDir/$f && chmod 644 $remoteDir/$f"
    Write-Host "   ok $f deployed"
}

ssh @sshOpts $srv "rm -rf /www/wwwroot/wordpress/wp-content/cache/*"
Write-Host "done: cache purged"
