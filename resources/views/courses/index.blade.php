@extends('layout')
@section('content')
    @php
        $D = \App\Support\Display::class;
        $isStudent = $role === 'HocVien';
        $myPending = count(array_filter($activeRegs, fn ($r) => ($r['TrangThai'] ?? '') === 'Chờ xếp lớp'));
        $myAssigned = count(array_filter($activeRegs, fn ($r) => ($r['TrangThai'] ?? '') === 'Đã xếp lớp'));
        $badgeTone = fn ($status) => match ($status) {
            'Đã xếp lớp' => 'good',
            'Chờ xếp lớp' => 'warn',
            'Từ chối' => 'bad',
            default => 'muted',
        };
    @endphp

    <section class="stats">
        @include('partials.stat', ['label' => 'Khoá đang tuyển sinh', 'value' => count($courses), 'hint' => 'Danh mục khoá học của trung tâm', 'tone' => 'good'])
        @include('partials.stat', ['label' => 'Khoá có lớp mở', 'value' => count(array_filter($courses, fn ($c) => $c['LopMo'] > 0)), 'hint' => 'Có thể xếp lớp ngay'])
        @if($isStudent)
            @include('partials.stat', ['label' => 'Đơn của tôi chờ duyệt', 'value' => $myPending, 'hint' => 'Trung tâm sẽ xếp lớp khi đủ học viên', 'tone' => $myPending > 0 ? 'warn' : ''])
            @include('partials.stat', ['label' => 'Đã được xếp lớp', 'value' => $myAssigned, 'hint' => 'Xem lịch trong mục Lớp của tôi', 'tone' => $myAssigned > 0 ? 'good' : ''])
        @else
            @include('partials.stat', ['label' => 'Đơn chờ xếp lớp', 'value' => $pendingPulse, 'hint' => 'Đăng ký khoá học do học viên gửi', 'tone' => $pendingPulse > 0 ? 'warn' : 'good'])
        @endif
    </section>

    <form class="toolbar" method="get" action="/courses">
        <input type="search" name="q" value="{{ $q }}" placeholder="Tìm khoá học: mã, tên hoặc chuyên ngành...">
        <select name="hinhthuc">
            <option value="">Mọi hình thức</option>
            @foreach(['Offline', 'Online', 'Hybrid'] as $option)
                <option value="{{ $option }}" @selected($format === $option)>{{ $option }}</option>
            @endforeach
        </select>
        <button class="btn small">Lọc</button>
        <a class="btn small ghost" href="/courses">Xoá lọc</a>
        <span class="muted">{{ count($courses) }} khoá đang hoạt động · học phí tự tính theo đơn giá × số buổi</span>
        @if($role === 'Admin')
            <a class="btn small" href="/enrollment/requests">Duyệt đơn đăng ký @if($pendingPulse > 0)<span class="badge warn">{{ $pendingPulse }}</span>@endif</a>
        @endif
    </form>

    <div class="grid two">
        @forelse($courses as $course)
            @php
                $code = (string) $course['MaKyNang'];
                $reg = $activeRegs[$code] ?? null;
                $classId = $studying[$code] ?? '';
                $open = $classesByCourse[$code] ?? [];
            @endphp
            <section class="card">
                <div class="card-head">
                    <h2>{{ $course['TenKyNang'] }} <span class="badge ok">{{ $code }}</span></h2>
                    @if($isStudent && $reg)
                        <span class="badge {{ $badgeTone($reg['TrangThai'] ?? '') }}">{{ $reg['TrangThai'] }}</span>
                    @elseif($isStudent && $classId !== '')
                        <span class="badge good">Đang học lớp {{ $classId }}</span>
                    @else
                        <span class="badge {{ $course['LopMo'] > 0 ? 'good' : 'muted' }}">{{ $course['LopMo'] }} lớp mở</span>
                    @endif
                </div>
                <ul class="list">
                    <li><span>Chuyên ngành</span><strong>{{ $course['ChuyenNganh'] ?? '—' }}</strong></li>
                    <li><span>Hình thức</span><strong>{{ $course['HinhThuc'] ?? '—' }}</strong></li>
                    <li><span>Thời lượng</span><strong>{{ (int) ($course['SoBuoi'] ?? 0) }} buổi · {{ $D::money($course['DonGia'] ?? 0) }}/buổi</strong></li>
                    <li><span>Học phí trọn khoá</span><strong>{{ $D::money($course['HocPhi']) }}</strong></li>
                    <li><span>Lớp đang mở</span><strong>{{ $course['LopMo'] }} lớp · {{ $course['ChoCon'] }} chỗ trống</strong></li>
                    <li><span>Khai giảng gần nhất</span><strong>{{ $course['KhaiGiang'] ?: '—' }}</strong></li>
                </ul>
                @if(!empty($course['MoTa']))
                    <p class="muted">{{ $course['MoTa'] }}</p>
                @endif

                @if($isStudent)
                    @if($reg)
                        <div class="quick">
                            <span class="badge {{ $badgeTone($reg['TrangThai'] ?? '') }}">Đơn {{ $reg['MaDangKyKhoa'] ?? '' }} · {{ $D::date($reg['NgayDangKy'] ?? null) }}</span>
                            @if(($reg['TrangThai'] ?? '') === 'Chờ xếp lớp')
                                <form method="post" action="/courses/cancel" class="inline">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $reg['MaDangKyKhoa'] ?? '' }}">
                                    <button class="btn tiny ghost">Huỷ đơn</button>
                                </form>
                            @elseif(($reg['TrangThai'] ?? '') === 'Đã xếp lớp' && !empty($reg['MaLop']))
                                <a class="btn small" href="/class/{{ $reg['MaLop'] }}">Xem lớp {{ $reg['MaLop'] }}</a>
                            @endif
                        </div>
                    @elseif($classId !== '')
                        <div class="quick">
                            <a class="btn small ghost" href="/class/{{ $classId }}">Lớp đang học {{ $classId }}</a>
                            <span class="muted">Bạn đã theo học khoá này.</span>
                        </div>
                    @else
                        <form method="post" action="/courses/register" class="form-grid">
                            @csrf
                            <input type="hidden" name="MaKyNang" value="{{ $code }}">
                            <label class="field">
                                <span>Nguyện vọng ca học (không bắt buộc)</span>
                                <input name="GhiChu" maxlength="300" value="{{ old('GhiChu') }}" placeholder="Ví dụ: ca tối T2–T4, ưu tiên gần nhà...">
                            </label>
                            <div class="form-actions">
                                <button class="btn">Đăng ký khoá này</button>
                                <small class="muted">Đơn chưa chiếm chỗ — trung tâm xếp lớp và báo lịch sau.</small>
                            </div>
                        </form>
                    @endif
                @endif

                @if($open)
                    <details class="card form-card">
                        <summary>Lớp đang mở ({{ count($open) }})</summary>
                        <table class="table compact">
                            <thead><tr><th>Mã lớp</th><th>Lịch học</th><th>Sĩ số</th><th>Khai giảng</th><th></th></tr></thead>
                            <tbody>
                            @foreach($open as $class)
                                <tr>
                                    <td>{{ $class['MaLop'] }}<small>{{ $class['TenLop'] ?? '' }}</small></td>
                                    <td>{{ $class['Thu'] }}<small>{{ $class['MaPhong'] ?? '' }} · {{ $class['GiaoVienTen'] }}</small></td>
                                    <td>
                                        {{ $class['SiSo'] }}/{{ $class['SucChua'] ?: '—' }}
                                        @if($class['ConCho'] !== null)<small>{{ $class['ConCho'] }} chỗ</small>@endif
                                    </td>
                                    <td>{{ $class['NgayBatDauText'] }}</td>
                                    <td>
                                        @if($isStudent && $reg && ($reg['TrangThai'] ?? '') === 'Đã xếp lớp' && ($reg['MaLop'] ?? '') === $class['MaLop'])
                                            <span class="badge good">Lớp của bạn</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </details>
                @endif
            </section>
        @empty
            <section class="card">
                <p class="empty">Không có khoá học phù hợp. Thử xoá bộ lọc hoặc quay lại sau khi trung tâm mở khoá mới.</p>
            </section>
        @endforelse
    </div>

    @if($isStudent)
        <section class="card">
            <div class="card-head">
                <h2>Đơn đăng ký của tôi</h2>
                <a class="link" href="/notifications">Hộp thư thông báo</a>
            </div>
            <table class="table">
                <thead><tr><th>Mã đơn</th><th>Khoá học</th><th>Ngày gửi</th><th>Trạng thái</th><th>Lớp / phản hồi</th><th></th></tr></thead>
                <tbody>
                @forelse($myRegs as $reg)
                    <tr>
                        <td>{{ $reg['MaDangKyKhoa'] ?? '' }}</td>
                        <td>{{ $reg['MaKyNang'] }}<small>{{ $reg['TenKyNang'] }}</small></td>
                        <td>{{ $reg['NgayDangKyText'] ?? '' }}</td>
                        <td><span class="badge {{ $badgeTone($reg['TrangThai'] ?? '') }}">{{ $reg['TrangThai'] ?? '' }}</span></td>
                        <td>
                            {{ $reg['MaLop'] ?: '—' }}
                            @if(!empty($reg['PhanHoi']))<small>{{ $reg['PhanHoi'] }}</small>@endif
                        </td>
                        <td>
                            @if(($reg['TrangThai'] ?? '') === 'Chờ xếp lớp')
                                <form method="post" action="/courses/cancel" class="inline">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $reg['MaDangKyKhoa'] ?? '' }}">
                                    <button class="btn tiny ghost">Huỷ</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">Bạn chưa gửi đơn đăng ký khoá nào. Chọn một khoá phía trên để bắt đầu.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    @endif
@endsection

