{{-- KPI & hiệu quả chiến dịch. Biến: $campaign, $perf (CampaignPerformance::build) --}}
@php
    $canManage = auth()->user()->can('campaigns.manage');
    $t = $perf['totals'];
    $c = $perf['cost'];
    $vnd = fn ($n) => number_format((float) $n, 0, ',', '.').'đ';
    $n = fn ($v) => \App\Services\Marketing\CampaignPerformance::fmt($v);
    $statusText = ['achieved' => '✓ Đạt mục tiêu', 'on_track' => 'Đúng tiến độ', 'running' => 'Đang chạy', 'behind' => 'Chậm tiến độ', 'no_data' => 'Chưa có số liệu'];
@endphp
<div class="card" id="kpi">
    <div class="help-head">
        <div>
            <h2>🎯 KPI &amp; hiệu quả</h2>
            <p class="small muted">
                @if($perf['pace'] !== null)Đã qua <strong>{{ number_format($perf['pace'], 0) }}%</strong> thời gian chiến dịch (vạch đen trên thanh = tiến độ cần đạt). @endif
                Chỉ số tự động lấy từ {{ $t['posts'] }} bài đã đăng của chiến dịch{{ $perf['synced_at'] ? ', cập nhật '.$perf['synced_at']->setTimezone('Asia/Ho_Chi_Minh')->format('H:i d/m') : '' }}.
            </p>
        </div>
        <a class="btn btn-secondary btn-sm" href="{{ route('reports.performance', ['campaign_id' => $campaign->id]) }}">📈 Chi tiết bài đăng</a>
    </div>

    <div class="cost-tiles">
        <div><b>{{ $n($t['views']) }}</b><span>Lượt xem</span></div>
        <div><b>{{ $n($t['reach']) }}</b><span>Tiếp cận</span></div>
        <div><b>{{ $n($t['engagements']) }}</b><span>Tương tác{{ $t['engagement_rate'] !== null ? ' · '.number_format($t['engagement_rate'], 2, ',', '.').'%' : '' }}</span></div>
        <div><b>{{ $vnd($c['total']) }}</b><span>Tổng chi phí (QC {{ $vnd($c['ad_spend']) }} + AI {{ $vnd($c['ai_vnd']) }})</span></div>
        @if($perf['roas'] !== null)<div><b>{{ number_format($perf['roas'], 2, ',', '.') }}x</b><span>ROAS (doanh thu / chi phí)</span></div>@endif
    </div>

    <div class="kpi-list">
        @forelse($perf['kpis'] as $k)
            <div @class(['kpi-row', 'is-'.$k['status']])>
                <div class="kpi-top">
                    <strong>{{ $k['icon'] }} {{ $k['name'] }}</strong>
                    <span><b>{{ $n($k['actual']) }}</b> / {{ $n($k['target']) }}
                        @if($k['progress'] !== null)<span class="muted">({{ number_format($k['progress'], 0) }}%)</span>@endif
                        <span class="kpi-status {{ $k['status'] }}">{{ $statusText[$k['status']] }}</span></span>
                </div>
                <div class="kpi-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min(100, (int) ($k['progress'] ?? 0)) }}" aria-label="{{ $k['name'] }}">
                    <span style="width: {{ min(100, $k['progress'] ?? 0) }}%"></span>
                    @if($perf['pace'] !== null && $k['status'] !== 'achieved')<i style="left: calc({{ $perf['pace'] }}% - 1px)" title="Tiến độ cần đạt"></i>@endif
                </div>
                <div class="small muted">{{ $k['model']->metric === 'link_clicks' ? 'Tự động từ link theo dõi' : ($k['auto'] ? 'Tự động từ bài đăng' : ($k['model']->metric === 'leads' ? 'Nhập tay (kênh khác) + khách từ form' : 'Nhập tay')) }}
                    @if($k['cost_per'] !== null) · {{ $k['cost_label'] }}: <strong>{{ $vnd($k['cost_per']) }}</strong>@endif
                    @if($k['model']->achieved_at) · đạt lúc {{ $k['model']->achieved_at->setTimezone('Asia/Ho_Chi_Minh')->format('d/m/Y') }}@endif</div>
                @if($canManage)
                    <details class="kpi-more"><summary class="small">✏️ {{ $k['auto'] ? 'Sửa mục tiêu' : 'Cập nhật số liệu' }}</summary>
                    <form method="POST" action="{{ route('campaigns.kpis.update', [$campaign, $k['model']]) }}" class="kpi-edit">
                        @csrf @method('PUT')
                        <div class="field"><label class="small">Mục tiêu</label><input name="target" inputmode="decimal" value="{{ $n($k['target']) }}" required></div>
                        @unless($k['auto'])
                            <div class="field"><label class="small">Số thực tế</label><input name="manual_actual" inputmode="decimal" value="{{ $k['model']->manual_actual !== null ? $n($k['model']->manual_actual) : '' }}" placeholder="Nhập số mới nhất"></div>
                        @endunless
                        @if($k['model']->metric === 'custom')<input type="hidden" name="label" value="{{ $k['model']->label }}">@endif
                        <button class="btn btn-secondary btn-sm">Lưu</button>
                    </form>
                    <form method="POST" action="{{ route('campaigns.kpis.destroy', [$campaign, $k['model']]) }}" onsubmit="return confirm('Xóa KPI này?')" style="margin-top:4px">@csrf @method('DELETE')<button class="btn-link small">Xóa KPI</button></form>
                    </details>
                @endif
            </div>
        @empty
            <p class="muted">Chưa đặt KPI. @if($canManage)Thêm vài chỉ tiêu bên dưới để theo dõi tiến độ chiến dịch.@endif</p>
        @endforelse
    </div>

    @if($canManage)
        <div class="grid grid-2">
            <form method="POST" action="{{ route('campaigns.kpis.store', $campaign) }}" class="kpi-edit">
                @csrf
                <div class="field"><label class="small" for="kpi-metric">Thêm KPI</label>
                    <select id="kpi-metric" name="metric" onchange="this.form.querySelector('.kpi-label').hidden = this.value !== 'custom'">
                        @foreach(\App\Models\CampaignKpi::METRICS as $key => $meta)<option value="{{ $key }}">{{ $meta['icon'] }} {{ $meta['label'] }}{{ $meta['auto'] ? ' (tự động)' : '' }}</option>@endforeach
                    </select></div>
                <div class="field kpi-label" hidden><label class="small">Tên chỉ số</label><input name="label" maxlength="120" placeholder="VD: Lượt tải app"></div>
                <div class="field"><label class="small">Mục tiêu</label><input name="target" inputmode="decimal" required placeholder="VD: 50.000"></div>
                <button class="btn btn-sm">+ Thêm</button>
            </form>
            <form method="POST" action="{{ route('campaigns.spend', $campaign) }}" class="kpi-edit">
                @csrf @method('PUT')
                <div class="field"><label class="small" for="ad_spend">Chi phí quảng cáo đã chi (đ)</label>
                    <input id="ad_spend" name="ad_spend" inputmode="numeric" value="{{ $campaign->ad_spend ? number_format($campaign->ad_spend, 0, ',', '.') : '' }}" placeholder="VD: 5.000.000"></div>
                <button class="btn btn-secondary btn-sm">Lưu chi phí</button>
                <span class="small muted" style="flex-basis:100%">Chi phí AI ({{ $vnd($c['ai_vnd']) }} ≈ ${{ number_format($c['ai_usd'], 2) }}) được cộng tự động.</span>
            </form>
        </div>
    @endif
</div>
