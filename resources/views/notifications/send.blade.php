@extends('layout')
@section('content')
    <div class="grid two">
        <section class="card">
            <div class="card-head">
                <h2>Soạn thông báo</h2>
                <span class="muted">Gửi tới hộp thư trong ứng dụng</span>
            </div>
            @if($errors->any())
                <div class="alert error">
                    @foreach($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif
            <form method="post" action="/notifications/send" class="form-grid">
                @csrf
                <label class="field span2"><span>Tiêu đề <b class="req">*</b></span>
                    <input name="title" maxlength="150" required value="{{ old('title') }}" placeholder="Ví dụ: Lịch nghỉ lễ 2/9">
                </label>
                <label class="field span2"><span>Nội dung <b class="req">*</b></span>
                    <textarea name="body" rows="5" maxlength="1000" required placeholder="Nội dung ngắn gọn, tối đa 1000 ký tự">{{ old('body') }}</textarea>
                </label>
                <label class="field span2"><span>Liên kết nội bộ</span>
                    <input name="link" maxlength="300" value="{{ old('link') }}" placeholder="/schedule hoặc /class/LOP01">
                    <small>Bắt đầu bằng “/”. Để trống nếu chỉ cần đọc trong hộp thư.</small>
                </label>
                <label class="field"><span>Loại</span>
                    <select name="type">
                        @foreach(['chung' => 'Chung', 'hocVu' => 'Học vụ', 'hocPhi' => 'Học phí', 'lichDay' => 'Lịch dạy'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('type', 'chung') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field"><span>Đối tượng nhận <b class="req">*</b></span>
                    <select name="audience" id="audience">
                        <option value="all" @selected(old('audience', $audience) === 'all')>Tất cả tài khoản hoạt động</option>
                        <option value="role" @selected(old('audience', $audience) === 'role')>Theo vai trò</option>
                        <option value="class" @selected(old('audience', $audience) === 'class')>Theo lớp (GV + học viên)</option>
                        <option value="user" @selected(old('audience', $audience) === 'user')>Một tài khoản</option>
                    </select>
                </label>
                <label class="field span2"><span>Giá trị đối tượng</span>
                    <input name="audience_value" list="aud-options" maxlength="60" value="{{ old('audience_value', $audienceValue) }}" placeholder="Admin · GiaoVien · HocVien · LOP01 · HV001...">
                    <datalist id="aud-options">
                        @foreach($roles as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                        @foreach($classes as $class)
                            <option value="{{ $class['MaLop'] }}">{{ $class['MaLop'] }} · {{ $class['TenLop'] ?? '' }}</option>
                        @endforeach
                        @foreach($accounts as $account)
                            <option value="{{ $account['MaNguoiDung'] ?? '' }}">{{ $account['MaNguoiDung'] ?? '' }} · {{ $account['TenHienThi'] ?? $account['TenDangNhap'] ?? '' }}</option>
                        @endforeach
                    </datalist>
                    <small>Bỏ trống khi chọn “Tất cả”. Với vai trò dùng Admin / GiaoVien / HocVien; với lớp dùng mã lớp; với tài khoản dùng mã người dùng hoặc tên đăng nhập.</small>
                </label>
                <div class="field span2">
                    <label class="check">
                        <input type="checkbox" name="send_email" value="1" @checked(old('send_email'))>
                        Gửi kèm email cho người nhận có địa chỉ hợp lệ
                    </label>
                    <small>{{ $emailPreview }} email hợp lệ trong phạm vi đã chọn. Tối đa 200 email/lần; email gửi đồng bộ và lỗi được ghi log.</small>
                </div>
                <div class="form-actions">
                    <button class="btn">Gửi thông báo</button>
                    <button class="btn ghost" formmethod="get" formaction="/notifications/send">Đếm người nhận</button>
                    <a class="btn ghost" href="/notifications">Hộp thư</a>
                </div>
            </form>
        </section>

        <section class="card">
            <div class="card-head"><h2>Phạm vi gửi</h2><span class="muted">{{ $preview }} người nhận · {{ $emailPreview }} email</span></div>
            <div class="stat">
                <span class="stat-label">Người nhận hiện tại</span>
                <strong class="stat-value">{{ number_format($preview) }}</strong>
                <small>Tài khoản đang hoạt động, khớp đối tượng đã chọn</small>
            </div>
            <div class="stat good" style="margin-top:14px">
                <span class="stat-label">Email hợp lệ</span>
                <strong class="stat-value">{{ number_format($emailPreview) }}</strong>
                <small>Có thể gửi kèm email; người không có email vẫn nhận in-app</small>
            </div>
            <ul class="list" style="margin-top:14px">
                <li><span>Tất cả</span><strong>Mọi tài khoản hoạt động</strong></li>
                <li><span>Theo vai trò</span><strong>Admin · GiaoVien · HocVien</strong></li>
                <li><span>Theo lớp</span><strong>Giáo viên + học viên đang học/bảo lưu</strong></li>
                <li><span>Một tài khoản</span><strong>Mã người dùng hoặc tên đăng nhập</strong></li>
            </ul>
            <p class="audience-help">Mỗi thông báo được ghi vào audit log với người gửi, đối tượng và số người nhận. Người nhận thấy thông báo ở chuông trên thanh tiêu đề và hộp thư bên trái.</p>
        </section>
    </div>
@endsection
