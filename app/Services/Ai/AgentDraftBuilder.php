<?php

namespace App\Services\Ai;

use Illuminate\Support\Str;

/**
 * Soạn bản nháp cấu hình Agent từ mô tả công việc.
 * - fromDescription(): theo mẫu, không gọi AI (miễn phí, dùng khi chưa có / hết tiền AI).
 * - normalize(): làm sạch bản nháp do AI trả về (không tin tưởng đầu ra).
 * Kết quả luôn là bản nháp: người dùng xem và sửa trên form rồi mới lưu.
 */
class AgentDraftBuilder
{
    /** Chuyên môn nhận diện được: từ khóa (không dấu) → tên, mã, vai trò, năng lực, việc cần kiểm tra. */
    public const PROFILES = [
        'seo' => ['keywords' => ['seo', 'tu khoa', 'keyword', 'backlink', 'google search', 'xep hang google'],
            'name' => 'Chuyên viên SEO', 'code' => 'seo_agent', 'role' => 'Lập kế hoạch SEO và đề xuất nội dung chuẩn SEO',
            'caps' => ['seo', 'keyword_research', 'content_brief'],
            'checks' => ['Đề xuất từ khóa chính / phụ kèm ý định tìm kiếm.', 'Gợi ý tiêu đề, meta description và cấu trúc heading.']],
        'ads' => ['keywords' => ['quang cao', 'ads', 'cpc', 'roas', 'target', 'tep khach', 'ngan sach chay'],
            'name' => 'Chuyên viên Quảng cáo', 'code' => 'ads_agent', 'role' => 'Đề xuất cấu trúc chiến dịch, tệp khách và nội dung quảng cáo',
            'caps' => ['ads_planning', 'audience_targeting', 'ad_copy'],
            'checks' => ['Chỉ đề xuất ngân sách, không tự chạy hay chi tiền quảng cáo.', 'Ghi rõ tệp khách, thông điệp và chỉ số đo lường cho từng nhóm quảng cáo.']],
        'email' => ['keywords' => ['email', 'newsletter', 'edm', 'thu dien tu'],
            'name' => 'Chuyên viên Email Marketing', 'code' => 'email_agent', 'role' => 'Soạn chuỗi email và phân nhóm người nhận',
            'caps' => ['email_marketing', 'copywriting', 'segmentation'],
            'checks' => ['Mỗi email có tiêu đề, preheader, nội dung và lời kêu gọi hành động.', 'Chỉ soạn nháp, không tự gửi email.']],
        'social' => ['keywords' => ['mang xa hoi', 'fanpage', 'facebook', 'tiktok', 'instagram', 'zalo', 'social', 'lich dang'],
            'name' => 'Chuyên viên Mạng xã hội', 'code' => 'social_agent', 'role' => 'Lập kế hoạch và soạn nội dung mạng xã hội',
            'caps' => ['social_media', 'content_calendar', 'community'],
            'checks' => ['Nêu kênh, định dạng (ảnh / video / chữ) và khung giờ đăng đề xuất.', 'Chỉ soạn nháp, không tự đăng bài.']],
        'video' => ['keywords' => ['video', 'kich ban', 'reels', 'short', 'clip', 'quay'],
            'name' => 'Biên kịch Video', 'code' => 'video_script_agent', 'role' => 'Viết kịch bản và ý tưởng video marketing',
            'caps' => ['video_script', 'storytelling'],
            'checks' => ['Chia cảnh rõ ràng: hình ảnh, lời thoại / chữ trên màn hình, thời lượng.']],
        'content' => ['keywords' => ['viet bai', 'noi dung', 'content', 'blog', 'caption', 'copywriting', 'bai viet', 'landing page', 'mo ta san pham'],
            'name' => 'Chuyên viên Nội dung', 'code' => 'content_agent', 'role' => 'Soạn nội dung marketing',
            'caps' => ['copywriting', 'content_writing'],
            'checks' => ['Đúng giọng văn thương hiệu, có lời kêu gọi hành động phù hợp.']],
        'customer' => ['keywords' => ['cham soc khach hang', 'cskh', 'tu van', 'tra loi binh luan', 'inbox', 'hoi dap', 'faq', 'khieu nai'],
            'name' => 'Chuyên viên Chăm sóc khách hàng', 'code' => 'customer_care_agent', 'role' => 'Soạn kịch bản trả lời và chăm sóc khách hàng',
            'caps' => ['customer_support', 'faq', 'response_template'],
            'checks' => ['Trả lời lịch sự, đúng chính sách; câu hỏi ngoài dữ liệu thì chuyển cho nhân viên.', 'Không hứa hẹn ưu đãi, giá ngoài dữ liệu được cung cấp.']],
        'research' => ['keywords' => ['nghien cuu', 'doi thu', 'thi truong', 'khao sat', 'research', 'xu huong', 'insight'],
            'name' => 'Chuyên viên Nghiên cứu thị trường', 'code' => 'market_research_agent', 'role' => 'Nghiên cứu thị trường, đối thủ và insight khách hàng',
            'caps' => ['market_research', 'competitor_analysis', 'insight'],
            'checks' => ['Phân biệt rõ dữ kiện có nguồn và nhận định / giả định.']],
        'data' => ['keywords' => ['so lieu', 'bao cao', 'phan tich du lieu', 'kpi', 'dashboard', 'data', 'chi so', 'ty le chuyen doi'],
            'name' => 'Chuyên viên Phân tích dữ liệu', 'code' => 'data_agent', 'role' => 'Phân tích số liệu và lập báo cáo marketing',
            'caps' => ['data_analysis', 'reporting', 'kpi_tracking'],
            'checks' => ['Nêu rõ công thức tính và nguồn số liệu; không tự tạo số liệu.']],
        'brand' => ['keywords' => ['thuong hieu', 'brand', 'giong van', 'nhan dien'],
            'name' => 'Chuyên viên Thương hiệu', 'code' => 'brand_agent', 'role' => 'Kiểm tra và định hướng tính nhất quán thương hiệu',
            'caps' => ['brand_guideline', 'tone_review'],
            'checks' => ['Đối chiếu với hồ sơ thương hiệu, liệt kê điểm lệch kèm đề xuất sửa.']],
        'qa' => ['keywords' => ['kiem tra', 'chinh ta', 'soat loi', 'chat luong', 'review', 'duyet noi dung'],
            'name' => 'Chuyên viên Kiểm duyệt nội dung', 'code' => 'content_qa_agent', 'role' => 'Kiểm tra chất lượng, chính tả và tuân thủ nội dung',
            'caps' => ['quality_check', 'proofreading', 'compliance'],
            'checks' => ['Liệt kê lỗi theo mức độ (nghiêm trọng / nên sửa) kèm đề xuất cụ thể.']],
        'event' => ['keywords' => ['su kien', 'event', 'khuyen mai', 'minigame', 'pr', 'bao chi', 'ra mat'],
            'name' => 'Chuyên viên Sự kiện & Khuyến mãi', 'code' => 'event_promo_agent', 'role' => 'Lên ý tưởng sự kiện, khuyến mãi và truyền thông',
            'caps' => ['event_planning', 'promotion', 'pr'],
            'checks' => ['Nêu mốc thời gian, thể lệ, kênh truyền thông và rủi ro cần lưu ý.']],
        'translate' => ['keywords' => ['dich', 'translate', 'tieng anh', 'ban dia hoa', 'localization'],
            'name' => 'Chuyên viên Biên dịch', 'code' => 'translation_agent', 'role' => 'Dịch và bản địa hóa nội dung marketing',
            'caps' => ['translation', 'localization'],
            'checks' => ['Giữ nguyên tên thương hiệu, sản phẩm; điều chỉnh cách diễn đạt cho tự nhiên.']],
    ];

    public const OUTPUT_SCHEMA = [
        'type' => 'object',
        'required' => ['summary', 'deliverable'],
        'properties' => [
            'summary' => ['type' => 'string', 'description' => 'Tóm tắt kết quả trong 1-2 câu'],
            'deliverable' => ['type' => 'string', 'description' => 'Kết quả chính, định dạng Markdown'],
            'checklist' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Việc người duyệt cần kiểm tra'],
            'assumptions' => ['type' => 'array', 'items' => ['type' => 'string']],
            'questions' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Thông tin còn thiếu cần hỏi'],
        ],
    ];

    public const INPUT_SCHEMA = [
        'type' => 'object',
        'required' => ['title', 'description'],
        'properties' => [
            'title' => ['type' => 'string', 'description' => 'Tên nhiệm vụ'],
            'description' => ['type' => 'string', 'description' => 'Yêu cầu chi tiết, kết quả mong muốn'],
            'campaign' => ['type' => 'string', 'description' => 'Chiến dịch liên quan (nếu có)'],
            'due_at' => ['type' => 'string', 'description' => 'Hạn hoàn thành'],
        ],
    ];

    /** Bản nháp theo mẫu từ mô tả (không gọi AI). */
    public static function fromDescription(string $description, array $existingCodes = []): array
    {
        $description = trim($description);
        $matched = self::match($description);
        $main = $matched ? self::PROFILES[$matched[0]] : null;
        $caps = collect($matched)->take(3)->flatMap(fn ($k) => self::PROFILES[$k]['caps'])->unique()->values()->all();
        $name = $main['name'] ?? 'Agent '.Str::ucfirst(Str::words(self::firstSentence($description), 5, ''));
        $checks = collect($matched)->take(3)->flatMap(fn ($k) => self::PROFILES[$k]['checks'])->unique()->values()->all();

        return [
            'name' => Str::limit($name, 120, ''),
            'code' => self::uniqueCode($main['code'] ?? self::slug($name), $existingCodes),
            'role' => Str::limit($main['role'] ?? Str::ucfirst(self::firstSentence($description)), 255, ''),
            'description' => Str::limit($description, 5000, ''),
            'capabilities' => $caps ?: ['general_marketing'],
            'system_instructions' => self::instructions($name, $description, $checks),
            'input_schema' => self::INPUT_SCHEMA,
            'output_schema' => self::OUTPUT_SCHEMA,
            'matched' => $matched,
        ];
    }

    /** Làm sạch bản nháp do AI trả về; thiếu trường nào thì lấy từ bản theo mẫu. */
    public static function normalize(mixed $raw, string $description, array $existingCodes = []): array
    {
        $fallback = self::fromDescription($description, $existingCodes);
        if (! is_array($raw)) {
            return $fallback;
        }
        $str = fn ($v, $max) => is_string($v) ? Str::limit(trim(strip_tags($v)), $max, '') : '';
        $caps = collect(is_array($raw['capabilities'] ?? null) ? $raw['capabilities'] : [])
            ->filter(fn ($c) => is_string($c))->map(fn ($c) => self::slug($c))->filter()->unique()->take(12)->values()->all();
        $schema = fn ($v, $default) => is_array($v) && isset($v['type']) && json_encode($v) !== false && strlen(json_encode($v)) < 20000 ? $v : $default;
        $code = self::slug($str($raw['code'] ?? '', 60));

        return [
            'name' => $str($raw['name'] ?? '', 120) ?: $fallback['name'],
            'code' => self::uniqueCode($code !== '' ? $code : $fallback['code'], $existingCodes),
            'role' => $str($raw['role'] ?? '', 255) ?: $fallback['role'],
            'description' => $str($raw['description'] ?? '', 5000) ?: $fallback['description'],
            'capabilities' => $caps ?: $fallback['capabilities'],
            'system_instructions' => $str($raw['system_instructions'] ?? '', 20000) ?: $fallback['system_instructions'],
            'input_schema' => $schema($raw['input_schema'] ?? null, self::INPUT_SCHEMA),
            // Kết quả phải đúng cấu trúc mà hệ thống đọc được (DeliverableNormalizer)
            'output_schema' => self::OUTPUT_SCHEMA,
            'matched' => $fallback['matched'],
        ];
    }

    /** Chuyên môn khớp với mô tả, khớp nhiều nhất lên đầu. */
    public static function match(string $description): array
    {
        $text = ' '.Str::lower(Str::ascii($description)).' ';
        $scores = [];
        foreach (self::PROFILES as $key => $p) {
            $hits = 0;
            $first = PHP_INT_MAX;
            foreach ($p['keywords'] as $kw) {
                if (preg_match_all('/(?<![a-z0-9])'.preg_quote($kw, '/').'(?![a-z0-9])/', $text, $m, PREG_OFFSET_CAPTURE)) {
                    $hits += count($m[0]);
                    $first = min($first, $m[0][0][1]);
                }
            }
            if ($hits) {
                $scores[$key] = [$hits, $first];
            }
        }
        uksort($scores, fn ($a, $b) => [$scores[$b][0], $scores[$a][1]] <=> [$scores[$a][0], $scores[$b][1]]);

        return array_keys($scores);
    }

    private static function instructions(string $name, string $description, array $checks): string
    {
        $lines = [
            "Bạn là {$name} trong đội Marketing AI của doanh nghiệp.",
            '',
            'Nhiệm vụ chính:',
            $description,
            '',
            'Cách làm việc:',
            '- Đọc kỹ yêu cầu nhiệm vụ, hồ sơ thương hiệu, sản phẩm và kho kiến thức được cung cấp. Không bịa giá, khuyến mãi, số liệu ngoài dữ liệu đó.',
            '- Viết tiếng Việt tự nhiên, đúng giọng văn thương hiệu, tránh các từ bị cấm.',
            '- Thiếu thông tin quan trọng thì nêu giả định trong "assumptions" và câu hỏi trong "questions".',
        ];
        foreach ($checks as $c) {
            $lines[] = '- '.$c;
        }
        array_push($lines,
            '- Kết quả là bản nháp để con người duyệt: không tự đăng bài, gửi tin nhắn / email hay chi tiền.',
            '- Không đưa API key, mật khẩu hay thông tin cá nhân của khách hàng vào kết quả.',
            '- Trả về đúng JSON theo output schema: summary, deliverable (Markdown), checklist, assumptions, questions.',
        );

        return implode("\n", $lines);
    }

    private static function firstSentence(string $text): string
    {
        $first = preg_split('/[\r\n.!?;:]+/u', trim($text), 2)[0] ?? '';

        return Str::limit(trim($first), 120, '');
    }

    public static function slug(string $text): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '_', Str::lower(Str::ascii($text))), '_');
        $slug = preg_replace('/^[0-9_]+/', '', $slug);

        return Str::limit((string) $slug, 50, '');
    }

    private static function uniqueCode(string $code, array $existing): string
    {
        $code = self::slug($code) ?: 'custom_agent';
        $candidate = $code;
        for ($i = 2; in_array($candidate, $existing, true); $i++) {
            $candidate = $code.'_'.$i;
        }

        return $candidate;
    }
}
