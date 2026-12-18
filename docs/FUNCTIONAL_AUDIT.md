# Kiểm chứng chức năng (Functional Audit)

Ngày kiểm chứng: **13/12/2026** · Người thực hiện: kiểm thử tự động qua HTTP + truy vấn trực tiếp 4 CSDL.
Tài liệu này ghi lại *chức năng nào đã được kiểm chứng thật sự*, bằng chứng tương ứng và các tồn đọng.
Số liệu/kết quả thô: [`TEST_REPORT.md`](TEST_REPORT.md) · [`STATIC_CHECKS.txt`](STATIC_CHECKS.txt).

## 1. Phạm vi

| Trong phạm vi | Ngoài phạm vi |
|---|---|
| Đăng nhập, phân quyền 3 vai trò, menu theo vai trò | Kiểm thử tải (load test), đo hiệu năng chuyên sâu |
| Dashboard, CRUD danh mục, ghi danh, thời khoá biểu, điểm danh, sổ điểm, học phí, biên lai, tài khoản, đồ thị, trang tình trạng dữ liệu, audit, broadcast email, CSV có lọc, prune | Kiểm thử đa trình duyệt (chỉ Chromium/Edge trên Windows) |
| Ghi/đọc thật trên MongoDB, Redis, Cassandra, Neo4j và tính nhất quán giữa 4 hệ | Giao dịch phân tán (hệ thống không thiết kế ACID đa hệ) |
| Ràng buộc nghiệp vụ: trùng lịch, sĩ số, thu vượt nợ, chặn sửa điểm | Xuất PDF/Excel, WebSocket/push chưa triển khai; thông báo in-app + email đã có từ v1.4.0 |

## 2. Môi trường

- Windows 11 + Docker Desktop, 7 container: `app` (Laravel 12 / PHP 8.3), `scheduler` (`php artisan schedule:work`), `mongo:7`, `redis:7-alpine`, `cassandra:4.1`, `adapter` (FastAPI + uvicorn, cổng nội bộ 8001), `neo4j:5-community`.
- Cổng publish: app `127.0.0.1:8000`, Mongo `27018`, Redis `6379`, Cassandra `9042`, Neo4j `7474/7687`.
- PHP extension trong image app: `mongodb`, `redis`, `mbstring`, `PDO/pdo_sqlite`, `sodium`, `openssl`, `json`, `curl`.
- Dữ liệu nền (sau `center:init` + `center:demo` + `center:plan --weeks=4`): MongoDB `QuanLyTrungTam` = 50 học viên, 34 nhân sự, 4 khoá học, 20 phòng, 10 lớp, 62 buổi học, 115 ghi danh, 81 tài khoản, 152 phiếu thu, 129 bút toán, 65 dòng điểm, 999 điểm danh, 0 `SyncLog`.
- Cassandra `quanlytrungtam` = 999/999 điểm danh, 65/65 điểm. Neo4j = **180 node / 408 quan hệ** (472 trước khi bỏ 10 quan hệ `HO_TRO` + 60 `HO_TRO_BUOI`; 118/232 trước v1.2.0; đã dọn sạch node/edge mồ côi, xem §5).

## 3. Phương pháp

1. **HTTP thật**: PowerShell `Invoke-WebRequest` đăng nhập bằng form (CSRF token), giữ cookie phiên, kiểm tra mã HTTP **và** dấu hiệu nội dung HTML (marker), không chỉ tin status 200.
2. **Khẳng định ở tầng dữ liệu**: mọi thao tác ghi được đối chiếu bằng `mongosh`, `redis-cli`, HTTP adapter Cassandra, `cypher-shell` — tránh phụ thuộc chuỗi flash tiếng Việt (dễ sai do encoding console).
3. **Tính bất biến (invariant)**: ghi lại rồi đọc lại phải không đổi; thu vượt nợ phải không sinh bản ghi; dọn dẹp phải trả số liệu về baseline.
4. Script dùng lại được: `tools/_e2e.ps1` (luồng ghi end-to-end), `tools/_smoke3.ps1` (đọc + phân quyền), `database/scripts/smoke.ps1`, `database/scripts/smoke-post.ps1`.

## 4. Kết quả theo phân hệ

| # | Chức năng | Route / lệnh | Vai trò | Kỳ vọng | Bằng chứng | Kết quả |
|---|---|---|---|---|---|---|
| 1 | Đăng nhập | `GET/POST /login` | cả 3 | 302 → dashboard, sai mật khẩu báo lỗi, giữ `old(username)` | smoke3: `LOGIN admin/GV01/HV01 => 200`; smoke.ps1: 3 login 302, rate limit 5/15' | ĐẠT |
| 2 | Chặn truy cập khi chưa đăng nhập | mọi route trong middleware `Account` | khách | chuyển về `/login` | smoke3: `Anonymous finance -> login` (marker `name="username"`) | ĐẠT |
| 3 | Phân quyền route | `Role:Admin`, `Role:Admin,HocVien`, `Center::visible` | GV/HV | 403 | smoke3: GV/HV `GET /enrollment` → 403; GV `GET /finance`, `/finance/receipt/{id}`, `/schedule`, `/export/tuition`, `/data/PhongHoc`, `/data/NhanSu` → 403; smoke.ps1: `/accounts`, `/health` → 403 | ĐẠT |
| 4 | Dashboard | `GET /` | Admin/GV/HV | 3 giao diện khác nhau (`body.role-*`) | smoke3: `role-admin / role-teacher / role-student` | ĐẠT |
| 5 | Danh mục + lọc trạng thái | `GET /data/{HocVien,LopHoc,NhanSu,KyNang,PhongHoc,DangKy,ThanhToan}` | Admin | 200, lọc `?tt=`, tìm `?q=` | STATIC_CHECKS §6: 54/54 href trong menu trả 200; smoke3 `Admin data listing`, `class/TCB01` | ĐẠT |
| 6 | CRUD + đổi trạng thái | `POST /data/{c}`, `POST /data/{c}/status` | Admin | lưu/validate, không xoá cứng | smoke-post.ps1: 14 thao tác ghi OK (SĐT sai, trùng lịch, trùng ghi danh, thu vượt nợ) | ĐẠT |
| 7 | Ghi danh theo wizard | `GET /enrollment?q=&student=&skill=`, `POST /enrollment` | Admin | tìm HV → chọn khoá → chỉ lớp còn chỗ, hiện học phí, chặn trùng/ngoài phạm vi | smoke3: `?q=HV01`, `?student=HV01`, `skill=KN03`→TCB02, `skill=KN01`→TA02; e2e: tạo HV → ghi danh MTBT01, học phí 2.500.000đ | ĐẠT |
| 8 | Ghi danh tự tính học phí | `Center::enroll()` | Admin | `HocPhiLop = DonGia × SoBuoi` | e2e: KN04 = 2.500.000 × 5 buổi → `DangKy(130, MTBT01, 2500000)` | ĐẠT |
| 9 | Ghi danh chặn trùng | `POST /enrollment` | Admin | flash lỗi, **không** tăng `DangKy` | smoke3: `DANGKY count before=115 after=115`; HV không tồn tại cũng bị chặn | ĐẠT |
| 10 | Thời khoá biểu tuần | `GET /academic/schedule?week=` | cả 3 | 7 cột T2→CN, buổi theo `ThuTrongTuan` + giờ, tuần trước/sau, tuần sai → tuần hiện tại; tiêu đề đổi theo vai trò | smoke3: 4 biến thể 200 (`week-day`, `class="session"`), tiêu đề `Thời khoá biểu tuần` / `Lịch dạy của tôi` / `Lịch học của tôi` | ĐẠT |
| 11 | Điểm danh theo buổi | `GET/POST /academic/attendance` | Admin, GV | ghi Cassandra 2 bảng + mirror Mongo; HV chỉ đọc | smoke.ps1 `/academic/attendance?class=TCB01` 200; adapter `/attendance/TCB01/2026-12-11` 200; Cassandra 999/999 | ĐẠT |
| 12 | Sổ điểm | `GET/POST /academic/grades` | Admin, GV chính | tự tính tổng kết `(15p1+15p2+GK+3×CK)/6`, xếp loại, khoá khi lớp kết thúc, chỉ GV chính của lớp được ghi | e2e: POST lại TCB01 → `Diem` của HV15 **không đổi** (7.6/9/8.3/9.2 → 8.45, Giỏi); smoke3 `grades?class=TCB01&q=HV01` | ĐẠT |
| 13 | Học phí & công nợ | `GET /finance`, `?debt=1` | Admin, Học viên | Admin: công nợ theo phiếu ghi danh + chọn Online/Trực tiếp + nút Xác nhận thu full; Học viên: chỉ phiếu thu tháng, QR tự ghi nhận, không còn bảng công nợ ghi danh; giáo viên không có mục này | smoke3: Admin `/finance`, `/finance?debt=1` 200; GV01 `/finance` 403; HV01 `/finance` 200 (không có “Công nợ theo phiếu ghi danh”) | ĐẠT |
| 14 | Thu học phí + sổ quỹ | `POST /finance/pay`, `/finance/confirm-cash` | Admin | sinh `ThanhToan` + `GiaoDichTaiChinh`; chỉ thu **full phần còn nợ**, chặn thu một phần/vượt nợ | smoke-post.ps1: thu full OK + chặn thu lại khi đã đủ; e2e: nộp 97.000.000 cho phiếu nợ 6.240.000 → bị từ chối kèm số còn nợ, `ThanhToan` 3→3, sổ quỹ 129→129; smoke5: chặn thu 100.000 khi còn nợ 600.000 | ĐẠT |
| 15 | Biên lai in | `GET /finance/receipt/{id}` | Admin; Học viên trong phạm vi | 200 + khối `receipt-total`, in được (CSS `@media print`); ngoài phạm vi/không tồn tại → 404; giáo viên → 403 | smoke3: `receipt/144` Admin 200 (`receipt-total`); GV01 403; HV01 xem cùng phiếu → 404; id rác → 404 | ĐẠT |
| 16 | Quản lý tài khoản | `GET/POST /accounts*` | Admin | thêm, khoá/mở, reset mật khẩu, không tự khoá mình | smoke-post.ps1: khoá/mở/reset OK; smoke.ps1: GV/HV → 403 | ĐẠT |
| 17 | Hồ sơ cá nhân | `GET/POST /profile`, `/profile/password` | cả 3 | tự sửa SĐT/Email/Địa chỉ, đổi mật khẩu | smoke.ps1: `/profile` 200; STATIC_CHECKS §6 xác nhận lịch sử đăng nhập | ĐẠT |
| 18 | Mạng lưới học tập | `GET /graph?q=` | cả 3 (scope) | SVG vẽ server, không JS; Admin toàn cảnh, GV/HV ego-network | smoke3: `/graph` có `<svg>`; STATIC_CHECKS §5: admin 60 circle / 177 line, GV01 37/64, HV01 36/56 | ĐẠT |
| 19 | Trang tình trạng dữ liệu | `GET /health` | Admin | 4 khối dữ liệu OK + số liệu + hàng đợi đồng bộ + lịch sử đăng nhập | smoke3: `/health` 200 (marker `Nhật ký đăng nhập`); GV/HV → 403 | ĐẠT |
| 20 | Kiểm tra 4 CSDL | `php artisan center:check` | CLI | 4/4 OK, số liệu khớp | output trong [`TEST_REPORT.md`](TEST_REPORT.md) §3 | ĐẠT |
| 21 | Sửa lệch Cassandra | `php artisan center:repair` | CLI | bổ sung dòng thiếu ở chiều đọc ngược | 12/12/2026: `bổ sung 0 dòng` (đang khớp 999/999, 65/65) | ĐẠT |
| 22 | Retry outbox Neo4j | `php artisan center:retry` | CLI | đẩy lại bản ghi `SyncLog` thất bại | 12/12/2026: `Đã đồng bộ lại 0 bản ghi` (`SyncLog` = 0) | ĐẠT |
| 23 | Danh mục & tự đăng ký khoá | `GET /courses`, `POST /courses/register`, `POST /courses/cancel` | cả 3 xem; HV ghi | thẻ khoá kèm học phí/lớp mở; HV gửi 1 đơn/khoá, chặn trùng/đã học/đã nghỉ, huỷ rồi đăng ký lại | smoke4: Admin xem + lọc KN99 200; HV49 nhận `Đã xếp lớp`; 4 ca 403 (GV/HV sai quyền); manual: đăng ký, chặn trùng, huỷ, đăng ký lại | ĐẠT |
| 24 | Duyệt đơn, xếp lớp & gửi lịch | `GET /enrollment/requests`, `POST …/{assign,reject,notify}` | Admin | ghi danh nhóm qua `enroll()`, từ chối kèm lý do, thông báo lịch in-app/email | smoke4: assign `1/1` → `HocPhiLop=400000`, notify 1 HV nhận “khai giảng”, reject → HV nhận thông báo | ĐẠT |
| 25 | GV đăng ký đổi ca / nhờ thay GV | `GET/POST /schedule/requests`, `POST …/{respond,approve,reject,cancel}` | Admin, GV | GV gửi cho buổi `Dự kiến` của mình; GV được nhờ nhận/từ chối (admin nhận thông báo); admin duyệt → cập nhật `BuoiHoc` + **thông báo học viên lớp** | e2e: GV11 nhờ GV12 → GV12 nhận → admin duyệt → `BuoiHoc=GV12/Dạy thay`, HV03 nhận `Lịch học lớp TA02 đã thay đổi`; fixture tự dọn | ĐẠT |
| 26 | Bảo lưu học viên & thống kê theo năm | `POST /data/HocVien/status`, `php artisan center:expire-leaves`, Dashboard Admin | Admin | Chuyển `Bảo lưu` ghi `NgayBaoLuu`; quá 1 năm tự chuyển `Đã nghỉ` kèm `NgayKetThucBaoLuu`; dashboard có bảng theo năm | e2e: tạo `ZZLEAVE` → `Bảo lưu` có ngày, dry-run không chuyển; backdate 2 năm → command chuyển `Đã nghỉ`; dashboard có **Học viên bảo lưu theo năm**; fixture tự dọn | ĐẠT |

## 5. Sai lệch phát hiện và xử lý trong đợt kiểm chứng

| Hiện tượng | Nguyên nhân | Xử lý | Trạng thái |
|---|---|---|---|
| Neo4j có 4 node `HocVien` (HV51–HV54) và 3 quan hệ `DANG_KY` không còn trong MongoDB | Dữ liệu kiểm thử cũ bị xoá ở Mongo nhưng chưa xoá ở đồ thị (đồ thị chỉ `MERGE`, không tự xoá) | `MATCH (h:HocVien) WHERE h.maHV IN [...] DETACH DELETE h` + xoá 3 edge mồ côi; đếm lại hai bên để xác nhận | Đã xử lý — sau lần sinh buổi 13/12: **180 node / 408 quan hệ**, khớp MongoDB (50 HV, 115 ghi danh, 62 buổi) |
| `tests/` rỗng, `php artisan test` báo *command not defined* | Dự án không cài PHPUnit/Pest | Ghi nhận là tồn đọng; bù bằng bộ kiểm thử HTTP + DB trong `tools/` | Tồn đọng (xem §6) |
| Console PowerShell 5.1 hiển thị/parse sai tiếng Việt | Script lưu UTF-8 không BOM | Chuyển toàn bộ `tools/*.ps1` sang UTF-8 **có BOM**; assertion dùng số liệu/ASCII thay vì chuỗi flash | Đã xử lý |

## 6. Bổ sung v1.2.0 — sổ buổi học, điều phối & thông báo

Đợt này xử lý hai sai lệch nghiệp vụ đã ghi nhận khi rà soát lịch và bổ sung nhóm chức năng giáo vụ còn thiếu:

| Vấn đề trước đây | Ảnh hưởng | Khắc phục v1.2.0 | Kiểm chứng |
|---|---|---|---|
| Chỉ kiểm tra trùng GV↔GV khi xếp lớp, bỏ sót GV dạy 2 lớp cùng giờ do so thiếu vai trò | Có thể phân công một người dạy 2 lớp cùng giờ | `businessClass()` và `sessionConflicts()` so **tập giáo viên** của lớp này với lớp kia theo `MaGiaoVien` | thử xếp trùng bị chặn; `_e2e` nhánh lịch PASS |
| `nextSession()` chỉ nhìn `ThuTrongTuan`, bỏ qua `NgayKetThuc` và trạng thái lớp | Lớp đã kết thúc vẫn hiện “buổi tới”, dashboard sai | trả `null` khi lớp `Tạm dừng`/`Đã kết thúc`, dừng khi quá `NgayKetThuc` | kiểm tra lớp TDLG01 (đã kết thúc) không còn buổi tới |
| Lịch chỉ là suy diễn từ `ThuTrongTuan`, không có thực thể buổi | Không thể huỷ/đổi/dạy bù/dạy thay mà không sửa cả lớp, mất lịch sử | Thêm `BuoiHoc` + `LichSuLich`, trang `/schedule`, `center:plan` | 62 buổi hiện tại; đổi lịch sinh 1 audit + 14 thông báo; `center:plan` chạy lại không tạo thêm |
| Không có công cụ cân tải/ phân công | Xếp lịch theo cảm tính, dễ quá tải | `/workload` heatmap + gợi ý GV (Neo4j multi-hop + tải + lịch bận) + khung giờ trống | gợi ý KN01 trả 3 GV kèm lý do; TA02 có 3 khung giờ trống |
| Chưa có bảng công/ thông báo | Không đối soát thù lao, GV/học viên không biết lịch đổi | `/timesheet` theo `ThuLaoBuoi`; `ThongBao` + chuông header | bảng công GV11 tháng 12; thông báo đổi lịch đọc được, đánh dấu đã đọc |

**Giới hạn của đợt bổ sung:** chưa có bảng ngày nghỉ/lễ (`NgayNghi`) và lịch rảnh khai báo (`LichRanh`) — lịch bận đang suy ra từ lớp + buổi; mỗi lớp vẫn tối đa 1 buổi/ngày để tương thích khoá Cassandra cũ; thông báo in-app + email đồng bộ (mặc định log mailer), chưa đẩy WebSocket/push.

### 6.1 Bản vá P0 (12/12/2026)

| Lỗi phát hiện khi audit | Khắc phục | Bằng chứng |
|---|---|---|
| `/graph?q=` không scope: HV01 mở được `?q=TA02`, `?q=HV50` | Chặn 403 nếu GV/HV tra mã ngoài `myClassIds()` + `myId()`; Admin vẫn tra toàn bộ | `_smoke3.ps1`: HV01 `?q=TA02` → 403, `?q=HV01` → 200 |
| Cypher `Graph::neighbors` dùng `b.maKyNang` thay `b.maNS` | Sửa coalesce phía `b` để khớp node `NhanSu` | `/graph` Admin 200, đối chiếu node/edge Neo4j |
| `nextSession()` bỏ qua `BuoiHoc`; buổi huỷ/đổi vẫn hiện ngày cũ | Đọc buổi tương lai từ `BuoiHoc` trước, fallback lịch cố định khi chưa sinh buổi | Dashboard/`/class/{id}` dùng chung hàm; `_smoke3` trang lớp 200 |
| Dashboard GV “hôm nay” chỉ theo `ThuTrongTuan`, bỏ buổi dạy thay | Đọc `BuoiHoc` hôm nay theo `MaGiaoVien`, thêm lớp dạy thay ngoài lớp phụ trách | `_smoke3`: GV01 dashboard 200 |
| `/data/BuoiHoc` CRUD bỏ qua `move/cancel/substitute`, không audit/thông báo | `BuoiHoc` và `TaiKhoan` thành danh mục **chỉ xem**; POST save/status → 403; `setStatus` khác ghi `LichSuLich` | `_smoke3`: `BuoiHoc data read-only`; POST Phase A → 403 |
| Bảng công thiếu dòng của buổi dạy thay; menu vẫn ghi “Nhập điểm” | Bảng công query theo `MaGiaoVien`, phân biệt dạy chính/dạy thay | `_smoke3`: GV01 `/timesheet` 200 |
| Điểm danh không kiểm tra ngày của `BuoiHoc` | `saveAttendance` từ chối nếu `Ngay` form khác `BuoiHoc.Ngay`; roster nhận `Đang học`/`Bảo lưu`/`Đã hoàn thành`, bỏ `Đã huỷ` | Phase A: mismatch bị chặn, không tăng `DiemDanh` |
| `makeupSession` chỉ kiểm tra GV tồn tại | Bắt buộc `LoaiNS = Giáo viên`, `TrangThai = Đang làm việc` | Cùng quy tắc với `substituteSession` |
| `freeSlots` bỏ qua buổi thực tế | Chặn học viên theo `BuoiHoc` thực tế (dạy bù/thay) | `/workload` 200; gợi ý vẫn qua `_e2e` |
| `generateSessions` không xoá cache lớp | Xoá `cache:class:{MaLop}` cho lớp có buổi mới | `_e2e`: `center:plan` idempotent PASS |
| Học viên mất lịch sử lớp đã hoàn thành; badge lệch dashboard | `myClassIds()` của HocVien gồm `Đã hoàn thành`; badge/thẻ vai trò đếm cùng nguồn | `_smoke3`: Student dashboard 200; dữ liệu HV01 chỉ có TA01/TCB01 |

> Từ 12/12/2026 mô hình chỉ còn **một loại giáo viên**: bảng công trả thù lao theo buổi `Đã dạy` do chính GV đứng lớp; buổi dạy thay tính cho người dạy, GV gốc không bị trừ.

## 7. Tồn đọng & khuyến nghị

1. **Bổ sung unit/feature test PHPUnit** cho `Center` (tính học phí, `enrollBlocker`, `canGrade`, công thức điểm) — hiện chỉ có kiểm thử tích hợp qua HTTP.
2. **Dọn đồ thị tự động**: khi xoá bản ghi nên `DETACH DELETE`/cập nhật edge tương ứng hoặc chạy job đối soát định kỳ (hiện chỉ có `center:retry` cho lỗi ghi, không có job xoá mồ côi).
3. **Cassandra 1 node, RF=1**: phù hợp đồ án, không phù hợp production.
4. **Adapter không có xác thực nội bộ**: chỉ an toàn vì không publish cổng 8001 ra host.
5. **Không có giao dịch phân tán**: chấp nhận nhất quán cuối; đã có outbox `SyncLog` cho Neo4j và `center:repair` cho Cassandra.

## 8. v1.6.0 — tự đăng ký khoá học, duyệt & gửi lịch khai giảng

- **Luồng đúng use case**: học viên xem danh mục khoá ở `/courses` (trước đây mục “Khóa học” trỏ `/data/KyNang` bị `scope()` lọc theo lớp đã ghi danh nên học viên mới thấy rỗng) → gửi đơn kèm nguyện vọng → Admin nhận thông báo ngay → mở `/enrollment/requests`, thấy `n đơn chờ` theo khoá và sĩ số từng lớp → chọn lớp **Ghi danh cả nhóm** → gửi **thông báo lịch khai giảng** → học viên thấy thông báo, lớp và học phí.
- **Tách dữ liệu có chủ đích**: `DangKyKhoaHoc` không nằm trong `Center::META`, `scope`, `seatCounts`, `tuition` hay đồ thị; nhờ vậy đơn chờ không chiếm chỗ, không tạo công nợ và không làm sai baseline 115 ghi danh. Khi xếp lớp, `assignRegistrationsToClass()` gọi `Center::enroll()` để dùng lại toàn bộ ràng buộc hiện có.
- **Chống lạm dụng**: route ghi có `Role:HocVien`/`Role:Admin` + throttle riêng (`course-register`, `course-requests`); `MaHV` lấy từ session; mỗi khoá chỉ một đơn hiệu lực; từ chối/huỷ lưu lý do, người xử lý, thời điểm; mọi thay đổi ghi `AuditLog` và thông báo đúng người.
- **Bằng chứng**: `tools/_smoke4.ps1` 19/19 PASS (gồm 4 ca 403), tự tạo/dọn fixture `KN99/LH99`; `_smoke3.ps1` 58/58; `_e2e.ps1` 28/28; `center:check` 4/4, Neo4j 180/408.

## 9. v1.6.1 — thu gọn không gian giáo viên

- **Phạm vi đúng vai trò**: menu giáo viên còn 4 nhóm / 12 mục; bỏ nhóm Học phí và các mục Buổi học của tôi, Phòng học, Nhân sự. `/academic/schedule` vẫn là màn hình thời khóa biểu tuần của giáo viên.
- **Chặn ở server**: `GET /finance`, `/finance/receipt/{id}`, `/schedule` dùng `Role:Admin,HocVien`; `GET /export/tuition` chặn GiaoVien; `Center::visible()` loại `PhongHoc`/`NhanSu` khỏi GiaoVien. Giáo viên nhận **403** ở cả 6 URL, kể cả khi gõ trực tiếp.
- **CSV không lộ công nợ**: `/export/tuition` trả 403 với giáo viên; `/export/enrollments` của giáo viên bỏ các cột **Học phí / Đã đóng / Còn nợ**, chỉ còn dữ liệu ghi danh.
- **Không còn liên kết chết**: empty state bảng công của giáo viên trỏ `/academic/schedule`; view giáo viên không còn link tới các URL đã chặn.
- **Bằng chứng**: `_smoke3.ps1` **58/58** (0 MISSING/FAIL/LEAK), `_e2e.ps1` **52/52** PASS (gồm luồng GV nhờ dạy thay → GV nhận → admin duyệt → học viên nhận thông báo; nhánh GV được nhờ từ chối → admin nhận thông báo; luồng GV đổi ca → admin duyệt; học viên 403 khỏi hàng đợi), `_smoke4.ps1` 19/19; `route:list` 55 route; `center:check` 4/4.

## 10. Kết luận

Toàn bộ 25 nhóm chức năng kiểm chứng **đạt**: không có 5xx, không trang trắng, phân quyền đúng ma trận [`ROLE_MATRIX.md`](ROLE_MATRIX.md), 4 hệ CSDL khớp số liệu, các ràng buộc nghiệp vụ quan trọng (trùng lịch/sĩ số, thu vượt nợ, sửa điểm, trùng đơn đăng ký khoá, GV nhờ dạy thay phải được GV đích nhận lời trước khi admin duyệt) đều chặn đúng và **không để lại rác dữ liệu**. Phase B (30/30), Phase C (44/44), v1.6.0 (`_smoke4.ps1`, 19/19), v1.6.1 (thu gọn giáo viên) và v1.6.6 (yêu cầu đổi ca/dạy thay, `_e2e.ps1` 52/52) bổ sung bằng chứng cho audit/broadcast/CSV có lọc, header bảo mật, email qua log mailer, `center:prune` + scheduler, luồng tự đăng ký khoá → duyệt xếp lớp → gửi lịch và luồng thay đổi lịch có duyệt; xem §11–12, §14–15 của [`TEST_REPORT.md`](TEST_REPORT.md).

