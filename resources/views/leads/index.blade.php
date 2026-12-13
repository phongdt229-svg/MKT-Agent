@extends('layouts.app')
@section('title', 'Khách tiềm năng')
@section('content')
<div class="page-head"><div><h1>🧲 Khách tiềm năng</h1>
    <p class="muted">Tạo form, gửi đường dẫn cho khách hoặc gắn nút trên website. Muốn biết khách đến từ đâu, tạo link theo dõi trỏ tới form.</p></div>
    <form method="GET" class="actions filter-inline"><select name="status" onchange="this.form.submit()" aria-label="Trạng thái"><option value="">Mọi trạng thái</option>
        @foreach(\App\Models\Lead::STATUSES as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach</select></form></div>

<div class="card table-wrap">
    <h2>Danh sách khách</h2>
    @if($leads->isEmpty())<p class="empty">Chưa có khách nào.</p>@else
    <table>
        <thead><tr><th>Khách</th><th>Nội dung</th><th>Nguồn</th><th>Gửi lúc</th><th>Trạng thái</th><th></th></tr></thead>
        <tbody>@foreach($leads as $lead)
            <tr>
                <td><strong>{{ $lead->name }}</strong><div class="small"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $lead->phone) }}">{{ $lead->phone }}</a></div></td>
                <td>{{ $lead->note }}</td>
                <td>{{ $lead->source ?: '—' }}<div class="small muted">{{ $lead->form?->title }}</div></td>
                <td class="nowrap">{{ $lead->created_at->setTimezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') }}</td>
                <td><form method="POST" action="{{ route('leads.update', $lead) }}">@csrf @method('PUT')<select name="status" onchange="this.form.submit()" aria-label="Trạng thái của {{ $lead->name }}">
                    @foreach(\App\Models\Lead::STATUSES as $k => $l)<option value="{{ $k }}" @selected($lead->status === $k)>{{ $l }}</option>@endforeach</select></form></td>
                <td><form method="POST" action="{{ route('leads.destroy', $lead) }}" onsubmit="return confirm('Xóa hẳn khách này?')">@csrf @method('DELETE')<button class="btn btn-danger btn-sm">Xóa</button></form></td>
            </tr>
        @endforeach</tbody>
    </table>
    {{ $leads->links() }}
    @endif
</div>

<div class="card table-wrap">
    <h2>Form thu khách</h2>
    <form method="POST" action="{{ route('leads.forms.store') }}">@csrf
        <div class="grid grid-2">
            <div class="field"><label for="title">Tiêu đề *</label><input id="title" name="title" value="{{ old('title') }}" required maxlength="150" placeholder="VD: Gọi cứu hộ xe"></div>
            <div class="field"><label for="campaign_id">Chiến dịch</label><select id="campaign_id" name="campaign_id"><option value="">— Không —</option>
                @foreach($campaigns as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
        </div>
        <div class="field"><label for="intro">Lời giới thiệu</label><input id="intro" name="intro" value="{{ old('intro') }}" maxlength="500"></div>
        <button class="btn">Tạo form</button>
    </form>
    @if($forms->isNotEmpty())
    <table>
        <thead><tr><th>Form</th><th>Đường dẫn</th><th class="num">Khách</th><th></th></tr></thead>
        <tbody>@foreach($forms as $f)
            <tr><td>{{ $f->title }}<div class="small muted">{{ $f->campaign?->name }}@unless($f->enabled) · đang tắt @endunless</div></td>
                <td><code>{{ route('leads.public', $f->code) }}</code></td>
                <td class="num">{{ $f->leads_count }}</td>
                <td><form method="POST" action="{{ route('leads.forms.toggle', $f) }}">@csrf<button class="btn btn-secondary btn-sm">{{ $f->enabled ? 'Tắt' : 'Bật' }}</button></form></td></tr>
        @endforeach</tbody>
    </table>
    @endif
</div>
@endsection
