@extends('layout')
@section('content')
@if(!$admin)
<section class="card"><h2>Xin bảo lưu</h2>
<p>Ngày kết thúc là dự kiến. Liên hệ trung tâm khi trở lại. Quá một năm bảo lưu, hồ sơ chuyển sang đã nghỉ.</p>
<form class="form-grid" method="post" action="/leaves">@csrf
<label class="field">Từ ngày<input type="date" name="start" min="{{ today()->toDateString() }}" required></label>
<label class="field">Dự kiến trở lại<input type="date" name="end" required></label>
<label class="field">Lý do<textarea name="reason" maxlength="1500" required>{{ old('reason') }}</textarea></label>
<div><button class="btn">Gửi đơn</button></div></form></section>
@endif
<section class="card"><h2>Đơn bảo lưu</h2>
@forelse($rows as $row)
<article><h3>{{ $row['MaHV'] }} · {{ $row['start'] }} → {{ $row['end'] }}</h3>
<p>{{ $row['reason'] }}</p><span class="badge">{{ $row['status'] }}</span> {{ $row['note']??'' }}
@if($admin && $row['status']==='Chờ duyệt')
<form method="post" action="/leaves/{{ $row['_id'] }}">@csrf
<input name="note" placeholder="Phản hồi (bắt buộc nếu từ chối)">
<button name="decision" value="yes" class="btn">Duyệt</button>
<button name="decision" value="no" class="btn ghost">Từ chối</button></form>
@endif
</article><hr>
@empty<p>Chưa có đơn.</p>@endforelse</section>
@endsection