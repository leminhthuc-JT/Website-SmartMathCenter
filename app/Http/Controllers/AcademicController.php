<?php
namespace App\Http\Controllers;

use App\Repositories\Mongo;
use App\Services\Center;
use App\Support\Display;
use Illuminate\Http\Request;

class AcademicController extends Controller
{
    public function attendance(Request $request)
    {
        $center = app(Center::class);
        if ($center->role() === 'HocVien') {
            return $this->myAttendance($center);
        }
        $sessionId = trim((string) $request->query('session', ''));
        $session = $sessionId !== '' ? $center->findSession($sessionId) : null;
        $dateQuery = (string) $request->query('date', '');
        $dateHint = $session ? Display::date($session['Ngay'] ?? null, 'Y-m-d') : $dateQuery;
        // Mặc định xem hôm nay để giáo viên dạy thay vẫn thấy lớp được phân công.
        $dateHint = $dateHint !== '' ? $dateHint : now()->format('Y-m-d');
        $classes = $center->attendanceClasses($dateHint);
        $classId = (string) $request->query('class', $session['MaLop'] ?? ($classes[0]['MaLop'] ?? ''));
        $class = null;
        foreach ($classes as $row) {
            if ((string) $row['MaLop'] === $classId) {
                $class = $row;
            }
        }
        if ($classId !== '' && !$class) {
            abort(403, 'Bạn không phụ trách lớp ' . $classId);
        }
        if ($session && (string) ($session['MaLop'] ?? '') !== $classId) {
            $session = null;
            $sessionId = '';
        }
        $sessionOptions = $class ? $center->sessionsOfClass($classId, 16) : [];
        $sessions = $class ? array_reverse($center->sessions($class, 16)) : [];
        $date = $session
            ? Display::date($session['Ngay'] ?? null, 'Y-m-d')
            : ($dateQuery !== '' ? $dateQuery : $dateHint);
        if (!$session) {
            foreach ($sessionOptions as $option) {
                if (Display::date($option['Ngay'] ?? null, 'Y-m-d') === $date) {
                    $session = $option;
                    $sessionId = (string) $option['MaBuoi'];
                    break;
                }
            }
        }
        $roster = $class ? $center->roster($classId) : [];
        $entries = [];
        $error = null;
        if ($class) {
            try {
                foreach ($center->w->attendanceOfClass($classId, $date) as $row) {
                    $entries[$row['ma_hv']] = $row;
                }
            } catch (\Throwable) {
                $error = 'Hệ thống dữ liệu tạm thời không phản hồi — đang hiển thị bản ghi lưu gần nhất.';
            }
            if (!$entries) {
                foreach ($center->m->rows('DiemDanh', ['MaLop' => $classId, 'NgayDiemDanh' => Mongo::date($date)]) as $row) {
                    $entries[(string) $row['MaHV']] = [
                        'ma_hv' => (string) $row['MaHV'],
                        'co_mat' => (bool) ($row['CoMat'] ?? 0),
                        'ly_do' => (string) ($row['LyDo'] ?? ''),
                    ];
                }
            }
        }
        $todaySession = false;
        if ($class) {
            try {
                $todayRows = $center->m->rows('BuoiHoc', [
                    'MaLop' => $classId,
                    'Ngay' => Mongo::date(now()->format('Y-m-d')),
                ]);
                $todaySession = $todayRows
                    ? count(array_filter($todayRows, fn ($row) => ($row['TrangThai'] ?? '') !== 'Đã huỷ')) > 0
                    : in_array(Display::weekdayOf(now()), array_map('intval', (array) ($class['ThuTrongTuan'] ?? [])), true);
            } catch (\Throwable) {
                $todaySession = in_array(Display::weekdayOf(now()), array_map('intval', (array) ($class['ThuTrongTuan'] ?? [])), true);
            }
        }
        return view('academic.attendance', [
            'classes' => $classes,
            'class' => $class,
            'classId' => $classId,
            'sessions' => $sessions,
            'sessionOptions' => $sessionOptions,
            'sessionId' => $sessionId,
            'session' => $session,
            'date' => $date,
            'roster' => $roster,
            'entries' => $entries,
            'todaySession' => $todaySession,
            'canEdit' => $class ? $center->canAttendance($classId, $date) : false,
            'error' => $error,
            'title' => 'Điểm danh',
        ]);
    }

    public function attendanceSave(Request $request)
    {
        $data = $request->validate([
            'class' => 'required|string|max:20',
            'date' => 'required|date',
            'session' => 'nullable|string|max:60',
        ]);
        $result = app(Center::class)->saveAttendance(
            $data['class'],
            $data['date'],
            (array) $request->input('entries', []),
            $data['session'] ?? null
        );
        $back = '/academic/attendance?class=' . urlencode($data['class']) . '&date=' . urlencode($data['date']);
        if (!empty($data['session'])) {
            $back .= '&session=' . urlencode($data['session']);
        }
        return redirect($back)->with($result['ok'] ? 'message' : 'error', $result['message']);
    }

    public function grades(Request $request)
    {
        $center = app(Center::class);
        if ($center->role() === 'HocVien') {
            return $this->myGrades($center);
        }
        $classes = $center->classes();
        $classId = (string) $request->query('class', $classes[0]['MaLop'] ?? '');
        $class = null;
        foreach ($classes as $row) {
            if ((string) $row['MaLop'] === $classId) {
                $class = $row;
            }
        }
        if ($classId !== '' && !$class) {
            abort(403, 'Bạn không phụ trách lớp ' . $classId);
        }
        $roster = $class ? $center->roster($classId) : [];
        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $roster = array_values(array_filter($roster, fn ($student) => mb_stripos((string) $student['MaHV'], $q) !== false
                || mb_stripos((string) $student['HoTen'], $q) !== false));
        }
        $grades = [];
        $error = null;
        if ($class) {
            try {
                foreach ($center->w->gradesOfClass($classId) as $row) {
                    $grades[$row['ma_hv']] = $row;
                }
            } catch (\Throwable) {
                $error = 'Hệ thống dữ liệu tạm thời không phản hồi — đang hiển thị bản ghi lưu gần nhất.';
            }
            if (!$grades) {
                foreach ($center->m->rows('Diem', ['MaLop' => $classId]) as $row) {
                    $grades[(string) $row['MaHV']] = [
                        'ma_hv' => (string) $row['MaHV'],
                        'diem_15p1' => $row['Diem15p1'] ?? null,
                        'diem_15p2' => $row['Diem15p2'] ?? null,
                        'diem_giua_ky' => $row['DiemGiuaKy'] ?? null,
                        'diem_cuoi_ky' => $row['DiemCuoiKy'] ?? null,
                        'diem_tong_ket' => $row['DiemTongKet'] ?? null,
                        'ghi_chu' => $row['GhiChu'] ?? '',
                    ];
                }
            }
        }
        $scores = array_values(array_filter(array_map(fn ($g) => $g['diem_tong_ket'] ?? null, $grades)));
        $distribution = [];
        foreach ($scores as $score) {
            $rank = Display::rank($score);
            $distribution[$rank] = ($distribution[$rank] ?? 0) + 1;
        }
        $locked = $class && in_array($class['TrangThai'] ?? '', ['Đã kết thúc', 'Tạm dừng'], true);
        return view('academic.grades', [
            'classes' => $classes,
            'class' => $class,
            'classId' => $classId,
            'roster' => $roster,
            'q' => $q,
            'grades' => $grades,
            'stats' => [
                'avg' => $center->avg($scores),
                'graded' => count($grades),
                'total' => count($roster),
                'max' => $scores ? max($scores) : null,
                'min' => $scores ? min($scores) : null,
            ],
            'distribution' => $distribution,
            'locked' => $locked,
            'canEdit' => $class && !$locked && $center->canGrade($classId),
            'error' => $error,
            'title' => 'Kết quả học tập',
        ]);
    }

    public function gradesSave(Request $request)
    {
        $data = $request->validate([
            'class' => 'required|string|max:20',
            'entries' => 'required|array',
        ]);
        $result = app(Center::class)->saveGrades($data['class'], (array) $request->input('entries', []));
        return redirect('/academic/grades?class=' . urlencode($data['class']))
            ->with($result['ok'] ? 'message' : 'error', $result['message']);
    }

    /** Lịch sử học vụ: học bạ học viên hoặc lịch sử lớp theo phạm vi vai trò. */
    public function history(Request $request)
    {
        $center = app(Center::class);
        $data = $center->academicHistory([
            'student' => (string) $request->query('student', ''),
            'class' => (string) $request->query('class', ''),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ]);
        $student = $data['student'] ?? null;
        return view('academic.history', $data + [
            'title' => $student
                ? 'Lịch sử học vụ · ' . ($student['HoTen'] ?? $student['MaHV'] ?? '')
                : 'Lịch sử học vụ',
        ]);
    }

    /** Thời khoá biểu tuần: Admin xem toàn trung tâm, GV/HV chỉ xem lớp của mình. */
    public function schedule(Request $request)
    {
        $center = app(Center::class);
        $week = (string) $request->query('week', '');
        $classes = $center->classes();
        $plan = $center->weekSchedule($classes, $week !== '' ? $week : null);
        return view('academic.schedule', [
            'plan' => $plan,
            'classes' => $classes,
            'week' => $plan['start'],
            'title' => match ($center->role()) {
                'Admin' => 'Thời khoá biểu tuần',
                'GiaoVien' => 'Lịch dạy của tôi',
                default => 'Lịch học của tôi',
            },
        ]);
    }

    private function myAttendance(Center $center)
    {
        $me = $center->myId();
        $rows = [];
        $error = null;
        try {
            $rows = $center->w->attendanceOfStudent($me);
        } catch (\Throwable) {
            $error = 'Hệ thống dữ liệu tạm thời không phản hồi — đang hiển thị bản ghi lưu gần nhất.';
        }
        if (!$rows) {
            foreach ($center->m->rows('DiemDanh', ['MaHV' => $me], ['sort' => ['NgayDiemDanh' => -1]]) as $row) {
                $rows[] = [
                    'ma_lop' => $row['MaLop'],
                    'ma_hv' => $row['MaHV'],
                    'ngay_diem_danh' => Display::date($row['NgayDiemDanh'], 'Y-m-d'),
                    'co_mat' => (bool) ($row['CoMat'] ?? 0),
                    'ly_do' => (string) ($row['LyDo'] ?? ''),
                ];
            }
        }
        usort($rows, fn ($a, $b) => strcmp((string) $b['ngay_diem_danh'], (string) $a['ngay_diem_danh']));
        $classes = array_column($center->classes(), null, 'MaLop');
        $perClass = [];
        foreach ($rows as $row) {
            $maLop = (string) $row['ma_lop'];
            $stat = $perClass[$maLop] ?? ['total' => 0, 'present' => 0];
            $stat['total']++;
            $stat['present'] += $row['co_mat'] ? 1 : 0;
            $perClass[$maLop] = $stat;
        }
        return view('academic.attendance', [
            'classes' => array_values($classes),
            'history' => $rows,
            'perClass' => $perClass,
            'classNames' => array_map(fn ($c) => $c['TenLop'] ?? $c['MaLop'], $classes),
            'error' => $error,
            'readOnly' => true,
            'title' => 'Lịch sử điểm danh của tôi',
        ]);
    }

    private function myGrades(Center $center)
    {
        $me = $center->myId();
        $grades = [];
        try {
            foreach ($center->w->gradesOfStudent($me) as $row) {
                $grades[(string) $row['ma_lop']] = $row;
            }
        } catch (\Throwable) {
        }
        if (!$grades) {
            foreach ($center->m->rows('Diem', ['MaHV' => $me]) as $row) {
                $grades[(string) $row['MaLop']] = [
                    'ma_lop' => (string) $row['MaLop'],
                    'diem_15p1' => $row['Diem15p1'] ?? null,
                    'diem_15p2' => $row['Diem15p2'] ?? null,
                    'diem_giua_ky' => $row['DiemGiuaKy'] ?? null,
                    'diem_cuoi_ky' => $row['DiemCuoiKy'] ?? null,
                    'diem_tong_ket' => $row['DiemTongKet'] ?? null,
                    'ghi_chu' => $row['GhiChu'] ?? '',
                ];
            }
        }
        $classes = $center->classes();
        $rows = [];
        $scores = [];
        foreach ($classes as $class) {
            $grade = $grades[(string) $class['MaLop']] ?? null;
            if ($grade) {
                $scores[] = (float) $grade['diem_tong_ket'];
            }
            $rows[] = [
                'class' => $class,
                'teacher' => $center->m->one('NhanSu', ['MaNS' => $class['MaGiaoVien'] ?? '']) ?? [],
                'grade' => $grade,
            ];
        }
        $avg = $scores ? round(array_sum($scores) / count($scores), 2) : null;
        return view('academic.grades', [
            'classes' => $classes,
            'rows' => $rows,
            'stats' => ['avg' => $avg, 'graded' => count($scores), 'total' => count($classes), 'max' => $scores ? max($scores) : null, 'min' => $scores ? min($scores) : null],
            'readOnly' => true,
            'hasGrades' => count($scores) > 0,
            'title' => 'Kết quả học tập của tôi',
        ]);
    }
}
