<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $form->title }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<main style="max-width:480px;margin:32px auto;padding:0 16px">
    <div class="card">
        <h1>{{ $form->title }}</h1>
        @if($form->intro)<p class="muted">{{ $form->intro }}</p>@endif
        @if(session('sent'))
            <div class="alert alert-success" role="status">Đã gửi. Chúng tôi sẽ liên hệ lại sớm.</div>
        @else
            @if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
            <form method="POST" action="{{ route('leads.public.store', $form->code) }}">@csrf
                <input type="hidden" name="source" value="{{ old('source', $source) }}">
                <div style="position:absolute;left:-9999px" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
                <div class="field"><label for="name">Họ tên *</label><input id="name" name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name"></div>
                <div class="field"><label for="phone">Số điện thoại *</label><input id="phone" name="phone" type="tel" value="{{ old('phone') }}" required maxlength="30" autocomplete="tel"></div>
                <div class="field"><label for="note">Bạn cần hỗ trợ gì?</label><textarea id="note" name="note" rows="3" maxlength="1000">{{ old('note') }}</textarea></div>
                <p class="small muted">Thông tin chỉ dùng để liên hệ lại với bạn.</p>
                <button class="btn">Gửi</button>
            </form>
        @endif
    </div>
</main>
</body>
</html>
