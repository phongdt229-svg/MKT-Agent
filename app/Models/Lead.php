<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Khách tiềm năng từ form công khai. Có dữ liệu cá nhân: chỉ người quản lý được xem. */
class Lead extends Model
{
    use BelongsToOrganization;

    public const STATUSES = ['new' => 'Mới', 'contacted' => 'Đã liên hệ', 'won' => 'Thành khách', 'lost' => 'Không thành'];

    protected $fillable = ['organization_id', 'lead_form_id', 'campaign_id', 'name', 'phone', 'note', 'source', 'status'];

    protected $attributes = ['status' => 'new'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(LeadForm::class, 'lead_form_id');
    }
}
