$ErrorActionPreference = 'Continue'
$ProgressPreference = 'SilentlyContinue'
$base = 'http://127.0.0.1:8000'
$log = New-Object System.Collections.Generic.List[string]
$script:fail = 0
function Say($m) { $log.Add([string]$m); Write-Host $m }
function Ok($label, $cond, $detail = '') {
    if ($cond) { Say ('PASS  ' + $label + '  ' + $detail) }
    else { $script:fail++; Say ('FAIL  ' + $label + '  ' + $detail) }
}
function Token($r) { [regex]::Match($r.Content, 'name="_token" value="([^"]+)"').Groups[1].Value }
function Login($u, $p) {
    $s = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    $r = Invoke-WebRequest -Uri "$base/login" -WebSession $s -UseBasicParsing
    $b = @{ _token = (Token $r); username = $u; password = $p }
    $p2 = Invoke-WebRequest -Uri "$base/login" -Method Post -Body $b -WebSession $s -UseBasicParsing -MaximumRedirection 5
    Say ('LOGIN ' + $u + ' => ' + [int]$p2.StatusCode)
    return $s
}
function TryPage($s, $path) {
    try {
        $r = Invoke-WebRequest -Uri ($base + $path) -WebSession $s -UseBasicParsing -MaximumRedirection 5
        return @{ Status = [int]$r.StatusCode; Content = $r.Content; Headers = $r.Headers }
    } catch {
        $code = if ($_.Exception.Response) { [int]$_.Exception.Response.StatusCode } else { 0 }
        return @{ Status = $code; Content = ''; Headers = @{} }
    }
}
function M($js) { ((docker compose exec -T mongo mongosh QuanLyTrungTam --quiet --eval $js) -join "`n").Trim() }

$admin = Login 'admin' '123'
$h = TryPage $admin '/academic/history'
Ok 'admin history 200' ($h.Status -eq 200 -and $h.Content.Contains('name="student"')) ('status=' + $h.Status)
$h = TryPage $admin '/academic/history?student=HV01'
Ok 'admin student history' ($h.Status -eq 200 -and $h.Content.Contains('HV01')) ('status=' + $h.Status)
$n = TryPage $admin '/notifications/send'
Ok 'admin compose form' ($n.Status -eq 200 -and $n.Content.Contains('name="audience"')) ('status=' + $n.Status)
$a = TryPage $admin '/audit'
Ok 'admin audit page' ($a.Status -eq 200 -and $a.Content.Contains('name="collection"')) ('status=' + $a.Status)
foreach ($type in @('students', 'classes', 'enrollments', 'tuition', 'attendance', 'grades', 'schedule', 'audit')) {
    $e = TryPage $admin ('/export/' + $type)
    $csv = $e.Content.Contains(',') -and $e.Content.Length -gt 20
    Ok ('export ' + $type) ($e.Status -eq 200 -and $csv) ('status=' + $e.Status + ' bytes=' + $e.Content.Length)
}

$gv = Login 'GV01' '123'
$h = TryPage $gv '/academic/history'
Ok 'teacher history 200' ($h.Status -eq 200 -and $h.Content.Contains('name="student"')) ('status=' + $h.Status)
$h = TryPage $gv '/academic/history?student=HV01'
Ok 'teacher student history scoped' ($h.Status -eq 200) ('status=' + $h.Status)
$n = TryPage $gv '/notifications/send'
Ok 'teacher compose 403' ($n.Status -eq 403) ('status=' + $n.Status)
$a = TryPage $gv '/audit'
Ok 'teacher audit 403' ($a.Status -eq 403) ('status=' + $a.Status)
$e = TryPage $gv '/export/audit'
Ok 'teacher export audit 403' ($e.Status -eq 403) ('status=' + $e.Status)
$e = TryPage $gv '/export/grades'
Ok 'teacher export grades 200' ($e.Status -eq 200) ('status=' + $e.Status)

$hv = Login 'HV01' '123'
$h = TryPage $hv '/academic/history'
Ok 'student history 200' ($h.Status -eq 200 -and -not $h.Content.Contains('name="student"') -and $h.Content.Contains('HV01')) ('status=' + $h.Status)
$h = TryPage $hv '/academic/history?student=HV99'
Ok 'student cannot switch student' ($h.Status -eq 200 -and -not $h.Content.Contains('HV99') -and $h.Content.Contains('HV01')) ('status=' + $h.Status)
$e = TryPage $hv '/export/students'
Ok 'student export students 200' ($e.Status -eq 200) ('status=' + $e.Status)
$e = TryPage $hv '/export/audit'
Ok 'student export audit 403' ($e.Status -eq 403) ('status=' + $e.Status)
$n = TryPage $hv '/notifications/send'
Ok 'student compose 403' ($n.Status -eq 403) ('status=' + $n.Status)

$title = 'ZZ PhaseB Test'
$t = "'" + $title + "'"
$auditWhere = "{'ThayDoi.TieuDe.sau':$t}"
$clean = 'db.ThongBao.deleteMany({TieuDe:' + $t + '}); db.AuditLog.deleteMany(' + $auditWhere + ')'
M $clean | Out-Null
$form = TryPage $admin '/notifications/send'
$body = @{
    _token = (Token $form); title = $title; body = 'Phase B notification smoke test'; link = '/notifications'
    type = 'hocVu'; audience = 'user'; audience_value = 'HV01'
}
try {
    $r = Invoke-WebRequest -Uri "$base/notifications/send" -Method Post -Body $body -WebSession $admin -UseBasicParsing -MaximumRedirection 5
    Ok 'send notification redirects inbox' ([int]$r.StatusCode -eq 200 -and -not $r.Content.Contains('alert error')) ('status=' + [int]$r.StatusCode)
} catch {
    Ok 'send notification redirects inbox' $false $_.Exception.Message
}
$sent = M ('print(db.ThongBao.countDocuments({TieuDe:' + $t + '}) + ''|'' + db.AuditLog.countDocuments(' + $auditWhere + '))')
Ok 'notification + audit written' ($sent.Split('|')[0] -eq '1' -and $sent.Split('|')[1] -eq '1') ('ThongBao|AuditLog=' + $sent)
$inbox = TryPage $hv '/notifications'
Ok 'recipient sees notification' ($inbox.Status -eq 200 -and $inbox.Content.Contains($title)) ('status=' + $inbox.Status)
$sidebar = TryPage $hv '/'
Ok 'recipient sidebar inbox' ($sidebar.Status -eq 200 -and $sidebar.Content.Contains('side-inbox') -and $sidebar.Content.Contains($title)) ('status=' + $sidebar.Status)
$auditPage = TryPage $admin '/audit?collection=ThongBao'
Ok 'audit page lists entry' ($auditPage.Status -eq 200 -and $auditPage.Content.Contains($title)) ('status=' + $auditPage.Status)
$auditCsv = TryPage $admin '/export/audit'
Ok 'export audit has rows' ($auditCsv.Status -eq 200 -and $auditCsv.Content.Length -gt 200 -and $auditCsv.Content.Contains($title)) ('bytes=' + $auditCsv.Content.Length)
M $clean | Out-Null
$left = M ('print(db.ThongBao.countDocuments({TieuDe:' + $t + '}) + ''|'' + db.AuditLog.countDocuments(' + $auditWhere + '))')
Ok 'cleanup test notification' ($left -eq '0|0') ('left=' + $left)

Say ('=== RESULT: ' + $(if ($script:fail -eq 0) { 'ALL PASS' } else { $script:fail.ToString() + ' FAIL' }))
$log -join "`r`n" | Out-File -Encoding utf8 (Join-Path $PSScriptRoot '_phaseb.txt')
