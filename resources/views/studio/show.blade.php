@extends('layouts.app')
@section('title', $video->title)
@if($video->isBusy())
    @push('head')<meta http-equiv="refresh" content="4">@endpush
@endif
@section('content')
@php
    $user = auth()->user();
    $s = $video->script;
    $scenes = $s['scenes'] ?? [];
    $total = array_sum(array_column($scenes, 'duration_seconds'));
    $step = $video->stepIndex();
    $canProduce = $user->hasPermission('studio.produce');
    $canDecide = $approval && $approval->status === 'pending' && $user->hasPermission('approvals.decide') && (int) $approval->requested_by !== $user->id;
    $playerStyle = $video->aspect_ratio === '9:16' ? 'aspect-ratio: 9 / 16; max-width: 320px; margin: 0 auto' : 'aspect-ratio: 16 / 9';
    $fmt = fn (int $sec) => sprintf('%d:%02d', intdiv($sec, 60), $sec % 60);
    $finished = in_array($video->status, ['published'], true);
    $steps = [
        1 => ['✍️ Viết kịch bản', 'Biên kịch AI'],
        2 => ['🎥 Làm phim AI', 'Đạo diễn phim AI'],
        3 => ['✅ Phê duyệt', 'Người duyệt'],
        4 => ['📘 Đăng fanpage', 'Quản lý Fanpage'],
    ];
@endphp

<div class="page-head">
    <div>
        <h1>{{ $video->title }}</h1>
        @include('partials.status', ['value' => $video->status, 'label' => $video->statusLabel()])
        @if($video->script_version)<span class="badge {{ $video->script_source === 'ai' ? 'badge-ai' : 'badge-blue' }}">Kịch bản v{{ $video->script_version }} · {{ $video->script_source === 'ai' ? 'AI viết' : 'Người chỉnh sửa' }}</span>@endif
        <p class="muted small">{{ \App\Models\VideoProject::aspectLabel($video->aspect_ratio) }} · {{ $fmt($video->duration_seconds) }} yêu cầu
            · Fanpage: {{ $video->socialAccount?->name ?? 'chưa chọn' }}
            · Tạo bởi {{ $video->requester?->name }} lúc {{ $video->created_at->format('d/m/Y H:i') }}
            @if($video->campaign) · Chiến dịch: <a href="{{ route('campaigns.show', $video->campaign) }}">{{ $video->campaign->name }}</a>@endif</p>
    </div>
    <div class="actions">
        <a class="btn btn-secondary" href="{{ route('studio.index') }}">← Danh sách</a>
        @if($canProduce && $video->isEditable())<a class="btn btn-secondary" href="{{ route('studio.edit', $video) }}">✏️ Sửa kịch bản / caption</a>@endif
        @if($canProduce && $video->canRender())
            <form method="POST" action="{{ route('studio.render', $video) }}">@csrf <button class="btn">🎥 {{ $video->hasVideo() ? 'Làm lại phim' : 'Làm phim' }}</button></form>
        @endif
        @if($canProduce)
            <details class="menu"><summary class="btn btn-secondary">💾 Lưu làm mẫu</summary>
                <div class="menu-panel" style="padding:12px;min-width:260px">
                    <form method="POST" action="{{ route('studio.template_from', $video) }}">@csrf
                        <label for="tpl-name" class="small">Tên mẫu</label>
                        <input id="tpl-name" name="name" required maxlength="150" value="{{ \Illuminate\Support\Str::limit($video->title, 140, '') }}">
                        <p class="small muted">Lưu brief, thời lượng, fanpage, giọng điệu để tạo video tương tự nhanh hơn.</p>
                        <button class="btn btn-sm">Lưu mẫu</button>
                    </form>
                </div>
            </details>
        @endif
    </div>
</div>

<ol class="stepper" aria-label="Tiến trình sản xuất">
    @foreach($steps as $i => [$label, $who])
        <li @class(['done' => $i < $step || ($i === 4 && $finished), 'current' => $i === $step && ! $finished]) @if($i === $step) aria-current="step" @endif>
            {{ $label }}<small>{{ $who }}</small></li>
    @endforeach
</ol>

@if($video->status === 'scripting')
    <div class="alert alert-info" role="status">✍️ Biên kịch AI đang viết kịch bản… Trang tự làm mới.
        @if($run = $video->runs->first(fn ($r) => ! $r->isFinished()))
            <form method="POST" action="{{ route('ai.runs.cancel', $run) }}" style="display:inline" onsubmit="return confirm('Hủy lần viết kịch bản này?')">@csrf <button class="btn btn-secondary btn-sm">Hủy</button></form>
        @endif
        <div class="small muted">Nếu trạng thái không đổi, hãy đảm bảo queue worker đang chạy: <code>php artisan queue:work</code></div></div>
@elseif($video->status === 'rendering')
    <div class="alert alert-info" role="status">🎥 Đạo diễn phim AI đang dựng {{ count($scenes) }} cảnh ({{ $fmt($total) }})… Trang tự làm mới.
        @php $clipState = $video->video_clips; $doneClips = collect($clipState['clips'] ?? [])->where('status', 'done')->count(); @endphp
        <div class="small muted">Dịch vụ: {{ $video->video_provider }} · đã kiểm tra {{ $video->render_attempts }} lần
            @if($clipState && $video->video_provider === 'gemini') · đã xong <strong>{{ $doneClips }}/{{ count($clipState['clips'] ?? []) }}</strong> cảnh · chi phí ≈ ${{ number_format($clipState['cost_usd'] ?? 0, 2) }} / ước tính ${{ number_format($clipState['estimate_usd'] ?? 0, 2) }}@endif
        </div></div>
@elseif($video->status === 'publishing')
    <div class="alert alert-info" role="status">📘 Quản lý Fanpage đang đăng video lên <strong>{{ $video->socialAccount?->name }}</strong>…</div>
@elseif($video->status === 'published')
    <div class="alert alert-success">🎉 Đã đăng lên fanpage <strong>{{ $video->socialAccount?->name }}</strong> lúc {{ $video->published_at?->copy()->setTimezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') }} (giờ Việt Nam).
        @if($video->post_url)<a href="{{ $video->post_url }}" target="_blank" rel="noopener">Xem bài đăng ↗</a>@elseif($video->post_id)<span class="muted">(Fanpage giả lập — mã bài: {{ $video->post_id }})</span>@else <span class="muted">(đăng tay)</span>@endif</div>
@elseif($video->status === 'scheduled')
    <div class="alert alert-info" role="status">⏰ Đã duyệt. Quản lý Fanpage sẽ tự đăng lên <strong>{{ $video->socialAccount?->name }}</strong> lúc <strong>{{ $video->scheduled_at?->setTimezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') }}</strong> (giờ Việt Nam).</div>
@elseif($video->status === 'pending_approval')
    <div class="alert alert-ai">⚠️ Video và caption do AI tạo, <strong>chưa được duyệt</strong>. Hãy xem kỹ nội dung, số liệu và hình ảnh trước khi duyệt đăng.</div>
@elseif($video->status === 'changes_requested')
    <div class="alert alert-ai">↺ Người duyệt yêu cầu chỉnh sửa. Hãy sửa tay hoặc nhờ AI viết lại, sau đó làm lại phim để gửi duyệt lại.</div>
@elseif($video->status === 'script_ready' && ! $video->hasVideo())
    <div class="alert alert-info">Kịch bản đã sẵn sàng. Kiểm tra rồi bấm <strong>🎥 Làm phim</strong> để Đạo diễn AI dựng video.</div>
@endif
@if($video->last_error)
    <div class="alert alert-error" role="alert">{{ $video->last_error }}
        @if($video->status === 'publish_failed' && ($canProduce || $user->hasPermission('approvals.decide')))
            <form method="POST" action="{{ route('studio.retry', $video) }}" style="display:inline">@csrf <button class="btn btn-secondary btn-sm">Thử đăng lại</button></form>
        @endif
    </div>
@endif

@if($video->status === 'awaiting_manual')
    @include('partials.manual_publish', ['what' => 'video', 'account' => $video->socialAccount, 'text' => $video->fullCaption(),
        'files' => ! empty($video->video_clips['video_pruned_at']) ? [] : ($video->video_url ? [$video->video_url] : collect($video->video_clips['clips'] ?? [])->where('status', 'done')->pluck('url')->all()),
        'action' => route('studio.mark_published', $video)])
@endif

@if($s)
<div class="studio-grid">
    <div>
        <div class="card">
            <h2>Video</h2>
            @php $clips = collect($video->video_clips['clips'] ?? [])->where('status', 'done')->values(); @endphp
            @if(! empty($video->video_clips['video_pruned_at']))
                <div class="alert alert-ai">🗑️ File video đã tự xóa ngày {{ \Illuminate\Support\Carbon::parse($video->video_clips['video_pruned_at'])->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y') }}
                    (kho lưu trữ chỉ giữ video {{ config('studio.retention_days') }} ngày gần nhất). Kịch bản, caption và số liệu vẫn còn.</div>
            @elseif($video->video_url && ! $video->video_is_mock)
                <div class="player" style="{{ $playerStyle }}"><video src="{{ $video->video_url }}" controls playsinline preload="metadata"></video></div>
                @php
                    $keepDays = (int) config('studio.retention_days');
                    $keptStatus = in_array($video->status, \App\Console\Commands\PruneOldVideos::KEEP_STATUSES, true);
                    $expires = $keepDays > 0 && $video->rendered_at ? $video->rendered_at->copy()->addDays($keepDays) : null;
                @endphp
                <div style="margin-top:8px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                    <a class="btn btn-secondary btn-sm" href="{{ route('studio.download', $video) }}">⬇️ Tải video về máy</a>
                    @if($keepDays > 0)
                        <span class="small muted">
                            @if($keptStatus)
                                Không tự xóa khi đang chờ duyệt / chờ đăng.
                            @elseif($expires)
                                File lưu trên kho đến khoảng <strong>{{ $expires->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y') }}</strong> (giữ {{ $keepDays }} ngày), tải về nếu cần giữ lâu hơn.
                            @endif
                        </span>
                    @endif
                </div>
                @if($video->video_cost_usd !== null)<p class="small muted" style="margin-top:8px">{{ ['gemini' => 'Gemini', 'manual' => 'Clip tự làm'][$video->video_provider] ?? $video->video_provider }} · {{ $video->video_clips['resolution'] ?? '' }}@if(! empty($video->video_clips['credits'])) · {{ number_format($video->video_clips['credits']) }} credit @endif · {{ (float) $video->video_cost_usd > 0 ? 'chi phí ước tính $'.number_format((float) $video->video_cost_usd, 2) : 'miễn phí' }}</p>@endif
            @elseif($video->hasVideo() && ! $video->video_is_mock && $clips->isNotEmpty())
                <div class="player" style="{{ $playerStyle }}"><video id="clipPlayer" src="{{ $clips[0]['url'] }}" controls playsinline preload="metadata" data-clips='@json($clips->pluck('url'))'></video></div>
                <p class="small muted" style="margin-top:8px">Phát lần lượt {{ $clips->count() }} cảnh (<span id="clipNo">1</span>/{{ $clips->count() }}) ·
                    chi phí ước tính ${{ number_format((float) $video->video_cost_usd, 2) }}</p>
                @if($video->video_clips['merge_note'] ?? null)<div class="alert alert-ai small">{{ $video->video_clips['merge_note'] }}</div>@endif
                <script>(() => { const v = document.getElementById('clipPlayer'); const urls = JSON.parse(v.dataset.clips); let i = 0;
                    v.addEventListener('ended', () => { if (++i < urls.length) { v.src = urls[i]; v.play(); document.getElementById('clipNo').textContent = i + 1; } }); })();</script>
            @else
                <div class="player" id="player" style="{{ $playerStyle }}" data-scenes='@json($scenes)' aria-label="Bản xem trước storyboard">
                    @if($video->hasVideo())<span class="pl-badge">MOCK</span>@endif
                    <div class="pl-bg"></div>
                    <div class="pl-visual"></div>
                    <div class="pl-text"></div>
                    <div class="pl-sub"></div>
                    <div class="pl-ctrl"><button type="button" class="pl-play">▶ Phát</button><button type="button" class="pl-speed">x1</button><span class="pl-time">0:00 / {{ $fmt($total) }}</span></div>
                    <div class="pl-bar"><span></span></div>
                </div>
                <p class="small muted" style="margin-top:8px">
                    @if($video->hasVideo())
                        Đây là <strong>bản xem trước mô phỏng</strong> (dịch vụ làm phim Mock) dựng từ kịch bản — chưa phải file video thật.
                    @else
                        Bản xem trước storyboard từ kịch bản. Video chưa được làm.
                    @endif
                </p>
            @endif
        </div>
        @if($video->status === 'published' && $video->post_id)@include('partials.post_metrics', ['video' => $video])
        @elseif($video->status === 'published')@include('partials.manual_metrics', ['video' => $video, 'action' => route('studio.manual_metrics', $video)])@endif
        <div class="card">
            <h2>Bài đăng fanpage</h2>
            <div class="fb-post">
                <div class="fb-head"><div class="fb-avatar">{{ mb_substr($video->socialAccount?->name ?? 'F', 0, 1) }}</div>
                    <div><strong>{{ $video->socialAccount?->name ?? 'Chưa chọn fanpage' }}</strong><div class="small muted">{{ $video->published_at ? $video->published_at->format('d/m/Y H:i') : 'Bản nháp' }} · 🌐</div></div></div>
                <div class="fb-caption">{{ $video->caption }}</div>
                @if($tagLine = implode(' ', \App\Support\Hashtags::missing($video->caption, $video->hashtags)))<div class="fb-tags">{{ $tagLine }}</div>@endif
            </div>
            <p class="small muted">{{ mb_strlen($video->fullCaption()) }} ký tự</p>
        </div>
    </div>

    <div>
        <div class="card">
            <h2>{{ $s['title'] ?: $video->title }}</h2>
            @if($s['logline'])<p><em>{{ $s['logline'] }}</em></p>@endif
            <p class="small muted">{{ count($scenes) }} cảnh · tổng {{ $fmt($total) }}
                @if(abs($total - $video->duration_seconds) > 15) · <span style="color:var(--warning)">lệch so với yêu cầu {{ $fmt($video->duration_seconds) }}</span>@endif
                @if($s['music']) · 🎵 {{ $s['music'] }}@endif</p>
            @php
                $brandText = collect($scenes)->flatMap(fn ($sc) => [$sc['voiceover'] ?? '', $sc['on_screen_text'] ?? ''])
                    ->push($s['call_to_action'] ?? '', $video->caption ?? '', implode(' ', $video->hashtags ?? []))->implode("\n");
                $brandIssues = \App\Support\BrandKit::check($video->organization_id, $brandText);
            @endphp
            @if($brandIssues)
                <div class="alert alert-warning brand-alert"><strong>🏷️ Kiểm tra theo hồ sơ thương hiệu</strong> <a class="small" href="{{ route('brand.index') }}">(xem hồ sơ)</a>
                    @include('partials.brand_issues', ['issues' => $brandIssues])</div>
            @endif
            @if($s['notes'])
                <div class="alert alert-ai"><strong>Biên kịch lưu ý người duyệt:</strong>
                    <ul class="clean">@foreach($s['notes'] as $n)<li>{{ $n }}</li>@endforeach</ul></div>
            @endif
            <div class="table-wrap">
            <table class="scene-table">
                <thead><tr><th>Cảnh</th><th>Hình ảnh</th><th>Lời thoại</th><th>Chữ trên màn hình</th></tr></thead>
                <tbody>
                @php $t = 0; @endphp
                @foreach($scenes as $i => $sc)
                    <tr>
                        <td><strong>#{{ $i + 1 }}</strong><div class="small muted">{{ $fmt($t) }}–{{ $fmt($t += $sc['duration_seconds']) }}</div></td>
                        <td>{{ $sc['visual'] }}<div class="small muted" title="Prompt gửi dịch vụ làm phim AI">🎬 {{ $sc['video_prompt'] }}</div></td>
                        <td>{{ $sc['voiceover'] }}</td>
                        <td>{{ $sc['on_screen_text'] ?: '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
            @if($s['call_to_action'])<p><strong>Kêu gọi hành động:</strong> {{ $s['call_to_action'] }}</p>@endif
        </div>

        @if($canProduce && in_array($video->status, ['script_ready', 'changes_requested', 'pending_approval', 'failed'], true))
        <div class="card">
            <h2>✨ Nhờ Biên kịch AI viết lại</h2>
            <form method="POST" action="{{ route('studio.rewrite', $video) }}">
                @csrf
                <div class="field"><label for="feedback">Cần sửa gì?</label>
                    <textarea id="feedback" name="feedback" rows="3" required maxlength="2000" placeholder="VD: Hook mạnh hơn, rút ngắn cảnh 2, caption bớt emoji">{{ old('feedback', $approval?->status === 'changes_requested' ? $approval->events->where('action', 'changes_requested')->last()?->comment : '') }}</textarea></div>
                <button class="btn btn-secondary">Gửi yêu cầu viết lại</button>
                @if($video->hasVideo())<span class="small muted">Viết lại kịch bản sẽ cần làm lại phim.</span>@endif
            </form>
        </div>
        @endif
    </div>
</div>
@if($canProduce && $video->canRender())
    @php
        $ownState = $video->video_clips;
        $ownSame = is_array($ownState) && ($ownState['version'] ?? null) === $video->script_version && count($ownState['clips'] ?? []) === count($scenes);
        $ownClips = $ownSame ? $ownState['clips'] : [];
        $ownDone = collect($ownClips)->where('status', 'done')->count();
    @endphp
    <div class="card" id="own-clips">
        <h2>🎞️ Tự làm clip cho từng cảnh (miễn phí)</h2>
        <p class="small muted">Không muốn tốn phí AI? Copy prompt của từng cảnh sang <a href="https://labs.google/fx/tools/flow" target="_blank" rel="noopener noreferrer">Google Flow ↗</a>, CapCut, Canva…
            hoặc tự quay bằng điện thoại, rồi upload clip vào đúng cảnh. Đủ clip thì bấm <strong>Ghép &amp; gửi duyệt</strong>: app chuẩn hóa về 1280×720 và ghép thành 1 video.
            Clip mới được lưu vào <a href="{{ route('media.index', ['kind' => 'video']) }}">Thư viện file</a>.</p>
        <p class="small"><strong>{{ $ownDone }}/{{ count($scenes) }}</strong> cảnh đã có clip.</p>
        @foreach($scenes as $i => $sc)
            @php $oc = $ownClips[$i] ?? null; $done = ($oc['status'] ?? '') === 'done'; @endphp
            <div class="clip-row">
                <div><strong>#{{ $i + 1 }}</strong><div class="small muted">{{ $sc['duration_seconds'] }}s</div></div>
                <div>
                    <div class="small">{{ $sc['visual'] }}</div>
                    <div class="clip-prompt" id="prompt-{{ $i }}">{{ $sc['video_prompt'] }}</div>
                    <button type="button" class="btn btn-secondary btn-sm" data-copy="prompt-{{ $i }}">📋 Copy prompt</button>
                    @if($done)<span class="clip-done small">✓ Đã có clip{{ ($oc['source'] ?? '') === 'upload' ? ' tự làm' : ' AI' }} · {{ $oc['seconds'] }}s</span>@endif
                    @if($done)<div class="clip-preview" style="margin-top:8px;max-width:320px"><video src="{{ $oc['url'] }}" controls preload="metadata" playsinline></video></div>@endif
                </div>
                <div class="clip-forms">
                    <form method="POST" action="{{ route('studio.clips.upload', [$video, $i + 1]) }}" enctype="multipart/form-data">
                        @csrf
                        <label class="small" for="clip-{{ $i }}">{{ $done ? 'Thay bằng file khác' : 'Upload clip' }} (MP4/MOV/WEBM ≤ {{ round(config('media.max_kb.video') / 1024) }} MB)</label>
                        <input id="clip-{{ $i }}" type="file" name="clip" accept="video/mp4,video/quicktime,video/webm,.m4v" required>
                        <button class="btn btn-sm">⬆️ Gắn vào cảnh {{ $i + 1 }}</button>
                    </form>
                    @if($videoAssets->isNotEmpty())
                    <form method="POST" action="{{ route('studio.clips.upload', [$video, $i + 1]) }}">
                        @csrf
                        <label class="small" for="lib-{{ $i }}">…hoặc chọn từ thư viện</label>
                        <select id="lib-{{ $i }}" name="media_id" required><option value="">— chọn video —</option>
                            @foreach($videoAssets as $va)<option value="{{ $va->id }}">{{ \Illuminate\Support\Str::limit($va->title ?: $va->original_name, 40) }}{{ $va->duration ? ' · '.round($va->duration).'s' : '' }}</option>@endforeach</select>
                        <button class="btn btn-secondary btn-sm">Dùng video này</button>
                    </form>
                    @endif
                </div>
            </div>
        @endforeach
        <form method="POST" action="{{ route('studio.clips.finish', $video) }}" style="margin-top:12px">@csrf
            <button class="btn" @disabled($ownDone < count($scenes))>🎬 Ghép &amp; gửi duyệt</button>
            @if($ownDone < count($scenes))<span class="small muted">Cần đủ clip cho {{ count($scenes) }} cảnh.</span>@endif
        </form>
        @error('clip')<div class="error">{{ $message }}</div>@enderror
        @error('media_id')<div class="error">{{ $message }}</div>@enderror
    </div>
    <script>document.querySelectorAll('[data-copy]').forEach(b => b.addEventListener('click', async () => {
        const t = document.getElementById(b.dataset.copy).textContent.trim();
        try { await navigator.clipboard.writeText(t); b.textContent = '✓ Đã copy'; } catch { b.textContent = 'Không copy được — hãy bôi đen để copy'; }
        setTimeout(() => { b.textContent = '📋 Copy prompt'; }, 2000);
    }));</script>
@endif
@elseif($video->status === 'published')
    @include('partials.post_metrics', ['video' => $video])
@elseif($video->status === 'failed')
    <div class="card"><p>Chưa có kịch bản.</p>
        @if($canProduce)
            <form method="POST" action="{{ route('studio.rewrite', $video) }}">@csrf
                <input type="hidden" name="feedback" value="Viết lại kịch bản theo yêu cầu ban đầu.">
                <button class="btn">Thử viết lại</button></form>
        @endif
    </div>
@endif

<div class="grid grid-2">
    <div class="card">
        <h2>Phê duyệt đăng fanpage</h2>
        @php
            $tz = 'Asia/Ho_Chi_Minh';
            $canSchedule = ($canProduce || $user->hasPermission('approvals.decide')) && ! in_array($video->status, ['publishing', 'awaiting_manual', 'published', 'rejected'], true);
        @endphp
        <div class="schedule-box">
            <p class="small"><strong>⏰ Giờ đăng:</strong>
                @if($video->scheduled_at) {{ $video->scheduled_at->setTimezone($tz)->format('H:i d/m/Y') }} (giờ Việt Nam)
                @else <span class="muted">đăng ngay khi được duyệt</span>@endif</p>
            @if($canSchedule)
                <form method="POST" action="{{ route('studio.schedule', $video) }}" class="actions" style="align-items:flex-end">
                    @csrf
                    <div class="field" style="margin:0"><label for="scheduled_at" class="small">Hẹn giờ đăng</label>
                        <input type="datetime-local" id="scheduled_at" name="scheduled_at" required
                               value="{{ $video->scheduled_at?->setTimezone($tz)->format('Y-m-d\TH:i') }}" min="{{ now($tz)->format('Y-m-d\TH:i') }}"></div>
                    <button class="btn btn-secondary btn-sm" name="action" value="set">{{ $video->scheduled_at ? 'Đổi giờ' : 'Hẹn giờ' }}</button>
                </form>
                <div class="actions" style="margin-top:6px">
                    @if($video->status === 'scheduled')
                        <form method="POST" action="{{ route('studio.schedule', $video) }}">@csrf
                            <button class="btn btn-sm" name="action" value="now" onclick="return confirm('Đăng video lên fanpage ngay bây giờ?')">📘 Đăng ngay</button></form>
                    @elseif($video->scheduled_at)
                        <form method="POST" action="{{ route('studio.schedule', $video) }}">@csrf
                            <button class="btn btn-secondary btn-sm" name="action" value="clear">Bỏ hẹn giờ</button></form>
                    @endif
                </div>
            @endif
        </div>
        @if($approval)
            <p>Trạng thái: @include('partials.status', ['value' => $approval->status, 'label' => $approval->statusLabel()])
                @if($approval->decider) · {{ $approval->decider->name }} lúc {{ $approval->decided_at?->format('d/m/Y H:i') }}@endif</p>

            @if($canDecide)
                <form method="POST" action="{{ route('studio.decide', $video) }}">
                    @csrf
                    <div class="field"><label for="comment">Nhận xét (bắt buộc khi từ chối hoặc yêu cầu chỉnh sửa)</label>
                        <textarea id="comment" name="comment"></textarea></div>
                    <div class="actions">
                        <button class="btn btn-success" name="action" value="approve" @if($video->scheduled_at && $video->scheduled_at->isFuture())
                            onclick="return confirm('Duyệt video này? Video sẽ tự đăng lên fanpage {{ $video->socialAccount?->name }} lúc {{ $video->scheduled_at->setTimezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') }}.')">✓ Duyệt &amp; hẹn giờ đăng</button>
                        @else
                            onclick="return confirm('Duyệt và đăng video này lên fanpage {{ $video->socialAccount?->name }}?')">✓ Duyệt &amp; đăng fanpage</button>
                        @endif
                        <button class="btn btn-secondary" name="action" value="request_changes">↺ Yêu cầu chỉnh sửa</button>
                        <button class="btn btn-danger" name="action" value="reject" onclick="return confirm('Từ chối video này?')">✕ Từ chối</button>
                        <button class="btn btn-secondary" name="action" value="comment">Gửi nhận xét</button>
                    </div>
                </form>
            @elseif($approval->status === 'pending' && (int) $approval->requested_by === $user->id)
                @include('partials.self_approval_notice', ['noun' => 'video'])
            @endif

            <h3>Lịch sử</h3>
            <ul class="timeline">
                @foreach($approval->events as $e)
                    <li class="small"><strong>{{ $e->actor?->name ?? 'Hệ thống' }}</strong> — {{ $e->actionLabel() }}
                        @if($e->subject_version)<span class="badge">v{{ $e->subject_version }}</span>@endif
                        <span class="muted">{{ $e->created_at->format('d/m/Y H:i') }}</span>
                        @if($e->comment)<br>“{{ $e->comment }}”@endif</li>
                @endforeach
            </ul>
        @else
            <p class="muted">Video sẽ được gửi duyệt tự động sau khi làm phim xong.</p>
        @endif
    </div>
    <div class="card">
        <h2>Yêu cầu ban đầu</h2>
        <p>{!! nl2br(e($video->brief)) !!}</p>
        @if($video->tone)<p class="small muted">Giọng điệu: {{ $video->tone }}</p>@endif
        <h3>Lịch sử AI Run</h3>
        <ul class="timeline">
            @forelse($video->runs as $r)
                <li class="small"><a href="{{ route('ai.runs.show', $r) }}">{{ $r->typeLabel() }}</a>
                    @include('partials.status', ['value' => $r->status, 'label' => $r->statusLabel()])
                    <span class="muted">{{ $r->model }} · {{ $r->created_at->format('d/m H:i') }}</span></li>
            @empty
                <li class="small muted">—</li>
            @endforelse
        </ul>
    </div>
</div>

<script>
(() => {
    const el = document.getElementById('player');
    if (!el) return;
    const scenes = JSON.parse(el.dataset.scenes || '[]');
    if (!scenes.length) return;
    const total = scenes.reduce((a, s) => a + s.duration_seconds, 0);
    const palettes = [['#1e3a8a', '#7c3aed'], ['#0f766e', '#0ea5e9'], ['#9a3412', '#f59e0b'], ['#831843', '#ec4899'], ['#14532d', '#84cc16'], ['#312e81', '#06b6d4']];
    const $ = (c) => el.querySelector(c);
    const fmt = (s) => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, '0')}`;
    let t = 0, playing = false, speed = 1, last = 0;

    function sceneAt(time) {
        let acc = 0;
        for (let i = 0; i < scenes.length; i++) { acc += scenes[i].duration_seconds; if (time < acc) return i; }
        return scenes.length - 1;
    }
    function draw() {
        const i = sceneAt(t), s = scenes[i], [a, b] = palettes[i % palettes.length];
        $('.pl-bg').style.background = `linear-gradient(160deg, ${a}, ${b})`;
        $('.pl-visual').textContent = `Cảnh ${i + 1}/${scenes.length}: ${s.visual}`;
        $('.pl-text').textContent = s.on_screen_text || '';
        $('.pl-sub').textContent = s.voiceover || '';
        $('.pl-sub').hidden = !s.voiceover;
        $('.pl-time').textContent = `${fmt(t)} / ${fmt(total)}`;
        $('.pl-bar span').style.width = `${(t / total) * 100}%`;
    }
    function tick(now) {
        if (!playing) return;
        t += ((now - last) / 1000) * speed; last = now;
        if (t >= total) { t = total; playing = false; $('.pl-play').textContent = '↺ Xem lại'; draw(); return; }
        draw(); requestAnimationFrame(tick);
    }
    $('.pl-play').addEventListener('click', () => {
        if (t >= total) t = 0;
        playing = !playing;
        $('.pl-play').textContent = playing ? '❚❚ Dừng' : '▶ Phát';
        if (playing) { last = performance.now(); requestAnimationFrame(tick); }
    });
    $('.pl-speed').addEventListener('click', () => {
        speed = speed === 1 ? 2 : speed === 2 ? 4 : 1;
        $('.pl-speed').textContent = `x${speed}`;
    });
    draw();
})();
</script>
@endsection
