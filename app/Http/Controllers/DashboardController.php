<?php
namespace App\Http\Controllers;

use App\Repositories\Mongo;
use App\Services\Center;
use App\Support\Display;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $center = app(Center::class);
        $role = $center->role();
        $data = ['role' => $role, 'today' => now()];
        $error = null;
        try {
            $data += match ($role) {
                'Admin' => $this->admin($center),
                'GiaoVien' => $this->teacher($center),
                default => $this->student($center),
            };
        } catch (\Throwable $e) {
            $error = 'Không tải được số liệu: ' . $e->getMessage();
        }
        return view('dashboard.index', $data + ['error' => $error]);
    }

    private function admin(Center $center): array
    {
        $tuition = $center->tuition();
        return [
            'overview' => $center->overview(),
            'leaveStats' => $center->leaveStats(),
            'revenue' => $center->revenueByMonth(6),
            'attendance' => $center->attendanceRate(7),
            'topClasses' => $center->topClasses(6),
            'finance' => $center->financeSummary($tuition),
            'payments' => $center->payments([], 6),
            'failures' => $center->m->count('SyncLog', ['TrangThai' => 'Thất bại']),
            'pendingRegs' => $center->m->count('DangKyKhoaHoc', ['TrangThai' => 'Chờ xếp lớp']),
            'counters' => $center->k->counters(),
            'demo' => $center->m->one('DemoState', ['_id' => 'demo']),
        ];
    }

    private function teacher(Center $center): array
    {
        $today = now();
        $classes = $center->classes();
        $ownedIds = array_column($classes, 'MaLop');
        $todaySessions = [];
        try {
            // Đọc sổ BuoiHoc thật: bắt được buổi dạy thay/bù và loại buổi đã huỷ khỏi "hôm nay".
            foreach ($center->m->rows('BuoiHoc', [
                'Ngay' => Mongo::date($today->format('Y-m-d')),
                'MaGiaoVien' => (string) $center->myId(),
            ], ['sort' => ['GioBatDau' => 1]]) as $session) {
                $todaySessions[(string) ($session['MaLop'] ?? '')] = $session;
            }
        } catch (\Throwable) {
        }
        $activeToday = array_filter($todaySessions, fn ($s) => ($s['TrangThai'] ?? 'Dự kiến') !== 'Đã huỷ');
        $extraIds = array_values(array_diff(array_keys($activeToday), $ownedIds));
        if ($extraIds) {
            $classes = array_merge($classes, $center->m->rows('LopHoc', ['MaLop' => ['$in' => $extraIds]], ['sort' => ['MaLop' => 1]]));
        }
        $scheduledToday = function (array $class) use ($today): bool {
            if (in_array($class['TrangThai'] ?? '', ['Tạm dừng', 'Đã kết thúc'], true)) {
                return false;
            }
            $days = array_map('intval', (array) ($class['ThuTrongTuan'] ?? []));
            if (!in_array(Display::weekdayOf($today), $days, true)) {
                return false;
            }
            $start = Display::toDate($class['NgayBatDau'] ?? null);
            $finish = Display::toDate($class['NgayKetThuc'] ?? null);
            if ($start && $today->copy()->startOfDay()->lt($start->copy()->startOfDay())) {
                return false;
            }
            return !($finish && $today->copy()->endOfDay()->gt($finish->copy()->endOfDay()));
        };
        $rows = [];
        foreach ($classes as $class) {
            $classId = (string) ($class['MaLop'] ?? '');
            $roster = $center->roster($classId);
            $active = array_filter($roster, fn ($r) => in_array($r['TrangThaiDangKy'], ['Đang học', 'Bảo lưu'], true));
            $session = $todaySessions[$classId] ?? null;
            $isToday = $session
                ? (($session['TrangThai'] ?? 'Dự kiến') !== 'Đã huỷ')
                : $scheduledToday($class);
            $substitute = !in_array($classId, $ownedIds, true);
            $rows[] = [
                'class' => $class,
                'students' => count($active),
                'capacity' => (int) ($class['SiSoToiDa'] ?? 0),
                'today' => $isToday,
                'todaySession' => $session,
                'next' => $substitute
                    ? $center->nextTeachingSession($classId, (string) $center->myId())
                    : $center->nextSession($class),
                'avgScore' => $center->avg(array_column($roster, 'DiemTongKet')),
                'attendance' => $center->avg(array_column($roster, 'TyLe')),
                'main' => ($class['MaGiaoVien'] ?? '') === $center->myId(),
                'substitute' => !in_array($classId, $ownedIds, true),
            ];
        }
        usort($rows, fn ($a, $b) => ($b['today'] <=> $a['today']) ?: strcmp($a['class']['MaLop'], $b['class']['MaLop']));
        $classIds = array_column($classes, 'MaLop');
        $atRisk = [];
        if ($classIds) {
            foreach ($center->m->agg('DiemDanh', [
                ['$match' => ['MaLop' => ['$in' => $classIds]]],
                ['$group' => ['_id' => ['hv' => '$MaHV', 'lop' => '$MaLop'], 'total' => ['$sum' => 1], 'present' => ['$sum' => '$CoMat']]],
            ]) as $group) {
                $rate = $group['total'] > 0 ? $group['present'] * 100 / $group['total'] : 100;
                if ($rate < 80) {
                    $atRisk[] = [
                        'MaHV' => $group['_id']['hv'],
                        'MaLop' => $group['_id']['lop'],
                        'rate' => (int) round($rate),
                        'absent' => (int) ($group['total'] - $group['present']),
                    ];
                }
            }
        }
        usort($atRisk, fn ($a, $b) => $a['rate'] <=> $b['rate']);
        return [
            'classes' => $rows,
            'todayCount' => count(array_filter($rows, fn ($r) => $r['today'])),
            'atRisk' => array_slice($atRisk, 0, 8),
            'attendance' => $center->attendanceRate(7, $classIds),
            'students' => $classIds ? $center->m->count('HocVien', ['MaHV' => ['$in' => $center->m->distinct('DangKy', 'MaHV', ['MaLop' => ['$in' => $classIds]])]]) : 0,
            'graded' => $classIds ? $center->m->count('Diem', ['MaLop' => ['$in' => $classIds]]) : 0,
        ];
    }

    private function student(Center $center): array
    {
        $me = $center->myId();
        $classes = $center->classes();
        $grades = [];
        foreach ($center->m->rows('Diem', ['MaHV' => $me]) as $row) {
            $grades[$row['MaLop']] = $row;
        }
        $attendance = [];
        foreach ($center->m->agg('DiemDanh', [
            ['$match' => ['MaHV' => $me]],
            ['$group' => ['_id' => '$MaLop', 'total' => ['$sum' => 1], 'present' => ['$sum' => '$CoMat']]],
        ]) as $group) {
            $attendance[$group['_id']] = $group;
        }
        $rows = [];
        foreach ($classes as $class) {
            $stat = $attendance[$class['MaLop']] ?? ['total' => 0, 'present' => 0];
            $rows[] = [
                'class' => $class,
                'teacher' => $center->m->one('NhanSu', ['MaNS' => $class['MaGiaoVien'] ?? '']) ?? [],
                'room' => $center->m->one('PhongHoc', ['MaPhong' => $class['MaPhong'] ?? '']) ?? [],
                'skill' => $center->m->one('KyNang', ['MaKyNang' => $class['MaKyNang'] ?? '']) ?? [],
                'grade' => $grades[$class['MaLop']] ?? null,
                'rate' => $stat['total'] > 0 ? (int) round($stat['present'] * 100 / $stat['total']) : null,
                'sessions' => (int) $stat['total'],
                'present' => (int) $stat['present'],
                'next' => $center->nextSession($class),
            ];
        }
        $tuition = $center->tuition(['MaHV' => $me]);
        $scores = array_values(array_filter(array_map(fn ($g) => $g['DiemTongKet'] ?? null, $grades)));
        $avg = $scores ? array_sum($scores) / count($scores) : null;
        return [
            'rows' => $rows,
            'tuition' => $tuition,
            'finance' => $center->financeSummary($tuition),
            'avgScore' => $avg === null ? null : round($avg, 2),
            'rank' => $avg === null ? 'Chưa có điểm' : Display::rank($avg),
            'rankTone' => $avg === null ? 'muted' : Display::rankTone($avg),
            'payments' => $center->payments(['MaHV' => $me], 5),
            'attendance' => $center->attendanceRate(30, array_column($classes, 'MaLop')),
            'courseRegs' => $center->courseRegistrations(['MaHV' => $me], 8),
        ];
    }
}
