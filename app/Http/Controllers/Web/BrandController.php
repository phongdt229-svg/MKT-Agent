<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BrandProduct;
use App\Models\BrandProfile;
use App\Services\AuditLogger;
use App\Support\BrandKit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Bộ nhận diện & kho kiến thức thương hiệu: ai cũng xem, người có brand.manage mới sửa. */
class BrandController extends Controller
{
    public function index(Request $request)
    {
        $org = $request->user()->organization_id;

        return view('brand.index', [
            'profile' => BrandProfile::firstOrNew(['organization_id' => $org]),
            'products' => BrandProduct::orderByDesc('is_active')->orderBy('name')->get(),
            'context' => BrandKit::context($org),
            'canEdit' => $request->user()->hasPermission('brand.manage'),
        ]);
    }

    public function update(Request $request)
    {
        Gate::authorize('brand.manage');
        $data = $request->validate([
            'name' => 'nullable|string|max:150',
            'tagline' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:3000',
            'voice' => 'nullable|string|max:2000',
            'audience' => 'nullable|string|max:2000',
            'dos' => 'nullable|string|max:5000',
            'donts' => 'nullable|string|max:5000',
            'banned_words' => 'nullable|string|max:3000',
            'approved_claims' => 'nullable|string|max:5000',
            'hashtags' => 'nullable|string|max:1000',
            'website' => 'nullable|url|max:255',
            'contact' => 'nullable|string|max:255',
        ], [], [
            'name' => 'tên thương hiệu', 'voice' => 'giọng văn', 'audience' => 'khách hàng mục tiêu',
            'banned_words' => 'từ cấm', 'approved_claims' => 'câu khẳng định đã duyệt', 'website' => 'website',
        ]);
        foreach (BrandProfile::LISTS as $f) {
            $data[$f] = BrandKit::lines($data[$f] ?? null);
        }
        $data['hashtags'] = array_values(array_map(fn ($h) => '#'.ltrim(preg_replace('/\s+/', '', $h), '#'), $data['hashtags']));

        $profile = BrandProfile::firstOrNew(['organization_id' => $request->user()->organization_id]);
        $profile->fill($data + ['updated_by' => $request->user()->id])->save();
        AuditLogger::log('brand.updated', $profile, ['fields' => array_keys(array_filter($data, fn ($v) => $v !== null && $v !== []))]);

        return redirect()->route('brand.index')->with('success', 'Đã lưu hồ sơ thương hiệu. Từ giờ mọi yêu cầu gửi AI sẽ dùng dữ liệu này.');
    }

    /** Soát một đoạn nội dung bất kỳ theo hồ sơ thương hiệu (không gọi AI, không tốn phí). */
    public function check(Request $request)
    {
        $data = $request->validate(['text' => 'required|string|max:20000'], [], ['text' => 'nội dung']);
        $issues = BrandKit::check($request->user()->organization_id, $data['text']);

        return redirect()->route('brand.index')->withFragment('check')->withInput()->with('brand_check', $issues);
    }

    public function storeProduct(Request $request)
    {
        Gate::authorize('brand.manage');
        $product = BrandProduct::create($this->productData($request));
        AuditLogger::log('brand.product_created', $product, ['name' => $product->name, 'price' => $product->price]);

        return redirect()->route('brand.index')->withFragment('products')->with('success', "Đã thêm “{$product->name}”.");
    }

    public function updateProduct(Request $request, BrandProduct $product)
    {
        Gate::authorize('brand.manage');
        $before = $product->only('price', 'promo', 'promo_until');
        $product->update($this->productData($request));
        AuditLogger::log('brand.product_updated', $product, ['before' => $before, 'after' => $product->only('price', 'promo', 'promo_until')]);

        return redirect()->route('brand.index')->withFragment('products')->with('success', "Đã cập nhật “{$product->name}”.");
    }

    public function destroyProduct(Request $request, BrandProduct $product)
    {
        Gate::authorize('brand.manage');
        AuditLogger::log('brand.product_deleted', $product, ['name' => $product->name]);
        $product->delete();

        return redirect()->route('brand.index')->withFragment('products')->with('success', 'Đã xóa sản phẩm.');
    }

    private function productData(Request $request): array
    {
        // Cho phép gõ giá kiểu "199.000" hoặc "199 000"
        $price = preg_replace('/\D/', '', (string) $request->input('price'));
        $request->merge(['price' => $price === '' ? null : $price]);
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:2000',
            'price' => 'nullable|integer|min:0|max:100000000000',
            'price_note' => 'nullable|string|max:60',
            'promo' => 'nullable|string|max:255',
            'promo_until' => 'nullable|date',
            'url' => 'nullable|url|max:255',
        ], [], ['name' => 'tên sản phẩm', 'price' => 'giá', 'promo' => 'ưu đãi', 'promo_until' => 'hạn ưu đãi', 'url' => 'link']);

        return $data + ['is_active' => $request->boolean('is_active')];
    }
}
