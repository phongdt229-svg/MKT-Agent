<?php

namespace App\Services\Studio;

use App\Support\VideoStorage;
use App\Services\Studio\Video\ClipMerger;
use App\Services\Studio\Video\GeminiVideoGenerator;
use App\Models\MediaAsset;
use App\Services\MediaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Support\AiBudget;
use App\Exceptions\BusinessRuleException;
use App\Jobs\PublishVideoJob;
use App\Jobs\RenderVideoJob;
use App\Jobs\WriteScriptJob;
use App\Models\Agent;
use App\Models\AiRun;
use App\Models\Approval;
use App\Models\Campaign;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\VideoProject;
use App\Services\Ai\AiManagerService;
use App\Services\Ai\GenerateRequest;
use App\Services\Ai\ProviderException;
use App\Services\Ai\ProviderManager;
use App\Services\AuditLogger;
use App\Services\Studio\Publishing\FacebookPublisher;
use App\Services\Studio\Publishing\MockPublisher;
use App\Services\Studio\Publishing\Publisher;
use App\Services\Studio\Video\VideoGenerator;
use Illuminate\Support\Facades\DB;
use App\Support\Notifier;

/**
 * Phòng sản xuất nội dung:
 *  1. Biên kịch AI viết kịch bản + caption   (WriteScriptJob)
 *  2. Đạo diễn AI làm phim ngang 16:9             (RenderVideoJob)
 *  3. Con người phê duyệt                      (ApprovalService → approve/reject/requestChanges)
 *  4. Quản lý fanpage đăng video kèm caption   (PublishVideoJob)
 * Không có bước nào đăng ra bên ngoài khi chưa được duyệt.
 */
class StudioService
{
    public function __construct(private ProviderManager $providers, private AiManagerService $aiManager) {}

    // ───────────────────────── 1. Kịch bản ─────────────────────────

    public function create(User $user, array $data): VideoProject
    {
        $project = VideoProject::create([
            'campaign_id' => $data['campaign_id'] ?? null,
            'social_account_id' => $data['social_account_id'] ?? null,
            'title' => $data['title'],
            'brief' => $data['brief'],
            'tone' => $data['tone'] ?? null,
            'duration_seconds' => $data['duration_seconds'] ?? config('studio.default_duration', 120),
            'aspect_ratio' => '16:9',
            'auto_render' => (bool) ($data['auto_render'] ?? true),
            'scheduled_at' => $data['scheduled_at'] ?? null,
            'requested_by' => $user->id,
        ]);
        AuditLogger::log('video.created', $project);

        return $this->requestScript($project, $user);
    }

    /** Giao cho Biên kịch AI viết (hoặc viết lại theo nhận xét). */
    public function requestScript(VideoProject $project, User $user, ?string $feedback = null): VideoProject
    {
        if ($project->isBusy()) {
            throw new BusinessRuleException('Video đang được xử lý, vui lòng chờ.', 'VIDEO_BUSY', 409);
        }
        if (in_array($project->status, ['published', 'publish_failed', 'rejected'], true)) {
            throw new BusinessRuleException('Video đã kết thúc quy trình, không thể viết lại kịch bản.', 'VIDEO_CLOSED', 409);
        }
        $this->aiManager->assertWithinLimits($user);
        $agent = $this->agent($project->organization_id, 'script_agent_code', 'Biên kịch AI');

        $run = DB::transaction(function () use ($project, $user, $feedback, $agent) {
            $project->update(['status' => 'scripting', 'last_error' => null]);
            $approval = $project->latestApproval();
            if ($approval && $approval->status === 'pending') {
                // Kịch bản sắp thay đổi: rút khỏi hàng chờ duyệt cho tới khi có video mới.
                $approval->update(['status' => 'changes_requested']);
                $approval->events()->create([
                    'actor_id' => $user->id, 'action' => 'edited', 'subject_version' => $project->script_version,
                    'comment' => 'Yêu cầu AI viết lại kịch bản: '.mb_substr((string) $feedback, 0, 500),
                ]);
            }

            return AiRun::create([
                'organization_id' => $project->organization_id,
                'type' => $feedback !== null ? 'video_script_revision' : 'video_script',
                'campaign_id' => $project->campaign_id,
                'video_project_id' => $project->id,
                'agent_id' => $agent->id,
                'agent_version' => $agent->version,
                'provider_id' => $agent->provider_id,
                'model' => $agent->effectiveModel(),
                'input_summary' => array_filter([
                    'title' => $project->title,
                    'brief' => mb_substr($project->brief, 0, 500),
                    'duration_seconds' => $project->duration_seconds,
                    'feedback' => $feedback,
                    'base_version' => $project->script_version ?: null,
                ], fn ($v) => $v !== null),
                'status' => 'queued',
                'requested_by' => $user->id,
            ]);
        });

        AuditLogger::log('video.script_requested', $project, ['run_id' => $run->id, 'revision' => $feedback !== null]);
        WriteScriptJob::dispatch($run->id)->afterCommit();

        return $project->fresh();
    }

    public function executeScript(AiRun $run): void
    {
        $run = AiRun::withoutGlobalScopes()->find($run->id);
        if (! $run || $run->status !== 'queued') {
            return;
        }
        $project = VideoProject::withoutGlobalScopes()->findOrFail($run->video_project_id);
        $agent = Agent::withoutGlobalScopes()->with('provider')->find($run->agent_id);
        $run->update(['status' => 'running', 'started_at' => now()]);
        $response = null;

        try {
            if (! $agent || ! $agent->isUsable()) {
                throw new ProviderException('Agent Biên kịch hoặc Provider của nó đã bị tắt.', 'AGENT_UNAVAILABLE');
            }
            $campaign = $project->campaign_id ? Campaign::withoutGlobalScopes()->find($project->campaign_id) : null;
            $request = new GenerateRequest(
                model: $run->model,
                system: ScriptPrompt::system($agent),
                prompt: ScriptPrompt::prompt($project, $campaign, $run->input_summary['feedback'] ?? null),
                maxTokens: config('ai.max_output_tokens'),
                task: 'video_script',
            );
            $response = $this->providers->generate($run, $agent->provider, $request);
            $script = ScriptNormalizer::fitDuration(ScriptNormalizer::fromText($response->text), (int) $project->duration_seconds);
        } catch (\Throwable $e) {
            if (! $e instanceof ProviderException) {
                report($e);
                $e = new ProviderException('Lỗi hệ thống khi viết kịch bản.', 'INTERNAL_ERROR');
            }
            $this->failScript($run, $project, $e, $response);

            return;
        }

        $render = false;
        DB::transaction(function () use ($run, $project, $response, $script, &$render) {
            $run->refresh();
            if ($run->status === 'cancelled') {
                $run->update(ProviderManager::usageFields($run, $response));

                return;
            }
            $run->update([
                'status' => 'succeeded', 'finished_at' => now(), 'output' => $response->text,
                'input_tokens' => $response->inputTokens, 'output_tokens' => $response->outputTokens,
                'estimated_cost' => ProviderManager::estimateCost($run->model, $response->inputTokens, $response->outputTokens),
            ]);
            $this->applyScript($project, $script, 'ai');
            $project->update(['status' => 'script_ready', 'last_error' => null]);
            $render = $project->auto_render;
        });

        if ($render) {
            $this->beginRender($project->fresh());
        }
    }

    private function failScript(AiRun $run, VideoProject $project, ProviderException $e, ?\App\Services\Ai\GenerateResponse $response = null): void
    {
        DB::transaction(function () use ($run, $project, $e, $response) {
            $run->update([
                'status' => $e->errorCode === 'CONNECTION_ERROR' ? 'timeout' : 'failed',
                'finished_at' => now(), 'error_code' => $e->errorCode,
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
            ] + ProviderManager::usageFields($run, $response));
            $project->update([
                'status' => $project->script ? 'script_ready' : 'failed',
                'last_error' => 'Viết kịch bản thất bại: '.$e->getMessage(),
            ]);
        });
    }

    /** Lần viết kịch bản bị gián đoạn (worker dừng giữa chừng) → đánh dấu lỗi để người dùng bấm viết lại. */
    public function abandonScriptRun(AiRun $run, string $message): void
    {
        $project = VideoProject::withoutGlobalScopes()->find($run->video_project_id);
        if ($project) {
            $this->failScript($run, $project, new ProviderException($message, 'INTERRUPTED'));
            Notifier::video($project, 'video_script_failed', 'Viết kịch bản bị gián đoạn: '.$project->title, $message, '⚠️');
        }
    }

    /**
     * Video kẹt ở "đang làm phim" / "đang đăng" quá lâu (worker / máy chủ dừng giữa chừng).
     * Làm phim: trả về "kịch bản sẵn sàng", các cảnh đã làm xong được giữ để không tốn tiền lại.
     * Đăng: KHÔNG tự đăng lại (có thể đã lên fanpage) → "đăng thất bại" để người dùng kiểm tra rồi mới thử lại.
     *
     * @return array{render: int, publish: int}
     */
    public function recoverStale(int $minutes): array
    {
        $before = now()->subMinutes($minutes);
        $render = 0;
        VideoProject::withoutGlobalScopes()->where('status', 'rendering')->where('updated_at', '<', $before)
            ->each(function (VideoProject $p) use (&$render) {
                $this->failRender($p, 'Làm phim bị gián đoạn (máy chủ hoặc hàng đợi dừng giữa chừng). Bấm "Làm lại phim": các cảnh đã làm xong được giữ lại, không tính tiền lại.');
                $render++;
            });
        $publish = 0;
        VideoProject::withoutGlobalScopes()->where('status', 'publishing')->where('updated_at', '<', $before)
            ->each(function (VideoProject $p) use (&$publish) {
                $msg = 'Đăng fanpage bị gián đoạn, chưa rõ video đã lên fanpage hay chưa. Hãy kiểm tra fanpage trước khi bấm đăng lại để tránh đăng trùng.';
                $p->update(['status' => 'publish_failed', 'last_error' => $msg]);
                AuditLogger::log('video.publish_interrupted', $p);
                Notifier::video($p, 'video_publish_failed', 'Đăng fanpage bị gián đoạn: '.$p->title, $msg, '⚠️');
                $publish++;
            });

        return ['render' => $render, 'publish' => $publish];
    }

    /** Người dùng sửa kịch bản/caption → phiên bản mới. Sửa cảnh quay thì phải làm lại phim. */
    public function saveHumanScript(VideoProject $project, User $user, array $content, ?string $note = null): VideoProject
    {
        if (! $project->isEditable()) {
            throw new BusinessRuleException('Chỉ sửa được kịch bản khi video chưa được duyệt đăng.', 'VIDEO_NOT_EDITABLE', 409);
        }
        $script = ScriptNormalizer::normalize($content);
        $scenesChanged = $script['scenes'] !== ($project->script['scenes'] ?? null);

        DB::transaction(function () use ($project, $user, $script, $scenesChanged, $note) {
            $this->applyScript($project, $script, 'human', resetVideo: $scenesChanged);
            $approval = $project->latestApproval();

            if ($scenesChanged && $project->status === 'pending_approval') {
                // Video cũ không còn khớp kịch bản: rút khỏi hàng chờ duyệt, cần làm lại phim.
                $project->update(['status' => 'changes_requested']);
                $approval?->update(['status' => 'changes_requested']);
            }
            if ($approval && in_array($approval->status, ['pending', 'changes_requested'], true)) {
                if ($approval->status === 'pending') {
                    $approval->update(['subject_version' => $project->script_version]);
                }
                $approval->events()->create([
                    'actor_id' => $user->id, 'action' => 'edited', 'subject_version' => $project->script_version,
                    'comment' => trim(($note ?: 'Chỉnh sửa kịch bản/caption').($scenesChanged ? ' — cảnh quay thay đổi, cần làm lại phim.' : '')),
                ]);
            }
            AuditLogger::log('video.script_edited', $project, ['version' => $project->script_version, 'scenes_changed' => $scenesChanged]);
        });

        return $project->fresh();
    }

    // ───────────────────────── 2. Làm phim ─────────────────────────

    public function startRender(VideoProject $project, User $user): VideoProject
    {
        if (! $project->canRender()) {
            throw new BusinessRuleException('Chỉ làm phim được khi đã có kịch bản và video chưa gửi duyệt.', 'VIDEO_CANNOT_RENDER', 409);
        }
        AiBudget::assertCanSpend($project->organization_id, $this->estimateRenderCost($project));
        $this->beginRender($project);
        AuditLogger::log('video.render_requested', $project);

        return $project->fresh();
    }

    private function beginRender(VideoProject $project): void
    {
        $agent = Agent::withoutGlobalScopes()->where('organization_id', $project->organization_id)
            ->where('code', config('studio.video_agent_code'))->first();
        if ($agent && ! $agent->enabled) {
            $project->update(['last_error' => 'Agent Đạo diễn phim AI đang tắt, chưa thể làm phim.']);

            return;
        }
        if ($reason = AiBudget::blockReason($project->organization_id, $this->estimateRenderCost($project))) {
            $project->update(['last_error' => 'Chưa làm phim: '.$reason]);

            return;
        }

        $project->update([
            'status' => 'rendering', 'video_provider' => config('studio.video.driver'), 'video_job_ref' => null,
            'video_url' => null, 'video_is_mock' => false, 'rendered_at' => null,
            'render_attempts' => 0, 'render_started_at' => now(), 'last_error' => null,
        ]);
        RenderVideoJob::dispatch($project->id)->afterCommit();
    }

    /** Chi phí làm phim ước tính (USD) theo dịch vụ đang cấu hình; Mock = 0. */
    public function estimateRenderCost(VideoProject $project): float
    {
        if (config('studio.video.driver') !== 'gemini') {
            return 0.0;
        }
        $seconds = array_sum(array_map(fn ($s) => GeminiVideoGenerator::clipSeconds($s['duration_seconds'] ?? 8), $project->script['scenes'] ?? []));

        return round($seconds * GeminiVideoGenerator::ratePerSecond(config('studio.video.gemini.resolution')), 4);
    }

    /** Gọi từ RenderVideoJob: gửi job / kiểm tra tiến độ. Trả về true nếu cần kiểm tra lại. */
    public function pollRender(int $projectId): bool
    {
        $project = VideoProject::withoutGlobalScopes()->find($projectId);
        if (! $project || $project->status !== 'rendering') {
            return false;
        }

        try {
            // Dùng đúng dịch vụ đã ghi lúc bấm "Làm phim" (worker có thể còn giữ cấu hình .env cũ)
            $generator = $this->videoGenerator($project->video_provider);
            if (! $project->video_job_ref) {
                $project->update(['video_job_ref' => $generator->submit($project)]);
            }
            $result = $generator->check($project, $project->video_job_ref);
        } catch (\Throwable $e) {
            if (! $e instanceof ProviderException) {
                report($e);
            }
            $this->failRender($project, $e instanceof ProviderException ? $e->getMessage() : 'Lỗi hệ thống khi làm phim.');

            return false;
        }

        if ($result->status === 'processing') {
            $project->increment('render_attempts');
            // Giới hạn lượt chờ tính theo số cảnh (dịch vụ làm theo cảnh cần nhiều lượt hơn video 1 cảnh)
            $maxPolls = config('studio.video.max_polls', 120) * max(1, count($project->script['scenes'] ?? []));
            if ($project->render_attempts >= $maxPolls) {
                $this->failRender($project, 'Quá thời gian chờ dịch vụ làm phim.');

                return false;
            }

            return true;
        }

        if ($result->status === 'failed') {
            $this->failRender($project, $result->error ?? 'Dịch vụ làm phim báo lỗi.');

            return false;
        }

        $this->completeRender($project, $result->url, $result->isMock);

        return false;
    }

    /** Video đã có (AI làm xong hoặc ghép clip tự upload) → chờ duyệt. */
    private function completeRender(VideoProject $project, ?string $url, bool $isMock): void
    {
        DB::transaction(function () use ($project, $url, $isMock) {
            $project->update([
                'video_url' => $url, 'video_is_mock' => $isMock,
                'rendered_at' => now(), 'status' => 'pending_approval', 'last_error' => null,
            ]);
            if ($project->video_cost_usd !== null) {
                AuditLogger::log('video.rendered', $project, ['provider' => $project->video_provider, 'cost_usd' => (float) $project->video_cost_usd]);
            }
            $this->submitForApproval($project);
            Notifier::video($project, 'video_rendered', 'Video đã làm xong: '.$project->title, 'Phim đã dựng xong và được gửi tới người phê duyệt.', '🎬');
        });
    }

    // ───────────────────────── 2b. Clip tự làm (upload) ─────────────────────────

    /**
     * Gắn clip tự làm (Google Flow, CapCut, quay điện thoại…) vào 1 cảnh: file mới được lưu vào thư viện,
     * hoặc chọn video có sẵn trong thư viện. Cảnh đã có clip (kể cả do AI làm) được giữ lại.
     */
    public function attachClip(VideoProject $project, User $user, int $index, UploadedFile|MediaAsset $source): VideoProject
    {
        if (! $project->canRender()) {
            throw new BusinessRuleException('Chỉ thêm clip khi đã có kịch bản và video chưa gửi duyệt (hoặc đang cần chỉnh sửa).', 'VIDEO_CANNOT_RENDER', 409);
        }
        $scenes = $project->script['scenes'] ?? [];
        if (! isset($scenes[$index])) {
            throw new BusinessRuleException('Cảnh không tồn tại trong kịch bản hiện tại.', 'SCENE_NOT_FOUND', 404);
        }
        $asset = $source instanceof UploadedFile
            ? app(MediaService::class)->store($source, $user, ['title' => 'Cảnh '.($index + 1).' – '.$project->title, 'campaign_id' => $project->campaign_id], 'video')
            : $source;
        if ($asset->kind !== 'video' || ! $asset->exists()) {
            throw new BusinessRuleException('File được chọn không phải video hoặc không còn trong thư viện.', 'MEDIA_TYPE_NOT_ALLOWED', 422);
        }

        $state = $this->manualState($project);
        $ext = strtolower(pathinfo($asset->path, PATHINFO_EXTENSION)) ?: 'mp4';
        $path = sprintf('%s/scene-%02d-own.%s', VideoStorage::dir($project->id, $state['version']), $index + 1, $ext);
        $stream = Storage::disk($asset->disk)->readStream($asset->path);
        VideoStorage::put($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
        $seconds = (int) round($asset->duration ?: ($scenes[$index]['duration_seconds'] ?? 5));
        $state['clips'][$index] = [
            'status' => 'done', 'seconds' => max(1, $seconds), 'path' => $path, 'source' => 'upload', 'media_id' => $asset->id,
            'url' => VideoStorage::url($path).'?v='.time(), 'bytes' => $asset->size,
        ];
        $project->update(['video_clips' => $state, 'last_error' => null]);
        AuditLogger::log('video.clip_attached', $project, ['scene' => $index + 1, 'media_id' => $asset->id]);

        return $project->fresh();
    }

    /** Đủ clip cho mọi cảnh → ghép (ffmpeg) và gửi duyệt. Không tốn phí AI. */
    public function finishClips(VideoProject $project, User $user): VideoProject
    {
        if (! $project->canRender()) {
            throw new BusinessRuleException('Video không ở trạng thái ghép clip được.', 'VIDEO_CANNOT_RENDER', 409);
        }
        $state = $project->video_clips;
        if (($state['provider'] ?? null) !== 'manual' || ($state['version'] ?? null) !== $project->script_version) {
            throw new BusinessRuleException('Chưa có clip nào được upload cho kịch bản hiện tại.', 'NO_CLIPS', 422);
        }
        $missing = collect($state['clips'])->reject(fn ($c) => ($c['status'] ?? '') === 'done')->keys()->map(fn ($i) => $i + 1);
        if ($missing->isNotEmpty()) {
            throw new BusinessRuleException('Còn thiếu clip cho cảnh: '.$missing->implode(', ').'.', 'CLIPS_MISSING', 422);
        }

        [$state['merged_url'], $state['merge_note']] = ClipMerger::normalizeAndMerge($project, $state);
        $state['completed'] = true;
        $project->update([
            'video_clips' => $state, 'video_provider' => 'manual', 'video_job_ref' => null,
            'video_cost_usd' => $state['cost_usd'] ?? 0, 'render_started_at' => now(), 'render_attempts' => 0,
        ]);
        AuditLogger::log('video.clips_merged', $project, ['clips' => count($state['clips']), 'merged' => (bool) $state['merged_url']]);
        $this->completeRender($project, $state['merged_url'], false);

        return $project->fresh();
    }

    /** Trạng thái clip của bản kịch bản hiện tại; giữ các cảnh đã xong (kể cả cảnh AI đã làm). */
    private function manualState(VideoProject $project): array
    {
        $scenes = $project->script['scenes'] ?? [];
        $state = $project->video_clips;
        $same = is_array($state) && ($state['version'] ?? null) === $project->script_version && count($state['clips'] ?? []) === count($scenes);
        $clips = [];
        foreach ($scenes as $i => $scene) {
            $old = $same ? ($state['clips'][$i] ?? null) : null;
            $clips[$i] = ($old && ($old['status'] ?? '') === 'done') ? $old : ['status' => 'pending', 'seconds' => (int) ($scene['duration_seconds'] ?? 5)];
        }

        return [
            'provider' => 'manual', 'model' => null, 'resolution' => '720p', 'version' => $project->script_version,
            'estimate_usd' => 0, 'cost_usd' => $same ? (float) ($state['cost_usd'] ?? 0) : 0,
            'completed' => false, 'merged_url' => null, 'merge_note' => null, 'clips' => $clips,
        ];
    }

    private function failRender(VideoProject $project, string $message): void
    {
        $project->update(['status' => 'script_ready', 'last_error' => 'Làm phim thất bại: '.mb_substr($message, 0, 900)]);
        AuditLogger::log('video.render_failed', $project, ['message' => $message]);
        Notifier::video($project, 'video_render_failed', 'Làm phim thất bại: '.$project->title, mb_substr($message, 0, 300), '⚠️');
    }

    public function videoGenerator(?string $driver = null): VideoGenerator
    {
        $driver = $driver ?: config('studio.video.driver');
        $class = config("studio.video.drivers.{$driver}");
        if (! $class) {
            throw new ProviderException("Dịch vụ làm phim chưa được hỗ trợ: {$driver}", 'UNSUPPORTED_VIDEO_PROVIDER');
        }

        return app($class);
    }

    // ───────────────────────── 3. Phê duyệt ─────────────────────────

    private function submitForApproval(VideoProject $project): void
    {
        $approval = $project->latestApproval();
        if ($approval && in_array($approval->status, ['pending', 'changes_requested'], true)) {
            $approval->update(['status' => 'pending', 'subject_version' => $project->script_version]);
            $approval->events()->create(['action' => 'resubmitted', 'subject_version' => $project->script_version]);
            Notifier::approvalRequested($approval);

            return;
        }

        $approval = Approval::withoutGlobalScopes()->create([
            'organization_id' => $project->organization_id,
            'subject_type' => $project->getMorphClass(),
            'subject_id' => $project->id,
            'subject_version' => $project->script_version,
            'status' => 'pending',
            'requested_by' => $project->requested_by,
        ]);
        $approval->events()->create(['actor_id' => $project->requested_by, 'action' => 'submitted', 'subject_version' => $project->script_version]);
        Notifier::approvalRequested($approval);
    }

    public function approve(Approval $approval, User $user, ?string $comment): Approval
    {
        DB::transaction(function () use ($approval, $user, $comment) {
            /** @var VideoProject $project */
            $project = VideoProject::lockForUpdate()->findOrFail($approval->subject_id);
            $approval->refresh();
            if ($approval->status !== 'pending' || $project->status !== 'pending_approval') {
                throw new BusinessRuleException('Video không ở trạng thái chờ duyệt.', 'APPROVAL_NOT_PENDING', 409);
            }
            $this->assertPublishable($project);

            $approval->update(['status' => 'approved', 'decided_by' => $user->id, 'decided_at' => now()]);
            $approval->events()->create([
                'actor_id' => $user->id, 'action' => 'approved', 'subject_version' => $approval->subject_version, 'comment' => $comment,
            ]);
            AuditLogger::log('approval.approved', $approval, ['video_project_id' => $project->id, 'version' => $approval->subject_version]);
            if ($project->scheduled_at && $project->scheduled_at->isFuture()) {
                // Hẹn giờ: chờ lệnh studio:publish-scheduled (chạy mỗi phút) đăng đúng giờ
                $project->update(['status' => 'scheduled', 'last_error' => null]);
                AuditLogger::log('video.scheduled', $project, ['scheduled_at' => $project->scheduled_at->toIso8601String()]);
            } else {
                $project->update(['status' => 'publishing', 'last_error' => null]);
                PublishVideoJob::dispatch($project->id)->afterCommit();
            }
        });

        return $approval->fresh();
    }

    public function reject(Approval $approval, User $user, string $comment): Approval
    {
        DB::transaction(function () use ($approval, $user, $comment) {
            $approval->update(['status' => 'rejected', 'decided_by' => $user->id, 'decided_at' => now()]);
            $approval->events()->create([
                'actor_id' => $user->id, 'action' => 'rejected', 'subject_version' => $approval->subject_version, 'comment' => $comment,
            ]);
            $approval->subject->update(['status' => 'rejected']);
            AuditLogger::log('approval.rejected', $approval, ['reason' => $comment]);
        });

        return $approval->fresh();
    }

    /** Không tự chạy lại AI / làm lại phim (tốn phí): người dùng chọn sửa tay hoặc nhờ AI viết lại. */
    public function requestChanges(Approval $approval, User $user, string $comment): Approval
    {
        DB::transaction(function () use ($approval, $user, $comment) {
            $approval->update(['status' => 'changes_requested']);
            $approval->events()->create([
                'actor_id' => $user->id, 'action' => 'changes_requested', 'subject_version' => $approval->subject_version, 'comment' => $comment,
            ]);
            $approval->subject->update(['status' => 'changes_requested']);
            AuditLogger::log('approval.changes_requested', $approval);
        });

        return $approval->fresh();
    }

    private function assertPublishable(VideoProject $project): void
    {
        $account = $project->social_account_id ? SocialAccount::withoutGlobalScopes()->find($project->social_account_id) : null;
        if (! $account || ! $account->isUsable()) {
            throw new BusinessRuleException('Video chưa chọn fanpage hoặc fanpage đang tắt/thiếu token. Hãy chọn fanpage trước khi duyệt.', 'FANPAGE_UNAVAILABLE', 422);
        }
        if (($account->isLive() || $account->isManual()) && $project->video_is_mock) {
            throw new BusinessRuleException('Fanpage "'.$account->name.'" đăng ra thật nhưng video chỉ là bản mô phỏng (Mock). Hãy cấu hình dịch vụ làm phim thật hoặc chọn fanpage giả lập.', 'VIDEO_NOT_AVAILABLE', 422);
        }
        if ($account->isLive() && ! $project->video_url) {
            throw new BusinessRuleException('Video gồm nhiều cảnh nhưng chưa được ghép thành 1 file (cần cài ffmpeg rồi bấm "Làm lại phim"). Facebook chỉ nhận 1 file video.', 'VIDEO_NOT_MERGED', 422);
        }
    }

    // ───────────────────────── 4. Đăng fanpage ─────────────────────────

    public function executePublish(int $projectId): void
    {
        $project = VideoProject::withoutGlobalScopes()->find($projectId);
        if (! $project || $project->status !== 'publishing') {
            return;
        }
        if ($project->post_id) { // idempotent: không bao giờ đăng 2 lần
            $project->update(['status' => 'published']);

            return;
        }

        $account = SocialAccount::withoutGlobalScopes()->find($project->social_account_id);
        if ($account?->enabled && $account->isManual()) {
            $project->update(['status' => 'awaiting_manual', 'last_error' => null]);
            Notifier::video($project, 'video_awaiting_manual', 'Đến lượt đăng tay: '.$project->title, 'Mở video để tải file và copy caption lên fanpage "'.$account->name.'", rồi đánh dấu đã đăng.', '✋');

            return;
        }
        try {
            if (! $account || ! $account->isUsable()) {
                throw new ProviderException('Fanpage không khả dụng (đã tắt hoặc thiếu token).', 'FANPAGE_UNAVAILABLE');
            }
            $result = $this->publisherFor($account)->publish($account, $project);
        } catch (\Throwable $e) {
            if (! $e instanceof ProviderException) {
                report($e);
                $e = new ProviderException('Lỗi hệ thống khi đăng fanpage.', 'INTERNAL_ERROR');
            }
            $project->update(['status' => 'publish_failed', 'last_error' => 'Đăng fanpage thất bại: '.$e->getMessage()]);
            AuditLogger::log('video.publish_failed', $project, ['code' => $e->errorCode]);
            Notifier::video($project, 'video_publish_failed', 'Đăng fanpage thất bại: '.$project->title, $e->getMessage(), '⚠️');

            return;
        }

        $project->update([
            'status' => 'published', 'post_id' => $result->postId, 'post_url' => $result->url,
            'published_at' => now(), 'last_error' => null,
        ]);
        AuditLogger::log('video.published', $project, ['post_id' => $result->postId, 'fanpage' => $account->name, 'mode' => $account->mode]);
        Notifier::video($project, 'video_published', 'Đã đăng fanpage: '.$project->title, 'Video đã lên fanpage "'.$account->name.'"'.($account->isLive() ? '.' : ' (giả lập).'), '📣');
        // Mốc số liệu ban đầu; sau đó lệnh metrics:sync cập nhật mỗi giờ. Lỗi lấy số liệu không ảnh hưởng việc đăng.
        rescue(fn () => app(\App\Services\Marketing\PostMetricsService::class)->sync($project->fresh()), report: false);
    }

    /**
     * Đặt / đổi giờ đăng ($at = null: bỏ hẹn giờ), hoặc đăng ngay video đã duyệt đang chờ giờ ($publishNow).
     * Video đã duyệt mà đặt giờ đã qua → không cho, tránh đăng ngoài ý muốn.
     */
    public function schedule(VideoProject $project, User $user, ?\DateTimeInterface $at, bool $publishNow = false): VideoProject
    {
        if ($publishNow) {
            if ($project->status !== 'scheduled') {
                throw new BusinessRuleException('Chỉ đăng ngay được video đã duyệt và đang chờ giờ đăng.', 'VIDEO_NOT_SCHEDULED', 409);
            }
            $this->assertPublishable($project);
            $project->update(['status' => 'publishing', 'scheduled_at' => now(), 'last_error' => null]);
            AuditLogger::log('video.publish_now', $project);
            PublishVideoJob::dispatch($project->id)->afterCommit();

            return $project->fresh();
        }
        if (in_array($project->status, ['publishing', 'awaiting_manual', 'published', 'rejected'], true)) {
            throw new BusinessRuleException('Video đã đăng / đang đăng / bị từ chối nên không đổi giờ được.', 'VIDEO_SCHEDULE_LOCKED', 409);
        }
        if ($at !== null && $at <= now()) {
            throw new BusinessRuleException('Giờ đăng phải ở tương lai.', 'SCHEDULE_IN_PAST', 422);
        }
        if ($project->status === 'scheduled' && $at === null) {
            throw new BusinessRuleException('Video đã duyệt: hãy chọn giờ mới hoặc bấm "Đăng ngay".', 'SCHEDULE_REQUIRED', 422);
        }
        $project->update(['scheduled_at' => $at]);
        AuditLogger::log('video.schedule_changed', $project, ['scheduled_at' => $at?->format(DATE_ATOM)]);

        return $project->fresh();
    }

    /** Lệnh chạy mỗi phút: đăng các video đã duyệt tới giờ hẹn. Trả về số video được đưa vào hàng đợi đăng. */
    public function publishDue(): int
    {
        $count = 0;
        VideoProject::withoutGlobalScopes()->where('status', 'scheduled')->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')->limit(50)->get()
            ->each(function (VideoProject $project) use (&$count) {
                $claimed = VideoProject::withoutGlobalScopes()->whereKey($project->id)->where('status', 'scheduled')
                    ->update(['status' => 'publishing', 'last_error' => null]); // khóa lạc quan: không đăng 2 lần
                if (! $claimed) {
                    return;
                }
                try {
                    $this->assertPublishable($project);
                } catch (BusinessRuleException $e) {
                    $project->forceFill(['status' => 'publish_failed', 'last_error' => 'Đăng theo lịch thất bại: '.$e->getMessage()])->save();
                    AuditLogger::log('video.publish_failed', $project, ['code' => $e->errorCode, 'scheduled' => true]);
                    Notifier::video($project, 'video_publish_failed', 'Đăng theo lịch thất bại: '.$project->title, $e->getMessage(), '⚠️');

                    return;
                }
                PublishVideoJob::dispatch($project->id);
                $count++;
            });

        return $count;
    }

    public function retryPublish(VideoProject $project, User $user): VideoProject
    {
        if ($project->status !== 'publish_failed') {
            throw new BusinessRuleException('Chỉ thử đăng lại được video đăng thất bại.', 'VIDEO_NOT_FAILED', 409);
        }
        $this->assertPublishable($project);
        $project->update(['status' => 'publishing', 'last_error' => null]);
        AuditLogger::log('video.publish_retried', $project);
        PublishVideoJob::dispatch($project->id)->afterCommit();

        return $project->fresh();
    }

    public function publisherFor(SocialAccount $account): Publisher
    {
        return $account->isLive() ? app(FacebookPublisher::class) : app(MockPublisher::class);
    }

    public function testAccount(SocialAccount $account): array
    {
        try {
            $message = $account->isManual()
                ? 'Chế độ đăng tay: không kết nối Facebook, bạn tự đăng bài đã duyệt.'
                : $this->publisherFor($account)->healthCheck($account);
            $ok = true;
        } catch (ProviderException $e) {
            $message = $e->getMessage();
            $ok = false;
        }
        $account->forceFill([
            'last_checked_at' => now(), 'last_check_status' => $ok ? 'ok' : 'failed',
            'last_check_message' => mb_substr($message, 0, 500),
        ])->save();
        AuditLogger::log('fanpage.tested', $account, ['ok' => $ok]);

        return ['ok' => $ok, 'message' => $message];
    }

    // ───────────────────────── tiện ích ─────────────────────────

    private function applyScript(VideoProject $project, array $script, string $source, bool $resetVideo = true): void
    {
        $data = [
            'script' => collect($script)->except(['caption', 'hashtags'])->all(),
            'caption' => $script['caption'],
            'hashtags' => $script['hashtags'],
            'script_version' => $project->script_version + 1,
            'script_source' => $source,
        ];
        if ($resetVideo) {
            $data += ['video_url' => null, 'video_is_mock' => false, 'video_job_ref' => null, 'rendered_at' => null];
        }
        $project->update($data);
    }

    private function agent(int $organizationId, string $configKey, string $label): Agent
    {
        $code = config("studio.{$configKey}");
        $agent = Agent::withoutGlobalScopes()->with('provider')
            ->where('organization_id', $organizationId)->where('code', $code)->first();
        if (! $agent || ! $agent->isUsable()) {
            throw new BusinessRuleException("{$label} chưa sẵn sàng: cần bật Agent \"{$code}\" và Provider của nó.", 'AGENT_UNAVAILABLE');
        }

        return $agent;
    }
}
