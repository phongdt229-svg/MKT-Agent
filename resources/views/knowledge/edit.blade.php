@extends('layouts.app')
@section('title', 'Sửa tài liệu')
@section('content')
<div class="page-head">
    <div><h1>📚 Sửa tài liệu</h1>
        <p class="muted"><a href="{{ route('knowledge.index') }}">← Kho kiến thức</a> · AI đã dùng {{ $doc->used_count }} lần @if($doc->last_used_at), lần cuối {{ $doc->last_used_at->diffForHumans() }}@endif</p></div>
</div>
<div class="card" style="max-width:860px">
    @include('knowledge._form', ['action' => route('knowledge.update', $doc), 'method' => 'PUT', 'label' => '💾 Lưu'])
</div>
@endsection
