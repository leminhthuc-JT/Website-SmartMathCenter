<?php

/*
| Chính sách lưu trữ dữ liệu vận hành (MongoDB).
| center:prune dùng các giá trị này khi không truyền tham số dòng lệnh.
*/
return [
    'audit_days' => (int) env('RETENTION_AUDIT_DAYS', 365),
    'notification_days' => (int) env('RETENTION_NOTIFICATION_DAYS', 90),
    'login_days' => (int) env('RETENTION_LOGIN_DAYS', 365),
];
