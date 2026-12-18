<?php
namespace App\Services;

use App\Mail\CenterNotification;
use App\Repositories\{Graph, Keys, Mongo, Wide};
use App\Support\Display;
use App\Support\VietQr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use MongoDB\BSON\Regex;

class Center
{
    public const ROLES = ['Admin' => 'Quản trị viên', 'GiaoVien' => 'Giáo viên', 'HocVien' => 'Học viên'];

    /** Giới hạn gửi email đồng bộ mỗi lần để tránh chặn request quá lâu. */
    private const MAX_EMAIL_RECIPIENTS = 200;

    /** Vòng đời đơn đăng ký khoá học do học viên tự gửi. */
    public const COURSE_REG_STATUSES = ['Chờ xếp lớp', 'Đã xếp lớp', 'Từ chối', 'Đã huỷ'];

    /** Yêu cầu đổi ca / nhờ thay giáo viên do giáo viên gửi quản trị viên. */
    public const SCHEDULE_REQUEST_TYPES = ['Đổi ca', 'Thay giáo viên'];
    public const SCHEDULE_REQUEST_STATUSES = ['Chờ GV nhận', 'Chờ duyệt', 'Đã duyệt', 'Từ chối', 'Đã huỷ'];


    /** Nhãn + kiểu dữ liệu cho từng collection (nguồn duy nhất cho form/list/validate). */
    public const META = [
        'HocVien' => [
            'label' => 'Học viên', 'key' => 'MaHV', 'prefix' => 'HV', 'status' => 'TrangThai',
            'search' => ['MaHV', 'HoTen', 'SDT', 'Email'],
            'fields' => [
                'MaHV' => ['Mã học viên', 'text', 'req'],
                'HoTen' => ['Họ và tên', 'text', 'req'],
                'NgaySinh' => ['Ngày sinh', 'date'],
                'GioiTinh' => ['Giới tính', 'select', ['Nam', 'Nữ', 'Khác']],
                'SDT' => ['Số điện thoại', 'tel', 'req'],
                'SDTPhuHuynh' => ['SĐT phụ huynh', 'tel'],
                'Email' => ['Email', 'email'],
                'DiaChi' => ['Địa chỉ', 'text'],
                'NgayGiaNhap' => ['Ngày gia nhập', 'date'],
                'NgayBaoLuu' => ['Ngày bắt đầu bảo lưu', 'date'],
                'NgayKetThucBaoLuu' => ['Ngày kết thúc bảo lưu', 'readonly'],
                'TrangThai' => ['Trạng thái', 'select', ['Đang học', 'Chờ xếp lớp', 'Bảo lưu', 'Đã nghỉ']],
            ],
        ],
        'NhanSu' => [
            'label' => 'Nhân sự', 'key' => 'MaNS', 'prefix' => 'GV', 'status' => 'TrangThai',
            'search' => ['MaNS', 'HoTen', 'SDT', 'Email'],
            'fields' => [
                'MaNS' => ['Mã nhân sự', 'text', 'req'],
                'HoTen' => ['Họ và tên', 'text', 'req'],
                'LoaiNS' => ['Loại nhân sự', 'select', ['Giáo viên', 'Nhân viên']],
                'ChuyenNganh' => ['Chuyên ngành', 'text'],
                'NgaySinh' => ['Ngày sinh', 'date'],
                'SDT' => ['Số điện thoại', 'tel', 'req'],
                'Email' => ['Email', 'email'],
                'ThuLaoBuoi' => ['Thù lao / buổi', 'money'],
                'TrangThai' => ['Trạng thái', 'select', ['Đang làm việc', 'Tạm nghỉ', 'Đã nghỉ']],
            ],
        ],
        'KyNang' => [
            'label' => 'Khóa học', 'key' => 'MaKyNang', 'prefix' => 'KN', 'status' => 'TrangThai',
            'search' => ['MaKyNang', 'TenKyNang', 'ChuyenNganh'],
            'fields' => [
                'MaKyNang' => ['Mã khóa học', 'text', 'req'],
                'TenKyNang' => ['Tên khóa học', 'text', 'req'],
                'ChuyenNganh' => ['Chuyên ngành', 'text'],
                'HinhThuc' => ['Hình thức', 'select', ['Offline', 'Online', 'Hybrid']],
                'SoBuoi' => ['Số buổi', 'number'],
                'DonGia' => ['Đơn giá / buổi', 'money'],
                'MoTa' => ['Mô tả', 'textarea'],
                'TrangThai' => ['Trạng thái', 'select', ['Hoạt động', 'Ngừng']],
            ],
        ],
        'PhongHoc' => [
            'label' => 'Phòng học', 'key' => 'MaPhong', 'prefix' => 'P', 'status' => 'TrangThai',
            'search' => ['MaPhong', 'TenPhong', 'LoaiPhong'],
            'fields' => [
                'MaPhong' => ['Mã phòng', 'text', 'req'],
                'TenPhong' => ['Tên phòng', 'text', 'req'],
                'LoaiPhong' => ['Loại phòng', 'select', ['Lý thuyết', 'Thực hành', 'Lab', 'Hội trường']],
                'SucChua' => ['Sức chứa', 'number'],
                'TrangThai' => ['Trạng thái', 'select', ['Sẵn sàng', 'Bảo trì', 'Ngừng dùng']],
            ],
        ],
        'LopHoc' => [
            'label' => 'Lớp học', 'key' => 'MaLop', 'prefix' => 'LH', 'status' => 'TrangThai',
            'search' => ['MaLop', 'TenLop'],
            'fields' => [
                'MaLop' => ['Mã lớp', 'text', 'req'],
                'TenLop' => ['Tên lớp', 'text', 'req'],
                'MaKyNang' => ['Khóa học', 'ref:KyNang', 'req'],
                'MaGiaoVien' => ['Giáo viên', 'ref:NhanSu', 'req'],
                'MaPhong' => ['Phòng học', 'ref:PhongHoc', 'req'],
                'ThuTrongTuan' => ['Lịch học', 'multi', 'req'],
                'GioBatDau' => ['Giờ bắt đầu', 'time', 'req'],
                'GioKetThuc' => ['Giờ kết thúc', 'time', 'req'],
                'NgayBatDau' => ['Ngày khai giảng', 'date', 'req'],
                'NgayKetThuc' => ['Ngày kết thúc', 'date'],
                'SiSoToiDa' => ['Sĩ số tối đa', 'number', 'req'],
                'TrangThai' => ['Trạng thái', 'select', ['Đang tuyển sinh', 'Đang học', 'Tạm dừng', 'Đã kết thúc']],
            ],
        ],
        'BuoiHoc' => [
            'label' => 'Buổi học', 'key' => 'MaBuoi', 'prefix' => 'BH', 'status' => 'TrangThai',
            'search' => ['MaBuoi', 'MaLop', 'MaGiaoVien', 'GhiChu'],
            'fields' => [
                'MaBuoi' => ['Mã buổi', 'text', 'req'],
                'MaLop' => ['Lớp học', 'ref:LopHoc', 'req'],
                'Ngay' => ['Ngày học', 'date', 'req'],
                'GioBatDau' => ['Giờ bắt đầu', 'time', 'req'],
                'GioKetThuc' => ['Giờ kết thúc', 'time', 'req'],
                'MaPhong' => ['Phòng học', 'ref:PhongHoc'],
                'MaGiaoVien' => ['Giáo viên dạy', 'ref:NhanSu', 'req'],
                'LoaiBuoi' => ['Loại buổi', 'select', ['Thường', 'Dạy bù', 'Dạy thay', 'Đổi phòng']],
                'MaBuoiGoc' => ['Buổi gốc', 'text'],
                'MaGiaoVienGoc' => ['GV gốc', 'ref:NhanSu'],
                'TrangThai' => ['Trạng thái', 'select', ['Dự kiến', 'Đã dạy', 'Đã huỷ']],
                'GhiChu' => ['Ghi chú', 'textarea'],
            ],
        ],
        'DangKy' => [
            'label' => 'Ghi danh', 'key' => 'MaDangKy', 'prefix' => 'DK', 'status' => 'TrangThai',
            'search' => ['MaDangKy', 'MaHV', 'MaLop'],
            'fields' => [
                'MaDangKy' => ['Mã đăng ký', 'text', 'req'],
                'MaHV' => ['Học viên', 'ref:HocVien', 'req'],
                'MaLop' => ['Lớp học', 'ref:LopHoc', 'req'],
                'NgayDangKy' => ['Ngày đăng ký', 'date'],
                'HocPhiLop' => ['Học phí', 'money'],
                'HinhThucThanhToan' => ['Hình thức thanh toán', 'select', ['Online', 'Trực tiếp']],
                'TrangThai' => ['Trạng thái', 'select', ['Đang học', 'Bảo lưu', 'Đã hoàn thành', 'Đã huỷ']],
            ],
        ],
        'ThanhToan' => [
            'label' => 'Học phí', 'key' => 'Id', 'prefix' => 'PT', 'status' => 'TrangThai',
            'search' => ['Id', 'MaHV', 'GhiChu'],
            'fields' => [
                'Id' => ['Mã phiếu thu', 'text', 'req'],
                'MaDangKy' => ['Đăng ký', 'ref:DangKy', 'req'],
                'MaHV' => ['Học viên', 'readonly'],
                'SoTienDong' => ['Số tiền', 'money', 'req'],
                'HinhThuc' => ['Hình thức', 'select', ['Tiền mặt', 'Chuyển khoản', 'QR', 'Thẻ']],
                'NgayDong' => ['Ngày thu', 'date'],
                'GhiChu' => ['Ghi chú', 'text'],
            ],
        ],
        'TaiKhoan' => [
            'label' => 'Tài khoản', 'key' => 'TenDangNhap', 'prefix' => 'TK', 'status' => 'TrangThai',
            'search' => ['TenDangNhap', 'TenHienThi', 'MaNguoiDung'],
            'fields' => [
                'TenDangNhap' => ['Tên đăng nhập', 'text', 'req'],
                'TenHienThi' => ['Tên hiển thị', 'text', 'req'],
                'Quyen' => ['Quyền', 'select', ['Admin', 'GiaoVien', 'HocVien']],
                'MaNguoiDung' => ['Mã người dùng', 'text'],
                'TrangThai' => ['Trạng thái', 'select', ['Hoạt động', 'Khoá']],
            ],
        ],
    ];

    /** Thẻ vai trò ở đầu sidebar: nhãn, khẩu hiệu, monogram, màu nhấn (slug dùng cho class CSS). */
    public const ROLE_CARD = [
        'Admin' => ['label' => 'Quản trị viên', 'tagline' => 'Quản trị trung tâm', 'tone' => 'ok', 'slug' => 'admin', 'mark' => 'QT'],
        'GiaoVien' => ['label' => 'Giáo viên', 'tagline' => 'Không gian giảng dạy', 'tone' => 'good', 'slug' => 'teacher', 'mark' => 'GV'],
        'HocVien' => ['label' => 'Học viên', 'tagline' => 'Không gian học tập', 'tone' => 'warn', 'slug' => 'student', 'mark' => 'HV'],
    ];

    /**
     * Cây menu 3 cấp riêng cho từng vai trò: nhóm → mục → mục con.
     * Mục không phục vụ vai trò nào thì không khai báo (khác với ẩn bằng CSS).
     * 'badge' là khoá số liệu trong navBadges(); 'children' là mục con (lọc sẵn).
     */
    public const NAV = [
        'Admin' => [
            ['label' => 'Tổng quan', 'hint' => 'Toàn trung tâm', 'items' => [
                ['label' => 'Bảng điều khiển', 'url' => '/', 'hint' => 'KPI · doanh thu · công nợ'],
            ]],
            ['label' => 'Đào tạo', 'hint' => 'Hồ sơ & tuyển sinh', 'items' => [
                ['label' => 'Học viên', 'url' => '/data/HocVien', 'badge' => 'hocVien', 'children' => [
                    ['label' => 'Đang học', 'url' => '/data/HocVien?tt=Đang%20học'],
                    ['label' => 'Chờ xếp lớp', 'url' => '/data/HocVien?tt=Chờ%20xếp%20lớp'],
                    ['label' => 'Bảo lưu', 'url' => '/data/HocVien?tt=Bảo%20lưu'],
                    ['label' => 'Đã nghỉ', 'url' => '/data/HocVien?tt=Đã%20nghỉ'],
                ]],
                ['label' => 'Lớp học', 'url' => '/data/LopHoc', 'children' => [
                    ['label' => 'Đang tuyển sinh', 'url' => '/data/LopHoc?tt=Đang%20tuyển%20sinh'],
                    ['label' => 'Đang học', 'url' => '/data/LopHoc?tt=Đang%20học'],
                    ['label' => 'Đã kết thúc', 'url' => '/data/LopHoc?tt=Đã%20kết%20thúc'],
                ]],
                ['label' => 'Ghi danh', 'url' => '/data/DangKy', 'all' => 'Tất cả phiếu ghi danh', 'children' => [
                    ['label' => 'Tạo phiếu ghi danh', 'url' => '/enrollment'],
                ]],
                ['label' => 'Đơn đăng ký khoá', 'url' => '/enrollment/requests', 'badge' => 'donKhoa', 'all' => 'Tất cả đơn đăng ký', 'children' => [
                    ['label' => 'Chờ xếp lớp', 'url' => '/enrollment/requests?tt=Chờ%20xếp%20lớp'],
                    ['label' => 'Đã xếp lớp', 'url' => '/enrollment/requests?tt=Đã%20xếp%20lớp'],
                ]],
                ['label' => 'Khóa học', 'url' => '/data/KyNang'],
            ]],
            ['label' => 'Học vụ', 'hint' => 'Lịch học, điểm danh & kết quả', 'items' => [
                ['label' => 'Thời khóa biểu', 'url' => '/academic/schedule'],
                ['label' => 'Buổi học & đổi lịch', 'url' => '/schedule', 'hint' => 'Huỷ · dạy bù · dạy thay', 'all' => 'Sổ buổi học', 'children' => [
                    ['label' => 'Buổi dự kiến', 'url' => '/schedule?tt=Dự%20kiến'],
                    ['label' => 'Đã huỷ', 'url' => '/schedule?tt=Đã%20huỷ'],
                    ['label' => 'Dữ liệu buổi học (chỉ xem)', 'url' => '/data/BuoiHoc'],
                ]],
                ['label' => 'Tải giảng dạy', 'url' => '/workload', 'hint' => 'Giờ dạy & gợi ý phân công'],
                ['label' => 'Bảng công giáo viên', 'url' => '/timesheet'],
                ['label' => 'Yêu cầu đổi ca', 'url' => '/schedule/requests', 'badge' => 'yeuCau', 'hint' => 'GV gửi · chờ duyệt'],
                ['label' => 'Điểm danh', 'url' => '/academic/attendance'],
                ['label' => 'Kết quả học tập', 'url' => '/academic/grades'],
                ['label' => 'Lịch sử học vụ', 'url' => '/academic/history', 'hint' => 'Học bạ · chuyên cần · công nợ'],
            ]],
            ['label' => 'Tài chính', 'hint' => 'Học phí & sổ quỹ', 'items' => [
                ['label' => 'Học phí & công nợ', 'url' => '/finance', 'badge' => 'congNo', 'all' => 'Tất cả phiếu học phí', 'children' => [
                    ['label' => 'Chỉ phiếu còn nợ', 'url' => '/finance?debt=1'],
                    ['label' => 'Tạo phiếu thu theo tháng', 'url' => '/finance?billing=1#tao-phieu-thu'],
                    ['label' => 'Phiếu thu', 'url' => '/data/ThanhToan'],
                ]],
            ]],
            ['label' => 'Nhân sự & cơ sở', 'hint' => 'Danh mục dùng chung', 'items' => [
                ['label' => 'Nhân sự', 'url' => '/data/NhanSu', 'children' => [
                    ['label' => 'Đang làm việc', 'url' => '/data/NhanSu?tt=Đang%20làm%20việc'],
                    ['label' => 'Tạm nghỉ', 'url' => '/data/NhanSu?tt=Tạm%20nghỉ'],
                ]],
                ['label' => 'Phòng học', 'url' => '/data/PhongHoc', 'children' => [
                    ['label' => 'Sẵn sàng', 'url' => '/data/PhongHoc?tt=Sẵn%20sàng'],
                    ['label' => 'Bảo trì', 'url' => '/data/PhongHoc?tt=Bảo%20trì'],
                ]],
            ]],
            ['label' => 'Quản trị hệ thống', 'hint' => 'Chỉ Admin', 'items' => [
                ['label' => 'Tài khoản', 'url' => '/accounts', 'badge' => 'taiKhoanKhoa', 'children' => [
                    ['label' => 'Quản trị viên', 'url' => '/accounts?role=Admin'],
                    ['label' => 'Giáo viên', 'url' => '/accounts?role=GiaoVien'],
                    ['label' => 'Học viên', 'url' => '/accounts?role=HocVien'],
                ]],
                ['label' => 'Gửi thông báo', 'url' => '/notifications/send', 'hint' => 'Theo vai trò · lớp · tài khoản'],
                ['label' => 'Nhật ký kiểm toán', 'url' => '/audit', 'hint' => 'Mọi thao tác ghi dữ liệu'],
                ['label' => 'Tình trạng dữ liệu', 'url' => '/health', 'badge' => 'sync'],
                ['label' => 'Mạng lưới học tập', 'url' => '/graph'],
                ['label' => 'Hồ sơ & mật khẩu', 'url' => '/profile'],
            ]],
        ],
        'GiaoVien' => [
            ['label' => 'Hôm nay', 'hint' => 'Lịch dạy của tôi', 'items' => [
                ['label' => 'Bảng điều khiển', 'url' => '/', 'hint' => 'Lịch dạy · lớp phụ trách'],
            ]],
            ['label' => 'Lớp tôi dạy', 'hint' => 'Chỉ lớp phụ trách', 'items' => [
                ['label' => 'Lớp phụ trách', 'url' => '/data/LopHoc', 'badge' => 'lop', 'all' => 'Tất cả lớp của tôi', 'children' => [
                    ['label' => 'Đang học', 'url' => '/data/LopHoc?tt=Đang%20học'],
                    ['label' => 'Đã kết thúc', 'url' => '/data/LopHoc?tt=Đã%20kết%20thúc'],
                ]],
                ['label' => 'Học viên lớp tôi', 'url' => '/data/HocVien'],
                ['label' => 'Ghi danh lớp tôi', 'url' => '/data/DangKy', 'badge' => 'ghiDanh'],
            ]],
            ['label' => 'Giảng dạy', 'hint' => 'Lịch dạy, điểm danh & sổ điểm', 'items' => [
                ['label' => 'Thời khóa biểu tuần', 'url' => '/academic/schedule'],
                ['label' => 'Điểm danh buổi học', 'url' => '/academic/attendance'],
                ['label' => 'Sổ điểm lớp tôi', 'url' => '/academic/grades'],
                ['label' => 'Lịch sử học vụ', 'url' => '/academic/history', 'hint' => 'Học bạ học viên lớp tôi'],
                ['label' => 'Bảng công của tôi', 'url' => '/timesheet'],
                ['label' => 'Yêu cầu đổi ca', 'url' => '/schedule/requests', 'badge' => 'choNhan', 'hint' => 'Gửi đổi ca · nhận dạy thay'],
            ]],
            ['label' => 'Tra cứu', 'hint' => 'Dùng khi cần', 'items' => [
                ['label' => 'Khóa học', 'url' => '/data/KyNang'],
                ['label' => 'Mạng lưới lớp tôi', 'url' => '/graph'],
                ['label' => 'Hồ sơ & mật khẩu', 'url' => '/profile'],
            ]],
        ],
        'HocVien' => [
            ['label' => 'Của tôi', 'hint' => 'Học tập cá nhân', 'items' => [
                ['label' => 'Tổng quan của tôi', 'url' => '/', 'hint' => 'Lớp · điểm TB · nợ học phí'],
                ['label' => 'Khóa học & đăng ký', 'url' => '/courses', 'badge' => 'donKhoa', 'hint' => 'Danh mục khoá · đơn của tôi'],
                ['label' => 'Lớp của tôi', 'url' => '/data/LopHoc', 'badge' => 'lop'],
                ['label' => 'Lịch học tuần', 'url' => '/academic/schedule'],
                ['label' => 'Buổi học của tôi', 'url' => '/schedule'],
                ['label' => 'Điểm danh của tôi', 'url' => '/academic/attendance'],
                ['label' => 'Điểm & xếp loại', 'url' => '/academic/grades'],
                ['label' => 'Lịch sử học vụ', 'url' => '/academic/history', 'hint' => 'Học bạ · chuyên cần'],
            ]],
            ['label' => 'Học phí', 'hint' => 'Công nợ của tôi', 'items' => [
                ['label' => 'Học phí của tôi', 'url' => '/finance', 'badge' => 'congNo', 'all' => 'Tất cả phiếu học phí', 'children' => [
                    ['label' => 'Phiếu chưa đóng', 'url' => '/finance?debt=1'],
                ]],
            ]],
            ['label' => 'Khác', 'hint' => 'Tham khảo', 'items' => [
                ['label' => 'Mạng lưới học tập', 'url' => '/graph'],
                ['label' => 'Hồ sơ & mật khẩu', 'url' => '/profile'],
            ]],
        ],
    ];

    private array $scopeCache = [];
    private array $navBadgeCache = [];

    public function __construct(public Mongo $m, public Graph $g, public Wide $w, public Keys $k)
    {
    }

    /* ----------------------------------------------------------- Quyền & phạm vi */

    public function role(): ?string
    {
        return session('account.Quyen');
    }

    /** Thông tin tài khoản đang đăng nhập. */
    public function me(): array
    {
        return (array) session('account', []);
    }

    public function myId(): ?string
    {
        return session('account.MaNguoiDung');
    }

    public function isAdmin(): bool
    {
        return $this->role() === 'Admin';
    }

    public function visible(string $collection): bool
    {
        return in_array($collection, match ($this->role()) {
            'Admin' => array_keys(self::META),
            'GiaoVien' => ['LopHoc', 'DangKy', 'HocVien', 'KyNang'],
            'HocVien' => ['LopHoc', 'DangKy', 'HocVien', 'ThanhToan', 'KyNang', 'PhongHoc', 'NhanSu'],
            default => [],
        }, true);
    }

    public function canEdit(?string $collection = null): bool
    {
        if ($this->role() === 'Admin') {
            return $collection === null || isset(self::META[$collection]);
        }
        return false;
    }

    public function canAttendance(string $classId, ?string $date = null): bool
    {
        if ($this->role() === 'Admin') {
            return true;
        }
        if ($this->role() !== 'GiaoVien') {
            return false;
        }
        if (in_array($classId, $this->myClassIds(), true)) {
            return true;
        }
        // Giáo viên dạy thay được điểm danh đúng buổi được phân công (mặc định hôm nay).
        $date = $date !== null && $date !== '' ? $date : now()->format('Y-m-d');
        return $this->m->exists('BuoiHoc', [
            'MaLop' => $classId,
            'Ngay' => Mongo::date($date),
            'MaGiaoVien' => $this->myId(),
            'TrangThai' => ['$ne' => 'Đã huỷ'],
        ]);
    }

    /** Lớp hiện ra trong ô chọn điểm danh (kèm lớp dạy thay theo ngày). */
    public function attendanceClasses(?string $date = null): array
    {
        if ($this->isAdmin()) {
            return $this->m->rows('LopHoc', [], ['sort' => ['MaLop' => 1]]);
        }
        $classes = $this->m->rows('LopHoc', ['MaLop' => ['$in' => $this->myClassIds()]], ['sort' => ['MaLop' => 1]]);
        if ($this->role() === 'GiaoVien') {
            $date = $date ?: now()->format('Y-m-d');
            $extra = array_map('strval', $this->m->distinct('BuoiHoc', 'MaLop', [
                'Ngay' => Mongo::date($date),
                'MaGiaoVien' => $this->myId(),
                'TrangThai' => ['$ne' => 'Đã huỷ'],
            ]));
            $missing = array_values(array_diff($extra, array_column($classes, 'MaLop')));
            if ($missing) {
                $classes = array_merge($classes, $this->m->rows('LopHoc', ['MaLop' => ['$in' => $missing]], ['sort' => ['MaLop' => 1]]));
            }
        }
        return $classes;
    }

    public function canGrade(string $classId): bool
    {
        if ($this->role() === 'Admin') {
            return true;
        }
        return $this->role() === 'GiaoVien'
            && $this->m->exists('LopHoc', ['MaLop' => $classId, 'MaGiaoVien' => $this->myId()]);
    }

    /** Xem chi tiết lớp: Admin, GV phụ trách hoặc GV có buổi dạy thay của lớp. */
    public function canViewClass(string $classId): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        if ($this->role() === 'HocVien') {
            return in_array($classId, $this->myClassIds(), true);
        }
        if ($this->role() !== 'GiaoVien') {
            return false;
        }
        if (in_array($classId, $this->myClassIds(), true)) {
            return true;
        }
        try {
            return $this->m->exists('BuoiHoc', ['MaLop' => $classId, 'MaGiaoVien' => (string) $this->myId()]);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Mã lớp gắn với người dùng: GV dạy, HV đã ghi danh. */
    public function myClassIds(): array
    {
        $role = $this->role();
        $id = $this->myId();
        if ($role === 'Admin') {
            return array_column($this->m->rows('LopHoc', [], ['projection' => ['MaLop' => 1]]), 'MaLop');
        }
        if ($role === 'GiaoVien') {
            return array_column($this->m->rows('LopHoc', ['MaGiaoVien' => $id], ['projection' => ['MaLop' => 1]]), 'MaLop');
        }
        if ($role === 'HocVien') {
            // Giữ cả lớp đã hoàn thành để học viên xem lại lịch sử điểm/danh sách lớp.
            return array_values(array_filter($this->m->distinct('DangKy', 'MaLop', [
                'MaHV' => $id,
                'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu', 'Đã hoàn thành']],
            ])));
        }
        return [];
    }

    /** Lọc dữ liệu theo phạm vi người đang đăng nhập. */
    public function scope(string $collection): array
    {
        if (isset($this->scopeCache[$collection])) {
            return $this->scopeCache[$collection];
        }
        $role = $this->role();
        $id = $this->myId();
        $filter = [];
        if (in_array($role, ['GiaoVien', 'HocVien'], true)) {
            $classes = $this->myClassIds();
            $students = $classes ? $this->m->distinct('DangKy', 'MaHV', ['MaLop' => ['$in' => $classes]]) : [];
            $staff = $classes ? array_values(array_filter($this->m->distinct('LopHoc', 'MaGiaoVien', ['MaLop' => ['$in' => $classes]]))) : [];
            $filter = match ($collection) {
                'LopHoc' => ['MaLop' => ['$in' => $classes]],
                'DangKy' => $role === 'HocVien' ? ['MaHV' => $id] : ['MaLop' => ['$in' => $classes]],
                'HocVien' => $role === 'HocVien' ? ['MaHV' => $id] : ['MaHV' => ['$in' => $students]],
                'ThanhToan' => $role === 'HocVien' ? ['MaHV' => $id] : ['MaHV' => ['$in' => $students]],
                'PhieuThuThang' => $role === 'HocVien' ? ['MaHV' => $id] : ['MaHV' => ['$in' => $students]],
                'KyNang' => ['MaKyNang' => ['$in' => $classes ? $this->m->distinct('LopHoc', 'MaKyNang', ['MaLop' => ['$in' => $classes]]) : []]],
                'PhongHoc' => ['MaPhong' => ['$in' => $classes ? $this->m->distinct('LopHoc', 'MaPhong', ['MaLop' => ['$in' => $classes]]) : []]],
                'NhanSu' => ['MaNS' => ['$in' => $staff]],
                default => ['_id' => ['$in' => []]],
            };
        }
        return $this->scopeCache[$collection] = $filter;
    }

    /* ----------------------------------------------------------- Menu & điều hướng */

    /**
     * Menu của role hiện tại, đã gắn badge số liệu.
     * Trả về: [['label','hint','items'=>[['label','url','hint','badge','tone','all','children']]], ...]
     */
    public function menu(?string $role): array
    {
        if (!$role || !isset(self::NAV[$role])) {
            return [];
        }
        $nav = self::NAV[$role];
        $badges = $this->navBadges($role);
        $groups = [];
        foreach ($nav as $group) {
            $items = [];
            foreach ($group['items'] as $item) {
                $badge = $this->navBadge((string) ($item['badge'] ?? ''), $badges);
                $items[] = [
                    'label' => $item['label'],
                    'url' => $item['url'],
                    'hint' => $item['hint'] ?? '',
                    'badge' => $badge['text'] ?? '',
                    'tone' => $badge['tone'] ?? 'muted',
                    'all' => $item['all'] ?? 'Tất cả ' . mb_strtolower($item['label']),
                    'children' => $item['children'] ?? [],
                ];
            }
            $groups[] = ['label' => $group['label'], 'hint' => $group['hint'] ?? '', 'items' => $items];
        }
        return $groups;
    }

    /** Thẻ vai trò đầu sidebar: nhãn + khẩu hiệu + phạm vi dữ liệu thật của tài khoản. */
    public function roleCard(?string $role): array
    {
        $card = self::ROLE_CARD[$role] ?? ['label' => 'Khách', 'tagline' => 'Chưa đăng nhập', 'tone' => 'muted', 'slug' => 'guest', 'mark' => '?'];
        $b = $role ? $this->navBadges($role) : [];
        $card['scope'] = match ($role) {
            'Admin' => 'Toàn trung tâm · ' . ($b['hocVien'] ?? 0) . ' học viên đang học · ' . ($b['donKhoa'] ?? 0) . ' đơn chờ',
            'GiaoVien' => ($b['lop'] ?? 0) . ' lớp phụ trách · ' . ($b['ghiDanh'] ?? 0) . ' ghi danh',
            'HocVien' => ($b['lop'] ?? 0) . ' lớp đã ghi danh · ' . ($b['donKhoa'] ?? 0) . ' đơn chờ xếp lớp',
            default => 'Vui lòng đăng nhập',
        };
        return $card;
    }

    /**
     * Số liệu cho badge sidebar. Chỉ dùng lệnh đếm có index; DB lỗi thì bỏ badge
     * thay vì làm hỏng layout. Kết quả giữ trong request hiện tại.
     */
    private function navBadges(string $role): array
    {
        $key = $role . ':' . ($this->myId() ?? 'all');
        if (isset($this->navBadgeCache[$key])) {
            return $this->navBadgeCache[$key];
        }
        $out = [];
        try {
            if ($role === 'Admin') {
                $out['hocVien'] = $this->m->count('HocVien', ['TrangThai' => 'Đang học']);
                $out['taiKhoanKhoa'] = $this->m->count('TaiKhoan', ['TrangThai' => 'Khoá']);
                $out['sync'] = $this->m->count('SyncLog', ['TrangThai' => 'Thất bại']);
                $out['donKhoa'] = $this->m->count('DangKyKhoaHoc', ['TrangThai' => 'Chờ xếp lớp']);
                $out['yeuCau'] = $this->m->count('YeuCauDoiLich', ['TrangThai' => ['$in' => ['Chờ GV nhận', 'Chờ duyệt']]]);
            } elseif ($role === 'GiaoVien') {
                $out['lop'] = count($this->myClassIds());
                $out['ghiDanh'] = $this->m->count('DangKy', $this->scope('DangKy'));
                $out['choNhan'] = $this->m->count('YeuCauDoiLich', [
                    'MaGiaoVienMoi' => (string) $this->myId(),
                    'TrangThai' => 'Chờ GV nhận',
                ]);
            } elseif ($role === 'HocVien') {
                $out['lop'] = count($this->myClassIds());
                $out['donKhoa'] = $this->m->count('DangKyKhoaHoc', [
                    'MaHV' => (string) $this->myId(),
                    'TrangThai' => 'Chờ xếp lớp',
                ]);
            }
        } catch (\Throwable) {
            return $this->navBadgeCache[$key] = $out;
        }
        // Giáo viên không có mục học phí/công nợ nên bỏ luôn phép tính nặng này.
        if ($role !== 'GiaoVien') {
            $debt = $this->navDebt($key);
            if ($debt !== null) {
                $out['congNo'] = $debt;
            }
        }
        return $this->navBadgeCache[$key] = $out;
    }

    /** Số phiếu còn nợ trên menu: Admin đếm phiếu ghi danh, học viên đếm phiếu thu tháng chưa đóng. */
    private function navDebt(string $key): ?int
    {
        try {
            return (int) Cache::remember('mathcenter:nav:debt:' . md5($key), 60, function () {
                if ($this->role() === 'HocVien') {
                    return count(array_filter(
                        $this->monthlyInvoices(now()->format('Y-m')),
                        fn ($row) => empty($row['DaThanhToan'])
                    ));
                }
                return count(array_filter($this->tuition(), fn ($row) => $row['ConNo'] > 0));
            });
        } catch (\Throwable) {
            return null;
        }
    }

    /** Đổi số liệu thô thành nhãn badge: ['text' => ..., 'tone' => ...]. */
    private function navBadge(string $key, array $values): ?array
    {
        if ($key === '' || !isset($values[$key])) {
            return null;
        }
        $value = (int) $values[$key];
        return match ($key) {
            'sync' => $value > 0
                ? ['text' => $value . ' lỗi', 'tone' => 'bad']
                : ['text' => 'OK', 'tone' => 'good'],
            'taiKhoanKhoa' => $value > 0 ? ['text' => $value . ' khoá', 'tone' => 'bad'] : null,
            'donKhoa' => $value > 0 ? ['text' => $value . ' đơn', 'tone' => 'warn'] : null,
            'yeuCau', 'choNhan' => $value > 0 ? ['text' => $value . ' yêu cầu', 'tone' => 'warn'] : null,
            'congNo' => ['text' => $value . ' phiếu', 'tone' => $value > 0 ? 'warn' : 'good'],
            default => ['text' => (string) $value, 'tone' => 'muted'],
        };
    }

    /* --------------------------------------------------------------- Danh mục */

    /** Danh sách lựa chọn cho field tham chiếu: mã => "mã · tên". */
    public function options(string $collection): array
    {
        $meta = self::META[$collection] ?? null;
        if (!$meta) {
            return [];
        }
        $labelField = match ($collection) {
            'HocVien', 'NhanSu' => 'HoTen',
            'KyNang' => 'TenKyNang',
            'PhongHoc' => 'TenPhong',
            'LopHoc' => 'TenLop',
            'DangKy' => 'MaHV',
            default => $meta['key'],
        };
        $rows = $this->m->rows($collection, $this->role() === 'Admin' ? [] : $this->scope($collection), ['sort' => [$meta['key'] => 1]]);
        $out = [];
        foreach ($rows as $row) {
            $key = $row[$meta['key']] ?? $row['_id'];
            $extra = $row[$labelField] ?? '';
            if ($collection === 'DangKy') {
                $extra = ($row['MaHV'] ?? '') . ' → ' . ($row['MaLop'] ?? '');
            }
            $out[(string) $key] = $extra && $extra !== $key ? $key . ' · ' . $extra : (string) $key;
        }
        return $out;
    }

    /** Lớp mà người dùng được thao tác (kèm tên hiển thị). */
    public function classes(): array
    {
        $rows = $this->m->rows('LopHoc', $this->isAdmin() ? [] : ['MaLop' => ['$in' => $this->myClassIds()]], ['sort' => ['MaLop' => 1]]);
        return $rows;
    }

    public function classesByIds(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $rows = $this->m->rows('LopHoc', ['MaLop' => ['$in' => array_values($ids)]]);
        return array_column($rows, null, 'MaLop');
    }

    /** Khoá học theo mã (kèm tên) để ghép hiển thị phiếu thu tháng. */
    public function coursesByIds(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $rows = $this->m->rows('KyNang', ['MaKyNang' => ['$in' => array_values($ids)]]);
        return array_column($rows, null, 'MaKyNang');
    }

    /* ------------------------------------------------------------ Ghi dữ liệu */

    /** Chuyển input form sang document Mongo theo kiểu dữ liệu khai báo trong META. */
    private function normalize(string $c, array $in): array
    {
        $doc = [];
        foreach (self::META[$c]['fields'] as $field => $spec) {
            if (!array_key_exists($field, $in)) {
                continue;
            }
            $type = $spec[1];
            $v = $in[$field];
            if ($type === 'multi') {
                $doc[$field] = array_values(array_unique(array_filter(array_map('intval', (array) $v))));
            } elseif ($type === 'date') {
                $doc[$field] = ($v === '' || $v === null) ? null : Mongo::date($v);
            } elseif ($type === 'money' || $type === 'number') {
                $doc[$field] = ($v === '' || $v === null) ? null : (float) $v;
            } elseif ($type === 'readonly') {
                continue;
            } else {
                $doc[$field] = is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v;
            }
        }
        return $doc;
    }

    /** Kiểm tra kiểu dữ liệu + ràng buộc bắt buộc. */
    private function validate(string $c, array $doc): array
    {
        $errors = [];
        foreach (self::META[$c]['fields'] as $field => $spec) {
            [$label, $type, $rule] = [$spec[0], $spec[1], $spec[2] ?? null];
            $has = array_key_exists($field, $doc) && $doc[$field] !== null && $doc[$field] !== [];
            if ($type === 'readonly') {
                continue;
            }
            if ($rule === 'req' && !$has) {
                $errors[] = $label . ' là bắt buộc';
                continue;
            }
            if (!$has) {
                continue;
            }
            $value = $doc[$field];
            if (is_array($rule) && !in_array($value, $rule, true)) {
                $errors[] = $label . ' không hợp lệ (' . implode(', ', $rule) . ')';
            }
            if (is_string($type) && str_starts_with($type, 'ref:')) {
                $target = substr($type, 4);
                $targetKey = self::META[$target]['key'];
                if (!$this->m->exists($target, [$targetKey => $value])) {
                    $errors[] = $label . ' không tồn tại trong ' . self::META[$target]['label'];
                }
            }
            if ($type === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[] = $label . ' không đúng định dạng email';
            }
            if ($type === 'tel' && !preg_match('/^0\d{8,10}$/', (string) $value)) {
                $errors[] = $label . ' phải bắt đầu bằng 0 và gồm 9-11 chữ số';
            }
            if (($type === 'number' || $type === 'money') && (float) $value < 0) {
                $errors[] = $label . ' không được là số âm';
            }
        }
        return $errors;
    }

    /** Sinh khóa chính khi form để trống. */
    private function generateKey(string $c): string
    {
        return match ($c) {
            'HocVien' => $this->m->nextId('HocVien', 'MaHV', 'HV'),
            'DangKy' => (string) $this->m->nextNumber('DangKy', 'MaDangKy'),
            'ThanhToan' => (string) $this->m->nextNumber('ThanhToan', 'Id'),
            'LopHoc' => $this->m->nextId('LopHoc', 'MaLop', 'LH'),
            'KyNang' => $this->m->nextId('KyNang', 'MaKyNang', 'KN'),
            default => '',
        };
    }

    /** Lưu bản ghi (thêm mới hoặc cập nhật), trả về kết quả cho controller. */
    public function save(string $c, array $input): array
    {
        if (!$this->canEdit($c)) {
            return ['ok' => false, 'errors' => ['Bạn không có quyền sửa dữ liệu này']];
        }
        $meta = self::META[$c];
        $key = $meta['key'];
        if (empty($input[$key])) {
            $input[$key] = $this->generateKey($c);
            if ($input[$key] === '' && $c === 'BuoiHoc') {
                $input[$key] = $this->sessionKey($input);
            }
            if ($input[$key] === '') {
                return ['ok' => false, 'errors' => [$meta['fields'][$key][0] . ' là bắt buộc']];
            }
        }
        $input[$key] = (string) $input[$key];
        $existing = $this->m->one($c, [$key => $input[$key]]);
        $doc = $this->normalize($c, $input);
        $doc[$key] = $input[$key];
        $errors = $this->validate($c, $doc);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        [$doc, $errors] = $this->business($c, $doc, $existing);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $doc['CapNhatLuc'] = Mongo::now();
        $this->m->put($c, $doc[$key], $doc);
        $this->writeAudit($existing ? 'Cập nhật' : 'Tạo mới', $c, (string) $doc[$key], $existing ?? [], $doc);
        $this->afterSave($c, $doc);
        $synced = $this->syncSafe($c, array_merge($existing ?? [], $doc));
        return [
            'ok' => true,
            'id' => $doc[$key],
            'message' => $existing ? 'Đã cập nhật ' . $meta['label'] . ' ' . $doc[$key] : 'Đã thêm ' . $meta['label'] . ' ' . $doc[$key],
            'synced' => $synced,
        ];
    }

    /** Quy tắc nghiệp vụ theo collection. Trả về [doc, errors]. */
    private function business(string $c, array $doc, ?array $existing): array
    {
        $errors = [];
        switch ($c) {
            case 'HocVien':
                $oldStatus = (string) ($existing['TrangThai'] ?? '');
                $doc['TrangThai'] ??= $oldStatus ?: 'Đang học';
                $doc['NgayGiaNhap'] ??= $existing['NgayGiaNhap'] ?? Mongo::date(now());
                $status = (string) $doc['TrangThai'];
                if ($status === 'Bảo lưu') {
                    $entering = $oldStatus !== 'Bảo lưu';
                    if ($entering) {
                        $doc['NgayBaoLuu'] = $doc['NgayBaoLuu'] ?? Mongo::date(now());
                        $doc['NgayKetThucBaoLuu'] = null;
                    } elseif (empty($doc['NgayBaoLuu'])) {
                        // Form gửi ô ngày trống khi sửa hồ sơ: giữ mốc bảo lưu đã có.
                        $doc['NgayBaoLuu'] = $existing['NgayBaoLuu'] ?? Mongo::date(now());
                    }
                    if ($this->leaveExpired($doc['NgayBaoLuu'])) {
                        // Admin nhập/backdate quá 1 năm: không giữ trạng thái bảo lưu.
                        $doc['TrangThai'] = 'Đã nghỉ';
                        $doc['NgayKetThucBaoLuu'] = $this->leaveEndDate($doc['NgayBaoLuu']);
                    }
                } else {
                    if ($oldStatus === 'Bảo lưu') {
                        $doc['NgayKetThucBaoLuu'] = $doc['NgayKetThucBaoLuu'] ?? Mongo::date(now());
                    }
                    if (array_key_exists('NgayBaoLuu', $doc) && $doc['NgayBaoLuu'] === null) {
                        $doc['NgayBaoLuu'] = $existing['NgayBaoLuu'] ?? null;
                    }
                }
                break;
            case 'NhanSu':
                $doc['TrangThai'] ??= 'Đang làm việc';
                $doc['LoaiNS'] ??= 'Giáo viên';
                break;
            case 'KyNang':
                $doc['TrangThai'] ??= 'Hoạt động';
                $doc['SoBuoi'] ??= 12;
                $doc['DonGia'] ??= 200000;
                break;
            case 'PhongHoc':
                $doc['TrangThai'] ??= 'Sẵn sàng';
                $doc['SucChua'] ??= 20;
                $doc['LoaiPhong'] ??= 'Lý thuyết';
                break;
            case 'LopHoc':
                [$doc, $errors] = $this->businessClass($doc);
                break;
            case 'BuoiHoc':
                [$doc, $errors] = $this->businessSession($doc, $existing);
                break;
            case 'DangKy':
                [$doc, $errors] = $this->businessEnroll($doc, $existing);
                break;
            case 'ThanhToan':
                [$doc, $errors] = $this->businessPayment($doc);
                break;
            case 'TaiKhoan':
                $doc['TrangThai'] ??= 'Hoạt động';
                if (!empty($doc['MatKhau'])) {
                    $doc['MatKhau'] = Hash::make($doc['MatKhau']);
                }
                break;
        }
        return [$doc, $errors];
    }

    /** Bảo lưu đã vượt quá 1 năm chưa? (đúng ngày đủ 1 năm vẫn chưa tính). */
    private function leaveExpired($start, ?Carbon $today = null): bool
    {
        $start = Display::toDate($start);
        if (!$start) {
            return false;
        }
        return ($today ?: now())->copy()->startOfDay()->gt($start->copy()->addYearNoOverflow()->startOfDay());
    }

    /** Mốc kết thúc bảo lưu = ngày bắt đầu + 1 năm. */
    private function leaveEndDate($start)
    {
        $start = Display::toDate($start);
        return $start ? Mongo::date($start->copy()->addYearNoOverflow()) : null;
    }

    private function businessClass(array $doc): array
    {
        $errors = [];
        $doc['TrangThai'] ??= 'Đang tuyển sinh';
        $doc['SiSoToiDa'] = (int) ($doc['SiSoToiDa'] ?? 20);
        $doc['NgayBatDau'] ??= Mongo::date(now());
        $days = array_map('intval', (array) ($doc['ThuTrongTuan'] ?? []));
        $start = $doc['GioBatDau'] ?? '';
        $end = $doc['GioKetThuc'] ?? '';
        if (!$days) {
            $errors[] = 'Lịch học cần ít nhất một ngày trong tuần';
        }
        if (!$start || !$end) {
            $errors[] = 'Giờ bắt đầu và kết thúc là bắt buộc';
        } elseif ($start >= $end) {
            $errors[] = 'Giờ kết thúc phải sau giờ bắt đầu';
        }
        $teacher = $this->m->one('NhanSu', ['MaNS' => $doc['MaGiaoVien'] ?? '']);
        if ($teacher && ($teacher['LoaiNS'] ?? '') !== 'Giáo viên') {
            $errors[] = 'Người phụ trách phải có loại nhân sự là Giáo viên';
        }
        if ($teacher && ($teacher['TrangThai'] ?? '') !== 'Đang làm việc') {
            $errors[] = 'Giáo viên ' . $teacher['MaNS'] . ' đang ở trạng thái "' . ($teacher['TrangThai'] ?? '') . '", không thể phân công';
        }
        $room = $this->m->one('PhongHoc', ['MaPhong' => $doc['MaPhong'] ?? '']);
        if ($room && (int) ($room['SucChua'] ?? 0) > 0 && (int) $room['SucChua'] < $doc['SiSoToiDa']) {
            $errors[] = 'Sức chứa phòng ' . $room['MaPhong'] . ' (' . $room['SucChua'] . ') nhỏ hơn sĩ số tối đa' . ' (' . $doc['SiSoToiDa'] . ')';
        }
        if ($room && ($room['TrangThai'] ?? '') !== 'Sẵn sàng') {
            $errors[] = 'Phòng ' . $room['MaPhong'] . ' đang ở trạng thái "' . ($room['TrangThai'] ?? '') . '", không thể xếp lịch';
        }
        $startDate = Display::toDate($doc['NgayBatDau'] ?? null);
        $endDate = Display::toDate($doc['NgayKetThuc'] ?? null);
        if ($startDate && $endDate && $endDate->lt($startDate)) {
            $errors[] = 'Ngày kết thúc phải sau hoặc bằng ngày khai giảng';
        }
        $enrolled = $this->m->count('DangKy', ['MaLop' => $doc['MaLop'], 'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']]]);
        if ($enrolled > $doc['SiSoToiDa']) {
            $errors[] = 'Lớp đang có ' . $enrolled . ' học viên, không thể giảm sĩ số tối đa xuống ' . $doc['SiSoToiDa'];
        }
        if ($days && $start && $end) {
            $others = $this->m->rows('LopHoc', [
                'MaLop' => ['$ne' => $doc['MaLop']],
                'TrangThai' => ['$in' => ['Đang tuyển sinh', 'Đang học']],
            ]);
            foreach ($others as $other) {
                if (!array_intersect($days, array_map('intval', (array) ($other['ThuTrongTuan'] ?? [])))) {
                    continue;
                }
                if ($start >= ($other['GioKetThuc'] ?? '') || $end <= ($other['GioBatDau'] ?? '')) {
                    continue;
                }
                $clash = [];
                if (($other['MaPhong'] ?? '') === ($doc['MaPhong'] ?? '')) {
                    $clash[] = 'phòng ' . $doc['MaPhong'];
                }
                // G4: so khớp giáo viên phụ trách với giáo viên phụ trách của lớp kia
                $mine = array_values(array_filter([(string) ($doc['MaGiaoVien'] ?? '')]));
                $theirs = array_values(array_filter([(string) ($other['MaGiaoVien'] ?? '')]));
                foreach (array_intersect($mine, $theirs) as $person) {
                    $clash[] = 'nhân sự ' . $person;
                }
                if ($clash) {
                    $errors[] = 'Trùng lịch với lớp ' . $other['MaLop'] . ' (' . implode(', ', $clash) . ')';
                }
            }
        }
        $doc['Thu'] = Display::schedule($days, $start, $end);
        return [$doc, $errors];
    }

    private function businessEnroll(array $doc, ?array $existing): array
    {
        $errors = [];
        $doc['TrangThai'] ??= 'Đang học';
        $doc['NgayDangKy'] ??= Mongo::date(now());
        $doc['HinhThucThanhToan'] = $doc['HinhThucThanhToan'] ?? $existing['HinhThucThanhToan'] ?? 'Online';
        $dup = $this->m->one('DangKy', [
            'MaHV' => $doc['MaHV'] ?? '',
            'MaLop' => $doc['MaLop'] ?? '',
            'MaDangKy' => ['$ne' => $doc['MaDangKy'] ?? ''],
        ]);
        if ($dup) {
            $errors[] = 'Học viên đã ghi danh lớp này (phiếu ' . $dup['MaDangKy'] . ')';
        }
        $class = $this->m->one('LopHoc', ['MaLop' => $doc['MaLop'] ?? '']);
        $skill = $class ? $this->m->one('KyNang', ['MaKyNang' => $class['MaKyNang'] ?? '']) : null;
        $student = $this->m->one('HocVien', ['MaHV' => $doc['MaHV'] ?? '']);
        if ($student && ($student['TrangThai'] ?? '') === 'Đã nghỉ') {
            $errors[] = 'Học viên đã nghỉ, cần chuyển trạng thái hồ sơ trước khi ghi danh';
        }
        if (!$class) {
            $errors[] = 'Lớp học không tồn tại';
        }
        $active = $this->m->count('DangKy', [
            'MaLop' => $doc['MaLop'] ?? '',
            'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']],
            'MaDangKy' => ['$ne' => $doc['MaDangKy'] ?? ''],
        ]);
        $room = $class ? $this->m->one('PhongHoc', ['MaPhong' => $class['MaPhong'] ?? '']) : null;
        $caps = array_filter([(int) ($class['SiSoToiDa'] ?? 0), (int) ($room['SucChua'] ?? 0)]);
        $cap = $caps ? min($caps) : 0;
        if ($cap > 0 && $active >= $cap) {
            $errors[] = 'Lớp ' . ($doc['MaLop'] ?? '') . ' đã đủ sĩ số (' . $active . '/' . $cap . ')';
        }
        if ($class) {
            $days = array_map('intval', (array) ($class['ThuTrongTuan'] ?? []));
            foreach ($this->m->rows('DangKy', [
                'MaHV' => $doc['MaHV'] ?? '',
                'MaLop' => ['$ne' => $doc['MaLop'] ?? ''],
                'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']],
            ]) as $otherEnroll) {
                $other = $this->m->one('LopHoc', ['MaLop' => $otherEnroll['MaLop']]);
                if (!$other || !array_intersect($days, array_map('intval', (array) ($other['ThuTrongTuan'] ?? [])))) {
                    continue;
                }
                $s1 = $class['GioBatDau'] ?? '';
                $e1 = $class['GioKetThuc'] ?? '';
                $s2 = $other['GioBatDau'] ?? '';
                $e2 = $other['GioKetThuc'] ?? '';
                if ($s1 && $s2 && $s1 < $e2 && $s2 < $e1) {
                    $errors[] = 'Trùng lịch học với lớp ' . $other['MaLop'] . ' (' . ($other['Thu'] ?? '') . ')';
                }
            }
        }
        if ($skill) {
            $fee = (float) ($skill['DonGia'] ?? 0) * (int) ($skill['SoBuoi'] ?? 0);
            $doc['HocPhiLop'] = $fee > 0 ? $fee : (float) ($existing['HocPhiLop'] ?? 0);
        }
        return [$doc, $errors];
    }

    private function businessPayment(array $doc): array
    {
        $errors = [];
        $doc['HinhThuc'] ??= 'Tiền mặt';
        $doc['NgayDong'] ??= Mongo::date(now());
        $enroll = $this->m->one('DangKy', ['MaDangKy' => (string) ($doc['MaDangKy'] ?? '')]);
        if (!$enroll) {
            return [$doc, ['Đăng ký không tồn tại']];
        }
        if (empty($doc['MaPhieu']) && $this->m->exists('PhieuThuThang',['MaDangKy'=>$doc['MaDangKy'],'ChoXacNhanQR'=>true])) {
            return [$doc,['Hãy xử lý giao dịch đang chờ đối soát trước khi thu riêng.']];
        }
        $doc['MaHV'] = (string) $enroll['MaHV'];
        $fee = (float) ($enroll['HocPhiLop'] ?? 0);
        $paid = $this->m->sum('ThanhToan', 'SoTienDong', ['MaDangKy' => $doc['MaDangKy'], 'Id' => ['$ne' => $doc['Id']]]);
        $amount = (float) ($doc['SoTienDong'] ?? 0);
        if ($amount <= 0) {
            $errors[] = 'Số tiền phải lớn hơn 0';
        } elseif ($fee > 0 && $paid + $amount > $fee) {
            $errors[] = 'Vượt quá số còn nợ (' . Display::money(max(0, $fee - $paid)) . ')';
        }
        if (empty($doc['GhiChu'])) {
            $doc['GhiChu'] = 'Học phí lớp ' . ($enroll['MaLop'] ?? '');
        }
        return [$doc, $errors];
    }

    /** Hiệu ứng phụ sau khi ghi: cache, trạng thái học viên, sổ quỹ. */
    private function afterSave(string $c, array $doc): void
    {
        try {
            if ($c === 'DangKy') {
                if (!empty($doc['MaHV'])) {
                    $student = $this->m->one('HocVien', ['MaHV' => $doc['MaHV']]);
                    $changes = ['TrangThai' => 'Đang học'];
                    if (($student['TrangThai'] ?? '') === 'Bảo lưu') {
                        $changes['NgayKetThucBaoLuu'] = Mongo::date(now());
                    }
                    $this->m->put('HocVien', $doc['MaHV'], $changes);
                }
                $this->k->forget('cache:class:' . ($doc['MaLop'] ?? ''));
            }
            if ($c === 'ThanhToan') {
                if (!empty($doc['SoTienDong'])) {
                    $id = $this->m->nextId('GiaoDichTaiChinh', 'IdGD', 'GD', 3);
                    $this->m->put('GiaoDichTaiChinh', $id, [
                        'IdGD' => $id,
                        'LoaiGD' => 'Thu',
                        'MaDoiTuong' => $doc['MaHV'] ?? '',
                        'SoTien' => (float) $doc['SoTienDong'],
                        'NgayGD' => $doc['NgayDong'] ?? Mongo::now(),
                        'NoiDung' => 'Thu học phí phiếu ' . ($doc['Id'] ?? '') . ' - ' . ($doc['GhiChu'] ?? ''),
                        'PhuongThuc' => $doc['HinhThuc'] ?? 'Tiền mặt',
                    ]);
                }
                // Admin đã ghi nhận tiền: tắt cờ "chờ xác nhận QR" và đối soát phiếu thu tháng.
                if (!empty($doc['MaDangKy'])) {
                    $this->m->put('DangKy', (string) $doc['MaDangKy'], [
                        'ChoXacNhanQR' => false,
                        'QRDaDoiSoatLuc' => Mongo::now(),
                        'QRDaDoiSoatBoi' => (string) ($this->myId() ?? 'system'),
                    ]);
                    $this->syncInvoiceStatus((string) $doc['MaDangKy']);
                }
            }
            if ($c === 'LopHoc') {
                $this->k->forget('cache:class:' . ($doc['MaLop'] ?? ''));
            }
        } catch (\Throwable) {
            // hiệu ứng phụ không được làm hỏng giao dịch chính
        }
    }

    /** Đồng bộ node/edge sang Neo4j; ghi SyncLog nếu lỗi thay vì ném exception. */
    public function syncSafe(string $c, array $doc): bool
    {
        try {
            $this->sync($c, $doc);
            return true;
        } catch (\Throwable $e) {
            try {
                $this->m->put('SyncLog', uniqid('SL'), [
                    'Collection' => $c,
                    'MaBanGhi' => (string) ($doc[self::META[$c]['key']] ?? ''),
                    'HanhDong' => 'sync',
                    'TrangThai' => 'Thất bại',
                    'ThongDiep' => mb_substr($e->getMessage(), 0, 300),
                    'ThoiGian' => Mongo::now(),
                ]);
            } catch (\Throwable) {
            }
            return false;
        }
    }

    public function sync(string $c, array $doc): void
    {
        if ($c === 'DangKy') {
            $this->rel('DANG_KY', 'HocVien', (string) ($doc['MaHV'] ?? ''), 'LopHoc', (string) ($doc['MaLop'] ?? ''), [
                'maDangKy' => (string) ($doc['MaDangKy'] ?? ''),
                'trangThai' => (string) ($doc['TrangThai'] ?? ''),
            ]);
            return;
        }
        if ($c === 'BuoiHoc') {
            $id = (string) ($doc['MaBuoi'] ?? '');
            if ($id === '') {
                return;
            }
            // Buổi học cũng là node của đồ thị: (NhanSu)-[:DAY_BUOI]->(BuoiHoc)-[:CUA_LOP]->(LopHoc)
            $this->g->query('MERGE (n:BuoiHoc {maBuoi: $id}) SET n += $props', [
                'id' => $id,
                'props' => (object) [
                    'maLop' => (string) ($doc['MaLop'] ?? ''),
                    'ngay' => Display::date($doc['Ngay'] ?? null, 'Y-m-d'),
                    'gioBatDau' => substr((string) ($doc['GioBatDau'] ?? ''), 0, 5),
                    'gioKetThuc' => substr((string) ($doc['GioKetThuc'] ?? ''), 0, 5),
                    'loaiBuoi' => (string) ($doc['LoaiBuoi'] ?? ''),
                    'trangThai' => (string) ($doc['TrangThai'] ?? ''),
                ],
            ]);
            // Xoá quan hệ cũ trước khi gắn lại: đổi phòng/GV dạy thay không để lại cạnh mồ côi
            $this->g->query(
                'MATCH (b:BuoiHoc {maBuoi: $id})-[r]-(x)
                 WHERE type(r) IN [\'CUA_LOP\', \'DAY_BUOI\', \'TAI\']
                 DELETE r',
                ['id' => $id]
            );
            $this->rel('CUA_LOP', 'BuoiHoc', $id, 'LopHoc', (string) ($doc['MaLop'] ?? ''));
            $this->rel('DAY_BUOI', 'NhanSu', (string) ($doc['MaGiaoVien'] ?? ''), 'BuoiHoc', $id, ['vaiTro' => 'chinh']);
            $this->rel('TAI', 'BuoiHoc', $id, 'PhongHoc', (string) ($doc['MaPhong'] ?? ''));
            return;
        }
        if (!in_array($c, ['HocVien', 'NhanSu', 'KyNang', 'PhongHoc', 'LopHoc'], true)) {
            return;
        }
        $key = self::META[$c]['key'];
        $prop = lcfirst($key);
        $id = (string) ($doc[$key] ?? '');
        if ($id === '') {
            return;
        }
        $props = [];
        foreach (self::META[$c]['fields'] as $field => $spec) {
            if ($field === $key || !array_key_exists($field, $doc) || $doc[$field] === null) {
                continue;
            }
            $props[lcfirst($field)] = match ($spec[1]) {
                'date' => Display::date($doc[$field], 'Y-m-d'),
                'money', 'number' => (float) $doc[$field],
                'multi' => array_map('intval', (array) $doc[$field]),
                default => is_scalar($doc[$field]) ? (string) $doc[$field] : null,
            };
        }
        $props = array_filter($props, fn ($v) => $v !== null);
        $this->g->query("MERGE (n:{$c} {{$prop}: \$id}) SET n += \$props", ['id' => $id, 'props' => (object) $props]);
        if ($c === 'LopHoc') {
            $this->rel('CO_LOP', 'LopHoc', $id, 'KyNang', (string) ($doc['MaKyNang'] ?? ''));
            $this->rel('SU_DUNG', 'LopHoc', $id, 'PhongHoc', (string) ($doc['MaPhong'] ?? ''));
            $this->rel('PHU_TRACH', 'NhanSu', (string) ($doc['MaGiaoVien'] ?? ''), 'LopHoc', $id);
        }
    }

    private function rel(string $type, string $from, string $fromId, string $to, string $toId, array $props = []): void
    {
        if ($fromId === '' || $toId === '') {
            return;
        }
        $fk = lcfirst(self::META[$from]['key']);
        $tk = lcfirst(self::META[$to]['key']);
        $this->g->query(
            "MATCH (a:{$from} {{$fk}: \$a}), (b:{$to} {{$tk}: \$b}) MERGE (a)-[r:{$type}]->(b) SET r += \$props",
            ['a' => $fromId, 'b' => $toId, 'props' => (object) $props]
        );
    }

    /* ------------------------------------------------------- Trạng thái & chi tiết */

    public function allowedStatuses(string $c): array
    {
        $meta = self::META[$c] ?? null;
        if (!$meta || empty($meta['status'])) {
            return [];
        }
        $spec = $meta['fields'][$meta['status']] ?? null;
        return is_array($spec[2] ?? null) ? $spec[2] : [];
    }

    /** Đổi trạng thái (thay cho xoá cứng để giữ toàn vẹn dữ liệu). */
    public function setStatus(string $c, string $id, string $status): array
    {
        if (!$this->canEdit($c)) {
            return ['ok' => false, 'message' => 'Bạn không có quyền đổi trạng thái'];
        }
        if (!in_array($status, $this->allowedStatuses($c), true)) {
            return ['ok' => false, 'message' => 'Trạng thái không hợp lệ'];
        }
        $meta = self::META[$c];
        $doc = $this->m->one($c, [$meta['key'] => $id]);
        if (!$doc) {
            return ['ok' => false, 'message' => 'Không tìm thấy ' . $meta['label'] . ' ' . $id];
        }
        $before = $doc;
        $old = (string) ($doc[$meta['status']] ?? '—');
        $updates = [$meta['status'] => $status, 'CapNhatLuc' => Mongo::now()];
        if ($c === 'HocVien') {
            if ($status === 'Bảo lưu' && $old !== 'Bảo lưu') {
                $updates['NgayBaoLuu'] = Mongo::date(now());
                $updates['NgayKetThucBaoLuu'] = null;
            } elseif ($old === 'Bảo lưu' && $status !== 'Bảo lưu') {
                $updates['NgayBaoLuu'] = $doc['NgayBaoLuu'] ?? Mongo::date(now());
                $updates['NgayKetThucBaoLuu'] = Mongo::date(now());
            } elseif ($status === 'Bảo lưu' && empty($doc['NgayBaoLuu'])) {
                $updates['NgayBaoLuu'] = Mongo::date(now());
            }
        }
        $this->m->put($c, $id, $updates);
        $doc = array_merge($doc, $updates);
        $this->syncSafe($c, $doc);
        // Mọi thay đổi trạng thái đều để lại vết, kể cả khi gọi ngoài sổ buổi học.
        $this->audit(
            'Đổi trạng thái ' . $meta['label'],
            ['MaLop' => (string) ($before['MaLop'] ?? ''), 'MaBuoi' => (string) ($before['MaBuoi'] ?? '')],
            ['Sau' => 'Trước: ' . $old . ' · ' . $meta['label'] . ' ' . $id],
            ['Sau' => 'Sau: ' . $status . ' · ' . $meta['label'] . ' ' . $id],
            '',
            $c,
            $id
        );
        return ['ok' => true, 'message' => 'Đã chuyển ' . $meta['label'] . ' ' . $id . ' sang "' . $status . '"'];
    }

    /**
     * Tự động kết thúc bảo lưu quá 1 năm.
     * Hồ sơ cũ thiếu NgayBaoLuu được neo mốc hôm nay để không bị chuyển nhầm.
     */
    public function expireLeaves(bool $dryRun = false): array
    {
        $today = now();
        $expired = [];
        $initialized = 0;
        foreach ($this->m->rows('HocVien', ['TrangThai' => 'Bảo lưu']) as $student) {
            $id = (string) ($student['MaHV'] ?? '');
            if ($id === '') {
                continue;
            }
            if (empty($student['NgayBaoLuu'])) {
                $initialized++;
                if ($dryRun) {
                    continue;
                }
                $start = Mongo::date($today);
                $before = $student;
                $changes = ['NgayBaoLuu' => $start, 'CapNhatLuc' => Mongo::now()];
                $this->m->put('HocVien', $id, $changes);
                $student = array_merge($student, $changes);
                $this->writeAudit('Bắt đầu theo dõi bảo lưu', 'HocVien', $id, $before, $student, 'Hồ sơ bảo lưu cũ chưa có ngày bắt đầu');
                $this->syncSafe('HocVien', $student);
                continue;
            }
            if (!$this->leaveExpired($student['NgayBaoLuu'], $today)) {
                continue;
            }
            $expired[] = $id;
            if ($dryRun) {
                continue;
            }
            $before = $student;
            $changes = [
                'TrangThai' => 'Đã nghỉ',
                'NgayKetThucBaoLuu' => $this->leaveEndDate($student['NgayBaoLuu']),
                'CapNhatLuc' => Mongo::now(),
            ];
            $this->m->put('HocVien', $id, $changes);
            $student = array_merge($student, $changes);
            $this->writeAudit('Kết thúc bảo lưu quá hạn', 'HocVien', $id, $before, $student, 'Tự động sau hơn 1 năm bảo lưu', 'system');
            $this->syncSafe('HocVien', $student);
        }
        return [
            'ok' => true,
            'expired' => count($expired),
            'initialized' => $initialized,
            'ids' => $expired,
            'dryRun' => $dryRun,
        ];
    }

    /* ---------------------------------------------------------- Học vụ & lịch */

    /** Các buổi học đã/đang diễn ra của lớp (mới nhất ở cuối). */
    public function sessions(array $class, int $limit = 12): array
    {
        $days = array_map('intval', (array) ($class['ThuTrongTuan'] ?? []));
        if (!$days) {
            return [];
        }
        $start = Display::toDate($class['NgayBatDau'] ?? null) ?: now()->subWeeks(8);
        $end = Display::toDate($class['NgayKetThuc'] ?? null) ?: now();
        $stop = $end->copy()->startOfDay()->min(now()->copy()->startOfDay());
        $dates = [];
        for ($cursor = $start->copy()->startOfDay(); $cursor <= $stop; $cursor->addDay()) {
            if (in_array(Display::weekdayOf($cursor), $days, true)) {
                $dates[] = $cursor->format('Y-m-d');
            }
        }
        return array_slice($dates, -$limit);
    }

    /** Đầu tuần (Thứ Hai) chứa ngày neo — dùng cho trang thời khoá biểu. */
    public function weekStart($anchor = null): Carbon
    {
        $date = Display::toDate($anchor) ?: now();
        return $date->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
    }

    /**
     * Thời khoá biểu 7 ngày (T2 → CN) của các lớp trong phạm vi người dùng.
     * Trả về: start, end, label, prev, next, today, sessions, days[7].
     */
    public function weekSchedule(array $classes, $anchor = null): array
    {
        $start = $this->weekStart($anchor);
        $end = $start->copy()->addDays(6);
        $roomMap = array_column($this->m->rows('PhongHoc', [], ['projection' => ['MaPhong' => 1, 'TenPhong' => 1]]), 'TenPhong', 'MaPhong');
        $staffMap = array_column($this->m->rows('NhanSu', [], ['projection' => ['MaNS' => 1, 'HoTen' => 1]]), 'HoTen', 'MaNS');
        $skillMap = array_column($this->m->rows('KyNang', [], ['projection' => ['MaKyNang' => 1, 'TenKyNang' => 1]]), 'TenKyNang', 'MaKyNang');
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $date = $start->copy()->addDays($i);
            $weekday = Display::weekdayOf($date);
            $days[] = [
                'date' => $date->format('Y-m-d'),
                'label' => Display::WEEKDAYS[$weekday],
                'short' => $date->format('d/m'),
                'today' => $date->isSameDay(now()),
                'weekend' => $weekday === 8,
                'sessions' => [],
            ];
        }
        foreach ($classes as $class) {
            $weekdays = array_map('intval', (array) ($class['ThuTrongTuan'] ?? []));
            if (!$weekdays) {
                continue;
            }
            $from = Display::toDate($class['NgayBatDau'] ?? null) ?: $start;
            $to = Display::toDate($class['NgayKetThuc'] ?? null) ?: $end;
            foreach ($days as $index => $day) {
                $date = Display::toDate($day['date']);
                if (!in_array(Display::weekdayOf($date), $weekdays, true)) {
                    continue;
                }
                if ($date->lt($from->copy()->startOfDay()) || $date->gt($to->copy()->endOfDay())) {
                    continue;
                }
                $days[$index]['sessions'][] = [
                    'MaLop' => (string) ($class['MaLop'] ?? ''),
                    'TenLop' => (string) ($class['TenLop'] ?? ''),
                    'KyNang' => $skillMap[$class['MaKyNang'] ?? ''] ?? (string) ($class['MaKyNang'] ?? ''),
                    'Phong' => $roomMap[$class['MaPhong'] ?? ''] ?? (string) ($class['MaPhong'] ?? ''),
                    'GiaoVien' => $staffMap[$class['MaGiaoVien'] ?? ''] ?? (string) ($class['MaGiaoVien'] ?? ''),
                    'BatDau' => Display::time($class['GioBatDau'] ?? null),
                    'KetThuc' => Display::time($class['GioKetThuc'] ?? null),
                    'TrangThai' => (string) ($class['TrangThai'] ?? ''),
                    'sort' => (string) ($class['GioBatDau'] ?? '99:99'),
                ];
            }
        }
        $total = 0;
        foreach ($days as $i => $day) {
            usort($days[$i]['sessions'], fn ($a, $b) => strcmp($a['sort'], $b['sort']));
            foreach ($days[$i]['sessions'] as $j => $session) {
                unset($days[$i]['sessions'][$j]['sort']);
            }
            $total += count($days[$i]['sessions']);
        }
        return [
            'start' => $start->format('Y-m-d'),
            'end' => $end->format('Y-m-d'),
            'label' => $start->format('d/m') . ' – ' . $end->format('d/m/Y'),
            'prev' => $start->copy()->subWeek()->format('Y-m-d'),
            'next' => $start->copy()->addWeek()->format('Y-m-d'),
            'today' => now()->startOfWeek(Carbon::MONDAY)->format('Y-m-d'),
            'sessions' => $total,
            'days' => $days,
        ];
    }

    /**
     * Buổi kế tiếp của lớp. Ưu tiên sổ BuoiHoc thật (đã trừ buổi huỷ/đổi lịch),
     * chỉ lùi về lịch cố định khi lớp chưa được sinh buổi nào trong tương lai.
     */
    public function nextSession(array $class): ?string
    {
        if (in_array($class['TrangThai'] ?? '', ['Tạm dừng', 'Đã kết thúc'], true)) {
            return null;
        }
        $classId = (string) ($class['MaLop'] ?? '');
        if ($classId !== '') {
            try {
                $future = $this->m->rows('BuoiHoc', [
                    'MaLop' => $classId,
                    'Ngay' => ['$gte' => Mongo::date(now()->format('Y-m-d'))],
                ], ['sort' => ['Ngay' => 1, 'GioBatDau' => 1]]);
                if ($future) {
                    foreach ($future as $session) {
                        if (($session['TrangThai'] ?? 'Dự kiến') === 'Dự kiến') {
                            return Display::date($session['Ngay'] ?? null, 'Y-m-d');
                        }
                    }
                    // Đã sinh buổi nhưng tất cả đều huỷ/đã dạy: không còn buổi tới.
                    return null;
                }
            } catch (\Throwable) {
                // MongoDB lỗi thì dùng lịch cố định để trang không trắng.
            }
        }
        $days = array_map('intval', (array) ($class['ThuTrongTuan'] ?? []));
        if (!$days) {
            return null;
        }
        $start = Display::toDate($class['NgayBatDau'] ?? null);
        $finish = Display::toDate($class['NgayKetThuc'] ?? null);
        for ($i = 0; $i <= 14; $i++) {
            $date = now()->addDays($i);
            if ($start && $date->lt($start)) {
                continue;
            }
            // G6: tôn trọng NgayKetThuc — lớp đã hết hạn thì không còn buổi tới
            if ($finish && $date->gt($finish)) {
                return null;
            }
            if (in_array(Display::weekdayOf($date), $days, true)) {
                return $date->format('Y-m-d');
            }
        }
        return null;
    }

    /** Buổi sắp tới mà một người được phân công (dùng cho lớp dạy thay ngoài lớp phụ trách). */
    public function nextTeachingSession(string $classId, ?string $maNS = null): ?string
    {
        $maNS = $maNS ?? (string) $this->myId();
        if ($classId === '' || $maNS === '') {
            return null;
        }
        try {
            $rows = $this->m->rows('BuoiHoc', [
                'MaLop' => $classId,
                'Ngay' => ['$gte' => Mongo::date(now()->format('Y-m-d'))],
                '$or' => [['MaGiaoVien' => $maNS]],
                'TrangThai' => 'Dự kiến',
            ], ['sort' => ['Ngay' => 1, 'GioBatDau' => 1], 'limit' => 1]);
            return $rows ? Display::date($rows[0]['Ngay'] ?? null, 'Y-m-d') : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /* ------------------------------------------------------- Sổ buổi học (BuoiHoc) */

    private function durationHours($start, $end): float
    {
        $start = substr((string) $start, 0, 5);
        $end = substr((string) $end, 0, 5);
        if (!preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end)) {
            return 0.0;
        }
        [$h1, $m1] = array_map('intval', explode(':', $start));
        [$h2, $m2] = array_map('intval', explode(':', $end));
        return max(0, ($h2 * 60 + $m2 - $h1 * 60 - $m1)) / 60;
    }

    /** Khoá buổi học suy ra từ lớp + ngày (chống trùng, không cần bảng sinh mã). */
    public function sessionKey(array $input): string
    {
        $class = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($input['MaLop'] ?? 'LH')));
        $class = $class !== '' ? $class : 'LH';
        $date = Display::toDate($input['Ngay'] ?? null)?->format('Ymd') ?: now()->format('Ymd');
        $base = 'B' . $class . '-' . $date;
        $key = $base;
        $suffix = 1;
        while ($this->m->exists('BuoiHoc', ['MaBuoi' => $key])) {
            $key = $base . '-' . (++$suffix);
        }
        return $key;
    }

    private function sessionSummary(array $doc): string
    {
        return Display::date($doc['Ngay'] ?? null) . ' ' . Display::time($doc['GioBatDau'] ?? null)
            . '–' . Display::time($doc['GioKetThuc'] ?? null)
            . ' · phòng ' . (($doc['MaPhong'] ?? '') ?: '—')
            . ' · GV ' . (($doc['MaGiaoVien'] ?? '') ?: '—')
            . ' · ' . ($doc['TrangThai'] ?? '—');
    }

    /** Quy tắc nghiệp vụ cho một buổi học: kế thừa lớp, kiểm tra trùng lịch & trạng thái. */
    private function businessSession(array $doc, ?array $existing): array
    {
        $errors = [];
        if (empty($doc['TrangThai'])) {
            $doc['TrangThai'] = 'Dự kiến';
        }
        if (empty($doc['LoaiBuoi'])) {
            $doc['LoaiBuoi'] = 'Thường';
        }
        $class = $this->m->one('LopHoc', ['MaLop' => (string) ($doc['MaLop'] ?? '')]);
        if (!$class) {
            return [$doc, ['Lớp học không tồn tại']];
        }
        if (!$existing && in_array($class['TrangThai'] ?? '', ['Tạm dừng', 'Đã kết thúc'], true)) {
            $errors[] = 'Lớp ' . $class['MaLop'] . ' đang "' . ($class['TrangThai'] ?? '') . '", không thể sinh thêm buổi';
        }
        foreach (['MaPhong', 'MaGiaoVien'] as $field) {
            if (empty($doc[$field])) {
                $doc[$field] = (string) ($existing[$field] ?? ($class[$field] ?? ''));
            }
        }
        if (empty($doc['GioBatDau'])) {
            $doc['GioBatDau'] = (string) ($class['GioBatDau'] ?? '');
        }
        if (empty($doc['GioKetThuc'])) {
            $doc['GioKetThuc'] = (string) ($class['GioKetThuc'] ?? '');
        }
        $start = substr((string) $doc['GioBatDau'], 0, 5);
        $end = substr((string) $doc['GioKetThuc'], 0, 5);
        if (!$start || !$end) {
            $errors[] = 'Giờ bắt đầu và kết thúc là bắt buộc';
        } elseif ($start >= $end) {
            $errors[] = 'Giờ kết thúc phải sau giờ bắt đầu';
        }
        $date = Display::toDate($doc['Ngay'] ?? null);
        if (!$date) {
            $errors[] = 'Ngày học không hợp lệ';
        } elseif (($doc['LoaiBuoi'] ?? '') !== 'Dạy bù'
            && !in_array(Display::weekdayOf($date), array_map('intval', (array) ($class['ThuTrongTuan'] ?? [])), true)) {
            $errors[] = 'Ngày ' . $date->format('d/m/Y') . ' không thuộc lịch cố định của lớp (chỉ buổi Dạy bù được xếp ngoài lịch)';
        }
        if ($date && ($doc['LoaiBuoi'] ?? '') !== 'Dạy bù') {
            $classStart = Display::toDate($class['NgayBatDau'] ?? null);
            $classEnd = Display::toDate($class['NgayKetThuc'] ?? null);
            if ($classStart && $date->lt($classStart->copy()->startOfDay())) {
                $errors[] = 'Ngày ' . $date->format('d/m/Y') . ' trước ngày khai giảng của lớp';
            }
            if ($classEnd && $date->gt($classEnd->copy()->endOfDay())) {
                $errors[] = 'Ngày ' . $date->format('d/m/Y') . ' sau ngày kết thúc của lớp';
            }
        }
        $teacher = $this->m->one('NhanSu', ['MaNS' => (string) $doc['MaGiaoVien']]);
        if (!$teacher) {
            $errors[] = 'Giáo viên dạy không tồn tại';
        } elseif (($teacher['LoaiNS'] ?? '') !== 'Giáo viên') {
            $errors[] = 'Người dạy buổi học phải có loại nhân sự là Giáo viên';
        } elseif (($teacher['TrangThai'] ?? '') !== 'Đang làm việc') {
            $errors[] = 'Giáo viên ' . $teacher['MaNS'] . ' đang "' . ($teacher['TrangThai'] ?? '') . '", không thể phân công';
        }
        if ($date && $start && $end) {
            $errors = array_merge($errors, $this->sessionConflicts($doc));
        }
        return [$doc, array_values(array_unique($errors))];
    }

    /**
     * Trùng lịch của một buổi: so với buổi khác cùng ngày, lịch cố định các lớp,
     * và chặn 2 buổi/ngày của cùng lớp (Cassandra khoá theo lớp + ngày).
     */
    public function sessionConflicts(array $doc, array $ignoreIds = []): array
    {
        $errors = [];
        $date = Display::toDate($doc['Ngay'] ?? null);
        $start = substr((string) ($doc['GioBatDau'] ?? ''), 0, 5);
        $end = substr((string) ($doc['GioKetThuc'] ?? ''), 0, 5);
        if (!$date || !$start || !$end) {
            return $errors;
        }
        $ignoreIds = array_merge($ignoreIds, [(string) ($doc['MaBuoi'] ?? '')]);
        $others = $this->m->rows('BuoiHoc', [
            'Ngay' => Mongo::date($date->format('Y-m-d')),
            'MaBuoi' => ['$nin' => array_values(array_filter($ignoreIds))],
            'TrangThai' => ['$ne' => 'Đã huỷ'],
        ]);
        $people = array_values(array_filter([
            (string) ($doc['MaGiaoVien'] ?? ''),
        ]));
        foreach ($others as $other) {
            $otherStart = substr((string) ($other['GioBatDau'] ?? ''), 0, 5);
            $otherEnd = substr((string) ($other['GioKetThuc'] ?? ''), 0, 5);
            if (($other['MaLop'] ?? '') === ($doc['MaLop'] ?? '')) {
                $errors[] = 'Lớp đã có buổi ' . $other['MaBuoi'] . ' trong ngày ' . $date->format('d/m/Y') . ' (chỉ 1 buổi/lớp/ngày)';
                continue;
            }
            if ($start >= $otherEnd || $end <= $otherStart) {
                continue;
            }
            if (($other['MaPhong'] ?? '') === ($doc['MaPhong'] ?? '')) {
                $errors[] = 'Trùng phòng ' . $doc['MaPhong'] . ' với buổi ' . $other['MaBuoi'] . ' lớp ' . $other['MaLop'];
            }
            $theirPeople = array_values(array_filter([
                (string) ($other['MaGiaoVien'] ?? ''),
            ]));
            foreach (array_intersect($people, $theirPeople) as $person) {
                $errors[] = 'Trùng nhân sự ' . $person . ' với buổi ' . $other['MaBuoi'] . ' lớp ' . $other['MaLop'];
            }
        }
        // Lịch cố định (kể cả lớp chưa sinh buổi) — chặn trùng giáo viên/phòng với lớp khác
        $weekday = Display::weekdayOf($date);
        foreach ($this->m->rows('LopHoc', [
            'MaLop' => ['$ne' => (string) ($doc['MaLop'] ?? '')],
            'TrangThai' => ['$in' => ['Đang tuyển sinh', 'Đang học']],
        ]) as $other) {
            if (!in_array($weekday, array_map('intval', (array) ($other['ThuTrongTuan'] ?? [])), true)) {
                continue;
            }
            $from = Display::toDate($other['NgayBatDau'] ?? null);
            $to = Display::toDate($other['NgayKetThuc'] ?? null);
            if (($from && $date->lt($from)) || ($to && $date->gt($to))) {
                continue;
            }
            if ($start >= ($other['GioKetThuc'] ?? '') || $end <= ($other['GioBatDau'] ?? '')) {
                continue;
            }
            if (($other['MaPhong'] ?? '') === ($doc['MaPhong'] ?? '')) {
                $errors[] = 'Trùng phòng ' . $doc['MaPhong'] . ' với lịch cố định lớp ' . $other['MaLop'];
            }
            $theirPeople = array_values(array_filter([
                (string) ($other['MaGiaoVien'] ?? ''),
            ]));
            foreach (array_intersect($people, $theirPeople) as $person) {
                $errors[] = 'Trùng nhân sự ' . $person . ' với lịch cố định lớp ' . $other['MaLop'];
            }
        }
        return array_values(array_unique($errors));
    }

    public function findSession(string $id): ?array
    {
        return $this->m->one('BuoiHoc', ['MaBuoi' => $id]);
    }

    /** Buổi học của một lớp, mới nhất trước (dùng cho ô chọn ngày điểm danh). */
    public function sessionsOfClass(string $classId, int $limit = 16): array
    {
        return $this->m->rows('BuoiHoc', ['MaLop' => $classId], ['sort' => ['Ngay' => -1, 'GioBatDau' => -1], 'limit' => $limit]);
    }

    /** Thời khoá biểu tuần đọc từ sổ buổi học (có trạng thái & loại buổi thực tế). */
    public function weekSessions($anchor = null, array $filter = []): array
    {
        $start = $this->weekStart($anchor);
        $end = $start->copy()->addDays(6);
        $where = ['Ngay' => ['$gte' => Mongo::date($start->format('Y-m-d')), '$lte' => Mongo::date($end->format('Y-m-d'))]];
        if ($filter) {
            $where = ['$and' => [$where, $filter]];
        }
        $rows = $this->m->rows('BuoiHoc', $where, ['sort' => ['Ngay' => 1, 'GioBatDau' => 1]]);
        $rooms = array_column($this->m->rows('PhongHoc', [], ['projection' => ['MaPhong' => 1, 'TenPhong' => 1]]), 'TenPhong', 'MaPhong');
        $staff = array_column($this->m->rows('NhanSu', [], ['projection' => ['MaNS' => 1, 'HoTen' => 1]]), 'HoTen', 'MaNS');
        $classes = array_column($this->m->rows('LopHoc', [], ['projection' => ['MaLop' => 1, 'TenLop' => 1]]), 'TenLop', 'MaLop');
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $date = $start->copy()->addDays($i);
            $weekday = Display::weekdayOf($date);
            $days[$date->format('Y-m-d')] = [
                'date' => $date->format('Y-m-d'),
                'label' => Display::WEEKDAYS[$weekday],
                'short' => $date->format('d/m'),
                'today' => $date->isSameDay(now()),
                'weekend' => $weekday === 8,
                'sessions' => [],
            ];
        }
        $stats = ['total' => 0, 'hours' => 0.0, 'cancelled' => 0, 'substitute' => 0, 'taught' => 0];
        foreach ($rows as $row) {
            $key = Display::date($row['Ngay'] ?? null, 'Y-m-d');
            if (!isset($days[$key])) {
                continue;
            }
            $status = (string) ($row['TrangThai'] ?? 'Dự kiến');
            $hours = $this->durationHours($row['GioBatDau'] ?? null, $row['GioKetThuc'] ?? null);
            $stats['total']++;
            if ($status === 'Đã huỷ') {
                $stats['cancelled']++;
            } else {
                $stats['hours'] += $hours;
            }
            if ($status === 'Đã dạy') {
                $stats['taught']++;
            }
            if (($row['LoaiBuoi'] ?? '') === 'Dạy thay') {
                $stats['substitute']++;
            }
            $days[$key]['sessions'][] = [
                'MaBuoi' => (string) ($row['MaBuoi'] ?? ''),
                'MaLop' => (string) ($row['MaLop'] ?? ''),
                'TenLop' => $classes[$row['MaLop'] ?? ''] ?? (string) ($row['MaLop'] ?? ''),
                'Ngay' => $key,
                'BatDau' => Display::time($row['GioBatDau'] ?? null),
                'KetThuc' => Display::time($row['GioKetThuc'] ?? null),
                'MaPhong' => (string) ($row['MaPhong'] ?? ''),
                'Phong' => $rooms[$row['MaPhong'] ?? ''] ?? (string) ($row['MaPhong'] ?? '—'),
                'MaGiaoVien' => (string) ($row['MaGiaoVien'] ?? ''),
                'GiaoVien' => $staff[$row['MaGiaoVien'] ?? ''] ?? (string) ($row['MaGiaoVien'] ?? '—'),
                'LoaiBuoi' => (string) ($row['LoaiBuoi'] ?? 'Thường'),
                'TrangThai' => $status,
                'GhiChu' => (string) ($row['GhiChu'] ?? ''),
                'MaBuoiGoc' => (string) ($row['MaBuoiGoc'] ?? ''),
            ];
        }
        foreach ($days as $i => $day) {
            usort($days[$i]['sessions'], fn ($a, $b) => strcmp($a['BatDau'], $b['BatDau']));
        }
        return [
            'start' => $start->format('Y-m-d'),
            'end' => $end->format('Y-m-d'),
            'label' => $start->format('d/m') . ' – ' . $end->format('d/m/Y'),
            'prev' => $start->copy()->subWeek()->format('Y-m-d'),
            'next' => $start->copy()->addWeek()->format('Y-m-d'),
            'today' => now()->startOfWeek(Carbon::MONDAY)->format('Y-m-d'),
            'days' => array_values($days),
            'stats' => $stats,
        ];
    }

    /** Sinh buổi học từ lịch cố định (idempotent). Trả về số buổi tạo mới/bỏ qua. */
    public function generateSessions(int $weeks = 4, ?string $classId = null): array
    {
        if (!$this->isAdmin() && !app()->runningInConsole()) {
            return ['ok' => false, 'created' => 0, 'skipped' => 0, 'message' => 'Chỉ quản trị viên được sinh buổi học'];
        }
        $weeks = max(1, min(12, $weeks));
        $today = now()->startOfDay();
        $until = $today->copy()->addWeeks($weeks)->subDay();
        $where = ['TrangThai' => ['$in' => ['Đang tuyển sinh', 'Đang học']]];
        if ($classId !== null && $classId !== '') {
            $where['MaLop'] = $classId;
        }
        $created = 0;
        $skipped = 0;
        $touched = [];
        foreach ($this->m->rows('LopHoc', $where) as $class) {
            $days = array_map('intval', (array) ($class['ThuTrongTuan'] ?? []));
            if (!$days) {
                continue;
            }
            $from = (Display::toDate($class['NgayBatDau'] ?? null) ?: $today->copy())->startOfDay();
            if ($from->lt($today)) {
                $from = $today->copy();
            }
            $to = (Display::toDate($class['NgayKetThuc'] ?? null) ?: $until->copy())->startOfDay();
            if ($to->gt($until)) {
                $to = $until->copy();
            }
            if ($to->lt($from)) {
                continue;
            }
            $existing = [];
            foreach ($this->m->rows('BuoiHoc', [
                'MaLop' => $class['MaLop'],
                'Ngay' => ['$gte' => Mongo::date($from->format('Y-m-d')), '$lte' => Mongo::date($to->format('Y-m-d'))],
            ], ['projection' => ['Ngay' => 1, 'MaBuoi' => 1]]) as $row) {
                $existing[Display::date($row['Ngay'] ?? null, 'Y-m-d')] = (string) ($row['MaBuoi'] ?? '');
            }
            $prefix = 'B' . strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $class['MaLop']));
            for ($cursor = $from->copy(); $cursor <= $to; $cursor->addDay()) {
                if (!in_array(Display::weekdayOf($cursor), $days, true)) {
                    continue;
                }
                $day = $cursor->format('Y-m-d');
                if (isset($existing[$day])) {
                    $skipped++;
                    continue;
                }
                $key = $prefix . '-' . $cursor->format('Ymd');
                if ($this->m->exists('BuoiHoc', ['MaBuoi' => $key])) {
                    $skipped++;
                    continue;
                }
                $doc = [
                    'MaBuoi' => $key,
                    'MaLop' => (string) $class['MaLop'],
                    'Ngay' => Mongo::date($day),
                    'GioBatDau' => substr((string) ($class['GioBatDau'] ?? ''), 0, 5),
                    'GioKetThuc' => substr((string) ($class['GioKetThuc'] ?? ''), 0, 5),
                    'MaPhong' => (string) ($class['MaPhong'] ?? ''),
                    'MaGiaoVien' => (string) ($class['MaGiaoVien'] ?? ''),
                    'LoaiBuoi' => 'Thường',
                    'TrangThai' => 'Dự kiến',
                    'GhiChu' => '',
                    'CapNhatLuc' => Mongo::now(),
                ];
                $this->m->put('BuoiHoc', $key, $doc);
                $this->syncSafe('BuoiHoc', $doc);
                $existing[$day] = $key;
                $touched[(string) $class['MaLop']] = true;
                $created++;
            }
        }
        foreach (array_keys($touched) as $touchedClass) {
            $this->k->forget('cache:class:' . $touchedClass);
        }
        $message = 'Đã sinh ' . $created . ' buổi cho ' . $weeks . ' tuần tới'
            . ($skipped > 0 ? ' · bỏ qua ' . $skipped . ' ngày đã có buổi' : '');
        if ($created > 0) {
            $this->audit('Sinh buổi', ['MaLop' => $classId ?: 'Tất cả lớp'], [], ['Sau' => $message], '');
        }
        return ['ok' => true, 'created' => $created, 'skipped' => $skipped, 'message' => $message];
    }

    /** Điểm danh xong thì buổi chuyển sang Đã dạy (nếu còn Dự kiến). */
    public function markSessionTaught(string $classId, string $date, ?string $maBuoi = null): bool
    {
        $doc = $maBuoi ? $this->findSession($maBuoi) : $this->m->one('BuoiHoc', [
            'MaLop' => $classId,
            'Ngay' => Mongo::date($date),
        ]);
        if (!$doc || ($doc['TrangThai'] ?? '') === 'Đã huỷ') {
            return false;
        }
        if (($doc['TrangThai'] ?? '') !== 'Đã dạy') {
            $this->m->put('BuoiHoc', (string) $doc['MaBuoi'], ['TrangThai' => 'Đã dạy', 'CapNhatLuc' => Mongo::now()]);
            $doc['TrangThai'] = 'Đã dạy';
            $this->syncSafe('BuoiHoc', $doc);
            $this->k->forget('cache:class:' . $classId);
        }
        return true;
    }

    /** Ghi nhật ký thao tác lịch (không xoá, phục vụ truy vết). */
    public function audit(string $action, array $doc, array $before, array $after, string $reason = '', string $collection = 'BuoiHoc', string $recordId = ''): void
    {
        try {
            $id = uniqid('LS');
            $this->m->put('LichSuLich', $id, [
                'MaLichSu' => $id,
                'HanhDong' => $action,
                'MaBuoi' => (string) ($doc['MaBuoi'] ?? ''),
                'MaLop' => (string) ($doc['MaLop'] ?? ''),
                'Truoc' => (string) ($before['Sau'] ?? ($before ? $this->sessionSummary($before) : '—')),
                'Sau' => (string) ($after['Sau'] ?? ($after ? $this->sessionSummary($after) : '—')),
                'LyDo' => $reason,
                'NguoiThucHien' => (string) ($this->myId() ?? 'system'),
                'ThoiGian' => Mongo::now(),
            ]);
        } catch (\Throwable) {
        }
        $this->writeAudit(
            $action,
            $collection,
            $recordId !== '' ? $recordId : (string) ($doc['MaBuoi'] ?? $doc['MaLop'] ?? ''),
            $before,
            $after,
            $reason
        );
    }

    /**
     * Nhật ký kiểm toán dùng chung cho mọi collection.
     * Chỉ lưu bản tóm tắt các trường thay đổi, không nhân bản toàn bộ document.
     */
    public function writeAudit(string $action, string $collection, string $recordId, array $before = [], array $after = [], string $reason = '', ?string $actor = null): void
    {
        try {
            $id = uniqid('AUD');
            $changes = [];
            foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $field) {
                if (in_array($field, ['_id', 'CapNhatLuc'], true)) {
                    continue;
                }
                $old = $before[$field] ?? null;
                $new = $after[$field] ?? null;
                if (is_array($old) || is_array($new)) {
                    if (json_encode($old) !== json_encode($new)) {
                        $changes[$field] = ['truoc' => $this->auditValue($old), 'sau' => $this->auditValue($new)];
                    }
                    continue;
                }
                if ((string) $old !== (string) $new) {
                    $changes[$field] = ['truoc' => $this->auditValue($old), 'sau' => $this->auditValue($new)];
                }
            }
            $account = $this->me();
            $this->m->put('AuditLog', $id, [
                'MaAudit' => $id,
                'HanhDong' => $action,
                'Collection' => $collection,
                'MaBanGhi' => $recordId,
                'ThayDoi' => array_slice($changes, 0, 20, true),
                'SoTruongThayDoi' => count($changes),
                'LyDo' => $reason,
                'NguoiThucHien' => $actor ?? (string) ($account['MaNguoiDung'] ?? $this->myId() ?? 'system'),
                'TenNguoiThucHien' => $actor ?? (string) ($account['TenHienThi'] ?? $account['TenDangNhap'] ?? 'system'),
                'VaiTro' => (string) ($account['Quyen'] ?? 'system'),
                'IP' => request()?->ip(),
                'ThoiGian' => Mongo::now(),
            ]);
            Cache::forget('mathcenter:audit_stats');
        } catch (\Throwable) {
            // Audit không được làm hỏng nghiệp vụ chính.
        }
    }

    private function auditValue($value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if ($value instanceof \MongoDB\BSON\UTCDateTime || $value instanceof \DateTimeInterface) {
            return Display::datetime($value);
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_array($value)) {
            return mb_substr(json_encode($value, JSON_UNESCAPED_UNICODE) ?: '', 0, 240);
        }
        return mb_substr((string) $value, 0, 240);
    }

    public function recentAudit(int $limit = 10): array
    {
        try {
            return $this->m->rows('LichSuLich', [], ['sort' => ['ThoiGian' => -1], 'limit' => $limit]);
        } catch (\Throwable) {
            return [];
        }
    }

    /** Người cần nhận thông báo của một buổi: GV, GV gốc và học viên đang học. */
    private function sessionAudience(array $session): array
    {
        $ids = array_filter([
            (string) ($session['MaGiaoVien'] ?? ''),
            (string) ($session['MaGiaoVienGoc'] ?? ''),
        ]);
        try {
            $ids = array_merge($ids, $this->m->distinct('DangKy', 'MaHV', [
                'MaLop' => (string) ($session['MaLop'] ?? ''),
                'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']],
            ]));
        } catch (\Throwable) {
        }
        return array_values(array_unique(array_filter(array_map('strval', $ids))));
    }

    /** Ghi thông báo cho từng người dùng (không chặn luồng chính nếu Mongo lỗi). */
    public function notifyUsers(array $userIds, string $title, string $body, string $link, string $type = 'schedule'): int
    {
        $count = 0;
        foreach (array_values(array_unique(array_filter(array_map('strval', $userIds)))) as $userId) {
            try {
                $id = uniqid('TB');
                $this->m->put('ThongBao', $id, [
                    'MaThongBao' => $id,
                    'MaNguoiDung' => $userId,
                    'TieuDe' => $title,
                    'NoiDung' => $body,
                    'LienKet' => $link,
                    'Loai' => $type,
                    'DaDoc' => false,
                    'TaoLuc' => Mongo::now(),
                ]);
                Cache::forget('mathcenter:notify:' . md5($userId));
                $count++;
            } catch (\Throwable) {
            }
        }
        return $count;
    }

    public function unreadCount(?string $userId = null): int
    {
        $id = $userId ?? (string) ($this->myId() ?? '');
        if ($id === '') {
            return 0;
        }
        try {
            return (int) Cache::remember('mathcenter:notify:' . md5($id), 60, fn () => $this->m->count('ThongBao', [
                'MaNguoiDung' => $id,
                'DaDoc' => false,
            ]));
        } catch (\Throwable) {
            return 0;
        }
    }

    public function notifications(int $limit = 50): array
    {
        $id = (string) ($this->myId() ?? '');
        if ($id === '') {
            return [];
        }
        return $this->m->rows('ThongBao', ['MaNguoiDung' => $id], ['sort' => ['TaoLuc' => -1], 'limit' => $limit]);
    }

    public function markNotificationsRead(?string $id = null): int
    {
        $userId = (string) ($this->myId() ?? '');
        if ($userId === '') {
            return 0;
        }
        $where = ['MaNguoiDung' => $userId, 'DaDoc' => false];
        if ($id !== null && $id !== '') {
            $where['MaThongBao'] = $id;
        }
        $updated = $this->m->db->ThongBao->updateMany($where, ['$set' => ['DaDoc' => true, 'DocLuc' => Mongo::now()]])->getModifiedCount();
        Cache::forget('mathcenter:notify:' . md5($userId));
        return $updated;
    }

    /** Đổi ngày/giờ/phòng của một buổi (chỉ buổi Dự kiến). */
    public function moveSession(string $id, array $input, bool $notify = true): array
    {
        if (!$this->isAdmin()) {
            return ['ok' => false, 'errors' => ['Chỉ quản trị viên được đổi lịch']];
        }
        $doc = $this->findSession($id);
        if (!$doc) {
            return ['ok' => false, 'errors' => ['Không tìm thấy buổi ' . $id]];
        }
        if (($doc['TrangThai'] ?? '') !== 'Dự kiến') {
            return ['ok' => false, 'errors' => ['Chỉ đổi lịch buổi đang ở trạng thái Dự kiến']];
        }
        $before = $doc;
        $doc['Ngay'] = Mongo::date($input['date'] ?? '');
        $doc['GioBatDau'] = substr(trim((string) ($input['start'] ?? '')), 0, 5);
        $doc['GioKetThuc'] = substr(trim((string) ($input['end'] ?? '')), 0, 5);
        $room = trim((string) ($input['room'] ?? ''));
        if ($room !== '') {
            $doc['MaPhong'] = $room;
        }
        $errors = $this->validateSessionSlot($doc);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $reason = trim((string) ($input['reason'] ?? ''));
        $this->m->put('BuoiHoc', $id, [
            'Ngay' => $doc['Ngay'],
            'GioBatDau' => $doc['GioBatDau'],
            'GioKetThuc' => $doc['GioKetThuc'],
            'MaPhong' => $doc['MaPhong'],
            'GhiChu' => $reason !== '' ? $reason : ($doc['GhiChu'] ?? ''),
            'CapNhatLuc' => Mongo::now(),
        ]);
        $doc['GhiChu'] = $reason !== '' ? $reason : ($doc['GhiChu'] ?? '');
        $this->syncSafe('BuoiHoc', $doc);
        $this->audit('Đổi lịch', $doc, $before, $doc, $reason);
        if ($notify) {
            $this->notifyUsers(
                $this->sessionAudience($doc),
                'Đổi lịch lớp ' . $doc['MaLop'],
                'Buổi ' . $id . ' chuyển từ ' . $this->sessionSummary($before) . ' sang ' . $this->sessionSummary($doc)
                    . ($reason !== '' ? '. Lý do: ' . $reason : ''),
                '/schedule?week=' . Display::date($doc['Ngay'], 'Y-m-d'),
                'schedule'
            );
        }
        $this->k->forget('cache:class:' . $doc['MaLop']);
        return ['ok' => true, 'message' => 'Đã đổi lịch buổi ' . $id . ' sang ' . $this->sessionSummary($doc)];
    }

    /** Kiểm tra ngày/giờ/phòng của một buổi trước khi ghi. */
    private function validateSessionSlot(array $doc): array
    {
        $errors = [];
        if (!Display::toDate($doc['Ngay'] ?? null)) {
            $errors[] = 'Ngày học không hợp lệ';
        }
        $start = (string) ($doc['GioBatDau'] ?? '');
        $end = (string) ($doc['GioKetThuc'] ?? '');
        if (!preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end) || $start >= $end) {
            $errors[] = 'Giờ học không hợp lệ (giờ kết thúc phải sau giờ bắt đầu)';
        }
        $room = $this->m->one('PhongHoc', ['MaPhong' => (string) ($doc['MaPhong'] ?? '')]);
        if (!$room) {
            $errors[] = 'Phòng học không tồn tại';
        } elseif (($room['TrangThai'] ?? '') !== 'Sẵn sàng') {
            $errors[] = 'Phòng ' . $room['MaPhong'] . ' đang "' . ($room['TrangThai'] ?? '') . '"';
        }
        if (!$errors) {
            $errors = $this->sessionConflicts($doc);
        }
        return array_values(array_unique($errors));
    }

    /** Huỷ một buổi, giữ nguyên bản ghi để tra cứu lịch sử. */
    public function cancelSession(string $id, string $reason = ''): array
    {
        if (!$this->isAdmin()) {
            return ['ok' => false, 'errors' => ['Chỉ quản trị viên được huỷ buổi']];
        }
        $doc = $this->findSession($id);
        if (!$doc) {
            return ['ok' => false, 'errors' => ['Không tìm thấy buổi ' . $id]];
        }
        if (($doc['TrangThai'] ?? '') === 'Đã huỷ') {
            return ['ok' => false, 'errors' => ['Buổi ' . $id . ' đã được huỷ trước đó']];
        }
        if (($doc['TrangThai'] ?? '') === 'Đã dạy') {
            return ['ok' => false, 'errors' => ['Buổi đã dạy, không thể huỷ (hãy tạo buổi bù nếu cần)']];
        }
        $before = $doc;
        $note = trim($reason);
        $this->m->put('BuoiHoc', $id, [
            'TrangThai' => 'Đã huỷ',
            'GhiChu' => $note !== '' ? $note : 'Huỷ bởi quản trị viên',
            'CapNhatLuc' => Mongo::now(),
        ]);
        $doc['TrangThai'] = 'Đã huỷ';
        $this->syncSafe('BuoiHoc', $doc);
        $this->audit('Huỷ buổi', $doc, $before, $doc, $note);
        $this->notifyUsers(
            $this->sessionAudience($doc),
            'Huỷ buổi lớp ' . $doc['MaLop'],
            'Buổi ' . $this->sessionSummary($before) . ' đã bị huỷ' . ($note !== '' ? '. Lý do: ' . $note : '')
                . '. Quản trị viên có thể xếp buổi bù.',
            '/schedule?week=' . Display::date($doc['Ngay'], 'Y-m-d'),
            'schedule'
        );
        $this->k->forget('cache:class:' . $doc['MaLop']);
        return ['ok' => true, 'message' => 'Đã huỷ buổi ' . $id . ' ngày ' . Display::date($doc['Ngay'] ?? null)];
    }

    /** Phân công giáo viên dạy thay cho một buổi (giữ GV gốc để đối soát). */
    public function substituteSession(string $id, string $teacherId, string $reason = '', bool $notify = true): array
    {
        if (!$this->isAdmin()) {
            return ['ok' => false, 'errors' => ['Chỉ quản trị viên được phân công dạy thay']];
        }
        $doc = $this->findSession($id);
        if (!$doc) {
            return ['ok' => false, 'errors' => ['Không tìm thấy buổi ' . $id]];
        }
        if (($doc['TrangThai'] ?? '') !== 'Dự kiến') {
            return ['ok' => false, 'errors' => ['Chỉ phân công dạy thay cho buổi Dự kiến']];
        }
        $teacherId = trim($teacherId);
        if ($teacherId === '' || $teacherId === (string) ($doc['MaGiaoVien'] ?? '')) {
            return ['ok' => false, 'errors' => ['Giáo viên dạy thay phải khác giáo viên hiện tại']];
        }
        $teacher = $this->m->one('NhanSu', ['MaNS' => $teacherId]);
        if (!$teacher) {
            return ['ok' => false, 'errors' => ['Giáo viên ' . $teacherId . ' không tồn tại']];
        }
        if (($teacher['LoaiNS'] ?? '') !== 'Giáo viên' || ($teacher['TrangThai'] ?? '') !== 'Đang làm việc') {
            return ['ok' => false, 'errors' => ['Giáo viên ' . $teacherId . ' không sẵn sàng nhận lớp']];
        }
        $before = $doc;
        $doc['MaGiaoVienGoc'] = (string) ($doc['MaGiaoVienGoc'] ?? '') !== '' ? $doc['MaGiaoVienGoc'] : (string) ($doc['MaGiaoVien'] ?? '');
        $doc['MaGiaoVien'] = $teacherId;
        $doc['LoaiBuoi'] = 'Dạy thay';
        $errors = $this->sessionConflicts($doc);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $note = trim($reason);
        $this->m->put('BuoiHoc', $id, [
            'MaGiaoVien' => $teacherId,
            'MaGiaoVienGoc' => $doc['MaGiaoVienGoc'],
            'LoaiBuoi' => 'Dạy thay',
            'GhiChu' => $note !== '' ? $note : ('Dạy thay cho ' . $doc['MaGiaoVienGoc']),
            'CapNhatLuc' => Mongo::now(),
        ]);
        $doc['GhiChu'] = $note !== '' ? $note : ('Dạy thay cho ' . $doc['MaGiaoVienGoc']);
        $this->syncSafe('BuoiHoc', $doc);
        $this->audit('Dạy thay', $doc, $before, $doc, $note);
        if ($notify) {
            $this->notifyUsers(
                $this->sessionAudience($doc),
                'Dạy thay lớp ' . $doc['MaLop'],
                'Buổi ' . $this->sessionSummary($doc) . ': GV ' . $teacherId . ' dạy thay cho ' . $doc['MaGiaoVienGoc']
                    . ($note !== '' ? '. Lý do: ' . $note : ''),
                '/schedule?week=' . Display::date($doc['Ngay'], 'Y-m-d'),
                'schedule'
            );
        }
        $this->k->forget('cache:class:' . $doc['MaLop']);
        return ['ok' => true, 'message' => 'Đã phân công ' . $teacherId . ' dạy thay buổi ' . $id];
    }

    /* -------------------------------------------- Yêu cầu đổi ca / nhờ thay GV */

    /** Phạm vi yêu cầu: Admin xem tất cả, GV chỉ thấy yêu cầu mình gửi hoặc được nhờ. */
    private function scheduleRequestScope(): array
    {
        if ($this->isAdmin()) {
            return [];
        }
        $id = (string) ($this->myId() ?? '');
        if ($id === '') {
            return ['_id' => ['$in' => []]];
        }
        return ['$or' => [['MaGiaoVien' => $id], ['MaGiaoVienMoi' => $id]]];
    }

    /** Buổi Dự kiến sắp tới của GV đang đăng nhập (dùng cho form gửi yêu cầu). */
    public function myUpcomingSessions(int $limit = 100): array
    {
        if ($this->role() !== 'GiaoVien') {
            return [];
        }
        $rows = $this->m->rows('BuoiHoc', [
            'MaGiaoVien' => (string) $this->myId(),
            'TrangThai' => 'Dự kiến',
            'Ngay' => ['$gte' => Mongo::date(now()->format('Y-m-d'))],
        ], ['sort' => ['Ngay' => 1, 'GioBatDau' => 1], 'limit' => max(1, $limit)]);
        if (!$rows) {
            return [];
        }
        $classIds = array_values(array_unique(array_map('strval', array_column($rows, 'MaLop'))));
        $roomIds = array_values(array_unique(array_filter(array_map('strval', array_column($rows, 'MaPhong')))));
        $classes = $classIds ? array_column($this->m->rows('LopHoc', ['MaLop' => ['$in' => $classIds]], [
            'projection' => ['MaLop' => 1, 'TenLop' => 1],
        ]), 'TenLop', 'MaLop') : [];
        $rooms = $roomIds ? array_column($this->m->rows('PhongHoc', ['MaPhong' => ['$in' => $roomIds]], [
            'projection' => ['MaPhong' => 1, 'TenPhong' => 1],
        ]), 'TenPhong', 'MaPhong') : [];
        foreach ($rows as $i => $row) {
            $rows[$i]['TenLop'] = $classes[$row['MaLop'] ?? ''] ?? (string) ($row['MaLop'] ?? '');
            $rows[$i]['TenPhong'] = $rooms[$row['MaPhong'] ?? ''] ?? (string) ($row['MaPhong'] ?? '');
            $rows[$i]['NgayText'] = Display::date($row['Ngay'] ?? null);
            $rows[$i]['GioText'] = Display::time($row['GioBatDau'] ?? null) . '–' . Display::time($row['GioKetThuc'] ?? null);
        }
        return $rows;
    }

    /** Giáo viên đang làm việc khác người đang đăng nhập (dùng cho ô chọn dạy thay). */
    public function replacementTeachers(): array
    {
        $rows = $this->m->rows('NhanSu', [
            'LoaiNS' => 'Giáo viên',
            'TrangThai' => 'Đang làm việc',
            'MaNS' => ['$ne' => (string) $this->myId()],
        ], ['sort' => ['MaNS' => 1]]);
        $activeAccounts = array_values(array_unique(array_filter(array_map('strval', $this->m->distinct('TaiKhoan', 'MaNguoiDung', [
            'TrangThai' => 'Hoạt động',
        ])))));
        if (!$activeAccounts) {
            return [];
        }
        return array_values(array_filter(
            $rows,
            fn ($row) => in_array((string) ($row['MaNS'] ?? ''), $activeAccounts, true)
        ));
    }

    /**
     * Danh sách yêu cầu kèm dữ liệu hiển thị. `$conditions` là các mảnh Mongo
     * được nối bằng $and để bộ lọc không ghi đè phạm vi vai trò.
     */
    public function scheduleRequestRows(array $conditions = [], int $limit = 300): array
    {
        $and = [];
        if ($scope = $this->scheduleRequestScope()) {
            $and[] = $scope;
        }
        foreach ($conditions as $condition) {
            if (is_array($condition) && $condition) {
                $and[] = $condition;
            }
        }
        $filter = !$and ? [] : (count($and) === 1 ? $and[0] : ['$and' => $and]);
        $rows = $this->m->rows('YeuCauDoiLich', $filter, [
            'sort' => ['TaoLuc' => -1],
            'limit' => max(1, $limit),
        ]);
        if (!$rows) {
            return [];
        }

        $sessionIds = array_values(array_unique(array_filter(array_map('strval', array_column($rows, 'MaBuoi')))));
        $sessions = $sessionIds ? array_column($this->m->rows('BuoiHoc', ['MaBuoi' => ['$in' => $sessionIds]]), null, 'MaBuoi') : [];
        $classIds = array_values(array_unique(array_filter(array_map('strval', array_merge(
            array_column($rows, 'MaLop'),
            array_column($sessions, 'MaLop')
        )))));
        $staffIds = array_values(array_unique(array_filter(array_map('strval', array_merge(
            array_column($rows, 'MaGiaoVien'),
            array_column($rows, 'MaGiaoVienMoi'),
            array_column($sessions, 'MaGiaoVien'),
            array_column($sessions, 'MaGiaoVienGoc')
        )))));
        $classes = $classIds ? array_column($this->m->rows('LopHoc', ['MaLop' => ['$in' => $classIds]], [
            'projection' => ['MaLop' => 1, 'TenLop' => 1],
        ]), 'TenLop', 'MaLop') : [];
        $staff = $staffIds ? array_column($this->m->rows('NhanSu', ['MaNS' => ['$in' => $staffIds]], [
            'projection' => ['MaNS' => 1, 'HoTen' => 1],
        ]), 'HoTen', 'MaNS') : [];

        foreach ($rows as $i => $row) {
            $session = $sessions[(string) ($row['MaBuoi'] ?? '')] ?? [];
            $classId = (string) ($row['MaLop'] ?? $session['MaLop'] ?? '');
            $rows[$i]['TenLop'] = $classes[$classId] ?? $classId;
            $rows[$i]['TenGiaoVien'] = $staff[$row['MaGiaoVien'] ?? ''] ?? (string) ($row['MaGiaoVien'] ?? '—');
            $rows[$i]['TenGiaoVienMoi'] = $staff[$row['MaGiaoVienMoi'] ?? ''] ?? (string) ($row['MaGiaoVienMoi'] ?? '—');
            $rows[$i]['TenGiaoVienHienTai'] = $staff[$session['MaGiaoVien'] ?? ''] ?? (string) ($session['MaGiaoVien'] ?? '—');
            $rows[$i]['NgayText'] = Display::date($session['Ngay'] ?? $row['NgayMoi'] ?? null);
            $rows[$i]['GioText'] = Display::time($session['GioBatDau'] ?? null) . '–' . Display::time($session['GioKetThuc'] ?? null);
            $rows[$i]['PhongText'] = (string) ($session['MaPhong'] ?? '');
            $rows[$i]['NgayMoiText'] = !empty($row['NgayMoi']) ? Display::date($row['NgayMoi']) : '';
            $rows[$i]['GioMoiText'] = !empty($row['GioBatDauMoi'])
                ? Display::time($row['GioBatDauMoi']) . '–' . Display::time($row['GioKetThucMoi'])
                : '';
            $rows[$i]['TaoLucText'] = Display::datetime($row['TaoLuc'] ?? null);
            $rows[$i]['XuLyLucText'] = Display::datetime($row['XuLyLuc'] ?? null);
            $rows[$i]['BuoiDangDuyet'] = (string) ($session['TrangThai'] ?? '');
        }
        return $rows;
    }

    /** Đếm nhanh các trạng thái yêu cầu trong phạm vi vai trò hiện tại. */
    public function scheduleRequestStats(): array
    {
        $scope = $this->scheduleRequestScope();
        $stats = ['choGv' => 0, 'choDuyet' => 0, 'daDuyet' => 0, 'tuChoi' => 0, 'daHuy' => 0, 'total' => 0];
        if ($this->role() === 'GiaoVien') {
            $id = (string) $this->myId();
            // GV chỉ cần thấy lời nhờ mình nhận và yêu cầu mình gửi đang chờ duyệt.
            $stats['choGv'] = $this->m->count('YeuCauDoiLich', [
                'MaGiaoVienMoi' => $id,
                'TrangThai' => 'Chờ GV nhận',
            ]);
            $stats['choDuyet'] = $this->m->count('YeuCauDoiLich', [
                'MaGiaoVien' => $id,
                'TrangThai' => 'Chờ duyệt',
            ]);
        }
        foreach (self::SCHEDULE_REQUEST_STATUSES as $status) {
            $filter = ['TrangThai' => $status];
            if ($scope) {
                $filter = ['$and' => [$scope, $filter]];
            }
            $count = $this->m->count('YeuCauDoiLich', $filter);
            $stats['total'] += $count;
            if ($this->role() === 'GiaoVien' && in_array($status, ['Chờ GV nhận', 'Chờ duyệt'], true)) {
                continue;
            }
            $stats[match ($status) {
                'Chờ GV nhận' => 'choGv',
                'Chờ duyệt' => 'choDuyet',
                'Đã duyệt' => 'daDuyet',
                'Từ chối' => 'tuChoi',
                default => 'daHuy',
            }] = $count;
        }
        return $stats;
    }

    /** GV gửi yêu cầu đổi ca hoặc nhờ một GV khác dạy thay cho buổi của mình. */
    public function createScheduleRequest(array $input): array
    {
        if ($this->role() !== 'GiaoVien') {
            return ['ok' => false, 'errors' => ['Chỉ giáo viên được gửi yêu cầu đổi ca']];
        }
        $sessionId = trim((string) ($input['id'] ?? ''));
        $type = trim((string) ($input['type'] ?? ''));
        $reason = trim((string) ($input['reason'] ?? ''));
        $session = $sessionId !== '' ? $this->findSession($sessionId) : null;
        if (!$session) {
            return ['ok' => false, 'errors' => ['Không tìm thấy buổi học ' . $sessionId]];
        }
        if ((string) ($session['MaGiaoVien'] ?? '') !== (string) $this->myId()) {
            return ['ok' => false, 'errors' => ['Bạn chỉ gửi yêu cầu cho buổi do mình phụ trách']];
        }
        if (($session['TrangThai'] ?? '') !== 'Dự kiến') {
            return ['ok' => false, 'errors' => ['Chỉ gửi yêu cầu cho buổi đang ở trạng thái Dự kiến']];
        }
        $sessionDate = Display::toDate($session['Ngay'] ?? null);
        if (!$sessionDate || $sessionDate->lt(now()->startOfDay())) {
            return ['ok' => false, 'errors' => ['Chỉ gửi yêu cầu cho buổi từ hôm nay trở đi']];
        }
        if (!in_array($type, self::SCHEDULE_REQUEST_TYPES, true)) {
            return ['ok' => false, 'errors' => ['Loại yêu cầu không hợp lệ']];
        }
        $pending = $this->m->exists('YeuCauDoiLich', [
            'MaBuoi' => $sessionId,
            'TrangThai' => ['$in' => ['Chờ GV nhận', 'Chờ duyệt']],
        ]);
        if ($pending) {
            return ['ok' => false, 'errors' => ['Buổi này đã có yêu cầu đang chờ xử lý']];
        }
        if (mb_strlen($reason) > 300) {
            return ['ok' => false, 'errors' => ['Lý do tối đa 300 ký tự']];
        }

        $doc = [
            'MaYeuCau' => 'YC' . strtoupper(uniqid()),
            'MaBuoi' => $sessionId,
            'MaLop' => (string) ($session['MaLop'] ?? ''),
            'MaGiaoVien' => (string) $this->myId(),
            'LoaiYeuCau' => $type,
            'MaGiaoVienMoi' => '',
            'NgayMoi' => null,
            'GioBatDauMoi' => '',
            'GioKetThucMoi' => '',
            'MaPhongMoi' => '',
            'LyDo' => $reason,
            'TrangThai' => 'Chờ duyệt',
            'PhanHoi' => '',
            'NguoiXuLy' => '',
            'XuLyLuc' => null,
            'TaoLuc' => Mongo::now(),
            'CapNhatLuc' => Mongo::now(),
        ];

        if ($type === 'Đổi ca') {
            $date = trim((string) ($input['date'] ?? ''));
            $start = substr(trim((string) ($input['start'] ?? '')), 0, 5);
            $end = substr(trim((string) ($input['end'] ?? '')), 0, 5);
            $room = trim((string) ($input['room'] ?? ''));
            if ($date === '' || !Display::toDate($date)) {
                return ['ok' => false, 'errors' => ['Vui lòng chọn ngày mới hợp lệ']];
            }
            if ($start === '' || $end === '' || $start >= $end) {
                return ['ok' => false, 'errors' => ['Giờ mới không hợp lệ (kết thúc phải sau bắt đầu)']];
            }
            if (Display::toDate($date)->lt(now()->startOfDay())) {
                return ['ok' => false, 'errors' => ['Ngày mới phải từ hôm nay trở đi']];
            }
            $candidate = $session;
            $candidate['Ngay'] = Mongo::date($date);
            $candidate['GioBatDau'] = $start;
            $candidate['GioKetThuc'] = $end;
            if ($room !== '') {
                $candidate['MaPhong'] = $room;
            }
            $errors = $this->validateSessionSlot($candidate);
            if ($errors) {
                return ['ok' => false, 'errors' => $errors];
            }
            if (Display::date($session['Ngay'] ?? null, 'Y-m-d') === $date
                && Display::time($session['GioBatDau'] ?? null) === $start
                && Display::time($session['GioKetThuc'] ?? null) === $end
                && (string) ($session['MaPhong'] ?? '') === (string) $candidate['MaPhong']) {
                return ['ok' => false, 'errors' => ['Ngày, giờ và phòng mới chưa thay đổi so với buổi hiện tại']];
            }
            $doc['NgayMoi'] = $candidate['Ngay'];
            $doc['GioBatDauMoi'] = $start;
            $doc['GioKetThucMoi'] = $end;
            $doc['MaPhongMoi'] = (string) ($candidate['MaPhong'] ?? '');
        } else {
            $teacherId = trim((string) ($input['teacher'] ?? ''));
            if ($teacherId === '' || $teacherId === (string) $this->myId()) {
                return ['ok' => false, 'errors' => ['Vui lòng chọn giáo viên dạy thay khác bạn']];
            }
            $teacher = $this->m->one('NhanSu', ['MaNS' => $teacherId]);
            if (!$teacher) {
                return ['ok' => false, 'errors' => ['Giáo viên ' . $teacherId . ' không tồn tại']];
            }
            if (($teacher['LoaiNS'] ?? '') !== 'Giáo viên' || ($teacher['TrangThai'] ?? '') !== 'Đang làm việc') {
                return ['ok' => false, 'errors' => ['Giáo viên ' . $teacherId . ' không sẵn sàng nhận dạy thay']];
            }
            if (!$this->m->exists('TaiKhoan', ['MaNguoiDung' => $teacherId, 'TrangThai' => 'Hoạt động'])) {
                return ['ok' => false, 'errors' => ['Giáo viên ' . $teacherId . ' chưa có tài khoản hoạt động để nhận lời']];
            }
            $candidate = $session;
            $candidate['MaGiaoVien'] = $teacherId;
            $errors = $this->sessionConflicts($candidate);
            if ($errors) {
                return ['ok' => false, 'errors' => $errors];
            }
            $doc['MaGiaoVienMoi'] = $teacherId;
            $doc['TrangThai'] = 'Chờ GV nhận';
        }
        $this->m->put('YeuCauDoiLich', $doc['MaYeuCau'], $doc);
        $summary = $this->sessionSummary($session);
        $this->writeAudit('Gửi yêu cầu đổi lịch', 'YeuCauDoiLich', $doc['MaYeuCau'], [], $doc, $reason);
        $this->notifyUsers(
            $this->adminUserIds(),
            'Yêu cầu ' . mb_strtolower($type) . ' từ GV ' . $this->myId(),
            'GV ' . $this->myId() . ' gửi yêu cầu ' . mb_strtolower($type) . ' cho buổi ' . $summary
                . ($reason !== '' ? '. Lý do: ' . $reason : ''),
            '/schedule/requests?tt=' . urlencode($doc['TrangThai']),
            'schedule'
        );
        if ($doc['MaGiaoVienMoi'] !== '') {
            $this->notifyUsers(
                [$doc['MaGiaoVienMoi']],
                'Đề nghị dạy thay lớp ' . $doc['MaLop'],
                'GV ' . $this->myId() . ' nhờ bạn dạy thay buổi ' . $summary
                    . ($reason !== '' ? '. Lý do: ' . $reason : '')
                    . '. Vào mục Yêu cầu đổi ca để nhận hoặc từ chối.',
                '/schedule/requests?tt=' . urlencode('Chờ GV nhận'),
                'schedule'
            );
        }
        return [
            'ok' => true,
            'id' => $doc['MaYeuCau'],
            'message' => $type === 'Thay giáo viên'
                ? 'Đã gửi yêu cầu — chờ GV ' . $doc['MaGiaoVienMoi'] . ' nhận lời'
                : 'Đã gửi yêu cầu đổi ca — chờ quản trị viên duyệt',
        ];
    }

    /** GV được nhờ dạy thay phản hồi: nhận (chuyển admin duyệt) hoặc từ chối. */
    public function respondScheduleRequest(string $id, bool $accept, string $note = ''): array
    {
        if ($this->role() !== 'GiaoVien') {
            return ['ok' => false, 'errors' => ['Chỉ giáo viên được phản hồi lời nhờ dạy thay']];
        }
        $doc = $this->m->one('YeuCauDoiLich', ['MaYeuCau' => $id]);
        if (!$doc) {
            return ['ok' => false, 'errors' => ['Không tìm thấy yêu cầu ' . $id]];
        }
        if ((string) ($doc['MaGiaoVienMoi'] ?? '') !== (string) $this->myId()) {
            return ['ok' => false, 'errors' => ['Chỉ giáo viên được nhờ mới phản hồi được yêu cầu này']];
        }
        if (($doc['TrangThai'] ?? '') !== 'Chờ GV nhận') {
            return ['ok' => false, 'errors' => ['Yêu cầu này không còn chờ giáo viên nhận']];
        }
        $note = trim($note);
        if (mb_strlen($note) > 300) {
            return ['ok' => false, 'errors' => ['Phản hồi tối đa 300 ký tự']];
        }
        if ($accept) {
            $session = $this->findSession((string) ($doc['MaBuoi'] ?? ''));
            if (!$session || ($session['TrangThai'] ?? '') !== 'Dự kiến') {
                return ['ok' => false, 'errors' => ['Buổi học không còn ở trạng thái Dự kiến']];
            }
            $candidate = $session;
            $candidate['MaGiaoVien'] = (string) $this->myId();
            $errors = $this->sessionConflicts($candidate);
            if ($errors) {
                return ['ok' => false, 'errors' => $errors];
            }
        }
        $status = $accept ? 'Chờ duyệt' : 'Từ chối';
        $this->m->put('YeuCauDoiLich', $id, [
            'TrangThai' => $status,
            'PhanHoi' => $note,
            'NguoiXuLy' => (string) $this->myId(),
            'XuLyLuc' => Mongo::now(),
            'CapNhatLuc' => Mongo::now(),
        ]);
        $after = array_merge($doc, ['TrangThai' => $status, 'PhanHoi' => $note, 'NguoiXuLy' => (string) $this->myId()]);
        $this->writeAudit(
            $accept ? 'GV nhận dạy thay' : 'GV từ chối dạy thay',
            'YeuCauDoiLich',
            $id,
            $doc,
            $after,
            $note
        );
        $session = $this->findSession((string) ($doc['MaBuoi'] ?? '')) ?? [];
        $summary = $session ? $this->sessionSummary($session) : ('buổi ' . ($doc['MaBuoi'] ?? '—'));
        $recipients = array_values(array_unique(array_filter(array_merge(
            [(string) ($doc['MaGiaoVien'] ?? '')],
            $this->adminUserIds()
        ))));
        $this->notifyUsers(
            $recipients,
            ($accept ? 'GV nhận dạy thay' : 'GV từ chối dạy thay') . ' lớp ' . ($doc['MaLop'] ?? ''),
            'GV ' . $this->myId() . ($accept ? ' đã nhận' : ' đã từ chối') . ' dạy thay buổi ' . $summary
                . ($note !== '' ? '. Phản hồi: ' . $note : '')
                . ($accept ? '. Yêu cầu đang chờ quản trị viên duyệt.' : '.'),
            '/schedule/requests?tt=' . urlencode($status),
            'schedule'
        );
        return [
            'ok' => true,
            'message' => $accept
                ? 'Đã nhận dạy thay — yêu cầu chuyển quản trị viên duyệt'
                : 'Đã từ chối dạy thay — quản trị viên đã nhận thông báo',
        ];
    }

    /** Admin duyệt yêu cầu: áp thay đổi vào sổ buổi học và thông báo học viên lớp. */
    public function approveScheduleRequest(string $id, string $note = ''): array
    {
        if (!$this->isAdmin()) {
            return ['ok' => false, 'errors' => ['Chỉ quản trị viên được duyệt yêu cầu']];
        }
        $doc = $this->m->one('YeuCauDoiLich', ['MaYeuCau' => $id]);
        if (!$doc) {
            return ['ok' => false, 'errors' => ['Không tìm thấy yêu cầu ' . $id]];
        }
        if (($doc['TrangThai'] ?? '') !== 'Chờ duyệt') {
            return ['ok' => false, 'errors' => ['Chỉ duyệt yêu cầu đang chờ quản trị viên']];
        }
        $session = $this->findSession((string) ($doc['MaBuoi'] ?? ''));
        if (!$session) {
            return ['ok' => false, 'errors' => ['Buổi học của yêu cầu không còn tồn tại']];
        }
        if (($session['TrangThai'] ?? '') !== 'Dự kiến') {
            return ['ok' => false, 'errors' => ['Buổi học không còn ở trạng thái Dự kiến']];
        }
        if ((string) ($session['MaGiaoVien'] ?? '') !== (string) ($doc['MaGiaoVien'] ?? '')) {
            return ['ok' => false, 'errors' => ['Giáo viên hiện tại của buổi đã thay đổi — không thể áp yêu cầu cũ']];
        }
        $note = trim($note);
        if (mb_strlen($note) > 300) {
            return ['ok' => false, 'errors' => ['Ghi chú duyệt tối đa 300 ký tự']];
        }
        $reason = trim((string) ($doc['LyDo'] ?? ''));
        if (($doc['LoaiYeuCau'] ?? '') === 'Đổi ca') {
            $result = $this->moveSession((string) $doc['MaBuoi'], [
                'date' => Display::date($doc['NgayMoi'] ?? null, 'Y-m-d'),
                'start' => (string) ($doc['GioBatDauMoi'] ?? ''),
                'end' => (string) ($doc['GioKetThucMoi'] ?? ''),
                'room' => (string) ($doc['MaPhongMoi'] ?? ''),
                'reason' => $reason,
            ], false);
        } else {
            $result = $this->substituteSession(
                (string) $doc['MaBuoi'],
                (string) ($doc['MaGiaoVienMoi'] ?? ''),
                $reason,
                false
            );
        }
        if (empty($result['ok'])) {
            return $result;
        }
        $status = 'Đã duyệt';
        $this->m->put('YeuCauDoiLich', $id, [
            'TrangThai' => $status,
            'PhanHoi' => $note !== '' ? $note : (string) ($doc['PhanHoi'] ?? ''),
            'NguoiXuLy' => (string) $this->myId(),
            'XuLyLuc' => Mongo::now(),
            'CapNhatLuc' => Mongo::now(),
        ]);
        $after = array_merge($doc, [
            'TrangThai' => $status,
            'PhanHoi' => $note !== '' ? $note : (string) ($doc['PhanHoi'] ?? ''),
            'NguoiXuLy' => (string) $this->myId(),
        ]);
        $this->writeAudit('Duyệt yêu cầu đổi lịch', 'YeuCauDoiLich', $id, $doc, $after, $note);
        $updated = $this->findSession((string) $doc['MaBuoi']) ?? $session;
        $body = 'Yêu cầu ' . mb_strtolower((string) ($doc['LoaiYeuCau'] ?? '')) . ' của GV ' . ($doc['MaGiaoVien'] ?? '')
            . ' đã được quản trị viên duyệt. Buổi học mới: ' . $this->sessionSummary($updated)
            . ($note !== '' ? '. Ghi chú: ' . $note : '');
        $this->notifyUsers(
            $this->sessionAudience($updated),
            'Lịch học lớp ' . ($doc['MaLop'] ?? '') . ' đã thay đổi',
            $body,
            '/academic/schedule?week=' . Display::date($updated['Ngay'] ?? null, 'Y-m-d'),
            'schedule'
        );
        return ['ok' => true, 'message' => 'Đã duyệt yêu cầu ' . $id . ' — học viên lớp ' . ($doc['MaLop'] ?? '') . ' đã được thông báo'];
    }

    /** Admin từ chối yêu cầu và thông báo cho GV gửi + GV được nhờ (nếu có). */
    public function rejectScheduleRequest(string $id, string $note = ''): array
    {
        if (!$this->isAdmin()) {
            return ['ok' => false, 'errors' => ['Chỉ quản trị viên được từ chối yêu cầu']];
        }
        $doc = $this->m->one('YeuCauDoiLich', ['MaYeuCau' => $id]);
        if (!$doc) {
            return ['ok' => false, 'errors' => ['Không tìm thấy yêu cầu ' . $id]];
        }
        if (!in_array($doc['TrangThai'] ?? '', ['Chờ GV nhận', 'Chờ duyệt'], true)) {
            return ['ok' => false, 'errors' => ['Chỉ từ chối yêu cầu đang chờ xử lý']];
        }
        $note = trim($note);
        if (mb_strlen($note) > 300) {
            return ['ok' => false, 'errors' => ['Lý do từ chối tối đa 300 ký tự']];
        }
        $this->m->put('YeuCauDoiLich', $id, [
            'TrangThai' => 'Từ chối',
            'PhanHoi' => $note !== '' ? $note : (string) ($doc['PhanHoi'] ?? ''),
            'NguoiXuLy' => (string) $this->myId(),
            'XuLyLuc' => Mongo::now(),
            'CapNhatLuc' => Mongo::now(),
        ]);
        $after = array_merge($doc, [
            'TrangThai' => 'Từ chối',
            'PhanHoi' => $note !== '' ? $note : (string) ($doc['PhanHoi'] ?? ''),
            'NguoiXuLy' => (string) $this->myId(),
        ]);
        $this->writeAudit('Từ chối yêu cầu đổi lịch', 'YeuCauDoiLich', $id, $doc, $after, $note);
        $this->notifyUsers(
            [(string) ($doc['MaGiaoVien'] ?? ''), (string) ($doc['MaGiaoVienMoi'] ?? '')],
            'Yêu cầu đổi lịch lớp ' . ($doc['MaLop'] ?? '') . ' bị từ chối',
            'Quản trị viên đã từ chối yêu cầu ' . mb_strtolower((string) ($doc['LoaiYeuCau'] ?? ''))
                . ' cho buổi ' . ($doc['MaBuoi'] ?? '') . ($note !== '' ? '. Lý do: ' . $note : ''),
            '/schedule/requests',
            'schedule'
        );
        return ['ok' => true, 'message' => 'Đã từ chối yêu cầu ' . $id];
    }

    /** GV tự huỷ yêu cầu khi chưa được duyệt. */
    public function cancelScheduleRequest(string $id): array
    {
        if ($this->role() !== 'GiaoVien') {
            return ['ok' => false, 'errors' => ['Chỉ giáo viên gửi yêu cầu mới được huỷ']];
        }
        $doc = $this->m->one('YeuCauDoiLich', ['MaYeuCau' => $id]);
        if (!$doc) {
            return ['ok' => false, 'errors' => ['Không tìm thấy yêu cầu ' . $id]];
        }
        if ((string) ($doc['MaGiaoVien'] ?? '') !== (string) $this->myId()) {
            return ['ok' => false, 'errors' => ['Chỉ người gửi yêu cầu mới được huỷ']];
        }
        if (!in_array($doc['TrangThai'] ?? '', ['Chờ GV nhận', 'Chờ duyệt'], true)) {
            return ['ok' => false, 'errors' => ['Chỉ huỷ yêu cầu đang chờ xử lý']];
        }
        $this->m->put('YeuCauDoiLich', $id, [
            'TrangThai' => 'Đã huỷ',
            'NguoiXuLy' => (string) $this->myId(),
            'XuLyLuc' => Mongo::now(),
            'CapNhatLuc' => Mongo::now(),
        ]);
        $after = array_merge($doc, ['TrangThai' => 'Đã huỷ', 'NguoiXuLy' => (string) $this->myId()]);
        $this->writeAudit('Huỷ yêu cầu đổi lịch', 'YeuCauDoiLich', $id, $doc, $after);
        if (($doc['MaGiaoVienMoi'] ?? '') !== '') {
            $this->notifyUsers(
                [(string) $doc['MaGiaoVienMoi']],
                'Yêu cầu dạy thay lớp ' . ($doc['MaLop'] ?? '') . ' đã được huỷ',
                'GV ' . $this->myId() . ' đã huỷ lời nhờ dạy thay buổi ' . ($doc['MaBuoi'] ?? '') . '.',
                '/schedule/requests',
                'schedule'
            );
        }
        return ['ok' => true, 'message' => 'Đã huỷ yêu cầu ' . $id];
    }

    /** Tạo buổi dạy bù liên kết với buổi gốc (khác ngày để giữ 1 buổi/lớp/ngày). */
    public function makeupSession(string $originId, array $input): array
    {
        if (!$this->isAdmin()) {
            return ['ok' => false, 'errors' => ['Chỉ quản trị viên được tạo buổi bù']];
        }
        $origin = $this->findSession($originId);
        if (!$origin) {
            return ['ok' => false, 'errors' => ['Không tìm thấy buổi gốc ' . $originId]];
        }
        $date = trim((string) ($input['date'] ?? ''));
        if ($date === '' || Display::date($origin['Ngay'] ?? null, 'Y-m-d') === $date) {
            return ['ok' => false, 'errors' => ['Buổi bù phải diễn ra ở ngày khác buổi gốc (mỗi lớp tối đa 1 buổi/ngày)']];
        }
        $teacherId = trim((string) ($input['teacher'] ?? '')) ?: (string) ($origin['MaGiaoVien'] ?? '');
        $doc = [
            'MaLop' => (string) ($origin['MaLop'] ?? ''),
            'Ngay' => Mongo::date($date),
            'GioBatDau' => substr(trim((string) ($input['start'] ?? '')), 0, 5) ?: substr((string) ($origin['GioBatDau'] ?? ''), 0, 5),
            'GioKetThuc' => substr(trim((string) ($input['end'] ?? '')), 0, 5) ?: substr((string) ($origin['GioKetThuc'] ?? ''), 0, 5),
            'MaPhong' => trim((string) ($input['room'] ?? '')) ?: (string) ($origin['MaPhong'] ?? ''),
            'MaGiaoVien' => $teacherId,
            'LoaiBuoi' => 'Dạy bù',
            'MaBuoiGoc' => $originId,
            'MaGiaoVienGoc' => (string) ($origin['MaGiaoVienGoc'] ?? $origin['MaGiaoVien'] ?? ''),
            'TrangThai' => 'Dự kiến',
            'GhiChu' => trim((string) ($input['reason'] ?? '')),
        ];
        $errors = $this->validateSessionSlot($doc);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $teacher = $this->m->one('NhanSu', ['MaNS' => $teacherId]);
        if (!$teacher) {
            return ['ok' => false, 'errors' => ['Giáo viên dạy bù không tồn tại']];
        }
        if (($teacher['LoaiNS'] ?? '') !== 'Giáo viên') {
            return ['ok' => false, 'errors' => ['Người dạy buổi bù phải có loại nhân sự là Giáo viên']];
        }
        if (($teacher['TrangThai'] ?? '') !== 'Đang làm việc') {
            return ['ok' => false, 'errors' => ['Giáo viên ' . $teacherId . ' đang "' . ($teacher['TrangThai'] ?? '') . '", không thể phân công']];
        }
        $doc['MaBuoi'] = $this->sessionKey($doc);
        $doc['CapNhatLuc'] = Mongo::now();
        $this->m->put('BuoiHoc', $doc['MaBuoi'], $doc);
        $this->syncSafe('BuoiHoc', $doc);
        $this->audit('Tạo buổi bù', $doc, $origin, $doc, $doc['GhiChu']);
        $this->notifyUsers(
            $this->sessionAudience($doc),
            'Lịch dạy bù lớp ' . $doc['MaLop'],
            'Buổi bù ' . $this->sessionSummary($doc) . ' thay cho buổi ' . $originId . ' ngày ' . Display::date($origin['Ngay'] ?? null)
                . ($doc['GhiChu'] !== '' ? '. Ghi chú: ' . $doc['GhiChu'] : ''),
            '/schedule?week=' . Display::date($doc['Ngay'], 'Y-m-d'),
            'schedule'
        );
        $this->k->forget('cache:class:' . $doc['MaLop']);
        return ['ok' => true, 'message' => 'Đã tạo buổi bù ' . $doc['MaBuoi'] . ' ngày ' . Display::date($doc['Ngay'])];
    }

    /* ------------------------------------------- Tải giảng dạy & gợi ý phân công */

    /** Tải giảng dạy theo tuần: lớp, buổi kế hoạch, giờ, học viên và cảnh báo quá tải. */
    public function teacherLoad(?string $from = null, ?string $to = null): array
    {
        $start = Display::toDate($from) ?: now()->startOfWeek(Carbon::MONDAY);
        $start = $start->copy()->startOfDay();
        $end = Display::toDate($to) ?: $start->copy()->endOfWeek(Carbon::SUNDAY);
        $end = $end->copy()->endOfDay();
        $rows = [];
        foreach ($this->m->rows('NhanSu', [
            'LoaiNS' => 'Giáo viên',
            'TrangThai' => ['$ne' => 'Đã nghỉ'],
        ], ['sort' => ['MaNS' => 1]]) as $staff) {
            $id = (string) $staff['MaNS'];
            $rows[$id] = [
                'MaNS' => $id,
                'HoTen' => (string) ($staff['HoTen'] ?? $id),
                'LoaiNS' => (string) ($staff['LoaiNS'] ?? ''),
                'ChuyenNganh' => (string) ($staff['ChuyenNganh'] ?? ''),
                'classes' => [],
                'students' => 0,
                'planSessions' => 0,
                'planHours' => 0.0,
                'daySessions' => array_fill_keys([2, 3, 4, 5, 6, 7, 8], 0),
                'dayHours' => array_fill_keys([2, 3, 4, 5, 6, 7, 8], 0.0),
                'actual' => 0,
                'taught' => 0,
                'cancelled' => 0,
                'substitute' => 0,
                'replaced' => 0,
                'actualHours' => 0.0,
                'warnings' => [],
            ];
        }
        $classes = $this->m->rows('LopHoc', ['TrangThai' => ['$in' => ['Đang tuyển sinh', 'Đang học']]]);
        $seats = $this->seatCounts(array_column($classes, 'MaLop'));
        foreach ($classes as $class) {
            $days = array_values(array_unique(array_map('intval', (array) ($class['ThuTrongTuan'] ?? []))));
            if (!$days) {
                continue;
            }
            $hours = $this->durationHours($class['GioBatDau'] ?? null, $class['GioKetThuc'] ?? null);
            foreach (['MaGiaoVien' => 'main'] as $field => $role) {
                $id = (string) ($class[$field] ?? '');
                if ($id === '' || !isset($rows[$id])) {
                    continue;
                }
                $rows[$id]['classes'][] = (string) $class['MaLop'];
                $rows[$id]['planSessions'] += count($days);
                $rows[$id]['planHours'] += $hours * count($days);
                foreach ($days as $day) {
                    $rows[$id]['daySessions'][$day] = ($rows[$id]['daySessions'][$day] ?? 0) + 1;
                    $rows[$id]['dayHours'][$day] = ($rows[$id]['dayHours'][$day] ?? 0) + $hours;
                }
                if ($role === 'main') {
                    $rows[$id]['students'] += (int) ($seats[$class['MaLop']] ?? 0);
                }
            }
        }
        $sessions = $this->m->rows('BuoiHoc', [
            'Ngay' => ['$gte' => Mongo::date($start->format('Y-m-d')), '$lte' => Mongo::date($end->format('Y-m-d'))],
        ]);
        foreach ($sessions as $session) {
            $status = (string) ($session['TrangThai'] ?? 'Dự kiến');
            foreach (['MaGiaoVien'] as $field) {
                $id = (string) ($session[$field] ?? '');
                if ($id === '' || !isset($rows[$id])) {
                    continue;
                }
                $rows[$id]['actual']++;
                if ($status === 'Đã dạy') {
                    $rows[$id]['taught']++;
                    $rows[$id]['actualHours'] += $this->durationHours($session['GioBatDau'] ?? null, $session['GioKetThuc'] ?? null);
                }
                if ($status === 'Đã huỷ') {
                    $rows[$id]['cancelled']++;
                }
                if (($session['LoaiBuoi'] ?? '') === 'Dạy thay' && $field === 'MaGiaoVien') {
                    $rows[$id]['substitute']++;
                }
            }
            $origin = (string) ($session['MaGiaoVienGoc'] ?? '');
            if ($origin !== '' && $origin !== (string) ($session['MaGiaoVien'] ?? '') && isset($rows[$origin])) {
                $rows[$origin]['replaced']++;
            }
        }
        foreach ($rows as $id => $row) {
            $maxDay = max($row['daySessions']);
            if ($row['planHours'] > 12) {
                $rows[$id]['warnings'][] = 'Quá tải: ' . number_format($row['planHours'], 1, ',', '.') . 'h/tuần (>12h)';
            }
            if ($maxDay >= 3) {
                $rows[$id]['warnings'][] = 'Dồn ' . $maxDay . ' lớp trong một ngày';
            }
            if (count(array_filter($row['daySessions'])) >= 6) {
                $rows[$id]['warnings'][] = 'Dạy ' . count(array_filter($row['daySessions'])) . ' ngày/tuần';
            }
            $rows[$id]['classes'] = array_values(array_unique($row['classes']));
        }
        $rows = array_values($rows);
        usort($rows, fn ($a, $b) => $b['planHours'] <=> $a['planHours']);
        return [
            'rows' => $rows,
            'start' => $start->format('Y-m-d'),
            'end' => $end->format('Y-m-d'),
            'label' => $start->format('d/m') . ' – ' . $end->format('d/m/Y'),
            'totals' => [
                'teachers' => count(array_filter($rows, fn ($r) => $r['LoaiNS'] === 'Giáo viên')),
                'sessions' => array_sum(array_column($rows, 'planSessions')),
                'hours' => array_sum(array_column($rows, 'planHours')),
                'warnings' => count(array_filter($rows, fn ($r) => $r['warnings'])),
            ],
        ];
    }

    /** Nhân sự có đang bận ở khung giờ này không (lịch cố định hoặc buổi đã sinh). */
    public function staffBusy(string $maNS, string $date, string $start, string $end): ?string
    {
        $day = Display::toDate($date);
        if (!$day || $start >= $end) {
            return null;
        }
        $weekday = Display::weekdayOf($day);
        foreach ($this->m->rows('LopHoc', ['TrangThai' => ['$in' => ['Đang tuyển sinh', 'Đang học']]]) as $class) {
            if (!in_array($weekday, array_map('intval', (array) ($class['ThuTrongTuan'] ?? [])), true)) {
                continue;
            }
            $from = Display::toDate($class['NgayBatDau'] ?? null);
            $to = Display::toDate($class['NgayKetThuc'] ?? null);
            if (($from && $day->lt($from)) || ($to && $day->gt($to))) {
                continue;
            }
            if ((string) ($class['MaGiaoVien'] ?? '') !== $maNS) {
                continue;
            }
            if ($start < ($class['GioKetThuc'] ?? '') && $end > ($class['GioBatDau'] ?? '')) {
                return 'lớp ' . $class['MaLop'];
            }
        }
        foreach ($this->m->rows('BuoiHoc', [
            'Ngay' => Mongo::date($date),
            'TrangThai' => ['$ne' => 'Đã huỷ'],
        ]) as $session) {
            if ((string) ($session['MaGiaoVien'] ?? '') !== $maNS) {
                continue;
            }
            if ($start < ($session['GioKetThuc'] ?? '') && $end > ($session['GioBatDau'] ?? '')) {
                return 'buổi ' . $session['MaBuoi'];
            }
        }
        return null;
    }

    /**
     * Gợi ý giáo viên cho một khung giờ: kết hợp kinh nghiệm cùng khoá (Neo4j),
     * tải tuần này (Mongo) và lịch bận thực tế. Trả về top N kèm lý do.
     */
    public function suggestTeachers(string $skillId, string $date, string $start, string $end, int $limit = 3): array
    {
        $skill = $this->m->one('KyNang', ['MaKyNang' => $skillId]);
        if (!$skill || $date === '' || $start >= $end) {
            return [];
        }
        $experience = [];
        try {
            foreach ($this->g->query(
                'MATCH (n:NhanSu)-[:PHU_TRACH]->(l:LopHoc)-[:CO_LOP]->(k:KyNang)
                 WHERE k.maKyNang = $skill
                 RETURN n.maNS AS maNS, count(DISTINCT l) AS classes, collect(DISTINCT l.maLop)[0..3] AS samples',
                ['skill' => $skillId]
            ) as $row) {
                $experience[(string) ($row['row'][0] ?? '')] = [
                    'classes' => (int) ($row['row'][1] ?? 0),
                    'samples' => array_map('strval', (array) ($row['row'][2] ?? [])),
                ];
            }
        } catch (\Throwable) {
            // Neo4j lỗi thì vẫn gợi ý theo tải + lịch bận (không chặn trang)
        }
        $load = [];
        foreach ($this->teacherLoad()['rows'] as $row) {
            $load[$row['MaNS']] = $row;
        }
        $skillMajor = mb_strtolower(trim((string) ($skill['ChuyenNganh'] ?? '')));
        $candidates = [];
        foreach ($this->m->rows('NhanSu', ['LoaiNS' => 'Giáo viên', 'TrangThai' => 'Đang làm việc']) as $staff) {
            $id = (string) $staff['MaNS'];
            $busy = $this->staffBusy($id, $date, $start, $end);
            $exp = $experience[$id] ?? ['classes' => 0, 'samples' => []];
            $hours = (float) ($load[$id]['planHours'] ?? 0);
            $major = $skillMajor !== '' && str_contains(mb_strtolower(trim((string) ($staff['ChuyenNganh'] ?? ''))), $skillMajor);
            $score = ($busy ? 0 : 5) + min($exp['classes'], 5) * 2 + ($major ? 2 : 0) + max(0, 12 - $hours) / 6;
            $reasons = [];
            $reasons[] = $busy ? 'Đang bận ' . $busy : 'Rảnh khung giờ này';
            if ($exp['classes'] > 0) {
                $reasons[] = 'Đã phụ trách ' . $exp['classes'] . ' lớp cùng khoá'
                    . ($exp['samples'] ? ' (' . implode(', ', $exp['samples']) . ')' : '');
            }
            if ($major) {
                $reasons[] = 'Chuyên ngành khớp "' . $skill['ChuyenNganh'] . '"';
            }
            $reasons[] = 'Tải tuần này ' . number_format($hours, 1, ',', '.') . 'h';
            $candidates[] = [
                'MaNS' => $id,
                'HoTen' => (string) ($staff['HoTen'] ?? $id),
                'ChuyenNganh' => (string) ($staff['ChuyenNganh'] ?? ''),
                'free' => $busy === null,
                'busyWith' => $busy,
                'experience' => $exp['classes'],
                'samples' => $exp['samples'],
                'hours' => $hours,
                'score' => round($score, 1),
                'reasons' => $reasons,
            ];
        }
        usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($candidates, 0, max(1, $limit));
    }

    /**
     * Tìm khung giờ trống cho một lớp trong 14 ngày tới: phòng, giáo viên và toàn bộ
     * học viên đang học đều không vướng lịch cố định/buổi đã sinh.
     */
    public function freeSlots(string $classId, int $limit = 3): array
    {
        $class = $this->m->one('LopHoc', ['MaLop' => $classId]);
        if (!$class) {
            return [];
        }
        $duration = (int) round($this->durationHours($class['GioBatDau'] ?? null, $class['GioKetThuc'] ?? null) * 60);
        $duration = $duration > 0 ? $duration : 90;
        $students = array_map('strval', $this->m->distinct('DangKy', 'MaHV', [
            'MaLop' => $classId,
            'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']],
        ]));
        $classes = $this->m->rows('LopHoc', ['TrangThai' => ['$in' => ['Đang tuyển sinh', 'Đang học']]]);
        $byDay = [];
        foreach ($classes as $other) {
            foreach (array_unique(array_map('intval', (array) ($other['ThuTrongTuan'] ?? []))) as $day) {
                $byDay[$day][] = $other;
            }
        }
        $enrollMap = [];
        if ($students) {
            foreach ($this->m->rows('DangKy', [
                'MaHV' => ['$in' => $students],
                'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']],
            ], ['projection' => ['MaHV' => 1, 'MaLop' => 1]]) as $enroll) {
                $enrollMap[(string) $enroll['MaHV']][] = (string) $enroll['MaLop'];
            }
        }
        $byId = array_column($classes, null, 'MaLop');
        $today = now()->startOfDay();
        $sessionsByDate = [];
        foreach ($this->m->rows('BuoiHoc', [
            'Ngay' => ['$gte' => Mongo::date($today->format('Y-m-d')), '$lte' => Mongo::date($today->copy()->addDays(13)->format('Y-m-d'))],
            'TrangThai' => ['$ne' => 'Đã huỷ'],
        ], ['projection' => ['Ngay' => 1, 'MaLop' => 1, 'MaPhong' => 1, 'MaGiaoVien' => 1, 'GioBatDau' => 1, 'GioKetThuc' => 1]]) as $session) {
            $sessionsByDate[Display::date($session['Ngay'] ?? null, 'Y-m-d')][] = $session;
        }
        $slots = [];
        $classStart = Display::toDate($class['NgayBatDau'] ?? null);
        for ($d = 0; $d < 14; $d++) {
            $day = $today->copy()->addDays($d);
            if ($classStart && $day->lt($classStart->copy()->startOfDay())) {
                continue;
            }
            $date = $day->format('Y-m-d');
            $weekday = Display::weekdayOf($day);
            $daySessions = $sessionsByDate[$date] ?? [];
            // mỗi lớp tối đa 1 buổi/ngày => ngày đã có buổi của lớp này thì bỏ qua
            $sameClassToday = array_filter($daySessions, fn ($s) => (string) ($s['MaLop'] ?? '') === $classId);
            if ($sameClassToday) {
                continue;
            }
            for ($minutes = 8 * 60; $minutes + $duration <= 20 * 60; $minutes += 30) {
                $start = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
                $endMinutes = $minutes + $duration;
                $end = sprintf('%02d:%02d', intdiv($endMinutes, 60), $endMinutes % 60);
                $busy = false;
                foreach ($byDay[$weekday] ?? [] as $other) {
                    if ((string) $other['MaLop'] === $classId) {
                        continue;
                    }
                    $from = Display::toDate($other['NgayBatDau'] ?? null);
                    $to = Display::toDate($other['NgayKetThuc'] ?? null);
                    if (($from && $day->lt($from)) || ($to && $day->gt($to))) {
                        continue;
                    }
                    if ($start >= ($other['GioKetThuc'] ?? '') || $end <= ($other['GioBatDau'] ?? '')) {
                        continue;
                    }
                    if (($other['MaPhong'] ?? '') === ($class['MaPhong'] ?? '')
                        || ($other['MaGiaoVien'] ?? '') === ($class['MaGiaoVien'] ?? '')) {
                        $busy = true;
                        break;
                    }
                }
                $actualBusyClasses = [];
                if (!$busy) {
                    foreach ($daySessions as $session) {
                        if ($start >= ($session['GioKetThuc'] ?? '') || $end <= ($session['GioBatDau'] ?? '')) {
                            continue;
                        }
                        $actualBusyClasses[(string) ($session['MaLop'] ?? '')] = true;
                        if (($session['MaPhong'] ?? '') === ($class['MaPhong'] ?? '')
                            || ($session['MaGiaoVien'] ?? '') === ($class['MaGiaoVien'] ?? '')) {
                            $busy = true;
                            break;
                        }
                    }
                }
                $busyStudents = 0;
                if (!$busy) {
                    foreach ($students as $student) {
                        foreach ($enrollMap[$student] ?? [] as $otherId) {
                            if ($otherId === $classId) {
                                continue;
                            }
                            // Buổi thực tế (kể cả dạy bù/dạy thay) cũng chặn học viên.
                            if (isset($actualBusyClasses[$otherId])) {
                                $busyStudents++;
                                break;
                            }
                            if (!isset($byId[$otherId])) {
                                continue;
                            }
                            $other = $byId[$otherId];
                            if (!in_array($weekday, array_map('intval', (array) ($other['ThuTrongTuan'] ?? [])), true)) {
                                continue;
                            }
                            $from = Display::toDate($other['NgayBatDau'] ?? null);
                            $to = Display::toDate($other['NgayKetThuc'] ?? null);
                            if (($from && $day->lt($from)) || ($to && $day->gt($to))) {
                                continue;
                            }
                            if ($start < ($other['GioKetThuc'] ?? '') && $end > ($other['GioBatDau'] ?? '')) {
                                $busyStudents++;
                                break;
                            }
                        }
                    }
                }
                if ($busy || $busyStudents > 0) {
                    continue;
                }
                $slots[] = [
                    'date' => $date,
                    'start' => $start,
                    'end' => $end,
                    'weekday' => Display::WEEKDAYS[$weekday],
                    'room' => (string) ($class['MaPhong'] ?? ''),
                    'teacher' => (string) ($class['MaGiaoVien'] ?? ''),
                    'students' => count($students),
                ];
                if (count($slots) >= $limit) {
                    return $slots;
                }
                // mỗi ngày chỉ gợi ý 1 khung giờ để danh sách đa dạng
                continue 2;
            }
        }
        return $slots;
    }

    /** Bảng công tháng của một giáo viên: buổi dự kiến/đã dạy/huỷ, giờ và thu nhập chốt tới hiện tại. */
    public function timesheet(string $maNS, string $month): array
    {
        $month = preg_match('/^\d{4}-\d{2}$/', $month) ? $month : now()->format('Y-m');
        $start = Carbon::createFromFormat('Y-m-d', $month . '-01')->startOfDay();
        $end = $start->copy()->endOfMonth()->endOfDay();
        $teacher = $this->m->one('NhanSu', ['MaNS' => $maNS]) ?? [];
        $rate = (float) ($teacher['ThuLaoBuoi'] ?? 0);
        $rate = $rate > 0 ? $rate : 250000.0;
        $rows = $this->m->rows('BuoiHoc', [
            'Ngay' => ['$gte' => Mongo::date($start->format('Y-m-d')), '$lte' => Mongo::date($end->format('Y-m-d'))],
            '$or' => [
                ['MaGiaoVien' => $maNS],
                ['MaGiaoVienGoc' => $maNS],
            ],
        ], ['sort' => ['Ngay' => 1, 'GioBatDau' => 1]]);
        $classNames = array_column($this->m->rows('LopHoc', [], ['projection' => ['MaLop' => 1, 'TenLop' => 1]]), 'TenLop', 'MaLop');
        $asOf = now();
        $stats = [
            'planned' => 0, 'taught' => 0, 'cancelled' => 0, 'substitute' => 0, 'replaced' => 0,
            'hours' => 0.0, 'income' => 0.0,
        ];
        $data = [];
        foreach ($rows as $row) {
            $mine = (string) ($row['MaGiaoVien'] ?? '') === $maNS;
            $status = (string) ($row['TrangThai'] ?? 'Dự kiến');
            $hours = $this->durationHours($row['GioBatDau'] ?? null, $row['GioKetThuc'] ?? null);
            $replaced = !$mine && (string) ($row['MaGiaoVienGoc'] ?? '') === $maNS;
            $sessionDate = Display::toDate($row['Ngay'] ?? null);
            $elapsed = $sessionDate !== null && $sessionDate->lte($asOf);
            $income = 0.0;
            if ($mine) {
                if ($status !== 'Đã huỷ') {
                    $stats['planned']++;
                }
                if ($status === 'Đã dạy') {
                    $stats['taught']++;
                    $stats['hours'] += $hours;
                }
                // Lương chốt tới hiện tại: chỉ cộng buổi đã diễn ra, không cộng buổi tương lai.
                if ($status !== 'Đã huỷ' && $elapsed) {
                    $income = $rate;
                    $stats['income'] += $income;
                }
                if ($status === 'Đã huỷ') {
                    $stats['cancelled']++;
                }
                if (($row['LoaiBuoi'] ?? '') === 'Dạy thay') {
                    $stats['substitute']++;
                }
            } elseif ($replaced) {
                $stats['replaced']++;
            }
            $data[] = [
                'MaBuoi' => (string) ($row['MaBuoi'] ?? ''),
                'Ngay' => Display::date($row['Ngay'] ?? null),
                'Thu' => Display::WEEKDAYS[Display::weekdayOf(Display::toDate($row['Ngay'] ?? null) ?: now())],
                'MaLop' => (string) ($row['MaLop'] ?? ''),
                'TenLop' => $classNames[$row['MaLop'] ?? ''] ?? (string) ($row['MaLop'] ?? ''),
                'BatDau' => Display::time($row['GioBatDau'] ?? null),
                'KetThuc' => Display::time($row['GioKetThuc'] ?? null),
                'LoaiBuoi' => (string) ($row['LoaiBuoi'] ?? 'Thường'),
                'TrangThai' => $status,
                'VaiTro' => $mine ? 'Dạy chính' : 'Bị thay',
                'GhiChu' => (string) ($row['GhiChu'] ?? ''),
                'hours' => $hours,
                'income' => $income,
            ];
        }
        return [
            'teacher' => $teacher,
            'month' => $month,
            'start' => $start->format('Y-m-d'),
            'end' => $end->format('Y-m-d'),
            'asOf' => $asOf->format('d/m/Y'),
            'rate' => $rate,
            'rows' => $data,
            'stats' => $stats,
            'noSessions' => count($data) === 0,
        ];
    }

    /** Danh sách học viên của lớp kèm chuyên cần & điểm (đọc bản mirror Mongo). */
    public function roster(string $classId): array
    {
        $enrolls = $this->m->rows('DangKy', ['MaLop' => $classId], ['sort' => ['MaHV' => 1]]);
        $ids = array_values(array_unique(array_column($enrolls, 'MaHV')));
        $students = $ids ? $this->m->rows('HocVien', ['MaHV' => ['$in' => $ids]]) : [];
        $studentMap = array_column($students, null, 'MaHV');
        $grades = $this->m->rows('Diem', ['MaLop' => $classId]);
        $gradeMap = array_column($grades, null, 'MaHV');
        $attendance = $this->m->agg('DiemDanh', [
            ['$match' => ['MaLop' => $classId]],
            ['$group' => ['_id' => '$MaHV', 'total' => ['$sum' => 1], 'present' => ['$sum' => '$CoMat']]],
        ]);
        $attMap = array_column($attendance, null, '_id');
        $rows = [];
        foreach ($enrolls as $enroll) {
            $maHV = (string) $enroll['MaHV'];
            $att = $attMap[$maHV] ?? ['total' => 0, 'present' => 0];
            $rows[] = [
                'MaHV' => $maHV,
                'HoTen' => $studentMap[$maHV]['HoTen'] ?? $maHV,
                'SDT' => $studentMap[$maHV]['SDT'] ?? '',
                'MaDangKy' => (string) $enroll['MaDangKy'],
                'HocPhiLop' => (float) ($enroll['HocPhiLop'] ?? 0),
                'TrangThaiDangKy' => $enroll['TrangThai'] ?? '',
                'NgayDangKy' => Display::date($enroll['NgayDangKy'] ?? null),
                'BuoiHoc' => (int) $att['total'],
                'BuoiCoMat' => (int) $att['present'],
                'TyLe' => $att['total'] > 0 ? (int) round($att['present'] * 100 / $att['total']) : null,
                'DiemTongKet' => isset($gradeMap[$maHV]) ? (float) ($gradeMap[$maHV]['DiemTongKet'] ?? 0) : null,
                'XepLoai' => $gradeMap[$maHV]['XepLoai'] ?? null,
            ];
        }
        usort($rows, fn ($a, $b) => strcmp($a['MaHV'], $b['MaHV']));
        return $rows;
    }

    /** Chi tiết lớp + cache Redis 5 phút (xoá khi ghi dữ liệu liên quan). */
    public function classDetail(string $classId, bool $useCache = true): ?array
    {
        $cacheKey = 'cache:class:' . $classId;
        if ($useCache) {
            try {
                $cached = $this->k->cacheHit($cacheKey);
                if ($cached && is_array($decoded = json_decode($cached, true))) {
                    return $decoded + ['_cached' => true];
                }
            } catch (\Throwable) {
            }
        }
        $class = $this->m->one('LopHoc', ['MaLop' => $classId]);
        if (!$class) {
            return null;
        }
        $skill = $this->m->one('KyNang', ['MaKyNang' => $class['MaKyNang'] ?? '']) ?? [];
        $roster = $this->roster($classId);
        $detail = [
            'class' => $this->flattenDates($class),
            'skill' => $skill,
            'room' => $this->m->one('PhongHoc', ['MaPhong' => $class['MaPhong'] ?? '']) ?? [],
            'teacher' => $this->m->one('NhanSu', ['MaNS' => $class['MaGiaoVien'] ?? '']) ?? [],
            'roster' => $roster,
            'sessions' => $this->sessions($class, 8),
            'next' => $this->nextSession($class),
            'capacity' => (int) ($class['SiSoToiDa'] ?? 0),
            'enrolled' => count(array_filter($roster, fn ($r) => in_array($r['TrangThaiDangKy'], ['Đang học', 'Bảo lưu'], true))),
            'fee' => (float) ($skill['DonGia'] ?? 0) * (int) ($skill['SoBuoi'] ?? 0),
            'avgScore' => $this->avg(array_column($roster, 'DiemTongKet')),
            'avgAttendance' => $this->avg(array_column($roster, 'TyLe')),
        ];
        try {
            $this->k->cacheMiss($cacheKey, json_encode($detail), 300);
        } catch (\Throwable) {
        }
        return $detail + ['_cached' => false];
    }

    private function flattenDates(array $doc): array
    {
        foreach (['NgayBatDau', 'NgayKetThuc', 'NgayDangKy', 'NgayDong', 'NgaySinh', 'NgayGiaNhap'] as $f) {
            if (!empty($doc[$f])) {
                $doc[$f] = Display::date($doc[$f], 'Y-m-d');
            }
        }
        return $doc;
    }

    public function avg(array $values): ?float
    {
        $values = array_values(array_filter($values, fn ($v) => $v !== null && $v !== ''));
        return $values ? round(array_sum($values) / count($values), 2) : null;
    }

    /** Công thức điểm tổng kết: (15p1 + 15p2 + GK + 3×CK) / 6. */
    public function totalScore(array $g): float
    {
        return round(($g['diem_15p1'] + $g['diem_15p2'] + $g['diem_giua_ky'] + 3 * $g['diem_cuoi_ky']) / 6, 2);
    }

    /** Lưu điểm danh cả lớp cho một buổi (Cassandra + mirror Mongo). */
    public function saveAttendance(string $classId, string $date, array $entries, ?string $maBuoi = null): array
    {
        if (!$this->canAttendance($classId, $date)) {
            return ['ok' => false, 'message' => 'Bạn không phụ trách lớp ' . $classId];
        }
        $session = $maBuoi !== null && $maBuoi !== '' ? $this->findSession($maBuoi) : null;
        if ($maBuoi !== null && $maBuoi !== '' && !$session) {
            return ['ok' => false, 'message' => 'Buổi học ' . $maBuoi . ' không tồn tại'];
        }
        if ($session && (string) ($session['MaLop'] ?? '') !== $classId) {
            return ['ok' => false, 'message' => 'Buổi ' . $maBuoi . ' không thuộc lớp ' . $classId];
        }
        if ($session && Display::date($session['Ngay'] ?? null, 'Y-m-d') !== $date) {
            return ['ok' => false, 'message' => 'Ngày điểm danh không khớp với ngày của buổi ' . $maBuoi];
        }
        if ($session && ($session['TrangThai'] ?? '') === 'Đã huỷ') {
            return ['ok' => false, 'message' => 'Buổi ' . $maBuoi . ' đã bị huỷ, không thể điểm danh'];
        }
        $roster = array_map('strval', array_column($this->m->rows('DangKy', [
            'MaLop' => $classId,
            // Giữ được điểm danh lịch sử của học viên đã hoàn thành, chỉ bỏ phiếu đã huỷ.
            'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu', 'Đã hoàn thành']],
        ], ['projection' => ['MaHV' => 1]]), 'MaHV'));
        $rows = [];
        $mirror = [];
        foreach ($entries as $maHV => $entry) {
            $maHV = (string) $maHV;
            if (!in_array($maHV, $roster, true)) {
                continue;
            }
            $present = !empty($entry['co_mat']);
            $reason = $present ? '' : trim((string) ($entry['ly_do'] ?? ''));
            $rows[] = ['ma_lop' => $classId, 'ma_hv' => $maHV, 'ma_buoi' => $session ? (string) $session['MaBuoi'] : null, 'ngay_diem_danh' => $date, 'co_mat' => $present, 'ly_do' => $reason];
            $mirror[$classId . '|' . $maHV . '|' . $date] = [
                'MaLop' => $classId,
                'MaHV' => $maHV,
                'MaBuoi' => $session ? (string) $session['MaBuoi'] : null,
                'NgayDiemDanh' => Mongo::date($date),
                'CoMat' => $present ? 1 : 0,
                'LyDo' => $reason,
                'MaGV' => $this->myId(),
            ];
        }
        if (!$rows) {
            return ['ok' => false, 'message' => 'Không có học viên hợp lệ để điểm danh'];
        }
        $this->w->saveAttendance($rows);
        foreach ($mirror as $id => $doc) {
            $doc['CapNhatLuc'] = Mongo::now();
            $this->m->put('DiemDanh', $id, $doc);
        }
        $this->k->forget('cache:class:' . $classId);
        $closed = $this->markSessionTaught($classId, $date, $session ? (string) $session['MaBuoi'] : null);
        $absent = count($rows) - count(array_filter($rows, fn ($r) => $r['co_mat']));
        return ['ok' => true, 'message' => 'Đã lưu điểm danh ' . count($rows) . ' học viên ngày ' . Display::date($date) . ' (' . $absent . ' vắng)'
            . ($closed ? ' · buổi học đã chuyển sang Đã dạy' : '')];
    }

    /** Lưu điểm cả lớp; điểm tổng kết do server tính để tránh sai lệch. */
    public function saveGrades(string $classId, array $entries): array
    {
        if (!$this->canGrade($classId)) {
            return ['ok' => false, 'message' => 'Chỉ giáo viên chính hoặc quản trị viên được nhập điểm'];
        }
        $class = $this->m->one('LopHoc', ['MaLop' => $classId]);
        if (!$class) {
            return ['ok' => false, 'message' => 'Lớp ' . $classId . ' không tồn tại'];
        }
        if (in_array($class['TrangThai'] ?? '', ['Đã kết thúc', 'Tạm dừng'], true)) {
            return ['ok' => false, 'message' => 'Lớp đã kết thúc hoặc tạm dừng — sổ điểm bị khoá'];
        }
        $roster = array_map('strval', array_column($this->m->rows('DangKy', ['MaLop' => $classId], ['projection' => ['MaHV' => 1]]), 'MaHV'));
        $rows = [];
        $skipped = 0;
        foreach ($entries as $maHV => $entry) {
            $maHV = (string) $maHV;
            if (!in_array($maHV, $roster, true)) {
                continue;
            }
            $scores = [];
            $filled = 0;
            foreach (['diem_15p1', 'diem_15p2', 'diem_giua_ky', 'diem_cuoi_ky'] as $field) {
                $value = $entry[$field] ?? '';
                if ($value === '' || $value === null) {
                    continue;
                }
                $value = (float) $value;
                if ($value < 0 || $value > 10) {
                    return ['ok' => false, 'message' => 'Điểm của ' . $maHV . ' phải nằm trong 0..10'];
                }
                $scores[$field] = $value;
                $filled++;
            }
            if ($filled === 0) {
                // dòng để trống = chưa nhập điểm, bỏ qua thay vì báo lỗi cả lớp
                $skipped++;
                continue;
            }
            if ($filled < 4) {
                return ['ok' => false, 'message' => 'Học viên ' . $maHV . ' mới nhập ' . $filled . '/4 đầu điểm'];
            }
            $total = $this->totalScore($scores);
            $rows[] = ['ma_lop' => $classId, 'ma_hv' => $maHV] + $scores + [
                'diem_tong_ket' => $total,
                'ghi_chu' => trim((string) ($entry['ghi_chu'] ?? '')),
            ];
        }
        if (!$rows) {
            return ['ok' => false, 'message' => 'Không có dòng điểm hợp lệ'];
        }
        $this->w->saveGrades($rows);
        foreach ($rows as $row) {
            $month = now()->format('Y-m');
            $this->m->put('DiemThang', $classId.'|'.$row['ma_hv'].'|'.$month, [
                'MaLop'=>$classId, 'MaHV'=>$row['ma_hv'], 'Thang'=>$month, 'Diem'=>$row['diem_tong_ket'],
            ]);
            $this->m->put('Diem', $classId . '|' . $row['ma_hv'], [
                'MaLop' => $classId,
                'MaHV' => $row['ma_hv'],
                'Diem15p1' => $row['diem_15p1'],
                'Diem15p2' => $row['diem_15p2'],
                'DiemGiuaKy' => $row['diem_giua_ky'],
                'DiemCuoiKy' => $row['diem_cuoi_ky'],
                'DiemTongKet' => $row['diem_tong_ket'],
                'XepLoai' => Display::rank($row['diem_tong_ket']),
                'GhiChu' => $row['ghi_chu'],
                'CapNhatLuc' => Mongo::now(),
            ]);
            try {
                $this->rel('CO_KET_QUA', 'HocVien', $row['ma_hv'], 'LopHoc', $classId, [
                    'diemTongKet' => $row['diem_tong_ket'],
                    'xepLoai' => Display::rank($row['diem_tong_ket']),
                ]);
            } catch (\Throwable) {
            }
        }
        $this->k->forget('cache:class:' . $classId);
        return ['ok' => true, 'message' => 'Đã lưu điểm ' . count($rows) . ' học viên lớp ' . $classId
            . ($skipped > 0 ? ' · bỏ qua ' . $skipped . ' dòng để trống' : '')];
    }

    /* ------------------------------------------------------------- Ghi danh lớp */

    /**
     * Ghi danh 1 học viên vào lớp — dùng lại toàn bộ quy tắc của form CRUD
     * (trùng lịch, sĩ số, học viên đã nghỉ, học phí tự tính theo khoá học).
     */
    public function enroll(string $maHV, string $maLop, string $hinhThucThanhToan = 'Online'): array
    {
        if (!$this->isAdmin()) {
            return ['ok' => false, 'message' => 'Chỉ quản trị viên được tạo phiếu ghi danh'];
        }
        $result = $this->save('DangKy', [
            'MaHV' => trim($maHV),
            'MaLop' => trim($maLop),
            'HinhThucThanhToan' => in_array($hinhThucThanhToan, ['Online', 'Trực tiếp'], true) ? $hinhThucThanhToan : 'Online',
            'TrangThai' => 'Đang học',
        ]);
        if (!$result['ok']) {
            return ['ok' => false, 'message' => implode(' · ', $result['errors'] ?? ['Không ghi danh được'])];
        }
        $enroll = $this->m->one('DangKy', ['MaDangKy' => (string) $result['id']]) ?? [];
        $fee = (float) ($enroll['HocPhiLop'] ?? 0);
        return [
            'ok' => true,
            'id' => (string) $result['id'],
            'synced' => $result['synced'] ?? false,
            'message' => 'Đã ghi danh ' . trim($maHV) . ' vào lớp ' . trim($maLop)
                . ' — phiếu #' . $result['id'] . ', học phí ' . Display::money($fee),
        ];
    }

    /** Số học viên đang học/bảo lưu của từng lớp (1 lần gộp theo MaLop). */
    public function seatCounts(array $classIds): array
    {
        if (!$classIds) {
            return [];
        }
        $rows = $this->m->agg('DangKy', [
            ['$match' => ['MaLop' => ['$in' => array_values($classIds)], 'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']]]],
            ['$group' => ['_id' => '$MaLop', 'count' => ['$sum' => 1]]],
        ]);
        return array_map('intval', array_column($rows, 'count', '_id'));
    }

    /**
     * Lý do KHÔNG thể ghi danh (null = hợp lệ). Chỉ để hiển thị trước khi bấm;
     * Center::save() vẫn kiểm tra lại toàn bộ khi ghi thật.
     */
    public function enrollBlocker(string $maHV, array $class, int $active = 0): ?string
    {
        $student = $this->m->one('HocVien', ['MaHV' => $maHV]);
        if (!$student) {
            return 'Học viên không tồn tại';
        }
        if (($student['TrangThai'] ?? '') === 'Đã nghỉ') {
            return 'Học viên đã nghỉ';
        }
        if (in_array($class['TrangThai'] ?? '', ['Đã kết thúc', 'Tạm dừng'], true)) {
            return 'Lớp không còn nhận ghi danh';
        }
        if ($this->m->exists('DangKy', ['MaHV' => $maHV, 'MaLop' => $class['MaLop'] ?? ''])) {
            return 'Đã có phiếu ghi danh lớp này';
        }
        $room = $this->m->one('PhongHoc', ['MaPhong' => $class['MaPhong'] ?? '']);
        $caps = array_filter([(int) ($class['SiSoToiDa'] ?? 0), (int) ($room['SucChua'] ?? 0)]);
        $cap = $caps ? min($caps) : 0;
        if ($cap > 0 && $active >= $cap) {
            return 'Lớp đã đủ sĩ số (' . $active . '/' . $cap . ')';
        }
        $days = array_map('intval', (array) ($class['ThuTrongTuan'] ?? []));
        if ($days) {
            foreach ($this->m->rows('DangKy', [
                'MaHV' => $maHV,
                'MaLop' => ['$ne' => $class['MaLop'] ?? ''],
                'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']],
            ]) as $otherEnroll) {
                $other = $this->m->one('LopHoc', ['MaLop' => $otherEnroll['MaLop']]);
                if (!$other || !array_intersect($days, array_map('intval', (array) ($other['ThuTrongTuan'] ?? [])))) {
                    continue;
                }
                if (($class['GioBatDau'] ?? '') < ($other['GioKetThuc'] ?? '')
                    && ($other['GioBatDau'] ?? '') < ($class['GioKetThuc'] ?? '')) {
                    return 'Trùng lịch với lớp ' . $other['MaLop'];
                }
            }
        }
        return null;
    }

    /** Tra cứu học viên theo mã / họ tên / số điện thoại cho ô tìm kiếm ghi danh. */
    public function findStudents(string $q, int $limit = 10): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $like = new Regex(preg_quote($q, '/'), 'i');
        return $this->m->rows('HocVien', ['$or' => [
            ['MaHV' => $like],
            ['HoTen' => $like],
            ['SDT' => $like],
        ]], ['sort' => ['MaHV' => 1], 'limit' => $limit]);
    }

    /* ------------------------------------------ Đăng ký khoá học (học viên tự gửi) */

    /**
     * Đơn đăng ký khoá học kèm tên học viên/khoá/lớp để hiển thị.
     * Tách khỏi DangKy nên chưa ảnh hưởng sĩ số, công nợ hay đồ thị cho tới khi xếp lớp.
     */
    public function courseRegistrations(array $filter = [], int $limit = 300): array
    {
        $rows = $this->m->rows('DangKyKhoaHoc', $filter, ['sort' => ['NgayDangKy' => -1], 'limit' => $limit]);
        if (!$rows) {
            return [];
        }
        $students = array_column($this->m->rows('HocVien', [
            'MaHV' => ['$in' => array_values(array_unique(array_map('strval', array_column($rows, 'MaHV'))))],
        ], ['projection' => ['MaHV' => 1, 'HoTen' => 1, 'SDT' => 1, 'Email' => 1]]), null, 'MaHV');
        $skills = array_column($this->m->rows('KyNang', [
            'MaKyNang' => ['$in' => array_values(array_unique(array_map('strval', array_column($rows, 'MaKyNang'))))],
        ], ['projection' => ['MaKyNang' => 1, 'TenKyNang' => 1, 'SoBuoi' => 1, 'DonGia' => 1, 'HinhThuc' => 1]]), null, 'MaKyNang');
        $classes = $this->classesByIds(array_values(array_filter(array_unique(array_map('strval', array_column($rows, 'MaLop'))))));
        $out = [];
        foreach ($rows as $row) {
            $student = $students[(string) ($row['MaHV'] ?? '')] ?? [];
            $skill = $skills[(string) ($row['MaKyNang'] ?? '')] ?? [];
            $class = $classes[(string) ($row['MaLop'] ?? '')] ?? [];
            $row['HoTen'] = (string) ($student['HoTen'] ?? ($row['MaHV'] ?? ''));
            $row['SDT'] = (string) ($student['SDT'] ?? '');
            $row['TenKyNang'] = (string) ($skill['TenKyNang'] ?? ($row['MaKyNang'] ?? ''));
            $row['HinhThuc'] = (string) ($skill['HinhThuc'] ?? '');
            $row['SoBuoi'] = (int) ($skill['SoBuoi'] ?? 0);
            $row['DonGia'] = (float) ($skill['DonGia'] ?? 0);
            $row['HocPhi'] = (float) ($skill['DonGia'] ?? 0) * (int) ($skill['SoBuoi'] ?? 0);
            $row['TenLop'] = (string) ($class['TenLop'] ?? '');
            $row['NgayDangKyText'] = Display::date($row['NgayDangKy'] ?? null);
            $row['XuLyLucText'] = Display::date($row['XuLyLuc'] ?? null, 'd/m/Y H:i');
            $out[] = $row;
        }
        return $out;
    }

    /** Số đơn đang chờ xếp lớp, gộp theo mã khoá học. */
    public function pendingCourseCounts(): array
    {
        $rows = $this->m->agg('DangKyKhoaHoc', [
            ['$match' => ['TrangThai' => 'Chờ xếp lớp']],
            ['$group' => ['_id' => '$MaKyNang', 'count' => ['$sum' => 1]]],
        ]);
        return array_map('intval', array_column($rows, 'count', '_id'));
    }

    /**
     * Học viên tự đăng ký một khoá đang hoạt động.
     * Mã học viên luôn lấy từ phiên đăng nhập, không nhận từ form.
     */
    public function registerCourse(string $maHV, string $maKyNang, string $ghiChu = ''): array
    {
        $maHV = trim($maHV);
        $maKyNang = trim($maKyNang);
        if ($this->role() !== 'HocVien' || (string) $this->myId() !== $maHV) {
            return ['ok' => false, 'message' => 'Chỉ học viên đang đăng nhập được tự đăng ký khoá học'];
        }
        $student = $this->m->one('HocVien', ['MaHV' => $maHV]);
        if (!$student) {
            return ['ok' => false, 'message' => 'Hồ sơ học viên không tồn tại'];
        }
        if (($student['TrangThai'] ?? '') === 'Đã nghỉ') {
            return ['ok' => false, 'message' => 'Hồ sơ đang ở trạng thái "Đã nghỉ" — vui lòng liên hệ trung tâm'];
        }
        $course = $this->m->one('KyNang', ['MaKyNang' => $maKyNang]);
        if (!$course || ($course['TrangThai'] ?? '') !== 'Hoạt động') {
            return ['ok' => false, 'message' => 'Khoá học không tồn tại hoặc đã ngừng tuyển sinh'];
        }
        $active = $this->m->one('DangKyKhoaHoc', [
            'MaHV' => $maHV,
            'MaKyNang' => $maKyNang,
            'TrangThai' => ['$in' => ['Chờ xếp lớp', 'Đã xếp lớp']],
        ]);
        if ($active) {
            return ['ok' => false, 'message' => 'Bạn đã có đơn đăng ký khoá này (mã ' . ($active['MaDangKyKhoa'] ?? '') . ' · ' . ($active['TrangThai'] ?? '') . ')'];
        }
        $classIds = array_values(array_filter(array_map('strval', $this->m->distinct('LopHoc', 'MaLop', ['MaKyNang' => $maKyNang]))));
        if ($classIds) {
            $studying = $this->m->one('DangKy', [
                'MaHV' => $maHV,
                'MaLop' => ['$in' => $classIds],
                'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']],
            ]);
            if ($studying) {
                return ['ok' => false, 'message' => 'Bạn đang theo học khoá này ở lớp ' . ($studying['MaLop'] ?? '')];
            }
        }
        $id = $this->m->nextId('DangKyKhoaHoc', 'MaDangKyKhoa', 'DKKH', 3);
        $ghiChu = mb_substr(trim($ghiChu), 0, 300);
        $doc = [
            'MaDangKyKhoa' => $id,
            'MaHV' => $maHV,
            'HoTen' => (string) ($student['HoTen'] ?? $maHV),
            'MaKyNang' => $maKyNang,
            'TrangThai' => 'Chờ xếp lớp',
            'MaLop' => null,
            'NgayDangKy' => Mongo::now(),
            'GhiChu' => $ghiChu,
            'PhanHoi' => '',
            'NguoiXuLy' => '',
            'XuLyLuc' => null,
            'CapNhatLuc' => Mongo::now(),
        ];
        $this->m->put('DangKyKhoaHoc', $id, $doc);
        $this->writeAudit('Tạo mới', 'DangKyKhoaHoc', $id, [], $doc, 'Học viên tự đăng ký khoá học');
        $notified = 0;
        try {
            $notified = $this->notifyUsers(
                $this->notificationAudience('role', 'Admin'),
                'Học viên đăng ký khoá học',
                ($student['HoTen'] ?? $maHV) . ' (' . $maHV . ') vừa đăng ký khoá ' . $maKyNang . ' · ' . ($course['TenKyNang'] ?? '')
                    . ($ghiChu !== '' ? '. Nguyện vọng: ' . $ghiChu : ''),
                '/enrollment/requests?tt=' . urlencode('Chờ xếp lớp'),
                'hocVu'
            );
        } catch (\Throwable) {
        }
        return [
            'ok' => true,
            'id' => $id,
            'message' => 'Đã gửi đơn đăng ký khoá ' . $maKyNang . ' · ' . ($course['TenKyNang'] ?? '')
                . '. Trung tâm đã nhận thông báo' . ($notified > 0 ? ' và sẽ xếp lớp khi đủ học viên.' : '.'),
        ];
    }

    /** Học viên tự huỷ đơn khi đơn còn "Chờ xếp lớp". */
    public function cancelCourseRegistration(string $id): array
    {
        if ($this->role() !== 'HocVien') {
            return ['ok' => false, 'message' => 'Chỉ học viên được huỷ đơn của mình'];
        }
        $doc = $this->m->one('DangKyKhoaHoc', ['MaDangKyKhoa' => $id]);
        if (!$doc || (string) ($doc['MaHV'] ?? '') !== (string) $this->myId()) {
            return ['ok' => false, 'message' => 'Không tìm thấy đơn đăng ký của bạn'];
        }
        if (($doc['TrangThai'] ?? '') !== 'Chờ xếp lớp') {
            return ['ok' => false, 'message' => 'Chỉ huỷ được đơn đang chờ xếp lớp (hiện tại: ' . ($doc['TrangThai'] ?? '') . ')'];
        }
        $after = ['TrangThai' => 'Đã huỷ', 'PhanHoi' => 'Học viên tự huỷ đơn', 'XuLyLuc' => Mongo::now(), 'CapNhatLuc' => Mongo::now()];
        $this->m->put('DangKyKhoaHoc', $id, $after);
        $this->writeAudit('Cập nhật', 'DangKyKhoaHoc', $id, $doc, array_merge($doc, $after), 'Học viên tự huỷ đơn');
        return ['ok' => true, 'message' => 'Đã huỷ đơn ' . $id . ' — bạn có thể đăng ký lại khoá này khi cần.'];
    }

    /** Quản trị viên từ chối đơn kèm lý do; học viên nhận thông báo trong hộp thư. */
    public function rejectCourseRegistration(string $id, string $lyDo = ''): array
    {
        if (!$this->isAdmin()) {
            return ['ok' => false, 'message' => 'Chỉ quản trị viên được duyệt đơn'];
        }
        $doc = $this->m->one('DangKyKhoaHoc', ['MaDangKyKhoa' => $id]);
        if (!$doc) {
            return ['ok' => false, 'message' => 'Đơn đăng ký không tồn tại'];
        }
        if (($doc['TrangThai'] ?? '') !== 'Chờ xếp lớp') {
            return ['ok' => false, 'message' => 'Chỉ từ chối được đơn đang chờ xếp lớp (hiện tại: ' . ($doc['TrangThai'] ?? '') . ')'];
        }
        $lyDo = mb_substr(trim($lyDo), 0, 300) ?: 'Trung tâm chưa thể xếp lớp cho khoá này';
        $after = [
            'TrangThai' => 'Từ chối',
            'PhanHoi' => $lyDo,
            'NguoiXuLy' => (string) ($this->myId() ?? ''),
            'XuLyLuc' => Mongo::now(),
            'CapNhatLuc' => Mongo::now(),
        ];
        $this->m->put('DangKyKhoaHoc', $id, $after);
        $this->writeAudit('Cập nhật', 'DangKyKhoaHoc', $id, $doc, array_merge($doc, $after), 'Từ chối đơn: ' . $lyDo);
        try {
            $this->notifyUsers(
                [(string) ($doc['MaHV'] ?? '')],
                'Đơn đăng ký khoá học chưa được duyệt',
                'Đơn ' . $id . ' cho khoá ' . ($doc['MaKyNang'] ?? '') . ' đã bị từ chối. Lý do: ' . $lyDo,
                '/courses',
                'hocVu'
            );
        } catch (\Throwable) {
        }
        return ['ok' => true, 'message' => 'Đã từ chối đơn ' . $id . ' và thông báo cho học viên.'];
    }

    /**
     * Xếp nhiều đơn chờ vào một lớp: ghi danh thật qua enroll() nên vẫn kiểm
     * sĩ số/trùng lịch/học phí; đơn nào lỗi thì giữ nguyên để xử lý riêng.
     */
    public function assignRegistrationsToClass(array $ids, string $maLop): array
    {
        if (!$this->isAdmin()) {
            return ['ok' => false, 'assigned' => [], 'failed' => [], 'message' => 'Chỉ quản trị viên được xếp lớp'];
        }
        $ids = array_values(array_unique(array_filter(array_map('strval', $ids))));
        if (!$ids) {
            return ['ok' => false, 'assigned' => [], 'failed' => [], 'message' => 'Chưa chọn đơn nào để xếp lớp'];
        }
        $class = $this->m->one('LopHoc', ['MaLop' => $maLop]);
        if (!$class) {
            return ['ok' => false, 'assigned' => [], 'failed' => [], 'message' => 'Lớp ' . $maLop . ' không tồn tại'];
        }
        $regs = $this->m->rows('DangKyKhoaHoc', [
            'MaDangKyKhoa' => ['$in' => $ids],
            'TrangThai' => 'Chờ xếp lớp',
        ], ['sort' => ['NgayDangKy' => 1]]);
        if (!$regs) {
            return ['ok' => false, 'assigned' => [], 'failed' => [], 'message' => 'Không còn đơn nào đang chờ trong danh sách đã chọn'];
        }
        $assigned = [];
        $failed = [];
        foreach ($regs as $reg) {
            $id = (string) ($reg['MaDangKyKhoa'] ?? '');
            if ((string) ($reg['MaKyNang'] ?? '') !== (string) ($class['MaKyNang'] ?? '')) {
                $failed[] = $id . ': đơn thuộc khoá ' . ($reg['MaKyNang'] ?? '') . ' nên không xếp vào lớp ' . $maLop;
                continue;
            }
            $result = $this->enroll((string) ($reg['MaHV'] ?? ''), $maLop);
            if (!$result['ok']) {
                $failed[] = $id . ' (' . ($reg['MaHV'] ?? '') . '): ' . $result['message'];
                continue;
            }
            $after = [
                'TrangThai' => 'Đã xếp lớp',
                'MaLop' => $maLop,
                'NguoiXuLy' => (string) ($this->myId() ?? ''),
                'XuLyLuc' => Mongo::now(),
                'CapNhatLuc' => Mongo::now(),
                'PhanHoi' => 'Đã xếp lớp ' . $maLop,
            ];
            $this->m->put('DangKyKhoaHoc', $id, $after);
            $this->writeAudit('Cập nhật', 'DangKyKhoaHoc', $id, $reg, array_merge($reg, $after), 'Xếp lớp hàng loạt');
            $assigned[] = [
                'MaDangKyKhoa' => $id,
                'MaHV' => (string) ($reg['MaHV'] ?? ''),
                'HoTen' => (string) ($reg['HoTen'] ?? $reg['MaHV'] ?? ''),
                'MaDangKy' => (string) ($result['id'] ?? ''),
            ];
        }
        $message = 'Đã xếp ' . count($assigned) . '/' . count($regs) . ' đơn vào lớp ' . $maLop;
        if ($failed) {
            $message .= ' · ' . count($failed) . ' đơn chưa xếp được';
        }
        return ['ok' => (bool) $assigned, 'assigned' => $assigned, 'failed' => $failed, 'message' => $message . '.'];
    }

    /** Gửi lịch khai giảng của lớp cho học viên đang học (in-app, tuỳ chọn email). */
    public function notifyCourseSchedule(string $maLop, bool $sendEmail = false, string $ghiChu = ''): array
    {
        if (!$this->isAdmin()) {
            return ['ok' => false, 'message' => 'Chỉ quản trị viên được gửi thông báo lịch học'];
        }
        $class = $this->m->one('LopHoc', ['MaLop' => $maLop]);
        if (!$class) {
            return ['ok' => false, 'message' => 'Lớp ' . $maLop . ' không tồn tại'];
        }
        $course = $this->m->one('KyNang', ['MaKyNang' => $class['MaKyNang'] ?? '']) ?? [];
        $students = array_values(array_filter(array_map('strval', $this->m->distinct('DangKy', 'MaHV', [
            'MaLop' => $maLop,
            'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']],
        ]))));
        if (!$students) {
            return ['ok' => false, 'message' => 'Lớp ' . $maLop . ' chưa có học viên đang học — hãy ghi danh trước khi gửi lịch'];
        }
        $teacher = $this->m->one('NhanSu', ['MaNS' => $class['MaGiaoVien'] ?? '']) ?? [];
        $title = 'Lịch học lớp ' . $maLop . ' · ' . ($course['TenKyNang'] ?? $maLop);
        $body = 'Khoá ' . ($course['TenKyNang'] ?? '') . ' khai giảng ' . Display::date($class['NgayBatDau'] ?? null)
            . '. Lịch học: ' . Display::schedule((array) ($class['ThuTrongTuan'] ?? []), $class['GioBatDau'] ?? null, $class['GioKetThuc'] ?? null)
            . '. Phòng: ' . ($class['MaPhong'] ?? '—')
            . ($teacher ? '. Giáo viên: ' . ($teacher['HoTen'] ?? $teacher['MaNS'] ?? '') : '')
            . ($ghiChu !== '' ? '. ' . mb_substr(trim($ghiChu), 0, 200) : '')
            . '. Học phí: ' . Display::money((float) ($course['DonGia'] ?? 0) * (int) ($course['SoBuoi'] ?? 0))
            . '. Vui lòng có mặt đúng giờ.';
        $count = $this->notifyUsers($students, $title, mb_substr($body, 0, 1000), '/class/' . $maLop, 'lichDay');
        $email = ['sent' => 0, 'failed' => 0];
        if ($sendEmail) {
            $recipients = array_slice($this->notificationEmails($students), 0, self::MAX_EMAIL_RECIPIENTS, true);
            $email = $this->sendNotificationEmails($recipients, $title, $body, '/class/' . $maLop, 'lichDay');
        }
        $this->writeAudit('Gửi thông báo', 'LopHoc', $maLop, [], [
            'TieuDe' => $title,
            'SoNguoiNhan' => $count,
            'Kenh' => $sendEmail ? 'in-app+email' : 'in-app',
            'EmailGui' => $email['sent'],
            'EmailLoi' => $email['failed'],
        ], 'Thông báo lịch khai giảng');
        return [
            'ok' => $count > 0,
            'count' => $count,
            'email' => $email,
            'message' => 'Đã gửi lịch học lớp ' . $maLop . ' cho ' . $count . ' học viên'
                . ($sendEmail ? ' · email ' . $email['sent'] . '/' . ($email['sent'] + $email['failed']) : '') . '.',
        ];
    }

    /* ---------------------------------------------------------------- Tài chính */

    /** Học phí / đã đóng / còn nợ theo từng phiếu ghi danh. */
    public function tuition(array $filter = []): array
    {
        $enrolls = $this->m->rows('DangKy', array_merge($this->scope('DangKy'), $filter), ['sort' => ['MaLop' => 1, 'MaHV' => 1]]);
        if (!$enrolls) {
            return [];
        }
        $paid = [];
        foreach ($this->m->agg('ThanhToan', [['$group' => ['_id' => '$MaDangKy', 'total' => ['$sum' => '$SoTienDong']]]]) as $row) {
            $paid[(string) $row['_id']] = (float) $row['total'];
        }
        $ids = array_values(array_unique(array_map('strval', array_column($enrolls, 'MaHV'))));
        $students = array_column($this->m->rows('HocVien', ['MaHV' => ['$in' => $ids]], ['projection' => ['MaHV' => 1, 'HoTen' => 1]]), 'HoTen', 'MaHV');
        $classes = $this->classesByIds(array_column($enrolls, 'MaLop'));
        $rows = [];
        foreach ($enrolls as $enroll) {
            $id = (string) $enroll['MaDangKy'];
            $fee = (float) ($enroll['HocPhiLop'] ?? 0);
            $done = $paid[$id] ?? 0;
            $rows[] = [
                'MaDangKy' => $id,
                'MaHV' => (string) $enroll['MaHV'],
                'HoTen' => $students[$enroll['MaHV']] ?? (string) $enroll['MaHV'],
                'MaLop' => $enroll['MaLop'],
                'TenLop' => $classes[$enroll['MaLop']]['TenLop'] ?? $enroll['MaLop'],
                'HocPhi' => $fee,
                'DaDong' => $done,
                'ConNo' => max(0, $fee - $done),
                'HinhThucThanhToan' => (string) ($enroll['HinhThucThanhToan'] ?? 'Online'),
                'ChoXacNhanQR' => !empty($enroll['ChoXacNhanQR']),
                'TrangThai' => $enroll['TrangThai'] ?? '',
                'NgayDangKy' => Display::date($enroll['NgayDangKy'] ?? null),
            ];
        }
        return $rows;
    }

    public function financeSummary(array $rows): array
    {
        $fee = array_sum(array_column($rows, 'HocPhi'));
        $paid = array_sum(array_column($rows, 'DaDong'));
        return [
            'fee' => $fee,
            'paid' => $paid,
            'debt' => max(0, $fee - $paid),
            'count' => count($rows),
            'overdue' => count(array_filter($rows, fn ($r) => $r['ConNo'] > 0 && in_array($r['TrangThai'], ['Đang học', 'Bảo lưu'], true))),
        ];
    }

    /** Tổng hợp số liệu phiếu thu tháng (dùng cho màn hình học viên). */
    public function invoiceSummary(array $invoices): array
    {
        $fee = 0.0;
        $paid = 0.0;
        $unpaid = 0;
        foreach ($invoices as $invoice) {
            $amount = (float) ($invoice['SoTien'] ?? 0);
            $fee += $amount;
            if (!empty($invoice['DaThanhToan'])) {
                $paid += $amount;
            } else {
                $unpaid++;
            }
        }
        return [
            'fee' => $fee,
            'paid' => $paid,
            'debt' => max(0, $fee - $paid),
            'count' => count($invoices),
            'overdue' => $unpaid,
        ];
    }

    public function payments(array $filter = [], int $limit = 50): array
    {
        $rows = $this->m->rows('ThanhToan', array_merge($this->scope('ThanhToan'), $filter), ['sort' => ['NgayDong' => -1], 'limit' => $limit]);
        $students = $rows ? array_column($this->m->rows('HocVien', [
            'MaHV' => ['$in' => array_values(array_unique(array_map('strval', array_column($rows, 'MaHV'))))],
        ], ['projection' => ['MaHV' => 1, 'HoTen' => 1]]), 'HoTen', 'MaHV') : [];
        return array_map(function ($row) use ($students) {
            $row['HoTen'] = $students[$row['MaHV']] ?? (string) ($row['MaHV'] ?? '');
            $row['NgayDongText'] = Display::date($row['NgayDong'] ?? null);
            return $row;
        }, $rows);
    }

    /**
     * Một phiếu thu kèm dữ liệu in biên lai (học viên, lớp, học phí, còn nợ).
     * Trả null nếu không tồn tại hoặc ngoài phạm vi người đang đăng nhập.
     */
    public function payment(string $id): ?array
    {
        $row = $this->m->one('ThanhToan', ['Id' => $id]);
        if (!$row) {
            return null;
        }
        if (!$this->isAdmin() && !$this->m->exists('ThanhToan', array_merge($this->scope('ThanhToan'), ['Id' => $id]))) {
            return null;
        }
        $enroll = $this->m->one('DangKy', ['MaDangKy' => (string) ($row['MaDangKy'] ?? '')]) ?? [];
        $class = $enroll ? ($this->m->one('LopHoc', ['MaLop' => $enroll['MaLop'] ?? '']) ?? []) : [];
        $student = $this->m->one('HocVien', ['MaHV' => (string) ($row['MaHV'] ?? '')]) ?? [];
        $fee = (float) ($enroll['HocPhiLop'] ?? 0);
        $paidTotal = $this->m->sum('ThanhToan', 'SoTienDong', ['MaDangKy' => (string) ($row['MaDangKy'] ?? '')]);
        return [
            'payment' => $row,
            'student' => $student,
            'enroll' => $enroll,
            'class' => $class,
            'fee' => $fee,
            'paidTotal' => $paidTotal,
            'debt' => max(0, $fee - $paidTotal),
            'date' => Display::date($row['NgayDong'] ?? null),
            'amountText' => Display::money($row['SoTienDong'] ?? 0),
        ];
    }

    /** Doanh thu theo tháng (N tháng gần nhất) cho biểu đồ cột. */
    public function revenueByMonth(int $months = 6): array
    {
        $start = now()->startOfMonth()->subMonths($months - 1);
        $rows = $this->m->agg('ThanhToan', [
            ['$match' => ['NgayDong' => ['$gte' => new \MongoDB\BSON\UTCDateTime($start->getTimestamp() * 1000)]]],
            ['$group' => ['_id' => ['$dateToString' => ['format' => '%Y-%m', 'date' => '$NgayDong']], 'total' => ['$sum' => '$SoTienDong']]],
        ]);
        $map = array_column($rows, 'total', '_id');
        $series = [];
        for ($i = 0; $i < $months; $i++) {
            $month = $start->copy()->addMonths($i);
            $series[] = ['label' => 'T' . $month->month, 'value' => (float) ($map[$month->format('Y-m')] ?? 0)];
        }
        return $series;
    }

    /** Cấu hình tài khoản nhận học phí (hiển thị cạnh mã QR). */
    public function bankInfo(): array
    {
        return [
            'bin' => (string) config('payment.bank_bin', ''),
            'account' => (string) config('payment.bank_account', ''),
            'owner' => (string) config('payment.bank_owner', ''),
            'label' => (string) config('payment.bank_label', 'Ngân hàng'),
            'due_day' => (int) config('payment.due_day', 10),
        ];
    }

    /** Payload QR chuyển khoản VietQR cho số tiền + nội dung cụ thể. */
    public function qrPayload(float $amount, string $content): string
    {
        $bank = $this->bankInfo();
        return VietQr::payload($bank['bin'], $bank['account'], $amount, $content);
    }

    /** Mã người dùng của các tài khoản quản trị đang hoạt động (nhận thông báo). */
    public function adminUserIds(): array
    {
        try {
            return array_values(array_unique(array_filter(array_map('strval', $this->m->distinct('TaiKhoan', 'MaNguoiDung', [
                'Quyen' => 'Admin',
                'TrangThai' => 'Hoạt động',
            ])))));
        } catch (\Throwable) {
            return [];
        }
    }

    /** Khoá học đang mở kèm số lớp / số học viên để chọn tạo phiếu thu tháng. */
    public function monthlyCourses(): array
    {
        $courses = $this->m->rows('KyNang', ['TrangThai' => 'Hoạt động'], ['sort' => ['MaKyNang' => 1]]);
        if (!$courses) {
            return [];
        }
        $classes = $this->m->rows('LopHoc', [
            'MaKyNang' => ['$in' => array_column($courses, 'MaKyNang')],
            'TrangThai' => ['$in' => ['Đang tuyển sinh', 'Đang học']],
        ], ['projection' => ['MaLop' => 1, 'MaKyNang' => 1]]);
        $classIds = array_column($classes, 'MaLop');
        $enrolls = $classIds ? $this->m->rows('DangKy', [
            'MaLop' => ['$in' => $classIds],
            'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']],
        ], ['projection' => ['MaLop' => 1]]) : [];
        $classOf = array_column($classes, 'MaKyNang', 'MaLop');
        $classCount = array_count_values(array_map('strval', array_column($classes, 'MaKyNang')));
        $studentCount = [];
        foreach ($enrolls as $enroll) {
            $maKy = (string) ($classOf[$enroll['MaLop']] ?? '');
            if ($maKy !== '') {
                $studentCount[$maKy] = ($studentCount[$maKy] ?? 0) + 1;
            }
        }
        foreach ($courses as $i => $course) {
            $ma = (string) $course['MaKyNang'];
            $courses[$i]['SoLop'] = (int) ($classCount[$ma] ?? 0);
            $courses[$i]['SoHocVien'] = (int) ($studentCount[$ma] ?? 0);
        }
        // Chỉ hiện khoá có lớp đang mở và có học viên — mọi lựa chọn đều tạo được phiếu.
        return array_values(array_filter($courses, fn ($course) => $course['SoLop'] > 0 && $course['SoHocVien'] > 0));
    }

    /** Phiếu thu học phí của một tháng (Admin xem tất cả, học viên chỉ phiếu của mình). */
    public function monthlyInvoices(string $month): array
    {
        $month = trim($month);
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            return [];
        }
        $rows = $this->m->rows('PhieuThuThang', array_merge($this->scope('PhieuThuThang'), ['Thang' => $month]), ['sort' => ['MaLop' => 1, 'MaHV' => 1]]);
        if (!$rows) {
            return [];
        }
        $enrolls = array_column($this->m->rows('DangKy', [
            'MaDangKy' => ['$in' => array_values(array_unique(array_map('strval', array_column($rows, 'MaDangKy'))))],
        ], ['projection' => ['MaDangKy' => 1, 'HinhThucThanhToan' => 1]]), null, 'MaDangKy');
        $students = array_column($this->m->rows('HocVien', [
            'MaHV' => ['$in' => array_values(array_unique(array_map('strval', array_column($rows, 'MaHV'))))],
        ], ['projection' => ['MaHV' => 1, 'HoTen' => 1]]), 'HoTen', 'MaHV');
        $classes = $this->classesByIds(array_column($rows, 'MaLop'));
        $courses = $this->coursesByIds(array_column($classes, 'MaKyNang'));
        foreach ($rows as $i => $row) {
            $class = $classes[$row['MaLop']] ?? [];
            $course = $courses[$class['MaKyNang'] ?? ''] ?? [];
            $rows[$i]['HoTen'] = $students[$row['MaHV']] ?? (string) $row['MaHV'];
            $rows[$i]['TenLop'] = $class['TenLop'] ?? (string) $row['MaLop'];
            $rows[$i]['TenKyNang'] = $course['TenKyNang'] ?? (string) ($class['MaKyNang'] ?? '');
            $rows[$i]['HinhThucThanhToan'] = (string) ($enrolls[(string) $row['MaDangKy']]['HinhThucThanhToan'] ?? 'Online');
            $rows[$i]['HanText'] = Display::date($row['HanThanhToan'] ?? null);
            $rows[$i]['DaThanhToan'] = ($row['TrangThai'] ?? '') === 'Đã thanh toán';
        }
        return $rows;
    }

    public static function monthLabel(string $month): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', trim($month), $m)) {
            return $month;
        }
        return 'Tháng ' . (int) $m[2] . '/' . $m[1];
    }

    /**
     * Tạo phiếu thu học phí theo tháng cho toàn bộ học viên đang học của các khoá được chọn.
     * Idempotent theo cặp (MaDangKy, Thang): tháng đã có phiếu thì bỏ qua.
     */
    public function createMonthlyInvoices(string $month, array $courseIds, ?string $dueDate = null): array
    {
        if (!$this->isAdmin()) {
            return ['ok' => false, 'errors' => ['Chỉ quản trị viên được tạo phiếu thu tháng']];
        }
        $month = trim($month);
        $start = null;
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month, $parts)) {
            $start = Carbon::create((int) $parts[1], (int) $parts[2], 1)->startOfMonth();
        }
        if (!$start) {
            return ['ok' => false, 'errors' => ['Tháng không hợp lệ (định dạng YYYY-MM)']];
        }
        $courseIds = array_values(array_unique(array_filter(array_map('strval', $courseIds))));
        if (!$courseIds) {
            return ['ok' => false, 'errors' => ['Chọn ít nhất một khoá học']];
        }
        $courses = array_column($this->m->rows('KyNang', ['MaKyNang' => ['$in' => $courseIds]]), null, 'MaKyNang');
        $missing = array_values(array_diff($courseIds, array_keys($courses)));
        if ($missing) {
            return ['ok' => false, 'errors' => ['Không tìm thấy khoá học ' . implode(', ', $missing)]];
        }
        $classes = $this->m->rows('LopHoc', [
            'MaKyNang' => ['$in' => $courseIds],
            'TrangThai' => ['$in' => ['Đang tuyển sinh', 'Đang học']],
        ], ['sort' => ['MaLop' => 1]]);
        if (!$classes) {
            return ['ok' => false, 'errors' => ['Các khoá đã chọn chưa có lớp đang hoạt động']];
        }
        $enrolls = $this->m->rows('DangKy', [
            'MaLop' => ['$in' => array_column($classes, 'MaLop')],
            'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']],
        ], ['sort' => ['MaLop' => 1, 'MaHV' => 1]]);
        if (!$enrolls) {
            return ['ok' => false, 'errors' => ['Các lớp của khoá đã chọn chưa có học viên đang học']];
        }
        $classes = array_column($classes, null, 'MaLop');
        $due = Display::toDate($dueDate);
        if (!$due) {
            $day = max(1, min((int) config('payment.due_day', 10), (int) $start->daysInMonth));
            $due = $start->copy()->day($day);
        }
        $created = 0;
        $skipped = 0;
        $zero = 0;
        $studentTotals = [];
        $studentCourses = [];
        $touched = [];
        foreach ($enrolls as $enroll) {
            $maDangKy = (string) ($enroll['MaDangKy'] ?? '');
            if ($maDangKy === '') {
                continue;
            }
            if ($this->m->exists('PhieuThuThang', ['MaDangKy' => $maDangKy, 'Thang' => $month])) {
                $skipped++;
                continue;
            }
            $class = $classes[$enroll['MaLop']] ?? [];
            $course = $courses[$class['MaKyNang'] ?? ''] ?? [];
            $fee = $this->monthlyAmount($enroll, $class, $course, $start);
            if ($fee['amount'] <= 0) {
                $zero++;
                continue;
            }
            $id = (string) $this->m->nextNumber('PhieuThuThang', 'Id');
            $this->m->put('PhieuThuThang', $id, [
                'Id' => $id,
                'MaPhieu' => 'PTT' . str_pad($id, 4, '0', STR_PAD_LEFT),
                'MaDangKy' => $maDangKy,
                'MaHV' => (string) $enroll['MaHV'],
                'MaLop' => (string) $enroll['MaLop'],
                'MaKyNang' => (string) ($class['MaKyNang'] ?? ''),
                'Thang' => $month,
                'SoBuoi' => $fee['sessions'],
                'DonGiaBuoi' => $fee['perSession'],
                'SoTien' => $fee['amount'],
                'HanThanhToan' => Mongo::date($due),
                'TrangThai' => 'Chưa thanh toán',
                'GhiChu' => 'Học phí ' . self::monthLabel($month) . ' · ' . ($course['TenKyNang'] ?? ($class['MaLop'] ?? '')),
                'TaoLuc' => Mongo::now(),
                'TaoBoi' => (string) ($this->myId() ?? 'system'),
            ]);
            $created++;
            $touched[$maDangKy] = true;
            $maHV = (string) $enroll['MaHV'];
            $studentTotals[$maHV] = ($studentTotals[$maHV] ?? 0) + $fee['amount'];
            $studentCourses[$maHV][] = (string) ($course['TenKyNang'] ?? ($class['MaLop'] ?? $maDangKy));
        }
        foreach (array_keys($touched) as $maDangKy) {
            $this->syncInvoiceStatus($maDangKy);
        }
        $notified = 0;
        foreach ($studentTotals as $maHV => $total) {
            $notified += $this->notifyUsers(
                [(string) $maHV],
                'Học phí ' . self::monthLabel($month),
                'Học phí ' . self::monthLabel($month) . ' của bạn: ' . Display::money($total)
                    . ' (' . count($studentCourses[$maHV] ?? []) . ' phiếu thu). Hạn thanh toán ' . $due->format('d/m/Y')
                    . '. Xem và thanh toán QR tại mục Học phí của tôi.',
                '/finance?debt=1',
                'hocPhi'
            );
        }
        $this->writeAudit('Tạo phiếu thu tháng', 'PhieuThuThang', $month, [], [
            'Thang' => $month,
            'KhoaHoc' => implode(', ', array_map(fn ($id) => $courses[$id]['TenKyNang'] ?? $id, $courseIds)),
            'TaoMoi' => $created,
            'BoQua' => $skipped + $zero,
            'ThongBao' => $notified,
        ], 'Tạo phiếu thu học phí theo tháng');
        $message = ($created > 0 ? 'Đã tạo ' . $created . ' phiếu thu ' : 'Không có phiếu mới — ') . self::monthLabel($month)
            . ($skipped > 0 ? ' · bỏ qua ' . $skipped . ' phiếu đã có' : '')
            . ($zero > 0 ? ' · ' . $zero . ' phiếu chưa tính được số buổi' : '')
            . ' · gửi ' . $notified . ' thông báo.';
        $ok = $created > 0 || $skipped > 0;
        return [
            'ok' => $ok,
            'created' => $created,
            'skipped' => $skipped,
            'zero' => $zero,
            'notified' => $notified,
            'message' => $message,
            'errors' => $ok ? [] : ['Không tạo được phiếu thu nào — kiểm tra đơn giá/số buổi của khoá và lịch lớp'],
        ];
    }

    /** Học phí 1 tháng = đơn giá/buổi × số buổi thực tế (fallback: đếm lịch tuần trong tháng). */
    private function monthlyAmount(array $enroll, array $class, array $course, Carbon $monthStart): array
    {
        $perSession = (float) ($course['DonGia'] ?? 0);
        $courseSessions = (int) ($course['SoBuoi'] ?? 0);
        if ($perSession <= 0 && $courseSessions > 0) {
            $perSession = (float) ($enroll['HocPhiLop'] ?? 0) / $courseSessions;
        }
        $start = $monthStart->copy()->startOfDay();
        $end = $monthStart->copy()->endOfMonth()->endOfDay();
        $from = Display::toDate($class['NgayBatDau'] ?? null);
        $to = Display::toDate($class['NgayKetThuc'] ?? null);
        if ($from && $from->gt($start)) {
            $start = $from->copy()->startOfDay();
        }
        if ($to && $to->lt($end)) {
            $end = $to->copy()->endOfDay();
        }
        if ($perSession <= 0 || $start->gt($end)) {
            return ['sessions' => 0, 'perSession' => $perSession, 'amount' => 0.0];
        }
        $sessions = $this->m->count('BuoiHoc', [
            'MaLop' => (string) ($class['MaLop'] ?? ''),
            'Ngay' => ['$gte' => Mongo::date($start), '$lte' => Mongo::date($end)],
            'TrangThai' => ['$ne' => 'Đã huỷ'],
        ]);
        if ($sessions === 0) {
            $days = array_map('intval', (array) ($class['ThuTrongTuan'] ?? []));
            $cursor = $start->copy();
            while ($days && $cursor->lte($end)) {
                if (in_array(Display::weekdayOf($cursor), $days, true)) {
                    $sessions++;
                }
                $cursor->addDay();
            }
        }
        return ['sessions' => (int) $sessions, 'perSession' => $perSession, 'amount' => round($sessions * $perSession)];
    }

    /** Đối soát trạng thái phiếu thu tháng theo tổng tiền đã thu của phiếu ghi danh. */
    private function syncInvoiceStatus(string $maDangKy): void
    {
        try {
            $payments = $this->m->rows('ThanhToan', ['MaDangKy' => $maDangKy], [
                'projection' => ['SoTienDong' => 1, 'MaPhieu' => 1],
            ]);
            $tagged = [];
            $pool = 0.0;
            foreach ($payments as $payment) {
                $amount = (float) ($payment['SoTienDong'] ?? 0);
                $tag = (string) ($payment['MaPhieu'] ?? '');
                if ($tag !== '') {
                    $tagged[$tag] = ($tagged[$tag] ?? 0) + $amount;
                } else {
                    $pool += $amount;
                }
            }
            $invoices = $this->m->rows('PhieuThuThang', ['MaDangKy' => $maDangKy], ['sort' => ['Thang' => 1, 'Id' => 1]]);
            foreach ($invoices as $invoice) {
                $id = (string) $invoice['Id'];
                $need = (float) ($invoice['SoTien'] ?? 0);
                // Thanh toán gắn đúng phiếu tháng được ưu tiên trước.
                $need = max(0, $need - (float) ($tagged[$id] ?? 0));
                if ($need > 0.5 && $pool > 0) {
                    $used = min($need, $pool);
                    $pool -= $used;
                    $need -= $used;
                }
                $status = $need <= 0.5 ? 'Đã thanh toán' : 'Chưa thanh toán';
                if (($invoice['TrangThai'] ?? '') === $status) {
                    continue;
                }
                $this->m->put('PhieuThuThang', $id, [
                    'TrangThai' => $status,
                    'ChoXacNhanQR' => $status === 'Đã thanh toán' ? false : ($invoice['ChoXacNhanQR'] ?? false),
                    'CapNhatLuc' => Mongo::now(),
                ]);
            }
        } catch (\Throwable) {
            // Đối soát không được làm hỏng thao tác thu tiền chính.
        }
    }

    /**
     * Học viên báo chuyển khoản theo phiếu tháng. Chỉ Admin đối soát đúng số tiền mới ghi sổ.
     */
    public function confirmQrPayment(string $maDangKy, ?string $maPhieu = null, ?float $approved = null): array
    {
        if ($approved !== null ? !$this->isAdmin() : $this->role() !== 'HocVien') {
            return ['ok' => false, 'message' => 'Chỉ học viên được xác nhận thanh toán QR'];
        }
        $maDangKy = trim($maDangKy);
        $enroll = $this->m->one('DangKy', ['MaDangKy' => $maDangKy]);
        if (!$enroll || ($approved === null && (string) ($enroll['MaHV'] ?? '') !== (string) $this->myId())) {
            return ['ok' => false, 'message' => 'Không tìm thấy phiếu ghi danh của bạn'];
        }
        if (($enroll['HinhThucThanhToan'] ?? 'Online') === 'Trực tiếp') {
            return ['ok' => false, 'message' => 'Phiếu này thanh toán trực tiếp tại trung tâm, không dùng QR'];
        }
        if (($enroll['TrangThai'] ?? '') === 'Đã huỷ') {
            return ['ok' => false, 'message' => 'Phiếu ghi danh đã huỷ, không thể thanh toán'];
        }
        $fee = (float) ($enroll['HocPhiLop'] ?? 0);
        $paid = $this->m->sum('ThanhToan', 'SoTienDong', ['MaDangKy' => $maDangKy]);
        $remaining = max(0, $fee - $paid);
        if ($remaining <= 0) {
            return ['ok' => false, 'message' => 'Phiếu ghi danh này đã đóng đủ học phí'];
        }
        $amount = $remaining;
        $month = now()->format('Y-m');
        $invoice = null;
        $maPhieu = trim((string) $maPhieu);
        if ($maPhieu !== '') {
            $invoice = $this->m->one('PhieuThuThang', ['Id' => $maPhieu, 'MaDangKy' => $maDangKy]);
            if (!$invoice) {
                return ['ok' => false, 'message' => 'Không tìm thấy phiếu thu tháng ' . $maPhieu];
            }
            if (($invoice['TrangThai'] ?? '') === 'Đã thanh toán') {
                return ['ok' => false, 'message' => 'Phiếu thu tháng này đã được ghi nhận thanh toán'];
            }
            $amount = (float) ($invoice['SoTien'] ?? $remaining);
            $month = (string) ($invoice['Thang'] ?? $month);
            if ($amount <= 0) {
                return ['ok' => false, 'message' => 'Phiếu thu tháng chưa có số tiền hợp lệ'];
            }
            if ($amount > $remaining + 0.5) {
                return ['ok' => false, 'message' => 'Số tiền phiếu thu vượt quá số còn nợ (' . Display::money($remaining) . ')'];
            }
        }
        if (!$invoice) {
            return ['ok'=>false, 'message'=>'Cần chọn phiếu thu tháng.'];
        }
        if ($approved === null) {
            $claimed = $this->m->db->PhieuThuThang->updateOne([
                '_id'=>$invoice['_id'], 'ChoXacNhanQR'=>['$ne'=>true],
                'TrangThai'=>['$ne'=>'Đã thanh toán'], 'SoTien'=>$amount,
            ], ['$set'=>['ChoXacNhanQR'=>true, 'BaoLuc'=>Mongo::now(), 'SoTienBao'=>$amount]]);
            if (!$claimed->getModifiedCount()) {
                return ['ok'=>false,'message'=>'Phiếu đã thay đổi hoặc đang chờ duyệt.'];
            }
            $this->notifyUsers($this->adminUserIds(), 'Chờ đối soát', $enroll['MaHV'].' · '.$maPhieu.' · '.Display::money($amount), '/transfers', 'hocPhi');
            return ['ok'=>true,'month'=>$month,'message'=>'Đã báo chuyển khoản. Học phí sẽ được ghi nhận sau khi Admin kiểm tra.'];
        }
        if ($this->m->exists('ThanhToan',['MaPhieu'=>$maPhieu,'MaDangKy'=>$maDangKy])) {
            return ['ok'=>false,'message'=>'Đã có khoản thu gắn với phiếu này.'];
        }
        if (empty($invoice['ChoXacNhanQR']) || $approved !== $amount || (float)($invoice['SoTienBao'] ?? 0) !== $amount) {
            return ['ok'=>false,'message'=>'Phiếu đã thay đổi. Kiểm tra lại trước khi duyệt.'];
        }
        $note = $invoice
            ? 'Thanh toán QR · Phiếu thu ' . ($invoice['MaPhieu'] ?? $invoice['Id']) . ' · ' . $maDangKy
            : 'Thanh toán QR · Phiếu ghi danh ' . $maDangKy;
        $result = $this->persistPayment([
            'MaDangKy' => $maDangKy,
            'SoTienDong' => $amount,
            'HinhThuc' => 'QR',
            'NgayDong' => now()->format('Y-m-d'),
            'GhiChu' => $note,
            'MaPhieu' => $invoice ? (string) $invoice['Id'] : '',
        ], 'Thanh toán QR');
        if (!$result['ok']) {
            return ['ok' => false, 'message' => implode(' · ', $result['errors'] ?? ['Không ghi nhận được thanh toán'])];
        }
        $class = $this->m->one('LopHoc', ['MaLop' => (string) ($enroll['MaLop'] ?? '')]) ?? [];
        $course = $class ? ($this->m->one('KyNang', ['MaKyNang' => (string) ($class['MaKyNang'] ?? '')]) ?? []) : [];
        $student = $this->m->one('HocVien', ['MaHV' => (string) $enroll['MaHV']]) ?? [];
        $who = ($student['HoTen'] ?? $enroll['MaHV']) . ' (' . $enroll['MaHV'] . ')';
        $what = 'học phí ' . self::monthLabel($month) . ' · khoá ' . ($course['TenKyNang'] ?? ($class['MaKyNang'] ?? ''))
            . ' · lớp ' . ($class['TenLop'] ?? ($enroll['MaLop'] ?? ''))
            . ($invoice ? ' · phiếu thu ' . ($invoice['MaPhieu'] ?? $invoice['Id']) . ' · ĐK #' . $maDangKy : ' · phiếu ghi danh #' . $maDangKy);
        $this->notifyUsers(
            [(string) $enroll['MaHV']],
            'Đã ghi nhận thanh toán QR',
            'Đã ghi nhận ' . Display::money($amount) . ' cho ' . $what . '. Trạng thái đã chuyển sang Đã đóng.',
            '/finance?month=' . urlencode($month),
            'hocPhi'
        );
        $this->notifyUsers(
            $this->adminUserIds(),
            'Học viên thanh toán QR',
            $who . ' đã xác nhận thanh toán QR ' . $what . ' · ' . Display::money($amount)
                . ' — Admin đã đối soát (hình thức Online).',
            '/finance?debt=1',
            'hocPhi'
        );
        return [
            'ok' => true,
            'amount' => $amount,
            'month' => $month,
            'payment_id' => (string) ($result['id'] ?? ''),
            'message' => 'Đã ghi nhận thanh toán ' . Display::money($amount) . ' · ' . $what
                . '. Trạng thái đã chuyển sang Đã đóng.',
        ];
    }

    /** Admin đổi hình thức thanh toán của một phiếu ghi danh (Online ↔ Trực tiếp). */
    public function updatePaymentMethod(string $maDangKy, string $method): array
    {
        if (!$this->isAdmin()) {
            return ['ok' => false, 'message' => 'Chỉ quản trị viên được đổi hình thức thanh toán'];
        }
        $maDangKy = trim($maDangKy);
        $method = trim($method);
        if (!in_array($method, ['Online', 'Trực tiếp'], true)) {
            return ['ok' => false, 'message' => 'Hình thức thanh toán không hợp lệ'];
        }
        $enroll = $this->m->one('DangKy', ['MaDangKy' => $maDangKy]);
        if (!$enroll) {
            return ['ok' => false, 'message' => 'Không tìm thấy phiếu ghi danh ' . $maDangKy];
        }
        if ($this->m->exists('PhieuThuThang',['MaDangKy'=>$maDangKy,'ChoXacNhanQR'=>true])) {
            return ['ok'=>false,'message'=>'Hãy xử lý phiếu đang chờ đối soát trước khi đổi hình thức thu.'];
        }
        $old = (string) ($enroll['HinhThucThanhToan'] ?? 'Online');
        if ($old === $method) {
            return ['ok' => true, 'message' => 'Phiếu ' . $maDangKy . ' đang ở hình thức ' . $method . '.'];
        }
        $update = ['HinhThucThanhToan' => $method, 'CapNhatLuc' => Mongo::now()];
        if ($method === 'Trực tiếp') {
            $update['ChoXacNhanQR'] = false;
            foreach ($this->m->rows('PhieuThuThang', ['MaDangKy' => $maDangKy, 'ChoXacNhanQR' => true]) as $invoice) {
                $this->m->put('PhieuThuThang', (string) $invoice['Id'], [
                    'ChoXacNhanQR' => false,
                    'CapNhatLuc' => Mongo::now(),
                ]);
            }
        }
        $this->m->put('DangKy', $maDangKy, $update);
        $this->writeAudit('Đổi hình thức thanh toán', 'DangKy', $maDangKy,
            ['HinhThucThanhToan' => $old], ['HinhThucThanhToan' => $method], 'Admin đổi hình thức thanh toán');
        $this->notifyUsers(
            [(string) ($enroll['MaHV'] ?? '')],
            'Đổi hình thức thanh toán',
            'Phiếu ghi danh ' . $maDangKy . ' đã chuyển sang ' . $method . '.',
            '/finance',
            'hocPhi'
        );
        return ['ok' => true, 'method' => $method, 'message' => 'Đã chuyển phiếu ' . $maDangKy . ' sang ' . $method . '.'];
    }

    /** Admin xác nhận thanh toán full cho phiếu ghi danh hoặc phiếu thu tháng. */
    public function confirmCashPayment(string $maDangKy, ?string $maPhieu = null): array
    {
        if (!$this->isAdmin()) {
            return ['ok' => false, 'message' => 'Chỉ quản trị viên được xác nhận thanh toán'];
        }
        $maDangKy = trim($maDangKy);
        $enroll = $this->m->one('DangKy', ['MaDangKy' => $maDangKy]);
        if (!$enroll) {
            return ['ok' => false, 'message' => 'Không tìm thấy phiếu ghi danh ' . $maDangKy];
        }
        if (($enroll['TrangThai'] ?? '') === 'Đã huỷ') {
            return ['ok' => false, 'message' => 'Phiếu ghi danh đã huỷ, không thể thu tiền'];
        }
        $method = (string) ($enroll['HinhThucThanhToan'] ?? 'Online');
        $payMethod = $method === 'Online' ? 'Chuyển khoản' : 'Tiền mặt';
        $fee = (float) ($enroll['HocPhiLop'] ?? 0);
        $paid = $this->m->sum('ThanhToan', 'SoTienDong', ['MaDangKy' => $maDangKy]);
        $remaining = max(0, $fee - $paid);
        if ($remaining <= 0) {
            return ['ok' => false, 'message' => 'Phiếu ghi danh này đã đóng đủ học phí'];
        }
        $amount = $remaining;
        $month = now()->format('Y-m');
        $invoice = null;
        $maPhieu = trim((string) $maPhieu);
        if ($maPhieu !== '') {
            $invoice = $this->m->one('PhieuThuThang', ['Id' => $maPhieu, 'MaDangKy' => $maDangKy]);
            if (!$invoice) {
                return ['ok' => false, 'message' => 'Không tìm thấy phiếu thu tháng ' . $maPhieu];
            }
            if (($invoice['TrangThai'] ?? '') === 'Đã thanh toán') {
                return ['ok' => false, 'message' => 'Phiếu thu tháng này đã được ghi nhận thanh toán'];
            }
            $amount = (float) ($invoice['SoTien'] ?? $remaining);
            $month = (string) ($invoice['Thang'] ?? $month);
            if ($amount <= 0) {
                return ['ok' => false, 'message' => 'Phiếu thu tháng chưa có số tiền hợp lệ'];
            }
            if ($amount > $remaining + 0.5) {
                return ['ok' => false, 'message' => 'Số tiền phiếu thu vượt quá số còn nợ (' . Display::money($remaining) . ')'];
            }
        }
        $note = $invoice
            ? 'Admin xác nhận thanh toán · Phiếu thu ' . ($invoice['MaPhieu'] ?? $invoice['Id']) . ' · ' . $maDangKy
            : 'Admin xác nhận thanh toán full · Phiếu ghi danh ' . $maDangKy;
        $result = $this->persistPayment([
            'MaDangKy' => $maDangKy,
            'SoTienDong' => $amount,
            'HinhThuc' => $payMethod,
            'NgayDong' => now()->format('Y-m-d'),
            'GhiChu' => $note,
            'MaPhieu' => $invoice ? (string) $invoice['Id'] : '',
        ], 'Xác nhận thanh toán');
        if (!$result['ok']) {
            return ['ok' => false, 'message' => implode(' · ', $result['errors'] ?? ['Không ghi nhận được thanh toán'])];
        }
        $class = $this->m->one('LopHoc', ['MaLop' => (string) ($enroll['MaLop'] ?? '')]) ?? [];
        $what = 'học phí ' . self::monthLabel($month) . ' · lớp ' . ($class['TenLop'] ?? ($enroll['MaLop'] ?? ''))
            . ($invoice ? ' · phiếu thu ' . ($invoice['MaPhieu'] ?? $invoice['Id']) : ' · phiếu ghi danh #' . $maDangKy);
        $this->notifyUsers(
            [(string) ($enroll['MaHV'] ?? '')],
            'Đã ghi nhận thanh toán',
            'Quản trị viên đã xác nhận thanh toán ' . Display::money($amount) . ' cho ' . $what
                . ' (' . ($method === 'Online' ? 'Online/chuyển khoản' : 'trực tiếp/tiền mặt') . ').',
            '/finance?month=' . urlencode($month),
            'hocPhi'
        );
        $closed = max(0, $remaining - $amount) <= 0.5;
        return [
            'ok' => true,
            'amount' => $amount,
            'month' => $month,
            'remaining' => max(0, $remaining - $amount),
            'closed' => $closed,
            'payment_id' => (string) ($result['id'] ?? ''),
            'message' => 'Đã ghi nhận thanh toán ' . Display::money($amount) . ' · ' . $what
                . ($closed ? '. Phiếu ghi danh đã đóng đủ và rời công nợ.' : '. Phiếu thu tháng đã thanh toán.'),
        ];
    }

    /**
     * Ghi phiếu thu sau khi Admin xác nhận.
     */
    private function persistPayment(array $input, string $action): array
    {
        if (!$this->isAdmin()) {
            return ['ok'=>false,'errors'=>['Chỉ Admin được ghi nhận học phí.']];
        }
        $input['Id'] = (string) $this->m->nextNumber('ThanhToan', 'Id');
        $maPhieu = trim((string) ($input['MaPhieu'] ?? ''));
        unset($input['MaPhieu']);
        $doc = $this->normalize('ThanhToan', $input);
        $doc['Id'] = $input['Id'];
        if ($maPhieu !== '') {
            $doc['MaPhieu'] = $maPhieu;
        }
        $errors = $this->validate('ThanhToan', $doc);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        [$doc, $errors] = $this->businessPayment($doc);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $doc['CapNhatLuc'] = Mongo::now();
        $this->m->put('ThanhToan', (string) $doc['Id'], $doc);
        $this->writeAudit($action, 'ThanhToan', (string) $doc['Id'], [], $doc, 'Xác nhận thanh toán học phí');
        $this->afterSave('ThanhToan', $doc);
        $this->syncSafe('ThanhToan', $doc);
        return ['ok' => true, 'id' => (string) $doc['Id'], 'payment' => $doc];
    }

    /* ---------------------------------------------------------------- Thống kê */

    /** Số học viên từng bảo lưu theo năm bắt đầu (kể cả đã hết hạn/đã trở lại). */
    public function leaveStats(int $limit = 8): array
    {
        $rows = $this->m->rows('HocVien', [], [
            'projection' => ['MaHV' => 1, 'TrangThai' => 1, 'NgayBaoLuu' => 1],
        ]);
        $byYear = [];
        $total = $current = $expired = $returned = 0;
        foreach ($rows as $row) {
            $status = (string) ($row['TrangThai'] ?? '');
            $start = Display::toDate($row['NgayBaoLuu'] ?? null);
            if (!$start && $status !== 'Bảo lưu') {
                continue;
            }
            // Dữ liệu cũ có thể đang bảo lưu nhưng thiếu ngày: tạm tính vào năm hiện tại.
            $year = $start ? (int) $start->format('Y') : (int) now()->format('Y');
            $byYear[$year] ??= ['year' => $year, 'total' => 0, 'current' => 0, 'expired' => 0, 'returned' => 0];
            $byYear[$year]['total']++;
            $total++;
            if ($status === 'Bảo lưu') {
                $byYear[$year]['current']++;
                $current++;
            } elseif ($status === 'Đã nghỉ') {
                $byYear[$year]['expired']++;
                $expired++;
            } else {
                $byYear[$year]['returned']++;
                $returned++;
            }
        }
        krsort($byYear);
        return [
            'rows' => array_values(array_slice($byYear, 0, max(1, $limit), true)),
            'total' => $total,
            'current' => $current,
            'expired' => $expired,
            'returned' => $returned,
        ];
    }

    public function overview(): array
    {
        $students = $this->m->rows('HocVien', [], ['projection' => ['MaHV' => 1, 'TrangThai' => 1, 'NgayGiaNhap' => 1]]);
        $classes = $this->m->rows('LopHoc', [], ['projection' => ['MaLop' => 1, 'TrangThai' => 1, 'SiSoToiDa' => 1]]);
        $enrolls = $this->m->rows('DangKy', [], ['projection' => ['MaHV' => 1, 'MaLop' => 1, 'TrangThai' => 1]]);
        $staff = $this->m->rows('NhanSu', [], ['projection' => ['MaNS' => 1, 'LoaiNS' => 1, 'TrangThai' => 1]]);
        $count = fn (array $rows, string $field) => array_count_values(array_map(fn ($r) => (string) ($r[$field] ?? 'Khác'), $rows));
        $monthStart = now()->startOfMonth();
        return [
            'students' => count($students),
            'studentStatus' => $count($students, 'TrangThai'),
            'newThisMonth' => count(array_filter($students, fn ($s) => ($s['NgayGiaNhap'] ?? null) && Display::toDate($s['NgayGiaNhap'])->gte($monthStart))),
            'classes' => count($classes),
            'classStatus' => $count($classes, 'TrangThai'),
            'seats' => array_sum(array_map(fn ($c) => (int) ($c['SiSoToiDa'] ?? 0), $classes)),
            'enrollments' => count($enrolls),
            'activeEnrollments' => count(array_filter($enrolls, fn ($e) => in_array($e['TrangThai'] ?? '', ['Đang học', 'Bảo lưu'], true))),
            'staff' => count($staff),
            'staffType' => $count($staff, 'LoaiNS'),
        ];
    }

    public function topClasses(int $limit = 5): array
    {
        $classes = $this->m->rows('LopHoc', [], ['sort' => ['MaLop' => 1]]);
        $counts = [];
        foreach ($this->m->rows('DangKy', ['TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']]], ['projection' => ['MaLop' => 1]]) as $enroll) {
            $counts[$enroll['MaLop']] = ($counts[$enroll['MaLop']] ?? 0) + 1;
        }
        $scores = [];
        foreach ($this->m->agg('Diem', [['$group' => ['_id' => '$MaLop', 'avg' => ['$avg' => '$DiemTongKet']]]]) as $group) {
            $scores[$group['_id']] = round((float) $group['avg'], 2);
        }
        $rows = array_map(fn ($class) => [
            'MaLop' => $class['MaLop'],
            'TenLop' => $class['TenLop'] ?? $class['MaLop'],
            'TrangThai' => $class['TrangThai'] ?? '',
            'SiSo' => $counts[$class['MaLop']] ?? 0,
            'SiSoToiDa' => (int) ($class['SiSoToiDa'] ?? 0),
            'Fill' => (int) ($class['SiSoToiDa'] ?? 0) > 0 ? (int) round(($counts[$class['MaLop']] ?? 0) * 100 / (int) $class['SiSoToiDa']) : 0,
            'DiemTB' => $scores[$class['MaLop']] ?? null,
        ], $classes);
        usort($rows, fn ($a, $b) => $b['Fill'] <=> $a['Fill']);
        return array_slice($rows, 0, $limit);
    }

    /** Tỷ lệ chuyên cần N ngày gần nhất (toàn trung tâm hoặc theo lớp). */
    public function attendanceRate(int $days = 7, ?array $classIds = null): array
    {
        $from = now()->subDays($days - 1)->startOfDay();
        $filter = ['NgayDiemDanh' => ['$gte' => new \MongoDB\BSON\UTCDateTime($from->getTimestamp() * 1000)]];
        if ($classIds !== null) {
            $filter['MaLop'] = ['$in' => $classIds];
        }
        $rows = $this->m->agg('DiemDanh', [
            ['$match' => $filter],
            ['$group' => ['_id' => null, 'total' => ['$sum' => 1], 'present' => ['$sum' => '$CoMat']]],
        ]);
        $row = $rows[0] ?? ['total' => 0, 'present' => 0];
        return [
            'total' => (int) $row['total'],
            'present' => (int) $row['present'],
            'rate' => $row['total'] > 0 ? (int) round($row['present'] * 100 / $row['total']) : null,
        ];
    }

    /* ------------------------------------------------------- Phase B: audit & trao đổi */

    /** Bộ lọc Mongo dùng chung cho bảng nhật ký và file CSV audit. */
    private function auditWhere(array $filters = []): array
    {
        $conditions = [];
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = new Regex(preg_quote($q, '/'), 'i');
            $conditions[] = ['$or' => [
                ['HanhDong' => $like],
                ['Collection' => $like],
                ['MaBanGhi' => $like],
                ['TenNguoiThucHien' => $like],
                ['NguoiThucHien' => $like],
                ['LyDo' => $like],
            ]];
        }
        if (!empty($filters['collection'])) {
            $conditions[] = ['Collection' => (string) $filters['collection']];
        }
        if (!empty($filters['action'])) {
            $conditions[] = ['HanhDong' => new Regex(preg_quote((string) $filters['action'], '/'), 'i')];
        }
        if (!empty($filters['actor'])) {
            $conditions[] = ['$or' => [
                ['NguoiThucHien' => new Regex(preg_quote((string) $filters['actor'], '/'), 'i')],
                ['TenNguoiThucHien' => new Regex(preg_quote((string) $filters['actor'], '/'), 'i')],
            ]];
        }
        $from = Display::toDate($filters['from'] ?? null);
        $to = Display::toDate($filters['to'] ?? null);
        if ($from || $to) {
            $range = [];
            if ($from) {
                $range['$gte'] = new \MongoDB\BSON\UTCDateTime($from->copy()->startOfDay()->getTimestamp() * 1000);
            }
            if ($to) {
                $range['$lte'] = new \MongoDB\BSON\UTCDateTime($to->copy()->endOfDay()->getTimestamp() * 1000);
            }
            $conditions[] = ['ThoiGian' => $range];
        }
        return $conditions ? ['$and' => $conditions] : [];
    }

    /** Danh sách nhật ký kiểm toán có lọc và phân trang. */
    public function auditTrail(array $filters = [], int $perPage = 25): array
    {
        $where = $this->auditWhere($filters);
        $total = $this->m->count('AuditLog', $where);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($pages, max(1, (int) ($filters['page'] ?? 1)));
        return [
            'rows' => $this->m->rows('AuditLog', $where, ['sort' => ['ThoiGian' => -1], 'skip' => ($page - 1) * $perPage, 'limit' => $perPage]),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'perPage' => $perPage,
            'collections' => $this->m->distinct('AuditLog', 'Collection'),
            'actions' => $this->m->distinct('AuditLog', 'HanhDong'),
        ];
    }

    /** Số liệu tổng hợp nhanh cho trang audit (cache 30 giây, tự xoá khi có ghi mới). */
    public function auditStats(): array
    {
        try {
            return Cache::remember('mathcenter:audit_stats', 30, fn () => $this->computeAuditStats());
        } catch (\Throwable) {
            return $this->computeAuditStats();
        }
    }

    private function computeAuditStats(): array
    {
        $byCollection = [];
        foreach ($this->m->agg('AuditLog', [
            ['$group' => ['_id' => '$Collection', 'n' => ['$sum' => 1]]],
            ['$sort' => ['n' => -1]],
        ]) as $row) {
            $byCollection[(string) $row['_id']] = (int) $row['n'];
        }
        $actors = [];
        foreach ($this->m->agg('AuditLog', [
            ['$group' => ['_id' => ['id' => '$NguoiThucHien', 'ten' => '$TenNguoiThucHien'], 'n' => ['$sum' => 1]]],
            ['$sort' => ['n' => -1]],
            ['$limit' => 8],
        ]) as $row) {
            $actors[] = ['id' => (string) ($row['_id']['id'] ?? ''), 'ten' => (string) ($row['_id']['ten'] ?? $row['_id']['id'] ?? ''), 'n' => (int) $row['n']];
        }
        return [
            'total' => $this->m->count('AuditLog'),
            'today' => $this->m->count('AuditLog', ['ThoiGian' => ['$gte' => new \MongoDB\BSON\UTCDateTime(now()->startOfDay()->getTimestamp() * 1000)]]),
            'byCollection' => $byCollection,
            'actors' => $actors,
            'schedule' => $this->m->count('LichSuLich'),
            'logins' => $this->m->count('LichSuDangNhap'),
        ];
    }

    /** Người nhận theo đối tượng: all | role | class | user. */
    public function notificationAudience(string $audience, string $value = ''): array
    {
        $value = trim($value);
        if ($audience === 'all') {
            return array_values(array_unique(array_map('strval', $this->m->distinct('TaiKhoan', 'MaNguoiDung', ['TrangThai' => 'Hoạt động']))));
        }
        if ($audience === 'role') {
            if (!isset(self::ROLES[$value])) {
                return [];
            }
            return array_values(array_unique(array_map('strval', $this->m->distinct('TaiKhoan', 'MaNguoiDung', ['Quyen' => $value, 'TrangThai' => 'Hoạt động']))));
        }
        if ($audience === 'class') {
            $class = $this->m->one('LopHoc', ['MaLop' => $value]);
            if (!$class) {
                return [];
            }
            $ids = array_values(array_filter([
                (string) ($class['MaGiaoVien'] ?? ''),
            ]));
            $ids = array_merge($ids, array_map('strval', $this->m->distinct('DangKy', 'MaHV', [
                'MaLop' => $value,
                'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']],
            ])));
            return array_values(array_unique(array_filter($ids)));
        }
        if ($audience === 'user') {
            $account = $this->m->one('TaiKhoan', ['MaNguoiDung' => $value, 'TrangThai' => 'Hoạt động'])
                ?? $this->m->one('TaiKhoan', ['TenDangNhap' => $value, 'TrangThai' => 'Hoạt động']);
            return $account ? [(string) $account['MaNguoiDung']] : [];
        }
        return [];
    }

    /** Danh sách email hợp lệ của người nhận, giữ tên hiển thị để cá nhân hoá thư. */
    public function notificationEmails(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $userIds))));
        if (!$ids) {
            return [];
        }
        $names = [];
        foreach ($this->m->rows('TaiKhoan', ['MaNguoiDung' => ['$in' => $ids]], [
            'projection' => ['MaNguoiDung' => 1, 'TenHienThi' => 1, 'TenDangNhap' => 1],
        ]) as $account) {
            $id = (string) ($account['MaNguoiDung'] ?? '');
            if ($id !== '') {
                $names[$id] = (string) ($account['TenHienThi'] ?? $account['TenDangNhap'] ?? '');
            }
        }
        $rows = [];
        foreach ([
            $this->m->rows('HocVien', ['MaHV' => ['$in' => $ids]], [
                'projection' => ['MaHV' => 1, 'HoTen' => 1, 'Email' => 1],
            ]),
            $this->m->rows('NhanSu', ['MaNS' => ['$in' => $ids]], [
                'projection' => ['MaNS' => 1, 'HoTen' => 1, 'Email' => 1],
            ]),
        ] as $group) {
            foreach ($group as $person) {
                $id = (string) ($person['MaHV'] ?? $person['MaNS'] ?? '');
                $email = trim((string) ($person['Email'] ?? ''));
                if ($id === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $rows[$id] = [
                    'email' => mb_strtolower($email),
                    'name' => (string) ($person['HoTen'] ?? $names[$id] ?? ''),
                ];
            }
        }
        return $rows;
    }

    /** Gửi email đồng bộ cho từng người nhận; lỗi một địa chỉ không chặn các địa chỉ còn lại. */
    public function sendNotificationEmails(array $recipients, string $title, string $body, string $link = '', string $type = 'chung'): array
    {
        $sent = 0;
        $failed = 0;
        foreach ($recipients as $id => $recipient) {
            try {
                Mail::to($recipient['email'], $recipient['name'] ?: null)
                    ->send(new CenterNotification($title, $body, $link, $type, (string) $recipient['name']));
                $sent++;
            } catch (\Throwable $e) {
                $failed++;
                Log::warning('Không gửi được email thông báo', [
                    'user' => (string) $id,
                    'error' => mb_substr($e->getMessage(), 0, 240),
                ]);
            }
        }
        return ['sent' => $sent, 'failed' => $failed];
    }

    /** Gửi thông báo in-app cho một nhóm người dùng (dùng bởi quản trị viên). */
    public function sendNotification(array $input): array
    {
        if (!$this->isAdmin()) {
            return ['ok' => false, 'errors' => ['Chỉ quản trị viên được gửi thông báo']];
        }
        $title = trim((string) ($input['title'] ?? ''));
        $body = trim((string) ($input['body'] ?? ''));
        $link = trim((string) ($input['link'] ?? ''));
        $type = trim((string) ($input['type'] ?? 'chung')) ?: 'chung';
        $audience = (string) ($input['audience'] ?? 'all');
        $value = (string) ($input['audience_value'] ?? '');
        $errors = [];
        if ($title === '' || mb_strlen($title) > 150) {
            $errors[] = 'Tiêu đề bắt buộc và tối đa 150 ký tự';
        }
        if ($body === '' || mb_strlen($body) > 1000) {
            $errors[] = 'Nội dung bắt buộc và tối đa 1000 ký tự';
        }
        if ($link !== '' && (!str_starts_with($link, '/') || mb_strlen($link) > 300)) {
            $errors[] = 'Liên kết phải là đường dẫn nội bộ bắt đầu bằng / (tối đa 300 ký tự)';
        }
        if (!in_array($audience, ['all', 'role', 'class', 'user'], true)) {
            $errors[] = 'Đối tượng nhận không hợp lệ';
        }
        if ($audience !== 'all' && trim($value) === '') {
            $errors[] = 'Vui lòng chọn đối tượng cụ thể';
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $recipients = $this->notificationAudience($audience, $value);
        if (!$recipients) {
            return ['ok' => false, 'errors' => ['Không tìm thấy người nhận phù hợp']];
        }
        $sendEmail = (bool) ($input['send_email'] ?? false);
        $emails = $sendEmail ? $this->notificationEmails($recipients) : [];
        if ($sendEmail && !$emails) {
            return ['ok' => false, 'errors' => ['Người nhận chưa có email hợp lệ trong hồ sơ']];
        }
        if (count($emails) > self::MAX_EMAIL_RECIPIENTS) {
            return ['ok' => false, 'errors' => ['Tối đa ' . self::MAX_EMAIL_RECIPIENTS . ' email mỗi lần gửi, vui lòng chia nhỏ đối tượng']];
        }
        $count = $this->notifyUsers($recipients, $title, $body, $link, $type);
        $email = ['sent' => 0, 'failed' => 0];
        if ($emails) {
            $email = $this->sendNotificationEmails($emails, $title, $body, $link, $type);
        }
        $changes = [
            'TieuDe' => $title,
            'DoiTuong' => $audience . ($value !== '' ? ':' . $value : ''),
            'SoNguoiNhan' => $count,
            'Loai' => $type,
            'Kenh' => $sendEmail ? 'in-app+email' : 'in-app',
        ];
        if ($sendEmail) {
            $changes['EmailGui'] = $email['sent'];
            $changes['EmailLoi'] = $email['failed'];
        }
        $this->writeAudit('Gửi thông báo', 'ThongBao', uniqid('TB'), [], $changes);
        $ok = $count > 0 || $email['sent'] > 0;
        $message = 'Đã gửi thông báo tới ' . $count . ' người dùng';
        if ($sendEmail) {
            $message .= ' · email ' . $email['sent'] . '/' . count($emails) . ' thành công';
            if ($email['failed'] > 0) {
                $message .= ' (' . $email['failed'] . ' lỗi, xem log)';
            }
        }
        return [
            'ok' => $ok,
            'count' => $count,
            'email_sent' => $email['sent'],
            'email_failed' => $email['failed'],
            'errors' => $ok ? [] : ['Không ghi được thông báo hoặc gửi email'],
            'message' => $message,
        ];
    }

    /** Số người nhận dự kiến, dùng để xem trước trước khi gửi. */
    public function notificationPreview(string $audience, string $value = ''): int
    {
        return count($this->notificationAudience($audience, $value));
    }

    /** Lịch sử học vụ: học bạ của học viên hoặc lịch sử lớp (theo phạm vi vai trò). */
    public function academicHistory(array $filters = []): array
    {
        $role = $this->role();
        $studentId = $role === 'HocVien'
            ? (string) ($this->myId() ?? '')
            : trim((string) ($filters['student'] ?? ''));
        $classFilter = trim((string) ($filters['class'] ?? ''));
        $from = Display::toDate($filters['from'] ?? null);
        $to = Display::toDate($filters['to'] ?? null);
        $classIds = $this->myClassIds();
        if ($studentId !== '') {
            $enrolled = array_map('strval', $this->m->distinct('DangKy', 'MaLop', ['MaHV' => $studentId]));
            $classIds = array_values(array_intersect($classIds, $enrolled));
        }
        if ($classFilter !== '') {
            $classIds = array_values(array_intersect($classIds, [$classFilter]));
        }
        $classes = $classIds ? $this->m->rows('LopHoc', ['MaLop' => ['$in' => $classIds]], ['sort' => ['MaLop' => 1]]) : [];
        $classIds = array_column($classes, 'MaLop');
        $studentWhere = [];
        if ($role === 'GiaoVien') {
            $studentWhere = ['MaHV' => ['$in' => $classIds ? $this->m->distinct('DangKy', 'MaHV', ['MaLop' => ['$in' => $classIds]]) : []]];
        } elseif ($role === 'HocVien') {
            $studentWhere = ['MaHV' => $studentId];
        }
        $students = array_column($this->m->rows('HocVien', $studentWhere, ['projection' => ['MaHV' => 1, 'HoTen' => 1]]), 'HoTen', 'MaHV');
        $staff = array_column($this->m->rows('NhanSu', [], ['projection' => ['MaNS' => 1, 'HoTen' => 1]]), 'HoTen', 'MaNS');
        $skills = array_column($this->m->rows('KyNang', [], ['projection' => ['MaKyNang' => 1, 'TenKyNang' => 1]]), 'TenKyNang', 'MaKyNang');

        $attendance = [];
        if ($classIds) {
            $match = ['MaLop' => ['$in' => $classIds]];
            if ($studentId !== '') {
                $match['MaHV'] = $studentId;
            }
            foreach ($this->m->agg('DiemDanh', [
                ['$match' => $match],
                ['$group' => ['_id' => '$MaLop', 'total' => ['$sum' => 1], 'present' => ['$sum' => '$CoMat']]],
            ]) as $row) {
                $attendance[(string) $row['_id']] = ['total' => (int) $row['total'], 'present' => (int) $row['present']];
            }
        }

        $grades = [];
        if ($classIds) {
            $match = ['MaLop' => ['$in' => $classIds]];
            if ($studentId !== '') {
                $match['MaHV'] = $studentId;
                $grades = array_column($this->m->rows('Diem', $match), null, 'MaLop');
            } else {
                foreach ($this->m->agg('Diem', [
                    ['$match' => $match],
                    ['$group' => ['_id' => '$MaLop', 'avg' => ['$avg' => '$DiemTongKet'], 'n' => ['$sum' => 1]]],
                ]) as $row) {
                    $grades[(string) $row['_id']] = ['avg' => round((float) $row['avg'], 2), 'n' => (int) $row['n']];
                }
            }
        }

        $sessionStats = [];
        if ($classIds) {
            foreach ($this->m->agg('BuoiHoc', [
                ['$match' => ['MaLop' => ['$in' => $classIds]]],
                ['$group' => ['_id' => ['lop' => '$MaLop', 'tt' => '$TrangThai'], 'n' => ['$sum' => 1]]],
            ]) as $row) {
                $maLop = (string) ($row['_id']['lop'] ?? '');
                $status = (string) ($row['_id']['tt'] ?? '');
                $sessionStats[$maLop] ??= ['total' => 0, 'taught' => 0, 'cancelled' => 0, 'planned' => 0];
                $sessionStats[$maLop]['total'] += (int) $row['n'];
                if ($status === 'Đã dạy') {
                    $sessionStats[$maLop]['taught'] += (int) $row['n'];
                } elseif ($status === 'Đã huỷ') {
                    $sessionStats[$maLop]['cancelled'] += (int) $row['n'];
                } else {
                    $sessionStats[$maLop]['planned'] += (int) $row['n'];
                }
            }
        }
        $enrolls = [];
        if ($classIds) {
            $match = ['MaLop' => ['$in' => $classIds]];
            if ($studentId !== '') {
                $match['MaHV'] = $studentId;
                $enrolls = array_column($this->m->rows('DangKy', $match), null, 'MaLop');
            } else {
                foreach ($this->m->rows('DangKy', $match) as $enroll) {
                    $enrolls[$enroll['MaLop']][] = $enroll;
                }
            }
        }
        $paidByEnroll = [];
        if ($enrolls) {
            foreach ($this->m->agg('ThanhToan', [
                ['$group' => ['_id' => '$MaDangKy', 'total' => ['$sum' => '$SoTienDong']]],
            ]) as $row) {
                $paidByEnroll[(string) $row['_id']] = (float) $row['total'];
            }
        }

        $rows = [];
        $totals = ['classes' => 0, 'sessions' => 0, 'present' => 0, 'attendance' => 0, 'fee' => 0.0, 'paid' => 0.0, 'debt' => 0.0];
        foreach ($classes as $class) {
            $maLop = (string) $class['MaLop'];
            $att = $attendance[$maLop] ?? ['total' => 0, 'present' => 0];
            $session = $sessionStats[$maLop] ?? ['total' => 0, 'taught' => 0, 'cancelled' => 0, 'planned' => 0];
            $fee = 0.0;
            $paid = 0.0;
            $enrollStatus = '';
            if ($studentId !== '') {
                $enroll = $enrolls[$maLop] ?? null;
                $fee = (float) ($enroll['HocPhiLop'] ?? 0);
                $paid = $enroll ? ($paidByEnroll[(string) $enroll['MaDangKy']] ?? 0) : 0;
                $enrollStatus = (string) ($enroll['TrangThai'] ?? '');
            } else {
                foreach ($enrolls[$maLop] ?? [] as $enroll) {
                    $fee += (float) ($enroll['HocPhiLop'] ?? 0);
                    $paid += $paidByEnroll[(string) $enroll['MaDangKy']] ?? 0;
                    if (in_array($enroll['TrangThai'] ?? '', ['Đang học', 'Bảo lưu'], true)) {
                        $enrollStatus = 'Đang học';
                    }
                }
                $enrollStatus = $enrollStatus ?: 'Đã kết thúc';
            }
            $grade = $grades[$maLop] ?? null;
            $rows[] = [
                'MaLop' => $maLop,
                'TenLop' => (string) ($class['TenLop'] ?? $maLop),
                'KhoaHoc' => $skills[$class['MaKyNang'] ?? ''] ?? (string) ($class['MaKyNang'] ?? ''),
                'GiaoVien' => $staff[$class['MaGiaoVien'] ?? ''] ?? (string) ($class['MaGiaoVien'] ?? ''),
                'TrangThai' => (string) ($class['TrangThai'] ?? ''),
                'TrangThaiDangKy' => $enrollStatus,
                'NgayBatDau' => Display::date($class['NgayBatDau'] ?? null),
                'NgayKetThuc' => Display::date($class['NgayKetThuc'] ?? null),
                'SoBuoi' => (int) ($class['SoBuoi'] ?? 0),
                'Sessions' => $session,
                'Attendance' => $att + ['rate' => $att['total'] > 0 ? (int) round($att['present'] * 100 / $att['total']) : null],
                'Grade' => $grade,
                'HocPhi' => $fee,
                'DaDong' => $paid,
                'ConNo' => max(0, $fee - $paid),
                'StudentId' => $studentId,
            ];
            $totals['classes']++;
            $totals['sessions'] += $session['total'];
            $totals['present'] += $att['present'];
            $totals['attendance'] += $att['total'];
            $totals['fee'] += $fee;
            $totals['paid'] += $paid;
            $totals['debt'] += max(0, $fee - $paid);
        }
        $sessionRows = [];
        if ($classIds) {
            $match = ['MaLop' => ['$in' => $classIds]];
            if ($from || $to) {
                $range = [];
                if ($from) {
                    $range['$gte'] = Mongo::date($from->format('Y-m-d'));
                }
                if ($to) {
                    $range['$lte'] = Mongo::date($to->format('Y-m-d'));
                }
                $match['Ngay'] = $range;
            }
            $sessionRows = $this->m->rows('BuoiHoc', $match, ['sort' => ['Ngay' => -1, 'GioBatDau' => -1], 'limit' => 80]);
            $classNames = array_column($classes, 'TenLop', 'MaLop');
            $attendanceBySession = [];
            if ($studentId !== '' && $sessionRows) {
                foreach ($this->m->rows('DiemDanh', [
                    'MaHV' => $studentId,
                    'MaBuoi' => ['$in' => array_values(array_filter(array_map('strval', array_column($sessionRows, 'MaBuoi'))))],
                ]) as $entry) {
                    $attendanceBySession[(string) ($entry['MaBuoi'] ?? '')] = (bool) ($entry['CoMat'] ?? false);
                }
            }
            $sessionRows = array_map(function ($row) use ($classNames, $studentId, $attendanceBySession) {
                $maBuoi = (string) ($row['MaBuoi'] ?? '');
                return [
                    'MaBuoi' => $maBuoi,
                    'MaLop' => (string) ($row['MaLop'] ?? ''),
                    'TenLop' => $classNames[$row['MaLop'] ?? ''] ?? (string) ($row['MaLop'] ?? ''),
                    'Ngay' => Display::date($row['Ngay'] ?? null, 'Y-m-d'),
                    'NgayText' => Display::date($row['Ngay'] ?? null),
                    'BatDau' => Display::time($row['GioBatDau'] ?? null),
                    'KetThuc' => Display::time($row['GioKetThuc'] ?? null),
                    'TrangThai' => (string) ($row['TrangThai'] ?? ''),
                    'LoaiBuoi' => (string) ($row['LoaiBuoi'] ?? 'Thường'),
                    'CoMat' => $studentId !== '' ? ($attendanceBySession[$maBuoi] ?? null) : null,
                ];
            }, $sessionRows);
        }

        $student = $studentId !== '' ? $this->m->one('HocVien', ['MaHV' => $studentId]) : null;
        return [
            'mode' => $studentId !== '' ? 'student' : 'class',
            'student' => $student,
            'studentId' => $studentId,
            'students' => $students,
            'classes' => $classes,
            'rows' => $rows,
            'sessions' => $sessionRows,
            'totals' => $totals,
            'filters' => ['class' => $classFilter, 'student' => $studentId, 'from' => $from?->format('Y-m-d') ?? '', 'to' => $to?->format('Y-m-d') ?? ''],
        ];
    }

    /** Tóm tắt thay đổi của một bản ghi audit thành một ô CSV. */
    private function auditChangesText($changes): string
    {
        if (!is_array($changes) || !$changes) {
            return '';
        }
        $parts = [];
        foreach ($changes as $field => $diff) {
            $before = is_array($diff) ? (string) ($diff['truoc'] ?? '') : '';
            $after = is_array($diff) ? (string) ($diff['sau'] ?? '') : (string) $diff;
            $parts[] = $field . ': ' . ($before !== '' ? $before : '(trống)') . ' -> ' . ($after !== '' ? $after : '(trống)');
        }
        return mb_substr(implode('; ', $parts), 0, 1000);
    }

    /** Gộp phạm vi quyền và các điều kiện lọc thành một filter Mongo hợp lệ. */
    private function combineWhere(array $scope, array $conditions): array
    {
        $conditions = array_values(array_filter($conditions));
        if (!$conditions) {
            return $scope;
        }
        return ['$and' => array_merge($scope ? [$scope] : [], $conditions)];
    }

    /** Dữ liệu CSV theo loại, đã áp dụng phạm vi quyền của người đang đăng nhập. */
    public function exportRows(string $type, array $filters = []): array
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $classFilter = trim((string) ($filters['class'] ?? ''));
        $statusFilter = trim((string) ($filters['status'] ?? ''));
        $debtOnly = filter_var($filters['debt'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $from = Display::toDate($filters['from'] ?? null);
        $to = Display::toDate($filters['to'] ?? null);
        $role = $this->role();
        $classIds = $this->myClassIds();
        $inDateRange = function ($value) use ($from, $to): bool {
            $date = Display::toDate($value);
            if (!$date) {
                return !$from && !$to;
            }
            return (!$from || $date->gte($from->copy()->startOfDay())) && (!$to || $date->lte($to->copy()->endOfDay()));
        };

        if ($type === 'students') {
            $conditions = [];
            if ($classFilter !== '') {
                $conditions[] = ['MaHV' => ['$in' => $this->m->distinct('DangKy', 'MaHV', ['MaLop' => $classFilter])]];
            }
            if ($statusFilter !== '') {
                $conditions[] = ['TrangThai' => $statusFilter];
            }
            if ($q !== '') {
                $like = new Regex(preg_quote($q, '/'), 'i');
                $conditions[] = ['$or' => [['MaHV' => $like], ['HoTen' => $like], ['SDT' => $like], ['Email' => $like]]];
            }
            $where = $this->combineWhere($this->scope('HocVien'), $conditions);
            $rows = $this->m->rows('HocVien', $where, ['sort' => ['MaHV' => 1]]);
            return [
                'filename' => 'hoc-vien-' . now()->format('Ymd-His') . '.csv',
                'headers' => ['Mã học viên', 'Họ tên', 'Ngày sinh', 'Giới tính', 'SĐT', 'SĐT phụ huynh', 'Email', 'Địa chỉ', 'Ngày gia nhập', 'Trạng thái', 'Ngày bảo lưu', 'Ngày kết thúc bảo lưu'],
                'rows' => array_map(fn ($r) => [
                    $r['MaHV'] ?? '', $r['HoTen'] ?? '', Display::date($r['NgaySinh'] ?? null, 'Y-m-d'), $r['GioiTinh'] ?? '',
                    $r['SDT'] ?? '', $r['SDTPhuHuynh'] ?? '', $r['Email'] ?? '', $r['DiaChi'] ?? '',
                    Display::date($r['NgayGiaNhap'] ?? null, 'Y-m-d'), $r['TrangThai'] ?? '',
                    Display::date($r['NgayBaoLuu'] ?? null, 'Y-m-d'), Display::date($r['NgayKetThucBaoLuu'] ?? null, 'Y-m-d'),
                ], $rows),
            ];
        }

        if ($type === 'classes') {
            $conditions = [];
            if ($classFilter !== '') {
                $conditions[] = ['MaLop' => $classFilter];
            }
            if ($statusFilter !== '') {
                $conditions[] = ['TrangThai' => $statusFilter];
            }
            if ($q !== '') {
                $like = new Regex(preg_quote($q, '/'), 'i');
                $conditions[] = ['$or' => [['MaLop' => $like], ['TenLop' => $like]]];
            }
            $where = $this->combineWhere($this->scope('LopHoc'), $conditions);
            $rows = $this->m->rows('LopHoc', $where, ['sort' => ['MaLop' => 1]]);
            $skills = array_column($this->m->rows('KyNang', [], ['projection' => ['MaKyNang' => 1, 'TenKyNang' => 1]]), 'TenKyNang', 'MaKyNang');
            $staff = array_column($this->m->rows('NhanSu', [], ['projection' => ['MaNS' => 1, 'HoTen' => 1]]), 'HoTen', 'MaNS');
            $seats = $this->seatCounts(array_column($rows, 'MaLop'));
            return [
                'filename' => 'lop-hoc-' . now()->format('Ymd-His') . '.csv',
                'headers' => ['Mã lớp', 'Tên lớp', 'Khóa học', 'Giáo viên', 'Phòng', 'Thứ', 'Giờ bắt đầu', 'Giờ kết thúc', 'Ngày bắt đầu', 'Ngày kết thúc', 'Sĩ số', 'Sĩ số tối đa', 'Trạng thái'],
                'rows' => array_map(fn ($r) => [
                    $r['MaLop'] ?? '', $r['TenLop'] ?? '', $skills[$r['MaKyNang'] ?? ''] ?? ($r['MaKyNang'] ?? ''),
                    $staff[$r['MaGiaoVien'] ?? ''] ?? ($r['MaGiaoVien'] ?? ''),
                    $r['MaPhong'] ?? '', Display::schedule((array) ($r['ThuTrongTuan'] ?? [])), Display::time($r['GioBatDau'] ?? null),
                    Display::time($r['GioKetThuc'] ?? null), Display::date($r['NgayBatDau'] ?? null, 'Y-m-d'), Display::date($r['NgayKetThuc'] ?? null, 'Y-m-d'),
                    $seats[$r['MaLop']] ?? 0, (int) ($r['SiSoToiDa'] ?? 0), $r['TrangThai'] ?? '',
                ], $rows),
            ];
        }
        if ($type === 'enrollments') {
            $conditions = [];
            if ($classFilter !== '') {
                $conditions[] = ['MaLop' => $classFilter];
            }
            if ($statusFilter !== '') {
                $conditions[] = ['TrangThai' => $statusFilter];
            }
            if ($q !== '') {
                $like = new Regex(preg_quote($q, '/'), 'i');
                $conditions[] = ['$or' => [['MaDangKy' => $like], ['MaHV' => $like], ['MaLop' => $like]]];
            }
            $where = $this->combineWhere($this->scope('DangKy'), $conditions);
            $rows = $this->m->rows('DangKy', $where, ['sort' => ['MaLop' => 1, 'MaHV' => 1]]);
            $students = array_column($this->m->rows('HocVien', [], ['projection' => ['MaHV' => 1, 'HoTen' => 1]]), 'HoTen', 'MaHV');
            $classes = array_column($this->m->rows('LopHoc', [], ['projection' => ['MaLop' => 1, 'TenLop' => 1]]), 'TenLop', 'MaLop');
            $financial = $role !== 'GiaoVien';
            $paid = [];
            if ($financial) {
                foreach ($this->m->agg('ThanhToan', [['$group' => ['_id' => '$MaDangKy', 'total' => ['$sum' => '$SoTienDong']]]]) as $row) {
                    $paid[(string) $row['_id']] = (float) $row['total'];
                }
            }
            $headers = ['Mã phiếu', 'Mã học viên', 'Họ tên', 'Mã lớp', 'Tên lớp', 'Ngày đăng ký'];
            if ($financial) {
                $headers = array_merge($headers, ['Học phí', 'Đã đóng', 'Còn nợ']);
            }
            $headers[] = 'Trạng thái';
            return [
                'filename' => 'ghi-danh-' . now()->format('Ymd-His') . '.csv',
                'headers' => $headers,
                'rows' => array_map(function ($r) use ($students, $classes, $paid, $financial) {
                    $row = [
                        $r['MaDangKy'] ?? '', $r['MaHV'] ?? '', $students[$r['MaHV'] ?? ''] ?? '', $r['MaLop'] ?? '',
                        $classes[$r['MaLop'] ?? ''] ?? '', Display::date($r['NgayDangKy'] ?? null, 'Y-m-d'),
                    ];
                    if ($financial) {
                        $fee = (float) ($r['HocPhiLop'] ?? 0);
                        $done = $paid[(string) ($r['MaDangKy'] ?? '')] ?? 0;
                        $row[] = $fee;
                        $row[] = $done;
                        $row[] = max(0, $fee - $done);
                    }
                    $row[] = $r['TrangThai'] ?? '';
                    return $row;
                }, $rows),
            ];
        }

        if ($type === 'tuition') {
            $filter = [];
            if ($q !== '') {
                $like = new Regex(preg_quote($q, '/'), 'i');
                $filter = ['$or' => [['MaHV' => $like], ['MaLop' => $like], ['MaDangKy' => $like]]];
            }
            $rows = $this->tuition($filter);
            if ($classFilter !== '') {
                $rows = array_values(array_filter($rows, fn ($r) => ($r['MaLop'] ?? '') === $classFilter));
            }
            if ($statusFilter !== '') {
                $rows = array_values(array_filter($rows, fn ($r) => ($r['TrangThai'] ?? '') === $statusFilter));
            }
            if ($debtOnly) {
                $rows = array_values(array_filter($rows, fn ($r) => (float) ($r['ConNo'] ?? 0) > 0));
            }
            return [
                'filename' => 'hoc-phi-' . now()->format('Ymd-His') . '.csv',
                'headers' => ['Mã phiếu', 'Mã học viên', 'Họ tên', 'Mã lớp', 'Tên lớp', 'Ngày đăng ký', 'Học phí', 'Đã đóng', 'Còn nợ', 'Trạng thái'],
                'rows' => array_map(fn ($r) => [
                    $r['MaDangKy'] ?? '', $r['MaHV'] ?? '', $r['HoTen'] ?? '', $r['MaLop'] ?? '', $r['TenLop'] ?? '',
                    $r['NgayDangKy'] ?? '', $r['HocPhi'] ?? 0, $r['DaDong'] ?? 0, $r['ConNo'] ?? 0, $r['TrangThai'] ?? '',
                ], $rows),
            ];
        }
        if ($type === 'attendance') {
            $where = [];
            if ($role === 'HocVien') {
                $where['MaHV'] = (string) ($this->myId() ?? '');
            } else {
                $where['MaLop'] = ['$in' => $classFilter !== '' ? [$classFilter] : $classIds];
            }
            $rows = $this->m->rows('DiemDanh', $where, ['sort' => ['NgayDiemDanh' => -1], 'limit' => 5000]);
            $rows = array_values(array_filter($rows, fn ($r) => $inDateRange($r['NgayDiemDanh'] ?? null)));
            $students = array_column($this->m->rows('HocVien', [], ['projection' => ['MaHV' => 1, 'HoTen' => 1]]), 'HoTen', 'MaHV');
            $classes = array_column($this->m->rows('LopHoc', [], ['projection' => ['MaLop' => 1, 'TenLop' => 1]]), 'TenLop', 'MaLop');
            return [
                'filename' => 'diem-danh-' . now()->format('Ymd-His') . '.csv',
                'headers' => ['Mã buổi', 'Mã lớp', 'Tên lớp', 'Mã học viên', 'Họ tên', 'Ngày điểm danh', 'Có mặt', 'Lý do'],
                'rows' => array_map(fn ($r) => [
                    $r['MaBuoi'] ?? '', $r['MaLop'] ?? '', $classes[$r['MaLop'] ?? ''] ?? '', $r['MaHV'] ?? '',
                    $students[$r['MaHV'] ?? ''] ?? '', Display::date($r['NgayDiemDanh'] ?? null, 'Y-m-d'),
                    !empty($r['CoMat']) ? 'Có' : 'Vắng', $r['LyDo'] ?? '',
                ], $rows),
            ];
        }

        if ($type === 'grades') {
            $where = [];
            if ($role === 'HocVien') {
                $where['MaHV'] = (string) ($this->myId() ?? '');
            } else {
                $where['MaLop'] = ['$in' => $classFilter !== '' ? [$classFilter] : $classIds];
            }
            $rows = $this->m->rows('Diem', $where, ['sort' => ['MaLop' => 1, 'MaHV' => 1]]);
            $students = array_column($this->m->rows('HocVien', [], ['projection' => ['MaHV' => 1, 'HoTen' => 1]]), 'HoTen', 'MaHV');
            $classes = array_column($this->m->rows('LopHoc', [], ['projection' => ['MaLop' => 1, 'TenLop' => 1]]), 'TenLop', 'MaLop');
            return [
                'filename' => 'diem-' . now()->format('Ymd-His') . '.csv',
                'headers' => ['Mã lớp', 'Tên lớp', 'Mã học viên', 'Họ tên', '15p lần 1', '15p lần 2', 'Giữa kỳ', 'Cuối kỳ', 'Tổng kết', 'Xếp loại', 'Ghi chú'],
                'rows' => array_map(fn ($r) => [
                    $r['MaLop'] ?? '', $classes[$r['MaLop'] ?? ''] ?? '', $r['MaHV'] ?? '', $students[$r['MaHV'] ?? ''] ?? '',
                    $r['Diem15p1'] ?? '', $r['Diem15p2'] ?? '', $r['DiemGiuaKy'] ?? '', $r['DiemCuoiKy'] ?? '',
                    $r['DiemTongKet'] ?? '', $r['XepLoai'] ?? '', $r['GhiChu'] ?? '',
                ], $rows),
            ];
        }
        if ($type === 'schedule') {
            $where = ['MaLop' => ['$in' => $classFilter !== '' ? [$classFilter] : $classIds]];
            $rows = $this->m->rows('BuoiHoc', $where, ['sort' => ['Ngay' => 1, 'GioBatDau' => 1]]);
            $rows = array_values(array_filter($rows, fn ($r) => $inDateRange($r['Ngay'] ?? null)));
            $classes = array_column($this->m->rows('LopHoc', [], ['projection' => ['MaLop' => 1, 'TenLop' => 1]]), 'TenLop', 'MaLop');
            $staff = array_column($this->m->rows('NhanSu', [], ['projection' => ['MaNS' => 1, 'HoTen' => 1]]), 'HoTen', 'MaNS');
            return [
                'filename' => 'lich-hoc-' . now()->format('Ymd-His') . '.csv',
                'headers' => ['Mã buổi', 'Mã lớp', 'Tên lớp', 'Ngày', 'Bắt đầu', 'Kết thúc', 'Phòng', 'Giáo viên', 'Loại buổi', 'Trạng thái'],
                'rows' => array_map(fn ($r) => [
                    $r['MaBuoi'] ?? '', $r['MaLop'] ?? '', $classes[$r['MaLop'] ?? ''] ?? '', Display::date($r['Ngay'] ?? null, 'Y-m-d'),
                    Display::time($r['GioBatDau'] ?? null), Display::time($r['GioKetThuc'] ?? null), $r['MaPhong'] ?? '',
                    $staff[$r['MaGiaoVien'] ?? ''] ?? ($r['MaGiaoVien'] ?? ''),
                    $r['LoaiBuoi'] ?? 'Thường', $r['TrangThai'] ?? '',
                ], $rows),
            ];
        }

        if ($type === 'audit' && $this->isAdmin()) {
            $rows = $this->m->rows('AuditLog', $this->auditWhere($filters), ['sort' => ['ThoiGian' => -1], 'limit' => 5000]);
            return [
                'filename' => 'audit-' . now()->format('Ymd-His') . '.csv',
                'headers' => ['Mã audit', 'Thời gian', 'Hành động', 'Collection', 'Bản ghi', 'Người thực hiện', 'Vai trò', 'Số trường đổi', 'Thay đổi', 'Lý do', 'IP'],
                'rows' => array_map(fn ($r) => [
                    $r['MaAudit'] ?? '', Display::datetime($r['ThoiGian'] ?? null), $r['HanhDong'] ?? '', $r['Collection'] ?? '',
                    $r['MaBanGhi'] ?? '', $r['TenNguoiThucHien'] ?? ($r['NguoiThucHien'] ?? ''), $r['VaiTro'] ?? '',
                    $r['SoTruongThayDoi'] ?? 0, $this->auditChangesText($r['ThayDoi'] ?? []), $r['LyDo'] ?? '', $r['IP'] ?? '',
                ], $rows),
            ];
        }

        throw new \InvalidArgumentException('Loại xuất dữ liệu không hợp lệ: ' . $type);
    }
}

