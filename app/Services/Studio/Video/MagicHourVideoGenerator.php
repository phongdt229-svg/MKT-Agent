<?php

namespace App\Services\Studio\Video;

use App\Models\VideoProject;
use App\Models\VideoUsage;
use App\Services\Ai\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Làm phim AI bằng Magic Hour API (docs.magichour.ai) — tài khoản mới được tặng credit miễn phí.
 *
 * POST /v1/text-to-video → id; GET /v1/video-projects/{id} → status (queued|rendering|complete|error|canceled)
 * và downloads[0].url. Làm theo cảnh giống Gemini: mỗi lượt kiểm tra gửi hoặc hỏi tiến độ 1 cảnh,
 * tiến độ lưu ở video_projects.video_clips, đủ cảnh thì ghép bằng ffmpeg (nếu có).
 * Mỗi cảnh gửi kèm Idempotency-Key cố định: gửi lại sau lỗi mạng không bị trừ credit 2 lần.
 */
class MagicHourVideoGenerator implements VideoGenerator
{
    public function name(): string
    {
        return 'magichour';
    }

    public function submit(VideoProject $project): string
    {
        $cfg = config('studio.video.magichour');
        if (empty($cfg['api_key'])) {
            throw new ProviderException('Chưa cấu hình MAGICHOUR_API_KEY trong file .env (tạo key miễn phí tại magichour.ai/developer).', 'MAGICHOUR_KEY_MISSING');
        }
        $scenes = $project->script['scenes'] ?? [];
        if ($scenes === []) {
            throw new ProviderException('Kịch bản chưa có cảnh nào để làm phim.', 'NO_SCENES');
        }

        $durations = array_map(fn ($s) => self::clipSeconds($s['duration_seconds'] ?? 5), $scenes);
        $credits = self::credits(array_sum($durations), $cfg);
        if ($credits > $cfg['max_credits_per_video']) {
            throw new ProviderException("Video cần khoảng {$credits} credit Magic Hour, vượt giới hạn MAGICHOUR_VIDEO_MAX_CREDITS ({$cfg['max_credits_per_video']}). Hãy chọn video ngắn hơn (vd. 10 giây).", 'VIDEO_BUDGET_EXCEEDED');
        }

        $state = $project->video_clips;
        $reusable = is_array($state)
            && ($state['provider'] ?? null) === 'magichour'
            && ($state['version'] ?? null) === $project->script_version
            && ($state['resolution'] ?? null) === $cfg['resolution']
            && empty($state['completed'])
            && count($state['clips'] ?? []) === count($scenes);

        if (! $reusable) {
            $state = [
                'provider' => 'magichour', 'model' => $cfg['model'], 'resolution' => $cfg['resolution'],
                'version' => $project->script_version, 'estimate_credits' => $credits, 'credits' => 0,
                'estimate_usd' => round($credits * $cfg['usd_per_credit'], 4), 'cost_usd' => 0,
                'completed' => false, 'merged_url' => null, 'merge_note' => null,
                'clips' => array_map(fn ($d) => ['seconds' => $d, 'status' => 'pending'], $durations),
            ];
        }
        $project->update(['video_clips' => $state]);

        return 'magichour-'.$project->id.'-v'.$project->script_version;
    }

    public function check(VideoProject $project, string $jobRef): VideoResult
    {
        $cfg = config('studio.video.magichour');
        $state = $project->video_clips;
        $scenes = $project->script['scenes'] ?? [];

        foreach ($state['clips'] as $i => $clip) {
            if ($clip['status'] === 'done') {
                continue;
            }

            // 1) Chưa gửi → tạo job cho cảnh (khóa idempotency lưu trước khi gửi)
            if (empty($clip['job_id'])) {
                $clip['idempotency_key'] ??= (string) Str::uuid();
                $state['clips'][$i] = $clip;
                $project->update(['video_clips' => $state]);

                $res = $this->call(fn () => $this->http($cfg)->withHeaders(['Idempotency-Key' => $clip['idempotency_key']])
                    ->post(rtrim($cfg['base_url'], '/').'/v1/text-to-video', [
                        'name' => mb_substr($project->title.' – cảnh '.($i + 1), 0, 100),
                        'end_seconds' => $clip['seconds'],
                        'aspect_ratio' => '16:9',
                        'resolution' => $cfg['resolution'],
                        'model' => $cfg['model'],
                        'audio' => $cfg['audio'],
                        'style' => ['prompt' => $this->prompt($project, $scenes[$i] ?? [], $i, count($scenes), $cfg)],
                    ]));
                $jobId = (string) $res->json('id', '');
                if ($jobId === '') {
                    throw new ProviderException('Magic Hour không trả về mã video.', 'MAGICHOUR_NO_JOB');
                }
                $state['clips'][$i] = ['status' => 'generating', 'job_id' => $jobId, 'credits' => (int) $res->json('credits_charged', 0), 'started_at' => now()->getTimestamp()] + $clip;
                $project->update(['video_clips' => $state]);

                return VideoResult::processing();
            }

            // 2) Đã gửi → hỏi tiến độ
            $res = $this->call(fn () => $this->http($cfg)->get(rtrim($cfg['base_url'], '/').'/v1/video-projects/'.rawurlencode($clip['job_id'])));
            $status = (string) $res->json('status', 'queued');
            if (in_array($status, ['error', 'canceled'], true)) {
                $state['clips'][$i] = ['status' => 'pending', 'seconds' => $clip['seconds']]; // khóa mới ở lần làm lại (credit lỗi được hoàn)
                $project->update(['video_clips' => $state]);
                $why = (string) $res->json('error.message', $status === 'canceled' ? 'đã bị hủy' : 'không rõ lý do');
                throw new ProviderException('Magic Hour không tạo được cảnh '.($i + 1).': '.mb_substr($why, 0, 200).'. Hãy sửa video_prompt của cảnh rồi làm lại phim.', 'MAGICHOUR_TASK_FAILED');
            }
            if ($status !== 'complete') {
                return VideoResult::processing();
            }

            $bytes = $this->download((string) $res->json('downloads.0.url', ''), $cfg);
            if ($bytes === null) {
                return VideoResult::processing(); // link chưa tải được → thử lại ở lượt sau, không tạo job mới
            }

            $credits = (int) $res->json('credits_charged', $clip['credits'] ?? 0);
            $usd = round($credits * $cfg['usd_per_credit'], 4);
            $path = sprintf('studio/%d/v%d/scene-%02d.mp4', $project->id, $state['version'], $i + 1);
            Storage::disk('public')->put($path, $bytes);
            $state['clips'][$i] = [
                'status' => 'done', 'seconds' => $clip['seconds'], 'path' => $path, 'job_id' => $clip['job_id'], 'credits' => $credits,
                'url' => Storage::disk('public')->url($path), 'bytes' => strlen($bytes),
            ];
            $state['credits'] = ($state['credits'] ?? 0) + $credits;
            $state['cost_usd'] = round(($state['cost_usd'] ?? 0) + $usd, 4);
            $project->update(['video_clips' => $state, 'video_cost_usd' => $state['cost_usd']]);
            VideoUsage::withoutGlobalScopes()->create([
                'organization_id' => $project->organization_id, 'video_project_id' => $project->id,
                'campaign_id' => $project->campaign_id, 'requested_by' => $project->requested_by,
                'provider' => 'magichour', 'model' => $state['model'], 'resolution' => $state['resolution'],
                'scene' => $i + 1, 'seconds' => $clip['seconds'], 'cost_usd' => $usd, 'meta' => ['credits' => $credits], 'created_at' => now(),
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
        $project->update(['video_clips' => $state, 'video_cost_usd' => $state['cost_usd']]);

        return VideoResult::succeeded($state['merged_url']);
    }

    private function http(array $cfg)
    {
        return Http::withToken($cfg['api_key'])->acceptJson()->asJson()->timeout($cfg['timeout']);
    }

    private function call(callable $send): Response
    {
        try {
            $response = $send();
        } catch (ConnectionException) {
            throw new ProviderException('Không kết nối được Magic Hour API hoặc quá thời gian chờ (MAGICHOUR_VIDEO_TIMEOUT).', 'MAGICHOUR_TIMEOUT', true);
        }
        if ($response->failed()) {
            throw $this->error($response);
        }

        return $response;
    }

    /** Link tải là URL công khai có hạn: không gửi key. */
    private function download(string $url, array $cfg): ?string
    {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            return null;
        }
        try {
            $res = Http::timeout(max(120, $cfg['timeout']))->get($url);
        } catch (ConnectionException) {
            return null;
        }

        return $res->successful() && $res->body() !== '' ? $res->body() : null;
    }

    private function error(Response $response): ProviderException
    {
        $code = (string) $response->json('code', '');
        $detail = mb_substr((string) $response->json('message', ''), 0, 300);

        return match (true) {
            $response->status() === 401 => new ProviderException('Key Magic Hour không hợp lệ (MAGICHOUR_API_KEY). '.$detail, 'MAGICHOUR_AUTH'),
            $code === 'insufficient_credits' => new ProviderException(sprintf(
                'Hết credit Magic Hour: cần %s, còn %s. Hãy chọn video ngắn hơn hoặc nạp thêm credit. (Yêu cầu bị từ chối thì không bị trừ credit.)',
                $response->json('credits_required', '?'), $response->json('credits_available', '?')), 'MAGICHOUR_NO_CREDITS'),
            $response->status() === 402 => new ProviderException('Gói Magic Hour hiện tại không dùng được mô hình/độ phân giải này (gói Free: ltx-2.5, minimax-h3, wan-2.2 ở 480p). '.$detail, 'MAGICHOUR_PLAN'),
            $response->status() === 429 => new ProviderException('Magic Hour báo vượt hạn mức (429). Thử lại sau ít phút. '.$detail, 'MAGICHOUR_RATE_LIMIT', true),
            in_array($response->status(), [400, 422], true) => new ProviderException("Magic Hour từ chối yêu cầu ({$response->status()}): {$detail}", 'MAGICHOUR_BAD_REQUEST'),
            default => new ProviderException("Magic Hour báo lỗi HTTP {$response->status()}. {$detail}", 'MAGICHOUR_ERROR', $response->serverError()),
        };
    }

    private function prompt(VideoProject $project, array $scene, int $index, int $count, array $cfg): string
    {
        $lines = [
            'Cinematic horizontal 16:9 marketing video clip for a Vietnamese brand'.($count > 1 ? ', scene '.($index + 1)." of {$count}" : '').'.',
            trim((string) ($scene['video_prompt'] ?? '')) ?: 'Visual: '.($scene['visual'] ?? $project->title),
            $cfg['audio'] && ! empty($scene['voiceover']) ? 'Vietnamese voiceover, natural warm voice, says: "'.$scene['voiceover'].'"' : null,
            'No watermarks, no real brand logos.',
        ];

        return mb_substr(implode("\n", array_filter($lines)), 0, 2000);
    }

    public static function clipSeconds(int|float|string $seconds): int
    {
        return max(1, min(60, (int) $seconds));
    }

    public static function credits(int $seconds, array $cfg): int
    {
        return $seconds * (int) ($cfg['credits_per_second'][$cfg['resolution']] ?? 24);
    }
}
