$ErrorActionPreference = 'Continue'
$ProgressPreference = 'SilentlyContinue'
$base = 'http://127.0.0.1:8000'
function Say($m) { Write-Host $m }
function Token($r) { [regex]::Match($r.Content, 'name="_token" value="([^"]+)"').Groups[1].Value }
function Login($u, $p) {
    $s = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    $r = Invoke-WebRequest -Uri "$base/login" -WebSession $s -UseBasicParsing
    $body = @{ _token = (Token $r); username = $u; password = $p }
    $p2 = Invoke-WebRequest -Uri "$base/login" -Method Post -Body $body -WebSession $s -UseBasicParsing -MaximumRedirection 5
    Say ('LOGIN ' + $u + ' => ' + [int]$p2.StatusCode)
    return $s
}
function Probe($session, $path) {
    $file = Join-Path $env:TEMP ('diag_' + [guid]::NewGuid().ToString('N') + '.csv')
    try {
        $resp = Invoke-WebRequest -Uri ($base + $path) -WebSession $session -UseBasicParsing -OutFile $file -MaximumRedirection 5
        $bytes = [IO.File]::ReadAllBytes($file)
        $text = [Text.Encoding]::UTF8.GetString($bytes)
        $clean = $text.TrimStart([char]0xFEFF)
        $rows = if ($clean.Trim() -eq '') { 0 } else { @($clean.TrimEnd() -split "`r?`n" | ConvertFrom-Csv).Count }
        Say ("--- $path status=" + [int]$resp.StatusCode + ' bytes=' + $bytes.Length + ' rows=' + $rows)
        Say ($text.Substring(0, [Math]::Min(300, $text.Length)) -replace "`r?`n", ' | ')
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
    } finally { Remove-Item -LiteralPath $file -ErrorAction SilentlyContinue }
}
$gv = Login 'GV01' '123'
Probe $gv '/export/classes'
Probe $gv '/export/audit'
$hv = Login 'HV01' '123'
Probe $hv '/export/students'
Probe $hv '/export/tuition'
Probe $hv '/export/audit'
