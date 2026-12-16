@php
    $vals = array_values($series);
    $n = count($vals);
    $max = max(1, ...($vals ?: [0]));
    $w = 100; $h = 30;
    $pts = $n > 1 ? collect($vals)->map(fn ($v, $i) => round($i / ($n - 1) * $w, 2).','.round($h - $v / $max * ($h - 3) - 1, 2))->implode(' ') : null;
    $gid = 'sg'.($id ?? uniqid());
@endphp
@if($pts)
<svg class="ad-spark" viewBox="0 0 {{ $w }} {{ $h }}" preserveAspectRatio="none" role="img" aria-label="Hoạt động theo ngày: tổng {{ array_sum($vals) }}">
    <defs><linearGradient id="{{ $gid }}" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#2f5bea" stop-opacity=".28"/><stop offset="1" stop-color="#2f5bea" stop-opacity="0"/></linearGradient></defs>
    <polygon points="0,{{ $h }} {{ $pts }} {{ $w }},{{ $h }}" fill="url(#{{ $gid }})"/>
    <polyline points="{{ $pts }}" fill="none" stroke="#2f5bea" stroke-width="1.6" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
</svg>
@endif
