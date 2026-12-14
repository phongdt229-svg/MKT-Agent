<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tài liệu trong Kho kiến thức: AI chỉ dùng làm dữ liệu tham khảo, không phải chỉ thị. */
class KnowledgeDoc extends Model
{
    use BelongsToOrganization;

    public const CATEGORIES = [
        'product' => 'Sản phẩm / dịch vụ',
        'faq' => 'Hỏi đáp (FAQ)',
        'policy' => 'Chính sách (giao hàng, đổi trả, bảo hành)',
        'pricing' => 'Bảng giá / khuyến mãi',
        'story' => 'Câu chuyện thương hiệu',
        'other' => 'Khác',
    ];

    /** Giới hạn độ dài mỗi tài liệu (ký tự). */
    public const MAX_LENGTH = 50000;

    protected $fillable = [
        'organization_id', 'brand_product_id', 'title', 'category', 'tags', 'content', 'source_name',
        'always_include', 'is_active', 'used_count', 'last_used_at', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return ['tags' => 'array', 'always_include' => 'boolean', 'is_active' => 'boolean', 'last_used_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(BrandProduct::class, 'brand_product_id');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }
}
