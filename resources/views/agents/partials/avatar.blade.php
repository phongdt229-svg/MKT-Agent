@php
    $icons = ['ai_manager' => '🧭', 'marketing_strategist' => '♟️', 'seo_specialist' => '🔎', 'content_writer' => '✍️', 'social_media_specialist' => '📣',
        'ads_specialist' => '🎯', 'research_analyst' => '🔬', 'data_analyst' => '📊', 'brand_specialist' => '🏷️', 'marketing_qa' => '🛡️',
        'script_writer' => '📝', 'video_producer' => '🎬', 'fanpage_manager' => '📘', 'email_marketer' => '✉️'];
    $palette = [['#6366f1', '#8b5cf6'], ['#0ea5e9', '#2563eb'], ['#10b981', '#059669'], ['#f59e0b', '#ea580c'], ['#ec4899', '#db2777'], ['#14b8a6', '#0d9488'], ['#8b5cf6', '#6d28d9'], ['#f43f5e', '#e11d48']];
    [$c1, $c2] = $palette[crc32($agent->code) % count($palette)];
@endphp
<span class="ad-avatar {{ $size ?? '' }}" style="background: linear-gradient(135deg, {{ $c1 }}, {{ $c2 }})" aria-hidden="true">{{ $icons[$agent->code] ?? '🤖' }}@isset($status)<span class="st s-{{ $status }}" data-live-dot></span>@endisset</span>
