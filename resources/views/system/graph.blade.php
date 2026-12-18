@extends('layout')
@section('content')
    @php($D = \App\Support\Display::class)
    @if($error)<div class="alert error">{{ $error }}</div>@endif

    <form class="toolbar" method="get" action="/graph">
        <input type="search" name="q" value="{{ $q }}" list="graphKeys" placeholder="Nhập mã lớp / mã học viên / mã nhân sự (vd: TA01, HV01, GV01)">
        <datalist id="graphKeys">
            @foreach($classes as $class)<option value="{{ $class['MaLop'] }}">{{ $class['TenLop'] ?? '' }}</option>@endforeach
            @foreach($students as $student)<option value="{{ $student['MaHV'] }}">{{ $student['HoTen'] ?? '' }}</option>@endforeach
        </datalist>
        <button class="btn small">Xem đồ thị</button>
        <a class="btn small ghost" href="/graph">Toàn cảnh</a>
        <span class="muted">{{ count($nodes) }} điểm · {{ count($edges) }} quan hệ</span>
    </form>

    <section class="card">
        <div class="card-head">
            <h2>Đồ thị quan hệ</h2>
            <span class="muted">Vẽ bằng SVG phía server · điểm trung tâm ở giữa</span>
        </div>
        @if($nodes)
            <div class="graph-wrap">
                <svg viewBox="0 0 860 580" class="graph" role="img" aria-label="Đồ thị quan hệ">
                    @foreach($edges as $edge)
                        @php($from = $positions[$edge['from']] ?? null)
                        @php($to = $positions[$edge['to']] ?? null)
                        @if($from && $to)
                            <line x1="{{ $from['x'] }}" y1="{{ $from['y'] }}" x2="{{ $to['x'] }}" y2="{{ $to['y'] }}" class="edge edge-{{ $edge['type'] }}"/>
                        @endif
                    @endforeach
                    @foreach($nodes as $index => $node)
                        @php($position = $positions[$node['id']] ?? ['x' => 0, 'y' => 0])
                        <g class="node node-{{ $node['type'] }}">
                            <circle cx="{{ $position['x'] }}" cy="{{ $position['y'] }}" r="{{ $index === 0 ? 30 : 20 }}"/>
                            <text x="{{ $position['x'] }}" y="{{ $position['y'] + 4 }}" text-anchor="middle">{{ $node['id'] }}</text>
                            <text x="{{ $position['x'] }}" y="{{ $position['y'] + ($index === 0 ? 48 : 36) }}" text-anchor="middle" class="node-label">{{ mb_strimwidth($node['label'], 0, 22, '…') }}</text>
                        </g>
                    @endforeach
                </svg>
            </div>
            <div class="legend">
                <span class="legend-item node-LopHoc">Lớp học</span>
                <span class="legend-item node-HocVien">Học viên</span>
                <span class="legend-item node-NhanSu">Nhân sự</span>
                <span class="legend-item node-KyNang">Khoá học</span>
                <span class="legend-item node-PhongHoc">Phòng học</span>
            </div>
        @else
            <p class="empty">Không tìm thấy dữ liệu cho "{{ $q }}". Thử mã lớp (TA01) hoặc mã học viên (HV01).</p>
        @endif
    </section>

    <section class="card">
        <div class="card-head"><h2>Danh sách quan hệ</h2></div>
        <table class="table">
            <thead><tr><th>Từ</th><th>Quan hệ</th><th>Đến</th></tr></thead>
            <tbody>
            @forelse(array_slice($edges, 0, 80) as $edge)
                <tr>
                    <td>{{ $edge['from'] }}</td>
                    <td><span class="badge muted">{{ $edge['type'] }}</span></td>
                    <td>{{ $edge['to'] }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="empty">Chưa có quan hệ nào</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
@endsection
