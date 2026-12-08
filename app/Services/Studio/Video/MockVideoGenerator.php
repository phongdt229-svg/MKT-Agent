<?php

namespace App\Services\Studio\Video;

use App\Models\VideoProject;

/**
 * Giả lập dịch vụ làm phim: không gọi mạng, không tốn phí.
 * "Video" là bản xem trước storyboard dựng từ kịch bản (hiển thị trên trình duyệt).
 */
class MockVideoGenerator implements VideoGenerator
{
    public function name(): string
    {
        return 'mock';
    }

    public function submit(VideoProject $project): string
    {
        return 'mock-'.now()->getTimestamp().'-'.$project->id;
    }

    public function check(VideoProject $project, string $jobRef): VideoResult
    {
        $startedAt = (int) (explode('-', $jobRef)[1] ?? 0);
        if (now()->getTimestamp() - $startedAt < config('studio.video.mock_render_seconds', 8)) {
            return VideoResult::processing();
        }

        return VideoResult::succeeded(null, isMock: true);
    }
}
