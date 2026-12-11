<?php

/*
|--------------------------------------------------------------------------
| Thư viện file (ảnh, video, tài liệu)
|--------------------------------------------------------------------------
| File lưu RIÊNG TƯ (disk "local", storage/app/private) và chỉ tải được qua route có kiểm tra quyền.
| Giới hạn dung lượng còn phụ thuộc php.ini: upload_max_filesize và post_max_size (XAMPP mặc định 40M).
*/
return [
    'disk' => env('MEDIA_DISK', 'local'),

    // Đuôi file cho phép theo loại. Không nhận SVG/HTML (có thể chứa mã chạy trong trình duyệt).
    'types' => [
        'image' => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
        'video' => ['mp4', 'mov', 'webm', 'm4v'],
        'document' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv'],
    ],

    // Dung lượng tối đa mỗi file (KB)
    'max_kb' => [
        'image' => (int) env('MEDIA_MAX_IMAGE_KB', 10240),      // 10 MB
        'video' => (int) env('MEDIA_MAX_VIDEO_KB', 40960),      // 40 MB (tăng php.ini nếu cần lớn hơn)
        'document' => (int) env('MEDIA_MAX_DOCUMENT_KB', 20480), // 20 MB
    ],

    'max_files_per_upload' => 10,
];
