<?php

namespace App\Services\Studio\Video;

use App\Models\VideoProject;

/**
 * Hợp đồng cho dịch vụ tạo phim AI (Mock, Veo, Runway, Kling…).
 * Dịch vụ thật thường bất đồng bộ: submit() trả mã job, check() được gọi định kỳ.
 */
interface VideoGenerator
{
    public function name(): string;

    /** Gửi yêu cầu tạo video từ kịch bản, trả về mã job của nhà cung cấp. */
    public function submit(VideoProject $project): string;

    /** Kiểm tra tiến độ job. */
    public function check(VideoProject $project, string $jobRef): VideoResult;
}
