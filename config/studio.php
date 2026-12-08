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
    'video_agent_code' => 'video_producer',
    'publisher_agent_code' => 'fanpage_manager',

    'aspect_ratios' => ['16:9' => 'Ngang 16:9'],
    'default_duration' => 120,
    'durations' => [30, 60, 90, 120],
    'max_scenes' => 30,

    'video' => [
        // Dịch vụ tạo video. Hiện có: mock (giả lập). Thêm Veo/Runway/Kling bằng cách
        // viết class implements App\Services\Studio\Video\VideoGenerator và khai báo ở đây.
        'driver' => env('VIDEO_PROVIDER', 'mock'),
        'drivers' => [
            'mock' => App\Services\Studio\Video\MockVideoGenerator::class,
        ],
        // Giả lập thời gian render của Mock (giây) để thấy tiến trình
        'mock_render_seconds' => (int) env('VIDEO_MOCK_RENDER_SECONDS', 8),
        'poll_seconds' => (int) env('VIDEO_POLL_SECONDS', 5),
        'max_polls' => (int) env('VIDEO_MAX_POLLS', 120),
    ],

    'facebook' => [
        'graph_url' => env('FACEBOOK_GRAPH_URL', 'https://graph.facebook.com'),
        'graph_version' => env('FACEBOOK_GRAPH_VERSION', 'v23.0'),
        'timeout' => (int) env('FACEBOOK_TIMEOUT', 120),
    ],
];
