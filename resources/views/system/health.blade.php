@extends('layout')
@section('content')
    @php($D = \App\Support\Display::class)
    @php($labels = ['mongo' => 'Dữ liệu hồ sơ', 'redis' => 'Bộ đệm phiên', 'cassandra' => 'Sổ học vụ', 'neo4j' => 'Mạng lưới quan hệ'])
    @php($tables = ['HocVien' => 'Học viên', 'NhanSu' => 'Nhân sự', 'KyNang' => 'Khóa học', 'PhongHoc' => 'Phòng học', 'LopHoc' => 'Lớp học', 'BuoiHoc' => 'Buổi học', 'DangKy' => 'Ghi danh', 'DangKyKhoaHoc' => 'Đơn đăng ký khoá', 'ThanhToan' => 'Thanh toán', 'TaiKhoan' => 'Tài khoản', 'Diem' => 'Điểm', 'DiemDanh' => 'Điểm danh', 'LichSuLich' => 'Lịch sử lịch', 'LichSuDangNhap' => 'Lịch sử đăng nhập', 'ThongBao' => 'Thông báo', 'GiaoDichTaiChinh' => 'Giao dịch tài chính', 'SyncLog' => 'Đồng bộ lỗi', 'AuditLog' => 'Nhật ký kiểm toán'])
    @php($cassTables = ['diem_danh_theo_lop' => 'Điểm danh theo lớp', 'diem_danh_theo_hoc_vien' => 'Điểm danh theo học viên', 'ket_qua_theo_lop' => 'Kết quả theo lớp', 'ket_qua_theo_hoc_vien' => 'Kết quả theo học viên', 'diem_danh_theo_buoi' => 'Điểm danh theo buổi'])
    <section class="stats">
        @foreach($checks as $name => $check)
            @include('partials.stat', [
                'label' => $labels[$name] ?? mb_strtoupper($name),
                'value' => $check['ok'] ? 'Online' : 'Lỗi',
                'hint' => $check['detail'],
                'tone' => $check['ok'] ? 'good' : 'bad',
            ])
        @endforeach
    </section>

    <div class="grid two">
        @isset($checks['mongo']['counts'])
            <section class="card">
                <div class="card-head"><h2>Số bản ghi theo bảng dữ liệu</h2></div>
                <table class="table compact">
                    <tbody>
                    @foreach($checks['mongo']['counts'] as $collection => $count)
                        <tr><td>{{ $tables[$collection] ?? $collection }}</td><td><strong>{{ number_format((int) $count, 0, ',', '.') }}</strong></td></tr>
                    @endforeach
                    </tbody>
                </table>
            </section>
        @endisset
        <section class="card">
            <div class="card-head"><h2>Sổ học vụ & bộ đệm phiên</h2></div>
            <ul class="list">
                @isset($checks['cassandra']['counts'])
                    @foreach($checks['cassandra']['counts'] as $table => $count)
                        <li><span>{{ $cassTables[$table] ?? $table }}</span><strong>{{ number_format((int) $count, 0, ',', '.') }} dòng</strong></li>
                    @endforeach
                @endisset
                @isset($checks['redis']['counters'])
                    <li><span>Bộ đệm trúng / trượt</span><strong>{{ $checks['redis']['counters']['hit'] }} / {{ $checks['redis']['counters']['miss'] }}</strong></li>
                    <li><span>Phiên đang mở</span><strong>{{ $checks['redis']['counters']['sessions'] }}</strong></li>
                    <li><span>Lớp học lưu tạm</span><strong>{{ $checks['redis']['counters']['cached'] }}</strong></li>
                    <li><span>Đăng nhập hôm nay</span><strong>{{ $checks['redis']['counters']['loginOk'] }} ok · {{ $checks['redis']['counters']['loginFail'] }} fail</strong></li>
                @endisset
            </ul>
            @if($demo)
                <p class="muted">Dữ liệu demo tạo lúc @dt($demo['ThoiGian'] ?? null)</p>
            @endif
        </section>
    </div>

    <div class="grid two">
        <section class="card">
            <div class="card-head"><h2>Hàng đợi đồng bộ dữ liệu</h2><span class="muted">bản ghi lỗi</span></div>
            <table class="table">
                <thead><tr><th>Bảng dữ liệu</th><th>Bản ghi</th><th>Trạng thái</th><th>Thời gian</th></tr></thead>
                <tbody>
                @forelse($syncLogs as $log)
                    <tr>
                        <td>{{ $tables[$log['Collection'] ?? ''] ?? ($log['Collection'] ?? '—') }}</td>
                        <td>{{ $log['MaBanGhi'] ?? '—' }}</td>
                        <td>@status($log['TrangThai'] ?? '')</td>
                        <td>@dt($log['ThoiGian'] ?? null)</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty">Không có bản ghi lỗi</td></tr>
                @endforelse
                </tbody>
            </table>
            <p class="muted">Chạy <code>php artisan center:retry</code> để đồng bộ lại các bản ghi lỗi.</p>
        </section>
        <section class="card">
            <div class="card-head"><h2>Nhật ký đăng nhập</h2><span class="muted">10 lượt gần nhất</span></div>
            <table class="table">
                <thead><tr><th>Tài khoản</th><th>Trạng thái</th><th>Thời gian</th><th>IP</th></tr></thead>
                <tbody>
                @forelse($logins as $login)
                    <tr>
                        <td>{{ $login['TenDangNhap'] ?? '—' }}</td>
                        <td>@status($login['TrangThai'] ?? '')</td>
                        <td>@dt($login['ThoiGian'] ?? null)</td>
                        <td>{{ $login['IP'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty">Chưa có nhật ký</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    </div>
@endsection
