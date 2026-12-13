{{-- Hiệu quả của một bài đã đăng. Tham số: $video (VideoProject hoặc SocialPost) --}}
@php
    $mx = $video->metrics ?? [];
    $num = fn ($k) => number_format((int) ($mx[$k] ?? 0), 0, ',', '.');
    $eng = (int) ($mx['reactions'] ?? 0) + (int) ($mx['comments'] ?? 0) + (int) ($mx['shares'] ?? 0);
    $rate = ! empty($mx['reach']) ? round($eng / $mx['reach'] * 100, 2) : null;
    $hist = \App\Services\Marketing\PostMetricsService::history($video);
    $isPost = $video instanceof \App\Models\SocialPost;
@endphp
<div class="card metrics-card" id="metrics">
    <div class="help-head">
        <h2>📈 Hiệu quả bài đăng</h2>
        <form method="POST" action="{{ $isPost ? route('posts.metrics', $video) : route('studio.metrics', $video) }}">@csrf <button class="btn btn-secondary btn-sm">🔄 Cập nhật số liệu</button></form>
    </div>
    @if(! $mx)
        <p class="muted small">Chưa có số liệu. Hệ thống tự lấy số liệu mỗi giờ, hoặc bấm "Cập nhật số liệu".</p>
    @else
        <div class="metric-tiles">
            <div><b>{{ $num('views') }}</b><span>{{ $isPost ? 'Lượt hiển thị' : 'Lượt xem' }}</span></div>
            <div><b>{{ $num('reach') }}</b><span>Tiếp cận</span></div>
            <div><b>{{ number_format($eng, 0, ',', '.') }}</b><span>Tương tác</span></div>
            <div><b>{{ $rate !== null ? number_format($rate, 2, ',', '.').'%' : '—' }}</b><span>Tỉ lệ tương tác</span></div>
            <div><b>{{ $num('reactions') }}</b><span>Cảm xúc</span></div>
            <div><b>{{ $num('comments') }}</b><span>Bình luận</span></div>
            <div><b>{{ $num('shares') }}</b><span>Chia sẻ</span></div>
            @if($isPost)
                <div><b>{{ isset($mx['clicks']) && $mx['clicks'] !== null ? $num('clicks') : '—' }}</b><span>Lượt click</span></div>
            @else
                <div><b>{{ isset($mx['avg_watch_seconds']) && $mx['avg_watch_seconds'] !== null ? number_format($mx['avg_watch_seconds'], 1, ',', '.').'s' : '—' }}</b><span>Xem trung bình</span></div>
            @endif
        </div>
        @if(count($hist) >= 2)
            <div class="spark-wrap"><span class="small muted">{{ $isPost ? 'Lượt hiển thị' : 'Lượt xem' }} theo thời gian</span>
                @include('partials.sparkline', ['values' => array_column($hist, 'views'), 'label' => ($isPost ? 'Lượt hiển thị' : 'Lượt xem').' theo thời gian', 'width' => 320])</div>
        @endif
        <p class="small muted">Cập nhật {{ $video->metrics_synced_at?->setTimezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') }}
            · {{ ($mx['source'] ?? '') === 'mock' ? 'Số liệu mô phỏng (fanpage giả lập)' : 'Nguồn: Facebook' }}</p>
    @endif
    @if($video->metrics_error)<div class="alert alert-warning small" style="margin:8px 0 0">{{ $video->metrics_error }}</div>@endif
</div>
