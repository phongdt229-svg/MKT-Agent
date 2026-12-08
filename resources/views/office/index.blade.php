@extends('layouts.app')
@section('title', 'Văn phòng AI')
@push('head')
<style>
    .office-wrap { position: relative; height: calc(100vh - 210px); min-height: 480px; border-radius: 10px; overflow: hidden; background: #0f172a; border: 1px solid var(--border); }
    #office-canvas { position: absolute; inset: 0; }
    #office-labels { position: absolute; inset: 0; pointer-events: none; z-index: 1; }
    .o-hud, .o-legend, .o-help { z-index: 2; }
    .o-panel { z-index: 3; }
    .o-label { pointer-events: auto; cursor: pointer; transform: translateY(-6px); text-align: center; font: 600 12px/1.25 system-ui, sans-serif; color: #fff;
        background: rgba(15, 23, 42, .78); padding: 3px 8px; border-radius: 8px; white-space: nowrap; border: 1px solid rgba(255,255,255,.15); max-width: 150px; overflow: hidden; text-overflow: ellipsis; }
    .o-label small { display: block; font-weight: 500; font-size: 11px; }
    .o-label .dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 4px; vertical-align: middle; }
    .o-label.o-manager { font-size: 14px; background: rgba(76, 29, 149, .85); }
    .o-hud { position: absolute; top: 12px; left: 12px; display: flex; gap: 8px; flex-wrap: wrap; }
    .o-chip { background: rgba(15, 23, 42, .8); color: #e2e8f0; padding: 6px 10px; border-radius: 8px; font-size: 12px; border: 1px solid rgba(255,255,255,.12); }
    .o-chip b { color: #fff; font-size: 14px; }
    .o-legend { position: absolute; bottom: 12px; left: 12px; background: rgba(15,23,42,.8); color: #e2e8f0; padding: 8px 10px; border-radius: 8px; font-size: 12px; display: flex; gap: 12px; flex-wrap: wrap; }
    .o-legend span::before { content: ''; display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-right: 5px; background: var(--c); }
    .o-panel { position: absolute; top: 12px; right: 12px; width: 300px; max-height: calc(100% - 24px); overflow: auto; background: #fff; border-radius: 10px; padding: 14px; box-shadow: 0 10px 30px rgba(0,0,0,.35); }
    .o-panel[hidden] { display: none; }
    .o-panel h2 { margin: 0 0 2px; font-size: 16px; }
    .o-panel .close { float: right; border: 0; background: none; font-size: 18px; cursor: pointer; }
    .o-panel li { margin-bottom: 6px; }
    .o-msg { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; color: #cbd5e1; font-size: 15px; text-align: center; padding: 20px; }
    .o-msg[hidden] { display: none; }
    .o-help { position: absolute; bottom: 12px; right: 12px; color: #94a3b8; font-size: 11px; background: rgba(15,23,42,.6); padding: 4px 8px; border-radius: 6px; }
</style>
<script type="importmap">
{ "imports": {
    "three": "{{ asset('vendor/three/three.module.js') }}",
    "three/addons/": "{{ asset('vendor/three/addons') }}/"
} }
</script>
@endpush
@section('content')
<div class="page-head">
    <div><h1>🏢 Văn phòng AI</h1><p class="muted">Mô phỏng 3D các AI Agent và nhân sự đang làm việc — cập nhật theo dữ liệu thật mỗi 5 giây.</p></div>
    <div class="actions"><a class="btn btn-secondary" href="#office-list">Xem dạng danh sách</a></div>
</div>

<div class="office-wrap" id="office"
     data-state-url="{{ route('office.state') }}"
     data-labels='@json($labels)'>
    <div id="office-canvas" role="img" aria-label="Mô phỏng 3D văn phòng: AI Manager ở giữa, khu AI Agent bên trái, khu nhân sự bên phải"></div>
    <div id="office-labels"></div>
    <div class="o-msg" id="office-msg">Đang dựng văn phòng…</div>
    <div class="o-hud" id="office-hud" aria-live="polite"></div>
    <div class="o-legend">
        <span style="--c:#22c55e">Đang làm việc</span>
        <span style="--c:#a855f7">Đang lập kế hoạch</span>
        <span style="--c:#f59e0b">Chờ kiểm tra</span>
        <span style="--c:#ef4444">Bị chặn</span>
        <span style="--c:#94a3b8">Đang rảnh</span>
        <span style="--c:#475569">Đã tắt</span>
    </div>
    <div class="o-help">Kéo để xoay · cuộn để phóng to · bấm vào nhân vật để xem chi tiết</div>
    <aside class="o-panel" id="office-panel" hidden aria-live="polite"></aside>
</div>

<div class="card table-wrap" id="office-list" style="margin-top:18px">
    <h2>Danh sách thành viên</h2>
    <table>
        <thead><tr><th>Thành viên</th><th>Loại</th><th>Trạng thái</th><th>Hoạt động hiện tại</th></tr></thead>
        <tbody id="office-table"><tr><td colspan="4" class="empty">Đang tải…</td></tr></tbody>
    </table>
</div>

<script type="module" src="{{ asset('js/office.js') }}"></script>
@endsection
