<?php
/* In payload VietQR mẫu để smoke test kiểm tra CRC/tham số. */
require __DIR__ . '/../vendor/autoload.php';

echo App\Support\VietQr::payload('970436', '0071000123456', 500000, 'HP DK98T HV08');
