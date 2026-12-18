@extends('layout')
@section('content')
    @php($D = \App\Support\Display::class)

    <section class="stats">
        @include('partials.stat', ['label' => 'Chưa đọc', 'value' => $unread, 'hint' => 'tự động cập nhật mỗi 60 giây', 'tone' => $unread > 0 ? 'warn' : 'good'])
        @include('partials.stat', ['label' => 'Tổng thông báo', 'value' => count($rows), 'hint' => '60 thông báo gần nhất'])
    </section>

    <section class="card">
        <div class="card-head">
            <h2>Hộp thông báo</h2>
            <div class="actions">
                @if(($account['Quyen'] ?? '') === 'Admin')
                    <a class="btn small" href="/notifications/send">Soạn thông báo</a>
                @endif
                <form method="post" action="/notifications/read" class="inline">
                    @csrf
                    <button class="btn small ghost">Đánh dấu tất cả đã đọc</button>
                </form>
            </div>
        </div>
        <table class="table">
            <thead><tr><th>Thời gian</th><th>Tiêu đề</th><th>Nội dung</th><th>Loại</th><th></th></tr></thead>
            <tbody>
            @forelse($rows as $row)
                <tr class="{{ empty($row['DaDoc']) ? 'row-highlight' : '' }}">
                    <td>{{ $D::datetime($row['TaoLuc'] ?? null) }}</td>
                    <td>
                        <strong>{{ $row['TieuDe'] ?? '—' }}</strong>
                        @if(empty($row['DaDoc']))<span class="badge warn">Mới</span>@endif
                    </td>
                    <td>
                        {{ $row['NoiDung'] ?? '' }}
                        @if(!empty($row['LienKet']))
                            <br><a class="btn tiny ghost" href="{{ $row['LienKet'] }}">Mở</a>
                        @endif
                    </td>
                    <td><span class="badge muted">{{ $row['Loai'] ?? 'chung' }}</span></td>
                    <td>
                        @if(empty($row['DaDoc']))
                            <form method="post" action="/notifications/read" class="inline">
                                @csrf
                                <input type="hidden" name="id" value="{{ $row['MaThongBao'] ?? '' }}">
                                <button class="btn tiny ghost">Đã đọc</button>
                            </form>
                        @else
                            <small class="muted">{{ $D::datetime($row['DocLuc'] ?? null) }}</small>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty">Chưa có thông báo nào. Khi lịch đổi/huỷ hoặc học phí được ghi nhận, thông báo sẽ xuất hiện ở đây.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
@endsection
