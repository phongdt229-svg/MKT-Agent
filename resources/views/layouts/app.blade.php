<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name')) · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('head')
</head>
<body>
<div class="app">
    @php
        $u = auth()->user();
        $can = fn (...$perms) => collect($perms)->contains(fn ($p) => $u->hasPermission($p));
        $canStudio = $can('studio.produce', 'approvals.decide');
        $pendingNav = $u->hasPermission('approvals.decide') ? \App\Models\Approval::where('status', 'pending')->count() : 0;
        // Mục ít dùng nằm trong "Công cụ khác"; tự mở khi đang ở một trang trong đó.
        $moreOpen = request()->routeIs('office', 'tasks.*', 'ai.*', 'links.*', 'reports.channels', 'reports.usage*', 'reports.agent_costs*', 'reports.estimate', 'agents.index', 'agents.create', 'agents.edit', 'providers.*', 'admin.*');
    @endphp
    <aside class="sidebar">
        <a class="brand" href="{{ route('dashboard') }}" aria-label="{{ config('app.name') }} — Trang chủ">@include('partials.logo', ['size' => 32])</a>
        <nav aria-label="Điều hướng chính">
            <a href="{{ route('dashboard') }}" data-tour="dashboard" @class(['active' => request()->routeIs('dashboard')])><span class="ni">🏠</span>Trang chủ</a>

            @if($canStudio)
                <div class="section">Tạo nội dung</div>
                <a href="{{ route('studio.index') }}" data-tour="studio" @class(['active' => request()->routeIs('studio.*')])><span class="ni">🎬</span>Video</a>
                <a href="{{ route('posts.index') }}" data-tour="posts" @class(['active' => request()->routeIs('posts.*')])><span class="ni">📝</span>Bài đăng ảnh / chữ</a>
            @endif
            <a href="{{ route('calendar') }}" data-tour="calendar" @class(['active' => request()->routeIs('calendar')])><span class="ni">📅</span>Lịch nội dung</a>

            <div class="section">Duyệt &amp; kết quả</div>
            @if($can('ai.plan', 'approvals.decide'))
                <a href="{{ route('approvals.index') }}" data-tour="approvals" @class(['active' => request()->routeIs('approvals.*')])><span class="ni">✅</span>Phê duyệt
                    @if($pendingNav)<span class="nav-count" title="{{ $pendingNav }} mục chờ duyệt">{{ $pendingNav > 99 ? '99+' : $pendingNav }}</span>@endif</a>
            @endif
            @if($can('reports.view', 'studio.produce', 'approvals.decide'))
                <a href="{{ route('reports.performance') }}" data-tour="performance" @class(['active' => request()->routeIs('reports.performance')])><span class="ni">📈</span>Hiệu quả bài đăng</a>
            @endif
            @can('agents.view')
                <a href="{{ route('agents.dashboard') }}" @class(['active' => request()->routeIs('agents.dashboard', 'agents.performance')])><span class="ni">🤖</span>Đội ngũ Agent</a>
            @endcan
            @if($can('campaigns.manage', 'approvals.decide'))
                <a href="{{ route('leads.index') }}" @class(['active' => request()->routeIs('leads.*')])><span class="ni">🧲</span>Khách tiềm năng</a>
            @endif

            <div class="section">Chuẩn bị</div>
            <a href="{{ route('brand.index') }}" data-tour="brand" @class(['active' => request()->routeIs('brand.*')])><span class="ni">🏷️</span>Thương hiệu</a>
            <a href="{{ route('knowledge.index') }}" @class(['active' => request()->routeIs('knowledge.*')])><span class="ni">📚</span>Kho kiến thức</a>
            <a href="{{ route('media.index') }}" data-tour="media" @class(['active' => request()->routeIs('media.*')])><span class="ni">🖼️</span>Thư viện file</a>
            @if($canStudio)
                @can('providers.view')
                    <a href="{{ route('fanpages.index') }}" @class(['active' => request()->routeIs('fanpages.*')])><span class="ni">📘</span>Fanpage</a>
                @endcan
            @endif
            @can('campaigns.view')
                <a href="{{ route('campaigns.index') }}" @class(['active' => request()->routeIs('campaigns.*')])><span class="ni">🎯</span>Chiến dịch</a>
            @endcan

            <details class="nav-more" @if($moreOpen) open @endif>
                <summary><span class="ni">⚙️</span>Công cụ khác</summary>
                @if($can('ai.plan', 'approvals.decide'))
                    <a href="{{ route('ai.index') }}" data-tour="ai" @class(['active' => request()->routeIs('ai.index', 'ai.plans.*')])>AI Manager (lập kế hoạch)</a>
                @endif
                <a href="{{ route('tasks.index') }}" data-tour="tasks" @class(['active' => request()->routeIs('tasks.index', 'tasks.show', 'tasks.create', 'tasks.edit')])>Nhiệm vụ</a>
                <a href="{{ route('tasks.board') }}" @class(['active' => request()->routeIs('tasks.board')])>Bảng Kanban</a>
                <a href="{{ route('office') }}" data-tour="office" @class(['active' => request()->routeIs('office')])>Văn phòng AI (3D)</a>
                @if($can('reports.view', 'studio.produce', 'campaigns.manage'))
                    <a href="{{ route('links.index') }}" @class(['active' => request()->routeIs('links.*')])>Link theo dõi</a>
                @endif
                @if($can('reports.view', 'campaigns.manage'))
                    <a href="{{ route('reports.channels') }}" @class(['active' => request()->routeIs('reports.channels')])>Phân tích kênh</a>
                @endif
                <a href="{{ route('ai.runs.index') }}" @class(['active' => request()->routeIs('ai.runs.*')])>Lịch sử AI Run</a>
                @can('agents.view')
                    <a href="{{ route('agents.index') }}" @class(['active' => request()->routeIs('agents.index', 'agents.create', 'agents.edit')])>Agent AI</a>
                @endcan
                @can('providers.view')
                    <a href="{{ route('providers.index') }}" @class(['active' => request()->routeIs('providers.*')])>AI Provider</a>
                @endcan
                @can('providers.manage')
                    <a href="{{ route('admin.video_settings') }}" @class(['active' => request()->routeIs('admin.video_settings*')])>Cấu hình làm phim</a>
                @endcan
                @can('reports.view')
                    <a href="{{ route('reports.usage') }}" data-tour="reports" @class(['active' => request()->routeIs('reports.usage*')])>Token &amp; chi phí</a>
                    <a href="{{ route('reports.agent_costs') }}" @class(['active' => request()->routeIs('reports.agent_costs*')])>Chi phí theo Agent</a>
                @endcan
                @if($can('reports.view', 'studio.produce'))
                    <a href="{{ route('reports.estimate') }}" @class(['active' => request()->routeIs('reports.estimate')])>Ước tính chi phí</a>
                @endif
                @can('users.manage')
                    <a href="{{ route('admin.users') }}" @class(['active' => request()->routeIs('admin.users')])>Người dùng</a>
                @endcan
                @can('users.manage')
                    <a href="{{ route('admin.data_transfer') }}" @class(['active' => request()->routeIs('admin.data_transfer*')])>Chuyển dữ liệu</a>
                @endcan
                @can('audit.view')
                    <a href="{{ route('admin.audit') }}" @class(['active' => request()->routeIs('admin.audit')])>Audit Log</a>
                @endcan
            </details>
        </nav>
    </aside>
    <div class="main">
        <header class="topbar">
            @if($canStudio || $u->hasPermission('tasks.manage') || $u->hasPermission('ai.plan'))
                <details class="menu" id="create-menu">
                    <summary class="btn btn-sm">+ Tạo mới</summary>
                    <div class="menu-panel">
                        @can('studio.produce')
                            <a href="{{ route('studio.index') }}#new-video">🎬 Video quảng cáo</a>
                            <a href="{{ route('posts.index') }}#new-post">📝 Bài đăng ảnh / chữ</a>
                        @endcan
                        @can('ai.plan')<a href="{{ route('ai.index') }}">✨ Kế hoạch với AI</a>@endcan
                        @can('tasks.manage')<a href="{{ route('tasks.create') }}">📋 Nhiệm vụ</a>@endcan
                    </div>
                </details>
            @endif
            @php($unreadCount = $u->unreadNotifications()->count())
            <details class="bell" id="bell" data-tour="bell" data-summary="{{ route('notifications.summary') }}">
                <summary aria-label="Thông báo ({{ $unreadCount }} chưa đọc)">🔔<span class="bell-count" id="bell-count" @if(! $unreadCount) hidden @endif>{{ $unreadCount > 99 ? '99+' : $unreadCount }}</span></summary>
                <div class="bell-panel">
                    <header>Thông báo
                        <form method="POST" action="{{ route('notifications.read_all') }}">@csrf <button class="btn btn-secondary btn-sm" type="submit">Đọc hết</button></form>
                    </header>
                    <div id="bell-list"><p class="small muted" style="padding:14px">Đang tải…</p></div>
                    <footer><a href="{{ route('notifications.index') }}">Xem tất cả thông báo →</a></footer>
                </div>
            </details>
            <a href="{{ route('help') }}" class="icon-btn" title="Hướng dẫn sử dụng" aria-label="Hướng dẫn sử dụng" data-tour="help">❓</a>
            <details class="menu" id="user-menu">
                <summary class="user-chip"><span class="avatar">{{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}</span><span class="user-name">{{ $u->name }}</span> ▾</summary>
                <div class="menu-panel menu-right">
                    <div class="menu-head"><b>{{ $u->name }}</b><span class="small muted">{{ $u->roleLabel() }}</span></div>
                    <a href="{{ route('password.change') }}">🔑 Đổi mật khẩu</a>
                    <a href="{{ route('help') }}">❓ Hướng dẫn sử dụng</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf <button type="submit">↩ Đăng xuất</button></form>
                </div>
            </details>
        </header>
        <main class="content">
            @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="alert alert-error" role="alert">{{ session('error') }}</div>@endif
            @if($errors->any())
                <div class="alert alert-error" role="alert">
                    <strong>Vui lòng kiểm tra lại:</strong>
                    <ul class="clean">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @endif
            @include('partials.budget_banner')
            @yield('content')
        </main>
    </div>
</div>
<script>
// Chuông thông báo: mở thì tải danh sách mới nhất; tự cập nhật số chưa đọc mỗi 60 giây.
(() => {
    const bell = document.getElementById('bell');
    if (!bell) return;
    const count = document.getElementById('bell-count'), list = document.getElementById('bell-list');
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    async function load(render) {
        try {
            const res = await fetch(bell.dataset.summary, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!res.ok) return;
            const data = await res.json();
            count.hidden = !data.unread;
            count.textContent = data.unread > 99 ? '99+' : data.unread;
            if (render) {
                list.innerHTML = data.latest.length ? data.latest.map((n) => `<a class="notice-row ${n.read ? '' : 'is-unread'}" href="${esc(n.open)}">
                    <span class="notice-ic">${esc(n.icon)}</span><span class="notice-txt"><b>${esc(n.title)}</b><span class="small muted">${esc(n.body)}</span>
                    <span class="small muted">${esc(n.ago)}</span></span></a>`).join('') : '<p class="small muted" style="padding:14px">Chưa có thông báo nào.</p>';
            }
        } catch (e) { /* mạng lỗi: thử lại lần sau */ }
    }
    bell.addEventListener('toggle', () => { if (bell.open) load(true); });
    document.addEventListener('click', (e) => { if (bell.open && !bell.contains(e.target)) bell.open = false; });
    // Menu Tạo mới / tài khoản: bấm ra ngoài thì đóng.
    document.addEventListener('click', (e) => { document.querySelectorAll('details.menu[open]').forEach((m) => { if (!m.contains(e.target)) m.open = false; }); });
    setInterval(() => { if (!document.hidden) load(bell.open); }, 60000);
})();
</script>
@include('partials.tour')
</body>
</html>
