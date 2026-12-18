@extends('layout')
@section('content')
<section class="card"><h2>Sao lưu MongoDB</h2>
<p>Mỗi ngày lúc 03:15 · Giữ 14 bản đã phục hồi thử thành công. Bản sao nằm trên ổ Docker riêng của máy chủ. Không bao gồm Redis, Cassandra và Neo4j.</p>
<p>Mỗi lần kiểm tra sẽ đối chiếu SHA-256, phục hồi vào MongoDB tạm cô lập và kiểm tra các bộ sưu tập.</p>
@if($busy)<p>Đang chờ hoặc đang xử lý…</p>
@elseif($result)<p>{{ str_contains($result,' 0 ')?'Thành công':'Thất bại, xem nhật ký dịch vụ backup' }} · {{ $result }}</p>@endif
<form method="post">@csrf<button class="btn" name="job" value="create" @disabled($busy)>Tạo và kiểm tra ngay</button></form>
<table class="table"><thead><tr><th>Tệp (UTC)</th><th>Dung lượng</th><th>Kiểm tra thành công</th><th></th></tr></thead><tbody>
@foreach($files as $name=>$f)<tr><td>{{ $name }}</td><td>{{ number_format($f['size']/1024,1) }} KB</td><td>{{ $f['verified']?date('d/m/Y H:i',$f['verified']):'Chưa xác minh' }}</td>
<td><form method="post">@csrf<button class="btn ghost" name="job" value="{{ $name }}" @disabled($busy)>Phục hồi thử</button></form></td></tr>@endforeach
</tbody></table></section>
@endsection