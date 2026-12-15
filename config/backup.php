<?php

return [
    // Thư mục lưu bản sao lưu (trong storage/app). Nên chép thêm ra nơi khác (ổ khác / cloud) định kỳ.
    'path' => env('BACKUP_PATH', 'backups'),
    // Giữ lại N bản mới nhất, bản cũ hơn tự xóa
    'keep' => (int) env('BACKUP_KEEP', 14),
    // Giờ sao lưu hằng ngày (giờ Việt Nam); để trống để tắt
    'daily_at' => env('BACKUP_DAILY_AT', '02:00'),
    // Đường dẫn mysqldump (Windows XAMPP: C:/xampp/mysql/bin/mysqldump.exe)
    'mysqldump' => env('BACKUP_MYSQLDUMP', 'mysqldump'),
    // Lệnh mysql để nhập gói dữ liệu (php artisan data:import-full). Windows XAMPP: C:/xampp/mysql/bin/mysql.exe
    'mysql' => env('BACKUP_MYSQL', 'mysql'),
    'timeout' => (int) env('BACKUP_TIMEOUT', 900),
];
