<?php

namespace Database\Seeders;

use App\Models\Campaign;
use App\Models\Lead;
use App\Models\LeadForm;
use App\Models\Organization;
use App\Models\PostMetric;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\TrackedLink;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Dữ liệu mẫu cho đăng tay, link theo dõi và khách tiềm năng. Chạy riêng được, chạy lại không nhân đôi:
 *   php artisan db:seed --class=MarketingDemoSeeder
 * Tên và số điện thoại đều là giả.
 */
class MarketingDemoSeeder extends Seeder
{
    public function run(): void
    {
        $org = Organization::where('name', 'Công ty Demo')->firstOrFail();
        $author = User::where('email', 'marketer@example.com')->firstOrFail();
        $campaign = Campaign::withoutGlobalScopes()->where('organization_id', $org->id)->orderBy('id')->first();
        $base = ['organization_id' => $org->id, 'campaign_id' => $campaign?->id];

        $page = SocialAccount::withoutGlobalScopes()->firstOrCreate(
            ['organization_id' => $org->id, 'name' => 'Trang đăng tay (demo)'],
            ['page_id' => '100000000000000', 'mode' => 'manual', 'enabled' => true],
        );
        $posts = [];
        foreach ([
            'published' => 'Quà Tết doanh nghiệp – đặt sớm giữ giá',
            'awaiting_manual' => 'Gợi ý 3 set quà cho đối tác',
            'draft' => 'Hậu trường đóng gói quà Tết',
        ] as $status => $title) {
            $posts[$status] = SocialPost::withoutGlobalScopes()->firstOrCreate(
                ['organization_id' => $org->id, 'title' => $title],
                $base + [
                    'social_account_id' => $page->id, 'created_by' => $author->id, 'type' => 'text', 'status' => $status,
                    'message' => $title.'. Nhắn tin cho chúng tôi để được tư vấn.', 'hashtags' => ['#quatet'],
                    'published_at' => $status === 'published' ? now()->subDays(5) : null,
                ],
            );
        }
        if ($posts['published']->wasRecentlyCreated) {
            $numbers = ['views' => 1850, 'reach' => 1320, 'reactions' => 96, 'comments' => 14, 'shares' => 9, 'clicks' => 61];
            $data = [];
            foreach (PostMetric::COUNTERS as $key) {
                $data[$key] = $numbers[$key] ?? 0;
            }
            PostMetric::withoutGlobalScopes()->create($data + $base + ['social_post_id' => $posts['published']->id, 'captured_at' => now(), 'source' => 'manual']);
            $posts['published']->forceFill(['metrics' => $data + ['source' => 'manual'], 'metrics_synced_at' => now()])->save();
        }

        foreach ([['demofb01', 'Link bài Facebook', 'facebook', 'social', 240], ['demozl01', 'Link gửi Zalo', 'zalo', 'chat', 75], ['demoem01', 'Link trong email', 'email', 'newsletter', 32]] as [$code, $name, $source, $medium, $clicks]) {
            $link = TrackedLink::withoutGlobalScopes()->firstOrCreate(
                ['code' => $code],
                $base + ['created_by' => $author->id, 'name' => $name, 'target_url' => 'https://example.com/qua-tet', 'utm_source' => $source, 'utm_medium' => $medium],
            );
            if ($link->wasRecentlyCreated) {
                $link->forceFill(['clicks' => $clicks, 'last_clicked_at' => now()->subHours(3)])->save();
            }
        }

        $form = LeadForm::withoutGlobalScopes()->firstOrCreate(
            ['code' => 'demoform'],
            $base + ['title' => 'Nhận báo giá quà Tết', 'intro' => 'Để lại số điện thoại, chúng tôi sẽ gọi lại.'],
        );
        foreach ([['facebook', 'won'], ['facebook', 'contacted'], ['facebook', 'new'], ['facebook', 'lost'], ['zalo', 'won'], ['zalo', 'new'], ['email', 'contacted'], [null, 'new']] as $i => [$source, $status]) {
            Lead::withoutGlobalScopes()->firstOrCreate(
                ['organization_id' => $org->id, 'phone' => '0900 000 00'.($i + 1)],
                $base + ['lead_form_id' => $form->id, 'name' => 'Khách mẫu '.($i + 1), 'source' => $source, 'status' => $status],
            );
        }
    }
}
