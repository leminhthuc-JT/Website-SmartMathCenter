@extends('layout')
@section('content')
<section class="card"><h2>Chờ đối soát · {{ count($rows) }}</h2>
<p>Kiểm tra số tiền và nội dung trên sao kê ngân hàng trước khi xác nhận.</p>
@forelse($rows as $row)
<form method="post" action="/transfers" class="stack">@csrf
<h3>{{ \App\Support\VietQr::content('HP '.($row['MaPhieu']??$row['Id']).' '.$row['MaHV']) }} · @money($row['SoTienBao']??$row['SoTien'])</h3>
<span>Học viên {{ $row['MaHV'] }} · Tháng {{ $row['Thang'] }} · Ghi danh {{ $row['MaDangKy'] }} · {{ \App\Support\Display::date($row['BaoLuc']??null,'d/m/Y H:i') }}</span>
<input type="hidden" name="id" value="{{ $row['Id'] }}">
<input type="hidden" name="amount" value="{{ $row['SoTienBao']??0 }}">
<input name="reason" placeholder="Ghi chú đối soát hoặc lý do từ chối">
<div><button class="btn" name="action" value="accept" onclick="return confirm('Đã kiểm tra tiền vào tài khoản?')">Đã nhận tiền</button>
<button class="btn ghost" name="action" value="reject">Từ chối</button></div></form><hr>
@empty<p>Không có giao dịch chờ duyệt.</p>@endforelse</section>
@endsection