<?php

return [
    // Gửi thêm email cho thông báo nội bộ (ngoài chuông thông báo trong app). Mặc định tắt.
    'mail' => (bool) env('NOTIFY_MAIL', false),
    // Giờ gửi nhắc nhiệm vụ quá hạn mỗi ngày (giờ Việt Nam)
    'overdue_at' => env('NOTIFY_OVERDUE_AT', '08:00'),
];
