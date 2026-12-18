$ErrorActionPreference = 'Continue'
$base = 'http://127.0.0.1:8000'
$tmp = Join-Path $env:TEMP 'mathcenter-smoke'
New-Item -ItemType Directory -Force -Path $tmp | Out-Null
$out = Join-Path $tmp 'post.html'

function Fetch($jar, $path) {
    curl.exe -s -b $jar -c $jar -o $out "$base$path" | Out-Null
    return [IO.File]::ReadAllText($out, [Text.Encoding]::UTF8)
}

function Login($user, $pass, $jar) {
    $page = Fetch $jar '/login'
    $token = [regex]::Match($page, 'name="_token" value="([^"]+)"').Groups[1].Value
    return curl.exe -s -o NUL -w '%{http_code}' -b $jar -c $jar --data-urlencode "_token=$token" --data-urlencode "username=$user" --data-urlencode "password=$pass" "$base/login"
}

function Post($jar, $path, $fields, $referer) {
    $token = [regex]::Match((Fetch $jar $referer), 'name="_token" value="([^"]+)"').Groups[1].Value
    $args = @('-s', '-L', '-o', $out, '-w', '%{http_code}', '-b', $jar, '-c', $jar, '--data-urlencode', "_token=$token")
    foreach ($key in $fields.Keys) { $args += @('--data-urlencode', "$key=$($fields[$key])") }
    $args += "$base$path"
    $code = & curl.exe @args
    return @{ code = $code; body = [IO.File]::ReadAllText($out, [Text.Encoding]::UTF8) }
}

function Show($label, $result, $expect) {
    $ok = $result.body.Contains($expect)
    Write-Host ("[{0}] {1,-40} {2}" -f $result.code, $label, $(if ($ok) { 'OK' } else { "FAIL (thiếu: $expect)" }))
}

Remove-Item -LiteralPath "$tmp\admin.txt", "$tmp\gv.txt" -ErrorAction SilentlyContinue
Login 'admin' '123' "$tmp\admin.txt" | Out-Null
Login 'GV01' '123' "$tmp\gv.txt" | Out-Null

Write-Host '=== Admin ghi dữ liệu ==='
$r = Post "$tmp\admin.txt" '/data/HocVien' @{
    HoTen = 'Học Viên Kiểm Thử'; SDT = '0999888777'; Email = 'kiemthu@mathcenter.vn'
    GioiTinh = 'Nam'; DiaChi = 'Quận 1, TP.HCM'; TrangThai = 'Đang học'
} '/data/HocVien'
Show 'thêm học viên' $r 'Đã thêm Học viên'
$newId = [regex]::Match($r.body, 'Học viên (HV\d+)').Groups[1].Value
Write-Host "   -> mã mới: $newId"

$r = Post "$tmp\admin.txt" '/data/HocVien' @{ HoTen = 'Thiếu SĐT'; SDT = '123' } '/data/HocVien'
Show 'chặn SĐT sai định dạng' $r 'phải bắt đầu bằng 0'

$r = Post "$tmp\admin.txt" '/data/LopHoc' @{
    MaLop = 'ZZ01'; TenLop = 'Lớp trùng lịch'; MaKyNang = 'KN03'; MaGiaoVien = 'GV01'
    MaPhong = 'P01'; 'ThuTrongTuan[]' = '2'; GioBatDau = '17:45'; GioKetThuc = '19:15'
    NgayBatDau = '2026-12-01'; SiSoToiDa = '10'
} '/data/LopHoc'
Show 'chặn trùng lịch phòng/GV' $r 'Trùng lịch'

$r = Post "$tmp\admin.txt" '/data/DangKy' @{ MaHV = $newId; MaLop = 'MTBT02'; TrangThai = 'Đang học' } '/data/DangKy'
Show 'ghi danh + tự tính học phí' $r 'Đã thêm Ghi danh'

$r = Post "$tmp\admin.txt" '/data/DangKy' @{ MaHV = $newId; MaLop = 'MTBT02'; TrangThai = 'Đang học' } '/data/DangKy'
Show 'chặn ghi danh trùng' $r 'đã ghi danh lớp này'

$financePage = Fetch "$tmp\admin.txt" '/finance'
$dangKy = [regex]::Match($financePage, 'name="MaDangKy"[\s\S]{0,4000}?<option value="(\d+)"').Groups[1].Value
Write-Host "   -> phiếu còn nợ: $dangKy"
$r = Post "$tmp\admin.txt" '/finance/pay' @{ MaDangKy = $dangKy; HinhThuc = 'Chuyển khoản'; GhiChu = 'Kiểm thử thu tiền' } '/finance'
Show 'thu học phí full' $r 'Đã thêm Học phí'

$r = Post "$tmp\admin.txt" '/finance/pay' @{ MaDangKy = $dangKy; HinhThuc = 'QR' } '/finance'
Show 'chặn thu lại khi đã đóng đủ' $r 'đã đóng đủ học phí'

$r = Post "$tmp\admin.txt" '/data/HocVien/status' @{ id = $newId; status = 'Bảo lưu' } '/data/HocVien'
Show 'đổi trạng thái học viên' $r 'Đã chuyển Học viên'

$r = Fetch "$tmp\admin.txt" '/accounts'
Write-Host ("[200] tài khoản tự tạo cho học viên mới  {0}" -f $(if ($r.Contains($newId)) { 'OK' } else { 'FAIL' }))

$r = Post "$tmp\admin.txt" '/accounts/toggle' @{ TenDangNhap = $newId } '/accounts'
Show 'khoá tài khoản' $r 'chuyển sang'
$r = Post "$tmp\admin.txt" '/accounts/toggle' @{ TenDangNhap = $newId } '/accounts'
Show 'mở khoá tài khoản' $r 'chuyển sang'
$r = Post "$tmp\admin.txt" '/accounts/reset' @{ TenDangNhap = $newId } '/accounts'
Show 'reset mật khẩu' $r 'về 123'

Write-Host '=== Giáo viên ghi điểm danh & điểm ==='
$today = (Get-Date).ToString('yyyy-MM-dd')
$r = Post "$tmp\gv.txt" '/academic/attendance' @{
    class = 'TCB01'; date = $today
    'entries[HV01][co_mat]' = '1'; 'entries[HV01][ly_do]' = ''
    'entries[HV10][co_mat]' = '0'; 'entries[HV10][ly_do]' = 'ốm'
} "/academic/attendance?class=TCB01"
Show 'lưu điểm danh' $r 'Đã lưu điểm danh'

$r = Post "$tmp\gv.txt" '/academic/grades' @{
    class = 'TCB01'
    'entries[HV01][diem_15p1]' = '8'; 'entries[HV01][diem_15p2]' = '9'
    'entries[HV01][diem_giua_ky]' = '7'; 'entries[HV01][diem_cuoi_ky]' = '8'
    'entries[HV01][ghi_chu]' = 'Kiểm thử tự động'
} '/academic/grades?class=TCB01'
Show 'lưu điểm (tự tính tổng kết)' $r 'Đã lưu điểm'

$r = Post "$tmp\gv.txt" '/academic/grades' @{
    class = 'TCB01'
    'entries[HV01][diem_15p1]' = '8'; 'entries[HV01][diem_15p2]' = '9'
    'entries[HV01][diem_giua_ky]' = '7'
} '/academic/grades?class=TCB01'
Show 'chặn thiếu đầu điểm' $r 'chưa nhập đủ 4 đầu điểm'

$r = Post "$tmp\gv.txt" '/data/HocVien' @{ HoTen = 'Hacker' } '/data/HocVien'
Write-Host ("[{0}] giáo viên POST /data/HocVien        {1}" -f $r.code, $(if ($r.code -eq '403') { 'OK (bị chặn)' } else { 'FAIL' }))
