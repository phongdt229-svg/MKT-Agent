@extends('layouts.app')
@section('title', 'Kho kiến thức')
@section('content')
<div class="page-head">
    <div>
        <h1>📚 Kho kiến thức</h1>
        <p class="muted">Tài liệu đã xác nhận (FAQ, chính sách, mô tả sản phẩm chi tiết, bảng giá…). Khi viết kịch bản, caption, kế hoạch hay làm nhiệm vụ, AI tự lấy <strong>vài đoạn liên quan nhất</strong> tới yêu cầu, giúp viết đúng sản phẩm và không bịa. Tra cứu không gọi AI nên không tốn phí.</p>
    </div>
    <p class="small muted">{{ $totals['active'] }} / {{ $totals['all'] }} tài liệu đang dùng</p>
</div>

<div class="brand-grid">
<div>
    <form method="GET" action="{{ route('knowledge.index') }}" class="card filters" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end">
        <input type="text" name="q" value="{{ $q }}" placeholder="Tìm theo tiêu đề / nội dung" aria-label="Tìm tài liệu" style="flex:1;min-width:180px">
        <select name="category" aria-label="Loại tài liệu"><option value="">Tất cả loại</option>
            @foreach(\App\Models\KnowledgeDoc::CATEGORIES as $k => $catLabel)<option value="{{ $k }}" @selected($category === $k)>{{ $catLabel }}</option>@endforeach
        </select>
        <button class="btn btn-secondary btn-sm">Lọc</button>
    </form>

    <div class="card table-wrap">
        @if($docs->isEmpty())
            <p class="empty">@if($q || $category)Không tìm thấy tài liệu phù hợp.@else Chưa có tài liệu nào. @if($canEdit)Thêm tài liệu đầu tiên ở khung bên phải: FAQ, chính sách giao hàng / đổi trả hay mô tả chi tiết sản phẩm là hữu ích nhất.@endif @endif</p>
        @else
        <table>
            <thead><tr><th>Tài liệu</th><th>Loại</th><th class="num">AI đã dùng</th><th></th></tr></thead>
            <tbody>
            @foreach($docs as $d)
                <tr @class(['muted' => ! $d->is_active])>
                    <td><strong>{{ $d->title }}</strong>
                        @if($d->always_include)<span class="badge badge-green">Luôn gửi kèm</span>@endif
                        @unless($d->is_active)<span class="badge">Tạm tắt</span>@endunless
                        <div class="small muted">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $d->content), 140) }}</div>
                        <div class="small muted">{{ number_format(mb_strlen($d->content), 0, ',', '.') }} ký tự @if($d->product) · {{ $d->product->name }}@endif @if($d->tags) · {{ implode(', ', $d->tags) }}@endif @if($d->source_name) · 📄 {{ $d->source_name }}@endif</div></td>
                    <td class="small">{{ $d->categoryLabel() }}</td>
                    <td class="num">{{ $d->used_count }}</td>
                    <td class="nowrap">@if($canEdit)
                        <a class="btn btn-secondary btn-sm" href="{{ route('knowledge.edit', $d) }}">Sửa</a>
                        <form method="POST" action="{{ route('knowledge.destroy', $d) }}" style="display:inline" onsubmit="return confirm('Xóa tài liệu này?')">@csrf @method('DELETE')<button class="btn btn-danger btn-sm">Xóa</button></form>
                    @endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        {{ $docs->links() }}
        @endif
    </div>
</div>

<aside>
    @if($canEdit)
    <div class="card" id="add">
        <h2>+ Thêm tài liệu</h2>
        @include('knowledge._form', ['doc' => new \App\Models\KnowledgeDoc(['is_active' => true, 'category' => 'other']), 'action' => route('knowledge.store'), 'method' => 'POST', 'label' => 'Thêm vào kho'])
    </div>
    @endif
    <div class="card" id="test">
        <h2>🔎 Thử tra cứu</h2>
        <p class="small muted">Nhập tiêu đề / brief giống khi tạo video để xem AI sẽ nhận được tài liệu nào. Không gọi AI.</p>
        <form method="GET" action="{{ route('knowledge.index') }}#test">
            <textarea name="test" rows="3" maxlength="2000" placeholder="VD: Video giới thiệu chính sách đổi trả 30 ngày">{{ $test }}</textarea>
            <button class="btn btn-secondary" style="margin-top:8px">Xem AI nhận gì</button>
        </form>
        @if($testResult !== null)
            @if($testResult->isEmpty())
                <p class="small muted" style="margin-top:10px">Không có tài liệu nào liên quan, AI chỉ dùng hồ sơ thương hiệu và brief.</p>
            @else
                <ol class="small" style="margin-top:10px;padding-left:18px">
                @foreach($testResult as $x)
                    <li style="margin-bottom:8px"><strong>{{ $x['doc']->title }}</strong>
                        <span class="muted">({{ $x['doc']->always_include ? 'luôn gửi kèm' : 'điểm '.$x['score'] }} · {{ number_format(mb_strlen($x['excerpt']), 0, ',', '.') }} ký tự)</span>
                        <details><summary>Đoạn gửi cho AI</summary><pre class="brand-context">{{ $x['excerpt'] }}</pre></details></li>
                @endforeach
                </ol>
            @endif
        @endif
    </div>
</aside>
</div>
@endsection
