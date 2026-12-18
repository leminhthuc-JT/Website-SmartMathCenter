# MathCenter — Hệ quản lý trung tâm Toán (NoSQL đa mô hình)

Ứng dụng Laravel 12 / PHP 8.3 dùng **4 hệ CSDL NoSQL** theo đúng thế mạnh từng hệ:

| Hệ CSDL | Vai trò trong hệ thống |
|---|---|
| **MongoDB 7** | Nguồn sự thật nghiệp vụ: học viên, nhân sự, khoá học, phòng, lớp, **sổ buổi học**, **yêu cầu đổi ca/dạy thay**, ghi danh, học phí, **phiếu thu tháng**, tài khoản, mirror điểm/điểm danh, thông báo, nhật ký lịch, sổ quỹ, log |
| **Redis 7** | Cache chi tiết lớp (300s), phiên đăng nhập, lịch sử đăng nhập, bộ đếm hit/miss, đếm thông báo chưa đọc (60s), rate limit |
| **Cassandra 4.1** | Ghi nhanh điểm danh & điểm theo nhiều chiều (lớp, học viên, **buổi học**) qua adapter FastAPI |
| **Neo4j 5** | Đồ thị quan hệ lớp – **buổi học** – học viên – giáo viên – khoá học – phòng, phục vụ mạng lưới và gợi ý phân công |

Tài liệu chi tiết: [`docs/DATABASE_MAPPING.md`](docs/DATABASE_MAPPING.md) · [`docs/ROLE_MATRIX.md`](docs/ROLE_MATRIX.md) · [`docs/NOSQL_IMPLEMENTATION.md`](docs/NOSQL_IMPLEMENTATION.md)

## 1. Khởi chạy (Windows 10/11 + Docker Desktop)

```powershell
docker compose up -d --build
docker compose ps                      # 7 container: app, scheduler, mongo, redis, cassandra, neo4j, adapter
docker compose logs adapter            # chờ Cassandra sẵn sàng
docker compose exec app php artisan center:init     # băm mật khẩu, chuẩn hoá dữ liệu, đồng bộ Neo4j
docker compose exec app php artisan center:demo     # (khuyến nghị) sinh dữ liệu mẫu phong phú
docker compose exec app php artisan center:plan --weeks=4   # sinh sổ buổi học 4 tuần + node Neo4j
```

Mở http://localhost:8000. Neo4j Browser: http://localhost:7474 (`neo4j` / `mathcenter-demo`).

> Email mặc định ghi ra log (`MAIL_MAILER=log`). Muốn dùng SMTP hoặc đổi ngưỡng lưu trữ, sửa `.env.example` rồi chạy `docker compose up -d --build app scheduler` (image copy `.env` lúc build; không có bind mount `.env`). Tài khoản nhận học phí qua QR cấu hình bằng `PAYMENT_BANK_BIN`, `PAYMENT_BANK_ACCOUNT`, `PAYMENT_BANK_OWNER`, `PAYMENT_BANK_LABEL`, `PAYMENT_DUE_DAY`.

### Tài khoản mẫu (mật khẩu `123` cho tất cả)

| Vai trò | Tài khoản | Ghi chú |
|---|---|---|
| Quản trị | `admin` | Toàn quyền, xem `/health`, `/accounts` |
| Giáo viên | `GV01`, `GV02`, `GV06`, `GV10`, `GV11` … | `GV01` dạy TCB01, TCB02, MTBT01 |
| Học viên | `HV01` … `HV50` | Chỉ thấy dữ liệu của mình |

## 2. Lệnh artisan

| Lệnh | Tác dụng |
|---|---|
| `php artisan center:init` | Băm mật khẩu plaintext (nếu có), chuẩn hoá seed, đồng bộ Neo4j |
| `php artisan center:demo` | Sinh dữ liệu mẫu idempotent, bám theo `now()`: 50 học viên, 10 lớp, 115 ghi danh, 152 phiếu thu, 999 điểm danh, 65 dòng điểm, tài khoản cho mọi người, 11 batch Neo4j |
| `php artisan center:demo --fresh` | Xoá các bản ghi do demo tạo (`Demo: true`) rồi sinh lại |
| `php artisan center:repair` | Quét 2 bảng Cassandra và bổ sung các dòng còn thiếu ở chiều đọc ngược (`POST /repair`) |
| `php artisan center:plan --weeks=4` | Sinh buổi học từ lịch cố định (idempotent), đồng bộ node `BuoiHoc` sang Neo4j; `--class=TCB01` để giới hạn một lớp |
| `php artisan center:retry` | Đẩy lại các bản ghi lỗi trong `SyncLog` sang Neo4j |
| `php artisan center:prune` | Xoá dữ liệu quá hạn lưu trữ: audit log, thông báo **đã đọc**, lịch sử đăng nhập; `--dry-run` để xem trước, `--force` khi cố ý đặt ngưỡng thấp hơn mức an toàn |
| `php artisan center:expire-leaves` | Tự chuyển học viên `Bảo lưu` quá 1 năm sang `Đã nghỉ`; `--dry-run` để xem trước, hồ sơ cũ thiếu `NgayBaoLuu` được neo mốc hiện tại |
| `php artisan center:check` | Kiểm tra kết nối + số liệu trên cả 4 hệ CSDL |

## 3. Chức năng theo vai trò

**Quản trị viên**
- Dashboard KPI: học viên mới, lớp đang học, ghi danh, doanh thu 6 tháng, công nợ, chuyên cần 7 ngày, cache Redis, hàng đợi đồng bộ.
- CRUD + đổi trạng thái (thay cho xoá cứng) cho học viên, nhân sự, khoá học, phòng học, lớp học, ghi danh, học phí, tài khoản.
- **Bảo lưu học viên**: chuyển trạng thái sang `Bảo lưu` thì hệ thống ghi `NgayBaoLuu`; quá **1 năm** tự chuyển `Đã nghỉ` và lưu `NgayKetThucBaoLuu`. Dashboard Admin có thẻ **Đang bảo lưu** + bảng **Học viên bảo lưu theo năm** (tổng/đang bảo lưu/đã nghỉ/đã trở lại); CSV học viên có thêm hai cột ngày bảo lưu.
- Form sinh metadata từ `Center::META`: đúng kiểu dữ liệu (ngày/giờ/số/tiền/select/multi), validate email-SĐT, tự sinh mã (`HV52`, `LH11`, `KN05`, phiếu thu…).
- Ghi danh tự tính học phí = `DonGia × SoBuoi`, chặn trùng phiếu, vượt sĩ số (theo phòng), trùng lịch của học viên.
- **Duyệt đơn đăng ký khoá** `/enrollment/requests`: học viên tự gửi đơn ở `/courses`; Admin nhận thông báo, gom đơn theo khoá, **ghi danh cả nhóm** vào lớp còn chỗ (tái dùng `Center::enroll()` nên vẫn kiểm sĩ số/trùng lịch/học phí), từ chối kèm lý do và **gửi lịch khai giảng** cho học viên (in-app + email tuỳ chọn).
- Lớp học chặn trùng lịch phòng/giáo viên, kiểm tra sức chứa, không giảm sĩ số dưới số đã ghi danh.
- Thu học phí **full phần còn nợ** (không thu một phần) → sinh bút toán `GiaoDichTaiChinh`; bảng công nợ có bộ chọn hình thức + nút **Xác nhận** thu full và đưa dòng ra khỏi công nợ; xem biên lai, doanh thu theo tháng.
- **Phiếu thu theo tháng**: vào **Tài chính → Học phí & công nợ → Tạo phiếu thu theo tháng** (hoặc nút **＋ Tạo phiếu thu theo tháng** đầu trang `/finance`, chỉ Admin), chọn tháng + các khoá đang mở, hệ thống tạo phiếu cho mọi học viên đang học/bảo lưu (học phí tháng = `DonGia × số buổi thực tế trong tháng`, fallback đếm lịch tuần), bỏ qua phiếu đã có và gửi thông báo trong ứng dụng cho từng học viên; phiếu tháng theo đúng hình thức `Online`/`Trực tiếp` của phiếu ghi danh.
- **Thanh toán QR** — Học viên báo đã chuyển khoản trên phiếu tháng. Admin vào `/transfers`, đối chiếu sao kê và duyệt để ghi sổ hoặc từ chối kèm lý do. Chưa tích hợp xác nhận từ ngân hàng.
- Quản lý tài khoản: thêm/cập nhật, khoá/mở khoá, reset mật khẩu, không cho tự khoá chính mình.
- Trang tình trạng dữ liệu: trạng thái các kho dữ liệu, số bản ghi theo bảng, hit-miss bộ đệm, hàng đợi đồng bộ, nhật ký đăng nhập.
- Đồ thị quan hệ SVG vẽ phía server (không cần JS), tìm theo mã lớp/học viên/nhân sự.
- **Sổ buổi học** `/schedule`: sinh 1–12 tuần từ lịch cố định, đổi ngày/giờ/phòng, huỷ, tạo buổi bù, phân công dạy thay; chặn trùng phòng/GV/nhân sự và 2 buổi/lớp/ngày; ghi `LichSuLich` + gửi thông báo.
- **Yêu cầu đổi ca / nhờ thay giáo viên** `/schedule/requests`: giáo viên gửi yêu cầu cho buổi `Dự kiến` của mình; nếu nhờ thay giáo viên, GV được chọn nhận hoặc từ chối (admin nhận thông báo ngay). Admin duyệt yêu cầu đã có GV nhận → cập nhật `BuoiHoc` và gửi thông báo cho **toàn bộ học viên lớp**.
- **Tải giảng dạy** `/workload`: heatmap lớp/giờ theo ngày, cảnh báo >12h/tuần hoặc 3 lớp/ngày, gợi ý giáo viên (Neo4j + tải + lịch bận), tìm khung giờ trống 14 ngày cho lớp.
- **Bảng công** `/timesheet`: buổi dự kiến/đã dạy/huỷ/dạy thay/bị thay, giờ dạy và **thu nhập chốt tạm tính các buổi đã diễn ra đến hôm nay** theo `NhanSu.ThuLaoBuoi` (không cộng buổi tương lai, không hiện mốc “tối đa”).
- **Nhật ký kiểm toán** `/audit`: lọc từ khoá/collection/hành động/người thực hiện/khoảng ngày, thống kê 24 giờ, phân trang và xuất CSV; mọi thao tác ghi đều lưu **chỉ các trường thay đổi**.
- **Gửi thông báo hàng loạt** `/notifications/send`: chọn toàn bộ/vai trò/lớp/tài khoản, xem trước người nhận, gửi kèm email cho địa chỉ hợp lệ (tối đa 200/lần; mặc định ghi log, đổi SMTP khi triển khai).
- **Xuất CSV theo quyền** `/export/{type}`: 8 loại dữ liệu, giữ đúng bộ lọc đang xem (`q`, `class`, `status`, `debt`, `from`, `to`, `collection`, `action`, `actor`), UTF-8 BOM và chặn CSV injection; GV/HV chỉ nhận dữ liệu trong phạm vi, audit luôn 403; giáo viên không xuất được `tuition` (403) và CSV `enrollments` của giáo viên bỏ 3 cột học phí/đã đóng/còn nợ.
- **Lưu trữ & scheduler**: `center:prune` chạy hằng ngày 02:30 (audit 365 ngày, thông báo đã đọc 90 ngày, lịch sử đăng nhập 365 ngày); `center:expire-leaves` chạy hằng ngày 01:15; container `scheduler` chạy `schedule:work`.
- **Header bảo mật**: CSP, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, COOP và HSTS khi HTTPS.

**Giáo viên**
- Dashboard: lớp phụ trách, lớp có buổi hôm nay, sĩ số, điểm TB, chuyên cần, danh sách học viên cần quan tâm (<80%).
- Điểm danh cả lớp theo buổi (sinh từ `ThuTrongTuan` + `GioBatDau/GioKetThuc`), ghi Cassandra batch + mirror Mongo.
- Sổ điểm: nhập 4 đầu điểm, server tự tính tổng kết `(15p1 + 15p2 + GK + 3×CK)/6` và xếp loại; khoá khi lớp kết thúc.
- Chỉ thấy dữ liệu lớp mình (scope theo `MaGiaoVien`).
- **Thời khóa biểu tuần** `/academic/schedule` (lịch lớp mình), **bảng công** `/timesheet`, hộp thông báo khi lịch đổi/huỷ/dạy thay. Giáo viên không có mục công nợ/phòng/nhân sự nên `/finance`, `/schedule`, `/export/tuition`, `/data/PhongHoc`, `/data/NhanSu` trả **403**.
- **Gửi yêu cầu đổi ca / nhờ thay giáo viên** `/schedule/requests`: chọn buổi `Dự kiến` của mình, nhập ngày/giờ/phòng mới hoặc chọn GV dạy thay; GV được chọn nhận/từ chối; admin duyệt xong mới áp vào sổ buổi học. GV chỉ thấy yêu cầu mình gửi hoặc được nhờ.
- Giáo viên **dạy thay** được điểm danh đúng buổi được phân công (`canAttendance` kiểm tra thêm `BuoiHoc` theo ngày).

**Học viên**
- Dashboard: lớp đang học, giáo viên, phòng, lịch, buổi kế tiếp, chuyên cần, điểm TB + xếp loại, công nợ.
- Xem điểm chi tiết từng lớp, lịch sử điểm danh từng buổi (Cassandra theo học viên), hoá đơn học phí.
- **Thanh toán học phí**: chỉ hiển thị **phiếu thu theo tháng** (không còn bảng công nợ theo phiếu ghi danh); phiếu `Online` quét QR và bấm **Ghi nhận thanh toán** để hệ thống ghi nhận ngay, phiếu `Trực tiếp` hiện hướng dẫn đóng tại trung tâm và Admin xác nhận.
- Tự sửa SĐT/Email/Địa chỉ và đổi mật khẩu; xem lịch sử đăng nhập của mình.
- **Tự đăng ký khoá học** `/courses`: xem danh mục khoá đang tuyển sinh kèm học phí/lớp mở/chỗ trống, gửi đơn kèm nguyện vọng ca học, theo dõi trạng thái `Chờ xếp lớp → Đã xếp lớp`, huỷ đơn khi còn chờ và đăng ký lại khi cần; nhận thông báo khi đơn bị từ chối hoặc khi lớp khai giảng.
- **Buổi học của tôi** `/schedule` (chỉ đọc) và thông báo khi lịch đổi/huỷ hoặc học phí được ghi nhận.

**Giao diện theo vai trò (sidebar)**
- Cây menu 3 cấp khai báo riêng cho từng vai trò trong `Center::NAV`: Admin 6 nhóm / 23 mục, Giáo viên 4 / 13, Học viên 3 / 11 — nhãn cũng đổi theo phạm vi ("Lớp của tôi", "Sổ điểm lớp tôi", "Học phí của tôi").
- Mục con dùng đúng query có thật của trang đích (`/data/{c}?tt=…`, `/finance?debt=1`, `/accounts?role=…`), không thêm route mới; nhóm tự `open` và mục con được tô sáng theo URL hiện tại, breadcrumb hiện ở header.
- Badge số liệu cạnh mục: học viên đang học, tài khoản bị khoá, lỗi `SyncLog`, **đơn đăng ký khoá chờ xếp lớp**, **yêu cầu đổi ca chờ duyệt** (Admin); số lớp phụ trách, số ghi danh, **lời nhờ dạy thay chờ nhận** (Giáo viên); số lớp đang học và **số đơn chờ** (Học viên); phiếu còn nợ (Admin/Học viên). Lệnh đếm rẻ + cache Redis 60s cho công nợ; lỗi CSDL thì bỏ badge chứ không vỡ layout.
- Không dùng icon trong menu: mục chỉ có nhãn chữ + badge; nhóm phân tách bằng đường kẻ 1px, mục đang chọn là nền xám nhạt + rail 2px màu vai trò; thẻ vai trò đầu sidebar dùng monogram `QT`/`GV`/`HV`.
- Màu nhấn đổi theo vai trò qua `body.role-admin|teacher|student` → `--accent` (Admin `#4d7fae`, Giáo viên `#3f8073`, Học viên `#9a7b40`); màu chỉ xuất hiện ở rail 2px, chữ breadcrumb và avatar — không tô kín cả hàng. Menu chỉ là trình bày: quyền vẫn do `visible()/scope()` và middleware `Role` quyết định.
- Trang đăng nhập 2 cột (`.auth-shell`): cột trái nền mực đậm giới thiệu 3 nhóm chức năng (Đào tạo / Học vụ / Tài chính) và 4 hệ CSDL, cột phải là form gọn 330px; tài khoản demo nằm sau `<details>` để không chiếm chỗ. Dưới 820px gộp về 1 cột.

## 4. Cấu trúc mã nguồn

```
app/
  Http/Controllers/
    AuthController.php        đăng nhập/đăng xuất, rate limit, lịch sử
    DashboardController.php   dashboard theo 3 vai trò
    DataController.php        listing/save/status, chi tiết lớp, hồ sơ, đổi mật khẩu
    AcademicController.php    điểm danh & sổ điểm (bulk), chế độ chỉ đọc cho học viên
    ScheduleController.php    sổ buổi học: sinh, đổi lịch, huỷ, dạy bù, dạy thay
    ScheduleRequestController.php yêu cầu đổi ca/nhờ thay GV, GV nhận/từ chối, admin duyệt
    WorkloadController.php    tải giảng dạy, heatmap, gợi ý GV & khung giờ trống
    TimesheetController.php   bảng công tháng theo giáo viên
    NotificationController.php hộp thông báo + đánh dấu đã đọc + gửi hàng loạt/email
    AuditController.php      nhật ký kiểm toán, lọc/phân trang/CSV
    ExportController.php     8 loại CSV theo quyền, chống CSV injection
    FinanceController.php     học phí, công nợ, thu tiền
    CourseController.php      danh mục khoá tự đăng ký + duyệt/xếp lớp/gửi lịch khai giảng
    AccountController.php     quản lý tài khoản
    SystemController.php      graph SVG + tình trạng dữ liệu
  Http/Middleware/
    Account.php               kiểm tra phiên + trạng thái tài khoản mỗi request
    Role.php                  chặn route theo vai trò
    SecurityHeaders.php       CSP, chống clickjacking, HSTS, permissions
  Mail/CenterNotification.php email thông báo (một người nhận mỗi thư)
  Repositories/               Mongo, Keys (Redis), Wide (Cassandra adapter), Graph (Neo4j)
  Services/
    Center.php                metadata field, ma trận quyền, scope, validate, nghiệp vụ, sync, thống kê
    Demo.php                  sinh dữ liệu mẫu idempotent
  Support/Display.php         định dạng ngày/tiền/trạng thái/xếp loại/lịch (chống lỗi UTCDateTime)
config/retention.php          ngưỡng lưu trữ audit/thông báo/lịch sử đăng nhập
resources/views/              layout động, dashboard/{admin,teacher,student}, data/{listing,class},
                              courses/{index,requests}, academic/{attendance,grades}, schedule/{index,workload,timesheet,requests},
                              notifications, emails, finance, accounts, profile, system/{graph,health,audit}
adapter/main.py               FastAPI ↔ Cassandra (batch, bulk, stats)
database/scripts/mongo-init.js  seed MongoDB + chuẩn hoá phòng/lịch/học phí
```

## 5. Kiểm thử

```powershell
# 1) Lint toàn bộ PHP (container PHP thuần, không cần vendor)
docker run --rm -v d:/NoSQL/MathCenter:/app php:8.3-cli php /app/database/scripts/lint.php

# 2) Kiểm tra 4 CSDL + số liệu
docker compose exec app php artisan center:check

# 3) Smoke test GET theo 3 vai trò (đăng nhập thật, kiểm tra nội dung trang + 403)
powershell -NoProfile -ExecutionPolicy Bypass -File database/scripts/smoke.ps1

# 4) Smoke test ghi dữ liệu: thêm học viên, chặn SĐT sai, chặn trùng lịch, ghi danh,
#    thu học phí, chặn thu vượt nợ, đổi trạng thái, khoá/mở khoá tài khoản,
#    điểm danh, nhập điểm, chặn thiếu đầu điểm, chặn giáo viên sửa hồ sơ
#    (script để lại vài bản ghi kiểm thử — cách dọn: docs/STATIC_CHECKS.txt mục 4 và 6)
powershell -NoProfile -ExecutionPolicy Bypass -File database/scripts/smoke-post.ps1

# 5) Sửa lệch 2 chiều Cassandra (bình thường không cần, chạy khi thấy số dòng 2 bảng khác nhau)
docker compose exec app php artisan center:repair

# 6) Kiểm thử giao diện theo 3 vai trò (58 phép kiểm; chỉ đọc + thử ghi bị chặn,
#    không tạo bản ghi nghiệp vụ; có ghi lịch sử đăng nhập vào Redis)
powershell -NoProfile -ExecutionPolicy Bypass -File tools/_smoke3.ps1

# 7) Kiểm thử ghi end-to-end (59 assertion: ghi danh tự tính học phí, chặn thu vượt nợ,
#    đồng bộ Neo4j, lưu điểm idempotent, sổ buổi học/tải giảng dạy/bảng công/thông báo,
#    chặn buổi không tồn tại, chặn giáo viên vào 5 URL tài chính/lịch/danh mục,
#    luồng GV nhờ dạy thay → GV nhận → admin duyệt → học viên nhận thông báo,
#    bảo lưu ghi mốc ngày → quá 1 năm tự chuyển Đã nghỉ → dashboard thống kê theo năm) — tự dọn fixture
powershell -NoProfile -ExecutionPolicy Bypass -File tools/_e2e.ps1

# 8) Phase C: CSV có lọc, header bảo mật, email qua log mailer, audit filter, center:prune,
#    scheduler (44 phép kiểm; tự dọn fixture + reset bucket throttle của app trước khi chạy)
powershell -NoProfile -ExecutionPolicy Bypass -File tools/_phasec.ps1

# 9) v1.6.0: học viên tự đăng ký khoá học, admin duyệt & xếp lớp, gửi lịch khai giảng
#    (19 phép kiểm, gồm 4 ca 403; tự tạo và dọn fixture KN99/LH99, giữ baseline 115 ghi danh)
powershell -NoProfile -ExecutionPolicy Bypass -File tools/_smoke4.ps1
```

Kết quả kiểm thử gần nhất (kèm số liệu 4 CSDL):

| Tài liệu | Nội dung |
|---|---|
| [`docs/TEST_REPORT.md`](docs/TEST_REPORT.md) | Báo cáo kiểm thử 13/12/2026: 58 phép kiểm giao diện × 3 vai trò, **59 assertion e2e**, 30 phép kiểm Phase B, 44 phép kiểm Phase C, 19 phép kiểm đăng ký khoá (v1.6.0), kiểm tra tĩnh, giới hạn |
| [`docs/FUNCTIONAL_AUDIT.md`](docs/FUNCTIONAL_AUDIT.md) | Đối chiếu 26 nhóm chức năng với use case, sai lệch và khắc phục |
| [`docs/NOSQL_IMPLEMENTATION.md`](docs/NOSQL_IMPLEMENTATION.md) | Schema/khoá/truy cập từng hệ CSDL, luồng ghi-đọc, cơ chế nhất quán |
| [`docs/DATABASE_MAPPING.md`](docs/DATABASE_MAPPING.md) | Ánh xạ trường giữa MongoDB và Cassandra/Neo4j |
| [`docs/ROLE_MATRIX.md`](docs/ROLE_MATRIX.md) | Ma trận quyền theo vai trò và route |
| [`docs/STATIC_CHECKS.txt`](docs/STATIC_CHECKS.txt) | Log kiểm tra tĩnh, thử fallback, retry, cache |
| [`docs/DEMO_GUIDE.md`](docs/DEMO_GUIDE.md) | Kịch bản demo 15 phút + câu hỏi bảo vệ + phương án dự phòng |
| [`docs/SCREENSHOT_GUIDE.md`](docs/SCREENSHOT_GUIDE.md) | Danh mục ảnh minh chứng cần chụp |
| [`docs/CHANGELOG.md`](docs/CHANGELOG.md) | Nhật ký thay đổi theo đợt bàn giao |

Baseline số liệu để đối chiếu (sau khi chạy `center:plan --weeks=4`): 50 học viên · 34 nhân sự · 4 khoá · 20 phòng · 10 lớp · **62 buổi học** · 115 ghi danh · **6 đơn đăng ký khoá học** · 152 phiếu thu · 81 tài khoản · 999 điểm danh · 65 dòng điểm · 129 bút toán · 4 lịch sử lịch · 3 audit; Cassandra 999/999/65/65 và **0** dòng bảng theo buổi (chỉ tăng khi điểm danh có `ma_buoi`); Neo4j **180 node / 408 quan hệ**. (`ThongBao`/`AuditLog` tăng theo mỗi lần chạy script kiểm thử; Redis không tính vào baseline vì số key/session/hit-miss đổi theo mỗi lần đăng nhập.)

> Bước (4) `smoke-post.ps1` cố ý để lại vài bản ghi kiểm thử. Muốn trở về baseline: dọn theo `docs/STATIC_CHECKS.txt` mục 4 và 6, hoặc chạy `php artisan center:demo --fresh` rồi `center:init`. Hai script (6) và (7) thì tự dọn.

## 6. Ghi chú thiết kế

- **Chống lỗi hiển thị ngày**: mọi view đi qua `Display::date()` để xử lý `MongoDB\BSON\UTCDateTime` (lỗi cũ dùng `is_scalar()` làm cột ngày trắng).
- **Phân trang + sắp xếp** có tổng số bản ghi; sắp xếp theo bất kỳ trường nào trong `Center::META` (không còn so sánh chuỗi `_id`).
- **Không xoá cứng**: đổi trạng thái (`Đã nghỉ`, `Khoá`, `Ngừng`, `Đã kết thúc`) để giữ toàn vẹn dữ liệu 4 hệ.
- **Cache có invalidation**: ghi lớp/ghi danh/điểm danh/điểm đều xoá `mathcenter:cache:class:{MaLop}`; nút "Bỏ qua cache" để đối chiếu.
- **Outbox Neo4j**: lỗi đồng bộ ghi `SyncLog` (kèm `ThongDiep`), retry bằng `center:retry`.
- **Hai chiều đọc Cassandra luôn khớp**: adapter ghi cả bảng-theo-lớp và bảng-theo-học-viên trong cùng batch; `center:repair` sửa lại nếu bị lệch (kiểm chứng 999/999 và 65/65 dòng).
- **Bảo mật**: CSRF toàn bộ form, rate limit đăng nhập 5 lần/15 phút theo tài khoản+IP, route có bucket riêng (login 20/phút, web 240/phút, export 30/phút, gửi thông báo 10/phút…), session regenerate khi đăng nhập, tài khoản bị khoá mất phiên ngay, mật khẩu bcrypt cost 12, header CSP/anti-clickjacking/HSTS.
- **Đa mô hình thực chất**: Cassandra là nguồn chính cho điểm/điểm danh, Mongo giữ mirror để dashboard nhanh và fallback khi Cassandra lỗi.
- **Cấp tài khoản** — Sau khi tạo hồ sơ, Admin vào `/accounts`, chọn quyền Giáo viên hoặc Học viên, nhập mã hồ sơ tương ứng, tên đăng nhập, tên hiển thị và mật khẩu từ 8 ký tự. Chỉ hồ sơ đánh dấu Demo mới được cấp tài khoản mẫu tự động.

## 7. Giới hạn đã biết

- Không có giao dịch phân tán; nhất quán cuối giữa MongoDB – Cassandra – Neo4j.
- Thông báo **in-app + email đồng bộ** (mặc định `MAIL_MAILER=log`, đổi SMTP khi triển khai; tối đa 200 email/lần), chưa có WebSocket/push/queue nền.
- Sao lưu định kỳ bao gồm MongoDB. Dữ liệu riêng trên Cassandra, Neo4j và Redis cần chính sách sao lưu độc lập.
- Adapter FastAPI chưa có xác thực nội bộ (chỉ chạy trong mạng Docker, không publish cổng 8001 ra host).
- Dữ liệu mẫu là dữ liệu giả lập phục vụ học tập, không dùng cho môi trường thật.

## Đăng nhập Google dành cho Admin

1. Tạo OAuth Client loại Web application trong Google Cloud. Đăng ký chính xác URI chuyển hướng `http://localhost:8000/login/google/callback`. Khi triển khai, dùng HTTPS và thay cả URI trong Google Cloud lẫn GOOGLE_REDIRECT_URI.
2. Tạo hoặc bổ sung tệp `.env` cạnh `compose.yaml`. Giữ bí mật Client Secret. Docker Compose truyền các biến này vào dịch vụ app khi chạy.

```dotenv
GOOGLE_CLIENT_ID=your-client-id
GOOGLE_CLIENT_SECRET=your-client-secret
GOOGLE_REDIRECT_URI=http://localhost:8000/login/google/callback
GOOGLE_ADMIN_MAP='{}'
```

3. Chạy `docker compose up -d --build app`. Mở `http://localhost:8000/login`, chọn Google bằng chính tài khoản quản trị. Lần đầu hệ thống từ chối đăng nhập và hiển thị mã Google (sub) của bạn.
4. Sau khi xác minh chủ tài khoản, thay mã ví dụ trong `GOOGLE_ADMIN_MAP='{"123456789012345678901":"admin"}'` bằng mã vừa nhận và dùng đúng tên đăng nhập Admin hiện có. Có thể thêm nhiều cặp mã và tên. Chạy `docker compose up -d --force-recreate app` rồi đăng nhập lại.
5. Xóa cặp tương ứng và tạo lại container app để ngừng cấp phiên Google mới. Khóa tài khoản trong trang quản trị để chặn cả phiên đang dùng. Đổi mật khẩu demo trước khi đưa hệ thống vào sử dụng.

Chạy `php tools/test_google.php` để kiểm tra phân quyền với phản hồi Google và dữ liệu tài khoản giả lập.

## Quy trình bổ sung

Chạy `docker compose up -d --build app scheduler backup`. Lịch chạy theo giờ Việt Nam. Sau khi build lại, Dockerfile sinh APP_KEY mới nên cần đăng nhập lại.

| Màn hình | Phạm vi và cách dùng |
|---|---|
| /leaves | HV đang học gửi lý do và ngày dự kiến. Admin duyệt hoặc từ chối. Mỗi 5 phút hệ thống áp dụng các đơn đến ngày bắt đầu. Ngày trở lại là dự kiến, trung tâm xác nhận khi HV thực sự đi học lại. Giữ quy tắc quá một năm chuyển sang đã nghỉ. |
| /progress | So sánh bốn đầu điểm, chênh lệch từng lần và điểm tổng kết ở lần lưu cuối từng tháng có dữ liệu. Hệ thống bắt đầu ghi lịch sử từ lần cập nhật điểm mới. |
| /work | GV phụ trách giao bài văn bản, HV đang học nộp lời giải hoặc một tệp JPG/PNG/PDF tối đa 5 MB và sửa trước hạn nếu chưa được chấm. GV chấm thang 10 và phản hồi. Điểm bài tập độc lập với bốn đầu điểm chính thức. |
| /transfers | Chỉ Admin được duyệt. Kiểm tra mã phiếu, mã HV và số tiền trên sao kê. Giao dịch chờ hoặc từ chối không tạo khoản thu. |
| /reports | PDF hoặc XLSX. HV xem điểm và biên lai cá nhân. GV xem điểm, danh sách lớp mình. Admin xem thêm doanh thu theo năm. |
| /planner | Admin chọn một lớp và khoảng 1–8 tuần. Giữ các thứ học và thời lượng. Tìm ca theo thứ tự ưu tiên, tránh đụng phòng và GV, không thay thế buổi có sẵn. Xác nhận sẽ tìm lại theo dữ liệu mới nhất. |
| /timesheet | Chốt theo giáo viên và tháng. Thực nhận = tiền buổi đã dạy + thưởng + phụ cấp − khấu trừ. Chốt một lần, không tự tạo bút toán chi. |
| /progress | Gợi ý dựa trên điểm, chuyên ngành, các khóa bạn cùng lớp từng đăng ký trên Neo4j và chỗ còn trống. Khi thiếu đồ thị, chỉ so sánh chuyên ngành. Bài tập dưới 6,5 kèm nhận xét được đưa vào mục cần ôn. |
| Cập nhật nền | Trình duyệt kiểm tra thông báo mỗi 10 giây khi tab hiển thị. Các trang điểm danh, lịch sử, khóa học, đơn, thanh toán, sao lưu và thông báo cập nhật phần nội dung nếu không có chỉnh sửa chưa gửi. |

### Quản lý sao lưu

Dịch vụ scheduler tạo yêu cầu lúc 03:15. Dịch vụ backup sử dụng mongodump với database QuanLyTrungTam. Volume archives chứa tệp gzip, SHA-256 và dấu xác minh. Admin vào /backups để tạo, xem hoặc kiểm tra lại. Mỗi lần xác minh khởi chạy mongod tạm chỉ lắng nghe loopback trong container backup, chạy mongorestore, kiểm tra các collection rồi dọn dữ liệu thử. Không ghi đè dữ liệu chạy thật. Giữ 14 bản đã xác minh gần nhất. Xem lỗi bằng `docker compose logs backup`.

Có thể sao chép bộ tệp ra nơi lưu trữ riêng được bảo vệ bằng `docker compose cp backup:/archives/. <thu-muc-an-toan>`. Sao lưu tại cùng máy không bảo vệ được khi mất ổ đĩa. Bản dump không bảo đảm ảnh chụp đồng thời giữa các collection đang ghi. Không lưu bản sao trong thư mục dự án hoặc thư mục public.

Kiểm thử bằng `docker compose run --rm --no-deps app php tools/test_features.php` khi MongoDB và Redis đang chạy. Công cụ tạo database tạm có tên ngẫu nhiên, mô phỏng HTTP tới Neo4j và Cassandra rồi dọn database thử.

## Bài tập và chi phí lớp

Sau khi cập nhật, chạy `docker compose up -d --build app adapter scheduler`. Chạy `docker compose exec app php artisan center:index` để tạo các chỉ mục mới nếu cần.

- **Tệp bài tập** (`/work`). Một tệp JPG, PNG hoặc PDF tối đa 5 MB, có thể kèm văn bản. Nộp lại sẽ thay tệp nếu chọn tệp mới. Tệp cũ được giữ nếu chưa chọn bỏ. Dữ liệu nhị phân nằm trong MongoDB và bản sao lưu. Chỉ GV của lớp và HV sở hữu bài có thể tải. Hệ thống kiểm tra định dạng và kích thước, chưa quét mã độc.
- **Lợi nhuận** (`/profit`, Admin). Số liệu quản trị tạm tính theo ngày thực thu. Tiền lương dùng tỷ trọng tiền dạy từng lớp tại thời điểm chốt. Nếu chưa chốt hoặc bảng lương cũ thiếu tỷ trọng thì dùng bảng công hiện tại và đánh dấu *. Tiền phòng và chi phí khác do Admin nhập theo tháng, không tự ghi sổ quỹ. Các khoản chưa gắn được với lớp hiển thị riêng.
