{{-- Logo MKT-AGENT: biểu tượng + chữ. Tham số: size (px của biểu tượng), tagline (bool). --}}
@php
    $size = $size ?? 30;
    [$logoMain, $logoAccent] = array_pad(preg_split('/[-\s]+/', config('app.name'), 2), 2, '');
@endphp
<span class="logo">
    <img class="logo-mark" src="{{ asset('img/logo-mark.svg') }}" width="{{ $size }}" height="{{ $size }}" alt="">
    <span class="logo-text">
        <span class="logo-word"><b>{{ $logoMain }}</b>@if($logoAccent)<span>{{ $logoAccent }}</span>@endif</span>
        @if(! empty($tagline))<span class="logo-tag">AI Marketing Team</span>@endif
    </span>
</span>
