$ErrorActionPreference = 'Continue'
$base = 'http://127.0.0.1:8000'
$tmp = Join-Path $env:TEMP 'mathcenter-smoke'
New-Item -ItemType Directory -Force -Path $tmp | Out-Null
$out = Join-Path $tmp 'body.html'

function Fetch($jar, $path) {
    curl.exe -s -b $jar -c $jar -o $out "$base$path" | Out-Null
    return [IO.File]::ReadAllText($out, [Text.Encoding]::UTF8)
}

function Login($user, $pass, $jar) {
    $page = Fetch $jar '/login'
    $m = [regex]::Match($page, 'name="_token" value="([^"]+)"')
    if (-not $m.Success) { return 'NO_TOKEN' }
    $token = $m.Groups[1].Value
    return curl.exe -s -o NUL -w '%{http_code}' -b $jar -c $jar --data-urlencode "_token=$token" --data-urlencode "username=$user" --data-urlencode "password=$pass" "$base/login"
}

function Token($jar, $path) {
    $html = Fetch $jar $path
    $m = [regex]::Match($html, 'name="_token" value="([^"]+)"')
    if ($m.Success) { return $m.Groups[1].Value }
    return ''
}

function Check($jar, $path, $expect) {
    $body = Fetch $jar $path
    $code = curl.exe -s -o NUL -w '%{http_code}' -b $jar "$base$path"
    if ($code -ne '200') { Write-Host ("[{0}] {1} -> HTTP {0}" -f $code, $path); return }
    if ($body.Contains($expect)) { Write-Host ("[200] {0,-46} OK" -f $path) }
    else { Write-Host ("[200] {0,-46} FAIL (thiếu: {1})" -f $path, $expect) }
}

$scenarios = @(
    @{ user = 'admin'; pass = '123'; jar = "$tmp\admin.txt"; pages = @(
        @('/', 'Doanh thu theo tháng'),
        @('/data/HocVien', 'Học viên'),
        @('/data/LopHoc', 'Lớp học'),
        @('/data/DangKy', 'Ghi danh'),
        @('/data/NhanSu', 'Nhân sự'),
        @('/data/KyNang', 'Khóa học'),
        @('/data/PhongHoc', 'Phòng học'),
        @('/data/ThanhToan', 'Học phí'),
        @('/class/TA01', 'Thông tin lớp'),
        @('/academic/attendance?class=TA01', 'Điểm danh lớp'),
        @('/academic/grades?class=TA01', 'Sổ điểm lớp'),
        @('/finance', 'Công nợ theo phiếu ghi danh'),
        @('/accounts', 'Quản lý tài khoản'),
        @('/health', 'Tình trạng dữ liệu'),
        @('/graph', 'Đồ thị quan hệ'),
        @('/profile', 'Đổi mật khẩu')
    ) },
    @{ user = 'GV01'; pass = '123'; jar = "$tmp\gv.txt"; pages = @(
        @('/', 'Lịch dạy'),
        @('/academic/attendance?class=TCB01', 'Điểm danh lớp TCB01'),
        @('/academic/grades?class=TCB01', 'Sổ điểm lớp TCB01'),
        @('/data/HocVien', 'Học viên'),
        @('/class/TCB01', 'Thông tin lớp'),
        @('/academic/schedule', 'Lịch dạy')
    ) },
    @{ user = 'HV01'; pass = '123'; jar = "$tmp\hv.txt"; pages = @(
        @('/', 'Học phí của tôi'),
        @('/academic/grades', 'Kết quả học tập của tôi'),
        @('/academic/attendance', 'Lịch sử điểm danh'),
        @('/finance', 'Học phí'),
        @('/data/LopHoc', 'Lớp học')
    ) }
)

foreach ($scenario in $scenarios) {
    Write-Host "`n=== $($scenario.user) ==="
    Remove-Item -LiteralPath $scenario.jar -ErrorAction SilentlyContinue
    Write-Host ("login -> HTTP {0}" -f (Login $scenario.user $scenario.pass $scenario.jar))
    foreach ($page in $scenario.pages) { Check $scenario.jar $page[0] $page[1] }
}

Write-Host "`n=== Phân quyền (kỳ vọng 403) ==="
foreach ($case in @(
    @("$tmp\gv.txt", '/accounts'),
    @("$tmp\gv.txt", '/finance'),
    @("$tmp\gv.txt", '/schedule'),
    @("$tmp\gv.txt", '/data/PhongHoc'),
    @("$tmp\gv.txt", '/data/NhanSu'),
    @("$tmp\hv.txt", '/accounts'),
    @("$tmp\hv.txt", '/health'),
    @("$tmp\gv.txt", '/academic/grades?class=TA01')
)) {
    $code = curl.exe -s -o NUL -w '%{http_code}' -b $case[0] "$base$($case[1])"
    Write-Host ("[{0}] {1}" -f $code, $case[1])
}
