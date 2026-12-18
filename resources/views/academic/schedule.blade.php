@extends('layout')
@section('content')
    @php($D = \App\Support\Display::class)
    <section class="stats">
        @include('partials.stat', ['label' => 'Tuần', 'value' => $plan['label'], 'hint' => 'Thứ Hai → Chủ Nhật'])
        @include('partials.stat', ['label' => 'Buổi học', 'value' => $plan['sessions'], 'hint' => count($classes) . ' lớp trong phạm vi'])
        @include('partials.stat', ['label' => 'Hôm nay', 'value' => $D::WEEKDAYS[$D::weekdayOf(now())], 'hint' => now()->format('d/m/Y')])
        @include('partials.stat', ['label' => 'Ngày có lớp', 'value' => count(array_filter($plan['days'], fn ($day) => $day['sessions'])), 'tone' => 'good', 'hint' => 'trong 7 ngày'])
    </section>

    <form class="toolbar" method="get" action="/academic/schedule">
        <a class="btn small ghost" href="/academic/schedule?week={{ $plan['prev'] }}">← Tuần trước</a>
        <a class="btn small ghost" href="/academic/schedule?week={{ $plan['today'] }}">Tuần này</a>
        <a class="btn small ghost" href="/academic/schedule?week={{ $plan['next'] }}">Tuần sau →</a>
        <input type="date" name="week" value="{{ $plan['start'] }}">
        <button class="btn small">Xem tuần</button>
        <span class="muted">{{ $plan['label'] }} · {{ $plan['sessions'] }} buổi</span>
    </form>

    <section class="week">
        @foreach($plan['days'] as $day)
            <div class="week-day {{ $day['today'] ? 'today' : '' }} {{ $day['weekend'] ? 'weekend' : '' }}">
                <h3>{{ $day['label'] }} <span class="muted">{{ $day['short'] }}</span></h3>
                @forelse($day['sessions'] as $session)
                    <a class="session" href="/class/{{ urlencode($session['MaLop']) }}">
                        <strong>{{ $session['BatDau'] }}–{{ $session['KetThuc'] }}</strong>
                        <span>{{ $session['TenLop'] }} · {{ $session['MaLop'] }}</span>
                        <small>{{ $session['KyNang'] }}</small>
                        <small>{{ $session['Phong'] }} · GV {{ $session['GiaoVien'] }}</small>
                    </a>
                @empty
                    <p class="empty">Không có buổi học</p>
                @endforelse
            </div>
        @endforeach
    </section>

    <section class="card">
        <div class="card-head">
            <h2>Lớp trong phạm vi ({{ count($classes) }})</h2>
            <span class="muted">Lịch lặp theo tuần, giới hạn trong khoảng ngày khai giảng → kết thúc</span>
        </div>
        <table class="table compact">
            <thead><tr><th>Mã lớp</th><th>Tên lớp</th><th>Lịch học</th><th>Phòng</th><th>Trạng thái</th><th></th></tr></thead>
            <tbody>
            @forelse($classes as $class)
                <tr>
                    <td>{{ $class['MaLop'] }}</td>
                    <td>{{ $class['TenLop'] ?? '' }}</td>
                    <td>{{ $D::schedule((array) ($class['ThuTrongTuan'] ?? []), $class['GioBatDau'] ?? null, $class['GioKetThuc'] ?? null) }}</td>
                    <td>{{ $class['MaPhong'] ?? '—' }}</td>
                    <td>@status($class['TrangThai'] ?? '')</td>
                    <td><a class="btn tiny ghost" href="/class/{{ urlencode($class['MaLop']) }}">Chi tiết</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty">Chưa có lớp nào có lịch học</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
@endsection
