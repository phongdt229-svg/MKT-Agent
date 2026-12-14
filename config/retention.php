<?php

/*
| Chính sách lưu trữ và xóa dữ liệu (PLAN §7.1). Lệnh `php artisan data:prune` chạy mỗi ngày.
| Số ngày = 0 hoặc để trống nghĩa là GIỮ VĨNH VIỄN. Chi tiết xem docs/SECURITY_PERMISSION.md.
*/
return [
    // Thông báo đã đọc / chưa đọc
    'notifications_read_days' => (int) env('RETAIN_NOTIFICATIONS_READ_DAYS', 90),
    'notifications_unread_days' => (int) env('RETAIN_NOTIFICATIONS_UNREAD_DAYS', 365),
    // Đầu ra thô của model trong AI Run (kết quả đã dùng được lưu ở kế hoạch / kịch bản / bàn giao).
    // Chỉ xóa phần văn bản thô, GIỮ số token, chi phí, trạng thái để báo cáo.
    'ai_run_output_days' => (int) env('RETAIN_AI_RUN_OUTPUT_DAYS', 180),
    // Job hàng đợi bị lỗi
    'failed_jobs_days' => (int) env('RETAIN_FAILED_JOBS_DAYS', 30),
    // Khách tiềm năng (dữ liệu cá nhân: tên, số điện thoại). Mặc định giữ; đặt số ngày nếu chính sách công ty yêu cầu.
    'leads_days' => (int) env('RETAIN_LEADS_DAYS', 0),
    // Audit Log: mặc định giữ vĩnh viễn để truy vết
    'audit_logs_days' => (int) env('RETAIN_AUDIT_LOGS_DAYS', 0),
];
