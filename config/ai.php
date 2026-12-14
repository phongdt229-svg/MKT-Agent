<?php

return [
    // Mã Agent đóng vai trò AI Manager (lập kế hoạch).
    'manager_agent_code' => env('AI_MANAGER_AGENT_CODE', 'ai_manager'),

    // Timeout (giây) khi gọi Provider và số lần retry cho lỗi tạm thời.
    'timeout' => (int) env('AI_TIMEOUT', 180),
    'max_retries' => (int) env('AI_MAX_RETRIES', 2),
    // AI Run "đang chạy" quá số phút này coi như bị gián đoạn (worker / máy chủ dừng giữa chừng) → báo lỗi để chạy lại
    'stale_run_minutes' => (int) env('AI_STALE_RUN_MINUTES', 30),

    // Giới hạn chi phí / số lần chạy.
    'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 16000),
    'max_runs_per_user_per_day' => (int) env('AI_MAX_RUNS_PER_USER_PER_DAY', 50),
    'monthly_budget_usd' => (float) env('AI_MONTHLY_BUDGET_USD', 100),
    // Tỷ giá quy đổi chi phí sang VND trên báo cáo (chỉ để tham khảo, tự cập nhật theo thực tế).
    'usd_vnd_rate' => (float) env('AI_USD_VND_RATE', 25500),

    // Bảng giá tham khảo (USD / 1M token) để ước tính chi phí.
    'pricing' => [
        // Google Gemini (giá gói trả phí, USD / 1M token; token "suy nghĩ" tính như đầu ra).
        // Nguồn: aistudio.google.com/docs/pricing — kiểm tra lại định kỳ.
        'gemini-4-carbon' => ['input' => 4.00, 'output' => 20.00],
        'gemini-4-neon' => ['input' => 3.00, 'output' => 15.00],
        'gemini-4-hydrogen' => ['input' => 1.50, 'output' => 7.50],
        'gemini-3.8-flash' => ['input' => 0.75, 'output' => 3.75, 'changes' => ['2027-01-01' => ['input' => 1.50, 'output' => 7.50]]],
        'gemini-3.6-flash' => ['input' => 0.75, 'output' => 3.75, 'changes' => ['2027-01-01' => ['input' => 1.50, 'output' => 7.50]]],
        'gemini-3.5-flash-lite' => ['input' => 0.30, 'output' => 2.50],
        'gemini-3.1-pro-preview' => ['input' => 2.00, 'output' => 12.00],
        'mock' => ['input' => 0, 'output' => 0],
    ],

    // Google Gemini: dùng chung GEMINI_API_KEY với làm phim (Provider có thể lưu key riêng để ghi đè).
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'base_url' => env('GEMINI_OPENAI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta/openai'),
    ],

    // Loại provider được hỗ trợ: chỉ Google Gemini (Mock dùng cho demo / kiểm thử, không gọi mạng).
    'provider_types' => [
        'gemini' => 'Google Gemini',
        'mock' => 'Mock (demo / kiểm thử, không gọi mạng)',
    ],
];
