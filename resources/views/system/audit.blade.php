@extends('layout')
@section('content')
    @php
        $D = \App\Support\Display::class;
        $base = request()->query();
        unset($base['page']);
        $link = fn (int $page) => '/audit?' . http_build_query(array_merge($base, ['page' => $page]));
        $tableNames = array_map(fn ($meta) => $meta['label'], \App\Services\Center::META) + [
            'Diem' => 'Điểm', 'DiemDanh' => 'Điểm danh', 'LichSuLich' => 'Lịch sử điều phối',
            'LichSuDangNhap' => 'Lịch sử đăng nhập', 'ThongBao' => 'Thông báo',
            'GiaoDichTaiChinh' => 'Giao dịch tài chính', 'SyncLog' => 'Đồng bộ lỗi', 'AuditLog' => 'Nhật ký kiểm toán',
            'DangKyKhoaHoc' => 'Đơn đăng ký khoá học',
        ];
    @endphp

    <section class="stats">
        @include('partials.stat', ['label' => 'Tổng thao tác', 'value' => number_format($stats['total']), 'hint' => 'đã ghi nhật ký'])
        @include('partials.stat', ['label' => 'Hôm nay', 'value' => number_format($stats['today']), 'tone' => 'good'])
        @include('partials.stat', ['label' => 'Nhật ký lịch dạy', 'value' => number_format($stats['schedule']), 'hint' => 'điều phối buổi học'])
        @include('partials.stat', ['label' => 'Đăng nhập', 'value' => number_format($stats['logins']), 'hint' => 'lịch sử đăng nhập'])
    </section>

    <div class="grid two">
        <section class="card">
            <div class="card-head"><h2>Thao tác theo bảng dữ liệu</h2><span class="muted">Toàn bộ thời gian</span></div>
            @if($stats['byCollection'])
                <ul class="list">
                    @foreach($stats['byCollection'] as $collection => $count)
                        <li><span>{{ $tableNames[$collection] ?? ($collection ?: '(trống)') }}</span><strong>{{ number_format($count) }}</strong></li>
                    @endforeach
                </ul>
            @else
                <p class="empty">Chưa có nhật ký.</p>
            @endif
        </section>
        <section class="card">
            <div class="card-head"><h2>Người thao tác nhiều nhất</h2><span class="muted">Top 8</span></div>
            @if($stats['actors'])
                <ul class="list">
                    @foreach($stats['actors'] as $actor)
                        <li><span>{{ $actor['ten'] ?: $actor['id'] }} <small>{{ $actor['id'] }}</small></span><strong>{{ number_format($actor['n']) }}</strong></li>
                    @endforeach
                </ul>
            @else
                <p class="empty">Chưa có dữ liệu.</p>
            @endif
        </section>
    </div>

    <form class="toolbar" method="get" action="/audit">
        <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Mã bản ghi, người thao tác, lý do...">
        <select name="collection">
            <option value="">Mọi bảng dữ liệu</option>
            @foreach($collections as $collection)
                @continue(!$collection)
                <option value="{{ $collection }}" @selected($filters['collection'] === (string) $collection)>{{ $tableNames[$collection] ?? $collection }}</option>
            @endforeach
        </select>
        <select name="action">
            <option value="">Mọi hành động</option>
            @foreach($actions as $action)
                @continue(!$action)
                <option value="{{ $action }}" @selected($filters['action'] === (string) $action)>{{ $action }}</option>
            @endforeach
        </select>
        <input type="search" name="actor" value="{{ $filters['actor'] }}" placeholder="Mã / tên người thực hiện">
        <input type="date" name="from" value="{{ $filters['from'] }}" title="Từ ngày">
        <input type="date" name="to" value="{{ $filters['to'] }}" title="Đến ngày">
        <button class="btn small">Lọc</button>
        <a class="btn small ghost" href="/audit">Xoá lọc</a>
        <a class="btn small ghost" href="/export/audit?{{ http_build_query($base) }}">Xuất CSV</a>
        <span class="muted">{{ number_format($total) }} thao tác</span>
    </form>

    <section class="card">
        <div class="card-head">
            <h2>Dòng thời gian</h2>
            <span class="muted">Chỉ ghi các trường thay đổi, tối đa 20 trường mỗi thao tác</span>
        </div>
        <table class="table">
            <thead>
                <tr><th>Thời gian</th><th>Hành động</th><th>Đối tượng</th><th>Người thực hiện</th><th>Thay đổi</th><th>IP</th></tr>
            </thead>
            <tbody>
            @forelse($rows as $row)
                <tr>
                    <td>{{ $D::datetime($row['ThoiGian'] ?? null) }}</td>
                    <td><span class="badge {{ ($row['HanhDong'] ?? '') === 'Tạo mới' ? 'good' : (($row['HanhDong'] ?? '') === 'Xóa' ? 'bad' : 'muted') }}">{{ $row['HanhDong'] ?? '—' }}</span></td>
                    <td>
                        {{ $tableNames[$row['Collection'] ?? ''] ?? ($row['Collection'] ?? '—') }}
                        <small>{{ $row['MaBanGhi'] ?? '' }}</small>
                    </td>
                    <td>
                        {{ $row['TenNguoiThucHien'] ?? $row['NguoiThucHien'] ?? '—' }}
                        <small>{{ $row['VaiTro'] ?? '' }} · {{ $row['NguoiThucHien'] ?? '' }}</small>
                    </td>
                    <td>
                        @php($changes = is_array($row['ThayDoi'] ?? null) ? $row['ThayDoi'] : [])
                        @if($changes)
                            <details class="audit-changes">
                                <summary>{{ $row['SoTruongThayDoi'] ?? count($changes) }} trường thay đổi</summary>
                                <ul>
                                    @foreach($changes as $field => $diff)
                                        <li>
                                            <strong>{{ $field }}</strong>
                                            <span class="text-bad">{{ is_array($diff) ? ($diff['truoc'] ?? '∅') : '∅' }}</span>
                                            <span class="muted">→</span>
                                            <span class="text-good">{{ is_array($diff) ? ($diff['sau'] ?? '∅') : (string) $diff }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @else
                            <span class="muted">{{ $row['LyDo'] ?? '—' }}</span>
                        @endif
                        @if(!empty($row['LyDo']) && $changes)
                            <small class="muted">{{ $row['LyDo'] }}</small>
                        @endif
                    </td>
                    <td class="muted">{{ $row['IP'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty">Không có thao tác nào khớp bộ lọc.</td></tr>
            @endforelse
            </tbody>
        </table>
        <p class="audience-help">
            Lưu trữ: audit log {{ number_format((int) config('retention.audit_days', 365)) }} ngày,
            thông báo đã đọc {{ number_format((int) config('retention.notification_days', 90)) }} ngày,
            lịch sử đăng nhập {{ number_format((int) config('retention.login_days', 365)) }} ngày.
            Tiến trình <code>center:prune</code> chạy hằng ngày lúc 02:30 (có thể chạy tay với <code>--dry-run</code>).
        </p>
        @if($pages > 1)
            <div class="pager">
                <span>Trang {{ $page }}/{{ $pages }} · {{ number_format($total) }} bản ghi</span>
                <span class="actions">
                    <a class="btn small ghost {{ $page <= 1 ? 'disabled' : '' }}" href="{{ $link(max(1, $page - 1)) }}">‹ Trước</a>
                    <a class="btn small ghost {{ $page >= $pages ? 'disabled' : '' }}" href="{{ $link(min($pages, $page + 1)) }}">Sau ›</a>
                </span>
            </div>
        @endif
    </section>
@endsection
