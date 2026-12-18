@extends('layout')
@section('content')
    @php($D = \App\Support\Display::class)
    <section class="stats">
        @include('partials.stat', ['label' => 'Lớp ghi nhận', 'value' => $totals['classes'], 'hint' => $mode === 'student' ? 'trong phạm vi học vụ' : 'theo bộ lọc'])
        @include('partials.stat', ['label' => 'Buổi học', 'value' => $totals['sessions'], 'hint' => $totals['present'] . '/' . $totals['attendance'] . ' lượt có mặt'])
        @include('partials.stat', [
            'label' => 'Tỷ lệ chuyên cần',
            'value' => $totals['attendance'] > 0 ? (int) round($totals['present'] * 100 / $totals['attendance']) . '%' : '—',
            'tone' => $totals['attendance'] > 0 && $totals['present'] * 100 / $totals['attendance'] >= 80 ? 'good' : 'warn',
        ])
        @if($mode === 'student')
            @include('partials.stat', ['label' => 'Học phí', 'value' => $D::money($totals['fee']), 'hint' => 'đã đóng ' . $D::money($totals['paid'])])
            @include('partials.stat', ['label' => 'Còn nợ', 'value' => $D::money($totals['debt']), 'tone' => $totals['debt'] > 0 ? 'bad' : 'good'])
        @endif
    </section>

    @if($mode === 'student' && $student)
        <section class="card">
            <div class="card-head">
                <h2>{{ $student['HoTen'] ?? $studentId }}</h2>
                <span class="muted">
                    {{ $studentId }} · {{ $student['SDT'] ?? '—' }}
                    @if(!empty($student['NgaySinh'])) · sinh {{ $D::date($student['NgaySinh']) }}@endif
                </span>
            </div>
            <p class="muted">Học bạ tổng hợp từ ghi danh, điểm danh, sổ điểm và thanh toán của học viên.</p>
        </section>
    @endif

    <form class="toolbar" method="get" action="/academic/history">
        @if($mode !== 'student' || $studentId === '')
            <select name="student">
                <option value="">Tất cả học viên</option>
                @foreach($students as $maHV => $hoTen)
                    <option value="{{ $maHV }}" @selected(($filters['student'] ?? '') === (string) $maHV)>{{ $maHV }} · {{ $hoTen }}</option>
                @endforeach
            </select>
        @endif
        <select name="class">
            <option value="">Mọi lớp</option>
            @foreach($classes as $class)
                <option value="{{ $class['MaLop'] }}" @selected(($filters['class'] ?? '') === (string) $class['MaLop'])>{{ $class['MaLop'] }} · {{ $class['TenLop'] ?? '' }}</option>
            @endforeach
        </select>
        <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" title="Từ ngày">
        <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" title="Đến ngày">
        <button class="btn small">Xem học vụ</button>
        <a class="btn small ghost" href="/academic/history">Xoá lọc</a>
        <span class="muted">{{ count($rows) }} lớp · {{ count($sessions) }} buổi gần nhất</span>
    </form>

    @if($mode === 'student' && !$student)
        <div class="alert warn">Không tìm thấy học viên {{ $studentId }} trong phạm vi bạn được xem.</div>
    @elseif(!$rows)
        <section class="card"><p class="empty">Chưa có dữ liệu học vụ cho bộ lọc này.</p></section>
    @else
        <section class="card">
            <div class="card-head">
                <h2>{{ $mode === 'student' ? 'Kết quả theo lớp' : 'Bảng tổng hợp lớp' }}</h2>
                <span class="muted">Điểm đọc từ sổ điểm · chuyên cần từ điểm danh</span>
            </div>
            <table class="table">
                <thead>
                    <tr>
                        <th>Lớp</th><th>Khoá học</th><th>Giáo viên</th><th>Thời gian</th>
                        <th>Chuyên cần</th><th>Buổi</th>
                        @if($mode === 'student')<th>Tổng kết</th><th>Học phí</th><th>Đã đóng</th><th>Còn nợ</th>@endif
                    </tr>
                </thead>
                <tbody>
                @foreach($rows as $row)
                    <tr>
                        <td>
                            <a href="/class/{{ $row['MaLop'] }}">{{ $row['MaLop'] }}</a>
                            <small>{{ $row['TenLop'] }}</small>
                            @if(!empty($row['TrangThaiDangKy']))
                                <small class="muted">Ghi danh: {{ $row['TrangThaiDangKy'] }}</small>
                            @endif
                        </td>
                        <td>{{ $row['KhoaHoc'] ?: '—' }}</td>
                        <td>{{ $row['GiaoVien'] ?: '—' }}</td>
                        <td>
                            {{ $row['NgayBatDau'] ?: '—' }}
                            <small>→ {{ $row['NgayKetThuc'] ?: '—' }}</small>
                        </td>
                        <td>
                            @if($row['Attendance']['rate'] === null)
                                <span class="muted">Chưa điểm danh</span>
                            @else
                                <div class="meter"><span style="width:{{ $row['Attendance']['rate'] }}%"></span></div>
                                <small>{{ $row['Attendance']['present'] }}/{{ $row['Attendance']['total'] }} · {{ $row['Attendance']['rate'] }}%</small>
                            @endif
                        </td>
                        <td>
                            {{ $row['Sessions']['total'] }}
                            <small>{{ $row['Sessions']['taught'] }} đã dạy · {{ $row['Sessions']['cancelled'] }} huỷ</small>
                        </td>
                        @if($mode === 'student')
                            <td>
                                @if($row['Grade'])
                                    <strong>{{ $D::number($row['Grade']['diem_tong_ket'] ?? null, 2) }}</strong>
                                    <small><span class="badge {{ $D::rankTone($row['Grade']['diem_tong_ket'] ?? null) }}">{{ $D::rank($row['Grade']['diem_tong_ket'] ?? null) }}</span></small>
                                @else
                                    <span class="muted">Chưa có điểm</span>
                                @endif
                            </td>
                            <td>@money($row['HocPhi'])</td>
                            <td>@money($row['DaDong'])</td>
                            <td class="{{ $row['ConNo'] > 0 ? 'text-bad' : 'text-good' }}">@money($row['ConNo'])</td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
                @if($mode === 'student')
                    <tfoot>
                        <tr>
                            <th colspan="7">Tổng cộng</th>
                            <th>@money($totals['fee'])</th>
                            <th>@money($totals['paid'])</th>
                            <th class="{{ $totals['debt'] > 0 ? 'text-bad' : 'text-good' }}">@money($totals['debt'])</th>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </section>

        <section class="card">
            <div class="card-head">
                <h2>Buổi học gần nhất</h2>
                <span class="muted">Tối đa 80 buổi trong khoảng thời gian đã lọc</span>
            </div>
            <table class="table compact">
                <thead><tr><th>Ngày</th><th>Giờ</th><th>Lớp</th><th>Loại</th><th>Trạng thái</th>@if($mode === 'student')<th>Có mặt</th>@endif</tr></thead>
                <tbody>
                @forelse($sessions as $session)
                    <tr>
                        <td>{{ $session['NgayText'] }}</td>
                        <td>{{ $session['BatDau'] }}–{{ $session['KetThuc'] }}</td>
                        <td>{{ $session['MaLop'] }}<small>{{ $session['TenLop'] }}</small></td>
                        <td>{{ $session['LoaiBuoi'] }}</td>
                        <td><span class="badge {{ $session['TrangThai'] === 'Đã dạy' ? 'good' : ($session['TrangThai'] === 'Đã huỷ' ? 'bad' : 'muted') }}">{{ $session['TrangThai'] ?: '—' }}</span></td>
                        @if($mode === 'student')
                            <td>
                                @if($session['CoMat'] === null)
                                    <span class="muted">—</span>
                                @else
                                    <span class="badge {{ $session['CoMat'] ? 'good' : 'bad' }}">{{ $session['CoMat'] ? 'Có mặt' : 'Vắng' }}</span>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $mode === 'student' ? 6 : 5 }}" class="empty">Không có buổi học trong khoảng thời gian này</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    @endif
@endsection
