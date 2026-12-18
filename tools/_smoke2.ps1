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
    return @{ Session = $s; Status = [int]$p.StatusCode; Final = $p.BaseResponse.RequestMessage.RequestUri.AbsolutePath }
}

function Check($session, [string]$label, [string]$path, [string]$marker) {
    try {
        $r = Invoke-WebRequest -Uri ($base + $path) -WebSession $session -UseBasicParsing -MaximumRedirection 5
        $status = [int]$r.StatusCode
        $found = if ($marker) { $r.Content.Contains($marker) } else { $true }
        $out.Add(('{0,-34} {1,-42} {2,4}  {3} [{4}]' -f $label, $path, $status, $(if ($found) { 'OK     ' } else { 'MISSING' }), $marker))
        return $r
    } catch {
        $code = if ($_.Exception.Response) { [int]$_.Exception.Response.StatusCode } else { 0 }
        $out.Add(('{0,-34} {1,-42} {2,4}  blocked' -f $label, $path, $code))
        return $null
    }
}

$admin = Login 'admin' '123'
$out.Add("LOGIN admin => status=$($admin.Status) final=$($admin.Final)")
$as = $admin.Session
Check $as 'Admin dashboard' '/' 'role-admin' | Out-Null
Check $as 'Admin schedule' '/academic/schedule' 'week-day' | Out-Null
Check $as 'Admin schedule next' ('/academic/schedule?week=' + (Get-Date).AddDays(7).ToString('yyyy-MM-dd')) 'session' | Out-Null
Check $as 'Admin schedule prev' ('/academic/schedule?week=' + (Get-Date).AddDays(-7).ToString('yyyy-MM-dd')) 'week-day' | Out-Null
Check $as 'Admin grades' '/academic/grades' 'role-admin' | Out-Null
Check $as 'Admin grades class' '/academic/grades?class=TCB01' 'grades' | Out-Null
Check $as 'Admin grades q filter' ('/academic/grades?class=TCB01' + '&q=zzz') 'grades' | Out-Null
Check $as 'Admin attendance' '/academic/attendance' 'academic/attendance' | Out-Null
Check $as 'Admin enrollment (empty)' '/enrollment' 'enrollment' | Out-Null
Check $as 'Admin enrollment search' '/enrollment?q=HV01' 'candidate' | Out-Null
Check $as 'Admin enrollment student' '/enrollment?student=HV01' 'name="MaLop"' | Out-Null
Check $as 'Admin enrollment skill' '/enrollment?student=HV01&skill=TCB' 'name="MaLop"' | Out-Null
Check $as 'Admin finance' '/finance' 'finance/receipt' | Out-Null
Check $as 'Admin finance debt' '/finance?debt=1' 'finance/pay' | Out-Null
Check $as 'Admin data listing' '/data/HocVien' 'data/HocVien' | Out-Null
Check $as 'Admin class detail' '/class/TCB01' 'TCB01' | Out-Null
Check $as 'Admin accounts' '/accounts' 'accounts/toggle' | Out-Null
Check $as 'Admin health' '/health' 'Nhật ký đăng nhập' | Out-Null
Check $as 'Admin graph' '/graph' '<svg' | Out-Null

$fin = Check $as 'Admin finance (receipts)' '/finance' '/finance/receipt/'
if ($fin) {
    $m = [regex]::Match($fin.Content, '/finance/receipt/([^"]+)"')
    if ($m.Success) {
        $rid = $m.Groups[1].Value
        $out.Add("RECEIPT id=$rid")
        Check $as 'Admin receipt' ('/finance/receipt/' + $rid) 'receipt-total' | Out-Null
    }
}
Check $as 'Admin receipt 404' '/finance/receipt/KHONGCO' 'KHONGCO' | Out-Null

$gv = Login 'GV01' '123'
$out.Add("LOGIN GV01 => status=$($gv.Status) final=$($gv.Final)")
$gs = $gv.Session
Check $gs 'Teacher dashboard' '/' 'role-teacher' | Out-Null
Check $gs 'Teacher schedule' '/academic/schedule' 'week-day' | Out-Null
Check $gs 'Teacher grades' '/academic/grades' 'role-teacher' | Out-Null
Check $gs 'Teacher attendance' '/academic/attendance' 'academic/attendance' | Out-Null
Check $gs 'Teacher finance (expect 403)' '/finance' 'Forbidden' | Out-Null
Check $gs 'Teacher enrollment 403' '/enrollment' 'Forbidden' | Out-Null

$hv = Login 'HV01' '123'
$out.Add("LOGIN HV01 => status=$($hv.Status) final=$($hv.Final)")
$hs = $hv.Session
Check $hs 'Student dashboard' '/' 'role-student' | Out-Null
Check $hs 'Student schedule' '/academic/schedule' 'week-day' | Out-Null
Check $hs 'Student grades' '/academic/grades' 'role-student' | Out-Null
Check $hs 'Student attendance' '/academic/attendance' 'academic/attendance' | Out-Null
Check $hs 'Student finance' '/finance' 'finance' | Out-Null
Check $hs 'Student enrollment 403' '/enrollment' 'Forbidden' | Out-Null

$anon = New-Object Microsoft.PowerShell.Commands.WebRequestSession
Check $anon 'Anonymous finance -> login' '/finance' 'name="username"' | Out-Null

$out -join "`r`n" | Out-File -Encoding utf8 (Join-Path $PSScriptRoot '_smoke.txt')
Write-Output 'done'
