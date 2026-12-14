{{-- Tour giới thiệu: tự mở ở Dashboard lần đầu đăng nhập, hoặc khi mở /?tour=1. --}}
@php
    $tourUser = auth()->user();
    $runTour = request()->routeIs('dashboard') && (request()->boolean('tour') || \App\Support\UserGuide::shouldAutoTour($tourUser));
@endphp
@if($runTour)
<div class="tour-veil" id="tour" hidden>
    <div class="tour-spot" id="tour-spot"></div>
    <div class="tour-pop" id="tour-pop" role="dialog" aria-modal="true" aria-labelledby="tour-title">
        <div class="small muted" id="tour-count"></div>
        <h3 id="tour-title"></h3>
        <p id="tour-body"></p>
        <div class="tour-actions">
            <button type="button" class="btn btn-secondary btn-sm" data-act="skip">Bỏ qua</button>
            <span style="flex:1"></span>
            <button type="button" class="btn btn-secondary btn-sm" data-act="prev">← Trước</button>
            <button type="button" class="btn btn-sm" data-act="next">Tiếp →</button>
        </div>
    </div>
</div>
<script>
(() => {
    const steps = @json(\App\Support\UserGuide::tour($tourUser));
    const doneUrl = @json(route('onboarding.tour'));
    const veil = document.getElementById('tour'), spot = document.getElementById('tour-spot'), pop = document.getElementById('tour-pop');
    const $ = (id) => document.getElementById(id);
    // Bỏ các bước có phần tử không hiển thị trên màn hình hiện tại
    const visible = (sel) => { if (!sel) return null; const el = document.querySelector(sel); return el && el.getClientRects().length ? el : null; };
    // Mở "Công cụ khác" trên menu để tour chỉ được tới các mục nằm trong đó
    document.querySelectorAll('.nav-more').forEach((d) => { d.open = true; });
    const list = steps.filter((s) => !s.el || visible(s.el));
    let i = 0;

    function finish() {
        veil.hidden = true;
        document.removeEventListener('keydown', onKey);
        const token = document.querySelector('meta[name=csrf-token]')?.content;
        fetch(doneUrl, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' } }).catch(() => {});
        if (location.search.includes('tour=')) history.replaceState(null, '', location.pathname);
    }

    function show() {
        const s = list[i], el = visible(s.el);
        $('tour-count').textContent = `Bước ${i + 1}/${list.length}`;
        $('tour-title').textContent = s.title;
        $('tour-body').innerHTML = s.body; // nội dung do máy chủ soạn sẵn, không có dữ liệu người dùng
        pop.querySelector('[data-act=prev]').style.visibility = i === 0 ? 'hidden' : 'visible';
        pop.querySelector('[data-act=next]').textContent = i === list.length - 1 ? 'Xong ✓' : 'Tiếp →';
        veil.style.background = 'transparent';
        if (el) {
            el.scrollIntoView({ block: 'nearest' });
            const r = el.getBoundingClientRect(), pad = 6;
            Object.assign(spot.style, { display: 'block', left: r.left - pad + 'px', top: r.top - pad + 'px', width: r.width + pad * 2 + 'px', height: r.height + pad * 2 + 'px' });
            const pw = Math.min(340, innerWidth - 24);
            let left = r.right + 16, top = r.top;
            if (left + pw > innerWidth - 12) { left = Math.max(12, Math.min(r.left, innerWidth - pw - 12)); top = r.bottom + 14; }
            Object.assign(pop.style, { left: left + 'px', top: Math.min(top, innerHeight - pop.offsetHeight - 12) + 'px', transform: 'none' });
        } else {
            spot.style.display = 'none'; veil.style.background = 'rgba(15, 23, 42, .55)';
            Object.assign(pop.style, { left: '50%', top: '50%', transform: 'translate(-50%, -50%)' });
        }
        pop.querySelector('[data-act=next]').focus();
    }

    function onKey(e) {
        if (e.key === 'Escape') finish();
        if (e.key === 'ArrowRight') go(1);
        if (e.key === 'ArrowLeft' && i > 0) go(-1);
    }
    function go(d) { i += d; if (i >= list.length) return finish(); show(); }

    pop.addEventListener('click', (e) => {
        const act = e.target.closest('[data-act]')?.dataset.act;
        if (act === 'skip') finish(); else if (act === 'next') go(1); else if (act === 'prev') go(-1);
    });
    addEventListener('resize', () => { if (!veil.hidden) show(); });
    document.addEventListener('keydown', onKey);
    veil.hidden = false;
    show();
})();
</script>
@endif
