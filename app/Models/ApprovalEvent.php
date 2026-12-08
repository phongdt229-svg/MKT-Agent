<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalEvent extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = [
        'submitted' => 'Gửi duyệt',
        'resubmitted' => 'Gửi lại sau chỉnh sửa',
        'approved' => 'Phê duyệt',
        'rejected' => 'Từ chối',
        'changes_requested' => 'Yêu cầu chỉnh sửa',
        'commented' => 'Nhận xét',
        'edited' => 'Chỉnh sửa thủ công',
    ];

    protected $fillable = ['approval_id', 'actor_id', 'action', 'subject_version', 'comment'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
