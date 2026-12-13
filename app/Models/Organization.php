<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organization extends Model
{
    protected $fillable = ['name', 'status', 'ai_monthly_budget_usd', 'budget_alert_percent'];

    protected function casts(): array
    {
        return [
            'ai_monthly_budget_usd' => 'decimal:2',
            'budget_alert_percent' => 'integer',
            'budget_alert_state' => 'array',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
