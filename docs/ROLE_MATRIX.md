# Ma trận phân quyền theo vai trò

Ba vai trò: **Admin** (quản trị), **GiaoVien** (giáo viên), **HocVien** (học viên). Mọi kiểm tra quyền nằm ở `App\Services\Center` (`visible`, `canEdit`, `canAttendance`, `canGrade`, `canViewClass`, `scope`) và middleware `App\Http\Middleware\Role` cho route.

## 1. Bảng quyền tổng hợp

| Chức năng | Admin | Giáo viên | Học viên |
|---|---|---|---|
| Dashboard | Toàn trung tâm (KPI, doanh thu, công nợ, chuyên cần, hệ thống) | Lịch dạy hôm nay (đọc `BuoiHoc`, gồm dạy thay), lớp phụ trách, học viên cần quan tâm | Lớp của tôi, điểm TB, nợ học phí |
| Xem học viên | Tất cả | Chỉ học viên lớp mình dạy | Chỉ hồ sơ của mình |
| Thêm/sửa học viên | ✔ (gồm đổi trạng thái `Bảo lưu`/`Đã nghỉ`; hệ thống ghi `NgayBaoLuu`, quá 1 năm tự chuyển `Đã nghỉ`) | ✘ | Chỉ sửa SĐT/Email/Địa chỉ của mình (`/profile`) |
| Xem/sửa lớp học | ✔ | Xem lớp mình phụ trách | Xem lớp đã ghi danh |
| Ghi danh | ✔ (tự tính học phí, chặn trùng lịch/sĩ số) | Xem | Xem phiếu của mình |
| **Danh mục khoá học** `/courses` | ✔ xem + thấy số đơn chờ | ✔ xem danh mục | ✔ xem + **tự đăng ký** khoá đang hoạt động |
| **Đơn đăng ký khoá** `/enrollment/requests` | ✔ duyệt, ghi danh nhóm, từ chối, gửi lịch khai giảng | ✘ (403) | ✘ (403); tự huỷ đơn `Chờ xếp lớp` tại `/courses` |
| Thu học phí | ✔ | ✘ (403 — không có mục công nợ/học phí) | Xem hoá đơn của mình |
| Điểm danh | ✔ mọi lớp | ✔ lớp mình phụ trách | Xem lịch sử của mình |
| **Sổ buổi học** `/schedule` | ✔ xem + sinh/đổi/huỷ/bù/dạy thay | ✘ (403); xem **thời khóa biểu tuần** `/academic/schedule` | Xem lớp đã ghi danh |
| **Yêu cầu đổi ca/dạy thay** `/schedule/requests` | ✔ xem toàn bộ, từ chối, duyệt & báo học viên | ✔ gửi yêu cầu cho buổi mình dạy; nhận/từ chối lời nhờ thay GV; chỉ thấy yêu cầu mình gửi hoặc được nhờ | ✘ (403) |
| **Dữ liệu buổi học** `/data/BuoiHoc` | ✔ **chỉ xem** (ghi qua `/schedule`) | ✘ | ✘ |
| **Tải giảng dạy** `/workload` | ✔ heatmap, gợi ý GV, khung giờ trống | ✘ (403) | ✘ (403) |
| **Bảng công** `/timesheet` | ✔ mọi giáo viên | ✔ của mình | ✘ (403) |
| **Thông báo** `/notifications` | ✔ của mình + **hộp thư sidebar** | ✔ của mình + hộp thư | ✔ của mình + hộp thư |
| **Gửi thông báo hàng loạt** `/notifications/send` | ✔ theo vai trò / lớp / tài khoản, xem trước số người nhận, tuỳ chọn gửi **email** (tối đa 200 địa chỉ/lần) | ✘ (403) | ✘ (403) |
| **Học bạ** `/academic/history` | ✔ mọi học viên, lọc lớp/ngày | ✔ học viên lớp mình | ✔ chỉ của mình (bỏ qua `?student=`) |
| **Nhật ký kiểm toán** `/audit` | ✔ lọc `q`/collection/hành động/người thực hiện/ngày + thống kê + CSV giữ bộ lọc | ✘ (403) | ✘ (403) |
| **Xuất CSV** `/export/{type}` | ✔ 8 loại (gồm audit), giữ bộ lọc `q`/lớp/trạng thái/công nợ/ngày + lọc audit | ✔ 6 loại theo lớp mình (audit và tuition 403; `enrollments` bỏ 3 cột học phí/đã đóng/còn nợ) | ✔ dữ liệu của mình (tuition của mình; audit 403) |
| Nhập/sửa điểm | ✔ | ✔ lớp mình dạy (khoá khi lớp kết thúc) | Xem điểm của mình |
| Khoá học / phòng học / nhân sự | ✔ | Chỉ xem **Khóa học**; `/data/PhongHoc` và `/data/NhanSu` **403** | Xem lớp mình học |
| Quản lý tài khoản | ✔ | ✘ | ✘ |
| Đổi mật khẩu | ✔ (của mình) | ✔ | ✔ |
| Tình trạng dữ liệu | ✔ | ✘ (403) | ✘ |
| Mạng lưới Neo4j | Toàn cảnh + tìm kiếm | Ego-network lớp mình | Ego-network của mình/lớp mình; `?q=` ngoài phạm vi → 403 |

## 2. Phạm vi dữ liệu (`Center::scope`)

| Collection | Admin | GiaoVien | HocVien |
|---|---|---|---|
| `HocVien` | tất cả | `MaHV ∈` học viên các lớp mình | `MaHV =` mình |
| `LopHoc` | tất cả | `MaGiaoVien =` mình | các lớp đã ghi danh (Đang học/Bảo lưu/Đã hoàn thành) |
| `DangKy` | tất cả | `MaLop ∈` lớp mình | `MaHV =` mình |
| `ThanhToan` | tất cả | học viên lớp mình | `MaHV =` mình |
| `KyNang` / `PhongHoc` | tất cả | `KyNang`: danh mục; `PhongHoc`: chỉ dùng nội bộ cho lớp mình, **không có route danh mục** | chỉ dùng trong lớp mình |
| `NhanSu` | tất cả | chỉ dùng nội bộ cho lớp mình, **không có route danh mục** | giáo viên lớp mình |
| `BuoiHoc` | tất cả | `MaGiaoVien =` mình (lọc trong `ScheduleController::filters`) | `MaLop ∈` lớp mình |
| `YeuCauDoiLich` | tất cả | `MaGiaoVien =` mình **hoặc** `MaGiaoVienMoi =` mình | – (không có route) |
| `ThongBao` | của mình | của mình | của mình |
| `AuditLog` | xem qua `/audit` (lọc/phân trang/CSV) | – (403) | – (403) |
| `TaiKhoan`, `Diem`, `DiemDanh`, `SyncLog`, `LichSuLich` | chỉ Admin (route riêng) | – | – |

## 3. Chặn ở tầng route

```
POST /data/{c}            Role:Admin (BuoiHoc/TaiKhoan bị chặn 403: chỉ tra cứu)
POST /data/{c}/status     Role:Admin (BuoiHoc/TaiKhoan bị chặn 403; thay đổi khác có audit)
GET  /finance              Role:Admin,HocVien
GET  /finance/receipt/{id} Role:Admin,HocVien (+ Center::scope: HV chỉ phiếu của mình)
POST /finance/pay         Role:Admin
GET  /schedule            Role:Admin,HocVien (GV dùng /academic/schedule)
GET  /schedule/requests   Role:Admin,GiaoVien (GV chỉ thấy yêu cầu mình gửi/được nhờ)
POST /schedule/requests   Role:GiaoVien (chỉ buổi Dự kiến của mình; chặn trùng yêu cầu đang chờ)
POST /schedule/requests/respond  Role:GiaoVien (chỉ đúng GV được nhờ, chỉ khi Chờ GV nhận)
POST /schedule/requests/approve|reject  Role:Admin (approve chỉ khi Chờ duyệt; reject khi còn chờ)
POST /schedule/requests/cancel   Role:GiaoVien (chỉ người gửi, khi còn chờ)
GET|POST /accounts*       Role:Admin
GET  /health              Role:Admin
POST /academic/attendance Role:Admin,GiaoVien  (+ Center::canAttendance theo lớp, cho phép GV dạy thay đúng buổi)
POST /academic/grades     Role:Admin,GiaoVien  (+ Center::canGrade: chỉ GV chính)
POST /schedule/generate   Role:Admin
POST /schedule/move|cancel|substitute|makeup  Role:Admin
GET  /workload            Role:Admin
GET  /timesheet           Role:Admin,GiaoVien  (+ chỉ trả dữ liệu của chính mình nếu không phải Admin)
GET  /notifications       mọi tài khoản đã đăng nhập (chỉ thông báo của mình)
POST /notifications/read  mọi tài khoản đã đăng nhập
GET|POST /notifications/send  Role:Admin (broadcast in-app + email tuỳ chọn + audit)
GET  /audit               Role:Admin (AuditController, lọc q/collection/action/actor/ngày, CSV)
GET  /export/{type}        mọi tài khoản; audit chỉ Admin, tuition bị chặn với GiaoVien, còn lại qua Center::scope; giữ bộ lọc
GET  /academic/history    mọi tài khoản (HV luôn bị khoá về chính mình)
CLI  center:prune         chỉ chạy trong container/scheduler (không có route HTTP), ngưỡng an toàn + --dry-run
GET  /class/{id}          Center::canViewClass: Admin, lớp mình, hoặc GV có buổi dạy thay của lớp
GET  /data/{c}            Center::visible($c) — 403 nếu ngoài phạm vi
GET  /courses             mọi tài khoản đã đăng nhập (danh mục khoá đang hoạt động)
POST /courses/register    Role:HocVien (+ Center::registerCourse: mã HV lấy từ phiên, chặn trùng/đã học/đã nghỉ)
POST /courses/cancel      Role:HocVien (+ chỉ huỷ đơn của mình đang Chờ xếp lớp)
GET  /enrollment/requests Role:Admin
POST /enrollment/requests/{assign,reject,notify}  Role:Admin (assign tái dùng Center::enroll; notify in-app + email ≤200)
GET  /graph?q=            Admin: mọi mã; GV/HV: chỉ mã của mình hoặc lớp mình, ngoài phạm vi → 403
```

## 4. Quy tắc nghiệp vụ bắt buộc

- **Giáo viên** được nhập điểm (`canGrade` kiểm tra `LopHoc.MaGiaoVien`).
- Sổ điểm **bị khoá** khi lớp ở trạng thái `Đã kết thúc` hoặc `Tạm dừng`.
- Ghi danh kiểm tra: trùng phiếu, sĩ số lớp (min của `SiSoToiDa` và `SucChua` phòng), trùng lịch học của học viên, học viên đã nghỉ.
- Lớp học kiểm tra: trùng lịch phòng/giáo viên, giờ kết thúc > giờ bắt đầu, sức chứa phòng ≥ sĩ số, không giảm sĩ số dưới số đã ghi danh.
- Thu học phí không vượt quá số còn nợ; mỗi phiếu thu tự sinh một bút toán `GiaoDichTaiChinh`.
- Học viên/nhân sự mới được tự động cấp tài khoản (mật khẩu mặc định `123`).
- **Buổi học**: mỗi lớp tối đa 1 buổi/ngày; chỉ buổi `Dự kiến` mới được đổi lịch/dạy thay; huỷ không xoá bản ghi; buổi bù phải khác ngày buổi gốc và được xếp ngoài lịch cố định; GV dạy thay phải đang làm việc và không trùng buổi/lịch lớp khác.
- **Điểm danh buổi**: GV dạy thay được điểm danh đúng `MaBuoi`/ngày được phân công, không mở được các lớp khác; lưu xong buổi tự chuyển `Đã dạy`.
- **Bảng công**: chốt tạm tính thù lao các buổi **đã diễn ra tính đến hôm nay** (trừ buổi `Đã huỷ`), không cộng buổi tương lai; đơn giá lấy `NhanSu.ThuLaoBuoi` (mặc định 250.000đ nếu chưa cấu hình).
- **Yêu cầu đổi ca/dạy thay**: chỉ GV phụ trách buổi `Dự kiến` từ hôm nay mới gửi được; mỗi buổi chỉ có 1 yêu cầu đang chờ; `Thay giáo viên` bắt buộc GV đích đang làm việc, không trùng lịch và **phải nhận lời** trước khi admin duyệt; admin duyệt mới cập nhật `BuoiHoc`, sau đó thông báo cho GV, GV gốc và toàn bộ học viên `Đang học`/`Bảo lưu` của lớp.
- **Điểm danh**: server kiểm tra `Ngay` của form phải khớp `BuoiHoc.Ngay`; danh sách nhận học viên `Đang học`/`Bảo lưu`/`Đã hoàn thành` (giữ lịch sử), bỏ phiếu `Đã huỷ`.
- **Buổi tới**: `nextSession()` đọc `BuoiHoc` tương lai trước, chỉ lùi về lịch cố định khi lớp chưa sinh buổi; lớp đã huỷ hết buổi tương lai sẽ không hiện ngày ảo.
- Tài khoản bị `Khoá` bị đăng xuất ngay ở request kế tiếp (middleware `Account` kiểm tra lại trạng thái trong MongoDB).

## 5. Menu sidebar theo vai trò

Menu khai báo trong `Center::NAV` (3 cây riêng, không dùng chung rồi lọc) và render ở `resources/views/layout.blade.php` bằng `<details>` thuần — không JS, không CDN. `Center::menu($role)` gắn badge số liệu, `Center::roleCard($role)` trả thẻ vai trò + monogram (`QT`/`GV`/`HV`) + phạm vi dữ liệu thật. Menu **không dùng icon**: mỗi mục chỉ có nhãn chữ (kèm badge số khi có), khoảng cách nhóm do đường kẻ 1px đảm nhiệm.

| # | Admin (6 nhóm / 23 mục) | GiaoVien (4 nhóm / 13 mục) | HocVien (3 nhóm / 11 mục) |
|---|---|---|---|
| 1 | Tổng quan → Bảng điều khiển | Hôm nay → Bảng điều khiển (lịch dạy) | Của tôi → Tổng quan của tôi, **Khóa học & đăng ký**, Lớp của tôi, **Buổi học của tôi**, Điểm danh của tôi, Điểm & xếp loại, **Lịch sử học vụ** |
| 2 | Đào tạo → Học viên (4 lọc trạng thái), Lớp học (3 lọc), Ghi danh, **Đơn đăng ký khoá** (Chờ xếp lớp / Đã xếp lớp), Khóa học | Lớp tôi dạy → Lớp phụ trách (2 lọc), Học viên lớp tôi, Ghi danh lớp tôi | Học phí → Học phí của tôi (+ Phiếu chưa đóng) |
| 3 | Học vụ → Thời khóa biểu, **Buổi học & đổi lịch** (Buổi dự kiến / Đã huỷ / Dữ liệu buổi học **chỉ xem**), **Tải giảng dạy**, **Bảng công giáo viên**, **Yêu cầu đổi ca**, Điểm danh, Kết quả học tập, **Lịch sử học vụ** | Giảng dạy → Thời khóa biểu tuần, Điểm danh buổi học, Sổ điểm lớp tôi, **Lịch sử học vụ**, **Bảng công của tôi**, **Yêu cầu đổi ca** | Khác → Mạng lưới học tập, Hồ sơ & mật khẩu |
| 4 | Tài chính → Học phí & công nợ (+ Chỉ phiếu còn nợ, Phiếu thu) | Tra cứu → Khóa học, Mạng lưới lớp tôi, Hồ sơ & mật khẩu | – |
| 5 | Nhân sự & cơ sở → Nhân sự (2 lọc), Phòng học (2 lọc) | – | – |
| 6 | Quản trị hệ thống → Tài khoản (3 lọc quyền), **Gửi thông báo**, **Nhật ký kiểm toán**, Tình trạng dữ liệu, Mạng lưới học tập, Hồ sơ & mật khẩu | – | – |

- **Mục con** chỉ dùng query có sẵn của trang đích: `/data/{c}?tt=…`, `/finance?debt=1`, `/accounts?role=…` — không thêm route, không đổi controller.
- **Badge** (`Center::navBadges`, mỗi request một lần, bọc `try/catch`): Admin = học viên đang học · tài khoản bị khoá · lỗi `SyncLog` · **đơn đăng ký khoá chờ xếp lớp** · **yêu cầu đổi ca chờ xử lý**; GiaoVien = số lớp phụ trách · số ghi danh trong lớp mình · **lời nhờ dạy thay chờ nhận** (không tính công nợ); HocVien = số lớp đang học · **số đơn chờ**. Badge **phiếu còn nợ** chỉ dùng cho Admin/Học viên, tính qua `Center::tuition()` (đã scoped) và cache Redis 60 giây.
- **Active** xác định theo URL khớp dài nhất (kèm query), nên `/data/HocVien?tt=Đang%20học` mở đúng mục con thay vì chỉ tô sáng mục cha; nhóm cha có `open` + `active-parent`, breadcrumb hiện ở `<header>`.
- **Màu nhấn** theo vai trò: `body.role-admin` `#4d7fae` (ink blue), `body.role-teacher` `#3f8073` (pine), `body.role-student` `#9a7b40` (brass), `body.role-guest` `#5b7089` — tông nhạt, mỗi vai trò kèm `--accent-ink` (chữ breadcrumb) và `--accent-soft` (nền thẻ vai trò). Màu **không** tô kín hàng menu: mục đang chọn là nền xám nhạt `rgba(255,255,255,.09)` + rail `inset 2px 0 0 var(--accent)`.
- **Chuông thông báo** nằm ở header (`layout.blade.php`), dùng `Center::unreadCount()` cache Redis 60s; bấm vào mở `/notifications` — chỉ hiện thông báo của chính tài khoản.
- Menu **chỉ là trình bày**: ẩn một mục không cấp thêm quyền — `visible()`, `scope()`, `canEdit/canAttendance/canGrade/canViewClass` và middleware `Role` vẫn là nơi quyết định 200/403.

## 6. Bản vá P0 ngày 12/12/2026

| Lỗi | Cách sửa | Kiểm chứng |
|---|---|---|
| `/graph?q=` không scope, HV01 xem được lớp/học viên khác | `SystemController::graph` chỉ cho GV/HV tra mã thuộc `myClassIds()` hoặc `myId()`, còn lại 403 | `_smoke3.ps1`: `Student graph other class blocked` 403, `Student graph self` 200 |
| Cypher dùng nhầm `b.maKyNang` thay `b.maNS` | Sửa `Graph::neighbors` để quan hệ phía `NhanSu` được khớp | `_smoke3.ps1` Admin graph vẫn 200; đối chiếu node/edge trên Neo4j |
| `nextSession()` bỏ qua buổi đã huỷ/đổi | Đọc `BuoiHoc` tương lai trước, fallback lịch cố định; hết buổi Dự kiến → `null` | `classDetail`, dashboard GV/HV dùng cùng hàm |
| Dashboard GV chỉ suy lịch theo thứ | Đọc `BuoiHoc` hôm nay của chính GV, thêm lớp dạy thay ngoài lớp phụ trách | `_smoke3.ps1`: Teacher dashboard 200 |
| `/data/BuoiHoc` CRUD bỏ qua audit/thông báo | Chặn `POST /data/BuoiHoc` và `/status` (403), chỉ tra cứu; ghi lịch qua `/schedule`; mọi `setStatus` khác ghi `LichSuLich` | `_smoke3.ps1`: `BuoiHoc data read-only` + POST 403 (test Phase A) |
| Bảng công thiếu dòng của lớp dạy thay | Query bảng công theo `MaGiaoVien`; buổi dạy thay hiển thị vai trò “Dạy thay” | `_smoke3.ps1`: GV01 timesheet 200 |
| Điểm danh không kiểm tra ngày của buổi | `saveAttendance` trả lỗi nếu `BuoiHoc.Ngay ≠ form.date`; roster chỉ `Đang học`/`Bảo lưu` | Test Phase A: mismatch bị chặn, `DiemDanh` không tăng |
| `makeupSession` chỉ kiểm tra tồn tại GV | Bắt buộc `LoaiNS = Giáo viên` và `TrangThai = Đang làm việc` | Cùng validation với `substituteSession` |
| `freeSlots` bỏ qua buổi thực tế | Chặn theo `BuoiHoc` thực tế (dạy bù/thay) | `/workload` vẫn 200, gợi ý không trùng lịch |
| `generateSessions` để cache lớp cũ 300s | Xoá `cache:class:{MaLop}` cho mọi lớp có buổi mới sinh | `_e2e.ps1`: `center:plan` idempotent PASS |
| Học viên mất lớp đã hoàn thành, badge “lớp đang học” lệch dashboard | `myClassIds()` của HocVien gồm `Đã hoàn thành`; badge/thẻ vai trò đếm cùng nguồn, nhãn “lớp đã ghi danh” | `_smoke3.ps1`: Student dashboard 200; kiểm tra `DangKy` HV01 chỉ có TA01/TCB01 |

## 7. Phase C — email, CSV có lọc, header bảo mật, lưu trữ

- **Gửi email**: chỉ Admin thấy checkbox `send_email`; người nhận lấy từ hồ sơ `HocVien`/`NhanSu` theo đúng audience đã chọn, bỏ địa chỉ rỗng/sai, giới hạn **200/lần**. Thông báo in-app luôn được ghi trước; lỗi email từng người chỉ ghi `EmailLoi`, không rollback. Audit lưu `Kenh=in-app+email`, `EmailGui`, `EmailLoi`, `SoNguoiNhan`.
- **CSV theo quyền**: `ExportController` dùng `Center::scope()` + `auditWhere()`/`combineWhere()` giống trang đang xem, nên GV/HV không thể mở rộng phạm vi bằng query. `debt=1` lọc sau khi tính công nợ; audit CSV luôn `Role:Admin`; giáo viên không xuất được `tuition` (403).
- **Header bảo mật**: `SecurityHeaders` áp cho mọi response HTML/redirect/403; CSP cho phép inline style/script hiện có nhưng chặn object/frame ngoài; HSTS chỉ bật khi request HTTPS.
- **Lưu trữ**: `center:prune` không phải route HTTP, chỉ chạy trong container `app`/`scheduler`; mặc định audit/login 365 ngày, thông báo **đã đọc** 90 ngày; ngưỡng thấp hơn mức an toàn bị từ chối trừ khi `--force`.

## 8. v1.6.0 — tự đăng ký khoá học & duyệt xếp lớp

- **Học viên** chỉ gửi được đơn qua `POST /courses/register`; `Center::registerCourse()` ép `MaHV = myId()` (không đọc từ form), đòi hồ sơ tồn tại và không `Đã nghỉ`, khoá `Hoạt động`, không trùng đơn `Chờ xếp lớp`/`Đã xếp lớp`, không đang học lớp khác cùng khoá. Lỗi trả về flash đỏ, **không** tạo document.
- **Huỷ đơn**: `POST /courses/cancel` chỉ cho chủ đơn đang `Chờ xếp lớp`; đơn chuyển `Đã huỷ` + audit, sau đó học viên được đăng ký lại cùng khoá.
- **Admin** vào `/enrollment/requests` (route `Role:Admin`); `assign` chỉ xử lý đơn `Chờ xếp lớp` đúng `MaKyNang` của lớp, gọi lại `Center::enroll()` nên **mọi ràng buộc sĩ số/trùng lịch/học phí/hồ sơ đã nghỉ vẫn áp dụng**; đơn lỗi được báo riêng và giữ nguyên trạng thái. `reject` chỉ áp dụng đơn chờ, bắt buộc lưu `PhanHoi` + `NguoiXuLy` + `XuLyLuc`. `notify` chỉ gửi cho học viên đang học/bảo lưu của lớp, in-app trước, email sau (≤200 địa chỉ), audit `Kenh`/`EmailGui`/`EmailLoi`.
- **Đơn chờ không chiếm chỗ**: `seatCounts`, `enrollBlocker`, `tuition`, `scope` và đồ thị Neo4j chỉ đọc `DangKy`; `DangKyKhoaHoc` nằm ngoài các luồng đó nên sĩ số/công nợ không đổi cho tới khi ghi danh thật.
- **Kiểm chứng**: `tools/_smoke4.ps1` 19/19 PASS (gồm 4 ca 403), fixture `KN99/LH99` tự dọn, baseline `DangKy=115`, Neo4j 180/408 sau lần sinh buổi 13/12; chi tiết ở `TEST_REPORT` §14.

## 9. v1.6.1 — Thu gọn không gian giáo viên (13/12/2026)

- **Menu giáo viên còn 4 nhóm / 12 mục**: Hôm nay (Bảng điều khiển) · Lớp tôi dạy (Lớp phụ trách, Học viên lớp tôi, Ghi danh lớp tôi) · Giảng dạy (Thời khóa biểu tuần, Điểm danh buổi học, Sổ điểm lớp tôi, Lịch sử học vụ, Bảng công của tôi) · Tra cứu (Khóa học, Mạng lưới lớp tôi, Hồ sơ & mật khẩu). Đã bỏ hẳn nhóm **Học phí**, mục **Buổi học của tôi**, **Phòng học**, **Nhân sự**.
- **Chặn thật ở server, không chỉ ẩn menu**: `GET /finance` và `/finance/receipt/{id}` dùng `Role:Admin,HocVien`; `GET /schedule` dùng `Role:Admin,HocVien`; `GET /export/tuition` trả 403 với GiaoVien; `Center::visible('PhongHoc'|'NhanSu')` trả `false` với GiaoVien. Giáo viên vào **6 URL** này đều **403**; `/academic/schedule` vẫn 200 để xem thời khóa biểu tuần.
- **Bỏ phép tính công nợ** khỏi `Center::navBadges()` với GiaoVien, tránh truy vấn `tuition()` không còn màn hình sử dụng; badge lớp/ghi danh giữ nguyên.
- **Không còn liên kết chết**: `schedule/timesheet.blade.php` chỉ hiện link `/schedule` cho Admin; giáo viên thấy liên kết `/academic/schedule` khi tháng chưa có buổi. Các view giáo viên không còn `href="/finance"`, `href="/schedule"`, `href="/data/PhongHoc"`, `href="/data/NhanSu"`.
- **Kiểm chứng**: `_smoke3.ps1` **58/58 dòng, 0 MISSING/FAIL/LEAK** (7 ca 403 và kiểm menu sạch); `_e2e.ps1` **28/28 PASS** (thêm 1 ca gộp 5 URL 403, weekly timetable 200, menu sạch); `_smoke4.ps1` 19/19; `route:list` **49 route**; `view:cache` OK; `center:check` 4/4; `_smoke.ps1` cũ đổi trang giáo viên sang `/academic/schedule` và thêm 4 ca 403.

