@extends('layout')
@section('content')
<section class="card"><h2>Xếp buổi học theo lịch tuần</h2>
<p>Giữ thứ học và thời lượng của lớp. Ưu tiên giờ cũ và giáo viên phụ trách, sau đó tìm ca, giáo viên cùng chuyên môn hoặc từng phụ trách khóa và phòng còn trống đủ sức chứa.</p>
<form class="toolbar" method="get">
<select name="class" required>@foreach($classes as $cl)<option value="{{ $cl['MaLop'] }}" @selected(request('class')===$cl['MaLop'])>{{ $cl['MaLop'] }} · {{ $cl['TenLop'] }}</option>@endforeach</select>
<input type="date" name="date" value="{{ request('date',today()->toDateString()) }}" min="{{ today()->toDateString() }}" required>
<label>Số tuần <input type="number" min="1" max="8" name="weeks" value="{{ request('weeks',1) }}" required></label>
<button class="btn">Tìm lịch</button></form>
@if($rows)
<table class="table"><thead><tr><th>Ngày</th><th>Giờ</th><th>Giáo viên</th><th>Phòng</th><th>Kết quả</th></tr></thead>
<tbody>@foreach($rows as $row)<tr>@foreach($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>@endforeach</tbody></table>
@if(request()->isMethod('get'))
<form method="post" action="/planner">@csrf
@foreach(['class','date','weeks'] as $key)<input type="hidden" name="{{ $key }}" value="{{ request($key) }}">@endforeach
<button class="btn">Kiểm tra lại và xếp các buổi còn trống</button></form>
@endif
@elseif(request('class'))<p>Không có ngày học trong khoảng đã chọn.</p>@endif</section>
@endsection