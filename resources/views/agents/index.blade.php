@extends('layouts.app')
@section('title', 'Agent Registry')
@section('content')
<div class="page-head">
    <div><h1>Agent Registry</h1><p class="muted">Danh mục AI Agent được phép sử dụng. AI Manager chỉ chọn Agent đang bật và có Provider hoạt động.</p></div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="btn btn-secondary" href="{{ route('agents.dashboard') }}">📊 Đội ngũ &amp; hiệu suất</a>
        @can('agents.manage')
            <a class="btn btn-secondary" href="{{ route('agents.generate') }}">✨ Tạo từ mô tả công việc</a>
            <a class="btn" href="{{ route('agents.create') }}">+ Thêm Agent</a>
        @endcan
    </div>
</div>
<div class="card table-wrap">
    @if($agents->isEmpty())
        <p class="empty">Chưa có Agent nào.</p>
    @else
    <table>
        <thead><tr><th>Agent</th><th>Vai trò</th><th>Năng lực</th><th>Provider / Model</th><th>Phiên bản</th><th>Trạng thái</th></tr></thead>
        <tbody>
        @foreach($agents as $a)
            <tr>
                <td><a href="{{ route('agents.edit', $a) }}"><strong>{{ $a->name }}</strong></a><div class="small muted"><code>{{ $a->code }}</code></div></td>
                <td>{{ $a->role }}</td>
                <td class="small">{{ implode(', ', $a->capabilities ?? []) ?: '—' }}</td>
                <td>{{ $a->provider?->name ?? '—' }}<div class="small muted">{{ $a->effectiveModel() }}</div></td>
                <td>v{{ $a->version }}</td>
                <td>
                    @if($a->isUsable())<span class="badge badge-green">Hoạt động</span>
                    @elseif(! $a->enabled)<span class="badge">Đã tắt</span>
                    @else<span class="badge badge-red">Provider không khả dụng</span>@endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif
</div>
@endsection
