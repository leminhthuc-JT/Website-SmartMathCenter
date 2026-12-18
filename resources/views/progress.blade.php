@extends('layout')
@section('content')
@if(count($students)>1)
<form class="toolbar"><select name="student">@foreach($students as $s)<option value="{{ $s['MaHV'] }}" @selected($id===$s['MaHV'])>{{ $s['MaHV'] }} · {{ $s['HoTen'] }}</option>@endforeach</select><button class="btn">Xem kết quả</button></form>
@endif
@if($topics)
<section class="card"><h2>Nội dung cần ôn lại</h2>
<p>Bài tập dưới 6,5 điểm và phản hồi của giáo viên</p>
@foreach($topics as $topic)<p>{{ $topic }}</p>@endforeach</section>
@endif
<section class="card"><h2>Khóa học gợi ý</h2>
@forelse($ideas as $idea)
<h3>{{ $idea['name'] }} · {{ $idea['class'] }} · còn {{ $idea['left'] }} chỗ</h3>
<p>{{ $idea['reason'] }}</p>
@empty<p>Chưa đủ dữ liệu hoặc chưa có lớp phù hợp đang tuyển.</p>@endforelse
@if(session('account.Quyen')==='HocVien')<a href="/courses">Xem lịch và đăng ký khóa học</a>@endif</section>
@forelse($grades as $g)
<section class="card"><h2>{{ $g['MaLop'] }} · Tổng kết {{ $g['DiemTongKet']??'—' }}/10</h2>
@php($tests=['15 phút lần 1'=>$g['Diem15p1']??null,'15 phút lần 2'=>$g['Diem15p2']??null,'Giữa kỳ'=>$g['DiemGiuaKy']??null,'Cuối kỳ'=>$g['DiemCuoiKy']??null])
@foreach(['Theo bài kiểm tra'=>$tests,'Điểm tổng kết ở lần lưu cuối mỗi tháng'=>$months[$g['MaLop']]??[]] as $label=>$series)
<h3>{{ $label }}</h3>
@php($last=null)
@forelse($series as $k=>$value)
<p style="display:grid;grid-template-columns:110px 1fr 90px;gap:10px;align-items:center">
<span>{{ $k }}</span><progress style="width:100%;accent-color:#08786d" max="10" value="{{ $value??0 }}"></progress>
<b>{{ $value??'—' }} @if(isset($last,$value)) ({{ sprintf('%+.2f',$value-$last) }}) @endif</b></p>
@php($last=$value)
@empty<p>Chưa có lịch sử tháng. Hệ thống bắt đầu lưu từ lần cập nhật điểm tiếp theo.</p>@endforelse
@endforeach</section>
@empty<section class="card">Chưa có điểm.</section>@endforelse
@endsection