@extends('layout')
@section('content')
    @php($D = \App\Support\Display::class)
    <section class="stats">
        @include('partials.stat', ['label' => 'Sĩ số', 'value' => $enrolled . '/' . $capacity, 'hint' => ($capacity > 0 ? (int) round($enrolled * 100 / $capacity) : 0) . '% lấp đầy', 'tone' => 'good'])
        @include('partials.stat', ['label' => 'Học phí khoá', 'value' => $D::money($fee), 'hint' => 'đơn giá × số buổi'])
        @include('partials.stat', ['label' => 'Điểm trung bình', 'value' => $avgScore === null ? '—' : $D::number($avgScore, 2), 'hint' => $D::rank($avgScore), 'tone' => $D::rankTone($avgScore)])
        @include('partials.stat', ['label' => 'Chuyên cần TB', 'value' => $avgAttendance === null ? '—' : $D::number($avgAttendance, 0) . '%'])
        @include('partials.stat', ['label' => 'Buổi tới', 'value' => $next ? $D::date($next) : '—', 'hint' => $next ? $D::WEEKDAYS[$D::weekdayOf(\Illuminate\Support\Carbon::parse($next))] : 'chưa xếp lịch'])
    </section>

    <div class="grid two">
        <section class="card">
            <div class="card-head">
                <h2>Thông tin lớp {{ $class['MaLop'] }}</h2>
                <span class="badge {{ $class['_cached'] ?? false ? 'warn' : 'muted' }}">{{ ($class['_cached'] ?? false) ? 'bản lưu tạm' : 'truy vấn trực tiếp' }}</span>
            </div>
            <ul class="list">
                <li><span>Tên lớp</span><strong>{{ $class['TenLop'] ?? '—' }}</strong></li>
                <li><span>Khoá học</span><strong>{{ $skill['TenKyNang'] ?? $class['MaKyNang'] ?? '—' }}</strong></li>
                <li><span>Giáo viên chính</span><strong>{{ $teacher['HoTen'] ?? $class['MaGiaoVien'] ?? '—' }}</strong></li>
                <li><span>Phòng học</span><strong>{{ $room['TenPhong'] ?? ($class['MaPhong'] ?? '—') }}</strong></li>
                <li><span>Lịch học</span><strong>{{ $D::schedule((array) ($class['ThuTrongTuan'] ?? []), $class['GioBatDau'] ?? null, $class['GioKetThuc'] ?? null) }}</strong></li>
                <li><span>Khai giảng / kết thúc</span><strong>{{ $D::date($class['NgayBatDau'] ?? null) }} → {{ $D::date($class['NgayKetThuc'] ?? null) }}</strong></li>
                <li><span>Trạng thái</span><strong>@status($class['TrangThai'] ?? '')</strong></li>
            </ul>
            <div class="quick">
                @if($canEdit)
                    <a class="btn small" href="/data/LopHoc?edit={{ urlencode($class['MaLop']) }}">Sửa lớp</a>
                @endif
                <a class="btn small ghost" href="/academic/attendance?class={{ urlencode($class['MaLop']) }}">Điểm danh</a>
                <a class="btn small ghost" href="/academic/grades?class={{ urlencode($class['MaLop']) }}">Sổ điểm</a>
                <a class="btn small ghost" href="?refresh=1">Bỏ qua cache</a>
            </div>
        </section>

        <section class="card">
            <div class="card-head"><h2>Buổi học gần đây</h2><span class="muted">8 buổi mới nhất</span></div>
            <table class="table compact">
                <thead><tr><th>Ngày</th><th>Thứ</th><th></th></tr></thead>
                <tbody>
                @forelse(array_reverse($sessions) as $day)
                    <tr>
                        <td>{{ $D::date($day) }}</td>
                        <td>{{ $D::WEEKDAYS[$D::weekdayOf(\Illuminate\Support\Carbon::parse($day))] }}</td>
                        <td><a class="btn tiny ghost" href="/academic/attendance?class={{ urlencode($class['MaLop']) }}&date={{ $day }}">Xem điểm danh</a></td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="empty">Lớp chưa có buổi học nào (kiểm tra ngày khai giảng)</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    </div>

    <section class="card">
        <div class="card-head">
            <h2>Danh sách học viên ({{ count($roster) }})</h2>
            <span class="muted">Chuyên cần và điểm lấy từ bản ghi đồng bộ</span>
        </div>
        <table class="table">
            <thead><tr><th>Mã HV</th><th>Họ tên</th><th>SĐT</th><th>Ngày ghi danh</th><th>Chuyên cần</th><th>Điểm TK</th><th>Xếp loại</th><th>Trạng thái</th></tr></thead>
            <tbody>
            @forelse($roster as $student)
                <tr>
                    <td>{{ $student['MaHV'] }}</td>
                    <td>{{ $student['HoTen'] }}</td>
                    <td>{{ $student['SDT'] }}</td>
                    <td>{{ $student['NgayDangKy'] }}</td>
                    <td>
                        @if($student['TyLe'] === null)
                            <span class="badge muted">Chưa điểm danh</span>
                        @else
                            <span class="badge {{ $student['TyLe'] >= 90 ? 'good' : ($student['TyLe'] >= 80 ? 'ok' : 'bad') }}">{{ $student['TyLe'] }}%</span>
                            <small>{{ $student['BuoiCoMat'] }}/{{ $student['BuoiHoc'] }}</small>
                        @endif
                    </td>
                    <td>{{ $student['DiemTongKet'] === null ? '—' : $D::number($student['DiemTongKet'], 2) }}</td>
                    <td>@if($student['XepLoai'])<span class="badge {{ $D::rankTone($student['DiemTongKet']) }}">{{ $student['XepLoai'] }}</span>@else — @endif</td>
                    <td>@status($student['TrangThaiDangKy'])</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty">Lớp chưa có học viên. Hãy ghi danh tại mục <a href="/data/DangKy">Ghi danh</a>.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
@endsection
