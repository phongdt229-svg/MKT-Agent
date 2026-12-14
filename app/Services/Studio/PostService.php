<?php

namespace App\Services\Studio;

use App\Exceptions\BusinessRuleException;
use App\Jobs\PublishPostJob;
use App\Jobs\WriteCaptionsJob;
use App\Models\Agent;
use App\Models\AiRun;
use App\Models\Approval;
use App\Models\Campaign;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\User;
use App\Services\Ai\AiManagerService;
use App\Services\Ai\GenerateRequest;
use App\Services\Ai\ProviderException;
use App\Services\Ai\ProviderManager;
use App\Services\AuditLogger;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;

/**
 * Bài đăng fanpage dạng chữ / 1 ảnh / album:
 *  1. (tuỳ chọn) AI viết 3 phiên bản caption  (WriteCaptionsJob) → người chọn & sửa
 *  2. Gửi duyệt → người khác phê duyệt         (ApprovalService → approve/reject/requestChanges)
 *  3. Đăng ngay hoặc theo giờ hẹn              (PublishPostJob, lệnh studio:publish-scheduled)
 * Không có bước nào đăng ra bên ngoài khi chưa được duyệt.
 */
class PostService
{
    public function __construct(private ProviderManager $providers, private AiManagerService $aiManager, private StudioService $studio) {}

    public function create(User $user, array $data): SocialPost
    {
        $post = SocialPost::create([
            'organization_id' => $user->organization_id,
            'created_by' => $user->id,
            'title' => $data['title'],
            'type' => $data['type'],
            'brief' => $data['brief'] ?? null,
            'message' => $data['message'] ?? null,
            'hashtags' => $data['hashtags'] ?? [],
            'media_ids' => $this->cleanMedia($data['media_ids'] ?? []),
            'campaign_id' => $data['campaign_id'] ?? null,
            'social_account_id' => $data['social_account_id'] ?? null,
            'scheduled_at' => $data['scheduled_at'] ?? null,
        ]);
        AuditLogger::log('post.created', $post, ['type' => $post->type]);

        return $post;
    }

    /** Sửa nội dung. Bài đang chờ duyệt bị rút về nháp (phải gửi duyệt lại). */
    public function update(SocialPost $post, User $user, array $data): SocialPost
    {
        if (! $post->isEditable()) {
            throw new BusinessRuleException('Chỉ sửa được bài chưa được duyệt đăng.', 'POST_NOT_EDITABLE', 409);
        }
        DB::transaction(function () use ($post, $user, $data) {
            $wasPending = $post->status === 'pending_approval';
            $post->fill([
                'title' => $data['title'] ?? $post->title,
                'type' => $data['type'] ?? $post->type,
                'brief' => array_key_exists('brief', $data) ? $data['brief'] : $post->brief,
                'message' => $data['message'] ?? $post->message,
                'hashtags' => $data['hashtags'] ?? $post->hashtags,
                'media_ids' => array_key_exists('media_ids', $data) ? $this->cleanMedia($data['media_ids']) : $post->media_ids,
                'campaign_id' => array_key_exists('campaign_id', $data) ? $data['campaign_id'] : $post->campaign_id,
                'social_account_id' => array_key_exists('social_account_id', $data) ? $data['social_account_id'] : $post->social_account_id,
            ]);
            $contentChanged = $post->isDirty(['message', 'hashtags', 'media_ids', 'type']);
            if ($contentChanged) {
                $post->version++;
            }
            if ($wasPending && $contentChanged) {
                $post->status = 'draft';
                $approval = $post->latestApproval();
                if ($approval?->status === 'pending') {
                    $approval->update(['status' => 'changes_requested']);
                    $approval->events()->create(['actor_id' => $user->id, 'action' => 'edited', 'subject_version' => $post->version, 'comment' => 'Sửa nội dung khi đang chờ duyệt — cần gửi duyệt lại.']);
                }
            }
            $post->save();
            AuditLogger::log('post.updated', $post, ['version' => $post->version]);
        });

        return $post->fresh();
    }

    // ───────────── AI viết caption ─────────────

    public function requestCaptions(SocialPost $post, User $user): SocialPost
    {
        if (! $post->isEditable()) {
            throw new BusinessRuleException('Bài đã được duyệt / đã đăng, không viết lại caption được.', 'POST_NOT_EDITABLE', 409);
        }
        if ($post->ai_status === 'running') {
            throw new BusinessRuleException('AI đang viết caption cho bài này, vui lòng chờ.', 'POST_BUSY', 409);
        }
        $this->aiManager->assertWithinLimits($user);
        $agent = $this->agent($post->organization_id);

        $run = DB::transaction(function () use ($post, $user, $agent) {
            $post->update(['ai_status' => 'running', 'last_error' => null]);

            return AiRun::create([
                'organization_id' => $post->organization_id,
                'type' => 'post_caption',
                'campaign_id' => $post->campaign_id,
                'social_post_id' => $post->id,
                'agent_id' => $agent->id,
                'agent_version' => $agent->version,
                'provider_id' => $agent->provider_id,
                'model' => $agent->effectiveModel(),
                'input_summary' => array_filter(['title' => $post->title, 'type' => $post->type, 'brief' => mb_substr((string) $post->brief, 0, 500)]),
                'status' => 'queued',
                'requested_by' => $user->id,
            ]);
        });
        AuditLogger::log('post.captions_requested', $post, ['run_id' => $run->id]);
        WriteCaptionsJob::dispatch($run->id)->afterCommit();

        return $post->fresh();
    }

    public function executeCaptions(int $runId): void
    {
        $run = AiRun::withoutGlobalScopes()->find($runId);
        if (! $run || $run->status !== 'queued') {
            return;
        }
        $post = SocialPost::withoutGlobalScopes()->findOrFail($run->social_post_id);
        $agent = Agent::withoutGlobalScopes()->with('provider')->find($run->agent_id);
        $run->update(['status' => 'running', 'started_at' => now()]);
        $response = null;

        try {
            if (! $agent || ! $agent->isUsable()) {
                throw new ProviderException('Agent viết nội dung hoặc Provider của nó đã bị tắt.', 'AGENT_UNAVAILABLE');
            }
            $campaign = $post->campaign_id ? Campaign::withoutGlobalScopes()->find($post->campaign_id) : null;
            $response = $this->providers->generate($run, $agent->provider, new GenerateRequest(
                model: $run->model,
                system: CaptionPrompt::system($agent),
                prompt: CaptionPrompt::prompt($post, $campaign),
                maxTokens: config('ai.max_output_tokens'),
                task: 'post_caption',
            ));
            $variants = CaptionPrompt::parse($response->text);
        } catch (\Throwable $e) {
            if (! $e instanceof ProviderException) {
                report($e);
                $e = new ProviderException('Lỗi hệ thống khi viết caption.', 'INTERNAL_ERROR');
            }
            $this->failCaptions($run, $post, $e, $response);

            return;
        }

        DB::transaction(function () use ($run, $post, $response, $variants) {
            $run->update([
                'status' => 'succeeded', 'finished_at' => now(), 'output' => $response->text,
                'input_tokens' => $response->inputTokens, 'output_tokens' => $response->outputTokens,
                'estimated_cost' => ProviderManager::estimateCost($run->model, $response->inputTokens, $response->outputTokens),
            ]);
            $fill = ['variants' => $variants, 'ai_status' => null, 'last_error' => null];
            if (trim((string) $post->message) === '' && $post->isEditable()) { // bài trống: điền sẵn phiên bản 1
                $fill += ['message' => $variants[0]['message'], 'hashtags' => $variants[0]['hashtags']];
            }
            $post->update($fill);
        });
    }

    private function failCaptions(AiRun $run, SocialPost $post, ProviderException $e, ?\App\Services\Ai\GenerateResponse $response = null): void
    {
        DB::transaction(function () use ($run, $post, $e, $response) {
            $run->update([
                'status' => $e->errorCode === 'CONNECTION_ERROR' ? 'timeout' : 'failed',
                'finished_at' => now(), 'error_code' => $e->errorCode, 'error_message' => mb_substr($e->getMessage(), 0, 1000),
            ] + ProviderManager::usageFields($run, $response));
            $post->update(['ai_status' => 'failed', 'last_error' => 'AI viết caption thất bại: '.$e->getMessage()]);
        });
    }

    /** AI viết caption bị gián đoạn (worker dừng giữa chừng). */
    public function abandonRun(AiRun $run, string $message): void
    {
        if ($post = SocialPost::withoutGlobalScopes()->find($run->social_post_id)) {
            $this->failCaptions($run, $post, new ProviderException($message, 'INTERRUPTED'));
        }
    }

    /** Bài kẹt ở "đang đăng" quá lâu: không tự đăng lại (có thể đã lên fanpage) → "đăng thất bại" để người dùng kiểm tra. */
    public function recoverStalePublishing(int $minutes): int
    {
        $n = 0;
        SocialPost::withoutGlobalScopes()->where('status', 'publishing')->where('updated_at', '<', now()->subMinutes($minutes))
            ->each(function (SocialPost $post) use (&$n) {
                $post->update(['status' => 'publish_failed', 'last_error' => 'Đăng fanpage bị gián đoạn, chưa rõ bài đã lên fanpage hay chưa. Hãy kiểm tra fanpage trước khi đăng lại để tránh đăng trùng.']);
                \App\Services\AuditLogger::log('post.publish_interrupted', $post);
                $n++;
            });

        return $n;
    }

    public function useVariant(SocialPost $post, User $user, int $index): SocialPost
    {
        $variant = $post->variants[$index] ?? null;
        if (! $variant) {
            throw new BusinessRuleException('Không tìm thấy phiên bản caption này.', 'VARIANT_NOT_FOUND', 404);
        }

        return $this->update($post, $user, ['message' => $variant['message'], 'hashtags' => $variant['hashtags']]);
    }

    // ───────────── Duyệt ─────────────

    public function submit(SocialPost $post, User $user): SocialPost
    {
        if (! in_array($post->status, ['draft', 'changes_requested'], true)) {
            throw new BusinessRuleException('Bài đã được gửi duyệt hoặc đã kết thúc quy trình.', 'POST_NOT_DRAFT', 409);
        }
        $this->assertReady($post);

        DB::transaction(function () use ($post, $user) {
            $post->update(['status' => 'pending_approval', 'last_error' => null]);
            $approval = $post->latestApproval();
            if ($approval && in_array($approval->status, ['pending', 'changes_requested'], true)) {
                $approval->update(['status' => 'pending', 'subject_version' => $post->version]);
                $approval->events()->create(['actor_id' => $user->id, 'action' => 'resubmitted', 'subject_version' => $post->version]);
            } else {
                $approval = Approval::withoutGlobalScopes()->create([
                    'organization_id' => $post->organization_id, 'subject_type' => $post->getMorphClass(), 'subject_id' => $post->id,
                    'subject_version' => $post->version, 'status' => 'pending', 'requested_by' => $user->id,
                ]);
                $approval->events()->create(['actor_id' => $user->id, 'action' => 'submitted', 'subject_version' => $post->version]);
            }
            AuditLogger::log('post.submitted', $post, ['version' => $post->version]);
            Notifier::approvalRequested($approval);
        });

        return $post->fresh();
    }

    public function approve(Approval $approval, User $user, ?string $comment): Approval
    {
        DB::transaction(function () use ($approval, $user, $comment) {
            $post = SocialPost::lockForUpdate()->findOrFail($approval->subject_id);
            $approval->refresh();
            if ($approval->status !== 'pending' || $post->status !== 'pending_approval') {
                throw new BusinessRuleException('Bài không ở trạng thái chờ duyệt.', 'APPROVAL_NOT_PENDING', 409);
            }
            $this->assertReady($post);
            $approval->update(['status' => 'approved', 'decided_by' => $user->id, 'decided_at' => now()]);
            $approval->events()->create(['actor_id' => $user->id, 'action' => 'approved', 'subject_version' => $approval->subject_version, 'comment' => $comment]);
            AuditLogger::log('approval.approved', $approval, ['social_post_id' => $post->id, 'version' => $approval->subject_version]);
            if ($post->scheduled_at && $post->scheduled_at->isFuture()) {
                $post->update(['status' => 'scheduled', 'last_error' => null]);
            } else {
                $post->update(['status' => 'publishing', 'last_error' => null]);
                PublishPostJob::dispatch($post->id)->afterCommit();
            }
        });

        return $approval->fresh();
    }

    public function reject(Approval $approval, User $user, string $comment): Approval
    {
        DB::transaction(function () use ($approval, $user, $comment) {
            $approval->update(['status' => 'rejected', 'decided_by' => $user->id, 'decided_at' => now()]);
            $approval->events()->create(['actor_id' => $user->id, 'action' => 'rejected', 'subject_version' => $approval->subject_version, 'comment' => $comment]);
            $approval->subject->update(['status' => 'rejected']);
            AuditLogger::log('approval.rejected', $approval, ['reason' => $comment]);
        });

        return $approval->fresh();
    }

    public function requestChanges(Approval $approval, User $user, string $comment): Approval
    {
        DB::transaction(function () use ($approval, $user, $comment) {
            $approval->update(['status' => 'changes_requested']);
            $approval->events()->create(['actor_id' => $user->id, 'action' => 'changes_requested', 'subject_version' => $approval->subject_version, 'comment' => $comment]);
            $approval->subject->update(['status' => 'changes_requested']);
            AuditLogger::log('approval.changes_requested', $approval);
        });

        return $approval->fresh();
    }

    // ───────────── Đăng ─────────────

    public function executePublish(int $postId): void
    {
        $post = SocialPost::withoutGlobalScopes()->find($postId);
        if (! $post || $post->status !== 'publishing') {
            return;
        }
        if ($post->post_id) { // idempotent: không đăng 2 lần
            $post->update(['status' => 'published']);

            return;
        }
        $account = SocialAccount::withoutGlobalScopes()->find($post->social_account_id);
        if ($account?->enabled && $account->isManual()) {
            $post->update(['status' => 'awaiting_manual', 'last_error' => null]);
            Notifier::post($post, 'post_awaiting_manual', 'Đến lượt đăng tay: '.$post->title, 'Mở bài để copy nội dung lên fanpage "'.$account->name.'", rồi đánh dấu đã đăng.', '✋');

            return;
        }
        try {
            if (! $account || ! $account->isUsable()) {
                throw new ProviderException('Fanpage không khả dụng (đã tắt hoặc thiếu token).', 'FANPAGE_UNAVAILABLE');
            }
            $result = $this->studio->publisherFor($account)->publishPost($account, $post);
        } catch (\Throwable $e) {
            if (! $e instanceof ProviderException) {
                report($e);
                $e = new ProviderException('Lỗi hệ thống khi đăng fanpage.', 'INTERNAL_ERROR');
            }
            $post->update(['status' => 'publish_failed', 'last_error' => 'Đăng fanpage thất bại: '.$e->getMessage()]);
            AuditLogger::log('post.publish_failed', $post, ['code' => $e->errorCode]);
            Notifier::post($post, 'post_publish_failed', 'Đăng bài thất bại: '.$post->title, $e->getMessage(), '⚠️');

            return;
        }

        $post->update(['status' => 'published', 'post_id' => $result->postId, 'post_url' => $result->url, 'published_at' => now(), 'last_error' => null]);
        AuditLogger::log('post.published', $post, ['post_id' => $result->postId, 'fanpage' => $account->name, 'mode' => $account->mode]);
        // Mốc số liệu ban đầu; sau đó lệnh metrics:sync cập nhật mỗi giờ. Lỗi lấy số liệu không ảnh hưởng việc đăng.
        rescue(fn () => app(\App\Services\Marketing\PostMetricsService::class)->sync($post->fresh()), report: false);
        Notifier::post($post, 'post_published', 'Đã đăng bài: '.$post->title, 'Bài đã lên fanpage "'.$account->name.'"'.($account->isLive() ? '.' : ' (giả lập).'), '📣');
    }

    public function schedule(SocialPost $post, User $user, ?\DateTimeInterface $at, bool $publishNow = false): SocialPost
    {
        if ($publishNow) {
            if ($post->status !== 'scheduled') {
                throw new BusinessRuleException('Chỉ đăng ngay được bài đã duyệt và đang chờ giờ đăng.', 'POST_NOT_SCHEDULED', 409);
            }
            $this->assertReady($post);
            $post->update(['status' => 'publishing', 'scheduled_at' => now(), 'last_error' => null]);
            AuditLogger::log('post.publish_now', $post);
            PublishPostJob::dispatch($post->id)->afterCommit();

            return $post->fresh();
        }
        if (in_array($post->status, ['publishing', 'awaiting_manual', 'published', 'rejected'], true)) {
            throw new BusinessRuleException('Bài đã đăng / đang đăng / bị từ chối nên không đổi giờ được.', 'POST_SCHEDULE_LOCKED', 409);
        }
        if ($at !== null && $at <= now()) {
            throw new BusinessRuleException('Giờ đăng phải ở tương lai.', 'SCHEDULE_IN_PAST', 422);
        }
        if ($post->status === 'scheduled' && $at === null) {
            throw new BusinessRuleException('Bài đã duyệt: hãy chọn giờ mới hoặc bấm "Đăng ngay".', 'SCHEDULE_REQUIRED', 422);
        }
        $post->update(['scheduled_at' => $at]);
        AuditLogger::log('post.schedule_changed', $post, ['scheduled_at' => $at?->format(DATE_ATOM)]);

        return $post->fresh();
    }

    /** Gọi mỗi phút từ studio:publish-scheduled. */
    public function publishDue(): int
    {
        $count = 0;
        SocialPost::withoutGlobalScopes()->where('status', 'scheduled')->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')->limit(50)->get()
            ->each(function (SocialPost $post) use (&$count) {
                $claimed = SocialPost::withoutGlobalScopes()->whereKey($post->id)->where('status', 'scheduled')
                    ->update(['status' => 'publishing', 'last_error' => null]);
                if (! $claimed) {
                    return;
                }
                try {
                    $this->assertReady($post);
                } catch (BusinessRuleException $e) {
                    $post->forceFill(['status' => 'publish_failed', 'last_error' => 'Đăng theo lịch thất bại: '.$e->getMessage()])->save();
                    Notifier::post($post, 'post_publish_failed', 'Đăng theo lịch thất bại: '.$post->title, $e->getMessage(), '⚠️');

                    return;
                }
                PublishPostJob::dispatch($post->id);
                $count++;
            });

        return $count;
    }

    public function retryPublish(SocialPost $post, User $user): SocialPost
    {
        if ($post->status !== 'publish_failed') {
            throw new BusinessRuleException('Chỉ thử đăng lại được bài đăng thất bại.', 'POST_NOT_FAILED', 409);
        }
        $this->assertReady($post);
        $post->update(['status' => 'publishing', 'last_error' => null]);
        AuditLogger::log('post.publish_retried', $post);
        PublishPostJob::dispatch($post->id)->afterCommit();

        return $post->fresh();
    }

    // ───────────── tiện ích ─────────────

    /** Đủ điều kiện gửi duyệt / đăng: có nội dung, fanpage dùng được, số ảnh đúng loại bài. */
    public function assertReady(SocialPost $post): void
    {
        if (trim((string) $post->message) === '') {
            throw new BusinessRuleException('Bài chưa có nội dung. Hãy viết caption hoặc nhờ AI gợi ý.', 'POST_EMPTY', 422);
        }
        $account = $post->social_account_id ? SocialAccount::withoutGlobalScopes()->find($post->social_account_id) : null;
        if (! $account || ! $account->isUsable()) {
            throw new BusinessRuleException('Bài chưa chọn fanpage hoặc fanpage đang tắt/thiếu token.', 'FANPAGE_UNAVAILABLE', 422);
        }
        $photos = $post->photos()->count();
        if ($post->type === 'photo' && $photos !== 1) {
            throw new BusinessRuleException('Bài 1 ảnh cần chọn đúng 1 ảnh (đang có '.$photos.').', 'POST_PHOTOS', 422);
        }
        if ($post->type === 'album' && ($photos < 2 || $photos > SocialPost::MAX_PHOTOS)) {
            throw new BusinessRuleException('Album cần từ 2 đến '.SocialPost::MAX_PHOTOS.' ảnh (đang có '.$photos.').', 'POST_PHOTOS', 422);
        }
    }

    /** Chỉ giữ id ảnh thuộc tổ chức, đúng thứ tự, không trùng, tối đa MAX_PHOTOS. */
    private function cleanMedia(array $ids): array
    {
        return array_slice(array_values(array_unique(array_map('intval', array_filter($ids)))), 0, SocialPost::MAX_PHOTOS);
    }

    private function agent(int $organizationId): Agent
    {
        foreach ([config('studio.post_agent_code', 'content_writer'), config('studio.script_agent_code')] as $code) {
            $agent = Agent::withoutGlobalScopes()->with('provider')->where('organization_id', $organizationId)->where('code', $code)->first();
            if ($agent && $agent->isUsable()) {
                return $agent;
            }
        }
        throw new BusinessRuleException('Chưa có Agent viết nội dung đang bật (cần "content_writer" hoặc "script_writer" và Provider của nó).', 'AGENT_UNAVAILABLE');
    }
}
