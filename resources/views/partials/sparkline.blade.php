{{-- Biểu đồ đường nhỏ. Tham số: values (list<int|float>), label (mô tả cho trình đọc màn hình), width, height --}}
@php
    $vals = array_values($values ?? []);
    $w = $width ?? 260; $h = $height ?? 56; $pad = 3;
    $max = max($vals ?: [0]); $min = min($vals ?: [0]); $span = max(1, $max - $min); $n = count($vals);
    $pts = collect($vals)->map(fn ($v, $i) => round($pad + ($n > 1 ? $i / ($n - 1) : 0) * ($w - 2 * $pad), 1).','.round($h - $pad - ($v - $min) / $span * ($h - 2 * $pad), 1))->implode(' ');
@endphp
@if($n >= 2)
<svg class="sparkline" viewBox="0 0 {{ $w }} {{ $h }}" width="{{ $w }}" height="{{ $h }}" role="img" aria-label="{{ $label ?? 'Biểu đồ' }}: từ {{ number_format($vals[0], 0, ',', '.') }} lên {{ number_format(end($vals), 0, ',', '.') }}">
    <polyline points="{{ $pad }},{{ $h - $pad }} {{ $pts }} {{ $w - $pad }},{{ $h - $pad }}" fill="rgba(47,91,234,.10)" stroke="none"/>
    <polyline points="{{ $pts }}" fill="none" stroke="var(--primary)" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>
    <circle cx="{{ explode(',', collect(explode(' ', $pts))->last())[0] }}" cy="{{ explode(',', collect(explode(' ', $pts))->last())[1] }}" r="3" fill="var(--primary)"/>
</svg>
@endif
