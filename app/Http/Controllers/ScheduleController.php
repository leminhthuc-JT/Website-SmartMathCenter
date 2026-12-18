<?php
namespace App\Http\Controllers;

use App\Services\Center;
use Illuminate\Http\Request;

/** Sổ buổi học: xem theo tuần, sinh buổi, đổi lịch, huỷ, dạy thay, dạy bù. */
class ScheduleController extends Controller
{
    public function index(Request $request)
    {
        $center = app(Center::class);
        $week = (string) $request->query('week', '');
        $plan = $center->weekSessions($week !== '' ? $week : null, $this->filters($center, $request));
        $classes = $center->isAdmin()
            ? $center->m->rows('LopHoc', [], ['sort' => ['MaLop' => 1]])
            : $center->classes();
        return view('schedule.index', [
            'plan' => $plan,
            'classes' => $classes,
            'teachers' => $center->isAdmin()
                ? $center->m->rows('NhanSu', ['LoaiNS' => 'Giáo viên', 'TrangThai' => 'Đang làm việc'], ['sort' => ['MaNS' => 1]])
                : [],
            'rooms' => $center->isAdmin()
                ? $center->m->rows('PhongHoc', [], ['sort' => ['MaPhong' => 1]])
                : [],
            'classFilter' => (string) $request->query('lop', ''),
            'teacherFilter' => (string) $request->query('gv', ''),
            'statusFilter' => (string) $request->query('tt', ''),
            'isAdmin' => $center->isAdmin(),
            'audit' => $center->isAdmin() ? $center->recentAudit(8) : [],
            'scheduleRequests' => $center->isAdmin()
                ? $center->scheduleRequestRows([['TrangThai' => ['$in' => ['Chờ GV nhận', 'Chờ duyệt']]]], 6)
                : [],
            'title' => $center->isAdmin() ? 'Sổ buổi học & điều phối lịch' : 'Buổi học của tôi',
        ]);
    }

    /** Lọc theo phạm vi vai trò rồi mới áp bộ lọc người dùng chọn. */
    private function filters(Center $center, Request $request): array
    {
        $and = [];
        if ($center->role() === 'HocVien') {
            $and[] = ['MaLop' => ['$in' => array_values($center->myClassIds())]];
        }
        $class = trim((string) $request->query('lop', ''));
        if ($class !== '') {
            $and[] = ['MaLop' => $class];
        }
        if ($center->isAdmin()) {
            $teacher = trim((string) $request->query('gv', ''));
            if ($teacher !== '') {
                $and[] = ['MaGiaoVien' => $teacher];
            }
        }
        $status = trim((string) $request->query('tt', ''));
        if ($status !== '') {
            $and[] = ['TrangThai' => $status];
        }
        return match (count($and)) {
            0 => [],
            1 => $and[0],
            default => ['$and' => $and],
        };
    }

    private function backUrl(Request $request): string
    {
        $query = array_filter($request->query(), fn ($v) => is_scalar($v) && (string) $v !== '');
        return '/schedule' . ($query ? '?' . http_build_query($query) : '');
    }

    private function result(Request $request, array $result)
    {
        if (!empty($result['ok'])) {
            return redirect($this->backUrl($request))->with('message', $result['message'] ?? 'Đã cập nhật lịch');
        }
        return redirect($this->backUrl($request))->withInput()->withErrors($result['errors'] ?? ['Không thực hiện được']);
    }

    public function generate(Request $request)
    {
        $data = $request->validate([
            'weeks' => 'required|integer|min:1|max:12',
            'class' => 'nullable|string|max:20',
        ], [], ['weeks' => 'Số tuần', 'class' => 'Lớp']);
        return $this->result($request, app(Center::class)->generateSessions((int) $data['weeks'], $data['class'] ?? null));
    }

    public function move(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|string|max:60',
            'date' => 'required|date',
            'start' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'end' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'room' => 'nullable|string|max:20',
            'reason' => 'nullable|string|max:200',
        ], [], ['id' => 'Buổi học', 'date' => 'Ngày', 'start' => 'Giờ bắt đầu', 'end' => 'Giờ kết thúc', 'room' => 'Phòng']);
        return $this->result($request, app(Center::class)->moveSession($data['id'], $data));
    }

    public function cancel(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|string|max:60',
            'reason' => 'nullable|string|max:200',
        ], [], ['id' => 'Buổi học']);
        return $this->result($request, app(Center::class)->cancelSession($data['id'], (string) ($data['reason'] ?? '')));
    }

    public function substitute(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|string|max:60',
            'teacher' => 'required|string|max:20',
            'reason' => 'nullable|string|max:200',
        ], [], ['id' => 'Buổi học', 'teacher' => 'Giáo viên dạy thay']);
        return $this->result($request, app(Center::class)->substituteSession($data['id'], $data['teacher'], (string) ($data['reason'] ?? '')));
    }

    public function makeup(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|string|max:60',
            'date' => 'required|date',
            'start' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'end' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'room' => 'nullable|string|max:20',
            'teacher' => 'nullable|string|max:20',
            'reason' => 'nullable|string|max:200',
        ], [], ['id' => 'Buổi gốc', 'date' => 'Ngày bù', 'start' => 'Giờ bắt đầu', 'end' => 'Giờ kết thúc']);
        return $this->result($request, app(Center::class)->makeupSession($data['id'], $data));
    }
}
