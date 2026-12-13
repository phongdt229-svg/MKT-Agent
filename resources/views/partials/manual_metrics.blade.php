{{-- Số liệu nhập tay cho bài đăng tay. Tham số: $video, $action --}}
@php $mx = $video->metrics ?? []; @endphp
<div class="card" id="metrics">
    <h2>📈 Số liệu bài đăng (nhập tay)</h2>
    <p class="small muted">Xem số trên Meta Business Suite rồi nhập vào đây. Số này được tính vào báo cáo hiệu quả và KPI chiến dịch.
        @if($video->metrics_synced_at) Cập nhật {{ $video->metrics_synced_at->setTimezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') }}.@endif</p>
    <form method="POST" action="{{ $action }}">@csrf
        <div class="grid grid-4">
            @foreach(['views' => 'Lượt xem', 'reach' => 'Tiếp cận', 'impressions' => 'Lượt hiển thị', 'reactions' => 'Cảm xúc', 'comments' => 'Bình luận', 'shares' => 'Chia sẻ', 'clicks' => 'Lượt click'] as $k => $label)
                <div class="field"><label for="m-{{ $k }}">{{ $label }}</label>
                    <input id="m-{{ $k }}" name="{{ $k }}" type="number" min="0" value="{{ old($k, $mx[$k] ?? '') }}"></div>
            @endforeach
        </div>
        <button class="btn btn-secondary">Lưu số liệu</button>
    </form>
</div>
