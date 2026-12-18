@php($pay = app(\App\Services\Center::class)->m->one('BangLuong',['_id'=>$maNS.'|'.$month]))
<section class="card"><h2>Lương tháng {{ $month }}</h2>
@if($pay)
<p>Đã chốt {{ $D::date($pay['at']) }} · Lương giảng dạy @money($pay['base']) · Thưởng @money($pay['bonus']) · Phụ cấp @money($pay['extra']) · Khấu trừ @money($pay['deduct'])</p>
<h3>Thực nhận @money($pay['net'])</h3><p>{{ $pay['note']??'' }}</p>
@elseif($isAdmin && $maNS)
<form action="/payroll" method="post" class="form-grid" onsubmit="return confirm('Chốt lương theo số buổi đã dạy hiện tại? Sau khi chốt không thể sửa.')">@csrf
<input type="hidden" name="teacher" value="{{ $maNS }}"><input type="hidden" name="month" value="{{ $month }}">
<input type="hidden" name="base" value="{{ $data['stats']['income'] }}">
@foreach(['bonus'=>'Thưởng','extra'=>'Phụ cấp','deduct'=>'Khấu trừ'] as $k=>$label)
<label class="field">{{ $label }} (đ)<input name="{{ $k }}" type="number" required min="0" value="0"></label>
@endforeach
<label class="field">Ghi chú<input name="note"></label>
<div class="form-actions"><output></output><button class="btn">Chốt lương</button></div>
<script>
{const f=document.currentScript.closest('form'),v=k=>Number(f.elements[k].value);
f.oninput=()=>f.querySelector('output').value='Thực nhận '+(v('base')+v('bonus')+v('extra')-v('deduct')).toLocaleString('vi-VN')+' đ';f.oninput()}
</script></form>
@else<p>Chưa chốt lương.</p>@endif</section>