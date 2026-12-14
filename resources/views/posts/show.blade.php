@extends('layouts.app')
@section('title', $post->title)
@if($post->isBusy())
    @push('head')<meta http-equiv="refresh" content="4">@endpush
@endif
@section('content')
@php
    $user = auth()->user();
    $tz = 'Asia/Ho_Chi_Minh';
    $canProduce = $user->hasPermission('studio.produce');
    $canEdit = $canProduce && $post->isEditable() && $post->ai_status !== 'running';
    $canDecide = $approval && $approval->status === 'pending' && $user->hasPermission('approvals.decide') && (int) $approval->requested_by !== $user->id;
    $n = $photos->count();
    $grid = match (true) { $n === 1 => 'n1', $n === 2 => 'n2', $n === 3 => 'n3', $n === 4 => 'n4', default => 'nmany' };
    $selected = $photos->pluck('id')->all();
    $library = $photos->concat($images->reject(fn ($i) => in_array($i->id, $selected, true)));
@endphp

<div class="page-head">
    <div>
        <h1>{{ $post->title }}</h1>
        @include('partials.status', ['value' => $post->status, 'label' => $post->statusLabel()])
        <span class="badge">{{ $post->typeLabel() }}</span> <span class="badge">v{{ $post->version }}</span>
        <p class="muted small">Fanpage: {{ $post->socialAccount?->name ?? 'chưa chọn' }}
            · Tạo bởi {{ $post->creator?->name }} lúc {{ $post->created_at->format('d/m/Y H:i') }}
            @if($post->campaign) · Chiến dịch: <a href="{{ route('campaigns.show', $post->campaign) }}">{{ $post->campaign->name }}</a>@endif</p>
    </div>
    <div class="actions">
        <a class="btn btn-secondary" href="{{ route('posts.index') }}">← Danh sách</a>
        @if($canProduce && in_array($post->status, ['draft', 'changes_requested'], true) && $post->ai_status !== 'running')
            <form method="POST" action="{{ route('posts.submit', $post) }}">@csrf <button class="btn">📤 Gửi duyệt</button></form>
        @endif
        @if($canProduce && in_array($post->status, ['draft', 'changes_requested', 'rejected'], true) && $post->ai_status !== 'running')
            <form method="POST" action="{{ route('posts.destroy', $post) }}" onsubmit="return confirm('Xóa bài đăng này? Ảnh vẫn được giữ trong thư viện.')">@csrf @method('DELETE') <button class="btn btn-danger">Xóa</button></form>
        @endif
    </div>
</div>

@if($post->ai_status === 'running')
    <div class="alert alert-info" role="status">✍️ AI đang viết 3 phiên bản caption… Trang tự làm mới.
        <div class="small muted">Nếu trạng thái không đổi, hãy đảm bảo queue worker đang chạy: <code>php artisan queue:work</code></div></div>
@elseif($post->status === 'publishing')
    <div class="alert alert-info" role="status">📘 Đang đăng bài lên <strong>{{ $post->socialAccount?->name }}</strong>…</div>
@elseif($post->status === 'published')
    <div class="alert alert-success">🎉 Đã đăng lên fanpage <strong>{{ $post->socialAccount?->name }}</strong> lúc {{ $post->published_at?->setTimezone($tz)->format('H:i d/m/Y') }}.
        @if($post->post_url && $post->socialAccount?->mode !== 'mock')<a href="{{ $post->post_url }}" target="_blank" rel="noopener">Xem bài đăng ↗</a>@elseif($post->post_id)<span class="muted">(Fanpage giả lập — mã bài: {{ $post->post_id }})</span>@else <span class="muted">(đăng tay)</span>@endif</div>
@elseif($post->status === 'scheduled')
    <div class="alert alert-info" role="status">⏰ Đã duyệt. Bài sẽ tự đăng lên <strong>{{ $post->socialAccount?->name }}</strong> lúc <strong>{{ $post->scheduled_at?->setTimezone($tz)->format('H:i d/m/Y') }}</strong> (giờ Việt Nam).</div>
@elseif($post->status === 'pending_approval')
    <div class="alert alert-ai">⚠️ Bài <strong>chưa được duyệt</strong>. Người duyệt hãy kiểm tra kỹ nội dung, số liệu, ưu đãi và hình ảnh trước khi duyệt đăng.</div>
@elseif($post->status === 'changes_requested')
    <div class="alert alert-ai">↺ Người duyệt yêu cầu chỉnh sửa. Sửa nội dung bên phải rồi bấm <strong>📤 Gửi duyệt</strong> lại.</div>
@elseif($post->status === 'draft' && trim((string) $post->message) !== '')
    <div class="alert alert-info">Bài đang là nháp. Kiểm tra nội dung rồi bấm <strong>📤 Gửi duyệt</strong>.</div>
@endif
@if($post->last_error)
    <div class="alert alert-error" role="alert">{{ $post->last_error }}
        @if($post->status === 'publish_failed' && ($canProduce || $user->hasPermission('approvals.decide')))
            <form method="POST" action="{{ route('posts.retry', $post) }}" style="display:inline">@csrf <button class="btn btn-secondary btn-sm">Thử đăng lại</button></form>
        @endif
    </div>
@endif

@if($post->status === 'awaiting_manual')
    @include('partials.manual_publish', ['what' => 'ảnh (nếu có)', 'account' => $post->socialAccount, 'text' => $post->fullMessage(),
        'files' => $post->type === 'text' ? [] : $photos->map->url()->values()->all(), 'action' => route('posts.mark_published', $post)])
@endif

<div class="studio-grid">
    <div>
        <div class="card">
            <h2>Xem trước trên fanpage</h2>
            <div class="fb-post">
                <div class="fb-head"><div class="fb-avatar">{{ mb_substr($post->socialAccount?->name ?? 'F', 0, 1) }}</div>
                    <div><strong>{{ $post->socialAccount?->name ?? 'Chưa chọn fanpage' }}</strong><div class="small muted">{{ ($post->published_at ?? $post->scheduled_at)?->setTimezone($tz)->format('H:i d/m/Y') ?? 'Bản nháp' }} · 🌐</div></div></div>
                @if(trim((string) $post->message) !== '')
                    <div class="fb-caption">{{ $post->message }}</div>
                @else
                    <div class="fb-caption muted">(Chưa có nội dung)</div>
                @endif
                @if($tagLine = implode(' ', \App\Support\Hashtags::missing($post->message, $post->hashtags)))<div class="fb-tags">{{ $tagLine }}</div>@endif
                @if($post->type !== 'text' && $n)
                    <div class="fb-photos {{ $grid }}">
                        @foreach($photos->take($n > 4 ? 6 : 4) as $img)<img src="{{ $img->url() }}" alt="{{ $img->displayName() }}">@endforeach
                    </div>
                    @if($n > 6)<p class="small muted">+{{ $n - 6 }} ảnh nữa</p>@endif
                @endif
            </div>
            <p class="small muted">{{ mb_strlen($post->fullMessage()) }} ký tự @if($post->type !== 'text') · {{ $n }} ảnh @endif</p>
            @if($post->type === 'text' && $n)<p class="small muted">Bài chỉ chữ: {{ $n }} ảnh đã chọn sẽ không được đăng.</p>@endif
        </div>

        @if($post->status === 'published' && $post->post_id)@include('partials.post_metrics', ['video' => $post])
        @elseif($post->status === 'published')@include('partials.manual_metrics', ['video' => $post, 'action' => route('posts.manual_metrics', $post)])@endif

        <div class="card">
            <div class="actions" style="justify-content:space-between">
                <h2 style="margin:0">Gợi ý caption của AI</h2>
                @if($canEdit)
                    <form method="POST" action="{{ route('posts.captions', $post) }}">@csrf <button class="btn btn-secondary btn-sm">✍️ {{ $post->variants ? 'AI viết lại' : 'Nhờ AI viết caption' }}</button></form>
                @endif
            </div>
            @forelse($post->variants ?? [] as $i => $v)
                <div class="variant-card">
                    <h3>Phiên bản {{ $i + 1 }} · {{ $v['angle'] ?? '' }}</h3>
                    <div class="fb-caption small" style="white-space:pre-line">{{ $v['message'] }}</div>
                    @if(! empty($v['hashtags']))<div class="fb-tags small" style="color:#1877f2">{{ implode(' ', $v['hashtags']) }}</div>@endif
                    @if($canEdit)
                        <form method="POST" action="{{ route('posts.variant', $post) }}" style="margin-top:6px">@csrf
                            <input type="hidden" name="index" value="{{ $i }}">
                            <button class="btn btn-sm {{ trim((string) $post->message) === trim($v['message']) ? 'btn-secondary' : '' }}">{{ trim((string) $post->message) === trim($v['message']) ? '✓ Đang dùng' : 'Dùng phiên bản này' }}</button></form>
                    @endif
                </div>
            @empty
                <p class="muted small">Chưa có gợi ý. AI viết 3 phiên bản theo 3 góc khác nhau từ ý tưởng của bạn và hồ sơ thương hiệu.</p>
            @endforelse
            <p class="small muted">Nội dung do AI tạo — hãy kiểm tra số liệu, giá, ưu đãi trước khi gửi duyệt.</p>
        </div>
    </div>

    <div>
        @if($canEdit)
        <div class="card">
            <h2>Nội dung bài</h2>
            <form method="POST" action="{{ route('posts.update', $post) }}" enctype="multipart/form-data">
                @csrf @method('PUT')
                <input type="hidden" name="photos_submitted" value="1">
                <div class="field"><label for="e-title">Tên bài (nội bộ)</label>
                    <input id="e-title" name="title" value="{{ old('title', $post->title) }}" required maxlength="200"></div>
                <div class="field"><label for="e-type">Loại bài</label>
                    <select id="e-type" name="type">
                        @foreach(\App\Models\SocialPost::TYPES as $k => $label)<option value="{{ $k }}" @selected(old('type', $post->type) === $k)>{{ $label }}</option>@endforeach
                    </select></div>
                <div class="field"><label for="e-message">Caption</label>
                    <textarea id="e-message" name="message" rows="8" maxlength="5000">{{ old('message', $post->message) }}</textarea></div>
                <div class="field"><label for="e-hashtags">Hashtag</label>
                    <input id="e-hashtags" name="hashtags" value="{{ old('hashtags', implode(' ', $post->hashtags ?? [])) }}" maxlength="1000" placeholder="#khaitruong #uudai"></div>
                <div class="field"><label>Ảnh ({{ $n }} đã chọn)</label>
                    @if($library->isNotEmpty())
                        <div class="photo-pick">
                            @foreach($library as $img)
                                <label title="{{ $img->displayName() }}"><input type="checkbox" name="media_ids[]" value="{{ $img->id }}" @checked(in_array($img->id, old('media_ids', $selected)))><img src="{{ $img->url() }}" alt="{{ $img->displayName() }}" loading="lazy"></label>
                            @endforeach
                        </div>
                    @else
                        <p class="small muted">Thư viện chưa có ảnh.</p>
                    @endif
                    <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple style="margin-top:8px" aria-label="Tải thêm ảnh">
                    <div class="hint">Ảnh tải lên được thêm vào cuối album và lưu trong Thư viện file.</div></div>
                <div class="field"><label for="e-brief">Ý tưởng cho AI</label>
                    <textarea id="e-brief" name="brief" rows="3" maxlength="3000">{{ old('brief', $post->brief) }}</textarea></div>
                <div class="grid grid-2">
                    <div class="field"><label for="e-campaign">Chiến dịch</label>
                        <select id="e-campaign" name="campaign_id"><option value="">— Không —</option>
                            @foreach($campaigns as $c)<option value="{{ $c->id }}" @selected(old('campaign_id', $post->campaign_id) == $c->id)>{{ $c->name }}</option>@endforeach
                        </select></div>
                    <div class="field"><label for="e-fanpage">Fanpage</label>
                        <select id="e-fanpage" name="social_account_id"><option value="">— Chọn —</option>
                            @foreach($fanpages as $f)<option value="{{ $f->id }}" @selected(old('social_account_id', $post->social_account_id) == $f->id)>{{ $f->name }}{{ $f->isManual() ? ' (đăng tay)' : ($f->isLive() || str_contains($f->name, 'giả lập') ? '' : ' (giả lập)') }}</option>@endforeach
                        </select></div>
                </div>
                <button class="btn">💾 Lưu</button>
                @if($post->status === 'pending_approval')<p class="small muted">Sửa nội dung khi đang chờ duyệt sẽ rút bài về nháp — cần gửi duyệt lại.</p>@endif
            </form>
        </div>
        @endif

        <div class="card">
            <h2>Phê duyệt đăng fanpage</h2>
            @php $canSchedule = ($canProduce || $user->hasPermission('approvals.decide')) && ! in_array($post->status, ['publishing', 'awaiting_manual', 'published', 'rejected'], true); @endphp
            <div class="schedule-box">
                <p class="small"><strong>⏰ Giờ đăng:</strong>
                    @if($post->scheduled_at) {{ $post->scheduled_at->setTimezone($tz)->format('H:i d/m/Y') }} (giờ Việt Nam)
                    @else <span class="muted">đăng ngay khi được duyệt</span>@endif</p>
                @if($canSchedule)
                    <form method="POST" action="{{ route('posts.schedule', $post) }}" class="actions" style="align-items:flex-end">
                        @csrf
                        <div class="field" style="margin:0"><label for="scheduled_at" class="small">Hẹn giờ đăng</label>
                            <input type="datetime-local" id="scheduled_at" name="scheduled_at" required
                                   value="{{ $post->scheduled_at?->setTimezone($tz)->format('Y-m-d\TH:i') }}" min="{{ now($tz)->format('Y-m-d\TH:i') }}"></div>
                        <button class="btn btn-secondary btn-sm" name="action" value="set">{{ $post->scheduled_at ? 'Đổi giờ' : 'Hẹn giờ' }}</button>
                    </form>
                    <div class="actions" style="margin-top:6px">
                        @if($post->status === 'scheduled')
                            <form method="POST" action="{{ route('posts.schedule', $post) }}">@csrf
                                <button class="btn btn-sm" name="action" value="now" onclick="return confirm('Đăng bài lên fanpage ngay bây giờ?')">📘 Đăng ngay</button></form>
                        @elseif($post->scheduled_at)
                            <form method="POST" action="{{ route('posts.schedule', $post) }}">@csrf
                                <button class="btn btn-secondary btn-sm" name="action" value="clear">Bỏ hẹn giờ</button></form>
                        @endif
                    </div>
                @endif
            </div>
            @if($approval)
                <p>Trạng thái: @include('partials.status', ['value' => $approval->status, 'label' => $approval->statusLabel()])
                    @if($approval->decider) · {{ $approval->decider->name }} lúc {{ $approval->decided_at?->format('d/m/Y H:i') }}@endif</p>
                @if($canDecide)
                    <form method="POST" action="{{ route('posts.decide', $post) }}">
                        @csrf
                        <div class="field"><label for="comment">Nhận xét (bắt buộc khi từ chối hoặc yêu cầu chỉnh sửa)</label>
                            <textarea id="comment" name="comment"></textarea></div>
                        <div class="actions">
                            @php $when = $post->scheduled_at && $post->scheduled_at->isFuture() ? ' lúc '.$post->scheduled_at->setTimezone($tz)->format('H:i d/m/Y') : ' ngay'; @endphp
                            <button class="btn btn-success" name="action" value="approve" onclick="return confirm('Duyệt và đăng bài lên fanpage {{ $post->socialAccount?->name }}{{ $when }}?')">✓ Duyệt &amp; {{ $post->scheduled_at && $post->scheduled_at->isFuture() ? 'hẹn giờ đăng' : 'đăng fanpage' }}</button>
                            <button class="btn btn-secondary" name="action" value="request_changes">↺ Yêu cầu chỉnh sửa</button>
                            <button class="btn btn-danger" name="action" value="reject" onclick="return confirm('Từ chối bài này?')">✕ Từ chối</button>
                            <button class="btn btn-secondary" name="action" value="comment">Gửi nhận xét</button>
                        </div>
                    </form>
                @elseif($approval->status === 'pending' && (int) $approval->requested_by === $user->id)
                    @include('partials.self_approval_notice', ['noun' => 'bài đăng'])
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
                <p class="muted small">Chưa gửi duyệt.</p>
            @endif
        </div>

        <div class="card">
            <h2>Lịch sử AI Run</h2>
            <ul class="timeline">
                @forelse($post->runs as $r)
                    <li class="small"><a href="{{ route('ai.runs.show', $r) }}">{{ $r->typeLabel() }}</a>
                        @include('partials.status', ['value' => $r->status, 'label' => $r->statusLabel()])
                        <span class="muted">{{ $r->model }} · {{ $r->created_at->format('d/m H:i') }}</span></li>
                @empty
                    <li class="small muted">—</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
