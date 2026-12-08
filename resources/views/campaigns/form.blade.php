@extends('layouts.app')
@section('title', $campaign->exists ? 'Sửa chiến dịch' : 'Tạo chiến dịch')
@section('content')
<div class="page-head"><h1>{{ $campaign->exists ? 'Sửa chiến dịch' : 'Tạo chiến dịch' }}</h1></div>

<form class="card" method="POST" action="{{ $campaign->exists ? route('campaigns.update', $campaign) : route('campaigns.store') }}">
    @csrf
    @if($campaign->exists) @method('PUT') @endif
    <div class="field"><label for="name">Tên chiến dịch *</label>
        <input id="name" type="text" name="name" value="{{ old('name', $campaign->name) }}" required maxlength="255"></div>
    <div class="field"><label for="objective">Mục tiêu</label>
        <textarea id="objective" name="objective">{{ old('objective', $campaign->objective) }}</textarea></div>
    <div class="field"><label for="target_audience">Khách hàng mục tiêu</label>
        <textarea id="target_audience" name="target_audience">{{ old('target_audience', $campaign->target_audience) }}</textarea></div>
    <div class="grid grid-3">
        <div class="field"><label for="channels">Kênh</label>
            <input id="channels" type="text" name="channels" value="{{ old('channels', implode(', ', $campaign->channels ?? [])) }}" placeholder="website, facebook, email">
            <div class="hint">Phân tách bằng dấu phẩy</div></div>
        <div class="field"><label for="budget">Ngân sách</label>
            <input id="budget" type="number" step="1000" min="0" name="budget" value="{{ old('budget', $campaign->budget) }}"></div>
        <div class="field"><label for="currency">Tiền tệ</label>
            <input id="currency" type="text" name="currency" maxlength="3" value="{{ old('currency', $campaign->currency ?? 'VND') }}"></div>
        <div class="field"><label for="start_at">Bắt đầu</label>
            <input id="start_at" type="date" name="start_at" value="{{ old('start_at', $campaign->start_at?->toDateString()) }}"></div>
        <div class="field"><label for="end_at">Kết thúc</label>
            <input id="end_at" type="date" name="end_at" value="{{ old('end_at', $campaign->end_at?->toDateString()) }}"></div>
        <div class="field"><label for="status">Trạng thái</label>
            <select id="status" name="status">
                @foreach(\App\Models\Campaign::STATUSES as $k => $v)<option value="{{ $k }}" @selected(old('status', $campaign->status) === $k)>{{ $v }}</option>@endforeach
            </select></div>
        <div class="field"><label for="owner_id">Người phụ trách</label>
            <select id="owner_id" name="owner_id"><option value="">(tôi)</option>
                @foreach($users as $u)<option value="{{ $u->id }}" @selected((int) old('owner_id', $campaign->owner_id) === $u->id)>{{ $u->name }}</option>@endforeach
            </select></div>
    </div>
    <div class="actions">
        <button class="btn">Lưu</button>
        <a class="btn btn-secondary" href="{{ $campaign->exists ? route('campaigns.show', $campaign) : route('campaigns.index') }}">Hủy</a>
    </div>
</form>
@endsection
