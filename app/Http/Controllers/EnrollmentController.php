<?php

namespace App\Http\Controllers;

use App\Services\Center;
use App\Support\Display;
use Illuminate\Http\Request;

/**
 * Luồng ghi danh theo Use Case "Đăng ký ghi danh":
 * tìm học viên → chọn khoá học → chọn lớp còn chỗ → xác nhận.
 * Dùng lại Center::enroll() nên mọi ràng buộc (sĩ số, trùng lịch, học phí)
 * giống hệt form CRUD /data/DangKy.
 */
class EnrollmentController extends Controller
{
    public function index(Request $request)
    {
        $center = app(Center::class);
        abort_unless($center->isAdmin(), 403, 'Chỉ quản trị viên được tạo phiếu ghi danh');

        $q = trim((string) $request->query('q', ''));
        $studentId = trim((string) $request->query('student', ''));
        $student = $studentId !== '' ? $center->m->one('HocVien', ['MaHV' => $studentId]) : null;

        $skills = $center->m->rows('KyNang', ['TrangThai' => 'Hoạt động'], ['sort' => ['MaKyNang' => 1]]);
        $skillId = trim((string) $request->query('skill', (string) ($skills[0]['MaKyNang'] ?? '')));
        $skill = null;
        foreach ($skills as $row) {
            if ((string) $row['MaKyNang'] === $skillId) {
                $skill = $row;
            }
        }

        $classes = [];
        if ($skillId !== '') {
            $classes = $center->m->rows('LopHoc', ['MaKyNang' => $skillId], ['sort' => ['MaLop' => 1]]);
            $counts = $center->seatCounts(array_column($classes, 'MaLop'));
            $rooms = array_column($center->m->rows('PhongHoc', [], ['projection' => ['MaPhong' => 1, 'SucChua' => 1]]), 'SucChua', 'MaPhong');
            $staff = array_column($center->m->rows('NhanSu', [], ['projection' => ['MaNS' => 1, 'HoTen' => 1]]), 'HoTen', 'MaNS');
            foreach ($classes as $i => $class) {
                $active = (int) ($counts[$class['MaLop']] ?? 0);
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
                $classes[$i]['blocker'] = $student ? $center->enrollBlocker((string) $student['MaHV'], $class, $active) : null;
            }
        }

        return view('enrollment.index', [
            'q' => $q,
            'candidates' => $q !== '' ? $center->findStudents($q, 8) : [],
            'student' => $student,
            'studentId' => $studentId,
            'skills' => $skills,
            'skill' => $skill,
            'skillId' => $skillId,
            'classes' => $classes,
            'fee' => $skill ? (float) ($skill['DonGia'] ?? 0) * (int) ($skill['SoBuoi'] ?? 0) : 0,
            'title' => 'Ghi danh học viên',
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'MaHV' => 'required|string|max:20',
            'MaLop' => 'required|string|max:20',
            'HinhThucThanhToan' => 'nullable|in:Online,Trực tiếp',
        ], [], ['MaHV' => 'Học viên', 'MaLop' => 'Lớp học', 'HinhThucThanhToan' => 'Hình thức thanh toán']);

        $center = app(Center::class);
        $result = $center->enroll($data['MaHV'], $data['MaLop'], $data['HinhThucThanhToan'] ?? 'Online');
        $class = $center->m->one('LopHoc', ['MaLop' => $data['MaLop']]);
        $back = '/enrollment?student=' . urlencode($data['MaHV'])
            . '&skill=' . urlencode((string) ($class['MaKyNang'] ?? ''))
            . '&q=' . urlencode($data['MaHV']);
        $message = $result['message'] . (empty($result['synced']) && $result['ok'] ? ' — đồng bộ dữ liệu thất bại, hệ thống sẽ thử lại sau' : '');
        return redirect($back)->with($result['ok'] ? 'message' : 'error', $message);
    }
}
