@extends('layouts.app')
@section('title', 'Link theo dõi')
@section('content')
<div class="page-head"><div><h1>🔗 Link theo dõi</h1>
    <p class="muted">Dùng link ngắn trong bài đăng, quảng cáo hoặc tin nhắn để biết khách bấm từ đâu. Người ngoài chỉ mở được link khi app chạy trên máy chủ có địa chỉ công khai.</p></div></div>
@if($canManage)
<div class="card">
    <h2>Tạo link</h2>
    <form method="POST" action="{{ route('links.store') }}">@csrf
        <div class="grid grid-2">
            <div class="field"><label for="name">Tên link *</label><input id="name" name="name" value="{{ old('name') }}" required maxlength="150"></div>
            <div class="field"><label for="target_url">Địa chỉ đích *</label><input id="target_url" name="target_url" type="url" value="{{ old('target_url') }}" required maxlength="2000" placeholder="https://..."></div>
            <div class="field"><label for="utm_source">Nguồn (utm_source) *</label><input id="utm_source" name="utm_source" value="{{ old('utm_source', 'facebook') }}" required maxlength="60"></div>
            <div class="field"><label for="utm_medium">Kênh (utm_medium) *</label><input id="utm_medium" name="utm_medium" value="{{ old('utm_medium', 'social') }}" required maxlength="60"></div>
            <div class="field"><label for="campaign_id">Chiến dịch</label><select id="campaign_id" name="campaign_id"><option value="">— Không —</option>
                @foreach($campaigns as $c)<option value="{{ $c->id }}" @selected(old('campaign_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        </div>
        <button class="btn">Tạo link</button>
    </form>
</div>
@endif
<div class="card table-wrap">
    @if($links->isEmpty())
        <p class="empty">Chưa có link nào.</p>
    @else
    <table>
        <thead><tr><th>Link</th><th>Link ngắn</th><th>Nguồn / kênh</th><th class="num">Lượt bấm</th><th>Bấm gần nhất</th><th></th></tr></thead>
        <tbody>
        @foreach($links as $l)
            <tr>
                <td><strong>{{ $l->name }}</strong><div class="small muted">{{ \Illuminate\Support\Str::limit($l->target_url, 60) }}@if($l->campaign) · {{ $l->campaign->name }}@endif</div></td>
                <td><code>{{ $l->shortUrl() }}</code></td>
                <td>{{ $l->utm_source }} / {{ $l->utm_medium }}</td>
                <td class="num">{{ number_format($l->clicks, 0, ',', '.') }}</td>
                <td class="nowrap">{{ $l->last_clicked_at?->setTimezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') ?? '—' }}</td>
                <td class="actions">@if($canManage)<form method="POST" action="{{ route('links.destroy', $l) }}" onsubmit="return confirm('Xóa link này? Link đã chia sẻ sẽ không còn mở được.')">@csrf @method('DELETE')<button class="btn btn-danger btn-sm">Xóa</button></form>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    {{ $links->links() }}
    @endif
</div>
@endsection
