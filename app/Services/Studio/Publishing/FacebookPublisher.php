<?php

namespace App\Services\Studio\Publishing;

use App\Models\SocialAccount;
use App\Models\VideoProject;
use App\Services\Ai\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Đăng video lên fanpage qua Facebook Graph API (POST /{page-id}/videos với file_url).
 * Cần Page Access Token có quyền pages_manage_posts, pages_read_engagement.
 * Token không bao giờ được ghi vào log hay thông báo lỗi.
 */
class FacebookPublisher implements Publisher
{
    public function publish(SocialAccount $account, VideoProject $project): PublishResult
    {
        if ($project->video_is_mock || ! $project->video_url) {
            throw new ProviderException(
                'Video hiện là bản mô phỏng (Mock), chưa có file video thật nên không thể đăng lên Facebook. Hãy cấu hình dịch vụ làm phim AI thật hoặc dùng fanpage giả lập.',
                'VIDEO_NOT_AVAILABLE',
            );
        }

        $response = $this->send(fn () => $this->client($account)->asForm()->post($this->url($account->page_id.'/videos'), [
            'file_url' => $project->video_url,
            'title' => $project->script['title'] ?? $project->title,
            'description' => $project->fullCaption(),
        ]));

        $id = (string) $response->json('id');
        if ($id === '') {
            throw new ProviderException('Facebook không trả về mã bài đăng.', 'INVALID_RESPONSE');
        }

        return new PublishResult($id, 'https://www.facebook.com/'.rawurlencode($account->page_id).'/videos/'.rawurlencode($id));
    }

    public function healthCheck(SocialAccount $account): string
    {
        $response = $this->send(fn () => $this->client($account)->get($this->url($account->page_id), ['fields' => 'id,name']));

        return 'Kết nối thành công tới fanpage: '.($response->json('name') ?? $account->page_id);
    }

    private function client(SocialAccount $account): PendingRequest
    {
        if (! $account->hasToken()) {
            throw new ProviderException('Fanpage chưa có Page Access Token.', 'MISSING_TOKEN');
        }

        return Http::withToken($account->access_token)
            ->acceptJson()
            ->timeout(config('studio.facebook.timeout', 120));
    }

    private function url(string $path): string
    {
        return rtrim(config('studio.facebook.graph_url'), '/').'/'.config('studio.facebook.graph_version').'/'.ltrim($path, '/');
    }

    /** @param  callable(): Response  $call */
    private function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException) {
            throw new ProviderException('Không kết nối được tới Facebook. Vui lòng thử lại sau.', 'CONNECTION_ERROR');
        }

        if ($response->failed()) {
            $error = (array) $response->json('error', []);
            $code = (int) ($error['code'] ?? 0);
            $message = mb_substr((string) ($error['message'] ?? 'Facebook từ chối yêu cầu.'), 0, 300);

            throw new ProviderException(
                match (true) {
                    $code === 190 => 'Page Access Token không hợp lệ hoặc đã hết hạn.',
                    in_array($code, [10, 200], true) || ($code >= 200 && $code < 300) => 'Token thiếu quyền đăng bài lên fanpage (cần pages_manage_posts).',
                    default => 'Facebook báo lỗi: '.$message,
                },
                $code === 190 ? 'AUTHENTICATION_FAILED' : ($response->status() === 429 || in_array($code, [4, 17, 32, 613], true) ? 'RATE_LIMITED' : 'FACEBOOK_ERROR'),
            );
        }

        return $response;
    }
}
