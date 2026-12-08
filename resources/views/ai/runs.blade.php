@extends('layouts.app')
@section('title', 'Lịch sử AI Run')
@section('content')
<div class="page-head"><div><h1>Lịch sử AI Run</h1><p class="muted">Mỗi lần AI Manager/Agent xử lý đều được ghi lại để truy vết.</p></div></div>

@if($report)
<div class="grid grid-4">
    <div class="card stat"><div class="value">{{ $report['total_runs'] }}</div><div class="label">Lần chạy (30 ngày)</div></div>
    <div class="card stat"><div class="value">{{ $report['success_rate'] !== null ? $report['success_rate'].'%' : '—' }}</div><div class="label">Tỷ lệ thành công</div></div>
    <div class="card stat"><div class="value">{{ $report['avg_duration_seconds'] ?? '—' }}s</div><div class="label">Thời gian TB</div></div>
    <div class="card stat"><div class="value">${{ number_format($report['estimated_cost_usd'], 4) }}</div><div class="label">Chi phí ước tính · {{ number_format($report['input_tokens'] + $report['output_tokens']) }} token</div></div>
</div>
@endif

<form class="card filters" method="GET">
    <div><label for="status">Trạng thái</label>
        <select id="status" name="status"><option value="">Tất cả</option>
            @foreach(\App\Models\AiRun::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach
        </select></div>
    <button class="btn btn-secondary">Lọc</button>
</form>

<div class="card table-wrap">
    @if($runs->isEmpty())
        <p class="empty">Chưa có AI Run nào.</p>
    @else
    <table>
        <thead><tr><th>Thời gian</th><th>Loại</th><th>Kế hoạch</th><th>Agent / Model</th><th>Trạng thái</th><th>Token</th><th>Chi phí</th><th>Người yêu cầu</th></tr></thead>
        <tbody>
        @foreach($runs as $r)
            <tr>
                <td><a href="{{ route('ai.runs.show', $r) }}">{{ $r->created_at->format('d/m/Y H:i') }}</a></td>
                <td>{{ $r->typeLabel() }}</td>
                <td>@if($r->plan)<a href="{{ route('ai.plans.show', $r->plan) }}">{{ \Illuminate\Support\Str::limit($r->plan->title, 40) }}</a>@elseif($r->videoProject)🎬 <a href="{{ route('studio.show', $r->videoProject) }}">{{ \Illuminate\Support\Str::limit($r->videoProject->title, 40) }}</a>@endif</td>
                <td>{{ $r->agent?->name }}<div class="small muted">{{ $r->provider?->name }} · {{ $r->model }}</div></td>
                <td>@include('partials.status', ['value' => $r->status, 'label' => $r->statusLabel()])</td>
                <td class="small">{{ $r->input_tokens ?? '—' }} / {{ $r->output_tokens ?? '—' }}</td>
                <td>{{ $r->estimated_cost !== null ? '$'.number_format($r->estimated_cost, 4) : '—' }}</td>
                <td>{{ $r->requester?->name }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    {{ $runs->links() }}
    @endif
</div>
@endsection
