@extends('layouts.app')
@section('title', 'Tạo Agent từ mô tả công việc')
@include('agents.partials.styles')
@push('head')
<style>
    .ag-modes { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-bottom: 14px; }
    .ag-mode { border: 2px solid var(--border); border-radius: 12px; padding: 14px; cursor: pointer; display: flex; gap: 10px; align-items: flex-start; font-weight: normal; margin: 0; }
    .ag-mode:has(input:checked) { border-color: var(--primary); background: #f5f8ff; }
    .ag-mode:has(input:disabled) { opacity: .55; cursor: not-allowed; }
    .ag-mode input { width: auto; margin-top: 3px; }
    .ag-mode b { display: block; margin-bottom: 2px; }
    .ag-examples { display: flex; flex-direction: column; gap: 8px; }
    .ag-examples button { text-align: left; background: #f8f9fc; border: 1px dashed #cfd4dc; border-radius: 8px; padding: 8px 10px; font: inherit; font-size: 13px; cursor: pointer; color: var(--text); }
    .ag-examples button:hover { border-color: var(--primary); background: #f5f8ff; }
    .ag-steps { margin: 0; padding-left: 18px; font-size: 13px; color: #344054; }
    .ag-steps li { margin-bottom: 6px; }
    @media (max-width: 760px) { .ag-modes { grid-template-columns: 1fr; } }
</style>
@endpush
@section('content')
<p class="small"><a href="{{ route('agents.index') }}">← Agent AI</a></p>
<div class="ad-hero">
    <div class="head"><div>
        <h1>✨ Tạo Agent mới từ mô tả công việc</h1>
        <div class="sub">Mô tả việc bạn muốn giao như khi tuyển một nhân viên mới. Hệ thống soạn sẵn tên, vai trò, năng lực và hướng dẫn làm việc; bạn xem lại, chỉnh sửa rồi mới lưu.</div>
    </div></div>
</div>

<div class="ad-two" style="grid-template-columns: minmax(0, 2fr) minmax(0, 1fr)">
    <form class="card" method="POST" action="{{ route('agents.generate.store') }}">
        @csrf
        <div class="field">
            <label for="job_description">Mô tả công việc *</label>
            <textarea id="job_description" name="job_description" rows="8" required minlength="15" maxlength="4000"
                placeholder="VD: Viết chuỗi email chăm sóc khách hàng sau khi mua, nhắc dùng sản phẩm, giới thiệu ưu đãi mua lại; giọng văn thân thiện…">{{ old('job_description') }}</textarea>
            <div class="hint">Nêu rõ: việc cần làm, kết quả mong muốn, kênh / đối tượng, điều cần tránh. Không ghi mật khẩu hay API key.</div>
            @error('job_description')<div class="error-text">{{ $message }}</div>@enderror
        </div>

        <div class="ag-modes" role="radiogroup" aria-label="Cách soạn">
            <label class="ag-mode"><input type="radio" name="mode" value="template" @checked(old('mode', 'template') === 'template')>
                <span><b>⚡ Mẫu tự động</b><span class="small muted">Miễn phí, có ngay. Nhận diện chuyên môn trong mô tả và điền theo mẫu chuẩn.</span></span></label>
            <label class="ag-mode"><input type="radio" name="mode" value="ai" @checked(old('mode') === 'ai') @disabled(! $aiReady)>
                <span><b>🤖 AI soạn</b><span class="small muted">
                    @if($aiReady)
                        AI Manager ({{ $aiModel }}) viết hướng dẫn chi tiết hơn. Có tính token, trong giới hạn ngân sách AI.
                    @else
                        Chưa dùng được: AI Manager hoặc Provider của nó đang tắt.
                    @endif
                </span></span></label>
        </div>

        <div class="actions">
            <button class="btn">Soạn bản nháp Agent →</button>
            <a class="btn btn-secondary" href="{{ route('agents.create') }}">Tự điền form trống</a>
        </div>
    </form>

    <div>
        <div class="card">
            <h2>Ví dụ mô tả</h2>
            <div class="ag-examples">
                @foreach($examples as $ex)
                    <button type="button" data-example="{{ $ex }}">{{ $ex }}</button>
                @endforeach
            </div>
        </div>
        <div class="card">
            <h2>Sau khi soạn</h2>
            <ol class="ag-steps">
                <li>Mở form "Thêm Agent" đã điền sẵn bản nháp.</li>
                <li>Kiểm tra tên, mã, Provider, hướng dẫn; sửa nếu cần.</li>
                <li>Bấm <strong>Lưu</strong>: Agent mới xuất hiện trong Đội ngũ Agent và AI Manager có thể giao việc cho Agent này.</li>
            </ol>
            <p class="small muted" style="margin:8px 0 0">Agent chỉ tạo bản nháp để người duyệt; không tự đăng bài, gửi tin hay chi tiền.</p>
        </div>
    </div>
</div>
<script>
document.querySelectorAll('[data-example]').forEach(b => b.addEventListener('click', () => {
    const t = document.getElementById('job_description');
    t.value = b.dataset.example;
    t.focus();
}));
</script>
@endsection
