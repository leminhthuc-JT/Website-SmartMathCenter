<?php

namespace App\Http\Controllers;

use App\Services\Center;
use App\Support\Display;
use Illuminate\Http\Request;
use MongoDB\BSON\Regex;

/**
 * Danh mục khoá học cho học viên tự đăng ký + hàng đợi duyệt của quản trị viên.
 * Đơn đăng ký nằm ở collection riêng (DangKyKhoaHoc) nên chưa chiếm chỗ;
 * khi quản trị viên xếp lớp mới gọi Center::enroll() để tạo phiếu DangKy thật.
 */
class CourseController extends Controller
{
    public function index(Request $request)
    {
        $center = app(Center::class);
        $role = $center->role();
        $q = trim((string) $request->query('q', ''));
        $format = (string) $request->query('hinhthuc', '');

        $filter = ['TrangThai' => 'Hoạt động'];
        $and = [];
        if ($q !== '') {
            $like = new Regex(preg_quote($q, '/'), 'i');
            $and[] = ['$or' => [['MaKyNang' => $like], ['TenKyNang' => $like], ['ChuyenNganh' => $like]]];
        }
        if (in_array($format, ['Offline', 'Online', 'Hybrid'], true)) {
            $and[] = ['HinhThuc' => $format];
        }
        if ($and) {
            $filter = ['$and' => array_merge([$filter], $and)];
        }
        $courses = $center->m->rows('KyNang', $filter, ['sort' => ['TenKyNang' => 1, 'MaKyNang' => 1]]);
        $courseIds = array_column($courses, 'MaKyNang');
        $classes = $this->decorateClasses($courseIds ? $center->m->rows('LopHoc', [
            'MaKyNang' => ['$in' => $courseIds],
            'TrangThai' => ['$in' => ['Đang tuyển sinh', 'Đang học']],
        ], ['sort' => ['MaLop' => 1]]) : [], $center);
        $classesByCourse = [];
        foreach ($classes as $class) {
            $classesByCourse[(string) $class['MaKyNang']][] = $class;
        }

        $myRegs = [];
        $activeRegs = [];
        $studying = [];
        if ($role === 'HocVien') {
            $myRegs = $center->courseRegistrations(['MaHV' => (string) $center->myId()], 100);
            foreach ($myRegs as $reg) {
                $code = (string) ($reg['MaKyNang'] ?? '');
                if (in_array($reg['TrangThai'] ?? '', ['Chờ xếp lớp', 'Đã xếp lớp'], true) && !isset($activeRegs[$code])) {
                    $activeRegs[$code] = $reg;
                }
            }
            foreach ($center->classesByIds(array_column($center->m->rows('DangKy', [
                'MaHV' => (string) $center->myId(),
                'TrangThai' => ['$in' => ['Đang học', 'Bảo lưu']],
            ]), 'MaLop')) as $class) {
                $studying[(string) ($class['MaKyNang'] ?? '')] ??= (string) ($class['MaLop'] ?? '');
            }
        }
        $pending = $center->isAdmin() ? $center->pendingCourseCounts() : [];

        foreach ($courses as $i => $course) {
            $code = (string) $course['MaKyNang'];
            $open = $classesByCourse[$code] ?? [];
            $courses[$i]['HocPhi'] = (float) ($course['DonGia'] ?? 0) * (int) ($course['SoBuoi'] ?? 0);
            $courses[$i]['LopMo'] = count($open);
            $courses[$i]['ChoCon'] = array_sum(array_map(fn ($c) => (int) ($c['ConCho'] ?? 0), $open));
            $courses[$i]['KhaiGiang'] = '';
            $earliest = null;
            foreach ($open as $class) {
                $date = Display::toDate($class['NgayBatDau'] ?? null);
                if ($date && ($earliest === null || $date->lt($earliest))) {
                    $earliest = $date;
                }
            }
            if ($earliest) {
                $courses[$i]['KhaiGiang'] = $earliest->format('d/m/Y');
            }
            $courses[$i]['ChoXuLy'] = (int) ($pending[$code] ?? 0);
        }

        return view('courses.index', [
            'q' => $q,
            'format' => $format,
            'courses' => $courses,
            'classesByCourse' => $classesByCourse,
            'myRegs' => $myRegs,
            'activeRegs' => $activeRegs,
            'studying' => $studying,
            'pendingPulse' => array_sum($pending),
            'role' => $role,
            'title' => 'Khóa học',
        ]);
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'MaKyNang' => 'required|string|max:20',
            'GhiChu' => 'nullable|string|max:300',
        ], [], ['MaKyNang' => 'Khóa học', 'GhiChu' => 'Nguyện vọng']);

        $center = app(Center::class);
        $result = $center->registerCourse((string) $center->myId(), $data['MaKyNang'], (string) ($data['GhiChu'] ?? ''));
        return redirect('/courses')->with($result['ok'] ? 'message' : 'error', $result['message']);
    }

    public function cancel(Request $request)
    {
        $data = $request->validate(['id' => 'required|string|max:30'], [], ['id' => 'Mã đơn']);
        $result = app(Center::class)->cancelCourseRegistration($data['id']);
        return redirect('/courses')->with($result['ok'] ? 'message' : 'error', $result['message']);
    }

    public function requests(Request $request)
    {
        $center = app(Center::class);
        abort_unless($center->isAdmin(), 403, 'Chỉ quản trị viên được duyệt đơn đăng ký khoá');

        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('tt', '');
        if (!in_array($status, Center::COURSE_REG_STATUSES, true)) {
            $status = '';
        }
        $conditions = [];
        if ($status !== '') {
            $conditions[] = ['TrangThai' => $status];
        }
        if ($q !== '') {
            $like = new Regex(preg_quote($q, '/'), 'i');
            $conditions[] = ['$or' => [['MaHV' => $like], ['HoTen' => $like], ['MaKyNang' => $like], ['MaDangKyKhoa' => $like]]];
        }
        $rows = $center->courseRegistrations($conditions ? (count($conditions) === 1 ? $conditions[0] : ['$and' => $conditions]) : [], 300);

        $counts = [];
        foreach ($center->m->agg('DangKyKhoaHoc', [['$group' => ['_id' => '$TrangThai', 'n' => ['$sum' => 1]]]]) as $row) {
            $counts[(string) $row['_id']] = (int) $row['n'];
        }
        $courseIds = array_values(array_unique(array_merge(
            array_map('strval', array_column($rows, 'MaKyNang')),
            array_map('strval', array_keys($center->pendingCourseCounts()))
        )));
        $courses = $courseIds ? $center->m->rows('KyNang', ['MaKyNang' => ['$in' => $courseIds]], ['sort' => ['TenKyNang' => 1]]) : [];
        $classes = $this->decorateClasses($courseIds ? $center->m->rows('LopHoc', [
            'MaKyNang' => ['$in' => $courseIds],
            'TrangThai' => ['$in' => ['Đang tuyển sinh', 'Đang học']],
        ], ['sort' => ['MaLop' => 1]]) : [], $center);

        $classesByCourse = [];
        foreach ($classes as $class) {
            $classesByCourse[(string) $class['MaKyNang']][] = $class;
        }
        $pendingByCourse = [];
        foreach ($rows as $row) {
            if (($row['TrangThai'] ?? '') === 'Chờ xếp lớp') {
                $pendingByCourse[(string) $row['MaKyNang']][] = $row;
            }
        }
        $coursesById = array_column($courses, null, 'MaKyNang');
        $queue = [];
        foreach ($pendingByCourse as $code => $regs) {
            $queue[] = [
                'course' => $coursesById[$code] ?? ['MaKyNang' => $code, 'TenKyNang' => $code],
                'regs' => $regs,
                'classes' => $classesByCourse[$code] ?? [],
            ];
        }

        return view('courses.requests', [
            'q' => $q,
            'status' => $status,
            'statuses' => Center::COURSE_REG_STATUSES,
            'rows' => $rows,
            'queue' => $queue,
            'courses' => $courses,
            'classOptions' => $classes,
            'stats' => [
                'pending' => $counts['Chờ xếp lớp'] ?? 0,
                'assigned' => $counts['Đã xếp lớp'] ?? 0,
                'rejected' => $counts['Từ chối'] ?? 0,
                'cancelled' => $counts['Đã huỷ'] ?? 0,
                'total' => array_sum($counts),
            ],
            'title' => 'Đơn đăng ký khoá học',
        ]);
    }

    public function reject(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|string|max:30',
            'lyDo' => 'nullable|string|max:300',
        ], [], ['id' => 'Mã đơn', 'lyDo' => 'Lý do']);
        $result = app(Center::class)->rejectCourseRegistration($data['id'], (string) ($data['lyDo'] ?? ''));
        return back()->with($result['ok'] ? 'message' : 'error', $result['message']);
    }

    public function assign(Request $request)
    {
        $data = $request->validate([
            'MaLop' => 'required|string|max:20',
            'ids' => 'required|array|max:100',
            'ids.*' => 'string|max:30',
        ], [], ['MaLop' => 'Lớp học', 'ids' => 'Danh sách đơn']);

        $result = app(Center::class)->assignRegistrationsToClass($data['ids'], (string) $data['MaLop']);
        $redirect = back()->with($result['ok'] ? 'message' : 'error', $result['message']);
        if (!empty($result['failed'])) {
            $redirect->withErrors(array_slice($result['failed'], 0, 10));
        }
        return $redirect;
    }

    public function notifySchedule(Request $request)
    {
        $data = $request->validate([
            'MaLop' => 'required|string|max:20',
            'GhiChu' => 'nullable|string|max:200',
        ], [], ['MaLop' => 'Lớp học', 'GhiChu' => 'Ghi chú']);

        $result = app(Center::class)->notifyCourseSchedule(
            (string) $data['MaLop'],
            $request->boolean('send_email'),
            (string) ($data['GhiChu'] ?? '')
        );
        return back()->with($result['ok'] ? 'message' : 'error', $result['message']);
    }

    private function decorateClasses(array $classes, Center $center): array
    {
        if (!$classes) {
            return [];
        }
        $seats = $center->seatCounts(array_column($classes, 'MaLop'));
        $rooms = array_column($center->m->rows('PhongHoc', [], ['projection' => ['MaPhong' => 1, 'SucChua' => 1]]), 'SucChua', 'MaPhong');
        $staff = array_column($center->m->rows('NhanSu', [], ['projection' => ['MaNS' => 1, 'HoTen' => 1]]), 'HoTen', 'MaNS');
        foreach ($classes as $i => $class) {
            $active = (int) ($seats[$class['MaLop']] ?? 0);
            $caps = array_filter([(int) ($class['SiSoToiDa'] ?? 0), (int) ($rooms[$class['MaPhong'] ?? ''] ?? 0)]);
            $cap = $caps ? min($caps) : 0;
            $classes[$i]['SiSo'] = $active;
            $classes[$i]['SucChua'] = $cap;
            $classes[$i]['ConCho'] = $cap > 0 ? max(0, $cap - $active) : null;
            $classes[$i]['GiaoVienTen'] = $staff[$class['MaGiaoVien'] ?? ''] ?? (string) ($class['MaGiaoVien'] ?? '');
            $classes[$i]['Thu'] = Display::schedule(
                (array) ($class['ThuTrongTuan'] ?? []),
                $class['GioBatDau'] ?? null,
                $class['GioKetThuc'] ?? null
            );
            $classes[$i]['NgayBatDauText'] = Display::date($class['NgayBatDau'] ?? null);
        }
        return $classes;
    }
}
