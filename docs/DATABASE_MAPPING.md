# Ánh xạ dữ liệu đa mô hình

Ứng dụng dùng 4 hệ CSDL, mỗi hệ giữ đúng thế mạnh của nó. Mọi ghi dữ liệu đều đi qua `App\Services\Center` và `App\Services\Demo` để bảo đảm 4 hệ luôn khớp nhau.

## 1. MongoDB — `QuanLyTrungTam` (nguồn sự thật nghiệp vụ)

| Collection | Khoá | Trường chính | Ghi chú |
|---|---|---|---|
| `HocVien` | `MaHV` | HoTen, NgaySinh, GioiTinh, SDT, SDTPhuHuynh, Email, DiaChi, NgayGiaNhap, **NgayBaoLuu, NgayKetThucBaoLuu**, TrangThai | TrangThai: Đang học / Chờ xếp lớp / Bảo lưu / Đã nghỉ. `NgayBaoLuu` tự ghi khi vào `Bảo lưu`; quá 1 năm `center:expire-leaves` chuyển `Đã nghỉ` và điền `NgayKetThucBaoLuu`; index `{NgayBaoLuu:-1}` (`hv_leave_date`) |
| `NhanSu` | `MaNS` | HoTen, LoaiNS, ChuyenNganh, NgaySinh, SDT, Email, **ThuLaoBuoi**, TrangThai | LoaiNS: Giáo viên / Nhân viên; `ThuLaoBuoi` dùng cho bảng công |
| `KyNang` | `MaKyNang` | TenKyNang, ChuyenNganh, HinhThuc, SoBuoi, DonGia, MoTa, TrangThai | Đại diện khoá học; học phí = `DonGia × SoBuoi` |
| `PhongHoc` | `MaPhong` | TenPhong, LoaiPhong, SucChua, TrangThai | SucChua dùng để chặn sĩ số |
| `LopHoc` | `MaLop` | TenLop, MaKyNang, MaGiaoVien, MaPhong, **ThuTrongTuan[], GioBatDau, GioKetThuc**, NgayBatDau, NgayKetThuc, SiSoToiDa, TrangThai | `Thu` (chuỗi) là bản hiển thị do `Display::schedule()` sinh ra |
| `BuoiHoc` | `MaBuoi` (`B{MaLop}-{Ymd}`) | MaLop, Ngay, GioBatDau, GioKetThuc, MaPhong, MaGiaoVien, LoaiBuoi, MaBuoiGoc, MaGiaoVienGoc, TrangThai, GhiChu | **Sổ buổi học** tách khỏi lịch cố định: Thường / Dạy bù / Dạy thay / Đổi phòng; Dự kiến / Đã dạy / Đã huỷ. Sinh bằng `center:plan`, sửa bằng `/schedule` |
| `LichSuLich` | `MaLichSu` | HanhDong, MaBuoi, MaLop, Truoc, Sau, LyDo, NguoiThucHien, ThoiGian | Audit bất biến của mọi thao tác đổi/huỷ/bù/thay |
| `YeuCauDoiLich` | `MaYeuCau` (`YC{uniqid}`) | MaBuoi, MaLop, MaGiaoVien, LoaiYeuCau, MaGiaoVienMoi, NgayMoi, GioBatDauMoi, GioKetThucMoi, MaPhongMoi, LyDo, TrangThai, PhanHoi, NguoiXuLy, XuLyLuc, TaoLuc | **Yêu cầu GV gửi admin**: Đổi ca / Thay giáo viên; `Chờ GV nhận → Chờ duyệt → Đã duyệt` (hoặc `Từ chối` / `Đã huỷ`). Chỉ áp vào `BuoiHoc` khi admin duyệt; index `(TrangThai,TaoLuc)`, `(MaGiaoVien,TaoLuc)`, `(MaGiaoVienMoi,TrangThai)`, `(MaBuoi)` |
| `ThongBao` | `MaThongBao` | MaNguoiDung, TieuDe, NoiDung, LienKet, Loai, DaDoc, TaoLuc, DocLuc | Hộp thông báo in-app (có thể gửi kèm email); chưa đọc đếm qua Redis 60s |
| `AuditLog` | `MaAudit` (`AUD{uniqid}`) | HanhDong, Collection, MaBanGhi, **ThayDoi{field:{truoc,sau}}**, SoTruongThayDoi, LyDo, NguoiThucHien, TenNguoiThucHien, VaiTro, IP, ThoiGian | Nhật ký kiểm toán toàn hệ thống; chỉ lưu trường thay đổi (≤20 trường, 240 ký tự/trường), ghi `try/catch` không chặn nghiệp vụ; xem qua `/audit` |
| `DangKy` | `MaDangKy` | MaHV, MaLop, NgayDangKy, HocPhiLop, TrangThai | Học phí tự tính từ khoá học, chống trùng & trùng lịch |
| `DangKyKhoaHoc` | `MaDangKyKhoa` (`DKKH{seq}`) | MaHV, HoTen (cache hiển thị), MaKyNang, TrangThai, MaLop, NgayDangKy, GhiChu, PhanHoi, NguoiXuLy, XuLyLuc, CapNhatLuc | **Đơn học viên tự gửi**, tách khỏi `DangKy`: Chờ xếp lớp / Đã xếp lớp / Từ chối / Đã huỷ. Không tham gia `scope`, `seatCounts`, `tuition` hay Neo4j; index `(MaHV,MaKyNang,TrangThai)`, `(MaKyNang,TrangThai)`, `(NgayDangKy:-1)` |
| `ThanhToan` | `Id` | **MaDangKy**, MaHV, SoTienDong, HinhThuc, NgayDong, GhiChu | Mỗi phiếu thu gắn một phiếu ghi danh để tính công nợ |
| `TaiKhoan` | `TenDangNhap` | MatKhau (bcrypt), Quyen, MaNguoiDung, TenHienThi, TrangThai | Quyen: Admin / GiaoVien / HocVien |
| `Diem` | `MaLop\|MaHV` | Diem15p1, Diem15p2, DiemGiuaKy, DiemCuoiKy, DiemTongKet, XepLoai | **Bản mirror** của Cassandra, dùng cho dashboard/thống kê |
| `DiemDanh` | `MaLop\|MaHV\|Y-m-d` | CoMat (0/1), LyDo, MaGV, **MaBuoi** | **Bản mirror** của Cassandra; `MaBuoi` liên kết tới sổ buổi học |
| `GiaoDichTaiChinh` | `IdGD` | LoaiGD, MaDoiTuong, SoTien, NgayGD, NoiDung, PhuongThuc | Sổ quỹ, sinh tự động khi thu học phí |
| `LichSuDangNhap` | ObjectId/uniqid | TenDangNhap, ThoiGian, TrangThai, IP | Ghi mỗi lần đăng nhập thành công/thất bại |
| `SyncLog` | uniqid | Collection, MaBanGhi, HanhDong, TrangThai, ThongDiep, ThoiGian | Outbox lỗi đồng bộ Neo4j; `center:retry` xử lý lại |
| `DemoState` | `demo` | Số lượng + ThoiGian | Dấu mốc lần chạy `center:demo` gần nhất |

Chuẩn hoá dữ liệu seed nằm ở cuối `database/scripts/mongo-init.js` (bổ sung `SucChua`, `LoaiPhong`, `ThuTrongTuan`, `GioBatDau/GioKetThuc`, đồng bộ `HocPhiLop`). Bộ index runtime khai báo trong `Mongo::indexDefinitions()` (gồm index mới cho `DangKyKhoaHoc`, `YeuCauDoiLich` và `HocVien.NgayBaoLuu`), tạo/cập nhật bằng `php artisan center:index`.

**Truy vấn log/thông báo:** `AuditLog` đọc theo `ThoiGian` giảm dần, lọc `Collection`, `HanhDong`, `NguoiThucHien`/`TenNguoiThucHien`, khoảng `ThoiGian`; CSV audit lấy tối đa 5.000 dòng mới nhất. `ThongBao` đọc theo `MaNguoiDung` + `TaoLuc` giảm dần, đếm chưa đọc theo `MaNguoiDung` + `DaDoc=false`. Khi dữ liệu log lớn, tạo index `{ThoiGian:-1}`, `{Collection:1, ThoiGian:-1}`, `{NguoiThucHien:1, ThoiGian:-1}` cho `AuditLog` và `{MaNguoiDung:1, TaoLuc:-1}` cho `ThongBao` (chưa có trong seed hiện tại). `center:prune` xoá theo ngưỡng `config/retention.php` (mặc định audit/login 365 ngày, thông báo đã đọc 90 ngày) và chạy hằng ngày trong container `scheduler`.

## 2. Redis — cache, phiên đăng nhập, bộ đếm

| Key | TTL | Ý nghĩa |
|---|---|---|
| `mathcenter:cache:class:{MaLop}` | 300s | Chi tiết lớp + roster (JSON), xoá khi ghi `LopHoc`/`DangKy`/điểm danh/điểm |
| `mathcenter:session:{user}:{sessionId}` | 259200s | Phiên đăng nhập song song (song song với session Laravel) |
| `mathcenter:login:history:{user}:{ts}:{rand}` | 30 ngày | Hash lịch sử đăng nhập (bổ sung cho MongoDB) |
| `mathcenter:login:ok:{Ymd}` / `mathcenter:login:fail:{Ymd}` | 30 ngày | Đếm đăng nhập thành công/thất bại theo ngày |
| `mathcenter:stat:cacheHit` / `cacheMiss` | — | Đếm hit/miss, hiển thị ở dashboard + trang tình trạng dữ liệu |
| `mathcenter:notify:{md5(MaNguoiDung)}` | 60s | Số thông báo chưa đọc của một người dùng; `notifyUsers()` xoá cache ngay khi ghi |

Không có lệnh xoá toàn bộ DB (không dùng `FLUSHDB`). Rate limit đăng nhập dùng `RateLimiter` (5 lần / 15 phút / user+IP); route dùng `throttle:<n>,<phút>,<bucket>` với bucket riêng (`login`, `web`, `export`, `notif-send`…) để không chặn chéo. Cache chưa đọc `mathcenter:notify:*` và cache lớp bị xoá ngay khi ghi tương ứng.

## 3. Cassandra — `quanlytrungtam` (ghi nhanh, đọc theo khoá)

| Bảng | Khoá chính | Ghi bởi |
|---|---|---|
| `diem_danh_theo_lop` | `((ma_lop, ngay_diem_danh), ma_hv)` | `POST /attendance`, `POST /attendance/bulk` |
| `diem_danh_theo_hoc_vien` | `((ma_hv), ma_lop, ngay_diem_danh)` | cùng batch với bảng trên → học viên xem lịch sử của mình |
| `ket_qua_theo_lop` | `((ma_lop), ma_hv)` | `POST /grades`, `POST /grades/bulk` |
| `ket_qua_theo_hoc_vien` | `((ma_hv), ma_lop)` | cùng batch |
| `diem_danh_theo_buoi` | `((ma_buoi), ma_hv)` | `POST /attendance/bulk` khi request có `ma_buoi`; đọc bằng `GET /attendance/session/{ma_buoi}` |

Adapter FastAPI (`adapter/main.py`) chịu trách nhiệm prepared statement + batch, đồng thời tự tạo bảng `IF NOT EXISTS` khi khởi động. Điểm tổng kết luôn do server tính: `(15p1 + 15p2 + GK + 3×CK)/6`, làm tròn 2 chữ số.

Mỗi lần ghi, adapter đẩy **cả hai chiều đọc trong cùng một batch** để hai bảng không bao giờ lệch nhau. Nếu bảng đọc ngược bị thiếu (dữ liệu seed cũ, batch bị ngắt), chạy `php artisan center:repair` — gọi `POST /repair` để quét bảng gốc và bổ sung các khoá còn thiếu (trả về số dòng đã thêm). `center:init` tự gọi bước này ở cuối.

## 4. Neo4j — đồ thị quan hệ

- Node: `HocVien {maHV}`, `NhanSu {maNS}`, `KyNang {maKyNang}`, `PhongHoc {maPhong}`, `LopHoc {maLop}`, **`BuoiHoc {maBuoi, ngay, gioBatDau, gioKetThuc, loaiBuoi, trangThai}`** + thuộc tính `ten`, `trangThai`.
- Quan hệ: `(LopHoc)-[:CO_LOP]->(KyNang)`, `(LopHoc)-[:SU_DUNG]->(PhongHoc)`, `(NhanSu)-[:PHU_TRACH]->(LopHoc)`, `(HocVien)-[:DANG_KY {maDangKy, trangThai}]->(LopHoc)`, `(HocVien)-[:CO_KET_QUA {diemTongKet, xepLoai}]->(LopHoc)`, **`(NhanSu)-[:DAY_BUOI {vaiTro}]->(BuoiHoc)`, `(BuoiHoc)-[:CUA_LOP]->(LopHoc)`, `(BuoiHoc)-[:TAI]->(PhongHoc)`**.
- Đồng bộ bằng `MERGE` (không xoá dữ liệu). Khi Neo4j lỗi, bản ghi được đẩy vào `SyncLog` và retry bằng `php artisan center:retry`.
- `Demo::syncGraph()` dùng `UNWIND` để nạp hàng loạt (11 batch cho ~120 node / ~240 quan hệ). Buổi học do `Center::sync('BuoiHoc')` `MERGE` từng node khi `center:plan` hoặc thao tác lịch chạy.
- Truy vấn gợi ý phân công dùng multi-hop `(NhanSu)-[:PHU_TRACH]->(LopHoc)-[:CO_LOP]->(KyNang)` để đếm kinh nghiệm cùng khoá; `/graph` vẫn lọc `NOT a:BuoiHoc AND NOT b:BuoiHoc` để sơ đồ ego-network không bị nhiễu.

## 5. Sổ buổi học — tách kế hoạch khỏi buổi thực tế

`LopHoc.ThuTrongTuan` + giờ vẫn là **kế hoạch lặp tuần**. Từ v1.2.0, mỗi buổi cụ thể được vật chất hoá thành document `BuoiHoc`, nhờ đó huỷ/đổi/dạy bù/dạy thay không làm hỏng lịch gốc và giữ được lịch sử.

- **Sinh buổi**: `center:plan --weeks=N` (hoặc nút trên `/schedule`) quét lớp `Đang tuyển sinh`/`Đang học`, bám `NgayBatDau`/`NgayKetThuc`, sinh theo `ThuTrongTuan`. Khoá `B{MaLop}-{Ymd}` nên chạy lại là idempotent; ngày đã có buổi bị bỏ qua.
- **Bất biến 1 lớp/ngày**: mọi thao tác tạo/đổi/bù đều gọi `sessionConflicts()` và chặn buổi thứ hai của cùng lớp trong ngày — đúng với khoá `((ma_lop, ngay), ma_hv)` của Cassandra hiện hữu. Buổi bù bắt buộc khác ngày buổi gốc.
- **Kiểm tra trùng**: so cả buổi đã sinh lẫn lịch cố định của lớp khác theo **giáo viên** (`MaGiaoVien`), nên một GV không thể dạy 2 lớp cùng khung giờ.
- **Trạng thái**: `Dự kiến → Đã dạy` (tự động khi lưu điểm danh) hoặc `Đã huỷ`. Không xoá cứng; mọi thao tác ghi `LichSuLich` (trước/sau/lý do/người thực hiện) và gửi `ThongBao` cho GV, GV gốc và học viên đang học.
- **Điểm danh theo buổi**: form gửi kèm `session`; `saveAttendance()` ghi `ma_buoi` vào mirror Mongo và payload Cassandra. Adapter ghi thêm bảng `diem_danh_theo_buoi` **trong cùng batch** với 2 bảng cũ, nên dữ liệu cũ 977 dòng không bị ảnh hưởng; bảng mới chỉ tăng khi điểm danh có `ma_buoi`.
- **Bảng công**: `Center::timesheet()` tính từ `BuoiHoc` trong tháng, thù lao chốt tạm tính cho các buổi **đã diễn ra tính đến hôm nay** (trừ buổi `Đã huỷ`), không cộng buổi tương lai; buổi bị dạy thay không tính cho GV gốc, buổi dạy thay tính cho người dạy. Thẻ **Thu nhập chốt** không còn hiện mốc “tối đa …”.
- **Yêu cầu đổi ca/dạy thay**: GV gửi `YeuCauDoiLich` cho buổi `Dự kiến` của mình. Yêu cầu `Thay giáo viên` dừng ở `Chờ GV nhận` để GV được chọn nhận/từ chối; mọi phản hồi đều ghi `PhanHoi` + `ThongBao` cho GV gửi và **toàn bộ tài khoản Admin**. Admin duyệt (`Chờ duyệt → Đã duyệt`) mới gọi `moveSession()`/`substituteSession(..., notify: false)`, sau đó gửi một `ThongBao` chung cho GV, GV gốc và **học viên đang học/bảo lưu của lớp**; yêu cầu bị từ chối/huỷ không sửa `BuoiHoc`. Mọi bước ghi `AuditLog` với collection `YeuCauDoiLich`.

## 6. Luồng ghi & tính nhất quán

1. `Center::save()` validate → quy tắc nghiệp vụ → ghi Mongo → `writeAudit()` (chỉ trường thay đổi, lỗi audit không chặn) → hiệu ứng phụ (tạo tài khoản, sổ quỹ, trạng thái học viên) → `syncSafe()` sang Neo4j (lỗi ghi `SyncLog`).
2. Điểm danh/điểm: ghi Cassandra qua adapter (batch) **trước**, sau đó ghi mirror Mongo; nếu Cassandra lỗi thì controller hiển thị cảnh báo và đọc từ mirror.
3. Đọc: Cassandra là nguồn chính cho điểm & điểm danh khi xem một lớp/ngày; mirror Mongo phục vụ dashboard, thống kê và fallback.
4. Cache Redis chỉ áp dụng cho chi tiết lớp; mọi thao tác ghi liên quan đều xoá cache tương ứng. Đếm thông báo chưa đọc cache 60s và bị xoá ngay khi có thông báo mới.
5. Sổ buổi học: ghi Mongo → `syncSafe('BuoiHoc')` sang Neo4j (outbox `SyncLog` nếu lỗi) → ghi `LichSuLich` → gửi `ThongBao`. Yêu cầu đổi ca đi qua `YeuCauDoiLich` trước, chỉ khi admin duyệt mới ghi `BuoiHoc`; điểm danh có `ma_buoi` ghi Cassandra (3 bảng, cùng batch) rồi mirror Mongo.
6. Không có giao dịch phân tán: chấp nhận nhất quán cuối (eventual consistency) và có outbox `SyncLog` cho Neo4j.

## 7. SQL Server

Chỉ còn trong tài liệu tham khảo của đồ án gốc, không được triển khai trong mã nguồn này.
