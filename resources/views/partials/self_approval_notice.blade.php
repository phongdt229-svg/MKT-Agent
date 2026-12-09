{{-- Thông báo khi người xem là người tạo: không được tự duyệt (tách người làm và người duyệt). --}}
@php
    $approvers = \App\Models\User::inOrganization(auth()->user()->organization_id)
        ->where('id', '!=', auth()->id())->where('is_active', true)->get()
        ->filter(fn ($u) => $u->hasPermission('approvals.decide'))->take(4);
@endphp
<div class="alert alert-info" role="status">
    🔒 <strong>Bạn là người tạo {{ $noun }} này nên không thể tự duyệt.</strong>
    Quy tắc an toàn: người làm và người duyệt phải là hai người khác nhau trước khi đăng ra bên ngoài.
    @if($approvers->isNotEmpty())
        <div class="small" style="margin-top:6px">Người có thể duyệt:
            {{ $approvers->map(fn ($u) => $u->name.' ('.$u->roleLabel().')')->implode(', ') }}.</div>
    @endif
    @if(app()->environment('local'))
        <div class="small muted" style="margin-top:4px">Đang chạy thử trên máy: đăng xuất rồi đăng nhập tài khoản Manager <code>{{ env('DEMO_MANAGER_EMAIL') ?: 'manager@example.com' }}</code> để duyệt.</div>
    @endif
</div>
