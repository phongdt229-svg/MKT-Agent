<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\AiProvider;
use App\Models\Campaign;
use App\Models\Organization;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $org = Organization::firstOrCreate(['name' => 'Công ty Demo']);

        $users = [];
        foreach ([
            'admin' => 'Quản trị viên',
            'manager' => 'Marketing Manager',
            'team_leader' => 'Team Leader',
            'marketer' => 'Nhân viên Marketing',
            'reviewer' => 'Người phê duyệt',
            'auditor' => 'Kiểm toán viên',
        ] as $role => $name) {
            // chỉ tạo khi chưa có: seed lại không được ghi đè mật khẩu đã đổi
            $users[$role] = User::firstOrCreate(
                ['email' => "{$role}@example.com"],
                ['name' => $name, 'password' => 'password', 'role' => $role, 'organization_id' => $org->id, 'is_active' => true],
            );
        }

        // Tài khoản quản trị và Manager riêng cho máy local: khai báo trong .env (không lưu mật khẩu trong mã nguồn).
        foreach (['ADMIN' => ['admin', 'Admin'], 'MANAGER' => ['manager', 'Manager']] as $prefix => [$role, $name]) {
            if (($email = env("DEMO_{$prefix}_EMAIL")) && ($password = env("DEMO_{$prefix}_PASSWORD"))) {
                User::updateOrCreate(
                    ['email' => $email],
                    ['name' => $name, 'password' => $password, 'role' => $role, 'organization_id' => $org->id, 'is_active' => true],
                );
            }
        }

        $mock = AiProvider::withoutGlobalScopes()->firstOrCreate(
            ['organization_id' => $org->id, 'name' => 'Mock Provider (demo)'],
            ['type' => 'mock', 'default_model' => 'mock', 'enabled' => true, 'created_by' => $users['admin']->id],
        );

        // Google Gemini: dùng GEMINI_API_KEY trong .env (chung key với làm phim); chỉ bật khi đã có key.
        AiProvider::withoutGlobalScopes()->firstOrCreate(
            ['organization_id' => $org->id, 'name' => 'Google Gemini'],
            [
                'type' => 'gemini',
                'default_model' => 'gemini-3.5-flash-lite',
                'models' => ['gemini-4-neon', 'gemini-4-carbon', 'gemini-3.8-flash'],
                'enabled' => (bool) config('ai.gemini.api_key'),
                'timeout_seconds' => 180,
                'created_by' => $users['admin']->id,
            ],
        );

        foreach ($this->agents() as $data) {
            $agent = Agent::withoutGlobalScopes()->firstOrCreate(
                ['organization_id' => $org->id, 'code' => $data['code']],
                $data + ['provider_id' => $mock->id, 'enabled' => true, 'version' => 1, 'created_by' => $users['admin']->id],
            );
            if ($agent->wasRecentlyCreated) {
                $agent->versions()->create(['version' => 1, 'snapshot' => $agent->snapshot(), 'created_by' => $users['admin']->id]);
            }
        }

        SocialAccount::withoutGlobalScopes()->firstOrCreate(
            ['organization_id' => $org->id, 'platform' => 'facebook', 'page_id' => 'demo-page'],
            ['name' => 'Fanpage Demo (giả lập)', 'mode' => 'mock', 'enabled' => true, 'created_by' => $users['admin']->id],
        );

        Campaign::withoutGlobalScopes()->firstOrCreate(
            ['organization_id' => $org->id, 'name' => 'Ra mắt sản phẩm Q1/2027'],
            [
                'objective' => 'Tăng nhận diện và thu thập khách hàng tiềm năng cho sản phẩm mới.',
                'target_audience' => 'Chủ doanh nghiệp vừa và nhỏ tại TP.HCM',
                'channels' => ['website', 'facebook', 'email'],
                'budget' => 50000000, 'currency' => 'VND',
                'start_at' => '2027-01-01', 'end_at' => '2027-03-31',
                'status' => 'planning',
                'owner_id' => $users['manager']->id, 'created_by' => $users['manager']->id,
            ],
        );
    }

    /** Agent khởi điểm theo PLAN §5.3 + AI Manager. */
    private function agents(): array
    {
        return [
            [
                'code' => 'ai_manager', 'name' => 'AI Manager', 'role' => 'Điều phối & lập kế hoạch Marketing',
                'description' => 'Tiếp nhận mục tiêu, phân tích, lập kế hoạch, chia nhiệm vụ và đề xuất Agent phù hợp.',
                'system_instructions' => 'Bạn là AI Manager của phòng Marketing: một chiến lược gia Marketing giàu kinh nghiệm, thực tế, ưu tiên các hoạt động đo lường được và phù hợp nguồn lực doanh nghiệp.',
                'capabilities' => ['planning', 'task_breakdown', 'agent_selection'],
            ],
            ['code' => 'marketing_strategist', 'name' => 'Marketing Strategist', 'role' => 'Phân tích mục tiêu và đề xuất chiến lược',
                'description' => 'Định hướng và kế hoạch Marketing.', 'capabilities' => ['strategy', 'positioning', 'planning']],
            ['code' => 'seo_specialist', 'name' => 'SEO Specialist', 'role' => 'Lập kế hoạch SEO và đề xuất nội dung',
                'description' => 'Bộ từ khóa, cấu trúc bài và brief SEO.', 'capabilities' => ['seo', 'keyword_research', 'content_brief']],
            ['code' => 'content_writer', 'name' => 'Content Writer', 'role' => 'Soạn nội dung Marketing',
                'description' => 'Bản nháp bài viết, nội dung quảng cáo.', 'capabilities' => ['copywriting', 'blog', 'ad_copy']],
            ['code' => 'social_media_specialist', 'name' => 'Social Media Specialist', 'role' => 'Lập kế hoạch nội dung mạng xã hội',
                'description' => 'Lịch đăng và nội dung từng kênh.', 'capabilities' => ['social_media', 'content_calendar']],
            ['code' => 'ads_specialist', 'name' => 'Ads Specialist', 'role' => 'Đề xuất cấu trúc chiến dịch quảng cáo',
                'description' => 'Đề xuất nhóm quảng cáo, thông điệp và ngân sách (không tự chạy quảng cáo).', 'capabilities' => ['paid_ads', 'ad_structure', 'budget_allocation']],
            ['code' => 'research_analyst', 'name' => 'Research Analyst', 'role' => 'Nghiên cứu thị trường và đối thủ',
                'description' => 'Báo cáo nghiên cứu.', 'capabilities' => ['market_research', 'competitor_analysis']],
            ['code' => 'data_analyst', 'name' => 'Data Analyst', 'role' => 'Phân tích số liệu Marketing',
                'description' => 'Báo cáo và nhận định.', 'capabilities' => ['analytics', 'reporting', 'kpi']],
            ['code' => 'brand_specialist', 'name' => 'Brand Specialist', 'role' => 'Kiểm tra tính nhất quán thương hiệu',
                'description' => 'Đánh giá và đề xuất chỉnh sửa.', 'capabilities' => ['brand_review', 'tone_of_voice']],
            ['code' => 'marketing_qa', 'name' => 'Marketing QA', 'role' => 'Kiểm tra chất lượng đầu ra',
                'description' => 'Kết quả kiểm tra và danh sách lỗi.', 'capabilities' => ['quality_check', 'proofreading']],
            // Phòng sản xuất nội dung: kịch bản → phim AI → fanpage
            ['code' => 'script_writer', 'name' => 'Biên kịch AI', 'role' => 'Viết kịch bản video và caption',
                'description' => 'Viết kịch bản video 16:9 theo cảnh (hình ảnh, lời thoại, chữ trên màn hình, prompt cho AI video) và caption fanpage.',
                'system_instructions' => 'Bạn là biên kịch video quảng cáo của phòng Marketing: viết kịch bản ngắn, hook mạnh trong 3 giây đầu, kể chuyện bằng hình ảnh, lời kêu gọi hành động rõ ràng.',
                'capabilities' => ['scriptwriting', 'storyboard', 'caption', 'hashtag']],
            ['code' => 'video_producer', 'name' => 'Đạo diễn phim AI', 'role' => 'Dựng phim AI từ kịch bản',
                'description' => 'Gửi từng cảnh tới dịch vụ tạo video AI và ghép thành phim 16:9.',
                'capabilities' => ['ai_video', 'video_editing']],
            ['code' => 'fanpage_manager', 'name' => 'Quản lý Fanpage', 'role' => 'Đăng video kèm caption lên fanpage',
                'description' => 'Đăng video đã được duyệt lên fanpage Facebook kèm caption và hashtag.',
                'capabilities' => ['facebook', 'publishing']],
        ];
    }
}
