<?php
namespace App\Services;

use App\Repositories\{Graph, Mongo, Wide};
use App\Support\Display;
use Illuminate\Support\Facades\Hash;

/**
 * Sinh dữ liệu mẫu phong phú, idempotent và bám theo thời điểm chạy (now()).
 * Chạy lại nhiều lần không tạo bản ghi trùng; --fresh xoá các bản ghi do demo tạo.
 */
class Demo
{
    private const SURNAMES = ['Nguyễn', 'Trần', 'Lê', 'Phạm', 'Hoàng', 'Vũ', 'Đặng', 'Bùi', 'Đỗ', 'Ngô', 'Dương', 'Lý'];
    private const MIDDLE_M = ['Văn', 'Minh', 'Quang', 'Đức', 'Hữu', 'Thế', 'Bảo', 'Tiến'];
    private const MIDDLE_F = ['Thị', 'Ngọc', 'Thu', 'Mai', 'Hồng', 'Thanh', 'Phương', 'Diệu'];
    private const GIVEN_M = ['An', 'Bình', 'Cường', 'Dũng', 'Hùng', 'Khánh', 'Long', 'Nam', 'Phong', 'Quân', 'Sơn', 'Tú', 'Vinh', 'Khoa', 'Trí'];
    private const GIVEN_F = ['Anh', 'Chi', 'Dung', 'Hà', 'Hạnh', 'Lan', 'Linh', 'Mai', 'Nga', 'Nhung', 'Oanh', 'Thảo', 'Trang', 'Vy', 'Yến'];
    private const DISTRICTS = ['Quận 1, TP.HCM', 'Quận 3, TP.HCM', 'Quận 7, TP.HCM', 'Thủ Đức, TP.HCM', 'Bình Thạnh, TP.HCM', 'Hà Nội', 'Đà Nẵng', 'Cần Thơ', 'Biên Hoà, Đồng Nai', 'Nha Trang, Khánh Hoà'];

    public function __construct(private Mongo $m, private Graph $g, private Wide $w)
    {
    }

    public function run(bool $fresh = false, ?callable $log = null): array
    {
        $log = $log ?? fn (string $s) => null;
        if ($fresh) {
            $this->cleanup($log);
        }
        $this->normalizeStaff($log);
        $this->migrateStaffCodes($log);
        $this->normalizeRooms($log);
        $this->normalizeSkills($log);
        $students = $this->ensureStudents($log);
        $classes = $this->ensureClasses($log);
        $enrollments = $this->ensureEnrollments($classes, $log);
        $accounts = $this->ensureAccounts($log);
        $courseRegs = $this->ensureCourseRegistrations($log);
        $this->normalizePayments($log);
        $payments = $this->ensurePayments($log);
        $attendance = $this->ensureAttendance($classes, $log);
        $grades = $this->ensureGrades($classes, $log);
        $graph = $this->syncGraph($log);
        $state = [
            'hocVien' => $students,
            'lopHoc' => $classes,
            'dangKy' => $enrollments,
            'taiKhoan' => $accounts,
            'dangKyKhoa' => $courseRegs,
            'thanhToan' => $payments,
            'diemDanh' => $attendance,
            'diem' => $grades,
            'neo4j' => $graph,
        ];
        $this->m->put('DemoState', 'demo', $state + ['ThoiGian' => Mongo::now()]);
        return $state;
    }

    private function cleanup(callable $log): void
    {
        $removed = 0;
        foreach (['HocVien', 'NhanSu', 'LopHoc', 'BuoiHoc', 'LichSuLich', 'ThongBao', 'YeuCauDoiLich', 'DangKy', 'DangKyKhoaHoc', 'ThanhToan', 'PhieuThuThang', 'TaiKhoan', 'GiaoDichTaiChinh', 'Diem', 'DiemDanh', 'SyncLog'] as $c) {
            $removed += $this->m->remove($c, ['Demo' => true]);
        }
        $log('Đã xoá ' . $removed . ' bản ghi do demo tạo trước đó');
    }

    /* -------------------------------------------------------------- Tiện ích */

    private function rnd(string $seed, int $mod): int
    {
        return $mod > 0 ? crc32($seed) % $mod : 0;
    }

    private function pick(array $list, string $seed)
    {
        return $list[$this->rnd($seed, count($list))];
    }

    private function vietnameseName(string $seed): array
    {
        $female = $this->rnd($seed . 'f', 2) === 1;
        $name = $this->pick(self::SURNAMES, $seed . 's') . ' ' . $this->pick($female ? self::MIDDLE_F : self::MIDDLE_M, $seed . 'm') . ' ' . $this->pick($female ? self::GIVEN_F : self::GIVEN_M, $seed . 'g');
        return [$name, $female ? 'Nữ' : 'Nam'];
    }

    /** Bảng lịch chuẩn hoá từ dữ liệu seed cũ (Thu dạng chuỗi tự do). */
    private function scheduleFromLegacy(string $thu, string $ca): array
    {
        $map = ['T2' => 2, 'T3' => 3, 'T4' => 4, 'T5' => 5, 'T6' => 6, 'T7' => 7, 'CN' => 8];
        $days = [];
        if (preg_match_all('/T[2-7]|CN/u', $thu, $matches)) {
            foreach ($matches[0] as $token) {
                $days[] = $map[$token];
            }
        }
        $start = '18:00';
        $end = '19:30';
        if (preg_match('/(\d{2}:\d{2})\s*-\s*(\d{2}:\d{2})/u', $ca, $m)) {
            $start = $m[1];
            $end = $m[2];
        }
        return [$days ? array_values(array_unique($days)) : [2], $start, $end];
    }

    private function normalizeStaff(callable $log): void
    {
        $updated = 0;
        foreach ($this->m->rows('NhanSu') as $staff) {
            $doc = [];
            if (empty($staff['LoaiNS']) || $staff['LoaiNS'] === 'Trợ giảng') {
                $doc['LoaiNS'] = 'Giáo viên';
            }
            if (empty($staff['TrangThai'])) {
                $doc['TrangThai'] = 'Đang làm việc';
            }
            if (empty($staff['ChuyenNganh'])) {
                $doc['ChuyenNganh'] = 'Toán';
            }
            if (empty($staff['NgaySinh'])) {
                $doc['NgaySinh'] = Mongo::date(now()->subYears(30 + $this->rnd((string) $staff['MaNS'], 15))->startOfYear());
            }
            if (empty($staff['Email'])) {
                $doc['Email'] = strtolower($staff['MaNS']) . '@mathcenter.vn';
            }
            if ($doc) {
                $this->m->put('NhanSu', $staff['MaNS'], $doc);
                $updated++;
            }
        }
        $log('Chuẩn hoá ' . $updated . ' hồ sơ nhân sự');
    }

    /**
     * Đổi mã nhân sự cũ dạng TG (thời còn vai trò trợ giảng) sang dãy GV kế tiếp
     * và cập nhật mọi tham chiếu để DB đang chạy khớp seed mới. Idempotent: không còn mã TG thì bỏ qua.
     */
    private function migrateStaffCodes(callable $log): void
    {
        $codes = array_map(fn ($row) => (string) $row['MaNS'], $this->m->rows('NhanSu', [], ['projection' => ['MaNS' => 1]]));
        $legacy = [];
        foreach ($codes as $code) {
            if (preg_match('/^TG(\d+)$/', $code, $m)) {
                $legacy[(int) $m[1]] = $code;
            }
        }
        if (!$legacy) {
            return;
        }
        ksort($legacy);
        $used = array_flip($codes);
        $next = 0;
        foreach ($codes as $code) {
            if (preg_match('/^GV(\d+)$/', $code, $m)) {
                $next = max($next, (int) $m[1]);
            }
        }
        $map = [];
        foreach ($legacy as $code) {
            do {
                $next++;
                $candidate = 'GV' . str_pad((string) $next, 2, '0', STR_PAD_LEFT);
            } while (isset($used[$candidate]));
            $used[$candidate] = true;
            $map[$code] = $candidate;
        }
        foreach ($map as $old => $new) {
            foreach (['NhanSu' => 'MaNS', 'TaiKhoan' => 'TenDangNhap'] as $collection => $key) {
                $doc = $this->m->one($collection, [$key => $old]);
                if ($doc) {
                    unset($doc['_id']);
                    $doc[$key] = $new;
                    if (isset($doc['MaNguoiDung'])) {
                        $doc['MaNguoiDung'] = $new;
                    }
                    $this->m->put($collection, $new, $doc);
                    $this->m->remove($collection, ['_id' => $old]);
                }
            }
            foreach ([
                ['LopHoc', 'MaGiaoVien'],
                ['BuoiHoc', 'MaGiaoVien'],
                ['BuoiHoc', 'MaGiaoVienGoc'],
                ['YeuCauDoiLich', 'MaGiaoVien'],
                ['YeuCauDoiLich', 'MaGiaoVienMoi'],
                ['ThongBao', 'MaNguoiDung'],
            ] as [$collection, $field]) {
                $this->m->db->$collection->updateMany([$field => $old], ['$set' => [$field => $new]]);
            }
            try {
                $this->g->query('MATCH (n:NhanSu {maNS: $old}) SET n.maNS = $new', ['old' => $old, 'new' => $new]);
            } catch (\Throwable $e) {
                $log('Neo4j lỗi đổi mã ' . $old . ': ' . mb_substr($e->getMessage(), 0, 120));
            }
        }
        $log('Đổi mã nhân sự cũ: ' . count($map) . ' hồ sơ (' . implode(', ', array_keys($map)) . ' → ' . implode(', ', array_values($map)) . ')');
    }

    private function normalizeRooms(callable $log): void
    {
        $updated = 0;
        $index = 0;
        foreach ($this->m->rows('PhongHoc', [], ['sort' => ['MaPhong' => 1]]) as $room) {
            $index++;
            $lower = mb_strtolower($room['TenPhong'] ?? '');
            $type = match (true) {
                str_contains($lower, 'lab') => 'Lab',
                str_contains($lower, 'thực hành') => 'Thực hành',
                str_contains($lower, 'hội trường') => 'Hội trường',
                default => 'Lý thuyết',
            };
            $defaultCapacity = match ($type) {
                'Hội trường' => 40,
                'Lab' => 16,
                'Thực hành' => 24,
                default => 30,
            };
            $this->m->put('PhongHoc', $room['MaPhong'], [
                'LoaiPhong' => $room['LoaiPhong'] ?? $type,
                'SucChua' => (int) ($room['SucChua'] ?? $defaultCapacity),
                'TrangThai' => $room['TrangThai'] ?? ($index === 19 ? 'Bảo trì' : 'Sẵn sàng'),
            ]);
            $updated++;
        }
        $log('Chuẩn hoá ' . $updated . ' phòng học (sức chứa/loại/trạng thái)');
    }

    private function normalizeSkills(callable $log): void
    {
        $updated = 0;
        foreach ($this->m->rows('KyNang') as $skill) {
            $this->m->put('KyNang', $skill['MaKyNang'], [
                'SoBuoi' => (int) ($skill['SoBuoi'] ?? 12),
                'DonGia' => (float) ($skill['DonGia'] ?? 200000),
                'HinhThuc' => $skill['HinhThuc'] ?? 'Offline',
                'TrangThai' => $skill['TrangThai'] ?? 'Hoạt động',
                'ChuyenNganh' => $skill['ChuyenNganh'] ?? 'Toán',
            ]);
            $updated++;
        }
        $log('Chuẩn hoá ' . $updated . ' khoá học (đơn giá × số buổi)');
    }

    /* ------------------------------------------------------------- Học viên */

    /** Đảm bảo có 50 học viên (HV01..HV50); trả về số lượng. */
    private function ensureStudents(callable $log): int
    {
        $existing = array_column($this->m->rows('HocVien', [], ['projection' => ['MaHV' => 1]]), 'MaHV');
        $existing = array_map('strval', $existing);
        $added = 0;
        for ($i = 11; $i <= 50; $i++) {
            $maHV = 'HV' . str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            if (in_array($maHV, $existing, true)) {
                continue;
            }
            [$name, $gender] = $this->vietnameseName($maHV);
            $this->m->put('HocVien', $maHV, [
                'MaHV' => $maHV,
                'HoTen' => $name,
                'NgaySinh' => Mongo::date(now()->subYears(10 + $this->rnd($maHV . 'y', 8))->startOfYear()->addDays($this->rnd($maHV . 'd', 300))),
                'GioiTinh' => $gender,
                'SDT' => '09' . str_pad((string) (10000000 + $this->rnd($maHV . 'p', 8999999)), 8, '0', STR_PAD_LEFT),
                'SDTPhuHuynh' => '08' . str_pad((string) (10000000 + $this->rnd($maHV . 'q', 8999999)), 8, '0', STR_PAD_LEFT),
                'Email' => strtolower($maHV) . '@student.mathcenter.vn',
                'DiaChi' => $this->pick(self::DISTRICTS, $maHV . 'a'),
                'NgayGiaNhap' => Mongo::date(now()->subDays(20 + $this->rnd($maHV . 'n', 160))),
                'TrangThai' => $this->rnd($maHV . 't', 20) === 0 ? 'Chờ xếp lớp' : 'Đang học',
                'Demo' => true,
            ]);
            $added++;
        }
        $log('Bổ sung ' . $added . ' học viên mới');
        return $this->m->count('HocVien');
    }

    /* --------------------------------------------------------------- Lớp học */

    private function pickStaff(array $staff, string $code, int $index): ?string
    {
        $codes = array_column($staff, 'MaNS');
        return in_array($code, $codes, true) ? $code : ($codes[$index % max(1, count($codes))] ?? null);
    }

    /** Chuẩn hoá 6 lớp cũ (lịch dạng chuỗi → cấu trúc) và mở thêm 4 lớp mới. */
    private function ensureClasses(callable $log): int
    {
        $rooms = array_column($this->m->rows('PhongHoc'), null, 'MaPhong');
        $teachers = $this->m->rows('NhanSu', ['LoaiNS' => 'Giáo viên'], ['sort' => ['MaNS' => 1]]);
        $windows = [
            'Đang học' => [now()->subWeeks(8)->startOfWeek(), now()->addWeeks(6)],
            'Đang tuyển sinh' => [now()->subWeeks(1), now()->addWeeks(10)],
            'Đã kết thúc' => [now()->subWeeks(16)->startOfWeek(), now()->subWeeks(2)],
        ];
        $updated = 0;
        foreach ($this->m->rows('LopHoc', [], ['sort' => ['MaLop' => 1]]) as $class) {
            [$days, $start, $end] = $this->scheduleFromLegacy((string) ($class['Thu'] ?? ''), (string) ($class['CaHoc'] ?? ''));
            $status = $class['TrangThai'] ?? 'Đang học';
            [$begin, $finish] = $windows[$status] ?? $windows['Đang học'];
            $cap = (int) ($class['SiSoToiDa'] ?? 20);
            $roomCap = (int) ($rooms[$class['MaPhong'] ?? '']['SucChua'] ?? 0);
            $this->m->put('LopHoc', $class['MaLop'], [
                'ThuTrongTuan' => $days,
                'GioBatDau' => $start,
                'GioKetThuc' => $end,
                'NgayBatDau' => Mongo::date($begin),
                'NgayKetThuc' => Mongo::date($finish),
                'SiSoToiDa' => $roomCap > 0 ? min($cap, $roomCap) : $cap,
                'Thu' => Display::schedule($days, $start, $end),
                'CaHoc' => $class['CaHoc'] ?? ('Ca ' . $start . ' - ' . $end),
            ]);
            $updated++;
        }
        // Bỏ hoàn toàn vai trò trợ giảng khỏi dữ liệu lớp/buổi cũ
        $this->m->db->LopHoc->updateMany(['MaTroGiang' => ['$exists' => true]], ['$unset' => ['MaTroGiang' => '']]);
        $this->m->db->BuoiHoc->updateMany(['MaTroGiang' => ['$exists' => true]], ['$unset' => ['MaTroGiang' => '']]);
        $new = [
            ['TA03', 'Toán Anh 03', 'KN01', 'GV02', 'P09', [3, 5], '17:45', '19:15', 24],
            ['TCB03', 'Lớp cơ bản 03', 'KN03', 'GV10', 'P04', [3, 5], '08:00', '10:00', 22],
            ['TDLG02', 'Tư duy logic 02', 'KN02', 'GV06', 'P07', [7, 8], '15:30', '17:30', 18],
            ['MTBT02', 'Máy tính bỏ túi 02', 'KN04', 'GV11', 'P11', [4], '13:30', '15:30', 14],
        ];
        foreach ($new as $index => [$maLop, $tenLop, $skill, $teacher, $room, $days, $start, $end, $cap]) {
            if ($this->m->exists('LopHoc', ['MaLop' => $maLop])) {
                continue;
            }
            $roomCap = (int) ($rooms[$room]['SucChua'] ?? 0);
            $this->m->put('LopHoc', $maLop, [
                'MaLop' => $maLop,
                'TenLop' => $tenLop,
                'MaKyNang' => $skill,
                'MaGiaoVien' => $this->pickStaff($teachers, $teacher, $index),
                'MaPhong' => $room,
                'ThuTrongTuan' => $days,
                'GioBatDau' => $start,
                'GioKetThuc' => $end,
                'NgayBatDau' => Mongo::date(now()->subWeeks(2)),
                'NgayKetThuc' => Mongo::date(now()->addWeeks(12)),
                'SiSoToiDa' => $roomCap > 0 ? min($cap, $roomCap) : $cap,
                'Thu' => Display::schedule($days, $start, $end),
                'CaHoc' => 'Ca ' . $start . ' - ' . $end,
                'TrangThai' => 'Đang học',
                'Demo' => true,
            ]);
            $updated++;
        }
        $log('Chuẩn hoá / mở mới ' . $updated . ' lớp học');
        // Một lớp đã kết thúc để minh hoạ khoá sổ điểm
        if ($this->m->exists('LopHoc', ['MaLop' => 'TDLG01'])) {
            $this->m->put('LopHoc', 'TDLG01', ['TrangThai' => 'Đã kết thúc', 'NgayKetThuc' => Mongo::date(now()->subWeeks(2))]);
        }
        return $this->m->count('LopHoc');
    }

    /* --------------------------------------------------------------- Ghi danh */

    private function ensureEnrollments(int $classCount, callable $log): int
    {
        $classes = array_column($this->m->rows('LopHoc', [], ['sort' => ['MaLop' => 1]]), null, 'MaLop');
        $rooms = array_column($this->m->rows('PhongHoc'), 'SucChua', 'MaPhong');
        $skills = array_column($this->m->rows('KyNang'), null, 'MaKyNang');
        $studentIds = array_map('strval', array_column($this->m->rows('HocVien', [], ['sort' => ['MaHV' => 1]]), 'MaHV'));
        $fee = function (string $maLop) use ($classes, $skills) {
            $skill = $skills[$classes[$maLop]['MaKyNang'] ?? ''] ?? [];
            return (float) ($skill['DonGia'] ?? 0) * (int) ($skill['SoBuoi'] ?? 0);
        };
        $daysOf = fn (array $class) => array_map('intval', (array) ($class['ThuTrongTuan'] ?? []));
        $counts = [];
        $byStudent = [];
        $busy = [];
        $total = 0;
        foreach ($this->m->rows('DangKy', [], ['sort' => ['MaDangKy' => 1]]) as $enroll) {
            $maHV = (string) $enroll['MaHV'];
            $maLop = (string) $enroll['MaLop'];
            $doc = ['MaDangKy' => (string) $enroll['MaDangKy'], 'MaHV' => $maHV, 'MaLop' => $maLop, 'TrangThai' => $enroll['TrangThai'] ?? 'Đang học'];
            if ($fee($maLop) > 0) {
                $doc['HocPhiLop'] = $fee($maLop);
            }
            if (empty($enroll['NgayDangKy'])) {
                $doc['NgayDangKy'] = Mongo::date(now()->subWeeks(7));
            }
            $doc['HinhThucThanhToan'] = (string) ($enroll['HinhThucThanhToan'] ?? 'Online');
            $this->m->put('DangKy', (string) $enroll['MaDangKy'], $doc);
            $counts[$maLop] = ($counts[$maLop] ?? 0) + 1;
            $byStudent[$maHV][] = $maLop;
            if (isset($classes[$maLop])) {
                $busy[$maHV][] = [$daysOf($classes[$maLop]), $classes[$maLop]['GioBatDau'] ?? '', $classes[$maLop]['GioKetThuc'] ?? ''];
            }
            $total++;
        }
        $conflict = function (string $maHV, array $class) use (&$busy, $daysOf) {
            foreach ($busy[$maHV] ?? [] as $slot) {
                if (!array_intersect($slot[0], $daysOf($class))) {
                    continue;
                }
                if (($class['GioBatDau'] ?? '') < $slot[2] && $slot[1] < ($class['GioKetThuc'] ?? '')) {
                    return true;
                }
            }
            return false;
        };
        $order = array_keys($classes);
        $nextId = $this->m->nextNumber('DangKy', 'MaDangKy');
        $target = 115;
        $added = 0;
        for ($round = 1; $round <= 4 && $total < $target; $round++) {
            foreach ($studentIds as $i => $maHV) {
                $wanted = 2 + $this->rnd($maHV . 'w', 2);
                $have = count($byStudent[$maHV] ?? []);
                for ($k = 0; $k < count($order) && $have < $wanted && $total < $target; $k++) {
                    $maLop = $order[($i + $k + $round) % count($order)];
                    $class = $classes[$maLop];
                    if (in_array($maLop, $byStudent[$maHV] ?? [], true) || ($class['TrangThai'] ?? '') === 'Đã kết thúc') {
                        continue;
                    }
                    $cap = min(array_filter([(int) ($class['SiSoToiDa'] ?? 0), (int) ($rooms[$class['MaPhong']] ?? 0)]) ?: [0]);
                    if ($cap > 0 && ($counts[$maLop] ?? 0) >= $cap) {
                        continue;
                    }
                    if ($conflict($maHV, $class)) {
                        continue;
                    }
                    $id = (string) $nextId++;
                    $this->m->put('DangKy', $id, [
                        'MaDangKy' => $id,
                        'MaHV' => $maHV,
                        'MaLop' => $maLop,
                        'NgayDangKy' => Mongo::date(now()->subDays(8 + $this->rnd($maHV . $maLop . 'd', 70))),
                        'HocPhiLop' => $fee($maLop),
                        'HinhThucThanhToan' => 'Online',
                        'TrangThai' => 'Đang học',
                        'Demo' => true,
                    ]);
                    $counts[$maLop] = ($counts[$maLop] ?? 0) + 1;
                    $byStudent[$maHV][] = $maLop;
                    $busy[$maHV][] = [$daysOf($class), $class['GioBatDau'] ?? '', $class['GioKetThuc'] ?? ''];
                    $have++;
                    $total++;
                    $added++;
                }
            }
        }
        foreach (array_keys($byStudent) as $maHV) {
            $this->m->put('HocVien', $maHV, ['TrangThai' => 'Đang học']);
        }
        $log('Ghi danh: ' . $total . ' phiếu (' . $added . ' phiếu mới)');
        return $total;
    }

    /* --------------------------------------------------------------- Tài khoản */

    /** Vài đơn đăng ký khoá học mẫu để trang duyệt có dữ liệu ngay sau center:demo. */
    private function ensureCourseRegistrations(callable $log): int
    {
        $students = array_values(array_filter(array_map('strval', array_column(
            $this->m->rows('HocVien', ['TrangThai' => ['$ne' => 'Đã nghỉ']], ['sort' => ['MaHV' => 1], 'projection' => ['MaHV' => 1]]),
            'MaHV'
        ))));
        $courses = array_column($this->m->rows('KyNang', ['TrangThai' => 'Hoạt động'], ['sort' => ['MaKyNang' => 1]]), null, 'MaKyNang');
        $targets = ['KN01' => 2, 'KN02' => 1, 'KN03' => 2, 'KN04' => 1];
        $cursor = 0;
        $added = 0;
        foreach ($targets as $code => $wanted) {
            if (!isset($courses[$code])) {
                continue;
            }
            $have = $this->m->count('DangKyKhoaHoc', ['MaKyNang' => $code, 'TrangThai' => ['$in' => ['Chờ xếp lớp', 'Đã xếp lớp']]]);
            for ($i = $have; $i < $wanted && $cursor < count($students); $i++) {
                while ($cursor < count($students)) {
                    $maHV = $students[$cursor++];
                    if ($this->m->exists('DangKyKhoaHoc', ['MaHV' => $maHV, 'MaKyNang' => $code, 'TrangThai' => ['$in' => ['Chờ xếp lớp', 'Đã xếp lớp']]])) {
                        continue;
                    }
                    $classIds = array_values(array_filter(array_map('strval', $this->m->distinct('LopHoc', 'MaLop', ['MaKyNang' => $code]))));
                    if ($classIds && $this->m->exists('DangKy', ['MaHV' => $maHV, 'MaLop' => ['$in' => $classIds], 'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']]])) {
                        continue;
                    }
                    $id = $this->m->nextId('DangKyKhoaHoc', 'MaDangKyKhoa', 'DKKH', 3);
                    $this->m->put('DangKyKhoaHoc', $id, [
                        'MaDangKyKhoa' => $id,
                        'MaHV' => $maHV,
                        'MaKyNang' => $code,
                        'TrangThai' => 'Chờ xếp lớp',
                        'MaLop' => null,
                        'NgayDangKy' => Mongo::now(),
                        'GhiChu' => $this->pick(['Ca tối T2–T4', 'Ưu tiên cuối tuần', 'Ca sáng thứ Bảy', ''], $maHV . $code),
                        'PhanHoi' => '',
                        'NguoiXuLy' => '',
                        'XuLyLuc' => null,
                        'CapNhatLuc' => Mongo::now(),
                        'Demo' => true,
                    ]);
                    $added++;
                    break;
                }
            }
        }
        $admin = $this->m->one('TaiKhoan', ['TenDangNhap' => 'admin']);
        $adminId = (string) ($admin['MaNguoiDung'] ?? '');
        if ($adminId !== '' && !$this->m->exists('ThongBao', ['MaNguoiDung' => $adminId, 'TieuDe' => 'Học viên đăng ký khoá học', 'Demo' => true])) {
            $id = uniqid('TB');
            $this->m->put('ThongBao', $id, [
                'MaThongBao' => $id,
                'MaNguoiDung' => $adminId,
                'TieuDe' => 'Học viên đăng ký khoá học',
                'NoiDung' => $added . ' đơn đăng ký khoá học mới đang chờ xếp lớp.',
                'LienKet' => '/enrollment/requests?tt=' . urlencode('Chờ xếp lớp'),
                'Loai' => 'hocVu',
                'DaDoc' => false,
                'TaoLuc' => Mongo::now(),
                'Demo' => true,
            ]);
        }
        $log('Đơn đăng ký khoá học: +' . $added . ' (tổng ' . $this->m->count('DangKyKhoaHoc') . ')');
        return $this->m->count('DangKyKhoaHoc');
    }

    private function ensureAccounts(callable $log): int
    {
        $existing = array_map('strval', array_column($this->m->rows('TaiKhoan', [], ['projection' => ['TenDangNhap' => 1]]), 'TenDangNhap'));
        $demoHash = Hash::make('123');
        $created = 0;
        if (!in_array('admin', $existing, true)) {
            $admin = $this->m->one('NhanSu', ['LoaiNS' => 'Nhân viên']) ?? $this->m->one('NhanSu');
            $this->m->put('TaiKhoan', 'admin', [
                'TenDangNhap' => 'admin',
                'MatKhau' => Hash::make('admin123'),
                'Quyen' => 'Admin',
                'MaNguoiDung' => $admin['MaNS'] ?? 'NV01',
                'TenHienThi' => $admin['HoTen'] ?? 'Quản trị viên',
                'TrangThai' => 'Hoạt động',
            ]);
            $created++;
        }
        $make = function (string $username, string $role, string $personId, string $name) use (&$existing, &$created, $demoHash) {
            if (in_array($username, $existing, true)) {
                return;
            }
            $this->m->put('TaiKhoan', $username, [
                'TenDangNhap' => $username,
                'MatKhau' => $demoHash,
                'Quyen' => $role,
                'MaNguoiDung' => $personId,
                'TenHienThi' => $name,
                'TrangThai' => 'Hoạt động',
                'Demo' => true,
            ]);
            $existing[] = $username;
            $created++;
        };
        foreach ($this->m->rows('HocVien', ['Demo' => true]) as $student) {
            $make((string) $student['MaHV'], 'HocVien', (string) $student['MaHV'], (string) ($student['HoTen'] ?? $student['MaHV']));
        }
        foreach ($this->m->rows('NhanSu', ['LoaiNS' => 'Giáo viên', 'Demo' => true]) as $staff) {
            $make((string) $staff['MaNS'], 'GiaoVien', (string) $staff['MaNS'], (string) ($staff['HoTen'] ?? $staff['MaNS']));
        }
        $log('Tài khoản: tạo mới ' . $created . ' (mật khẩu demo: 123)');
        return $this->m->count('TaiKhoan');
    }

    /* ---------------------------------------------------------------- Học phí */

    /** Gắn các phiếu thu cũ (chưa có MaDangKy) vào phiếu ghi danh hợp lệ. */
    private function normalizePayments(callable $log): void
    {
        $fixed = 0;
        foreach ($this->m->rows('ThanhToan') as $payment) {
            $doc = [];
            if (empty($payment['MaDangKy'])) {
                $enroll = $this->m->one('DangKy', ['MaHV' => $payment['MaHV'] ?? '']) ?? $this->m->one('DangKy');
                if ($enroll) {
                    $doc['MaDangKy'] = (string) $enroll['MaDangKy'];
                }
            }
            if (empty($payment['HinhThuc'])) {
                $doc['HinhThuc'] = 'QR';
            }
            if (empty($payment['NgayDong'])) {
                $doc['NgayDong'] = Mongo::date(now()->subDays(20));
            }
            if ($doc) {
                $this->m->put('ThanhToan', (string) $payment['Id'], $doc);
                $fixed++;
            }
        }
        $log('Gắn lại ' . $fixed . ' phiếu thu cũ vào đăng ký');
    }

    private function ensurePayments(callable $log): int
    {
        $paid = [];
        foreach ($this->m->rows('ThanhToan') as $payment) {
            $key = (string) ($payment['MaDangKy'] ?? '');
            $paid[$key] = ($paid[$key] ?? 0) + (float) ($payment['SoTienDong'] ?? 0);
        }
        $nextId = $this->m->nextNumber('ThanhToan', 'Id');
        $nextGd = $this->m->nextNumber('GiaoDichTaiChinh', 'IdGD');
        $created = 0;
        foreach ($this->m->rows('DangKy', ['TrangThai' => ['$in' => ['Đang học', 'Bảo lưu', 'Đã hoàn thành']]]) as $enroll) {
            $fee = (float) ($enroll['HocPhiLop'] ?? 0);
            if ($fee <= 0) {
                continue;
            }
            $key = (string) $enroll['MaDangKy'];
            $already = $paid[$key] ?? 0;
            $ratios = [1, 1, 1, 0.6, 0.5, 0.35, 0];
            $ratio = ($enroll['TrangThai'] ?? '') === 'Đã hoàn thành' ? 1 : $ratios[$this->rnd($key . 'r', count($ratios))];
            $need = round($fee * $ratio - $already);
            if ($need <= 0) {
                continue;
            }
            $instalments = $need >= $fee ? 1 : 2;
            for ($i = 1; $i <= $instalments && $need > 0; $i++) {
                $amount = $i === $instalments ? $need : round($need / 2 / 1000) * 1000;
                if ($amount <= 0) {
                    continue;
                }
                $id = (string) $nextId++;
                $method = ['Tiền mặt', 'Chuyển khoản', 'QR', 'Thẻ'][$this->rnd($id . 'm', 4)];
                $date = now()->subDays(4 + $this->rnd($id . 'd', 70));
                $this->m->put('ThanhToan', $id, [
                    'Id' => $id,
                    'MaDangKy' => $key,
                    'MaHV' => (string) $enroll['MaHV'],
                    'SoTienDong' => (float) $amount,
                    'HinhThuc' => $method,
                    'NgayDong' => Mongo::date($date),
                    'GhiChu' => 'Học phí lớp ' . $enroll['MaLop'] . ' - đợt ' . $i,
                    'Demo' => true,
                ]);
                $gdId = 'GD' . str_pad((string) $nextGd++, 3, '0', STR_PAD_LEFT);
                $this->m->put('GiaoDichTaiChinh', $gdId, [
                    'IdGD' => $gdId,
                    'LoaiGD' => 'Thu',
                    'MaDoiTuong' => (string) $enroll['MaHV'],
                    'SoTien' => (float) $amount,
                    'NgayGD' => Mongo::date($date),
                    'NoiDung' => 'Thu học phí phiếu ' . $id . ' (' . $enroll['MaLop'] . ')',
                    'PhuongThuc' => $method,
                    'Demo' => true,
                ]);
                $need -= $amount;
                $created++;
            }
        }
        $log('Phiếu thu: tạo mới ' . $created . ' (kèm bút toán sổ quỹ)');
        return $this->m->count('ThanhToan');
    }

    /* -------------------------------------------------------------- Điểm danh */

    private function sessionsOf(array $class, int $weeks): array
    {
        $days = array_map('intval', (array) ($class['ThuTrongTuan'] ?? []));
        if (!$days) {
            return [];
        }
        $start = Display::toDate($class['NgayBatDau'] ?? null) ?: now()->subWeeks($weeks);
        $end = Display::toDate($class['NgayKetThuc'] ?? null) ?: now();
        $from = $start->copy()->startOfDay();
        $recent = now()->subWeeks($weeks)->startOfDay();
        if ($recent->gt($from)) {
            $from = $recent;
        }
        $stop = $end->copy()->startOfDay()->min(now()->copy()->startOfDay());
        $dates = [];
        for ($cursor = $from->copy(); $cursor <= $stop; $cursor->addDay()) {
            if (in_array(Display::weekdayOf($cursor), $days, true)) {
                $dates[] = $cursor->format('Y-m-d');
            }
        }
        return $dates;
    }

    private function ensureAttendance(int $classCount, callable $log): int
    {
        $classes = $this->m->rows('LopHoc', ['TrangThai' => ['$in' => ['Đang học', 'Đã kết thúc']]], ['sort' => ['MaLop' => 1]]);
        $classIds = array_column($classes, 'MaLop');
        $existing = [];
        if ($classIds) {
            foreach ($this->m->rows('DiemDanh', ['MaLop' => ['$in' => $classIds]], ['projection' => ['MaLop' => 1, 'MaHV' => 1, 'NgayDiemDanh' => 1]]) as $row) {
                $existing[$row['MaLop'] . '|' . $row['MaHV'] . '|' . Display::date($row['NgayDiemDanh'], 'Y-m-d')] = true;
            }
        }
        $reasons = ['Ốm', 'Bận việc gia đình', 'Đi thi học kỳ', 'Xin phép nghỉ', 'Trời mưa lớn'];
        $pending = [];
        foreach ($classes as $class) {
            $roster = array_map('strval', array_column($this->m->rows('DangKy', [
                'MaLop' => $class['MaLop'],
                'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']],
            ], ['projection' => ['MaHV' => 1]]), 'MaHV'));
            if (!$roster) {
                continue;
            }
            foreach ($this->sessionsOf($class, 6) as $day) {
                foreach ($roster as $maHV) {
                    $key = $class['MaLop'] . '|' . $maHV . '|' . $day;
                    if (isset($existing[$key])) {
                        continue;
                    }
                    $present = $this->rnd($key . 'p', 100) < 88;
                    $pending[$key] = [
                        'row' => [
                            'ma_lop' => $class['MaLop'],
                            'ma_hv' => $maHV,
                            'ngay_diem_danh' => $day,
                            'co_mat' => $present,
                            'ly_do' => $present ? '' : $this->pick($reasons, $key . 'r'),
                        ],
                        'mirror' => [
                            'MaLop' => $class['MaLop'],
                            'MaHV' => $maHV,
                            'NgayDiemDanh' => Mongo::date($day),
                            'CoMat' => $present ? 1 : 0,
                            'LyDo' => $present ? '' : $this->pick($reasons, $key . 'r'),
                        ],
                    ];
                }
            }
        }
        if ($pending) {
            try {
                foreach (array_chunk(array_column($pending, 'row'), 60) as $chunk) {
                    $this->w->saveAttendance($chunk);
                }
            } catch (\Throwable $e) {
                $log('Cảnh báo: chưa ghi được Cassandra (' . mb_substr($e->getMessage(), 0, 120) . ')');
            }
            foreach ($pending as $key => $item) {
                $this->m->put('DiemDanh', $key, $item['mirror'] + ['Demo' => true, 'CapNhatLuc' => Mongo::now()]);
            }
        }
        $log('Điểm danh: ' . count($pending) . ' bản ghi mới trên ' . count($classes) . ' lớp');
        return count($pending);
    }

    /* ------------------------------------------------------------------- Điểm */

    private function score(string $seed): float
    {
        return round(4 + $this->rnd($seed, 60) / 10, 1);
    }

    private function ensureGrades(int $classCount, callable $log): int
    {
        $classes = array_column($this->m->rows('LopHoc', ['TrangThai' => ['$in' => ['Đang học', 'Đã kết thúc']]]), null, 'MaLop');
        $existing = [];
        foreach ($this->m->rows('Diem', [], ['projection' => ['MaLop' => 1, 'MaHV' => 1]]) as $row) {
            $existing[$row['MaLop'] . '|' . $row['MaHV']] = true;
        }
        $rows = [];
        if ($classes) {
            foreach ($this->m->rows('DangKy', [
                'MaLop' => ['$in' => array_keys($classes)],
                'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu', 'Đã hoàn thành']],
            ]) as $enroll) {
                $maLop = (string) $enroll['MaLop'];
                $maHV = (string) $enroll['MaHV'];
                $key = $maLop . '|' . $maHV;
                if (isset($existing[$key]) || $this->rnd($key . 'g', 100) >= 75) {
                    continue;
                }
                $scores = [
                    'diem_15p1' => $this->score($key . '1'),
                    'diem_15p2' => $this->score($key . '2'),
                    'diem_giua_ky' => $this->score($key . '3'),
                    'diem_cuoi_ky' => $this->score($key . '4'),
                ];
                $rows[] = ['ma_lop' => $maLop, 'ma_hv' => $maHV] + $scores + [
                    'diem_tong_ket' => round(($scores['diem_15p1'] + $scores['diem_15p2'] + $scores['diem_giua_ky'] + 3 * $scores['diem_cuoi_ky']) / 6, 2),
                    'ghi_chu' => '',
                ];
            }
        }
        if ($rows) {
            try {
                foreach (array_chunk($rows, 40) as $chunk) {
                    $this->w->saveGrades($chunk);
                }
            } catch (\Throwable $e) {
                $log('Cảnh báo: chưa ghi được điểm vào Cassandra (' . mb_substr($e->getMessage(), 0, 120) . ')');
            }
            foreach ($rows as $row) {
                $this->m->put('Diem', $row['ma_lop'] . '|' . $row['ma_hv'], [
                    'MaLop' => $row['ma_lop'],
                    'MaHV' => $row['ma_hv'],
                    'Diem15p1' => $row['diem_15p1'],
                    'Diem15p2' => $row['diem_15p2'],
                    'DiemGiuaKy' => $row['diem_giua_ky'],
                    'DiemCuoiKy' => $row['diem_cuoi_ky'],
                    'DiemTongKet' => $row['diem_tong_ket'],
                    'XepLoai' => Display::rank($row['diem_tong_ket']),
                    'GhiChu' => '',
                    'Demo' => true,
                    'CapNhatLuc' => Mongo::now(),
                ]);
            }
        }
        $log('Kết quả học tập: ' . count($rows) . ' dòng điểm mới');
        return count($rows);
    }

    /* ------------------------------------------------------------------- Neo4j */

    private function syncGraph(callable $log): int
    {
        $batches = 0;
        // Vai trò trợ giảng đã bị loại bỏ: dọn quan hệ cũ trước khi đồng bộ
        try {
            $this->g->query('MATCH ()-[r:HO_TRO|HO_TRO_BUOI]->() DELETE r');
            $batches++;
        } catch (\Throwable $e) {
            $log('Neo4j lỗi dọn quan hệ trợ giảng: ' . mb_substr($e->getMessage(), 0, 120));
        }
        $labels = [
            'HocVien' => ['MaHV', 'HoTen'],
            'NhanSu' => ['MaNS', 'HoTen'],
            'KyNang' => ['MaKyNang', 'TenKyNang'],
            'PhongHoc' => ['MaPhong', 'TenPhong'],
            'LopHoc' => ['MaLop', 'TenLop'],
        ];
        foreach ($labels as $label => [$key, $nameField]) {
            $prop = lcfirst($key);
            $rows = array_map(fn ($row) => [
                'id' => (string) $row[$key],
                'props' => ['ten' => (string) ($row[$nameField] ?? ''), 'trangThai' => (string) ($row['TrangThai'] ?? '')],
            ], $this->m->rows($label, [], ['projection' => [$key => 1, $nameField => 1, 'TrangThai' => 1]]));
            try {
                $this->g->query("UNWIND \$rows AS row MERGE (n:{$label} {{$prop}: row.id}) SET n += row.props", ['rows' => $rows]);
                $batches++;
            } catch (\Throwable $e) {
                $log('Neo4j lỗi khi nạp ' . $label . ': ' . mb_substr($e->getMessage(), 0, 120));
            }
        }
        $rel = function (string $type, string $from, string $fromKey, string $to, string $toKey, array $pairs) use (&$batches, $log) {
            if (!$pairs) {
                return;
            }
            $fk = lcfirst($fromKey);
            $tk = lcfirst($toKey);
            $pairs = array_map(fn ($pair) => ['a' => $pair['a'], 'b' => $pair['b'], 'props' => (object) ($pair['props'] ?: [])], $pairs);
            try {
                $this->g->query(
                    "UNWIND \$rows AS row MATCH (a:{$from} {{$fk}: row.a}), (b:{$to} {{$tk}: row.b}) MERGE (a)-[r:{$type}]->(b) SET r += row.props",
                    ['rows' => $pairs]
                );
                $batches++;
            } catch (\Throwable $e) {
                $log('Neo4j lỗi quan hệ ' . $type . ': ' . mb_substr($e->getMessage(), 0, 120));
            }
        };
        $classes = array_column($this->m->rows('LopHoc'), null, 'MaLop');
        $rel('CO_LOP', 'LopHoc', 'MaLop', 'KyNang', 'MaKyNang', array_values(array_map(
            fn ($c) => ['a' => (string) $c['MaLop'], 'b' => (string) $c['MaKyNang'], 'props' => []],
            array_filter($classes, fn ($c) => !empty($c['MaKyNang']))
        )));
        $rel('SU_DUNG', 'LopHoc', 'MaLop', 'PhongHoc', 'MaPhong', array_values(array_map(
            fn ($c) => ['a' => (string) $c['MaLop'], 'b' => (string) $c['MaPhong'], 'props' => []],
            array_filter($classes, fn ($c) => !empty($c['MaPhong']))
        )));
        $rel('PHU_TRACH', 'NhanSu', 'MaNS', 'LopHoc', 'MaLop', array_values(array_map(
            fn ($c) => ['a' => (string) $c['MaGiaoVien'], 'b' => (string) $c['MaLop'], 'props' => []],
            array_filter($classes, fn ($c) => !empty($c['MaGiaoVien']))
        )));
        $rel('DANG_KY', 'HocVien', 'MaHV', 'LopHoc', 'MaLop', array_map(
            fn ($e) => ['a' => (string) $e['MaHV'], 'b' => (string) $e['MaLop'], 'props' => [
                'maDangKy' => (string) $e['MaDangKy'],
                'trangThai' => (string) ($e['TrangThai'] ?? ''),
            ]],
            $this->m->rows('DangKy')
        ));
        $rel('CO_KET_QUA', 'HocVien', 'MaHV', 'LopHoc', 'MaLop', array_map(
            fn ($g) => ['a' => (string) $g['MaHV'], 'b' => (string) $g['MaLop'], 'props' => [
                'diemTongKet' => (float) ($g['DiemTongKet'] ?? 0),
            ]],
            $this->m->rows('Diem')
        ));
        $log('Neo4j: đồng bộ ' . $batches . ' batch node/edge');
        return $batches;
    }
}
