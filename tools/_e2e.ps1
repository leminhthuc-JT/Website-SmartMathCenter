$ErrorActionPreference = 'Continue'
$ProgressPreference = 'SilentlyContinue'
Set-Location (Split-Path -Parent $PSScriptRoot)
$base = 'http://127.0.0.1:8000'
$log = New-Object System.Collections.Generic.List[string]
$script:fail = 0
function Say($m) { $log.Add([string]$m); Write-Host $m }
function Ok($label, $cond, $detail) {
    if ($cond) { Say ('PASS  ' + $label + '  ' + $detail) }
    else { $script:fail++; Say ('FAIL  ' + $label + '  ' + $detail) }
}
function Token($r) { [regex]::Match($r.Content, 'name="_token" value="([^"]+)"').Groups[1].Value }
function Login($u, $p) {
    $s = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    $r = Invoke-WebRequest -Uri "$base/login" -WebSession $s -UseBasicParsing
    $b = @{ _token = (Token $r); username = $u; password = $p }
    $p2 = Invoke-WebRequest -Uri "$base/login" -Method Post -Body $b -WebSession $s -UseBasicParsing -MaximumRedirection 5
    Say ('LOGIN ' + $u + ' => ' + [int]$p2.StatusCode + ' ' + $p2.BaseResponse.RequestMessage.RequestUri.AbsolutePath)
    return $s
}
function Page($s, $path) { Invoke-WebRequest -Uri ($base + $path) -WebSession $s -UseBasicParsing -MaximumRedirection 5 }
function Send($s, $path, $body) { Invoke-WebRequest -Uri ($base + $path) -Method Post -Body $body -WebSession $s -UseBasicParsing -MaximumRedirection 5 }
function M($js) { ((docker compose exec -T mongo mongosh QuanLyTrungTam --quiet --eval $js) -join "`n").Trim() }
function Mongo([string]$js) {
    $tmp = Join-Path $env:TEMP 'mc_e2e.js'
    [System.IO.File]::WriteAllText($tmp, $js, (New-Object System.Text.UTF8Encoding($false)))
    docker compose cp $tmp 'mongo:/tmp/e2e.js' 2>&1 | Out-Null
    $res = ((docker compose exec -T mongo mongosh --quiet QuanLyTrungTam --file /tmp/e2e.js 2>&1) -join "`n").Trim()
    Remove-Item -LiteralPath $tmp -Force
    return $res
}
function Neo($q) { ((docker compose exec -T neo4j cypher-shell -u neo4j -p mathcenter-demo $q) -join "`n").Trim() }

Say '=== [0] baseline counts ==='
$baseJs = 'print(db.HocVien.countDocuments({}) + ''|'' + db.DangKy.countDocuments({}) + ''|'' + db.TaiKhoan.countDocuments({}) + ''|'' + db.ThanhToan.countDocuments({}) + ''|'' + db.GiaoDichTaiChinh.countDocuments({}))'
$base0 = M $baseJs
$audit0 = M 'print(db.AuditLog.countDocuments({}))'
Say ('mongo baseline HocVien|DangKy|TaiKhoan|ThanhToan|GiaoDich = ' + $base0 + ' audit=' + $audit0)

Say '=== [1] grades re-save keeps data intact (class TCB01) ==='
$s = Login 'admin' '123'
$g = Page $s '/academic/grades?class=TCB01'
$tok = Token $g
$ent = @{}
foreach ($m in [regex]::Matches($g.Content, 'name="entries\[([^\]]+)\]\[(\w+)\]" value="([^"]*)"')) {
    $hv = $m.Groups[1].Value
    if (-not $ent.ContainsKey($hv)) { $ent[$hv] = @{} }
    $ent[$hv][$m.Groups[2].Value] = $m.Groups[3].Value
}
$pick = $null
foreach ($k in $ent.Keys) {
    $e = $ent[$k]
    if ($e['diem_15p1'] -and $e['diem_15p2'] -and $e['diem_giua_ky'] -and $e['diem_cuoi_ky']) { $pick = $k; break }
}
Ok 'roster parsed with a graded student' ($pick -ne $null) ('hv=' + $pick + ' roster=' + $ent.Keys.Count + ' inputs=' + $ent.Count)
$snap = 'print(JSON.stringify(db.Diem.findOne({MaLop:''TCB01'',MaHV:''XHVX''},{_id:0,Diem15p1:1,Diem15p2:1,DiemGiuaKy:1,DiemCuoiKy:1,DiemTongKet:1,XepLoai:1})))'.Replace('XHVX', $pick)
$before = M $snap
$body = @{ _token = $tok; 'class' = 'TCB01' }
foreach ($fld in @('diem_15p1', 'diem_15p2', 'diem_giua_ky', 'diem_cuoi_ky', 'ghi_chu')) {
    $body["entries[$pick][$fld]"] = [string]$ent[$pick][$fld]
}
$r = Send $s '/academic/grades' $body
Ok 'grades POST renders roster without error flash' ($r.Content.Contains('15p 1') -and -not $r.Content.Contains('alert error')) $r.BaseResponse.RequestMessage.RequestUri.AbsolutePath
$after = M $snap
Ok 'Mongo Diem mirror unchanged' ($before -eq $after) ('before=' + $before + ' after=' + $after)

Say '=== [2] enrollment wizard: create student, enroll, verify Mongo + Neo4j ==='
$f = Page $s '/data/HocVien'
$body = @{ _token = (Token $f); MaHV = 'ZZTEST'; HoTen = 'ZZ Automation Test'; SDT = '0900000099'; _redirect = '/data/HocVien' }
$r = Send $s '/data/HocVien' $body
Ok 'create student ZZTEST without error flash' ($r.Content.Contains('ZZTEST') -and -not $r.Content.Contains('alert error')) $r.BaseResponse.RequestMessage.RequestUri.AbsolutePath
$created = M 'print(db.HocVien.countDocuments({MaHV:''ZZTEST''}) + ''|'' + db.TaiKhoan.countDocuments({TenDangNhap:''ZZTEST''}))'
Ok 'auto account for new student' ($created -eq '1|1') ('HocVien|TaiKhoan=' + $created)
$feeJs = 'var k=db.KyNang.findOne({MaKyNang:''KN04''}); print((k.DonGia*k.SoBuoi) + ''|'' + k.SoBuoi)'
$feeInfo = M $feeJs
Say ('KN04 expected fee|sessions = ' + $feeInfo)

$e = Page $s '/enrollment?student=ZZTEST&skill=KN04'
$tok = Token $e
$cands = @()
foreach ($m in [regex]::Matches($e.Content, 'name="MaLop" value="([^"]+)"')) { if ($cands -notcontains $m.Groups[1].Value) { $cands += $m.Groups[1].Value } }
Say ('enrollable classes offered = ' + ($cands -join ','))
$enrolled = $false
foreach ($lop in $cands) {
    $r = Send $s '/enrollment' @{ _token = $tok; MaHV = 'ZZTEST'; MaLop = $lop }
    $made = (M ('print(db.DangKy.countDocuments({MaHV:''ZZTEST'',MaLop:''' + $lop + '''}))')) -eq '1'
    if ($made) {
        $enrolled = $true
        Say ('enroll OK -> ' + $lop + ' (final path ' + $r.BaseResponse.RequestMessage.RequestUri.AbsolutePath + ')')
        break
    }
    Say ('enroll blocked by ' + $lop + ' (error flash=' + $r.Content.Contains('alert error') + ')')
}
Ok 'enrollment POST succeeded' $enrolled ('classes tried=' + $cands.Count)
$doc = M 'var d=db.DangKy.findOne({MaHV:''ZZTEST''}); if(d){print(d.MaDangKy + ''|'' + d.MaLop + ''|'' + d.TrangThai + ''|'' + d.HocPhiLop)}else{print(''none'')}'
Say ('DangKy doc = ' + $doc)
$expectedFee = [double]($feeInfo.Split('|')[0])
$parts = $doc.Split('|')
Ok 'DangKy auto fee from course price' ($parts.Count -eq 4 -and [double]$parts[3] -eq $expectedFee) ('stored=' + $parts[3] + ' expected=' + $expectedFee)
$edge = Neo ("MATCH (h:HocVien {maHV:'ZZTEST'})-[r:DANG_KY]->(l:LopHoc) RETURN l.maLop AS lop")
Ok 'Neo4j DANG_KY edge synced' ($edge.Contains('"') -or $edge.Contains($parts[1])) ($edge -replace "`n", ' ')

$gcount = Neo 'MATCH (h:HocVien) RETURN count(*) AS c'
$gAfter = ($gcount -split "`n" | Select-Object -Last 1)
Say ('neo4j HocVien count = ' + $gAfter)

Say '=== [3] payment guard: overpay must be rejected, no row written ==='
$debt = M 'var d=db.DangKy.findOne({HocPhiLop:{$gt:0}}); var p=0; db.ThanhToan.find({MaDangKy:d.MaDangKy}).forEach(function(t){p+=t.SoTienDong}); print(d.MaDangKy + ''|'' + d.HocPhiLop + ''|'' + p)'
$dparts = $debt.Split('|')
$remaining = [double]$dparts[1] - [double]$dparts[2]
$remainTxt = ('{0:N0}' -f $remaining).Replace(',', '.')
$paidBefore = M ('print(db.ThanhToan.countDocuments({MaDangKy:''' + $dparts[0] + '''}))')
$fin = Page $s '/finance'
$tok = Token $fin
$over = [double]$dparts[1] * 10 + 1000000
$gdBefore = M 'print(db.GiaoDichTaiChinh.countDocuments({}))'
$r = Send $s '/finance/pay' @{ _token = $tok; MaDangKy = $dparts[0]; SoTienDong = [string]$over; HinhThuc = 'Tien mat' }
$paidAfter = M ('print(db.ThanhToan.countDocuments({MaDangKy:''' + $dparts[0] + '''}))')
$gdAfter = M 'print(db.GiaoDichTaiChinh.countDocuments({}))'
Ok 'overpay rejected and shows remaining debt' ($r.Content.Contains('alert error') -and $r.Content.Contains($remainTxt)) ('dangky=' + $dparts[0] + ' over=' + $over + ' remaining=' + $remainTxt)
Ok 'no ThanhToan row created' ($paidBefore -eq $paidAfter) ('before=' + $paidBefore + ' after=' + $paidAfter)
Ok 'no cashbook row created' ($gdBefore -eq $gdAfter) ('before=' + $gdBefore + ' after=' + $gdAfter)

Say '=== [4] cleanup ZZTEST (Mongo + Neo4j) ==='
M 'var q=db.DangKy.findOne({MaHV:''ZZTEST''}); var id=q?q.MaDangKy:''''; db.DangKy.deleteMany({MaHV:''ZZTEST''}); db.HocVien.deleteMany({MaHV:''ZZTEST''}); db.TaiKhoan.deleteMany({TenDangNhap:''ZZTEST''}); db.AuditLog.deleteMany({MaBanGhi:{$in:[''ZZTEST'',id]}})' | Out-Null
Neo "MATCH (h:HocVien {maHV:'ZZTEST'}) DETACH DELETE h" | Out-Null
$final = M $baseJs
Ok 'mongo restored to baseline' ($final -eq $base0) ('final=' + $final + ' baseline=' + $base0)
$auditFinal = M 'print(db.AuditLog.countDocuments({}))'
Ok 'audit log cleaned of test rows' ($auditFinal -eq $audit0) ('audit=' + $auditFinal + ' baseline=' + $audit0)
$graph = Neo "MATCH (h:HocVien) WHERE h.maHV = 'ZZTEST' RETURN count(h) AS c"
Ok 'graph has no ZZTEST node' (($graph -split "`n" | Select-Object -Last 1).Trim() -eq '0') ($graph -replace "`n", ' ')
$edges = Neo 'MATCH ()-[r:DANG_KY]->() RETURN count(r) AS c'
Say ('neo4j DANG_KY edges after cleanup = ' + ($edges -split "`n" | Select-Object -Last 1))

Say '=== [5] scheduling: sessions, workload, timesheet, notifications ==='
$sess = M 'print(db.BuoiHoc.countDocuments({}))'
Ok 'BuoiHoc collection has sessions' ([int]$sess -gt 0) ('sessions=' + $sess)
$sch = Page $s '/schedule'
Ok 'admin sees session board + admin actions' ($sch.Content.Contains('Sổ buổi học') -and $sch.Content.Contains('/schedule/generate') -and $sch.Content.Contains('Đổi lịch')) ('len=' + $sch.Content.Length)
$wl = Page $s '/workload'
Ok 'workload page has heatmap + teacher suggestions' ($wl.Content.Contains('Heatmap theo ngày') -and $wl.Content.Contains('Gợi ý giáo viên')) ('len=' + $wl.Content.Length)
$ts = Page $s '/timesheet'
Ok 'timesheet page renders salary to date' ($ts.Content.Contains('tháng') -and $ts.Content.Contains('Thu nhập chốt') -and $ts.Content.Contains('tính đến') -and -not $ts.Content.Contains('tối đa ')) ('len=' + $ts.Content.Length)
$noti = Page $s '/notifications'
Ok 'notifications page renders' ($noti.Content.Contains('Hộp thông báo')) ('len=' + $noti.Content.Length)
$n = Neo 'MATCH (b:BuoiHoc) RETURN count(b) AS c'
$nCount = [int]($n -split "`n" | Select-Object -Last 1).Trim()
Ok 'Neo4j BuoiHoc nodes synced' ($nCount -ge [int]$sess) ('nodes=' + $nCount + ' mongo=' + $sess)
$plan = ((docker compose exec -T app php artisan center:plan --weeks=4) -join ' ')
$planText = ($plan -replace '\s+', ' ')
Ok 'center:plan is idempotent' ($planText -match 'sinh 0') ($planText.Substring(0, [Math]::Min(140, $planText.Length)))

$gv = Login 'GV11' '123'
$gvBlocked = @{}
foreach ($path in @('/finance', '/schedule', '/data/PhongHoc', '/data/NhanSu', '/export/tuition')) {
    $code = 0
    try { Page $gv $path | Out-Null } catch { $code = [int]$_.Exception.Response.StatusCode }
    $gvBlocked[$path] = $code
}
Ok 'teacher blocked from finance/session/rooms/staff/export' (@($gvBlocked.Values | Where-Object { $_ -ne 403 }).Count -eq 0) (($gvBlocked.GetEnumerator() | ForEach-Object { $_.Key + '=' + $_.Value }) -join ', ')
$gvweek = Page $gv '/academic/schedule'
Ok 'teacher weekly timetable still works' ($gvweek.Content.Contains('week-day') -and -not $gvweek.Content.Contains('/schedule/generate')) ('len=' + $gvweek.Content.Length)
$gvhome = Page $gv '/'
$gvLeaks = @('href="/finance"', 'href="/schedule"', 'href="/data/PhongHoc"', 'href="/data/NhanSu"') | Where-Object { $gvhome.Content.Contains($_) }
Ok 'teacher menu hides removed sections' ($gvLeaks.Count -eq 0) ('leaks=' + ($gvLeaks -join ','))
$gvwl = 0
try { Page $gv '/workload' | Out-Null } catch { $gvwl = [int]$_.Exception.Response.StatusCode }
Ok 'teacher cannot open workload' ($gvwl -eq 403) ('status=' + $gvwl)

$hv = Login 'HV01' '123'
$hvts = 0
try { Page $hv '/timesheet' | Out-Null } catch { $hvts = [int]$_.Exception.Response.StatusCode }
Ok 'student cannot open timesheet' ($hvts -eq 403) ('status=' + $hvts)
$hvsch = Page $hv '/schedule'
Ok 'student sees own read-only session board' ($hvsch.Content.Contains('Buổi học của tôi') -and -not $hvsch.Content.Contains('Đổi lịch / huỷ')) ('len=' + $hvsch.Content.Length)
$hvReq = 0
try { Page $hv '/schedule/requests' | Out-Null } catch { $hvReq = [int]$_.Exception.Response.StatusCode }
Ok 'student cannot open schedule request queue' ($hvReq -eq 403) ('status=' + $hvReq)

$ddBefore = M 'print(db.DiemDanh.countDocuments({}))'
$att = Page $gv '/academic/attendance?class=TA02'
$bad = Send $gv '/academic/attendance' @{ _token = (Token $att); 'class' = 'TA02'; date = '2026-12-19'; session = 'NOPE'; 'entries[HV01][co_mat]' = '1' }
$ddAfter = M 'print(db.DiemDanh.countDocuments({}))'
Ok 'unknown session rejected without writes' ($bad.Content.Contains('không tồn tại') -and $ddBefore -eq $ddAfter) ('DiemDanh=' + $ddBefore + '->' + $ddAfter)

Say '=== [6] teacher schedule request: target accepts, admin approves, students notified ==='
$fx = 'EYC20261213'
$fxJs = 'db.BuoiHoc.deleteMany({MaBuoi:"' + $fx + '"}); db.YeuCauDoiLich.deleteMany({MaBuoi:"' + $fx + '"}); db.LichSuLich.deleteMany({MaBuoi:"' + $fx + '"}); db.ThongBao.deleteMany({TieuDe:{$in:["Đề nghị dạy thay lớp TA02","GV nhận dạy thay lớp TA02","GV từ chối dạy thay lớp TA02","Yêu cầu thay giáo viên từ GV GV11","Lịch học lớp TA02 đã thay đổi"]}}); db.AuditLog.deleteMany({MaBanGhi:{$in:["' + $fx + '"]}})'
Mongo $fxJs | Out-Null
Neo ("MATCH (b:BuoiHoc {maBuoi:'" + $fx + "'}) DETACH DELETE b") | Out-Null
$fixture = Mongo ('db.BuoiHoc.insertOne({_id:"' + $fx + '",MaBuoi:"' + $fx + '",MaLop:"TA02",Ngay:new Date("2027-06-29T17:00:00Z"),GioBatDau:"09:00",GioKetThuc:"10:30",MaPhong:"P20",MaGiaoVien:"GV11",LoaiBuoi:"Thường",TrangThai:"Dự kiến",GhiChu:"E2E fixture"}); print("ok")')
Ok 'schedule request fixture inserted' ($fixture -eq 'ok') $fixture

$gv11 = Login 'GV11' '123'
$reqPage = Page $gv11 '/schedule/requests'
Ok 'teacher opens schedule request page' ($reqPage.Content.Contains('Gửi yêu cầu đổi ca') -and $reqPage.Content.Contains($fx) -and $reqPage.Content.Contains('Thay giáo viên')) ('len=' + $reqPage.Content.Length)
$reqToken = Token $reqPage
$createdReq = Send $gv11 '/schedule/requests' @{ _token = $reqToken; id = $fx; type = 'Thay giáo viên'; teacher = 'GV12'; reason = 'E2E nhờ dạy thay' }
$reqId = Mongo ('var r=db.YeuCauDoiLich.findOne({MaBuoi:"' + $fx + '"}); print(r?r.MaYeuCau:"none")')
Ok 'teacher creates substitute request' ($reqId -ne 'none' -and $createdReq.Content.Contains('Đã gửi yêu cầu')) ('id=' + $reqId)
$reqState = Mongo ('var r=db.YeuCauDoiLich.findOne({MaBuoi:"' + $fx + '"}); if(r && r.TrangThai === "Chờ GV nhận" && r.MaGiaoVienMoi === "GV12"){print("ok")}else{print("bad")}')
Ok 'request waits for target teacher' ($reqState -eq 'ok') $reqState
$targetNote = Mongo ('print(db.ThongBao.countDocuments({MaNguoiDung:"GV12",TieuDe:"Đề nghị dạy thay lớp TA02"}))')
Ok 'target teacher receives request notification' ($targetNote -eq '1') ('count=' + $targetNote)

$gv12 = Login 'GV12' '123'
$targetPage = Page $gv12 '/schedule/requests'
Ok 'target teacher sees accept/decline actions' ($targetPage.Content.Contains($reqId) -and $targetPage.Content.Contains('Nhận dạy thay') -and $targetPage.Content.Contains('Từ chối')) ('len=' + $targetPage.Content.Length)
$targetToken = Token $targetPage
$accepted = Send $gv12 '/schedule/requests/respond' @{ _token = $targetToken; id = $reqId; decision = 'accept'; note = 'E2E nhận dạy thay' }
$reqState2 = Mongo ('var r=db.YeuCauDoiLich.findOne({MaYeuCau:"' + $reqId + '"}); if(r && r.TrangThai === "Chờ duyệt"){print("ok")}else{print("bad")}')
Ok 'target accepts and request waits for admin' ($reqState2 -eq 'ok' -and $accepted.Content.Contains('Đã nhận dạy thay')) $reqState2
$adminId = Mongo 'var a=db.TaiKhoan.findOne({TenDangNhap:"admin"}); print(a?a.MaNguoiDung:"none")'
$adminNote = Mongo ('print(db.ThongBao.countDocuments({MaNguoiDung:"' + $adminId + '",TieuDe:"GV nhận dạy thay lớp TA02"}))')
Ok 'admin receives target acceptance notification' ($adminNote -eq '1') ('admin=' + $adminId + ' count=' + $adminNote)

$student = Mongo 'var d=db.DangKy.findOne({MaLop:"TA02",TrangThai:"Đang học"}); print(d?d.MaHV:"none")'
$adminReqPage = Page $s '/schedule/requests'
$adminReqToken = Token $adminReqPage
$approved = Send $s '/schedule/requests/approve' @{ _token = $adminReqToken; id = $reqId; note = 'E2E duyệt' }
$approvedState = Mongo ('var r=db.YeuCauDoiLich.findOne({MaYeuCau:"' + $reqId + '"}); var b=db.BuoiHoc.findOne({MaBuoi:"' + $fx + '"}); if(r && b && r.TrangThai === "Đã duyệt" && b.MaGiaoVien === "GV12" && b.LoaiBuoi === "Dạy thay"){print("ok")}else{print("bad")}')
Ok 'admin approval applies substitute to session' ($approvedState -eq 'ok' -and $approved.Content.Contains('đã được thông báo')) $approvedState
$studentNote = Mongo ('print(db.ThongBao.countDocuments({MaNguoiDung:"' + $student + '",TieuDe:"Lịch học lớp TA02 đã thay đổi"}))')
Ok 'student of class receives approved schedule notification' ($student -ne 'none' -and $studentNote -eq '1') ('student=' + $student + ' count=' + $studentNote)
$reqDoc = Mongo ('var r=db.YeuCauDoiLich.findOne({MaYeuCau:"' + $reqId + '"}); if(r && r.NguoiXuLy === "NV01" && r.TrangThai === "Đã duyệt"){print("ok")}else{print("bad")}')
Ok 'request records admin as processor' ($reqDoc -eq 'ok') $reqDoc

Mongo ('db.BuoiHoc.deleteMany({MaBuoi:"' + $fx + '"}); db.YeuCauDoiLich.deleteMany({MaBuoi:"' + $fx + '"}); db.LichSuLich.deleteMany({MaBuoi:"' + $fx + '"}); db.ThongBao.deleteMany({TieuDe:{$in:["Đề nghị dạy thay lớp TA02","GV nhận dạy thay lớp TA02","GV từ chối dạy thay lớp TA02","Yêu cầu thay giáo viên từ GV GV11","Lịch học lớp TA02 đã thay đổi"]}}); db.AuditLog.deleteMany({MaBanGhi:{$in:["' + $fx + '","' + $reqId + '"]}})') | Out-Null
Neo ("MATCH (b:BuoiHoc {maBuoi:'" + $fx + "'}) DETACH DELETE b") | Out-Null
$clean = Mongo ('print(db.BuoiHoc.countDocuments({MaBuoi:"' + $fx + '"})+"|"+db.YeuCauDoiLich.countDocuments({MaBuoi:"' + $fx + '"}))')
Ok 'schedule request fixture cleaned up' ($clean -eq '0|0') $clean

Say '=== [6b] target teacher declines and admin is notified ==='
$fx3 = 'EYC20261215'
$fx3Js = 'db.BuoiHoc.deleteMany({MaBuoi:"' + $fx3 + '"}); db.YeuCauDoiLich.deleteMany({MaBuoi:"' + $fx3 + '"}); db.LichSuLich.deleteMany({MaBuoi:"' + $fx3 + '"}); db.ThongBao.deleteMany({TieuDe:{$in:["Đề nghị dạy thay lớp TA02","GV từ chối dạy thay lớp TA02","Yêu cầu thay giáo viên từ GV GV11"]}}); db.AuditLog.deleteMany({MaBanGhi:"' + $fx3 + '"})'
Mongo $fx3Js | Out-Null
Neo ("MATCH (b:BuoiHoc {maBuoi:'" + $fx3 + "'}) DETACH DELETE b") | Out-Null
$fixture3 = Mongo ('db.BuoiHoc.insertOne({_id:"' + $fx3 + '",MaBuoi:"' + $fx3 + '",MaLop:"TA02",Ngay:new Date("2027-06-29T17:00:00Z"),GioBatDau:"09:00",GioKetThuc:"10:30",MaPhong:"P20",MaGiaoVien:"GV11",LoaiBuoi:"Thường",TrangThai:"Dự kiến",GhiChu:"E2E decline fixture"}); print("ok")')
Ok 'decline fixture inserted' ($fixture3 -eq 'ok') $fixture3

$declinePage = Page $gv11 '/schedule/requests'
$declineCreated = Send $gv11 '/schedule/requests' @{ _token = (Token $declinePage); id = $fx3; type = 'Thay giáo viên'; teacher = 'GV12'; reason = 'E2E từ chối' }
$declineId = Mongo ('var r=db.YeuCauDoiLich.findOne({MaBuoi:"' + $fx3 + '"}); print(r?r.MaYeuCau:"none")')
$targetDeclinePage = Page $gv12 '/schedule/requests'
$declined = Send $gv12 '/schedule/requests/respond' @{ _token = (Token $targetDeclinePage); id = $declineId; decision = 'decline'; note = 'E2E bận' }
$declineState = Mongo ('var r=db.YeuCauDoiLich.findOne({MaYeuCau:"' + $declineId + '"}); if(r && r.TrangThai === "Từ chối"){print("ok")}else{print("bad")}')
Ok 'target teacher declines request' ($declineId -ne 'none' -and $declineState -eq 'ok' -and $declined.Content.Contains('Đã từ chối')) $declineState
$declineAdminNote = Mongo ('print(db.ThongBao.countDocuments({MaNguoiDung:"' + $adminId + '",TieuDe:"GV từ chối dạy thay lớp TA02"}))')
Ok 'admin receives decline notification' ($declineAdminNote -eq '1') ('count=' + $declineAdminNote)
$declineSession = Mongo ('var b=db.BuoiHoc.findOne({MaBuoi:"' + $fx3 + '"}); print(b && b.MaGiaoVien === "GV11" && b.LoaiBuoi === "Thường" ? "ok" : "bad")')
Ok 'declined request leaves session unchanged' ($declineSession -eq 'ok') $declineSession

Mongo ('db.BuoiHoc.deleteMany({MaBuoi:"' + $fx3 + '"}); db.YeuCauDoiLich.deleteMany({MaBuoi:"' + $fx3 + '"}); db.LichSuLich.deleteMany({MaBuoi:"' + $fx3 + '"}); db.ThongBao.deleteMany({TieuDe:{$in:["Đề nghị dạy thay lớp TA02","GV từ chối dạy thay lớp TA02","Yêu cầu thay giáo viên từ GV GV11"]}}); db.AuditLog.deleteMany({MaBanGhi:{$in:["' + $fx3 + '","' + $declineId + '"]}})') | Out-Null
Neo ("MATCH (b:BuoiHoc {maBuoi:'" + $fx3 + "'}) DETACH DELETE b") | Out-Null
$clean3 = Mongo ('print(db.BuoiHoc.countDocuments({MaBuoi:"' + $fx3 + '"})+"|"+db.YeuCauDoiLich.countDocuments({MaBuoi:"' + $fx3 + '"}))')
Ok 'decline fixture cleaned up' ($clean3 -eq '0|0') $clean3

Say '=== [7] teacher shift request: admin approves and students notified ==='
$fx2 = 'EYC20261214'
$fx2Js = 'db.BuoiHoc.deleteMany({MaBuoi:"' + $fx2 + '"}); db.YeuCauDoiLich.deleteMany({MaBuoi:"' + $fx2 + '"}); db.LichSuLich.deleteMany({MaBuoi:"' + $fx2 + '"}); db.ThongBao.deleteMany({TieuDe:{$in:["Yêu cầu đổi ca từ GV GV11","Lịch học lớp TA02 đã thay đổi"]}}); db.AuditLog.deleteMany({MaBanGhi:"' + $fx2 + '"})'
Mongo $fx2Js | Out-Null
Neo ("MATCH (b:BuoiHoc {maBuoi:'" + $fx2 + "'}) DETACH DELETE b") | Out-Null
$fixture2 = Mongo ('db.BuoiHoc.insertOne({_id:"' + $fx2 + '",MaBuoi:"' + $fx2 + '",MaLop:"TA02",Ngay:new Date("2027-07-03T17:00:00Z"),GioBatDau:"10:00",GioKetThuc:"11:30",MaPhong:"P20",MaGiaoVien:"GV11",LoaiBuoi:"Thường",TrangThai:"Dự kiến",GhiChu:"E2E shift fixture"}); print("ok")')
Ok 'shift request fixture inserted' ($fixture2 -eq 'ok') $fixture2

$shiftPage = Page $gv11 '/schedule/requests'
$shiftToken = Token $shiftPage
$shiftCreated = Send $gv11 '/schedule/requests' @{ _token = $shiftToken; id = $fx2; type = 'Đổi ca'; date = '2027-07-11'; start = '06:00'; end = '07:00'; room = 'P20'; reason = 'E2E đổi ca' }
$shiftId = Mongo ('var r=db.YeuCauDoiLich.findOne({MaBuoi:"' + $fx2 + '"}); print(r?r.MaYeuCau:"none")')
$shiftState = Mongo ('var r=db.YeuCauDoiLich.findOne({MaBuoi:"' + $fx2 + '"}); if(r && r.TrangThai === "Chờ duyệt" && r.GioBatDauMoi === "06:00"){print("ok")}else{print("bad")}')
Ok 'teacher creates shift request' ($shiftId -ne 'none' -and $shiftState -eq 'ok' -and $shiftCreated.Content.Contains('Đã gửi yêu cầu')) ('id=' + $shiftId + ' state=' + $shiftState)
$shiftAdminNote = Mongo ('print(db.ThongBao.countDocuments({MaNguoiDung:"' + $adminId + '",TieuDe:"Yêu cầu đổi ca từ GV GV11"}))')
Ok 'admin receives shift request notification' ($shiftAdminNote -eq '1') ('count=' + $shiftAdminNote)

$shiftAdminPage = Page $s '/schedule/requests?tt=Chờ%20duyệt'
$shiftAdminToken = Token $shiftAdminPage
$shiftApproved = Send $s '/schedule/requests/approve' @{ _token = $shiftAdminToken; id = $shiftId; note = 'E2E duyệt đổi ca' }
$shiftResult = Mongo ('var r=db.YeuCauDoiLich.findOne({MaYeuCau:"' + $shiftId + '"}); var b=db.BuoiHoc.findOne({MaBuoi:"' + $fx2 + '"}); if(r && b && r.TrangThai === "Đã duyệt" && b.GioBatDau === "06:00" && b.GioKetThuc === "07:00" && b.Ngay.getTime() === new Date("2027-07-10T17:00:00Z").getTime()){print("ok")}else{print("bad")}')
Ok 'admin approval moves session to requested slot' ($shiftResult -eq 'ok' -and $shiftApproved.Content.Contains('đã được thông báo')) $shiftResult
$shiftStudentNote = Mongo ('print(db.ThongBao.countDocuments({MaNguoiDung:"' + $student + '",TieuDe:"Lịch học lớp TA02 đã thay đổi"}))')
Ok 'student receives shift approval notification' ($shiftStudentNote -eq '1') ('count=' + $shiftStudentNote)

Mongo ('db.BuoiHoc.deleteMany({MaBuoi:"' + $fx2 + '"}); db.YeuCauDoiLich.deleteMany({MaBuoi:"' + $fx2 + '"}); db.LichSuLich.deleteMany({MaBuoi:"' + $fx2 + '"}); db.ThongBao.deleteMany({TieuDe:{$in:["Yêu cầu đổi ca từ GV GV11","Lịch học lớp TA02 đã thay đổi"]}}); db.AuditLog.deleteMany({MaBanGhi:{$in:["' + $fx2 + '","' + $shiftId + '"]}})') | Out-Null
Neo ("MATCH (b:BuoiHoc {maBuoi:'" + $fx2 + "'}) DETACH DELETE b") | Out-Null
$clean2 = Mongo ('print(db.BuoiHoc.countDocuments({MaBuoi:"' + $fx2 + '"})+"|"+db.YeuCauDoiLich.countDocuments({MaBuoi:"' + $fx2 + '"}))')
Ok 'shift request fixture cleaned up' ($clean2 -eq '0|0') $clean2

Say '=== [8] student leave: start date, 1-year expiry, yearly stats ==='
$leaveId = 'ZZLEAVE'
M 'db.HocVien.deleteMany({MaHV:''ZZLEAVE''}); db.TaiKhoan.deleteMany({TenDangNhap:''ZZLEAVE''}); db.AuditLog.deleteMany({MaBanGhi:''ZZLEAVE''}); db.ThongBao.deleteMany({MaNguoiDung:''ZZLEAVE''}); db.SyncLog.deleteMany({MaBanGhi:''ZZLEAVE''})' | Out-Null
Neo "MATCH (h:HocVien {maHV:'ZZLEAVE'}) DETACH DELETE h" | Out-Null
$leaveForm = Page $s '/data/HocVien'
$leaveCreated = Send $s '/data/HocVien' @{ _token = (Token $leaveForm); MaHV = $leaveId; HoTen = 'ZZ Leave Test'; SDT = '0900000088'; _redirect = '/data/HocVien' }
$leaveState = M "var d=db.HocVien.findOne({MaHV:'ZZLEAVE'}); print(d && d.TrangThai === 'Đang học' && !d.NgayBaoLuu ? 'ok' : 'bad')"
Ok 'leave fixture created' ($leaveState -eq 'ok') $leaveState
$leaveListing = Page $s '/data/HocVien?edit=ZZLEAVE'
$leaveToken = Token $leaveListing
$leaveStatus = Send $s '/data/HocVien/status' @{ _token = $leaveToken; id = $leaveId; status = 'Bảo lưu'; _redirect = '/data/HocVien' }
$leaveState2 = M "var d=db.HocVien.findOne({MaHV:'ZZLEAVE'}); print(d && d.TrangThai === 'Bảo lưu' && !!d.NgayBaoLuu ? 'ok' : 'bad')"
Ok 'status change records leave start date' ($leaveState2 -eq 'ok' -and -not $leaveStatus.Content.Contains('alert error')) $leaveState2

$dryLeave = ((docker compose exec -T app php artisan center:expire-leaves --dry-run) -join ' ')
$leaveFresh = M "var d=db.HocVien.findOne({MaHV:'ZZLEAVE'}); print(d && d.TrangThai === 'Bảo lưu' ? 'ok' : 'bad')"
Ok 'fresh leave is not expired by dry run' ($dryLeave -match '0 h' -and $leaveFresh -eq 'ok') $leaveFresh

$oldYear = (Get-Date).AddYears(-2).Year
$oldDate = [string]$oldYear + '-01-15'
$oldJs = "db.HocVien.updateOne({MaHV:'ZZLEAVE'},{`$set:{NgayBaoLuu:new Date('2024-01-15T00:00:00+07:00'),NgayKetThucBaoLuu:null}}); var d=db.HocVien.findOne({MaHV:'ZZLEAVE'}); print(d.NgayBaoLuu ? 'date' : 'none')"
$oldSet = M $oldJs
Ok 'leave fixture backdated for expiry test' ($oldSet -eq 'date') ('year=' + $oldYear + ' date=' + $oldDate)
$expireOut = ((docker compose exec -T app php artisan center:expire-leaves) -join ' ')
$leaveState3 = M "var d=db.HocVien.findOne({MaHV:'ZZLEAVE'}); print(d && d.TrangThai === 'Đã nghỉ' && !!d.NgayKetThucBaoLuu ? 'ok' : 'bad')"
Ok 'command moves >1-year leave to Đã nghỉ' ($expireOut -match '1 h' -and $leaveState3 -eq 'ok') $leaveState3

$leaveHome = Page $s '/'
$leaveStatsView = $leaveHome.Content.Contains('Học viên bảo lưu theo năm') -and $leaveHome.Content.Contains('Quá 1 năm tự chuyển Đã nghỉ')
Ok 'dashboard shows leave statistics by year' ($leaveStatsView -and $leaveHome.Content.Contains([string]$oldYear)) ('year=' + $oldYear)

M 'db.HocVien.deleteMany({MaHV:''ZZLEAVE''}); db.TaiKhoan.deleteMany({TenDangNhap:''ZZLEAVE''}); db.AuditLog.deleteMany({MaBanGhi:''ZZLEAVE''}); db.ThongBao.deleteMany({MaNguoiDung:''ZZLEAVE''}); db.SyncLog.deleteMany({MaBanGhi:''ZZLEAVE''})' | Out-Null
Neo "MATCH (h:HocVien {maHV:'ZZLEAVE'}) DETACH DELETE h" | Out-Null
$leaveClean = M 'print(db.HocVien.countDocuments({MaHV:''ZZLEAVE''}) + ''|'' + db.TaiKhoan.countDocuments({TenDangNhap:''ZZLEAVE''}))'
Ok 'leave fixture cleaned up' ($leaveClean -eq '0|0') $leaveClean

Say ('=== RESULT: ' + $(if ($script:fail -eq 0) { 'ALL CHECKS PASSED' } else { $script:fail.ToString() + ' CHECK(S) FAILED' }) + ' ===')
$log -join "`r`n" | Out-File -Encoding utf8 (Join-Path $PSScriptRoot '_e2e.txt')
Write-Output ('fail=' + $script:fail)
