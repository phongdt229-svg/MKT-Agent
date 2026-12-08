<?php

namespace App\Services\Ai\Adapters;

use App\Models\AiProvider;
use App\Services\Ai\GenerateRequest;
use App\Services\Ai\GenerateResponse;

/**
 * Provider giả lập: không gọi mạng, trả về kế hoạch mẫu có cấu trúc.
 * Dùng cho demo khi chưa có API key và cho kiểm thử tự động.
 */
class MockAdapter implements ProviderAdapter
{
    public function generate(AiProvider $provider, GenerateRequest $request): GenerateResponse
    {
        $revision = str_contains($request->prompt, 'YÊU CẦU CHỈNH SỬA');

        $plan = [
            'summary' => 'Kế hoạch mẫu (Mock Provider) cho mục tiêu đã nhập.'.($revision ? ' Đã cập nhật theo nhận xét.' : ''),
            'assumptions' => ['Đây là dữ liệu mô phỏng, chưa dùng AI thật.', 'Ngân sách và KPI cần được người dùng xác nhận.'],
            'target_audience' => 'Theo thông tin người dùng cung cấp.',
            'key_messages' => ['Thông điệp chính 1', 'Thông điệp chính 2'],
            'channels' => ['website', 'facebook'],
            'phases' => [
                ['name' => 'Chuẩn bị', 'duration_days' => 7, 'goals' => 'Nghiên cứu và lập brief'],
                ['name' => 'Triển khai', 'duration_days' => 21, 'goals' => 'Sản xuất nội dung và phân phối'],
            ],
            'tasks' => [
                ['title' => 'Nghiên cứu đối thủ và thị trường', 'description' => 'Tổng hợp 5 đối thủ chính.', 'agent_code' => 'research_analyst', 'priority' => 'high', 'due_in_days' => 5, 'estimated_minutes' => 240],
                ['title' => 'Lập bộ từ khóa SEO', 'description' => 'Bộ từ khóa và brief SEO cho 4 bài.', 'agent_code' => 'seo_specialist', 'priority' => 'normal', 'due_in_days' => 7, 'estimated_minutes' => 180],
                ['title' => 'Soạn 4 bài viết blog', 'description' => 'Bản nháp theo brief SEO.', 'agent_code' => 'content_writer', 'priority' => 'normal', 'due_in_days' => 14, 'estimated_minutes' => 480],
            ],
            'budget' => ['amount' => null, 'currency' => 'VND', 'notes' => 'Chưa có dữ liệu ngân sách.'],
            'kpis' => [['name' => 'Số khách hàng tiềm năng', 'target' => 'Cần xác nhận', 'measurement' => 'Form đăng ký trên website']],
            'risks' => ['Thiếu dữ liệu thương hiệu'],
            'questions' => ['Ngân sách tối đa cho chiến dịch là bao nhiêu?'],
        ];

        $text = json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return new GenerateResponse(
            text: $text,
            inputTokens: (int) ceil(mb_strlen($request->system.$request->prompt) / 4),
            outputTokens: (int) ceil(mb_strlen($text) / 4),
            model: $request->model,
            stopReason: 'end_turn',
        );
    }

    public function healthCheck(AiProvider $provider): string
    {
        return 'Mock provider luôn sẵn sàng (không gọi mạng).';
    }
}
