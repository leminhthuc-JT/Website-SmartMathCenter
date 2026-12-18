# Nhật ký thay đổi

Dự án không dùng git trong môi trường này nên nhật ký được ghi theo **đợt bàn giao**, mỗi mục kèm cách kiểm chứng. Ngày theo múi giờ máy chủ.

## 2026-12-13 — Bảo lưu học viên quá 1 năm tự chuyển Đã nghỉ & thống kê theo năm (v1.6.7)

### Thêm mới
- **Mốc bảo lưu trên hồ sơ**: `HocVien` có thêm `NgayBaoLuu` và `NgayKetThucBaoLuu`. Khi Admin chuyển trạng thái sang `Bảo lưu` (hoặc tạo hồ sơ mới ở trạng thái này), hệ thống tự ghi `NgayBaoLuu`; khi rời `Bảo lưu` ghi `NgayKetThucBaoLuu`.
- **Tự chuyển sau 1 năm**: command `php artisan center:expire-leaves` quét `HocVien` đang `Bảo lưu`; hồ sơ có `NgayBaoLuu` **hơn 1 năm** được chuyển `Đã nghỉ`, điền `NgayKetThucBaoLuu = NgayBaoLuu + 1 năm`, ghi `AuditLog` và đồng bộ Neo4j. Hồ sơ `Bảo lưu` cũ thiếu ngày được neo mốc hiện tại để không bị chuyển nhầm. `--dry-run` xem trước; scheduler chạy hằng ngày **01:15**.
- **Kiểm tra ngay khi nhập liệu**: nếu Admin nhập/backdate `NgayBaoLuu` quá 1 năm, form lưu hồ sơ ở trạng thái `Đã nghỉ` thay vì giữ `Bảo lưu`.
- **Thống kê theo năm**: Dashboard Admin thêm thẻ **Đang bảo lưu** và bảng **Học viên bảo lưu theo năm** (tổng lượt, đang bảo lưu, đã nghỉ, đã trở lại), tính theo `NgayBaoLuu`. CSV học viên bổ sung cột **Ngày bảo lưu** và **Ngày kết thúc bảo lưu**.
- **Index & seed**: index `HocVien.NgayBaoLuu` (`hv_leave_date`) trong `Mongo::indexDefinitions()` và `database/scripts/mongo-init.js`.

### Kiểm chứng
- `tools/_e2e.ps1`: **59/59 PASS**, `fail=0`; thêm 7 kiểm tra: tạo hồ sơ → đổi `Bảo lưu` ghi `NgayBaoLuu`, dry-run không chuyển hồ sơ mới, backdate >1 năm → command chuyển `Đã nghỉ` kèm `NgayKetThucBaoLuu`, dashboard hiển thị bảo lưu theo năm, fixture tự dọn.
- `php -l` `Center.php`, `DashboardController.php`, `Mongo.php`, `routes/console.php` OK; `view:cache` OK; `center:index` **44 index** (có `hv_leave_date`); `schedule:list` có `center:expire-leaves` lúc 01:15; `center:check` 4 hệ OK.

## 2026-12-13 — Giáo viên đăng ký đổi ca / nhờ thay giáo viên (v1.6.6)

### Thêm mới
- **Trang `/schedule/requests`** cho Admin và Giáo viên. GV chọn buổi `Dự kiến` từ hôm nay của mình, gửi **Đổi ca** (ngày/giờ/phòng mới) hoặc **Thay giáo viên** (chọn GV đang làm việc). Mỗi buổi chỉ có một yêu cầu đang chờ; mọi thay đổi vẫn phải qua admin duyệt.
- **Collection `YeuCauDoiLich`** (`MaYeuCau = YC…`): lưu người gửi, GV được nhờ, đề xuất mới, lý do, trạng thái `Chờ GV nhận → Chờ duyệt → Đã duyệt` (hoặc `Từ chối` / `Đã huỷ`), phản hồi, người xử lý; index cho hàng đợi và tra cứu theo GV/buổi.
- **GV được nhờ phản hồi**: nhận lời chuyển yêu cầu sang `Chờ duyệt`; từ chối kèm lý do. Cả hai trường hợp đều gửi thông báo in-app cho **GV gửi** và **toàn bộ tài khoản Admin**, đồng thời hiện ngay trong hàng đợi `/schedule/requests` và thẻ trên `/schedule`.
- **Admin duyệt**: chỉ duyệt yêu cầu `Chờ duyệt`; hệ thống gọi lại `moveSession()` / `substituteSession()` (tắt thông báo trùng), kiểm tra buổi còn `Dự kiến` và GV hiện tại chưa đổi. Sau khi duyệt, gửi **một thông báo** cho GV, GV gốc và **toàn bộ học viên `Đang học`/`Bảo lưu` của lớp** kèm lịch mới; từ chối/huỷ chỉ đổi trạng thái yêu cầu, **không sửa** `BuoiHoc`.
- **Menu & badge**: Admin có mục **Yêu cầu đổi ca** (badge số yêu cầu đang chờ), GV có mục tương ứng (badge số lời nhờ chờ nhận); thẻ cảnh báo hàng đợi xuất hiện trên `/schedule` của Admin.
- **Kiểm soát phạm vi**: GV chỉ thấy yêu cầu mình gửi hoặc được nhờ; không thể gửi cho buổi của GV khác, buổi ngoài `Dự kiến`, ngày quá khứ, GV đã nghỉ/trùng lịch; admin không tạo thay GV. Mọi bước ghi `AuditLog` collection `YeuCauDoiLich` (và `LichSuLich` khi áp thay đổi).

### Kiểm chứng
- `tools/_e2e.ps1`: **52/52 PASS**, `fail=0`; thêm luồng thật GV11 nhờ GV12 dạy thay → GV12 nhận → Admin duyệt → kiểm tra `BuoiHoc` chuyển `GV12`/`Dạy thay`, học viên lớp TA02 nhận thông báo, `NguoiXuLy` là admin; nhánh GV12 **từ chối** → admin nhận thông báo, `BuoiHoc` không đổi; luồng **Đổi ca** do GV gửi → admin duyệt → buổi chuyển đúng ngày/giờ và học viên nhận thông báo; học viên bị chặn 403 khỏi hàng đợi yêu cầu. Fixture buổi/Neo4j/yêu cầu/thông báo/audit tự dọn.
- `tools/_smoke3.ps1` và `_smoke5.ps1` chạy lại không hồi quy; `php -l` các file PHP + `route:list --path=schedule/requests` (6 route) OK; đã copy file vào container `app` và chạy `view:clear`.
- `YeuCauDoiLich` xuất hiện trong `/health`; collection được khai báo trong bộ dọn dữ liệu demo và index runtime `Mongo::indexDefinitions()`.

## 2026-12-13 — Bảng công: thu nhập chốt tới hiện tại (v1.6.5)

### Thay đổi
- **Thu nhập chốt tính đến hiện tại**: thẻ **Thu nhập chốt** ở `/timesheet` bỏ dòng “tối đa …” và chỉ cộng thù lao các buổi **đã diễn ra tính đến hôm nay** (trừ buổi `Đã huỷ`), không cộng buổi tương lai. Áp dụng cho cả Admin xem bảng công của giáo viên và giáo viên xem bảng công của mình.
- **Bảng công ghi rõ mốc tính**: thẻ hiển thị `tính đến dd/mm/yyyy`; phần ghi chú dưới bảng nêu rõ thu nhập là **tạm tính** theo buổi đã diễn ra, buổi bị dạy thay không tính cho GV gốc và buổi dạy thay tính cho người dạy.

### Kiểm chứng
- `tools/_e2e.ps1`: **28/28 PASS**, `fail=0`; assertion `timesheet page renders salary to date` kiểm tra có `Thu nhập chốt`, có `tính đến` và **không còn** `tối đa `.
- `php -l` `app/Services/Center.php` và view `timesheet.blade.php` OK; đã copy file thay đổi vào container `app`, chạy `view:clear`.
- Kiểm tra thực tế `/timesheet?gv=GV11` (Admin) và `/timesheet` (GV11): `Thu nhập chốt` = **500.000 ₫**, hint `tính đến 13/12/2026`, không còn dòng “tối đa”; 2 buổi đã diễn ra trong tháng được tính, các buổi tương lai để `—`.

## 2026-12-13 — Hình thức thanh toán & xác nhận thanh toán full (v1.6.4)

### Thay đổi
- **Bỏ nút “Lưu hình thức”**: bảng công nợ `/finance` giữ bộ chọn `Online (QR)` / `Trực tiếp (offline)` nhưng chỉ còn **một nút Xác nhận** cho mỗi phiếu còn nợ. Bấm Xác nhận sẽ lưu hình thức đang chọn **và** ghi nhận thanh toán full phần còn nợ trong cùng một thao tác (`POST /finance/confirm-cash` nhận thêm `HinhThucThanhToan`), không còn thao tác chỉ đổi hình thức.
- **Xác nhận full, không thu một phần**: form **Thu học phí** bỏ ô số tiền; server tự tính đúng `HocPhiLop - Đã đóng`. `POST /finance/pay` từ chối mọi số tiền khác số còn nợ; nút Xác nhận ở bảng công nợ cũng thu đúng toàn bộ phần còn nợ. Sau khi thu đủ, controller chuyển thẳng về `/finance?debt=1` để dòng vừa thu biến mất khỏi công nợ.
- **Phiếu Online cũng có nút Xác nhận ở bảng công nợ**: Admin có thể xác nhận thủ công cho cả phiếu Online (ghi `HinhThuc=Chuyển khoản`) lẫn Trực tiếp (`HinhThuc=Tiền mặt`); bảng công nợ chỉ còn nút **Xác nhận**, không còn nút **Xem mã QR** (QR dành cho học viên vẫn nằm ở phiếu thu tháng). Phiếu thu tháng Trực tiếp dùng nút **Xác nhận** (full số tiền phiếu tháng).
- **QR tự ghi nhận thanh toán**: học viên bấm **Ghi nhận thanh toán** ở phiếu `Online` → `POST /finance/qr-confirm` tạo ngay phiếu thu `HinhThuc=QR`, bút toán sổ quỹ và chuyển phiếu ghi danh/phiếu tháng sang **Đã đóng/Đã thanh toán**; không còn trạng thái *Chờ đối soát*. Admin vẫn nhận thông báo để theo dõi.
- **Đối soát phiếu tháng theo phiếu được thu**: `ThanhToan` có thêm `MaPhieu` khi thu từ phiếu tháng; `syncInvoiceStatus()` ưu tiên thanh toán gắn đúng phiếu, phần thanh toán không gắn vẫn phân bổ luỹ kế như trước.
- **Học viên gọn hơn**: `/finance` của học viên bỏ hẳn bảng **Công nợ theo phiếu ghi danh** (dư thừa so với phiếu thu tháng) và bỏ bộ lọc/CSV theo phiếu ghi danh; thống kê, bộ lọc `?debt=1`, badge menu chuyển sang phiếu thu tháng chưa đóng.
- **Tình trạng học phí nhị phân**: bảng công nợ chỉ còn **Đã đóng** / **Chưa đóng**, bỏ nhãn *Đóng một phần* (trước đây hiện khi đã thu một phần nhưng chưa đủ học phí). Cột **Đã đóng** / **Còn nợ** vẫn giữ số tiền chi tiết.

### Kiểm chứng
- `tools/_smoke5.ps1`: **40/40 PASS** (QR tự ghi nhận phiếu tháng + phiếu ghi danh, không còn nút Lưu hình thức / Xem mã QR ở công nợ, chọn Trực tiếp + xác nhận full phiếu tháng, chặn thu một phần, xác nhận full phiếu ghi danh, phiếu đã thu biến mất khỏi `?debt=1`, chặn QR cho phiếu Trực tiếp, sổ quỹ 4 bút toán, chống tạo trùng phiếu tháng, tình trạng công nợ chỉ còn Đã đóng/Chưa đóng, phân quyền 403); fixture DK98T/DK98U + KN98/LH98 tự dọn (không còn `DK98`/`KN98`).
- `tools/_smoke.ps1`, `_smoke2.ps1`, `_smoke3.ps1`, `_smoke4.ps1`: chạy lại đều **exit 0**.
- `php -l` các file PHP thay đổi OK; `route:list --path=finance` có **7 route**; đã copy file thay đổi vào container `app` và chạy `view:clear`.

## 2026-12-13 — Thanh toán QR học phí & phiếu thu theo tháng (v1.6.2)

### Thêm mới
- **Hình thức thanh toán của phiếu ghi danh**: thêm trường `HinhThucThanhToan` (`Online` mặc định / `Trực tiếp`) vào `Center::META['DangKy']`, hiển thị trong form CRUD `/data/DangKy`, chọn được khi ghi danh tại `/enrollment`; dữ liệu cũ thiếu trường được hiểu là `Online`.
- **Thanh toán QR (VietQR/NAPAS 247)**: `App\Support\VietQr` sinh payload EMVCo + CRC16, `config/payment.php` đọc `PAYMENT_BANK_BIN/ACCOUNT/OWNER/LABEL/DUE_DAY`, mã QR vẽ phía trình duyệt bằng `public/js/qrcode.min.js` (không gọi dịch vụ ngoài, CSP không đổi).
- **Luồng xác nhận**: phiếu `Online` còn nợ (hoặc phiếu thu tháng chưa thu) có nút **Thanh toán QR**; modal hiện số tiền, tài khoản nhận, nội dung chuyển khoản; học viên bấm **Xác nhận thanh toán** → `POST /finance/qr-confirm` ghi cờ `ChoXacNhanQR` trên `DangKy`/`PhieuThuThang` và gửi thông báo **“Xác nhận thanh toán QR học phí”** cho mọi tài khoản Admin, kèm học viên, khoá, lớp, tháng, số tiền. Chặn xác nhận trùng, chặn xác nhận hộ, chặn phiếu `Trực tiếp`.
- **Phiếu thu theo tháng**: collection mới `PhieuThuThang` (`Id`, `MaPhieu` `PTT0001`, `MaDangKy`, `MaHV`, `MaLop`, `MaKyNang`, `Thang` `YYYY-MM`, `SoBuoi`, `DonGiaBuoi`, `SoTien`, `HanThanhToan`, `TrangThai`, cờ QR, `TaoLuc/TaoBoi`). `POST /finance/monthly` (Admin) chọn tháng + khoá + hạn thanh toán, tạo phiếu cho học viên đang học/bảo lưu, **idempotent theo (MaDangKy, Thang)**, gửi thông báo “Học phí Tháng …” cho từng học viên và ghi audit; học phí tháng = `DonGia × số buổi thực tế` (fallback đếm lịch tuần trong tháng, tôn trọng ngày khai giảng/kết thúc lớp).
- **Đối soát**: khi Admin ghi nhận thu tiền (`/finance/pay`), cờ chờ QR của phiếu ghi danh được tắt và trạng thái các phiếu tháng được cập nhật luỹ kế (`Chưa thanh toán` → `Đã thanh toán`).
- **Giao diện `/finance`**: lối vào **Tài chính → Học phí & công nợ → Tạo phiếu thu theo tháng** (menu con, chỉ Admin) và nút **＋ Tạo phiếu thu theo tháng** ngay dưới thẻ thống kê (nhảy tới khối tạo phiếu); thêm cột **Hình thức** + **Thanh toán**, badge *Chờ xác nhận QR*, thẻ thống kê *Chờ xác nhận QR*; bảng **Phiếu thu theo tháng** có bộ lọc tháng, nút QR và trạng thái; modal QR dùng `<dialog>` + JS cục bộ.
- **Vận hành**: index `PhieuThuThang` (`invoice_month_status`, `invoice_enrollment_month`, `invoice_student_month`), seed `mongo-init.js`, `/health`, `center:check`, `center:demo --fresh` và chuẩn hoá demo bổ sung trường/collection mới.

### Kiểm chứng
- `tools/_smoke5.ps1`: **23/23 PASS** (payload VietQR + CRC16, nút QR theo hình thức, xác nhận QR phiếu ghi danh/phiếu tháng, thông báo Admin & học viên, tạo phiếu tháng + chống trùng, phân quyền 403), fixture LH98/KN98 tự dọn; dữ liệu về baseline `DangKy=116 · PhieuThuThang=0 · ThongBao=97`.
- `php -l` các file PHP thay đổi OK; `route:list --path=finance` có 5 route; build lại `app` + `scheduler`.

## 2026-12-13 — Thu gọn không gian giáo viên (v1.6.1)

### Thay đổi
- **Menu giáo viên còn 4 nhóm / 12 mục**: Hôm nay (Bảng điều khiển) · Lớp tôi dạy (Lớp phụ trách, Học viên lớp tôi, Ghi danh lớp tôi) · Giảng dạy (Thời khóa biểu tuần, Điểm danh buổi học, Sổ điểm lớp tôi, Lịch sử học vụ, Bảng công của tôi) · Tra cứu (Khóa học, Mạng lưới lớp tôi, Hồ sơ & mật khẩu). Bỏ hẳn nhóm **Học phí**, mục **Buổi học của tôi**, **Phòng học**, **Nhân sự**.
- **Chặn thật ở server**: `GET /finance` và `/finance/receipt/{id}` chuyển sang `Role:Admin,HocVien`; `GET /schedule` chuyển sang `Role:Admin,HocVien`; `GET /export/tuition` trả 403 với GiaoVien; `Center::visible()` bỏ `PhongHoc`/`NhanSu` khỏi phạm vi GiaoVien. Giáo viên vào các URL này đều **403**, không còn đường vòng bằng địa chỉ trực tiếp.
- **Giữ đúng nghiệp vụ giáo viên**: `/academic/schedule` vẫn 200 (thời khóa biểu tuần theo lớp mình), điểm danh/sổ điểm/học bạ/bảng công/mạng lưới lớp tôi giữ nguyên.
- **Bỏ phép tính công nợ không còn dùng**: `Center::navBadges()` không gọi `navDebt()` với GiaoVien, giảm một truy vấn mỗi lần tải trang; badge công nợ chỉ còn Admin/Học viên. CSV `enrollments` của giáo viên chỉ còn cột ghi danh, bỏ **Học phí / Đã đóng / Còn nợ**; `/export/tuition` trả 403.
- **Không còn liên kết chết**: empty state bảng công của giáo viên trỏ `/academic/schedule` thay vì `/schedule`; view giáo viên không còn link tới các URL đã chặn.

### Kiểm chứng
- `tools/_smoke3.ps1`: **58/58 dòng**, 0 MISSING/FAIL/LEAK (7 ca 403 và kiểm menu sạch); `tools/_e2e.ps1`: **28/28 PASS**, baseline `50|115|81|152|129`; `tools/_smoke4.ps1`: 19/19; `database/scripts/smoke.ps1`: trang GV đổi sang `/academic/schedule`, thêm 4 ca 403.
- `php -l` 5 file thay đổi OK; `view:cache` OK; `route:list --except-vendor` **49 route**; `center:check` 4/4; build lại `app` + `scheduler`, 7 container running.

### Tài liệu
- `ROLE_MATRIX` (bảng quyền, route, menu, §9), `FUNCTIONAL_AUDIT`, `DEMO_GUIDE`, `TEST_REPORT` (§15), `SCREENSHOT_GUIDE`, `README` cập nhật theo phạm vi giáo viên mới.

## 2026-12-12 — Học viên tự đăng ký khoá học, quản trị viên duyệt & xếp lớp (v1.6.0)

### Thêm mới
- **Danh mục khoá học `/courses`** cho mọi vai trò đã đăng nhập: thẻ khoá gồm mã, tên, chuyên ngành, hình thức, số buổi, đơn giá, **học phí = `DonGia × SoBuoi`**, số lớp đang mở, chỗ trống, ngày khai giảng gần nhất và mô tả. Học viên thấy trạng thái đơn của mình; nút **Đăng ký khoá này** gửi nguyện vọng ca học kèm đơn.
- **Collection `DangKyKhoaHoc`** tách khỏi `DangKy`: `MaDangKyKhoa` (`DKKH001`), `MaHV` (lấy từ phiên, không nhận từ form), `MaKyNang`, `TrangThai` (`Chờ xếp lớp` mặc định / `Đã xếp lớp` / `Từ chối` / `Đã huỷ`), `MaLop`, `NgayDangKy`, `GhiChu` (nguyện vọng), `PhanHoi`, `NguoiXuLy`, `XuLyLuc`, `CapNhatLuc`. Index mới: `(MaHV, MaKyNang, TrangThai)`, `(MaKyNang, TrangThai)`, `(NgayDangKy: -1)`.
- **Chặn trùng & điều kiện**: một học viên chỉ có một đơn đang hiệu lực cho mỗi khoá; không đăng ký khoá đã ngừng, khoá đang theo học ở lớp khác hoặc hồ sơ `Đã nghỉ`; học viên được **huỷ đơn** khi còn `Chờ xếp lớp` rồi đăng ký lại. Đơn chờ **không chiếm chỗ** — sĩ số/công nợ/đồ thị chỉ thay đổi khi xếp lớp thật.
- **Thông báo trong ứng dụng**: mỗi đơn mới gửi `Học viên đăng ký khoá học` cho toàn bộ tài khoản Admin (kèm tên HV, mã khoá, nguyện vọng); từ chối đơn gửi thông báo kèm lý do cho đúng học viên; gửi lịch khai giảng gửi cho học viên đang học của lớp.
- **Trang duyệt `/enrollment/requests` (Admin)**: thẻ thống kê chờ/đã xếp/từ chối/tổng; lọc `q` + trạng thái; gom đơn chờ **theo khoá**, hiện `n đơn chờ` cạnh sĩ số từng lớp, chọn lớp rồi **Ghi danh cả nhóm** (gọi lại `Center::enroll()` nên vẫn kiểm sĩ số/trùng lịch/học phí, báo lỗi từng đơn), **Từ chối** kèm lý do, **Gửi thông báo lịch khai giảng** (in-app + email tuỳ chọn, tối đa 200 địa chỉ) và liên kết **Xếp lớp lẻ** sang `/enrollment?student=…&skill=…`.
- **Menu & badge**: Admin thêm mục *Đào tạo › Đơn đăng ký khoá* (mục con Chờ xếp lớp / Đã xếp lớp, badge `donKhoa` màu cảnh báo); học viên có *Của tôi › Khóa học & đăng ký* trỏ `/courses`, thay mục `/data/KyNang` cũ (trang đó lọc theo lớp đã ghi danh nên học viên mới thấy rỗng). Dashboard Admin thêm thẻ **Đơn chờ xếp lớp**; dashboard học viên thêm bảng **Đơn đăng ký khoá học**.
- **Tiện ích tạo lớp**: `/data/LopHoc?khoa=KN05` mở sẵn form và chọn trước khoá học (dùng từ nút “Tạo lớp cho khoá” ở trang duyệt).
- **Seed/demo & nhãn dữ liệu**: `center:demo` tạo 6 đơn mẫu (KN01/KN02/KN03/KN04) + 1 thông báo mẫu cho Admin; `Demo::cleanup()` xoá `DangKyKhoaHoc`; `/health` có dòng *Đơn đăng ký khoá*, `/audit` có nhãn *Đơn đăng ký khoá học*.

### Kiểm chứng
- `tools/_smoke4.ps1` (mới): **19/19 phép kiểm PASS** (gồm 4 ca âm tính 403) + dọn fixture sạch — Admin xem `/courses`/`/enrollment/requests`, ghi danh nhóm 1/1 đơn vào lớp kiểm thử, đơn chuyển `Đã xếp lớp`, `HocPhiLop = 100.000 × 4 = 400.000`, gửi lịch → HV nhận “khai giảng” + link `/class/LH99`, từ chối đơn kèm lý do → HV nhận thông báo, `/health` + dashboard + preset lớp, và 4 ca âm tính (HV vào trang duyệt, HV xếp lớp, GV tự đăng ký, GV vào trang duyệt → **403**); fixture xoá về `DangKy=115`, `DKKH=6`, Neo4j **178 node / 402 quan hệ**.
- `_smoke3.ps1` **53/53 dòng** (0 MISSING, các ca chặn đúng); `_e2e.ps1` **26/26 PASS**, tự dọn baseline `50|115|81|152|129`; `php database/scripts/lint.php` → **`ALL_PHP_OK (41 files)`**; `view:cache` biên dịch toàn bộ Blade; `route:list --except-vendor` **49 route**; `center:check` **4/4 OK**; build lại Docker `app` + `scheduler`, 7 container running.

### Tài liệu
- `README`, `ROLE_MATRIX`, `FUNCTIONAL_AUDIT`, `TEST_REPORT`, `DEMO_GUIDE`, `DATABASE_MAPPING`, `SCREENSHOT_GUIDE` cập nhật luồng đăng ký khoá, route/quyền, kịch bản demo 7 bước và ảnh minh chứng mới.

## 2026-12-12 — Gỡ tên hệ CSDL khỏi giao diện (v1.5.1)

### Thay đổi
- **Trang đăng nhập**: bỏ dải chip `MongoDB / Redis / Cassandra / Neo4j` (kèm CSS `.auth-stack`); dòng ghi chú còn “Trung tâm Toán học · Nhóm 12”.
- **Footer** toàn hệ thống: “Trung tâm Toán học MathCenter · Nhóm 12” (trước là danh sách 4 hệ).
- **Trang `/health`** giữ nguyên chức năng nhưng đổi tên hiển thị thành **Tình trạng dữ liệu** (menu Quản trị hệ thống + tiêu đề trang); 4 khối đổi thành *Dữ liệu hồ sơ / Bộ đệm phiên / Sổ học vụ / Mạng lưới quan hệ*; bỏ các chữ `collection`, `document`, `SyncLog`, `LichSuDangNhap`, “adapter FastAPI”.
- **Nhãn nghiệp vụ thay tên CSDL**: dashboard quản trị (“Bản ghi đồng bộ lỗi”, “Bộ đệm truy vấn”), hồ sơ (“10 lượt gần nhất”), điểm danh, sổ điểm, chi tiết lớp (“bản lưu tạm”, “bản ghi đồng bộ”), biên lai, thông báo, nhật ký điều phối lịch, tải giảng dạy (“Buổi đã đồng bộ”), nhật ký kiểm toán (“bảng dữ liệu” thay collection), đồ thị (“điểm” thay node).
- **Thông báo lỗi trung tính**: “Không kết nối được cơ sở dữ liệu”, “Hệ thống dữ liệu tạm thời không phản hồi — đang hiển thị bản ghi lưu gần nhất”, “đồng bộ dữ liệu thất bại”, “Không tải được dữ liệu mạng lưới”.
- **Kiểm thử & tài liệu**: marker `_smoke*.ps1` cho `/health` đổi sang `Nhật ký đăng nhập`; cập nhật `README`, `ROLE_MATRIX`, `DEMO_GUIDE`, `SCREENSHOT_GUIDE`, `FUNCTIONAL_AUDIT`, `TEST_REPORT`, `DATABASE_MAPPING` theo tên hiển thị mới.

### Kiểm chứng
- `Select-String -Pattern 'MongoDB|Neo4j|Cassandra|Redis'` trên `resources/views` và `app/Http/Controllers` → 0 dòng (tên hệ chỉ còn trong repository/namespace kỹ thuật như `MongoDB\BSON`, facade `Redis`).
- `php database/scripts/lint.php` → `ALL_PHP_OK (40 files)`; `php artisan view:cache` biên dịch toàn bộ Blade không lỗi.
- **Runtime Docker**: build lại `app`/`scheduler`; `GET /login` 200 – 0 chuỗi tên hệ; `GET /health` 200 – 0 chuỗi tên hệ (trước khi sửa: 4 khối trơ tên hệ); quét 17 trang Admin + 5 trang Giáo viên + 4 trang Học viên → 0 chuỗi `MongoDB/Neo4j/Cassandra/Redis/NoSQL`; `_smoke3.ps1` 53/53 dòng – 0 MISSING – 0 FAIL (8 ca âm tính chặn đúng, marker `/health` mới `Nhật ký đăng nhập`); `center:check` 4/4 OK, Neo4j 178 node / 402 quan hệ.

## 2026-12-12 — Bỏ vai trò trợ giảng (v1.5.0)

### Thay đổi
- **Mô hình vai trò** chỉ còn Admin / GiaoVien / HocVien: bỏ `MaTroGiang` khỏi `LopHoc`/`BuoiHoc`, bỏ index `class_assistant`, bỏ mọi nhánh `$or` theo trợ giảng trong `Center` (scope, kiểm tra trùng lịch, tải giảng dạy, gợi ý GV, kỹ năng), `ScheduleController`, `DashboardController`, `TimesheetController` (chỉ nhận `LoaiNS = Giáo viên`) và `Demo`.
- **Giao diện**: bỏ nhãn/thẻ `TG`, monogram `TG`, khối “Buổi hỗ trợ”, cột trợ giảng ở lớp/buổi, lọc vai trò trợ giảng ở `/accounts`, `/notifications/send`, `/login`.
- **Seed & đồ thị**: `LoaiNS` chỉ còn `Giáo viên`/`Nhân viên`; mã `TG01…TG15` trong 3 file seed đổi thành `GV16…GV30`; xoá quan hệ `HO_TRO`, `HO_TRO_BUOI`; `center:demo` tự chuẩn hoá dữ liệu cũ (đổi `LoaiNS`, `$unset` `MaTroGiang`, xoá quan hệ trợ giảng) khi chạy.
- **Nâng cấp DB đang chạy**: `center:index` xoá index lỗi thời `LopHoc.class_assistant` nếu còn (`Mongo::dropIndexes()`, idempotent); `center:init`/`center:demo` đổi mã nhân sự cũ `TG01…TG15` → `GV16…GV30` (cấp số GV kế tiếp) ở `NhanSu`, `TaiKhoan` (`TenDangNhap`/`MaNguoiDung`), `BuoiHoc` (`MaGiaoVien`/`MaGiaoVienGoc`), `ThongBao` (`MaNguoiDung`) và `:NhanSu.maNS` trong Neo4j — đổi tại chỗ nên vẫn giữ 178 node.
- **Tài liệu**: README, `ROLE_MATRIX`, `DATABASE_MAPPING`, `NOSQL_IMPLEMENTATION`, `DEMO_GUIDE`, `FUNCTIONAL_AUDIT` cập nhật theo 3 vai trò.

### Kiểm chứng
- `php database/scripts/lint.php` → `ALL_PHP_OK (40 files)`; `php artisan view:cache` / `view:clear` biên dịch toàn bộ Blade thành công; `node --check` sạch với 2 file seed JS (bỏ dòng `use` của mongosh khi kiểm tra).
- Quét lại `app/`, `resources/`, `database/`, `tools/` và `docs/`: mã nguồn không còn `MaTroGiang`, `isAssistant`, mã `TG01…TG15`; `Demo.php` chỉ giữ khối dọn dữ liệu cũ (đổi `LoaiNS = 'Trợ giảng'` → `Giáo viên`, `$unset MaTroGiang`, xoá quan hệ `HO_TRO`/`HO_TRO_BUOI`, đổi mã `TGxx` → `GVyy`); `routes/console.php` chỉ giữ guard xoá index `class_assistant`; tài liệu chỉ còn mục lịch sử ở `CHANGELOG` và các dòng `TG01` đã ghi chú trong `TEST_REPORT`.
- `script(1).sql` (UTF-16LE) và `DBNeo4j(1).cypher`: 0 lần khớp `MaTroGiang`/`HO_TRO`/`TG\d{2}`; seed Mongo 34 nhân sự chỉ còn `Giáo viên` (30) và `Nhân viên` (4), không còn mã `TG`.
- Dọn file nháp trong `tools/`: xoá 95 file log/quét tạm, giữ 4 script kiểm thử chính (`_smoke3.ps1`, `_e2e.ps1`, `_phaseb.ps1`, `_phasec.ps1`), các script chẩn đoán cũ và 5 file kết quả được tài liệu tham chiếu.
- `center:demo` chạy lại trên DB cũ sẽ chuẩn hoá hồ sơ, đổi mã nhân sự, xoá trường và quan hệ trợ giảng còn sót.
- **Runtime trên Docker (12/12/2026)**: 7/7 container `Up`; `center:init` chuẩn hoá 15 hồ sơ, đổi `TG01…TG15` → `GV16…GV30`, xoá index `class_assistant`; `_smoke3.ps1` 53/53 dòng – 0 MISSING (8 ca âm tính chặn đúng), tài khoản `GV16` vào dashboard/timesheet/attendance OK; `_e2e.ps1` `ALL CHECKS PASSED` (`fail=0`, hoàn nguyên baseline `50|115|81|152|129`); `_phaseb.ps1` và `_phasec.ps1` đều `ALL PASS`; `center:check` MongoDB/Redis/Cassandra/Neo4j OK, Neo4j **178 node / 402 quan hệ**. Chi tiết ở `TEST_REPORT` §13.2.

## 2026-12-12 — Phase C: xuất CSV có lọc, header bảo mật, email & lưu trữ (v1.4.0)

### Thêm mới
- **Xuất CSV có bộ lọc**: `/export/{type}` nhận `q`, `class`, `status`, `debt`, `from`, `to`; riêng `audit` nhận thêm `collection`, `action`, `actor`. Bộ lọc dùng chung `Center::auditWhere()` / `combineWhere()` với trang danh sách nên file CSV khớp đúng điều kiện đang xem. CSV audit giới hạn 5.000 dòng, có cột **Thay đổi** (`field: trước -> sau`).
- **Chống CSV injection**: mọi ô chuỗi bắt đầu bằng `=`, `+`, `-`, `@`, tab hoặc CR được thêm tiền tố `'` trước khi ghi; số/ngày vẫn giữ nguyên kiểu. Response có `Content-Type: text/csv; charset=UTF-8`, BOM UTF-8 và `Cache-Control: no-store`.
- **Header bảo mật toàn cục**: middleware `SecurityHeaders` (append trong `bootstrap/app.php`) thêm `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, CSP và HSTS khi request là HTTPS. Header do controller tự đặt không bị ghi đè.
- **Email thông báo**: form gửi hàng loạt có `send_email`; `Center::notificationEmails()` chỉ lấy email hợp lệ từ `HocVien`/`NhanSu`, tối đa **200 người/lần**; `CenterNotification` gửi từng người, lỗi một địa chỉ không chặn in-app. Audit ghi `Kenh=in-app+email`, `EmailGui`, `EmailLoi`; mặc định `MAIL_MAILER=log`, đổi SMTP khi triển khai.
- **Chính sách lưu trữ**: `config/retention.php` + `RETENTION_AUDIT_DAYS` (365), `RETENTION_NOTIFICATION_DAYS` (90, chỉ thông báo đã đọc), `RETENTION_LOGIN_DAYS` (365). Lệnh `center:prune` có `--dry-run`, `--force`, chặn ngưỡng quá thấp (audit/login ≥30 ngày, thông báo ≥7 ngày), ghi audit khi thực sự xoá.
- **Scheduler**: container `scheduler` chạy `php artisan schedule:work`; `center:prune` hằng ngày 02:30 và `center:index` thứ Hai 02:15, đều `withoutOverlapping()`.
- **Giao diện**: nút **Xuất CSV** mang đúng bộ lọc hiện tại ở danh mục dữ liệu, học phí/công nợ, điểm danh, sổ điểm, sổ buổi học và nhật ký; trang `/audit` có lọc `q`, `collection`, `action`, `actor`, `from`, `to` + thẻ thống kê + phân trang.

### Sửa lỗi
- **429 oan giữa các route**: mọi `throttle:*` trong `routes/web.php` dùng chung bucket mặc định `domain|IP`, nên giới hạn nhỏ nhất (`throttle:10,1` của gửi thông báo) chặn cả trang sau ~10 request. Đã đặt prefix riêng cho từng nhóm: `login`, `web`, `password`, `data`, `academic`, `export`, `schedule`, `notif-read`, `notif-send`, `finance`, `enrollment`, `accounts`.
- **Test harness ổn định**: `tools/_phasec.ps1` xoá riêng các bucket throttle của app trước khi chạy (không xoá session/cache), dùng `ResponseUri` thay `RequestMessage.RequestUri` sau redirect trên PowerShell 5.1, và ép `CsvRows` trả mảng để CSV một dòng không bị PowerShell unwrap thành scalar.

### Kiểm chứng
- `tools/_phasec.ps1`: **44/44 PASS** — security headers; trang audit/compose; CSV BOM + chặn công thức; lọc học viên/ghi danh/học phí (gồm `debt`); scope GV/HV và 403 audit; gửi email qua log mailer (`email 1/1`) + audit `in-app+email`; lọc audit; `center:prune` (guard, dry-run, xoá thật) + scheduler; dọn fixture về baseline `14|0|50`.
- `tools/_smoke3.ps1`: **45/45 Check**, `MISSING=0`; `tools/_phaseb.ps1`: **30/30 PASS**; `tools/_e2e.ps1`: **26/26 PASS**, `fail=0`, baseline khôi phục.
- `php -l` sạch **40 file**; `route:list --except-vendor` **42 route**; `view:cache` / `view:clear` thành công; `docker compose ps` đủ **7 container** (app, scheduler, mongo, redis, cassandra, neo4j, adapter).

### Tài liệu
- `README.md`: thêm Phase C vào bảng lệnh/chức năng/kiểm thử, ghi rõ 7 container và cách chạy `_phasec.ps1`.
- `docs/TEST_REPORT.md`: thêm T8/§12 Phase C (44 phép kiểm), cập nhật môi trường 7 container và giới hạn email.
- `docs/ROLE_MATRIX.md`: ghi quyền gửi email, lọc/CSV audit và endpoint prune/scheduler.
- `docs/FUNCTIONAL_AUDIT.md`, `docs/DATABASE_MAPPING.md`, `docs/NOSQL_IMPLEMENTATION.md`, `docs/DEMO_GUIDE.md`, `docs/SCREENSHOT_GUIDE.md`: cập nhật 7 container, email/CSV/retention và ảnh minh chứng Phase B/C.

## 2026-12-12 — Nhật ký kiểm toán, thông báo hàng loạt, học bạ & xuất CSV (v1.3.0)

### Thêm mới
- **Nhật ký kiểm toán** (Mongo `AuditLog`): `Center::writeAudit()` ghi hành động, collection, bản ghi, **chỉ các trường thay đổi** (tối đa 20 trường, 240 ký tự/trường), người thực hiện, vai trò, IP, thời gian; lỗi audit không làm hỏng nghiệp vụ. `AuditController@index` + `/audit` (chỉ Admin) lọc theo từ khoá/collection/hành động/người thực hiện/khoảng ngày, phân trang 25 dòng, thẻ thống kê 24 giờ.
- **Thông báo hàng loạt**: `NotificationController@compose|send` + `/notifications/send` (chỉ Admin) chọn đối tượng `all` / `role` / `class` / `user`, xem trước số người nhận, kiểm tra tiêu đề ≤150 ký tự, nội dung ≤1000, liên kết nội bộ bắt đầu bằng `/`; ghi audit và xoá cache đếm chưa đọc.
- **Hộp thư trên sidebar**: `AppServiceProvider` chia sẻ 3 thông báo mới nhất + số chưa đọc cho mọi trang; mục “Hộp thư” trong sidebar hiển thị tiêu đề, thời gian, trạng thái đọc (bọc `try/catch`, không chặn layout khi Mongo lỗi).
- **Học bạ học viên** `/academic/history`: tổng hợp lớp đã ghi danh, chuyên cần, điểm & xếp loại, học phí/công nợ, dòng thời gian buổi học; Admin chọn học viên/lớp/khoảng ngày, GV chỉ thấy học viên lớp mình, HV luôn bị khoá về chính mình (query `?student=` khác bị bỏ qua).
- **Xuất CSV theo quyền** `/export/{type}`: 8 loại `students`, `classes`, `enrollments`, `tuition`, `attendance`, `grades`, `schedule`, `audit`; dùng `streamDownload`, BOM UTF-8 và `fputcsv(',', '"', '')` để Excel đọc đúng tiếng Việt. Mọi loại đi qua `Center::scope()`; riêng `audit` chặn 403 với GV/HV. Bổ sung cột **Thay đổi** trong CSV audit để đối chiếu trước/sau.

### Sửa lỗi
- **`center:check` thiếu 3 collection**: bổ sung `GiaoDichTaiChinh`, `SyncLog`, `AuditLog` vào bảng số liệu (đủ 25 dòng), nhờ đó thấy ngay `AuditLog` sau kiểm thử Phase B.
- **Phạm vi chọn học viên**: dropdown học viên ở trang tra cứu được scope theo vai trò (GV = học viên thuộc lớp mình qua `DangKy` distinct; HV = chính mình), không còn lộ danh sách toàn trung tâm.
- **Kiểm chứng dữ liệu test**: `tools/_e2e.ps1` dọn thêm `AuditLog` do học viên `ZZTEST`/phiếu ghi danh tạo ra và khẳng định số audit trở lại baseline; `tools/_phaseb.ps1` dọn thông báo + audit theo tiêu đề, không phụ thuộc tiếng Việt trong console.

### Kiểm chứng
- `tools/_phaseb.ps1`: **30/30 PASS** — 3 vai trò, 8 loại CSV, chặn 403 (`GV/HV` mở `/audit`, `/notifications/send`, export audit), gửi thông báo → người nhận thấy trong `/notifications` và sidebar → audit page/CSV có bản ghi → dọn sạch `ThongBao=0`, `AuditLog=0`.
- `tools/_smoke3.ps1`: **45/45 Check** (47 dòng gồm 2 POST bị chặn), `MISSING=0`; `tools/_e2e.ps1`: **26/26 PASS**, `fail=0`, baseline `50|115|81|152|129`, audit `0`.
- `php -l` sạch `Center.php`, 4 controller mới/sửa, `AppServiceProvider`, `routes/web.php`, `routes/console.php`; `php artisan view:cache` biên dịch thành công 3 view mới; `route:list` **45 route** (42 ứng dụng + 3 vendor); `center:check` 4/4 hệ CSDL OK với **25 dòng số liệu** (bổ sung `GiaoDichTaiChinh`, `SyncLog`, `AuditLog`), Mongo 50 HV · 60 buổi · 115 ĐK · 977 điểm danh · 65 điểm · `AuditLog=0`, Neo4j 178 node / 472 quan hệ.

### Tài liệu
- `docs/DATABASE_MAPPING.md`: thêm collection `AuditLog` (khoá `AUD{uniqid}`, `ThayDoi`, giới hạn 20 trường/240 ký tự) và mẫu truy vấn/index cho `AuditLog` + `ThongBao`.
- `docs/NOSQL_IMPLEMENTATION.md`: cập nhật 9 collection phụ, bước `writeAudit()` trong luồng ghi và cặp nhất quán `AuditLog` ↔ nghiệp vụ.
- `docs/TEST_REPORT.md`: thêm T7/§11 cho Phase B (30/30), cập nhật e2e 26/26 và `center:check` 25 dòng.
- `docs/ROLE_MATRIX.md`: bảng route/permission và tồn kho menu theo 3 vai trò.

## 2026-12-12 — Bản vá P0 sau audit phân quyền (v1.2.1)

### Sửa lỗi
- **/graph?q=**: HV/GV chỉ tra được mã của mình hoặc lớp mình; mã ngoài phạm vi trả 403 (trước đây HV01 xem được lớp/học viên khác).
- **Cypher**: sửa `Graph::neighbors` dùng nhầm `b.maKyNang` thay `b.maNS`, khớp lại quan hệ phía nhân sự.
- **Lịch**: `nextSession()` đọc `BuoiHoc` tương lai trước (tôn trọng huỷ/đổi lịch), dashboard GV đọc buổi thực tế hôm nay và nhận cả lớp dạy thay ngoài lớp phụ trách.
- **Ghi lịch**: `/data/BuoiHoc` và `/data/TaiKhoan` chuyển sang **chỉ xem**; POST save/status trả 403, thay đổi qua `/schedule`/`/accounts`; mọi `setStatus` khác ghi `LichSuLich`.
- **Trợ giảng**: bảng công có dòng `MaTroGiang`, thống kê `support/supportHours` (không cộng trùng thù lao GV chính); menu/thẻ vai trò/nút điểm danh đổi nhãn theo `isAssistant()`; `attendanceClasses()` mặc định hôm nay.
- **Điểm danh**: kiểm tra `BuoiHoc.Ngay` khớp form, roster nhận `Đang học`/`Bảo lưu`/`Đã hoàn thành`; `makeupSession()` bắt buộc GV đang làm việc; `freeSlots()` tính cả trợ giảng và buổi thực tế; `generateSessions()` xoá cache lớp.
- **Học viên**: `myClassIds()` gồm lớp `Đã hoàn thành` để xem lịch sử; badge/thẻ vai trò đếm cùng nguồn, nhãn “lớp đã ghi danh”.

### Kiểm chứng
- `tools/_smoke3.ps1`: **45/45 PASS** (thêm graph scope, read-only `BuoiHoc`, TG01 dashboard/timesheet).
- `tools/_e2e.ps1`: **25/25 PASS**, `fail=0`, baseline `50|115|81|152|129` khôi phục.
- `center:check`: 4 hệ CSDL OK; 60 buổi, 977 điểm danh; Cassandra 977/977/65/65/0; Neo4j 178 node / 472 quan hệ.

## 2026-12-12 — Sổ buổi học, tải giảng dạy, bảng công & thông báo (v1.2.0)

### Thêm mới
- **Sổ buổi học** (Mongo `BuoiHoc` + `LichSuLich` + `ThongBao`): mỗi buổi là một document `B{MaLop}-{Ymd}` thay vì chỉ suy diễn từ `ThuTrongTuan`; `DiemDanh` lưu thêm `MaBuoi`; `NhanSu` thêm `ThuLaoBuoi`.
- `ScheduleController` + `/schedule`: sinh 1–12 tuần, đổi ngày/giờ/phòng, huỷ, tạo buổi bù, phân công dạy thay; chặn trùng phòng/nhân sự/lịch cố định và 1 buổi/lớp/ngày; ghi audit + gửi thông báo cho GV, trợ giảng, GV gốc và học viên.
- `WorkloadController` `/workload`: heatmap lớp/giờ theo ngày, cảnh báo >12h/tuần hoặc 3 lớp/ngày, gợi ý giáo viên (Cypher multi-hop + tải tuần + lịch bận) và tìm khung giờ trống 14 ngày cho lớp.
- `TimesheetController` `/timesheet`: bảng công tháng, phân biệt dạy chính/dạy thay/bị thay, thu nhập theo `ThuLaoBuoi`.
- `NotificationController` `/notifications` + chuông đếm chưa đọc (cache Redis 60s); thông báo khi đổi/huỷ/dạy bù/dạy thay và khi thu học phí.
- Lệnh `center:plan {--weeks=4} {--class=}`: sinh buổi idempotent, bám ngày khai giảng/kết thúc, đồng bộ Neo4j.
- **Neo4j**: node `BuoiHoc` + `CUA_LOP`, `DAY_BUOI`, `HO_TRO_BUOI`, `TAI`; `/graph` lọc `NOT a:BuoiHoc AND NOT b:BuoiHoc` để ego-network không nhiễu.
- **Cassandra**: bảng `diem_danh_theo_buoi ((ma_buoi), ma_hv)` + `GET /attendance/session/{ma_buoi}`; adapter ghi batch 3 bảng khi payload có `ma_buoi`, dữ liệu cũ giữ nguyên.

### Sửa lỗi
- **G4** — `businessClass()` và `sessionConflicts()` so **cả 2 vai trò** (GV chính & trợ giảng) với cả 2 vai trò lớp kia, bắt được trường hợp GV lớp này là trợ giảng lớp khác.
- **G6** — `nextSession()` tôn trọng `NgayKetThuc` và trả `null` với lớp `Tạm dừng`/`Đã kết thúc`.
- Route adapter: khai báo `/attendance/student/{ma_hv}` và `/attendance/session/{ma_buoi}` **trước** `/attendance/{cls}/{day}` (trước đây bị route động che, luôn 422).
- `validateSessionSlot()` chặn giờ sai, phòng không tồn tại/không `Sẵn sàng`; điểm danh với `session` không tồn tại bị từ chối, không ghi dữ liệu.
- `canAttendance($class, $date)` cho phép GV dạy thay điểm danh đúng buổi được phân công; lưu xong buổi tự chuyển `Đã dạy`.

### Kiểm chứng
- `center:check`: Mongo 50 HV · 34 NS · 4 KN · 20 PH · 10 LH · **60 buổi** · 115 ĐK · 152 TT · 81 TK · 65 điểm · 977 điểm danh · **2 audit lịch** · **14 thông báo**; Cassandra 977/977/65/65/**0**; Neo4j **178 node / 472 quan hệ**.
- `tools/_e2e.ps1`: **25/25 PASS**, `fail=0`, tự dọn về baseline (thêm 12 phép kiểm cho sổ buổi học/tải/công/thông báo).
- `php artisan view:cache` biên dịch toàn bộ Blade; `route:list` **37 route**; thử adapter ghi 1 dòng `ma_buoi=TEST-BH` → đọc lại đúng, xoá test → `977/977/0`.

### Tài liệu
- Cập nhật `README.md`, `docs/DATABASE_MAPPING.md`, `docs/NOSQL_IMPLEMENTATION.md`, `docs/ROLE_MATRIX.md`, `docs/TEST_REPORT.md`, `docs/DEMO_GUIDE.md`.

## 2026-12-12 — Đợt kiểm chứng & hoàn thiện tài liệu (v1.1.0)

### Sửa lỗi / làm sạch dữ liệu
- **Neo4j**: xoá 4 node `HocVien` mồ côi `HV51`–`HV54` và 3 quan hệ `DANG_KY` trỏ tới lớp đã xoá. Nguyên nhân: `MERGE` chỉ thêm/sửa, không xoá khi document nguồn bị bỏ.
  - Kiểm chứng: `MATCH (h:HocVien) RETURN count(h)` = 50; `MATCH ()-[r:DANG_KY]->() RETURN count(r)` = 115; tổng 118 node / 232 quan hệ — khớp MongoDB.
- **Script kiểm thử**: `tools/_smoke3.ps1`, `tools/_e2e.ps1` ghi log bằng `Out-File -Encoding utf8`; mọi phép so khớp dùng dấu hiệu ASCII (status code, marker HTML, số liệu) nên PASS/FAIL không phụ thuộc codepage của console.
  - Lưu ý khi đọc log: tệp là UTF-8 (có BOM); nếu mở bằng công cụ hiển thị theo codepage OEM (`cmd`, `Get-Content` mặc định trên PS 5.1) thì chuỗi tiếng Việt như `Giỏi` sẽ hiện thành `Giß╗Åi`. Mở bằng editor UTF-8 (VS Code) là đúng; dữ liệu trong Mongo/Cassandra không bị ảnh hưởng.
  - Kiểm chứng: chạy lại nhiều lần, `fail=0`, không có lỗi so khớp.

### Thêm mới
- `docs/FUNCTIONAL_AUDIT.md` — biên bản đối chiếu 22 nhóm chức năng với use case và mã nguồn, kèm sai lệch/khắc phục.
- `docs/TEST_REPORT.md` — báo cáo kiểm thử: 41 phép kiểm giao diện × 3 vai trò, 13 assertion end-to-end, kiểm tra tĩnh, giới hạn.
- `docs/NOSQL_IMPLEMENTATION.md` — mô tả schema/khoá/truy cập của MongoDB, Redis, Cassandra, Neo4j và cơ chế đồng bộ.
- `docs/DEMO_GUIDE.md` — kịch bản demo 15 phút kèm câu hỏi bảo vệ và phương án dự phòng.
- `docs/SCREENSHOT_GUIDE.md` — danh mục 18 ảnh minh chứng (URL, vai trò, nội dung bắt buộc).
- `docs/CHANGELOG.md` — tệp này.
- `tools/_e2e.ps1` — kiểm thử ghi end-to-end: lưu điểm idempotent, wizard ghi danh tự tính học phí 2.500.000đ/5 buổi, đồng bộ `DANG_KY` sang Neo4j, chặn thu vượt nợ, dọn dẹp về baseline.
- `tools/_final_check.txt` — log `center:check` dùng làm minh chứng.
- `README.md` — thêm mục "Kiểm chứng" (cách chạy `center:check`, smoke, e2e) và liên kết tài liệu.

### Xác nhận lại (không đổi mã)
- `center:check`: 4/4 hệ OK — Mongo 50 HV/34 NS/4 KN/20 PH/10 LH/115 ĐK/152 TT/81 TK/65 điểm/977 điểm danh/129 giao dịch/0 SyncLog; Cassandra 977/977/65/65; Neo4j 118/232; Redis 54 key `mathcenter:*`, 11 phiên (số Redis là ảnh chụp thời điểm).
- `center:repair` → 0 dòng; `center:retry` → 0 bản ghi; adapter `/health` `{"ok":true}`.
- `docker compose config -q` exit 0; `php -l` sạch 5 tệp lõi; `view:cache` biên dịch được toàn bộ Blade.

### Còn tồn
- Chưa có PHPUnit/Pest (`tests/` rỗng, không `phpunit.xml`, `php artisan test` báo "Command test is not defined").
- Chưa có xuất PDF/Excel, chưa có backup/restore, chưa kiểm thử tải và chaos.

## 2026-12-11 — Bản dựng chạy được đầu tiên (v1.0.0)

- 6 dịch vụ trong `compose.yaml`: `app` (Laravel 12/PHP 8.3), `mongo` 7, `redis` 7, `cassandra` 4.1, `neo4j` 5, `adapter` (FastAPI nối Cassandra).
- `app/Services/Center.php`: metadata 14 collection, CRUD có validate, quy tắc nghiệp vụ (chặn trùng ghi danh, chặn thu vượt nợ, tính điểm tổng kết/xếp loại, phân quyền theo vai trò), phạm vi dữ liệu `scope()`, outbox `SyncLog`.
- Repository: `Mongo`, `Keys` (Redis), `Wide` (HTTP Cassandra), `Graph` (Neo4j HTTP transaction).
- 25 route; trang: dashboard, danh mục dữ liệu, chi tiết lớp, điểm danh, sổ điểm, thời khoá biểu tuần, học phí/công nợ, biên lai in được, ghi danh wizard, tài khoản, sức khoẻ NoSQL, đồ thị, hồ sơ.
- Lệnh artisan: `center:init` (chỉ mục + tài khoản), `center:demo` (dữ liệu mẫu idempotent), `center:check`, `center:repair`, `center:retry`.
- Dữ liệu mẫu: 50 học viên, 34 nhân sự, 4 khoá, 20 phòng, 10 lớp, 115 ghi danh, 152 phiếu thu, 977 điểm danh, 65 dòng điểm.

## Quy ước ghi nhật ký

- Mỗi mục nêu **thay đổi** + **cách kiểm chứng** (lệnh/số liệu), tránh mô tả chung chung.
- Việc chỉ sửa tài liệu ghi rõ "tài liệu", không trộn với thay đổi hành vi.
- Số liệu trong nhật ký phải trùng `TEST_REPORT.md` và `FUNCTIONAL_AUDIT.md`; nếu baseline đổi thì cập nhật cả ba.
