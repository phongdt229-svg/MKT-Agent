<?php

namespace App\Services\DataTransfer;

use App\Models\Agent;
use App\Models\AiProvider;
use App\Models\BrandProduct;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CampaignKpi;
use App\Models\KnowledgeDoc;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\VideoTemplate;
use App\Services\AgentService;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Chuyển dữ liệu cấu hình giữa 2 máy (VD local → production) bằng file JSON:
 * thương hiệu, sản phẩm, kho kiến thức, chiến dịch, fanpage, Agent, mẫu video.
 * Không chứa API key / token / dữ liệu cá nhân. Nhập = thêm mới hoặc cập nhật theo tên / mã, KHÔNG xóa gì.
 * Xem trước dùng đúng code nhập nhưng chạy trong transaction rồi hủy, nên số liệu xem trước khớp kết quả thật.
 */
class ConfigTransfer
{
    public const FORMAT = 'mkt-agent-config';

    public const SECTIONS = [
        'brand' => 'Thương hiệu & sản phẩm',
        'knowledge' => 'Kho kiến thức',
        'campaigns' => 'Chiến dịch & KPI',
        'fanpages' => 'Fanpage (không kèm token)',
        'agents' => 'Agent AI (không kèm Provider / API key)',
        'templates' => 'Mẫu video',
    ];

    public function __construct(private AgentService $agents) {}

    // ───────────────────────── Xuất ─────────────────────────

    public function export(int $organizationId, array $sections): array
    {
        $out = [];
        $q = fn (string $model) => $model::withoutGlobalScopes()->where('organization_id', $organizationId);

        if (in_array('brand', $sections, true)) {
            $p = $q(BrandProfile::class)->first();
            $out['brand'] = [
                'profile' => $p?->only(['name', 'tagline', 'description', 'voice', 'audience', 'dos', 'donts', 'banned_words', 'approved_claims', 'hashtags', 'website', 'contact']),
                'products' => $q(BrandProduct::class)->orderBy('name')->get()
                    ->map(fn ($x) => $x->only(['name', 'description', 'price', 'price_note', 'promo', 'url', 'is_active']) + ['promo_until' => $x->promo_until?->toDateString()])->all(),
            ];
        }
        if (in_array('knowledge', $sections, true)) {
            $out['knowledge'] = $q(KnowledgeDoc::class)->with('product:id,name')->orderBy('title')->get()
                ->map(fn ($d) => $d->only(['title', 'category', 'tags', 'content', 'always_include', 'is_active']) + ['product' => $d->product?->name])->all();
        }
        if (in_array('campaigns', $sections, true)) {
            $out['campaigns'] = $q(Campaign::class)->orderBy('name')->get()->map(fn ($c) => $c->only(['name', 'objective', 'target_audience', 'channels', 'budget', 'currency', 'status'])
                + ['start_at' => $c->start_at?->toDateString(), 'end_at' => $c->end_at?->toDateString(),
                    'kpis' => CampaignKpi::withoutGlobalScopes()->where('campaign_id', $c->id)->get()->map->only(['metric', 'label', 'target'])->all()])->all();
        }
        if (in_array('fanpages', $sections, true)) {
            $out['fanpages'] = $q(SocialAccount::class)->orderBy('name')->get()->map->only(['platform', 'name', 'page_id', 'mode', 'enabled'])->all();
        }
        if (in_array('agents', $sections, true)) {
            $out['agents'] = $q(Agent::class)->with('provider:id,type')->orderBy('code')->get()
                ->map(fn ($a) => $a->only(['code', 'name', 'role', 'description', 'system_instructions', 'model', 'input_schema', 'output_schema', 'capabilities', 'enabled'])
                    + ['provider_type' => $a->provider?->type])->all();
        }
        if (in_array('templates', $sections, true)) {
            $out['templates'] = $q(VideoTemplate::class)->with('socialAccount:id,page_id', 'campaign:id,name')->orderBy('name')->get()
                ->map(fn ($t) => $t->only(['name', 'title', 'brief', 'tone', 'duration_seconds'])
                    + ['fanpage_page_id' => $t->socialAccount?->page_id, 'campaign' => $t->campaign?->name])->all();
        }

        return [
            'format' => self::FORMAT, 'version' => 1,
            'exported_at' => now()->toIso8601String(), 'source' => config('app.url'),
            'sections' => $out,
        ];
    }

    // ───────────────────────── Nhập ─────────────────────────

    /** Đọc + kiểm tra file. @throws \InvalidArgumentException */
    public static function decode(string $json): array
    {
        $data = json_decode($json, true);
        if (! is_array($data) || ($data['format'] ?? null) !== self::FORMAT || ! is_array($data['sections'] ?? null)) {
            throw new \InvalidArgumentException('File không phải dữ liệu cấu hình MKT-AGENT (xuất từ trang Chuyển dữ liệu).');
        }
        if ((int) ($data['version'] ?? 0) !== 1) {
            throw new \InvalidArgumentException('Phiên bản file chưa được hỗ trợ.');
        }

        return $data;
    }

    /** Xem trước: chạy toàn bộ rồi hủy, không lưu gì. */
    public function preview(User $user, array $data, array $sections): array
    {
        return $this->run($user, $data, $sections, apply: false);
    }

    public function import(User $user, array $data, array $sections): array
    {
        $result = $this->run($user, $data, $sections, apply: true);
        AuditLogger::log('data.config_imported', $user->organization, [
            'source' => mb_substr((string) ($data['source'] ?? ''), 0, 200),
            'summary' => collect($result)->map(fn ($r) => array_intersect_key($r, array_flip(['create', 'update', 'skip'])))->all(),
        ]);

        return $result;
    }

    /** @return array<string, array{label: string, create: int, update: int, skip: int, notes: list<string>}> */
    private function run(User $user, array $data, array $sections, bool $apply): array
    {
        $src = $data['sections'];
        $org = $user->organization_id;
        $result = [];
        foreach (self::SECTIONS as $key => $label) {
            if (in_array($key, $sections, true) && array_key_exists($key, $src)) {
                $result[$key] = ['label' => $label, 'create' => 0, 'update' => 0, 'skip' => 0, 'notes' => []];
            }
        }

        DB::beginTransaction();
        try {
            foreach (array_keys($result) as $key) {
                $this->{'import'.ucfirst($key)}($org, $user, $src[$key], $result[$key]);
            }
            $apply ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $result;
    }

    private function importBrand(int $org, User $user, mixed $data, array &$r): void
    {
        $profile = is_array($data['profile'] ?? null) ? $data['profile'] : null;
        if ($profile) {
            $p = BrandProfile::withoutGlobalScopes()->firstOrNew(['organization_id' => $org]);
            $fill = [];
            foreach (['name' => 150, 'tagline' => 255, 'description' => 3000, 'voice' => 2000, 'audience' => 2000, 'website' => 255, 'contact' => 255] as $f => $max) {
                $fill[$f] = self::str($profile[$f] ?? null, $max);
            }
            foreach (BrandProfile::LISTS as $f) {
                $fill[$f] = self::lst($profile[$f] ?? null);
            }
            $r[$p->exists ? 'update' : 'create']++;
            $p->fill($fill + ['updated_by' => $user->id])->save();
        }
        foreach (self::rows($data['products'] ?? []) as $x) {
            if (! $name = self::str($x['name'] ?? null, 150)) {
                $r['skip']++;

                continue;
            }
            $product = BrandProduct::withoutGlobalScopes()->where('organization_id', $org)->where('name', $name)->first()
                ?? new BrandProduct(['organization_id' => $org, 'name' => $name]);
            $r[$product->exists ? 'update' : 'create']++;
            $product->fill([
                'description' => self::str($x['description'] ?? null, 2000),
                'price' => is_numeric($x['price'] ?? null) ? (int) $x['price'] : null,
                'price_note' => self::str($x['price_note'] ?? null, 60),
                'promo' => self::str($x['promo'] ?? null, 255),
                'promo_until' => self::date($x['promo_until'] ?? null),
                'url' => self::url($x['url'] ?? null),
                'is_active' => (bool) ($x['is_active'] ?? true),
            ])->save();
        }
    }

    private function importKnowledge(int $org, User $user, mixed $rows, array &$r): void
    {
        foreach (self::rows($rows) as $x) {
            $title = self::str($x['title'] ?? null, 200);
            $content = self::str($x['content'] ?? null, KnowledgeDoc::MAX_LENGTH);
            if (! $title || ! $content) {
                $r['skip']++;

                continue;
            }
            $doc = KnowledgeDoc::withoutGlobalScopes()->where('organization_id', $org)->where('title', $title)->first()
                ?? new KnowledgeDoc(['organization_id' => $org, 'title' => $title, 'created_by' => $user->id]);
            $productId = ($name = self::str($x['product'] ?? null, 150))
                ? BrandProduct::withoutGlobalScopes()->where('organization_id', $org)->where('name', $name)->value('id') : null;
            $r[$doc->exists ? 'update' : 'create']++;
            $doc->fill([
                'category' => isset(KnowledgeDoc::CATEGORIES[$x['category'] ?? '']) ? $x['category'] : 'other',
                'tags' => self::lst($x['tags'] ?? null, 50) ?: null,
                'content' => $content, 'brand_product_id' => $productId,
                'always_include' => (bool) ($x['always_include'] ?? false), 'is_active' => (bool) ($x['is_active'] ?? true),
                'updated_by' => $user->id,
            ])->save();
        }
    }

    private function importCampaigns(int $org, User $user, mixed $rows, array &$r): void
    {
        foreach (self::rows($rows) as $x) {
            if (! $name = self::str($x['name'] ?? null, 255)) {
                $r['skip']++;

                continue;
            }
            $c = Campaign::withoutGlobalScopes()->where('organization_id', $org)->where('name', $name)->first()
                ?? new Campaign(['organization_id' => $org, 'name' => $name, 'created_by' => $user->id, 'owner_id' => $user->id]);
            $r[$c->exists ? 'update' : 'create']++;
            $c->fill([
                'objective' => self::str($x['objective'] ?? null, 5000),
                'target_audience' => self::str($x['target_audience'] ?? null, 5000),
                'channels' => self::lst($x['channels'] ?? null, 50) ?: null,
                'budget' => is_numeric($x['budget'] ?? null) ? $x['budget'] : null,
                'currency' => self::str($x['currency'] ?? null, 3) ?? 'VND',
                'status' => in_array($x['status'] ?? null, array_keys(Campaign::STATUSES), true) ? $x['status'] : ($c->status ?? 'draft'),
                'start_at' => self::date($x['start_at'] ?? null), 'end_at' => self::date($x['end_at'] ?? null),
            ])->save();
            foreach (self::rows($x['kpis'] ?? []) as $k) {
                if (! isset(CampaignKpi::METRICS[$k['metric'] ?? '']) || ! is_numeric($k['target'] ?? null)) {
                    continue;
                }
                CampaignKpi::withoutGlobalScopes()->updateOrCreate(
                    ['organization_id' => $org, 'campaign_id' => $c->id, 'metric' => $k['metric']],
                    ['label' => self::str($k['label'] ?? null, 100), 'target' => (float) $k['target'], 'updated_by' => $user->id],
                );
            }
        }
    }

    private function importFanpages(int $org, User $user, mixed $rows, array &$r): void
    {
        foreach (self::rows($rows) as $x) {
            $pageId = self::str($x['page_id'] ?? null, 100);
            $name = self::str($x['name'] ?? null, 150);
            if (! $pageId || ! $name) {
                $r['skip']++;

                continue;
            }
            $platform = self::str($x['platform'] ?? null, 30) ?? 'facebook';
            $fp = SocialAccount::withoutGlobalScopes()->where('organization_id', $org)->where('platform', $platform)->where('page_id', $pageId)->first();
            if ($fp) { // fanpage đã có: chỉ đổi tên, giữ nguyên token / chế độ / trạng thái của máy này
                $r['update']++;
                $fp->update(['name' => $name]);

                continue;
            }
            $mode = isset(SocialAccount::MODES[$x['mode'] ?? '']) ? $x['mode'] : 'manual';
            $live = $mode === 'live';
            SocialAccount::withoutGlobalScopes()->create([
                'organization_id' => $org, 'platform' => $platform, 'name' => $name, 'page_id' => $pageId, 'mode' => $mode,
                'enabled' => $live ? false : (bool) ($x['enabled'] ?? true), 'created_by' => $user->id,
            ]);
            $r['create']++;
            if ($live) {
                $r['notes'][] = "Fanpage “{$name}” đăng thật cần Page Access Token: đã tạo ở trạng thái tắt, nhập token rồi bật lại.";
            }
        }
    }

    private function importAgents(int $org, User $user, mixed $rows, array &$r): void
    {
        $providers = AiProvider::withoutGlobalScopes()->where('organization_id', $org)->where('enabled', true)->get();
        foreach (self::rows($rows) as $x) {
            $code = self::str($x['code'] ?? null, 60);
            if (! $code || ! preg_match('/^[a-z0-9_]+$/', $code) || ! self::str($x['name'] ?? null, 120)) {
                $r['skip']++;

                continue;
            }
            $fields = [
                'name' => self::str($x['name'], 120), 'role' => self::str($x['role'] ?? null, 255) ?? '',
                'description' => self::str($x['description'] ?? null, 5000),
                'system_instructions' => self::str($x['system_instructions'] ?? null, 20000),
                'model' => self::str($x['model'] ?? null, 100),
                'input_schema' => is_array($x['input_schema'] ?? null) ? $x['input_schema'] : null,
                'output_schema' => is_array($x['output_schema'] ?? null) ? $x['output_schema'] : null,
                'capabilities' => self::lst($x['capabilities'] ?? null, 100) ?: null,
                'enabled' => (bool) ($x['enabled'] ?? true),
            ];
            $agent = Agent::withoutGlobalScopes()->where('organization_id', $org)->where('code', $code)->first();
            if ($agent) { // giữ Provider của máy này
                $this->agents->update($agent, $user, $fields);
                $r['update']++;

                continue;
            }
            $provider = $providers->firstWhere('type', $x['provider_type'] ?? null) ?? $providers->first();
            if (! $provider) {
                $r['skip']++;
                $r['notes'][] = "Bỏ qua Agent “{$fields['name']}”: máy này chưa có AI Provider nào đang bật.";

                continue;
            }
            $this->agents->create($user, $fields + ['code' => $code, 'organization_id' => $org, 'provider_id' => $provider->id]);
            $r['create']++;
        }
    }

    private function importTemplates(int $org, User $user, mixed $rows, array &$r): void
    {
        foreach (self::rows($rows) as $x) {
            $name = self::str($x['name'] ?? null, 150);
            $brief = self::str($x['brief'] ?? null, 5000);
            if (! $name || ! $brief) {
                $r['skip']++;

                continue;
            }
            $duration = (int) ($x['duration_seconds'] ?? 0);
            $t = VideoTemplate::withoutGlobalScopes()->where('organization_id', $org)->where('name', $name)->first()
                ?? new VideoTemplate(['organization_id' => $org, 'name' => $name, 'created_by' => $user->id]);
            $r[$t->exists ? 'update' : 'create']++;
            $t->fill([
                'title' => self::str($x['title'] ?? null, 200), 'brief' => $brief, 'tone' => self::str($x['tone'] ?? null, 100),
                'duration_seconds' => in_array($duration, config('studio.durations'), true) ? $duration : config('studio.default_duration'),
                'social_account_id' => ($p = self::str($x['fanpage_page_id'] ?? null, 100))
                    ? SocialAccount::withoutGlobalScopes()->where('organization_id', $org)->where('page_id', $p)->value('id') : null,
                'campaign_id' => ($c = self::str($x['campaign'] ?? null, 255))
                    ? Campaign::withoutGlobalScopes()->where('organization_id', $org)->where('name', $c)->value('id') : null,
            ])->save();
        }
    }

    // ───────────────────────── Làm sạch dữ liệu đầu vào ─────────────────────────

    private static function rows(mixed $v): array
    {
        return is_array($v) ? array_values(array_filter($v, 'is_array')) : [];
    }

    private static function str(mixed $v, int $max): ?string
    {
        if (! is_scalar($v)) {
            return null;
        }
        $v = trim((string) $v);

        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    private static function lst(mixed $v, int $max = 500): array
    {
        return is_array($v) ? array_values(array_filter(array_map(fn ($x) => self::str($x, $max), array_slice($v, 0, 200)))) : [];
    }

    private static function date(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }

    private static function url(mixed $v): ?string
    {
        $v = self::str($v, 255);

        return $v && filter_var($v, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $v) ? $v : null;
    }
}
