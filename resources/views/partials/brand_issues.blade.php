{{-- Danh sách cảnh báo từ App\Support\BrandKit::check() --}}
@if(empty($issues))
    @isset($okText)<p class="brand-ok">✅ {{ $okText }}</p>@endisset
@else
    <ul class="brand-issues">
        @foreach($issues as $i)
            <li class="is-{{ $i['level'] }}">{{ $i['level'] === 'error' ? '⛔' : '⚠️' }} {{ $i['message'] }}</li>
        @endforeach
    </ul>
@endif
