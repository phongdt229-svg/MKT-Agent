{{-- Giai đoạn 6: Agent thực hiện nhiệm vụ + kết quả có phiên bản. Biến: $task, $deliverable (phiên bản đang xem) --}}
@php
    $user = auth()->user();
    $agent = $task->assignee_type === 'agent' ? $task->assigneeAgent : null;
    $latestRun = $task->runs->first();
    $runnable = in_array($task->status, \App\Services\Ai\AgentExecutionService::RUNNABLE, true) && $task->execution_status !== 'running';
    $canExecute = $user->can('execute', $task);
    $canReview = $user->can('review', $task);
    $isLatest = $deliverable && $deliverable->version === $task->deliverable_version;
    $awaiting = $task->execution_status === 'awaiting_review';
@endphp

@if($agent || $task->deliverables->isNotEmpty())
<div class="card exec-card">
    <div class="exec-head">
        <div>
            <h2 style="margin:0">🤖 Agent thực hiện</h2>
            <p class="muted small" style="margin:4px 0 0">
                @if($agent){{ $agent->name }} · {{ $agent->role }} · <code>{{ $agent->effectiveModel() }}</code>@else Nhiệm vụ không còn giao cho Agent @endif
                @if($task->executionLabel()) · <span class="badge {{ ['running' => 'badge-purple', 'awaiting_review' => 'badge-amber', 'accepted' => 'badge-green', 'failed' => 'badge-red'][$task->execution_status] ?? '' }}">{{ $task->executionLabel() }}</span>@endif
            </p>
        </div>
        @if($canExecute && $runnable && ! $awaiting)
            <form method="POST" action="{{ route('tasks.execute', $task) }}">@csrf
                <button class="btn">▶ {{ $task->deliverables->isEmpty() ? 'Giao Agent thực hiện' : 'Chạy lại' }}</button></form>
        @endif
    </div>

    @if($task->execution_status === 'running')
        <div class="alert alert-info" role="status" style="margin-top:12px">⏳ {{ $agent?->name ?? 'Agent' }} đang thực hiện nhiệm vụ… Trang tự làm mới.
            @if($latestRun && ! $latestRun->isFinished())
                <form method="POST" action="{{ route('ai.runs.cancel', $latestRun) }}" style="display:inline" onsubmit="return confirm('Hủy lần thực hiện này?')">@csrf <button class="btn btn-secondary btn-sm">Hủy</button></form>
            @endif
            <div class="small muted">Nếu trạng thái không đổi, hãy đảm bảo queue worker đang chạy: <code>php artisan queue:work</code></div></div>
    @elseif($task->execution_status === 'failed' && $latestRun)
        <div class="alert alert-error" role="alert" style="margin-top:12px">Agent thực hiện không thành công: {{ $latestRun->error_message ?: 'đã bị hủy' }}
            (<a href="{{ route('ai.runs.show', $latestRun) }}">xem AI Run</a>)</div>
    @elseif(! $deliverable && $agent)
        <p class="muted" style="margin-top:12px">Agent chỉ tạo <strong>bản nháp</strong> kết quả; nhiệm vụ chuyển sang "Chờ kiểm tra" để người quản lý nghiệm thu. Agent không tự đăng bài, gửi email hay chi tiền.</p>
    @endif
</div>
@endif

@if($deliverable)
<div class="card">
    <div class="exec-head">
        <div>
            <h2 style="margin:0">Kết quả bàn giao <span class="badge {{ $deliverable->source === 'ai' ? 'badge-ai' : 'badge-blue' }}">v{{ $deliverable->version }} · {{ $deliverable->source === 'ai' ? 'Agent tạo' : 'Người chỉnh sửa' }}</span></h2>
            <p class="muted small" style="margin:4px 0 0">{{ $deliverable->creator?->name ?? $agent?->name ?? 'Agent' }} · {{ $deliverable->created_at?->format('d/m/Y H:i') }}
                @if($deliverable->note) · {{ $deliverable->note }}@endif
                @if(! $isLatest) · <a href="{{ route('tasks.show', $task) }}">xem bản mới nhất (v{{ $task->deliverable_version }})</a>@endif</p>
        </div>
        @if($canReview && $isLatest && ! in_array($task->status, ['done', 'cancelled'], true) && $task->execution_status !== 'running')
            <a class="btn btn-secondary" href="{{ route('tasks.deliverable.edit', $task) }}">✏️ Sửa kết quả</a>
        @endif
    </div>

    @if($deliverable->source === 'ai' && $task->status !== 'done')
        <div class="alert alert-ai" style="margin-top:12px">⚠️ Đây là <strong>bản nháp do Agent tạo</strong>, chưa được nghiệm thu. Kiểm tra số liệu và giả định trước khi sử dụng.</div>
    @endif
    @php
        $brandIssues = \App\Support\BrandKit::check($task->organization_id, (string) $deliverable->content);
    @endphp
    @if($brandIssues)
        <div class="alert alert-warning brand-alert" style="margin-top:12px"><strong>🏷️ Kiểm tra theo hồ sơ thương hiệu</strong> <a class="small" href="{{ route('brand.index') }}">(xem hồ sơ)</a>
            @include('partials.brand_issues', ['issues' => $brandIssues])</div>
    @endif
    <p><strong>Tóm tắt:</strong> {{ $deliverable->summary }}</p>
    <div class="md-body">{!! $deliverable->html() !!}</div>

    @php $meta = $deliverable->meta ?? []; @endphp
    @if(! empty($meta['checklist']) || ! empty($meta['assumptions']) || ! empty($meta['questions']))
    <div class="grid grid-3" style="margin-top:12px">
        @foreach(['checklist' => '✅ Cần kiểm tra', 'assumptions' => '💭 Giả định', 'questions' => '❓ Cần xác nhận'] as $k => $label)
            @if(! empty($meta[$k]))
                <div><h3>{{ $label }}</h3><ul class="clean">@foreach($meta[$k] as $item)<li>{{ $item }}</li>@endforeach</ul></div>
            @endif
        @endforeach
    </div>
    @endif

    @if($canReview && $awaiting && $isLatest)
        <div class="review-box">
            <h3>Nghiệm thu kết quả v{{ $deliverable->version }}</h3>
            <div class="grid grid-2">
                <form method="POST" action="{{ route('tasks.deliverable.accept', $task) }}">@csrf
                    <div class="field"><label for="accept-comment">Nhận xét (không bắt buộc)</label>
                        <textarea id="accept-comment" name="comment" rows="2" maxlength="2000"></textarea></div>
                    <button class="btn btn-success" onclick="return confirm('Nghiệm thu kết quả v{{ $deliverable->version }} và chuyển nhiệm vụ sang Hoàn thành?')">✓ Nghiệm thu &amp; hoàn thành</button>
                </form>
                @if($canExecute)
                <form method="POST" action="{{ route('tasks.execute', $task) }}">@csrf
                    <div class="field"><label for="feedback">Yêu cầu Agent làm lại</label>
                        <textarea id="feedback" name="feedback" rows="2" maxlength="3000" required placeholder="VD: Viết ngắn hơn, thêm bảng so sánh giá"></textarea></div>
                    <button class="btn btn-secondary">↺ Gửi yêu cầu làm lại</button>
                </form>
                @endif
            </div>
        </div>
    @endif

    @if($task->deliverables->count() > 1)
        <h3>Các phiên bản</h3>
        <ul class="timeline">
            @foreach($task->deliverables as $d)
                <li class="small"><a href="{{ route('tasks.show', [$task, 'v' => $d->version]) }}">v{{ $d->version }}</a>
                    · {{ $d->source === 'ai' ? 'Agent' : ($d->creator?->name ?? 'Người dùng') }} · <span class="muted">{{ $d->created_at?->format('d/m/Y H:i') }}</span>
                    @if($d->note) — {{ $d->note }}@endif
                    @if($d->version === $deliverable->version) <span class="badge badge-blue">đang xem</span>@endif</li>
            @endforeach
        </ul>
    @endif
</div>
@endif
