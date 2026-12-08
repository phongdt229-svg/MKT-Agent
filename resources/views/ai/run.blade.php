@extends('layouts.app')
@section('title', 'AI Run')
@section('content')
<div class="page-head">
    <div>
        <h1>AI Run · {{ $run->typeLabel() }}</h1>
        @include('partials.status', ['value' => $run->status, 'label' => $run->statusLabel()])
        <p class="muted small">Mã: <code>{{ $run->uuid }}</code></p>
    </div>
    @if(! $run->isFinished())
        <form method="POST" action="{{ route('ai.runs.cancel', $run) }}" onsubmit="return confirm('Hủy lần chạy này?')">@csrf <button class="btn btn-danger">Hủy</button></form>
    @endif
</div>
<div class="grid grid-2">
    <div class="card">
        <dl class="props">
            @if($run->videoProject)
                <dt>Video</dt><dd><a href="{{ route('studio.show', $run->videoProject) }}">{{ $run->videoProject->title }}</a></dd>
            @else
                <dt>Kế hoạch</dt><dd>@if($run->plan)<a href="{{ route('ai.plans.show', $run->plan) }}">{{ $run->plan->title }}</a>@else — @endif</dd>
            @endif
            <dt>Chiến dịch</dt><dd>{{ $run->campaign?->name ?? '—' }}</dd>
            <dt>Agent</dt><dd>{{ $run->agent?->name }} (cấu hình v{{ $run->agent_version }})</dd>
            <dt>Provider / Model</dt><dd>{{ $run->provider?->name }} · {{ $run->model }}</dd>
            <dt>Người yêu cầu</dt><dd>{{ $run->requester?->name }}</dd>
            <dt>Bắt đầu</dt><dd>{{ $run->started_at?->format('d/m/Y H:i:s') ?? '—' }}</dd>
            <dt>Kết thúc</dt><dd>{{ $run->finished_at?->format('d/m/Y H:i:s') ?? '—' }} @if($run->durationSeconds() !== null)({{ $run->durationSeconds() }}s)@endif</dd>
            <dt>Token vào / ra</dt><dd>{{ $run->input_tokens ?? '—' }} / {{ $run->output_tokens ?? '—' }}</dd>
            <dt>Chi phí ước tính</dt><dd>{{ $run->estimated_cost !== null ? '$'.number_format($run->estimated_cost, 6) : '—' }}</dd>
        </dl>
        @if($run->error_code)
            <div class="alert alert-error" style="margin-top:12px"><strong>{{ $run->error_code }}</strong>: {{ $run->error_message }}</div>
        @endif
    </div>
    <div class="card">
        <h2>Tóm tắt đầu vào</h2>
        <pre class="code">{{ json_encode($run->input_summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
    </div>
</div>
@if($run->output)
<div class="card"><h2>Đầu ra thô của model</h2><pre class="code">{{ $run->output }}</pre></div>
@endif
@endsection
