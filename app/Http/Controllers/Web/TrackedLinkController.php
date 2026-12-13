<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\TrackedLink;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TrackedLinkController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        abort_unless($u->hasPermission('reports.view') || $this->canManage($u), 403);

        return view('links.index', [
            'links' => TrackedLink::with('campaign:id,name')->latest('id')->paginate(20),
            'campaigns' => Campaign::orderBy('name')->get(['id', 'name']),
            'canManage' => $this->canManage($u),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->canManage($request->user()), 403);
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'target_url' => 'required|url:http,https|max:2000',
            'utm_source' => 'required|alpha_dash|max:60',
            'utm_medium' => 'required|alpha_dash|max:60',
            'campaign_id' => ['nullable', 'integer', Rule::exists('campaigns', 'id')->where('organization_id', $request->user()->organization_id)],
        ], [], ['name' => 'tên link', 'target_url' => 'địa chỉ đích', 'utm_source' => 'nguồn', 'utm_medium' => 'kênh']);

        $link = TrackedLink::create($data + ['code' => Str::random(8), 'created_by' => $request->user()->id]);
        AuditLogger::log('link.created', $link, ['target_url' => $link->target_url]);

        return redirect()->route('links.index')->with('success', 'Đã tạo link theo dõi.');
    }

    public function destroy(Request $request, TrackedLink $link)
    {
        abort_unless($this->canManage($request->user()), 403);
        AuditLogger::log('link.deleted', $link, ['name' => $link->name, 'clicks' => $link->clicks]);
        $link->delete();

        return redirect()->route('links.index')->with('success', 'Đã xóa link.');
    }

    /** Công khai: đếm rồi chuyển hướng tới địa chỉ đã lưu. Bỏ qua bot xem trước link (kể cả của Facebook). */
    public function follow(Request $request, string $code)
    {
        $link = TrackedLink::withoutGlobalScopes()->where('code', $code)->firstOrFail();
        if (! preg_match('/bot|crawl|spider|facebookexternalhit|preview/i', (string) $request->userAgent())) {
            $link->newQueryWithoutScopes()->whereKey($link->id)->increment('clicks', 1, ['last_clicked_at' => now()]);
        }

        return redirect()->away($link->destination());
    }

    private function canManage($user): bool
    {
        return $user->hasPermission('campaigns.manage') || $user->hasPermission('studio.produce');
    }
}
