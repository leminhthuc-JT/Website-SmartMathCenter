# Hiện thực NoSQL đa mô hình

Tài liệu này giải thích **cách 4 hệ CSDL NoSQL được dùng thật trong mã nguồn**: mỗi hệ lưu gì, khoá gì, ai ghi/ai đọc, đồng bộ ra sao và kiểm chứng bằng số liệu nào. Bảng ánh xạ trường chi tiết xem [`DATABASE_MAPPING.md`](DATABASE_MAPPING.md).

## 0. Kiến trúc

```
            +------------------------------+
            |  Laravel 12 (PHP 8.3, app)   |
            +---+--------+--------+--------+
                |        |        |
      MongoClient|   Redis|   HTTP |   HTTP (tx/commit)
                v        v        v            v
          +---------+ +------+ +---------+ +---------+
          | MongoDB | |Redis | | adapter | | Neo4j 5 |
          |   7     | |  7   | | FastAPI | |         |
          +---------+ +------+ +----+----+ +---------+
                                     | CQL (prepared + batch)
                                     v
                               +-----------+
                               | Cassandra |
                               |   4.1     |
                               +-----------+
```

- **MongoDB** giữ sự thật nghiệp vụ (hồ sơ, lớp, ghi danh, tài chính) và **bản mirror** của điểm/điểm danh để dashboard không phụ thuộc Cassandra.
- **Redis** không giữ dữ liệu nghiệp vụ: chỉ cache, phiên, đếm, rate limit.
- **Cassandra** là nơi ghi/đọc chính cho điểm & điểm danh (2 bảng mỗi loại, phục vụ 2 chiều truy vấn).
- **Neo4j** chỉ giữ quan hệ để vẽ mạng lưới và tra cứu ego-network; có thể dựng lại hoàn toàn từ MongoDB.

Điểm vào duy nhất cho ghi: `App\Services\Center` (nghiệp vụ) và `App\Services\Demo` (dữ liệu mẫu). Không controller nào nói chuyện trực tiếp với driver ngoài repository `Mongo`, `Keys`, `Wide`, `Graph`. Container `scheduler` dùng cùng Dockerfile với `app`, chạy `php artisan schedule:work` để gọi `center:prune` (02:30 hằng ngày), `center:expire-leaves` (01:15 hằng ngày) và `center:index` (thứ Hai 02:15).

## 1. MongoDB — `QuanLyTrungTam`

- Kết nối: `App\Repositories\Mongo` → `selectDatabase(env('MONGO_DATABASE', 'QuanLyTrungTam'))`, URI `mongodb://mongo:27017` (env `MONGO_URI`).
- **9 collection nghiệp vụ** khai báo trong `Center::META`: `HocVien`, `NhanSu`, `KyNang`, `PhongHoc`, `LopHoc`, **`BuoiHoc`**, `DangKy`, `ThanhToan`, `TaiKhoan`; cộng **11 collection phụ**: `Diem`, `DiemDanh` (mirror), `GiaoDichTaiChinh` (sổ quỹ), `LichSuDangNhap`, `SyncLog` (outbox), `DemoState`, **`LichSuLich`** (audit lịch), **`YeuCauDoiLich`** (GV xin đổi ca/nhờ thay GV, admin duyệt), **`ThongBao`**, **`AuditLog`** (audit chung, xem `/audit`), **`DangKyKhoaHoc`** (đơn học viên tự gửi, tách khỏi `DangKy` để không chiếm chỗ/tạo công nợ trước khi duyệt).
- Metadata (kiểu field, nhãn, quyền sửa) khai báo một chỗ trong `Center::META`; form CRUD, validate, sắp xếp, hiển thị đều sinh từ đây.
- Điểm mạnh được khai thác: schema linh hoạt (`ThuTrongTuan` là mảng, `Diem` mirror có khoá ghép chuỗi `MaLop|MaHV`), truy vấn tổng hợp `$group` cho KPI/công nợ/chuyên cần, ghi nguyên tử ở mức document.
- Quy ước khoá: nghiệp vụ dùng mã người đọc được (`MaHV`, `MaLop`, `MaDangKy`), bản ghi log dùng `uniqid`/ObjectId.
- Không xoá cứng nghiệp vụ: đổi `TrangThai` (`Đã nghỉ`, `Khoá`, `Ngừng`, `Đã kết thúc`).
- **Bảo lưu có mốc thời gian**: `HocVien.NgayBaoLuu` / `NgayKetThucBaoLuu`; `center:expire-leaves` quét hằng ngày và chuyển hồ sơ quá 1 năm sang `Đã nghỉ`, đồng thời cập nhật node Neo4j.

## 2. Redis — cache và trạng thái phiên

Tiền tố duy nhất `mathcenter:` (`App\Repositories\Keys`):

| Key | TTL | Ghi bởi | Đọc bởi |
|---|---|---|---|
| `cache:class:{MaLop}` | 300s | `DataController::classDetail` khi miss | trang chi tiết lớp; xoá khi ghi lớp/ghi danh/điểm danh/điểm |
| `session:{user}:{sessionId}` | 259200s | `AuthController` sau khi đăng nhập | middleware `Account` (phát hiện phiên bị thu hồi) |
| `login:history:{user}:{ts}:{rand}` (hash) | 30 ngày | `Keys::history()` | `/profile`, `/health` |
| `login:ok:{Ymd}` / `login:fail:{Ymd}` | 30 ngày | `Keys::history()` | dashboard, `/health` |
| `stat:cacheHit` / `stat:cacheMiss` | — | `Keys::cacheHit()/cacheMiss()` | dashboard, `/health`, `center:check` |
| `mathcenter:nav:debt:{md5}` qua `Cache` | 60s | `Center::navDebt()` | badge "phiếu còn nợ" ở sidebar (key vật lý có thêm prefix cache nên thành `mathcenter:mathcenter:nav:debt:…`) |
| `mathcenter:notify:{md5(MaNguoiDung)}` qua `Cache` | 60s | `Center::unreadCount()` | chuông thông báo ở header, trang `/notifications`; bị xoá khi `notifyUsers()` hoặc đánh dấu đã đọc |

Kiểm chứng 12/12/2026: `DBSIZE = 54`, `--scan --pattern 'mathcenter:*'` thấy đủ 4 nhóm `session:*`, `login:history:*`, `login:ok:*`, cache; `center:check` đọc được `cache hit/miss` và `session đang mở`. Không dùng `FLUSHDB`; rate limit đăng nhập dùng `RateLimiter` (5 lần / 15 phút / user+IP).

## 3. Cassandra — `quanlytrungtam`

Năm bảng: 4 bảng giữ **2 chiều đọc** cho điểm/điểm danh, thêm **1 bảng theo buổi** để truy vấn điểm danh của một buổi cụ thể mà không phá khoá cũ:

```sql
CREATE TABLE diem_danh_theo_lop (
    ma_lop text, ngay_diem_danh date, ma_hv text, co_mat boolean, ly_do text,
    PRIMARY KEY ((ma_lop, ngay_diem_danh), ma_hv)
) WITH CLUSTERING ORDER BY (ma_hv ASC);

CREATE TABLE diem_danh_theo_hoc_vien (
    ma_hv text, ma_lop text, ngay_diem_danh date, co_mat boolean, ly_do text,
    PRIMARY KEY ((ma_hv), ma_lop, ngay_diem_danh)
) WITH CLUSTERING ORDER BY (ma_lop ASC, ngay_diem_danh DESC);

CREATE TABLE ket_qua_theo_lop (
    ma_lop text, ma_hv text, diem_15p1 double, diem_15p2 double,
    diem_giua_ky double, diem_cuoi_ky double, diem_tong_ket double, ghi_chu text,
    PRIMARY KEY ((ma_lop), ma_hv)
);

CREATE TABLE ket_qua_theo_hoc_vien (
    ma_hv text, ma_lop text, diem_15p1 double, diem_15p2 double,
    diem_giua_ky double, diem_cuoi_ky double, diem_tong_ket double, ghi_chu text,
    PRIMARY KEY ((ma_hv), ma_lop)
);

-- Bảng bổ sung (v1.2.0): điểm danh theo buổi, chỉ ghi khi payload có ma_buoi
CREATE TABLE diem_danh_theo_buoi (
    ma_buoi text, ma_hv text, ma_lop text, ngay_diem_danh date,
    co_mat boolean, ly_do text,
    PRIMARY KEY ((ma_buoi), ma_hv)
);
```

Adapter (`adapter/main.py`, uvicorn cổng 8001, chỉ trong mạng Docker):

| Endpoint | Chức năng |
|---|---|
| `GET /health` | `SELECT release_version FROM system.local` → `{"ok":true}` |
| `GET /stats` | đếm 5 bảng (dùng cho `/health` và `center:check`) |
| `GET /attendance/{cls}/{day}` · `GET /attendance/student/{ma_hv}` | đọc điểm danh theo lớp+ngày / theo học viên |
| `GET /attendance/session/{ma_buoi}` | đọc điểm danh theo buổi (bảng `diem_danh_theo_buoi`) |
| `POST /attendance` · `POST /attendance/bulk` | ghi 1 / nhiều dòng, **batch 2 bảng** cùng lúc (bulk chia lô 100); có `ma_buoi` thì ghi thêm bảng thứ 3 trong cùng batch |
| `GET /grades/{kind}/{code}` (`kind` = `class` \| `student`) | đọc sổ điểm theo lớp / theo học viên |
| `POST /grades` · `POST /grades/bulk` | ghi 1 / nhiều dòng vào cả 2 bảng (bulk chia lô 50) |
| `POST /repair` | quét bảng gốc, chèn các khoá còn thiếu sang bảng đọc ngược, trả số dòng đã thêm |

- Điểm tổng kết **do server tính** trước khi gửi: `(15p1 + 15p2 + GK + 3×CK)/6`, làm tròn 2 chữ số → Cassandra chỉ lưu kết quả, không chứa logic.
- Kiểu `date` được chuyển đúng bằng `cassandra.util.Date` (không gửi chuỗi) để tránh lệch múi giờ.
- Ghi theo batch nghĩa là 2 chiều đọc *gần như* luôn khớp; nếu batch bị ngắt hoặc dữ liệu seed cũ chỉ có 1 chiều, `php artisan center:repair` (gọi `POST /repair`) sẽ vá.
- Kiểm chứng 13/12/2026: 999/999 điểm danh, 65/65 điểm; `center:repair` trả `0 dòng` (đang khớp).

## 4. Neo4j — mô hình đồ thị

Node (nhãn + khoá nghiệp vụ): `HocVien{maHV}`, `NhanSu{maNS}`, `KyNang{maKyNang}`, `PhongHoc{maPhong}`, `LopHoc{maLop}`, **`BuoiHoc{maBuoi}`** kèm thuộc tính hiển thị (`hoTen`, `tenLop`, `tenKyNang`, `tenPhong`, `trangThai`, `ngay`, `loaiBuoi`…).

| Quan hệ | Ý nghĩa | Số lượng 13/12/2026 |
|---|---|---|
| `(HocVien)-[:DANG_KY {maDangKy, trangThai, hocPhi}]->(LopHoc)` | phiếu ghi danh | 115 |
| `(HocVien)-[:CO_KET_QUA {diemTongKet, xepLoai}]->(LopHoc)` | có điểm trong lớp | 65 |
| `(LopHoc)-[:CO_LOP]->(KyNang)` | lớp thuộc khoá học | 16 |
| `(LopHoc)-[:SU_DUNG]->(PhongHoc)` | lớp dùng phòng | 10 |
| `(NhanSu)-[:PHU_TRACH]->(LopHoc)` | giáo viên phụ trách | 16 |
| `(BuoiHoc)-[:CUA_LOP]->(LopHoc)` | buổi thuộc lớp | 62 |
| `(NhanSu)-[:DAY_BUOI {vaiTro}]->(BuoiHoc)` | giáo viên dạy buổi | 62 |
| `(BuoiHoc)-[:TAI]->(PhongHoc)` | phòng của buổi | 62 |
| **Tổng** | **180 node / 408 quan hệ** | khớp MongoDB (50 HV · 115 ghi danh · 10 lớp · 34 NS · 20 phòng · 4 khoá · 62 buổi) |

- Truy cập qua HTTP transaction endpoint (`App\Repositories\Graph`, basic auth `neo4j` / `NEO4J_PASSWORD`), không cần driver Bolt.
- Ghi đơn lẻ: `MERGE (n:Label {key: $id}) SET n += $props` + `MATCH … MERGE (a)-[r:TYPE]->(b) SET r += $props` → **idempotent**, không tạo trùng.
- Nạp hàng loạt (`Demo::syncGraph()`): `UNWIND $rows AS row MERGE …` theo batch (~11 batch cho toàn bộ dữ liệu mẫu).
- Outbox: nếu ghi Neo4j lỗi, `Center::syncSafe()` ghi `SyncLog{Collection, MaBanGhi, HanhDong, TrangThai:"Thất bại", ThongDiep}`; `php artisan center:retry` đọc lại document trong Mongo và `MERGE` lại, thành công thì xoá log.
- **Giới hạn cố hữu**: `MERGE` không xoá. Muốn xoá phải chủ động `DETACH DELETE` — đây chính là nguồn gốc 4 node HV51–HV54 mồ côi đã dọn trong đợt kiểm chứng (xem `FUNCTIONAL_AUDIT.md` §5).
- Node `BuoiHoc` **không** hiện trong `/graph`: `Graph::neighbors()` lọc `NOT a:BuoiHoc AND NOT b:BuoiHoc` để giữ ego-network lớp/học viên gọn, nhưng vẫn dùng được cho truy vấn Cypher (đếm buổi, gợi ý GV theo khoá).

## 5. Luồng ghi/đọc

**Ghi nghiệp vụ (học viên, lớp, ghi danh, tài chính):**
1. `Center::save()` validate theo `META` → quy tắc nghiệp vụ (`enrollBlocker`, `canGrade`, chặn thu vượt nợ…).
2. Ghi MongoDB (upsert theo khoá nghiệp vụ).
3. `writeAudit()` ghi `AuditLog` (chỉ trường thay đổi, tối đa 20 trường; lỗi audit bị nuốt để không chặn nghiệp vụ).
4. Hiệu ứng phụ trong cùng luồng: tự tạo `TaiKhoan` (mật khẩu `123`), sinh `GiaoDichTaiChinh`, cập nhật trạng thái học viên.
5. `syncSafe()` → Neo4j (thành công: cập nhật node/edge; thất bại: `SyncLog`).
6. Xoá cache `mathcenter:cache:class:{MaLop}` liên quan.

**Ghi điểm/điểm danh:**
1. Controller → `Wide` (HTTP) → adapter → Cassandra batch 2 bảng (có `ma_buoi` thì thêm bảng thứ 3).
2. Thành công → ghi mirror MongoDB (`Diem`/`DiemDanh`) để dashboard/thống kê đọc nhanh; `DiemDanh` lưu thêm `MaBuoi`.
3. Cassandra lỗi → controller hiện cảnh báo, trang đọc từ mirror Mongo (fallback).

**Ghi lịch (buổi học):**
1. `ScheduleController` → `Center::generateSessions/moveSession/cancelSession/substituteSession/makeupSession`.
2. Kiểm tra trùng (`sessionConflicts`) → ghi `BuoiHoc` → `syncSafe('BuoiHoc')` **một node + 3 quan hệ** sang Neo4j.
3. Ghi `LichSuLich` (audit) → `notifyUsers()` sinh `ThongBao` cho GV/GV gốc/học viên → xoá cache lớp và cache đếm thông báo.
   - Yêu cầu GV đi qua `YeuCauDoiLich`: GV gửi → GV đích nhận/từ chối → admin duyệt; chỉ bước duyệt mới gọi `moveSession()`/`substituteSession()` và gửi thông báo lịch mới cho học viên lớp.

**Đọc:**
- Điểm/điểm danh của một lớp hoặc một học viên: Cassandra là nguồn chính, mirror Mongo là fallback.
- Dashboard, công nợ, KPI, danh sách: MongoDB (aggregation) + cache Redis cho phần nặng (badge công nợ 60s, chi tiết lớp 300s).
- Đồ thị: Neo4j; nếu Neo4j lỗi trang `/graph` hiện cảnh báo thay vì 500.

## 6. Nhất quán & kiểm chứng

| Cặp dữ liệu | Cơ chế | Kiểm chứng |
|---|---|---|
| Mongo `DangKy` ↔ Neo4j `DANG_KY` | ghi đồng bộ + outbox `SyncLog` + `center:retry` | 115 = 115 (12/12/2026) |
| Mongo `Diem` ↔ Cassandra 2 bảng điểm | adapter batch 2 chiều + `center:repair` | 65 = 65 = 65 |
| Mongo `DiemDanh` ↔ Cassandra 2 bảng điểm danh | như trên | 999 = 999 = 999 |
| Mongo `DiemDanh.MaBuoi` ↔ Cassandra `diem_danh_theo_buoi` | cùng batch khi payload có `ma_buoi`; bảng mới bắt đầu từ 0 | `GET /attendance/session/{ma_buoi}` trả đúng dòng vừa ghi; xoá test → 0 dòng, 2 bảng cũ vẫn 999 |
| Mongo `BuoiHoc` ↔ Neo4j `BuoiHoc` | `syncSafe` + outbox | 60 node `BuoiHoc`, 60 `CUA_LOP`, 60 `DAY_BUOI` (12/12/2026) |
| `LichSuLich` ↔ `ThongBao` | cùng thao tác lịch, không chặn nếu Mongo lỗi | đổi lịch thử: 1 audit + thông báo cho GV và học viên |
| `AuditLog` ↔ nghiệp vụ Mongo | ghi sau khi lưu thành công, `try/catch` không chặn | `_phaseb.ps1`: 1 broadcast sinh 1 `ThongBao` + 1 `AuditLog`; xoá test về 0 |
| Mongo `ThanhToan` ↔ `GiaoDichTaiChinh` | sinh trong cùng thao tác `save('ThanhToan')` | e2e: thu vượt nợ bị chặn → 0 bản ghi mới |
| Redis cache ↔ Mongo | TTL 300s + xoá chủ động khi ghi | STATIC_CHECKS §5: hit/miss tăng, nút "Bỏ qua cache" trả dữ liệu tươi |
| Phân quyền đọc | `Center::scope()` áp vào filter Mongo/Neo4j | smoke3: GV/HV chỉ thấy dữ liệu của mình; biên lai ngoài phạm vi 404 |

Không có giao dịch phân tán (2PC): hệ thống chấp nhận **nhất quán cuối** và bù bằng outbox + repair + `MERGE` idempotent. Vòng đời log do `center:prune` quản lý theo `config/retention.php` (audit/login 365 ngày, thông báo đã đọc 90 ngày) — chạy trong container `scheduler`, không có route HTTP.

## 7. Vì sao chọn mô hình này

| Yêu cầu nghiệp vụ | Hệ được chọn | Lý do |
|---|---|---|
| Hồ sơ linh hoạt, nhiều trường tuỳ chọn, báo cáo tổng hợp | MongoDB | schema động + aggregation pipeline |
| Điểm danh/điểm ghi rất nhiều, đọc theo 2 chiều cố định | Cassandra | partition key thiết kế theo truy vấn, ghi append nhanh |
| Phiên đăng nhập, cache, rate limit, bộ đếm | Redis | TTL, thao tác O(1), in-memory |
| "Học viên này học lớp nào, ai dạy, phòng nào" | Neo4j | duyệt quan hệ nhiều bước, ego-network |
| Toàn vẹn dữ liệu nghiệp vụ | MongoDB | nguồn sự thật; 3 hệ còn lại có thể tái dựng từ đây |

## 8. Vận hành

```powershell
# Dựng lại dữ liệu chuẩn (idempotent)
docker compose exec app php artisan center:init
docker compose exec app php artisan center:demo
docker compose exec app php artisan center:plan --weeks=4   # sinh sổ buổi học + node Neo4j

# Kiểm tra 4 hệ + số liệu
docker compose exec app php artisan center:check

# Vá Cassandra nếu 2 bảng lệch
docker compose exec app php artisan center:repair

# Đẩy lại bản ghi Neo4j lỗi
docker compose exec app php artisan center:retry

# Truy vấn trực tiếp
docker compose exec -T mongo mongosh --quiet --eval "db.getSiblingDB('QuanLyTrungTam').DangKy.countDocuments()"
docker compose exec -T redis redis-cli DBSIZE
docker compose exec -T neo4j cypher-shell -u neo4j -p mathcenter-demo "MATCH ()-[r:DANG_KY]->() RETURN count(r)"
docker compose exec -T neo4j cypher-shell -u neo4j -p mathcenter-demo "MATCH (b:BuoiHoc) RETURN count(b)"
docker compose exec -T adapter python -c "import urllib.request;print(urllib.request.urlopen('http://127.0.0.1:8001/stats').read().decode())"
docker compose exec -T adapter python -c "import urllib.request;print(urllib.request.urlopen('http://127.0.0.1:8001/stats').read().decode())"
```

Cổng publish ra máy host (đều gắn `127.0.0.1`): app `8000`, Mongo `27018` (trong mạng Docker vẫn là `mongo:27017`), Redis `6379`, Cassandra `9042`, Neo4j `7474`/`7687`. Adapter `8001` **không** publish — chỉ gọi được từ trong mạng Docker.

