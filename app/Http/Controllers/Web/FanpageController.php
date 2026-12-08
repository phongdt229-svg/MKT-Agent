<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Services\AuditLogger;
use App\Services\Studio\StudioService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Quản lý fanpage Facebook dùng để đăng video. Page Access Token được mã hóa. */
class FanpageController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->hasPermission('providers.view'), 403);

        return view('fanpages.index', [
            'fanpages' => SocialAccount::withCount(['videoProjects as published_count' => fn ($q) => $q->where('status', 'published')])
                ->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->hasPermission('providers.manage'), 403);

        return view('fanpages.form', ['fanpage' => new SocialAccount(['mode' => 'live', 'enabled' => true])]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->hasPermission('providers.manage'), 403);
        $data = $this->validated($request);
        $fanpage = SocialAccount::create($data + ['platform' => 'facebook', 'created_by' => $request->user()->id]);
        AuditLogger::log('fanpage.created', $fanpage, ['mode' => $fanpage->mode, 'has_credential' => $fanpage->hasToken()]);

        return redirect()->route('fanpages.index')->with('success', 'Đã thêm fanpage. Hãy bấm "Kiểm tra" để xác nhận kết nối.');
    }

    public function edit(Request $request, SocialAccount $fanpage)
    {
        abort_unless($request->user()->hasPermission('providers.manage'), 403);

        return view('fanpages.form', ['fanpage' => $fanpage]);
    }

    public function update(Request $request, SocialAccount $fanpage)
    {
        abort_unless($request->user()->hasPermission('providers.manage'), 403);
        $data = $this->validated($request, $fanpage);
        if ($data['access_token'] === null) {
            unset($data['access_token']); // để trống = giữ token cũ
        }
        if ($request->boolean('clear_token')) {
            $data['access_token'] = null;
        }
        $fanpage->update($data);
        AuditLogger::log('fanpage.updated', $fanpage, ['mode' => $fanpage->mode, 'credential_changed' => array_key_exists('access_token', $data)]);

        return redirect()->route('fanpages.index')->with('success', 'Đã cập nhật fanpage.');
    }

    public function test(Request $request, SocialAccount $fanpage, StudioService $studio)
    {
        abort_unless($request->user()->hasPermission('providers.manage'), 403);
        $result = $studio->testAccount($fanpage);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    private function validated(Request $request, ?SocialAccount $fanpage = null): array
    {
        $org = $request->user()->organization_id;
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'page_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_.\-]+$/',
                Rule::unique('social_accounts', 'page_id')->where('organization_id', $org)->where('platform', 'facebook')->ignore($fanpage?->id)],
            'mode' => ['required', Rule::in(array_keys(SocialAccount::MODES))],
            'access_token' => 'nullable|string|max:1000',
            'enabled' => 'nullable|boolean',
        ], [], ['name' => 'tên fanpage', 'page_id' => 'Page ID', 'access_token' => 'Page Access Token']);
        $data['enabled'] = $request->boolean('enabled');
        $data['access_token'] = filled($data['access_token'] ?? null) ? trim($data['access_token']) : null;

        return $data;
    }
}
