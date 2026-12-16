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

        if ($request->task === 'task_execution') {
            preg_match('/Mã Agent: ([a-z0-9_]+)/', $request->prompt, $code);
            preg_match('/"title": ("(?:[^"\\\\]|\\\\.)*")/u', $request->prompt, $title);
            $taskTitle = isset($title[1]) ? (string) json_decode($title[1]) : 'Nhiệm vụ';

            return $this->respond($request, MockDeliverables::for($code[1] ?? '', $taskTitle, $revision));
        }

        if ($request->task === 'agent_draft') {
            preg_match('/<<<\n(.*)\n>>>/su', $request->prompt, $desc);
            $draft = \App\Services\Ai\AgentDraftBuilder::fromDescription($desc[1] ?? 'Agent marketing');
            unset($draft['matched'], $draft['output_schema']);
            $draft['system_instructions'] .= "\n(Mock Provider: bản nháp mẫu, hãy kiểm tra trước khi lưu)";

            return $this->respond($request, $draft);
        }

        if ($request->task === 'video_script') {
            return $this->respond($request, $this->script($revision));
        }

        if ($request->task === 'post_caption') {
            preg_match('/"title": ("(?:[^"\\\\]|\\\\.)*")/u', $request->prompt, $title);
            $topic = isset($title[1]) ? (string) json_decode($title[1]) : 'sản phẩm mới';

            return $this->respond($request, ['variants' => [
                ['angle' => 'Cảm xúc', 'message' => "✨ {$topic} — điều nhỏ làm ngày của bạn tốt hơn.\n\nChúng mình chuẩn bị điều này với tất cả sự chỉn chu. Bạn đã sẵn sàng thử chưa? 💛\n\n👉 Nhắn tin cho page để được tư vấn nhé!", 'hashtags' => ['#MKTAgent', '#MoiNgayMotNiemVui']],
                ['angle' => 'Lợi ích cụ thể', 'message' => "📌 3 lý do bạn sẽ thích {$topic}:\n1️⃣ Tiết kiệm thời gian\n2️⃣ Dễ dùng ngay từ lần đầu\n3️⃣ Được hỗ trợ tận tình\n\n👉 Bình luận \"QUAN TÂM\" để nhận thông tin chi tiết.", 'hashtags' => ['#MKTAgent', '#GoiY']],
                ['angle' => 'Kêu gọi hành động', 'message' => "⏰ Đừng bỏ lỡ {$topic}!\n\nSố lượng có hạn — inbox ngay hôm nay để được ưu tiên.\n(Mock Provider: nội dung mẫu, hãy kiểm tra trước khi đăng)", 'hashtags' => ['#MKTAgent', '#DatNgay']],
            ]]);
        }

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

        return $this->respond($request, $plan);
    }

    private function respond(GenerateRequest $request, array $data): GenerateResponse
    {
        $text = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return new GenerateResponse(
            text: $text,
            inputTokens: (int) ceil(mb_strlen($request->system.$request->prompt) / 4),
            outputTokens: (int) ceil(mb_strlen($text) / 4),
            model: $request->model,
            stopReason: 'end_turn',
        );
    }

    /** Kịch bản video mẫu khung ngang 16:9, 12 cảnh, tổng 120 giây. */
    private function script(bool $revision): array
    {
        $beats = [
            [8, 'Cận cảnh chủ shop mệt mỏi trước điện thoại đầy tin nhắn lúc 1 giờ sáng.', 'Close-up of a tired small shop owner staring at a phone full of notifications at 1am, dim warm light', 'Một giờ sáng… và vẫn còn 47 tin nhắn chưa trả lời.', '1:00 AM 😩'],
            [10, 'Montage: đơn hàng giấy dán đầy tường, điện thoại rung liên tục, cà phê nguội.', 'Fast montage of paper orders on a wall, vibrating phone, cold coffee cup, handheld camera', 'Đơn hàng ghi tay, khách hỏi giá liên tục, bỏ sót là mất khách.', 'Quá tải mỗi ngày'],
            [10, 'Cô ngồi thẫn thờ, con nhỏ gọi "Mẹ ơi chơi với con" ở phía sau.', 'Woman sitting exhausted at a desk, a small child in the background calling her, soft focus, emotional', 'Và điều quan trọng nhất… lại là thứ bị bỏ lại phía sau.', ''],
            [8, 'Sáng hôm sau, cô bạn gửi đường link giới thiệu ứng dụng.', 'Morning light, woman receives a message with an app link from a friend, smiling slightly', 'Cho đến khi một người bạn giới thiệu cho tôi giải pháp này.', 'Có cách tốt hơn?'],
            [10, 'Cận cảnh màn hình: mọi tin nhắn Facebook, Zalo gom về một hộp thư.', 'Close-up phone screen showing all chat messages merging into one clean inbox, smooth UI animation', 'Tất cả tin nhắn từ mọi kênh gom về một nơi duy nhất.', 'Một hộp thư cho tất cả'],
            [10, 'Tin nhắn tự động trả lời câu hỏi giá, khách nhận phản hồi ngay.', 'Phone screen with instant automated replies about product price, customer smiling at her phone', 'Câu hỏi lặp lại? Hệ thống tự trả lời ngay, kể cả lúc bạn đang ngủ.', 'Trả lời 24/7'],
            [10, 'Đơn hàng tự tạo, in phiếu giao hàng chỉ với một chạm.', 'Hand tapping a phone, order created and shipping label printing, satisfying motion', 'Chốt đơn, in phiếu giao hàng, chỉ với một chạm.', 'Chốt đơn 1 chạm'],
            [10, 'Biểu đồ doanh thu trên điện thoại tăng dần, cô gật đầu hài lòng.', 'Phone dashboard with sales charts rising, woman nodding with satisfaction, bright office', 'Biết rõ sản phẩm nào bán chạy, khách nào quay lại.', 'Báo cáo tự động'],
            [10, 'Khách hàng nhận hàng, mở hộp, nhắn cảm ơn.', 'Happy customer opening a package at the door, sending a thank-you message, warm daylight', 'Khách hài lòng hơn vì được phản hồi nhanh và chính xác.', 'Khách vui, shop vui'],
            [12, 'Cô đóng máy lúc 6 giờ chiều, đi dạo công viên cùng con lúc hoàng hôn.', 'Woman closing laptop at 6pm then walking in a park with her child at golden hour, cinematic', 'Giờ đây tôi có lại buổi tối của mình, cho những người tôi yêu thương.', 'Có lại thời gian ❤️'],
            [12, 'Cô nhìn thẳng vào camera, nói chân thành.', 'Woman looking directly at the camera, sincere smile, soft background, medium shot', 'Nếu bạn cũng đang quá tải như tôi ngày trước, hãy thử một lần xem sao.', ''],
            [10, 'Logo, giao diện ứng dụng và nút "Dùng thử miễn phí".', 'Clean end card with app logo, phone mockup and a glowing "Free trial" button, brand colors', 'Dùng thử miễn phí 14 ngày. Bấm vào link ngay hôm nay!', 'Dùng thử miễn phí 👇'],
        ];

        $scenes = array_map(fn ($b) => [
            'duration_seconds' => $b[0],
            'visual' => $b[1],
            'video_prompt' => $b[2].', landscape 16:9, wide cinematic framing, cinematic lighting',
            'voiceover' => $b[3],
            'on_screen_text' => $b[4],
        ], $beats);

        return [
            'title' => 'Có lại buổi tối của mình'.($revision ? ' (bản chỉnh sửa)' : ''),
            'logline' => 'Chủ shop online quá tải tìm lại thời gian cho gia đình nhờ công cụ quản lý bán hàng tự động.',
            'scenes' => $scenes,
            'music' => 'Mở đầu piano trầm, chuyển sang nhạc acoustic tích cực từ cảnh 4, cao trào ở cảnh 10.',
            'call_to_action' => 'Bấm vào link để dùng thử miễn phí 14 ngày.',
            'caption' => "1 giờ sáng vẫn còn 47 tin nhắn chưa trả lời… Bạn có từng như vậy? 😩\n\nĐể công nghệ lo phần việc lặp lại: gom tin nhắn, tự trả lời, chốt đơn 1 chạm. Còn bạn — dành buổi tối cho người thân ❤️\n\n👉 Dùng thử miễn phí 14 ngày — link ở bình luận đầu tiên!\n\n(Nội dung mẫu từ Mock Provider — hãy kiểm tra trước khi đăng.)",
            'hashtags' => ['#kinhdoanhonline', '#chushoponline', '#tietkiemthoigian', '#video'],
            'notes' => ['Dữ liệu mô phỏng: "47 tin nhắn", "14 ngày dùng thử" cần được xác nhận trước khi đăng.'],
        ];
    }

    public function healthCheck(AiProvider $provider): string
    {
        return 'Mock provider luôn sẵn sàng (không gọi mạng).';
    }
}
