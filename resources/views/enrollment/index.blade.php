@extends('layout')
@section('content')
    @php($D = \App\Support\Display::class)
    <section class="stats">
        @include('partials.stat', ['label' => 'Bước 1 · Học viên', 'value' => $student ? $student['MaHV'] : 'Chưa chọn', 'hint' => $student ? ($student['HoTen'] ?? '') : 'Tìm theo mã, họ tên hoặc SĐT', 'tone' => $student ? 'good' : ''])
        @include('partials.stat', ['label' => 'Bước 2 · Khoá học', 'value' => $skill['TenKyNang'] ?? 'Chưa chọn', 'hint' => $skill ? ($skill['SoBuoi'] ?? 0) . ' buổi · học phí ' . $D::money($fee) : 'Chọn khoá để xem lớp'])
        @include('partials.stat', ['label' => 'Bước 3 · Lớp học', 'value' => count($classes) . ' lớp', 'hint' => 'Chỉ lớp còn chỗ mới ghi danh được', 'tone' => 'warn'])
    </section>

    <form class="toolbar" method="get" action="/enrollment">
        <input type="search" name="q" value="{{ $q }}" placeholder="Nhập mã học viên, họ tên hoặc số điện thoại...">
        <button class="btn small">Tìm học viên</button>
        @if($studentId !== '')
            <a class="btn small ghost" href="/enrollment?skill={{ urlencode($skillId) }}">Đổi học viên</a>
        @endif
        <span class="muted">Ghi danh dùng chung quy tắc với phiếu ghi danh (sĩ số, trùng lịch, học phí).</span>
    </form>

    @if($q !== '' && !$student)
        <section class="card">
            <div class="card-head"><h2>Kết quả tra cứu “{{ $q }}”</h2><span class="muted">{{ count($candidates) }} học viên</span></div>
            <table class="table compact">
                <thead><tr><th>Mã HV</th><th>Họ tên</th><th>SĐT</th><th>Trạng thái</th><th></th></tr></thead>
                <tbody>
                @forelse($candidates as $candidate)
                    <tr>
                        <td>{{ $candidate['MaHV'] }}</td>
                        <td>{{ $candidate['HoTen'] ?? '' }}</td>
                        <td>{{ $candidate['SDT'] ?? '—' }}</td>
                        <td>@status($candidate['TrangThai'] ?? '')</td>
                        <td><a class="btn tiny" href="/enrollment?student={{ urlencode($candidate['MaHV']) }}&skill={{ urlencode($skillId) }}&q={{ urlencode($q) }}">Chọn</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">Không tìm thấy học viên phù hợp. Thử mã khác hoặc tạo hồ sơ tại mục Học viên.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    @endif
    @if($student)
        <section class="card">
            <div class="card-head">
                <h2>Học viên {{ $student['MaHV'] }}</h2>
                @status($student['TrangThai'] ?? '')
            </div>
            <ul class="list">
                <li><span>Họ tên</span><strong>{{ $student['HoTen'] ?? '—' }}</strong></li>
                <li><span>Số điện thoại</span><strong>{{ $student['SDT'] ?? '—' }}</strong></li>
                <li><span>SĐT phụ huynh</span><strong>{{ $student['SDTPhuHuynh'] ?? '—' }}</strong></li>
                <li><span>Ngày gia nhập</span><strong>{{ $D::date($student['NgayGiaNhap'] ?? null) }}</strong></li>
            </ul>
        </section>

        @if($skills)
            <form class="toolbar" method="get" action="/enrollment">
                <input type="hidden" name="student" value="{{ $student['MaHV'] }}">
                <input type="hidden" name="q" value="{{ $q }}">
                <select name="skill" onchange="this.form.submit()">
                    @foreach($skills as $row)
                        <option value="{{ $row['MaKyNang'] }}" @selected($skillId === (string) $row['MaKyNang'])>{{ $row['MaKyNang'] }} · {{ $row['TenKyNang'] }} · {{ $D::money((float) ($row['DonGia'] ?? 0) * (int) ($row['SoBuoi'] ?? 0)) }}</option>
                    @endforeach
                </select>
                <button class="btn small">Xem lớp của khoá</button>
                <span class="muted">{{ $skill['SoBuoi'] ?? 0 }} buổi · {{ $D::money($skill['DonGia'] ?? 0) }}/buổi</span>
            </form>
        @endif

        <section class="card">
            <div class="card-head">
                <h2>Lớp của khoá {{ $skill['TenKyNang'] ?? $skillId }}</h2>
                <span class="muted">Học phí khoá: {{ $D::money($fee) }}</span>
            </div>
            <table class="table">
                <thead><tr><th>Mã lớp</th><th>Tên lớp</th><th>Giáo viên</th><th>Lịch học</th><th>Sĩ số</th><th>Trạng thái</th><th></th></tr></thead>
                <tbody>
                @forelse($classes as $class)
                    <tr>
                        <td>{{ $class['MaLop'] }}</td>
                        <td>{{ $class['TenLop'] ?? '' }}<small>{{ $class['MaPhong'] ?? '' }}</small></td>
                        <td>{{ $class['GiaoVienTen'] }}</td>
                        <td>{{ $class['Thu'] }}</td>
                        <td>
                            {{ $class['SiSo'] }}/{{ $class['SucChua'] ?: '—' }}
                            @if($class['ConCho'] !== null)<small>{{ $class['ConCho'] }} chỗ trống</small>@endif
                        </td>
                        <td>@status($class['TrangThai'] ?? '')</td>
                        <td>
                            @if($class['blocker'])
                                <span class="badge bad">{{ $class['blocker'] }}</span>
                            @else
                                <form method="post" action="/enrollment" class="inline-form">
                                    @csrf
                                    <input type="hidden" name="MaHV" value="{{ $student['MaHV'] }}">
                                    <input type="hidden" name="MaLop" value="{{ $class['MaLop'] }}">
                                    <select name="HinhThucThanhToan" aria-label="Hình thức thanh toán">
                                        <option value="Online">Online (QR)</option>
                                        <option value="Trực tiếp">Trực tiếp</option>
                                    </select>
                                    <button class="btn small">Ghi danh</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">Khoá này chưa có lớp nào. Tạo lớp tại mục <a href="/data/LopHoc">Lớp học</a>.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    @else
        <section class="card">
            <p class="empty">Bước 1: tìm và chọn học viên. Sau đó chọn khoá học và lớp còn chỗ để tạo phiếu ghi danh.</p>
        </section>
    @endif
@endsection
