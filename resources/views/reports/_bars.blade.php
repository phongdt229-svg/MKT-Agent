{{--
    Biểu đồ cột một chuỗi, vẽ SVG phía máy chủ (không thư viện JS).
    $points: list<['label' => string, 'value' => float, 'tip' => string, 'parts' => ?list<float>]>
             'parts' (tùy chọn): cột chồng, phần 1 màu chính, phần 2 màu cam (.bar-2)
    $fmt: callable(float): string  — định dạng nhãn trục Y
    $title: string (tên biểu đồ, dùng cho aria-label)
--}}
@php
    $W = 600; $H = 250; $padL = 62; $padR = 6; $padT = 12; $padB = 30;
    $plotW = $W - $padL - $padR; $plotH = $H - $padT - $padB;
    $n = max(count($points), 1);
    $max = max(array_merge([0], array_column($points, 'value')));
    // trục Y "đẹp": làm tròn lên theo bậc 1-2-5
    $niceMax = 1;
    if ($max > 0) {
        $exp = 10 ** floor(log10($max));
        foreach ([1, 2, 2.5, 5, 10] as $m) { if ($m * $exp >= $max) { $niceMax = $m * $exp; break; } }
    }
    $slot = $plotW / $n;
    $barW = max(2, min(28, $slot * 0.62));
    $base = $padT + $plotH;
    $labelEvery = (int) ceil($n / 7);
@endphp
<svg class="chart" viewBox="0 0 {{ $W }} {{ $H }}" role="img" aria-label="{{ $title }}">
    @foreach([0, 0.25, 0.5, 0.75, 1] as $f)
        @php $y = $base - $f * $plotH; @endphp
        <line x1="{{ $padL }}" x2="{{ $W - $padR }}" y1="{{ $y }}" y2="{{ $y }}" class="{{ $f == 0 ? 'axis' : 'grid' }}"/>
        <text x="{{ $padL - 8 }}" y="{{ $y + 4 }}" text-anchor="end" class="tick">{{ $fmt($niceMax * $f) }}</text>
    @endforeach
    @foreach($points as $i => $p)
        @php
            $cx = $padL + $slot * $i + $slot / 2;
            $x = $cx - $barW / 2;
            $h = $niceMax > 0 ? ($p['value'] / $niceMax) * $plotH : 0;
            $y = $base - $h;
            $r = min(4, $barW / 2, $h);
        @endphp
        <g class="col">
            <title>{{ $p['tip'] }}</title>
            <rect class="hit" x="{{ $padL + $slot * $i }}" y="{{ $padT }}" width="{{ $slot }}" height="{{ $plotH }}"/>
            @if($h > 0 && ! empty($p['parts']))
                @php $acc = 0; @endphp
                @foreach($p['parts'] as $k => $part)
                    @php $pv = is_array($part) ? $part['v'] : $part; $pc = is_array($part) ? $part['c'] : ($k ? 'bar-'.($k + 1) : ''); @endphp
                    @if($pv > 0)
                        @php $ph = ($pv / $niceMax) * $plotH; $py = $base - (($acc + $pv) / $niceMax) * $plotH; $acc += $pv; @endphp
                        <rect class="bar {{ $pc }}" x="{{ $x }}" y="{{ $py }}" width="{{ $barW }}" height="{{ $ph }}"/>
                    @endif
                @endforeach
            @elseif($h > 0)
                <path class="bar" d="M{{ $x }},{{ $base }} V{{ $y + $r }} Q{{ $x }},{{ $y }} {{ $x + $r }},{{ $y }} H{{ $x + $barW - $r }} Q{{ $x + $barW }},{{ $y }} {{ $x + $barW }},{{ $y + $r }} V{{ $base }} Z"/>
            @endif
            @if($i % $labelEvery === 0)
                <text x="{{ $cx }}" y="{{ $H - 8 }}" text-anchor="middle" class="tick">{{ $p['label'] }}</text>
            @endif
        </g>
    @endforeach
</svg>
