@extends('layout')
@section('content')
    @php($D = \App\Support\Display::class)
    @if(!empty($error))<div class="alert error">{{ $error }}</div>@endif

    <section class="stats">
        @include('partials.stat', ['label' => 'Điểm trung bình', 'value' => $stats['avg'] === null ? '—' : $D::number($stats['avg'], 2), 'hint' => $D::rank($stats['avg']), 'tone' => $D::rankTone($stats['avg'])])
        @include('partials.stat', ['label' => 'Đã nhập điểm', 'value' => $stats['graded'] . '/' . $stats['total'], 'hint' => '(15p1 + 15p2 + GK + 3×CK)/6'])
        @include('partials.stat', ['label' => 'Cao nhất', 'value' => $stats['max'] === null ? '—' : $D::number($stats['max'], 2), 'tone' => 'good'])
        @include('partials.stat', ['label' => 'Thấp nhất', 'value' => $stats['min'] === null ? '—' : $D::number($stats['min'], 2), 'tone' => 'bad'])
    </section>

    @if(!empty($locked))
        <div class="alert warn">Lớp đã kết thúc hoặc tạm dừng — sổ điểm được khoá để bảo toàn dữ liệu.</div>
    @endif

    @if(!empty($readOnly))
        <section class="card">
            <div class="card-head"><h2>Kết quả học tập của tôi</h2><span class="muted">Điểm đã chốt và đồng bộ</span></div>
            @if(empty($hasGrades))
                <div class="alert warn">Chưa có điểm nào được nhập — giáo viên sẽ cập nhật sau mỗi buổi kiểm tra.</div>
            @endif
            <table class="table">
                <thead><tr><th>Lớp</th><th>Giáo viên</th><th>15p 1</th><th>15p 2</th><th>Giữa kỳ</th><th>Cuối kỳ</th><th>Tổng kết</th><th>Xếp loại</th></tr></thead>
                <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td><a href="/class/{{ $row['class']['MaLop'] }}">{{ $row['class']['MaLop'] }}</a><small>{{ $row['class']['TenLop'] ?? '' }}</small></td>
                        <td>{{ $row['teacher']['HoTen'] ?? '—' }}</td>
                        @if($row['grade'])
                            <td>{{ $D::number($row['grade']['diem_15p1'] ?? null, 1) }}</td>
                            <td>{{ $D::number($row['grade']['diem_15p2'] ?? null, 1) }}</td>
                            <td>{{ $D::number($row['grade']['diem_giua_ky'] ?? null, 1) }}</td>
                            <td>{{ $D::number($row['grade']['diem_cuoi_ky'] ?? null, 1) }}</td>
                            <td><strong>{{ $D::number($row['grade']['diem_tong_ket'] ?? null, 2) }}</strong></td>
                            <td><span class="badge {{ $D::rankTone($row['grade']['diem_tong_ket'] ?? null) }}">{{ $D::rank($row['grade']['diem_tong_ket'] ?? null) }}</span></td>
                        @else
                            <td colspan="6" class="muted">Giáo viên chưa nhập điểm</td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">Bạn chưa có lớp học nào</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    @else
        <form class="toolbar" method="get" action="/academic/grades">
            <select name="class" onchange="this.form.submit()">
                @foreach($classes as $item)
                    <option value="{{ $item['MaLop'] }}" @selected($classId === (string) $item['MaLop'])>{{ $item['MaLop'] }} · {{ $item['TenLop'] ?? '' }}</option>
                @endforeach
            </select>
            <span class="muted">{{ count($roster) }} học viên</span>
            <input type="search" name="q" value="{{ $q ?? '' }}" placeholder="Tìm mã hoặc tên học viên...">
            <button class="btn small">Tìm</button>
            <a class="btn small ghost" href="/export/grades?{{ http_build_query(['class' => $classId]) }}">Xuất CSV</a>
            @if(($q ?? '') !== '')
                <a class="btn small ghost" href="/academic/grades?class={{ urlencode($classId) }}">Bỏ tìm</a>
            @endif
            @foreach($distribution as $rank => $count)
                <span class="badge muted">{{ $rank }}: {{ $count }}</span>
            @endforeach
        </form>

        @if(($q ?? '') !== '' && !$roster)
            <div class="alert warn">Không có học viên nào khớp “{{ $q }}”. Xoá từ khoá để xem lại cả lớp.</div>
        @endif

        @if(!$class)
            <section class="card"><p class="empty">Bạn chưa phụ trách lớp nào.</p></section>
        @elseif(!$canEdit)
            <section class="card">
                <p class="empty">Bạn chỉ có quyền điểm danh, không được sửa điểm lớp này.</p>
                <table class="table">
                    <thead><tr><th>Mã HV</th><th>Họ tên</th><th>15p 1</th><th>15p 2</th><th>Giữa kỳ</th><th>Cuối kỳ</th><th>Tổng kết</th></tr></thead>
                    <tbody>
                    @foreach($roster as $student)
                        @php($grade = $grades[$student['MaHV']] ?? null)
                        <tr>
                            <td>{{ $student['MaHV'] }}</td>
                            <td>{{ $student['HoTen'] }}</td>
                            <td>{{ $grade ? $D::number($grade['diem_15p1'] ?? null, 1) : '—' }}</td>
                            <td>{{ $grade ? $D::number($grade['diem_15p2'] ?? null, 1) : '—' }}</td>
                            <td>{{ $grade ? $D::number($grade['diem_giua_ky'] ?? null, 1) : '—' }}</td>
                            <td>{{ $grade ? $D::number($grade['diem_cuoi_ky'] ?? null, 1) : '—' }}</td>
                            <td>{{ $grade ? $D::number($grade['diem_tong_ket'] ?? null, 2) : '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </section>
        @else
            <form method="post" action="/academic/grades">
                @csrf
                <input type="hidden" name="class" value="{{ $classId }}">
                <section class="card">
                    <div class="card-head"><h2>Sổ điểm lớp {{ $classId }}</h2><span class="muted">Ô nào để trống thì học viên đó chưa được lưu điểm</span></div>
                    <table class="table">
                        <thead><tr><th>Mã HV</th><th>Họ tên</th><th>15p 1</th><th>15p 2</th><th>Giữa kỳ</th><th>Cuối kỳ</th><th>Ghi chú</th><th>Tổng kết</th></tr></thead>
                        <tbody>
                        @forelse($roster as $student)
                            @php($grade = $grades[$student['MaHV']] ?? null)
                            <tr>
                                <td>{{ $student['MaHV'] }}</td>
                                <td>{{ $student['HoTen'] }}</td>
                                @foreach(['diem_15p1', 'diem_15p2', 'diem_giua_ky', 'diem_cuoi_ky'] as $field)
                                    <td><input class="score" type="number" step="0.1" min="0" max="10" name="entries[{{ $student['MaHV'] }}][{{ $field }}]" value="{{ $grade[$field] ?? '' }}"></td>
                                @endforeach
                                <td><input name="entries[{{ $student['MaHV'] }}][ghi_chu]" value="{{ $grade['ghi_chu'] ?? '' }}" placeholder="nhận xét"></td>
                                <td>
                                    @if($grade)
                                        <strong>{{ $D::number($grade['diem_tong_ket'] ?? null, 2) }}</strong>
                                        <span class="badge {{ $D::rankTone($grade['diem_tong_ket'] ?? null) }}">{{ $D::rank($grade['diem_tong_ket'] ?? null) }}</span>
                                    @else
                                        <span class="badge muted">chưa có</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="empty">Không có học viên khớp bộ lọc — sửa từ khoá tìm kiếm ở thanh công cụ.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                    <div class="form-actions">
                        <button class="btn">Lưu điểm</button>
                        <span class="muted">Điểm tổng kết do hệ thống tính, không nhập tay.</span>
                    </div>
                </section>
            </form>
        @endif
    @endif
@endsection
