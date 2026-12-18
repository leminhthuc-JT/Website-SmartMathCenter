@extends('layout')
@section('content')
@if($teacher)
<section class="card"><h2>Giao bài mới</h2>
<form action="/work" method="post" class="form-grid">@csrf
<label class="field">Lớp<select name="class" required>@foreach($classes as $cl)<option value="{{ $cl['MaLop'] }}">{{ $cl['TenLop'] }}</option>@endforeach</select></label>
<label class="field">Tiêu đề<input name="title" required value="{{ old('title') }}"></label>
<label class="field">Hạn nộp (giờ Việt Nam)<input type="datetime-local" required name="due"></label>
<label class="field" style="grid-column:1/-1">Đề bài<textarea required name="body" rows="4">{{ old('body') }}</textarea></label>
<div><button class="btn">Giao bài</button></div></form></section>
@endif
@forelse($tasks as $task)
@php($list=$answers->get($task['_id'],collect()))
<section class="card"><h2>{{ $task['class'] }} · {{ $task['title'] }}</h2>
<p>Hạn {{ str_replace('T',' ',$task['due']) }} · {{ $teacher?$list->count().' bài nộp':($list->count()?'Đã nộp':'Chưa nộp') }}</p>
<p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $task['body'] }}</p>
@foreach($list as $a)
<hr><strong>{{ $a['student'] }} · {{ \App\Support\Display::date($a['at'],'d/m/Y H:i') }}</strong>
<p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $a['answer'] }}</p>
@if(!empty($a['ext']))
<a class="btn ghost small" href="/work/{{ $task['_id'] }}/file/{{ rawurlencode($a['student']) }}">Tải {{ strtoupper($a['ext']) }} · {{ ceil($a['size']/1024) }} KB</a>
@endif
@if(isset($a['score']))<p><b>{{ $a['score'] }}/10</b> · {{ $a['feedback'] }}</p>@endif
@if($teacher)
<form class="toolbar" method="post" action="/work/grade">@csrf
<input type="hidden" name="key" value="{{ $a['_id'] }}"><input type="hidden" name="version" value="{{ $a['version'] }}">
<input type="number" name="score" required min="0" max="10" step=".1" placeholder="Điểm" value="{{ $a['score']??'' }}">
<textarea required name="feedback" placeholder="Nhận xét">{{ $a['feedback']??'' }}</textarea><button class="btn">Gửi kết quả</button></form>
@endif
@endforeach
@if(!$teacher && !isset($list->first()['score']) && now()->lt(now()->parse($task['due'])))
<form method="post" action="/work/{{ $task['_id'] }}/submit" enctype="multipart/form-data" class="stack">@csrf
<label class="field">Ảnh JPG, PNG hoặc PDF · tối đa 5 MB<input type="file" name="attachment" accept="image/jpeg,image/png,application/pdf"></label>
@if(!empty($list->first()['ext']))<label><input type="checkbox" name="remove" value="1"> Bỏ tệp cũ nếu không chọn tệp mới</label>@endif
<textarea name="answer" rows="5" placeholder="Nhập lời giải">{{ $list->first()['answer']??'' }}</textarea>
<div><button class="btn">{{ $list->count()?'Nộp lại':'Nộp bài' }}</button></div></form>
@endif</section>
@empty<section class="card">Chưa có bài tập.</section>@endforelse
@endsection