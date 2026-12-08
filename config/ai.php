<?php

return [
    // Mã Agent đóng vai trò AI Manager (lập kế hoạch).
    'manager_agent_code' => env('AI_MANAGER_AGENT_CODE', 'ai_manager'),

    // Timeout (giây) khi gọi Provider và số lần retry cho lỗi tạm thời.
    'timeout' => (int) env('AI_TIMEOUT', 180),
    'max_retries' => (int) env('AI_MAX_RETRIES', 2),

    // Giới hạn chi phí / số lần chạy.
    'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 16000),
    'max_runs_per_user_per_day' => (int) env('AI_MAX_RUNS_PER_USER_PER_DAY', 50),
    'monthly_budget_usd' => (float) env('AI_MONTHLY_BUDGET_USD', 100),
    // Tỷ giá quy đổi chi phí sang VND trên báo cáo (chỉ để tham khảo, tự cập nhật theo thực tế).
    'usd_vnd_rate' => (float) env('AI_USD_VND_RATE', 25500),

    // Bảng giá tham khảo (USD / 1M token) để ước tính chi phí.
    'pricing' => [
        'claude-opus-5-5' => ['input' => 4.00, 'output' => 20.00],
        'claude-sonnet-5-5' => ['input' => 2.00, 'output' => 10.00],
        'claude-haiku-5-5' => ['input' => 0.10, 'output' => 0.50],
        'mock' => ['input' => 0, 'output' => 0],
    ],

    // Loại provider được hỗ trợ (adapter).
    'provider_types' => [
        'anthropic' => 'Anthropic (Claude)',
        'openai_compatible' => 'OpenAI-compatible API',
        'mock' => 'Mock (demo / kiểm thử, không gọi mạng)',
    ],
];
