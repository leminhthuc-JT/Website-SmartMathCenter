<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lỗi cơ sở dữ liệu · MathCenter</title>
    <link rel="stylesheet" href="/style.css">
</head>
<body class="auth">
<div class="auth-card">
    <h1>Không kết nối được cơ sở dữ liệu</h1>
    <p class="alert error">{{ $message ?? 'Lỗi không xác định' }}</p>
    <p class="muted">Kiểm tra các container: <code>docker compose ps</code> rồi thử tải lại trang.</p>
    <a class="btn" href="/">Thử lại</a>
</div>
</body>
</html>
