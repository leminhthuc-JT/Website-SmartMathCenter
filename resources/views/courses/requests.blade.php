@extends('layout')
@section('content')
    @php
        $D = \App\Support\Display::class;
        $badgeTone = fn ($status) => match ($status) {
            'Đã xếp lớp' => 'good',
            'Chờ xếp lớp' => 'warn',
            'Từ chối' => 'bad',
            default => 'muted',
        };
    @endphp

    <section class="stats">
        @include('partials.stat', ['label' => 'Chờ xếp lớp', 'value' => $stats['pending'], 'hint' => 'Cần quản trị viên xử lý', 'tone' => $stats['pending'] > 0 ? 'warn' : 'good'])
        @include('partials.stat', ['label' => 'Đã xếp lớp', 'value' => $stats['assigned'], 'hint' => 'Đã tạo phiếu ghi danh và học phí', 'tone' => 'good'])
        @include('partials.stat', ['label' => 'Từ chối', 'value' => $stats['rejected'], 'hint' => 'Học viên đã nhận thông báo'])
        @include('partials.stat', ['label' => 'Tổng đơn', 'value' => $stats['total'], 'hint' => $stats['cancelled'] . ' đơn học viên tự huỷ'])
    </section>

    <form class="toolbar" method="get" action="/enrollment/requests">
        <input type="search" name="q" value="{{ $q }}" placeholder="Tìm mã đơn, học viên, họ tên hoặc khoá...">
        <select name="tt">
            <option value="">Mọi trạng thái</option>
            @foreach($statuses as $option)
                <option value="{{ $option }}" @selected($status === $option)>{{ $option }}</option>
            @endforeach
        </select>
        <button class="btn small">Lọc</button>
        <a class="btn small ghost" href="/enrollment/requests">Xoá lọc</a>
        <span class="muted">{{ count($rows) }} đơn trong trang · ưu tiên đơn “Chờ xếp lớp”</span>
        <a class="btn small ghost" href="/courses">Danh mục khoá học</a>
    </form>

    @forelse($queue as $group)
        @php
            $course = $group['course'];
            $regs = $group['regs'];
            $classes = $group['classes'];
            $fee = (float) ($course['DonGia'] ?? 0) * (int) ($course['SoBuoi'] ?? 0);
        @endphp
        <section class="card">
            <div class="card-head">
                <h2>{{ $course['MaKyNang'] }} · {{ $course['TenKyNang'] ?? '' }}</h2>
                <span class="badge warn">{{ count($regs) }} đơn chờ</span>
            </div>
            <ul class="list">
                <li><span>Học phí khoá</span><strong>{{ $D::money($fee) }} · {{ (int) ($course['SoBuoi'] ?? 0) }} buổi</strong></li>
                <li><span>Lớp đang mở</span><strong>{{ count($classes) }} lớp @if($classes)· {{ array_sum(array_map(fn ($c) => (int) ($c['ConCho'] ?? 0), $classes)) }} chỗ trống @endif</strong></li>
                <li><span>Nguyên tắc</span><strong>Đơn chờ chưa chiếm chỗ — chỉ tính sĩ số khi ghi danh thật</strong></li>
            </ul>

            <form method="post" action="/enrollment/requests/assign">
                @csrf
                <table class="table compact">
                    <thead><tr><th></th><th>Học viên</th><th>Ngày gửi</th><th>Nguyện vọng</th></tr></thead>
                    <tbody>
                    @foreach($regs as $reg)
                        <tr>
                            <td><input type="checkbox" name="ids[]" value="{{ $reg['MaDangKyKhoa'] ?? '' }}" checked></td>
                            <td>
                                <a href="/enrollment?student={{ urlencode($reg['MaHV'] ?? '') }}&skill={{ urlencode($course['MaKyNang'] ?? '') }}&q={{ urlencode($reg['MaHV'] ?? '') }}">{{ $reg['MaHV'] ?? '' }}</a>
                                <small>{{ $reg['HoTen'] ?? '' }} · {{ $reg['SDT'] ?: 'chưa có SĐT' }}</small>
                            </td>
                            <td>{{ $reg['NgayDangKyText'] ?? '' }}<small>{{ $reg['MaDangKyKhoa'] ?? '' }}</small></td>
                            <td>{{ $reg['GhiChu'] ?: '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <div class="form-grid">
                    <label class="field">
                        <span>Xếp nhóm đã chọn vào lớp</span>
                        <select name="MaLop" required>
                            @forelse($classes as $class)
                                <option value="{{ $class['MaLop'] }}">
                                    {{ $class['MaLop'] }} · {{ $class['TenLop'] ?? '' }} · {{ $class['Thu'] }} · sĩ số {{ $class['SiSo'] }}/{{ $class['SucChua'] ?: '—' }} · khai giảng {{ $class['NgayBatDauText'] }}
                                </option>
                            @empty
                                <option value="">— chưa có lớp cho khoá này —</option>
                            @endforelse
                        </select>
                    </label>
                    <div class="form-actions">
                        <button class="btn" @if(!$classes) disabled @endif>Ghi danh cả nhóm</button>
                        <a class="btn small ghost" href="/data/LopHoc?khoa={{ urlencode($course['MaKyNang'] ?? '') }}">Tạo lớp cho khoá</a>
                    </div>
                </div>
            </form>

            @if($classes)
                <table class="table compact">
                    <thead><tr><th>Lớp</th><th>Lịch học</th><th>Sĩ số</th><th>Khai giảng</th><th>Gửi lịch</th></tr></thead>
                    <tbody>
                    @foreach($classes as $class)
                        <tr>
                            <td><a href="/class/{{ $class['MaLop'] }}">{{ $class['MaLop'] }}</a><small>{{ $class['TenLop'] ?? '' }}</small></td>
                            <td>{{ $class['Thu'] }}<small>{{ $class['MaPhong'] ?? '' }} · {{ $class['GiaoVienTen'] }}</small></td>
                            <td>
                                {{ $class['SiSo'] }}/{{ $class['SucChua'] ?: '—' }}
                                @if($class['ConCho'] !== null)<small>{{ $class['ConCho'] }} chỗ trống</small>@endif
                            </td>
                            <td>{{ $class['NgayBatDauText'] }}</td>
                            <td>
                                <form method="post" action="/enrollment/requests/notify" class="actions">
                                    @csrf
                                    <input type="hidden" name="MaLop" value="{{ $class['MaLop'] }}">
                                    <input name="GhiChu" maxlength="200" placeholder="Ghi chú gửi kèm...">
                                    <label class="check"><input type="checkbox" name="send_email" value="1"> email</label>
                                    <button class="btn tiny">Gửi thông báo lịch học</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @else
                <div class="alert ok">
                    Khoá này chưa có lớp đang mở. Tạo lớp mới cho đúng khoá rồi quay lại xếp lớp:
                    <a href="/data/LopHoc?khoa={{ urlencode($course['MaKyNang'] ?? '') }}">Tạo lớp {{ $course['MaKyNang'] ?? '' }}</a>.
                </div>
            @endif
        </section>
    @empty
        <section class="card">
            <p class="empty">
                Không có đơn nào đang chờ xếp lớp.
                @if($status === '')Học viên gửi đơn tại trang <a href="/courses">Khóa học</a> dưới tài khoản học viên.@endif
            </p>
        </section>
    @endforelse

    <section class="card">
        <div class="card-head"><h2>Gửi lịch khai giảng theo lớp</h2><span class="muted">in-app + email tuỳ chọn</span></div>
        @if($classOptions)
            <form method="post" action="/enrollment/requests/notify" class="form-grid">
                @csrf
                <label class="field">
                    <span>Lớp cần thông báo</span>
                    <select name="MaLop" required>
                        @foreach($classOptions as $class)
                            <option value="{{ $class['MaLop'] }}">
                                {{ $class['MaLop'] }} · {{ $class['MaKyNang'] }} · {{ $class['Thu'] }} · sĩ số {{ $class['SiSo'] }}/{{ $class['SucChua'] ?: '—' }} · khai giảng {{ $class['NgayBatDauText'] }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Ghi chú kèm thông báo (không bắt buộc)</span>
                    <input name="GhiChu" maxlength="200" placeholder="Ví dụ: mang sách bài tập buổi đầu...">
                </label>
                <label class="check"><input type="checkbox" name="send_email" value="1"> Gửi thêm email cho học viên</label>
                <div class="form-actions">
                    <button class="btn">Gửi thông báo lịch khai giảng</button>
                </div>
            </form>
            <p class="muted">Học viên nhận thông báo trong hộp thư và thấy lịch tại <b>Lớp của tôi</b>. Tối đa 200 email mỗi lần gửi.</p>
        @else
            <p class="empty">Chưa có lớp đang mở để gửi lịch.</p>
        @endif
    </section>


    <section class="card">
        <div class="card-head"><h2>Lịch sử đơn đăng ký</h2><span class="muted">{{ count($rows) }} đơn theo bộ lọc</span></div>
        <table class="table">
            <thead><tr><th>Mã đơn</th><th>Học viên</th><th>Khoá</th><th>Ngày gửi</th><th>Trạng thái</th><th>Lớp / phản hồi</th><th>Thao tác</th></tr></thead>
            <tbody>
            @forelse($rows as $reg)
                <tr>
                    <td>{{ $reg['MaDangKyKhoa'] ?? '' }}</td>
                    <td>{{ $reg['MaHV'] ?? '' }}<small>{{ $reg['HoTen'] ?? '' }}</small></td>
                    <td>{{ $reg['MaKyNang'] ?? '' }}<small>{{ $reg['TenKyNang'] ?? '' }}</small></td>
                    <td>{{ $reg['NgayDangKyText'] ?? '' }}</td>
                    <td><span class="badge {{ $badgeTone($reg['TrangThai'] ?? '') }}">{{ $reg['TrangThai'] ?? '' }}</span></td>
                    <td>
                        {{ $reg['MaLop'] ?: '—' }}
                        @if(!empty($reg['PhanHoi']))<small>{{ $reg['PhanHoi'] }}</small>@endif
                        @if(!empty($reg['NguoiXuLy']))<small>xử lý: {{ $reg['NguoiXuLy'] }} · {{ $reg['XuLyLucText'] ?? '' }}</small>@endif
                    </td>
                    <td>
                        @if(($reg['TrangThai'] ?? '') === 'Chờ xếp lớp')
                            <form method="post" action="/enrollment/requests/reject" class="actions">
                                @csrf
                                <input type="hidden" name="id" value="{{ $reg['MaDangKyKhoa'] ?? '' }}">
                                <input name="lyDo" maxlength="300" placeholder="Lý do từ chối...">
                                <button class="btn tiny ghost">Từ chối</button>
                            </form>
                        @elseif(($reg['TrangThai'] ?? '') === 'Đã xếp lớp')
                            <a class="btn tiny ghost" href="/class/{{ $reg['MaLop'] }}">Mở lớp</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty">Không có đơn phù hợp bộ lọc.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
@endsection

