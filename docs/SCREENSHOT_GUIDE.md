# Hướng dẫn chụp ảnh minh chứng

Ảnh dùng cho báo cáo/bảo vệ, đặt trong `docs/screenshots/`. Quy ước tên: `NN-vai-tro-man-hinh.png` (ví dụ `03-admin-ghi-danh.png`).

Cấu hình chụp: cửa sổ trình duyệt rộng **1440px** (hoặc 1280px), zoom 100%, theme sáng, đăng nhập đúng vai trò trước mỗi ảnh, chụp cả thanh địa chỉ để thấy URL. Ảnh **không** chứa mật khẩu đang gõ; nếu có, che lại.

## 1. Danh sách ảnh bắt buộc (12 ảnh)

| # | Tệp | Vai trò | URL | Nội dung phải thấy |
|---|---|---|---|---|
| 01 | `01-login.png` | Khách | `/login` | Form đăng nhập, thông báo sai mật khẩu (chụp sau 1 lần nhập sai) |
| 02 | `02-admin-dashboard.png` | admin | `/` | KPI, biểu đồ doanh thu 6 tháng, công nợ, chuyên cần 7 ngày, badge "phiếu còn nợ" trên menu |
| 03 | `03-admin-health.png` | admin | `/health` | 4 khối Dữ liệu hồ sơ/Bộ đệm phiên/Sổ học vụ/Mạng lưới quan hệ + hàng đợi đồng bộ 0 |
| 04 | `04-admin-schedule.png` | admin | `/academic/schedule` | Lưới 7 ngày, hôm nay viền xanh, mỗi buổi có giờ + lớp + phòng + GV |
| 05 | `05-admin-enroll-wizard.png` | admin | `/enrollment` | Sau khi chọn HV + khoá: danh sách lớp kèm học phí dự kiến và lý do lớp bị chặn |
| 06 | `06-admin-enroll-done.png` | admin | `/data/DangKy` | Flash xanh + dòng `DangKy` mới với `HocPhi` đúng |
| 07 | `07-admin-overpay-blocked.png` | admin | `/finance` | Flash đỏ "vượt quá số còn nợ … 6.240.000" |
| 08 | `08-admin-receipt.png` | admin | `/finance/receipt/144` | Biên lai in được (Ctrl+P xem trước: không menu, không nút) |
| 09 | `09-teacher-dashboard.png` | GV01 | `/` | Lịch dạy hôm nay, lớp phụ trách, menu **4 nhóm / 12 mục**, không có Học phí/Buổi học của tôi/Phòng học/Nhân sự |
| 10 | `10-teacher-grades.png` | GV01 | `/academic/grades` | Sổ điểm lớp mình dạy, cột Tổng kết + Xếp loại do server tính |
| 11 | `11-teacher-403.png` | GV01 | `/finance` (hoặc `/accounts`) | Trang 403 (chứng minh chặn ở server, không chỉ ẩn menu) |
| 12 | `12-student-transcript.png` | HV01 | `/academic/grades` | Chỉ điểm của HV01, tiêu đề "Điểm & xếp loại của tôi" |

## 2. Ảnh khuyến khích (6 ảnh)

| # | Tệp | Vai trò | URL / công cụ | Ghi chú |
|---|---|---|---|---|
| 13 | `13-student-finance.png` | HV01 | `/finance` | Chỉ phiếu của mình, không nút thu tiền |
| 14 | `14-admin-graph.png` | admin | `/graph` | Đồ thị node/quan hệ vẽ từ Neo4j + bộ lọc |
| 15 | `15-admin-accounts.png` | admin | `/accounts` | Danh sách tài khoản, trạng thái, nút khoá/đặt lại |
| 16 | `16-mongo-compass.png` | — | MongoDB Compass → `mongodb://localhost:27018` → DB `QuanLyTrungTam` | Danh sách collection + số document |
| 17 | `17-neo4j-browser.png` | — | `http://localhost:7474` | Kết quả Cypher ego-network của HV01 |
| 18 | `18-terminal-center-check.png` | — | PowerShell | `center:check` 4 dòng OK + `_e2e.ps1` `RESULT: ALL CHECKS PASSED` |

## 3. Cách chụp nhanh

```powershell
# Ảnh không cần đăng nhập: chụp headless bằng Edge/Chrome
msedge --headless --disable-gpu --window-size=1440,1200 --screenshot="docs\screenshots\01-login.png" "http://localhost:8000/login"
```

Với trang cần đăng nhập, chụp thủ công bằng `Win + Shift + S` (Windows Snipping Tool) hoặc `Ctrl + Shift + P → Capture full size screenshot` trong DevTools (F12). Biên lai: `Ctrl + P` → **Save as PDF** → đặt `docs/screenshots/08-admin-receipt.pdf`.

## 4. Kiểm tra trước khi nộp

- [ ] Đủ 12 ảnh bắt buộc, đúng thứ tự tên tệp.
- [ ] Mỗi ảnh thấy rõ **vai trò đang đăng nhập** (góc phải trên) và **URL** trên thanh địa chỉ.
- [ ] Không lộ mật khẩu, không lộ thông tin cá nhân ngoài dữ liệu mẫu.
- [ ] Ảnh 06/07 khớp số liệu với `TEST_REPORT.md`: học phí KN04 = 2.500.000; nếu chụp đúng phiếu `MaDangKy = 13` thì số còn nợ hiển thị **6.240.000**.
- [ ] Ảnh 03/12 khớp baseline: 50 HV · 115 ghi danh · 999 điểm danh · 65 điểm · 62 buổi · 180 node/408 quan hệ.
- [ ] Ảnh có viền/khung đồng nhất nếu chèn vào báo cáo Word/PDF.

## 5. Ảnh bổ sung v1.2.0 (3 ảnh khuyến nghị)

| # | Tệp | Vai trò | URL | Nội dung phải thấy |
|---|---|---|---|---|
| 19 | `19-admin-schedule.png` | admin | `/schedule` | Lưới buổi học tuần, form đổi/huỷ/bù/thay GV, nhật ký điều phối lịch |
| 20 | `20-admin-workload.png` | admin | `/workload` | Heatmap lớp/giờ theo ngày, cảnh báo tải, gợi ý GV + khung giờ trống |
| 21 | `21-teacher-timesheet.png` | GV11 | `/timesheet` | Bảng công tháng, trạng thái buổi, thu nhập; kèm ảnh chuông `/notifications` |

## 6. Ảnh bổ sung Phase B/C (khuyến nghị)

| # | Tệp | Vai trò | URL | Nội dung phải thấy |
|---|---|---|---|---|
| 22 | `22-admin-audit-filter.png` | admin | `/audit?collection=ThongBao&q=...` | Thẻ thống kê 24 giờ, bộ lọc `q/collection/action/actor/from/to`, bảng `ThayDoi`, nút **Xuất CSV** giữ nguyên query |
| 23 | `23-admin-audit-export.png` | admin | `/export/audit?collection=ThongBao` | Tệp CSV mở bằng Excel: tiếng Việt đúng, có cột **Thay đổi** (`field: trước -> sau`) |
| 24 | `24-admin-notify-email.png` | admin | `/notifications/send?audience=user&audience_value=HV01` | Ô **Gửi kèm email**, số người nhận dự kiến, flash sau khi gửi `email 1/1` |
| 25 | `25-admin-export-filtered.png` | admin | `/data/HocVien?lop=L01` → **Xuất CSV** | CSV chỉ còn học viên lớp L01, mở đúng font/UTF-8; đối chiếu số dòng với màn hình |
| 26 | `26-student-history.png` | HV01 | `/academic/history` | Học bạ của chính HV01: lớp, chuyên cần, điểm, công nợ, dòng thời gian buổi học |

Gợi ý chụp nhanh: thêm query vào URL trước khi chụp để ảnh thể hiện đúng bộ lọc; với CSV, dùng Chrome/Edge tải tệp rồi mở bằng Excel (không chụp màn hình terminal).

## 7. Ảnh bổ sung v1.6.0 (khuyến nghị)

| # | Tệp | Vai trò | URL | Nội dung phải thấy |
|---|---|---|---|---|
| 27 | `27-student-courses.png` | HV01 (hoặc HV mới) | `/courses` | Lưới thẻ khoá: mã/tên, chuyên ngành, hình thức, **học phí = đơn giá × số buổi**, số lớp mở/chỗ trống, khai giảng; ô **Nguyện vọng ca học** + nút **Đăng ký khoá này**; bảng **Đơn đăng ký của tôi** |
| 28 | `28-student-course-pending.png` | HV01 | `/courses` sau khi gửi đơn | Badge `Chờ xếp lớp` trên thẻ khoá, nút **Huỷ đơn**, dòng đơn trong bảng “Đơn đăng ký của tôi” |
| 29 | `29-admin-course-requests.png` | admin | `/enrollment/requests` | Thẻ thống kê chờ/đã xếp/từ chối/tổng, đơn gom **theo khoá** kèm `n đơn chờ`, bảng lớp có sĩ số/chỗ trống, ô chọn lớp + **Ghi danh cả nhóm**, nút **Gửi thông báo lịch khai giảng** |
| 30 | `30-student-schedule-notice.png` | HV01 | `/notifications` + `/class/…` | Thông báo **Lịch học lớp … khai giảng**, liên kết mở chi tiết lớp có lịch/phòng/GV; đối chiếu `/finance` đã có phiếu học phí |
| 31 | `31-admin-badge-course.png` | admin | `/` (sidebar + chuông) | Badge `n đơn` cạnh **Đơn đăng ký khoá**, thẻ **Đơn chờ xếp lớp** trên dashboard, chuông có thông báo “Học viên đăng ký khoá học” |

## 8. Ảnh bổ sung v1.6.1 — thu gọn không gian giáo viên

| # | Tệp | Vai trò | URL | Nội dung phải thấy |
|---|---|---|---|---|
| 32 | `32-teacher-menu-clean.png` | GV01 | `/` | Sidebar chỉ còn Hôm nay · Lớp tôi dạy · Giảng dạy · Tra cứu (4 nhóm / 12 mục); **không** có Học phí, Buổi học của tôi, Phòng học, Nhân sự |
| 33 | `33-teacher-finance-403.png` | GV01 | `/finance` | Trang 403; đối chiếu `/academic/schedule` vẫn 200 với tiêu đề **Lịch dạy của tôi** |
| 34 | `34-teacher-timesheet-clean.png` | GV01 | `/timesheet?month=2026-12` | Bảng công tháng; nếu chưa có buổi, empty state chỉ liên kết `/academic/schedule`, không trỏ `/schedule` |
