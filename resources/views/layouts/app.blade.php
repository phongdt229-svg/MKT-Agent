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
    <aside class="sidebar">
        <a class="brand" href="{{ route('dashboard') }}" aria-label="{{ config('app.name') }} — Dashboard">@include('partials.logo', ['size' => 32])</a>
        <nav aria-label="Điều hướng chính">
            <a href="{{ route('dashboard') }}" data-tour="dashboard" @class(['active' => request()->routeIs('dashboard')])>Dashboard</a>
            <a href="{{ route('office') }}" data-tour="office" @class(['active' => request()->routeIs('office')])>🏢 Văn phòng AI (3D)</a>
            <div class="section">Vận hành</div>
            @can('campaigns.view')
                <a href="{{ route('campaigns.index') }}" @class(['active' => request()->routeIs('campaigns.*')])>Chiến dịch</a>
            @endcan
            <a href="{{ route('brand.index') }}" data-tour="brand" @class(['active' => request()->routeIs('brand.*')])>🏷️ Thương hiệu</a>
            <a href="{{ route('tasks.index') }}" data-tour="tasks" @class(['active' => request()->routeIs('tasks.index', 'tasks.show', 'tasks.create', 'tasks.edit')])>Nhiệm vụ</a>
            <a href="{{ route('tasks.board') }}" @class(['active' => request()->routeIs('tasks.board')])>Bảng Kanban</a>
            <a href="{{ route('calendar') }}" @class(['active' => request()->routeIs('calendar')])>📅 Lịch nội dung</a>
            <a href="{{ route('media.index') }}" data-tour="media" @class(['active' => request()->routeIs('media.*')])>🖼️ Thư viện file</a>
            @if(auth()->user()->hasPermission('reports.view') || auth()->user()->hasPermission('studio.produce') || auth()->user()->hasPermission('approvals.decide'))
                <a href="{{ route('reports.performance') }}" data-tour="performance" @class(['active' => request()->routeIs('reports.performance')])>📈 Hiệu quả bài đăng</a>
            @endif
            @if(auth()->user()->hasPermission('reports.view') || auth()->user()->hasPermission('studio.produce') || auth()->user()->hasPermission('campaigns.manage'))
                <a href="{{ route('links.index') }}" @class(['active' => request()->routeIs('links.*')])>🔗 Link theo dõi</a>
            @endif
            @if(auth()->user()->hasPermission('campaigns.manage') || auth()->user()->hasPermission('approvals.decide'))
                <a href="{{ route('leads.index') }}" @class(['active' => request()->routeIs('leads.*')])>🧲 Khách tiềm năng</a>
            @endif
            @if(auth()->user()->hasPermission('reports.view') || auth()->user()->hasPermission('campaigns.manage'))
                <a href="{{ route('reports.channels') }}" @class(['active' => request()->routeIs('reports.channels')])>📊 Phân tích kênh</a>
            @endif
            @if(auth()->user()->hasPermission('studio.produce') || auth()->user()->hasPermission('approvals.decide') || auth()->user()->hasPermission('providers.view'))
                <div class="section">Phòng sản xuất</div>
                @if(auth()->user()->hasPermission('studio.produce') || auth()->user()->hasPermission('approvals.decide'))
                    <a href="{{ route('studio.index') }}" data-tour="studio" @class(['active' => request()->routeIs('studio.*')])>🎬 Sản xuất video</a>
                    <a href="{{ route('posts.index') }}" data-tour="posts" @class(['active' => request()->routeIs('posts.*')])>📝 Bài đăng ảnh / chữ</a>
                @endif
                @can('providers.view')
                    <a href="{{ route('fanpages.index') }}" @class(['active' => request()->routeIs('fanpages.*')])>📘 Fanpage</a>
                @endcan
            @endif
            <div class="section">AI</div>
            @if(auth()->user()->hasPermission('ai.plan') || auth()->user()->hasPermission('approvals.decide'))
                <a href="{{ route('ai.index') }}" data-tour="ai" @class(['active' => request()->routeIs('ai.index', 'ai.plans.*')])>AI Manager</a>
                <a href="{{ route('approvals.index') }}" data-tour="approvals" @class(['active' => request()->routeIs('approvals.*')])>Phê duyệt</a>
            @endif
            <a href="{{ route('ai.runs.index') }}" @class(['active' => request()->routeIs('ai.runs.*')])>Lịch sử AI Run</a>
            @can('agents.view')
                <a href="{{ route('agents.index') }}" @class(['active' => request()->routeIs('agents.*')])>Agent Registry</a>
            @endcan
            @can('providers.view')
                <a href="{{ route('providers.index') }}" @class(['active' => request()->routeIs('providers.*')])>AI Provider</a>
            @endcan
            @if(auth()->user()->hasPermission('users.manage') || auth()->user()->hasPermission('audit.view') || auth()->user()->hasPermission('reports.view'))
                <div class="section">Quản trị</div>
            @endif
            @can('users.manage')
                <a href="{{ route('admin.users') }}" @class(['active' => request()->routeIs('admin.users')])>Người dùng</a>
            @endcan
            @can('reports.view')
                <a href="{{ route('reports.usage') }}" data-tour="reports" @class(['active' => request()->routeIs('reports.usage*')])>📊 Token &amp; chi phí</a>
            @endcan
            @can('audit.view')
                <a href="{{ route('admin.audit') }}" @class(['active' => request()->routeIs('admin.audit')])>Audit Log</a>
            @endcan
            <div class="section">Trợ giúp</div>
            <a href="{{ route('help') }}" @class(['active' => request()->routeIs('help')])>❓ Hướng dẫn sử dụng</a>
        </nav>
    </aside>
    <div class="main">
        <header class="topbar">
            @php($unreadCount = auth()->user()->unreadNotifications()->count())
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
            <a href="{{ route('calendar') }}" class="btn btn-secondary btn-sm" title="Lịch nội dung" data-tour="calendar">📅 Lịch</a>
            <a href="{{ route('help') }}" class="btn btn-secondary btn-sm" title="Hướng dẫn sử dụng" data-tour="help">❓ Hướng dẫn</a>
            <span>{{ auth()->user()->name }} <span class="badge">{{ auth()->user()->roleLabel() }}</span></span>
            <a href="{{ route('password.change') }}" class="btn btn-secondary btn-sm">🔑 Đổi mật khẩu</a>
            <form method="POST" action="{{ route('logout') }}">@csrf <button class="btn btn-secondary btn-sm">Đăng xuất</button></form>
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
    setInterval(() => { if (!document.hidden) load(bell.open); }, 60000);
})();
</script>
@include('partials.tour')
</body>
</html>
