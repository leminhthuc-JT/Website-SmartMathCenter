<section class="stats">
    @include('partials.stat', ['label' => 'Lớp đã ghi danh', 'value' => count($rows), 'hint' => $attendance['present'] . ' buổi có mặt / ' . $attendance['total'] . ' lượt', 'tone' => 'good'])
    @include('partials.stat', ['label' => 'Điểm trung bình', 'value' => $avgScore === null ? '—' : \App\Support\Display::number($avgScore, 2), 'hint' => $rank, 'tone' => $rankTone])
    @include('partials.stat', ['label' => 'Học phí đã đóng', 'value' => \App\Support\Display::money($finance['paid']), 'hint' => 'trên ' . \App\Support\Display::money($finance['fee'])])
    @include('partials.stat', ['label' => 'Còn nợ', 'value' => \App\Support\Display::money($finance['debt']), 'tone' => $finance['debt'] > 0 ? 'bad' : 'good'])
</section>

<div class="grid two">
    @forelse($rows as $row)
        <section class="card">
            <div class="card-head">
                <h2><a href="/class/{{ $row['class']['MaLop'] }}">{{ $row['class']['MaLop'] }}</a> · {{ $row['skill']['TenKyNang'] ?? $row['class']['TenLop'] ?? '' }}</h2>
                @status($row['class']['TrangThai'] ?? '')
            </div>
            <ul class="list">
                <li><span>Giáo viên</span><strong>{{ $row['teacher']['HoTen'] ?? '—' }}</strong></li>
                <li><span>Phòng học</span><strong>{{ $row['room']['TenPhong'] ?? $row['class']['MaPhong'] ?? '—' }}</strong></li>
                <li><span>Lịch học</span><strong>{{ \App\Support\Display::schedule((array) ($row['class']['ThuTrongTuan'] ?? []), $row['class']['GioBatDau'] ?? null, $row['class']['GioKetThuc'] ?? null) }}</strong></li>
                <li><span>Buổi kế tiếp</span><strong>{{ $row['next'] ? \App\Support\Display::date($row['next'], 'd/m/Y') . ' (' . \App\Support\Display::WEEKDAYS[\App\Support\Display::weekdayOf(\Illuminate\Support\Carbon::parse($row['next']))] . ')' : '—' }}</strong></li>
                <li><span>Chuyên cần</span><strong>{{ $row['rate'] === null ? 'Chưa điểm danh' : $row['rate'] . '% (' . $row['present'] . '/' . $row['sessions'] . ')' }}</strong></li>
                <li>
                    <span>Điểm tổng kết</span>
                    <strong>
                        @if($row['grade'])
                            {{ \App\Support\Display::number($row['grade']['diem_tong_ket'] ?? 0, 2) }}
                            <span class="badge {{ \App\Support\Display::rankTone($row['grade']['diem_tong_ket'] ?? null) }}">{{ \App\Support\Display::rank($row['grade']['diem_tong_ket'] ?? null) }}</span>
                        @else
                            <span class="badge muted">Chưa có điểm</span>
                        @endif
                    </strong>
                </li>
            </ul>
            <div class="quick">
                <a class="btn small ghost" href="/academic/grades?class={{ urlencode($row['class']['MaLop']) }}">Xem điểm chi tiết</a>
                <a class="btn small ghost" href="/academic/attendance?class={{ urlencode($row['class']['MaLop']) }}">Lịch sử điểm danh</a>
            </div>
        </section>
    @empty
        <section class="card"><p class="empty">Bạn chưa được xếp vào lớp nào. <a href="/courses">Đăng ký khoá học</a> để trung tâm xếp lớp và gửi lịch khai giảng.</p></section>
    @endforelse
</div>

<section class="card">
    <div class="card-head"><h2>Đơn đăng ký khoá học</h2><a class="link" href="/courses">Mở danh mục khoá</a></div>
    <table class="table">
        <thead><tr><th>Mã đơn</th><th>Khoá</th><th>Ngày gửi</th><th>Trạng thái</th><th>Lớp / phản hồi</th></tr></thead>
        <tbody>
        @forelse($courseRegs as $reg)
            @php($tone = match ($reg['TrangThai'] ?? '') {
                'Đã xếp lớp' => 'good',
                'Chờ xếp lớp' => 'warn',
                'Từ chối' => 'bad',
                default => 'muted',
            })
            <tr>
                <td>{{ $reg['MaDangKyKhoa'] ?? '' }}</td>
                <td>{{ $reg['MaKyNang'] }}<small>{{ $reg['TenKyNang'] }}</small></td>
                <td>{{ $reg['NgayDangKyText'] ?? '' }}</td>
                <td><span class="badge {{ $tone }}">{{ $reg['TrangThai'] ?? '' }}</span></td>
                <td>
                    @if(!empty($reg['MaLop']))
                        <a href="/class/{{ $reg['MaLop'] }}">{{ $reg['MaLop'] }}</a>
                    @else
                        —
                    @endif
                    @if(!empty($reg['PhanHoi']))<small>{{ $reg['PhanHoi'] }}</small>@endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="empty">Chưa có đơn đăng ký khoá nào. <a href="/courses">Chọn khoá học</a> để bắt đầu.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>

<section class="card">
    <div class="card-head"><h2>Học phí của tôi</h2><a class="link" href="/finance">Xem tất cả</a></div>
    <table class="table">
        <thead><tr><th>Lớp</th><th>Học phí</th><th>Đã đóng</th><th>Còn nợ</th><th>Trạng thái</th></tr></thead>
        <tbody>
        @forelse($tuition as $row)
            <tr>
                <td>{{ $row['MaLop'] }}<small>{{ $row['TenLop'] }}</small></td>
                <td>@money($row['HocPhi'])</td>
                <td>@money($row['DaDong'])</td>
                <td class="{{ $row['ConNo'] > 0 ? 'text-bad' : 'text-good' }}">@money($row['ConNo'])</td>
                <td>@status($row['TrangThai'])</td>
            </tr>
        @empty
            <tr><td colspan="5" class="empty">Chưa có phiếu ghi danh nào</td></tr>
        @endforelse
        </tbody>
    </table>
</section>

<section class="card">
    <div class="card-head"><h2>Biên lai gần đây</h2></div>
    <table class="table">
        <thead><tr><th>Mã</th><th>Số tiền</th><th>Hình thức</th><th>Ngày</th></tr></thead>
        <tbody>
        @forelse($payments as $payment)
            <tr><td>#{{ $payment['Id'] }}</td><td>@money($payment['SoTienDong'] ?? 0)</td><td>{{ $payment['HinhThuc'] ?? '—' }}</td><td>{{ $payment['NgayDongText'] }}</td></tr>
        @empty
            <tr><td colspan="4" class="empty">Chưa có biên lai</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
