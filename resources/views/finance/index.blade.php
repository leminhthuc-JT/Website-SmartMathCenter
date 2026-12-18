@extends('layout')
@section('content')
    @if($isAdmin)<p><a class="btn" href="/transfers">Kiểm tra chuyển khoản</a></p>@endif
    @php($D = \App\Support\Display::class)
    <section class="stats">
        @include('partials.stat', ['label' => $isAdmin ? 'Học phí phải thu' : 'Học phí tháng', 'value' => $D::money($summary['fee']), 'hint' => $summary['count'] . ($isAdmin ? ' phiếu ghi danh' : ' phiếu thu tháng')])
        @include('partials.stat', ['label' => 'Đã thu', 'value' => $D::money($summary['paid']), 'tone' => 'good', 'hint' => $isAdmin ? 'Theo phiếu ghi danh' : 'Theo phiếu thu tháng'])
        @include('partials.stat', ['label' => 'Còn nợ', 'value' => $D::money($summary['debt']), 'tone' => $summary['debt'] > 0 ? 'bad' : 'good', 'hint' => $summary['overdue'] . ' phiếu còn nợ'])
        @include('partials.stat', ['label' => 'Phiếu còn nợ', 'value' => $summary['overdue'], 'tone' => 'warn', 'hint' => $summary['overdue'] > 0 ? 'Cần theo dõi' : 'Đã đóng đủ'])
        @if($isAdmin)
            @include('partials.stat', ['label' => 'Chờ xác nhận', 'value' => $pendingCash, 'hint' => $pendingCash > 0 ? 'Phiếu còn nợ' : 'Không có phiếu chờ thu', 'tone' => $pendingCash > 0 ? 'warn' : 'good'])
        @endif
    </section>

    @if($isAdmin)
        <div class="toolbar">
            <a class="btn small" href="#tao-phieu-thu">＋ Tạo phiếu thu theo tháng</a>
            <span class="muted">Chọn tháng &amp; khoá học để tạo phiếu và gửi thông báo cho học viên.</span>
        </div>
    @endif

    <div class="grid two">
        @if($canPay)
            <section class="card">
                <div class="card-head"><h2>Thu học phí</h2><span class="muted">Thu full phần còn nợ</span></div>
                @if($options)
                    <form method="post" action="/finance/pay" class="form-grid">
                        @csrf
                        <label class="field span2"><span>Phiếu ghi danh <b class="req">*</b></span>
                            <select name="MaDangKy" required>
                                @foreach($options as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field span2"><span>Số tiền</span>
                            <input value="Full phần còn nợ (hệ thống tự tính)" disabled>
                        </label>
                        <label class="field"><span>Hình thức</span>
                            <select name="HinhThuc">
                                @foreach(['Tiền mặt', 'Chuyển khoản', 'QR', 'Thẻ'] as $method)
                                    <option value="{{ $method }}">{{ $method }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field span2"><span>Ghi chú</span><input name="GhiChu" placeholder="Ví dụ: thu đủ học phí"></label>
                        <div class="form-actions"><button class="btn">Xác nhận thanh toán full</button></div>
                    </form>
                @else
                    <p class="empty">Tất cả học viên đã đóng đủ học phí 🎉</p>
                @endif
            </section>
        @endif
        <section class="card">
            <div class="card-head"><h2>Doanh thu 6 tháng</h2></div>
            @if($revenue)
                @include('partials.bars', ['series' => $revenue])
            @else
                <p class="empty">Chỉ quản trị viên xem được doanh thu</p>
            @endif
        </section>
    </div>

    @if($isAdmin)
        <section class="card" id="tao-phieu-thu">
            <div class="card-head">
                <h2>Tạo phiếu thu theo tháng</h2>
                <span class="muted">Chọn tháng &amp; khoá → tạo phiếu và gửi thông báo cho học viên</span>
            </div>
            @if($courses)
                <form method="post" action="/finance/monthly" class="form-grid">
                    @csrf
                    <label class="field"><span>Tháng <b class="req">*</b></span>
                        <input type="month" name="month" value="{{ $month }}" required>
                    </label>
                    <label class="field"><span>Hạn thanh toán</span>
                        <input type="date" name="HanThanhToan" value="{{ $dueDefault }}">
                    </label>
                    <div class="field span2">
                        <span>Khoá học <b class="req">*</b></span>
                        <div class="billing-courses">
                            @foreach($courses as $course)
                                <label class="billing-course">
                                    <input type="checkbox" name="MaKyNang[]" value="{{ $course['MaKyNang'] }}">
                                    <span>
                                        <strong>{{ $course['MaKyNang'] }} · {{ $course['TenKyNang'] }}</strong>
                                        <small>{{ $course['SoLop'] }} lớp · {{ $course['SoHocVien'] }} học viên · {{ $D::money($course['DonGia'] ?? 0) }}/buổi</small>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                    <div class="form-actions">
                        <button class="btn">Tạo phiếu thu &amp; gửi thông báo</button>
                        <span class="muted">Phiếu của tháng đã có sẽ được bỏ qua (không tạo trùng). Học phí tháng = đơn giá/buổi × số buổi trong tháng.</span>
                    </div>
                </form>
            @else
                <p class="empty">Chưa có khoá nào có lớp và học viên đang học. Hãy ghi danh học viên trước khi tạo phiếu thu tháng.</p>
            @endif
        </section>
    @endif

    @if($isAdmin)
    <form class="toolbar" method="get" action="/finance">
        <input type="search" name="q" value="{{ $q }}" placeholder="Tìm theo mã học viên hoặc mã lớp...">
        <label class="check"><input type="checkbox" name="debt" value="1" @checked($debtOnly)> Chỉ phiếu còn nợ</label>
        <button class="btn small">Lọc</button>
        <a class="btn small ghost" href="/finance">Bỏ lọc</a>
        <a class="btn small ghost" href="/export/tuition?{{ http_build_query(array_filter(['q' => $q, 'debt' => $debtOnly ? '1' : ''], fn ($v) => $v !== '')) }}">Xuất CSV</a>
        <span class="muted">{{ count($rows) }} phiếu</span>
    </form>

    <section class="card">
        <div class="card-head"><h2>Công nợ theo phiếu ghi danh</h2><span class="muted">Học phí = đơn giá khoá × số buổi · Chọn hình thức và bấm Xác nhận để thu full phần còn nợ; phiếu đã đóng sẽ rời công nợ.</span></div>
        <table class="table">
            <thead><tr><th>Mã ĐK</th><th>Học viên</th><th>Lớp</th><th>Học phí</th><th>Đã đóng</th><th>Còn nợ</th><th>Tình trạng</th><th>Hình thức</th><th>Xác nhận</th><th>Ngày ĐK</th></tr></thead>
            <tbody>
            @forelse($rows as $row)
                <tr>
                    <td>#{{ $row['MaDangKy'] }}</td>
                    <td>{{ $row['MaHV'] }}<small>{{ $row['HoTen'] }}</small></td>
                    <td><a href="/class/{{ $row['MaLop'] }}">{{ $row['MaLop'] }}</a><small>{{ $row['TenLop'] }}</small></td>
                    <td>@money($row['HocPhi'])</td>
                    <td>@money($row['DaDong'])</td>
                    <td class="{{ $row['ConNo'] > 0 ? 'text-bad' : 'text-good' }}">@money($row['ConNo'])</td>
                    <td>
                        @if($row['ConNo'] <= 0)
                            <span class="badge good">Đã đóng</span>
                        @else
                            <span class="badge bad">Chưa đóng</span>
                            @if(!empty($row['ChoXacNhanQR']))
                                <span class="badge warn">Chờ xác nhận QR</span>
                            @endif
                        @endif
                    </td>
                    <td>
                        @php($methodLabel = ($row['HinhThucThanhToan'] ?? 'Online') === 'Online' ? 'Online (QR)' : 'Trực tiếp (offline)')
                        @if(($row['TrangThai'] ?? '') === 'Đã huỷ')
                            <span class="badge muted">{{ $methodLabel }}</span>
                        @elseif($row['ConNo'] <= 0)
                            <span class="badge good">{{ $methodLabel }}</span>
                        @else
                            <select name="HinhThucThanhToan" form="confirm-{{ $loop->index }}" aria-label="Hình thức thanh toán" title="Online = đã nhận chuyển khoản; Trực tiếp = nhận tiền mặt">
                                <option value="Online" @selected($row['HinhThucThanhToan'] === 'Online')>Online (QR)</option>
                                <option value="Trực tiếp" @selected($row['HinhThucThanhToan'] !== 'Online')>Trực tiếp (offline)</option>
                            </select>
                        @endif
                    </td>
                    <td>
                        @if(($row['TrangThai'] ?? '') === 'Đã huỷ')
                            <span class="muted">Đã huỷ</span>
                        @elseif($row['ConNo'] <= 0)
                            <span class="muted">Đã đóng</span>
                        @else
                            <form id="confirm-{{ $loop->index }}" class="inline-form" method="post" action="/finance/confirm-cash">
                                @csrf
                                <input type="hidden" name="MaDangKy" value="{{ $row['MaDangKy'] }}">
                                <input type="hidden" name="MaPhieu" value="">
                                <input type="hidden" name="back" value="{{ request()->getRequestUri() }}">
                                <button class="btn tiny" title="Thu full phần còn nợ">Xác nhận</button>
                            </form>
                        @endif
                    </td>
                    <td>{{ $row['NgayDangKy'] }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty">Không có phiếu nào phù hợp</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
    @endif

    <section class="card">
        <div class="card-head">
            <h2>Phiếu thu theo tháng</h2>
            <form class="inline-form" method="get" action="/finance">
                @if($q !== '')<input type="hidden" name="q" value="{{ $q }}">@endif
                @if($debtOnly)<input type="hidden" name="debt" value="1">@endif
                <input type="month" name="month" value="{{ $month }}">
                <button class="btn small ghost">Xem tháng</button>
            </form>
        </div>
        <p class="muted" style="margin-top:-4px">{{ \App\Services\Center::monthLabel($month) }} · {{ count($invoices) }} phiếu. Phiếu Online: học viên báo chuyển khoản, Admin đối soát; phiếu Trực tiếp: Admin bấm “Xác nhận”.</p>
        <table class="table">
            <thead><tr><th>Mã phiếu</th><th>Học viên</th><th>Lớp / Khoá</th><th>Số buổi</th><th>Số tiền</th><th>Hạn</th><th>Hình thức</th><th>Trạng thái</th><th>Thanh toán</th></tr></thead>
            <tbody>
            @forelse($invoices as $invoice)
                <tr>
                    <td>#{{ $invoice['MaPhieu'] ?? $invoice['Id'] }}<small>ĐK #{{ $invoice['MaDangKy'] }}</small></td>
                    <td>{{ $invoice['MaHV'] }}<small>{{ $invoice['HoTen'] }}</small></td>
                    <td>{{ $invoice['MaLop'] }}<small>{{ $invoice['TenKyNang'] }}</small></td>
                    <td>{{ $invoice['SoBuoi'] ?? 0 }}</td>
                    <td>@money($invoice['SoTien'] ?? 0)</td>
                    <td>{{ $invoice['HanText'] }}</td>
                    <td>
                        @if(($invoice['HinhThucThanhToan'] ?? 'Online') === 'Online')
                            <span class="badge ok">Online</span>
                        @else
                            <span class="badge muted">Trực tiếp</span>
                        @endif
                    </td>
                    <td>
                        @if($invoice['DaThanhToan'])
                            <span class="badge good">Đã thanh toán</span>
                        @elseif(!empty($invoice['ChoXacNhanQR']))
                            <span class="badge warn">Chờ đối soát QR</span>
                        @else
                            <span class="badge bad">Chưa thanh toán</span>
                        @endif
                    </td>
                    <td>
                        @if($invoice['DaThanhToan'])
                            <span class="muted">Đã ghi nhận</span>
                        @elseif($isAdmin && ($invoice['HinhThucThanhToan'] ?? 'Online') !== 'Online')
                            <form class="inline-form" method="post" action="/finance/confirm-cash">
                                @csrf
                                <input type="hidden" name="MaDangKy" value="{{ $invoice['MaDangKy'] }}">
                                <input type="hidden" name="MaPhieu" value="{{ $invoice['Id'] }}">
                                <input type="hidden" name="back" value="{{ request()->getRequestUri() }}">
                                <button class="btn tiny">Xác nhận</button>
                            </form>
                        @elseif(!empty($invoice['QrPayload']))
                            @if($canConfirm)
                                @if(!empty($invoice['ChoXacNhanQR']))
                                    <button class="btn tiny ghost" type="button" disabled>Đã gửi xác nhận</button>
                                @else
                                    <button class="btn tiny qr-open" type="button"
                                        data-qr="{{ $invoice['QrPayload'] }}"
                                        data-amount="{{ $D::money($invoice['SoTien'] ?? 0) }}"
                                        data-content="{{ $invoice['QrContent'] }}"
                                        data-dk="{{ $invoice['MaDangKy'] }}"
                                        data-phieu="{{ $invoice['Id'] }}">Thanh toán QR</button>
                                @endif
                            @else
                                <button class="btn tiny ghost qr-open" type="button"
                                    data-qr="{{ $invoice['QrPayload'] }}"
                                    data-amount="{{ $D::money($invoice['SoTien'] ?? 0) }}"
                                    data-content="{{ $invoice['QrContent'] }}"
                                    data-dk="{{ $invoice['MaDangKy'] }}"
                                    data-phieu="{{ $invoice['Id'] }}">Xem mã QR</button>
                            @endif
                        @else
                            <span class="muted">Thu trực tiếp</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty">{{ $isAdmin ? 'Chưa có phiếu thu tháng này. Chọn khoá ở mục “Tạo phiếu thu theo tháng” để tạo.' : 'Bạn chưa có phiếu thu học phí tháng này.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    <section class="card">
        <div class="card-head"><h2>Biên lai đã thu</h2><span class="muted">15 phiếu gần nhất</span></div>
        <table class="table">
            <thead><tr><th>Mã phiếu</th><th>Học viên</th><th>Số tiền</th><th>Hình thức</th><th>Ngày thu</th><th>Ghi chú</th><th></th></tr></thead>
            <tbody>
            @forelse($payments as $payment)
                <tr>
                    <td>#{{ $payment['Id'] }}</td>
                    <td>{{ $payment['MaHV'] ?? '' }}<small>{{ $payment['HoTen'] ?? '' }}</small></td>
                    <td>@money($payment['SoTienDong'] ?? 0)</td>
                    <td>{{ $payment['HinhThuc'] ?? '—' }}</td>
                    <td>{{ $payment['NgayDongText'] }}</td>
                    <td>{{ $payment['GhiChu'] ?? '' }}</td>
                    <td><a class="btn tiny ghost" href="/finance/receipt/{{ urlencode((string) $payment['Id']) }}" title="In biên lai">In</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty">Chưa có biên lai</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    <dialog id="qr-dialog" class="qr-dialog">
        <div class="qr-head">
            <strong>Thanh toán học phí qua QR</strong>
            <button type="button" class="btn tiny ghost" data-qr-close>Đóng</button>
        </div>
        <div class="qr-body">
            <div class="qr-figure" id="qr-figure" aria-live="polite"></div>
            <div class="qr-info">
                <p class="qr-amount" id="qr-amount"></p>
                <ul class="list">
                    <li><span>Ngân hàng</span><strong>{{ $bank['label'] }}</strong></li>
                    <li><span>Số tài khoản</span><strong>{{ $bank['account'] }}</strong></li>
                    <li><span>Chủ tài khoản</span><strong>{{ $bank['owner'] }}</strong></li>
                    <li><span>Nội dung CK</span><strong id="qr-content"></strong></li>
                </ul>
                @if($canConfirm)
                    <p class="muted" id="qr-hint">Mở ứng dụng ngân hàng, quét mã và chuyển đúng số tiền/nội dung. Sau khi chuyển khoản, bấm nút bên dưới — Admin sẽ kiểm tra trước khi ghi nhận.</p>
                    <form method="post" action="/finance/qr-confirm" id="qr-confirm-form" class="qr-confirm">
                        @csrf
                        <input type="hidden" name="MaDangKy" id="qr-dk">
                        <input type="hidden" name="MaPhieu" id="qr-phieu">
                        <button class="btn">Báo đã chuyển khoản</button>
                    </form>
                @else
                    <p class="muted">Mã QR dùng để thu tiền tại quầy. Phiếu Online chờ Admin đối soát sau khi chuyển khoản; phiếu Trực tiếp dùng nút “Xác nhận” trên bảng.</p>
                @endif
            </div>
        </div>
    </dialog>

    <script src="/js/qrcode.min.js"></script>
    <script src="/js/qr-pay.js"></script>
@endsection
