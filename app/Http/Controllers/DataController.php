<?php
namespace App\Http\Controllers;

use App\Repositories\Mongo;
use App\Services\Center;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use MongoDB\BSON\Regex;

class DataController extends Controller
{
    /** Danh mục chỉ tra cứu; thay đổi phải đi qua nghiệp vụ có audit/thông báo. */
    private const READ_ONLY = ['BuoiHoc', 'TaiKhoan'];

    /** Danh sách có tìm kiếm, lọc trạng thái, sắp xếp và phân trang. */
    public function listing(Request $request, string $c)
    {
        $center = app(Center::class);
        abort_unless(isset(Center::META[$c]) && $center->visible($c), 403, 'Bạn không có quyền xem danh mục này');
        $meta = Center::META[$c];
        $key = $meta['key'];
        $readOnly = in_array($c, self::READ_ONLY, true);
        $filter = $center->scope($c);
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('tt', '');
        $classFilter = (string) $request->query('lop', '');
        $conditions = [];
        if ($q !== '') {
            $or = [];
            foreach ($meta['search'] as $field) {
                $or[] = [$field => new Regex(preg_quote($q, '/'), 'i')];
            }
            $conditions[] = ['$or' => $or];
        }
        if ($status !== '' && !empty($meta['status'])) {
            $conditions[] = [$meta['status'] => $status];
        }
        if ($classFilter !== '') {
            if ($c === 'DangKy') {
                $conditions[] = ['MaLop' => $classFilter];
            } elseif ($c === 'HocVien') {
                $conditions[] = ['MaHV' => ['$in' => $center->m->distinct('DangKy', 'MaHV', ['MaLop' => $classFilter])]];
            }
        }
        if ($conditions) {
            // $and không nhận phần tử rỗng => chỉ gắn scope khi nó thật sự có điều kiện
            $filter = ['$and' => array_merge($filter ? [$filter] : [], $conditions)];
        }
        $sortField = (string) $request->query('sort', $key);
        if (!isset($meta['fields'][$sortField])) {
            $sortField = $key;
        }
        $dir = $request->query('dir') === 'desc' ? -1 : 1;
        $perPage = 15;
        $page = max(1, (int) $request->query('page', 1));
        $total = $center->m->count($c, $filter);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $rows = $center->m->rows($c, $filter, ['sort' => [$sortField => $dir], 'skip' => ($page - 1) * $perPage, 'limit' => $perPage]);
        $edit = null;
        if (!$readOnly && $request->query('edit')) {
            $edit = $center->m->one($c, [$key => (string) $request->query('edit')]);
        }
        $refOptions = [];
        foreach ($meta['fields'] as $field => $spec) {
            if (str_starts_with((string) $spec[1], 'ref:')) {
                $refOptions[$field] = $center->options(substr($spec[1], 4));
            }
        }
        $preset = [];
        if ($c === 'LopHoc') {
            $khoa = trim((string) $request->query('khoa', ''));
            if ($khoa !== '' && $center->m->exists('KyNang', ['MaKyNang' => $khoa])) {
                $preset['MaKyNang'] = $khoa;
            }
        }
        return view('data.listing', [
            'c' => $c,
            'meta' => $meta,
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'perPage' => $perPage,
            'q' => $q,
            'status' => $status,
            'classFilter' => $classFilter,
            'sortField' => $sortField,
            'dir' => $dir,
            'canEdit' => !$readOnly && $center->canEdit($c),
            'readOnly' => $readOnly,
            'statuses' => $center->allowedStatuses($c),
            'edit' => $edit,
            'refOptions' => $refOptions,
            'preset' => $preset,
            'classes' => $c === 'LopHoc' ? [] : $center->classes(),
            'title' => $meta['label'] . ($readOnly ? ' (chỉ xem)' : ''),
        ]);
    }

    public function save(Request $request, string $c)
    {
        $center = app(Center::class);
        abort_unless(isset(Center::META[$c]), 403);
        abort_if(in_array($c, self::READ_ONLY, true), 403, 'Danh mục này chỉ được thay đổi qua chức năng nghiệp vụ');
        $result = $center->save($c, $request->except(['_token']));
        $back = (string) $request->input('_redirect', '/data/' . $c);
        if (!$result['ok']) {
            return redirect($back)->withInput()->withErrors($result['errors']);
        }
        $message = $result['message'];
        if (empty($result['synced'])) {
            $message .= ' — đồng bộ dữ liệu thất bại, hệ thống sẽ thử lại sau';
        }
        return redirect($back)->with('message', $message);
    }

    public function status(Request $request, string $c)
    {
        abort_unless(isset(Center::META[$c]), 403);
        abort_if(in_array($c, self::READ_ONLY, true), 403, 'Danh mục này chỉ được thay đổi qua chức năng nghiệp vụ');
        $result = app(Center::class)->setStatus($c, (string) $request->input('id'), (string) $request->input('status'));
        $back = (string) $request->input('_redirect', '/data/' . $c);
        return redirect($back)->with($result['ok'] ? 'message' : 'error', $result['message']);
    }

    public function classDetail(Request $request, string $id)
    {
        $center = app(Center::class);
        $detail = $center->classDetail($id, !$request->boolean('refresh'));
        abort_if(!$detail, 404, 'Lớp học không tồn tại');
        abort_unless($center->canViewClass($id), 403, 'Bạn không phụ trách lớp này');
        return view('data.class', $detail + [
            'center' => $center,
            'canEdit' => $center->canEdit(),
            'title' => 'Lớp ' . $id,
        ]);
    }

    /** Hồ sơ cá nhân + lịch sử đăng nhập. */
    public function profile(Request $request)
    {
        $center = app(Center::class);
        $role = $center->role();
        $collection = $role === 'HocVien' ? 'HocVien' : 'NhanSu';
        $key = Center::META[$collection]['key'];
        $person = $center->m->one($collection, [$key => $center->myId()]) ?? [];
        $history = [];
        try {
            $history = $center->m->rows('LichSuDangNhap', ['TenDangNhap' => $center->me()['TenDangNhap'] ?? ''], ['sort' => ['ThoiGian' => -1], 'limit' => 8]);
        } catch (\Throwable) {
        }
        return view('profile', [
            'person' => $person,
            'collection' => $collection,
            'me' => $center->me(),
            'history' => $history,
            'roleLabel' => Center::ROLES[$role] ?? $role,
            'title' => 'Hồ sơ cá nhân',
        ]);
    }

    public function profileSave(Request $request)
    {
        $center = app(Center::class);
        $collection = $center->role() === 'HocVien' ? 'HocVien' : 'NhanSu';
        $key = Center::META[$collection]['key'];
        $doc = [];
        foreach (['SDT', 'SDTPhuHuynh', 'Email', 'DiaChi'] as $field) {
            if ($request->has($field)) {
                $value = trim((string) $request->input($field));
                $doc[$field] = $value === '' ? null : $value;
            }
        }
        $errors = [];
        if (!empty($doc['SDT']) && !preg_match('/^0\d{8,10}$/', $doc['SDT'])) {
            $errors[] = 'Số điện thoại phải bắt đầu bằng 0 và gồm 9-11 chữ số';
        }
        if (!empty($doc['Email']) && !filter_var($doc['Email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email không đúng định dạng';
        }
        if ($errors) {
            return back()->withInput()->withErrors($errors);
        }
        $center->m->put($collection, (string) $center->myId(), $doc + ['CapNhatLuc' => Mongo::now()]);
        try {
            $center->syncSafe($collection, $center->m->one($collection, [$key => $center->myId()]) ?? []);
        } catch (\Throwable) {
        }
        return redirect('/profile')->with('message', 'Đã cập nhật thông tin liên hệ');
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current' => 'required|string',
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current', 'regex:/^(?=.*[A-Za-z])(?=.*\d).+$/'],
        ], [
            'password.min' => 'Mật khẩu mới tối thiểu 8 ký tự',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp',
            'password.different' => 'Mật khẩu mới phải khác mật khẩu hiện tại',
            'password.regex' => 'Mật khẩu mới cần có cả chữ và số',
        ], ['current' => 'Mật khẩu hiện tại', 'password' => 'Mật khẩu mới']);
        $center = app(Center::class);
        $username = (string) ($center->me()['TenDangNhap'] ?? '');
        $account = $center->m->one('TaiKhoan', ['TenDangNhap' => $username]);
        if (!$account || !Hash::check($data['current'], (string) ($account['MatKhau'] ?? ''))) {
            return back()->withErrors(['current' => 'Mật khẩu hiện tại không đúng']);
        }
        $center->m->put('TaiKhoan', $username, ['MatKhau' => Hash::make($data['password'])]);
        return redirect('/profile')->with('message', 'Đã đổi mật khẩu. Hãy dùng mật khẩu mới cho lần đăng nhập sau.');
    }
}
