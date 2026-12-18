$ErrorActionPreference = 'Continue'
$ProgressPreference = 'SilentlyContinue'
$base = 'http://127.0.0.1:8000'
$out = New-Object System.Collections.Generic.List[string]

function Login([string]$user, [string]$pass) {
    $s = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    $r = Invoke-WebRequest -Uri "$base/login" -WebSession $s -UseBasicParsing
    $token = [regex]::Match($r.Content, 'name="_token" value="([^"]+)"').Groups[1].Value
    $body = @{ _token = $token; username = $user; password = $pass }
    $p = Invoke-WebRequest -Uri "$base/login" -Method Post -Body $body -WebSession $s -UseBasicParsing -MaximumRedirection 5
    return @{ Session = $s; Status = [int]$p.StatusCode }
}

function Check($session, [string]$label, [string]$path, [string]$marker) {
    try {
        $r = Invoke-WebRequest -Uri ($base + $path) -WebSession $session -UseBasicParsing -MaximumRedirection 5
        $status = [int]$r.StatusCode
        $found = if ($marker) { $r.Content.Contains($marker) } else { $true }
        $out.Add(('{0,-34} {1,-40} {2,4}  {3} [{4}]' -f $label, $path, $status, $(if ($found) { 'OK     ' } else { 'MISSING' }), $marker))
        return $r
    } catch {
        $code = if ($_.Exception.Response) { [int]$_.Exception.Response.StatusCode } else { 0 }
        $out.Add(('{0,-34} {1,-40} {2,4}  blocked' -f $label, $path, $code))
        return $null
    }
}

function Blocked($session, [string]$label, [string]$path, [int]$expect = 403) {
    try {
        $r = Invoke-WebRequest -Uri ($base + $path) -WebSession $session -UseBasicParsing -MaximumRedirection 5
        $code = [int]$r.StatusCode
    } catch {
        $code = if ($_.Exception.Response) { [int]$_.Exception.Response.StatusCode } else { 0 }
    }
    $out.Add(('{0,-34} {1,-40} {2,4}  {3} (expected {4})' -f $label, $path, $code, $(if ($code -eq $expect) { 'OK     ' } else { 'FAIL   ' }), $expect))
}

function MenuAbsent($session, [string]$label, [string]$path, [string[]]$markers) {
    try {
        $r = Invoke-WebRequest -Uri ($base + $path) -WebSession $session -UseBasicParsing -MaximumRedirection 5
        $status = [int]$r.StatusCode
        $leaks = @($markers | Where-Object { $r.Content.Contains($_) })
        $out.Add(('{0,-34} {1,-40} {2,4}  {3}' -f $label, $path, $status, $(if ($leaks.Count -eq 0) { 'OK' } else { 'LEAK:' + ($leaks -join ',') })))
    } catch {
        $code = if ($_.Exception.Response) { [int]$_.Exception.Response.StatusCode } else { 0 }
        $out.Add(('{0,-34} {1,-40} {2,4}  blocked' -f $label, $path, $code))
    }
}

function PostEnroll($session, [string]$maHV, [string]$maLop, [string]$label) {
    $page = Invoke-WebRequest -Uri "$base/enrollment" -WebSession $session -UseBasicParsing
    $token = [regex]::Match($page.Content, 'name="_token" value="([^"]+)"').Groups[1].Value
    $body = @{ _token = $token; MaHV = $maHV; MaLop = $maLop }
    $r = Invoke-WebRequest -Uri "$base/enrollment" -Method Post -Body $body -WebSession $session -UseBasicParsing -MaximumRedirection 5
    $ok = $r.Content.Contains('alert ok')
    $err = $r.Content.Contains('alert error')
    $out.Add(('{0,-34} {1,-40} {2,4}  flash: ok={3} error={4}' -f $label, 'POST /enrollment', [int]$r.StatusCode, $ok, $err))
    return $r
}

$admin = Login 'admin' '123'
$out.Add("LOGIN admin => status=$($admin.Status)")
$as = $admin.Session
Check $as 'Admin dashboard' '/' 'role-admin' | Out-Null
Check $as 'Admin schedule' '/academic/schedule' 'week-day' | Out-Null
Check $as 'Admin schedule next week' ('/academic/schedule?week=' + (Get-Date).AddDays(7).ToString('yyyy-MM-dd')) 'class="session"' | Out-Null
Check $as 'Admin schedule prev week' ('/academic/schedule?week=' + (Get-Date).AddDays(-7).ToString('yyyy-MM-dd')) 'week-day' | Out-Null
Check $as 'Admin schedule bad week' '/academic/schedule?week=khong-phai-ngay' 'week-day' | Out-Null
Check $as 'Admin grades' '/academic/grades' 'role-admin' | Out-Null
Check $as 'Admin grades class' '/academic/grades?class=TCB01' 'academic/grades' | Out-Null
Check $as 'Admin grades q filter' ('/academic/grades?class=TCB01' + '&q=HV01') 'academic/grades' | Out-Null
Check $as 'Admin attendance' '/academic/attendance' 'academic/attendance' | Out-Null
Check $as 'Admin enrollment empty' '/enrollment' 'enrollment' | Out-Null
Check $as 'Admin enrollment search' '/enrollment?q=HV01' '/enrollment?student=' | Out-Null
Check $as 'Admin enrollment student' '/enrollment?student=HV01' 'name="MaLop"' | Out-Null
Check $as 'Admin enrollment skill KN03' ('/enrollment?student=HV01' + '&skill=KN03') 'TCB02' | Out-Null
Check $as 'Admin enrollment skill KN01' ('/enrollment?student=HV01' + '&skill=KN01') 'TA02' | Out-Null
Check $as 'Admin finance' '/finance' 'finance/receipt' | Out-Null
Check $as 'Admin finance debt' '/finance?debt=1' 'finance/pay' | Out-Null
Check $as 'Admin data listing' '/data/HocVien' 'data/HocVien' | Out-Null
Check $as 'BuoiHoc data read-only' '/data/BuoiHoc' 'alert ok' | Out-Null
Check $as 'Admin class detail' '/class/TCB01' 'TCB01' | Out-Null
Check $as 'Admin accounts' '/accounts' 'accounts/toggle' | Out-Null
Check $as 'Admin health' '/health' 'Nhật ký đăng nhập' | Out-Null
Check $as 'Admin graph' '/graph' '<svg' | Out-Null

$fin = Check $as 'Admin finance receipts' '/finance' '/finance/receipt/'
$teacherReceipt = '/finance'
if ($fin) {
    $m = [regex]::Match($fin.Content, '/finance/receipt/([^"]+)"')
    if ($m.Success) {
        $rid = $m.Groups[1].Value
        $teacherReceipt = '/finance/receipt/' + $rid
        $out.Add("RECEIPT id=$rid")
        Check $as 'Admin receipt print' $teacherReceipt 'receipt-total' | Out-Null
    }
}
Check $as 'Admin receipt 404' '/finance/receipt/KHONGCO' 'Forbidden' | Out-Null

$docker = 'C:\Program Files\Docker\Docker\resources\bin\docker.exe'
function CountEnrolls {
    $raw = & $docker compose exec -T mongo mongosh --quiet QuanLyTrungTam --eval "db.DangKy.countDocuments({})" 2>&1
    return ($raw | Out-String).Trim()
}
$before = CountEnrolls
PostEnroll $as 'HV01' 'TCB01' 'Enroll duplicate (blocked)' | Out-Null
PostEnroll $as 'KHONGCO' 'TCB02' 'Enroll bad student (blocked)' | Out-Null
$after = CountEnrolls
$out.Add("DANGKY count before=$before after=$after (must be equal)")

$gv = Login 'GV01' '123'
$out.Add("LOGIN GV01 => status=$($gv.Status)")
$gs = $gv.Session
Check $gs 'Teacher dashboard' '/' 'role-teacher' | Out-Null
Check $gs 'Teacher weekly timetable' '/academic/schedule' 'week-day' | Out-Null
Check $gs 'Teacher grades' '/academic/grades' 'role-teacher' | Out-Null
Check $gs 'Teacher attendance' '/academic/attendance' 'academic/attendance' | Out-Null
Blocked $gs 'Teacher session board' '/schedule'
Blocked $gs 'Teacher finance' '/finance'
Blocked $gs 'Teacher receipt' $teacherReceipt
Blocked $gs 'Teacher PhongHoc' '/data/PhongHoc'
Blocked $gs 'Teacher NhanSu' '/data/NhanSu'
Blocked $gs 'Teacher enrollment' '/enrollment'
Blocked $gs 'Teacher tuition export' '/export/tuition'
MenuAbsent $gs 'Teacher menu cleanup' '/' @('href="/finance"', 'href="/schedule"', 'href="/data/PhongHoc"', 'href="/data/NhanSu"')

$hv = Login 'HV01' '123'
$out.Add("LOGIN HV01 => status=$($hv.Status)")
$hs = $hv.Session
Check $hs 'Student dashboard' '/' 'role-student' | Out-Null
Check $hs 'Student schedule' '/academic/schedule' 'week-day' | Out-Null
Check $hs 'Student grades' '/academic/grades' 'role-student' | Out-Null
Check $hs 'Student attendance' '/academic/attendance' 'academic/attendance' | Out-Null
Check $hs 'Student finance' '/finance' 'finance' | Out-Null
Check $hs 'Student receipt scoped' $teacherReceipt '' | Out-Null
Check $hs 'Student enrollment 403' '/enrollment' 'Forbidden' | Out-Null
Check $hs 'Student graph other class blocked' '/graph?q=TA02' '' | Out-Null
Check $hs 'Student graph self' '/graph?q=HV01' '<svg' | Out-Null

$gv16 = Login 'GV16' '123'
$out.Add("LOGIN GV16 => status=$($gv16.Status)")
$gv16s = $gv16.Session
Check $gv16s 'Teacher dashboard' '/' 'role-teacher' | Out-Null
Check $gv16s 'Teacher timesheet' '/timesheet' 'timesheet' | Out-Null
Check $gv16s 'Teacher attendance' '/academic/attendance' 'academic/attendance' | Out-Null

$anon = New-Object Microsoft.PowerShell.Commands.WebRequestSession
Check $anon 'Anonymous finance -> login' '/finance' 'name="username"' | Out-Null

$out -join "`r`n" | Out-File -Encoding utf8 (Join-Path $PSScriptRoot '_smoke.txt')
Write-Output 'done'
