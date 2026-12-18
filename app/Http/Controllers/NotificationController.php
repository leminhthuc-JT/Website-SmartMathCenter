<?php
namespace App\Http\Controllers;

use App\Services\Center;
use Illuminate\Http\Request;

/** Hộp thông báo cá nhân (lịch đổi, huỷ, dạy thay, học phí...). */
class NotificationController extends Controller
{
    public function index()
    {
        $center = app(Center::class);
        return view('notifications.index', [
            'rows' => $center->notifications(60),
            'unread' => $center->unreadCount(),
            'title' => 'Thông báo của tôi',
        ]);
    }

    public function read(Request $request)
    {
        $data = $request->validate([
            'id' => 'nullable|string|max:40',
        ]);
        $updated = app(Center::class)->markNotificationsRead($data['id'] ?? null);
        return redirect('/notifications')->with('message', 'Đã đánh dấu ' . $updated . ' thông báo là đã đọc');
    }

    /** Soạn thông báo hàng loạt (Admin). */
    public function compose(Request $request)
    {
        $center = app(Center::class);
        abort_unless($center->isAdmin(), 403, 'Chỉ quản trị viên được gửi thông báo');
        $audience = (string) $request->query('audience', 'all');
        $value = (string) $request->query('audience_value', '');
        $accounts = $center->m->rows('TaiKhoan', ['TrangThai' => 'Hoạt động'], [
            'sort' => ['TenDangNhap' => 1],
            'projection' => ['MaNguoiDung' => 1, 'TenDangNhap' => 1, 'TenHienThi' => 1, 'Quyen' => 1],
            'limit' => 500,
        ]);
        $recipients = in_array($audience, ['all', 'role', 'class', 'user'], true)
            ? $center->notificationAudience($audience, $value)
            : [];
        return view('notifications.send', [
            'roles' => Center::ROLES,
            'classes' => $center->classes(),
            'accounts' => $accounts,
            'audience' => $audience,
            'audienceValue' => $value,
            'preview' => count($recipients),
            'emailPreview' => count($center->notificationEmails($recipients)),
            'title' => 'Gửi thông báo',
        ]);
    }

    public function send(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'body' => 'required|string|max:1000',
            'link' => 'nullable|string|max:300',
            'type' => 'nullable|string|max:30',
            'audience' => 'required|in:all,role,class,user',
            'audience_value' => 'nullable|string|max:60',
            'send_email' => 'nullable|boolean',
        ], [], [
            'title' => 'Tiêu đề',
            'body' => 'Nội dung',
            'link' => 'Liên kết',
            'audience' => 'Đối tượng nhận',
            'audience_value' => 'Giá trị đối tượng',
        ]);
        $data['send_email'] = $request->boolean('send_email');
        $result = app(Center::class)->sendNotification($data);
        if (!$result['ok']) {
            return back()->withInput()->withErrors($result['errors']);
        }
        return redirect('/notifications')->with('message', $result['message']);
    }
}
