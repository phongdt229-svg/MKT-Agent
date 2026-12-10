@php
    $budgetUser = auth()->user();
    $budgetNow = \App\Support\AiBudget::status($budgetUser->organization_id);
    $showBudget = $budgetNow['level'] === 'exceeded' || ($budgetNow['level'] === 'warning' && $budgetUser->hasPermission('reports.view'));
@endphp
@if($showBudget)
    <div class="alert {{ $budgetNow['level'] === 'exceeded' ? 'alert-error' : 'alert-warning' }} budget-banner" role="status">
        <span style="font-size:20px">{{ $budgetNow['level'] === 'exceeded' ? '🛑' : '💸' }}</span>
        <span>
            @if($budgetNow['level'] === 'exceeded')
                <strong>Đã hết ngân sách AI tháng này</strong> (${{ number_format($budgetNow['spent'], 2) }} / ${{ number_format($budgetNow['limit'], 2) }}) — lập kế hoạch, viết kịch bản và làm phim AI đang bị chặn.
            @else
                <strong>Ngân sách AI đã dùng {{ $budgetNow['percent'] }}%</strong> (${{ number_format($budgetNow['spent'], 2) }} / ${{ number_format($budgetNow['limit'], 2) }}).
            @endif
            @can('reports.view') <a href="{{ route('reports.usage') }}#budget">Xem chi tiết{{ $budgetUser->hasPermission('users.manage') ? ' / nâng hạn mức' : '' }} →</a> @endcan
        </span>
    </div>
@endif
