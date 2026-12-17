<?php

/*
|--------------------------------------------------------------------------
| Phòng sản xuất nội dung (Studio)
|--------------------------------------------------------------------------
| Kịch bản (AI) → Phim AI → Phê duyệt → Đăng fanpage Facebook.
*/

return [
    // Agent phụ trách từng khâu (mã trong Agent Registry)
    'script_agent_code' => 'script_writer',
    'post_agent_code' => env('STUDIO_POST_AGENT', 'content_writer'), // agent viết caption bài ảnh/chữ (fallback: script_writer)
    'video_agent_code' => 'video_producer',
    'publisher_agent_code' => 'fanpage_manager',

    // Nơi lưu file video (cảnh phim + video đã ghép): "public" = ổ cứng server; "r2" = Cloudflare R2 (hoặc "s3")
    // để server không tốn dung lượng. Xem config/filesystems.php và docs/DEPLOYMENT.md.
    'storage_disk' => env('VIDEO_STORAGE_DISK', 'public'),

    // Chỉ giữ file video (cảnh + video đã ghép) trong N ngày gần nhất (tối đa 30); file cũ hơn tự xóa mỗi đêm (lệnh video:prune).
    // Kịch bản, caption, lịch sử, số liệu vẫn giữ. 0 = không tự xóa.
    'retention_max_days' => 30,

    // Hạn mức miễn phí của kho đám mây (Cloudflare R2: 10 GB) để cảnh báo trên trang Cấu hình làm phim
    'cloud_free_gb' => (float) env('CLOUD_FREE_GB', 10),
    'retention_days' => min(30, max(0, (int) env('VIDEO_RETENTION_DAYS', 30))),

    'aspect_ratios' => ['16:9' => 'Ngang 16:9'],
    'default_duration' => 120,
    // 10 giây = 1 cảnh duy nhất: rẻ nhất để thử dịch vụ làm phim thật (Gemini 360p ≈ $0.23)
    'durations' => [10, 30, 60, 90, 120],
    'max_scenes' => 30,

    'video' => [
        // Dịch vụ tạo video: gemini (Gemini API, tính phí theo giây) | mock (giả lập, miễn phí, dùng cho demo / kiểm thử).
        'driver' => env('VIDEO_PROVIDER', 'mock'),
        'drivers' => [
            'mock' => App\Services\Studio\Video\MockVideoGenerator::class,
            'gemini' => App\Services\Studio\Video\GeminiVideoGenerator::class,
        ],

        // Gemini (gemini-omni-1.2-flash): mỗi lần tạo 1 cảnh 3–15 giây, có âm thanh. Chỉ có ở gói trả phí.
        'gemini' => [
            'api_key' => env('GEMINI_API_KEY'),
            'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com'),
            'model' => env('GEMINI_VIDEO_MODEL', 'gemini-omni-1.2-flash'),
            'resolution' => env('GEMINI_VIDEO_RESOLUTION', '720p'), // 360p | 720p | 1080p | 4k
            'timeout' => (int) env('GEMINI_VIDEO_TIMEOUT', 300),    // giây chờ cho 1 cảnh
            // Chặn chi phí: video vượt giới hạn sẽ không được gửi đi
            'max_seconds' => (int) env('GEMINI_VIDEO_MAX_SECONDS', 150),
            'max_usd_per_video' => (float) env('GEMINI_VIDEO_MAX_USD', 15),
            'retry_wait_seconds' => (int) env('GEMINI_VIDEO_RETRY_WAIT', 60), // Gemini quá tải (503/429) → chờ rồi tự gửi lại, tối đa 3 lần/cảnh (mỗi lần gửi đều trừ lượt trong ngày)
            // Giá ƯỚC TÍNH (USD/giây) — kiểm tra lại trên trang giá của Google AI Studio
            'usd_per_second' => ['360p' => 0.023, '720p' => 0.07, '1080p' => 0.104, '4k' => 0.209],
        ],
        // Đường dẫn ffmpeg để ghép các cảnh thành 1 file (không có thì vẫn xem từng cảnh được)
        'ffmpeg' => env('FFMPEG_PATH', 'ffmpeg'),
        'ffprobe' => env('FFPROBE_PATH', 'ffprobe'), // đọc độ dài clip tự upload, kiểm tra clip có tiếng
        // Giả lập thời gian render của Mock (giây) để thấy tiến trình
        'mock_render_seconds' => (int) env('VIDEO_MOCK_RENDER_SECONDS', 8),
        'poll_seconds' => (int) env('VIDEO_POLL_SECONDS', 5),
        // Video "đang làm phim" / "đang đăng" không có tiến triển quá số phút này coi như bị gián đoạn
        'stale_minutes' => (int) env('VIDEO_STALE_MINUTES', 60),
        'max_polls' => (int) env('VIDEO_MAX_POLLS', 120),
    ],

    'facebook' => [
        'graph_url' => env('FACEBOOK_GRAPH_URL', 'https://graph.facebook.com'),
        // Máy chủ nhận upload file video trực tiếp
        'graph_video_url' => env('FACEBOOK_GRAPH_VIDEO_URL', 'https://graph-video.facebook.com'),
        'upload_timeout' => (int) env('FACEBOOK_UPLOAD_TIMEOUT', 900),
        'graph_version' => env('FACEBOOK_GRAPH_VERSION', 'v23.0'),
        'timeout' => (int) env('FACEBOOK_TIMEOUT', 120),
    ],
];
