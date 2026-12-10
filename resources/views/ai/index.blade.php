@extends('layouts.app')
@section('title', 'AI Manager')
@section('content')
<div class="page-head">
    <div><h1>AI Manager</h1><p class="muted">Nhập mục tiêu Marketing — AI lập kế hoạch đề xuất, con người phê duyệt trước khi tạo nhiệm vụ.</p></div>
</div>

@can('ai.plan')
<form class="card" method="POST" action="{{ route('ai.plans.store') }}">
    @csrf
    <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
    <h2>Yêu cầu lập kế hoạch</h2>
    <div class="alert alert-ai small">AI chỉ đề xuất. Không có bài đăng, quảng cáo hay chi tiêu nào được thực hiện tự động. Đừng nhập mật khẩu, API key hoặc dữ liệu cá nhân không cần thiết.</div>
    <div class="field"><label for="objective">Mục tiêu kinh doanh / Marketing *</label>
        <textarea id="objective" name="objective" required minlength="10" placeholder="VD: Tăng 30% khách hàng tiềm năng B2B cho phần mềm kế toán trong quý 1">{{ old('objective', request('objective')) }}</textarea></div>
    <div class="grid grid-2">
        <div class="field"><label for="campaign_id">Chiến dịch liên quan</label>
            <select id="campaign_id" name="campaign_id"><option value="">(không gắn chiến dịch)</option>
                @foreach($campaigns as $c)<option value="{{ $c->id }}" @selected((string) old('campaign_id', $selectedCampaign) === (string) $c->id)>{{ $c->name }}</option>@endforeach
            </select></div>
        <div class="field"><label for="channels">Kênh mong muốn</label>
            <input id="channels" type="text" name="channels" value="{{ old('channels') }}" placeholder="website, facebook, email"></div>
        <div class="field"><label for="product">Sản phẩm / dịch vụ</label>
            <textarea id="product" name="product">{{ old('product') }}</textarea></div>
        <div class="field"><label for="target_audience">Khách hàng mục tiêu</label>
            <textarea id="target_audience" name="target_audience">{{ old('target_audience') }}</textarea></div>
        <div class="field"><label for="market">Khu vực thị trường</label>
            <input id="market" type="text" name="market" value="{{ old('market') }}"></div>
        <div class="field"><label for="kpis">KPI / chỉ số thành công</label>
            <input id="kpis" type="text" name="kpis" value="{{ old('kpis') }}"></div>
        <div class="field"><label for="budget_amount">Ngân sách dự kiến</label>
            <div class="inline-form"><input id="budget_amount" type="number" min="0" step="1000" name="budget_amount" value="{{ old('budget_amount') }}" style="width:200px">
                <label for="budget_currency" class="d-none">Tiền tệ</label>
                <input id="budget_currency" type="text" name="budget_currency" value="{{ old('budget_currency', 'VND') }}" maxlength="3" style="width:70px"></div></div>
        <div class="field"><label>Thời gian thực hiện</label>
            <div class="inline-form"><input aria-label="Bắt đầu" type="date" name="period_start" value="{{ old('period_start', request('period_start')) }}"> – <input aria-label="Kết thúc" type="date" name="period_end" value="{{ old('period_end', request('period_end')) }}"></div></div>
    </div>
    <div class="field"><label for="brand_notes">Thông tin thương hiệu / sản phẩm tham chiếu</label>
        <textarea id="brand_notes" name="brand_notes">{{ old('brand_notes') }}</textarea></div>
    <div class="field"><label for="constraints">Ràng buộc / điều không được phép</label>
        <textarea id="constraints" name="constraints">{{ old('constraints') }}</textarea></div>
    <button class="btn">✨ Gửi cho AI Manager</button>
</form>
@endcan

<div class="card table-wrap">
    <h2>Các kế hoạch đề xuất</h2>
    @if($plans->isEmpty())
        <p class="empty">Chưa có kế hoạch nào.</p>
    @else
    <table>
        <thead><tr><th>Mục tiêu</th><th>Chiến dịch</th><th>Trạng thái</th><th>Phiên bản</th><th>Người yêu cầu</th><th>Thời gian</th></tr></thead>
        <tbody>
        @foreach($plans as $p)
            <tr>
                <td><a href="{{ route('ai.plans.show', $p) }}">{{ \Illuminate\Support\Str::limit($p->title, 80) }}</a></td>
                <td>{{ $p->campaign?->name ?? '—' }}</td>
                <td>@include('partials.status', ['value' => $p->status, 'label' => $p->statusLabel()])</td>
                <td>v{{ $p->current_version }}</td>
                <td>{{ $p->requester?->name }}</td>
                <td class="muted">{{ $p->created_at->format('d/m/Y H:i') }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    {{ $plans->links() }}
    @endif
</div>
@endsection
