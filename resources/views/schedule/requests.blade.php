@extends('layout')
@section('content')
    @php
        $D = \App\Support\Display::class;
        $me = (string) session('account.MaNguoiDung', '');
        $toneFor = fn ($status) => match ($status) {
            'Đã duyệt' => 'good',
            'Chờ duyệt', 'Chờ GV nhận' => 'warn',
            'Từ chối' => 'bad',
            default => 'muted',
        };
    @endphp

    <section class="stats">
        @include('partials.stat', ['label' => 'Chờ GV nhận', 'value' => $stats['choGv'], 'hint' => 'GV được nhờ dạy thay phản hồi', 'tone' => $stats['choGv'] > 0 ? 'warn' : ''])
        @include('partials.stat', ['label' => 'Chờ admin duyệt', 'value' => $stats['choDuyet'], 'hint' => 'Đã có GV nhận hoặc yêu cầu đổi ca', 'tone' => $stats['choDuyet'] > 0 ? 'warn' : 'good'])
        @include('partials.stat', ['label' => 'Đã duyệt', 'value' => $stats['daDuyet'], 'hint' => 'Đã cập nhật sổ buổi học', 'tone' => 'good'])
        @include('partials.stat', ['label' => 'Từ chối / huỷ', 'value' => $stats['tuChoi'] + $stats['daHuy'], 'hint' => $stats['tuChoi'] . ' từ chối · ' . $stats['daHuy'] . ' huỷ'])
    </section>

    @if(!$isAdmin)
        <section class="card">
            <div class="card-head">
                <h2>Gửi yêu cầu đổi ca / nhờ thay giáo viên</h2>
                <span class="muted">Admin sẽ duyệt sau khi GV được nhờ nhận lời</span>
            </div>
            @if(!$sessions)
                <p class="empty">Bạn chưa có buổi Dự kiến nào từ hôm nay. Hãy xem <a href="/academic/schedule">thời khóa biểu tuần</a>.</p>
            @else
                <form method="post" action="/schedule/requests" class="stack">
                    @csrf
                    <div class="form-grid">
                        <label class="field">
                            <span>Buổi học cần thay đổi</span>
                            <select name="id" required>
                                @foreach($sessions as $session)
                                    <option value="{{ $session['MaBuoi'] }}">
                                        {{ $session['NgayText'] }} · {{ $session['GioText'] }} · {{ $session['MaLop'] }} · {{ $session['TenLop'] }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Loại yêu cầu</span>
                            <select name="type" required>
                                @foreach($types as $type)
                                    <option value="{{ $type }}">{{ $type }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <div class="form-grid">
                        <label class="field">
                            <span>Giáo viên dạy thay (chỉ dùng khi chọn “Thay giáo viên”)</span>
                            <select name="teacher">
                                <option value="">— không đổi giáo viên —</option>
                                @foreach($teachers as $teacher)
                                    <option value="{{ $teacher['MaNS'] }}">{{ $teacher['MaNS'] }} · {{ $teacher['HoTen'] ?? '' }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Ngày mới (chỉ dùng khi chọn “Đổi ca”)</span>
                            <input type="date" name="date" min="{{ now()->format('Y-m-d') }}">
                        </label>
                    </div>
                    <div class="form-grid">
                        <label class="field">
                            <span>Giờ bắt đầu mới</span>
                            <input type="time" name="start">
                        </label>
                        <label class="field">
                            <span>Giờ kết thúc mới</span>
                            <input type="time" name="end">
                        </label>
                        <label class="field">
                            <span>Phòng mới (không bắt buộc)</span>
                            <input name="room" maxlength="20" placeholder="Để trống giữ phòng hiện tại">
                        </label>
                    </div>
                    <label class="field">
                        <span>Lý do / ghi chú gửi admin</span>
                        <input name="reason" maxlength="300" placeholder="ốm, trùng lịch, việc gia đình...">
                    </label>
                    <div class="form-actions">
                        <button class="btn">Gửi yêu cầu</button>
                        <span class="muted">Yêu cầu “Thay giáo viên” cần GV được chọn nhận lời trước khi admin duyệt.</span>
                    </div>
                </form>
            @endif
        </section>
    @endif

    <form class="toolbar" method="get" action="/schedule/requests">
        <input type="search" name="q" value="{{ $q }}" placeholder="Tìm mã yêu cầu, buổi, lớp, giáo viên...">
        <select name="tt">
            <option value="">Mọi trạng thái</option>
            @foreach($statuses as $option)
                <option value="{{ $option }}" @selected($status === $option)>{{ $option }}</option>
            @endforeach
        </select>
        <button class="btn small">Lọc</button>
        <a class="btn small ghost" href="/schedule/requests">Xoá lọc</a>
        <span class="muted">{{ count($rows) }} yêu cầu · mới nhất ở trên</span>
    </form>
    <section class="card">
        <div class="card-head">
            <h2>{{ $isAdmin ? 'Hàng đợi duyệt yêu cầu' : 'Yêu cầu của tôi' }}</h2>
            <span class="muted">Học viên lớp sẽ nhận thông báo ngay khi admin duyệt</span>
        </div>
        <table class="table">
            <thead>
            <tr>
                <th>Mã / gửi lúc</th>
                <th>Buổi học</th>
                <th>Loại & đề xuất</th>
                <th>Giáo viên</th>
                <th>Trạng thái</th>
                <th>Lý do / phản hồi</th>
                <th>Thao tác</th>
            </tr>
            </thead>
            <tbody>
            @forelse($rows as $row)
                <tr class="{{ ($row['TrangThai'] ?? '') === 'Đã duyệt' ? 'row-muted' : '' }}">
                    <td>
                        <strong>{{ $row['MaYeuCau'] ?? '—' }}</strong>
                        <small>{{ $row['TaoLucText'] ?? '—' }}</small>
                    </td>
                    <td>
                        {{ $row['MaBuoi'] ?? '—' }}<br>
                        <small>{{ $row['MaLop'] ?? '' }} · {{ $row['TenLop'] ?? '' }}</small>
                        <small>{{ $row['NgayText'] ?? '—' }} · {{ $row['GioText'] ?? '—' }}@if($row['PhongText'] ?? '') · {{ $row['PhongText'] }}@endif</small>
                        @if(($row['BuoiDangDuyet'] ?? '') !== 'Dự kiến')
                            <small class="badge bad">Buổi hiện tại: {{ $row['BuoiDangDuyet'] ?: 'không còn tồn tại' }}</small>
                        @endif
                    </td>
                    <td>
                        <span class="badge {{ ($row['LoaiYeuCau'] ?? '') === 'Thay giáo viên' ? 'good' : 'muted' }}">{{ $row['LoaiYeuCau'] ?? '—' }}</span>
                        @if(($row['LoaiYeuCau'] ?? '') === 'Đổi ca')
                            <small>Mới: {{ $row['NgayMoiText'] ?: '—' }} · {{ $row['GioMoiText'] ?: '—' }}@if($row['MaPhongMoi'] ?? '') · {{ $row['MaPhongMoi'] }}@endif</small>
                        @else
                            <small>GV mới: {{ $row['MaGiaoVienMoi'] ?? '—' }} · {{ $row['TenGiaoVienMoi'] ?? '' }}</small>
                        @endif
                    </td>
                    <td>
                        {{ $row['MaGiaoVien'] ?? '—' }} · {{ $row['TenGiaoVien'] ?? '' }}<small>gửi yêu cầu</small>
                        @if(($row['LoaiYeuCau'] ?? '') === 'Thay giáo viên')
                            <small>hiện tại: {{ $row['MaGiaoVienHienTai'] ?? '—' }} · {{ $row['TenGiaoVienHienTai'] ?? '' }}</small>
                        @endif
                    </td>
                    <td>
                        <span class="badge {{ $toneFor($row['TrangThai'] ?? '') }}">{{ $row['TrangThai'] ?? '—' }}</span>
                        @if(!empty($row['NguoiXuLy']))
                            <small>xử lý: {{ $row['NguoiXuLy'] }} · {{ $row['XuLyLucText'] ?? '' }}</small>
                        @endif
                    </td>
                    <td>
                        {{ ($row['LyDo'] ?? '') ?: '—' }}
                        @if(!empty($row['PhanHoi']))<small>Phản hồi: {{ $row['PhanHoi'] }}</small>@endif
                    </td>
                    <td>
                        @if(($row['TrangThai'] ?? '') === 'Chờ GV nhận' && ($row['MaGiaoVienMoi'] ?? '') === $me)
                            <form method="post" action="/schedule/requests/respond" class="stack">
                                @csrf
                                <input type="hidden" name="id" value="{{ $row['MaYeuCau'] }}">
                                <input name="note" maxlength="300" placeholder="Phản hồi (không bắt buộc)">
                                <div class="actions">
                                    <button class="btn tiny" name="decision" value="accept">Nhận dạy thay</button>
                                    <button class="btn tiny ghost" name="decision" value="decline">Từ chối</button>
                                </div>
                            </form>
                        @elseif(($row['TrangThai'] ?? '') === 'Chờ duyệt' && $isAdmin)
                            <form method="post" action="/schedule/requests/approve" class="stack">
                                @csrf
                                <input type="hidden" name="id" value="{{ $row['MaYeuCau'] }}">
                                <input name="note" maxlength="300" placeholder="Ghi chú duyệt (không bắt buộc)">
                                <button class="btn tiny">Duyệt & báo học viên</button>
                            </form>
                        @endif
                        @if($isAdmin && in_array($row['TrangThai'] ?? '', ['Chờ GV nhận', 'Chờ duyệt'], true))
                            <form method="post" action="/schedule/requests/reject" class="stack">
                                @csrf
                                <input type="hidden" name="id" value="{{ $row['MaYeuCau'] }}">
                                <input name="note" maxlength="300" placeholder="Lý do từ chối...">
                                <button class="btn tiny ghost">Từ chối</button>
                            </form>
                        @endif
                        @if(!$isAdmin && ($row['MaGiaoVien'] ?? '') === $me && in_array($row['TrangThai'] ?? '', ['Chờ GV nhận', 'Chờ duyệt'], true))
                            <form method="post" action="/schedule/requests/cancel" class="actions">
                                @csrf
                                <input type="hidden" name="id" value="{{ $row['MaYeuCau'] }}">
                                <button class="btn tiny ghost">Huỷ yêu cầu</button>
                            </form>
                        @endif
                        @if(($row['TrangThai'] ?? '') === 'Đã duyệt')
                            <a class="btn tiny ghost" href="/academic/schedule">Xem lịch</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty">Chưa có yêu cầu phù hợp bộ lọc.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    <p class="hint">
        Luồng xử lý: GV gửi yêu cầu → nếu nhờ thay giáo viên, GV được chọn nhận hoặc từ chối → admin nhận thông báo
        và duyệt → sổ buổi học được cập nhật, toàn bộ học viên lớp nhận thông báo lịch mới.
    </p>
@endsection
