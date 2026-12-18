
// MATCH (n)
// DETACH DELETE n;
// Phần CREATE bên dưới là dữ liệu mẫu; chỉ chạy một lần trên database trống.


//====================THÊM DỮ LIỆU + TẠO NODE

// Thêm học viên

CREATE
(:HocVien {
    maHV: 'HV01',
    hoTen: 'Nguyễn Thanh Tùng (Sơn Tùng M-TP)',
    trangThai: 'Đang học'
}),
(:HocVien {
    maHV: 'HV02',
    hoTen: 'Huỳnh Trấn Thành',
    trangThai: 'Đang học'
}),
(:HocVien {
    maHV: 'HV03',
    hoTen: 'Phan Thị Mỹ Tâm',
    trangThai: 'Đang học'
}),
(:HocVien {
    maHV: 'HV04',
    hoTen: 'Lionel Messi',
    trangThai: 'Đang học'
}),
(:HocVien {
    maHV: 'HV05',
    hoTen: 'Cristiano Ronaldo',
    trangThai: 'Chờ xếp lớp'
}),
(:HocVien {
    maHV: 'HV06',
    hoTen: 'Nguyễn Việt Hoàng (MONO)',
    trangThai: 'Đang học'
}),
(:HocVien {
    maHV: 'HV07',
    hoTen: 'Trần Minh Hiếu (Hieuthuhai)',
    trangThai: 'Đang học'
}),
(:HocVien {
    maHV: 'HV08',
    hoTen: 'Phùng Thanh Độ (Độ Mixi)',
    trangThai: 'Đang học'
}),
(:HocVien {
    maHV: 'HV09',
    hoTen: 'Lê Dương Bảo Lâm',
    trangThai: 'Đang học'
}),
(:HocVien {
    maHV: 'HV10',
    hoTen: 'Nguyễn Thùy Chi (Chi Pu)',
    trangThai: 'Đang học'
});


// Thêm nhân sự

CREATE
(:NhanSu {
    maNS: 'GV01',
    hoTen: 'Taylor Swift',
    loaiNS: 'Giáo viên',
    chuyenNganh: 'Toán',
    trangThai: 'Đang làm việc'
}),
(:NhanSu {
    maNS: 'GV06',
    hoTen: 'Bill Gates',
    loaiNS: 'Giáo viên',
    chuyenNganh: 'Toán',
    trangThai: 'Đang làm việc'
}),
(:NhanSu {
    maNS: 'GV10',
    hoTen: 'Ada Lovelace',
    loaiNS: 'Giáo viên',
    chuyenNganh: 'Toán',
    trangThai: 'Đang làm việc'
}),
(:NhanSu {
    maNS: 'GV11',
    hoTen: 'Steve Jobs',
    loaiNS: 'Giáo viên',
    chuyenNganh: 'Toán',
    trangThai: 'Đang làm việc'
});


// Thêm chương trình học

CREATE
(:KyNang {
    maKyNang: 'KN01',
    tenKyNang: 'Giải toán bằng tiếng anh',
    chuyenNganh: 'Toán'
}),
(:KyNang {
    maKyNang: 'KN02',
    tenKyNang: 'Kỹ năng tư duy logic',
    chuyenNganh: 'Toán'
}),
(:KyNang {
    maKyNang: 'KN03',
    tenKyNang: 'Giải toán cơ bản',
    chuyenNganh: 'Toán'
}),
(:KyNang {
    maKyNang: 'KN04',
    tenKyNang: 'Sử dụng máy tính bỏ túi',
    chuyenNganh: 'Toán'
});


// Thêm phòng học

CREATE
(:PhongHoc {
    maPhong: 'P01',
    tenPhong: 'Phòng Lý Thuyết 1'
}),
(:PhongHoc {
    maPhong: 'P03',
    tenPhong: 'Phòng Lý Thuyết 3'
}),
(:PhongHoc {
    maPhong: 'P05',
    tenPhong: 'Phòng Lý Thuyết 5'
}),
(:PhongHoc {
    maPhong: 'P08',
    tenPhong: 'Phòng Thực Hành 8'
}),
(:PhongHoc {
    maPhong: 'P20',
    tenPhong: 'Hội Trường 20'
});


// Thêm lớp học

CREATE
(:LopHoc {
    maLop: 'TA01',
    tenLop: 'Toán Anh 01',
    trangThai: 'Đang tuyển sinh',
    maKyNang: 'KN01',
    maPhong: 'P08'
}),
(:LopHoc {
    maLop: 'TA02',
    tenLop: 'Toán Anh 02',
    trangThai: 'Đang học',
    maKyNang: 'KN01',
    maPhong: 'P20'
}),
(:LopHoc {
    maLop: 'TCB01',
    tenLop: 'Lớp cơ bản 01',
    trangThai: 'Đang học',
    maKyNang: 'KN03',
    maPhong: 'P01'
}),
(:LopHoc {
    maLop: 'TCB02',
    tenLop: 'Lớp cơ bản 02',
    trangThai: 'Đang tuyển sinh',
    maKyNang: 'KN03',
    maPhong: 'P03'
}),
(:LopHoc {
    maLop: 'MTBT01',
    tenLop: 'Máy tính bỏ túi 01',
    trangThai: 'Đang tuyển sinh',
    maKyNang: 'KN04',
    maPhong: 'P01'
}),
(:LopHoc {
    maLop: 'TDLG01',
    tenLop: 'Tư duy logic 01',
    trangThai: 'Đang học',
    maKyNang: 'KN02',
    maPhong: 'P05'
});


//==================TẠO QUAN HỆ

// Tạo quan hệ Chương trình học <-> Lớp học

MATCH
(k:KyNang {maKyNang: 'KN01'}),
(l:LopHoc {maLop: 'TA01'})
CREATE (k)-[:CO_LOP]->(l);

MATCH
(k:KyNang {maKyNang: 'KN01'}),
(l:LopHoc {maLop: 'TA02'})
CREATE (k)-[:CO_LOP]->(l);

MATCH
(k:KyNang {maKyNang: 'KN03'}),
(l:LopHoc {maLop: 'TCB01'})
CREATE (k)-[:CO_LOP]->(l);

MATCH
(k:KyNang {maKyNang: 'KN03'}),
(l:LopHoc {maLop: 'TCB02'})
CREATE (k)-[:CO_LOP]->(l);

MATCH
(k:KyNang {maKyNang: 'KN04'}),
(l:LopHoc {maLop: 'MTBT01'})
CREATE (k)-[:CO_LOP]->(l);

MATCH
(k:KyNang {maKyNang: 'KN02'}),
(l:LopHoc {maLop: 'TDLG01'})
CREATE (k)-[:CO_LOP]->(l);


// Tạo quan hệ Nhân sự <-> Lớp học

MATCH
(n:NhanSu {maNS: 'GV10'}),
(l:LopHoc {maLop: 'TA01'})
CREATE (n)-[:PHU_TRACH {vaiTro: 'Giáo viên phụ trách'}]->(l);

MATCH
(n:NhanSu {maNS: 'GV11'}),
(l:LopHoc {maLop: 'TA02'})
CREATE (n)-[:PHU_TRACH {vaiTro: 'Giáo viên phụ trách'}]->(l);

MATCH
(n:NhanSu {maNS: 'GV01'}),
(l:LopHoc {maLop: 'TCB01'})
CREATE (n)-[:PHU_TRACH {vaiTro: 'Giáo viên phụ trách'}]->(l);

MATCH
(n:NhanSu {maNS: 'GV01'}),
(l:LopHoc {maLop: 'TCB02'})
CREATE (n)-[:PHU_TRACH {vaiTro: 'Giáo viên phụ trách'}]->(l);

MATCH
(n:NhanSu {maNS: 'GV01'}),
(l:LopHoc {maLop: 'MTBT01'})
CREATE (n)-[:PHU_TRACH {vaiTro: 'Giáo viên phụ trách'}]->(l);

MATCH
(n:NhanSu {maNS: 'GV06'}),
(l:LopHoc {maLop: 'TDLG01'})
CREATE (n)-[:PHU_TRACH {vaiTro: 'Giáo viên phụ trách'}]->(l);


// Tạo quan hệ Lớp học <-> Phòng học

MATCH
(l:LopHoc {maLop: 'TA01'}),
(p:PhongHoc {maPhong: 'P08'})
CREATE (l)-[:SU_DUNG]->(p);

MATCH
(l:LopHoc {maLop: 'TA02'}),
(p:PhongHoc {maPhong: 'P20'})
CREATE (l)-[:SU_DUNG]->(p);

MATCH
(l:LopHoc {maLop: 'TCB01'}),
(p:PhongHoc {maPhong: 'P01'})
CREATE (l)-[:SU_DUNG]->(p);

MATCH
(l:LopHoc {maLop: 'TCB02'}),
(p:PhongHoc {maPhong: 'P03'})
CREATE (l)-[:SU_DUNG]->(p);

MATCH
(l:LopHoc {maLop: 'MTBT01'}),
(p:PhongHoc {maPhong: 'P01'})
CREATE (l)-[:SU_DUNG]->(p);

MATCH
(l:LopHoc {maLop: 'TDLG01'}),
(p:PhongHoc {maPhong: 'P05'})
CREATE (l)-[:SU_DUNG]->(p);


// Tạo quan hệ Học viên <-> Lớp học

MATCH
(h:HocVien {maHV: 'HV02'}),
(l:LopHoc {maLop: 'TA01'})
CREATE (h)-[:DANG_KY {
    maDangKy: 13,
    ngayDangKy: date('2025-12-26')
}]->(l);

MATCH
(h:HocVien {maHV: 'HV03'}),
(l:LopHoc {maLop: 'TA02'})
CREATE (h)-[:DANG_KY {
    maDangKy: 14,
    ngayDangKy: date('2025-12-28')
}]->(l);

MATCH
(h:HocVien {maHV: 'HV01'}),
(l:LopHoc {maLop: 'TA01'})
CREATE (h)-[:DANG_KY {
    maDangKy: 16,
    ngayDangKy: date('2025-12-28')
}]->(l);

MATCH
(h:HocVien {maHV: 'HV01'}),
(l:LopHoc {maLop: 'TCB01'})
CREATE (h)-[:DANG_KY {
    maDangKy: 17,
    ngayDangKy: date('2025-12-28')
}]->(l);

MATCH
(h:HocVien {maHV: 'HV10'}),
(l:LopHoc {maLop: 'TCB01'})
CREATE (h)-[:DANG_KY {
    maDangKy: 18,
    ngayDangKy: date('2025-12-28')
}]->(l);

MATCH
(h:HocVien {maHV: 'HV09'}),
(l:LopHoc {maLop: 'TDLG01'})
CREATE (h)-[:DANG_KY {
    maDangKy: 20,
    ngayDangKy: date('2025-12-29')
}]->(l);

MATCH
(h:HocVien {maHV: 'HV08'}),
(l:LopHoc {maLop: 'TCB01'})
CREATE (h)-[:DANG_KY {
    maDangKy: 21,
    ngayDangKy: date('2025-12-29')
}]->(l);

MATCH
(h:HocVien {maHV: 'HV10'}),
(l:LopHoc {maLop: 'TA01'})
CREATE (h)-[:DANG_KY {
    maDangKy: 22,
    ngayDangKy: date('2025-12-29')
}]->(l);

MATCH
(h:HocVien {maHV: 'HV08'}),
(l:LopHoc {maLop: 'TA01'})
CREATE (h)-[:DANG_KY {
    maDangKy: 23,
    ngayDangKy: date('2025-12-29')
}]->(l);

MATCH
(h:HocVien {maHV: 'HV07'}),
(l:LopHoc {maLop: 'TA02'})
CREATE (h)-[:DANG_KY {
    maDangKy: 24,
    ngayDangKy: date('2025-12-29')
}]->(l);

MATCH
(h:HocVien {maHV: 'HV06'}),
(l:LopHoc {maLop: 'MTBT01'})
CREATE (h)-[:DANG_KY {
    maDangKy: 25,
    ngayDangKy: date('2025-12-29')
}]->(l);

MATCH
(h:HocVien {maHV: 'HV04'}),
(l:LopHoc {maLop: 'TA01'})
CREATE (h)-[:DANG_KY {
    maDangKy: 26,
    ngayDangKy: date('2025-12-29')
}]->(l);

MATCH
(h:HocVien {maHV: 'HV02'}),
(l:LopHoc {maLop: 'TDLG01'})
CREATE (h)-[:DANG_KY {
    maDangKy: 27,
    ngayDangKy: date('2025-12-30')
}]->(l);


// Tạo quan hệ Học viên <-> Kết quả học tập

MATCH
(h:HocVien {maHV: 'HV01'}),
(l:LopHoc {maLop: 'TA01'})
CREATE (h)-[:CO_KET_QUA {
    diemTongKet: 0.0
}]->(l);

MATCH
(h:HocVien {maHV: 'HV02'}),
(l:LopHoc {maLop: 'TA01'})
CREATE (h)-[:CO_KET_QUA {
    diemTongKet: 1.67
}]->(l);

MATCH
(h:HocVien {maHV: 'HV03'}),
(l:LopHoc {maLop: 'TA02'})
CREATE (h)-[:CO_KET_QUA {
    diemTongKet: 6.33
}]->(l);

MATCH
(h:HocVien {maHV: 'HV04'}),
(l:LopHoc {maLop: 'TA01'})
CREATE (h)-[:CO_KET_QUA {
    diemTongKet: 0.0
}]->(l);

MATCH
(h:HocVien {maHV: 'HV06'}),
(l:LopHoc {maLop: 'MTBT01'})
CREATE (h)-[:CO_KET_QUA {
    diemTongKet: 0.0
}]->(l);

MATCH
(h:HocVien {maHV: 'HV08'}),
(l:LopHoc {maLop: 'TCB01'})
CREATE (h)-[:CO_KET_QUA {
    diemTongKet: 0.0
}]->(l);

MATCH
(h:HocVien {maHV: 'HV10'}),
(l:LopHoc {maLop: 'TCB01'})
CREATE (h)-[:CO_KET_QUA {
    diemTongKet: 0.0
}]->(l);


//==================KIỂM TRA NODE

MATCH (h:HocVien)
RETURN h;

MATCH (n:NhanSu)
RETURN n;

MATCH (k:KyNang)
RETURN k;

MATCH (p:PhongHoc)
RETURN p;

MATCH (l:LopHoc)
RETURN l;

MATCH (n)
RETURN n;


//==================KIỂM TRA QUAN HỆ

MATCH (k:KyNang)-[r:CO_LOP]->(l:LopHoc)
RETURN k, r, l;

MATCH (n:NhanSu)-[r:PHU_TRACH]->(l:LopHoc)
RETURN n, r, l;

MATCH (l:LopHoc)-[r:SU_DUNG]->(p:PhongHoc)
RETURN l, r, p;

MATCH (h:HocVien)-[r:DANG_KY]->(l:LopHoc)
RETURN h, r, l;

MATCH (h:HocVien)-[r:CO_KET_QUA]->(l:LopHoc)
RETURN h, r, l;