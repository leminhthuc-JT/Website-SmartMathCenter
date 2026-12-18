@extends('layout')
@section('content')
    @php
        $D = \App\Support\Display::class;
        $base = array_filter(['skill' => $skill, 'date' => $date, 'start' => $from, 'end' => $to, 'slot_class' => $slotClass], fn ($v) => $v !== '');
        $dayLabels = [2 => 'T2', 3 => 'T3', 4 => 'T4', 5 => 'T5', 6 => 'T6', 7 => 'T7', 8 => 'CN'];
    @endphp

    <section class="stats">
        @include('partials.stat', ['label' => 'Giáo viên', 'value' => $load['totals']['teachers'], 'hint' => 'đang làm việc', 'tone' => 'good'])
        @include('partials.stat', ['label' => 'Lượt dạy / tuần', 'value' => $load['totals']['sessions'], 'hint' => 'theo lịch lớp phụ trách'])
        @include('partials.stat', ['label' => 'Tổng giờ / tuần', 'value' => $D::number($load['totals']['hours'], 1) . 'h', 'hint' => $load['label']])
        @include('partials.stat', ['label' => 'Cảnh báo', 'value' => $load['totals']['warnings'], 'hint' => 'quá tải / dồn lớp', 'tone' => $load['totals']['warnings'] > 0 ? 'warn' : 'good'])
        @include('partials.stat', ['label' => 'Buổi đã đồng bộ', 'value' => $graphSessions ?? '—', 'hint' => 'từ sổ buổi học'])
    </section>

    <form class="toolbar" method="get" action="/workload">
        <a class="btn small ghost" href="/workload?week={{ $prev }}">‹ Tuần trước</a>
        <input type="date" name="week" value="{{ $week }}">
        <button class="btn small">Xem tuần</button>
        <a class="btn small ghost" href="/workload?week={{ $today }}">Tuần này</a>
        <a class="btn small ghost" href="/workload?week={{ $next }}">Tuần sau ›</a>
        <span class="muted">Tải kế hoạch tính từ lịch cố định; buổi thực tế đọc từ sổ buổi học</span>
    </form>

    <div class="grid two">
        <section class="card">
            <div class="card-head"><h2>Heatmap theo ngày</h2><span class="muted">số lớp · số giờ</span></div>
            <table class="table compact">
                <thead>
                <tr>
                    <th>Giáo viên</th>
                    @foreach($dayLabels as $day => $label)<th>{{ $label }}</th>@endforeach
                </tr>
                </thead>
                <tbody>
                @forelse($load['rows'] as $row)
                    <tr>
                        <td><a href="/timesheet?gv={{ urlencode($row['MaNS']) }}">{{ $row['MaNS'] }}</a><br><small class="muted">{{ $row['HoTen'] }}</small></td>
                        @foreach($dayLabels as $day => $label)
                            @php
                                $count = (int) ($row['daySessions'][$day] ?? 0);
                                $hours = (float) ($row['dayHours'][$day] ?? 0);
                                $tone = $count >= 3 ? 'bad' : ($count === 2 ? 'warn' : ($count === 1 ? 'ok' : 'muted'));
                            @endphp
                            <td>
                                @if($count > 0)
                                    <span class="badge {{ $tone }}">{{ $count }} · {{ $D::number($hours, 1) }}h</span>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">Chưa có nhân sự đang làm việc</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>

        <section class="card">
            <div class="card-head"><h2>Cảnh báo tải</h2><span class="muted">ngưỡng 12h/tuần · 3 lớp/ngày</span></div>
            <ul class="list">
                @forelse($load['rows'] as $row)
                    @continue(!$row['warnings'])
                    <li>
                        <span>{{ $row['MaNS'] }} · {{ $row['HoTen'] }}</span>
                        <strong>
                            @foreach($row['warnings'] as $warning)
                                <span class="badge warn">{{ $warning }}</span>
                            @endforeach
                        </strong>
                    </li>
                @empty
                    <li class="empty">Không có giáo viên nào vượt ngưỡng 🎉</li>
                @endforelse
            </ul>
            <p class="hint">Gợi ý: dùng bảng bên dưới để tìm người rảnh và khung giờ trống trước khi phân công.</p>
        </section>
    </div>

    <section class="card">
        <div class="card-head"><h2>Bảng tải chi tiết</h2><span class="muted">{{ $load['label'] }}</span></div>
        <table class="table">
            <thead><tr><th>Giáo viên</th><th>Loại</th><th>Lớp</th><th>Học viên</th><th>Buổi KH</th><th>Giờ KH</th><th>Buổi thực tế</th><th>Đã dạy</th><th>Huỷ</th><th>Dạy thay</th><th>Bị thay</th></tr></thead>
            <tbody>
            @forelse($load['rows'] as $row)
                <tr>
                    <td><a href="/data/NhanSu?q={{ urlencode($row['MaNS']) }}">{{ $row['MaNS'] }}</a><br><small class="muted">{{ $row['HoTen'] }}</small></td>
                    <td>{{ $row['LoaiNS'] }}</td>
                    <td>{{ count($row['classes']) }} <small class="muted">{{ implode(', ', $row['classes']) }}</small></td>
                    <td>{{ $row['students'] }}</td>
                    <td>{{ $row['planSessions'] }}</td>
                    <td>{{ $D::number($row['planHours'], 1) }}h</td>
                    <td>{{ $row['actual'] }}</td>
                    <td>{{ $row['taught'] }}</td>
                    <td>{{ $row['cancelled'] }}</td>
                    <td>{{ $row['substitute'] }}</td>
                    <td>{{ $row['replaced'] }}</td>
                </tr>
            @empty
                <tr><td colspan="11" class="empty">Chưa có dữ liệu</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    <section class="card">
        <div class="card-head">
            <h2>Gợi ý giáo viên cho khung giờ</h2>
            <span class="muted">Kinh nghiệm cùng khoá · tải tuần · lịch bận thực tế</span>
        </div>
        <form class="toolbar" method="get" action="/workload#suggest">
            <select name="skill">
                <option value="">— chọn khoá học —</option>
                @foreach($skills as $item)
                    <option value="{{ $item['MaKyNang'] }}" @selected($skill === (string) $item['MaKyNang'])>{{ $item['MaKyNang'] }} · {{ $item['TenKyNang'] ?? '' }}</option>
                @endforeach
            </select>
            <input type="date" name="date" value="{{ $date }}">
            <input type="time" name="start" value="{{ $from }}">
            <input type="time" name="end" value="{{ $to }}">
            <button class="btn small">Gợi ý</button>
        </form>
        @if($suggestions !== null)
            @if($suggestions)
                <table class="table compact">
                    <thead><tr><th>Giáo viên</th><th>Điểm</th><th>Trạng thái giờ</th><th>Kinh nghiệm</th><th>Lý do</th><th></th></tr></thead>
                    <tbody>
                    @foreach($suggestions as $item)
                        <tr>
                            <td>{{ $item['MaNS'] }}<br><small class="muted">{{ $item['HoTen'] }}</small></td>
                            <td><span class="badge {{ $item['score'] >= 8 ? 'good' : ($item['score'] >= 5 ? 'ok' : 'warn') }}">{{ $D::number($item['score'], 1) }}</span></td>
                            <td>
                                <span class="badge {{ $item['free'] ? 'good' : 'bad' }}">{{ $item['free'] ? 'Rảnh' : 'Bận' }}</span>
                                @if(!$item['free'])<small class="muted">{{ $item['busyWith'] }}</small>@endif
                            </td>
                            <td>{{ $item['experience'] }} lớp<small class="muted"> · {{ $D::number($item['hours'], 1) }}h/tuần</small></td>
                            <td><small>{{ implode(' · ', $item['reasons']) }}</small></td>
                            <td><a class="btn tiny ghost" href="/data/NhanSu?q={{ urlencode($item['MaNS']) }}">Hồ sơ</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @else
                <p class="empty">Không có giáo viên phù hợp. Kiểm tra lại khoá học / khung giờ.</p>
            @endif
        @else
            <p class="muted">Chọn khoá học và khung giờ để nhận gợi ý (ví dụ buổi cần dạy thay).</p>
        @endif
    </section>

    <section class="card">
        <div class="card-head">
            <h2>Tìm khung giờ trống cho lớp</h2>
            <span class="muted">14 ngày tới · phòng, giáo viên và toàn bộ học viên đều rảnh</span>
        </div>
        <form class="toolbar" method="get" action="/workload#slots">
            <select name="slot_class">
                <option value="">— chọn lớp —</option>
                @foreach($classes as $class)
                    <option value="{{ $class['MaLop'] }}" @selected($slotClass === (string) $class['MaLop'])>{{ $class['MaLop'] }} · {{ $class['TenLop'] ?? '' }}</option>
                @endforeach
            </select>
            <button class="btn small">Tìm khung giờ</button>
            @if($slotClass !== '')
                <a class="btn small ghost" href="/schedule?lop={{ urlencode($slotClass) }}">Mở sổ buổi học</a>
            @endif
        </form>
        @if($slotClass !== '')
            @if($slots)
                <table class="table compact">
                    <thead><tr><th>Ngày</th><th>Thứ</th><th>Giờ</th><th>Phòng</th><th>Giáo viên</th><th>Học viên rảnh</th><th></th></tr></thead>
                    <tbody>
                    @foreach($slots as $slot)
                        <tr>
                            <td>{{ $D::date($slot['date']) }}</td>
                            <td>{{ $slot['weekday'] }}</td>
                            <td><strong>{{ $slot['start'] }}–{{ $slot['end'] }}</strong></td>
                            <td>{{ $slot['room'] }}</td>
                            <td>{{ $slot['teacher'] }}</td>
                            <td>{{ $slot['students'] }}/{{ $slot['students'] }}</td>
                            <td><a class="btn tiny ghost" href="/schedule?lop={{ urlencode($slotClass) }}&week={{ $slot['date'] }}">Xếp buổi</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <p class="hint">Sang trang Sổ buổi học, mở buổi cần đổi và dùng nút “Tạo buổi bù” với ngày/giờ này.</p>
            @else
                <p class="empty">Không tìm thấy khung giờ trống trong 14 ngày tới — thử đổi phòng hoặc giáo viên.</p>
            @endif
        @endif
    </section>
@endsection
