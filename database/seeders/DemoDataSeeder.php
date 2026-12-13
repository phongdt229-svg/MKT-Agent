<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\Approval;
use App\Models\Campaign;
use App\Models\Organization;
use App\Models\SocialAccount;
use App\Models\Task;
use App\Models\User;
use App\Models\VideoProject;
use App\Services\Ai\AiManagerService;
use App\Services\Studio\ScriptNormalizer;
use App\Services\Studio\StudioService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Seeder;

/**
 * Dữ liệu mẫu để thử nghiệm: chiến dịch, nhiệm vụ cho Agent/nhân sự, video ở mọi trạng thái.
 * Chạy lại an toàn (bỏ qua bản ghi đã có theo tiêu đề).
 *   php artisan db:seed --class=DemoDataSeeder
 */
class DemoDataSeeder extends Seeder
{
    private Organization $org;

    /** @var array<string, User> */
    private array $users;

    /** @var \Illuminate\Support\Collection<string, Agent> */
    private $agents;

    public function run(): void
    {
        $this->call(DatabaseSeeder::class);

        $this->org = Organization::where('name', 'Công ty Demo')->firstOrFail();
        foreach (['admin', 'manager', 'team_leader', 'marketer', 'reviewer'] as $role) {
            $this->users[$role] = User::where('email', "{$role}@example.com")->firstOrFail();
        }
        $this->agents = Agent::withoutGlobalScopes()->where('organization_id', $this->org->id)->get()->keyBy('code');

        $campaigns = $this->campaigns();
        $fanpages = $this->fanpages();
        $this->tasks($campaigns);
        $this->videos($campaigns, $fanpages);
        $this->call(FeatureDemoSeeder::class);
        $this->liveDemo($campaigns, $fanpages);
        $this->call(MarketingDemoSeeder::class);

        $this->command?->info('Đã tạo dữ liệu mẫu: '.count($campaigns).' chiến dịch, nhiệm vụ cho Agent và '.VideoProject::withoutGlobalScopes()->count().' video.');
    }

    /** @return array<string, Campaign> */
    private function campaigns(): array
    {
        $data = [
            'tet' => ['Tết 2027 – Quà Tết doanh nghiệp', 'Tăng doanh số bộ quà Tết B2B 30% so với năm trước.', 'Phòng nhân sự, chủ doanh nghiệp SME', 'active', '2026-12-01', '2027-02-10', 120000000],
            'app' => ['Ra mắt ứng dụng bán hàng ShopNhanh', 'Đạt 5.000 lượt dùng thử trong 2 tháng đầu.', 'Chủ shop online 25–40 tuổi', 'active', '2026-12-15', '2027-02-15', 80000000],
            'cafe' => ['Khai trương chuỗi cà phê Góc Phố – Quận 3', 'Thu hút 3.000 khách trong tháng khai trương.', 'Nhân viên văn phòng, sinh viên khu Quận 3', 'planning', '2027-01-05', '2027-02-05', 40000000],
        ];

        $out = [];
        foreach ($data as $key => [$name, $objective, $audience, $status, $start, $end, $budget]) {
            $out[$key] = Campaign::withoutGlobalScopes()->firstOrCreate(
                ['organization_id' => $this->org->id, 'name' => $name],
                [
                    'objective' => $objective, 'target_audience' => $audience, 'channels' => ['facebook', 'website'],
                    'budget' => $budget, 'currency' => 'VND', 'start_at' => $start, 'end_at' => $end, 'status' => $status,
                    'owner_id' => $this->users['manager']->id, 'created_by' => $this->users['manager']->id,
                ],
            );
        }

        return $out;
    }

    /** @return array<string, SocialAccount> */
    private function fanpages(): array
    {
        $make = fn (string $pageId, string $name) => SocialAccount::withoutGlobalScopes()->firstOrCreate(
            ['organization_id' => $this->org->id, 'platform' => 'facebook', 'page_id' => $pageId],
            ['name' => $name, 'mode' => 'mock', 'enabled' => true, 'created_by' => $this->users['admin']->id],
        );

        return [
            'demo' => $make('demo-page', 'Fanpage Demo (giả lập)'),
            'shop' => $make('shopnhanh-page', 'ShopNhanh Official (giả lập)'),
            'cafe' => $make('gocpho-page', 'Cà phê Góc Phố (giả lập)'),
        ];
    }

    /** Nhiệm vụ ở nhiều trạng thái để Kanban và Văn phòng 3D có hoạt động. */
    private function tasks(array $c): void
    {
        $rows = [
            // [campaign, tiêu đề, assignee (agent code | user role), trạng thái, ưu tiên, hạn (ngày, âm = quá hạn)]
            ['tet', 'Nghiên cứu 5 đối thủ bán quà Tết doanh nghiệp', 'research_analyst', 'in_progress', 'high', 2],
            ['tet', 'Bộ từ khóa SEO "quà Tết doanh nghiệp"', 'seo_specialist', 'review', 'normal', 1],
            ['tet', 'Viết 3 bài blog gợi ý quà Tết cho nhân viên', 'content_writer', 'in_progress', 'normal', 5],
            ['tet', 'Lịch đăng fanpage tháng 12–1', 'social_media_specialist', 'todo', 'normal', 4],
            ['tet', 'Đề xuất cấu trúc quảng cáo Facebook mùa Tết', 'ads_specialist', 'blocked', 'high', 3, 'Chờ chốt ngân sách quảng cáo từ ban giám đốc'],
            ['app', 'Báo cáo tỉ lệ chuyển đổi trang đích tuần 1', 'data_analyst', 'in_progress', 'normal', 1],
            ['app', 'Rà soát giọng văn thương hiệu ShopNhanh', 'brand_specialist', 'review', 'low', 6],
            ['app', 'Kiểm tra lỗi chính tả landing page', 'marketing_qa', 'todo', 'normal', -1],
            ['app', 'Chiến lược định vị ShopNhanh so với đối thủ', 'marketing_strategist', 'done', 'high', -3],
            ['cafe', 'Chụp ảnh không gian quán', 'marketer', 'in_progress', 'normal', 2],
            ['cafe', 'Duyệt menu và bảng giá khai trương', 'team_leader', 'todo', 'high', 3],
            ['cafe', 'Liên hệ 10 KOL ẩm thực Quận 3', 'marketer', 'blocked', 'normal', -2, 'Chưa có ngân sách KOL'],
        ];

        foreach ($rows as $row) {
            [$camp, $title, $who, $status, $priority, $days] = $row;
            $isAgent = $this->agents->has($who);
            Task::withoutGlobalScopes()->firstOrCreate(
                ['organization_id' => $this->org->id, 'title' => $title],
                [
                    'campaign_id' => $c[$camp]->id,
                    'description' => 'Dữ liệu mẫu để thử nghiệm.',
                    'assignee_type' => $isAgent ? 'agent' : 'user',
                    'assignee_id' => $isAgent ? $this->agents[$who]->id : $this->users[$who]->id,
                    'status' => $status, 'priority' => $priority,
                    'due_at' => now()->addDays($days)->endOfDay(),
                    'estimated_minutes' => 120,
                    'blocked_reason' => $row[6] ?? null,
                    'source' => 'manual',
                    'created_by' => $this->users['team_leader']->id,
                ],
            );
        }
    }

    private function videos(array $c, array $f): void
    {
        $marketer = $this->users['marketer'];
        $manager = $this->users['manager'];
        $reviewer = $this->users['reviewer'];

        // 1. Đã đăng
        $this->video('Bộ quà Tết "An Khang" cho doanh nghiệp', $c['tet'], $f['demo'], 'published', $this->scriptTet(), [
            'approve' => [$manager, 'Nội dung tốt, đăng ngay.'],
        ], days: 5);
        $this->video('ShopNhanh – Chốt đơn 1 chạm', $c['app'], $f['shop'], 'published', $this->scriptApp(), [
            'changes_requested' => [$reviewer, 'Caption dài quá, rút gọn phần đầu.'],
            'resubmit' => true,
            'approve' => [$manager, null],
        ], days: 3);

        // 2. Chờ duyệt (đăng nhập manager@example.com để duyệt)
        $this->video('Góc Phố khai trương – Mua 1 tặng 1', $c['cafe'], $f['cafe'], 'pending_approval', $this->scriptCafe(), [], days: 0);
        $this->video('5 lý do chọn quà Tết doanh nghiệp sớm', $c['tet'], $f['demo'], 'pending_approval', $this->scriptTet(true), [], days: 0);

        // 3. Cần chỉnh sửa
        $this->video('ShopNhanh – Câu chuyện chủ shop mẹ bỉm', $c['app'], $f['shop'], 'changes_requested', $this->scriptApp(true), [
            'changes_requested' => [$reviewer, 'Cảnh 3 chưa rõ thông điệp, thêm cảnh khách hàng phản hồi. Không dùng số liệu "tăng 200%" khi chưa có nguồn.'],
        ], days: 1);

        // 4. Kịch bản sẵn sàng, chưa làm phim (bấm "Làm phim" để thử)
        $this->video('Góc Phố – Một ngày của barista', $c['cafe'], $f['cafe'], 'script_ready', $this->scriptCafe(true), [], days: 0, rendered: false);

        // 5. Đăng thất bại (bấm "Thử đăng lại")
        $this->video('Ưu đãi Black Friday ShopNhanh', $c['app'], $f['shop'], 'publish_failed', $this->scriptApp(), [
            'approve' => [$manager, null],
        ], days: 2, error: 'Đăng fanpage thất bại: Không kết nối được tới Facebook. Vui lòng thử lại sau.');

        // 6. Bị từ chối
        $this->video('Quà Tết – Giảm giá sốc 90%', $c['tet'], $f['demo'], 'rejected', $this->scriptTet(), [
            'reject' => [$manager, 'Không có chương trình giảm 90%, thông tin sai sự thật.'],
        ], days: 4);
    }

    private function video(string $title, Campaign $campaign, SocialAccount $page, string $status, array $script, array $history, int $days, bool $rendered = true, ?string $error = null): void
    {
        if (VideoProject::withoutGlobalScopes()->where('organization_id', $this->org->id)->where('title', $title)->exists()) {
            return;
        }
        $script = ScriptNormalizer::normalize($script);
        $at = now()->subDays($days)->subHours(rand(1, 6));
        $hasVideo = $rendered && $status !== 'changes_requested';

        $video = VideoProject::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'campaign_id' => $campaign->id, 'social_account_id' => $page->id,
            'title' => $title, 'brief' => 'Dữ liệu mẫu: '.$campaign->objective, 'tone' => 'gần gũi, tích cực',
            'duration_seconds' => 120, 'aspect_ratio' => '16:9', 'auto_render' => true, 'status' => $status,
            'script' => collect($script)->except(['caption', 'hashtags'])->all(),
            'caption' => $script['caption'], 'hashtags' => $script['hashtags'],
            'script_version' => isset($history['resubmit']) ? 2 : 1, 'script_source' => 'ai',
            'video_provider' => $rendered ? 'mock' : null, 'video_is_mock' => $hasVideo,
            'rendered_at' => $hasVideo ? $at->copy()->addMinutes(3) : null,
            'post_id' => $status === 'published' ? 'mock_demo'.random_int(100000, 999999) : null,
            'published_at' => $status === 'published' ? $at->copy()->addHours(2) : null,
            'last_error' => $error,
            'requested_by' => $this->users['marketer']->id,
        ]);
        $video->timestamps = false;
        $video->forceFill(['created_at' => $at, 'updated_at' => $at->copy()->addHours(2)->min(now())])->save();

        if (! $rendered) {
            return;
        }

        $approvalStatus = match ($status) {
            'published', 'publish_failed' => 'approved',
            'rejected' => 'rejected',
            'changes_requested' => 'changes_requested',
            default => 'pending',
        };
        $final = $history['approve'] ?? $history['reject'] ?? null;
        $approval = Approval::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'subject_type' => 'video_project', 'subject_id' => $video->id,
            'subject_version' => $video->script_version, 'status' => $approvalStatus,
            'requested_by' => $video->requested_by,
            'decided_by' => in_array($approvalStatus, ['approved', 'rejected'], true) ? $final[0]->id : null,
            'decided_at' => in_array($approvalStatus, ['approved', 'rejected'], true) ? $at->copy()->addHours(1) : null,
        ]);

        $event = fn (?User $actor, string $action, int $version, ?string $comment, int $minutes) => $approval->events()->create([
            'actor_id' => $actor?->id, 'action' => $action, 'subject_version' => $version, 'comment' => $comment,
        ])->forceFill(['created_at' => $at->copy()->addMinutes($minutes)])->save();

        $event($this->users['marketer'], 'submitted', 1, null, 4);
        if (isset($history['changes_requested'])) {
            $event($history['changes_requested'][0], 'changes_requested', 1, $history['changes_requested'][1], 20);
        }
        if (isset($history['resubmit'])) {
            $event(null, 'resubmitted', 2, null, 40);
        }
        if (isset($history['approve'])) {
            $event($history['approve'][0], 'approved', $video->script_version, $history['approve'][1], 60);
        }
        if (isset($history['reject'])) {
            $event($history['reject'][0], 'rejected', 1, $history['reject'][1], 60);
        }
    }

    /**
     * Chạy thật qua hàng đợi (cần queue worker): 1 video mới + 1 kế hoạch AI,
     * để thấy Agent làm việc trong Văn phòng 3D và trang tự cập nhật.
     */
    private function liveDemo(array $c, array $f): void
    {
        Auth::setUser($this->users['marketer']);
        try {
            if (! VideoProject::where('title', 'Video demo – AI đang sản xuất')->exists()) {
                app(StudioService::class)->create($this->users['marketer'], [
                    'title' => 'Video demo – AI đang sản xuất',
                    'brief' => 'Video 2 phút giới thiệu ứng dụng ShopNhanh cho chủ shop online: gom tin nhắn, tự trả lời, chốt đơn 1 chạm.',
                    'tone' => 'gần gũi, truyền cảm hứng', 'duration_seconds' => 120,
                    'campaign_id' => $c['app']->id, 'social_account_id' => $f['shop']->id, 'auto_render' => true,
                ]);
            }
            if (! \App\Models\AiPlan::where('title', 'like', 'Kế hoạch Marketing Tết 2027%')->exists()) {
                app(AiManagerService::class)->requestPlan($this->users['marketer'], [
                    'campaign_id' => $c['tet']->id,
                    'objective' => 'Kế hoạch Marketing Tết 2027 cho bộ quà Tết doanh nghiệp: tăng 30% doanh số B2B',
                    'channels' => ['facebook', 'website', 'email'],
                ]);
            }
        } finally {
            Auth::forgetUser();
        }
    }

    // ───────────── Kịch bản mẫu (ngang 16:9, 120 giây) ─────────────

    private function build(string $title, string $logline, array $beats, string $caption, array $tags, string $cta, string $music, array $notes = []): array
    {
        return [
            'title' => $title, 'logline' => $logline, 'music' => $music, 'call_to_action' => $cta,
            'caption' => $caption, 'hashtags' => $tags, 'notes' => $notes,
            'scenes' => array_map(fn ($b) => [
                'duration_seconds' => $b[0], 'visual' => $b[1],
                'video_prompt' => $b[2].', landscape 16:9, cinematic lighting',
                'voiceover' => $b[3], 'on_screen_text' => $b[4] ?? '',
            ], $beats),
        ];
    }

    private function scriptTet(bool $alt = false): array
    {
        return $this->build(
            $alt ? '5 lý do chọn quà Tết sớm' : 'Quà Tết gửi trọn tri ân',
            'Doanh nghiệp gửi lời cảm ơn tới nhân viên và đối tác bằng bộ quà Tết chỉn chu.',
            [
                [10, 'Văn phòng cuối năm, mọi người bận rộn chạy deadline.', 'Busy modern office at year end, people working late, warm lights', 'Cuối năm rồi, bạn đã kịp nói lời cảm ơn?', 'Một năm vất vả'],
                [12, 'Giám đốc nhìn đội ngũ qua cửa kính, mỉm cười.', 'Director looking at team through glass wall, smiling, soft focus', 'Đằng sau mỗi thành công là những con người tận tâm.', ''],
                [14, 'Cận cảnh hộp quà đỏ vàng được mở ra: trà, bánh, mứt.', 'Close-up of red and gold Tet gift box opening, tea, cookies, candied fruits, slow motion', 'Bộ quà An Khang: trà thượng hạng, bánh thủ công, mứt truyền thống.', 'Bộ quà An Khang'],
                [14, 'Thiệp in logo doanh nghiệp và lời chúc riêng.', 'Elegant greeting card with company logo and personal message, macro shot', 'In logo và lời chúc riêng cho từng người nhận.', 'Cá nhân hóa'],
                [14, 'Nhân viên nhận quà, ôm nhau vui vẻ.', 'Employees receiving gift boxes, hugging and laughing, festive decorations', 'Món quà nhỏ, ý nghĩa lớn.', ''],
                [14, 'Xe giao hàng đến tận văn phòng đối tác.', 'Delivery van arriving at a partner office building, staff carrying gift boxes', 'Giao tận nơi trên toàn quốc, đúng hẹn.', 'Giao toàn quốc'],
                [14, 'Đối tác mở quà, gọi điện cảm ơn.', 'Business partner opening gift and making a thankful phone call, smiling', 'Gắn kết đối tác, khởi đầu năm mới thuận lợi.', ''],
                [14, 'Bàn tiệc tất niên, mọi người nâng ly.', 'Year-end party, team raising glasses, red lanterns, bokeh', 'Cùng nhau đón một năm mới an khang thịnh vượng.', 'An khang thịnh vượng'],
                [14, 'Logo, số hotline và nút "Nhận báo giá".', 'Clean end card with logo, hotline and a "Get quote" button, red and gold', 'Đặt sớm để nhận ưu đãi. Liên hệ ngay để nhận báo giá!', 'Nhận báo giá 👉'],
            ],
            "🧧 Cuối năm rồi, bạn đã kịp nói lời cảm ơn với đội ngũ của mình?\n\nBộ quà Tết An Khang – trà thượng hạng, bánh thủ công, mứt truyền thống, in logo & lời chúc riêng cho từng người nhận.\n\n🚚 Giao tận nơi toàn quốc\n📩 Nhắn tin để nhận báo giá cho doanh nghiệp!",
            ['#quatet', '#quatetdoanhnghiep', '#tet2027'],
            'Nhắn tin fanpage để nhận báo giá.',
            'Nhạc dân tộc hiện đại, sáo trúc mở đầu, rộn ràng dần.',
            ['Kiểm tra lại thành phần bộ quà và thời gian giao hàng trước khi đăng.'],
        );
    }

    private function scriptApp(bool $alt = false): array
    {
        return $this->build(
            $alt ? 'Mẹ bỉm bán hàng online' : 'Chốt đơn 1 chạm',
            'Chủ shop online tiết kiệm thời gian nhờ ShopNhanh gom tin nhắn và tự chốt đơn.',
            [
                [12, 'Chủ shop ngồi giữa đống hàng, điện thoại báo tin nhắn liên tục.', 'Online shop owner surrounded by parcels, phone buzzing with messages', 'Ngày nào cũng hàng trăm tin nhắn hỏi giá?', 'Quá tải tin nhắn?'],
                [14, 'Cô bỏ sót một khách, khách nhắn "thôi không mua nữa".', 'Disappointed woman reading a cancelled order message on her phone', 'Trả lời chậm một chút là mất khách.', ''],
                [14, 'Màn hình ShopNhanh: tin nhắn từ nhiều kênh gom về một chỗ.', 'Laptop screen showing unified inbox app UI, smooth animation', 'ShopNhanh gom mọi tin nhắn về một nơi.', 'Một hộp thư duy nhất'],
                [14, 'Trả lời tự động câu hỏi giá, gửi ảnh sản phẩm.', 'Automated chat reply with product photos appearing instantly', 'Tự động trả lời câu hỏi thường gặp, cả lúc nửa đêm.', 'Trả lời 24/7'],
                [14, 'Bấm một nút, đơn hàng và phiếu giao được tạo.', 'Finger tapping a button, order and shipping label generated, satisfying motion', 'Chốt đơn và in phiếu giao chỉ với một chạm.', 'Chốt đơn 1 chạm'],
                [14, 'Biểu đồ doanh thu tuần, cô mỉm cười.', 'Sales dashboard chart rising, woman smiling at laptop', 'Theo dõi doanh thu, khách quen, hàng bán chạy.', ''],
                [14, 'Buổi tối cô chơi cùng con thay vì ôm điện thoại.', 'Mother playing with her child in living room in the evening, warm tones', 'Có thêm thời gian cho gia đình.', 'Có lại buổi tối'],
                [12, 'Logo ShopNhanh và nút "Dùng thử miễn phí".', 'End card with ShopNhanh logo and free trial button', 'Dùng thử miễn phí ngay hôm nay!', 'Dùng thử miễn phí 👉'],
                [12, 'Đoạn kết: cô gửi lời khuyên tới các chủ shop khác.', 'Woman speaking to camera in a bright room, sincere', 'Bán hàng online không cần phải vất vả như thế.', ''],
            ],
            "Bạn có đang trả lời tin nhắn khách tới tận nửa đêm? 😩\n\nShopNhanh gom tin nhắn mọi kênh về một nơi, tự trả lời câu hỏi thường gặp và chốt đơn chỉ với 1 chạm ✅\n\n👉 Dùng thử miễn phí – link ở bình luận!",
            ['#shopnhanh', '#banhangonline', '#chotdon'],
            'Bấm link để dùng thử miễn phí.',
            'Lo-fi nhẹ nhàng đầu video, chuyển sang pop tích cực.',
            $alt ? ['Cần xác nhận thời hạn dùng thử miễn phí.'] : [],
        );
    }

    private function scriptCafe(bool $alt = false): array
    {
        return $this->build(
            $alt ? 'Một ngày của barista' : 'Góc Phố khai trương',
            'Quán cà phê mới ở Quận 3 – không gian yên tĩnh giữa phố đông.',
            [
                [12, 'Bình minh trên con phố Quận 3, xe cộ bắt đầu đông.', 'Sunrise over a busy Saigon street in District 3, scooters, golden light', 'Sài Gòn thức dậy, vội vã như mọi ngày.', ''],
                [14, 'Cửa quán Góc Phố mở, ánh nắng chiếu vào quầy gỗ.', 'Cafe door opening, sunlight hitting a wooden counter, cozy interior', 'Nhưng ở Góc Phố, mọi thứ chậm lại một chút.', 'Góc Phố – Quận 3'],
                [14, 'Barista xay cà phê, hơi nước bốc lên.', 'Barista grinding coffee beans, steam rising, macro slow motion', 'Cà phê rang mộc, pha thủ công từng ly.', 'Rang mộc mỗi ngày'],
                [14, 'Rót sữa tạo hình latte art.', 'Pouring milk creating latte art, top-down shot', 'Mỗi ly là một tác phẩm nhỏ.', ''],
                [14, 'Khách ngồi đọc sách bên cửa sổ, cây xanh.', 'Customer reading a book by a window with plants, soft natural light', 'Không gian yên tĩnh để làm việc và thư giãn.', 'Wifi mạnh · Ổ cắm mọi bàn'],
                [14, 'Nhóm bạn cười đùa ở tầng thượng lúc hoàng hôn.', 'Group of friends laughing on a rooftop cafe at sunset', 'Và một góc chill cho những buổi chiều cùng bạn bè.', ''],
                [14, 'Bảng ưu đãi khai trương: mua 1 tặng 1.', 'Chalkboard sign with grand opening buy one get one offer', 'Khai trương: mua 1 tặng 1 suốt tuần đầu.', 'Mua 1 tặng 1 🎉'],
                [12, 'Bản đồ và địa chỉ quán.', 'Stylized map animation pinpointing the cafe location', 'Ghé Góc Phố, chỉ cách bạn vài bước chân.', ''],
                [12, 'Logo quán và lời mời.', 'End card with cafe logo, warm brown tones', 'Hẹn gặp bạn tại Góc Phố!', 'Hẹn gặp bạn ☕'],
            ],
            "☕ Góc Phố chính thức khai trương tại Quận 3!\n\nCà phê rang mộc, pha thủ công – không gian yên tĩnh để làm việc, góc tầng thượng chill cùng bạn bè.\n\n🎉 MUA 1 TẶNG 1 suốt tuần đầu khai trương\n📍 Địa chỉ: (cập nhật trước khi đăng)",
            ['#gocphocafe', '#caphequan3', '#khaitruong'],
            'Ghé quán trong tuần khai trương để nhận ưu đãi mua 1 tặng 1.',
            'Acoustic guitar mộc mạc, nhịp chậm.',
            ['Điền địa chỉ thật và xác nhận thời gian áp dụng ưu đãi.'],
        );
    }
}
