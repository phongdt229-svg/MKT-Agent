<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Cô lập dữ liệu theo tổ chức: khi có người dùng đăng nhập, mọi truy vấn
 * chỉ thấy bản ghi của tổ chức họ, và bản ghi mới tự gắn organization_id.
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope('organization', function (Builder $builder) {
            $user = Auth::user();
            if ($user && $user->organization_id) {
                $builder->where($builder->getModel()->getTable().'.organization_id', $user->organization_id);
            }
        });

        static::creating(function ($model) {
            if (! $model->organization_id && ($user = Auth::user())) {
                $model->organization_id = $user->organization_id;
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
