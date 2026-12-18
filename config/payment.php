<?php

/*
| Thông tin nhận học phí qua QR (chuẩn VietQR/NAPAS 247).
| Mã QR được sinh ngay trên trình duyệt từ payload EMVCo trong App\Support\VietQr,
| không gọi dịch vụ ngoài. Đổi PAYMENT_* trong .env để dùng tài khoản thật.
*/
return [
    'bank_bin' => (string) env('PAYMENT_BANK_BIN', '970436'),
    'bank_account' => (string) env('PAYMENT_BANK_ACCOUNT', '0071000123456'),
    'bank_owner' => (string) env('PAYMENT_BANK_OWNER', 'TRUNG TAM TOAN HOC MATHCENTER'),
    'bank_label' => (string) env('PAYMENT_BANK_LABEL', 'Vietcombank'),
    'due_day' => (int) env('PAYMENT_DUE_DAY', 10),
];
