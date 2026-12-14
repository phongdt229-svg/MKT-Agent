<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BrandProduct;
use App\Models\KnowledgeDoc;
use App\Services\AuditLogger;
use App\Support\Knowledge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Kho kiến thức: ai cũng xem và thử tra cứu; người có brand.manage mới thêm / sửa / xóa. */
class KnowledgeController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $category = $request->query('category');
        $docs = KnowledgeDoc::with('product:id,name', 'editor:id,name')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', "%{$q}%")->orWhere('content', 'like', "%{$q}%")))
            ->when($category && isset(KnowledgeDoc::CATEGORIES[$category]), fn ($w) => $w->where('category', $category))
            ->orderByDesc('is_active')->orderByDesc('always_include')->latest('updated_at')
            ->paginate(20)->withQueryString();

        $test = trim((string) $request->query('test'));

        return view('knowledge.index', [
            'docs' => $docs,
            'q' => $q,
            'category' => $category,
            'products' => BrandProduct::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'canEdit' => $request->user()->hasPermission('brand.manage'),
            'test' => $test,
            'testResult' => $test !== '' ? Knowledge::relevant($request->user()->organization_id, $test) : null,
            'totals' => ['all' => KnowledgeDoc::count(), 'active' => KnowledgeDoc::where('is_active', true)->count()],
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('brand.manage');
        $doc = KnowledgeDoc::create($this->data($request) + ['created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);
        AuditLogger::log('knowledge.created', $doc, ['title' => $doc->title, 'chars' => mb_strlen($doc->content)]);

        return redirect()->route('knowledge.index')->with('success', "Đã thêm “{$doc->title}” vào Kho kiến thức.");
    }

    public function edit(Request $request, KnowledgeDoc $doc)
    {
        Gate::authorize('brand.manage');

        return view('knowledge.edit', [
            'doc' => $doc,
            'products' => BrandProduct::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, KnowledgeDoc $doc)
    {
        Gate::authorize('brand.manage');
        $doc->update($this->data($request, $doc) + ['updated_by' => $request->user()->id]);
        AuditLogger::log('knowledge.updated', $doc, ['title' => $doc->title, 'chars' => mb_strlen($doc->content)]);

        return redirect()->route('knowledge.index')->with('success', "Đã cập nhật “{$doc->title}”.");
    }

    public function destroy(Request $request, KnowledgeDoc $doc)
    {
        Gate::authorize('brand.manage');
        AuditLogger::log('knowledge.deleted', $doc, ['title' => $doc->title]);
        $doc->delete();

        return redirect()->route('knowledge.index')->with('success', 'Đã xóa tài liệu.');
    }

    private function data(Request $request, ?KnowledgeDoc $doc = null): array
    {
        $org = $request->user()->organization_id;
        $data = $request->validate([
            'title' => 'required|string|max:200',
            'category' => ['required', Rule::in(array_keys(KnowledgeDoc::CATEGORIES))],
            'brand_product_id' => ['nullable', 'integer', Rule::exists('brand_products', 'id')->where('organization_id', $org)],
            'tags' => 'nullable|string|max:500',
            'content' => 'nullable|string|max:'.KnowledgeDoc::MAX_LENGTH,
            'file' => 'nullable|file|max:2048|mimes:txt,md,csv',
        ], [
            'file.mimes' => 'Chỉ nhận file chữ .txt, .md hoặc .csv (Word / PDF hãy sao chép nội dung rồi dán vào ô Nội dung).',
        ], [
            'title' => 'tiêu đề', 'category' => 'loại tài liệu', 'content' => 'nội dung', 'file' => 'file', 'tags' => 'từ khóa',
        ]);

        $content = trim((string) ($data['content'] ?? ''));
        $source = $doc?->source_name;
        if ($file = $request->file('file')) {
            $text = (string) file_get_contents($file->getRealPath());
            $text = preg_replace('/^\xEF\xBB\xBF/', '', $text); // bỏ BOM
            if (! mb_check_encoding($text, 'UTF-8')) {
                back()->withInput()->withErrors(['file' => 'File phải là chữ mã hóa UTF-8.'])->throwResponse();
            }
            $content = trim($text);
            $source = mb_substr($file->getClientOriginalName(), 0, 255);
        }
        if ($content === '') {
            back()->withInput()->withErrors(['content' => 'Hãy dán nội dung hoặc chọn file .txt / .md / .csv.'])->throwResponse();
        }
        if (mb_strlen($content) > KnowledgeDoc::MAX_LENGTH) {
            back()->withInput()->withErrors(['content' => 'Tài liệu quá dài (tối đa '.number_format(KnowledgeDoc::MAX_LENGTH, 0, ',', '.').' ký tự). Hãy tách thành nhiều tài liệu nhỏ.'])->throwResponse();
        }

        $tags = array_values(array_unique(array_filter(array_map(fn ($t) => mb_substr(trim($t), 0, 50), preg_split('/[,\n]/u', (string) ($data['tags'] ?? ''))))));

        return [
            'title' => $data['title'],
            'category' => $data['category'],
            'brand_product_id' => $data['brand_product_id'] ?? null,
            'tags' => $tags ?: null,
            'content' => $content,
            'source_name' => $source,
            'always_include' => $request->boolean('always_include'),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
