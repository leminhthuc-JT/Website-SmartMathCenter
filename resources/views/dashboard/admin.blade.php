<section class="stats">
    @include('partials.stat', ['label' => 'Học viên', 'value' => $overview['students'], 'hint' => $overview['newThisMonth'] . ' mới trong tháng', 'tone' => 'good'])
    @include('partials.stat', ['label' => 'Lớp học', 'value' => $overview['classes'], 'hint' => ($overview['classStatus']['Đang học'] ?? 0) . ' lớp đang học'])
    @include('partials.stat', ['label' => 'Ghi danh', 'value' => $overview['activeEnrollments'], 'hint' => 'trên ' . $overview['enrollments'] . ' phiếu'])
    @include('partials.stat', ['label' => 'Doanh thu 6 tháng', 'value' => \App\Support\Display::money(array_sum(array_column($revenue, 'value')))])
    @include('partials.stat', ['label' => 'Công nợ', 'value' => \App\Support\Display::money($finance['debt']), 'hint' => $finance['overdue'] . ' phiếu còn nợ', 'tone' => 'bad'])
    @include('partials.stat', ['label' => 'Đơn chờ xếp lớp', 'value' => $pendingRegs, 'hint' => 'Đăng ký khoá học do học viên gửi', 'tone' => $pendingRegs > 0 ? 'warn' : 'good'])
    @include('partials.stat', ['label' => 'Đang bảo lưu', 'value' => $overview['studentStatus']['Bảo lưu'] ?? 0, 'hint' => 'Quá 1 năm tự chuyển Đã nghỉ', 'tone' => 'warn'])
    @include('partials.stat', ['label' => 'Chuyên cần 7 ngày', 'value' => $attendance['rate'] === null ? '—' : $attendance['rate'] . '%', 'hint' => $attendance['present'] . '/' . $attendance['total'] . ' lượt điểm danh'])
</section>

<section class="card">
    <div class="card-head">
        <h2>Học viên bảo lưu theo năm</h2>
        <a class="link" href="/data/HocVien?tt=Bảo%20lưu">Danh sách đang bảo lưu</a>
    </div>
    <p class="muted">Tính theo ngày bắt đầu bảo lưu. Hồ sơ bảo lưu quá 1 năm được hệ thống tự động chuyển sang “Đã nghỉ”.</p>
    @if(!empty($leaveStats['rows']))
        <table class="table">
            <thead><tr><th>Năm</th><th>Số học viên</th><th>Đang bảo lưu</th><th>Đã nghỉ</th><th>Đã trở lại</th></tr></thead>
            <tbody>
            @foreach($leaveStats['rows'] as $year)
                <tr>
                    <td><strong>{{ $year['year'] }}</strong></td>
                    <td>{{ $year['total'] }}</td>
                    <td>{{ $year['current'] }}</td>
                    <td>{{ $year['expired'] }}</td>
                    <td>{{ $year['returned'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="muted">Tổng: {{ $leaveStats['total'] }} lượt học viên bảo lưu · {{ $leaveStats['current'] }} đang bảo lưu · {{ $leaveStats['expired'] }} đã nghỉ · {{ $leaveStats['returned'] }} đã trở lại.</p>
    @else
        <p class="empty">Chưa có dữ liệu bảo lưu.</p>
    @endif
</section>

<div class="grid two">
    <section class="card">
        <div class="card-head"><h2>Doanh thu theo tháng</h2><a class="link" href="/finance">Chi tiết</a></div>
        @include('partials.bars', ['series' => $revenue])
    </section>
    <section class="card">
        <div class="card-head"><h2>Tình trạng hệ thống</h2><a class="link" href="/health">Xem chi tiết</a></div>
        <ul class="list">
            <li><span>Bản ghi đồng bộ lỗi</span><strong class="{{ $failures ? 'text-bad' : 'text-good' }}">{{ $failures }}</strong></li>
            <li><span>Bộ đệm truy vấn</span><strong>{{ $counters['cached'] }} mục · hit {{ $counters['hit'] }} / miss {{ $counters['miss'] }}</strong></li>
            <li><span>Phiên đăng nhập đang mở</span><strong>{{ $counters['sessions'] }}</strong></li>
            <li><span>Đăng nhập hôm nay</span><strong>{{ $counters['loginOk'] }} thành công · {{ $counters['loginFail'] }} thất bại</strong></li>
            @if($demo)
                <li><span>Dữ liệu demo cập nhật</span><strong>@dt($demo['ThoiGian'] ?? null)</strong></li>
            @endif
        </ul>
        <div class="quick">
            <a class="btn small" href="/data/DangKy?edit=">Ghi danh mới</a>
            <a class="btn small ghost" href="/enrollment/requests">Đơn đăng ký khoá @if($pendingRegs > 0)<span class="badge warn">{{ $pendingRegs }}</span>@endif</a>
            <a class="btn small ghost" href="/accounts">Tài khoản</a>
            <a class="btn small ghost" href="/graph">Mạng lưới</a>
        </div>
    </section>
</div>

<div class="grid two">
    <section class="card">
        <div class="card-head"><h2>Lớp học nổi bật</h2><a class="link" href="/data/LopHoc">Tất cả lớp</a></div>
        <table class="table">
            <thead><tr><th>Lớp</th><th>Sĩ số</th><th>Lấp đầy</th><th>Điểm TB</th><th>Trạng thái</th></tr></thead>
            <tbody>
            @forelse($topClasses as $class)
                <tr>
                    <td><a href="/class/{{ $class['MaLop'] }}">{{ $class['MaLop'] }}</a><small>{{ $class['TenLop'] }}</small></td>
                    <td>{{ $class['SiSo'] }}/{{ $class['SiSoToiDa'] }}</td>
                    <td>
                        <div class="meter"><span style="width: {{ min(100, $class['Fill']) }}%"></span></div>
                        {{ $class['Fill'] }}%
                    </td>
                    <td>{{ $class['DiemTB'] === null ? '—' : \App\Support\Display::number($class['DiemTB'], 2) }}</td>
                    <td>@status($class['TrangThai'])</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty">Chưa có lớp học</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
    <section class="card">
        <div class="card-head"><h2>Phiếu thu gần đây</h2><a class="link" href="/finance">Học phí</a></div>
        <table class="table">
            <thead><tr><th>Mã</th><th>Học viên</th><th>Số tiền</th><th>Ngày</th></tr></thead>
            <tbody>
            @forelse($payments as $payment)
                <tr>
                    <td>#{{ $payment['Id'] }}</td>
                    <td>{{ $payment['HoTen'] }}</td>
                    <td>@money($payment['SoTienDong'] ?? 0)</td>
                    <td>{{ $payment['NgayDongText'] }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="empty">Chưa có phiếu thu</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
</div>
