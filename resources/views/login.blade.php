<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đăng nhập · MathCenter</title>
    <link rel="stylesheet" href="/style.css">
</head>
<body class="auth">
<div class="auth-shell">
    <aside class="auth-brand">
        <div class="auth-mark">∑</div>
        <div class="auth-brand-text">
            <strong>MathCenter</strong>
            <span>Hệ quản lý trung tâm Toán</span>
        </div>
        <ul class="auth-points">
            <li><strong>Đào tạo</strong>Hồ sơ học viên, lớp học, ghi danh</li>
            <li><strong>Học vụ</strong>Điểm danh, sổ điểm, xếp loại</li>
            <li><strong>Tài chính</strong>Học phí, công nợ, sổ quỹ</li>
        </ul>
        <small class="auth-credit">Trung tâm Toán học · Nhóm 12</small>
    </aside>
    <main class="auth-panel">
        <div class="auth-form">
            <h1>Đăng nhập</h1>
            <p class="muted">Dùng tài khoản được cấp để vào hệ thống.</p>
            @if(session('message'))<div class="alert ok">{{ session('message') }}</div>@endif
            @if($errors->any())
                <div class="alert error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            <form method="post" action="/login" class="stack">
                @csrf
                <div class="field">
                    <label for="username">Tên đăng nhập</label>
                    <input id="username" name="username" value="{{ old('username') }}" autocomplete="username" required autofocus>
                </div>
                <div class="field">
                    <label for="password">Mật khẩu</label>
                    <input id="password" type="password" name="password" autocomplete="current-password" required>
                </div>
                <button class="btn">Đăng nhập</button>
            </form>
            <div class="stack" style="margin-top:1rem;text-align:center">
                @if(config('google.client_id') && config('google.secret'))
                    <a class="btn" href="/login/google">Đăng nhập bằng Google</a>
                    <small>Chỉ dành cho quản trị viên.</small>
                @else
                    <button class="btn" type="button" disabled>Đăng nhập bằng Google</button>
                    <small>Google dành cho quản trị viên và chưa được cấu hình.</small>
                @endif
            </div>
            <details class="hint">
                <summary>Tài khoản demo</summary>
                <table class="demo">
                    <tr><td><code>admin</code></td><td><code>123</code></td><td>Quản trị viên</td></tr>
                    <tr><td><code>GV01</code></td><td><code>123</code></td><td>Giáo viên</td></tr>
                    <tr><td><code>HV01</code></td><td><code>123</code></td><td>Học viên</td></tr>
                </table>
                <small>Mật khẩu do <code>php artisan center:demo</code> tạo là <code>123</code>.</small>
            </details>
            <p class="auth-foot">Trung tâm Toán học · Nhóm 12</p>
        </div>
    </main>
</div>
</body>
</html>
