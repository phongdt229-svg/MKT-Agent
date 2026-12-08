<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name')) · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('head')
</head>
<body>
<div class="app">
    <aside class="sidebar">
        <a class="brand" href="{{ route('dashboard') }}">📣 {{ config('app.name') }}</a>
        <nav aria-label="Điều hướng chính">
            <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>Dashboard</a>
            <a href="{{ route('office') }}" @class(['active' => request()->routeIs('office')])>🏢 Văn phòng AI (3D)</a>
            <div class="section">Vận hành</div>
            @can('campaigns.view')
                <a href="{{ route('campaigns.index') }}" @class(['active' => request()->routeIs('campaigns.*')])>Chiến dịch</a>
            @endcan
            <a href="{{ route('tasks.index') }}" @class(['active' => request()->routeIs('tasks.index', 'tasks.show', 'tasks.create', 'tasks.edit')])>Nhiệm vụ</a>
            <a href="{{ route('tasks.board') }}" @class(['active' => request()->routeIs('tasks.board')])>Bảng Kanban</a>
            @if(auth()->user()->hasPermission('studio.produce') || auth()->user()->hasPermission('approvals.decide') || auth()->user()->hasPermission('providers.view'))
                <div class="section">Phòng sản xuất</div>
                @if(auth()->user()->hasPermission('studio.produce') || auth()->user()->hasPermission('approvals.decide'))
                    <a href="{{ route('studio.index') }}" @class(['active' => request()->routeIs('studio.*')])>🎬 Sản xuất video</a>
                @endif
                @can('providers.view')
                    <a href="{{ route('fanpages.index') }}" @class(['active' => request()->routeIs('fanpages.*')])>📘 Fanpage</a>
                @endcan
            @endif
            <div class="section">AI</div>
            @if(auth()->user()->hasPermission('ai.plan') || auth()->user()->hasPermission('approvals.decide'))
                <a href="{{ route('ai.index') }}" @class(['active' => request()->routeIs('ai.index', 'ai.plans.*')])>AI Manager</a>
                <a href="{{ route('approvals.index') }}" @class(['active' => request()->routeIs('approvals.*')])>Phê duyệt</a>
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
                <a href="{{ route('reports.usage') }}" @class(['active' => request()->routeIs('reports.*')])>📊 Token &amp; chi phí</a>
            @endcan
            @can('audit.view')
                <a href="{{ route('admin.audit') }}" @class(['active' => request()->routeIs('admin.audit')])>Audit Log</a>
            @endcan
        </nav>
    </aside>
    <div class="main">
        <header class="topbar">
            <span>{{ auth()->user()->name }} <span class="badge">{{ auth()->user()->roleLabel() }}</span></span>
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
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
