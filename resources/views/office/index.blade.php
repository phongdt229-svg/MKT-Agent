@extends('layouts.app')
@section('title', 'Văn phòng AI')
@push('head')
<style>
    .office-hero { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 14px; }
    .office-hero h1 { margin: 0; font-size: 26px; letter-spacing: -.01em; }
    .office-hero h1 .grad { background: linear-gradient(90deg, #ec4899, #8b5cf6 45%, #06b6d4); -webkit-background-clip: text; background-clip: text; color: transparent; }
    .office-hero p { margin: 4px 0 0; }
    .zone-pills { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 8px; }
    .zone-pills span { font-size: 12px; padding: 3px 10px; border-radius: 999px; background: var(--z); color: #1f2937; font-weight: 600; }
    .theme-bar { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin: -4px 0 14px; font-size: 13px; }
    .theme-now { display: inline-flex; gap: 6px; align-items: center; padding: 5px 12px; border-radius: 999px; font-weight: 600; color: #fff;
        background: linear-gradient(90deg, #db2777, #7c3aed); box-shadow: 0 6px 16px -8px rgba(124, 58, 237, .8); }
    .theme-now.is-preview { background: linear-gradient(90deg, #0ea5e9, #6366f1); }
    .theme-next { color: var(--muted); }
    .theme-pick { display: inline-flex; gap: 6px; align-items: center; white-space: nowrap; }
    .theme-pick select { padding: 5px 8px; border-radius: 8px; font-size: 13px; }

    .office-wrap { position: relative; height: calc(100vh - 230px); min-height: 520px; border-radius: 18px; overflow: hidden;
        background: linear-gradient(180deg, #1e1b4b, #5b21b6 55%, #db2777); box-shadow: 0 20px 50px -20px rgba(91, 33, 182, .55), 0 0 0 1px rgba(255,255,255,.06) inset; }
    #office-canvas { position: absolute; inset: 0; }
    #office-labels { position: absolute; inset: 0; pointer-events: none; z-index: 1; }
    .o-hud, .o-legend, .o-help { z-index: 2; }
    .o-panel { z-index: 3; }

    /* Nhãn tên dạng "viên thuốc" kính mờ: avatar + tên; rê chuột để xem trạng thái & việc đang làm */
    .o-label { pointer-events: auto; cursor: pointer; transform: translateY(-6px); display: flex; align-items: center; gap: 6px; flex-wrap: nowrap; justify-content: center;
        font: 600 12px/1.2 "Segoe UI", system-ui, sans-serif; color: #fff; padding: 3px 9px 3px 3px; border-radius: 999px; white-space: nowrap; max-width: 140px;
        background: rgba(17, 12, 46, .62); backdrop-filter: blur(6px); border: 1.5px solid var(--st, #94a3b8); box-shadow: 0 0 12px -2px var(--st, transparent); transition: max-width .2s, background .2s; }
    .o-label .av { width: 20px; height: 20px; border-radius: 50%; display: grid; place-items: center; font-size: 10px; font-weight: 700; flex: none;
        background: var(--st, #94a3b8); color: #0f172a; }
    .o-label.is-agent .av { background: #fff; font-size: 12px; box-shadow: 0 0 0 2px var(--st); }
    .o-label .nm { overflow: hidden; text-overflow: ellipsis; min-width: 0; }
    .o-label small { display: none; width: 100%; font-weight: 500; font-size: 11px; color: #e9d5ff; white-space: normal; text-align: center; padding: 2px 4px 4px 0; }
    .o-label:hover { max-width: 240px; flex-wrap: wrap; background: rgba(17, 12, 46, .92); z-index: 5; border-radius: 14px; }
    .o-label:hover .nm { overflow: visible; }
    .o-label:hover small { display: block; }
    .o-label.o-manager { font-size: 14px; padding-right: 12px; background: linear-gradient(90deg, rgba(124, 58, 237, .9), rgba(219, 39, 119, .85)); border-color: #f0abfc; max-width: 200px; }
    .o-label.o-manager .av { width: 24px; height: 24px; font-size: 14px; }

    /* Nhãn tên phòng tiện ích (họp, ăn, gym, phim) */
    .o-room { pointer-events: none; display: flex; align-items: center; gap: 6px; white-space: nowrap; font: 700 13px/1 "Segoe UI", system-ui, sans-serif; color: #fff;
        padding: 5px 12px 5px 5px; border-radius: 999px; background: var(--rc); box-shadow: 0 6px 16px -6px var(--rc), 0 0 0 2px rgba(255,255,255,.55) inset; }
    .o-room .ic { width: 22px; height: 22px; border-radius: 50%; background: rgba(255,255,255,.9); display: grid; place-items: center; font-size: 13px; }

    /* Bong bóng lời thoại (việc đang làm) */
    .o-bubble { pointer-events: none; max-width: 210px; white-space: normal; font: 500 12px/1.3 "Segoe UI", system-ui, sans-serif; color: #1f2937;
        background: #fff; padding: 6px 10px; border-radius: 12px; box-shadow: 0 6px 18px rgba(0,0,0,.25); position: relative; animation: o-pop .35s ease-out; }
    .o-bubble::after { content: ''; position: absolute; left: 50%; bottom: -6px; margin-left: -6px; border: 6px solid transparent; border-bottom: 0; border-top-color: #fff; }
    .o-bubble[hidden] { display: none; }
    @keyframes o-pop { from { opacity: 0; transform: translateY(6px) scale(.9); } to { opacity: 1; transform: none; } }

    /* Thẻ số liệu */
    .o-hud { position: absolute; top: 14px; left: 14px; right: 14px; display: flex; gap: 8px; flex-wrap: wrap; pointer-events: none; }
    .o-chip { pointer-events: auto; display: flex; align-items: center; gap: 8px; background: rgba(17, 12, 46, .55); backdrop-filter: blur(8px); color: #e2e8f0;
        padding: 7px 12px 7px 8px; border-radius: 12px; border: 1px solid rgba(255,255,255,.12); border-top: 2px solid var(--c); }
    .o-chip .ic { width: 28px; height: 28px; border-radius: 8px; display: grid; place-items: center; background: rgba(255,255,255,.1); font-size: 15px; }
    .o-chip b { display: block; color: var(--c); font-size: 17px; line-height: 1; }
    .o-chip small { font-size: 11px; color: #cbd5e1; }

    .o-legend { position: absolute; bottom: 14px; left: 14px; background: rgba(17, 12, 46, .55); backdrop-filter: blur(8px); color: #e2e8f0; padding: 7px 12px;
        border-radius: 999px; font-size: 12px; display: flex; gap: 12px; flex-wrap: wrap; border: 1px solid rgba(255,255,255,.12); }
    .o-legend span::before { content: ''; display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-right: 5px; background: var(--c); box-shadow: 0 0 6px var(--c); }
    .o-help { position: absolute; bottom: 14px; right: 14px; color: #e9d5ff; font-size: 11px; background: rgba(17, 12, 46, .5); padding: 5px 10px; border-radius: 999px; }

    /* Bảng chi tiết thành viên */
    .o-panel { position: absolute; top: 80px; right: 14px; width: 310px; max-height: calc(100% - 140px); overflow: auto; background: #fff; border-radius: 16px;
        box-shadow: 0 20px 40px rgba(0,0,0,.35); animation: o-pop .25s ease-out; }
    .o-panel[hidden] { display: none; }
    .o-panel-head { display: flex; gap: 10px; align-items: center; padding: 16px; color: #fff; border-radius: 16px 16px 0 0;
        background: linear-gradient(135deg, var(--st, #8b5cf6), #6d28d9 70%, #db2777); position: relative; }
    .o-panel-head h2 { margin: 0; font-size: 16px; color: #fff; }
    .o-panel-head p { margin: 2px 0 0; opacity: .9; }
    .o-avatar { width: 42px; height: 42px; border-radius: 12px; background: rgba(255,255,255,.95); color: #4c1d95; display: grid; place-items: center; font-weight: 700; font-size: 18px; flex: none; }
    .o-panel .close { position: absolute; top: 8px; right: 10px; border: 0; background: rgba(255,255,255,.2); color: #fff; width: 26px; height: 26px; border-radius: 50%; font-size: 16px; cursor: pointer; }
    .o-panel-body { padding: 14px 16px; }
    .o-panel-body h3 { font-size: 13px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); margin: 14px 0 6px; }
    .o-panel li { margin-bottom: 8px; }
    .o-status { display: inline-block; padding: 3px 10px; border-radius: 999px; background: var(--st); color: #fff; font-size: 12px; font-weight: 600; }
    .o-activity { background: #faf5ff; border-left: 3px solid #a855f7; padding: 8px 10px; border-radius: 8px; }

    .o-msg { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; color: #f5f3ff; font-size: 15px; text-align: center; padding: 20px; }
    .o-msg[hidden] { display: none; }
    @media (max-width: 720px) { .o-chip small { display: none; } .o-panel { left: 14px; width: auto; } .o-help { display: none; } }
</style>
<script type="importmap">
{ "imports": {
    "three": "{{ asset('vendor/three/three.module.js') }}",
    "three/addons/": "{{ asset('vendor/three/addons') }}/"
} }
</script>
@endpush
@section('content')
<div class="office-hero">
    <div>
        <h1>🎨 Văn phòng <span class="grad">Creative AI Studio</span></h1>
        <p class="muted">Phòng marketing 3D: AI Agent và nhân sự đang làm việc theo dữ liệu thật — cập nhật mỗi 5 giây.</p>
        <div class="zone-pills">
            <span style="--z:#e9d5ff">🎨 Creative Lab · AI Agent</span>
            <span style="--z:#c7d2fe">🧭 Strategy Hub · AI Manager</span>
            <span style="--z:#fecdd3">🎬 Trường quay · Sản xuất video</span>
            <span style="--z:#a5f3fc">🎮 Game Zone · Nhân sự rảnh ra chơi</span>
            <span style="--z:#ccfbf1">👥 Team Hub · Nhân sự</span>
            <span style="--z:#dbeafe">🤝 Phòng họp</span>
            <span style="--z:#fed7aa">🍜 Phòng ăn</span>
            <span style="--z:#bbf7d0">🏋️ Gym</span>
            <span style="--z:#fbcfe8">🍿 Phòng chiếu phim</span>
        </div>
    </div>
    <div class="actions">
        <a class="btn btn-secondary" href="#office-list">Xem dạng danh sách</a>
    </div>
</div>
<div class="theme-bar">
    <span class="theme-now {{ $theme['preview'] ? 'is-preview' : '' }}">
        {{ $theme['icon'] }} {{ $theme['preview'] ? 'Đang xem thử' : 'Giao diện' }}: {{ $theme['name'] }}{{ $theme['key'] === 'tet' ? ' '.$theme['can_chi'] : '' }}
        @if (! $theme['preview'] && $theme['until']) <small style="opacity:.85;font-weight:500">· tới {{ $theme['until'] }}</small> @endif
    </span>
    @if ($theme['next'])
        <span class="theme-next">Sắp tới: {{ $theme['next']['icon'] }} <b>{{ $theme['next']['name'] }}</b> ({{ $theme['next']['date'] }}, còn {{ $theme['next']['days'] }} ngày) — chuẩn bị chiến dịch nhé!</span>
    @endif
    <form method="GET" action="{{ route('office') }}" class="theme-pick">
        <label for="theme-select" class="small muted">Xem thử:</label>
        <select id="theme-select" name="theme" onchange="this.form.submit()">
            <option value="">Tự động theo ngày</option>
            @foreach ($themeOptions as $key => $label)
                <option value="{{ $key }}" @selected($theme['preview'] && $theme['key'] === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <noscript><button class="btn btn-sm" type="submit">Xem</button></noscript>
    </form>
</div>

<div class="office-wrap" id="office"
     data-state-url="{{ route('office.state') }}"
     data-labels='@json($labels)'
     data-theme='@json($theme)'>
    <div id="office-canvas" role="img" aria-label="Mô phỏng 3D văn phòng marketing: Creative Lab của AI Agent bên trái, Strategy Hub của AI Manager ở giữa, trường quay video phía trước, Team Hub của nhân sự bên phải; dãy phòng họp, phòng ăn, gym và phòng chiếu phim ở phía trước"></div>
    <div id="office-labels"></div>
    <div class="o-msg" id="office-msg">Đang dựng studio…</div>
    <div class="o-hud" id="office-hud" aria-live="polite"></div>
    <div class="o-legend">
        <span style="--c:#22c55e">Đang làm việc</span>
        <span style="--c:#a855f7">Đang lập kế hoạch</span>
        <span style="--c:#f59e0b">Chờ kiểm tra</span>
        <span style="--c:#ef4444">Bị chặn</span>
        <span style="--c:#94a3b8">Đang rảnh</span>
        <span style="--c:#475569">Đã tắt</span>
    </div>
    <div class="o-help">Kéo để xoay · cuộn để phóng to · rê chuột vào tên để xem việc đang làm</div>
    <aside class="o-panel" id="office-panel" hidden aria-live="polite"></aside>
</div>

<div class="card table-wrap" id="office-list" style="margin-top:18px">
    <h2>Danh sách thành viên</h2>
    <table>
        <thead><tr><th>Thành viên</th><th>Loại</th><th>Trạng thái</th><th>Hoạt động hiện tại</th></tr></thead>
        <tbody id="office-table"><tr><td colspan="4" class="empty">Đang tải…</td></tr></tbody>
    </table>
</div>

<script type="module" src="{{ asset('js/office.js') }}?v=14"></script>
@endsection
