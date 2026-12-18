# Kịch bản demo (10–15 phút)

Mục tiêu: cho người xem thấy **nghiệp vụ chạy thật** và **4 hệ NoSQL cùng tham gia**, không chỉ giao diện.

## 0. Chuẩn bị (làm trước 5 phút)

```powershell
cd d:\NoSQL\MathCenter
docker compose up -d --build
docker compose ps                       # phải thấy 7 container Up (app, scheduler, mongo, redis, cassandra, adapter, neo4j)
docker compose exec app php artisan center:check   # 4 hệ OK
docker compose exec app php artisan center:retry   # SyncLog sạch
docker compose exec app php artisan center:plan --weeks=4   # sổ buổi học 4 tuần (idempotent)
docker compose exec app php artisan center:expire-leaves --dry-run   # kiểm tra hồ sơ bảo lưu quá 1 năm
```

- Mở sẵn 4 tab: `http://localhost:8000`, `http://localhost:7474` (Neo4j Browser, `neo4j`/`mathcenter-demo`), PowerShell (commands), và một tab Mongo/Redis CLI.
- Tài khoản dùng trong demo: `admin` / `GV01` / `HV01`, mật khẩu **`123`**.
- Số liệu để đối chiếu: 50 học viên · 10 lớp · **62 buổi học** · 115 ghi danh · **6 đơn đăng ký khoá** · 152 phiếu thu · 999 điểm danh · 65 dòng điểm · Neo4j **180 node / 408 quan hệ**; Cassandra 999/999/65/65 và bảng theo buổi 0 dòng khi chưa điểm danh buổi mới.
- Phase C (nếu cần demo): mở `/audit` lọc theo collection/ngày rồi bấm **Xuất CSV** (file giữ đúng bộ lọc); gửi thông báo có tick email → xem `storage/logs/laravel.log`; chạy `php artisan center:prune --dry-run` để thấy ngưỡng lưu trữ.

## 1. Bảng thời lượng

| Thời gian | Nội dung | Vai trò |
|---|---|---|
| 0:00–1:30 | Giới thiệu kiến trúc 4 CSDL, mở `/health` | Admin |
| 1:30–4:30 | Dashboard + Thời khoá biểu tuần + **sổ buổi học (huỷ/dạy bù/dạy thay)** | Admin |
| 4:30–6:30 | Ghi danh wizard → tự tính học phí | Admin |
| 6:30–8:30 | **Học viên tự đăng ký khoá → Admin duyệt, xếp lớp, gửi lịch** | HV01 → Admin |
| 8:30–10:30 | Thu học phí, chặn vượt nợ, in biên lai | Admin |
| 10:30–12:00 | Điểm danh + sổ điểm | GV01 |
| 12:00–13:00 | Học viên chỉ xem dữ liệu của mình | HV01 |
| 13:00–15:00 | Chứng minh 4 CSDL bằng terminal + Neo4j Browser | CLI |

## 2. Kịch bản chi tiết

### Bước 1 — Kiến trúc & tình trạng dữ liệu (Admin)

1. Đăng nhập `admin` / `123` → màn hình **Bảng điều khiển**: KPI học viên, doanh thu 6 tháng, công nợ, chuyên cần 7 ngày, thẻ **Đang bảo lưu** và bảng **Học viên bảo lưu theo năm**.
2. Menu trái → **Quản trị hệ thống › Tình trạng dữ liệu** (`/health`).
3. Nói: *"Trang này tổng hợp trạng thái 4 kho dữ liệu: Dữ liệu hồ sơ (số bản ghi theo bảng), Bộ đệm phiên (hit/miss + session), Sổ học vụ (qua dịch vụ nội bộ), Mạng lưới quan hệ (node/quan hệ). Khối Hàng đợi đồng bộ dữ liệu là outbox lỗi — hiện 0."*
4. Nói thêm về bảo lưu: *"Hồ sơ chuyển sang Bảo lưu được ghi mốc `NgayBaoLuu`; quá 1 năm command `center:expire-leaves` tự chuyển `Đã nghỉ` và bảng theo năm vẫn giữ lịch sử để thống kê."*

Kỳ vọng: 4 khối đều xanh; Dữ liệu hồ sơ 15+ bảng (có `BuoiHoc`, `ThongBao`); Sổ học vụ 999/999/65/65/0; Mạng lưới quan hệ 180 node · 408 quan hệ (có 62 node `BuoiHoc`).

### Bước 2 — Thời khoá biểu tuần & sổ buổi học (Admin)

1. Menu **Học vụ › Thời khóa biểu** (`/academic/schedule`).
2. Chỉ vào lưới 7 cột T2→CN: mỗi buổi có giờ, lớp, phòng, giáo viên, khoá học; hôm nay được viền xanh. Đây là **kế hoạch lặp tuần** sinh từ `ThuTrongTuan` + `GioBatDau/GioKetThuc`.
3. Bấm **Tuần sau** rồi **Tuần trước**; thử sửa URL `?week=khong-phai-ngay` → trang vẫn về tuần hiện tại (không 500).
4. Menu **Học vụ › Buổi học & đổi lịch** (`/schedule`). Nếu chưa có buổi, bấm **Sinh buổi** (4 tuần) — nói: *"Mỗi buổi là một document `BuoiHoc` thật, khoá `B{MaLop}-{Ymd}`; chạy lại thì bỏ qua ngày đã có, nên idempotent."*
5. Mở một buổi đang **Dự kiến** → **Đổi lịch / huỷ / bù / thay GV**:
   - Đổi giờ/phòng (ví dụ +30 phút) rồi lưu → xem **Nhật ký điều phối lịch** phía dưới (trước → sau, lý do, người thực hiện).
   - Bấm chuông **Thông báo** trên header: GV và học viên của lớp đều nhận thông báo.
   - Thử **Tạo buổi bù** trùng ngày buổi gốc → bị chặn (mỗi lớp tối đa 1 buổi/ngày).
6. Nói: *"Huỷ không xoá dữ liệu; buổi bù liên kết `MaBuoiGoc`; dạy thay giữ `MaGiaoVienGoc` để đối soát bảng công. Mọi thao tác ghi audit `LichSuLich` và đẩy node `BuoiHoc` sang Neo4j."*

Kỳ vọng: 62 buổi trong 4 tuần, đổi tuần đúng, buổi sắp theo giờ; tiêu đề đổi theo vai trò khi đăng nhập HV (`Buổi học của tôi`). Giáo viên **không** mở `/schedule` (403) mà dùng **Thời khóa biểu tuần** `/academic/schedule`; chỉ Admin thấy nút sinh/đổi/huỷ.

### Bước 2a — GV đăng ký đổi ca / nhờ thay giáo viên

1. Đăng nhập `GV11` / `123` → **Giảng dạy › Yêu cầu đổi ca** (`/schedule/requests`).
2. Chọn một buổi `Dự kiến`, chọn **Thay giáo viên**, chọn `GV12`, nhập lý do → **Gửi yêu cầu**. Hệ thống báo “chờ quản trị viên xử lý” và gửi thông báo cho `GV12` + admin.
3. Đăng nhập `GV12` → mở **Yêu cầu đổi ca** → bấm **Từ chối** (kèm lý do) → quay lại admin: hộp thư có thông báo **GV từ chối dạy thay**, yêu cầu chuyển `Từ chối`, `BuoiHoc` **không đổi**.
4. Lặp lại với một buổi khác, `GV12` bấm **Nhận dạy thay** → trạng thái `Chờ duyệt`; admin mở hàng đợi → **Duyệt & báo học viên** → `BuoiHoc` chuyển sang `GV12`/`Dạy thay`, học viên lớp nhận thông báo lịch mới.
5. Thử **Đổi ca**: nhập ngày/giờ/phòng mới → admin duyệt → buổi đổi đúng khung giờ. Nói: *"Yêu cầu là document `YeuCauDoiLich` riêng; chỉ admin duyệt mới sửa sổ buổi học, nên vẫn giữ nguyên tắc audit và thông báo."*

### Bước 2b — Tải giảng dạy & bảng công (Admin)

1. Menu **Học vụ › Tải giảng dạy** (`/workload`): chỉ heatmap T2→CN, thẻ cảnh báo (nếu có), bảng giờ/lớp/học viên từng GV.
2. Cuối trang chọn khoá `KN01`, ngày/giờ bất kỳ → **Gợi ý**: 3 GV kèm điểm, trạng thái rảnh/bận, số lớp cùng khoá (Neo4j) và tải tuần. Chọn lớp `TA02` → **Tìm khung giờ trống** (14 ngày, kiểm cả lịch học viên).
3. Menu **Học vụ › Bảng công giáo viên** (`/timesheet`): chọn `GV11`, tháng hiện tại → buổi dự kiến/đã dạy/đã huỷ/dạy thay/bị thay, giờ và thu nhập.
4. Nói: *"Gợi ý không dùng bảng mới: kinh nghiệm lấy từ đồ thị `NhanSu→LopHoc→KyNang`, tải lấy từ Mongo, lịch bận lấy từ buổi học + lịch cố định. Bảng công chỉ trả tiền cho buổi Đã dạy do đúng người đứng lớp."*

### Bước 3 — Ghi danh theo Use Case (Admin)

1. Menu **Đào tạo › Ghi danh › Tạo phiếu ghi danh** (`/enrollment`).
2. Ô tìm: gõ `HV01` → chọn học viên.
3. Chọn khoá **KN03** → danh sách lớp hiện kèm sĩ số/sức chứa/học phí dự kiến: `TCB01` bị chặn vì **đã ghi danh**, `TCB02` còn chỗ (đang tuyển sinh).
4. Chỉ ra nhãn lý do của lớp bị chặn, rồi bấm ghi danh `TCB02`.
5. Nói: *"Học phí = Đơn giá × Số buổi, server tự tính và chặn trùng phiếu — không tin dữ liệu client."*

Kỳ vọng: flash xanh "Ghi danh thành công", phiếu mới xuất hiện trong `/data/DangKy`, học phí đúng (ví dụ KN04: 2.500.000đ cho 5 buổi).

### Bước 3b — Học viên tự đăng ký khoá → Admin xếp lớp & gửi lịch (HV01 → Admin)

1. Tab ẩn danh đăng nhập `HV01` → menu **Của tôi › Khóa học & đăng ký** (`/courses`).
2. Chỉ vào thẻ khoá: học phí trọn khoá, số lớp đang mở/chỗ trống, khai giảng gần nhất. Nhập nguyện vọng *“Ca tối T2–T4”* → **Đăng ký khoá này**.
   Kỳ vọng: flash xanh; bảng **Đơn đăng ký của tôi** có đơn `Chờ xếp lớp`; bấm lại cùng khoá bị chặn “Bạn đã có đơn…”.
3. Quay lại tab Admin: chuông thông báo có **Học viên đăng ký khoá học**; sidebar **Đào tạo › Đơn đăng ký khoá** hiện badge số đơn.
4. Mở `/enrollment/requests`: thẻ khoá hiện `n đơn chờ` cạnh từng lớp. Chọn lớp còn chỗ — hoặc **Tạo lớp cho khoá** (form `/data/LopHoc?khoa=…` đã điền sẵn khoá) — rồi **Ghi danh cả nhóm**.
   Kỳ vọng: `Đã xếp x/y đơn`, đơn chuyển `Đã xếp lớp`, phiếu `DangKy` + học phí tự tính; đơn lỗi giữ nguyên kèm lý do cụ thể.
5. Bấm **Gửi thông báo lịch khai giảng** (tuỳ chọn email). HV01 nhận thông báo “khai giảng”, mở **Lớp của tôi** thấy lịch/phòng/GV, `/finance` thấy phiếu học phí mới.
6. Nói: *“Đơn chờ nằm ở collection riêng nên chưa chiếm chỗ hay tạo công nợ; khi duyệt mới gọi lại đúng nghiệp vụ ghi danh nên mọi ràng buộc sĩ số/trùng lịch/học phí vẫn giữ.”*
- Nếu muốn diễn lại nhanh: `docker compose exec app php artisan center:demo` tạo sẵn **6 đơn mẫu** ở `Chờ xếp lớp` (KN01/KN02/KN03/KN04) + 1 thông báo mẫu cho Admin.
- Ca âm tính để chứng minh phân quyền: HV mở `/enrollment/requests` → 403; GV bấm đăng ký khoá → 403; Admin từ chối một đơn kèm lý do → HV nhận thông báo “chưa được duyệt”.

### Bước 4 — Học phí, chặn vượt nợ, biên lai (Admin)

1. Menu **Tài chính › Học phí & công nợ** (`/finance`) → chỉ vào tổng công nợ và nút lọc "Chỉ phiếu còn nợ" (`?debt=1`).
2. Mở form thu tiền của một phiếu còn nợ, nhập **số lớn hơn nợ** (ví dụ 97.000.000) → gửi.
3. Kỳ vọng: flash đỏ nêu **số còn nợ thực tế**, không sinh phiếu thu, không sinh bút toán sổ quỹ.
4. Nhập số hợp lệ → thành công; bấm **In biên lai** (`/finance/receipt/{id}`) → Ctrl+P xem bản in (CSS `@media print` ẩn menu/nút).
5. Nói: *"Mỗi phiếu thu sinh một `GiaoDichTaiChinh`; công nợ = học phí − tổng đã đóng, tính lại từ dữ liệu chứ không lưu cứng."*

### Bước 5 — Giáo viên: điểm danh & sổ điểm (GV01)

1. Đăng xuất, đăng nhập `GV01` / `123` → dashboard **Lịch dạy hôm nay**, lớp phụ trách, học viên cần quan tâm.
2. **Giảng dạy › Điểm danh buổi học**: chọn lớp `TCB01`, chọn buổi, tích có mặt → Lưu.
3. **Giảng dạy › Sổ điểm lớp tôi**: nhập 4 đầu điểm cho một học viên → Lưu; chỉ ra cột **Tổng kết** và **Xếp loại** do server tính.
4. **Giảng dạy › Thời khóa biểu tuần** (`/academic/schedule`) vẫn xem được lịch lớp mình; mục **Yêu cầu đổi ca** cho phép gửi/nhận lời nhờ dạy thay; menu còn **4 nhóm / 13 mục**.
5. Thử mở `/accounts`, `/enrollment`, `/finance`, `/finance/receipt/144`, `/schedule`, `/export/tuition`, `/data/PhongHoc` hoặc `/data/NhanSu` → **403** (menu cũng không có các mục này).
6. Nói: *"Ghi điểm đi Cassandra (2 bảng cùng batch) rồi mirror sang Mongo; lớp kết thúc thì sổ điểm khoá. Giáo viên chỉ thấy lớp mình dạy, không có công nợ hay danh mục phòng/nhân sự."*

### Bước 6 — Học viên: chỉ dữ liệu của mình (HV01)

1. Đăng nhập `HV01` / `123`.
2. Xem **Lịch học tuần**, **Điểm & xếp loại**, **Điểm danh của tôi**, **Học phí của tôi**.
3. Thử mở `/health` (**Tình trạng dữ liệu**), `/accounts`, hoặc biên lai của học viên khác → **403/404**.
4. Nói: *"Admin và học viên dùng chung `/finance` nhưng dữ liệu khác nhau theo vai trò — phân quyền nằm ở `Center::scope()` + middleware, không chỉ ẩn menu. Giáo viên không có mục công nợ nên `/finance` trả 403."*

### Bước 7 — Chứng minh 4 CSDL (terminal)

```powershell
# MongoDB: nguồn sự thật
docker compose exec -T mongo mongosh --quiet --eval "const d=db.getSiblingDB('QuanLyTrungTam'); printjson({HV:d.HocVien.countDocuments(), DK:d.DangKy.countDocuments(), TT:d.ThanhToan.countDocuments(), Diem:d.Diem.countDocuments(), DD:d.DiemDanh.countDocuments()})"

# Redis: cache + session + hit/miss
docker compose exec -T redis redis-cli DBSIZE
docker compose exec -T redis redis-cli GET mathcenter:stat:cacheHit
docker compose exec -T redis redis-cli --scan --pattern 'mathcenter:session:*' | Select-Object -First 3

# Cassandra: 2 chiều đọc khớp nhau
docker compose exec -T adapter python -c "import urllib.request;print(urllib.request.urlopen('http://127.0.0.1:8001/stats').read().decode())"

# Neo4j: đồ thị quan hệ
docker compose exec -T neo4j cypher-shell -u neo4j -p mathcenter-demo "MATCH ()-[r]->() RETURN type(r) AS loai, count(*) AS so_luong ORDER BY so_luong DESC"
```

Neo4j Browser (`http://localhost:7474`), chạy:

```cypher
MATCH p=(h:HocVien {maHV:'HV01'})-[:DANG_KY]->(l:LopHoc)-[:CO_LOP]->(k:KyNang)
RETURN p LIMIT 25
```

Kỳ vọng: thấy các lớp HV01 đã ghi danh nối tới khoá học; `DANG_KY` = 115 khớp số phiếu trong Mongo.

### Bước 8 — Kết thúc: cơ chế tự phục hồi

```powershell
docker compose exec app php artisan center:repair   # 0 dòng nếu đang khớp
docker compose exec app php artisan center:retry    # 0 bản ghi nếu SyncLog sạch
docker compose exec app php artisan center:check    # 4 hệ OK
```

Nói: *"Hệ thống không dùng giao dịch phân tán. Bù lại có outbox `SyncLog` cho Neo4j, `center:repair` cho 2 chiều Cassandra, `MERGE` idempotent khi đồng bộ lại — đã kiểm chứng bằng script `tools/_e2e.ps1`."*

> Demo có ghi dữ liệu thật (phiếu ghi danh, phiếu thu, điểm danh, điểm, buổi học). Cuối buổi chạy `docker compose exec app php artisan center:demo --fresh` → `center:init` → `center:plan --weeks=4` để trở về baseline 50|115|81|152|129 kèm 62 buổi học trước khi chụp ảnh/nộp bài.

## 3. Câu hỏi thường gặp khi bảo vệ

| Câu hỏi | Trả lời ngắn |
|---|---|
| Vì sao 4 CSDL, không dùng 1? | Mỗi hệ giải một bài toán: Mongo cho hồ sơ linh hoạt + báo cáo; Cassandra cho ghi điểm/điểm danh khối lượng lớn theo 2 chiều; Redis cho cache/phiên/rate limit; Neo4j cho truy vấn quan hệ nhiều bước. |
| Dữ liệu có bị lệch không? | Có thể lệch tạm thời (nhất quán cuối). Bù bằng batch 2 chiều Cassandra + `center:repair`, outbox `SyncLog` + `center:retry` cho Neo4j, `MERGE` idempotent. Số liệu hiện khớp 999/999, 65/65, 115/115. |
| Nếu Cassandra chết? | Trang điểm/điểm danh hiển thị cảnh báo và đọc mirror Mongo; ghi sẽ báo lỗi để người dùng thử lại (không âm thầm mất dữ liệu). |
| Cache có làm hiển thị dữ liệu cũ? | TTL 300s nhưng mọi ghi liên quan đều xoá cache; có nút "Bỏ qua cache" để đối chiếu. |
| Phân quyền có chỉ ở menu? | Không. `Role` middleware + `Center::visible/scope/canEdit` chặn ở server; menu chỉ là trình bày. |
| Vì sao không xoá cứng? | Để giữ toàn vẹn tham chiếu giữa 4 hệ; dùng trạng thái (`Đã nghỉ`, `Khoá`, `Đã kết thúc`). |
| Điểm tổng kết tính ở đâu? | Trong PHP (`Center`), gửi kết quả đã tính xuống Cassandra; client không thể sửa công thức. |
| Có test tự động không? | Có bộ kiểm thử tích hợp HTTP + DB (`tools/_smoke3.ps1`, `tools/_e2e.ps1`, `database/scripts/smoke*.ps1`); chưa có PHPUnit (ghi trong giới hạn). |

## 4. Phương án dự phòng khi demo lỗi

- Nếu trang trắng/500: chạy `docker compose exec app php artisan view:clear` rồi tải lại; kiểm tra `docker compose ps`.
- Nếu mất kết nối Neo4j: `/graph` hiện cảnh báo, bỏ qua bước 7 phần Cypher, dùng `center:check` để chứng minh 3 hệ còn lại.
- Nếu Cassandra chậm: chờ adapter log `Application startup complete`, hoặc chạy `center:repair` trước khi demo điểm danh.
- Nếu số liệu khác tài liệu: chạy `center:init` + `center:demo` (idempotent) để trở về baseline 50/10/115/152/999/65.
