<?php

namespace App\Services\Studio\Publishing;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\VideoProject;

interface Publisher
{
    /** Đăng video + caption lên fanpage. @throws \App\Services\Ai\ProviderException */
    public function publish(SocialAccount $account, VideoProject $project): PublishResult;

    /** Đăng bài chữ / 1 ảnh / album kèm nội dung. @throws \App\Services\Ai\ProviderException */
    public function publishPost(SocialAccount $account, SocialPost $post): PublishResult;

    /** Kiểm tra kết nối fanpage, trả về thông điệp. @throws \App\Services\Ai\ProviderException */
    public function healthCheck(SocialAccount $account): string;
}
