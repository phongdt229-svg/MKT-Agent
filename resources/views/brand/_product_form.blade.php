<form method="POST" action="{{ $action }}" class="product-form">
    @csrf @if($method !== 'POST') @method($method) @endif
    <div class="grid grid-2">
        <div class="field"><label>Tên sản phẩm / gói</label><input name="name" required maxlength="150" value="{{ $product->name }}"></div>
        <div class="field"><label>Giá (đ)</label>
            <div style="display:flex;gap:6px"><input name="price" inputmode="numeric" value="{{ $product->price !== null ? number_format($product->price, 0, ',', '.') : '' }}" placeholder="199.000">
                <input name="price_note" maxlength="60" value="{{ $product->price_note }}" placeholder="/tháng" style="max-width:110px"></div></div>
    </div>
    <div class="field"><label>Mô tả / điểm nổi bật</label><textarea name="description" rows="2" maxlength="2000">{{ $product->description }}</textarea></div>
    <div class="grid grid-2">
        <div class="field"><label>Ưu đãi đang chạy</label><input name="promo" maxlength="255" value="{{ $product->promo }}" placeholder="VD: Giảm 20% tháng đầu"></div>
        <div class="field"><label>Ưu đãi đến hết ngày</label><input type="date" name="promo_until" value="{{ $product->promo_until?->format('Y-m-d') }}"></div>
    </div>
    <div class="grid grid-2">
        <div class="field"><label>Link sản phẩm</label><input type="url" name="url" maxlength="255" value="{{ $product->url }}" placeholder="https://"></div>
        <div class="field"><label class="checkbox" style="margin-top:28px"><input type="checkbox" name="is_active" value="1" @checked($product->is_active)> Đang bán (AI được nhắc tới)</label></div>
    </div>
    <button class="btn btn-sm">{{ $label }}</button>
</form>
