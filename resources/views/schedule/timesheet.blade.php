@extends('layout')
@section('content')
    @php($D = \App\Support\Display::class)

    <form class="toolbar" method="get" action="/timesheet">
        <input type="month" name="month" value="{{ $month }}">
        @if($isAdmin)
            <select name="gv">
                @foreach($teachers as $teacher)
                    <option value="{{ $teacher['MaNS'] }}" @selected($maNS === (string) $teacher['MaNS'])>{{ $teacher['MaNS'] }} · {{ $teacher['HoTen'] ?? '' }}</option>
                @endforeach
            </select>
        @endif
        <button class="btn small">Xem bảng công</button>
        <span class="muted">Đơn giá: {{ $D::money($data['rate']) }} / buổi tính lương</span>
    </form>

    <section class="stats">
        @include('partials.stat', ['label' => 'Buổi dự kiến', 'value' => $data['stats']['planned'], 'hint' => $data['start'] . ' → ' . $data['end'], 'tone' => 'good'])
        @include('partials.stat', ['label' => 'Đã dạy', 'value' => $data['stats']['taught'], 'hint' => $D::number($data['stats']['hours'], 1) . ' giờ'])
        @include('partials.stat', ['label' => 'Đã huỷ', 'value' => $data['stats']['cancelled'], 'tone' => $data['stats']['cancelled'] > 0 ? 'warn' : ''])
        @include('partials.stat', ['label' => 'Dạy thay', 'value' => $data['stats']['substitute'], 'hint' => $data['stats']['replaced'] . ' buổi bị thay'])
        @include('partials.stat', ['label' => 'Lương giảng dạy', 'value' => $D::money($data['stats']['income']), 'hint' => 'tính đến ' . $data['asOf'], 'tone' => 'good'])
    </section>

    <section class="card">
        <div class="card-head">
            <h2>{{ $data['teacher']['HoTen'] ?? $maNS }} · tháng {{ $month }}</h2>
            <span class="muted">{{ $data['teacher']['LoaiNS'] ?? '—' }} · {{ $data['teacher']['ChuyenNganh'] ?? 'chưa cập nhật chuyên ngành' }}</span>
        </div>
        @if($data['noSessions'])
            <p class="empty">
                Chưa có buổi học nào trong tháng.
                @if($isAdmin)
                    Hãy sinh buổi tại <a href="/schedule">Sổ buổi học</a> hoặc chạy <code>php artisan center:plan --weeks=8</code>.
                @else
                    Xem <a href="/academic/schedule">thời khóa biểu tuần</a> hoặc liên hệ quản trị để sinh buổi.
                @endif
            </p>
        @else
            <table class="table">
                <thead><tr><th>Ngày</th><th>Thứ</th><th>Lớp</th><th>Giờ</th><th>Loại</th><th>Trạng thái</th><th>Vai trò</th><th>Giờ dạy</th><th>Thù lao</th><th>Ghi chú</th></tr></thead>
                <tbody>
                @foreach($data['rows'] as $row)
                    <tr class="{{ $row['TrangThai'] === 'Đã huỷ' ? 'row-muted' : '' }}">
                        <td>{{ $row['Ngay'] }}</td>
                        <td>{{ $row['Thu'] }}</td>
                        <td>{{ $row['MaLop'] }}<br><small class="muted">{{ $row['TenLop'] }}</small></td>
                        <td>{{ $row['BatDau'] }}–{{ $row['KetThuc'] }}</td>
                        <td><span class="badge {{ match($row['LoaiBuoi']) { 'Dạy bù' => 'warn', 'Dạy thay' => 'good', default => 'muted' } }}">{{ $row['LoaiBuoi'] }}</span></td>
                        <td>@status($row['TrangThai'])</td>
                        <td>{{ $row['VaiTro'] }}</td>
                        <td>{{ $D::number($row['hours'], 1) }}h</td>
                        <td>{{ $row['income'] > 0 ? $D::money($row['income']) : '—' }}</td>
                        <td>{{ $row['GhiChu'] ?: '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="hint">
                Lương giảng dạy tạm tính thù lao các buổi <strong>đã diễn ra tính đến hôm nay</strong> (trừ buổi
                <strong>Đã huỷ</strong>), không cộng các buổi tương lai. Buổi bị người khác dạy thay không được tính cho
                GV gốc; buổi dạy thay được tính cho người dạy.
            </p>
        @endif
    </section>
    @include('payroll')
@endsection
