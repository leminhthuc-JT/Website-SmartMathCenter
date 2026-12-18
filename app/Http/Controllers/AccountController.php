<?php
namespace App\Http\Controllers;

use App\Repositories\Mongo;
use App\Services\Center;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use MongoDB\BSON\Regex;

class AccountController extends Controller
{
    public function index(Request $request)
    {
        $center = app(Center::class);
        $q = trim((string) $request->query('q', ''));
        $role = (string) $request->query('role', '');
        $filter = [];
        if ($q !== '') {
            $filter['$or'] = [
                ['TenDangNhap' => new Regex(preg_quote($q, '/'), 'i')],
                ['TenHienThi' => new Regex(preg_quote($q, '/'), 'i')],
                ['MaNguoiDung' => new Regex(preg_quote($q, '/'), 'i')],
            ];
        }
        if ($role !== '') {
            $filter['Quyen'] = $role;
        }
        $rows = $center->m->rows('TaiKhoan', $filter, ['sort' => ['Quyen' => 1, 'TenDangNhap' => 1]]);
        $counts = ['Admin' => 0, 'GiaoVien' => 0, 'HocVien' => 0];
        foreach ($center->m->agg('TaiKhoan', [['$group' => ['_id' => '$Quyen', 'n' => ['$sum' => 1]]]]) as $group) {
            $counts[(string) $group['_id']] = (int) $group['n'];
        }
        return view('accounts.index', [
            'rows' => $rows,
            'counts' => $counts,
            'locked' => $center->m->count('TaiKhoan', ['TrangThai' => 'Khoá']),
            'q' => $q,
            'role' => $role,
            'people' => ['NhanSu' => $center->options('NhanSu'), 'HocVien' => $center->options('HocVien')],
            'roles' => Center::ROLES,
            'title' => 'Quản lý tài khoản',
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'TenDangNhap' => 'required|string|max:40|alpha_dash',
            'TenHienThi' => 'required|string|max:100',
            'Quyen' => 'required|in:Admin,GiaoVien,HocVien',
            'MaNguoiDung' => 'required|string|max:20',
            'TrangThai' => 'required|in:Hoạt động,Khoá',
            'MatKhau' => 'nullable|string|min:8',
        ], [
            'MatKhau.min' => 'Mật khẩu tối thiểu 8 ký tự',
        ], [
            'TenDangNhap' => 'Tên đăng nhập',
            'TenHienThi' => 'Tên hiển thị',
            'Quyen' => 'Quyền',
            'MaNguoiDung' => 'Mã người dùng',
            'MatKhau' => 'Mật khẩu',
        ]);
        $center = app(Center::class);
        $id = $data['MaNguoiDung'];
        $valid = match ($data['Quyen']) {
            'HocVien' => $center->m->exists('HocVien', ['MaHV' => $id]),
            'GiaoVien' => $center->m->exists('NhanSu', ['MaNS' => $id, 'LoaiNS' => 'Giáo viên']),
            default => true,
        };
        if (!$valid) {
            return back()->withInput($request->except('MatKhau'))
                ->withErrors(['MaNguoiDung' => 'Không tìm thấy hồ sơ phù hợp với quyền đã chọn.']);
        }
        $account = $center->m->one('TaiKhoan', ['TenDangNhap' => $data['TenDangNhap']]);
        if ($account && ($account['MaNguoiDung'] ?? null) !== $id) {
            return back()->withInput($request->except('MatKhau'))
                ->withErrors(['TenDangNhap' => 'Tên đăng nhập đã thuộc về người khác.']);
        }
        if (empty($data['MatKhau'])) {
            unset($data['MatKhau']);
            if (!$account) {
                return back()->withInput()->withErrors(['MatKhau' => 'Tài khoản mới cần mật khẩu tối thiểu 8 ký tự']);
            }
        } else {
            $data['MatKhau'] = Hash::make($data['MatKhau']);
        }
        $center->m->put('TaiKhoan', $data['TenDangNhap'], $data + ['CapNhatLuc' => Mongo::now()]);
        return redirect('/accounts')->with('message', 'Đã lưu tài khoản ' . $data['TenDangNhap']);
    }

    public function reset(Request $request)
    {
        $username = (string) $request->input('TenDangNhap');
        $center = app(Center::class);
        if (!$center->m->exists('TaiKhoan', ['TenDangNhap' => $username])) {
            return redirect('/accounts')->with('error', 'Không tìm thấy tài khoản ' . $username);
        }
        $center->m->put('TaiKhoan', $username, ['MatKhau' => Hash::make('123'), 'CapNhatLuc' => Mongo::now()]);
        return redirect('/accounts')->with('message', 'Đã đặt lại mật khẩu của ' . $username . ' về 123');
    }

    public function toggle(Request $request)
    {
        $username = (string) $request->input('TenDangNhap');
        $center = app(Center::class);
        $account = $center->m->one('TaiKhoan', ['TenDangNhap' => $username]);
        if (!$account) {
            return redirect('/accounts')->with('error', 'Không tìm thấy tài khoản ' . $username);
        }
        if ($username === ($center->me()['TenDangNhap'] ?? '')) {
            return redirect('/accounts')->with('error', 'Bạn không thể tự khoá tài khoản đang đăng nhập');
        }
        $status = ($account['TrangThai'] ?? '') === 'Hoạt động' ? 'Khoá' : 'Hoạt động';
        $center->m->put('TaiKhoan', $username, ['TrangThai' => $status, 'CapNhatLuc' => Mongo::now()]);
        return redirect('/accounts')->with('message', 'Tài khoản ' . $username . ' đã chuyển sang "' . $status . '"');
    }
}
