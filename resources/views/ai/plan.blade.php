@extends('layouts.app')
@section('title', 'Kế hoạch AI')
@if(in_array($plan->status, ['generating', 'changes_requested']))
    @push('head')<meta http-equiv="refresh" content="5">@endpush
@endif
@section('content')
@php
    $user = auth()->user();
    $c = $version?->content;
    $latestRun = $plan->runs->first();
    $canDecide = $approval && $approval->status === 'pending' && $user->hasPermission('approvals.decide') && (int) $approval->requested_by !== $user->id;
@endphp
<div class="page-head">
    <div>
        <h1>{{ $plan->title }}</h1>
        @include('partials.status', ['value' => $plan->status, 'label' => $plan->statusLabel()])
        @if($version)<span class="badge {{ $version->source === 'ai' ? 'badge-ai' : 'badge-blue' }}">v{{ $version->version }} · {{ $version->source === 'ai' ? 'AI đề xuất' : 'Người chỉnh sửa' }}</span>@endif
        <p class="muted small">Yêu cầu bởi {{ $plan->requester?->name }} · {{ $plan->created_at->format('d/m/Y H:i') }}
            @if($plan->campaign) · Chiến dịch: <a href="{{ route('campaigns.show', $plan->campaign) }}">{{ $plan->campaign->name }}</a>@endif</p>
    </div>
    <div class="actions">
        @if($plan->isEditable() && $user->hasPermission('ai.plan'))<a class="btn btn-secondary" href="{{ route('ai.plans.edit', $plan) }}">Chỉnh sửa đề xuất</a>@endif
    </div>
</div>

@if(in_array($plan->status, ['generating', 'changes_requested']))
    <div class="alert alert-info" role="status">
        ⏳ AI Manager đang xử lý (AI Run: {{ $latestRun?->statusLabel() }}). Trang sẽ tự làm mới mỗi 5 giây.
        @if($latestRun && ! $latestRun->isFinished())
            <form method="POST" action="{{ route('ai.runs.cancel', $latestRun) }}" style="display:inline" onsubmit="return confirm('Hủy lần chạy AI này?')">@csrf <button class="btn btn-secondary btn-sm">Hủy</button></form>
        @endif
        <div class="small muted">Nếu trạng thái không đổi, hãy đảm bảo queue worker đang chạy: <code>php artisan queue:work</code></div>
    </div>
@endif
@if($plan->status === 'failed')
    <div class="alert alert-error">AI không tạo được kế hoạch: {{ $latestRun?->error_message }} <a href="{{ route('ai.index') }}">Thử lại</a></div>
@endif
@if($plan->status === 'approved')
    <div class="alert alert-success">Đề xuất đã được duyệt. {{ $plan->tasks->count() }} nhiệm vụ chính thức đã được tạo.</div>
@endif
@if($c && $plan->status !== 'approved')
    <div class="alert alert-ai">⚠️ Đây là <strong>đề xuất của AI</strong>, chưa được phê duyệt. Hãy kiểm tra giả định, ngân sách và số liệu trước khi duyệt.</div>
@endif

@if($c)
<div class="grid grid-2">
    <div class="card">
        <h2>Tóm tắt mục tiêu</h2>
        <p>{!! nl2br(e($c['summary'])) !!}</p>
        <h3>Giả định</h3>
        <ul class="clean">@forelse($c['assumptions'] as $a)<li>{{ $a }}</li>@empty<li class="muted">—</li>@endforelse</ul>
        <h3>Khách hàng mục tiêu</h3><p>{{ $c['target_audience'] ?: '—' }}</p>
        <h3>Thông điệp chính</h3>
        <ul class="clean">@forelse($c['key_messages'] as $m)<li>{{ $m }}</li>@empty<li class="muted">—</li>@endforelse</ul>
        <h3>Kênh triển khai</h3><p>{{ implode(', ', $c['channels']) ?: '—' }}</p>
    </div>
    <div class="card">
        <h2>Giai đoạn & đo lường</h2>
        <ul class="clean">@forelse($c['phases'] as $ph)<li><strong>{{ $ph['name'] }}</strong>@if($ph['duration_days']) ({{ $ph['duration_days'] }} ngày)@endif — {{ $ph['goals'] }}</li>@empty<li class="muted">—</li>@endforelse</ul>
        <h3>Ngân sách dự kiến</h3>
        <p>{{ $c['budget']['amount'] !== null ? number_format($c['budget']['amount'], 0, ',', '.').' '.$c['budget']['currency'] : 'Chưa có dữ liệu' }}
            @if($c['budget']['notes'])<br><span class="muted">{{ $c['budget']['notes'] }}</span>@endif</p>
        <h3>KPI</h3>
        <ul class="clean">@forelse($c['kpis'] as $k)<li><strong>{{ $k['name'] }}</strong>: {{ $k['target'] }} <span class="muted">({{ $k['measurement'] }})</span></li>@empty<li class="muted">—</li>@endforelse</ul>
        <h3>Rủi ro & phụ thuộc</h3>
        <ul class="clean">@forelse($c['risks'] as $r)<li>{{ $r }}</li>@empty<li class="muted">—</li>@endforelse</ul>
        <h3>Cần con người xác nhận</h3>
        <ul class="clean">@forelse($c['questions'] as $q)<li>{{ $q }}</li>@empty<li class="muted">—</li>@endforelse</ul>
    </div>
</div>

<div class="card table-wrap">
    <h2>Danh sách nhiệm vụ đề xuất ({{ count($c['tasks']) }})</h2>
    <table>
        <thead><tr><th>#</th><th>Nhiệm vụ</th><th>Agent đề xuất</th><th>Ưu tiên</th><th>Hạn (ngày)</th><th>Ước lượng</th></tr></thead>
        <tbody>
        @foreach($c['tasks'] as $i => $t)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td><strong>{{ $t['title'] }}</strong><div class="small muted">{{ $t['description'] }}</div></td>
                <td>{{ $t['agent_code'] ? ($agents[$t['agent_code']] ?? $t['agent_code']) : 'Nhân sự' }}</td>
                <td>{{ \App\Models\Task::PRIORITIES[$t['priority']] ?? $t['priority'] }}</td>
                <td>{{ $t['due_in_days'] ?? '—' }}</td>
                <td>{{ $t['estimated_minutes'] ? $t['estimated_minutes'].' phút' : '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endif

@if($plan->tasks->isNotEmpty())
@php
    $pendingAgentTasks = $plan->tasks->filter(fn ($t) => $t->assignee_type === 'agent' && in_array($t->status, ['todo', 'in_progress'], true) && $t->execution_status === null);
@endphp
<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
        <h2 style="margin:0">Nhiệm vụ chính thức đã tạo</h2>
        @if($user->hasPermission('tasks.manage') && $pendingAgentTasks->isNotEmpty())
            <form method="POST" action="{{ route('ai.plans.execute', $plan) }}">@csrf
                <button class="btn" onclick="return confirm('Giao {{ $pendingAgentTasks->count() }} nhiệm vụ cho các Agent thực hiện? Mỗi nhiệm vụ là một lần chạy AI.')">▶ Giao Agent thực hiện {{ $pendingAgentTasks->count() }} nhiệm vụ</button></form>
        @endif
    </div>
    <ul class="clean">@foreach($plan->tasks as $t)<li><a href="{{ route('tasks.show', $t) }}">{{ $t->title }}</a> @include('partials.status', ['value' => $t->status, 'label' => $t->statusLabel()])
        @if($t->executionLabel())<span class="badge badge-ai">🤖 {{ $t->executionLabel() }}</span>@endif</li>@endforeach</ul>
</div>
@endif

<div class="grid grid-2">
    <div class="card">
        <h2>Phê duyệt</h2>
        @if($approval)
            <p>Trạng thái: @include('partials.status', ['value' => $approval->status, 'label' => $approval->statusLabel()])
                @if($approval->decider) · {{ $approval->decider->name }} lúc {{ $approval->decided_at?->format('d/m/Y H:i') }}@endif</p>

            @if($canDecide)
                <form method="POST" action="{{ route('ai.plans.decide', $plan) }}">
                    @csrf
                    <div class="field"><label for="comment">Nhận xét (bắt buộc khi từ chối hoặc yêu cầu chỉnh sửa)</label>
                        <textarea id="comment" name="comment"></textarea></div>
                    <div class="actions">
                        <button class="btn btn-success" name="action" value="approve" onclick="return confirm('Phê duyệt phiên bản v{{ $approval->subject_version }} và tạo nhiệm vụ chính thức?')">✓ Phê duyệt</button>
                        <button class="btn btn-secondary" name="action" value="request_changes">↺ Yêu cầu AI chỉnh sửa</button>
                        <button class="btn btn-danger" name="action" value="reject" onclick="return confirm('Từ chối đề xuất này?')">✕ Từ chối</button>
                        <button class="btn btn-secondary" name="action" value="comment">Gửi nhận xét</button>
                    </div>
                </form>
            @elseif($approval->status === 'pending' && (int) $approval->requested_by === $user->id)
                <p class="muted small">Bạn là người tạo đề xuất nên không thể tự phê duyệt. Bạn vẫn có thể chỉnh sửa hoặc gửi nhận xét.</p>
                <form method="POST" action="{{ route('ai.plans.decide', $plan) }}" class="inline-form">
                    @csrf <input type="hidden" name="action" value="comment">
                    <label for="c2" class="d-none">Nhận xét</label><input id="c2" type="text" name="comment" required style="width:280px">
                    <button class="btn btn-secondary btn-sm">Gửi nhận xét</button>
                </form>
            @endif

            <h3>Lịch sử phê duyệt</h3>
            <ul class="timeline">
                @foreach($approval->events as $e)
                    <li class="small"><strong>{{ $e->actor?->name ?? 'AI Manager' }}</strong> — {{ $e->actionLabel() }}
                        @if($e->subject_version)<span class="badge">v{{ $e->subject_version }}</span>@endif
                        <span class="muted">{{ $e->created_at->format('d/m/Y H:i') }}</span>
                        @if($e->comment)<br>“{{ $e->comment }}”@endif</li>
                @endforeach
            </ul>
        @else
            <p class="muted">Chưa có yêu cầu phê duyệt (AI chưa tạo xong đề xuất).</p>
        @endif
    </div>
    <div class="card">
        <h2>Phiên bản & AI Run</h2>
        <ul class="timeline">
            @foreach($plan->versions as $v)
                <li class="small">
                    <a href="{{ route('ai.plans.show', [$plan, 'version' => $v->version]) }}">v{{ $v->version }}</a>
                    · {{ $v->source === 'ai' ? 'AI' : ($v->creator?->name ?? 'Người dùng') }} · <span class="muted">{{ $v->created_at->format('d/m/Y H:i') }}</span>
                    @if($v->note)<br><span class="muted">{{ $v->note }}</span>@endif
                    @if($version && $v->version === $version->version) <span class="badge badge-blue">đang xem</span>@endif
                </li>
            @endforeach
        </ul>
        <h3>AI Run</h3>
        <ul class="timeline">
            @foreach($plan->runs as $r)
                <li class="small"><a href="{{ route('ai.runs.show', $r) }}">{{ $r->typeLabel() }}</a>
                    @include('partials.status', ['value' => $r->status, 'label' => $r->statusLabel()])
                    <span class="muted">{{ $r->model }} · {{ $r->created_at->format('d/m H:i') }}</span></li>
            @endforeach
        </ul>
    </div>
</div>
@endsection
