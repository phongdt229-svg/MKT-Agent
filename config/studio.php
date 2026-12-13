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

    'aspect_ratios' => ['16:9' => 'Ngang 16:9'],
    'default_duration' => 120,
    // 10 giây = 1 cảnh duy nhất: rẻ nhất để thử dịch vụ làm phim thật (Gemini 360p ≈ $0.23)
    'durations' => [10, 30, 60, 90, 120],
    'max_scenes' => 30,

    'video' => [
        // Dịch vụ tạo video: mock (giả lập, miễn phí) | gemini (Gemini API, tính phí theo giây).
        // Thêm dịch vụ khác bằng class implements App\Services\Studio\Video\VideoGenerator.
        'driver' => env('VIDEO_PROVIDER', 'mock'),
        'drivers' => [
            'mock' => App\Services\Studio\Video\MockVideoGenerator::class,
            'gemini' => App\Services\Studio\Video\GeminiVideoGenerator::class,
            'zhipu' => App\Services\Studio\Video\ZhipuVideoGenerator::class,
            'magichour' => App\Services\Studio\Video\MagicHourVideoGenerator::class,
        ],
        // Magic Hour (magichour.ai): đăng ký bằng email, tặng credit miễn phí. Gói Free: ltx-2.5 | minimax-h3 | wan-2.2 ở 480p.
        // ltx-2.5 480p = 24 credit/giây (video 10 giây = 240 credit), có âm thanh.
        'magichour' => [
            'api_key' => env('MAGICHOUR_API_KEY'),
            'base_url' => env('MAGICHOUR_BASE_URL', 'https://api.magichour.ai'),
            'model' => env('MAGICHOUR_VIDEO_MODEL', 'ltx-2.5'),
            'resolution' => env('MAGICHOUR_VIDEO_RESOLUTION', '480p'),
            'audio' => (bool) env('MAGICHOUR_VIDEO_AUDIO', true),
            'timeout' => (int) env('MAGICHOUR_VIDEO_TIMEOUT', 60),
            'max_credits_per_video' => (int) env('MAGICHOUR_VIDEO_MAX_CREDITS', 600), // chặn video tốn quá nhiều credit
            'credits_per_second' => ['480p' => 24, '720p' => 48, '1080p' => 72],     // ltx-2.5 / minimax-h3 / wan-2.2
            'usd_per_credit' => (float) env('MAGICHOUR_USD_PER_CREDIT', 0),          // 0 = đang dùng credit miễn phí
        ],
        // Zhipu AI (CogVideoX-Flash): MIỄN PHÍ, mỗi cảnh ~5–6 giây, không có giọng đọc. Lấy key tại bigmodel.cn (hoặc z.ai).
        'zhipu' => [
            'api_key' => env('ZHIPU_API_KEY'),
            'base_url' => env('ZHIPU_BASE_URL', 'https://open.bigmodel.cn/api/paas/v4'),
            'model' => env('ZHIPU_VIDEO_MODEL', 'cogvideox-flash'),
            'size' => env('ZHIPU_VIDEO_SIZE'),                        // để trống = mặc định của mô hình; vd. 1920x1080
            'timeout' => (int) env('ZHIPU_VIDEO_TIMEOUT', 60),         // giây cho mỗi lần gọi API
            'max_scenes' => (int) env('ZHIPU_VIDEO_MAX_SCENES', 30),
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
