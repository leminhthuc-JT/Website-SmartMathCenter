//Tạo DataBase
db = db.getSiblingDB("QuanLyTrungTam");

//Tạo collection
db.createCollection("DangKy")
db.createCollection("Diem")
db.createCollection("DiemDanh")
db.createCollection("GiaoDichTaiChinh")
db.createCollection("HocVien")
db.createCollection("KyNang")
db.createCollection("LichSuDangNhap")
db.createCollection("LopHoc")
db.createCollection("NhanSu")
db.createCollection("PhongHoc")
db.createCollection("PhieuThuThang")
db.createCollection("TaiKhoan")
db.createCollection("ThanhToan")

//Tạo Index cho các Collection
db.HocVien.createIndex({ MaHV: 1 }, { unique: true });
db.HocVien.createIndex({ HoTen: 1 });
db.NhanSu.createIndex({ MaNS: 1 }, { unique: true });
db.LopHoc.createIndex({ MaLop: 1 }, { unique: true });
db.DangKy.createIndex({ MaHV: 1, MaLop: 1 });
db.Diem.createIndex({ MaHV: 1, MaLop: 1 });
db.DiemDanh.createIndex({ MaHV: 1, MaLop: 1, NgayDiemDanh: -1 });
db.LichSuDangNhap.createIndex({ TenDangNhap: 1, ThoiGian: -1 });
db.GiaoDichTaiChinh.createIndex({ MaDoiTuong: 1, NgayGD: -1 });
db.ThanhToan.createIndex({ MaHV: 1, NgayDong: -1 });

// Phase C: index truy vấn nóng (trùng tên với `php artisan center:index`).
[
  ["HocVien", { TrangThai: 1 }, "hv_status"],
  ["HocVien", { Email: 1 }, "hv_email"],
  ["HocVien", { NgayBaoLuu: -1 }, "hv_leave_date"],
  ["NhanSu", { LoaiNS: 1 }, "ns_type"],
  ["NhanSu", { TrangThai: 1 }, "ns_status"],
  ["NhanSu", { Email: 1 }, "ns_email"],
  ["KyNang", { TrangThai: 1 }, "kn_status"],
  ["PhongHoc", { TrangThai: 1 }, "room_status"],
  ["LopHoc", { MaGiaoVien: 1 }, "class_teacher"],
  ["LopHoc", { MaKyNang: 1 }, "class_skill"],
  ["LopHoc", { TrangThai: 1 }, "class_status"],
  ["DangKy", { MaLop: 1, TrangThai: 1 }, "enroll_class_status"],
  ["DangKy", { MaHV: 1, TrangThai: 1 }, "enroll_student_status"],
  ["BuoiHoc", { MaLop: 1, Ngay: -1 }, "session_class_day"],
  ["BuoiHoc", { MaGiaoVien: 1, Ngay: 1 }, "session_teacher_day"],
  ["BuoiHoc", { TrangThai: 1, Ngay: 1 }, "session_status_day"],
  ["ThanhToan", { NgayDong: -1 }, "payment_day_desc"],
  ["ThanhToan", { MaDangKy: 1 }, "payment_enrollment"],
  ["PhieuThuThang", { Thang: -1, TrangThai: 1 }, "invoice_month_status"],
  ["PhieuThuThang", { MaDangKy: 1, Thang: 1 }, "invoice_enrollment_month"],
  ["PhieuThuThang", { MaHV: 1, Thang: -1 }, "invoice_student_month"],
  ["GiaoDichTaiChinh", { LoaiGD: 1, NgayGD: -1 }, "finance_type_day"],
  ["Diem", { MaLop: 1 }, "grade_class"],
  ["DiemDanh", { MaLop: 1, NgayDiemDanh: -1 }, "attendance_class_day"],
  ["DiemDanh", { MaBuoi: 1, MaHV: 1 }, "attendance_session_student"],
  ["TaiKhoan", { MaNguoiDung: 1 }, "account_owner"],
  ["TaiKhoan", { Quyen: 1, TrangThai: 1 }, "account_role_status"],
  ["LichSuDangNhap", { ThoiGian: -1 }, "login_time_desc"],
  ["LichSuLich", { ThoiGian: -1 }, "schedule_history_time"],
  ["LichSuLich", { MaLop: 1, ThoiGian: -1 }, "schedule_history_class"],
  ["ThongBao", { MaNguoiDung: 1, TaoLuc: -1 }, "notify_user_time"],
  ["ThongBao", { MaNguoiDung: 1, DaDoc: 1 }, "notify_user_unread"],
  ["AuditLog", { ThoiGian: -1 }, "audit_time_desc"],
  ["AuditLog", { Collection: 1, ThoiGian: -1 }, "audit_collection_time"],
  ["AuditLog", { NguoiThucHien: 1, ThoiGian: -1 }, "audit_actor_time"],
  ["AuditLog", { HanhDong: 1 }, "audit_action"],
  ["SyncLog", { TrangThai: 1, ThoiGian: -1 }, "sync_status_time"]
].forEach(function (item) {
  db.getCollection(item[0]).createIndex(item[1], { name: item[2] });
});

//Thêm dữ liệu DangKy
db.DangKy.insertMany([
{
    "MaDangKy": 13,
    "MaHV": "HV02",
    "MaLop": "TA01",
    "NgayDangKy": new Date("2025-12-26T00:00:00.000"),
    "HocPhiLop": 22500000,
    "TrangThai": "Đang học",
    "_id": "13"
  },
{
    "MaDangKy": 14,
    "MaHV": "HV03",
    "MaLop": "TA02",
    "NgayDangKy": new Date("2025-12-28T00:00:00.000"),
    "HocPhiLop": 72000000,
    "TrangThai": "Đang học",
    "_id": "14"
  },
{
    "MaDangKy": 16,
    "MaHV": "HV01",
    "MaLop": "TA01",
    "NgayDangKy": new Date("2025-12-28T00:00:00.000"),
    "HocPhiLop": 4000000,
    "TrangThai": "Đang học",
    "_id": "16"
  },
{
    "MaDangKy": 17,
    "MaHV": "HV01",
    "MaLop": "TCB01",
    "NgayDangKy": new Date("2025-12-28T00:00:00.000"),
    "HocPhiLop": 72000000,
    "TrangThai": "Đang học",
    "_id": "17"
  },
{
    "MaDangKy": 18,
    "MaHV": "HV10",
    "MaLop": "TCB01",
    "NgayDangKy": new Date("2025-12-28T00:00:00.000"),
    "HocPhiLop": 4000000,
    "TrangThai": "Đang học",
    "_id": "18"
  },
{
    "MaDangKy": 20,
    "MaHV": "HV09",
    "MaLop": "TDLG01",
    "NgayDangKy": new Date("2025-12-29T00:00:00.000"),
    "HocPhiLop": 4000000,
    "TrangThai": "Đang học",
    "_id": "20"
  },
{
    "MaDangKy": 21,
    "MaHV": "HV08",
    "MaLop": "TCB01",
    "NgayDangKy": new Date("2025-12-29T00:00:00.000"),
    "HocPhiLop": 4000000,
    "TrangThai": "Đang học",
    "_id": "21"
  },
{
    "MaDangKy": 22,
    "MaHV": "HV10",
    "MaLop": "TA01",
    "NgayDangKy": new Date("2025-12-29T00:00:00.000"),
    "HocPhiLop": 22500000,
    "TrangThai": "Đang học",
    "_id": "22"
  },
{
    "MaDangKy": 23,
    "MaHV": "HV08",
    "MaLop": "TA01",
    "NgayDangKy": new Date("2025-12-29T00:00:00.000"),
    "HocPhiLop": 72000000,
    "TrangThai": "Đang học",
    "_id": "23"
  },
{
    "MaDangKy": 24,
    "MaHV": "HV07",
    "MaLop": "TA02",
    "NgayDangKy": new Date("2025-12-29T00:00:00.000"),
    "HocPhiLop": 4000000,
    "TrangThai": "Đang học",
    "_id": "24"
  },
{
    "MaDangKy": 25,
    "MaHV": "HV06",
    "MaLop": "MTBT01",
    "NgayDangKy": new Date("2025-12-29T00:00:00.000"),
    "HocPhiLop": 72000000,
    "TrangThai": "Đang học",
    "_id": "25"
  },
{
    "MaDangKy": 26,
    "MaHV": "HV04",
    "MaLop": "TA01",
    "NgayDangKy": new Date("2025-12-29T17:45:40.007"),
    "HocPhiLop": 72000000,
    "TrangThai": "Đang học",
    "_id": "26"
  },
{
    "MaDangKy": 27,
    "MaHV": "HV02",
    "MaLop": "TDLG01",
    "NgayDangKy": new Date("2025-12-30T16:25:40.720"),
    "HocPhiLop": 72000000,
    "TrangThai": "Đang học",
    "_id": "27"
  }
]);


//Thêm dữ liệu Diem
db.Diem.insertMany([
{
    "MaHV": "HV01",
    "MaLop": "TA01",
    "Diem15p1": 0,
    "Diem15p2": 0,
    "DiemGiuaKy": 0,
    "DiemCuoiKy": 0,
    "GhiChu": "",
    "_id": "HV01|TA01"
  },
{
    "MaHV": "HV02",
    "MaLop": "TA01",
    "Diem15p1": 10,
    "Diem15p2": 0,
    "DiemGiuaKy": 0,
    "DiemCuoiKy": 0,
    "GhiChu": "",
    "_id": "HV02|TA01"
  },
{
    "MaHV": "HV03",
    "MaLop": "TA02",
    "Diem15p1": 10,
    "Diem15p2": 4,
    "DiemGiuaKy": 5,
    "DiemCuoiKy": 6,
    "GhiChu": "",
    "_id": "HV03|TA02"
  },
{
    "MaHV": "HV04",
    "MaLop": "TA01",
    "Diem15p1": 0,
    "Diem15p2": 0,
    "DiemGiuaKy": 0,
    "DiemCuoiKy": 0,
    "GhiChu": "",
    "_id": "HV04|TA01"
  },
{
    "MaHV": "HV06",
    "MaLop": "MTBT01",
    "Diem15p1": 0,
    "Diem15p2": 0,
    "DiemGiuaKy": 0,
    "DiemCuoiKy": 0,
    "GhiChu": "",
    "_id": "HV06|MTBT01"
  },
{
    "MaHV": "HV08",
    "MaLop": "TCB01",
    "Diem15p1": 0,
    "Diem15p2": 0,
    "DiemGiuaKy": 0,
    "DiemCuoiKy": 0,
    "GhiChu": "",
    "_id": "HV08|TCB01"
  },
{
    "MaHV": "HV10",
    "MaLop": "TCB01",
    "Diem15p1": 0,
    "Diem15p2": 0,
    "DiemGiuaKy": 0,
    "DiemCuoiKy": 0,
    "GhiChu": "",
    "_id": "HV10|TCB01"
  }
]);

//Thêm dự liệu DiemDanh
db.DiemDanh.insertMany([
{
    "Id": 1,
    "MaLop": "TA01",
    "MaHV": "HV02",
    "NgayDiemDanh": new Date("2025-12-29"),
    "CoMat": 1,
    "LyDo": "",
    "_id": "1"
  },
{
    "Id": 2,
    "MaLop": "TA01",
    "MaHV": "HV10",
    "NgayDiemDanh": new Date("2025-12-29"),
    "CoMat": 0,
    "LyDo": "mệt",
    "_id": "2"
  },
{
    "Id": 3,
    "MaLop": "TA02",
    "MaHV": "HV03",
    "NgayDiemDanh": new Date("2025-12-26"),
    "CoMat": 1,
    "LyDo": "",
    "_id": "3"
  },
{
    "Id": 4,
    "MaLop": "TCB01",
    "MaHV": "HV01",
    "NgayDiemDanh": new Date("2025-12-26"),
    "CoMat": 1,
    "LyDo": "",
    "_id": "4"
  },
{
    "Id": 5,
    "MaLop": "TCB01",
    "MaHV": "HV08",
    "NgayDiemDanh": new Date("2025-12-26"),
    "CoMat": 1,
    "LyDo": "",
    "_id": "5"
  },
{
    "Id": 6,
    "MaLop": "MTBT01",
    "MaHV": "HV06",
    "NgayDiemDanh": new Date("2025-12-26"),
    "CoMat": 1,
    "LyDo": "",
    "_id": "6"
  },
{
    "Id": 7,
    "MaLop": "TA01",
    "MaHV": "HV04",
    "NgayDiemDanh": new Date("2025-12-26"),
    "CoMat": 0,
    "LyDo": "ốm",
    "_id": "7"
  }
]);


//Thêm dự liệu GiaoDichTaiChinh
db.GiaoDichTaiChinh.insertMany([
{
    "IdGD": 1,
    "LoaiGD": "Thu",
    "MaDoiTuong": "HV02",
    "SoTien": 100000,
    "NgayGD": new Date("2025-12-29T17:47:59.940"),
    "NoiDung": "Học phí: Chuyển khoản QR",
    "_id": "1"
  }
]);

//Thêm dự liệu HocVien
db.HocVien.insertMany([
{
    "MaHV": "HV01",
    "HoTen": "Nguyễn Thanh Tùng (Sơn Tùng M-TP)",
    "NgaySinh": new Date("1994-07-05"),
    "SDT": "098000001",
    "Email": "sontung@mtp.vn",
    "DiaChi": "Thái Bình",
    "NgayGiaNhap": new Date("2025-12-29T16:58:04.120"),
    "TrangThai": "Đang học",
    "GioiTinh": "Nam",
    "_id": "HV01"
  },
{
    "MaHV": "HV02",
    "HoTen": "Huỳnh Trấn Thành",
    "NgaySinh": new Date("1987-02-05"),
    "SDT": "098000002",
    "Email": "tranthanh@gmail.com",
    "DiaChi": "TP.HCM",
    "NgayGiaNhap": new Date("2025-12-29T16:58:04.120"),
    "TrangThai": "Đang học",
    "GioiTinh": "Nam",
    "_id": "HV02"
  },
{
    "MaHV": "HV03",
    "HoTen": "Phan Thị Mỹ Tâm",
    "NgaySinh": new Date("1981-01-16"),
    "SDT": "098000003",
    "Email": "mytam@gmail.com",
    "DiaChi": "Đà Nẵng",
    "NgayGiaNhap": new Date("2025-12-29T16:58:04.120"),
    "TrangThai": "Đang học",
    "GioiTinh": "Nữ",
    "_id": "HV03"
  },
{
    "MaHV": "HV04",
    "HoTen": "Lionel Messi",
    "NgaySinh": new Date("1987-06-24"),
    "SDT": "098000004",
    "Email": "messi@argentina.com",
    "DiaChi": "Miami",
    "NgayGiaNhap": new Date("2025-12-29T16:58:04.120"),
    "TrangThai": "Đang học",
    "GioiTinh": "Nam",
    "_id": "HV04"
  },
{
    "MaHV": "HV05",
    "HoTen": "Cristiano Ronaldo",
    "NgaySinh": new Date("1985-02-05"),
    "SDT": "098000005",
    "Email": "cr7@portugal.com",
    "DiaChi": "Riyadh",
    "NgayGiaNhap": new Date("2025-12-29T16:58:04.120"),
    "TrangThai": "Chờ xếp lớp",
    "GioiTinh": "Nam",
    "_id": "HV05"
  },
{
    "MaHV": "HV06",
    "HoTen": "Nguyễn Việt Hoàng (MONO)",
    "NgaySinh": new Date("2000-01-20"),
    "SDT": "098000006",
    "Email": "mono@gmail.com",
    "DiaChi": "Thái Bình",
    "NgayGiaNhap": new Date("2025-12-29T16:58:04.120"),
    "TrangThai": "Đang học",
    "GioiTinh": "Nam",
    "_id": "HV06"
  },
{
    "MaHV": "HV07",
    "HoTen": "Trần Minh Hiếu (Hieuthuhai)",
    "NgaySinh": new Date("1999-09-28"),
    "SDT": "098000007",
    "Email": "hieuthuhai@gmail.com",
    "DiaChi": "TP.HCM",
    "NgayGiaNhap": new Date("2025-12-29T16:58:04.120"),
    "TrangThai": "Đang học",
    "GioiTinh": "Nam",
    "_id": "HV07"
  },
{
    "MaHV": "HV08",
    "HoTen": "Phùng Thanh Độ (Độ Mixi)",
    "NgaySinh": new Date("1989-09-12"),
    "SDT": "098000008",
    "Email": "mixigaming@gmail.com",
    "DiaChi": "Cao Bằng",
    "NgayGiaNhap": new Date("2025-12-29T16:58:04.120"),
    "TrangThai": "Đang học",
    "GioiTinh": "Nam",
    "_id": "HV08"
  },
{
    "MaHV": "HV09",
    "HoTen": "Lê Dương Bảo Lâm",
    "NgaySinh": new Date("1989-07-11"),
    "SDT": "098000009",
    "Email": "duonglamdongnai@gmail.com",
    "DiaChi": "Đồng Nai",
    "NgayGiaNhap": new Date("2025-12-29T16:58:04.120"),
    "TrangThai": "Đang học",
    "GioiTinh": "Nam",
    "_id": "HV09"
  },
{
    "MaHV": "HV10",
    "HoTen": "Nguyễn Thùy Chi (Chi Pu)",
    "NgaySinh": new Date("1993-06-14"),
    "SDT": "0980000010",
    "Email": "chipu@gmail.com",
    "DiaChi": "Hà Nội",
    "NgayGiaNhap": new Date("2025-12-29T16:58:04.120"),
    "TrangThai": "Đang học",
    "GioiTinh": "Nữ",
    "_id": "HV10"
  }
]);

//Thêm dự liệu KyNang
db.KyNang.insertMany([
{
    "MaKyNang": "KN01",
    "TenKyNang": "Giải toán bằng tiếng anh",
    "HinhThuc": "Offline",
    "SoBuoi": 12,
    "DonGia": 800000,
    "MoTa": "Áp dụng các kiến thức nền tảng giải các bài toán bằng tiếng Anh. Hỗ trợ các kỹ năng đọc và phân tích Anh văn cũng như giải các bài toán quốc tế",
    "TrangThai": "Hoạt động",
    "ChuyenNganh": "Toán",
    "_id": "KN01"
  },
{
    "MaKyNang": "KN02",
    "TenKyNang": "Kỹ năng tư duy logic",
    "HinhThuc": "Offline",
    "SoBuoi": 12,
    "DonGia": 800000,
    "MoTa": "Kỹ năng tư duy phản xạ nhạy bén trong các bài toán logic",
    "TrangThai": "Hoạt động",
    "ChuyenNganh": "Toán",
    "_id": "KN02"
  },
{
    "MaKyNang": "KN04",
    "TenKyNang": "Sử dụng máy tính bỏ túi",
    "HinhThuc": "Online",
    "SoBuoi": 5,
    "DonGia": 500000,
    "MoTa": "Trao dồi kỹ năng sử dụng các chức năng của máy tính bỏ túi góp phần hỗ trợ tính tonas nhanh chóng",
    "TrangThai": "Hoạt động",
    "ChuyenNganh": "Toán",
    "_id": "KN04"
  },
{
    "MaKyNang": "KN03",
    "TenKyNang": "Giải toán cơ bản",
    "HinhThuc": "Offline",
    "SoBuoi": 12,
    "DonGia": 100000,
    "MoTa": "Giúp trẻ từng bước có được nền tảng toán học",
    "TrangThai": "Hoạt động",
    "ChuyenNganh": "Toán",
    "_id": "KN03"
  }
]);

//Thêm dự liệu LichSuDangNhap
db.LichSuDangNhap.insertMany([
{
    "ID": 1,
    "TenDangNhap": "admin",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T16:58:16.037"),
    "_id": "1"
  },
{
    "ID": 2,
    "TenDangNhap": "hv01",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T16:58:39.547"),
    "_id": "2"
  },
{
    "ID": 3,
    "TenDangNhap": "admin",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T16:58:52.710"),
    "_id": "3"
  },
{
    "ID": 4,
    "TenDangNhap": "HV05",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T16:59:18.933"),
    "_id": "4"
  },
{
    "ID": 5,
    "TenDangNhap": "admin",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:01:39.197"),
    "_id": "5"
  },
{
    "ID": 6,
    "TenDangNhap": "HV08",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:01:58.563"),
    "_id": "6"
  },
{
    "ID": 7,
    "TenDangNhap": "HV08",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:05:42.540"),
    "_id": "7"
  },
{
    "ID": 8,
    "TenDangNhap": "HV08",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:11:24.983"),
    "_id": "8"
  },
{
    "ID": 9,
    "TenDangNhap": "HV08",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:11:54.467"),
    "_id": "9"
  },
{
    "ID": 10,
    "TenDangNhap": "admin",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:12:14.090"),
    "_id": "10"
  },
{
    "ID": 11,
    "TenDangNhap": "GV03",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:12:49.667"),
    "_id": "11"
  },
{
    "ID": 12,
    "TenDangNhap": "admin",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:13:10.620"),
    "_id": "12"
  },
{
    "ID": 13,
    "TenDangNhap": "admin",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:20:43.653"),
    "_id": "13"
  },
{
    "ID": 14,
    "TenDangNhap": "GV06",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:21:02.693"),
    "_id": "14"
  },
{
    "ID": 15,
    "TenDangNhap": "admin",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:21:50.873"),
    "_id": "15"
  },
{
    "ID": 16,
    "TenDangNhap": "GV06",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:22:01.323"),
    "_id": "16"
  },
{
    "ID": 17,
    "TenDangNhap": "GV06",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:24:35.717"),
    "_id": "17"
  },
{
    "ID": 18,
    "TenDangNhap": "GV06",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:24:44.300"),
    "_id": "18"
  },
{
    "ID": 19,
    "TenDangNhap": "admin",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:33:22.940"),
    "_id": "19"
  },
{
    "ID": 20,
    "TenDangNhap": "GV06",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:33:36.470"),
    "_id": "20"
  },
{
    "ID": 21,
    "TenDangNhap": "admin",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:34:30.973"),
    "_id": "21"
  },
{
    "ID": 22,
    "TenDangNhap": "GV06",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:34:56.630"),
    "_id": "22"
  },
{
    "ID": 23,
    "TenDangNhap": "admin",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:35:32.367"),
    "_id": "23"
  },
{
    "ID": 24,
    "TenDangNhap": "admin",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:45:26.237"),
    "_id": "24"
  },
{
    "ID": 25,
    "TenDangNhap": "admin",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:48:29.807"),
    "_id": "25"
  },
{
    "ID": 26,
    "TenDangNhap": "GV06",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:48:36.060"),
    "_id": "26"
  },
{
    "ID": 27,
    "TenDangNhap": "admin",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:49:34.453"),
    "_id": "27"
  },
{
    "ID": 28,
    "TenDangNhap": "HV06",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-29T17:49:57.297"),
    "_id": "28"
  },
{
    "ID": 29,
    "TenDangNhap": "admin",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-30T16:23:29.353"),
    "_id": "29"
  },
{
    "ID": 30,
    "TenDangNhap": "admin",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-30T16:33:23.837"),
    "_id": "30"
  },
{
    "ID": 31,
    "TenDangNhap": "admin",
    "TrangThai": "Thành công",
    "GhiChu": "Đăng nhập bằng mật khẩu",
    "ThoiGian": new Date("2025-12-30T16:35:47.980"),
    "_id": "31"
  }
]);

//Thêm dự liệu LopHoc
db.LopHoc.insertMany([
{
    "MaLop": "TA01",
    "TenLop": "Toán Anh 01",
    "MaKyNang": "KN01",
    "MaGiaoVien": "GV10",
    "MaPhong": "P08",
    "Thu": "T6 (Thứ Sáu)",
    "CaHoc": "Ca 3 (13:30 - 15:30)",
    "SiSoToiDa": 25,
    "NgayBatDau": new Date("2025-12-29"),
    "NgayKetThuc": null,
    "TrangThai": "Đang tuyển sinh",
    "_id": "TA01"
  },
{
    "MaLop": "TA02",
    "TenLop": "Toán Anh 02",
    "MaKyNang": "KN01",
    "MaGiaoVien": "GV11",
    "MaPhong": "P20",
    "Thu": "T7-CN",
    "CaHoc": "Ca 1 (08:00 - 10:00)",
    "SiSoToiDa": 30,
    "NgayBatDau": new Date("2025-12-26"),
    "NgayKetThuc": null,
    "TrangThai": "Đang học",
    "_id": "TA02"
  },
{
    "MaLop": "TCB01",
    "TenLop": "Lớp cơ bản 01",
    "MaKyNang": "KN03",
    "MaGiaoVien": "GV01",
    "MaPhong": "P01",
    "Thu": "T2-T4-T6",
    "CaHoc": "Ca Tối 1 (17:45 - 19:15)",
    "SiSoToiDa": 20,
    "NgayBatDau": new Date("2025-12-26"),
    "NgayKetThuc": null,
    "TrangThai": "Đang học",
    "_id": "TCB01"
  },
{
    "MaLop": "TCB02",
    "TenLop": "Lớp cơ bản 02",
    "MaKyNang": "KN03",
    "MaGiaoVien": "GV01",
    "MaPhong": "P03",
    "Thu": "T5 (Thứ Năm)",
    "CaHoc": "Ca 4 (15:30 - 17:30)",
    "SiSoToiDa": 20,
    "NgayBatDau": new Date("2025-12-29"),
    "NgayKetThuc": null,
    "TrangThai": "Đang tuyển sinh",
    "_id": "TCB02"
  },
{
    "MaLop": "MTBT01",
    "TenLop": "Máy tính bỏ túi 01",
    "MaKyNang": "KN04",
    "MaGiaoVien": "GV01",
    "MaPhong": "P01",
    "Thu": "T2 (Thứ Hai)",
    "CaHoc": "Ca 1 (08:00 - 10:00)",
    "SiSoToiDa": 20,
    "NgayBatDau": new Date("2025-12-28"),
    "NgayKetThuc": null,
    "TrangThai": "Đang tuyển sinh",
    "_id": "MTBT01"
  },
{
    "MaLop": "TDLG01",
    "TenLop": "Tư duy logic 01",
    "MaKyNang": "KN02",
    "MaGiaoVien": "GV06",
    "MaPhong": "P05",
    "Thu": "T2 (Thứ Hai)",
    "CaHoc": "Ca 1 (08:00 - 10:00)",
    "SiSoToiDa": 15,
    "NgayBatDau": new Date("2025-12-26"),
    "NgayKetThuc": null,
    "TrangThai": "Đang học",
    "_id": "TDLG01"
  }
]);

//Thêm dự liệu NhanSu
db.NhanSu.insertMany([
{
    "MaNS": "GV01",
    "HoTen": "Taylor Swift",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": "Toán",
    "SDT": "090000001",
    "Email": "taylor@center.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1989-12-13"),
    "_id": "GV01"
  },
{
    "MaNS": "GV02",
    "HoTen": "Barack Obama",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": "Toán",
    "SDT": "090000002",
    "Email": "obama@usa.gov",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1961-08-04"),
    "_id": "GV02"
  },
{
    "MaNS": "GV03",
    "HoTen": "William Shakespeare",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": "Toán",
    "SDT": "090000003",
    "Email": "william@poet.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1564-04-26"),
    "_id": "GV03"
  },
{
    "MaNS": "GV04",
    "HoTen": "Emma Watson",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": "Toán",
    "SDT": "090000004",
    "Email": "hermione@hogwarts.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1990-04-15"),
    "_id": "GV04"
  },
{
    "MaNS": "GV05",
    "HoTen": "Adele",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": "Toán",
    "SDT": "090000005",
    "Email": "adele@music.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1988-05-05"),
    "_id": "GV05"
  },
{
    "MaNS": "GV06",
    "HoTen": "Bill Gates",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": "Toán",
    "SDT": "090000006",
    "Email": "bill@microsoft.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1955-10-28"),
    "_id": "GV06"
  },
{
    "MaNS": "GV07",
    "HoTen": "Mark Zuckerberg",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": "Toán",
    "SDT": "090000007",
    "Email": "mark@meta.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1984-05-14"),
    "_id": "GV07"
  },
{
    "MaNS": "GV08",
    "HoTen": "Elon Musk",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": "Toán",
    "SDT": "090000008",
    "Email": "elon@tesla.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1971-06-28"),
    "_id": "GV08"
  },
{
    "MaNS": "GV09",
    "HoTen": "Alan Turing",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": "Toán",
    "SDT": "090000009",
    "Email": "alan@enigma.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1912-06-23"),
    "_id": "GV09"
  },
{
    "MaNS": "GV10",
    "HoTen": "Ada Lovelace",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": "Toán",
    "SDT": "0900000010",
    "Email": "ada@history.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1815-12-10"),
    "_id": "GV10"
  },
{
    "MaNS": "GV11",
    "HoTen": "Steve Jobs",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": "Toán",
    "SDT": "0900000011",
    "Email": "steve@apple.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1955-02-24"),
    "_id": "GV11"
  },
{
    "MaNS": "GV12",
    "HoTen": "Oprah Winfrey",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": "Toán",
    "SDT": "0900000012",
    "Email": "oprah@tv.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1954-01-29"),
    "_id": "GV12"
  },
{
    "MaNS": "GV13",
    "HoTen": "Dale Carnegie",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": "Toán",
    "SDT": "0900000013",
    "Email": "dale@friends.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1888-11-24"),
    "_id": "GV13"
  },
{
    "MaNS": "GV14",
    "HoTen": "Ellen DeGeneres",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": "Toán",
    "SDT": "0900000014",
    "Email": "ellen@show.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1958-01-26"),
    "_id": "GV14"
  },
{
    "MaNS": "GV15",
    "HoTen": "Larry King",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": "Toán",
    "SDT": "0900000015",
    "Email": "larry@cnn.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1933-11-19"),
    "_id": "GV15"
  },
{
    "MaNS": "NV01",
    "HoTen": "Tony Stark (Iron Man)",
    "LoaiNS": "Nhân viên",
    "ChuyenNganh": null,
    "SDT": "0999999999",
    "Email": "tony@stark.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1970-05-29"),
    "_id": "NV01"
  },
{
    "MaNS": "NV02",
    "HoTen": "Pepper Potts",
    "LoaiNS": "Nhân viên",
    "ChuyenNganh": null,
    "SDT": "0999999998",
    "Email": "pepper@stark.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1972-09-27"),
    "_id": "NV02"
  },
{
    "MaNS": "NV03",
    "HoTen": "Nick Fury",
    "LoaiNS": "Nhân viên",
    "ChuyenNganh": null,
    "SDT": "0999999997",
    "Email": "fury@shield.gov",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1951-12-21"),
    "_id": "NV03"
  },
{
    "MaNS": "NV04",
    "HoTen": "Natasha Romanoff",
    "LoaiNS": "Nhân viên",
    "ChuyenNganh": null,
    "SDT": "0999999996",
    "Email": "natasha@avengers.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1984-11-22"),
    "_id": "NV04"
  },
{
    "MaNS": "GV16",
    "HoTen": "Tom Holland",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": null,
    "SDT": "091000001",
    "Email": "spidey@queens.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1996-06-01"),
    "_id": "GV16"
  },
{
    "MaNS": "GV17",
    "HoTen": "Harry Potter",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": null,
    "SDT": "091000002",
    "Email": "harry@hogwarts.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1980-07-31"),
    "_id": "GV17"
  },
{
    "MaNS": "GV18",
    "HoTen": "Ron Weasley",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": null,
    "SDT": "091000003",
    "Email": "ron@weasley.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1980-03-01"),
    "_id": "GV18"
  },
{
    "MaNS": "GV19",
    "HoTen": "Draco Malfoy",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": null,
    "SDT": "091000004",
    "Email": "draco@slytherin.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1980-06-05"),
    "_id": "GV19"
  },
{
    "MaNS": "GV20",
    "HoTen": "Peter Parker",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": null,
    "SDT": "091000005",
    "Email": "peter@dailybugle.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("2001-08-10"),
    "_id": "GV20"
  },
{
    "MaNS": "GV21",
    "HoTen": "Thor Odinson",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": null,
    "SDT": "091000006",
    "Email": "thor@asgard.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1500-01-01"),
    "_id": "GV21"
  },
{
    "MaNS": "GV22",
    "HoTen": "Loki Laufeyson",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": null,
    "SDT": "091000007",
    "Email": "loki@asgard.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1500-01-01"),
    "_id": "GV22"
  },
{
    "MaNS": "GV23",
    "HoTen": "Steve Rogers",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": null,
    "SDT": "091000008",
    "Email": "cap@america.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1918-07-04"),
    "_id": "GV23"
  },
{
    "MaNS": "GV24",
    "HoTen": "Bruce Banner",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": null,
    "SDT": "091000009",
    "Email": "hulk@smash.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1969-12-18"),
    "_id": "GV24"
  },
{
    "MaNS": "GV25",
    "HoTen": "Wanda Maximoff",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": null,
    "SDT": "0910000010",
    "Email": "wanda@magic.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1989-02-10"),
    "_id": "GV25"
  },
{
    "MaNS": "GV26",
    "HoTen": "Sherlock Holmes",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": null,
    "SDT": "0910000011",
    "Email": "sherlock@bakerst.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1854-01-06"),
    "_id": "GV26"
  },
{
    "MaNS": "GV27",
    "HoTen": "John Watson",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": null,
    "SDT": "0910000012",
    "Email": "watson@bakerst.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1852-08-07"),
    "_id": "GV27"
  },
{
    "MaNS": "GV28",
    "HoTen": "Frodo Baggins",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": null,
    "SDT": "0910000013",
    "Email": "frodo@shire.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1980-09-22"),
    "_id": "GV28"
  },
{
    "MaNS": "GV29",
    "HoTen": "Samwise Gamgee",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": null,
    "SDT": "0910000014",
    "Email": "sam@shire.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1980-04-06"),
    "_id": "GV29"
  },
{
    "MaNS": "GV30",
    "HoTen": "Gandalf",
    "LoaiNS": "Giáo viên",
    "ChuyenNganh": null,
    "SDT": "0910000015",
    "Email": "gandalf@wizard.com",
    "TrangThai": "Đang làm việc",
    "NgaySinh": new Date("1000-01-01"),
    "_id": "GV30"
  }
]);

//Thêm dự liệu PhongHoc
db.PhongHoc.insertMany([
{
    "MaPhong": "P01",
    "TenPhong": "Phòng Lý Thuyết 1",
    "_id": "P01"
  },
{
    "MaPhong": "P02",
    "TenPhong": "Phòng Lý Thuyết 2",
    "_id": "P02"
  },
{
    "MaPhong": "P03",
    "TenPhong": "Phòng Lý Thuyết 3",
    "_id": "P03"
  },
{
    "MaPhong": "P04",
    "TenPhong": "Phòng Lý Thuyết 4",
    "_id": "P04"
  },
{
    "MaPhong": "P05",
    "TenPhong": "Phòng Lý Thuyết 5",
    "_id": "P05"
  },
{
    "MaPhong": "P06",
    "TenPhong": "Phòng Thực Hành 6",
    "_id": "P06"
  },
{
    "MaPhong": "P07",
    "TenPhong": "Phòng Thực Hành 7",
    "_id": "P07"
  },
{
    "MaPhong": "P08",
    "TenPhong": "Phòng Thực Hành 8",
    "_id": "P08"
  },
{
    "MaPhong": "P09",
    "TenPhong": "Phòng Thực Hành 9",
    "_id": "P09"
  },
{
    "MaPhong": "P10",
    "TenPhong": "Phòng Thực Hành 10",
    "_id": "P10"
  },
{
    "MaPhong": "P11",
    "TenPhong": "Phòng Lab 11",
    "_id": "P11"
  },
{
    "MaPhong": "P12",
    "TenPhong": "Phòng Lab 12",
    "_id": "P12"
  },
{
    "MaPhong": "P13",
    "TenPhong": "Phòng Lab 13",
    "_id": "P13"
  },
{
    "MaPhong": "P14",
    "TenPhong": "Phòng Lab 14",
    "_id": "P14"
  },
{
    "MaPhong": "P15",
    "TenPhong": "Phòng Lab 15",
    "_id": "P15"
  },
{
    "MaPhong": "P16",
    "TenPhong": "Hội Trường 16",
    "_id": "P16"
  },
{
    "MaPhong": "P17",
    "TenPhong": "Hội Trường 17",
    "_id": "P17"
  },
{
    "MaPhong": "P18",
    "TenPhong": "Hội Trường 18",
    "_id": "P18"
  },
{
    "MaPhong": "P19",
    "TenPhong": "Hội Trường 19",
    "_id": "P19"
  },
{
    "MaPhong": "P20",
    "TenPhong": "Hội Trường 20",
    "_id": "P20"
  }
]);

//Thêm dự liệu TaiKhoan
db.TaiKhoan.insertMany([
{
    "TenDangNhap": "admin",
    "MatKhau": "123",
    "Quyen": "Admin",
    "MaNguoiDung": "NV01",
    "TrangThai": "Hoạt động",
    "TenHienThi": "Tony Stark",
    "_id": "admin"
  },
{
    "TenDangNhap": "GV03",
    "MatKhau": "123",
    "Quyen": "GiaoVien",
    "MaNguoiDung": "GV03",
    "TrangThai": "Hoạt động",
    "TenHienThi": "Người dùng hệ thống",
    "_id": "GV03"
  },
{
    "TenDangNhap": "GV06",
    "MatKhau": "123",
    "Quyen": "GiaoVien",
    "MaNguoiDung": "GV06",
    "TrangThai": "Hoạt động",
    "TenHienThi": "Người dùng hệ thống",
    "_id": "GV06"
  },
{
    "TenDangNhap": "HV01",
    "MatKhau": "123",
    "Quyen": "HocVien",
    "MaNguoiDung": "HV01",
    "TrangThai": "Hoạt động",
    "TenHienThi": "Người dùng hệ thống",
    "_id": "HV01"
  },
{
    "TenDangNhap": "HV02",
    "MatKhau": "123",
    "Quyen": "HocVien",
    "MaNguoiDung": "HV02",
    "TrangThai": "Hoạt động",
    "TenHienThi": "Người dùng hệ thống",
    "_id": "HV02"
  },
{
    "TenDangNhap": "HV05",
    "MatKhau": "123",
    "Quyen": "HocVien",
    "MaNguoiDung": "HV05",
    "TrangThai": "Hoạt động",
    "TenHienThi": "Người dùng hệ thống",
    "_id": "HV05"
  },
{
    "TenDangNhap": "HV06",
    "MatKhau": "123",
    "Quyen": "HocVien",
    "MaNguoiDung": "HV06",
    "TrangThai": "Hoạt động",
    "TenHienThi": "Người dùng hệ thống",
    "_id": "HV06"
  },
{
    "TenDangNhap": "HV08",
    "MatKhau": "123",
    "Quyen": "HocVien",
    "MaNguoiDung": "HV08",
    "TrangThai": "Hoạt động",
    "TenHienThi": "Người dùng hệ thống",
    "_id": "HV08"
  }
]);

//Thêm dự liệu ThanhToan
db.ThanhToan.insertMany([
{
    "Id": 1,
    "MaHV": "HV02",
    "SoTienDong": 100000.0,
    "GhiChu": "Chuyển khoản QR",
    "NgayDong": new Date("2025-12-29T17:47:59.940"),
    "_id": "1"
  }
]);






















/* ------------------------------------------------------------------
   Chuẩn hoá dữ liệu seed (idempotent, chạy sau khi insert):
   - Phòng học: bổ sung LoaiPhong / SucChua / TrangThai
   - Ghi danh: học phí = DonGia × SoBuoi của khoá học
   - Lớp học: cấu trúc lịch tuần ThuTrongTuan / GioBatDau / GioKetThuc
   Ghi chú: `php artisan center:demo` sẽ chuẩn hoá lại và bổ sung dữ liệu mẫu.
   ------------------------------------------------------------------ */
(function () {
    var typeMap = { 'Hội trường': 40, 'Lab': 16, 'Thực hành': 24, 'Lý thuyết': 30 };
    db.PhongHoc.find({}).forEach(function (room) {
        var name = String(room.TenPhong || '').toLowerCase();
        var type = name.indexOf('lab') >= 0 ? 'Lab'
            : (name.indexOf('thực hành') >= 0 ? 'Thực hành'
            : (name.indexOf('hội trường') >= 0 ? 'Hội trường' : 'Lý thuyết'));
        db.PhongHoc.updateOne({ _id: room._id }, {
            $set: {
                LoaiPhong: room.LoaiPhong || type,
                SucChua: room.SucChua || typeMap[type],
                TrangThai: room.TrangThai || 'Sẵn sàng'
            }
        });
    });

    var feeOfSkill = {};
    db.KyNang.find({}).forEach(function (skill) {
        feeOfSkill[skill.MaKyNang] = (skill.DonGia || 0) * (skill.SoBuoi || 0);
    });
    var feeOfClass = {};
    db.LopHoc.find({}).forEach(function (cls) {
        feeOfClass[cls.MaLop] = feeOfSkill[cls.MaKyNang] || 0;
    });
    db.DangKy.find({}).forEach(function (enroll) {
        var fee = feeOfClass[enroll.MaLop] || 0;
        var fix = {};
        if (fee > 0 && enroll.HocPhiLop !== fee) {
            fix.HocPhiLop = fee;
        }
        if (!enroll.HinhThucThanhToan) {
            fix.HinhThucThanhToan = 'Online';
        }
        if (Object.keys(fix).length) {
            db.DangKy.updateOne({ _id: enroll._id }, { $set: fix });
        }
    });

    var dayMap = { T2: 2, T3: 3, T4: 4, T5: 5, T6: 6, T7: 7, CN: 8 };
    var dayLabel = ['', '', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
    db.LopHoc.find({}).forEach(function (cls) {
        var days = [];
        (String(cls.Thu || '').match(/T[2-7]|CN/g) || []).forEach(function (token) {
            days.push(dayMap[token]);
        });
        if (!days.length) { days = [2]; }
        var start = '18:00';
        var end = '19:30';
        var time = String(cls.CaHoc || '').match(/(\d{2}:\d{2})\s*-\s*(\d{2}:\d{2})/);
        if (time) { start = time[1]; end = time[2]; }
        db.LopHoc.updateOne({ _id: cls._id }, {
            $set: {
                ThuTrongTuan: days,
                GioBatDau: start,
                GioKetThuc: end,
                Thu: days.map(function (d) { return dayLabel[d]; }).join(' · ') + ' · ' + start + '–' + end
            }
        });
    });
})();

