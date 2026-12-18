-- Khởi tạo Cassandra cho website. Không xóa bảng/dữ liệu đang có.
CREATE KEYSPACE IF NOT EXISTS quanlytrungtam
WITH replication = {'class': 'SimpleStrategy', 'replication_factor': 1};
USE quanlytrungtam;



-------------------------------------------------------------
-- Không dùng DROP TABLE trong script khởi tạo để tránh mất dữ liệu.
-------------------------------------------------------------
--Tạo bảng điểm danh - lớp theo ngày
CREATE TABLE IF NOT EXISTS diem_danh_theo_lop (
    ma_lop text,
    ngay_diem_danh date,
    ma_hv text,
    co_mat boolean,
    ly_do text,
    PRIMARY KEY ((ma_lop, ngay_diem_danh), ma_hv)
) WITH CLUSTERING ORDER BY (ma_hv ASC);

-----
--Tạo bảng điểm - theo học viên
CREATE TABLE IF NOT EXISTS ket_qua_theo_hoc_vien (
    ma_hv text,
    ma_lop text,
    diem_15p1 double,
    diem_15p2 double,
    diem_giua_ky double,
    diem_cuoi_ky double,
    diem_tong_ket double,
    ghi_chu text,
    PRIMARY KEY ((ma_hv), ma_lop)
);

-----
--Tạo bảng điểm - theo lớp
CREATE TABLE IF NOT EXISTS ket_qua_theo_lop (
    ma_lop text,
    ma_hv text,
    diem_15p1 double,
    diem_15p2 double,
    diem_giua_ky double,
    diem_cuoi_ky double,
    diem_tong_ket double,
    ghi_chu text,
    PRIMARY KEY ((ma_lop), ma_hv)
);

-----------------------------------------------------
-- Điểm danh - theo học viên (phục vụ trang "lịch sử điểm danh của tôi")
CREATE TABLE IF NOT EXISTS diem_danh_theo_hoc_vien (
    ma_hv text,
    ma_lop text,
    ngay_diem_danh date,
    co_mat boolean,
    ly_do text,
    PRIMARY KEY ((ma_hv), ma_lop, ngay_diem_danh)
) WITH CLUSTERING ORDER BY (ma_lop ASC, ngay_diem_danh DESC);


------------------------------------------
---Điểm danh lớp theo ngày
INSERT INTO diem_danh_theo_lop
(ma_lop, ngay_diem_danh, ma_hv, co_mat, ly_do)
VALUES ('TA01', '2025-12-29', 'HV02', true, '');

INSERT INTO diem_danh_theo_lop
(ma_lop, ngay_diem_danh, ma_hv, co_mat, ly_do)
VALUES ('TA01', '2025-12-29', 'HV10', false, 'mệt');

INSERT INTO diem_danh_theo_lop
(ma_lop, ngay_diem_danh, ma_hv, co_mat, ly_do)
VALUES ('TA02', '2025-12-26', 'HV03', true, '');

INSERT INTO diem_danh_theo_lop
(ma_lop, ngay_diem_danh, ma_hv, co_mat, ly_do)
VALUES ('TCB01', '2025-12-26', 'HV01', true, '');

INSERT INTO diem_danh_theo_lop
(ma_lop, ngay_diem_danh, ma_hv, co_mat, ly_do)
VALUES ('TCB01', '2025-12-26', 'HV08', true, '');

INSERT INTO diem_danh_theo_lop
(ma_lop, ngay_diem_danh, ma_hv, co_mat, ly_do)
VALUES ('MTBT01', '2025-12-26', 'HV06', true, '');

INSERT INTO diem_danh_theo_lop
(ma_lop, ngay_diem_danh, ma_hv, co_mat, ly_do)
VALUES ('TA01', '2025-12-26', 'HV04', false, 'ốm');

---Điểm danh học viên (bảng đọc ngược - luôn ghi song song với bảng trên)
INSERT INTO diem_danh_theo_hoc_vien
(ma_hv, ma_lop, ngay_diem_danh, co_mat, ly_do)
VALUES ('HV02', 'TA01', '2025-12-29', true, '');

INSERT INTO diem_danh_theo_hoc_vien
(ma_hv, ma_lop, ngay_diem_danh, co_mat, ly_do)
VALUES ('HV10', 'TA01', '2025-12-29', false, 'mệt');

INSERT INTO diem_danh_theo_hoc_vien
(ma_hv, ma_lop, ngay_diem_danh, co_mat, ly_do)
VALUES ('HV03', 'TA02', '2025-12-26', true, '');

INSERT INTO diem_danh_theo_hoc_vien
(ma_hv, ma_lop, ngay_diem_danh, co_mat, ly_do)
VALUES ('HV01', 'TCB01', '2025-12-26', true, '');

INSERT INTO diem_danh_theo_hoc_vien
(ma_hv, ma_lop, ngay_diem_danh, co_mat, ly_do)
VALUES ('HV08', 'TCB01', '2025-12-26', true, '');

INSERT INTO diem_danh_theo_hoc_vien
(ma_hv, ma_lop, ngay_diem_danh, co_mat, ly_do)
VALUES ('HV06', 'MTBT01', '2025-12-26', true, '');

INSERT INTO diem_danh_theo_hoc_vien
(ma_hv, ma_lop, ngay_diem_danh, co_mat, ly_do)
VALUES ('HV04', 'TA01', '2025-12-26', false, 'ốm');

---Điểm học viên
INSERT INTO ket_qua_theo_hoc_vien
(ma_hv, ma_lop, diem_15p1, diem_15p2,
 diem_giua_ky, diem_cuoi_ky, diem_tong_ket, ghi_chu)
VALUES ('HV01', 'TA01', 0, 0, 0, 0, 0, '');

INSERT INTO ket_qua_theo_hoc_vien
(ma_hv, ma_lop, diem_15p1, diem_15p2,
 diem_giua_ky, diem_cuoi_ky, diem_tong_ket, ghi_chu)
VALUES ('HV02', 'TA01', 10, 0, 0, 0, 1.67, '');

INSERT INTO ket_qua_theo_hoc_vien
(ma_hv, ma_lop, diem_15p1, diem_15p2,
 diem_giua_ky, diem_cuoi_ky, diem_tong_ket, ghi_chu)
VALUES ('HV03', 'TA02', 10, 4, 5, 6, 6.33, '');

INSERT INTO ket_qua_theo_hoc_vien
(ma_hv, ma_lop, diem_15p1, diem_15p2,
 diem_giua_ky, diem_cuoi_ky, diem_tong_ket, ghi_chu)
VALUES ('HV04', 'TA01', 0, 0, 0, 0, 0, '');

INSERT INTO ket_qua_theo_hoc_vien
(ma_hv, ma_lop, diem_15p1, diem_15p2,
 diem_giua_ky, diem_cuoi_ky, diem_tong_ket, ghi_chu)
VALUES ('HV06', 'MTBT01', 0, 0, 0, 0, 0, '');

INSERT INTO ket_qua_theo_hoc_vien
(ma_hv, ma_lop, diem_15p1, diem_15p2,
 diem_giua_ky, diem_cuoi_ky, diem_tong_ket, ghi_chu)
VALUES ('HV08', 'TCB01', 0, 0, 0, 0, 0, '');

INSERT INTO ket_qua_theo_hoc_vien
(ma_hv, ma_lop, diem_15p1, diem_15p2,
 diem_giua_ky, diem_cuoi_ky, diem_tong_ket, ghi_chu)
VALUES ('HV10', 'TCB01', 0, 0, 0, 0, 0, '');

---Điểm theo lớp
INSERT INTO ket_qua_theo_lop
(ma_lop, ma_hv, diem_15p1, diem_15p2,
 diem_giua_ky, diem_cuoi_ky, diem_tong_ket, ghi_chu)
VALUES ('TA01', 'HV01', 0, 0, 0, 0, 0, '');

INSERT INTO ket_qua_theo_lop
(ma_lop, ma_hv, diem_15p1, diem_15p2,
 diem_giua_ky, diem_cuoi_ky, diem_tong_ket, ghi_chu)
VALUES ('TA01', 'HV02', 10, 0, 0, 0, 1.67, '');

INSERT INTO ket_qua_theo_lop
(ma_lop, ma_hv, diem_15p1, diem_15p2,
 diem_giua_ky, diem_cuoi_ky, diem_tong_ket, ghi_chu)
VALUES ('TA02', 'HV03', 10, 4, 5, 6, 6.33, '');

INSERT INTO ket_qua_theo_lop
(ma_lop, ma_hv, diem_15p1, diem_15p2,
 diem_giua_ky, diem_cuoi_ky, diem_tong_ket, ghi_chu)
VALUES ('TA01', 'HV04', 0, 0, 0, 0, 0, '');

INSERT INTO ket_qua_theo_lop
(ma_lop, ma_hv, diem_15p1, diem_15p2,
 diem_giua_ky, diem_cuoi_ky, diem_tong_ket, ghi_chu)
VALUES ('MTBT01', 'HV06', 0, 0, 0, 0, 0, '');

INSERT INTO ket_qua_theo_lop
(ma_lop, ma_hv, diem_15p1, diem_15p2,
 diem_giua_ky, diem_cuoi_ky, diem_tong_ket, ghi_chu)
VALUES ('TCB01', 'HV08', 0, 0, 0, 0, 0, '');

INSERT INTO ket_qua_theo_lop
(ma_lop, ma_hv, diem_15p1, diem_15p2,
 diem_giua_ky, diem_cuoi_ky, diem_tong_ket, ghi_chu)
VALUES ('TCB01', 'HV10', 0, 0, 0, 0, 0, '');


--------------------------------------------------

SELECT * FROM diem_danh_theo_lop;

SELECT * FROM ket_qua_theo_hoc_vien;

SELECT * FROM ket_qua_theo_lop;








