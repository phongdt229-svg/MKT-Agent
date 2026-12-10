@php($total = max(1, count($items)))
@php($done = collect($items)->where('done', true)->count())
<div class="onb-progress" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $done }}" aria-label="Tiến độ bắt đầu nhanh">
    <span style="width: {{ round($done / $total * 100) }}%"></span>
</div>
<ul class="onb-list">
    @foreach($items as $it)
        <li @class(['is-done' => $it['done']])>
            <span class="onb-check" aria-hidden="true">{{ $it['done'] ? '✓' : '' }}</span>
            <a href="{{ $it['url'] }}"><strong>{{ $it['title'] }}</strong><span class="small muted">{{ $it['desc'] }}</span></a>
            <span class="sr-only">{{ $it['done'] ? 'Đã xong' : 'Chưa làm' }}</span>
        </li>
    @endforeach
</ul>
