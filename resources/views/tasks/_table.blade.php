@if($tasks->isEmpty())
    <p class="empty">Không có nhiệm vụ nào.</p>
@else
<table>
    <thead><tr><th>Nhiệm vụ</th><th>Trạng thái</th><th>Ưu tiên</th><th>Phụ trách</th><th>Hạn</th></tr></thead>
    <tbody>
    @foreach($tasks as $t)
        <tr>
            <td>
                <a href="{{ route('tasks.show', $t) }}"><strong>{{ $t->title }}</strong></a>
                @if($t->source === 'ai_plan')<span class="badge badge-ai" title="Tạo từ kế hoạch AI đã được duyệt">AI</span>@endif
                @if(isset($showCampaign) && $t->campaign)<div class="small muted">{{ $t->campaign->name }}</div>@endif
            </td>
            <td>@include('partials.status', ['value' => $t->status, 'label' => $t->statusLabel()])</td>
            <td>{{ $t->priorityLabel() }}</td>
            <td>{{ $t->assigneeName() ?? '—' }}</td>
            <td>
                @if($t->due_at)
                    {{ $t->due_at->format('d/m/Y') }}
                    @if($t->isOverdue())<span class="badge badge-red">Quá hạn</span>@endif
                @else — @endif
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
@endif
