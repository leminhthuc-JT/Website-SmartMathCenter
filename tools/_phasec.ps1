$ErrorActionPreference = 'Continue'
$ProgressPreference = 'SilentlyContinue'
Set-Location (Split-Path -Parent $PSScriptRoot)
$base = 'http://127.0.0.1:8000'
$log = New-Object System.Collections.Generic.List[string]
$script:fail = 0
function Say($m) { $log.Add([string]$m); Write-Host $m }
function Ok($label, $cond, $detail = '') {
    if ($cond) { Say ('PASS  ' + $label + '  ' + $detail) }
    else { $script:fail++; Say ('FAIL  ' + $label + '  ' + $detail) }
}
function Token($r) { [regex]::Match($r.Content, 'name="_token" value="([^"]+)"').Groups[1].Value }
function HeaderValue($headers, $name) {
    $v = $headers[$name]
    if ($v -is [array]) { return ($v -join ', ') }
    if ($null -eq $v) { return '' }
    return [string]$v
}
function ResponsePath($r) {
    try {
        if ($r.BaseResponse.ResponseUri) { return [string]$r.BaseResponse.ResponseUri.AbsolutePath }
    } catch { }
    try {
        if ($r.BaseResponse.RequestMessage -and $r.BaseResponse.RequestMessage.RequestUri) {
            return [string]$r.BaseResponse.RequestMessage.RequestUri.AbsolutePath
        }
    } catch { }
    return ''
}
function Fetch($session, $path) {
    $params = @{ Uri = ($base + $path); UseBasicParsing = $true; MaximumRedirection = 5 }
    if ($session) { $params.WebSession = $session }
    try {
        $r = Invoke-WebRequest @params
        return @{ Status = [int]$r.StatusCode; Content = $r.Content; Headers = $r.Headers; Path = (ResponsePath $r) }
    } catch {
        $resp = $_.Exception.Response
        if ($resp) {
            $reader = New-Object System.IO.StreamReader($resp.GetResponseStream())
            $body = $reader.ReadToEnd()
            $reader.Close()
            $headers = @{}
            foreach ($key in $resp.Headers.AllKeys) { $headers[$key] = $resp.Headers[$key] }
            return @{ Status = [int]$resp.StatusCode; Content = $body; Headers = $headers; Path = '' }
        }
        return @{ Status = 0; Content = $_.Exception.Message; Headers = @{}; Path = '' }
    }
}
function Post($session, $path, $body) {
    try {
        $r = Invoke-WebRequest -Uri ($base + $path) -Method Post -Body $body -WebSession $session -UseBasicParsing -MaximumRedirection 5
        return @{ Status = [int]$r.StatusCode; Content = $r.Content; Path = (ResponsePath $r) }
    } catch {
        $resp = $_.Exception.Response
        $reader = New-Object System.IO.StreamReader($resp.GetResponseStream())
        $bodyText = $reader.ReadToEnd()
        $reader.Close()
        return @{ Status = [int]$resp.StatusCode; Content = $bodyText; Path = '' }
    }
}
function Login($u, $p) {
    $s = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    for ($attempt = 1; $attempt -le 2; $attempt++) {
        try {
            $r = Invoke-WebRequest -Uri "$base/login" -WebSession $s -UseBasicParsing
            $body = @{ _token = (Token $r); username = $u; password = $p }
            $p2 = Invoke-WebRequest -Uri "$base/login" -Method Post -Body $body -WebSession $s -UseBasicParsing -MaximumRedirection 5
            Say ('LOGIN ' + $u + ' => ' + [int]$p2.StatusCode + ' ' + (ResponsePath $p2))
            return $s
        } catch {
            $resp = $_.Exception.Response
            $code = if ($resp) { [int]$resp.StatusCode } else { 0 }
            if ($code -eq 429 -and $attempt -lt 2) {
                Say ('LOGIN ' + $u + ' => 429, waiting for throttle window')
                Start-Sleep -Seconds 61
                continue
            }
            Say ('LOGIN ' + $u + ' => ' + $code + ' ' + $_.Exception.Message)
            return $null
        }
    }
    return $null
}
function M($js) { ((docker compose exec -T mongo mongosh QuanLyTrungTam --quiet --eval $js) -join "`n").Trim() }
function ResetThrottleBuckets {
    # Chỉ xoá các bucket throttle của app (không xoá session/cache khác) để chạy lại test ngay.
    $keys = @(docker compose exec -T redis redis-cli --scan --pattern 'mathcenter:*' 2>$null |
        Where-Object { $_ -match '^mathcenter:(export|login|web|notif-send|notif-read|data|academic|schedule|finance|enrollment|accounts|password)[0-9a-f]{40}(:timer)?$' })
    if ($keys.Count -gt 0) {
        $delArgs = @('compose', 'exec', '-T', 'redis', 'redis-cli', 'del') + $keys
        & docker @delArgs | Out-Null
        Say ('reset throttle buckets = ' + $keys.Count)
    }
}
function CsvText($session, $path) {
    $file = Join-Path $env:TEMP ('phasec_' + [guid]::NewGuid().ToString('N') + '.csv')
    try {
        Invoke-WebRequest -Uri ($base + $path) -WebSession $session -UseBasicParsing -OutFile $file -MaximumRedirection 5 | Out-Null
        $bytes = [IO.File]::ReadAllBytes($file)
        $text = [Text.Encoding]::UTF8.GetString($bytes)
        return @{ Ok = $true; Status = 200; Bytes = $bytes; Text = $text }
    } catch {
        $resp = $_.Exception.Response
        $code = if ($resp) { [int]$resp.StatusCode } else { 0 }
        return @{ Ok = $false; Status = $code; Bytes = @(); Text = '' }
    } finally { Remove-Item -LiteralPath $file -ErrorAction SilentlyContinue }
}
function CsvRows($text) {
    $clean = ([string]$text).TrimStart([char]0xFEFF)
    # Keep the result as an array even when the CSV has zero or one data row;
    # otherwise PowerShell unwraps it and .Count is blank on a scalar object.
    if ($clean.Trim() -eq '') { return ,@() }
    $rows = @($clean.TrimEnd() -split "\r?\n" | ConvertFrom-Csv)
    return ,$rows
}
function Cell($row, [int]$index) {
    $props = @($row.PSObject.Properties)
    if ($index -lt $props.Count) { return [string]$props[$index].Value }
    return ''
}
Say '=== [0] cleanup old Phase C fixtures ==='
$title = 'ZZ PhaseC Mail'
$oldTitle = 'ZZ PhaseC Old'
$t = "'" + $title + "'"
$oldT = "'" + $oldTitle + "'"
$auditWhere = "{'ThayDoi.TieuDe.sau':" + $t + "}"
$clean = 'db.ThongBao.deleteMany({TieuDe:' + $t + '}); db.ThongBao.deleteMany({TieuDe:' + $oldT + '}); '
$clean += "db.HocVien.deleteMany({MaHV:'ZZPHASEC'}); db.AuditLog.deleteMany(" + $auditWhere + "); db.AuditLog.deleteMany({MaBanGhi:'center:prune'})"
M $clean | Out-Null
ResetThrottleBuckets
$baseCounts = M "print(db.ThongBao.countDocuments({}) + '|' + db.AuditLog.countDocuments({}) + '|' + db.HocVien.countDocuments({}))"
Say ('baseline ThongBao|AuditLog|HocVien = ' + $baseCounts)

Say '=== [1] security headers on anonymous HTML ==='
$anon = Fetch $null '/login'
Ok 'anonymous login 200' ($anon.Status -eq 200) ('status=' + $anon.Status)
Ok 'header nosniff' ((HeaderValue $anon.Headers 'X-Content-Type-Options') -eq 'nosniff') (HeaderValue $anon.Headers 'X-Content-Type-Options')
Ok 'header frame DENY' ((HeaderValue $anon.Headers 'X-Frame-Options') -eq 'DENY') (HeaderValue $anon.Headers 'X-Frame-Options')
Ok 'header referrer policy' ((HeaderValue $anon.Headers 'Referrer-Policy') -eq 'strict-origin-when-cross-origin') (HeaderValue $anon.Headers 'Referrer-Policy')
Ok 'header CSP default-src self' ((HeaderValue $anon.Headers 'Content-Security-Policy') -match "default-src 'self'") (HeaderValue $anon.Headers 'Content-Security-Policy')
Ok 'header permissions policy' ((HeaderValue $anon.Headers 'Permissions-Policy') -match 'camera=\(\)') (HeaderValue $anon.Headers 'Permissions-Policy')

Say '=== [2] Phase C pages (admin) ==='
$admin = Login 'admin' '123'
$a = Fetch $admin '/audit'
Ok 'admin audit page 200' ($a.Status -eq 200 -and $a.Content.Contains('name="collection"')) ('status=' + $a.Status)
$c = Fetch $admin '/notifications/send?audience=user&audience_value=HV01'
Ok 'compose preview page 200' ($c.Status -eq 200 -and $c.Content.Contains('name="send_email"') -and $c.Content.Contains('value="HV01"')) ('status=' + $c.Status)

Say '=== [3] CSV export baseline, BOM and Excel injection guard ==='
$head = Fetch $admin '/export/students'
Ok 'students CSV content type' ($head.Status -eq 200 -and (HeaderValue $head.Headers 'Content-Type') -match 'text/csv') ('status=' + $head.Status + ' type=' + (HeaderValue $head.Headers 'Content-Type'))
Ok 'students CSV no-store' ((HeaderValue $head.Headers 'Cache-Control') -match 'no-store') (HeaderValue $head.Headers 'Cache-Control')
$dl = CsvText $admin '/export/students'
$bom = $dl.Ok -and $dl.Bytes.Length -ge 3 -and $dl.Bytes[0] -eq 239 -and $dl.Bytes[1] -eq 187 -and $dl.Bytes[2] -eq 191
Ok 'students CSV UTF-8 BOM' $bom ('bytes=' + $dl.Bytes.Length)
$allStudents = CsvRows $dl.Text
Ok 'students CSV has rows' ($allStudents.Count -gt 0) ('rows=' + $allStudents.Count)
M "db.HocVien.insertOne({MaHV:'ZZPHASEC',HoTen:'=1+1',SDT:'0900000000'})" | Out-Null
$inj = CsvText $admin '/export/students?q=ZZPHASEC'
Ok 'CSV formula is prefixed' ($inj.Ok -and $inj.Text.Contains("'=1+1")) ('found=' + $inj.Text.Contains("'=1+1"))
Say '=== [4] CSV filters: students, enrollments, tuition ==='
$classExpected = [int](M "print(db.DangKy.distinct('MaHV',{MaLop:'TCB01'}).length)")
$classCsv = CsvText $admin '/export/students?class=TCB01'
$classRows = CsvRows $classCsv.Text
Ok 'students CSV class filter' ($classCsv.Ok -and $classRows.Count -eq $classExpected) ('rows=' + $classRows.Count + ' expected=' + $classExpected)

$statusExpected = [int](M "print(db.HocVien.countDocuments({TrangThai:decodeURIComponent('%C4%90ang%20h%E1%BB%8Dc')}))")
$statusCsv = CsvText $admin '/export/students?status=%C4%90ang%20h%E1%BB%8Dc'
$statusRows = CsvRows $statusCsv.Text
Ok 'students CSV status filter' ($statusCsv.Ok -and $statusRows.Count -eq $statusExpected) ('rows=' + $statusRows.Count + ' expected=' + $statusExpected)

$qCsv = CsvText $admin '/export/students?q=HV01'
$qRows = CsvRows $qCsv.Text
Ok 'students CSV search filter' ($qCsv.Ok -and $qRows.Count -eq 1 -and (Cell $qRows[0] 0) -eq 'HV01') ('rows=' + $qRows.Count)

$enrollExpected = [int](M "print(db.DangKy.countDocuments({MaHV:'HV01'}))")
$enrollCsv = CsvText $admin '/export/enrollments?q=HV01'
$enrollRows = CsvRows $enrollCsv.Text
$enrollOk = $enrollRows.Count -gt 0 -and @($enrollRows | Where-Object { (Cell $_ 1) -ne 'HV01' }).Count -eq 0
Ok 'enrollments CSV search filter' ($enrollCsv.Ok -and $enrollRows.Count -eq $enrollExpected -and $enrollOk) ('rows=' + $enrollRows.Count + ' expected=' + $enrollExpected)

$tuitionExpected = [int](M "print(db.DangKy.countDocuments({MaHV:'HV02'}))")
$tuitionCsv = CsvText $admin '/export/tuition?q=HV02'
$tuitionRows = CsvRows $tuitionCsv.Text
$tuitionOk = $tuitionRows.Count -gt 0 -and @($tuitionRows | Where-Object { (Cell $_ 1) -ne 'HV02' }).Count -eq 0
Ok 'tuition CSV search filter' ($tuitionCsv.Ok -and $tuitionRows.Count -eq $tuitionExpected -and $tuitionOk) ('rows=' + $tuitionRows.Count + ' expected=' + $tuitionExpected)

$debtCsv = CsvText $admin '/export/tuition?q=HV02&debt=1'
$debtRows = CsvRows $debtCsv.Text
$debtOk = @($debtRows | Where-Object { [double](Cell $_ 8) -le 0 }).Count -eq 0
Ok 'tuition CSV debt filter' ($debtCsv.Ok -and $debtRows.Count -gt 0 -and $debtRows.Count -lt $tuitionRows.Count -and $debtOk) ('rows=' + $debtRows.Count + ' of=' + $tuitionRows.Count)

Say '=== [5] role scopes on CSV ==='
$gv = Login 'GV01' '123'
$gvClassesExpected = [int](M "print(db.LopHoc.countDocuments({MaGiaoVien:'GV01'}))")
$gvClasses = CsvText $gv '/export/classes'
$gvRows = CsvRows $gvClasses.Text
Ok 'teacher class CSV scoped' ($gvClasses.Ok -and $gvRows.Count -eq $gvClassesExpected) ('rows=' + $gvRows.Count + ' expected=' + $gvClassesExpected)
Ok 'teacher audit page 403' ((Fetch $gv '/audit').Status -eq 403) ('status=' + (Fetch $gv '/audit').Status)
Ok 'teacher compose 403' ((Fetch $gv '/notifications/send').Status -eq 403) ('status=' + (Fetch $gv '/notifications/send').Status)
$gvAuditCsv = CsvText $gv '/export/audit'
Ok 'teacher audit CSV 403' ($gvAuditCsv.Status -eq 403) ('status=' + $gvAuditCsv.Status)

$hv = Login 'HV01' '123'
$hvStudents = CsvText $hv '/export/students'
$hvRows = CsvRows $hvStudents.Text
Ok 'student student CSV scoped' ($hvStudents.Ok -and $hvRows.Count -eq 1 -and (Cell $hvRows[0] 0) -eq 'HV01') ('rows=' + $hvRows.Count)
$hvTuition = CsvText $hv '/export/tuition'
$hvTuitionRows = CsvRows $hvTuition.Text
$hvTuitionExpected = [int](M "print(db.DangKy.countDocuments({MaHV:'HV01'}))")
$hvTuitionOk = @($hvTuitionRows | Where-Object { (Cell $_ 1) -ne 'HV01' }).Count -eq 0
Ok 'student tuition CSV scoped' ($hvTuition.Ok -and $hvTuitionRows.Count -eq $hvTuitionExpected -and $hvTuitionOk) ('rows=' + $hvTuitionRows.Count + ' expected=' + $hvTuitionExpected)
$hvAuditCsv = CsvText $hv '/export/audit'
Ok 'student audit CSV 403' ($hvAuditCsv.Status -eq 403) ('status=' + $hvAuditCsv.Status)
Say '=== [6] email notification (log mailer) + audit trail ==='
$body = @{
    _token = (Token $c); title = $title; body = 'Automated Phase C email verification'; link = '/finance'
    type = 'hocVu'; audience = 'user'; audience_value = 'HV01'; send_email = '1'
}
$send = Post $admin '/notifications/send' $body
Ok 'send with email redirects inbox' ($send.Status -eq 200 -and $send.Path -eq '/notifications' -and $send.Content.Contains('email 1/1')) ('status=' + $send.Status + ' path=' + $send.Path)
$tb = M ("print(db.ThongBao.countDocuments({TieuDe:" + $t + "}))")
Ok 'notification written for recipient' ($tb -eq '1') ('ThongBao=' + $tb)
$audit = M ("var d=db.AuditLog.findOne(" + $auditWhere + "); print(d ? (d.ThayDoi.Kenh.sau + '|' + d.ThayDoi.EmailGui.sau + '|' + d.ThayDoi.EmailLoi.sau + '|' + d.ThayDoi.SoNguoiNhan.sau) : 'none')")
Ok 'audit records in-app+email' ($audit -eq 'in-app+email|1|0|1') ('audit=' + $audit)
$mailRaw = (docker compose exec -T app sh -lc "grep -R -l 'ZZ PhaseC Mail' storage/logs 2>/dev/null | wc -l") -join "`n"
$mailCount = 0
[void][int]::TryParse($mailRaw.Trim(), [ref]$mailCount)
Ok 'log mailer wrote message' ($mailCount -ge 1) ('files=' + $mailRaw.Trim())
$inbox = Fetch $hv '/notifications'
Ok 'recipient inbox shows title' ($inbox.Status -eq 200 -and $inbox.Content.Contains($title)) ('status=' + $inbox.Status)
$sidebar = Fetch $hv '/'
Ok 'recipient sidebar badge/link' ($sidebar.Status -eq 200 -and $sidebar.Content.Contains('side-inbox')) ('status=' + $sidebar.Status)

Say '=== [7] audit CSV filters ==='
$auditQ = CsvText $admin '/export/audit?q=ThongBao'
$auditQRows = CsvRows $auditQ.Text
Ok 'audit CSV search filter' ($auditQ.Ok -and $auditQRows.Count -eq 1 -and (Cell $auditQRows[0] 3) -eq 'ThongBao') ('rows=' + $auditQRows.Count)
$auditFuture = CsvText $admin '/export/audit?from=2099-01-01'
$auditFutureRows = CsvRows $auditFuture.Text
Ok 'audit CSV date filter' ($auditFuture.Ok -and $auditFutureRows.Count -eq 0) ('rows=' + $auditFutureRows.Count)
$auditColl = CsvText $admin '/export/audit?collection=ThongBao'
$auditCollRows = CsvRows $auditColl.Text
$collOk = $auditCollRows.Count -gt 0 -and @($auditCollRows | Where-Object { (Cell $_ 3) -ne 'ThongBao' }).Count -eq 0
Ok 'audit CSV collection filter' ($auditColl.Ok -and $collOk) ('rows=' + $auditCollRows.Count)

Say '=== [8] retention command and scheduler ==='
$guardOut = (docker compose exec -T app php artisan center:prune --audit-days=5 2>&1 | Out-String)
$guardCode = $LASTEXITCODE
Ok 'prune guards short retention' ($guardCode -eq 1 -and $guardOut.Contains('30')) ('exit=' + $guardCode)
$dryOut = (docker compose exec -T app php artisan center:prune --dry-run 2>&1 | Out-String)
$dryCode = $LASTEXITCODE
Ok 'prune dry-run succeeds' ($dryCode -eq 0 -and $dryOut.Contains('AuditLog')) ('exit=' + $dryCode)
$old = M ("db.ThongBao.insertOne({MaThongBao:'ZZPHASECOLD',MaNguoiDung:'HV01',TieuDe:" + $oldT + ",NoiDung:'old',DaDoc:true,TaoLuc:new Date(Date.now()-200*86400000)}); print(db.ThongBao.countDocuments({TieuDe:" + $oldT + "}))")
Ok 'old notification fixture inserted' ($old -eq '1') ('rows=' + $old)
$pruneOut = (docker compose exec -T app php artisan center:prune --notify-days=7 --force 2>&1 | Out-String)
$pruneCode = $LASTEXITCODE
$oldLeft = M ("print(db.ThongBao.countDocuments({TieuDe:" + $oldT + "}))")
Ok 'prune deletes old read notification' ($pruneCode -eq 0 -and $oldLeft -eq '0') ('exit=' + $pruneCode + ' left=' + $oldLeft)
$indexOut = (docker compose exec -T app php artisan center:index 2>&1 | Out-String)
Ok 'center:index idempotent' ($LASTEXITCODE -eq 0 -and $indexOut.Contains('index')) ('exit=' + $LASTEXITCODE)
$schedOut = (docker compose exec -T app php artisan schedule:list 2>&1 | Out-String)
Ok 'scheduler lists prune + index' ($schedOut.Contains('center:prune') -and $schedOut.Contains('center:index')) ('len=' + $schedOut.Length)
$schedPs = (docker compose ps -q scheduler | Out-String).Trim()
Ok 'scheduler container running' ($schedPs.Length -gt 0) ('id=' + $schedPs)
$retOut = (docker compose exec -T app php artisan config:show retention 2>&1 | Out-String)
Ok 'retention config loaded' ($retOut.Contains('365') -and $retOut.Contains('90')) ('len=' + $retOut.Length)

Say '=== [9] cleanup and result ==='
M $clean | Out-Null
$left = M "print(db.ThongBao.countDocuments({TieuDe:'ZZ PhaseC Mail'}) + '|' + db.ThongBao.countDocuments({TieuDe:'ZZ PhaseC Old'}) + '|' + db.HocVien.countDocuments({MaHV:'ZZPHASEC'}) + '|' + db.AuditLog.countDocuments({MaBanGhi:'center:prune'}))"
Ok 'test fixtures removed' ($left -eq '0|0|0|0') ('left=' + $left)
$finalCounts = M "print(db.ThongBao.countDocuments({}) + '|' + db.AuditLog.countDocuments({}) + '|' + db.HocVien.countDocuments({}))"
Say ('final ThongBao|AuditLog|HocVien = ' + $finalCounts + ' (baseline ' + $baseCounts + ')')
Say ('=== RESULT: ' + $(if ($script:fail -eq 0) { 'ALL PASS' } else { $script:fail.ToString() + ' FAIL' }))
$log -join "`r`n" | Out-File -Encoding utf8 (Join-Path $PSScriptRoot '_phasec.txt')
Write-Output ('fail=' + $script:fail)
