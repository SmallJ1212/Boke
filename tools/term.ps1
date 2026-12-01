# Drive the Aliyun Workbench terminal tab through CDP.
# xterm renders to DOM, so output can be read back as text.
function Invoke-Term {
    param(
        [Parameter(Mandatory)][string]$Command,
        [int]$TimeoutSec = 25
    )
    Invoke-Expression (Get-Content (Join-Path $env:BLOG_TOOLS 'cdp.ps1') -Raw)
    $targets = Invoke-RestMethod -Uri "http://127.0.0.1:9222/json/list" -TimeoutSec 5
    $term = $targets | Where-Object { $_.type -eq 'page' -and $_.url -like '*workbench*' } | Select-Object -First 1
    if (-not $term) { throw 'no workbench tab' }
    $ws = $term.webSocketDebuggerUrl

    Invoke-Cdp -WsUrl $ws -Method 'Page.bringToFront' -Params @{} | Out-Null
    Invoke-CdpEval -WsUrl $ws -Expression '(()=>{const t=document.querySelector(".xterm-helper-textarea");if(!t)return"no";t.focus();return"ok";})()' | Out-Null
    Start-Sleep -Milliseconds 300

    $marker = 'MARK' + (Get-Random -Minimum 100000 -Maximum 999999)
    $full = "$Command ; echo ${marker}_`$?`_DONE"
    Invoke-Cdp -WsUrl $ws -Method 'Input.insertText' -Params @{ text = $full } | Out-Null
    Start-Sleep -Milliseconds 300
    Invoke-Cdp -WsUrl $ws -Method 'Input.dispatchKeyEvent' -Params @{ type = 'keyDown'; windowsVirtualKeyCode = 13; key = 'Enter'; code = 'Enter'; text = "`r" } | Out-Null
    Invoke-Cdp -WsUrl $ws -Method 'Input.dispatchKeyEvent' -Params @{ type = 'keyUp'; windowsVirtualKeyCode = 13; key = 'Enter'; code = 'Enter' } | Out-Null

    $readJs = '(()=>{const r=document.querySelector(".xterm-rows");return r?r.innerText:"";})()'
    $text = ''
    $deadline = (Get-Date).AddSeconds($TimeoutSec)
    $enterTries = 0
    while ((Get-Date) -lt $deadline) {
        Start-Sleep -Milliseconds 900
        $text = Invoke-CdpEval -WsUrl $ws -Expression $readJs
        if ($text -match "${marker}_(\d+)_DONE") { break }
        # Enter is occasionally swallowed; resend it while the command line is still pending.
        if ($enterTries -lt 4 -and $text -match [regex]::Escape($marker)) {
            Invoke-Cdp -WsUrl $ws -Method 'Input.dispatchKeyEvent' -Params @{ type = 'keyDown'; windowsVirtualKeyCode = 13; key = 'Enter'; code = 'Enter'; text = "`r" } | Out-Null
            Invoke-Cdp -WsUrl $ws -Method 'Input.dispatchKeyEvent' -Params @{ type = 'keyUp'; windowsVirtualKeyCode = 13; key = 'Enter'; code = 'Enter' } | Out-Null
            $enterTries++
        }
    }

    $idx = $text.LastIndexOf($marker)
    $out = if ($idx -ge 0) { $text.Substring(0, $idx) } else { $text }

    # Drop the echoed command line (xterm wraps it, so trim by the DONE sentinel).
    $lines = $out -split "`n"
    $lastDone = -1
    for ($i = 0; $i -lt $lines.Count; $i++) { if ($lines[$i] -match 'DONE') { $lastDone = $i } }
    if ($lastDone -ge 0 -and $lastDone -lt ($lines.Count - 1)) {
        $out = ($lines[($lastDone + 1)..($lines.Count - 1)]) -join "`n"
    }
    $exit = if ($text -match "${marker}_(\d+)_DONE") { $Matches[1] } else { 'timeout' }
    return [pscustomobject]@{ exit = $exit; output = $out.Trim() }
}

# Send a multi-line script safely: base64-decode it on the server, then run it.
function Invoke-TermScript {
    param(
        [Parameter(Mandatory)][string]$Script,
        [int]$TimeoutSec = 40
    )
    $b64 = [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($Script))
    $cmd = "echo '$b64' | base64 -d > /tmp/dsh-task.sh; bash /tmp/dsh-task.sh"
    return Invoke-Term -Command $cmd -TimeoutSec $TimeoutSec
}