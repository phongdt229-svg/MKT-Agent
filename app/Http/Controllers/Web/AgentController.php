<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\AgentRequest;
use App\Models\Agent;
use App\Models\AiProvider;
use App\Services\AgentService;
use App\Services\Ai\AgentDraftBuilder;
use App\Services\Ai\AgentDraftService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AgentController extends Controller
{
    public function __construct(private AgentService $agents) {}

    public function index()
    {
        Gate::authorize('agents.view');

        return view('agents.index', ['agents' => Agent::with('provider')->orderBy('name')->get()]);
    }

    public function create()
    {
        Gate::authorize('agents.manage');

        return view('agents.form', ['agent' => new Agent(['enabled' => true]), 'providers' => AiProvider::orderBy('name')->get()]);
    }

    /** Nhập mô tả công việc → soạn bản nháp Agent (theo mẫu hoặc AI). */
    public function generateForm()
    {
        Gate::authorize('agents.manage');
        $manager = Agent::with('provider')->where('code', config('ai.manager_agent_code'))->first();

        return view('agents.generate', [
            'aiReady' => $manager?->isUsable() ?? false,
            'aiModel' => $manager?->effectiveModel(),
            'examples' => [
                'Viết chuỗi 5 email chăm sóc khách hàng sau khi mua hàng, nhắc dùng sản phẩm và giới thiệu ưu đãi mua lại.',
                'Trả lời bình luận và tin nhắn fanpage: tư vấn sản phẩm, báo giá theo bảng giá, xin số điện thoại khách quan tâm.',
                'Lên kế hoạch quảng cáo Facebook Ads và TikTok Ads hằng tháng: chia tệp khách, ngân sách đề xuất, mẫu nội dung quảng cáo.',
                'Phân tích số liệu bài đăng và KPI chiến dịch mỗi tuần, chỉ ra bài hiệu quả và đề xuất cải thiện.',
            ],
        ]);
    }

    public function generate(Request $request, AgentDraftService $drafts)
    {
        Gate::authorize('agents.manage');
        $data = $request->validate([
            'job_description' => 'required|string|min:15|max:4000',
            'mode' => 'required|in:template,ai',
        ], [], ['job_description' => 'mô tả công việc']);

        $result = $drafts->generate($request->user(), $data['job_description'], $data['mode']);
        $d = $result['draft'];
        $manager = Agent::with('provider')->where('code', config('ai.manager_agent_code'))->first();
        $providerId = $manager?->isUsable() ? $manager->provider_id : AiProvider::where('enabled', true)->orderBy('id')->value('id');
        $json = fn ($v) => json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        return redirect()->route('agents.create')
            ->withInput([
                'name' => $d['name'], 'code' => $d['code'], 'role' => $d['role'],
                'capabilities' => implode(', ', $d['capabilities']),
                'provider_id' => (string) $providerId, 'model' => '',
                'description' => $d['description'], 'system_instructions' => $d['system_instructions'],
                'input_schema' => $json($d['input_schema']), 'output_schema' => $json($d['output_schema']),
                'enabled' => '1',
            ])
            ->with('agent_draft', [
                'source' => $result['source'],
                'note' => $result['note'],
                'run_id' => $result['run']?->id,
                'matched' => array_map(fn ($k) => AgentDraftBuilder::PROFILES[$k]['name'], array_slice($d['matched'], 0, 3)),
            ]);
    }

    public function store(AgentRequest $request)
    {
        $this->agents->create($request->user(), $request->validated());

        return redirect()->route('agents.index')->with('success', 'Đã thêm Agent.');
    }

    public function edit(Agent $agent)
    {
        Gate::authorize('agents.view');

        return view('agents.form', [
            'agent' => $agent->load('versions.creator:id,name'),
            'providers' => AiProvider::orderBy('name')->get(),
        ]);
    }

    public function update(AgentRequest $request, Agent $agent)
    {
        $this->agents->update($agent, $request->user(), $request->validated());

        return redirect()->route('agents.edit', $agent)->with('success', 'Đã lưu Agent (phiên bản '.$agent->version.').');
    }
}
