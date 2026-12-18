$ErrorActionPreference = 'Continue'
$ProgressPreference = 'SilentlyContinue'
$base = 'http://127.0.0.1:8000'
$docker = 'C:\Program Files\Docker\Docker\resources\bin\docker.exe'
$out = New-Object System.Collections.Generic.List[string]
$fail = 0

function Assert($label, $ok, $detail = '') {
    if ($ok) { $out.Add(('PASS  {0,-46} {1}' -f $label, $detail)) }
    else { $script:fail++; $out.Add(('FAIL  {0,-46} {1}' -f $label, $detail)) }
}

function Login([string]$user, [string]$pass) {
    $s = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    $r = Invoke-WebRequest -Uri "$base/login" -WebSession $s -UseBasicParsing
    $token = [regex]::Match($r.Content, 'name="_token" value="([^"]+)"').Groups[1].Value
    Invoke-WebRequest -Uri "$base/login" -Method Post -Body @{ _token = $token; username = $user; password = $pass } -WebSession $s -UseBasicParsing | Out-Null
    return $s
}

function Token($session, [string]$path) {
    $r = Invoke-WebRequest -Uri ($base + $path) -WebSession $session -UseBasicParsing
    return [regex]::Match($r.Content, 'name="_token" value="([^"]+)"').Groups[1].Value
}

function Page($session, [string]$path) {
    try {
        $r = Invoke-WebRequest -Uri ($base + $path) -WebSession $session -UseBasicParsing -MaximumRedirection 5
        return @{ code = [int]$r.StatusCode; body = $r.Content }
    } catch {
        $code = if ($_.Exception.Response) { [int]$_.Exception.Response.StatusCode } else { 0 }
        return @{ code = $code; body = '' }
    }
}

function PostForm($session, [string]$path, [string]$body) {
    try {
        $r = Invoke-WebRequest -Uri ($base + $path) -Method Post -Body $body -ContentType 'application/x-www-form-urlencoded' -WebSession $session -UseBasicParsing -MaximumRedirection 5
        return @{ code = [int]$r.StatusCode; body = $r.Content }
    } catch {
        $code = if ($_.Exception.Response) { [int]$_.Exception.Response.StatusCode } else { 0 }
        return @{ code = $code; body = '' }
    }
}

function Flash([string]$html) {
    $m = [regex]::Match($html, '<div class="alert (ok|error)">(.*?)</div>', 'Singleline')
    return @{ class = $m.Groups[1].Value; text = $m.Groups[2].Value.Trim() }
}

function Mongo([string]$js) {
    $tmp = Join-Path $env:TEMP 'mc_smoke4.js'
    [System.IO.File]::WriteAllText($tmp, $js, (New-Object System.Text.UTF8Encoding($false)))
    & $docker compose cp $tmp 'mongo:/tmp/smoke4.js' 2>&1 | Out-Null
    $res = (& $docker compose exec -T mongo mongosh --quiet QuanLyTrungTam --file /tmp/smoke4.js 2>&1 | Out-String).Trim()
    Remove-Item -LiteralPath $tmp -Force
    return $res
}

function Cypher([string]$query) {
    $tmp = Join-Path $env:TEMP 'mc_smoke4.cql'
    [System.IO.File]::WriteAllText($tmp, $query + "`n", (New-Object System.Text.UTF8Encoding($false)))
    & $docker compose cp $tmp 'neo4j:/tmp/smoke4.cql' 2>&1 | Out-Null
    $res = (& $docker compose exec -T neo4j cypher-shell -u neo4j -p mathcenter-demo -f /tmp/smoke4.cql 2>&1 | Out-String).Trim()
    Remove-Item -LiteralPath $tmp -Force
    return $res
}

$fixture = @'
db.DangKy.deleteMany({MaLop:"LH99"});
db.DangKyKhoaHoc.deleteMany({MaDangKyKhoa:{$in:["DKKHT99","DKKHT98"]}});
db.LopHoc.deleteMany({MaLop:"LH99"});
db.KyNang.deleteMany({MaKyNang:"KN99"});
db.ThongBao.deleteMany({LienKet:"/class/LH99"});
db.ThongBao.deleteMany({TieuDe:"Đơn đăng ký khoá học chưa được duyệt",MaNguoiDung:"HV48"});
db.KyNang.insertOne({_id:"KN99",MaKyNang:"KN99",TenKyNang:"Khoá kiểm thử v1.6",ChuyenNganh:"Toán",HinhThuc:"Offline",SoBuoi:4,DonGia:100000,TrangThai:"Hoạt động",MoTa:"Fixture tools/_smoke4.ps1",Demo:true});
db.LopHoc.insertOne({_id:"LH99",MaLop:"LH99",TenLop:"Lớp kiểm thử",MaKyNang:"KN99",MaGiaoVien:"GV01",MaPhong:"P01",ThuTrongTuan:[8],GioBatDau:"20:00",GioKetThuc:"21:00",NgayBatDau:new Date(),NgayKetThuc:new Date(Date.now()+30*86400000),SiSoToiDa:10,TrangThai:"Đang tuyển sinh",Thu:"CN · 20:00–21:00",Demo:true});
db.DangKyKhoaHoc.insertOne({_id:"DKKHT99",MaDangKyKhoa:"DKKHT99",MaHV:"HV49",HoTen:"Kiểm thử",MaKyNang:"KN99",TrangThai:"Chờ xếp lớp",MaLop:null,NgayDangKy:new Date(),GhiChu:"",PhanHoi:"",NguoiXuLy:"",XuLyLuc:null,Demo:true});
db.DangKyKhoaHoc.insertOne({_id:"DKKHT98",MaDangKyKhoa:"DKKHT98",MaHV:"HV48",HoTen:"Kiểm thử",MaKyNang:"KN99",TrangThai:"Chờ xếp lớp",MaLop:null,NgayDangKy:new Date(),GhiChu:"",PhanHoi:"",NguoiXuLy:"",XuLyLuc:null,Demo:true});
print("fixture-ready")
'@

$cleanup = @'
var d=db.DangKy.findOne({MaLop:"LH99",MaHV:"HV49"});
if(d){ db.AuditLog.deleteMany({Collection:"DangKy",MaBanGhi:d.MaDangKy}); }
db.DangKy.deleteMany({MaLop:"LH99"});
db.DangKyKhoaHoc.deleteMany({MaDangKyKhoa:{$in:["DKKHT99","DKKHT98"]}});
db.LopHoc.deleteMany({MaLop:"LH99"});
db.KyNang.deleteMany({MaKyNang:"KN99"});
db.ThongBao.deleteMany({LienKet:"/class/LH99"});
db.ThongBao.deleteMany({TieuDe:"Đơn đăng ký khoá học chưa được duyệt",MaNguoiDung:"HV48"});
db.AuditLog.deleteMany({MaBanGhi:{$in:["DKKHT99","DKKHT98","LH99","KN99"]}});
db.HocVien.updateOne({MaHV:"HV49"},{$set:{TrangThai:"Đang học"}});
print("DangKy="+db.DangKy.countDocuments({}));
print("DKKH="+db.DangKyKhoaHoc.countDocuments({}));
'@

$out.Add('=== SMOKE4 — học viên tự đăng ký khoá học & duyệt xếp lớp ===')
$out.Add((Mongo $fixture))
Cypher "MATCH (n:LopHoc {maLop:'LH99'}) DETACH DELETE n" | Out-Null
Cypher "MATCH (n:KyNang {maKyNang:'KN99'}) DETACH DELETE n" | Out-Null

$admin = Login 'admin' '123'
$courses = Page $admin '/courses?q=KN99'
Assert 'Admin xem danh mục khoá (lọc KN99)' ($courses.code -eq 200 -and $courses.body.Contains('Khoá kiểm thử v1.6')) "code=$($courses.code)"
$queue = Page $admin '/enrollment/requests'
Assert 'Admin thấy hàng đợi đơn đăng ký' ($queue.code -eq 200 -and $queue.body.Contains('DKKHT99') -and $queue.body.Contains('Ghi danh cả nhóm')) "code=$($queue.code)"

$token = Token $admin '/enrollment/requests'
$assign = PostForm $admin '/enrollment/requests/assign' "_token=$token&MaLop=LH99&ids[]=DKKHT99"
$flash = Flash $assign.body
Assert 'Ghi danh cả nhóm vào lớp LH99' ($assign.code -eq 200 -and $flash.class -eq 'ok' -and $flash.text.Contains('1/1')) $flash.text
$reg = Mongo 'print(db.DangKyKhoaHoc.countDocuments({MaDangKyKhoa:"DKKHT99",TrangThai:"Đã xếp lớp",MaLop:"LH99"})===1?"ok":"bad")'
Assert 'Đơn DKKHT99 → Đã xếp lớp LH99' ($reg -eq 'ok') "status=$reg"
$fee = Mongo 'const d=db.DangKy.findOne({MaLop:"LH99",MaHV:"HV49"}); print(d ? d.HocPhiLop : "none")'
Assert 'Phiếu ghi danh tự tính học phí 400000' ($fee -eq '400000') "HocPhiLop=$fee"

$notify = PostForm $admin '/enrollment/requests/notify' "_token=$token&MaLop=LH99&GhiChu=Mang%20s%C3%A1ch%20b%C3%A0i%20t%E1%BA%ADp"
$nflash = Flash $notify.body
Assert 'Gửi lịch khai giảng lớp LH99' ($notify.code -eq 200 -and $nflash.class -eq 'ok' -and $nflash.text.Contains('1 học viên')) $nflash.text

$hv49 = Login 'HV49' '123'
$inbox = Page $hv49 '/notifications'
Assert 'HV49 nhận thông báo lịch khai giảng' ($inbox.code -eq 200 -and $inbox.body.Contains('khai giảng') -and $inbox.body.Contains('/class/LH99')) "code=$($inbox.code)"
$mine = Page $hv49 '/courses'
Assert 'HV49 thấy lớp LH99 trong đơn của tôi' ($mine.code -eq 200 -and $mine.body.Contains('Đã xếp lớp') -and $mine.body.Contains('/class/LH99')) "code=$($mine.code)"


$reject = PostForm $admin '/enrollment/requests/reject' "_token=$token&id=DKKHT98&lyDo=Thi%E1%BA%BFu%20h%E1%BB%93%20s%C6%A1"
$rflash = Flash $reject.body
Assert 'Từ chối đơn DKKHT98 kèm lý do' ($reject.code -eq 200 -and $rflash.class -eq 'ok') $rflash.text
$rej = Mongo 'print(db.DangKyKhoaHoc.countDocuments({MaDangKyKhoa:"DKKHT98",TrangThai:"Từ chối",PhanHoi:"Thiếu hồ sơ"})===1?"ok":"bad")'
Assert 'Đơn DKKHT98 → Từ chối + phản hồi' ($rej -eq 'ok') "status=$rej"
$hv48 = Login 'HV48' '123'
$inbox48 = Page $hv48 '/notifications'
Assert 'HV48 nhận thông báo bị từ chối' ($inbox48.code -eq 200 -and $inbox48.body.Contains('chưa được duyệt')) "code=$($inbox48.code)"

$health = Page $admin '/health'
Assert 'Trang tình trạng có bảng đơn đăng ký' ($health.code -eq 200 -and $health.body.Contains('Đơn đăng ký khoá')) "code=$($health.code)"
$dash = Page $admin '/'
Assert 'Dashboard admin có thẻ đơn chờ' ($dash.code -eq 200 -and $dash.body.Contains('Đơn chờ xếp lớp')) "code=$($dash.code)"
$preset = Page $admin '/data/LopHoc?khoa=KN99'
Assert 'Tạo lớp điền sẵn khoá KN99' ($preset.code -eq 200 -and $preset.body.Contains('Điền sẵn từ trang đơn đăng ký')) "code=$($preset.code)"

$hvQueue = Page $hv49 '/enrollment/requests'
Assert 'Học viên bị chặn trang duyệt đơn' ($hvQueue.code -eq 403) "code=$($hvQueue.code)"
$hvToken = Token $hv49 '/courses'
$hvAssign = PostForm $hv49 '/enrollment/requests/assign' "_token=$hvToken&MaLop=LH99&ids[]=DKKHT99"
Assert 'Học viên bị chặn xếp lớp (403)' ($hvAssign.code -eq 403) "code=$($hvAssign.code)"
$gv = Login 'GV01' '123'
$gvToken = Token $gv '/courses'
$gvReg = PostForm $gv '/courses/register' "_token=$gvToken&MaKyNang=KN01"
Assert 'Giáo viên không tự đăng ký khoá (403)' ($gvReg.code -eq 403) "code=$($gvReg.code)"
$gvQueue = Page $gv '/enrollment/requests'
Assert 'Giáo viên không vào trang duyệt (403)' ($gvQueue.code -eq 403) "code=$($gvQueue.code)"

$out.Add('--- Dọn fixture ---')
$out.Add((Mongo $cleanup))
Cypher "MATCH (n:LopHoc {maLop:'LH99'}) DETACH DELETE n" | Out-Null
Cypher "MATCH (n:KyNang {maKyNang:'KN99'}) DETACH DELETE n" | Out-Null
$left = Mongo 'print("KN99="+db.KyNang.countDocuments({MaKyNang:"KN99"})+" LH99="+db.LopHoc.countDocuments({MaLop:"LH99"})+" testReg="+db.DangKyKhoaHoc.countDocuments({MaDangKyKhoa:{$in:["DKKHT99","DKKHT98"]}}))'
Assert 'Fixture đã được dọn sạch' ($left.Contains('KN99=0') -and $left.Contains('LH99=0') -and $left.Contains('testReg=0')) $left

$result = if ($fail -eq 0) { 'ALL PASS' } else { "$fail FAIL" }
$out.Add("=== RESULT: $result ===")
$out -join "`r`n" | Out-File -Encoding utf8 (Join-Path $PSScriptRoot '_smoke4.txt')
Write-Output "fail=$fail"
Write-Output 'done'

