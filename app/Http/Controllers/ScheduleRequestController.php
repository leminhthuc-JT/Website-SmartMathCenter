<?php
namespace App\Http\Controllers;

use App\Services\Center;
use Illuminate\Http\Request;
use MongoDB\BSON\Regex;

/**
 * Yêu cầu đổi ca / nhờ thay giáo viên:
 * GV gửi → GV được nhờ nhận hoặc từ chối → Admin duyệt → thông báo học viên lớp.
 */
class ScheduleRequestController extends Controller
{
    public function index(Request $request)
    {
        $center = app(Center::class);
        $role = (string) $center->role();
        abort_unless(in_array($role, ['Admin', 'GiaoVien'], true), 403, 'Bạn không có quyền xem yêu cầu đổi ca');

        $q = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('tt', ''));
        if (!in_array($status, Center::SCHEDULE_REQUEST_STATUSES, true)) {
            $status = '';
        }
        $conditions = [];
        if ($status !== '') {
            $conditions[] = ['TrangThai' => $status];
        }
        if ($q !== '') {
            $like = new Regex(preg_quote($q, '/'), 'i');
            $conditions[] = ['$or' => [
                ['MaYeuCau' => $like],
                ['MaBuoi' => $like],
                ['MaLop' => $like],
                ['MaGiaoVien' => $like],
                ['MaGiaoVienMoi' => $like],
                ['LyDo' => $like],
            ]];
        }

        return view('schedule.requests', [
            'rows' => $center->scheduleRequestRows($conditions, 300),
            'stats' => $center->scheduleRequestStats(),
            'statuses' => Center::SCHEDULE_REQUEST_STATUSES,
            'types' => Center::SCHEDULE_REQUEST_TYPES,
            'q' => $q,
            'status' => $status,
            'isAdmin' => $center->isAdmin(),
            'sessions' => $role === 'GiaoVien' ? $center->myUpcomingSessions() : [],
            'teachers' => $role === 'GiaoVien' ? $center->replacementTeachers() : [],
            'title' => 'Yêu cầu đổi ca & dạy thay',
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|string|max:60',
            'type' => 'required|string|in:' . implode(',', Center::SCHEDULE_REQUEST_TYPES),
            'teacher' => 'nullable|string|max:20',
            'date' => 'nullable|date',
            'start' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'end' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'room' => 'nullable|string|max:20',
            'reason' => 'nullable|string|max:300',
        ], [], [
            'id' => 'Buổi học',
            'type' => 'Loại yêu cầu',
            'teacher' => 'Giáo viên dạy thay',
            'date' => 'Ngày mới',
            'start' => 'Giờ bắt đầu mới',
            'end' => 'Giờ kết thúc mới',
            'room' => 'Phòng mới',
            'reason' => 'Lý do',
        ]);

        $result = app(Center::class)->createScheduleRequest($data);
        return $this->result($result);
    }

    public function respond(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|string|max:40',
            'decision' => 'required|in:accept,decline',
            'note' => 'nullable|string|max:300',
        ], [], ['id' => 'Mã yêu cầu', 'decision' => 'Quyết định', 'note' => 'Phản hồi']);

        $result = app(Center::class)->respondScheduleRequest(
            (string) $data['id'],
            $data['decision'] === 'accept',
            (string) ($data['note'] ?? '')
        );
        return $this->result($result);
    }

    public function approve(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|string|max:40',
            'note' => 'nullable|string|max:300',
        ], [], ['id' => 'Mã yêu cầu', 'note' => 'Ghi chú duyệt']);

        return $this->result(app(Center::class)->approveScheduleRequest(
            (string) $data['id'],
            (string) ($data['note'] ?? '')
        ));
    }

    public function reject(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|string|max:40',
            'note' => 'nullable|string|max:300',
        ], [], ['id' => 'Mã yêu cầu', 'note' => 'Lý do từ chối']);

        return $this->result(app(Center::class)->rejectScheduleRequest(
            (string) $data['id'],
            (string) ($data['note'] ?? '')
        ));
    }

    public function cancel(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|string|max:40',
        ], [], ['id' => 'Mã yêu cầu']);

        return $this->result(app(Center::class)->cancelScheduleRequest((string) $data['id']));
    }

    /** Chuyển kết quả nghiệp vụ về trang danh sách, giữ lỗi validate hiển thị trên layout. */
    private function result(array $result)
    {
        if (!empty($result['ok'])) {
            return redirect('/schedule/requests')->with('message', $result['message'] ?? 'Đã cập nhật yêu cầu');
        }
        return redirect('/schedule/requests')->withInput()->withErrors($result['errors'] ?? ['Không thực hiện được']);
    }
}
