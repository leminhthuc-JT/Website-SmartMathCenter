$ErrorActionPreference = 'Continue'
$ProgressPreference = 'SilentlyContinue'
$base = 'http://127.0.0.1:8000'
$docker = 'C:\Program Files\Docker\Docker\resources\bin\docker.exe'
$out = New-Object System.Collections.Generic.List[string]
$fail = 0
$since = (Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ')
$month = Get-Date -Format 'yyyy-MM'
$year = [int](Get-Date -Format 'yyyy')
$monthNo = [int](Get-Date -Format 'MM')
$label = 'Tháng ' + $monthNo + '/' + $year
$lastDay = [DateTime]::DaysInMonth($year, $monthNo)
$dueDay = [Math]::Min(28, $lastDay)
$due = $month + '-' + $dueDay.ToString('00')
$dueLabel = $dueDay.ToString('00') + '/' + $monthNo.ToString('00') + '/' + $year
$sessions = 0
for ($d = 1; $d -le $lastDay; $d++) {
    if ((Get-Date -Year $year -Month $monthNo -Day $d).DayOfWeek -eq 'Monday') { $sessions++ }
}
$invoiceAmount = $sessions * 100000
$remainingAmount = 1000000 - $invoiceAmount
$direct = [System.Uri]::EscapeDataString('Trực tiếp')

function Money([double]$value) {
    return ([string]::Format([System.Globalization.CultureInfo]::InvariantCulture, '{0:N0}', $value)).Replace(',', '.')
}
$invoiceMoney = Money $invoiceAmount
$remainingMoney = Money $remainingAmount

function Assert($label, $ok, $detail = '') {
    if ($ok) { $out.Add(('PASS  {0,-56} {1}' -f $label, $detail)) }
    else { $script:fail++; $out.Add(('FAIL  {0,-56} {1}' -f $label, $detail)) }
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
    $tmp = Join-Path $env:TEMP 'mc_smoke5.js'
    [System.IO.File]::WriteAllText($tmp, $js, (New-Object System.Text.UTF8Encoding($false)))
    & $docker compose cp $tmp 'mongo:/tmp/smoke5.js' 2>&1 | Out-Null
    $res = (& $docker compose exec -T mongo mongosh --quiet QuanLyTrungTam --file /tmp/smoke5.js 2>&1 | Out-String).Trim()
    Remove-Item -LiteralPath $tmp -Force
    return $res
}

$fixture = @'
var t = new Date();
var start = new Date(t.getFullYear(), t.getMonth(), 1);
var end = new Date(t.getFullYear(), t.getMonth() + 1, 0);
db.ThanhToan.deleteMany({ MaDangKy: { $in: ['DK98T','DK98U'] } });
db.GiaoDichTaiChinh.deleteMany({ NoiDung: /DK98T|DK98U/ });
db.PhieuThuThang.deleteMany({ MaKyNang: 'KN98' });
db.ThongBao.deleteMany({ NoiDung: /KN98|LH98|DK98T|DK98U/ });
db.AuditLog.deleteMany({ MaBanGhi: { $in: ['DK98T','DK98U','LH98','KN98'] } });
db.DangKy.deleteMany({ MaDangKy: { $in: ['DK98T','DK98U'] } });
db.LopHoc.deleteMany({ MaLop: 'LH98' });
db.KyNang.deleteMany({ MaKyNang: 'KN98' });
db.KyNang.insertOne({ _id:'KN98', MaKyNang:'KN98', TenKyNang:'Khoá kiểm thử học phí QR', ChuyenNganh:'Toán', HinhThuc:'Online', SoBuoi:10, DonGia:100000, MoTa:'Fixture tools/_smoke5.ps1', TrangThai:'Hoạt động', Demo:true });
db.LopHoc.insertOne({ _id:'LH98', MaLop:'LH98', TenLop:'Lớp kiểm thử QR', MaKyNang:'KN98', MaGiaoVien:'GV01', MaPhong:'P01', ThuTrongTuan:[2], GioBatDau:'18:00', GioKetThuc:'19:00', NgayBatDau:start, NgayKetThuc:end, SiSoToiDa:10, TrangThai:'Đang học', Thu:'T2 · 18:00–19:00', Demo:true });
db.DangKy.insertMany([
  { _id:'DK98T', MaDangKy:'DK98T', MaHV:'HV08', MaLop:'LH98', NgayDangKy:t, HocPhiLop:1000000, HinhThucThanhToan:'Online', TrangThai:'Đang học', Demo:true },
  { _id:'DK98U', MaDangKy:'DK98U', MaHV:'HV07', MaLop:'LH98', NgayDangKy:t, HocPhiLop:1000000, HinhThucThanhToan:'Online', TrangThai:'Đang học', Demo:true }
]);
print('fixture-ready');
'@

$cleanupTemplate = @'
var since = new Date('__SINCE__');
db.ThanhToan.deleteMany({ MaDangKy: { $in: ['DK98T','DK98U'] } });
db.GiaoDichTaiChinh.deleteMany({ NoiDung: /DK98T|DK98U/ });
db.PhieuThuThang.deleteMany({ MaKyNang: 'KN98' });
db.ThongBao.deleteMany({ TaoLuc: { $gte: since }, Loai: 'hocPhi' });
db.ThongBao.deleteMany({ NoiDung: /KN98|LH98|DK98T|DK98U/ });
db.AuditLog.deleteMany({ ThoiGian: { $gte: since }, HanhDong: { $in: ['Thanh toán QR','Xác nhận thanh toán','Đổi hình thức thanh toán','Tạo phiếu thu tháng'] } });
db.AuditLog.deleteMany({ MaBanGhi: { $in: ['DK98T','DK98U','LH98','KN98'] } });
db.DangKy.deleteMany({ MaDangKy: { $in: ['DK98T','DK98U'] } });
db.LopHoc.deleteMany({ MaLop: 'LH98' });
db.KyNang.deleteMany({ MaKyNang: 'KN98' });
print('DangKy=' + db.DangKy.countDocuments({}));
print('PhieuThuThang=' + db.PhieuThuThang.countDocuments({}));
print('ThanhToan=' + db.ThanhToan.countDocuments({}));
'@
$cleanup = $cleanupTemplate.Replace('__SINCE__', $since)

$out.Add('=== SMOKE5 — QR tự ghi nhận, xác nhận full & phiếu thu tháng ===')
$out.Add((Mongo $fixture))

# Payload VietQR: kiểm tra cấu trúc EMVCo và CRC16-CCITT
& $docker compose cp 'tools/_qr_payload.php' 'app:/app/tools/_qr_payload.php' 2>&1 | Out-Null
$payload = ((& $docker compose exec -T app php tools/_qr_payload.php 2>&1 | Out-String).Trim())
$crc = 0xFFFF
if ($payload.Length -gt 4) {
    $bytes = [System.Text.Encoding]::ASCII.GetBytes($payload.Substring(0, $payload.Length - 4))
    foreach ($b in $bytes) {
        $crc = $crc -bxor ([int]$b -shl 8)
        for ($i = 0; $i -lt 8; $i++) {
            if ($crc -band 0x8000) { $crc = (($crc -shl 1) -bxor 0x1021) } else { $crc = $crc -shl 1 }
            $crc = $crc -band 0xFFFF
        }
    }
}
$expectCrc = '{0:X4}' -f $crc
Assert 'Payload VietQR đúng cấu trúc + CRC16' ($payload.StartsWith('000201') -and $payload.Contains('5406500000') -and $payload.Contains('5303704') -and $payload.EndsWith($expectCrc)) "crc=$expectCrc len=$($payload.Length)"


$admin = Login 'admin' '123'
$finance = Page $admin '/finance'
Assert 'Admin mở trang học phí' ($finance.code -eq 200 -and $finance.body.Contains('Tạo phiếu thu theo tháng') -and $finance.body.Contains('Phiếu thu theo tháng') -and $finance.body.Contains('id="tao-phieu-thu"') -and $finance.body.Contains('href="/finance?billing=1#tao-phieu-thu"')) "code=$($finance.code)"
Assert 'Admin thấy bộ chọn Online/Trực tiếp' ($finance.body.Contains('name="HinhThucThanhToan"') -and $finance.body.Contains('Trực tiếp (offline)') -and $finance.body.Contains('form="confirm-')) ''
Assert 'Admin không còn nút Lưu hình thức' (-not $finance.body.Contains('Lưu hình thức') -and -not $finance.body.Contains('action="/finance/method"')) ''
Assert 'Admin không còn nút Xem mã QR ở công nợ' (-not $finance.body.Contains('data-phieu=""')) ''

$student = Login 'HV08' '123'
$studentFinance = Page $student '/finance'
Assert 'Học viên không còn bảng công nợ ghi danh' ($studentFinance.code -eq 200 -and -not $studentFinance.body.Contains('Công nợ theo phiếu ghi danh')) "code=$($studentFinance.code)"
Assert 'Học viên vẫn thấy phiếu thu theo tháng' ($studentFinance.body.Contains('Phiếu thu theo tháng')) ''

# Admin tạo phiếu thu theo tháng cho khoá KN98 (2 học viên)
$adminToken = Token $admin '/finance'
$create = PostForm $admin '/finance/monthly' "_token=$adminToken&month=$month&HanThanhToan=$due&MaKyNang%5B%5D=KN98"
$createFlash = Flash $create.body
Assert 'Admin tạo phiếu thu tháng + gửi thông báo' ($create.code -eq 200 -and $createFlash.class -eq 'ok' -and $createFlash.text.Contains('Đã tạo 2') -and $createFlash.text.Contains('gửi 2')) $createFlash.text

$invoiceTLine = Mongo ('const i=db.PhieuThuThang.findOne({Thang:"' + $month + '",MaDangKy:"DK98T"}); print(i ? i.Id + "|" + i.SoTien + "|" + i.SoBuoi + "|" + (i.TrangThai === "Chưa thanh toán" ? "unpaid" : "bad") + "|" + i.MaHV : "none")')
$parts = $invoiceTLine.Split('|')
$invoiceTId = if ($parts.Count -ge 5) { $parts[0] } else { '' }
Assert 'Phiếu tháng DK98T đúng số buổi × đơn giá' ($parts.Count -ge 5 -and $parts[3] -eq 'unpaid' -and $parts[4] -eq 'HV08' -and [int]$parts[2] -eq $sessions -and [double]$parts[1] -eq $invoiceAmount) $invoiceTLine
$invoiceULine = Mongo ('const i=db.PhieuThuThang.findOne({Thang:"' + $month + '",MaDangKy:"DK98U"}); print(i ? i.Id + "|" + i.SoTien + "|" + i.SoBuoi + "|" + (i.TrangThai === "Chưa thanh toán" ? "unpaid" : "bad") + "|" + i.MaHV : "none")')
$partsU = $invoiceULine.Split('|')
$invoiceUId = if ($partsU.Count -ge 5) { $partsU[0] } else { '' }
Assert 'Tạo phiếu tháng cho học viên thứ hai' ($partsU.Count -ge 5 -and $partsU[3] -eq 'unpaid' -and $partsU[4] -eq 'HV07' -and [double]$partsU[1] -eq $invoiceAmount) $invoiceULine

$studentNote = Mongo ('var n=db.ThongBao.findOne({MaNguoiDung:"HV08",TieuDe:"Học phí ' + $label + '"}); print(n ? n.NoiDung : "none")')
Assert 'Học viên nhận thông báo học phí tháng' ($studentNote.Contains($invoiceMoney) -and $studentNote.Contains($dueLabel)) $studentNote

$invoicePage = Page $student ("/finance?month=$month")
Assert 'Học viên thấy phiếu tháng + nút QR' ($invoicePage.code -eq 200 -and $invoicePage.body.Contains('#PTT') -and $invoicePage.body.Contains('Thanh toán QR') -and $invoicePage.body.Contains(('data-phieu="' + $invoiceTId + '"')) -and -not $invoicePage.body.Contains('Công nợ theo phiếu ghi danh')) "code=$($invoicePage.code) id=$invoiceTId"

$token = Token $student "/finance?month=$month"
$payInvoice = PostForm $student '/finance/qr-confirm' "_token=$token&MaDangKy=DK98T&MaPhieu=$invoiceTId"
$payFlash = Flash $payInvoice.body
Assert 'QR phiếu tháng tự ghi nhận Đã thanh toán' ($payInvoice.code -eq 200 -and $payFlash.class -eq 'ok' -and $payFlash.text.Contains('Đã ghi nhận thanh toán') -and $payFlash.text.Contains($invoiceMoney)) $payFlash.text
$invoiceState = Mongo ('const i=db.PhieuThuThang.findOne({Id:"' + $invoiceTId + '"}); const t=db.ThanhToan.findOne({MaDangKy:"DK98T",MaPhieu:"' + $invoiceTId + '"}); print((i.TrangThai === "Đã thanh toán" ? "paid" : "bad") + "|" + (i.ChoXacNhanQR === true ? "flag" : "noflag") + "|" + (t ? t.SoTienDong : "none") + "|" + (t ? t.HinhThuc : "none"))')
Assert 'Phiếu tháng + phiếu thu QR được ghi nhận' ($invoiceState -eq ("paid|noflag|" + $invoiceAmount + "|QR")) $invoiceState

$adminView = Page $admin ("/finance?month=$month")
Assert 'Admin thấy phiếu tháng đã thanh toán' ($adminView.code -eq 200 -and $adminView.body.Contains('Đã thanh toán') -and -not $adminView.body.Contains('Chờ đối soát QR')) ''
Assert 'Công nợ chỉ còn Đã đóng/Chưa đóng' ($adminView.code -eq 200 -and -not $adminView.body.Contains('Đóng một phần') -and $adminView.body.Contains('Chưa đóng')) ''
$adminNote = Mongo ('var a=db.TaiKhoan.findOne({TenDangNhap:"admin"}); const n=db.ThongBao.findOne({MaNguoiDung:a.MaNguoiDung,TieuDe:"Học viên thanh toán QR"}); print(n && n.NoiDung.includes("HV08") && n.NoiDung.includes("DK98T") && n.NoiDung.includes("' + $invoiceMoney + '") && n.NoiDung.includes("/2026") ? "ok" : "bad")')
Assert 'Admin nhận thông báo QR tự động' ($adminNote -eq 'ok') $adminNote

$dupInvoice = PostForm $student '/finance/qr-confirm' "_token=$token&MaDangKy=DK98T&MaPhieu=$invoiceTId"
$dupInvoiceFlash = Flash $dupInvoice.body
Assert 'Chặn xác nhận lại phiếu tháng đã thu' ($dupInvoiceFlash.class -eq 'error' -and $dupInvoiceFlash.text.Contains('đã được ghi nhận thanh toán')) $dupInvoiceFlash.text


# QR cho phần còn nợ của phiếu ghi danh (Online)
$payDebt = PostForm $student '/finance/qr-confirm' "_token=$token&MaDangKy=DK98T&MaPhieu="
$payDebtFlash = Flash $payDebt.body
Assert 'QR phiếu ghi danh tự ghi nhận còn nợ' ($payDebt.code -eq 200 -and $payDebtFlash.class -eq 'ok' -and $payDebtFlash.text.Contains('Đã ghi nhận thanh toán') -and $payDebtFlash.text.Contains($remainingMoney)) $payDebtFlash.text
$debtTState = Mongo 'const t=db.ThanhToan.find({MaDangKy:"DK98T"}).toArray(); const d=db.DangKy.findOne({MaDangKy:"DK98T"}); print(t.length + "|" + t.reduce((s,x)=>s+x.SoTienDong,0) + "|" + (d.ChoXacNhanQR === true ? "flag" : "noflag"))'
Assert 'Phiếu ghi danh đã đóng đủ sau QR' ($debtTState -eq '2|1000000|noflag') $debtTState
$dupDebt = PostForm $student '/finance/qr-confirm' "_token=$token&MaDangKy=DK98T&MaPhieu="
$dupDebtFlash = Flash $dupDebt.body
Assert 'Chặn xác nhận QR khi đã đóng đủ' ($dupDebtFlash.class -eq 'error' -and $dupDebtFlash.text.Contains('đã đóng đủ học phí')) $dupDebtFlash.text

# Admin chọn Trực tiếp + xác nhận full phiếu tháng của DK98U trong một thao tác
$adminToken = Token $admin '/finance'
$backEncoded = [System.Uri]::EscapeDataString('/finance?debt=1&q=LH98')
$cashInvoice = PostForm $admin '/finance/confirm-cash' "_token=$adminToken&MaDangKy=DK98U&MaPhieu=$invoiceUId&HinhThucThanhToan=$direct&back=$backEncoded"
$cashInvoiceFlash = Flash $cashInvoice.body
Assert 'Admin xác nhận full phiếu tháng + lưu Trực tiếp' ($cashInvoice.code -eq 200 -and $cashInvoiceFlash.class -eq 'ok' -and $cashInvoiceFlash.text.Contains('Đã ghi nhận thanh toán') -and $cashInvoiceFlash.text.Contains($invoiceMoney)) $cashInvoiceFlash.text
$invoiceUState = Mongo ('const d=db.DangKy.findOne({MaDangKy:"DK98U"}); const i=db.PhieuThuThang.findOne({Id:"' + $invoiceUId + '"}); const t=db.ThanhToan.findOne({MaDangKy:"DK98U",MaPhieu:"' + $invoiceUId + '"}); print((i.TrangThai === "Đã thanh toán" ? "paid" : "bad") + "|" + (t ? t.SoTienDong : "none") + "|" + (t && t.HinhThuc === "Tiền mặt" ? "cash" : "bad") + "|" + (d.HinhThucThanhToan === "Trực tiếp" ? "direct" : "bad"))')
Assert 'Phiếu tháng Trực tiếp chuyển Đã thanh toán' ($invoiceUState -eq ("paid|" + $invoiceAmount + "|cash|direct")) $invoiceUState

$offlinePage = Page $admin '/finance?debt=1&q=LH98'
Assert 'Phiếu Trực tiếp hiện nút Xác nhận' ($offlinePage.code -eq 200 -and $offlinePage.body.Contains('action="/finance/confirm-cash"') -and $offlinePage.body.Contains('>Xác nhận</button>') -and $offlinePage.body.Contains('Trực tiếp (offline)')) "code=$($offlinePage.code)"
Assert 'Phiếu Trực tiếp ẩn nút QR' (-not $offlinePage.body.Contains('data-dk="DK98U"')) ''

# Thu một phần phải bị chặn: chỉ thanh toán full phần còn nợ
$partial = PostForm $admin '/finance/pay' "_token=$adminToken&MaDangKy=DK98U&SoTienDong=100000&HinhThuc=Ti%E1%BB%81n%20m%E1%BA%B7t"
$partialFlash = Flash $partial.body
Assert 'Chặn thu một phần, chỉ nhận full' ($partialFlash.class -eq 'error' -and $partialFlash.text.Contains('full phần còn nợ') -and $partialFlash.text.Contains($remainingMoney)) $partialFlash.text

# Admin xác nhận full phần còn nợ của phiếu ghi danh DK98U
$cashDebt = PostForm $admin '/finance/confirm-cash' "_token=$adminToken&MaDangKy=DK98U&MaPhieu=&back=$backEncoded"
$cashDebtFlash = Flash $cashDebt.body
Assert 'Admin xác nhận full phiếu ghi danh' ($cashDebt.code -eq 200 -and $cashDebtFlash.class -eq 'ok' -and $cashDebtFlash.text.Contains('Đã ghi nhận thanh toán') -and $cashDebtFlash.text.Contains($remainingMoney) -and $cashDebtFlash.text.Contains('rời công nợ')) $cashDebtFlash.text
$debtUState = Mongo 'const t=db.ThanhToan.find({MaDangKy:"DK98U"}).toArray(); const d=db.DangKy.findOne({MaDangKy:"DK98U"}); print(t.length + "|" + t.reduce((s,x)=>s+x.SoTienDong,0) + "|" + (t.every(x=>x.HinhThuc === "Tiền mặt") ? "cash" : "bad") + "|" + (d.HinhThucThanhToan === "Trực tiếp" ? "direct" : "bad"))'
Assert 'Phiếu ghi danh Trực tiếp đã đóng đủ' ($debtUState -eq '2|1000000|cash|direct') $debtUState
$debtGone = Page $admin '/finance?debt=1&q=LH98'
Assert 'Phiếu đã thu biến mất khỏi công nợ' ($debtGone.code -eq 200 -and -not $debtGone.body.Contains('<td>#DK98U</td>') -and -not $debtGone.body.Contains('data-dk="DK98U"') -and $debtGone.body.Contains('Không có phiếu nào phù hợp')) "code=$($debtGone.code)"
$ledger = Mongo 'print(db.GiaoDichTaiChinh.countDocuments({NoiDung:/DK98T|DK98U/}))'
Assert 'Sổ quỹ ghi đủ 4 bút toán thu' ($ledger -eq '4') "ledger=$ledger"

$student2 = Login 'HV07' '123'
$student2Page = Page $student2 ("/finance?month=$month")
Assert 'Học viên Trực tiếp không thấy bảng công nợ' ($student2Page.code -eq 200 -and -not $student2Page.body.Contains('Công nợ theo phiếu ghi danh')) "code=$($student2Page.code)"
Assert 'Phiếu tháng Trực tiếp hiển thị đã thu, không QR' ($student2Page.body.Contains('Trực tiếp') -and $student2Page.body.Contains('Đã thanh toán') -and -not $student2Page.body.Contains('data-phieu="' + $invoiceUId + '"')) ''
$token2 = Token $student2 "/finance?month=$month"
$qrOffline = PostForm $student2 '/finance/qr-confirm' "_token=$token2&MaDangKy=DK98U&MaPhieu="
$qrOfflineFlash = Flash $qrOffline.body
Assert 'Chặn QR cho phiếu Trực tiếp' ($qrOfflineFlash.class -eq 'error' -and $qrOfflineFlash.text.Contains('thanh toán trực tiếp')) $qrOfflineFlash.text

$again = PostForm $admin '/finance/monthly' "_token=$adminToken&month=$month&HanThanhToan=$due&MaKyNang%5B%5D=KN98"
$againFlash = Flash $again.body
Assert 'Chạy lại không tạo trùng phiếu tháng' ($again.code -eq 200 -and $againFlash.class -eq 'ok' -and $againFlash.text.Contains('bỏ qua 2')) $againFlash.text

# Phân quyền
$steal = PostForm $student2 '/finance/qr-confirm' "_token=$token2&MaDangKy=DK98T&MaPhieu="
$stealFlash = Flash $steal.body
Assert 'Học viên khác không xác nhận hộ được' ($stealFlash.class -eq 'error' -and $stealFlash.text.Contains('Không tìm thấy phiếu ghi danh của bạn')) $stealFlash.text
$adminClaim = PostForm $admin '/finance/qr-confirm' "_token=$adminToken&MaDangKy=DK98T"
Assert 'Admin không dùng route xác nhận của học viên' ($adminClaim.code -eq 403) "code=$($adminClaim.code)"
$studentMethod = PostForm $student '/finance/method' "_token=$token&MaDangKy=DK98T&HinhThucThanhToan=Online"
Assert 'Học viên không đổi được hình thức thanh toán' ($studentMethod.code -eq 403) "code=$($studentMethod.code)"
$studentCash = PostForm $student '/finance/confirm-cash' "_token=$token&MaDangKy=DK98T&MaPhieu="
Assert 'Học viên không xác nhận thanh toán được' ($studentCash.code -eq 403) "code=$($studentCash.code)"
$monthlyByStudent = PostForm $student '/finance/monthly' "_token=$token&month=$month&MaKyNang%5B%5D=KN98"
Assert 'Học viên không tạo được phiếu thu tháng' ($monthlyByStudent.code -eq 403) "code=$($monthlyByStudent.code)"
$teacher = Login 'GV01' '123'
$teacherFinance = Page $teacher '/finance'
Assert 'Giáo viên không vào trang học phí' ($teacherFinance.code -eq 403) "code=$($teacherFinance.code)"

$out.Add('--- dọn fixture ---')
$out.Add((Mongo $cleanup))
$out.Add('')
$results = @($out | Where-Object { $_ -like 'PASS*' -or $_ -like 'FAIL*' })
$out.Add('KẾT QUẢ: ' + $results.Count + ' kiểm tra · LỖI: ' + $fail)
$out | ForEach-Object { Write-Output $_ }
exit $fail

