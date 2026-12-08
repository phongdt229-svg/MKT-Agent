<?php

namespace App\Services\Studio\Publishing;

use App\Models\SocialAccount;
use App\Models\VideoProject;

interface Publisher
{
    /** Đăng video + caption lên fanpage. @throws \App\Services\Ai\ProviderException */
    public function publish(SocialAccount $account, VideoProject $project): PublishResult;

    /** Kiểm tra kết nối fanpage, trả về thông điệp. @throws \App\Services\Ai\ProviderException */
    public function healthCheck(SocialAccount $account): string;
}
