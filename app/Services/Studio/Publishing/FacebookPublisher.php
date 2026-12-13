<?php

namespace App\Services\Studio\Publishing;

use App\Models\MediaAsset;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\VideoProject;
use App\Services\Ai\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Đăng video lên fanpage qua Facebook Graph API (POST /{page-id}/videos).
 *  - File nằm trên máy chủ này (video do Gemini tạo): upload trực tiếp file (multipart "source")
 *    tới graph-video.facebook.com — chạy được cả khi app ở localhost, Facebook không cần tải về.
 *  - Video ở URL công khai bên ngoài: gửi file_url để Facebook tự tải.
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

        $fields = [
            'title' => $project->script['title'] ?? $project->title,
            'description' => $project->fullCaption(),
        ];
        $localPath = $this->localPath($project->video_url);

        if ($localPath) {
            if (filesize($localPath) > 1024 ** 3) {
                throw new ProviderException('File video lớn hơn 1 GB, vượt giới hạn upload trực tiếp của Facebook.', 'VIDEO_TOO_LARGE');
            }
            // Gửi dạng luồng (không nạp cả file vào RAM); Guzzle tự đóng file khi gửi xong
            $response = $this->send(fn () => $this->client($account)->timeout(config('studio.facebook.upload_timeout', 900))
                ->attach('source', fopen($localPath, 'r'), basename($localPath), ['Content-Type' => 'video/mp4'])
                ->post($this->url($account->page_id.'/videos', video: true), $fields));
        } else {
            $response = $this->send(fn () => $this->client($account)->asForm()->post($this->url($account->page_id.'/videos'),
                ['file_url' => $project->video_url] + $fields));
        }

        $id = (string) $response->json('id');
        if ($id === '') {
            throw new ProviderException('Facebook không trả về mã bài đăng.', 'INVALID_RESPONSE');
        }

        return new PublishResult($id, 'https://www.facebook.com/'.rawurlencode($account->page_id).'/videos/'.rawurlencode($id));
    }

    /**
     * Bài chữ: POST /{page}/feed. Bài 1 ảnh: POST /{page}/photos (upload file + message).
     * Album: upload từng ảnh với published=false rồi POST /{page}/feed kèm attached_media[i].
     * Ảnh được upload trực tiếp từ thư viện (file riêng tư trên máy chủ), nên chạy được cả ở localhost.
     */
    public function publishPost(SocialAccount $account, SocialPost $post): PublishResult
    {
        $message = $post->fullMessage();
        $photos = $post->photos();
        if ($post->type !== 'text' && $photos->isEmpty()) {
            throw new ProviderException('Bài đăng ảnh không còn ảnh nào (ảnh có thể đã bị xóa khỏi thư viện).', 'NO_PHOTOS');
        }

        if ($post->type === 'text') {
            $id = (string) $this->send(fn () => $this->client($account)->asForm()
                ->post($this->url($account->page_id.'/feed'), ['message' => $message]))->json('id');
        } elseif ($photos->count() === 1) {
            $res = $this->uploadPhoto($account, $photos->first(), ['message' => $message, 'published' => 'true']);
            $id = (string) ($res->json('post_id') ?: $res->json('id'));
        } else {
            $fields = ['message' => $message];
            foreach ($photos->values() as $i => $photo) {
                $fbid = (string) $this->uploadPhoto($account, $photo, ['published' => 'false'])->json('id');
                if ($fbid === '') {
                    throw new ProviderException('Facebook không trả về mã ảnh khi upload album.', 'INVALID_RESPONSE');
                }
                $fields["attached_media[{$i}]"] = json_encode(['media_fbid' => $fbid]);
            }
            $id = (string) $this->send(fn () => $this->client($account)->asForm()
                ->post($this->url($account->page_id.'/feed'), $fields))->json('id');
        }

        if ($id === '') {
            throw new ProviderException('Facebook không trả về mã bài đăng.', 'INVALID_RESPONSE');
        }

        return new PublishResult($id, 'https://www.facebook.com/'.rawurlencode($id));
    }

    private function uploadPhoto(SocialAccount $account, MediaAsset $photo, array $fields): Response
    {
        if (! $photo->exists()) {
            throw new ProviderException('Không tìm thấy file ảnh "'.$photo->displayName().'" trong thư viện.', 'MEDIA_MISSING');
        }

        return $this->send(fn () => $this->client($account)->timeout(config('studio.facebook.upload_timeout', 900))
            ->attach('source', fopen($photo->absolutePath(), 'r'), 'photo.'.(pathinfo($photo->path, PATHINFO_EXTENSION) ?: 'jpg'), ['Content-Type' => $photo->mime])
            ->post($this->url($account->page_id.'/photos'), $fields));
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

    private function url(string $path, bool $video = false): string
    {
        $base = $video ? config('studio.facebook.graph_video_url') : config('studio.facebook.graph_url');

        return rtrim($base, '/').'/'.config('studio.facebook.graph_version').'/'.ltrim($path, '/');
    }

    /** Nếu video_url trỏ tới file trong storage/app/public của app này thì trả đường dẫn file trên đĩa. */
    private function localPath(string $url): ?string
    {
        $prefix = rtrim(Storage::disk('public')->url(''), '/').'/';
        if (! str_starts_with($url, $prefix)) {
            return null;
        }
        $relative = rawurldecode(substr($url, strlen($prefix)));
        if ($relative === '' || str_contains($relative, '..')) {
            return null;
        }

        return Storage::disk('public')->exists($relative) ? Storage::disk('public')->path($relative) : null;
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
