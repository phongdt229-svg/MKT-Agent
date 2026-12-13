<?php

namespace App\Services\Studio\Publishing;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\VideoProject;
use Illuminate\Support\Str;

/** Fanpage giả lập: không gọi Facebook, chỉ ghi nhận bài đăng mô phỏng. */
class MockPublisher implements Publisher
{
    public function publish(SocialAccount $account, VideoProject $project): PublishResult
    {
        return new PublishResult('mock_'.Str::lower(Str::random(12)), null);
    }

    public function publishPost(SocialAccount $account, SocialPost $post): PublishResult
    {
        return new PublishResult('mock_'.Str::lower(Str::random(12)), null);
    }

    public function healthCheck(SocialAccount $account): string
    {
        return 'Fanpage giả lập luôn sẵn sàng (không gọi Facebook).';
    }
}
