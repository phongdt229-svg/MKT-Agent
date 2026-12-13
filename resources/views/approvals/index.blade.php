@extends('layouts.app')
@section('title', 'Phê duyệt')
@section('content')
<div class="page-head"><div><h1>Hộp phê duyệt</h1><p class="muted">Kế hoạch AI chỉ thành nhiệm vụ, video và bài đăng chỉ lên fanpage sau khi được duyệt.</p></div></div>

<div class="card actions">
    @foreach(['pending' => 'Chờ duyệt', 'changes_requested' => 'Cần chỉnh sửa', 'approved' => 'Đã duyệt', 'rejected' => 'Từ chối', 'all' => 'Tất cả'] as $k => $v)
        <a class="btn {{ $status === $k ? '' : 'btn-secondary' }} btn-sm" href="{{ route('approvals.index', ['status' => $k]) }}">{{ $v }}</a>
    @endforeach
</div>

<div class="card table-wrap">
    @if($approvals->isEmpty())
        <p class="empty">Không có đề xuất nào.</p>
    @else
    <table>
        <thead><tr><th>Đề xuất</th><th>Phiên bản</th><th>Trạng thái</th><th>Người gửi</th><th>Người quyết định</th><th>Ngày gửi</th></tr></thead>
        <tbody>
        @foreach($approvals as $a)
            <tr>
                <td>@if($a->subject instanceof \App\Models\VideoProject)
                        <a href="{{ route('studio.show', $a->subject) }}">{{ \Illuminate\Support\Str::limit($a->subject->title, 80) }}</a>
                        <div class="small muted">🎬 Video đăng fanpage</div>
                    @elseif($a->subject instanceof \App\Models\SocialPost)
                        <a href="{{ route('posts.show', $a->subject) }}">{{ \Illuminate\Support\Str::limit($a->subject->title, 80) }}</a>
                        <div class="muted small">📝 {{ $a->subject->typeLabel() }}</div>
                    @elseif($a->subject)
                        <a href="{{ route('ai.plans.show', $a->subject) }}">{{ \Illuminate\Support\Str::limit($a->subject->title, 80) }}</a>
                        <div class="small muted">Kế hoạch AI</div>
                    @else (đã xóa) @endif</td>
                <td>v{{ $a->subject_version }}</td>
                <td>@include('partials.status', ['value' => $a->status, 'label' => $a->statusLabel()])</td>
                <td>{{ $a->requester?->name }}</td>
                <td>{{ $a->decider?->name ?? '—' }}</td>
                <td class="muted">{{ $a->created_at->format('d/m/Y H:i') }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    {{ $approvals->links() }}
    @endif
</div>
@endsection
