@extends('layout')
@section('content')
    @php($D = \App\Support\Display::class)
    <div class="grid two">
        <section class="card">
            <div class="card-head"><h2>Thông tin liên hệ</h2><span class="badge {{ $D::tone($roleLabel) }}">{{ $roleLabel }}</span></div>
            <ul class="list">
                <li><span>Mã người dùng</span><strong>{{ $person['MaHV'] ?? $person['MaNS'] ?? '—' }}</strong></li>
                <li><span>Họ và tên</span><strong>{{ $person['HoTen'] ?? '—' }}</strong></li>
                <li><span>Ngày sinh</span><strong>@ddate($person['NgaySinh'] ?? null)</strong></li>
                @if(isset($person['GioiTinh']))<li><span>Giới tính</span><strong>{{ $person['GioiTinh'] }}</strong></li>@endif
                @if(isset($person['ChuyenNganh']))<li><span>Chuyên ngành</span><strong>{{ $person['ChuyenNganh'] }}</strong></li>@endif
            </ul>
            <form method="post" action="/profile" class="form-grid">
                @csrf
                <label class="field"><span>Số điện thoại</span><input name="SDT" value="{{ old('SDT', $person['SDT'] ?? '') }}"></label>
                @if($collection === 'HocVien')
                    <label class="field"><span>SĐT phụ huynh</span><input name="SDTPhuHuynh" value="{{ old('SDTPhuHuynh', $person['SDTPhuHuynh'] ?? '') }}"></label>
                @endif
                <label class="field"><span>Email</span><input type="email" name="Email" value="{{ old('Email', $person['Email'] ?? '') }}"></label>
                <label class="field"><span>Địa chỉ</span><input name="DiaChi" value="{{ old('DiaChi', $person['DiaChi'] ?? '') }}"></label>
                <div class="form-actions"><button class="btn">Lưu thông tin</button></div>
            </form>
        </section>

        <section class="card">
            <div class="card-head"><h2>Đổi mật khẩu</h2></div>
            <form method="post" action="/profile/password" class="form-grid">
                @csrf
                <label class="field span2"><span>Mật khẩu hiện tại</span><input type="password" name="current" required autocomplete="current-password"></label>
                <label class="field"><span>Mật khẩu mới</span><input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
                <label class="field"><span>Nhập lại mật khẩu mới</span><input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></label>
                <div class="form-actions"><button class="btn">Đổi mật khẩu</button><small>Tối thiểu 8 ký tự, có cả chữ và số và khác mật khẩu hiện tại.</small></div>
            </form>
            <hr>
            <div class="card-head"><h2>Tài khoản</h2></div>
            <ul class="list">
                <li><span>Tên đăng nhập</span><strong>{{ $me['TenDangNhap'] ?? '—' }}</strong></li>
                <li><span>Quyền</span><strong>{{ $me['Quyen'] ?? '—' }}</strong></li>
                <li><span>Trạng thái</span><strong>@status($me['TrangThai'] ?? '')</strong></li>
            </ul>
        </section>
    </div>

    <section class="card">
        <div class="card-head"><h2>Lịch sử đăng nhập gần đây</h2><span class="muted">10 lượt gần nhất</span></div>
        <table class="table">
            <thead><tr><th>Thời gian</th><th>Trạng thái</th><th>IP</th></tr></thead>
            <tbody>
            @forelse($history as $entry)
                <tr>
                    <td>@dt($entry['ThoiGian'] ?? null)</td>
                    <td>@status($entry['TrangThai'] ?? '')</td>
                    <td>{{ $entry['IP'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="empty">Chưa có lịch sử đăng nhập</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
@endsection
