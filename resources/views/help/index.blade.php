@extends('layouts.app')
@section('title', 'Hướng dẫn sử dụng')
@section('content')
@php
    $user = auth()->user();
    $doneCount = collect($checklist)->where('done', true)->count();
    $dismissed = ! \App\Support\UserGuide::showChecklist($user);
@endphp
<div class="page-head">
    <div>
        <h1>❓ Hướng dẫn sử dụng</h1>
        <p class="muted">Các bước dùng từng tính năng, hiển thị theo vai trò của bạn: <span class="badge">{{ $user->roleLabel() }}</span></p>
    </div>
    <div class="actions">
        <a class="btn" href="{{ route('dashboard', ['tour' => 1]) }}">▶ Xem lại tour</a>
    </div>
</div>

<div class="help-layout">
    <aside class="help-toc card" aria-label="Mục lục">
        <label for="help-search" class="small muted">Tìm trong hướng dẫn</label>
        <input type="search" id="help-search" placeholder="VD: hẹn giờ, duyệt, ngân sách…" autocomplete="off">
        <nav>
            <a href="#quickstart">🧭 Bắt đầu nhanh</a>
            @foreach($chapters as $c)<a href="#{{ $c['key'] }}">{{ $c['icon'] }} {{ $c['title'] }}</a>@endforeach
            <a href="#roles">👥 Vai trò &amp; quyền</a>
            <a href="#faq">💬 Câu hỏi thường gặp</a>
        </nav>
    </aside>

    <div class="help-body">
        <section class="card help-chapter" id="quickstart">
            <div class="help-head">
                <h2>🧭 Bắt đầu nhanh <span class="small muted">{{ $doneCount }}/{{ count($checklist) }} việc</span></h2>
                <form method="POST" action="{{ route('onboarding.checklist') }}">@csrf
                    <input type="hidden" name="show" value="{{ $dismissed ? 1 : 0 }}">
                    <button class="btn btn-secondary btn-sm">{{ $dismissed ? 'Hiện trên Dashboard' : 'Ẩn khỏi Dashboard' }}</button>
                </form>
            </div>
            @include('partials.onboarding_list', ['items' => $checklist])
        </section>

        @foreach($chapters as $c)
            <section class="card help-chapter" id="{{ $c['key'] }}">
                <div class="help-head">
                    <h2>{{ $c['icon'] }} {{ $c['title'] }}</h2>
                    @if($c['link'])<a class="btn btn-secondary btn-sm" href="{{ route($c['link'][0]) }}">{{ $c['link'][1] }} →</a>@endif
                </div>
                <p>{!! $c['intro'] !!}</p>
                <ol class="help-steps">@foreach($c['steps'] as $s)<li>{!! $s !!}</li>@endforeach</ol>
                @foreach($c['tips'] as $t)<p class="help-tip">💡 {!! $t !!}</p>@endforeach
            </section>
        @endforeach

        <section class="card help-chapter" id="roles">
            <h2>👥 Vai trò &amp; quyền</h2>
            <div class="table-wrap"><table>
                <thead><tr><th>Vai trò</th><th>Được làm gì</th></tr></thead>
                <tbody>@foreach($roles as $r)
                    <tr @class(['is-me' => $r['key'] === $user->role])><td><strong>{{ $r['label'] }}</strong>@if($r['key'] === $user->role) <span class="badge badge-blue">Bạn</span>@endif</td>
                        <td class="small">{{ implode(' · ', $r['permissions']) }}</td></tr>
                @endforeach</tbody>
            </table></div>
        </section>

        <section class="card help-chapter" id="faq">
            <h2>💬 Câu hỏi thường gặp</h2>
            @foreach($faq as [$q, $a])
                <details class="help-faq"><summary>{{ $q }}</summary><p>{{ $a }}</p></details>
            @endforeach
        </section>
        <p class="muted small" id="help-empty" hidden>Không tìm thấy nội dung phù hợp. Thử từ khóa khác.</p>
    </div>
</div>

<script>
// Tìm nhanh: ẩn các chương không chứa từ khóa (không phân biệt dấu).
(() => {
    const input = document.getElementById('help-search');
    const norm = (s) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd');
    const chapters = [...document.querySelectorAll('.help-chapter')];
    const links = [...document.querySelectorAll('.help-toc nav a')];
    input.addEventListener('input', () => {
        const q = norm(input.value.trim());
        let shown = 0;
        chapters.forEach((c) => {
            const hit = !q || norm(c.innerText).includes(q);
            c.hidden = !hit; shown += hit;
            if (hit && q) c.querySelectorAll('details').forEach((d) => { d.open = norm(d.innerText).includes(q); });
            const link = links.find((a) => a.getAttribute('href') === '#' + c.id);
            if (link) link.hidden = !hit;
        });
        document.getElementById('help-empty').hidden = shown > 0;
    });
})();
</script>
@endsection
