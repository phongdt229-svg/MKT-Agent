<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Sản phẩm / dịch vụ với giá và ưu đãi đã được xác nhận. */
class BrandProduct extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id', 'name', 'description', 'price', 'price_note', 'promo', 'promo_until', 'url', 'is_active',
    ];

    protected function casts(): array
    {
        return ['price' => 'integer', 'promo_until' => 'date', 'is_active' => 'boolean'];
    }

    /** Ưu đãi còn hiệu lực hôm nay (giờ Việt Nam). */
    public function activePromo(): ?string
    {
        if (blank($this->promo)) {
            return null;
        }

        return $this->promo_until && $this->promo_until->lt(now('Asia/Ho_Chi_Minh')->startOfDay()) ? null : $this->promo;
    }

    public function priceLabel(): ?string
    {
        return $this->price !== null ? number_format($this->price, 0, ',', '.').'đ'.($this->price_note ? ' '.$this->price_note : '') : null;
    }
}
