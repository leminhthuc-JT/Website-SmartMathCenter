<?php
namespace App\Http\Controllers;

use App\Services\Center;
use Illuminate\Http\Request;

/** Bảng công giáo viên theo tháng (tính từ sổ buổi học). */
class TimesheetController extends Controller
{
    public function index(Request $request)
    {
        $center = app(Center::class);
        $month = trim((string) $request->query('month', now()->format('Y-m')));
        $teachers = $center->isAdmin()
            ? $center->m->rows('NhanSu', [
                'LoaiNS' => 'Giáo viên',
                'TrangThai' => 'Đang làm việc',
            ], ['sort' => ['MaNS' => 1]])
            : [];
        $maNS = $center->isAdmin()
            ? trim((string) $request->query('gv', (string) ($teachers[0]['MaNS'] ?? '')))
            : (string) $center->myId();
        $data = $center->timesheet($maNS, $month);
        return view('schedule.timesheet', [
            'data' => $data,
            'teachers' => $teachers,
            'maNS' => $maNS,
            'month' => $data['month'],
            'isAdmin' => $center->isAdmin(),
            'title' => 'Bảng công ' . ($data['teacher']['HoTen'] ?? $maNS),
        ]);
    }
}
