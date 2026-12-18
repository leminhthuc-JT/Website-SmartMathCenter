@extends('layout')
@section('content')
@php($D=\App\Support\Display::class)
<form class="toolbar"><input type="month" name="month" value="{{ $month }}" required><button class="btn">Xem tháng</button></form>
<section class="stats">
@foreach(['receipts'=>'Thực thu','salary'=>'Lương phân bổ','profit'=>'Lợi nhuận tạm tính'] as $field=>$label)
@include('partials.stat',['label'=>$label,'value'=>$D::money(array_sum(array_column($rows,$field))),'hint'=>$month])
@endforeach
</section>
<section class="card">
<h2>Thu chi theo lớp</h2>
<p>Thực thu theo ngày đóng − lương giáo viên − tiền phòng − chi phí khác. Lương thực nhận phân bổ theo tỷ trọng tiền dạy trên bảng công. Dấu * chỉ số liệu chưa chốt hoặc dùng bảng công hiện tại để phân bổ.</p>
<p class="muted">Chi phí chưa nhập tạm tính bằng 0. Chi phí lớp dùng riêng cho báo cáo, không tạo bút toán sổ quỹ.</p>
@if(array_sum($unassigned))<div class="alert error">Chưa phân bổ vào lớp · Thực thu {{ $D::money($unassigned['receipts']) }} · Lương {{ $D::money($unassigned['salary']) }}</div>@endif
<div style="overflow:auto"><table class="table"><thead><tr><th>Lớp</th><th>Thực thu</th><th>Lương</th><th>Phòng</th><th>Khác</th><th>Lợi nhuận</th><th>Biên</th></tr></thead><tbody>
@foreach($rows as $id=>$row)
<tr><td>{{ $id }} · {{ $row['name'] }}</td><td>{{ $D::money($row['receipts']) }}</td>
<td>{{ $D::money($row['salary']) }}{{ $row['estimated']?' *':'' }}</td>
<td>{{ $row['entered']?$D::money($row['rent']):'—' }}</td><td>{{ $row['entered']?$D::money($row['other']):'—' }}</td>
<td><b class="badge {{ $row['profit']<0?'bad':'good' }}">{{ $D::money($row['profit']) }}</b></td>
<td>{{ $row['margin']===null?'—':$row['margin'].'%' }}</td></tr>
<tr><td colspan="7"><details><summary>{{ $row['entered']?'Sửa':'Nhập' }} chi phí · {{ $id }}</summary>
<form method="post" action="/profit" class="form-grid">@csrf
<input type="hidden" name="month" value="{{ $month }}"><input type="hidden" name="class" value="{{ $id }}"><input type="hidden" name="version" value="{{ $row['version'] }}">
<label class="field">Tiền phòng (đ)<input name="rent" type="number" min="0" required value="{{ $row['rent'] }}"></label>
<label class="field">Chi phí khác (đ)<input name="other" type="number" min="0" required value="{{ $row['other'] }}"></label>
<label class="field">Ghi chú<input name="note" value="{{ $row['note'] }}"></label>
<div><button class="btn">Lưu chi phí tháng</button></div></form></details></td></tr>
@endforeach</tbody></table></div></section>
@endsection