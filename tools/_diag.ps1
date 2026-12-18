$ErrorActionPreference = 'Continue'
$ProgressPreference = 'SilentlyContinue'
$base = 'http://127.0.0.1:8000'
function Token($r) { [regex]::Match($r.Content, 'name="_token" value="([^"]+)"').Groups[1].Value }
function Say($m) { Write-Host $m }
$s = New-Object Microsoft.PowerShell.Commands.WebRequestSession
$r = Invoke-WebRequest -Uri "$base/login" -WebSession $s -UseBasicParsing
$body = @{ _token = (Token $r); username = 'admin'; password = '123' }
$p = Invoke-WebRequest -Uri "$base/login" -Method Post -Body $body -WebSession $s -UseBasicParsing -MaximumRedirection 5
Say ('login=' + [int]$p.StatusCode + ' ' + $p.BaseResponse.RequestMessage.RequestUri.AbsolutePath)
function GetCsv($path) {
    $file = Join-Path $env:TEMP ('diag_' + [guid]::NewGuid().ToString('N') + '.csv')
    try {
        $resp = Invoke-WebRequest -Uri ($base + $path) -WebSession $s -UseBasicParsing -OutFile $file -MaximumRedirection 5
        $bytes = [IO.File]::ReadAllBytes($file)
        $text = [Text.Encoding]::UTF8.GetString($bytes)
        Say ("--- $path status=" + [int]$resp.StatusCode + ' bytes=' + $bytes.Length)
        Say ($text.Substring(0, [Math]::Min(400, $text.Length)) -replace "`r?`n", ' | ')
        $clean = $text.TrimStart([char]0xFEFF)
        try {
            $rows = @($clean.TrimEnd() -split "`r?`n" | ConvertFrom-Csv)
            Say ('parsed=' + $rows.Count)
        } catch {
            Say ('parse-error=' + $_.Exception.Message)
        }
    } catch {
        $resp = $_.Exception.Response
        $code = if ($resp) { [int]$resp.StatusCode } else { 0 }
        Say ("--- $path status=$code error=" + $_.Exception.Message)
        if ($resp) {
            $reader = New-Object System.IO.StreamReader($resp.GetResponseStream())
            $b = $reader.ReadToEnd()
            $reader.Close()
            Say ($b.Substring(0, [Math]::Min(300, $b.Length)) -replace "`r?`n", ' | ')
        }
    } finally {
        Remove-Item -LiteralPath $file -ErrorAction SilentlyContinue
    }
}
GetCsv '/export/students?q=HV01'
GetCsv '/export/students?class=TCB01'
GetCsv '/export/tuition?q=HV02&debt=1'
GetCsv '/export/audit?collection=ThongBao'
$c = Invoke-WebRequest -Uri ($base + '/notifications/send?audience=user&audience_value=HV01') -WebSession $s -UseBasicParsing
Say ('compose=' + [int]$c.StatusCode)
$body = @{
    _token = (Token $c); title = 'ZZ PhaseC Mail'; body = 'Automated Phase C email verification'; link = '/finance'
    type = 'hocVu'; audience = 'user'; audience_value = 'HV01'; send_email = '1'
}
try {
    $send = Invoke-WebRequest -Uri ($base + '/notifications/send') -Method Post -Body $body -WebSession $s -UseBasicParsing -MaximumRedirection 5
    Say ('send=' + [int]$send.StatusCode + ' ' + $send.BaseResponse.ResponseUri.AbsolutePath)
    Say ('contains-title=' + $send.Content.Contains('ZZ PhaseC Mail') + ' contains-email=' + $send.Content.Contains('email 1/1'))
    $pos = $send.Content.IndexOf('Đã gửi')
    if ($pos -ge 0) { Say ('message=' + $send.Content.Substring($pos, [Math]::Min(200, $send.Content.Length - $pos))) }
    $send.Content | Out-File -Encoding utf8 (Join-Path $PSScriptRoot '_send.html')
    Say ($send.Content.Substring(0, [Math]::Min(300, $send.Content.Length)) -replace "`r?`n", ' | ')
} catch {
    $resp = $_.Exception.Response
    $code = if ($resp) { [int]$resp.StatusCode } else { 0 }
    Say ('send-error=' + $code + ' ' + $_.Exception.Message)
}
