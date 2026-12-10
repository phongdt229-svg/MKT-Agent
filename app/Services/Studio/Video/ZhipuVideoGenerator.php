<?php

namespace App\Services\Studio\Video;

use App\Models\VideoProject;
use App\Models\VideoUsage;
use App\Services\Ai\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Làm phim AI bằng Zhipu AI — mô hình CogVideoX-Flash (MIỄN PHÍ).
 *
 * API bất đồng bộ: POST {base}/videos/generations → id; GET {base}/async-result/{id} → task_status
 * (PROCESSING | SUCCESS | FAIL) và video_result[0].url. Mỗi cảnh ra 1 clip ngắn (~5–6 giây, độ dài do mô hình quyết định).
 * Làm theo cảnh giống Gemini: mỗi lần RenderVideoJob kiểm tra sẽ gửi hoặc hỏi tiến độ 1 cảnh;
 * tiến độ lưu ở video_projects.video_clips; đủ cảnh thì ghép bằng ffmpeg (nếu có).
 * Không có giọng đọc: lời thoại/chữ trên màn hình vẫn nằm trong kịch bản và caption.
 */
class ZhipuVideoGenerator implements VideoGenerator
{
    /** Giới hạn độ dài prompt của CogVideoX. */
    private const PROMPT_LIMIT = 500;

    public function name(): string
    {
        return 'zhipu';
    }

    public function submit(VideoProject $project): string
    {
        $cfg = config('studio.video.zhipu');
        if (empty($cfg['api_key'])) {
            throw new ProviderException('Chưa cấu hình ZHIPU_API_KEY trong file .env (lấy key miễn phí tại bigmodel.cn).', 'ZHIPU_KEY_MISSING');
        }
        $scenes = $project->script['scenes'] ?? [];
        if ($scenes === []) {
            throw new ProviderException('Kịch bản chưa có cảnh nào để làm phim.', 'NO_SCENES');
        }
        if (count($scenes) > $cfg['max_scenes']) {
            throw new ProviderException("Kịch bản có ".count($scenes)." cảnh, vượt giới hạn ZHIPU_VIDEO_MAX_SCENES ({$cfg['max_scenes']}).", 'VIDEO_TOO_LONG');
        }

        $state = $project->video_clips;
        $reusable = is_array($state)
            && ($state['provider'] ?? null) === 'zhipu'
            && ($state['version'] ?? null) === $project->script_version
            && empty($state['completed'])
            && count($state['clips'] ?? []) === count($scenes);

        if (! $reusable) {
            $state = [
                'provider' => 'zhipu', 'model' => $cfg['model'], 'resolution' => $cfg['size'] ?: 'mặc định',
                'version' => $project->script_version, 'estimate_usd' => 0, 'cost_usd' => 0,
                'completed' => false, 'merged_url' => null, 'merge_note' => null,
                'clips' => array_map(fn ($s) => ['seconds' => (int) ($s['duration_seconds'] ?? 6), 'status' => 'pending'], $scenes),
            ];
        }
        $project->update(['video_clips' => $state]);

        return 'zhipu-'.$project->id.'-v'.$project->script_version;
    }

    public function check(VideoProject $project, string $jobRef): VideoResult
    {
        $cfg = config('studio.video.zhipu');
        $state = $project->video_clips;
        $scenes = $project->script['scenes'] ?? [];

        foreach ($state['clips'] as $i => $clip) {
            if ($clip['status'] === 'done') {
                continue;
            }

            // 1) Chưa gửi → gửi yêu cầu tạo clip cho cảnh này
            if (empty($clip['task_id'])) {
                try {
                    $taskId = $this->createTask($this->prompt($project, $scenes[$i] ?? []), $cfg);
                } catch (ProviderException $e) {
                    if ($e->errorCode === 'ZHIPU_RATE_LIMIT') {
                        return VideoResult::processing(); // gói miễn phí giới hạn số tác vụ cùng lúc → chờ rồi gửi lại
                    }
                    throw $e;
                }
                $state['clips'][$i] = ['status' => 'generating', 'task_id' => $taskId, 'started_at' => now()->getTimestamp()] + $clip;
                $project->update(['video_clips' => $state]);

                return VideoResult::processing();
            }

            // 2) Đã gửi → hỏi tiến độ
            $result = $this->fetchResult($clip['task_id'], $cfg);
            $status = strtoupper((string) ($result['task_status'] ?? 'PROCESSING'));
            if ($status === 'FAIL') {
                $state['clips'][$i] = ['status' => 'pending', 'seconds' => $clip['seconds']]; // làm lại phim sẽ gửi lại cảnh này
                $project->update(['video_clips' => $state]);
                throw new ProviderException('Zhipu không tạo được cảnh '.($i + 1).'. Có thể mô tả cảnh bị bộ lọc nội dung chặn — hãy sửa video_prompt của cảnh rồi làm lại phim.', 'ZHIPU_TASK_FAILED');
            }
            if ($status !== 'SUCCESS') {
                return VideoResult::processing();
            }

            $url = (string) ($result['video_result'][0]['url'] ?? '');
            $bytes = $this->download($url, $cfg);
            if ($bytes === null) { // link chưa tải được → lần kiểm tra sau thử lại (không gửi lại job)
                return VideoResult::processing();
            }

            $path = sprintf('studio/%d/v%d/scene-%02d.mp4', $project->id, $state['version'], $i + 1);
            Storage::disk('public')->put($path, $bytes);
            $state['clips'][$i] = [
                'status' => 'done', 'seconds' => $clip['seconds'], 'path' => $path, 'task_id' => $clip['task_id'],
                'url' => Storage::disk('public')->url($path), 'bytes' => strlen($bytes),
            ];
            $project->update(['video_clips' => $state, 'video_cost_usd' => 0]);
            VideoUsage::withoutGlobalScopes()->create([ // ghi lại để thống kê số cảnh/giây đã làm (miễn phí)
                'organization_id' => $project->organization_id, 'video_project_id' => $project->id,
                'campaign_id' => $project->campaign_id, 'requested_by' => $project->requested_by,
                'provider' => 'zhipu', 'model' => $state['model'] ?? $cfg['model'], 'resolution' => $state['resolution'],
                'scene' => $i + 1, 'seconds' => $clip['seconds'], 'cost_usd' => 0, 'created_at' => now(),
            ]);

            return collect($state['clips'])->every(fn ($c) => $c['status'] === 'done')
                ? $this->finish($project, $state)
                : VideoResult::processing();
        }

        return $this->finish($project, $state);
    }

    private function finish(VideoProject $project, array $state): VideoResult
    {
        [$state['merged_url'], $state['merge_note']] = GeminiVideoGenerator::mergeClips($project, $state);
        $state['completed'] = true;
        $project->update(['video_clips' => $state, 'video_cost_usd' => 0]);

        return VideoResult::succeeded($state['merged_url']);
    }

    private function createTask(string $prompt, array $cfg): string
    {
        $body = array_filter(['model' => $cfg['model'], 'prompt' => $prompt, 'size' => $cfg['size'] ?: null]);
        $response = $this->call(fn () => $this->http($cfg)->post(rtrim($cfg['base_url'], '/').'/videos/generations', $body));
        $id = (string) $response->json('id', '');
        if ($id === '') {
            throw new ProviderException('Zhipu không trả về mã tác vụ tạo video.', 'ZHIPU_NO_TASK');
        }

        return $id;
    }

    private function fetchResult(string $taskId, array $cfg): array
    {
        $response = $this->call(fn () => $this->http($cfg)->get(rtrim($cfg['base_url'], '/').'/async-result/'.rawurlencode($taskId)));

        return (array) $response->json();
    }

    private function http(array $cfg)
    {
        return Http::withToken($cfg['api_key'])->acceptJson()->timeout($cfg['timeout']);
    }

    private function call(callable $send): Response
    {
        try {
            $response = $send();
        } catch (ConnectionException) {
            throw new ProviderException('Không kết nối được Zhipu API hoặc quá thời gian chờ (ZHIPU_VIDEO_TIMEOUT).', 'ZHIPU_TIMEOUT', true);
        }
        if ($response->failed()) {
            throw $this->error($response);
        }

        return $response;
    }

    /** Tải file mp4 từ link Zhipu trả về (link CDN công khai: không gửi key). */
    private function download(string $url, array $cfg): ?string
    {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new ProviderException('Zhipu trả về đường dẫn video không hợp lệ.', 'ZHIPU_BAD_URL');
        }
        try {
            $res = Http::timeout(max(60, $cfg['timeout']))->get($url);
        } catch (ConnectionException) {
            return null;
        }

        return $res->successful() && $res->body() !== '' ? $res->body() : null;
    }

    private function error(Response $response): ProviderException
    {
        $detail = mb_substr((string) ($response->json('error.message') ?? $response->json('msg') ?? ''), 0, 300);

        return match (true) {
            in_array($response->status(), [401, 403], true) => new ProviderException('Key Zhipu không hợp lệ hoặc hết hạn (ZHIPU_API_KEY). '.$detail, 'ZHIPU_AUTH'),
            $response->status() === 429 => new ProviderException('Zhipu báo vượt hạn mức miễn phí (429). Thử lại sau ít phút. '.$detail, 'ZHIPU_RATE_LIMIT', true),
            $response->status() === 400 => new ProviderException('Zhipu từ chối yêu cầu (400): '.$detail, 'ZHIPU_BAD_REQUEST'),
            default => new ProviderException("Zhipu báo lỗi HTTP {$response->status()}. {$detail}", 'ZHIPU_ERROR', $response->serverError()),
        };
    }

    /** Ưu tiên video_prompt tiếng Anh của kịch bản; CogVideoX giới hạn ~500 ký tự. */
    private function prompt(VideoProject $project, array $scene): string
    {
        $text = trim((string) ($scene['video_prompt'] ?? '')) ?: trim((string) ($scene['visual'] ?? $project->title));
        $text = 'Cinematic horizontal 16:9 marketing video. '.$text.' No watermarks, no real brand logos.';

        return mb_substr($text, 0, self::PROMPT_LIMIT);
    }
}
