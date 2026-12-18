@extends('layout')
@section('content')
    @php($D = \App\Support\Display::class)
    <section class="stats">
        @include('partials.stat', ['label' => 'Quản trị', 'value' => $counts['Admin'] ?? 0, 'tone' => 'bad'])
        @include('partials.stat', ['label' => 'Giáo viên', 'value' => $counts['GiaoVien'] ?? 0, 'tone' => 'good'])
        @include('partials.stat', ['label' => 'Học viên', 'value' => $counts['HocVien'] ?? 0])
        @include('partials.stat', ['label' => 'Đang bị khoá', 'value' => $locked, 'tone' => 'warn'])
    </section>

    <form class="toolbar" method="get" action="/accounts">
        <input type="search" name="q" value="{{ $q }}" placeholder="Tìm tên đăng nhập, tên hiển thị, mã người dùng...">
        <select name="role">
            <option value="">Mọi quyền</option>
            @foreach($roles as $value => $label)
                <option value="{{ $value }}" @selected($role === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="btn small">Lọc</button>
        <a class="btn small ghost" href="/accounts">Bỏ lọc</a>
        <span class="muted">{{ count($rows) }} tài khoản</span>
    </form>

    <details class="card form-card">
        <summary>Cấp hoặc cập nhật tài khoản</summary>
        <form method="post" action="/accounts" class="form-grid">
            @csrf
            <label class="field"><span>Tên đăng nhập <b class="req">*</b></span><input name="TenDangNhap" value="{{ old('TenDangNhap') }}" required placeholder="vd: HV51"></label>
            <label class="field"><span>Tên hiển thị <b class="req">*</b></span><input name="TenHienThi" value="{{ old('TenHienThi') }}" required></label>
            <label class="field"><span>Quyền <b class="req">*</b></span>
                <select name="Quyen" required>
                    @foreach($roles as $value => $label)
                        <option value="{{ $value }}" @selected(old('Quyen', $role ?: 'HocVien') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field"><span>Mã người dùng <b class="req">*</b></span>
                <input name="MaNguoiDung" value="{{ old('MaNguoiDung') }}" required list="people" placeholder="HV01 hoặc GV01">
                <datalist id="people">
                    @foreach($people['HocVien'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    @foreach($people['NhanSu'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </datalist>
            </label>
            <label class="field"><span>Trạng thái</span>
                <select name="TrangThai">
                    <option value="Hoạt động">Hoạt động</option>
                    <option value="Khoá">Khoá</option>
                </select>
            </label>
            <label class="field"><span>Mật khẩu</span><input type="password" name="MatKhau" minlength="8" placeholder="Bỏ trống để giữ nguyên (tối thiểu 8 ký tự)"></label>
            <div class="form-actions">
                <button class="btn">Lưu tài khoản</button>
                <span class="muted">Nhập tên đăng nhập đã tồn tại để cập nhật.</span>
            </div>
        </form>
    </details>

    <section class="card">
        <table class="table">
            <thead><tr><th>Tên đăng nhập</th><th>Tên hiển thị</th><th>Quyền</th><th>Mã người dùng</th><th>Trạng thái</th><th>Cập nhật</th><th>Thao tác</th></tr></thead>
            <tbody>
            @forelse($rows as $account)
                <tr>
                    <td>{{ $account['TenDangNhap'] }}</td>
                    <td>{{ $account['TenHienThi'] ?? '—' }}</td>
                    <td><span class="badge {{ $D::tone($roles[$account['Quyen'] ?? ''] ?? '') }}">{{ $roles[$account['Quyen'] ?? ''] ?? ($account['Quyen'] ?? '—') }}</span></td>
                    <td>{{ $account['MaNguoiDung'] ?? '—' }}</td>
                    <td>@status($account['TrangThai'] ?? '')</td>
                    <td>@ddate($account['CapNhatLuc'] ?? null)</td>
                    <td class="actions">
                        <form method="post" action="/accounts/toggle" class="inline">
                            @csrf
                            <input type="hidden" name="TenDangNhap" value="{{ $account['TenDangNhap'] }}">
                            <button class="btn tiny ghost">{{ ($account['TrangThai'] ?? '') === 'Hoạt động' ? 'Khoá' : 'Mở khoá' }}</button>
                        </form>
                        <form method="post" action="/accounts/reset" class="inline" onsubmit="return confirm('Đặt lại mật khẩu của {{ $account['TenDangNhap'] }} về 123?')">
                            @csrf
                            <input type="hidden" name="TenDangNhap" value="{{ $account['TenDangNhap'] }}">
                            <button class="btn tiny ghost">Reset mật khẩu</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty">Không có tài khoản phù hợp</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
@endsection
