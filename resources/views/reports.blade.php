@extends('layout')
@section('content')
<section class="card">
<div class="toolbar no-print">@foreach($types as $key=>$label)<a class="btn {{ $type===$key?'':'ghost' }}" href="/reports?type={{ $key }}">{{ $label }}</a>@endforeach</div>
<form class="toolbar no-print">
<input type="hidden" name="type" value="{{ $type }}">
@if($type==='revenue')<input type="number" name="year" value="{{ $year }}">
@elseif($type==='receipt')<input name="receipt" placeholder="Mã biên lai" value="{{ request('receipt') }}" required>
@else<select name="class"><option value="">Tất cả lớp</option>@foreach($classes as $key)<option @selected($class===$key)>{{ $key }}</option>@endforeach</select>@endif
<button class="btn ghost">Xem</button>
@if($headers)<button class="btn" name="format" value="xlsx">Tải Excel</button><button class="btn" name="format" value="pdf">Tải PDF</button>@endif
</form>
<h2>MathCenter · {{ $title }}</h2>
<div style="overflow:auto"><table class="table"><thead><tr>@foreach($headers as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
<tbody>@foreach($rows as $row)<tr>@foreach($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>@endforeach</tbody></table></div>
@if(!$rows)<p>Không có dữ liệu để hiển thị.</p>@endif
</section>
<style>@media print { @page {size:A4 landscape} aside,header,footer,.no-print {display:none!important} main,section,section div{width:100%!important;overflow:visible!important} .table td,.table th{white-space:normal!important;font-size:9pt;padding:4px} tr{break-inside:avoid} }</style>
@endsection