<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadForm;
use App\Support\Notifier;
use Illuminate\Http\Request;

/** Phần công khai của form thu khách. Không cần đăng nhập. */
class PublicLeadController extends Controller
{
    public function show(Request $request, string $code)
    {
        return view('leads.public', [
            'form' => $this->form($code),
            'source' => mb_substr((string) $request->query('utm_source'), 0, 60),
        ]);
    }

    public function store(Request $request, string $code)
    {
        $form = $this->form($code);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9 .\-]{8,}$/'],
            'note' => 'nullable|string|max:1000',
            'source' => 'nullable|string|max:60',
        ], [], ['name' => 'họ tên', 'phone' => 'số điện thoại', 'note' => 'nội dung']);

        // ô "website" bị ẩn: người thật để trống, bot thường điền → nhận im lặng, không lưu
        if (! $request->filled('website')) {
            $lead = Lead::create($data + [
                'organization_id' => $form->organization_id, 'lead_form_id' => $form->id, 'campaign_id' => $form->campaign_id,
            ]);
            // thông báo không kèm số điện thoại
            Notifier::send(Notifier::managers($form->organization_id), 'lead_received', 'Khách mới từ form: '.$form->title,
                'Mở danh sách khách tiềm năng để liên hệ.', route('leads.index'), '🧲', ['lead_id' => $lead->id]);
        }

        return redirect()->route('leads.public', $form->code)->with('sent', true);
    }

    private function form(string $code): LeadForm
    {
        return LeadForm::withoutGlobalScopes()->where('code', $code)->where('enabled', true)->firstOrFail();
    }
}
