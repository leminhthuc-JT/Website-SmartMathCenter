# Báo cáo kiểm thử — MathCenter

- **Thời điểm:** 13/12/2026 (v1.6.1 — thu gọn không gian giáo viên; chạy lại toàn bộ sau khi thêm kiểm thử 403)
- **Môi trường:** Windows 11 + Docker Desktop · 7 container `app`, `scheduler`, `mongo`, `redis`, `cassandra`, `adapter`, `neo4j`
- **Ứng dụng:** Laravel 12 / PHP 8.3 · MongoDB 7 · Redis 7 · Cassandra 4.1 · Neo4j 5
- **Phạm vi:** đăng nhập/phân quyền, toàn bộ trang theo 3 vai trò, luồng ghi nghiệp vụ, tính nhất quán 4 CSDL, xuất CSV có lọc, header bảo mật, email và lưu trữ
- **Kết luận nhanh:** `fail=0` — các script kiểm thử (28 e2e + 58 smoke + 30 Phase B + 44 Phase C + 14 smoke cũ) đều đạt, 4 hệ CSDL OK, dữ liệu trả về baseline sau kiểm thử.

> **Lưu ý lịch sử:** các dòng kiểm thử tài khoản `TG01` bên dưới thuộc bản chạy **trước** bản vá bỏ vai trò trợ giảng cùng ngày (v1.5.0). Từ bản vá đó, mã `TG01…TG15` được đổi thành `GV16…GV30`, không còn tài khoản trợ giảng.

## 1. Tổng hợp

| # | Hạng mục | Công cụ | Số phép kiểm | Kết quả | Bằng chứng |
|---|---|---|---|---|---|
| T1 | Sức khoẻ 4 CSDL + số liệu | `php artisan center:check` | 4 hệ / 25 dòng số liệu | **PASS** | §3, `tools/_final_check.txt` |
| T2 | Đọc + phân quyền 3 vai trò | `tools/_smoke3.ps1` | 58 phép kiểm (Admin/GV/HV, graph scope, read-only, 7 ca 403) | **PASS** | §4, `tools/_smoke.txt` |
| T3 | End-to-end ghi dữ liệu | `tools/_e2e.ps1` | 28 assertion | **PASS** | §5, `tools/_e2e.txt` |
| T4 | Đồng bộ / sửa lệch | `center:repair`, `center:retry`, adapter `/health`, `/stats` | 4 | **PASS** | §6 |
| T5 | Tĩnh: cú pháp, route, view, compose, extension | `php -l`, `route:list`, `view:cache`, `docker compose config -q`, `php -m`, `artisan test` | 7 | **PASS** (6 đạt, PHPUnit không tồn tại) | §7 |
| T6 | Smoke cũ (đọc + ghi) | `database/scripts/smoke.ps1`, `smoke-post.ps1` | 27 trang + 8 ca chặn + 14 thao tác ghi | **PASS** | `docs/STATIC_CHECKS.txt` §3–4 |
| T7 | Phase B: audit, broadcast, học bạ, CSV | `tools/_phaseb.ps1` | 30 phép kiểm (Admin/GV/HV) | **PASS** | §11, `tools/_phaseb.txt` |
| T8 | Phase C: CSV có lọc, header, email, prune | `tools/_phasec.ps1` | 44 phép kiểm | **PASS** | §12, `tools/_phasec.txt` |
| T9 | v1.6.0: tự đăng ký khoá, duyệt & gửi lịch | `tools/_smoke4.ps1` | 19 phép kiểm (gồm 4 ca 403) | **PASS** | §14, `tools/_smoke4.txt` |

## 2. Cách chạy lại

```powershell
docker compose up -d --build
docker compose exec app php artisan center:init
docker compose exec app php artisan center:demo

powershell -NoProfile -ExecutionPolicy Bypass -File tools/_smoke3.ps1   # đọc + phân quyền
powershell -NoProfile -ExecutionPolicy Bypass -File tools/_e2e.ps1      # ghi end-to-end (tự dọn)
powershell -NoProfile -ExecutionPolicy Bypass -File tools/_phaseb.ps1   # audit/broadcast/CSV
powershell -NoProfile -ExecutionPolicy Bypass -File tools/_phasec.ps1   # CSV lọc/email/prune (tự dọn)
docker compose exec app php artisan center:check
```

> `tools/_e2e.ps1` tự tạo học viên `ZZTEST`, ghi danh, thử thu vượt nợ rồi **dọn sạch** (Mongo + Neo4j) và khẳng định số liệu trở lại baseline. Không cần dọn tay.

## 3. T1 — `center:check` (12/12/2026)

```
MongoDB: OK
Redis: OK
Cassandra: OK
Neo4j: OK
+-----------+-------------------------+----------+
| Hệ CSDL   | Đối tượng               | Số lượng |
+-----------+-------------------------+----------+
| MongoDB   | HocVien                 | 50       |
| MongoDB   | NhanSu                  | 34       |
| MongoDB   | KyNang                  | 4        |
| MongoDB   | PhongHoc                | 20       |
| MongoDB   | LopHoc                  | 10       |
| MongoDB   | BuoiHoc                 | 60       |
| MongoDB   | DangKy                  | 115      |
| MongoDB   | ThanhToan               | 152      |
| MongoDB   | TaiKhoan                | 81       |
| MongoDB   | Diem                    | 65       |
| MongoDB   | DiemDanh                | 977      |
| MongoDB   | LichSuLich              | 2        |
| MongoDB   | ThongBao                | 14       |
| MongoDB   | GiaoDichTaiChinh        | 129      |
| MongoDB   | SyncLog                 | 0        |
| MongoDB   | AuditLog                | 0        |
| Redis     | cache hit/miss          | 18/13    |
| Redis     | session đang mở         | 155      |
| Cassandra | diem_danh_theo_lop      | 977      |
| Cassandra | diem_danh_theo_hoc_vien | 977      |
| Cassandra | ket_qua_theo_lop        | 65       |
| Cassandra | ket_qua_theo_hoc_vien   | 65       |
| Cassandra | diem_danh_theo_buoi     | 0        |
| Neo4j     | node                    | 178      |
| Neo4j     | quan hệ                 | 472      |
+-----------+-------------------------+----------+
```

> Redis là ảnh chụp tại thời điểm kiểm thử: số session/hit-miss tăng theo mỗi lần đăng nhập và mỗi lần chạy script, không phải baseline cố định.

> **Sau bản vá v1.5.0 (bỏ vai trò trợ giảng):** bảng trên là log đo **trước** bản vá, nên còn 10 quan hệ `HO_TRO` và 60 `HO_TRO_BUOI` (tổng 472). Seed hiện tại (sau lần sinh buổi 13/12) có **180 node / 408 quan hệ**, không còn hai loại quan hệ này; xem §13.

Đối chiếu chéo bằng công cụ gốc (không qua Laravel):

| Nguồn | Lệnh | Kết quả |
|---|---|---|
| Mongo | `mongosh --eval "db.getSiblingDB('QuanLyTrungTam')..."` | HocVien 50 · LopHoc 10 · **BuoiHoc 60** · DangKy 115 · TaiKhoan 81 · ThanhToan 152 · GiaoDichTaiChinh 129 · Diem 65 · DiemDanh 977 · **LichSuLich 2** · **ThongBao 14** · SyncLog 0 · **AuditLog 0** |
| Cassandra | `GET http://adapter:8001/stats` | `diem_danh_theo_lop 977 · diem_danh_theo_hoc_vien 977 · ket_qua_theo_lop 65 · ket_qua_theo_hoc_vien 65 · diem_danh_theo_buoi 0` |
| Neo4j | `cypher-shell "MATCH (n) RETURN labels(n)[0], count(*)"` | HocVien 50 · KyNang 4 · LopHoc 10 · NhanSu 34 · PhongHoc 20 · **BuoiHoc 60** |
| Neo4j | `cypher-shell "MATCH ()-[r]->() RETURN type(r), count(*)"` | DANG_KY 115 · CO_LOP 16 · PHU_TRACH 16 · HO_TRO 10 · SU_DUNG 10 · CO_KET_QUA 65 · **CUA_LOP 60 · DAY_BUOI 60 · HO_TRO_BUOI 60 · TAI 60** |
| Redis | `redis-cli DBSIZE` + `--scan --pattern 'mathcenter:*'` | 487 key (snapshot sau các lần smoke): `session:*`, `login:history:*`, `login:ok:{ngày}`, `stat:*`, cache lớp |

**Nhận xét:** 115 quan hệ `DANG_KY` = 115 phiếu ghi danh trong Mongo; 977 điểm danh và 65 dòng điểm khớp tuyệt đối giữa Mongo và Cassandra; `SyncLog` = 0 nghĩa là không còn bản ghi nào chờ đồng bộ Neo4j.

> Riêng các số của Redis (`cache hit/miss`, `session đang mở`, tổng key) là **số liệu thời điểm**: mỗi lần đăng nhập/đăng xuất lại đổi (lần chạy lại gần nhất: hit/miss 15/10, 112 phiên). Baseline cố định chỉ gồm số Mongo / Cassandra / Neo4j.

## 4. T2 — `_smoke3.ps1`: đọc + phân quyền (58 phép kiểm)

| Nhóm | Phép kiểm | Kỳ vọng | Kết quả |
|---|---|---|---|
| Đăng nhập | admin / GV01 / HV01 | 200 + cookie phiên | PASS (3/3) |
| Admin – học vụ | `/` · `/academic/schedule` · `?week=+7` · `?week=-7` · `?week=khong-phai-ngay` | 200, có `week-day`, tuần sau có `class="session"`, tuần sai không lỗi | PASS (5/5) |
| Admin – điểm | `/academic/grades` · `?class=TCB01` · `?class=TCB01&q=HV01` · `/academic/attendance` | 200 | PASS (4/4) |
| Admin – ghi danh | `/enrollment` · `?q=HV01` · `?student=HV01` · `?student=HV01&skill=KN03` (thấy TCB02) · `...&skill=KN01` (thấy TA02) | 200, đúng lớp theo khoá | PASS (5/5) |
| Admin – tài chính | `/finance` · `/finance?debt=1` · `/finance/receipt/144` | 200, có `receipt-total` | PASS (3/3) |
| Admin – danh mục | `/data/HocVien` · `/class/TCB01` · `/accounts` | 200 | PASS (3/3) |
| Admin – hệ thống | `/health` (marker `Nhật ký đăng nhập`) · `/graph` (marker `<svg>`) | 200 | PASS (2/2) |
| Bảo vệ dữ liệu | `POST /enrollment` trùng (HV01↔TCB01) · `POST /enrollment` HV không tồn tại | flash lỗi, `DangKy` **115 → 115** | PASS (2 + 1 phép đếm) |
| Biên lai âm | `/finance/receipt/KHONGCO` | 404 | PASS |
| GV01 | `/` · `/academic/schedule` · `/academic/grades` · `/academic/attendance` | 200 | PASS (4/4) |
| GV01 – chặn | `/finance` · `/finance/receipt/144` · `/schedule` · `/export/tuition` · `/data/PhongHoc` · `/data/NhanSu` · `/enrollment` | 403 | PASS (7/7) |
| GV01 – menu | `/` không còn `href="/finance"`, `href="/schedule"`, `href="/data/PhongHoc"`, `href="/data/NhanSu"` | sạch | PASS |
| HV01 | `/` · `/academic/schedule` · `/academic/grades` · `/academic/attendance` · `/finance` | 200 | PASS (5/5) |
| HV01 – chặn | `/finance/receipt/144` · `/enrollment` | 404 · 403 | PASS (2/2) |
| Khách | `/finance` | trả form đăng nhập | PASS |

Chi tiết thô (trích `tools/_smoke.txt`):

```
Admin schedule next week  /academic/schedule?week=2026-12-19  200  OK  [class="session"]
Admin receipt print       /finance/receipt/144                200  OK  [receipt-total]
Admin receipt 404         /finance/receipt/KHONGCO            404  blocked
Enroll duplicate (blocked) POST /enrollment                   200  flash: ok=False error=True
DANGKY count before=115 after=115 (must be equal)
Teacher weekly timetable /academic/schedule             200  OK  [week-day]
Teacher session board    /schedule                       403  OK  (expected 403)
Teacher finance          /finance                        403  OK  (expected 403)
Teacher receipt          /finance/receipt/144            403  OK  (expected 403)
Teacher PhongHoc         /data/PhongHoc                  403  OK  (expected 403)
Teacher NhanSu           /data/NhanSu                    403  OK  (expected 403)
Teacher enrollment       /enrollment                     403  OK  (expected 403)
Teacher tuition export   /export/tuition                 403  OK  (expected 403)
Teacher menu cleanup     /                                200  OK
Student receipt scoped    /finance/receipt/144                404  blocked
Student enrollment 403    /enrollment                         403  blocked
Anonymous finance -> login /finance                           200  OK  [name="username"]
```

## 5. T3 — `_e2e.ps1`: luồng ghi end-to-end (28 assertion)

Baseline trước test: `HocVien|DangKy|TaiKhoan|ThanhToan|GiaoDich = 50|115|81|152|129`, `AuditLog=3` (giá trị baseline của phiên chạy 13/12 sau khi dọn audit test cũ).

**Bước 1 — Lưu lại sổ điểm không làm hỏng dữ liệu (lớp TCB01):**
- `PASS roster parsed with a graded student hv=HV15 roster=16 inputs=16`
- `PASS grades POST renders roster without error flash`
- `PASS Mongo Diem mirror unchanged` — trước = sau = `{Diem15p1:7.6, Diem15p2:9, DiemCuoiKy:8.3, DiemGiuaKy:9.2, DiemTongKet:8.45, XepLoai:"Giỏi"}`

**Bước 2 — Wizard ghi danh (tạo HV mới → tự cấp tài khoản → ghi danh):**
- `PASS create student ZZTEST without error flash` · `PASS auto account for new student HocVien|TaiKhoan=1|1`
- `KN04 expected fee|sessions = 2500000|5`; lớp gợi ý = `MTBT01,MTBT02`
- `PASS enrollment POST succeeded classes tried=2`
- `DangKy doc = 130|MTBT01|Đang học|2500000` → `PASS DangKy auto fee from course price stored=2500000 expected=2500000`
- `PASS Neo4j DANG_KY edge synced lop "MTBT01"` (đồ thị có 51 node HocVien trong lúc test)

**Bước 3 — Thu vượt công nợ phải bị chặn và không ghi rác:**
- `PASS overpay rejected and shows remaining debt dangky=13 over=97000000 remaining=6.240.000`
- `PASS no ThanhToan row created before=3 after=3`
- `PASS no cashbook row created before=129 after=129`

**Bước 4 — Dọn dẹp:**
- `PASS mongo restored to baseline final=50|115|81|152|129 baseline=50|115|81|152|129`
- `PASS audit log cleaned of test rows audit=3 baseline=3`
- `PASS graph has no ZZTEST node c 0` · `neo4j DANG_KY edges after cleanup = 115`
- `=== RESULT: ALL CHECKS PASSED ===` · `fail=0`

**Bước 5 — Sổ buổi học, tải giảng dạy, bảng công, thông báo (14 assertion mới):**

| Phép kiểm | Kết quả 13/12/2026 |
|---|---|
| Buổi học đã sinh | `PASS BuoiHoc collection has sessions sessions=62` |
| Admin thấy bảng buổi + hành động quản trị | `PASS admin sees session board + admin actions len=74706` |
| Trang tải giảng dạy có heatmap + gợi ý | `PASS workload page has heatmap + teacher suggestions len=95637` |
| Bảng công render | `PASS timesheet page renders len=27485` |
| Hộp thông báo render | `PASS notifications page renders len=17338` |
| Neo4j đồng bộ đủ node buổi | `PASS Neo4j BuoiHoc nodes synced nodes=62 mongo=62` |
| `center:plan` idempotent | `PASS center:plan is idempotent Đã sinh 0 buổi ... bỏ qua 60 ngày đã có buổi` |
| GV bị chặn 5 URL tài chính/lịch/danh mục | `PASS teacher blocked from finance/session/rooms/staff/export /finance=403, /schedule=403, /data/PhongHoc=403, /data/NhanSu=403, /export/tuition=403` |
| GV vẫn xem thời khóa biểu tuần | `PASS teacher weekly timetable still works len=11513` |
| Menu giáo viên sạch liên kết đã bỏ | `PASS teacher menu hides removed sections leaks=` |
| GV bị chặn tải giảng dạy | `PASS teacher cannot open workload status=403` |
| HV bị chặn bảng công | `PASS student cannot open timesheet status=403` |
| HV chỉ thấy bảng buổi của mình, không nút sửa | `PASS student sees own read-only session board len=9792` |
| Buổi không tồn tại bị từ chối, không ghi điểm danh | `PASS unknown session rejected without writes DiemDanh=999->999` |

- `=== RESULT: ALL CHECKS PASSED ===` · `fail=0`

## 6. T4 — Đồng bộ, sửa lệch, adapter

| Phép kiểm | Lệnh | Kết quả 12/12/2026 | Đánh giá |
|---|---|---|---|
| Sửa lệch 2 chiều Cassandra | `php artisan center:repair` | `bổ sung 0 dòng điểm danh và 0 dòng điểm còn thiếu` | PASS — 2 chiều đang khớp |
| Retry outbox Neo4j | `php artisan center:retry` | `Đã đồng bộ lại 0 bản ghi lỗi sang Neo4j` | PASS — `SyncLog` rỗng |
| Adapter sống | `GET /health` (trong network) | `{"ok":true}` | PASS |
| Adapter số liệu | `GET /stats` | `999/999/65/65/0` | PASS |
| Ghi điểm danh theo buổi | `POST /attendance/bulk` với `ma_buoi=TEST-BH` → `GET /attendance/session/TEST-BH` | `{"ok":true,"saved":1}` → trả đúng dòng `{ma_buoi:TEST-BH,ma_hv:ZZTEST1,co_mat:true,...}` | PASS — batch 3 bảng |
| Dọn dữ liệu test Cass | `cqlsh DELETE` 3 bảng | `999/999/65/65/0` trở lại | PASS |

> Cơ chế retry đã được kiểm chứng đầy đủ trước đó bằng cách chèn 1 `SyncLog` "Thất bại" → `center:retry` báo đồng bộ lại 1 bản ghi và `SyncLog` về 0 (xem `docs/STATIC_CHECKS.txt` §5). Hôm nay `SyncLog` sạch nên lệnh chỉ xác nhận không có việc cần làm.

## 7. T5 — Kiểm tra tĩnh

| Kiểm tra | Lệnh | Kết quả |
|---|---|---|
| Cú pháp PHP | `php database/scripts/lint.php` | `ALL_PHP_OK (41 files)` |
| Danh sách route | `php artisan route:list --except-vendor` | **49 route ứng dụng**, không trùng, đúng middleware `Role` (gồm `GET /finance`/`/finance/receipt`/`/schedule` = `Admin,HocVien`), mỗi nhóm throttle có bucket riêng |
| Biên dịch Blade | `php artisan view:cache` → `view:clear` | Blade templates cached successfully |
| Compose hợp lệ | `docker compose config -q` | exit 0 |
| Extension PHP | `php -m` | có `mongodb`, `redis`, `mbstring`, `PDO`, `pdo_sqlite`, `sodium`, `openssl`, `json`, `curl` |
| Autoload | `vendor/autoload.php` | tồn tại |
| Test PHPUnit | `php artisan test` | **không có** (`Command "test" is not defined`, `tests/` rỗng, không có `phpunit.xml`) |

## 8. Chưa được kiểm / giới hạn

- Không có unit test tự động (PHPUnit/Pest) → chưa có lưới an toàn khi refactor `Center.php`.
- Chưa kiểm thử trình duyệt khác ngoài Chromium/Edge, chưa kiểm WCAG.
- Chưa kiểm thử tải, chưa đo p95/p99.
- Chưa kiểm thử mất kết nối từng node (chaos test); fallback Cassandra→Mongo mới kiểm bằng đọc code + trang cảnh báo.
- Chưa kiểm xuất PDF/Excel gốc (đã có CSV UTF-8), backup/restore và gửi email qua SMTP thật (Phase C kiểm bằng log mailer).

## 9. Kết luận

- **0 lỗi chặn**, không có HTTP 5xx trong toàn bộ 45 phép kiểm đọc/phân quyền, 26 assertion e2e, 30 phép kiểm Phase B, 44 phép kiểm Phase C và 14 thao tác ghi smoke cũ.
- Phase B: audit chỉ lưu trường thay đổi, broadcast xem trước số người nhận rồi gửi đúng phạm vi, học bạ khoá HV về chính mình, 8 loại CSV qua `scope()` và audit chặn 403 với GV/HV.
- Phase C: CSV giữ đúng bộ lọc, có BOM + chặn công thức; header bảo mật phủ cả redirect/403; email gửi qua log mailer không làm hỏng in-app; `center:prune` tôn trọng ngưỡng an toàn/dry-run và scheduler chạy trong container riêng; bucket throttle tách riêng nên không còn 429 chéo route.
- Phân quyền đúng [`ROLE_MATRIX.md`](ROLE_MATRIX.md): GV/HV bị 403 ở route quản trị, biên lai ngoài phạm vi trả 404 (không lộ dữ liệu); GV/HV chỉ thấy buổi học thuộc phạm vi mình.
- Các bất biến nghiệp vụ giữ vững: thu vượt nợ không sinh bản ghi, ghi danh trùng không tăng số phiếu, lưu lại sổ điểm không đổi dữ liệu, buổi không tồn tại không ghi điểm danh.
- Sổ buổi học v1.2.0: 60 buổi sinh idempotent, 60 node Neo4j, 1 thao tác đổi lịch sinh đúng 1 audit + 14 thông báo; `center:plan` chạy lại không tạo thêm.
- 4 hệ CSDL đồng bộ số liệu; dữ liệu kiểm thử được dọn sạch (Mongo + Neo4j + Cassandra trở về baseline).

## 10. Bản vá P0 — kiểm chứng bổ sung (12/12/2026)

| Phép kiểm | Kỳ vọng | Kết quả |
|---|---|---|
| HV01 `GET /graph?q=TA02` | 403 (trước bản vá: 200, lộ 17 node) | PASS |
| HV01 `GET /graph?q=HV01` | 200 + `<svg>` | PASS |
| Admin `GET /data/BuoiHoc` | 200, có `alert ok`, không có form `form-grid` | PASS |
| Admin `POST /data/BuoiHoc` | 403, không tạo bản ghi | PASS |
| TG01 `GET /` | 200, `role-teacher`, monogram `TG`, nhãn “Lớp tôi tham gia” | PASS |
| TG01 `GET /timesheet` | 200, có thống kê “Buổi hỗ trợ” và dòng vai trò `Trợ giảng` | PASS |
| TG01 `GET /academic/attendance` | 200, mặc định ngày hôm nay, thấy lớp được phân công | PASS |
| GV01 `POST /academic/attendance` với `date` khác `BuoiHoc.Ngay` | Báo “không khớp”, không ghi `DiemDanh` | PASS |
| `_smoke3.ps1` | 45/45 phép kiểm, không 5xx | PASS |
| `_e2e.ps1` | `fail=0`, baseline Mongo khôi phục `50|115|81|152|129` | PASS |

## 11. Phase B — audit, broadcast, học bạ, CSV (`_phaseb.ps1`, 30/30)

| Nhóm | Phép kiểm | Kết quả |
|---|---|---|
| Học bạ | Admin `/academic/history` 200 + có chọn học viên; Admin lọc `?student=HV01` thấy HV01 | PASS (2/2) |
| Học bạ | GV01 200, danh sách chỉ học viên lớp mình; HV01 200, `?student=HV99` bị bỏ qua, vẫn chỉ HV01 | PASS (3/3) |
| Broadcast | Admin `/notifications/send` 200 có `name="audience"`; gửi `audience=user&audience_value=HV01` redirect 200, không lỗi | PASS (2/2) |
| Broadcast | HV01 thấy tiêu đề trong `/notifications` và **sidebar** (`side-inbox`); `ThongBao=1`, `AuditLog=1` | PASS (4/4) |
| Audit | Admin `/audit` 200 có bộ lọc `name="collection"`; `/audit?collection=ThongBao` thấy bản ghi; CSV audit có dòng thay đổi | PASS (3/3) |
| Chặn quyền | GV/HV mở `/notifications/send` hoặc `/audit` → 403; export audit → 403 | PASS (5/5) |
| CSV | 8 loại `students/classes/enrollments/tuition/attendance/grades/schedule/audit` trả 200 + CSV ≥20 ký tự (Admin) | PASS (8/8) |
| CSV | GV export grades 200; HV export students 200 (dữ liệu scoped) | PASS (2/2) |
| Dọn dẹp | Xoá thông báo + audit test theo tiêu đề `ZZ PhaseB Test`, khẳng định `ThongBao=0`, `AuditLog=0` | PASS (1/1) |

- `=== RESULT: ALL PASS ===` · `PASS=30`, `FAIL=0`.
- `php -l` sạch `Center.php`, `AuditController`, `ExportController`, `NotificationController`, `AcademicController`, `AppServiceProvider`, `routes/web.php`, `routes/console.php`; `view:cache` biên dịch 3 view mới; `route:list` **45 route** (42 ứng dụng + 3 vendor); `center:check` 25 dòng số liệu có `AuditLog=0`.
- CSV audit có thêm cột **Thay đổi** (`field: trước -> sau`) để đối chiếu khi mở bằng Excel.

## 12. Phase C — CSV có lọc, header, email, lưu trữ (`_phasec.ps1`, 44/44)

| Nhóm | Phép kiểm | Kết quả |
|---|---|---|
| Header bảo mật | `/login` 200; `nosniff`; `X-Frame-Options: DENY`; `Referrer-Policy`; CSP `default-src 'self'`; `Permissions-Policy` | PASS (6/6) |
| Trang mới | `/audit` có lọc `collection`; `/notifications/send?audience=user&audience_value=HV01` có `send_email` + giá trị HV01 | PASS (2/2) |
| CSV nền tảng | `text/csv; charset=UTF-8`; `Cache-Control: no-store`; BOM UTF-8; 50 dòng học viên; ô `=1+1` bị thêm `'` | PASS (5/5) |
| Lọc CSV | học viên theo lớp (`16`), trạng thái (`50`), từ khoá (1); ghi danh HV01 (2); học phí HV02 (3); công nợ còn lại (1/3) | PASS (6/6) |
| Phạm vi quyền | GV01 lớp (3/3); GV/HV audit 403; GV/HV **audit CSV** 403; HV chỉ 1 học viên; HV học phí 2/2 | PASS (7/7) |
| Email | gửi kèm email → `/notifications` + `email 1/1`; 1 `ThongBao`; audit `in-app+email\|1\|0\|1`; log mailer có thư; HV thấy tiêu đề + sidebar `side-inbox` | PASS (6/6) |
| Lọc audit CSV | `q=ThongBao` 1 dòng; `from=2099-01-01` 0 dòng; `collection=ThongBao` chỉ đúng collection | PASS (3/3) |
| Lưu trữ/scheduler | `center:prune --audit-days=5` exit 1 + nhắc 30; dry-run exit 0; fixture cũ vào; prune xoá thông báo cũ; `center:index` idempotent; `schedule:list` có prune + index; container `scheduler` chạy; `config:show retention` có 365/90 | PASS (8/8) |
| Dọn dẹp | Xoá fixture + audit prune; `ThongBao\|AuditLog\|HocVien` trở về `14\|0\|50` | PASS (1/1) |

- `=== RESULT: ALL PASS ===`, `fail=0`.
- `php database/scripts/lint.php` → `ALL_PHP_OK (40 files)`; `route:list --except-vendor` **42 route**; `view:cache` + `view:clear` thành công; `docker compose ps` đủ **7 container**.
- Ghi chú: email kiểm bằng `MAIL_MAILER=log` (không cần SMTP thật); test reset riêng bucket throttle `mathcenter:*` trước khi chạy nên không còn 429 chéo route.

## 13. Bản vá v1.5.0 — bỏ vai trò trợ giảng (kiểm chứng đầy đủ, 12/12/2026)

Bản vá thay đổi mã nguồn, view, seed và tài liệu. Lần rà soát đầu tiên chỉ chạy kiểm tra tĩnh vì Docker Desktop đang tắt; sau khi bật Docker đã chạy lại toàn bộ pipeline trên stack local (7 container) và ghi kết quả ở §13.2.

### 13.1 Kiểm chứng tĩnh

| Phép kiểm | Lệnh | Kết quả |
|---|---|---|
| Cú pháp PHP | `php database/scripts/lint.php` (41 file) + `php -l` cho `Center.php`, `Demo.php`, `Mongo.php`, `DashboardController`, `ScheduleController`, `TimesheetController`, `AcademicController` | `ALL_PHP_OK (41 files)`; 7/7 file trọng tâm `No syntax errors detected` |
| Biên dịch Blade | `php artisan view:cache` + `php artisan view:clear` | `Blade templates cached successfully` / `Compiled views cleared successfully` — toàn bộ view, gồm các view đã sửa |
| Cú pháp seed Mongo | `node --check database/scripts/mongo-init.js` | OK (exit 0) |
| Cú pháp seed Mongo (bản mongosh) | `node --check` sau khi bỏ dòng `use QuanLyTrungTam` | OK |
| Seed SQL | quét `script(1).sql` (UTF-16LE) theo `MaTroGiang\|FK_Lop_TG\|TG\d{2}` | 0 lần khớp |
| Seed đồ thị | quét `DBNeo4j(1).cypher` theo `HO_TRO\|Trợ giảng\|TG\d{2}` | 0 lần khớp; 180 node / 408 quan hệ sau lần sinh buổi 13/12 |
| Mã nguồn + công cụ | quét `app/`, `resources/views/`, `database/`, `tools/*.ps1` | không còn `MaTroGiang`, `isAssistant`, `\bTG\d{2}\b`; chỉ còn guard dọn dữ liệu cũ trong `Demo.php` (`MaTroGiang`, `LoaiNS = 'Trợ giảng'`, `HO_TRO`) và guard xoá index `class_assistant` ở `routes/console.php` |
| Tài liệu | quét `docs/*.md` | chỉ còn mục lịch sử CHANGELOG và các dòng `TG01` đã ghi chú ở đầu báo cáo |

### 13.2 Kiểm chứng runtime trên Docker (12/12/2026)

| Phép kiểm | Lệnh | Kết quả |
|---|---|---|
| Dựng stack | `docker compose up -d` | 7/7 container `Up`: `app` (127.0.0.1:8000), `scheduler`, `mongo`, `redis`, `cassandra`, `neo4j`, `adapter` |
| Chuẩn hoá dữ liệu cũ | `docker compose exec app php artisan center:init` | 15 hồ sơ `LoaiNS = 'Trợ giảng'` → `Giáo viên`; đổi mã `TG01…TG15` → `GV16…GV30` (kèm `NhanSu`, `TaiKhoan`, `BuoiHoc`, `ThongBao`, node `:NhanSu`); `$unset MaTroGiang`; `center:index` xoá index lỗi thời `LopHoc.class_assistant` |
| Seed demo | `docker compose exec app php artisan center:demo` | idempotent: 0 học viên/lớp/ghi danh/tài khoản mới, 0 lần đổi mã (đã migrate ở bước trước) |
| Dữ liệu sau chuẩn hoá | `mongosh` đếm theo `LoaiNS`/`Quyen` | `NhanSu` 34 = 30 `Giáo viên` + 4 `Nhân viên`, 0 mã `TG`; `TaiKhoan` 81 = 1 Admin + 30 GiaoVien + 50 HocVien, 0 tên đăng nhập `TG`; `LopHoc`/`BuoiHoc` 0 trường `MaTroGiang`; index `LopHoc` chỉ còn `_id_`, `MaLop_1`, `class_teacher`, `class_skill`, `class_status` |
| Đồ thị | `cypher-shell` | 180 node / 408 quan hệ; 0 node `:NhanSu` mã `TG`; 0 quan hệ `HO_TRO`/`HO_TRO_BUOI` |
| Smoke HTTP | `tools/_smoke3.ps1` | 58/58 dòng, **0 MISSING/FAIL/LEAK**; 7 ca giáo viên 403 (finance, receipt, schedule, tuition export, PhongHoc, NhanSu, enrollment) chặn đúng; `GV16` (thay `TG01`) vào dashboard/timesheet/attendance OK |
| E2E | `tools/_e2e.ps1` | `=== RESULT: ALL CHECKS PASSED ===`, `fail=0`; Mongo hoàn nguyên baseline `50\|115\|81\|152\|129`, Neo4j không còn node `ZZTEST` |
| Phase B | `tools/_phaseb.ps1` | `=== RESULT: ALL PASS` (lịch sử buổi, xuất CSV theo vai trò, thông báo, audit) |
| Phase C | `tools/_phasec.ps1` | `=== RESULT: ALL PASS`, `fail=0` (header bảo mật, CSV/BOM/chống Excel injection, email qua log mailer, retention) |
| Tổng kiểm | `docker compose exec app php artisan center:check` | MongoDB/Redis/Cassandra/Neo4j đều OK; `HocVien` 50, `NhanSu` 34, `TaiKhoan` 81, `BuoiHoc` 62, `DangKy` 115, `DiemDanh` 999; Neo4j 180 node / 408 quan hệ |

**Lệnh chạy lại toàn bộ (đã dùng cho bảng trên):**

```powershell
docker compose up -d
docker compose exec app php artisan center:init
docker compose exec app php artisan center:demo   # tự đổi mã TG→GV, $unset MaTroGiang, xoá HO_TRO/HO_TRO_BUOI
powershell -NoProfile -ExecutionPolicy Bypass -File tools/_smoke3.ps1   # GV16 thay TG01
powershell -NoProfile -ExecutionPolicy Bypass -File tools/_e2e.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File tools/_phaseb.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File tools/_phasec.ps1
docker compose exec app php artisan center:check                        # kỳ vọng Neo4j 180 node / 408 quan hệ (62 buổi)
```

Tài khoản demo sau khi seed: `admin` / `123` (quản trị), `GV01`…`GV30` / `123` (giáo viên, `GV16` là mã cũ `TG01`), `HV01`…`HV50` / `123` (học viên).

## 14. v1.6.0 — tự đăng ký khoá học & duyệt xếp lớp (`_smoke4.ps1`, 19/19)

Fixture do script tạo và tự dọn: khoá `KN99` (4 buổi × 100.000đ) + lớp `LH99` (CN 20:00–21:00, 10 chỗ) + 2 đơn `DKKHT99` (HV49), `DKKHT98` (HV48). Sau khi chạy: `DangKy=115`, `DKKH=6`, `KN99=0`, `LH99=0`, Neo4j trở lại **180 node / 408 quan hệ** (fixture không làm tăng đồ thị).

| Nhóm | Phép kiểm | Kết quả |
|---|---|---|
| Danh mục | Admin `/courses?q=KN99` 200 + thấy “Khoá kiểm thử v1.6”; hàng đợi `/enrollment/requests` 200 + thấy `DKKHT99` và nút **Ghi danh cả nhóm** | PASS (2/2) |
| Xếp lớp | POST `assign` (`ids[]=DKKHT99`, `MaLop=LH99`) → flash `Đã xếp 1/1`; Mongo đơn `Đã xếp lớp` + `MaLop=LH99`; `DangKy` mới có `HocPhiLop=400000` (=100.000×4) | PASS (3/3) |
| Gửi lịch | POST `notify` lớp LH99 → `Đã gửi lịch học lớp LH99 cho 1 học viên`; HV49 `/notifications` có “khai giảng” + link `/class/LH99`; `/courses` của HV49 có `Đã xếp lớp` + link lớp | PASS (3/3) |
| Từ chối | POST `reject` `DKKHT98` lý do “Thiếu hồ sơ” → đơn `Từ chối` + `PhanHoi`; HV48 `/notifications` có “chưa được duyệt” | PASS (3/3) |
| Giao diện | `/health` có dòng **Đơn đăng ký khoá**; dashboard Admin có thẻ **Đơn chờ xếp lớp**; `/data/LopHoc?khoa=KN99` mở form và điền sẵn khoá | PASS (3/3) |
| Phân quyền âm | HV49 `/enrollment/requests` 403; HV49 POST `assign` 403; GV01 POST `/courses/register` 403; GV01 `/enrollment/requests` 403 | PASS (4/4) |
| Dọn dẹp | Xoá `DangKy/LH99`, đơn test, lớp/khoá fixture, thông báo test, audit test; `KN99=0`, `LH99=0`, `testReg=0` | PASS (1/1) |

- `=== RESULT: ALL PASS ===`; `fail=0`.
- Hồi quy: `_smoke3.ps1` 58/58 (0 MISSING/FAIL/LEAK), `_e2e.ps1` 28/28 (`ALL CHECKS PASSED`, baseline `50|115|81|152|129`), lint **41 file OK**, `view:cache` OK, `route:list` **49 route**, `center:check` 4/4, 7 container running sau khi build lại `app` + `scheduler`.

## 15. v1.6.1 — thu gọn không gian giáo viên (13/12/2026)

| Phép kiểm | Lệnh / URL | Kết quả |
|---|---|---|
| Cú pháp PHP | `php -l` cho `Center.php`, `ScheduleController.php`, `FinanceController.php`, `ExportController.php`, `routes/web.php` | No syntax errors |
| Blade | `php artisan view:cache` | cached successfully |
| Route | `php artisan route:list --except-vendor` | **49 route**; `GET /finance`, `/finance/receipt/{id}`, `/schedule` có `Role:Admin,HocVien`; `GET /export/tuition` chặn GV trong controller |
| Menu giáo viên | `Center::NAV['GiaoVien']` | **4 nhóm / 12 mục**; không còn nhóm Học phí, Buổi học của tôi, Phòng học, Nhân sự |
| GV — chặn | `/finance` · `/finance/receipt/144` · `/schedule` · `/export/tuition` · `/data/PhongHoc` · `/data/NhanSu` | tất cả **403** |
| GV — giữ lại | `/` · `/academic/schedule` · `/academic/grades` · `/academic/attendance` · `/timesheet` | **200** |
| GV — menu sạch | `/` | không có `href="/finance"`, `href="/schedule"`, `href="/data/PhongHoc"`, `href="/data/NhanSu"` |
| HV — không đổi | `/finance` · `/schedule` · `/academic/schedule` | 200 (đúng phạm vi) |
| Smoke đọc/phân quyền | `tools/_smoke3.ps1` | **58/58 dòng**, 0 MISSING/FAIL/LEAK |
| E2E | `tools/_e2e.ps1` | **28/28 PASS**, `fail=0`, baseline `50\|115\|81\|152\|129` |
| v1.6.0 hồi quy | `tools/_smoke4.ps1` | **19/19 PASS**, `DangKy=115`, `DKKH=6`, `KN99=0`, `LH99=0` |
| Phase B | `tools/_phaseb.ps1` | **ALL PASS** (audit, broadcast, học bạ, CSV theo vai trò) |
| Phase C | `tools/_phasec.ps1` | **ALL PASS** (CSV/BOM/header/email/prune; baseline `ThongBao|AuditLog|HocVien=96|3|50`) |
| 4 CSDL | `php artisan center:check` | MongoDB/Redis/Cassandra/Neo4j OK; `BuoiHoc=62`, Neo4j **180 node / 408 quan hệ** |
| Smoke cũ | `database/scripts/smoke.ps1` | trang GV đổi sang `/academic/schedule`; thêm 4 ca `/finance`, `/schedule`, `/data/PhongHoc`, `/data/NhanSu` kỳ vọng 403 |

## 16. v1.6.6 — Yêu cầu đổi ca / nhờ thay giáo viên (13/12/2026)

| Phép kiểm | Lệnh / URL | Kết quả |
|---|---|---|
| Route mới | `php artisan route:list --path=schedule/requests` | **6 route** (GET index, POST store/respond/approve/reject/cancel) |
| Cú pháp PHP | `php -l` `Center.php`, `ScheduleRequestController.php`, `ScheduleController.php`, `SystemController.php`, `Mongo.php`, `Demo.php`, `routes/web.php` | No syntax errors |
| Blade | `php artisan view:cache` | cached successfully |
| Luồng thay GV | GV11 nhờ GV12 dạy thay → GV12 nhận → Admin duyệt | `YeuCauDoiLich` → `Đã duyệt`; `BuoiHoc` chuyển `GV12`/`Dạy thay`; HV03 nhận thông báo; audit/yêu cầu fixture tự dọn |
| Nhánh từ chối | GV12 từ chối lời nhờ | Yêu cầu `Từ chối`, Admin nhận thông báo `GV từ chối dạy thay lớp TA02`, `BuoiHoc` không đổi |
| Luồng đổi ca | GV11 gửi đổi ca → Admin duyệt | `BuoiHoc` đổi đúng ngày/giờ yêu cầu; học viên nhận thông báo lịch mới |
| Phân quyền âm | Học viên mở `/schedule/requests` | **403** |
| Hồi quy | `_smoke3.ps1` 0 FAIL/LEAK/MISSING; `_smoke4.ps1` `fail=0`; `_smoke5.ps1` **40/40**; `_e2e.ps1` **52/52 PASS** | PASS |
| Dữ liệu | `php artisan center:check` | 4 hệ OK; fixture `YeuCauDoiLich=0`, `BuoiHoc=62`, Neo4j 180 node |

## 17. v1.6.7 — bảo lưu quá 1 năm tự chuyển Đã nghỉ & thống kê theo năm (13/12/2026)

| Phép kiểm | Lệnh / URL | Kết quả |
|---|---|---|
| Cú pháp PHP | `php -l` `Center.php`, `DashboardController.php`, `Mongo.php`, `routes/console.php` | No syntax errors |
| Blade | `php artisan view:cache` | cached successfully |
| Ghi mốc bảo lưu | `POST /data/HocVien/status` với `status=Bảo lưu` | `HocVien.TrangThai=Bảo lưu`, `NgayBaoLuu` được ghi tự động |
| Chưa quá hạn | `php artisan center:expire-leaves --dry-run` | `sẽ chuyển 0`; hồ sơ mới vẫn `Bảo lưu` |
| Quá 1 năm | Backdate `NgayBaoLuu` 2 năm → `php artisan center:expire-leaves` | `Đã chuyển 1 học viên…`; hồ sơ `Đã nghỉ`, có `NgayKetThucBaoLuu` |
| Thống kê | Dashboard Admin `/` | Có thẻ **Đang bảo lưu**, bảng **Học viên bảo lưu theo năm**, hiển thị đúng năm fixture |
| CSV | `GET /export/students` | Có thêm cột **Ngày bảo lưu**, **Ngày kết thúc bảo lưu** |
| Index & scheduler | `center:index`, `schedule:list` | `HocVien.hv_leave_date`; `center:expire-leaves` chạy 01:15 |
| E2E | `tools/_e2e.ps1` | **59/59 PASS**, `fail=0`; fixture `ZZLEAVE` tự dọn |
| Dữ liệu | `php artisan center:check` | 4 hệ OK; `HocVien=50` (1 `Bảo lưu`), `BuoiHoc=62`, `YeuCauDoiLich=0` |


