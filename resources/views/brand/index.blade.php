@extends('layouts.app')
@section('title', 'Thương hiệu')
@section('content')
@php
    $list = fn ($f) => implode("\n", old($f) !== null ? [old($f)] : ($profile->{$f} ?? []));
    $checked = session('brand_check');
@endphp
<div class="page-head">
    <div>
        <h1>🏷️ Thương hiệu &amp; sản phẩm</h1>
        <p class="muted">Dữ liệu đã xác nhận về thương hiệu, sản phẩm, giá và ưu đãi. <strong>Mọi yêu cầu gửi AI</strong> (kế hoạch, kịch bản video, bài viết của Agent) đều kèm dữ liệu này để AI viết đúng giọng và không bịa giá.</p>
    </div>
    @if($profile->exists && $profile->editor)<p class="small muted">Cập nhật bởi {{ $profile->editor->name }} · {{ $profile->updated_at->format('d/m/Y H:i') }}</p>@endif
</div>

@if(! $context)
    <div class="alert alert-info">Chưa có hồ sơ thương hiệu. @if($canEdit)Điền các mục bên dưới — chỉ cần tên, giọng văn và vài sản phẩm là AI đã viết sát hơn nhiều.@else Nhờ Manager / Team Leader điền giúp.@endif</div>
@endif

<div class="brand-grid">
<div>
    <form method="POST" action="{{ route('brand.update') }}" class="card">
        @csrf @method('PUT')
        <h2>Hồ sơ thương hiệu</h2>
        <fieldset @disabled(! $canEdit) class="plain">
        <div class="grid grid-2">
            <div class="field"><label for="name">Tên thương hiệu</label><input id="name" name="name" maxlength="150" value="{{ old('name', $profile->name) }}" placeholder="VD: ShopNhanh"></div>
            <div class="field"><label for="tagline">Khẩu hiệu</label><input id="tagline" name="tagline" maxlength="255" value="{{ old('tagline', $profile->tagline) }}" placeholder="VD: Bán hàng nhẹ tênh"></div>
        </div>
        <div class="field"><label for="description">Giới thiệu ngắn</label>
            <textarea id="description" name="description" rows="3" maxlength="3000" placeholder="Doanh nghiệp làm gì, khác biệt ở đâu…">{{ old('description', $profile->description) }}</textarea></div>
        <div class="grid grid-2">
            <div class="field"><label for="voice">Giọng văn</label>
                <textarea id="voice" name="voice" rows="3" maxlength="2000" placeholder="VD: thân thiện, xưng “mình – bạn”, câu ngắn, emoji vừa phải">{{ old('voice', $profile->voice) }}</textarea></div>
            <div class="field"><label for="audience">Khách hàng mục tiêu</label>
                <textarea id="audience" name="audience" rows="3" maxlength="2000" placeholder="VD: chủ shop online 25–40 tuổi, bán trên Facebook/Shopee">{{ old('audience', $profile->audience) }}</textarea></div>
        </div>
        <div class="grid grid-2">
            <div class="field"><label for="dos">Nên làm <span class="hint">(mỗi dòng 1 ý)</span></label>
                <textarea id="dos" name="dos" rows="4" placeholder="Luôn kèm lời kêu gọi dùng thử">{{ $list('dos') }}</textarea></div>
            <div class="field"><label for="donts">Không nên <span class="hint">(mỗi dòng 1 ý)</span></label>
                <textarea id="donts" name="donts" rows="4" placeholder="Không so sánh, chê đối thủ">{{ $list('donts') }}</textarea></div>
        </div>
        <div class="grid grid-2">
            <div class="field"><label for="banned_words">🚫 Từ cấm <span class="hint">(mỗi dòng 1 từ)</span></label>
                <textarea id="banned_words" name="banned_words" rows="4" placeholder="rẻ nhất&#10;cam kết 100%&#10;số 1 Việt Nam">{{ $list('banned_words') }}</textarea>
                <div class="hint">AI được dặn không dùng; nội dung có từ cấm sẽ bị gắn cờ đỏ khi duyệt.</div></div>
            <div class="field"><label for="approved_claims">✅ Câu khẳng định / số liệu đã duyệt <span class="hint">(mỗi dòng 1 câu)</span></label>
                <textarea id="approved_claims" name="approved_claims" rows="4" placeholder="Hơn 5.000 shop đang dùng&#10;Dùng thử miễn phí 14 ngày">{{ $list('approved_claims') }}</textarea>
                <div class="hint">AI chỉ được nêu số liệu có ở đây hoặc trong sản phẩm.</div></div>
        </div>
        <div class="grid grid-3">
            <div class="field"><label for="hashtags">Hashtag thương hiệu <span class="hint">(mỗi dòng 1)</span></label>
                <textarea id="hashtags" name="hashtags" rows="3" placeholder="#ShopNhanh">{{ $list('hashtags') }}</textarea></div>
            <div class="field"><label for="website">Website</label><input id="website" name="website" type="url" value="{{ old('website', $profile->website) }}" placeholder="https://"></div>
            <div class="field"><label for="contact">Hotline / liên hệ</label><input id="contact" name="contact" maxlength="255" value="{{ old('contact', $profile->contact) }}" placeholder="VD: 1900 1234 · inbox fanpage"></div>
        </div>
        </fieldset>
        @if($canEdit)<button class="btn">💾 Lưu hồ sơ thương hiệu</button>@else<p class="small muted">Chỉ Admin / Manager / Team Leader được sửa.</p>@endif
    </form>

    <div class="card" id="products">
        <h2>Sản phẩm, giá &amp; ưu đãi <span class="small muted">{{ $products->where('is_active', true)->count() }} đang bán</span></h2>
        <div class="table-wrap"><table>
            <thead><tr><th>Sản phẩm</th><th>Giá</th><th>Ưu đãi</th><th></th></tr></thead>
            <tbody>
            @forelse($products as $p)
                <tr @class(['muted' => ! $p->is_active])>
                    <td><strong>{{ $p->name }}</strong>@unless($p->is_active) <span class="badge">Ngừng bán</span>@endunless
                        @if($p->description)<div class="small muted">{{ \Illuminate\Support\Str::limit($p->description, 120) }}</div>@endif
                        @if($p->url)<div class="small"><a href="{{ $p->url }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($p->url, 50) }} ↗</a></div>@endif</td>
                    <td class="nowrap">{{ $p->priceLabel() ?? '—' }}</td>
                    <td>@if($p->activePromo())<span class="badge badge-green">🎁 {{ $p->promo }}</span>@if($p->promo_until)<div class="small muted">đến {{ $p->promo_until->format('d/m/Y') }}</div>@endif
                        @elseif($p->promo)<span class="small muted">Hết hạn: {{ $p->promo }}</span>@else — @endif</td>
                    <td class="nowrap">@if($canEdit)
                        <details class="row-edit"><summary class="btn btn-secondary btn-sm">Sửa</summary>
                            <div class="row-edit-panel">
                                @include('brand._product_form', ['product' => $p, 'action' => route('brand.products.update', $p), 'method' => 'PUT', 'label' => 'Lưu'])
                                <form method="POST" action="{{ route('brand.products.destroy', $p) }}" onsubmit="return confirm('Xóa sản phẩm {{ e($p->name) }}?')">@csrf @method('DELETE')<button class="btn btn-danger btn-sm">Xóa</button></form>
                            </div>
                        </details>@endif</td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">Chưa có sản phẩm nào.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if($canEdit)
            <details class="add-product" @if($products->isEmpty()) open @endif><summary class="btn btn-secondary btn-sm">+ Thêm sản phẩm</summary>
                <div style="margin-top:12px">@include('brand._product_form', ['product' => new \App\Models\BrandProduct(['is_active' => true]), 'action' => route('brand.products.store'), 'method' => 'POST', 'label' => 'Thêm sản phẩm'])</div>
            </details>
        @endif
    </div>
</div>

<aside>
    <div class="card" id="check">
        <h2>🔎 Kiểm tra nội dung</h2>
        <p class="small muted">Dán caption, bài viết hay kịch bản để soát từ cấm và giá / % / số liệu chưa xác nhận. Không gọi AI, không tốn phí.</p>
        <form method="POST" action="{{ route('brand.check') }}">@csrf
            <textarea name="text" rows="6" maxlength="20000" required placeholder="Dán nội dung vào đây…">{{ old('text') }}</textarea>
            <button class="btn btn-secondary" style="margin-top:8px">Kiểm tra</button>
        </form>
        @if(is_array($checked))
            @include('partials.brand_issues', ['issues' => $checked, 'okText' => 'Không thấy vấn đề nào theo hồ sơ thương hiệu.'])
        @endif
    </div>
    <div class="card">
        <h2>🤖 AI sẽ nhận được</h2>
        @if($context)
            <p class="small muted">Khối này được gửi kèm mọi yêu cầu AI ({{ number_format(mb_strlen($context)) }} ký tự).</p>
            <details><summary class="small">Xem nội dung</summary><pre class="brand-context">{{ $context }}</pre></details>
        @else
            <p class="small muted">Chưa có — AI đang viết mà không biết gì về thương hiệu của bạn.</p>
        @endif
    </div>
</aside>
</div>
@endsection
