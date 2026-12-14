<form method="POST" action="{{ $action }}" enctype="multipart/form-data">
    @csrf @if($method !== 'POST') @method($method) @endif
    <div class="field"><label for="title">Tiêu đề *</label>
        <input id="title" name="title" required maxlength="200" value="{{ old('title', $doc->title) }}" placeholder="VD: Chính sách giao hàng & đổi trả"></div>
    <div class="grid grid-2">
        <div class="field"><label for="category">Loại tài liệu</label>
            <select id="category" name="category">
                @foreach(\App\Models\KnowledgeDoc::CATEGORIES as $k => $catLabel)
                    <option value="{{ $k }}" @selected(old('category', $doc->category ?? 'other') === $k)>{{ $catLabel }}</option>
                @endforeach
            </select></div>
        <div class="field"><label for="brand_product_id">Thuộc sản phẩm</label>
            <select id="brand_product_id" name="brand_product_id"><option value="">— Chung —</option>
                @foreach($products as $p)<option value="{{ $p->id }}" @selected(old('brand_product_id', $doc->brand_product_id) == $p->id)>{{ $p->name }}</option>@endforeach
            </select></div>
    </div>
    <div class="field"><label for="content">Nội dung</label>
        <textarea id="content" name="content" rows="10" maxlength="{{ \App\Models\KnowledgeDoc::MAX_LENGTH }}" placeholder="Dán nội dung: mô tả sản phẩm, câu hỏi thường gặp, chính sách, bảng giá… Mỗi ý nên xuống dòng để AI lấy đúng đoạn cần.">{{ old('content', $doc->content) }}</textarea>
        <div class="hint">Hoặc tải file chữ bên dưới (file sẽ thay cho nội dung đang có). Word / PDF: sao chép nội dung rồi dán vào đây.</div></div>
    <div class="field"><label for="file">Tải file (.txt, .md, .csv · tối đa 2 MB)</label>
        <input id="file" type="file" name="file" accept=".txt,.md,.csv,text/plain,text/markdown,text/csv">
        @if($doc->source_name)<div class="hint">Đang dùng nội dung từ file: {{ $doc->source_name }}</div>@endif</div>
    <div class="field"><label for="tags">Từ khóa <span class="hint">(cách nhau dấu phẩy, giúp AI tìm đúng tài liệu)</span></label>
        <input id="tags" name="tags" maxlength="500" value="{{ old('tags', implode(', ', $doc->tags ?? [])) }}" placeholder="VD: giao hàng, đổi trả, bảo hành"></div>
    <div class="field">
        <label class="checkbox"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $doc->exists ? $doc->is_active : true))> Đang dùng (AI được tra cứu tài liệu này)</label>
        <label class="checkbox"><input type="checkbox" name="always_include" value="1" @checked(old('always_include', $doc->always_include))> Luôn gửi kèm mọi yêu cầu AI</label>
        <div class="hint">Chỉ bật "luôn gửi kèm" cho tài liệu ngắn và quan trọng (VD: chính sách chung), vì mỗi lần gửi đều tốn thêm token.</div>
    </div>
    <button class="btn">{{ $label }}</button>
</form>
