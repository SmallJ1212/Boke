# Minimal CDP client for PowerShell (no node required)
function Invoke-Cdp {
    param(
        [Parameter(Mandatory)][string]$WsUrl,
        [Parameter(Mandatory)][string]$Method,
        [hashtable]$Params = @{},
        [int]$TimeoutSec = 60
    )
    $ws = [System.Net.WebSockets.ClientWebSocket]::new()
    $ws.Options.KeepAliveInterval = [TimeSpan]::FromSeconds(20)
    $ct = [System.Threading.CancellationToken]::None
    $ws.ConnectAsync([Uri]$WsUrl, $ct).GetAwaiter().GetResult()
    try {
        $id = 1
        $payload = @{ id = $id; method = $Method; params = $Params } | ConvertTo-Json -Depth 30 -Compress
        $bytes = [Text.Encoding]::UTF8.GetBytes($payload)
        $ws.SendAsync([ArraySegment[byte]]::new($bytes),
            [System.Net.WebSockets.WebSocketMessageType]::Text, $true, $ct).GetAwaiter().GetResult()

        $buf = New-Object byte[] 1MB
        while ($true) {
            $sb = [Text.StringBuilder]::new()
            do {
                $r = $ws.ReceiveAsync([ArraySegment[byte]]::new($buf), $ct).GetAwaiter().GetResult()
                if ($r.MessageType -eq [System.Net.WebSockets.WebSocketMessageType]::Close) {
                    throw "CDP socket closed"
                }
                [void]$sb.Append([Text.Encoding]::UTF8.GetString($buf, 0, $r.Count))
            } while (-not $r.EndOfMessage)

            $obj = $sb.ToString() | ConvertFrom-Json
            if ($obj.id -eq $id) { return $obj }
        }
    } finally {
        try { $ws.Dispose() } catch {}
    }
}

function Get-CdpPageTarget {
    param([int]$Port = 9222)
    $targets = Invoke-RestMethod -Uri "http://127.0.0.1:$Port/json/list" -TimeoutSec 5
    $targets | Where-Object { $_.type -eq 'page' }
}

function Invoke-CdpEval {
    param(
        [Parameter(Mandatory)][string]$WsUrl,
        [Parameter(Mandatory)][string]$Expression,
        [switch]$AwaitPromise
    )
    $p = @{ expression = $Expression; returnByValue = $true; awaitPromise = [bool]$AwaitPromise }
    $res = Invoke-Cdp -WsUrl $WsUrl -Method 'Runtime.evaluate' -Params $p
    if ($res.result.exceptionDetails) {
        return @{ error = $res.result.exceptionDetails.text; description = $res.result.exceptionDetails.exception.description }
    }
    return $res.result.result.value
}

function Save-CdpScreenshot {
    param(
        [Parameter(Mandatory)][string]$WsUrl,
        [Parameter(Mandatory)][string]$Path,
        [string]$Format = 'png'
    )
    $res = Invoke-Cdp -WsUrl $WsUrl -Method 'Page.captureScreenshot' -Params @{ format = $Format }
    $data = $res.result.data
    if (-not $data) { throw "no screenshot data" }
    [IO.File]::WriteAllBytes($Path, [Convert]::FromBase64String($data))
    return $Path
}
