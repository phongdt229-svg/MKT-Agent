<?php

namespace App\Services\Studio\Video;

use App\Support\AiBudget;
use App\Support\VideoStorage;
use App\Models\VideoProject;
use App\Models\VideoUsage;
use App\Services\Ai\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;

/**
 * Làm phim AI bằng Gemini API (mô hình gemini-omni-1.2-flash, endpoint /v1beta/interactions).
 *
 * Mỗi lần gọi chỉ tạo được 1 đoạn 3–15 giây (có âm thanh), nên video 2 phút được làm theo cảnh:
 * mỗi lần RenderVideoJob kiểm tra sẽ tạo 1 cảnh, lưu file vào storage/app/public/studio/{id}/v{n}/.
 * Khi đủ cảnh: ghép bằng ffmpeg (nếu có) thành 1 file final.mp4.
 * Tiến độ lưu ở video_projects.video_clips để làm tiếp được nếu bị lỗi giữa chừng (không tốn tiền làm lại cảnh đã xong).
 */
class GeminiVideoGenerator implements VideoGenerator
{
    public function name(): string
    {
        return 'gemini';
    }

    public function submit(VideoProject $project): string
    {
        $cfg = self::settings($project->organization_id);
        if (empty($cfg['api_key'])) {
            throw new ProviderException('Chưa có API key làm phim: Admin nhập ở "Cấu hình làm phim" hoặc đặt GEMINI_API_KEY trong file .env.', 'GEMINI_KEY_MISSING');
        }

        $scenes = $project->script['scenes'] ?? [];
        if ($scenes === []) {
            throw new ProviderException('Kịch bản chưa có cảnh nào để làm phim.', 'NO_SCENES');
        }

        $durations = array_map(fn ($s) => self::clipSeconds($s['duration_seconds'] ?? 8), $scenes);
        $seconds = array_sum($durations);
        $rate = self::ratePerSecond($cfg['resolution']);
        $estimate = round($seconds * $rate, 4);
        if ($seconds > $cfg['max_seconds']) {
            throw new ProviderException("Video dài {$seconds} giây, vượt giới hạn GEMINI_VIDEO_MAX_SECONDS ({$cfg['max_seconds']} giây).", 'VIDEO_TOO_LONG');
        }
        if ($estimate > $cfg['max_usd_per_video']) {
            throw new ProviderException(sprintf('Chi phí ước tính $%.2f vượt giới hạn GEMINI_VIDEO_MAX_USD ($%.2f) cho mỗi video.', $estimate, $cfg['max_usd_per_video']), 'VIDEO_BUDGET_EXCEEDED');
        }

        $state = $project->video_clips;
        $reusable = is_array($state)
            && ($state['provider'] ?? 'gemini') === 'gemini' // không dùng lẫn trạng thái clip tự upload / dịch vụ khác
            && ($state['version'] ?? null) === $project->script_version
            && ($state['resolution'] ?? null) === $cfg['resolution']
            && empty($state['completed'])
            && count($state['clips'] ?? []) === count($scenes);

        if (! $reusable) { // lần làm phim mới: tạo danh sách cảnh cần làm
            $state = [
                'provider' => 'gemini', 'model' => $cfg['model'], 'resolution' => $cfg['resolution'],
                'version' => $project->script_version, 'estimate_usd' => $estimate, 'cost_usd' => 0,
                'completed' => false, 'merged_url' => null, 'merge_note' => null,
                'clips' => array_map(fn ($d) => ['seconds' => $d, 'status' => 'pending'], $durations),
            ];
        }
        $project->update(['video_clips' => $state]);

        return 'gemini-'.$project->id.'-v'.$project->script_version;
    }

    /** Cấu hình làm phim của tổ chức: key nhập trên giao diện được ưu tiên, không có thì lấy GEMINI_API_KEY trong .env. */
    public static function settings(int $organizationId): array
    {
        $cfg = config('studio.video.gemini');
        $org = \App\Models\Organization::find($organizationId);
        $cfg['api_key'] = $org?->videoApiKey() ?? ($cfg['api_key'] ?: null);

        return $cfg;
    }

    public function check(VideoProject $project, string $jobRef): VideoResult
    {
        $cfg = self::settings($project->organization_id);
        $state = $project->video_clips;
        $scenes = $project->script['scenes'] ?? [];

        foreach ($state['clips'] as $i => $clip) {
            if ($clip['status'] === 'done') {
                continue;
            }
            // Một worker khác đang tạo cảnh này → chờ (tránh trả tiền 2 lần cho cùng 1 cảnh)
            if ($clip['status'] === 'generating' && now()->getTimestamp() - ($clip['started_at'] ?? 0) < $cfg['timeout'] + 60) {
                return VideoResult::processing();
            }
            // Gemini vừa từ chối vì quá tải → chờ hết thời gian hẹn rồi mới gửi lại
            if (($clip['retry_after'] ?? 0) > now()->getTimestamp()) {
                return VideoResult::processing();
            }

            $state['clips'][$i] = ['status' => 'generating', 'started_at' => now()->getTimestamp()] + $clip;
            $project->update(['video_clips' => $state]);

            $uri = $clip['uri'] ?? null;
            // Hết ngân sách tháng giữa chừng → dừng, cảnh đã làm được giữ lại để làm tiếp sau
            if (! $uri && ($reason = AiBudget::blockReason($project->organization_id, $clip['seconds'] * self::ratePerSecond($cfg['resolution'])))) {
                $state['clips'][$i] = ['status' => 'pending', 'seconds' => $clip['seconds']];
                $project->update(['video_clips' => $state]);
                throw new ProviderException($reason, 'AI_BUDGET_EXCEEDED');
            }
            try {
                $bytes = $uri
                    ? $this->download($uri, $cfg)
                    : $this->generate($this->prompt($project, $scenes[$i] ?? [], $i, count($scenes)), $clip['seconds'], $cfg, $uri);
            } catch (\Throwable $e) {
                // Quá tải (503) / vượt hạn mức (429): Google từ chối nên chưa tính tiền → tự chờ rồi gửi lại, tối đa 3 lần/cảnh (mỗi lần gửi đều trừ lượt trong ngày).
                // Không tự gửi lại khi hết giờ chờ (timeout) vì Google có thể vẫn đã tạo và tính tiền cảnh đó.
                $retries = (int) ($clip['retries'] ?? 0);
                if ($e instanceof ProviderException && in_array($e->errorCode, ['GEMINI_OVERLOADED', 'GEMINI_RATE_LIMIT'], true) && $retries < 3) {
                    $state['clips'][$i] = ['status' => 'pending', 'seconds' => $clip['seconds'], 'retries' => $retries + 1, 'retry_after' => now()->getTimestamp() + (int) ($cfg['retry_wait_seconds'] ?? 60)];
                    $project->update(['video_clips' => $state, 'last_error' => null]);

                    return VideoResult::processing();
                }
                // Trả cảnh về "chờ" để lần "Làm lại phim" tiếp tục từ cảnh này
                $state['clips'][$i] = array_filter(['status' => 'pending', 'seconds' => $clip['seconds'], 'uri' => $uri]);
                $project->update(['video_clips' => $state]);
                throw $e;
            }

            if ($bytes === null) { // video lưu trên Google chưa sẵn sàng → lần sau tải lại, không tạo mới
                $state['clips'][$i] = ['status' => 'pending', 'seconds' => $clip['seconds'], 'uri' => $uri];
                $project->update(['video_clips' => $state]);

                return VideoResult::processing();
            }

            $path = sprintf('%s/scene-%02d.mp4', VideoStorage::dir($project->id, $state['version']), $i + 1);
            VideoStorage::put($path, $bytes);
            $state['clips'][$i] = [
                'status' => 'done', 'seconds' => $clip['seconds'], 'path' => $path,
                'url' => VideoStorage::url($path), 'bytes' => strlen($bytes),
            ];
            $clipCost = round($clip['seconds'] * self::ratePerSecond($state['resolution']), 4);
            $state['cost_usd'] = round(($state['cost_usd'] ?? 0) + $clipCost, 4);
            $project->update(['video_clips' => $state, 'video_cost_usd' => $state['cost_usd']]);
            VideoUsage::withoutGlobalScopes()->create([ // ghi sổ chi phí ngay khi cảnh đã được tạo (đã tốn tiền)
                'organization_id' => $project->organization_id, 'video_project_id' => $project->id,
                'campaign_id' => $project->campaign_id, 'requested_by' => $project->requested_by,
                'provider' => 'gemini', 'model' => $state['model'] ?? $cfg['model'], 'resolution' => $state['resolution'],
                'scene' => $i + 1, 'seconds' => $clip['seconds'], 'cost_usd' => $clipCost, 'created_at' => now(),
            ]);

            // Mỗi lần kiểm tra chỉ tạo 1 cảnh để job không chạy quá lâu
            return collect($state['clips'])->every(fn ($c) => $c['status'] === 'done')
                ? $this->finish($project, $state)
                : VideoResult::processing();
        }

        return $this->finish($project, $state);
    }

    private function finish(VideoProject $project, array $state): VideoResult
    {
        [$state['merged_url'], $state['merge_note']] = self::mergeClips($project, $state);
        $state['completed'] = true;
        $project->update(['video_clips' => $state, 'video_cost_usd' => $state['cost_usd']]);

        return VideoResult::succeeded($state['merged_url']);
    }

    /** Gọi Gemini tạo 1 đoạn video. Trả bytes mp4, hoặc null nếu video ở dạng URI chưa tải được ($uri được gán). */
    private function generate(string $prompt, int $seconds, array $cfg, ?string &$uri = null): ?string
    {
        try {
            $response = Http::withHeaders(['x-goog-api-key' => $cfg['api_key']])
                ->acceptJson()->timeout($cfg['timeout'])
                ->post(rtrim($cfg['base_url'], '/').'/v1beta/interactions', [
                    'model' => $cfg['model'],
                    'input' => $prompt,
                    'response_format' => [
                        'type' => 'video',
                        'aspect_ratio' => '16:9',
                        'resolution' => $cfg['resolution'],
                        'duration' => $seconds.'s',
                    ],
                ]);
        } catch (ConnectionException) {
            throw new ProviderException('Không kết nối được Gemini API hoặc quá thời gian chờ (GEMINI_VIDEO_TIMEOUT).', 'GEMINI_TIMEOUT', true);
        }

        if ($response->failed()) {
            throw $this->error($response);
        }

        foreach ((array) $response->json('steps', []) as $step) {
            foreach ((array) ($step['content'] ?? []) as $part) {
                if (($part['type'] ?? null) !== 'video') {
                    continue;
                }
                if (! empty($part['data'])) {
                    $bytes = base64_decode($part['data'], true);
                    if ($bytes === false || $bytes === '') {
                        throw new ProviderException('Gemini trả về dữ liệu video không hợp lệ.', 'GEMINI_BAD_VIDEO');
                    }

                    return $bytes;
                }
                if (! empty($part['uri'])) {
                    $uri = $part['uri'];

                    return $this->download($uri, $cfg);
                }
            }
        }

        $status = $response->json('status', 'không rõ');
        throw new ProviderException("Gemini không trả về video (trạng thái: {$status}). Có thể nội dung cảnh bị bộ lọc an toàn chặn — hãy sửa mô tả hình ảnh của cảnh.", 'GEMINI_NO_VIDEO');
    }

    private function download(string $uri, array $cfg): ?string
    {
        $host = parse_url($uri, PHP_URL_HOST);
        if ($host !== parse_url($cfg['base_url'], PHP_URL_HOST)) { // chỉ gửi key tới đúng máy chủ Google
            throw new ProviderException('Đường dẫn video trả về không thuộc Gemini API.', 'GEMINI_BAD_URI');
        }
        try {
            $res = Http::withHeaders(['x-goog-api-key' => $cfg['api_key']])->timeout($cfg['timeout'])->get($uri);
        } catch (ConnectionException) {
            return null;
        }

        return $res->successful() && $res->body() !== '' ? $res->body() : null;
    }

    private function error(Response $response): ProviderException
    {
        $detail = mb_substr((string) $response->json('error.message', ''), 0, 300);

        return match (true) {
            in_array($response->status(), [401, 403], true) => new ProviderException('Key Gemini không hợp lệ, hoặc tài khoản chưa bật thanh toán (tạo video không có ở gói miễn phí). '.$detail, 'GEMINI_AUTH'),
            $response->status() === 402 => new ProviderException('Tài khoản Gemini đã hết tiền nạp trước (prepay). Vào AI Studio → Billing (ai.studio/projects) nạp thêm rồi bấm "Làm lại phim" (không bị tính tiền cho lần lỗi này). '.$detail, 'GEMINI_NO_CREDIT'),
            $response->status() === 429 && str_contains($detail, 'Free Tier') => new ProviderException('Key Gemini đang ở gói miễn phí (Free Tier) — gói này không tạo được video. Bật thanh toán trong AI Studio rồi thử lại. '.$detail, 'GEMINI_FREE_TIER'),
            // Hết lượt trong ngày: gửi lại chỉ phí thêm lượt → không tự thử lại
            $response->status() === 429 && str_contains($detail, 'per day') => new ProviderException('Đã hết số lượt tạo video Gemini trong ngày của gói hiện tại. Hãy thử lại vào ngày mai (hoặc nâng hạn mức tại ai.dev/rate-limit). '.$detail, 'GEMINI_DAILY_LIMIT'),
            $response->status() === 429 => new ProviderException('Gemini báo vượt hạn mức (429). Thử lại sau ít phút. '.$detail, 'GEMINI_RATE_LIMIT', true),
            $response->status() === 503 => new ProviderException('Gemini đang quá tải (503), app đã tự thử lại nhiều lần nhưng chưa được. Bấm "Làm lại phim" sau ít phút (không bị tính tiền cho các lần bị từ chối). '.$detail, 'GEMINI_OVERLOADED', true),
            $response->status() === 400 => new ProviderException('Gemini từ chối yêu cầu (400): '.$detail, 'GEMINI_BAD_REQUEST'),
            default => new ProviderException("Gemini báo lỗi HTTP {$response->status()}. {$detail}", 'GEMINI_ERROR', $response->serverError()),
        };
    }

    /** Ghép các đoạn thành 1 file bằng ffmpeg (dùng chung cho các dịch vụ làm phim theo cảnh). Trả [url|null, ghi chú]. */
    public static function mergeClips(VideoProject $project, array $state): array
    {
        if (count($state['clips']) === 1) {
            return [$state['clips'][0]['url'], null];
        }

        $ffmpeg = config('studio.video.ffmpeg');
        if (! self::ffmpegAvailable($ffmpeg)) {
            return [null, 'Chưa cài ffmpeg nên chưa ghép được thành 1 file. Các cảnh vẫn xem được lần lượt; cài ffmpeg (FFMPEG_PATH) rồi bấm "Làm lại phim" để ghép (không tốn phí tạo lại).'];
        }

        // ffmpeg cần file trên ổ cứng: làm trong thư mục tạm (kể cả khi video lưu trên kho đám mây) rồi tải file ghép lên
        $final = VideoStorage::dir($project->id, $state['version']).'/final.mp4';

        return VideoStorage::withLocalFiles(array_column($state['clips'], 'path'), function (string $tmp, array $files) use ($ffmpeg, $final) {
            $list = collect($files)->map(fn ($f) => "file '".str_replace("'", "'\\''", str_replace('\\', '/', $f))."'")->implode("\n");
            file_put_contents("{$tmp}/list.txt", $list);
            $process = new Process([$ffmpeg, '-y', '-f', 'concat', '-safe', '0', '-i', "{$tmp}/list.txt", '-c', 'copy', '-movflags', '+faststart', "{$tmp}/final.mp4"]);
            $process->setTimeout(300);
            $process->run();
            if (! $process->isSuccessful() || ! is_file("{$tmp}/final.mp4")) {
                return [null, 'ffmpeg ghép video thất bại: '.mb_substr(trim($process->getErrorOutput()), -300)];
            }
            VideoStorage::upload("{$tmp}/final.mp4", $final);

            return [VideoStorage::url($final).'?v='.time(), null];
        });
    }

    private function prompt(VideoProject $project, array $scene, int $index, int $count): string
    {
        $script = $project->script ?? [];
        $lines = [
            'Cinematic horizontal 16:9 marketing video clip for a Vietnamese brand. Scene '.($index + 1)." of {$count}.",
            'Video title: '.($script['title'] ?? $project->title).'.',
            $project->tone ? "Tone: {$project->tone}." : null,
            ! empty($script['music']) ? "Background music style: {$script['music']}." : null,
            'Visual: '.($scene['visual'] ?? ''),
            ! empty($scene['voiceover']) ? 'Vietnamese voiceover, natural warm voice, says exactly: "'.$scene['voiceover'].'"' : 'No voiceover.',
            ! empty($scene['on_screen_text']) ? 'Clean on-screen text overlay: "'.$scene['on_screen_text'].'"' : 'No on-screen text.',
            'Keep visual style, colors and characters consistent with the other scenes. No watermarks, no logos of real brands.',
        ];

        return implode("\n", array_filter($lines));
    }

    public static function clipSeconds(int|float|string $seconds): int
    {
        return max(3, min(15, (int) $seconds));
    }

    public static function ratePerSecond(string $resolution): float
    {
        return (float) (config('studio.video.gemini.usd_per_second')[$resolution] ?? 0.07);
    }

    public static function ffmpegAvailable(?string $ffmpeg): bool
    {
        if (! $ffmpeg) {
            return false;
        }
        try {
            $p = new Process([$ffmpeg, '-version']);
            $p->setTimeout(10);
            $p->run();

            return $p->isSuccessful();
        } catch (\Throwable) {
            return false;
        }
    }
}
