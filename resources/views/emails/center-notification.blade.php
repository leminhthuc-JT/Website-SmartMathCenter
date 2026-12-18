<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:24px;background:#f4f7fa;color:#1f2d3d;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6">
    <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e9f0;border-radius:10px;padding:24px">
        <p style="margin:0 0 6px;color:#6b7f96;font-size:12px;text-transform:uppercase;letter-spacing:.08em">MathCenter</p>
        <h1 style="margin:0 0 16px;font-size:20px;line-height:1.35">{{ $title }}</h1>
        <p style="margin:0 0 12px">Xin chào {{ $recipientName !== '' ? $recipientName : 'bạn' }},</p>
        <div style="margin:0 0 18px">{!! nl2br(e($body)) !!}</div>
        @if($link !== '')
            <p style="margin:0 0 20px">
                <a href="{{ url($link) }}" style="display:inline-block;background:#4d7fae;color:#ffffff;text-decoration:none;padding:9px 16px;border-radius:6px">Xem chi tiết</a>
            </p>
        @endif
        <p style="margin:0;color:#6b7f96;font-size:12px">Email tự động từ hệ quản lý trung tâm MathCenter. Vui lòng không trả lời email này.</p>
    </div>
</body>
</html>
