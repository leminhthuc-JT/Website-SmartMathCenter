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
        $out.Add(('{0,-42} {1} {2,4}  marker="{3}" {4}' -f $label, $path, $status, $marker, $(if ($found) { 'OK' } else { 'MISSING' })))
        return $r
    } catch {
        $code = if ($_.Exception.Response) { [int]$_.Exception.Response.StatusCode } else { 0 }
        $out.Add(('{0,-42} {1} {2,4}  (expect non-200)' -f $label, $path, $code))
        return $null
    }
}

$admin = Login 'admin' '123'
$out.Add("LOGIN admin => status=$($admin.Status) final=$($admin.Final)")
$as = $admin.Session
Check $as 'Admin dashboard' '/' 'Bảng điều khiển' | Out-Null
Check $as 'Admin schedule' '/academic/schedule' 'Thời khoá biểu tuần' | Out-Null
Check $as 'Admin schedule -next week' ('/academic/schedule?week=' + (Get-Date).AddDays(7).ToString('yyyy-MM-dd')) 'Buổi học' | Out-Null
Check $as 'Admin grades' '/academic/grades' 'Kết quả học tập' | Out-Null
Check $as 'Admin grades filter' '/academic/grades?class=TCB01&q=' 'Sổ điểm' | Out-Null
Check $as 'Admin attendance' '/academic/attendance' 'Điểm danh' | Out-Null
Check $as 'Admin enrollment (empty)' '/enrollment' 'Bước 1' | Out-Null
Check $as 'Admin enrollment search' '/enrollment?q=HV01' 'Kết quả tra cứu' | Out-Null
Check $as 'Admin enrollment student' '/enrollment?student=HV01' 'Học viên HV01' | Out-Null
Check $as 'Admin finance' '/finance' 'Công nợ theo phiếu ghi danh' | Out-Null
Check $as 'Admin finance debt only' '/finance?debt=1' 'Chỉ phiếu còn nợ' | Out-Null
Check $as 'Admin data listing' '/data/HocVien' 'Học viên' | Out-Null
Check $as 'Admin class detail' '/class/TCB01' 'TCB01' | Out-Null
Check $as 'Admin accounts' '/accounts' 'Tài khoản' | Out-Null
Check $as 'Admin health' '/health' 'Nhật ký đăng nhập' | Out-Null
Check $as 'Admin graph' '/graph' 'Neo4j' | Out-Null

$fin = Check $as 'Admin finance (receipt link)' '/finance' '/finance/receipt/'
if ($fin) {
    $m = [regex]::Match($fin.Content, '/finance/receipt/([^"]+)"')
    if ($m.Success) {
        $rid = $m.Groups[1].Value
        $out.Add("RECEIPT id=$rid")
        Check $as ('Admin receipt ' + $rid) ('/finance/receipt/' + $rid) 'Biên lai thu học phí' | Out-Null
    }
}
Check $as 'Admin receipt missing' '/finance/receipt/KHONGCO' 'Không tìm thấy' | Out-Null

$gv = Login 'GV01' '123'
$out.Add("LOGIN GV01 => status=$($gv.Status) final=$($gv.Final)")
$gs = $gv.Session
Check $gs 'Teacher schedule' '/academic/schedule' 'Lịch dạy của tôi' | Out-Null
Check $gs 'Teacher grades' '/academic/grades' 'Kết quả học tập' | Out-Null
Check $gs 'Teacher attendance' '/academic/attendance' 'Điểm danh' | Out-Null
Check $gs 'Teacher finance (expect 403)' '/finance' 'Forbidden' | Out-Null
Check $gs 'Teacher enrollment (403)' '/enrollment' '' | Out-Null

$hv = Login 'HV01' '123'
$out.Add("LOGIN HV01 => status=$($hv.Status) final=$($hv.Final)")
$hs = $hv.Session
Check $hs 'Student schedule' '/academic/schedule' 'Lịch học của tôi' | Out-Null
Check $hs 'Student grades' '/academic/grades' 'Kết quả học tập của tôi' | Out-Null
Check $hs 'Student attendance' '/academic/attendance' 'Lịch sử điểm danh của tôi' | Out-Null
Check $hs 'Student finance' '/finance' 'Học phí của tôi' | Out-Null
Check $hs 'Student enrollment (403)' '/enrollment' '' | Out-Null

$anon = New-Object Microsoft.PowerShell.Commands.WebRequestSession
Check $anon 'Anonymous redirects' '/finance' '' | Out-Null

$out -join "`r`n" | Out-File -Encoding utf8 (Join-Path $PSScriptRoot '_smoke.txt')
Write-Output 'done'
