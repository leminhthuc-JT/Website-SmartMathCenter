@extends('layout')
@section('content')
    <div class="toolbar no-print">
        <a class="btn small ghost" href="/finance">← Về học phí</a>
        <a class="btn" href="/reports?type=receipt&receipt={{ urlencode($payment['Id']) }}&format=xlsx">Tải Excel</a>
        <a class="btn ghost" href="/reports?type=receipt&receipt={{ urlencode($payment['Id']) }}&format=pdf">Tải PDF</a>
        <span class="muted">In bằng Ctrl+P (⌘P trên macOS) — chọn “Save as PDF” nếu cần lưu hồ sơ.</span>
    </div>

    <section class="card receipt">
        <div class="receipt-head">
            <div>
                <strong>TRUNG TÂM TOÁN HỌC MATHCENTER</strong>
                <small>Hệ quản lý trung tâm Toán</small>
                <small>Điện thoại: 028 1234 5678 · Email: ketoan@mathcenter.vn</small>
            </div>
            <div class="receipt-no">
                <span>Biên lai thu học phí</span>
                <strong>#{{ $payment['Id'] }}</strong>
                <small>Ngày {{ $date }}</small>
            </div>
        </div>

        <ul class="list">
            <li><span>Học viên</span><strong>{{ $student['HoTen'] ?? ($payment['MaHV'] ?? '') }} ({{ $payment['MaHV'] ?? '' }})</strong></li>
            <li><span>Lớp</span><strong>{{ $class['TenLop'] ?? ($enroll['MaLop'] ?? '—') }} · {{ $enroll['MaLop'] ?? '' }}</strong></li>
            <li><span>Phiếu ghi danh</span><strong>#{{ $payment['MaDangKy'] ?? '' }}</strong></li>
            <li><span>Hình thức</span><strong>{{ $payment['HinhThuc'] ?? '—' }}</strong></li>
            <li><span>Nội dung</span><strong>{{ $payment['GhiChu'] ?? '' }}</strong></li>
        </ul>

        <table class="table">
            <thead><tr><th>Khoản thu</th><th>Học phí khoá</th><th>Đã đóng (luỹ kế)</th><th>Còn nợ</th></tr></thead>
            <tbody>
            <tr>
                <td>Học phí lớp {{ $enroll['MaLop'] ?? '' }}</td>
                <td>@money($fee)</td>
                <td>@money($paidTotal)</td>
                <td class="{{ $debt > 0 ? 'text-bad' : 'text-good' }}">@money($debt)</td>
            </tr>
            </tbody>
        </table>

        <div class="receipt-total">
            <span>Số tiền thu lần này</span>
            <strong>{{ $amountText }}</strong>
        </div>

        <div class="receipt-sign">
            <div><small>Người nộp tiền</small><span>(Ký, ghi rõ họ tên)</span></div>
            <div><small>Người thu tiền</small><span>{{ session('account.TenHienThi') ?? '' }}</span></div>
        </div>
    </section>
@endsection
