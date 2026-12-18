@extends('layout')
@section('content')
    @php
        $D = \App\Support\Display::class;
        $base = array_filter(['lop' => $classFilter, 'gv' => $teacherFilter, 'tt' => $statusFilter], fn ($v) => $v !== '');
    @endphp

    <section class="stats">
        @include('partials.stat', ['label' => 'Buổi trong tuần', 'value' => $plan['stats']['total'], 'hint' => $plan['label'], 'tone' => 'good'])
        @include('partials.stat', ['label' => 'Giờ dạy', 'value' => $D::number($plan['stats']['hours'], 1) . 'h', 'hint' => 'không tính buổi đã huỷ'])
        @include('partials.stat', ['label' => 'Đã dạy', 'value' => $plan['stats']['taught'], 'hint' => 'điểm danh xong tự chuyển'])
        @include('partials.stat', ['label' => 'Đã huỷ', 'value' => $plan['stats']['cancelled'], 'tone' => $plan['stats']['cancelled'] > 0 ? 'warn' : ''])
        @include('partials.stat', ['label' => 'Dạy thay', 'value' => $plan['stats']['substitute'], 'hint' => 'giữ GV gốc để đối soát'])
    </section>

    @if($isAdmin)
        <section class="card">
            <div class="card-head">
                <h2>Yêu cầu đổi ca / dạy thay đang chờ</h2>
                <a class="btn small ghost" href="/schedule/requests">Mở hàng đợi</a>
            </div>
            @if($scheduleRequests)
                <table class="table compact">
                    <thead><tr><th>Mã</th><th>Buổi / lớp</th><th>Loại</th><th>GV gửi</th><th>GV mới</th><th>Trạng thái</th></tr></thead>
                    <tbody>
                    @foreach($scheduleRequests as $request)
                        <tr>
                            <td>{{ $request['MaYeuCau'] ?? '' }}</td>
                            <td>{{ $request['MaBuoi'] ?? '' }}<small>{{ $request['MaLop'] ?? '' }} · {{ $request['NgayText'] ?? '' }}</small></td>
                            <td>{{ $request['LoaiYeuCau'] ?? '' }}</td>
                            <td>{{ $request['MaGiaoVien'] ?? '' }}</td>
                            <td>{{ $request['MaGiaoVienMoi'] ?: '—' }}</td>
                            <td><span class="badge warn">{{ $request['TrangThai'] ?? '' }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @else
                <p class="empty">Không có yêu cầu nào đang chờ xử lý.</p>
            @endif
        </section>

        <section class="card">
            <div class="card-head">
                <h2>Sinh buổi học từ thời khoá biểu</h2>
                <span class="muted">Idempotent: ngày đã có buổi sẽ được bỏ qua</span>
            </div>
            <form class="toolbar" method="post" action="/schedule/generate">
                @csrf
                <select name="class">
                    <option value="">Tất cả lớp đang hoạt động</option>
                    @foreach($classes as $class)
                        @continue(!in_array($class['TrangThai'] ?? '', ['Đang tuyển sinh', 'Đang học'], true))
                        <option value="{{ $class['MaLop'] }}">{{ $class['MaLop'] }} · {{ $class['TenLop'] ?? '' }}</option>
                    @endforeach
                </select>
                <input type="number" name="weeks" value="4" min="1" max="12" style="width:90px">
                <button class="btn small">Sinh buổi</button>
                <span class="muted">Sinh tối đa 12 tuần, bám theo ngày khai giảng / kết thúc của lớp</span>
            </form>
        </section>
    @endif

    <form class="toolbar" method="get" action="/schedule">
        <a class="btn small ghost" href="/schedule?{{ http_build_query(array_merge($base, ['week' => $plan['prev']])) }}">‹ Tuần trước</a>
        <input type="date" name="week" value="{{ $plan['start'] }}">
        <button class="btn small">Xem tuần</button>
        <a class="btn small ghost" href="/schedule?{{ http_build_query(array_merge($base, ['week' => $plan['today']])) }}">Tuần này</a>
        <a class="btn small ghost" href="/schedule?{{ http_build_query(array_merge($base, ['week' => $plan['next']])) }}">Tuần sau ›</a>
        <select name="lop">
            <option value="">Mọi lớp</option>
            @foreach($classes as $class)
                <option value="{{ $class['MaLop'] }}" @selected($classFilter === (string) $class['MaLop'])>{{ $class['MaLop'] }} · {{ $class['TenLop'] ?? '' }}</option>
            @endforeach
        </select>
        @if($isAdmin)
            <select name="gv">
                <option value="">Mọi giáo viên</option>
                @foreach($teachers as $teacher)
                    <option value="{{ $teacher['MaNS'] }}" @selected($teacherFilter === (string) $teacher['MaNS'])>{{ $teacher['MaNS'] }} · {{ $teacher['HoTen'] ?? '' }}</option>
                @endforeach
            </select>
        @endif
        <select name="tt">
            <option value="">Mọi trạng thái</option>
            @foreach(['Dự kiến', 'Đã dạy', 'Đã huỷ'] as $status)
                <option value="{{ $status }}" @selected($statusFilter === $status)>{{ $status }}</option>
            @endforeach
        </select>
        <button class="btn small">Lọc</button>
        <a class="btn small ghost" href="/schedule">Xoá lọc</a>
        <a class="btn small ghost" href="/export/schedule?{{ http_build_query(array_filter(['class' => $classFilter, 'from' => $plan['start'], 'to' => $plan['end']], fn ($v) => $v !== '')) }}">Xuất CSV</a>
    </form>

    @if($plan['stats']['total'] === 0)
        <div class="alert ok">
            Tuần này chưa có buổi học nào trong sổ. Bản kế hoạch tuần vẫn xem được tại
            <a href="/academic/schedule?week={{ $plan['start'] }}">thời khoá biểu tuần</a>.
            @if($isAdmin) Hãy dùng ô “Sinh buổi” phía trên (4 tuần là đủ cho demo). @endif
        </div>
    @endif

    <div class="week">
        @foreach($plan['days'] as $day)
            <div class="week-day {{ $day['today'] ? 'today' : '' }} {{ $day['weekend'] ? 'weekend' : '' }}">
                <h3>{{ $day['label'] }} <span class="muted">{{ $day['short'] }}</span></h3>
                @forelse($day['sessions'] as $session)
                    <div class="session">
                        <strong>{{ $session['BatDau'] }}–{{ $session['KetThuc'] }} · {{ $session['MaLop'] }}</strong>
                        <small>{{ $session['TenLop'] }}</small>
                        <small>{{ $session['Phong'] }} · {{ $session['GiaoVien'] }}</small>
                        <small>
                            @status($session['TrangThai'])
                            <span class="badge {{ match($session['LoaiBuoi']) { 'Dạy bù' => 'warn', 'Dạy thay' => 'good', default => 'muted' } }}">{{ $session['LoaiBuoi'] }}</span>
                        </small>
                        <small>
                            <a href="/academic/attendance?class={{ urlencode($session['MaLop']) }}&date={{ $session['Ngay'] }}&session={{ urlencode($session['MaBuoi']) }}">Điểm danh</a>
                            · <a href="/class/{{ $session['MaLop'] }}">Lớp</a>
                        </small>
                        @if($isAdmin && $session['TrangThai'] === 'Dự kiến')
                            <details>
                                <summary class="muted">Đổi lịch / huỷ / bù / thay GV</summary>
                                <form method="post" action="/schedule/move" class="stack">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $session['MaBuoi'] }}">
                                    <label class="field"><span>Ngày</span><input type="date" name="date" value="{{ $session['Ngay'] }}"></label>
                                    <label class="field"><span>Bắt đầu</span><input type="time" name="start" value="{{ $session['BatDau'] }}"></label>
                                    <label class="field"><span>Kết thúc</span><input type="time" name="end" value="{{ $session['KetThuc'] }}"></label>
                                    <label class="field">
                                        <span>Phòng</span>
                                        <select name="room">
                                            @foreach($rooms as $room)
                                                <option value="{{ $room['MaPhong'] }}" @selected($session['MaPhong'] === (string) $room['MaPhong'])>{{ $room['MaPhong'] }} · {{ $room['TenPhong'] ?? '' }}@if(($room['TrangThai'] ?? '') !== 'Sẵn sàng') ({{ $room['TrangThai'] }})@endif</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="field"><span>Lý do / ghi chú</span><input name="reason" maxlength="200" placeholder="ốm, trùng lịch, bão..."></label>
                                    <div class="form-actions">
                                        <button class="btn tiny">Lưu đổi lịch</button>
                                        <button class="btn tiny ghost" formaction="/schedule/makeup">Tạo buổi bù</button>
                                        <button class="btn tiny ghost" formaction="/schedule/cancel">Huỷ buổi</button>
                                    </div>
                                    <small class="muted">Buổi bù phải khác ngày buổi gốc.</small>
                                </form>
                                <form method="post" action="/schedule/substitute" class="stack">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $session['MaBuoi'] }}">
                                    <label class="field">
                                        <span>Giáo viên dạy thay</span>
                                        <select name="teacher">
                                            @foreach($teachers as $teacher)
                                                @continue((string) $teacher['MaNS'] === $session['MaGiaoVien'])
                                                <option value="{{ $teacher['MaNS'] }}">{{ $teacher['MaNS'] }} · {{ $teacher['HoTen'] ?? '' }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="field"><span>Lý do dạy thay</span><input name="reason" maxlength="200"></label>
                                    <button class="btn tiny">Phân công dạy thay</button>
                                </form>
                            </details>
                        @elseif($session['GhiChu'] !== '')
                            <small class="muted">Ghi chú: {{ $session['GhiChu'] }}</small>
                        @endif
                    </div>
                @empty
                    <p class="empty">Không có buổi</p>
                @endforelse
            </div>
        @endforeach
    </div>

    @if($isAdmin)
        <section class="card">
            <div class="card-head">
                <h2>Nhật ký điều phối lịch</h2>
                <span class="muted">8 thao tác điều phối gần nhất</span>
            </div>
            <table class="table compact">
                <thead><tr><th>Thời gian</th><th>Hành động</th><th>Buổi / lớp</th><th>Trước → sau</th><th>Lý do</th><th>Người thực hiện</th></tr></thead>
                <tbody>
                @forelse($audit as $log)
                    <tr>
                        <td>{{ $D::datetime($log['ThoiGian'] ?? null) }}</td>
                        <td><span class="badge {{ \App\Support\Display::tone($log['HanhDong'] ?? '') }}">{{ $log['HanhDong'] ?? '—' }}</span></td>
                        <td>{{ $log['MaBuoi'] ?? '—' }}<br><small class="muted">{{ $log['MaLop'] ?? '' }}</small></td>
                        <td><small>{{ $log['Truoc'] ?? '—' }}<br>→ {{ $log['Sau'] ?? '—' }}</small></td>
                        <td>{{ $log['LyDo'] ?: '—' }}</td>
                        <td>{{ $log['NguoiThucHien'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">Chưa có thao tác điều phối lịch nào</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    @endif
@endsection
