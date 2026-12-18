@extends('layout')
@section('content')
    @if(!empty($error))
        <div class="alert error">{{ $error }}</div>
    @endif
    @if($role === 'Admin')
        @include('dashboard.admin')
    @elseif($role === 'GiaoVien')
        @include('dashboard.teacher')
    @else
        @include('dashboard.student')
    @endif
@endsection
