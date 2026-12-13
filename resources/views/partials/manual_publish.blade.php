<div class="card">
    <h2>✋ Đăng tay lên fanpage</h2>
    <ol class="small">
        <li>Copy nội dung dưới đây.</li>
        <li>Tải {{ $what }} rồi đăng lên fanpage <strong>{{ $account?->name }}</strong> (Meta Business Suite).</li>
        <li>Dán link bài đăng (không bắt buộc) và bấm <strong>Đã đăng</strong>.</li>
    </ol>
    <textarea id="manual-text" rows="6" readonly aria-label="Nội dung cần copy">{{ $text }}</textarea>
    <div class="actions" style="margin:8px 0">
        <button type="button" class="btn btn-secondary btn-sm" onclick="const t=document.getElementById('manual-text');t.select();navigator.clipboard?.writeText(t.value).catch(()=>{});document.execCommand('copy');this.textContent='✓ Đã copy'">📋 Copy nội dung</button>
        @foreach($files as $i => $url)<a class="btn btn-secondary btn-sm" href="{{ $url }}" download target="_blank" rel="noopener">⬇️ File {{ $i + 1 }}</a>@endforeach
    </div>
    @if(auth()->user()->hasPermission('studio.produce') || auth()->user()->hasPermission('approvals.decide'))
    <form method="POST" action="{{ $action }}">@csrf
        <div class="field"><label for="post_url">Link bài đăng</label>
            <input id="post_url" name="post_url" type="url" maxlength="500" placeholder="https://www.facebook.com/..."></div>
        <button class="btn btn-success">✓ Đã đăng</button>
    </form>
    @endif
</div>
