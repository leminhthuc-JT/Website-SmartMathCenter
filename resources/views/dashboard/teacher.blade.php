<section class="stats">
    @include('partials.stat', ['label' => 'Lớp phụ trách', 'value' => count($classes), 'hint' => $todayCount . ' lớp có buổi hôm nay', 'tone' => 'good'])
    @include('partials.stat', ['label' => 'Học viên', 'value' => $students, 'hint' => 'trong các lớp của bạn'])
    @include('partials.stat', ['label' => 'Chuyên cần 7 ngày', 'value' => $attendance['rate'] === null ? '—' : $attendance['rate'] . '%', 'hint' => $attendance['present'] . '/' . $attendance['total'] . ' lượt'])
    @include('partials.stat', ['label' => 'Dòng điểm đã nhập', 'value' => $graded, 'tone' => 'warn'])
</section>

<section class="card">
    <div class="card-head">
        <h2>Lịch dạy & thao tác nhanh</h2>
        <span class="muted">Hôm nay: {{ \App\Support\Display::WEEKDAYS[\App\Support\Display::weekdayOf(now())] }} {{ now()->format('d/m/Y') }}</span>
    </div>
    <table class="table">
        <thead><tr><th>Lớp</th><th>Lịch</th><th>Sĩ số</th><th>Buổi tới</th><th>Điểm TB</th><th>Chuyên cần</th><th></th></tr></thead>
        <tbody>
        @forelse($classes as $row)
            @php($class = $row['class'])
            <tr class="{{ $row['today'] ? 'row-highlight' : '' }}">
                <td>
                    <a href="/class/{{ $class['MaLop'] }}">{{ $class['MaLop'] }}</a>
                    <small>{{ $class['TenLop'] ?? '' }} · {{ $row['main'] ? 'GV chính' : 'Dạy thay' }}</small>
                </td>
                <td>{{ \App\Support\Display::schedule((array) ($class['ThuTrongTuan'] ?? []), $class['GioBatDau'] ?? null, $class['GioKetThuc'] ?? null) }}</td>
                <td>{{ $row['students'] }}/{{ $row['capacity'] }}</td>
                <td>{{ $row['next'] ? \App\Support\Display::date($row['next']) : '—' }}</td>
                <td>{{ $row['avgScore'] === null ? '—' : \App\Support\Display::number($row['avgScore'], 2) }}</td>
                <td>{{ $row['attendance'] === null ? '—' : \App\Support\Display::number($row['attendance'], 0) . '%' }}</td>
                <td class="actions">
                    <a class="btn small" href="/academic/attendance?class={{ urlencode($class['MaLop']) }}">Điểm danh</a>
                    <a class="btn small ghost" href="/academic/grades?class={{ urlencode($class['MaLop']) }}">{{ $row['main'] ? 'Nhập điểm' : 'Xem điểm' }}</a>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">Bạn chưa được phân công lớp nào</td></tr>
        @endforelse
        </tbody>
    </table>
</section>

<section class="card">
    <div class="card-head"><h2>Học viên cần quan tâm</h2><span class="muted">Chuyên cần dưới 80%</span></div>
    <table class="table">
        <thead><tr><th>Học viên</th><th>Lớp</th><th>Đã vắng</th><th>Chuyên cần</th></tr></thead>
        <tbody>
        @forelse($atRisk as $item)
            <tr>
                <td><a href="/data/HocVien?q={{ urlencode($item['MaHV']) }}">{{ $item['MaHV'] }}</a></td>
                <td><a href="/class/{{ $item['MaLop'] }}">{{ $item['MaLop'] }}</a></td>
                <td>{{ $item['absent'] }} buổi</td>
                <td><span class="badge bad">{{ $item['rate'] }}%</span></td>
            </tr>
        @empty
            <tr><td colspan="4" class="empty">Không có học viên nào vắng nhiều 🎉</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
