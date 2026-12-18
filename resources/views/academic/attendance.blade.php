@extends('layout')
@section('content')
    @php($D = \App\Support\Display::class)
    @if(!empty($error))<div class="alert error">{{ $error }}</div>@endif

    @if(!empty($readOnly))
        <section class="stats">
            @include('partials.stat', ['label' => 'Tổng lượt điểm danh', 'value' => count($history), 'hint' => 'ghi nhận trong sổ điểm danh', 'tone' => 'good'])
            @foreach($perClass as $maLop => $stat)
                @include('partials.stat', [
                    'label' => $classNames[$maLop] ?? $maLop,
                    'value' => $stat['total'] > 0 ? (int) round($stat['present'] * 100 / $stat['total']) . '%' : '—',
                    'hint' => $stat['present'] . '/' . $stat['total'] . ' buổi có mặt',
                    'tone' => $stat['total'] > 0 && $stat['present'] * 100 / $stat['total'] >= 80 ? 'good' : 'warn',
                ])
            @endforeach
        </section>
        <section class="card">
            <div class="card-head"><h2>Lịch sử điểm danh</h2><span class="muted">Mới nhất ở trên</span></div>
            <table class="table">
                <thead><tr><th>Ngày</th><th>Thứ</th><th>Lớp</th><th>Trạng thái</th><th>Lý do vắng</th></tr></thead>
                <tbody>
                @forelse($history as $row)
                    <tr>
                        <td>{{ $D::date($row['ngay_diem_danh']) }}</td>
                        <td>{{ $D::WEEKDAYS[$D::weekdayOf(\Illuminate\Support\Carbon::parse((string) $row['ngay_diem_danh']))] }}</td>
                        <td>{{ $classNames[$row['ma_lop']] ?? $row['ma_lop'] }}</td>
                        <td><span class="badge {{ $row['co_mat'] ? 'good' : 'bad' }}">{{ $row['co_mat'] ? 'Có mặt' : 'Vắng' }}</span></td>
                        <td>{{ $row['ly_do'] ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">Chưa có dữ liệu điểm danh cho bạn</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    @else
        <form class="toolbar" method="get" action="/academic/attendance">
            <select name="class" onchange="this.form.submit()">
                @foreach($classes as $item)
                    <option value="{{ $item['MaLop'] }}" @selected($classId === (string) $item['MaLop'])>{{ $item['MaLop'] }} · {{ $item['TenLop'] ?? '' }}</option>
                @endforeach
            </select>
            @if(!empty($sessionOptions))
                <select name="session" onchange="this.form.submit()">
                    @foreach($sessionOptions as $option)
                        <option value="{{ $option['MaBuoi'] }}" @selected($sessionId === (string) $option['MaBuoi'] || ($sessionId === '' && $loop->first))>
                            {{ $D::date($option['Ngay']) }} · {{ $D::time($option['GioBatDau']) }} · {{ $option['LoaiBuoi'] ?? 'Thường' }} · {{ $option['TrangThai'] ?? '' }}
                        </option>
                    @endforeach
                </select>
            @else
                <select name="date" onchange="this.form.submit()">
                    @foreach($sessions as $sessionDate)
                        <option value="{{ $sessionDate }}" @selected($date === $sessionDate)>{{ $D::date($sessionDate) }} · {{ $D::WEEKDAYS[$D::weekdayOf(\Illuminate\Support\Carbon::parse($sessionDate))] }}</option>
                    @endforeach
                    @if(!in_array($date, $sessions, true))
                        <option value="{{ $date }}" selected>{{ $D::date($date) }} (ngoài lịch)</option>
                    @endif
                </select>
            @endif
            <button class="btn small">Tải</button>
            <a class="btn small ghost" href="/export/attendance?{{ http_build_query(array_filter(['class' => $classId, 'from' => $date, 'to' => $date], fn ($v) => $v !== '')) }}">Xuất CSV</a>
            @if($todaySession)
                <span class="badge good">Hôm nay lớp có buổi học</span>
            @endif
            <span class="muted">{{ count($roster) }} học viên</span>
        </form>
        @if($session)
            <p class="muted">
                Buổi <strong>{{ $session['MaBuoi'] }}</strong> · GV {{ $session['MaGiaoVien'] }} · phòng {{ $session['MaPhong'] }}
                · <span class="badge {{ ($session['LoaiBuoi'] ?? '') === 'Dạy thay' ? 'good' : (($session['LoaiBuoi'] ?? '') === 'Dạy bù' ? 'warn' : 'muted') }}">{{ $session['LoaiBuoi'] ?? 'Thường' }}</span>
                @if(!empty($session['MaBuoiGoc'])) · bù cho buổi {{ $session['MaBuoiGoc'] }} @endif
                @if(!empty($session['MaGiaoVienGoc']) && ($session['MaGiaoVienGoc'] ?? '') !== ($session['MaGiaoVien'] ?? '')) · thay GV {{ $session['MaGiaoVienGoc'] }} @endif
            </p>
        @endif

        @if(!$class)
            <section class="card"><p class="empty">Bạn chưa phụ trách lớp nào.</p></section>
        @elseif(!$canEdit)
            <section class="card"><p class="empty">Bạn chỉ có quyền xem lớp này (không phải giáo viên phụ trách).</p></section>
        @else
            <form method="post" action="/academic/attendance">
                @csrf
                <input type="hidden" name="class" value="{{ $classId }}">
                <input type="hidden" name="date" value="{{ $date }}">
                @if($sessionId !== '')<input type="hidden" name="session" value="{{ $sessionId }}">@endif
                <section class="card">
                    <div class="card-head">
                        <h2>Điểm danh lớp {{ $classId }} · {{ $D::date($date) }}</h2>
                        <span class="muted">Đã lưu: {{ count($entries) }}/{{ count($roster) }} học viên</span>
                    </div>
                    <table class="table">
                        <thead><tr><th>Mã HV</th><th>Họ tên</th><th>Điểm danh</th><th>Lý do vắng</th><th>Chuyên cần</th></tr></thead>
                        <tbody>
                        @php($present = 0)
                        @foreach($roster as $student)
                            @php($entry = $entries[$student['MaHV']] ?? null)
                            @php($isPresent = $entry ? (bool) $entry['co_mat'] : true)
                            @php($present += $isPresent ? 1 : 0)
                            <tr>
                                <td>{{ $student['MaHV'] }}</td>
                                <td>{{ $student['HoTen'] }}</td>
                                <td class="radios">
                                    <label><input type="radio" name="entries[{{ $student['MaHV'] }}][co_mat]" value="1" @checked($isPresent)> Có mặt</label>
                                    <label><input type="radio" name="entries[{{ $student['MaHV'] }}][co_mat]" value="0" @checked(!$isPresent)> Vắng</label>
                                </td>
                                <td><input name="entries[{{ $student['MaHV'] }}][ly_do]" value="{{ $entry['ly_do'] ?? '' }}" placeholder="ốm, bận..."></td>
                                <td>{{ $student['TyLe'] === null ? '—' : $student['TyLe'] . '%' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <div class="form-actions">
                        <button class="btn">Lưu điểm danh</button>
                        <span class="muted">Mặc định có mặt: {{ $present }}/{{ count($roster) }}</span>
                    </div>
                </section>
            </form>
        @endif
    @endif
@endsection
